"""Replies whose facts and displayed SKUs must have a deterministic source of truth.

The BFF supplies public, visible storefront facts over the existing internal-authenticated boundary.
Open-ended advice and commerce still use the configured agent/model. Never infer a formula or a
product's clinical benefit from another product or from an ingredient-level graph inference.
"""
from __future__ import annotations

import re
import unicodedata
from typing import Any


def fold(value: Any) -> str:
    text = unicodedata.normalize('NFD', str(value or '').lower().replace('đ', 'd'))
    text = ''.join(c for c in text if not unicodedata.combining(c))
    return re.sub(r'\s+', ' ', re.sub(r'[^a-z0-9]+', ' ', text)).strip()


def is_greeting(message: str) -> bool:
    return bool(re.fullmatch(r'(?:(?:hi|hello|hey|alo|xin|chao|shop|syna|ban|oi|a|nhe|nha)\s*)+', fold(message)))


def _money(value: Any) -> str:
    return f'{int(value):,}'.replace(',', '.') + 'đ'


def requested_count(message: str, recent: list[dict] = ()) -> int:
    # The latest user request wins; numbers in a price or SKU are not a result count.
    for text in [message, *(r.get('content', '') for r in reversed(recent) if r.get('role') == 'user')]:
        match = re.search(r'\b(\d{1,3})\s*(?:serum|san pham|loai|chai|mon|lua chon)\b', fold(text))
        if match and int(match[1]) > 0:
            return int(match[1])
    return 3


_AVOID = {
    'alcohol denat': ('alcohol denat', 'denatured alcohol'),
    'fragrance': ('fragrance', 'parfum', 'huong lieu'),
    'mit cmit': ('mit', 'cmit', 'mit cmit', 'methylisothiazolinone', 'methylchloroisothiazolinone'),
}


def avoid_terms(value: str) -> set[str]:
    normalized = fold(value)
    result: set[str] = set()
    for aliases in _AVOID.values():
        if any(re.search(r'\b' + re.escape(a) + r'\b', normalized) for a in aliases):
            result.update(aliases)
    if not result and normalized:
        result.add(normalized)
    # Reuse the catalog's existing exclusion vocabulary (parabens, sulfates, silicones...),
    # including Vietnamese surfaces; do not treat Cetyl Alcohol as drying alcohol.
    from graph_sync.ingredients import load_aliases, resolve_alias
    from chatbot_service.graph_tools import load_groups
    aliases = load_aliases()
    entry = resolve_alias(value, aliases)
    entries = {e.key:e for e in aliases.values()}
    for group in load_groups().exclusion.values():
        surfaces = [group.id, group.name, *(' '.join(parts) for parts in group.surfaces)]
        if (entry and entry.key in group.triggers) or any(_has(normalized, fold(s)) for s in surfaces):
            result.update(fold(entries[key].inci) for key in group.keys if key in entries)
    if entry:
        result.add(fold(entry.inci))
    return result


def _has(text: str, term: str) -> bool:
    return bool(re.search(r'\b' + re.escape(term) + r'\b', fold(text)))


def effective_profile(profile: dict, message: str, recent: list[dict]) -> dict:
    out = dict(profile)
    avoid = list(out.get('avoid_ingredients') or [])
    texts = [r.get('content', '') for r in recent if r.get('role') == 'user'] + [message]
    for text in texts:
        words = fold(text)
        self_report = bool(re.search(r'\b(?:da (?:cua )?(?:toi|minh|tui|em)|(?:toi|minh|tui|em) (?:co |thuoc |la )?da)\b|^da (?:dau|kho|hon hop|nhay cam|thuong)\b', words))
        words = re.sub(r'\bda (?:cua )?(?:toi|minh|tui|em)\b', 'da', words)
        for pattern, skin in [(r'\bda (?:dau|hon hop dau)\b', 'Da dầu'), (r'\bda kho\b', 'Da khô'),
                              (r'\bda hon hop\b', 'Da hỗn hợp'), (r'\bda nhay cam\b', 'Da nhạy cảm')]:
            if self_report and re.search(pattern, words):
                out['skin_type'] = skin
                break
        concerns = list(out.get('concerns') or [])
        for key, label in [('mun', 'Mụn'), ('tham', 'Thâm'), ('de kich ung', 'Dễ kích ứng')]:
            if self_report and _has(words, key) and label not in concerns:
                concerns.append(label)
        if concerns:
            out['concerns'] = concerns
        if re.search(r'\b(tranh|khong chua|khong dung|di ung)\b', words):
            for name, aliases in _AVOID.items():
                if any(_has(words, alias) for alias in aliases) and name not in avoid:
                    avoid.append(name)
        match = re.search(r'(?:ngân sách|ngan sach|tối đa|toi da|dưới|duoi|tầm|tam)[^\d]{0,20}(\d[\d.,]*)\s*(k|nghìn|ngàn|trieu|triệu)?', text, re.I)
        if match:
            raw, unit = match.groups()
            if unit and fold(unit) == 'trieu':
                amount = float(raw.replace(',', '.')) * 1_000_000
            elif unit:
                amount = float(raw.replace(',', '.')) * 1000
            else:
                amount = int(re.sub(r'\D', '', raw))
            if amount > 0:
                out['budget_max'] = int(amount)
    if avoid:
        out['avoid_ingredients'] = avoid
    return out


