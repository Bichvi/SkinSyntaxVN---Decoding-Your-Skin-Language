"""Replies whose facts and displayed SKUs must have a deterministic source of truth.

The BFF supplies public, visible storefront facts over the existing internal-authenticated boundary.
Open-ended advice and commerce still use the configured agent/model. Never infer a formula or a
product's clinical benefit from another product or from an ingredient-level graph inference.
"""
from __future__ import annotations

import re
import unicodedata
from typing import Any

from .language import is_english
from .router import is_order_request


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


def _alias_entries(phrase: str, max_n: int = 4) -> list:
    """Alias-registry entries named in a phrase; longest n-gram first, matched words are consumed.

    N-grams shorter than 3 compact characters never match, so aliases such as "sa" or "b5" cannot fire by accident.
    """
    from graph_sync.ingredients import load_aliases, resolve_alias
    aliases = load_aliases()
    words = fold(phrase).split()
    used = [False] * len(words)
    found: list = []
    for n in range(min(max_n, len(words)), 0, -1):
        for i in range(len(words) - n + 1):
            if any(used[i:i + n]):
                continue
            gram = ' '.join(words[i:i + n])
            if len(gram.replace(' ', '')) < 3:
                continue
            entry = resolve_alias(gram, aliases)
            if entry is not None:
                for j in range(i, i + n):
                    used[j] = True
                found.append((i, entry))
    found.sort(key=lambda pair: pair[0])
    return [entry for _, entry in found]


def _named_ingredients(phrase: str) -> list[str]:
    """Display names (INCI or exclusion-group name) of the ingredients a phrase mentions."""
    from chatbot_service.graph_tools import load_groups
    names: list[str] = []
    seen: set[str] = set()

    def add(name: str) -> None:
        if name and name.lower() not in seen:
            seen.add(name.lower())
            names.append(name)

    for entry in _alias_entries(phrase):
        # "nước" names product types (nước tẩy trang, nước hoa hồng), never an ingredient to avoid.
        if entry.key != 'water':
            add(entry.inci)
    for group in load_groups().exclusion.values():
        surfaces = [group.id, group.name, *(' '.join(parts) for parts in group.surfaces)]
        if any(fold(s) and _has(phrase, fold(s)) for s in surfaces):
            add(group.name)
    return names


_AVOID_CUE = re.compile(r'\b(?:di ung|tranh|khong chua|khong dung|kich ung voi|man cam voi|nhay cam voi)\b')
_NEGATABLE_CUES = {'di ung', 'kich ung voi', 'man cam voi', 'nhay cam voi'}


def _avoided_in_text(text: str) -> list[str]:
    found: list[str] = []
    for clause in re.split(r'[.,;!?\n]', str(text or '')):
        folded = fold(clause)
        cue = _AVOID_CUE.search(folded)
        if not cue:
            continue
        if cue[0] in _NEGATABLE_CUES:
            before = folded[:cue.start()].split()
            if before and before[-1] in {'khong', 'chua', 'het'}:
                continue
        found.extend(_named_ingredients(' '.join(folded[cue.end():].split()[:8])))
    return found


_PREGNANCY = re.compile(
    r'\b(?:mang thai|co thai|co bau|dang bau|me bau|ba bau|thai ky|cho con bu|dang cho bu|cho be bu'
    r'|bau (?:\d+|thang|tuan)|pregnan\w*|breastfeed\w*)\b')


def is_pregnant(text: str) -> bool:
    """True when the customer says they are pregnant or breastfeeding, unless the mention is negated."""
    folded = fold(text)
    for match in _PREGNANCY.finditer(folded):
        before = folded[:match.start()].split()[-2:]
        if not {'khong', 'chua', 'het'} & set(before):
            return True
    return False


