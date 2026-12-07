"""Xuất fixture (chỉ đọc) cho test shop_match: sản phẩm các brand mẫu + thành phần.

Chạy trong container: python scripts/dump_label_match_fixture.py <đường dẫn json>
"""

from __future__ import annotations

import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

BRANDS = ("cerave", "larocheposay", "anessa", "cocoon", "bioderma")
FIELDS = ("id", "ma_san_pham", "ten_san_pham", "thuong_hieu", "loai_san_pham", "category_keys",
          "in_stock", "sold", "price", "loai_da")


def _norm(text: object) -> str:
    return "".join(c for c in str(text or "").lower() if c.isalnum())


def main(out_path: str) -> None:
    from search_service.cart_analyze import mongo_text_loader
    from search_service.service import get_parts

    products = [p for p in get_parts()["catalog"].products() if _norm(p.get("thuong_hieu")) in BRANDS]
    slim = [{k: p.get(k) for k in FIELDS} for p in products]
    ids = [str(p["id"]) for p in slim]
    texts: dict[str, dict[str, str]] = {}
    for i in range(0, len(ids), 50):
        texts.update(mongo_text_loader(ids[i:i + 50]))
    Path(out_path).write_text(json.dumps({"products": slim, "texts": texts}, ensure_ascii=False, indent=1, default=str),
                              encoding="utf-8")
    print(f"{len(slim)} products, {len(texts)} texts")


if __name__ == "__main__":
    main(sys.argv[1])
