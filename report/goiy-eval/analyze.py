# -*- coding: utf-8 -*-
"""
Phân tích thực nghiệm đánh giá trang "Dành cho bạn" (SkinSyntaxVN).

Đầu vào (cùng thư mục):
  profiles.json          24 hồ sơ da tổng hợp (make_profiles.py)
  catalog_snapshot.json  tập ứng viên routine + dữ liệu thành phần đầy đủ (export_catalog.php)
  results_system.json    kết quả hệ thống thật cho từng hồ sơ (run_system.php)

Đầu ra: results_labels.json, results_baselines.json, results_explanations.json, summary.json,
        RESULTS.md, fig_*.png

Mọi con số trong RESULTS.md / BAO_CAO_THUC_NGHIEM.md đều lấy từ summary.json do script này sinh ra.
Chạy: python analyze.py
"""
import json, os, re, sys, math, unicodedata, itertools
import numpy as np
from scipy import stats

HERE = os.path.dirname(os.path.abspath(__file__))
SEED = 20261128
N_RANDOM_REPS = 200
KS = (5, 10)
IMDB_M, IMDB_C = 21.0, 4.889


def P(name):
    return os.path.join(HERE, name)


def load(name):
    with open(P(name), encoding="utf-8") as f:
        return json.load(f)


# ----------------------------------------------------------------------------------------------
# Chuẩn hóa văn bản
# ----------------------------------------------------------------------------------------------
def norm(s):
    s = (s or "").lower().replace("đ", "d")
    s = unicodedata.normalize("NFKD", s)
    s = "".join(ch for ch in s if not unicodedata.combining(ch))
    s = re.sub(r"\s*-\s*", "-", s)  # "Bis -Ethylhexyl" -> "bis-ethylhexyl"
    s = re.sub(r"\s+", " ", s).strip()
    return s


def tokens_of(inci_norm):
    return [t.strip() for t in re.split(r"[,;\n•]", inci_norm) if t.strip()]


# ----------------------------------------------------------------------------------------------
# Bảng ánh xạ vấn đề da -> hoạt chất (ĐỘC LẬP với GoiYContentBased; xem relevance_rules.md)
# Mỗi nhóm là một regex trên bảng thành phần (INCI) đã chuẩn hóa (không dấu, chữ thường).
# ----------------------------------------------------------------------------------------------
ACTIVE_GROUPS = {
    "salicylic": r"salicylic acid|betaine salicylate|willow bark|salix alba|axit salicylic",
    "benzoyl_peroxide": r"benzoyl peroxide",
    "retinoid": r"\bretinol\b|\bretinal\b|retinaldehyde|retinyl (?:palmitate|acetate|propionate|linoleate)|hydroxypinacolone retinoate|tretinoin|adapalene|\bretinoid",
    "azelaic": r"azelaic acid|azeloyl|azeloglycine",
    "niacinamide": r"niacinamide|nicotinamide|vitamin b3",
    "tea_tree": r"melaleuca alternifolia|tea tree|tram tra",
    "sulfur": r"\bsulfur\b|\bsulphur\b",
    "zinc_pca": r"zinc pca",
    "aha": r"glycolic acid|lactic acid|mandelic acid|malic acid|tartaric acid",
    "vitamin_c": r"ascorb|vitamin c\b",
    "arbutin": r"arbutin",
    "tranexamic": r"tranexamic",
    "kojic": r"kojic",
    "licorice": r"glabridin|glycyrrh|licorice|cam thao",
    "butylresorcinol": r"butylresorcinol|thiamidol|phenylethyl resorcinol",
    "peptide": r"peptide|palmitoyl (?:tri|tetra|penta|hexa|oligo)|argireline|matrixyl",
    "bakuchiol": r"bakuchiol",
    "uv_filter": r"zinc oxide|titanium dioxide|tinosorb|bemotrizinol|bis-ethylhexyloxyphenol|methylene bis-benzotriazolyl|uvinul|ethylhexyl triazone|diethylamino hydroxybenzoyl|avobenzone|butyl methoxydibenzoylmethane|octocrylene|homosalate|octisalate|ethylhexyl salicylate|ethylhexyl methoxycinnamate|octinoxate|drometrizole|bisoctrizole|oxybenzone|benzophenone-3|terephthalylidene|ensulizole|phenylbenzimidazole sulfonic|ethylhexyl dimethyl paba|isoamyl p-methoxycinnamate",
    "ceramide": r"ceramide",
    "hyaluronic": r"hyaluron",
    "urea": "__TOKEN_urea__",
    "panthenol": r"panthenol|vitamin b5|pantothenic",
    "squalane": r"squalane|squalene",
    "shea": r"butyrospermum parkii|shea butter",
    "petrolatum": r"petrolatum|vaseline",
    "oat": r"avena sativa|colloidal oatmeal|oat kernel",
    "allantoin": r"allantoin",
}

CONCERN_ACTIVES = {
    "Mụn viêm, sưng đỏ": ["salicylic", "benzoyl_peroxide", "retinoid", "azelaic", "niacinamide", "tea_tree", "sulfur"],
    "Mụn ẩn, mụn đầu đen": ["salicylic", "retinoid", "azelaic", "aha", "benzoyl_peroxide", "niacinamide", "sulfur"],
    "Lỗ chân lông to": ["niacinamide", "salicylic", "retinoid", "aha", "zinc_pca"],
    "Thâm mụn, sạm nám, tàn nhang": ["niacinamide", "vitamin_c", "arbutin", "tranexamic", "azelaic", "kojic", "licorice",
                                     "butylresorcinol", "retinoid", "aha", "uv_filter"],
    "Lão hóa, nếp nhăn": ["retinoid", "vitamin_c", "peptide", "niacinamide", "bakuchiol", "uv_filter", "aha"],
    "Da khô căng, bong tróc": ["ceramide", "hyaluronic", "urea", "panthenol", "squalane", "shea", "petrolatum", "oat", "allantoin"],
}
# Thẻ vấn đề da do admin duyệt trên sản phẩm (van_de_da_keys), dùng làm bằng chứng "lỏng" khi kiểm lời giải thích
CONCERN_TAGS = {
    "Mụn viêm, sưng đỏ": ["mun"],
    "Mụn ẩn, mụn đầu đen": ["mun", "dau_thua"],
    "Lỗ chân lông to": ["lo_chan_long"],
    "Thâm mụn, sạm nám, tàn nhang": ["tham_mun", "nam_tan_nhang"],
    "Lão hóa, nếp nhăn": ["lao_hoa"],
    "Da khô căng, bong tróc": ["kho_da"],
}
GOAL_CONCERNS = {
    "Sạch mụn, giảm viêm": ["Mụn viêm, sưng đỏ", "Mụn ẩn, mụn đầu đen", "Lỗ chân lông to"],
    "Dưỡng sáng, mờ thâm nám": ["Thâm mụn, sạm nám, tàn nhang"],
    "Phục hồi màng bảo vệ da, cấp ẩm": ["Da khô căng, bong tróc"],
    "Chống lão hóa, trẻ hóa da": ["Lão hóa, nếp nhăn"],
}

# ----------------------------------------------------------------------------------------------
# Thành phần cần tránh (so trên INCI chuẩn hóa, theo từng token để tránh nhầm cồn béo)
# ----------------------------------------------------------------------------------------------
AVOID_RULES = {
    "alcohol": "__ALCOHOL__",
    "fragrance/parfum": r"\bfragrance\b|\bparfum\b|\bperfume\b",
    "paraben": r"paraben",
    "essential oil": r"essential oil|tinh dau|lavandula|lavender oil|citrus [a-z ]*(?:peel )?oil|mentha [a-z ]*oil|peppermint oil|eucalyptus [a-z ]*oil|melaleuca alternifolia[a-z ()]*oil|tea tree[a-z ()]*oil|rosmarinus officinalis[a-z ()]*oil|cymbopogon|geranium|ylang|bergamot|rosa damascena[a-z ()]*oil",
    "silicone": r"dimethicone|methicone|siloxane|silicone|dimethiconol",
    "sulfate (sls/sles)": r"(?:lauryl|laureth|coco|myreth)[ -]*(?:\d+ )?sulfate|\bsls\b|\bsles\b",
    "mineral oil": r"mineral oil|paraffinum liquidum|liquid paraffin|paraffin oil",
    "retinol": r"\bretinol\b|\bretinal\b|retinaldehyde|retinyl|tretinoin|adapalene|hydroxypinacolone retinoate|retinoic",
    "aha": r"glycolic acid|lactic acid|mandelic acid|malic acid|tartaric acid",
    "bha": r"salicylic acid|betaine salicylate|willow bark|salix alba",
}
FATTY_ALCOHOL = re.compile(r"(cetyl|cetearyl|stearyl|behenyl|myristyl|lauryl|benzyl|arachidyl|oleyl|lanolin|isostearyl|octyldodecyl|c\d+-\d+|caprylic|capric|hexyl|decyl|phenethyl|phenoxy|amyl|dichlorobenzyl|polyvinyl)\s*alcohol|(?:alcohol)\s*(?:derived|ester)")


