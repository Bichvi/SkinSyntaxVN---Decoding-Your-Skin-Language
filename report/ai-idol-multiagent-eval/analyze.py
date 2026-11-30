"""Phase 6: analysis, tables (RESULTS.md), figures and summary.json. Re-runnable and idempotent."""
import csv
import json
import statistics
import sys
from collections import Counter, defaultdict
from datetime import datetime, timezone
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
from evalkit import ARMS, paired, wilcoxon_summary, mcnemar_exact, sign_test  # noqa: E402

NO_DATA = "chưa có dữ liệu"
ARM_NAME = {"A_single": "A: Một LLM (single-agent)", "B1_writer": "B1: Bản nháp Biên kịch",
            "B2_council": "B2: Script Council (multi-agent)"}
ARM_SHORT = {"A_single": "A: Một LLM", "B1_writer": "B1: Bản nháp", "B2_council": "B2: Council"}
CRITERIA = [("accuracy", "Chính xác"), ("naturalness", "Tự nhiên"), ("appeal", "Hấp dẫn"),
            ("compliance", "Tuân thủ")]
PAIRS = {"A_vs_B2": ("A_single", "B2_council"), "B1_vs_B2": ("B1_writer", "B2_council")}
COLORS = {"A_single": "#8a8f98", "B1_writer": "#e0a030", "B2_council": "#2a7ab9"}

# (key, label, kind)
METRICS = [
    ("det_errors", "Lỗi tất định (det_errors) ↓ thấp hơn tốt hơn", "num"),
    ("strict_errors", "Lỗi kiểm duyệt nghiêm ngặt (strict_errors) ↓ thấp hơn tốt hơn", "num"),
    ("strict_pass", "Đạt kiểm duyệt nghiêm ngặt (strict_pass) ↑ cao hơn tốt hơn", "bool"),
    ("zero_det", "Không lỗi tất định (det_errors=0) ↑ cao hơn tốt hơn", "bool"),
    ("sections_found", "Số phần nhận diện (sections_found, tối đa 7) ↑ cao hơn tốt hơn", "num"),
    ("words", "Số từ (words)", "num"),
    ("in_length", "Đúng độ dài 90–150 giây (in_length) ↑ cao hơn tốt hơn", "bool"),
    ("gen_seconds", "Thời gian sinh (gen_seconds, giây) ↓ thấp hơn tốt hơn", "num"),
]


def _num(v):
    if v is None:
        return None
    v = str(v).strip()
    if v == "":
        return None
    try:
        return float(v)
    except ValueError:
        return None


def _bool(v):
    if v is None:
        return None
    v = str(v).strip().lower()
    if v in ("true", "1", "yes"):
        return True
    if v in ("false", "0", "no"):
        return False
    return None


def load_scores(path):
    with open(path, encoding="utf-8-sig", newline="") as f:
        raw = list(csv.DictReader(f))
    rows = []
    for r in raw:
        d = dict(r)
        d["pid"] = str(r["pid"])
        for k in ("det_errors", "det_warnings", "hard_fact", "soft_quality", "technical", "strict_errors",
                  "sections_found", "words", "est_seconds", "gen_seconds", "llm_calls", "writer_ms",
                  "editor_ms", "editor_changed_pct"):
            d[k] = _num(r.get(k))
        for k in ("strict_pass", "in_length"):
            d[k] = _bool(r.get(k))
        d["zero_det"] = None if d["det_errors"] is None else d["det_errors"] == 0
        rows.append(d)
    return rows


def load_judge(path):
    if not Path(path).exists():
        return []
    with open(path, encoding="utf-8-sig", newline="") as f:
        return list(csv.DictReader(f))


def load_issues(path):
    out = []
    if Path(path).exists():
        for line in open(path, encoding="utf-8"):
            line = line.strip()
            if line:
                out.append(json.loads(line))
    return out


def fmt_p(p):
    if p is None:
        return "–"
    return "<0.001" if p < 0.001 else f"{p:.3f}"


def arm_values(rows, metric, arm):
    return [r[metric] for r in rows if r["arm"] == arm and r.get(metric) is not None]


def arm_stats(vals, kind):
    n = len(vals)
    if n == 0:
        return {"n": 0}
    if kind == "bool":
        return {"n": n, "rate": sum(1 for v in vals if v) / n, "count": sum(1 for v in vals if v)}
    return {"n": n, "mean": statistics.mean(vals), "sd": statistics.stdev(vals) if n > 1 else 0.0,
            "median": statistics.median(vals)}


