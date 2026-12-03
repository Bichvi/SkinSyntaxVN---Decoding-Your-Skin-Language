"""Independent descriptive profile of the immutable official corpus."""
import json
import sys
import unicodedata
from collections import Counter
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE.parent/"tools"))
from common import read_csv,read_json,sha
rows=read_csv(HERE.parent/"catalog.csv")
raw=read_json(HERE.parent.parent/"atlas_san_pham.json")
flags={x["ma_san_pham"]["$numberLong"] for x in raw if x.get("test_dataset")}
def norm(s): return " ".join(unicodedata.normalize("NFKC",s).casefold().split())
def present(s): return norm(s) not in {"", "unknown", "none", "null", "n/a", "nan"}
def groups(field):
    c=Counter(norm(x[field]) for x in rows if x[field].strip())
    return dict(repeated_groups=sum(v>1 for v in c.values()),sku_in_repeated_groups=sum(v for v in c.values() if v>1))
categories=Counter(r["loai_san_pham"] for r in rows)
flagcats={r["loai_san_pham"] for r in rows if r["ma_san_pham"] in flags}
normalcats={r["loai_san_pham"] for r in rows if r["ma_san_pham"] not in flags}
report=dict(products=len(rows),test_marked=len(flags),missing_full_inci=sum(not r["thanh_phan_day_du"].strip() for r in rows),
            missing_key_ingredients=sum(not r["thanh_phan_chinh"].strip() for r in rows),
            missing_both=sum(not r["thanh_phan_day_du"].strip() and not r["thanh_phan_chinh"].strip() for r in rows),
            missing_skin_type=sum(not present(r["loai_da"]) for r in rows),missing_volume=sum(not present(r["dung_tich"]) for r in rows),
            duplicate_ids=len(rows)-len({r["ma_san_pham"] for r in rows}),duplicates={field:groups(field) for field in ("ten_san_pham","mo_ta","thanh_phan_day_du")},
            categories=dict(categories.most_common()),category_count=len(categories),test_categories=len(flagcats),
            unflagged_categories=len(normalcats),category_overlap=len(flagcats&normalcats),
            source_sha256=sha(HERE.parent.parent/"atlas_san_pham.json"),catalog_sha256=sha(HERE.parent/"catalog.csv"))
(HERE/"analysis/dataset_profile.json").write_text(json.dumps(report,ensure_ascii=False,indent=2)+"\n",encoding="utf-8")
print(json.dumps({k:v for k,v in report.items() if k not in {"categories"}},ensure_ascii=False,indent=2))