def avoid_key(label):
    n = norm(label)
    if n in AVOID_RULES:
        return n
    for k in AVOID_RULES:
        if k in n or n in k:
            return k
    if n.startswith("alcohol") or "con" == n:
        return "alcohol"
    return None


def avoid_hit(label, inci_norm, toks):
    """Trả (có_vi_phạm, đủ_dữ_liệu)."""
    if not inci_norm:
        return False, False
    k = avoid_key(label)
    if k is None:
        return (norm(label) in inci_norm), True
    rule = AVOID_RULES[k]
    if rule == "__ALCOHOL__":
        for t in toks:
            t2 = re.sub(r"[()]", " ", t)
            t2 = re.sub(r"\s+", " ", t2).strip()
            if re.search(r"alcohol denat|denatured alcohol|sd alcohol|\bethanol\b|ethyl alcohol|isopropyl alcohol|\bcon (?:kho|bien tinh|etylic)", t2):
                return True, True
            if re.fullmatch(r"alcohol( \d+)?", t2):
                return True, True
        return False, True
    return (re.search(rule, inci_norm) is not None), True


# ----------------------------------------------------------------------------------------------
# Nhãn đúng
# ----------------------------------------------------------------------------------------------
LOAI_DA_TO_KEYS = {
    "da thuong/moi loai da": ["moi_loai_da"],
    "da dau/hon hop dau": ["da_dau"],
    "da nhay cam": ["da_nhay_cam"],
    "da mun": ["da_mun"],
    "da kho/hon hop kho": ["da_kho"],
}


def profile_skin_group(skin):
    s = norm(skin)
    if "dau" in s or "mun" in s:
        return "oily"
    if "kho" in s:
        return "dry"
    if "nhay cam" in s:
        return "sensitive"
    return "normal"


MATCH_KEYS = {"oily": {"da_dau", "da_mun"}, "dry": {"da_kho"}, "normal": {"moi_loai_da"}, "sensitive": {"da_nhay_cam"}}


def declared_skin(prod):
    keys = [k for k in (prod.get("loai_da_keys") or []) if k]
    if keys:
        return set(keys)
    return set(LOAI_DA_TO_KEYS.get(norm(prod.get("loai_da", "")), []))


def skin_status(group, declared):
    if not declared:
        return "unknown"
    if declared & MATCH_KEYS[group]:
        return "match"
    if "moi_loai_da" in declared:
        return "all"
    if group == "oily" and "da_kho" in declared and not (declared & {"da_dau", "da_mun"}):
        return "conflict"
    if group == "dry" and (declared & {"da_dau", "da_mun"}) and "da_kho" not in declared:
        return "conflict"
    return "other"


class ProductText:
    """Dữ liệu thành phần đã chuẩn hóa của một sản phẩm (tính một lần)."""

    def __init__(self, prod):
        self.p = prod
        self.inci = norm(prod.get("ingredients_full", ""))
        self.has_inci = bool(self.inci.strip())
        # Khi thiếu INCI, hoạt chất được dò thêm trên mô tả thành phần (thanh_phan); tránh/vi phạm thì không (không đủ dữ liệu)
        self.active_text = self.inci if self.has_inci else norm(prod.get("ingredients_text", "") + " " + prod.get("ingredients_clean", ""))
        self.toks = tokens_of(self.inci)
        self.declared = declared_skin(prod)

    def has_active(self, group):
        rx = ACTIVE_GROUPS[group]
        if rx == "__TOKEN_urea__":
            # "urea" đứng riêng là một token INCI (loại trừ diazolidinyl/imidazolidinyl urea là chất bảo quản)
            return any(re.fullmatch(r"urea(?: \(.*\))?", t.strip()) for t in tokens_of(self.active_text))
        return re.search(rx, self.active_text) is not None


def concern_hit(pt, concern):
    return [g for g in CONCERN_ACTIVES.get(concern, []) if pt.has_active(g)]


def label_product(profile, pt):
    """Trả dict nhãn cho cặp (hồ sơ, sản phẩm)."""
    p = pt.p
    group = profile_skin_group(profile["skin_type"])
    status = skin_status(group, pt.declared)
    viol = []
    unverifiable_avoid = False
    for a in profile.get("avoid_ingredients", []):
        hit, ok = avoid_hit(a, pt.inci, pt.toks)
        if not ok:
            unverifiable_avoid = True
        if hit:
            viol.append("avoid:" + avoid_key(a) if avoid_key(a) else "avoid:" + a)
    b = profile.get("budget")
    if b is not None and p["price"] > b:
        viol.append("budget")
    if status == "conflict":
        viol.append("skin_conflict")
    hits = {c: concern_hit(pt, c) for c in profile["concerns"]}
    any_active = any(hits.values())
    skin_ok = status in ("match", "all")
    if viol:
        rel = 0
    elif skin_ok and any_active:
        rel = 2
    else:
        rel = 1
    return {
        "rel": rel,
        "violations": viol,
        "skin_status": status,
        "skin_ok": skin_ok,
        "active_hits": hits,
        "any_active": any_active,
        "avoid_unverifiable": unverifiable_avoid,
        "inci_missing": not pt.has_inci,
    }


# ----------------------------------------------------------------------------------------------
# Tập ứng viên và baseline
# ----------------------------------------------------------------------------------------------
def routine_order(profile):
    order = ["remover", "cleanser", "toner", "treatment", "moisturizer", "sunscreen"]
    for c in profile["concerns"]:
        if re.search(r"mun|acne|viem", norm(c)):
            order.append("spot_treatment")
            break
    return order


def build_list(order, by_step, line_keys, alternatives=3):
    """Bố cục giống hệ thống: mỗi bước 1 sản phẩm chính + tối đa 3 thay thế (không trùng dòng sản phẩm);
    sản phẩm chính của mọi bước đứng trước, rồi tới phần thay thế theo thứ tự bước."""
    prim, alts = [], []
    for step in order:
        picked, seen = [], set()
        for pid in by_step.get(step, []):
            lk = line_keys.get(pid, pid)
            if lk in seen:
                continue
            seen.add(lk)
            picked.append(pid)
            if len(picked) > alternatives:
                break
        if not picked:
            continue
        prim.append(picked[0])
        alts.extend(picked[1:])
    return prim + alts


def imdb_wr(p):
    v, r = p["n_rating"], p["rating"]
    return (v / (v + IMDB_M)) * r + (IMDB_M / (v + IMDB_M)) * IMDB_C if (v + IMDB_M) > 0 else 0.0


# ----------------------------------------------------------------------------------------------
# Độ đo
# ----------------------------------------------------------------------------------------------
def dcg(rels):
    return sum((2 ** r - 1) / math.log2(i + 2) for i, r in enumerate(rels))


def metrics_for(ids, lab, prods, ideal_rels, order, ks=KS):
    out = {}
    rels = [lab[i]["rel"] for i in ids]
    for k in ks:
        top = ids[:k]
        r = [lab[i]["rel"] for i in top]
        out[f"p{k}_ge1"] = sum(1 for x in r if x >= 1) / k
        out[f"p{k}_eq2"] = sum(1 for x in r if x == 2) / k
        out[f"p{k}_ge1_strict"] = sum(1 for i in top if lab[i]["rel"] >= 1 and lab[i]["skin_ok"]) / k
        out[f"viol{k}"] = sum(1 for i in top if lab[i]["violations"]) / k
    top10 = ids[:10]
    idcg = dcg(ideal_rels[:10])
    out["ndcg10"] = (dcg([lab[i]["rel"] for i in top10]) / idcg) if idcg > 0 else float("nan")
    out["brands10"] = len({prods[i]["brand"] for i in top10})
    out["steps10"] = len({prods[i]["step"] for i in top10})
    out["step_cov10"] = out["steps10"] / len(order)
    for vt in ("budget", "skin_conflict"):
        out[f"viol10_{vt}"] = sum(1 for i in top10 if vt in lab[i]["violations"]) / 10
    out["viol10_avoid"] = sum(1 for i in top10 if any(v.startswith("avoid:") for v in lab[i]["violations"])) / 10
    return out


METRIC_NAMES = ["p5_ge1", "p5_eq2", "p10_ge1", "p10_eq2", "p5_ge1_strict", "p10_ge1_strict", "ndcg10", "viol5", "viol10",
                "viol10_avoid", "viol10_budget", "viol10_skin_conflict", "brands10", "steps10", "step_cov10"]
GOOD_UP = {"p5_ge1": True, "p5_eq2": True, "p10_ge1": True, "p10_eq2": True, "p5_ge1_strict": True, "p10_ge1_strict": True,
           "ndcg10": True, "viol5": False, "viol10": False, "viol10_avoid": False, "viol10_budget": False,
           "viol10_skin_conflict": False, "brands10": True, "steps10": True, "step_cov10": True}


def holm(pvals):
    idx = sorted(range(len(pvals)), key=lambda i: pvals[i])
    m = len(pvals)
    adj = [None] * m
    run = 0.0
    for rank, i in enumerate(idx):
        v = (m - rank) * pvals[i]
        run = max(run, v)
        adj[i] = min(1.0, run)
    return adj