def compare(rows, metric, kind, ax, ay):
    xs, ys = paired(rows, metric, ax, ay)
    if not xs:
        return {"n": 0}
    if kind == "bool":
        return mcnemar_exact(xs, ys)
    return wilcoxon_summary(xs, ys)


def build_summary(rows, judge, issues):
    S = {"generated_at": datetime.now(timezone.utc).isoformat(timespec="seconds")}
    S["completeness"] = {
        "scores_rows": len(rows),
        "rows_per_arm": {a: sum(1 for r in rows if r["arm"] == a) for a in ARMS},
        "strict_filled_per_arm": {a: len(arm_values(rows, "strict_pass", a)) for a in ARMS},
    }
    jv = {}
    for p in PAIRS:
        pr = [r for r in judge if r["pair"] == p]
        valid = [r for r in pr if not (r.get("judge_error") or "").strip()]
        jv[p] = {"rows": len(pr), "valid": len(valid)}
    S["completeness"]["judge"] = jv
    S["table1"] = {m: {a: arm_stats(arm_values(rows, m, a), k) for a in ARMS} for m, _, k in METRICS}
    S["table2_A_vs_B2"] = {m: compare(rows, m, k, "A_single", "B2_council") for m, _, k in METRICS}
    S["table3_B1_vs_B2"] = {m: compare(rows, m, k, "B1_writer", "B2_council") for m, _, k in METRICS}
    ic = defaultdict(Counter)
    for i in issues:
        ic[(i.get("phase", ""), i.get("arm", ""))][i.get("code", "")] += 1
    S["issue_codes"] = {f"{ph}|{arm}": dict(c) for (ph, arm), c in sorted(ic.items())}
    T4 = {}
    for p, (ax, ay) in PAIRS.items():
        valid = [r for r in judge if r["pair"] == p and not (r.get("judge_error") or "").strip()]
        win = sum(1 for r in valid if r.get("winner_arm") == "B2_council")
        loss = sum(1 for r in valid if r.get("winner_arm") == ax)
        tie = len(valid) - win - loss
        entry = {"n_valid": len(valid), "n_rows": sum(1 for r in judge if r["pair"] == p),
                 "B2_wins": win, "ties": tie, "B2_losses": loss,
                 "sign_p": sign_test(win, loss) if valid else None, "criteria": {}}
        for c, _ in CRITERIA:
            xs, ys = [], []
            for r in valid:
                side = {r["arm_P"]: _num(r.get(f"P_{c}")), r["arm_Q"]: _num(r.get(f"Q_{c}"))}
                if side.get(ax) is not None and side.get("B2_council") is not None:
                    xs.append(side[ax])
                    ys.append(side["B2_council"])
            entry["criteria"][c] = wilcoxon_summary(xs, ys) if xs else {"n": 0}
        T4[p] = entry
    S["table4_judge"] = T4
    T5 = {}
    for a in ARMS:
        g = arm_values(rows, "gen_seconds", a)
        e = {"n": len(g), "gen_mean": statistics.mean(g) if g else None,
             "gen_median": statistics.median(g) if g else None}
        lc = arm_values(rows, "llm_calls", a)
        e["llm_calls_mean"] = statistics.mean(lc) if lc else None
        for k in ("writer_ms", "editor_ms"):
            v = arm_values(rows, k, a)
            e[k + "_mean"] = statistics.mean(v) if v else None
        ec = arm_values(rows, "editor_changed_pct", a)
        e["editor_changed_pct"] = ({"n": len(ec), "mean": statistics.mean(ec), "median": statistics.median(ec),
                                    "max": max(ec)} if ec else {"n": 0})
        T5[a] = e
    S["table5_latency"] = T5
    return S


def md_table(head, body):
    out = ["| " + " | ".join(head) + " |", "|" + "|".join(["---"] * len(head)) + "|"]
    out += ["| " + " | ".join(str(c) for c in r) + " |" for r in body]
    return "\n".join(out)


def _f(v, d=2):
    return NO_DATA if v is None else f"{v:.{d}f}"