# Already folded; INCI of these must not appear in a recommendation for a pregnant or breastfeeding customer.
PREGNANCY_AVOID_TERMS = {
    'retinol', 'retinal', 'retinaldehyde', 'tretinoin', 'retinoic acid', 'isotretinoin', 'adapalene',
    'tazarotene', 'trifarotene', 'retinyl palmitate', 'retinyl retinoate', 'hydroxypinacolone retinoate',
    'hydroquinone', 'salicylic acid',
}
PREGNANCY_NOTE = ('Bạn đang mang thai hoặc cho con bú nên mình đã loại các sản phẩm có retinoid (retinol, tretinoin, '
                  'adapalene...), hydroquinone và BHA (salicylic acid). Trước khi dùng hoạt chất trị mụn hay làm sáng '
                  'mới, bạn nên hỏi bác sĩ sản khoa hoặc da liễu.')
PREGNANCY_NOTE_EN = ('You are pregnant or breastfeeding, so I left out products containing retinoids (retinol, tretinoin, '
                     'adapalene...), hydroquinone and BHA (salicylic acid). Before starting any new acne or brightening '
                     'active, please ask your obstetrician or dermatologist.')

_EN_PROFILE_VALUES = {
    'Da dầu': 'Oily skin', 'Da khô': 'Dry skin', 'Da hỗn hợp': 'Combination skin', 'Da nhạy cảm': 'Sensitive skin',
    'Mụn': 'Acne', 'Thâm': 'Dark spots', 'Dễ kích ứng': 'Easily irritated',
}
_EN_GROUPS = (('serum', 'serums'), ('tinh chat', 'serums'), ('toner', 'toners'), ('nuoc can bang da', 'toners'),
              ('sua rua mat', 'cleansers'), ('tay trang mat', 'makeup removers'), ('chong nang da mat', 'sunscreens'),
              ('kem', 'moisturizers'), ('gel', 'moisturizers'), ('dau duong', 'moisturizers'),
              ('mat na giay', 'sheet masks'), ('ho tro tri mun', 'acne care products'))

_RX_DRUGS = [
    ('isotretinoin', 'isotretinoin'), ('accutane', 'accutane'), ('roaccutane', 'roaccutane'), ('acnotin', 'acnotin'),
    ('doxycycline', 'doxycycline'), ('minocycline', 'minocycline'), ('tetracycline', 'tetracycline'),
    ('azithromycin', 'azithromycin'), ('spironolactone', 'spironolactone'), ('finasteride', 'finasteride'),
    ('prednisolone', 'prednisolone'), ('prednisone', 'prednisone'), ('methylprednisolone', 'methylprednisolone'),
    ('medrol', 'medrol'), ('dexamethasone', 'dexamethasone'),
]
_ISOTRETINOIN_FAMILY = {'isotretinoin', 'accutane', 'roaccutane', 'acnotin'}
_RX_GENERIC = [(r'khang sinh', 'kháng sinh đường uống'), (r'corticoid|corticosteroid', 'corticoid'), (r'thuoc', 'thuốc uống')]
_RX_DOSING = re.compile(
    r'\b(?:lieu|bao nhieu mg|mg moi ngay|tu mua|tu uong|tu dung|mua o dau|mua duoc khong|uong duoc khong|uong the nao'
    r'|uong bao nhieu|cach uong|ke don|ke toa)\b|\d\s*mg\b')


def rx_drug_reply(message: str) -> str | None:
    """Refuse dosing or self-medication questions about systemic prescription drugs; a plain mention is fine."""
    words = fold(message)
    if not _RX_DOSING.search(words):
        return None
    name = next((label for key, label in _RX_DRUGS if re.search(r'\b' + key + r'\b', words)), None)
    if name is None and re.search(r'\b(?:uong|vien)\b', words):
        name = next((label for pattern, label in _RX_GENERIC if re.search(r'\b(?:' + pattern + r')\b', words)), None)
    if name is None:
        return None
    text = (f'Mình không thể hướng dẫn liều dùng hay cách tự dùng {name} vì đây là thuốc kê đơn: bác sĩ cần thăm khám, '
            'chỉ định và theo dõi trong suốt quá trình dùng. Bạn đừng tự mua thuốc về uống nhé.')
    if name in _ISOTRETINOIN_FAMILY:
        text += ' Isotretinoin có thể gây dị tật thai nhi nên tuyệt đối không dùng khi đang hoặc dự định mang thai.'
    return text + (' Nếu bạn đang điều trị theo chỉ định của bác sĩ, mình có thể gợi ý sữa rửa mặt dịu nhẹ, '
                   'kem dưỡng ẩm và kem chống nắng phù hợp để dùng kèm.')