def paired_test(a, b, rng):
    a, b = np.asarray(a, float), np.asarray(b, float)
    mask = ~(np.isnan(a) | np.isnan(b))
    a, b = a[mask], b[mask]
    d = a - b
    res = {"n": int(len(d)), "mean_a": float(a.mean()), "mean_b": float(b.mean()), "mean_diff": float(d.mean()),
           "median_diff": float(np.median(d)), "n_nonzero": int(np.count_nonzero(d)),
           "n_a_better_or_higher": int((d > 0).sum()), "n_a_lower": int((d < 0).sum()), "n_tie": int((d == 0).sum())}
    if np.count_nonzero(d) == 0:
        res.update({"W": None, "p": 1.0, "p_permutation": 1.0, "method": "all_differences_zero"})
    else:
        w = stats.wilcoxon(a, b, zero_method="wilcox", alternative="two-sided", method="auto")
        res.update({"W": float(w.statistic), "p": float(w.pvalue)})
        # scipy (method="auto"): exact khi n <= 50 và không có chênh lệch bằng 0; ngược lại xấp xỉ chuẩn
        res["method"] = "exact" if (len(d) <= 50 and not (d == 0).any()) else "normal_approximation"
        res["ties_in_abs_diff"] = bool(len(set(np.abs(d[d != 0]))) < np.count_nonzero(d))
        # kiểm tra độ vững: kiểm định hoán vị dấu (xử lý đúng khi có nhiều giá trị bằng nhau)
        nz_ = d[d != 0]
        r_ = stats.rankdata(np.abs(nz_))
        t_obs = r_[nz_ > 0].sum()
        mu_ = r_.sum() / 2.0
        prng = np.random.default_rng(SEED + 7)
        n_perm = 100000
        signs = prng.integers(0, 2, size=(n_perm, len(r_)), dtype=np.int8)
        t_perm = signs @ r_
        res["p_permutation"] = float((np.sum(np.abs(t_perm - mu_) >= abs(t_obs - mu_) - 1e-9) + 1) / (n_perm + 1))
        # rank-biserial correlation
        nz = d[d != 0]
        ranks = stats.rankdata(np.abs(nz))
        rb = (ranks[nz > 0].sum() - ranks[nz < 0].sum()) / ranks.sum()
        res["rank_biserial"] = float(rb)
    boots = [rng.choice(d, size=len(d), replace=True).mean() for _ in range(10000)]
    res["ci95_mean_diff"] = [float(np.percentile(boots, 2.5)), float(np.percentile(boots, 97.5))]
    return res


# ----------------------------------------------------------------------------------------------
# Kiểm tra lời giải thích
# ----------------------------------------------------------------------------------------------
DISPLAY_ALIASES = {  # tên hiển thị của RecommendationExplainer -> regex INCI độc lập (viết tay)
    "Màng lọc UV": ACTIVE_GROUPS["uv_filter"],
    "BHA (Salicylic Acid)": r"salicylic acid|betaine salicylate|willow bark",
    "Benzoyl Peroxide": r"benzoyl peroxide",
    "Retinoid": ACTIVE_GROUPS["retinoid"],
    "AHA": ACTIVE_GROUPS["aha"],
    "Azelaic Acid": ACTIVE_GROUPS["azelaic"],
    "Niacinamide (B3)": ACTIVE_GROUPS["niacinamide"],
    "Tràm trà": ACTIVE_GROUPS["tea_tree"],
    "Mật ong / keo ong": r"honey|mel\b|propolis|mat ong|keo ong",
    "Rau má (Centella)": r"centella|madecassoside|asiaticoside|asiatic acid|rau ma|\bcica\b",
    "Kẽm (Zinc)": r"zinc(?! oxide)",
    "Lưu huỳnh": ACTIVE_GROUPS["sulfur"],
    "Tranexamic Acid": ACTIVE_GROUPS["tranexamic"],
    "Arbutin": ACTIVE_GROUPS["arbutin"],
    "Vitamin C": ACTIVE_GROUPS["vitamin_c"],
    "Peptide": ACTIVE_GROUPS["peptide"],
    "Bakuchiol": ACTIVE_GROUPS["bakuchiol"],
    "HA (Hyaluronic Acid)": ACTIVE_GROUPS["hyaluronic"],
    "Ceramide": ACTIVE_GROUPS["ceramide"],
    "Panthenol (B5)": ACTIVE_GROUPS["panthenol"],
    "Squalane": ACTIVE_GROUPS["squalane"],
    "Beta-glucan": r"beta-glucan|beta glucan",
    "Allantoin": ACTIVE_GROUPS["allantoin"],
    "Dịch ốc sên": r"snail|oc sen",
    "Collagen": r"collagen",
    "Trà xanh": r"tra xanh|green tea|camellia sinensis",
    "Amino acid": r"amino acid|axit amin|glutamate|glycinate|alaninate|cocoyl",
    "Công nghệ Micellar": r"micell|poloxamer|polysorbate|decyl glucoside|peg-\d+|cocamidopropyl",
    "Glycerin": r"glycerin|glycerol",
    "Vitamin E": r"tocopherol|vitamin e",
}


def display_present(display, pt, full_text_extra):
    nd = norm(display)
    rx = None
    for k, v in DISPLAY_ALIASES.items():
        if norm(k) == nd:
            rx = v
            break
    text = pt.inci + " " + full_text_extra
    if rx is not None:
        return re.search(rx, text) is not None, "alias"
    # chip lấy từ thanh_phan_chinh: kiểm các từ chính có mặt trong thành phần/mô tả thành phần
    words = [w for w in re.split(r"[^a-z0-9]+", nd) if len(w) >= 4]
    if not words:
        return False, "chip_no_words"
    return all(w in text for w in words[:2]), "chip"


def claim_checks(profile, item, pt, lab, prods):
    """Trả danh sách (loại_claim, nguồn, đúng_chặt, đúng_lỏng, ghi_chú)."""
    claims = []
    group = profile_skin_group(profile["skin_type"])
    status = skin_status(group, pt.declared)
    extra = norm(pt.p.get("ingredients_text", "") + " " + pt.p.get("ingredients_clean", ""))
    budget = profile.get("budget")
    prod = pt.p
    tags = set(prod.get("van_de_da_keys") or [])
    concerns = profile["concerns"]
    sup_strict = {c: bool(concern_hit(pt, c)) for c in concerns}
    sup_loose = {c: sup_strict[c] or bool(tags & set(CONCERN_TAGS[c])) for c in concerns}

    def add(kind, src, strict, loose, note=""):
        claims.append({"kind": kind, "src": src, "strict": bool(strict), "loose": bool(loose), "note": note})

    for s in item["reasons"] + item["personalization_reasons"]:
        if re.match(r"Phù hợp với loại .* của bạn\.", s):
            add("skin_match", "reasons", status == "match", status == "match")
        elif s.startswith("Phù hợp với mọi loại da"):
            add("skin_all", "reasons", "moi_loai_da" in pt.declared, "moi_loai_da" in pt.declared)
        elif s.startswith("Hỗ trợ "):
            m = re.match(r"Hỗ trợ (\d+)/(\d+) vấn đề", s)
            k = int(m.group(1)) if m else 1
            add("concern_support", "reasons", sum(sup_strict.values()) >= k, sum(sup_loose.values()) >= k, f"claim {k}/{len(concerns)}")
        elif s.startswith("Khớp với mục tiêu"):
            gc = GOAL_CONCERNS.get(profile["goal"], [])
            st = any(concern_hit(pt, c) for c in gc)
            lo = st or any(set(prod.get("van_de_da_keys") or []) & set(CONCERN_TAGS[c]) for c in gc)
            add("goal_match", "reasons", st, lo)
        elif re.match(r"Giá .* nằm trong ngân sách", s):
            add("budget_in", "personalization", budget is not None and prod["price"] <= budget, budget is not None and prod["price"] <= budget)
        elif re.match(r"Giá .* vượt ngân sách", s):
            add("budget_over", "personalization", budget is not None and prod["price"] > budget, budget is not None and prod["price"] > budget)
        elif s.startswith("Được người dùng đánh giá cao"):
            m = re.search(r"\(([\d.]+)/5", s)
            val = float(m.group(1)) if m else -1
            ok = prod["rating"] >= 4.0 and abs(prod["rating"] - val) < 0.051
            add("rating_high", "personalization", ok, ok)
    for w in item["warnings"]:
        m = re.match(r'Sản phẩm có chứa "(.*)", nằm trong danh sách', w)
        if m:
            labs = [x.strip() for x in m.group(1).split(",")]
            ok = all(avoid_hit(x, pt.inci, pt.toks)[0] for x in labs)
            add("avoid_warning", "warnings", ok, ok)
        elif w.startswith("Da bạn nhạy cảm: Sản phẩm có chứa"):
            ok = any(avoid_hit(x, pt.inci, pt.toks)[0] for x in ("fragrance/parfum", "alcohol", "paraben"))
            add("sensitive_warning", "warnings", ok, ok)
    fe = item["fit_explanation"]
    note = (fe.get("skin") or {}).get("note", "")
    if note.startswith("Sản phẩm ghi rõ dành cho nền da này"):
        add("skin_match", "fit_explanation.skin", status == "match", status == "match")
    if "Công thức dùng được cho mọi loại da" in note:
        add("skin_all", "fit_explanation.skin", "moi_loai_da" in pt.declared, "moi_loai_da" in pt.declared)
    if "Công thức dịu nhẹ, có ghi phù hợp da nhạy cảm" in note:
        txt = norm(prod["name"] + " " + prod.get("mo_ta", ""))
        ok = bool(re.search(r"nhay cam|diu nhe|lanh tinh", txt))
        add("gentle_note", "fit_explanation.skin", ok, ok or "da_nhay_cam" in pt.declared)
    for c in fe.get("concerns", []):
        if c.get("matched"):
            raw = None
            for rc in concerns:
                if norm(c["label"]) == norm(rc) or norm(c["label"]) in norm(rc):
                    raw = rc
                    break
            if raw is None:
                continue
            add("concern_matched_flag", "fit_explanation.concerns", sup_strict[raw], sup_loose[raw])
    g = fe.get("goal")
    if g and g.get("matched"):
        gc = GOAL_CONCERNS.get(profile["goal"], [])
        st = any(concern_hit(pt, c) for c in gc)
        lo = st or any(set(prod.get("van_de_da_keys") or []) & set(CONCERN_TAGS[c]) for c in gc)
        add("goal_matched_flag", "fit_explanation.goal", st, lo)
    for a in fe.get("actives", []):
        ok, how = display_present(a["name"], pt, extra)
        add("active_present", "fit_explanation.actives", ok, ok, how)
    cau = fe.get("caution", "")
    m = re.match(r"Có (.*?):", cau)
    if m:
        ok, how = display_present(m.group(1), pt, extra)
        add("caution_active_present", "fit_explanation.caution", ok, ok, how)
    return claims