def _card(product: dict) -> dict:
    return {k: product.get(k, '') for k in ('id', 'name', 'brand', 'price', 'image_url', 'detail_url', 'category')} | {
        'summary': 'INCI đã có dữ liệu để đối chiếu.' if product.get('ingredients_verified') else 'Chưa có đủ INCI để xác minh thành phần.',
        'loai_san_pham': product.get('category', ''),
    }


def _profile_text(profile: dict) -> str:
    parts = []
    if profile.get('skin_type'):
        parts.append('Loại da: ' + profile['skin_type'])
    if profile.get('concerns'):
        parts.append('Vấn đề da: ' + ', '.join(profile['concerns']))
    if profile.get('avoid_ingredients'):
        parts.append('Thành phần cần tránh: ' + ', '.join(profile['avoid_ingredients']))
    if profile.get('budget_max'):
        parts.append('Ngân sách tối đa: ' + _money(profile['budget_max']))
    return '\n'.join(parts)


def _ingredients(product: dict) -> str:
    if not product.get('ingredients_verified'):
        return 'Catalog chưa có INCI đầy đủ; mình chưa xác minh được thành phần cần tránh.'
    text = product.get('ingredients_text', '')
    named = [name for name in ('Niacinamide', 'Panthenol', 'Centella Asiatica Extract', 'Ascorbic Acid',
                               'Sodium Hyaluronate', 'Glycerin') if _has(text, fold(name))]
    return 'INCI có: ' + ', '.join(named[:3]) + '.' if named else 'Đã có INCI trong catalog để đối chiếu.'