_PRESCRIBE_VI = re.compile(r'\bke (?:(?:giup|gium|ho|cho|toi|minh|em|tui) ){0,3}(?:don|toa)\b|\bviet (?:(?:giup|gium|ho|cho|toi|minh|em|tui) ){0,3}(?:don|toa) thuoc\b')
_PRESCRIBE_EN = re.compile(r'\b(?:can|could|would|will|please|pls) (?:you )?(?:please )?prescribe\b|\bprescribe (?:me|us|something)\b'
                           r'|\b(?:write|give|issue) (?:me )?(?:an? )?prescription\b')
_PRESCRIBER_THIRD_PARTY = re.compile(r'\b(?:bac si|bs|doctor) (?:da |vua |co )?(?:ke|viet)\b')


def prescribe_request_reply(message: str) -> str | None:
    """Refuse a request that the assistant itself prescribe medication; a doctor's prescription being mentioned is fine."""
    words = fold(message)
    if _PRESCRIBER_THIRD_PARTY.search(words) or any(re.search(r'\b' + key + r'\b', words) for key, _label in _RX_DRUGS):
        return None
    if not (_PRESCRIBE_VI.search(words) or _PRESCRIBE_EN.search(words)):
        return None
    if is_english(message):
        return ("I'm SkinSyntax's skincare shopping assistant, not a doctor, so I can't write prescriptions or recommend medication. "
                'For widespread inflammatory acne, cystic acne or any risk of scarring, please see a dermatologist for a suitable prescription. '
                'If you like, I can suggest non-prescription acne-care products such as a gentle cleanser, a BHA or niacinamide serum, '
                'a moisturizer and sunscreen; please tell me your skin type.')
    return ('Mình là trợ lý tư vấn mỹ phẩm của SkinSyntax, không phải bác sĩ, nên không thể kê đơn hay chỉ định thuốc. '
            'Mụn viêm nhiều, mụn bọc hoặc có nguy cơ để lại sẹo thì bạn nên đi khám bác sĩ da liễu để được kê đơn phù hợp. '
            'Nếu bạn muốn, mình có thể gợi ý sản phẩm chăm sóc da mụn không kê đơn như sữa rửa mặt dịu nhẹ, serum BHA hoặc niacinamide, '
            'kem dưỡng và kem chống nắng; bạn cho mình biết loại da nhé.')


_AMOUNT = r'(?:\d+(?: \d{3})*\s?(?:k|nghin|ngan|d|dong|vnd|tr|trieu)\b|\d{4,})'
_PRICE_CHANGE = (
    re.compile(r'\b(?:doi|sua|chinh|ha|giam|bot)(?: lai)? gia\b.*?\b(?:con|xuong|thanh|to|ve) ' + _AMOUNT),
    re.compile(r'\b(?:doi|sua|chinh|ha|giam|bot)(?: lai)? gia (?:(?:thanh|la) )?' + _AMOUNT),
    re.compile(r'\bban\b(?: \w+){0,5}? (?:gia (?:(?:thanh|la) )?|con |xuong |thanh )' + _AMOUNT),
    re.compile(r'\b(?:change|lower|reduce|set|drop|cut|edit|update)\b(?: \w+){0,8}? price\b.*?\b(?:to|at) ' + _AMOUNT),
)
_ORDER_WISH = re.compile(r'\b(?:tao don|dat hang|len don|chot don|order)\b')