# ----------------------------------------------------------------------------------------------
def main():
    profiles = load("profiles.json")["profiles"]
    catalog = load("catalog_snapshot.json")["products"]
    system = load("results_system.json")
    line_keys = system["line_keys"]
    prods = {p["id"]: p for p in catalog}
    pts = {pid: ProductText(p) for pid, p in prods.items()}
    rng = np.random.default_rng(SEED)

    per = {}  # pid -> thông tin
    validation = {"pool_size_mismatch": [], "system_item_outside_pool": []}
    for prof in profiles:
        pid = prof["id"]
        # nhãn cho cả catalog (nhãn dùng chung cho mọi phương pháp)
        lab = {i: label_product(prof, pt) for i, pt in pts.items()}
        budget = prof.get("budget")
        base_ok = [i for i, p in prods.items() if p["sellable"] and not p["non_facial"]]
        pool_f = [i for i in base_ok if (budget is None or prods[i]["price"] <= budget)]   # đúng tập hệ thống chấm điểm
        pool_u = list(base_ok)                                                           # biến thể không lọc ngân sách
        sys_items = system["profiles"][pid]["items"]
        if len(pool_f) != system["profiles"][pid]["scored_count"]:
            validation["pool_size_mismatch"].append({"profile": pid, "python_pool": len(pool_f), "system_scored": system["profiles"][pid]["scored_count"]})
        pool_set = set(pool_f)
        for it in sys_items:
            if it["id"] not in pool_set:
                validation["system_item_outside_pool"].append({"profile": pid, "id": it["id"]})
        order = routine_order(prof)
        # xác nhận bước routine của hệ thống khớp bước của catalog
        ids_A = [it["id"] for it in sys_items]
        ideal_f = sorted((lab[i]["rel"] for i in pool_f), reverse=True)
        ideal_u = sorted((lab[i]["rel"] for i in pool_u), reverse=True)

        def by_step_sorted(pool, keyfn):
            d = {}
            for i in pool:
                d.setdefault(prods[i]["step"], []).append(i)
            for s in d:
                d[s].sort(key=keyfn)
            return d

        # B: IMDb weighted rating giảm dần, hòa -> nhiều đánh giá hơn -> mã nhỏ hơn
        keyB = lambda i: (-imdb_wr(prods[i]), -prods[i]["n_rating"], str(i))
        B_f = build_list(order, by_step_sorted(pool_f, keyB), line_keys)
        B_u = build_list(order, by_step_sorted(pool_u, keyB), line_keys)
        # C: ngẫu nhiên có seed, N_RANDOM_REPS lần
        mC_f, mC_u = [], []
        sample_C = None
        for rep in range(N_RANDOM_REPS):
            for pool, ideal, store in ((pool_f, ideal_f, mC_f), (pool_u, ideal_u, mC_u)):
                d = {}
                for i in pool:
                    d.setdefault(prods[i]["step"], []).append(i)
                for s in d:
                    rng.shuffle(d[s])
                ids = build_list(order, d, line_keys)
                store.append(metrics_for(ids, lab, prods, ideal, order))
                if rep == 0 and store is mC_f:
                    sample_C = ids
        avgC_f = {k: float(np.nanmean([m[k] for m in mC_f])) for k in mC_f[0]}
        avgC_u = {k: float(np.nanmean([m[k] for m in mC_u])) for k in mC_u[0]}
        per[pid] = {
            "profile": prof, "order": order, "pool_size": len(pool_f), "pool_size_unfiltered": len(pool_u),
            "pool_rel_counts": {str(r): sum(1 for i in pool_f if lab[i]["rel"] == r) for r in (0, 1, 2)},
            "lab": lab, "ids": {"A": ids_A, "B": B_f, "B_u": B_u, "C_sample": sample_C},
            "metrics": {"A": metrics_for(ids_A, lab, prods, ideal_f, order),
                        "B": metrics_for(B_f, lab, prods, ideal_f, order),
                        "C": avgC_f,
                        "B_u": metrics_for(B_u, lab, prods, ideal_u, order),
                        "C_u": avgC_u,
                        # A đánh giá trên cùng ideal của tập không lọc ngân sách (để so với B_u/C_u)
                        "A_u": metrics_for(ids_A, lab, prods, ideal_u, order)},
            "random_sd": {k: float(np.nanstd([m[k] for m in mC_f])) for k in ("p10_ge1", "p10_eq2", "ndcg10", "viol10")},
        }

    # ------------------------------------------------------------------ Tổng hợp
    pids = [p["id"] for p in profiles]
    summary = {"seed": SEED, "n_profiles": len(pids), "n_random_reps": N_RANDOM_REPS, "ks": list(KS),
               "catalog_size": len(catalog), "validation": validation}
    summary["catalog"] = {
        "sellable_facial": sum(1 for p in catalog if p["sellable"] and not p["non_facial"]),
        "inci_missing": sum(1 for pt in pts.values() if not pt.has_inci),
        "skin_declared_empty": sum(1 for pt in pts.values() if not pt.declared),
    }
    summary["pool_prevalence"] = {
        "mean_pool_size": float(np.mean([per[p]["pool_size"] for p in pids])),
        "mean_frac_rel0": float(np.mean([per[p]["pool_rel_counts"]["0"] / per[p]["pool_size"] for p in pids])),
        "mean_frac_rel1": float(np.mean([per[p]["pool_rel_counts"]["1"] / per[p]["pool_size"] for p in pids])),
        "mean_frac_rel2": float(np.mean([per[p]["pool_rel_counts"]["2"] / per[p]["pool_size"] for p in pids])),
    }
    methods = {"A": "Hệ thống (GoiYContentBased)", "B": "Mốc phổ biến IMDb", "C": "Mốc ngẫu nhiên (seed)"}
    means = {}
    for m in ("A", "B", "C", "A_u", "B_u", "C_u"):
        means[m] = {k: float(np.nanmean([per[p]["metrics"][m][k] for p in pids])) for k in METRIC_NAMES}
        means[m + "_sd"] = {k: float(np.nanstd([per[p]["metrics"][m][k] for p in pids], ddof=1)) for k in METRIC_NAMES}
    summary["means"] = means
    summary["ndcg_undefined_profiles"] = [p for p in pids if math.isnan(per[p]["metrics"]["A"]["ndcg10"])]

    # độ phủ sản phẩm giữa các hồ sơ
    cov = {}
    for m, key in (("A", "A"), ("B", "B"), ("C", "C_sample")):
        s = set()
        s5 = set()
        for p in pids:
            s |= set(per[p]["ids"][key][:10])
        cov[m] = {"distinct_products_top10_all_profiles": len(s), "share_of_pool": len(s) / summary["catalog"]["sellable_facial"]}
    # trung bình độ chồng lấn Jaccard giữa các cặp hồ sơ (top-10): đo mức cá nhân hóa
    for m, key in (("A", "A"), ("B", "B"), ("C", "C_sample")):
        js = []
        for a, b in itertools.combinations(pids, 2):
            sa, sb = set(per[a]["ids"][key][:10]), set(per[b]["ids"][key][:10])
            js.append(len(sa & sb) / len(sa | sb) if sa | sb else 0)
        cov[m]["mean_pairwise_jaccard_top10"] = float(np.mean(js))
    summary["coverage"] = cov

    # kiểm định Wilcoxon ghép cặp theo hồ sơ
    tests = {}
    rng2 = np.random.default_rng(SEED + 1)
    for variant, (ma, mb, mc) in {"main": ("A", "B", "C"), "no_budget_filter": ("A_u", "B_u", "C_u")}.items():
        for other, label in ((mb, "A_vs_B"), (mc, "A_vs_C")):
            for met in METRIC_NAMES:
                a = [per[p]["metrics"][ma][met] for p in pids]
                b = [per[p]["metrics"][other][met] for p in pids]
                tests[f"{variant}:{label}:{met}"] = paired_test(a, b, rng2)
    keys = list(tests)
    adj = holm([tests[k]["p"] for k in keys])
    for k, a in zip(keys, adj):
        tests[k]["p_holm_all_tests"] = a
    summary["tests"] = tests

    # vi phạm theo loại và theo phương pháp (top-10, cộng dồn qua 24 hồ sơ)
    viol_breakdown = {}
    for m, key in (("A", "A"), ("B", "B"), ("C", "C_sample")):
        cnt = {}
        tot = 0
        prof_with = 0
        for p in pids:
            seen_any = False
            for i in per[p]["ids"][key][:10]:
                tot += 1
                for v in per[p]["lab"][i]["violations"]:
                    cnt[v] = cnt.get(v, 0) + 1
                if per[p]["lab"][i]["violations"]:
                    seen_any = True
            prof_with += int(seen_any)
        viol_breakdown[m] = {"items_total": tot, "violations_by_type": cnt, "profiles_with_any_violation": prof_with}
    summary["violation_breakdown_top10"] = viol_breakdown

    # vi phạm thành phần tránh của A: theo nhãn, kèm việc hệ thống có tự phát hiện (avoid_ingredient_hits) hay không
    miss = {}
    for p in pids:
        prof = per[p]["profile"]
        sysitems = {it["id"]: it for it in system["profiles"][p]["items"]}
        for i in per[p]["ids"]["A"][:10]:
            for v in per[p]["lab"][i]["violations"]:
                if v.startswith("avoid:"):
                    k = v[6:]
                    d = miss.setdefault(k, {"in_top10": 0, "system_flagged": 0})
                    d["in_top10"] += 1
                    if sysitems[i]["avoid_ingredient_hits"] or any("thành phần bạn muốn tránh" in w for w in sysitems[i]["warnings"]):
                        d["system_flagged"] += 1
    summary["A_avoid_violation_by_label"] = miss
    # cùng thống kê cho toàn bộ danh sách 28 của A
    miss28 = {}
    for p in pids:
        sysitems = {it["id"]: it for it in system["profiles"][p]["items"]}
        for i in per[p]["ids"]["A"]:
            for v in per[p]["lab"][i]["violations"]:
                if v.startswith("avoid:"):
                    d = miss28.setdefault(v[6:], {"in_list": 0, "system_flagged": 0})
                    d["in_list"] += 1
                    if sysitems[i]["avoid_ingredient_hits"] or any("thành phần bạn muốn tránh" in w for w in sysitems[i]["warnings"]):
                        d["system_flagged"] += 1
    summary["A_avoid_violation_by_label_full_list"] = miss28


    # chẩn đoán nguyên nhân hệ thống không phát hiện thành phần tránh (so khớp literal trên văn bản hệ thống nhìn thấy)
    def sysnorm(t):
        t = (t or "").lower().replace("đ", "d")
        t = "".join(ch for ch in unicodedata.normalize("NFKD", t) if not unicodedata.combining(ch))
        return re.sub(r"\s+", " ", t)
    diagn = {"label_literal_absent_from_full_inci": 0, "literal_only_beyond_2000_chars": 0, "literal_visible_but_not_flagged": 0, "system_flagged": 0, "inci_missing": 0}
    diag_by_label = {}
    for p in pids:
        sysitems = {it["id"]: it for it in system["profiles"][p]["items"]}
        prof = per[p]["profile"]
        for i in per[p]["ids"]["A"]:
            for v in per[p]["lab"][i]["violations"]:
                if not v.startswith("avoid:"):
                    continue
                lab_key = v[6:]
                # nhãn người dùng thực sự nhập cho khóa này
                user_labels = [a for a in prof["avoid_ingredients"] if avoid_key(a) == lab_key]
                prod = prods[i]
                full = sysnorm(prod.get("ingredients_full", ""))
                vis = sysnorm(prod.get("ingredients_full", "")[:2000])
                flagged = bool(sysitems[i]["avoid_ingredient_hits"])
                lit_full = any(sysnorm(a) in full for a in user_labels)
                lit_vis = any(sysnorm(a) in vis for a in user_labels)
                if flagged:
                    cause = "system_flagged"
                elif not lit_full:
                    cause = "label_literal_absent_from_full_inci"
                elif not lit_vis:
                    cause = "literal_only_beyond_2000_chars"
                else:
                    cause = "literal_visible_but_not_flagged"
                diagn[cause] += 1
                d = diag_by_label.setdefault(lab_key, {})
                d[cause] = d.get(cause, 0) + 1
    summary["A_avoid_violation_causes_full_list"] = diagn
    summary["A_avoid_violation_causes_by_label"] = diag_by_label

    # A có trả đủ K sản phẩm không
    summary["A_list_lengths"] = {p: len(per[p]["ids"]["A"]) for p in pids}

    # ------------------------------------------------------------------ Lời giải thích
    audit = {"items": [], "kinds": {}}
    for p in pids:
        prof = per[p]["profile"]
        for it in system["profiles"][p]["items"]:
            pt = pts[it["id"]]
            for c in claim_checks(prof, it, pt, per[p]["lab"], prods):
                c.update({"profile": p, "product": it["id"], "rank": it["rank"]})
                audit["items"].append(c)
    for scope, filt in (("all_items", lambda c: True), ("top10", lambda c: c["rank"] <= 10)):
        kinds = {}
        for c in filter(filt, audit["items"]):
            d = kinds.setdefault(c["kind"], {"n": 0, "strict_ok": 0, "loose_ok": 0})
            d["n"] += 1
            d["strict_ok"] += int(c["strict"])
            d["loose_ok"] += int(c["loose"])
        tot = {"n": sum(d["n"] for d in kinds.values()), "strict_ok": sum(d["strict_ok"] for d in kinds.values()),
               "loose_ok": sum(d["loose_ok"] for d in kinds.values())}
        tot["strict_rate"] = tot["strict_ok"] / tot["n"] if tot["n"] else None
        tot["loose_rate"] = tot["loose_ok"] / tot["n"] if tot["n"] else None
        for d in kinds.values():
            d["strict_rate"] = d["strict_ok"] / d["n"]
            d["loose_rate"] = d["loose_ok"] / d["n"]
        audit["kinds"][scope] = {"by_kind": kinds, "total": tot}
    # tỉ lệ sản phẩm có ít nhất một claim sai
    bad_products = {}
    for c in audit["items"]:
        key = (c["profile"], c["product"])
        bad_products.setdefault(key, False)
        if not c["strict"]:
            bad_products[key] = True
    audit["products_with_any_wrong_claim_strict"] = {"n_products": len(bad_products), "n_wrong": sum(bad_products.values())}
    # ví dụ claim sai (tối đa 12)
    audit["wrong_examples"] = [
        {k: v for k, v in c.items()} for c in audit["items"] if not c["strict"]][:12]
    summary["explanations"] = {"kinds": audit["kinds"], "products_with_any_wrong_claim_strict": audit["products_with_any_wrong_claim_strict"]}
    # kiểm tra: hệ thống có tự chấm "da dầu" ... (phụ) -> bỏ qua

    # ------------------------------------------------------------------ Chồng lấn luật nội bộ
    summary["rule_overlap"] = rule_overlap()

    # ------------------------------------------------------------------ Ghi tệp
    labels_out = {}
    for p in pids:
        labels_out[p] = {
            "profile": per[p]["profile"], "routine_order": per[p]["order"], "pool_size": per[p]["pool_size"],
            "pool_rel_counts": per[p]["pool_rel_counts"],
            "metrics": per[p]["metrics"],
            "random_sd_main": per[p]["random_sd"],
            "lists": {m: [{"rank": r + 1, "id": i, "name": prods[i]["name"], "brand": prods[i]["brand"], "step": prods[i]["step"],
                           "price": prods[i]["price"], "rel": per[p]["lab"][i]["rel"], "violations": per[p]["lab"][i]["violations"],
                           "skin_status": per[p]["lab"][i]["skin_status"], "active_hits": {c: h for c, h in per[p]["lab"][i]["active_hits"].items() if h}}
                          for r, i in enumerate(per[p]["ids"][key][:10])]
                      for m, key in (("A", "A"), ("B", "B"), ("C_sample", "C_sample"))},
        }
    with open(P("results_labels.json"), "w", encoding="utf-8") as f:
        json.dump(labels_out, f, ensure_ascii=False, indent=1)
    with open(P("results_explanations.json"), "w", encoding="utf-8") as f:
        json.dump({"summary": summary["explanations"], "claims": audit["items"]}, f, ensure_ascii=False, indent=1)
    with open(P("results_baselines.json"), "w", encoding="utf-8") as f:
        json.dump({p: {"B_top10": per[p]["ids"]["B"][:10], "C_sample_top10": per[p]["ids"]["C_sample"][:10],
                       "B_unfiltered_top10": per[p]["ids"]["B_u"][:10]} for p in pids}, f, ensure_ascii=False, indent=1)
    with open(P("summary.json"), "w", encoding="utf-8") as f:
        json.dump(summary, f, ensure_ascii=False, indent=2)

    make_figures(summary, per, pids)
    write_results_md(summary, per, pids)
    print("Hoàn tất. Xem summary.json và RESULTS.md")


