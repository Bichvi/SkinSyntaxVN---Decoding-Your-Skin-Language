"""Phase 4: automatic validator scoring (deterministic rules + strict LLM auditor).

Runs inside the ai-idol-service container (cwd /app, eval dir mounted at /eval) with
AI_IDOL_RELAXED_AUDIT=false. Resumable: results are cached in raw/<pid>/<arm>.score.json;
scores.csv and scores_issues.jsonl are rebuilt from all caches on every run.
"""
from __future__ import annotations

import argparse
import csv
import json
import os
import sys
import time
from pathlib import Path

sys.path.insert(0, "/app")
sys.path.insert(0, str(Path(__file__).resolve().parent))

from evalkit import ARMS, REQUIRED_SECTIONS, length_metrics  # noqa: E402

HERE = Path(__file__).resolve().parent
RAW = HERE / "raw"
MAX_RATE_RETRIES = 3
COLUMNS = ["pid", "category", "arm", "det_errors", "det_warnings", "hard_fact", "soft_quality", "technical",
           "codes", "strict_pass", "strict_errors", "sections_found", "words", "est_seconds", "in_length",
           "gen_seconds", "llm_calls", "writer_ms", "editor_ms", "editor_changed_pct", "auditor_model", "error"]


def _issue_dict(i) -> dict:
    return {"code": i.code, "category": i.category, "severity": i.severity,
            "section": i.section, "reason": i.reason}


def _is_rate(exc: Exception) -> bool:
    t = str(exc).lower()
    return type(exc).__name__ == "LLMRateLimited" or "429" in t or "rate limit" in t or "rate_limit" in t


def _retry_after(exc: Exception) -> float:
    v = getattr(exc, "retry_after", None)
    try:
        return max(float(v), 60.0)
    except (TypeError, ValueError):
        return 60.0


def strict_audit(sv, script, snap, purpose):
    """Returns (issues|None, error|None). Waits and retries on rate limits."""
    last_err = None
    for attempt in range(MAX_RATE_RETRIES + 1):
        try:
            issues = sv.validate_script(script, snap, purpose)
        except Exception as e:  # noqa: BLE001
            last_err = f"{type(e).__name__}: {str(e)[:200]}"
            if _is_rate(e) and attempt < MAX_RATE_RETRIES:
                wait = _retry_after(e)
                print(f"    rate-limited, waiting {wait:.0f}s (retry {attempt + 1})", flush=True)
                time.sleep(wait)
                continue
            return None, last_err
        unavailable = [i for i in issues if i.code == "VALIDATOR_UNAVAILABLE"]
        if not unavailable:
            return issues, None
        last_err = "VALIDATOR_UNAVAILABLE: " + unavailable[0].reason[:200]
        if ("429" in last_err or "rate" in last_err.lower()) and attempt < MAX_RATE_RETRIES:
            print("    auditor rate-limited, waiting 60s", flush=True)
            time.sleep(60)
            continue
        return None, last_err
    return None, last_err


def score_one(sv, split_labeled_sections, purpose, pid, arm, item, script, auditor_model, use_llm, sleep_s):
    snap = item["snapshot"]
    det = sv._deterministic_issues(script, snap, purpose)
    errs = [i for i in det if i.severity == "error"]
    warns = [i for i in det if i.severity == "warning"]
    labels = {str(lab).strip().lower() for lab, _ in split_labeled_sections(script) if str(lab).strip()}
    rec = {
        "pid": pid, "arm": arm,
        "det_errors": len(errs), "det_warnings": len(warns),
        "hard_fact": sum(1 for i in det if i.category == "HARD_FACT_ERROR"),
        "soft_quality": sum(1 for i in det if i.category == "SOFT_QUALITY"),
        "technical": sum(1 for i in det if i.category == "TECHNICAL"),
        "codes": "|".join(i.code for i in det),
        "sections_found": min(len(labels), REQUIRED_SECTIONS),
        "strict_pass": None, "strict_errors": None, "auditor_model": None, "error": None,
        "det_issues": [_issue_dict(i) for i in det], "strict_issues": [],
    }
    rec.update(length_metrics(script))
    if use_llm:
        issues, err = strict_audit(sv, script, snap, purpose)
        rec["auditor_model"] = auditor_model
        if issues is None:
            rec["error"] = err
        else:
            s_err = [i for i in issues if i.severity == "error"]
            rec["strict_errors"] = len(s_err)
            rec["strict_pass"] = len(s_err) == 0
            rec["strict_issues"] = [_issue_dict(i) for i in issues]
        time.sleep(sleep_s)
    else:
        rec["error"] = "strict audit not run (--no-llm); rerun without --no-llm to fill strict fields"
    return rec