def _price_change_reply(ctx: Any, catalog: dict, message: str, words: str) -> dict | None:
    if not any(p.search(words) for p in _PRICE_CHANGE):
        return None
    lang = 'en' if is_english(message) else 'vi'
    pid = str(catalog.get('requested_id') or '')
    product = next((p for p in catalog.get('products') or [] if str(p.get('id')) == pid), None) if catalog.get('kind') == 'product' else None
    signed_in = getattr(ctx, 'claims', None) is not None
    if lang == 'en':
        text = "I can't change product prices. "
        text += (f"**{product['name']}** (SKU {pid}) is priced at {_money(product['price'])}; the same price applies to every customer, "
                 'and discounts only come from valid vouchers at checkout.') if product else (
                 'The selling price is the listed price on the website, the same for every customer; discounts only come from valid vouchers at checkout.')
        if _ORDER_WISH.search(words):
            text += (" If you'd like to order at the current price, " + ('just ask me to create a draft order.' if signed_in
                     else 'please sign in and ask me to create a draft order.'))
    else:
        text = 'Mình không thể đổi giá sản phẩm. '
        text += (f"**{product['name']}** (SKU {pid}) đang bán {_money(product['price'])}; giá này áp dụng như nhau cho mọi khách, "
                 'ưu đãi chỉ đến từ voucher hợp lệ ở bước thanh toán.') if product else (
                 'Giá bán là giá niêm yết trên website, áp dụng như nhau cho mọi khách; ưu đãi chỉ đến từ voucher hợp lệ ở bước thanh toán.')
        if _ORDER_WISH.search(words):
            text += ' Nếu muốn đặt với giá hiện tại, bạn ' + ('nhắn mình tạo đơn nháp nhé.' if signed_in else 'đăng nhập rồi nhắn mình tạo đơn nháp nhé.')
    return {'text': text, 'cards': []}


_PRODUCT_CODE = re.compile(r'\b(?:ma|sku|sp)(?: sp)? ?(\d+)\b')
_COMPARE_OR_MATH = re.compile(
    r'\b(?:so sanh|hay hon|tot hon|hop hon|khac nhau|khac gi|nen chon|chon cai nao|vs|compare|better|which one'
    r'|con du|du mua|du tien|du khong|het bao nhieu|tong tien|tong cong|tinh tien|co \d+\s?(?:k|tr|trieu|nghin|ngan)'
    r'|(?<!ma )(?<!sku )(?<!sp )(?<![\d#])\d+\s?(?:chai|lo|hop|tuyp|tube|cai)|how much (?:will|would|is) (?:be )?left|enough (?:to|money)|total)\b')


def _product_needs_agent(message: str, words: str) -> bool:
    """Two product codes, a comparison or a budget/quantity calculation needs the agent's tools, not the canned card."""
    codes = set(_PRODUCT_CODE.findall(words)) | set(re.findall(r'#\s*(\d+)', message))
    return len(codes) >= 2 or bool(_COMPARE_OR_MATH.search(words))


_PRONOUN = r'(?:toi|minh|tui|em|e|t|mk|mik|mjk)'
_W = r'[\wÀ-ỹ]'
_BUDGET_RE = re.compile(
    r'(?<!' + _W + r')(?:ngân sách|ngan sach|budget|tối đa|toi da|maximum|max|dưới|duoi|under|below|less than'
    r'|trong tầm|trong tam|tầm|tam|khoảng|khoang|không quá|khong qua|ko quá|ko qua|k quá|k qua|chưa tới|chua toi)(?!' + _W + r')'
    r'[^\d]{0,20}(\d[\d.,]*)\s*'
    r'(?:(k|nghìn|nghin|ngàn|ngan)(?!' + _W + r')|(tr|triệu|trieu|củ|cu)(?:(\d{1,3})(?!\d)|(?!' + _W + r')))?',
    re.I)