# ----------------------------------------------------------------------------------------------
def rule_overlap():
    """Đo mức trùng giữa bảng vấn đề -> hoạt chất của nhãn đúng và luật nội bộ của hệ thống.
    Luật hệ thống được chép từ GoiYContentBased::concernKeywords và RecommendationExplainer::ACTIVES_KB
    (chỉ dùng để đo trùng lặp, KHÔNG dùng để dán nhãn)."""
    concern_keywords = {  # GoiYContentBased::concernKeywords (đã chuẩn hóa), khóa là mảnh chuỗi trong tên vấn đề đã chuẩn hóa
        "mun": ["mun", "acne", "salicylic", "bha", "tea tree", "niacinamide"],
        "tham": ["tham", "nam", "tan nhang", "vitamin c", "arbutin", "tranexamic", "sang da", "niacinamide"],
        "nam": ["nam", "sam", "tan nhang", "vitamin c", "arbutin", "tranexamic", "sang da", "niacinamide"],
        "lao hoa": ["lao hoa", "nhan", "retinol", "peptide", "collagen"],
        "kho": ["kho", "cap am", "hyaluronic", "ceramide", "glycerin"],
    }
    actives_kb = [  # RecommendationExplainer::ACTIVES_KB (keys, concerns)
        ("zinc oxide|titanium dioxide|tinosorb|uvinul|avobenzone|octocrylene|homosalate|octinoxate|ethylhexyl methoxycinnamate", ["hyperpigmentation", "aging"]),
        ("salicylic|bha", ["comedonal_acne", "large_pores", "inflammatory_acne"]),
        ("benzoyl peroxide", ["inflammatory_acne"]),
        ("retinol|retinal|retinoid|tretinoin|adapalene", ["aging", "comedonal_acne", "hyperpigmentation"]),
        ("glycolic|lactic acid|mandelic|aha", ["hyperpigmentation", "aging", "comedonal_acne"]),
        ("azelaic", ["inflammatory_acne", "hyperpigmentation"]),
        ("niacinamide|vitamin b3|b3", ["inflammatory_acne", "hyperpigmentation", "large_pores"]),
        ("tea tree|tram tra", ["inflammatory_acne", "comedonal_acne"]),
        ("zinc(?! oxide)", ["inflammatory_acne", "comedonal_acne", "large_pores"]),
        ("sulfur|luu huynh", ["inflammatory_acne", "comedonal_acne"]),
        ("tranexamic", ["hyperpigmentation"]), ("arbutin", ["hyperpigmentation"]),
        ("vitamin c|ascorbic|ascorbyl", ["hyperpigmentation", "aging"]),
        ("peptide", ["aging"]), ("bakuchiol", ["aging"]),
        ("hyaluronic|hyaluronate|ha", ["dry_flaky"]), ("ceramide", ["dry_flaky"]),
        ("panthenol|vitamin b5|b5", ["dry_flaky", "inflammatory_acne"]), ("squalane|squalene", ["dry_flaky"]),
        ("allantoin", ["dry_flaky", "inflammatory_acne"]), ("glycerin", ["dry_flaky"]),
        ("collagen", ["aging", "dry_flaky"]),
    ]
    concern_canon = {
        "Mụn viêm, sưng đỏ": ("inflammatory_acne", ["mun"]),
        "Mụn ẩn, mụn đầu đen": ("comedonal_acne", ["mun"]),
        "Lỗ chân lông to": ("large_pores", []),
        "Thâm mụn, sạm nám, tàn nhang": ("hyperpigmentation", ["mun", "tham", "nam"]),
        "Lão hóa, nếp nhăn": ("aging", ["lao hoa"]),
        "Da khô căng, bong tróc": ("dry_flaky", ["kho"]),
    }
    rep = {  # đại diện văn bản của mỗi nhóm hoạt chất để thử khớp với luật hệ thống
        "salicylic": ["salicylic acid", "bha"], "benzoyl_peroxide": ["benzoyl peroxide"], "retinoid": ["retinol", "adapalene", "tretinoin"],
        "azelaic": ["azelaic acid"], "niacinamide": ["niacinamide"], "tea_tree": ["tea tree"], "sulfur": ["sulfur"], "zinc_pca": ["zinc pca"],
        "aha": ["glycolic acid", "lactic acid", "mandelic acid"], "vitamin_c": ["vitamin c", "ascorbic acid"], "arbutin": ["arbutin"],
        "tranexamic": ["tranexamic acid"], "kojic": ["kojic acid"], "licorice": ["glycyrrhizate", "licorice"], "butylresorcinol": ["butylresorcinol"],
        "peptide": ["peptide"], "bakuchiol": ["bakuchiol"], "uv_filter": ["zinc oxide", "titanium dioxide", "avobenzone"],
        "ceramide": ["ceramide"], "hyaluronic": ["hyaluronic acid", "sodium hyaluronate"], "urea": ["urea"], "panthenol": ["panthenol"],
        "squalane": ["squalane"], "shea": ["shea butter"], "petrolatum": ["petrolatum"], "oat": ["colloidal oatmeal"], "allantoin": ["allantoin"],
    }

    def sys_covers(group, concern):
        canon, ckeys = concern_canon[concern]
        for r in rep[group]:
            for ck in ckeys:
                for kw in concern_keywords.get(ck, []):
                    if kw in r or r in kw:
                        return True
            for keys, cons in actives_kb:
                if canon in cons and re.search(r"(?:" + keys + r")", r):
                    return True
        return False

    pairs = [(c, g) for c, gs in CONCERN_ACTIVES.items() for g in gs]
    covered = [(c, g) for c, g in pairs if sys_covers(g, c)]
    per_concern = {}
    for c, gs in CONCERN_ACTIVES.items():
        k = sum(1 for g in gs if sys_covers(g, c))
        per_concern[c] = {"n_pairs": len(gs), "n_also_in_system_rules": k}
    # chiều ngược: số cặp (vấn đề, hoạt chất) của hệ thống mà bảng của nhãn thiếu (chỉ đếm hoạt chất tồn tại trong bảng nhãn)
    return {"label_pairs_total": len(pairs), "label_pairs_also_in_system_rules": len(covered),
            "overlap_fraction": len(covered) / len(pairs), "per_concern": per_concern,
            "label_pairs_not_in_system_rules": [f"{c} -> {g}" for c, g in pairs if (c, g) not in set(covered)]}