def render_md(S):
    L = ["# Kết quả thực nghiệm Script Council vs Single-agent", "",
         f"Sinh lúc: {S['generated_at']} (UTC). Số liệu được tính lại tự động bởi `analyze.py`.", ""]
    c = S["completeness"]
    L += ["## Độ đầy đủ dữ liệu", "",
          "- Số dòng scores.csv theo nhánh: " + ", ".join(f"{a}={n}" for a, n in c["rows_per_arm"].items()),
          "- Số kịch bản đã có kết quả kiểm duyệt nghiêm ngặt (strict): "
          + ", ".join(f"{a}={n}" for a, n in c["strict_filled_per_arm"].items()),
          "- Số cặp judge hợp lệ: " + ", ".join(f"{p}={v['valid']}/{v['rows']}" for p, v in c["judge"].items()), ""]
    body = []
    for m, label, k in METRICS:
        row = [label]
        for a in ARMS:
            s = S["table1"][m][a]
            if s["n"] == 0:
                row.append(NO_DATA)
            elif k == "bool":
                row.append(f"{s['rate']*100:.1f}% ({s['count']}/{s['n']})")
            else:
                row.append(f"{s['mean']:.2f} ± {s['sd']:.2f}; tv {s['median']:.2f} (n={s['n']})")
        body.append(row)
    L += ["## Bảng 1. Chỉ số tự động theo nhánh (trung bình ± sd; tv = trung vị; tỉ lệ cho chỉ số đúng/sai)", "",
          md_table(["Chỉ số"] + [ARM_NAME[a] for a in ARMS], body), ""]
    codes = sorted({code for d in S["issue_codes"].values() for code in d})
    if codes:
        body = []
        for key, d in S["issue_codes"].items():
            ph, arm = key.split("|", 1)
            body.append([ph, ARM_SHORT.get(arm, arm)] + [d.get(code, 0) for code in codes])
        L += ["### Số lượng issue theo mã, theo pha và nhánh", "",
              md_table(["Pha", "Nhánh"] + codes, body), ""]
    for tkey, title, ax in (("table2_A_vs_B2", "Bảng 2. So sánh A (x) và B2 (y)", "A_single"),
                            ("table3_B1_vs_B2", "Bảng 3. Ablation: B1 (x) và B2 (y)", "B1_writer")):
        body = []
        for m, label, k in METRICS:
            r = S[tkey][m]
            if r["n"] == 0:
                body.append([label, 0, NO_DATA, "", "", "", ""])
            elif k == "bool":
                body.append([label, r["n"], f"{r['rate_x']*100:.1f}%", f"{r['rate_y']*100:.1f}%",
                             f"{(r['rate_y']-r['rate_x'])*100:+.1f} điểm %", f"b={r['b']}, c={r['c']}",
                             fmt_p(r["p"]) + " (McNemar exact)"])
            else:
                body.append([label, r["n"], f"{r['mean_x']:.2f} ± {r['sd_x']:.2f}",
                             f"{r['mean_y']:.2f} ± {r['sd_y']:.2f}", f"{r['mean_diff']:+.2f}",
                             f"tv {r['median_x']:.2f} / {r['median_y']:.2f}", fmt_p(r["p"]) + " (Wilcoxon)"])
        L += [f"## {title}", "", "n = số sản phẩm ghép cặp có đủ dữ liệu ở cả hai nhánh. Hiệu = y − x. "
              "b = số cặp x đạt mà y không, c = số cặp y đạt mà x không.", "",
              md_table(["Chỉ số", "n", ARM_SHORT[ax] + " (x)", "B2 (y)", "Hiệu (y−x)", "Phụ", "p (hai phía)"], body), ""]
    L += ["## Bảng 4. LLM-judge mù (cặp đôi, đã đổi vị trí)", ""]
    body = []
    for p in PAIRS:
        e = S["table4_judge"][p]
        if e["n_valid"] == 0:
            body.append([p, 0, NO_DATA, "", "", ""])
        else:
            body.append([p, e["n_valid"], e["B2_wins"], e["ties"], e["B2_losses"],
                         fmt_p(e["sign_p"]) + f" (n không hòa = {e['B2_wins']+e['B2_losses']})"])
    L += [md_table(["Cặp", "n hợp lệ", "B2 thắng", "Hòa", "B2 thua", "p kiểm định dấu"], body), ""]
    for p, (ax, _) in PAIRS.items():
        e = S["table4_judge"][p]
        body = []
        for cr, lab in CRITERIA:
            r = e["criteria"][cr]
            if r["n"] == 0:
                body.append([lab, 0, NO_DATA, "", "", ""])
            else:
                body.append([lab, r["n"], f"{r['mean_x']:.2f} ± {r['sd_x']:.2f}", f"{r['mean_y']:.2f} ± {r['sd_y']:.2f}",
                             f"{r['mean_diff']:+.2f}", fmt_p(r["p"])])
        L += [f"### Điểm theo tiêu chí, cặp {p} (thang 1–5, cao hơn tốt hơn)", "",
              md_table(["Tiêu chí", "n", ARM_SHORT[ax], "B2: Council", "Hiệu (B2−x)", "p (Wilcoxon)"], body), ""]
    body = []
    for a in ARMS:
        e = S["table5_latency"][a]
        ec = e["editor_changed_pct"]
        body.append([ARM_NAME[a], e["n"], _f(e["gen_mean"]), _f(e["gen_median"]), _f(e["llm_calls_mean"], 1),
                     _f(e["writer_ms_mean"], 0), _f(e["editor_ms_mean"], 0),
                     NO_DATA if ec["n"] == 0 else f"{ec['mean']:.2f} / {ec['median']:.2f} / {ec['max']:.2f}"])
    L += ["## Bảng 5. Độ trễ và số lần gọi LLM (↓ thấp hơn tốt hơn)", "",
          md_table(["Nhánh", "n", "gen_seconds TB", "gen_seconds trung vị", "llm_calls TB", "writer_ms TB",
                    "editor_ms TB", "editor_changed_pct TB / trung vị / max"], body), ""]
    L += ["## Lưu ý", "",
          "- Mỗi nhánh chỉ chạy 1 lần; judge có thể thiên lệch; chỉ đo purpose `product_video`; "
          "so sánh A vs B2 là so hai đường production, B1 vs B2 mới tách riêng tác dụng của Biên tập trưởng.",
          "- Chỉ số strict cần kiểm duyệt LLM; các dòng chưa có strict bị loại khỏi phép ghép cặp tương ứng.", ""]
    return "\n".join(L)


