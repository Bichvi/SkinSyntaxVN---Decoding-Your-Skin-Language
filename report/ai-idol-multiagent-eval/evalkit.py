"""Pure helpers for the Syna multi-agent script evaluation harness.

stdlib only at import time; scipy is imported lazily inside statistics functions.
"""
from __future__ import annotations

import json
import math
import random
import statistics
from difflib import SequenceMatcher
from pathlib import Path

REQUIRED_SECTIONS: int = 7
ARMS = ("A_single", "B1_writer", "B2_council")
CRITERIA = ("accuracy", "naturalness", "appeal", "compliance")


def stratified_pick(products, n, seed, key="category"):
    groups: dict[str, list[dict]] = {}
    for p in products:
        g = p.get(key)
        g = "UNKNOWN" if g is None or str(g).strip() == "" else str(g)
        groups.setdefault(g, []).append(p)
    names = sorted(groups)
    total = sum(len(v) for v in groups.values())
    n = min(n, total)
    if n <= 0 or not names:
        return []
    rng = random.Random(seed)
    for g in names:
        groups[g].sort(key=lambda it: str(it.get("id")))
        rng.shuffle(groups[g])
    quota = math.ceil(n / len(names))
    picked: list[dict] = []
    leftovers: dict[str, list[dict]] = {}
    for g in names:
        picked.extend(groups[g][:quota])
        leftovers[g] = groups[g][quota:]
    # Quota rounding can overshoot n; trim from the end of the sorted-group order.
    if len(picked) > n:
        return picked[:n]
    while len(picked) < n:
        progressed = False
        for g in names:
            if leftovers[g] and len(picked) < n:
                picked.append(leftovers[g].pop(0))
                progressed = True
        if not progressed:
            break
    return picked


def _clean(v) -> str:
    return str(v or "").strip()


def is_complete(snapshot: dict) -> bool:
    for f in ("ingredients", "description", "usage"):
        v = _clean(snapshot.get(f))
        if not v or v.upper() == "UNKNOWN":
            return False
    try:
        return int(snapshot.get("price") or 0) > 0
    except (TypeError, ValueError):
        return False


def pending_items(pids, arm, raw_dir):
    raw_dir = Path(raw_dir)
    return [p for p in pids if not (raw_dir / str(p) / f"{arm}.md").exists()]


def length_metrics(script: str) -> dict:
    words = len((script or "").split())
    est = round(words / 2.5, 1)
    return {"words": words, "est_seconds": est, "in_length": 90 <= est <= 150}


def changed_pct(a: str, b: str) -> float:
    return round((1 - SequenceMatcher(None, a, b).ratio()) * 100, 1)


def _valid_side(side) -> bool:
    """Validate scores; integral floats (4.0) are accepted and coerced to int in place."""
    if not isinstance(side, dict):
        return False
    coerced = {}
    for c in CRITERIA:
        v = side.get(c)
        if isinstance(v, bool):
            return False
        if isinstance(v, float) and v.is_integer():
            v = int(v)
        if not isinstance(v, int) or not 1 <= v <= 5:
            return False
        coerced[c] = v
    side.update(coerced)
    return True


def parse_judge(text: str):
    if not isinstance(text, str):
        return None
    decoder = json.JSONDecoder()
    idx = text.find("{")
    while idx != -1:
        try:
            obj, _ = decoder.raw_decode(text, idx)
        except ValueError:
            idx = text.find("{", idx + 1)
            continue
        # first JSON object found; validate it
        if (isinstance(obj, dict) and _valid_side(obj.get("X")) and _valid_side(obj.get("Y"))
                and obj.get("preferred") in ("X", "Y", "tie")):
            return obj
        return None
    return None


def combine_swapped(first: dict, second: dict) -> dict:
    p_scores = [first["X"], second["Y"]]
    q_scores = [first["Y"], second["X"]]
    P = {c: sum(s[c] for s in p_scores) / 2 for c in CRITERIA}
    Q = {c: sum(s[c] for s in q_scores) / 2 for c in CRITERIA}
    f, s = first.get("preferred"), second.get("preferred")
    if f == "X" and s == "Y":
        winner = "P"
    elif f == "Y" and s == "X":
        winner = "Q"
    else:
        winner = "tie"
    return {"P": P, "Q": Q, "winner": winner}


def paired(rows, metric, arm_x, arm_y):
    """rows: long format, one dict per (pid, arm) with 'pid', 'arm' and the metric key."""
    by: dict[tuple, object] = {}
    for r in rows:
        by[(str(r.get("pid")), r.get("arm"))] = r.get(metric)
    pids = []
    for pid, _ in by:
        if pid not in pids:
            pids.append(pid)
    xs, ys = [], []
    for pid in pids:
        a, b = by.get((pid, arm_x)), by.get((pid, arm_y))
        if a is not None and b is not None:
            xs.append(a)
            ys.append(b)
    return xs, ys


def _sd(v):
    return statistics.stdev(v) if len(v) >= 2 else 0.0


def wilcoxon_summary(x, y) -> dict:
    n = len(x)
    if n == 0:
        return {"n": 0, "mean_x": None, "sd_x": None, "mean_y": None, "sd_y": None,
                "median_x": None, "median_y": None, "mean_diff": None, "p": None}
    out = {
        "n": n,
        "mean_x": round(statistics.mean(x), 3), "sd_x": round(_sd(x), 3),
        "mean_y": round(statistics.mean(y), 3), "sd_y": round(_sd(y), 3),
        "median_x": round(statistics.median(x), 3), "median_y": round(statistics.median(y), 3),
        "mean_diff": round(statistics.mean(y) - statistics.mean(x), 3),
    }
    if all(a == b for a, b in zip(x, y)):
        out["p"] = 1.0
    else:
        from scipy.stats import wilcoxon
        out["p"] = float(wilcoxon(x, y, zero_method="zsplit").pvalue)
    return out


def mcnemar_exact(x, y) -> dict:
    from scipy.stats import binomtest
    n = len(x)
    b = sum(1 for a, c in zip(x, y) if a and not c)
    c = sum(1 for a, d in zip(x, y) if d and not a)
    p = 1.0 if b + c == 0 else float(binomtest(min(b, c), b + c, 0.5).pvalue)
    return {"n": n,
            "rate_x": (sum(1 for a in x if a) / n) if n else None,
            "rate_y": (sum(1 for a in y if a) / n) if n else None,
            "b": b, "c": c, "p": p}


def sign_test(wins_y: int, wins_x: int) -> float:
    from scipy.stats import binomtest
    total = wins_y + wins_x
    if total == 0:
        return 1.0
    return float(binomtest(min(wins_y, wins_x), total, 0.5).pvalue)
