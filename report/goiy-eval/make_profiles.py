# -*- coding: utf-8 -*-
"""Sinh 24 hồ sơ da tổng hợp, có seed để tái lập. Giá trị lấy đúng từ biểu mẫu khảo sát
(frontend/views/auth/khaosat.php) và AuthController::luuKhaoSat (bảng ngân sách)."""
import json, random, sys, os

SEED = 20261128
rng = random.Random(SEED)

# Giá trị loại da hợp lệ (câu 3 khảo sát, bỏ "Unknown" vì hệ thống coi là không có thông tin)
SKIN_QUOTA = [
    ("Da dầu/Hỗn hợp dầu", 5),
    ("Da hỗn hợp thiên dầu", 3),
    ("Da mụn", 3),
    ("Da khô/Hỗn hợp khô", 4),
    ("Da khô", 2),
    ("Da thường/Mọi loại da", 3),
    ("Da nhạy cảm", 4),
]
CONCERNS = ["Mụn viêm, sưng đỏ", "Mụn ẩn, mụn đầu đen", "Lỗ chân lông to",
            "Thâm mụn, sạm nám, tàn nhang", "Lão hóa, nếp nhăn", "Da khô căng, bong tróc"]
# Trọng số chọn vấn đề da theo nhóm loại da (để hồ sơ hợp lý, không chọn ngẫu nhiên hoàn toàn)
W = {
    "oily": [4, 4, 3, 3, 1, 0.3],
    "dry":  [0.5, 0.3, 0.3, 2, 3, 5],
    "normal": [1, 1, 1, 2, 3, 1.5],
    "sensitive": [2, 0.7, 0.7, 2, 1.5, 3],
}
def group(skin):
    s = skin.lower()
    if "dầu" in s or "mụn" in s: return "oily"
    if "khô" in s: return "dry"
    if "nhạy" in s: return "sensitive"
    return "normal"

GOAL_BY_CONCERN = {
    "Mụn viêm, sưng đỏ": "Sạch mụn, giảm viêm", "Mụn ẩn, mụn đầu đen": "Sạch mụn, giảm viêm",
    "Lỗ chân lông to": "Sạch mụn, giảm viêm", "Thâm mụn, sạm nám, tàn nhang": "Dưỡng sáng, mờ thâm nám",
    "Lão hóa, nếp nhăn": "Chống lão hóa, trẻ hóa da", "Da khô căng, bong tróc": "Phục hồi màng bảo vệ da, cấp ẩm",
}
ALL_GOALS = sorted(set(GOAL_BY_CONCERN.values()))
# Thành phần cần tránh: lấy từ câu 9 khảo sát (nhãn lưu vào DB giữ nguyên chuỗi này)
AVOID_SURVEY = ["Alcohol", "Fragrance/Parfum", "Paraben", "Essential Oil", "Silicone", "Sulfate (SLS/SLES)", "Mineral Oil"]
AVOID_SURVEY_W = [4, 4, 2, 2, 1.5, 1.5, 1]
# Thành phần ngoài danh sách khảo sát (nhập tự do, ví dụ ở check-in tạm): dùng cho 4 hồ sơ để kiểm tra retinol/AHA/BHA
AVOID_FREE = ["Retinol", "AHA", "BHA"]

# Ngân sách: giá trị lưu thật của AuthController (200k/500k/1M/1.5M) và null (không giới hạn)
BUDGET_PLAN = [200000]*4 + [500000]*6 + [1000000]*6 + [1500000]*3 + [None]*5
rng.shuffle(BUDGET_PLAN)

skins = [s for s, n in SKIN_QUOTA for _ in range(n)]
rng.shuffle(skins)
assert len(skins) == len(BUDGET_PLAN) == 24

free_text_slots = set(rng.sample(range(24), 4))
profiles = []
for i, (skin, budget) in enumerate(zip(skins, BUDGET_PLAN)):
    g = group(skin)
    k = rng.choice([1, 2, 2, 3])
    pool = list(range(6)); weights = list(W[g]); chosen = []
    for _ in range(k):
        idx = rng.choices(pool, weights=[weights[p] for p in pool])[0]
        chosen.append(CONCERNS[idx]); pool.remove(idx)
    if rng.random() < 0.8:
        goal = GOAL_BY_CONCERN[chosen[0]]
    else:
        goal = rng.choice(ALL_GOALS)
    n_avoid = rng.choices([0, 1, 2], weights=[3, 4, 3])[0]
    avoid_src = "survey"
    if i in free_text_slots:
        avoid = rng.sample(AVOID_FREE, rng.choice([1, 2]))
        avoid_src = "free_text"
        if rng.random() < 0.5:
            avoid = avoid[:1] + [rng.choices(AVOID_SURVEY, AVOID_SURVEY_W)[0]]
    else:
        avoid = []
        while len(avoid) < n_avoid:
            c = rng.choices(AVOID_SURVEY, AVOID_SURVEY_W)[0]
            if c not in avoid: avoid.append(c)
    sens = "Rất dễ" if (g == "sensitive" or rng.random() < 0.15) else "Khỏe mạnh, hiếm khi"
    profiles.append({
        "id": f"P{i+1:02d}",
        "skin_type": skin,
        "concerns": chosen,
        "goal": goal,
        "avoid_ingredients": avoid,
        "avoid_source": avoid_src,
        "budget": budget,
        "sensitivity": sens,
        "owned_product_ids": [],
        "gioi_tinh": "Nữ",
        "nam_sinh": "2000",
        "profile_source": "account",
    })

out = {
    "seed": SEED,
    "description": "24 hồ sơ da tổng hợp sinh bằng make_profiles.py (random.Random(seed)). "
                   "Giá trị loại da, vấn đề da, mục tiêu, thành phần tránh, ngân sách lấy từ biểu mẫu khảo sát và AuthController.",
    "profiles": profiles,
}
path = os.path.join(os.path.dirname(os.path.abspath(__file__)), "profiles.json")
with open(path, "w", encoding="utf-8") as f:
    json.dump(out, f, ensure_ascii=False, indent=2)
print("ok", len(profiles))