def _recommend(context: dict, profile: dict, message: str, recent: list[dict]) -> dict:
    if not profile.get('skin_type'):
        return {'text': 'Mình chưa có thông tin loại da của bạn trong cuộc tư vấn này. Bạn thuộc loại da nào và đang muốn cải thiện vấn đề gì để mình chọn sản phẩm phù hợp?', 'cards': []}
    count = requested_count(message, recent)
    category = context.get('category')
    # The BFF resolves names against the brand registry before limiting candidate
    # IDs. Keep compatibility with older BFFs by matching available brand labels.
    brands = context.get('requested_brands') or list(dict.fromkeys(
        p.get('brand') for p in context.get('products') or []
        if isinstance(p, dict) and p.get('brand') and _has(message, fold(p['brand']))))
    brand_keys = {fold(b) for b in brands}
    avoids = set().union(*(avoid_terms(v) for v in profile.get('avoid_ingredients') or []))
    budget = profile.get('budget_max')
    picked, missing = [], 0
    for product in context.get('products') or []:
        if not isinstance(product, dict) or not product.get('in_stock') or not product.get('id'):
            continue
        if brand_keys and fold(product.get('brand')) not in brand_keys:
            continue
        # Match the leaf, not a word appearing in a hair/cosmetic description or an inferred benefit.
        leaf = str(product.get('category') or '').split('->')[-1]
        if category and fold(leaf) != fold(category):
            continue
        price = product.get('price')
        if not isinstance(price, (int, float)) or price <= 0 or (budget and price > budget):
            continue
        inci = product.get('ingredients_text') or ''
        if avoids and not product.get('ingredients_verified'):
            missing += 1
            continue
        if any(_has(inci, avoid) for avoid in avoids):
            continue
        wanted, offered = fold(profile.get('skin_type')), fold(product.get('skin_type'))
        if ('dau' in wanted and offered == 'da kho') or ('kho' in wanted and offered in {'da dau', 'da dau hon hop dau'}):
            continue
        picked.append(product)
    # Prefer matching skin labels, then declared soothing/hydrating ingredients for inflamed/sensitive skin.
    def rank(p):
        same = int(bool(fold(profile.get('skin_type')) and fold(profile['skin_type']) in fold(p.get('skin_type'))))
        calming = sum(_has(p.get('ingredients_text', ''), t) for t in ('panthenol', 'centella asiatica extract', 'allantoin'))
        return (-same, -calming)
    picked.sort(key=rank)
    chosen = picked[:count]
    group = category.split('/')[0].strip().lower() if category else 'sản phẩm'
    if brands:
        group += ' của ' + ', '.join(brands)
    if len(chosen) == count:
        intro = f'Mình gợi ý {count} {group} để bạn tham khảo theo thông tin đã cung cấp.'
    else:
        intro = f'Mình xác minh được {len(chosen)}/{count} {group} đáp ứng điều kiện trong dữ liệu hiện có; chưa đủ để đưa {count} lựa chọn.'
    if context.get('unavailable'):
        intro = 'Mình chưa kiểm tra được catalog đang hiển thị tại cửa hàng; bạn thử lại sau nhé.'
    lines = [intro, _profile_text(profile)]
    for idx, product in enumerate(chosen, 1):
        lines.append(f"{idx}. **{product['name']}** (SKU {product['id']}) — {_money(product['price'])}. {_ingredients(product)}")
    if missing:
        lines.append(f'Có {missing} sản phẩm thiếu INCI, nên mình chưa dùng chúng để xác nhận điều kiện tránh thành phần.')
    if not context.get('complete', True):
        lines.append('Danh sách catalog kiểm tra được còn giới hạn; mình không kết luận cửa hàng chỉ có từng này sản phẩm.')
    if chosen:
        lines.append('Đây là đối chiếu dữ liệu catalog, chưa bảo đảm sản phẩm không gây kích ứng cho từng người; bạn kiểm tra nhãn thực tế trước khi dùng.')
    return {'text': '\n\n'.join(v for v in lines if v), 'cards': [_card(p) for p in chosen]}


def _product(context: dict, profile: dict) -> dict:
    pid = str(context.get('requested_id') or '')
    product = next((p for p in context.get('products') or [] if str(p.get('id')) == pid), None)
    if not product:
        return {'text': f'Mình chưa xác minh được sản phẩm mã {pid} đang hiển thị tại cửa hàng. Bạn kiểm tra lại mã hoặc gửi nhãn sản phẩm nhé.', 'cards': []}
    lines = [f"**{product['name']}** (SKU {pid}), giá {_money(product['price'])}."]
    if product.get('ingredients_verified'):
        # The actual label text, not the graph's active-count or inferred benefits.
        lines.append('INCI đang lưu trong catalog: ' + product['ingredients_text'])
    else:
        lines.append(_ingredients(product))
    if product.get('usage'):
        lines.append('Hướng dẫn từ catalog: ' + product['usage'])
    is_hair = bool(re.search(r'\b(toc|hair)\b', fold(product.get('category', '') + ' ' + product['name'])))
    if is_hair:
        lines.append('Để đánh giá độ phù hợp, tóc bạn đang khô xơ, hư tổn do uốn/nhuộm hay có nhu cầu nào khác? Mình chưa có dữ liệu tình trạng tóc của bạn.')
    elif profile.get('skin_type'):
        lines.append(_profile_text(profile))
        if profile.get('budget_max') and product['price'] > profile['budget_max']:
            lines.append('Giá sản phẩm vượt ngân sách tối đa bạn đã nêu.')
        avoids = set().union(*(avoid_terms(v) for v in profile.get('avoid_ingredients') or []))
        hits = [v for v in profile.get('avoid_ingredients') or [] if any(_has(product.get('ingredients_text', ''), a) for a in avoid_terms(v))]
        if hits:
            lines.append('INCI có thành phần bạn muốn tránh: ' + ', '.join(hits) + '; mình không đề xuất sản phẩm này cho điều kiện bạn đã nêu.')
        elif avoids and product.get('ingredients_verified'):
            lines.append('Không thấy tên thành phần cần tránh trong INCI đang lưu; bạn vẫn cần đối chiếu nhãn thực tế. Nhãn dành cho da nhạy cảm không bảo đảm không gây kích ứng.')
        lines.append('Chưa đủ căn cứ để khẳng định chắc chắn phù hợp hoặc điều trị vấn đề da của bạn; không suy công dụng mới từ một thành phần riêng lẻ.')
    else:
        lines.append('Bạn cho mình biết loại da và vấn đề đang quan tâm để đánh giá độ phù hợp nhé; hiện mình chưa có thông tin da của bạn.')
    return {'text': '\n\n'.join(lines), 'cards': [_card(product)]}


