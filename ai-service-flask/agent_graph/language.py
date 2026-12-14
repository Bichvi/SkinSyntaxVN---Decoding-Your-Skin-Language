"""Reply-language detection. Leaf module: imports nothing from the rest of the package."""
from __future__ import annotations

import re

_VI_LETTERS = re.compile(
    r'[àáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ]', re.IGNORECASE)

# Common English words only; Vietnamese chat loanwords (shop, serum, toner, ok, budget, sale, ship, size, combo, review) are excluded.
_ENGLISH_WORDS = frozenset('''
i im my me the a an is are am do does can could would should what which how where when for with under below
and or to of in on have has need want please you your it this that about any some much good best
recommend suggest skin oily dry sensitive combination acne prone scars spots products product
moisturizer sunscreen cleanser
'''.split())


def is_english(text: str) -> bool:
    """True only when the message is clearly English: no Vietnamese letters, enough common English words."""
    text = str(text or '')
    if _VI_LETTERS.search(text):
        return False
    tokens = re.findall(r"[a-z]+", text.lower().replace("'", ''))
    if not tokens:
        return False
    hits = sum(t in _ENGLISH_WORDS for t in tokens)
    return hits >= 2 and hits * 2 >= len(tokens)
