"""Inventory only local catalog files and SQLite collection counts."""
import csv
import json
import sqlite3
from pathlib import Path
from benchmark import REPO, sha

for file in sorted((REPO / "database").glob("*.csv")):
    with file.open(encoding="utf-8-sig", newline="") as stream:
        count = sum(1 for _ in csv.DictReader(stream))
    print(file.relative_to(REPO), count, sha(file))

for directory in ("ai-service-flask/chroma_data", "ai-service-flask/database/chroma_db", "database/chroma_db"):
    file = REPO / directory / "chroma.sqlite3"
    if not file.is_file():
        continue
    with sqlite3.connect(file.resolve().as_uri() + "?mode=ro&immutable=1", uri=True) as db:
        print(file.relative_to(REPO), json.dumps(db.execute("select name, dimension from collections").fetchall()),
              db.execute("select count(*) from embeddings").fetchone()[0])
