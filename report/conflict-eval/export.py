"""CHI DOC: xuat thanh phan, danh muc va hoat chat theo do thi cho moi san pham. Chay trong container ai."""
import json, sys
from search_service import service
from search_service.catalog import get_mongo_db
from graph_sync.conflicts import load_rule_set
svc = service.get_cart_service()
from search_service import neo4j_client
from search_service.graph_repository import GraphRepository
svc.graph = GraphRepository(neo4j_client.get_driver(), timeout_s=60.0)
rs = svc.rule_set
db = get_mongo_db()
out = []
docs = list(db["san_pham"].find({"trang_thai": "active"}, {"_id": 0, "ma_san_pham": 1, "ten_san_pham": 1, "thanh_phan_full": 1, "thanh_phan_sach": 1, "danh_muc_day_du": 1, "so_luong_ton_kho": 1}))
ids = [str(d["ma_san_pham"]) for d in docs]
prof, cats = {}, {}
for i in range(0, len(ids), 300):
    ch = ids[i:i+300]
    for attempt in range(3):
        try:
            prof.update(svc.graph.cart_profile(ch, sorted(rs.keys()))); break
        except Exception as e:
            err = e
    else:
        raise err
    cats.update(svc._categories(ch))
for d in docs:
    p = str(d["ma_san_pham"])
    out.append({"id": p, "name": d.get("ten_san_pham"), "cat": d.get("danh_muc_day_du"), "full": d.get("thanh_phan_full") or "", "sach": d.get("thanh_phan_sach") or "",
                "chain": cats.get(p, []), "in_graph": p in prof, "ings": [[i["key"], i.get("rank")] for i in prof.get(p, {}).get("conflict_ings", [])]})
json.dump(out, sys.stdout, ensure_ascii=False)