# ----------------------------------------------------------------------------------------------
def make_figures(summary, per, pids):
    import matplotlib
    matplotlib.use("Agg")
    import matplotlib.pyplot as plt
    plt.rcParams.update({"font.family": "DejaVu Sans", "axes.facecolor": "white", "figure.facecolor": "white",
                         "savefig.facecolor": "white", "axes.spines.top": False, "axes.spines.right": False})
    means = summary["means"]
    cols = {"A": "#1f4e8c", "B": "#7f7f7f", "C": "#c8c8c8"}
    names = {"A": "Hệ thống", "B": "Phổ biến IMDb", "C": "Ngẫu nhiên"}
    # Hình 1: P@10 (>=1, =2), nDCG@10, vi phạm@10
    mets = [("p10_ge1", "P@10\n(relevance ≥ 1)"), ("p10_eq2", "P@10\n(relevance = 2)"), ("ndcg10", "nDCG@10"), ("viol10", "Tỉ lệ vi phạm\ncứng @10")]
    fig, ax = plt.subplots(figsize=(9, 4.6))
    w = 0.26
    x = np.arange(len(mets))
    for j, m in enumerate(("A", "B", "C")):
        vals = [means[m][k] for k, _ in mets]
        sds = [means[m + "_sd"][k] / math.sqrt(len(pids)) for k, _ in mets]
        ax.bar(x + (j - 1) * w, vals, w, yerr=sds, color=cols[m], edgecolor="black", linewidth=0.6, label=names[m], capsize=2)
        for xi, v in zip(x + (j - 1) * w, vals):
            ax.text(xi, v + 0.015, f"{v:.2f}", ha="center", va="bottom", fontsize=8)
    ax.set_xticks(x)
    ax.set_xticklabels([l for _, l in mets])
    ax.set_ylim(0, 1.12)
    ax.set_ylabel("Giá trị trung bình trên 24 hồ sơ")
    ax.set_title("So sánh hệ thống với hai mốc (thanh sai số: sai số chuẩn)")
    ax.legend(frameon=False, loc="upper right")
    fig.tight_layout()
    fig.savefig(P("fig_so_sanh_phuong_phap.png"), dpi=160)
    plt.close(fig)

    # Hình 2: chênh lệch nDCG@10 và P@10(=2) giữa hệ thống và mốc phổ biến theo từng hồ sơ
    fig, axes = plt.subplots(1, 2, figsize=(11, 4.6), sharey=False)
    for ax, (met, title) in zip(axes, (("ndcg10", "nDCG@10"), ("p10_eq2", "P@10 (relevance = 2)"))):
        d = [per[p]["metrics"]["A"][met] - per[p]["metrics"]["B"][met] for p in pids]
        order = np.argsort(d)
        vals = np.array(d)[order]
        ax.bar(range(len(vals)), vals, color=["#1f4e8c" if v >= 0 else "#7f7f7f" for v in vals], edgecolor="black", linewidth=0.5)
        ax.axhline(0, color="black", linewidth=0.8)
        ax.set_xticks(range(len(vals)))
        ax.set_xticklabels([pids[i] for i in order], rotation=90, fontsize=7)
        ax.set_title(f"Hệ thống trừ mốc phổ biến: {title}")
        ax.set_ylabel("Chênh lệch (dương = hệ thống tốt hơn)")
    fig.tight_layout()
    fig.savefig(P("fig_chenh_lech_theo_ho_so.png"), dpi=160)
    plt.close(fig)