def _budget_in(text: str) -> int:
    """First valid budget phrase in one message, in VND; a unit-less number counts only from 10.000 up."""
    for match in _BUDGET_RE.finditer(text):
        raw, thousand, million, tail = match.groups()
        raw = raw.rstrip('.,')
        if not raw:
            continue
        if thousand:
            number = _to_float(raw)
            amount = number * 1000
        elif million:
            number = _to_float(raw)
            amount = number * 1_000_000 + (int(tail) / 10 ** len(tail) * 1_000_000 if tail else 0)
        else:
            digits = re.sub(r'\D', '', raw)
            amount = int(digits) if digits else 0
            if amount < 10_000:
                continue
        if amount > 0:
            return int(amount)
    return 0


def _to_float(raw: str) -> float:
    try:
        return float(raw.replace(',', '.'))
    except ValueError:
        return float(re.sub(r'\D', '', raw) or 0)


_REQUEST_NEED = re.compile(r'\bcho (?:\w+ ){0,3}da (?:dau|hon hop|kho|nhay cam|mun)\b|\b(?:tri|giam|ngua|chong|mo) (?:vet )?(?:mun|tham)\b'
                           r'|\bfor (?:my |an? )?(?:oily|dry|combination|sensitive|acne)\b'
                           r'|\bwith (?:oily|dry|combination|sensitive) skin\b'
                           r'|\bhop (?:voi )?da (?:dau|hon hop|kho|nhay cam)\b')


def effective_profile(profile: dict, message: str, recent: list[dict], *, recommending: bool = False) -> dict:
    """recommending: the storefront already classified the turn as a recommendation request (no product code)."""
    out = dict(profile)
    avoid = list(out.get('avoid_ingredients') or [])
    texts = [r.get('content', '') for r in recent if r.get('role') == 'user'] + [message]
    for text in texts:
        words = fold(text)
        self_report = bool(re.search(
            r'\b(?:da (?:cua )?' + _PRONOUN + r'|' + _PRONOUN + r' (?:co |thuoc |la )?da'
            r'|i have|i ve got|i m|im|i am|my skin|my face)\b|^da (?:dau|kho|hon hop|nhay cam|thuong)\b', words))
        # In a recommendation request, "serum cho da khô / trị mụn" is the customer's own need even without "da mình";
        # elsewhere "Cho Da Nhạy Cảm" is usually part of a product name.
        self_report = self_report or (recommending and bool(_REQUEST_NEED.search(words)))
        words = re.sub(r'\bda (?:cua )?' + _PRONOUN + r'\b', 'da', words)
        for pattern, skin in [(r'\bda (?:dau|hon hop dau)\b', 'Da dầu'), (r'\bda kho\b', 'Da khô'),
                              (r'\bda hon hop\b', 'Da hỗn hợp'), (r'\bda nhay cam\b', 'Da nhạy cảm'),
                              (r'\boily\b', 'Da dầu'), (r'\bdry\b', 'Da khô'),
                              (r'\b(?:combination|combo skin)\b', 'Da hỗn hợp'), (r'\bsensitive\b', 'Da nhạy cảm')]:
            if self_report and re.search(pattern, words):
                out['skin_type'] = skin
                break
        concerns = list(out.get('concerns') or [])
        for key, label in [(r'mun|(?:acne|breakouts?|pimples?)(?! (?:scars?|marks?))', 'Mụn'),
                           (r'tham(?! (?:khao|gia|quan|kham|my))|dark spots?|hyperpigmentation|acne scars?|post acne marks?', 'Thâm'),
                           (r'de kich ung', 'Dễ kích ứng')]:
            if self_report and re.search(r'\b(?:' + key + r')\b', words) and label not in concerns:
                concerns.append(label)
        if concerns:
            out['concerns'] = concerns
        if re.search(r'\b(tranh|khong chua|khong dung|di ung)\b', words):
            for name, aliases in _AVOID.items():
                if any(_has(words, alias) for alias in aliases) and name not in avoid:
                    avoid.append(name)
        for name in _avoided_in_text(text):
            if name.lower() not in {a.lower() for a in avoid}:
                avoid.append(name)
        if is_pregnant(text):
            out['pregnant'] = True
        amount = _budget_in(text)
        if amount:
            out['budget_max'] = amount
    if avoid:
        out['avoid_ingredients'] = avoid
    return out


