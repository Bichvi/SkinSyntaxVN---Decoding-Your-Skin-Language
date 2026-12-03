"""Inspect local Neo4j schema, or explicitly apply migrations in filename order.

Usage: python -m graph_sync.migrate --env local [--dry-run] [--dir PATH]
Env: NEO4J_URI (default bolt://localhost:7687), NEO4J_USER (neo4j), NEO4J_PASSWORD.
Apply requires --apply --confirm=APPLY_LOCAL_NEO4J_SCHEMA and a safe preflight.
"""
from __future__ import annotations

import argparse
import logging
import os
import re
import sys
from pathlib import Path
from urllib.parse import urlsplit

from neo4j import GraphDatabase

log = logging.getLogger("graph_sync.migrate")


def _default_dir() -> Path:
    env_dir = os.getenv("NEO4J_MIGRATIONS_DIR")
    if env_dir:
        return Path(env_dir)
    here = Path(__file__).resolve()
    for parent in here.parents:
        candidate = parent / "migrations" / "neo4j"
        if candidate.is_dir():
            return candidate
    # /app is bind-mounted in development. Keep the packaged schema outside it.
    packaged = Path('/opt/skinsyntax/migrations/neo4j')
    if packaged.is_dir():
        return packaged
    return here.parents[2] / "migrations" / "neo4j"


def split_statements(text: str) -> list[str]:
    """Strip // line comments and split on ';' (migrations contain no string literals with ';')."""
    lines = [re.sub(r"^\s*//.*$", "", line) for line in text.splitlines()]
    return [s.strip() for s in "\n".join(lines).split(";") if s.strip()]


def apply_schema(driver, migrations_dir: Path) -> int:
    """Idempotent schema executor for the operator CLI; never worker/HTTP startup."""
    files = sorted(migrations_dir.glob("*.cypher"))
    if not files:
        raise FileNotFoundError('Neo4j schema migrations are missing')
    with driver.session() as session:
        for path in files:
            statements = split_statements(path.read_text(encoding="utf-8"))
            log.info("applying %s (%d statements)", path.name, len(statements))
            for stmt in statements:
                session.run(stmt).consume()
        session.run("CALL db.awaitIndexes(60)").consume()
    return len(files)


def run(migrations_dir: Path, *, apply: bool = False, confirm: str = '', environment: str = '') -> int:
    uri = os.getenv("NEO4J_URI", "bolt://localhost:7687")
    if environment not in ('local','test') or urlsplit(uri).hostname not in ('neo4j','skinsyntax-neo4j','localhost','127.0.0.1','::1'):
        raise RuntimeError('Only an explicit local/test Neo4j target is allowed')
    if apply and confirm != 'APPLY_LOCAL_NEO4J_SCHEMA':
        raise RuntimeError('Apply requires --confirm=APPLY_LOCAL_NEO4J_SCHEMA')
    user = os.getenv("NEO4J_USER", "neo4j")
    password = os.getenv("NEO4J_PASSWORD", "")
    if not password:
        log.error("NEO4J_PASSWORD is not set")
        return 1
    with GraphDatabase.driver(uri, auth=(user, password)) as driver:
        driver.verify_connectivity()
        if not apply:
            from graph_sync.preflight import inspect_schema
            import json
            report = inspect_schema(driver)
            print(json.dumps({'mode':'dry-run', **report}))
            return 0 if report['duplicate_free'] and report['indexes_online'] and not report['name_conflicts'] else 1
        from graph_sync.preflight import inspect_schema
        preflight = inspect_schema(driver)
        if not preflight['duplicate_free'] or preflight['name_conflicts'] or not preflight['indexes_online']:
            raise RuntimeError('Schema preflight failed; no migration applied')
        count = apply_schema(driver, migrations_dir)
    log.info("done: %d schema file(s) applied", count)
    return 0


def main(argv: list[str] | None = None) -> int:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s %(message)s")
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--dir", type=Path, default=None)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--dry-run', action='store_true')
    mode.add_argument('--apply', action='store_true')
    parser.add_argument('--confirm', default='')
    parser.add_argument('--env', choices=['local','test'], required=True)
    args = parser.parse_args(argv)
    try:
        return run(args.dir or _default_dir(), apply=args.apply, confirm=args.confirm, environment=args.env)
    except Exception as exc:  # noqa: BLE001 - CLI boundary
        log.error("migration failed: %s", exc.__class__.__name__ + ": " + str(exc))
        return 1


if __name__ == "__main__":
    sys.exit(main())