# ----------------------------------------------------------------------------------------------
def fmt(x, nd=3):
    if x is None:
        return "n/a"
    if isinstance(x, float) and math.isnan(x):
        return "n/a"
    return f"{x:.{nd}f}"


def fp(p):
    if p is None:
        return "n/a"
    return f"{p:.6g}" if p >= 1e-4 else f"{p:.3e}"


def write_results_md(summary, per, pids):
    L = []
    mn = summary["means"]
    L.append("# Kết quả thực nghiệm đánh giá gợi ý \"Dành cho bạn\"\n")
    L.append("Mọi số liệu dưới đây do analyze.py sinh ra từ results_system.json, catalog_snapshot.json và profiles.json (seed %d, %d hồ sơ, %d lần lặp ngẫu nhiên).\n" % (summary["seed"], summary["n_profiles"], summary["n_random_reps"]))
    c = summary["catalog"]
    L.append("Tập ứng viên: %d sản phẩm trong snapshot, %d sản phẩm bán được thuộc chăm sóc da mặt; %d sản phẩm thiếu bảng thành phần đầy đủ; %d sản phẩm không có thông tin loại da. Kích thước tập ứng viên trung bình mỗi hồ sơ (sau lọc ngân sách): %.0f.\n" % (summary["catalog_size"], c["sellable_facial"], c["inci_missing"], c["skin_declared_empty"], summary["pool_prevalence"]["mean_pool_size"]))
    pv = summary["pool_prevalence"]
    L.append("Tỉ lệ nhãn trong tập ứng viên (trung bình theo hồ sơ): relevance 0 = %s, relevance 1 = %s, relevance 2 = %s. Tỉ lệ này cũng là kỳ vọng của mốc ngẫu nhiên nếu không có ràng buộc theo bước routine.\n" % (fmt(pv["mean_frac_rel0"]), fmt(pv["mean_frac_rel1"]), fmt(pv["mean_frac_rel2"])))
    v = summary["validation"]
    L.append("Kiểm tra nhất quán: %d hồ sơ có kích thước tập ứng viên tính lại lệch số sản phẩm hệ thống đã chấm; %d sản phẩm do hệ thống trả nằm ngoài tập ứng viên tính lại.\n" % (len(v["pool_size_mismatch"]), len(v["system_item_outside_pool"])))

    L.append("## 1. Số liệu trung bình trên 24 hồ sơ (tập ứng viên giống hệ thống, đã lọc ngân sách)\n")
    L.append("| Chỉ số | A Hệ thống | B Phổ biến IMDb | C Ngẫu nhiên |\n|---|---|---|---|")
    rows = [("P@5 (rel ≥ 1)", "p5_ge1"), ("P@5 (rel = 2)", "p5_eq2"), ("P@10 (rel ≥ 1)", "p10_ge1"), ("P@10 (rel = 2)", "p10_eq2"),
            ("P@5 (rel ≥ 1, chặt: phải hợp loại da)", "p5_ge1_strict"), ("P@10 (rel ≥ 1, chặt: phải hợp loại da)", "p10_ge1_strict"),
            ("nDCG@10", "ndcg10"), ("Tỉ lệ vi phạm cứng @5", "viol5"), ("Tỉ lệ vi phạm cứng @10", "viol10"),
            ("  trong đó vi phạm thành phần tránh @10", "viol10_avoid"), ("  trong đó vượt ngân sách @10", "viol10_budget"),
            ("  trong đó ghi rõ không hợp loại da @10", "viol10_skin_conflict"),
            ("Số thương hiệu khác nhau trong top-10", "brands10"), ("Số bước routine khác nhau trong top-10", "steps10"),
            ("Độ phủ bước routine @10", "step_cov10")]
    for lab_, k in rows:
        nd = 2 if k in ("brands10", "steps10") else 3
        L.append("| %s | %s (SD %s) | %s (SD %s) | %s (SD %s) |" % (lab_, fmt(mn["A"][k], nd), fmt(mn["A_sd"][k], nd), fmt(mn["B"][k], nd), fmt(mn["B_sd"][k], nd), fmt(mn["C"][k], nd), fmt(mn["C_sd"][k], nd)))
    L.append("\nSD là độ lệch chuẩn giữa các hồ sơ. Với C, mỗi hồ sơ lấy trung bình của %d lần xếp ngẫu nhiên.\n" % summary["n_random_reps"])
    if summary["ndcg_undefined_profiles"]:
        L.append("Hồ sơ có nDCG@10 không xác định (IDCG = 0): %s.\n" % ", ".join(summary["ndcg_undefined_profiles"]))

    L.append("## 2. Kiểm định Wilcoxon ghép cặp theo hồ sơ (hai phía)\n")
    L.append("W là thống kê của scipy.stats.wilcoxon (zero_method=wilcox). p đầy đủ là p-value hai phía chưa hiệu chỉnh; p Holm là sau hiệu chỉnh Holm trên toàn bộ %d kiểm định (cả hai biến thể). CI95 là khoảng bootstrap (10000 lần) của chênh lệch trung bình. \"A hơn/A kém/Hòa\" đếm số hồ sơ có A lớn hơn, nhỏ hơn, bằng.\n" % len(summary["tests"]))
    for variant, vt in (("main", "Biến thể chính (tập ứng viên đã lọc ngân sách)"), ("no_budget_filter", "Biến thể không lọc ngân sách cho B và C (ứng viên rộng hơn)")):
        for lab_, tag in (("A so với B", "A_vs_B"), ("A so với C", "A_vs_C")):
            L.append("### %s: %s\n" % (vt, lab_))
            L.append("| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |\n|---|---|---|---|---|---|---|---|---|---|")
            for k in METRIC_NAMES:
                t = summary["tests"][f"{variant}:{tag}:{k}"]
                nd = 2 if k in ("brands10", "steps10") else 3
                L.append("| %s | %s | %s | %s | [%s; %s] | %s | %s | %s | %s | %d/%d/%d | %s |" % (
                    k, fmt(t["mean_a"], nd), fmt(t["mean_b"], nd), fmt(t["mean_diff"], nd), fmt(t["ci95_mean_diff"][0], nd), fmt(t["ci95_mean_diff"][1], nd),
                    fmt(t["W"], 1) if t["W"] is not None else "n/a", fp(t["p"]), fp(t["p_permutation"]), fp(t["p_holm_all_tests"]),
                    t["n_a_better_or_higher"], t["n_a_lower"], t["n_tie"], fmt(t.get("rank_biserial"), 3)))
            L.append("")
    L.append("Ghi chú: p (hai phía) là p-value của scipy.stats.wilcoxon với method=auto (exact khi không có chênh lệch bằng 0, ngược lại xấp xỉ chuẩn; phương pháp thực dùng ghi ở khóa method trong summary.json). Vì nhiều chỉ số là bội của 0,1 nên có nhiều giá trị chênh bằng nhau; cột p hoán vị là kiểm định hoán vị dấu 100000 lần tự cài đặt trên hạng của chênh lệch (bỏ chênh lệch bằng 0, p có cộng 1) để đối chiếu.\n")

    L.append("## 3. Biến thể không lọc ngân sách cho B và C\n")
    L.append("Mốc B và C ở biến thể này không biết ngân sách nên có thể chọn sản phẩm vượt ngân sách, trong khi hệ thống luôn lọc ngân sách ở bước truy vấn.\n")
    L.append("| Chỉ số | A | B (không lọc ngân sách) | C (không lọc ngân sách) |\n|---|---|---|---|")
    for lab_, k in rows:
        nd = 2 if k in ("brands10", "steps10") else 3
        L.append("| %s | %s | %s | %s |" % (lab_, fmt(mn["A_u"][k], nd), fmt(mn["B_u"][k], nd), fmt(mn["C_u"][k], nd)))
    L.append("")

    L.append("## 4. Đa dạng và mức cá nhân hóa giữa các hồ sơ\n")
    L.append("| Phương pháp | Số sản phẩm khác nhau trong top-10 của 24 hồ sơ | Tỉ lệ so với kho sản phẩm hợp lệ | Jaccard trung bình giữa hai hồ sơ bất kỳ (top-10) |\n|---|---|---|---|")
    for m, nm in (("A", "A Hệ thống"), ("B", "B Phổ biến IMDb"), ("C", "C Ngẫu nhiên (một lần chạy mẫu)")):
        cv = summary["coverage"][m]
        L.append("| %s | %d | %s | %s |" % (nm, cv["distinct_products_top10_all_profiles"], fmt(cv["share_of_pool"]), fmt(cv["mean_pairwise_jaccard_top10"])))
    L.append("")

    L.append("## 5. Vi phạm cứng trong top-10 theo loại (cộng dồn 24 hồ sơ x 10 vị trí)\n")
    L.append("| Phương pháp | Số vị trí | Số hồ sơ có vi phạm | Chi tiết |\n|---|---|---|---|")
    for m, key in (("A", "A"), ("B", "B"), ("C", "C")):
        vb = summary["violation_breakdown_top10"][m]
        L.append("| %s | %d | %d | %s |" % (m, vb["items_total"], vb["profiles_with_any_violation"], "; ".join(f"{k}: {n}" for k, n in sorted(vb["violations_by_type"].items())) or "không có"))
    L.append("")
    L.append("Vi phạm thành phần tránh của hệ thống A theo nhãn, trong top-10 (cột \"hệ thống tự cảnh báo\" là số trường hợp mà chính hệ thống có gắn cờ avoid_ingredient_hits hoặc cảnh báo thành phần tránh):\n")
    L.append("| Nhãn thành phần | Số vị trí vi phạm trong top-10 | Hệ thống tự cảnh báo |\n|---|---|---|")
    for k, d in sorted(summary["A_avoid_violation_by_label"].items()):
        L.append("| %s | %d | %d |" % (k, d["in_top10"], d["system_flagged"]))
    if not summary["A_avoid_violation_by_label"]:
        L.append("| (không có) | 0 | 0 |")
    L.append("\nTrong toàn bộ danh sách 24 đến 28 sản phẩm của A:\n")
    L.append("| Nhãn thành phần | Số vị trí vi phạm | Hệ thống tự cảnh báo |\n|---|---|---|")
    for k, d in sorted(summary["A_avoid_violation_by_label_full_list"].items()):
        L.append("| %s | %d | %d |" % (k, d["in_list"], d["system_flagged"]))
    if not summary["A_avoid_violation_by_label_full_list"]:
        L.append("| (không có) | 0 | 0 |")
    L.append("")

    dg = summary["A_avoid_violation_causes_full_list"]
    L.append("Nguyên nhân hệ thống không phát hiện được thành phần tránh (toàn bộ danh sách của A, khớp literal theo cách code của hệ thống làm: nhãn người dùng đã chuẩn hóa phải là chuỗi con của văn bản thành phần; văn bản đầy đủ bị cắt 2000 ký tự):\n")
    L.append("| Nguyên nhân | Số vị trí |\n|---|---|")
    names_ = {"system_flagged": "hệ thống có gắn cờ", "label_literal_absent_from_full_inci": "nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone)", "literal_only_beyond_2000_chars": "thành phần chỉ xuất hiện sau ký tự 2000 nên bị cắt bỏ", "literal_visible_but_not_flagged": "nhãn có nguyên văn trong phần hệ thống nhìn thấy nhưng vẫn không gắn cờ", "inci_missing": "thiếu bảng thành phần"}
    for k_, n_ in dg.items():
        L.append("| %s | %d |" % (names_.get(k_, k_), n_))
    L.append("\nTheo nhãn:\n")
    L.append("| Nhãn | Chi tiết |\n|---|---|")
    for k_, d_ in sorted(summary["A_avoid_violation_causes_by_label"].items()):
        L.append("| %s | %s |" % (k_, "; ".join(f"{names_.get(a_, a_)}: {b_}" for a_, b_ in d_.items())))
    L.append("")

    ex = summary["explanations"]
    L.append("## 6. Kiểm tra lời giải thích\n")
    for scope, nm in (("all_items", "toàn bộ sản phẩm do hệ thống trả (24 đến 28 mỗi hồ sơ)"), ("top10", "chỉ top-10")):
        k = ex["kinds"][scope]
        L.append("### Phạm vi: %s\n" % nm)
        L.append("Tổng số khẳng định kiểm được: %d. Đúng theo tiêu chí chặt: %d (%s). Đúng theo tiêu chí lỏng: %d (%s).\n" % (k["total"]["n"], k["total"]["strict_ok"], fmt(k["total"]["strict_rate"]), k["total"]["loose_ok"], fmt(k["total"]["loose_rate"])))
        L.append("| Loại khẳng định | Số lượng | Đúng (chặt) | Tỉ lệ chặt | Đúng (lỏng) | Tỉ lệ lỏng |\n|---|---|---|---|---|---|")
        for kind, d in sorted(k["by_kind"].items()):
            L.append("| %s | %d | %d | %s | %d | %s |" % (kind, d["n"], d["strict_ok"], fmt(d["strict_rate"]), d["loose_ok"], fmt(d["loose_rate"])))
        L.append("")
    pw = ex["products_with_any_wrong_claim_strict"]
    L.append("Số cặp (hồ sơ, sản phẩm) có ít nhất một khẳng định sai theo tiêu chí chặt: %d trên %d (%s).\n" % (pw["n_wrong"], pw["n_products"], fmt(pw["n_wrong"] / pw["n_products"])))

    ov = summary["rule_overlap"]
    L.append("## 7. Mức trùng giữa bảng nhãn đúng và luật nội bộ của hệ thống\n")
    L.append("Trong %d cặp (vấn đề da, nhóm hoạt chất) của bảng nhãn, %d cặp cũng xuất hiện trong luật nội bộ của hệ thống (GoiYContentBased::concernKeywords hoặc RecommendationExplainer::ACTIVES_KB), tức %s.\n" % (ov["label_pairs_total"], ov["label_pairs_also_in_system_rules"], fmt(ov["overlap_fraction"])))
    L.append("| Vấn đề da | Số cặp trong bảng nhãn | Số cặp trùng luật hệ thống |\n|---|---|---|")
    for k, d in ov["per_concern"].items():
        L.append("| %s | %d | %d |" % (k, d["n_pairs"], d["n_also_in_system_rules"]))
    L.append("\nCác cặp chỉ có trong bảng nhãn: %s.\n" % "; ".join(ov["label_pairs_not_in_system_rules"]))

    L.append("## 8. Số liệu theo từng hồ sơ (top-10)\n")
    L.append("| Hồ sơ | Loại da | Vấn đề | Tránh | Ngân sách | Tập ứng viên | P@10≥1 A/B/C | P@10=2 A/B/C | nDCG@10 A/B/C | Vi phạm@10 A/B/C |\n|---|---|---|---|---|---|---|---|---|---|")
    for p in pids:
        pr = per[p]["profile"]
        m = per[p]["metrics"]
        L.append("| %s | %s | %s | %s | %s | %d | %s/%s/%s | %s/%s/%s | %s/%s/%s | %s/%s/%s |" % (
            p, pr["skin_type"], "; ".join(pr["concerns"]), ", ".join(pr["avoid_ingredients"]) or "không", pr["budget"] if pr["budget"] else "không giới hạn", per[p]["pool_size"],
            fmt(m["A"]["p10_ge1"], 2), fmt(m["B"]["p10_ge1"], 2), fmt(m["C"]["p10_ge1"], 2),
            fmt(m["A"]["p10_eq2"], 2), fmt(m["B"]["p10_eq2"], 2), fmt(m["C"]["p10_eq2"], 2),
            fmt(m["A"]["ndcg10"], 2), fmt(m["B"]["ndcg10"], 2), fmt(m["C"]["ndcg10"], 2),
            fmt(m["A"]["viol10"], 2), fmt(m["B"]["viol10"], 2), fmt(m["C"]["viol10"], 2)))
    L.append("\nHình: fig_so_sanh_phuong_phap.png, fig_chenh_lech_theo_ho_so.png.\n")
    with open(P("RESULTS.md"), "w", encoding="utf-8") as f:
        f.write("\n".join(L))


if __name__ == "__main__":
    main()