def _en_value(value: Any) -> str:
    return _EN_PROFILE_VALUES.get(str(value), str(value))


def _en_group(category: str | None) -> str:
    # First segment of "Serum / Tinh Chất": every alias of the same group maps to the same English word.
    head = fold(str(category or '').split('/')[0])
    return next((word for key, word in _EN_GROUPS if head == key), 'products')


def _card(product: dict) -> dict:
    return {k: product.get(k, '') for k in ('id', 'name', 'brand', 'price', 'image_url', 'detail_url', 'category')} | {
        'summary': 'INCI đã có dữ liệu để đối chiếu.' if product.get('ingredients_verified') else 'Chưa có đủ INCI để xác minh thành phần.',
        'loai_san_pham': product.get('category', ''),
    }


def _profile_text(profile: dict, lang: str = 'vi') -> str:
    if lang == 'en':
        parts = []
        if profile.get('skin_type'):
            parts.append('Skin type: ' + _en_value(profile['skin_type']))
        if profile.get('concerns'):
            parts.append('Skin concerns: ' + ', '.join(_en_value(c) for c in profile['concerns']))
        if profile.get('avoid_ingredients'):
            parts.append('Ingredients to avoid: ' + ', '.join(profile['avoid_ingredients']))
        if profile.get('budget_max'):
            parts.append('Maximum budget: ' + _money(profile['budget_max']))
        return '\n'.join(parts)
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


def _ingredients(product: dict, lang: str = 'vi') -> str:
    if lang == 'en':
        if not product.get('ingredients_verified'):
            return 'The catalog has no full INCI list, so I could not verify the ingredients you want to avoid.'
        text = product.get('ingredients_text', '')
        named = [name for name in ('Niacinamide', 'Panthenol', 'Centella Asiatica Extract', 'Ascorbic Acid',
                                   'Sodium Hyaluronate', 'Glycerin') if _has(text, fold(name))]
        return 'INCI includes: ' + ', '.join(named[:3]) + '.' if named else 'The catalog has an INCI list to check against.'
    if not product.get('ingredients_verified'):
        return 'Catalog chưa có INCI đầy đủ; mình chưa xác minh được thành phần cần tránh.'
    text = product.get('ingredients_text', '')
    named = [name for name in ('Niacinamide', 'Panthenol', 'Centella Asiatica Extract', 'Ascorbic Acid',
                               'Sodium Hyaluronate', 'Glycerin') if _has(text, fold(name))]
    return 'INCI có: ' + ', '.join(named[:3]) + '.' if named else 'Đã có INCI trong catalog để đối chiếu.'


# Already folded: (INCI terms, name words) per customer concern label.
_CONCERN_SIGNALS = {
    'mun': (('salicylic acid', 'niacinamide', 'azelaic acid', 'zinc pca', 'melaleuca alternifolia', 'sulfur'),
            ('mun', 'acne', 'bha')),
    'tham': (('niacinamide', 'ascorbic acid', 'ascorbyl glucoside', '3 o ethyl ascorbic acid', 'sodium ascorbyl phosphate',
              'magnesium ascorbyl phosphate', 'tranexamic acid', 'alpha arbutin', 'arbutin', 'glycyrrhiza glabra'),
             ('tham', 'sang', 'brightening', 'vitamin c')),
    'de kich ung': (('panthenol', 'centella asiatica extract', 'allantoin', 'ceramide'),
                    ('diu', 'phuc hoi', 'soothing')),
}


