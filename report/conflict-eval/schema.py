"""CHI DOC: ten truong va kieu cua tung collection (khong xuat gia tri)."""
import json, sys, collections
from search_service.catalog import get_mongo_db
db = get_mongo_db()
out = {}
for c in sorted(db.list_collection_names()):
    if c.startswith("system."): continue
    f = collections.OrderedDict(); n = 0
    for d in db[c].find({}).sort("_id", -1).limit(60):
        n += 1
        for k, v in d.items():
            f.setdefault(k, collections.Counter())[type(v).__name__] += 1
    ix = [(list(i["key"].keys()), bool(i.get("unique"))) for i in db[c].list_indexes()]
    out[c] = {"count": db[c].estimated_document_count(), "fields": {k: list(v) for k, v in f.items()}, "idx": ix}
json.dump(out, sys.stdout, ensure_ascii=False)