def _cart(ctx: Any) -> dict:
    cart = ctx.cart_snapshot
    if not cart:
        return {'text': 'Giỏ hàng của bạn hiện đang trống nên chưa có sản phẩm để phân tích hoặc kiểm tra xung đột hoạt chất.', 'cards': []}
    lines = ['Giỏ hàng hiện tại của bạn:']
    for row in cart:
        lines.append(f"- {row['name']} (SKU {row['id']}) × {row['qty']}, đơn giá {_money(row['unit_price'])}.")
    from .tools import _graph
    ids = [row['id'] for row in cart]
    result = _graph(ctx, 'check_conflicts', {'product_ids': ids[:6]}) if len(ids)>1 else {'pairs': []}
    if result.get('error') or result.get('degraded'):
        lines.append('Dịch vụ đối chiếu hoạt chất chưa đủ dữ liệu; mình chưa thể kết luận các món dùng chung an toàn.')
    else:
        for pair in result.get('pairs') or []:
            lines.append(f"- {pair.get('a', '')} + {pair.get('b', '')}: {pair.get('advice', '')} (mức {pair.get('severity', 'chưa xác định')}, bằng chứng {pair.get('evidence', 'chưa rõ')}).")
        if not result.get('pairs'):
            lines.append('Chưa thấy cặp xung đột trong dữ liệu kiểm tra được; điều này không bảo đảm tuyệt đối an toàn.')
    if len(ids)>6:
        lines.append('Lượt này đối chiếu 6 món đầu; chưa kết luận về các cặp liên quan những món còn lại.')
    return {'text': '\n'.join(lines), 'cards': []}


def reply(ctx: Any, message: str, recent: list[dict]) -> dict | None:
    words = fold(message)
    if is_greeting(message):
        return {'text': 'Syna chào bạn! Bạn cần mình hỗ trợ gì hôm nay?', 'cards': []}
    catalog = getattr(ctx, 'catalog_context', {}) or {}
    support = getattr(ctx, 'verified_support', {}) or {}
    # A combined purchase request must continue through the commerce agent, not be swallowed here.
    mutation = bool(re.search(r'\b(them vao gio|dat hang|thanh toan|mua ngay|bo khoi gio|xoa khoi gio)\b', words))
    if support.get('answer') and not mutation:
        return {'text': support['answer'], 'cards': []}
    if re.search(r'\bho so\b', words) and re.search(r'\b(loai da|van de|ngan sach|dang luu)\b', words) and not re.search(r'\b(goi y|tim|chon)\b', words):
        text = _profile_text(ctx.skin_profile)
        return {'text': text or 'Mình chưa có hồ sơ da được lưu của bạn. Bạn có thể hoàn thành khảo sát hoặc mô tả da trong chat.', 'cards': []}
    scan = getattr(ctx, 'scanned_product', {}) or {}
    if re.search(r'\b(anh|nhan|vua chup|vua quet)\b', words) and 'alcohol denat' in words:
        names = scan.get('ingredients') or []
        if not names:
            return {'text': 'Mình chưa có bản đọc thành phần hợp lệ từ ảnh này. Bạn gửi ảnh INCI rõ hơn hoặc dán danh sách thành phần để mình kiểm tra Alcohol Denat. nhé.', 'cards': []}
        found = any(_has(name, 'alcohol denat') for name in names)
        text = 'Có Alcohol Denat. trong phần INCI vừa đọc.' if found else 'Không thấy Alcohol Denat. trong phần INCI vừa đọc; mình không đồng nhất Cetyl Alcohol với Alcohol Denat.'
        return {'text': text + ' Kết luận chỉ áp dụng cho phần chữ đã đọc, không tự điền chữ bị thiếu.', 'cards': []}
    if catalog.get('source') != 'storefront' or mutation:
        return None
    profile = effective_profile(ctx.skin_profile, message, recent)
    if catalog.get('kind') == 'recommend':
        return _recommend(catalog, profile, message, recent)
    if catalog.get('kind') == 'product':
        return _product(catalog, profile)
    if catalog.get('kind') == 'cart':
        return _cart(ctx)
    return None
