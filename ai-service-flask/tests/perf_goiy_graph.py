"""Opt-in read-only graph audit. No raw queries, parameters, credentials or identities emitted."""
from __future__ import annotations

import hashlib
import json
import os
import time
from pathlib import Path


def compact_plan(plan):
    if not plan:
        return None
    def field(key, fallback=None):
        if isinstance(plan, dict):
            return plan.get(key, fallback)
        return getattr(plan, key, fallback)
    return {"operator": field("operatorType", field("operator_type")),
            "rows": field("rows", field("records")), "db_hits": field("dbHits", field("db_hits")),
            "time_ms": field("time"), "children": [compact_plan(x) for x in field("children", [])]}


def main():
    if os.getenv("SS_GOIY_GRAPH_AUDIT") != "1":
        raise RuntimeError("Explicit local graph audit required")
    from neo4j import Query, READ_ACCESS
    from search_service.ops_health import _neo4j_driver, neo4j_memory
    from home_service.repository import ALL_QUERIES, MAIN_RANK, GENERIC_ROLES
    from home_service.config import CANDIDATE_LIMIT
    from shared.redis_kit.client import get_redis

    out = {"at": time.time(), "queries": []}
    driver = _neo4j_driver()
    try:
        with driver.session(default_access_mode=READ_ACCESS) as session:
            out["memory_before"] = neo4j_memory(session)
            out["indexes"] = session.run("SHOW INDEXES YIELD name,type,labelsOrTypes,properties,state RETURN name,type,labelsOrTypes,properties,state").data()
            seed_file = Path('/tmp/ss-goiy-graph-seeds.json')
            if seed_file.exists():
                ids = json.loads(seed_file.read_text())
            else:
                ids = [r["id"] for r in session.run("MATCH (p:Product {active:true}) RETURN p.id AS id LIMIT 12")]
                seed_file.write_text(json.dumps(ids))
            for row in session.run("SHOW TRANSACTIONS"):
                q = row.get("currentQuery") or ""
                out.setdefault("active_transactions", []).append({"query_hash": hashlib.sha256(q.encode()).hexdigest(),
                    "elapsed": str(row.get("elapsedTime")), "cpu": str(row.get("cpuTime")),
                    "allocated_bytes": row.get("currentQueryAllocatedBytes")})
            params = {"seed_id": ids[0] if ids else "0", "ids": ids[:3], "candidate_ids": ids,
                      "cart_ids": ids[-2:], "skin_type": "da_dau", "concerns": ["mun"], "concern": "mun",
                      "main_rank": MAIN_RANK, "generic_roles": GENERIC_ROLES, "limit": CANDIDATE_LIMIT}
            for name, cypher in ALL_QUERIES.items():
                row = {"name": name, "query_hash": hashlib.sha256(cypher.encode()).hexdigest()}
                for mode in ("EXPLAIN", "PROFILE"):
                    started = time.perf_counter()
                    try:
                        result = session.run(Query(mode + " " + cypher, timeout=10.0 if mode == "EXPLAIN" else 2.0), **params)
                        records = [dict(r) for r in result]
                        summary = result.consume()
                        digest = hashlib.sha256(json.dumps(records, sort_keys=True, default=str, ensure_ascii=False).encode()).hexdigest()
                        row[mode.lower()] = {"ms": round((time.perf_counter()-started)*1000, 3), "rows": len(records),
                            "result_hash": digest, "server_available_ms": summary.result_available_after,
                            "server_consumed_ms": summary.result_consumed_after,
                            "plan": compact_plan(summary.profile or summary.plan)}
                    except Exception as exc:
                        row[mode.lower()] = {"ms": round((time.perf_counter()-started)*1000,3), "error_class": type(exc).__name__, "code": getattr(exc,"code",None)}
                out["queries"].append(row)
            out["memory_after"] = neo4j_memory(session)
        redis = get_redis()
        for name in ["graph_sync_incremental", "graph_sync_full", "co_purchase", "graph_eval", "chroma_reindex"]:
            raw = redis.get("ops:job:"+name+":last") if redis else None
            if raw:
                row = json.loads(raw)
                out.setdefault("jobs", {})[name] = {k: row[k] for k in ("status","started_at","finished_at","duration_s","seconds","neo4j_peak") if k in row}
    finally:
        driver.close()
    print(json.dumps(out, ensure_ascii=False, default=str))


if __name__ == "__main__":
    main()