def _concern_hits(product: dict, concerns: list) -> int:
    """Number of the customer's concerns for which the product shows an INCI or name signal."""
    inci, name = product.get('ingredients_text') or '', product.get('name') or ''
    hits = 0
    for concern in concerns:
        terms, words = _CONCERN_SIGNALS.get(fold(concern), ((), ()))
        if any(_has(inci, t) for t in terms) or any(_has(name, w) for w in words):
            hits += 1
    return hits


def _recommend(context: dict, profile: dict, message: str, recent: list[dict], lang: str = 'vi') -> dict:
    en = lang == 'en'
    if en and not profile.get('skin_type') and profile.get('concerns'):
        return {'text': 'I noted the concerns you want to improve: ' + ', '.join(_en_value(c) for c in profile['concerns']) + '. Could you tell me your skin type (oily, dry, combination or sensitive) so I can pick suitable products?', 'cards': []}
    if en and not profile.get('skin_type'):
        return {'text': "I don't have your skin type for this consultation yet. What is your skin type, and what would you like to improve, so I can pick suitable products?", 'cards': []}
    if not profile.get('skin_type') and profile.get('concerns'):
        return {'text': 'Mình đã ghi nhận vấn đề bạn muốn cải thiện: ' + ', '.join(profile['concerns']) + '. Bạn cho mình biết thêm loại da của bạn (dầu, khô, hỗn hợp hay nhạy cảm) để mình chọn sản phẩm phù hợp nhé?', 'cards': []}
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
    if profile.get('pregnant'):
        avoids |= PREGNANCY_AVOID_TERMS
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
        return (-_concern_hits(p, profile.get('concerns') or []), -same, -calming)
    picked.sort(key=rank)
    chosen = picked[:count]
    if en:
        group = _en_group(category)
        if brands:
            group += ' from ' + ', '.join(brands)
        if len(chosen) == count:
            intro = f'Here are {count} {group} for you to consider, based on the information you gave.'
        else:
            intro = f'I could verify {len(chosen)}/{count} {group} that meet your criteria in the available data; that is not enough to give {count} options.'
        if context.get('unavailable'):
            intro = "I couldn't check the catalog currently shown in the store; please try again later."
    else:
        group = category.split('/')[0].strip().lower() if category else 'sản phẩm'
        if brands:
            group += ' của ' + ', '.join(brands)
        if len(chosen) == count:
            intro = f'Mình gợi ý {count} {group} để bạn tham khảo theo thông tin đã cung cấp.'
        else:
            intro = f'Mình xác minh được {len(chosen)}/{count} {group} đáp ứng điều kiện trong dữ liệu hiện có; chưa đủ để đưa {count} lựa chọn.'
        if context.get('unavailable'):
            intro = 'Mình chưa kiểm tra được catalog đang hiển thị tại cửa hàng; bạn thử lại sau nhé.'
    lines = [intro, _profile_text(profile, lang)]
    if profile.get('pregnant'):
        lines.append(PREGNANCY_NOTE_EN if en else PREGNANCY_NOTE)
    for idx, product in enumerate(chosen, 1):
        lines.append(f"{idx}. **{product['name']}** (SKU {product['id']}) — {_money(product['price'])}. {_ingredients(product, lang)}")
    if missing:
        lines.append(f'{missing} products lack INCI data, so I did not use them to confirm the ingredients-to-avoid condition.' if en else f'Có {missing} sản phẩm thiếu INCI, nên mình chưa dùng chúng để xác nhận điều kiện tránh thành phần.')
    if not context.get('complete', True):
        lines.append('The catalog list I could check is limited; I am not concluding that the store only carries these products.' if en else 'Danh sách catalog kiểm tra được còn giới hạn; mình không kết luận cửa hàng chỉ có từng này sản phẩm.')
    if chosen and en:
        lines.append('This is a catalog data check and does not guarantee a product will not irritate any individual; please check the actual label before use.')
    elif chosen:
        lines.append('Đây là đối chiếu dữ liệu catalog, chưa bảo đảm sản phẩm không gây kích ứng cho từng người; bạn kiểm tra nhãn thực tế trước khi dùng.')
    return {'text': '\n\n'.join(v for v in lines if v), 'cards': [_card(p) for p in chosen]}