def make_figs(rows, S, figdir):
    import matplotlib
    matplotlib.use("Agg")
    import matplotlib.pyplot as plt
    plt.rcParams["font.family"] = ["Segoe UI", "Arial", "DejaVu Sans"]
    plt.rcParams["axes.unicode_minus"] = False
    figdir.mkdir(exist_ok=True)
    w = 0.35

    def save(fig, name):
        fig.tight_layout()
        fig.savefig(figdir / name, dpi=150)
        plt.close(fig)

    def nodata(ax):
        ax.text(0.5, 0.5, NO_DATA, ha="center", va="center", transform=ax.transAxes, color="#777")

    fig, ax = plt.subplots(figsize=(8, 5))
    for j, (m, lab) in enumerate((("det_errors", "Lỗi tất định (det_errors)"),
                                  ("strict_errors", "Lỗi nghiêm ngặt (strict_errors)"))):
        means, sds = [], []
        for a in ARMS:
            v = arm_values(rows, m, a)
            means.append(statistics.mean(v) if v else 0)
            sds.append((statistics.stdev(v) / len(v) ** 0.5) if len(v) > 1 else 0)
        ax.bar([i + (j - 0.5) * w for i in range(3)], means, w, yerr=sds, capsize=4, label=lab,
               color=["#c8553d", "#6a994e"][j])
    ax.set_xticks(range(3), [ARM_SHORT[a] for a in ARMS])
    ax.set_ylabel("Số lỗi TB / kịch bản (thanh sai số: sai số chuẩn)")
    ax.set_title("Lỗi kiểm duyệt trung bình theo nhánh (thấp hơn là tốt hơn)")
    ax.legend()
    if not arm_values(rows, "strict_errors", "B2_council"):
        ax.text(0.5, 0.92, "strict_errors: chưa có dữ liệu", ha="center", transform=ax.transAxes, color="#777")
    save(fig, "fig1_errors_by_arm.png")

    fig, ax = plt.subplots(figsize=(8, 5))
    for j, (m, lab) in enumerate((("strict_pass", "Đạt kiểm duyệt nghiêm ngặt (strict_pass)"),
                                  ("in_length", "Đúng độ dài 90–150 giây (in_length)"))):
        rates = []
        for a in ARMS:
            v = arm_values(rows, m, a)
            rates.append(100 * sum(1 for x in v if x) / len(v) if v else 0)
        ax.bar([i + (j - 0.5) * w for i in range(3)], rates, w, label=lab, color=["#2a7ab9", "#e0a030"][j])
    ax.set_xticks(range(3), [ARM_SHORT[a] for a in ARMS])
    ax.set_ylim(0, 105)
    ax.set_ylabel("Tỉ lệ (%)")
    ax.set_title("Tỉ lệ đạt theo nhánh (cao hơn là tốt hơn)")
    ax.legend(loc="lower right")
    if not arm_values(rows, "strict_pass", "B2_council"):
        ax.text(0.5, 0.92, "strict_pass: chưa có dữ liệu", ha="center", transform=ax.transAxes, color="#777")
    save(fig, "fig2_pass_rate.png")

    fig, ax = plt.subplots(figsize=(8, 5))
    e = S["table4_judge"]["A_vs_B2"]
    if e["n_valid"]:
        for j, (key, arm) in enumerate((("mean_x", "A_single"), ("mean_y", "B2_council"))):
            ax.bar([i + (j - 0.5) * w for i in range(4)],
                   [e["criteria"][c].get(key) or 0 for c, _ in CRITERIA], w, label=ARM_NAME[arm], color=COLORS[arm])
        ax.set_xticks(range(4), [l for _, l in CRITERIA])
        ax.set_ylim(0, 5.3)
        ax.set_ylabel("Điểm trung bình (1–5)")
        ax.legend(loc="lower right")
    else:
        nodata(ax)
    ax.set_title(f"Điểm LLM-judge theo tiêu chí, A so với B2 (n = {e['n_valid']})")
    save(fig, "fig3_judge_scores.png")

    fig, ax = plt.subplots(figsize=(8, 4.5))
    labels = []
    parts = {"B2 thắng": [], "Hòa": [], "B2 thua": []}
    for p, ttl in (("A_vs_B2", "A so với B2"), ("B1_vs_B2", "B1 so với B2")):
        e = S["table4_judge"][p]
        n = e["n_valid"] or 1
        labels.append(f"{ttl} (n={e['n_valid']})")
        parts["B2 thắng"].append(100 * e["B2_wins"] / n)
        parts["Hòa"].append(100 * e["ties"] / n)
        parts["B2 thua"].append(100 * e["B2_losses"] / n)
    left = [0, 0]
    for (k, v), col in zip(parts.items(), ("#2a7ab9", "#bbbbbb", "#c8553d")):
        ax.barh(labels, v, left=left, label=k, color=col)
        for i, (val, l0) in enumerate(zip(v, left)):
            if val >= 6:
                ax.text(l0 + val / 2, i, f"{val:.0f}%", ha="center", va="center",
                        color="black" if col == "#bbbbbb" else "white")
        left = [a + b for a, b in zip(left, v)]
    ax.set_xlim(0, 100)
    ax.set_xlabel("Tỉ lệ cặp (%)")
    ax.set_title("Tỉ lệ thắng / hòa / thua của B2 theo LLM-judge")
    ax.legend(loc="lower center", ncol=3, bbox_to_anchor=(0.5, -0.4))
    save(fig, "fig4_win_rate.png")

    fig, ax = plt.subplots(figsize=(8, 5))
    ec = arm_values(rows, "editor_changed_pct", "B2_council")
    if ec:
        ax.hist(ec, bins=min(15, max(5, len(ec) // 2)), color="#2a7ab9", edgecolor="white")
        ax.set_xlabel("Tỉ lệ nội dung Biên tập trưởng thay đổi (%)")
        ax.set_ylabel("Số kịch bản")
    else:
        nodata(ax)
    ax.set_title(f"Phân bố mức thay đổi của Biên tập trưởng (n = {len(ec)})")
    save(fig, "fig5_editor_changed.png")

    fig, ax = plt.subplots(figsize=(8, 5))
    data = [arm_values(rows, "gen_seconds", a) for a in ARMS]
    if any(data):
        ax.boxplot([d or [0] for d in data], tick_labels=[ARM_SHORT[a] for a in ARMS], showmeans=True)
        ax.set_ylabel("Thời gian sinh (giây)")
    else:
        nodata(ax)
    ax.set_title("Thời gian sinh kịch bản theo nhánh (thấp hơn là tốt hơn)")
    save(fig, "fig6_latency.png")


def main():
    rows = load_scores(HERE / "scores.csv")
    judge = load_judge(HERE / "judge.csv")
    issues = load_issues(HERE / "scores_issues.jsonl")
    S = build_summary(rows, judge, issues)
    (HERE / "summary.json").write_text(json.dumps(S, ensure_ascii=False, indent=2), encoding="utf-8")
    (HERE / "RESULTS.md").write_text(render_md(S), encoding="utf-8")
    make_figs(rows, S, HERE / "figs")
    print("strict filled per arm:", S["completeness"]["strict_filled_per_arm"])
    print("judge:", S["completeness"]["judge"])
    print("wrote summary.json, RESULTS.md, figs/")


if __name__ == "__main__":
    main()