def rebuild(items):
    rows, issue_lines = [], []
    for pdir in sorted(RAW.iterdir(), key=lambda p: p.name):
        if not pdir.is_dir():
            continue
        for arm in ARMS:
            sp = pdir / f"{arm}.score.json"
            if not sp.exists():
                continue
            rec = json.loads(sp.read_text(encoding="utf-8"))
            meta = {}
            mp = pdir / f"{arm}.json"
            if mp.exists():
                meta = json.loads(mp.read_text(encoding="utf-8"))
            pid = pdir.name
            row = {c: rec.get(c) for c in COLUMNS}
            row["pid"], row["arm"] = pid, arm
            row["category"] = (items.get(pid, {}).get("snapshot") or {}).get("category")
            for k in ("gen_seconds", "llm_calls", "writer_ms", "editor_ms", "editor_changed_pct"):
                row[k] = meta.get(k)
            rows.append(row)
            for phase, key in (("deterministic", "det_issues"), ("strict", "strict_issues")):
                for i in rec.get(key) or []:
                    issue_lines.append({"pid": pid, "arm": arm, "phase": phase, **i})
    with (HERE / "scores.csv").open("w", encoding="utf-8-sig", newline="") as f:
        w = csv.DictWriter(f, fieldnames=COLUMNS)
        w.writeheader()
        for r in rows:
            w.writerow({k: ("" if v is None else v) for k, v in r.items()})
    with (HERE / "scores_issues.jsonl").open("w", encoding="utf-8") as f:
        for line in issue_lines:
            f.write(json.dumps(line, ensure_ascii=False) + "\n")
    return len(rows), len(issue_lines)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--limit", type=int, default=0, help="score at most N unscored items this run")
    ap.add_argument("--sleep", type=float, default=float(os.getenv("EVAL_SLEEP_SECONDS", "15")))
    ap.add_argument("--probe", action="store_true", help="one auditor call to check the model is not rate-limited, then exit")
    ap.add_argument("--no-llm", action="store_true", help="deterministic metrics only")
    args = ap.parse_args()

    from engines import script_validator as sv
    from core.script_text import split_labeled_sections
    from core.purpose import PRODUCT_VIDEO
    if sv.RELAXED_AUDIT is not False:
        print("ABORT: RELAXED_AUDIT is not False; set AI_IDOL_RELAXED_AUDIT=false", flush=True)
        return 2
    auditor_model = os.getenv("AI_IDOL_GROQ_MODEL", "")
    print(f"[score] auditor_model={auditor_model} relaxed_audit={sv.RELAXED_AUDIT}", flush=True)

    if args.probe:
        from providers.llm_provider import LLMProvider
        try:
            out = LLMProvider().invoke("Reply with OK.", "ping")
            print(f"[probe] OK: {str(out)[:40]!r}", flush=True)
            return 0
        except Exception as e:  # noqa: BLE001
            print(f"[probe] FAILED: {type(e).__name__}: {str(e)[:200]}", flush=True)
            return 1

    data = json.loads((HERE / "inputs.json").read_text(encoding="utf-8"))
    items = {str(it["pid"]): it for it in data["items"]}

    todo = []
    for pid in items:
        for arm in ARMS:
            if not (RAW / pid / f"{arm}.md").exists():
                continue
            sp = RAW / pid / f"{arm}.score.json"
            if sp.exists():
                cached = json.loads(sp.read_text(encoding="utf-8"))
                if args.no_llm or cached.get("strict_pass") is not None:
                    continue  # complete; errored strict audits are retried
            todo.append((pid, arm))
    if args.limit > 0:
        todo = todo[: args.limit]
    print(f"[score] pending={len(todo)}", flush=True)

    for n, (pid, arm) in enumerate(todo, 1):
        script = (RAW / pid / f"{arm}.md").read_text(encoding="utf-8")
        rec = score_one(sv, split_labeled_sections, PRODUCT_VIDEO, pid, arm, items[pid], script,
                        auditor_model, not args.no_llm, args.sleep)
        (RAW / pid / f"{arm}.score.json").write_text(json.dumps(rec, ensure_ascii=False, indent=2), encoding="utf-8")
        print(f"[score] {n}/{len(todo)} {pid}/{arm} det_err={rec['det_errors']} strict_pass={rec['strict_pass']} "
              f"sections={rec['sections_found']} err={rec['error']}", flush=True)

    nrows, nissues = rebuild(items)
    print(f"[score] scores.csv rows={nrows} issues={nissues}", flush=True)
    return 0


if __name__ == "__main__":
    sys.exit(main())