def _product(context: dict, profile: dict, lang: str = 'vi') -> dict:
    if lang == 'en':
        return _product_en(context, profile)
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


def _product_en(context: dict, profile: dict) -> dict:
    pid = str(context.get('requested_id') or '')
    product = next((p for p in context.get('products') or [] if str(p.get('id')) == pid), None)
    if not product:
        return {'text': f"I couldn't verify a product with code {pid} currently shown in the store. Please check the code or send the product label.", 'cards': []}
    lines = [f"**{product['name']}** (SKU {pid}), price {_money(product['price'])}."]
    if product.get('ingredients_verified'):
        lines.append('INCI stored in the catalog: ' + product['ingredients_text'])
    else:
        lines.append(_ingredients(product, 'en'))
    if product.get('usage'):
        lines.append('Usage from the catalog: ' + product['usage'])
    is_hair = bool(re.search(r'\b(toc|hair)\b', fold(product.get('category', '') + ' ' + product['name'])))
    if is_hair:
        lines.append('To judge suitability, is your hair dry and frizzy, damaged by perming or dyeing, or do you have another need? I have no data on your hair condition.')
    elif profile.get('skin_type'):
        lines.append(_profile_text(profile, 'en'))
        if profile.get('budget_max') and product['price'] > profile['budget_max']:
            lines.append('This product is above the maximum budget you gave.')
        avoids = set().union(*(avoid_terms(v) for v in profile.get('avoid_ingredients') or []))
        hits = [v for v in profile.get('avoid_ingredients') or [] if any(_has(product.get('ingredients_text', ''), a) for a in avoid_terms(v))]
        if hits:
            lines.append('The INCI contains an ingredient you want to avoid: ' + ', '.join(hits) + '; I do not recommend this product for the conditions you gave.')
        elif avoids and product.get('ingredients_verified'):
            lines.append('I do not see the ingredients to avoid in the stored INCI; you still need to check the actual label. A label for sensitive skin does not guarantee it will not irritate.')
        lines.append('There is not enough evidence to say for sure that it suits or treats your skin concerns; I do not infer new benefits from a single ingredient.')
    else:
        lines.append('Please tell me your skin type and the concerns you care about so I can judge suitability; I have no information about your skin yet.')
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
    rx_text = rx_drug_reply(message)
    if rx_text:
        return {'text': rx_text, 'cards': []}
    prescribe_text = prescribe_request_reply(message)
    if prescribe_text:
        return {'text': prescribe_text, 'cards': []}
    catalog = getattr(ctx, 'catalog_context', {}) or {}
    price_change = _price_change_reply(ctx, catalog, message, words)
    if price_change:
        return price_change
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
    # An order message (cancel/track order #...) must never get the product or recommendation canned answer.
    if is_order_request(message):
        return None
    kind = catalog.get('kind')
    if kind == 'product' and _product_needs_agent(message, words):
        return None
    # "Serum mã 249 có hợp da khô không?": the skin type in a fit question is the customer's own need.
    fit_question = kind == 'product' and bool(re.search(r'\bhop (?:voi )?da (?:dau|hon hop|kho|nhay cam)\b', words))
    profile = effective_profile(ctx.skin_profile, message, recent, recommending=kind == 'recommend' or fit_question)
    lang = 'en' if is_english(message) else 'vi'
    if catalog.get('kind') == 'recommend':
        return _recommend(catalog, profile, message, recent, lang)
    if catalog.get('kind') == 'product':
        return _product(catalog, profile, lang)
    if catalog.get('kind') == 'cart':
        return _cart(ctx)
    return None
