"""Create independent blank extensions for genuinely new primary-run pool pairs."""
import csv
import hashlib
import json
import sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE.parent/"tools"))
from common import read_csv,sha
from prepare_full_evidence import source_products,safe_excel
pairs=read_csv(HERE/"analysis/new_primary_unjudged_pool_pairs.csv")
questions={r["question_id"]:r["question"] for r in read_csv(HERE.parent/"evaluation_questions.csv")}
products=source_products()
out=HERE/"human_supplement"
out.mkdir(exist_ok=False)
fields=("question_id","question","sku","product_name","volume","skin_type","category","full_inci",
        "key_ingredients","description","source","grade","notes")
for name in ("Ngoc","Vi"):
    rows=[]
    order=sorted(pairs,key=lambda r:hashlib.sha256(f"ssrc-review-extension-20261201:{name}:{r['question_id']}:{r['sku']}".encode()).digest())
    for r in order:
        d=products[r["sku"]]
        row=dict(question_id=r["question_id"],question=questions[r["question_id"]],sku=r["sku"],
                 product_name=d["ten_san_pham"],volume=d["dung_tich"],skin_type=d["loai_da"],
                 category=d["loai_san_pham"],full_inci=d["thanh_phan_day_du"],
                 key_ingredients=d["thanh_phan_chinh"],description=d["mo_ta"],
                 source="Atlas snapshot atlas-20261115; SKU "+r["sku"],grade="",notes="")
        rows.append({k:safe_excel(v) for k,v in row.items()})
    with (out/f"Supplement_{name}.csv").open("x",encoding="utf-8-sig",newline="") as f:
        w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
(out/"manifest.json").write_text(json.dumps(dict(pairs=len(pairs),grades_supplied=0,
    source="New primary-session top10 union outside original pool; no retrieval metadata in sheets",
    files={p.name:sha(p) for p in out.glob("*.csv")}),indent=2)+"\n")
print("Created independent, ungraded extensions:",len(pairs),"pairs each")

