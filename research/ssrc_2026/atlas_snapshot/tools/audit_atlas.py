"""Independently reconcile the frozen run and profile the exported catalog."""
import math
import re
import shutil
import statistics
import subprocess
import sys
import tempfile
import unicodedata
from collections import Counter, defaultdict
from datetime import datetime
from pathlib import Path

from common import (
    ATLAS, AUDIT, METRICS, METRIC_NAMES, METHODS, RAW, REPO, STUDY, observations,
    pool, probability_metrics, read_csv, read_json, save_csv, sha, write_json,
)


def norm(value):
    value = unicodedata.normalize("NFKC", value).casefold()
    return " ".join(value.split())


def equal(actual, expected, label):
    if actual != expected:
        raise ValueError(f"{label}: mismatch: {actual!r} != {expected!r}")


def near(actual, expected, label):
    if not math.isclose(float(actual), float(expected), rel_tol=1e-12, abs_tol=1e-10):
        raise ValueError(f"{label}: inconsistent numeric value")


def endures(value):
    return norm(value) not in {"", "unknown", "none", "null", "n/a", "nan"}


def product_audit(source, catalog, flagged, data):
    quality = {}
    for group, ids in (("all", set(catalog)), ("flagged", flagged), ("unflagged", catalog.keys() - flagged)):
        rows = [catalog[sku] for sku in ids]
        quality[group] = dict(
            products=len(rows),
            missing_full_ingredients=sum(not endures(row["thanh_phan_day_du"]) for row in rows),
            missing_key_ingredients=sum(not endures(row["thanh_phan_chinh"]) for row in rows),
            missing_both_ingredient_fields=sum(not endures(row["thanh_phan_day_du"]) and
                                               not endures(row["thanh_phan_chinh"]) for row in rows),
            missing_skin_type=sum(not endures(row["loai_da"]) for row in rows),
            missing_volume=sum(not endures(row["dung_tich"]) for row in rows),
            category_count=len({row["loai_san_pham"] for row in rows}),
        )
    category = defaultdict(Counter)
    for sku, row in catalog.items():
        stat = category[row["loai_san_pham"]]
        stat["all"] += 1
        stat["flagged"] += sku in flagged
        stat["missing_full_ingredients"] += not endures(row["thanh_phan_day_du"])
    category_rows = [
        dict(category=name, total=stat["all"], flagged=stat["flagged"],
             unflagged=stat["all"] - stat["flagged"], missing_full_ingredients=stat["missing_full_ingredients"])
        for name, stat in sorted(category.items(), key=lambda item: (-item[1]["all"], item[0]))
    ]
    save_csv(AUDIT / "category_distribution.csv", category_rows[0].keys(), category_rows)
    duplicates = {}
    for key in ("ten_san_pham", "mo_ta", "thanh_phan_day_du"):
        groups = Counter(norm(row[key]) for row in catalog.values() if endures(row[key]))
        duplicates[key] = dict(repeated_groups=sum(n > 1 for n in groups.values()),
                               sku_in_groups=sum(n for n in groups.values() if n > 1))
    family = Counter(re.sub(r"\b\d+(?:[.,]\d+)?\s*(?:ml|mg|g|l|oz)\b", "<size>",
                            norm(row["ten_san_pham"])) for row in catalog.values())
    duplicates["title_ignoring_size"] = dict(repeated_groups=sum(n > 1 for n in family.values()),
                                             sku_in_groups=sum(n for n in family.values() if n > 1))
    exposure = []
    for method in METHODS:
        group = [r for r in data if r["repeat"] == 1 and r["method"] == method]
        for k in (5, 10):
            lists = [[x["doc_id"] for x in row["ranking"][:k]] for row in group]
            exposure.append(dict(method=method, k=k, queries=len(lists),
                                 flagged_slots=sum(sku in flagged for seq in lists for sku in seq),
                                 missing_full_ingredient_slots=sum(
                                     not endures(catalog[sku]["thanh_phan_day_du"]) for seq in lists for sku in seq),
                                 slots=sum(map(len, lists)),
                                 queries_with_flagged=sum(bool(flagged.intersection(seq)) for seq in lists)))
    save_csv(AUDIT / "ranking_exposure.csv", exposure[0].keys(), exposure)
    return dict(groups=quality, duplicate_checks=duplicates, raw_status=dict(Counter(x["trang_thai"] for x in source)),
                no_brand_name=sum(not row["thuong_hieu"] for row in catalog.values()),
                no_origin_name=sum(not row["xuat_xu_thuong_hieu"] for row in catalog.values()),
                no_manufacture_name=sum(not row["noi_san_xuat"] for row in catalog.values()))


def validate_row(row, catalog):
    ids = [item["doc_id"] for item in row["ranking"]]
    candidates = row["candidate_ids"]
    equal((len(ids), len(set(ids)), len(candidates), len(set(candidates))), (10, 10, 20, 20), "unique ranks/candidates")
    equal(set(ids).issubset(candidates) and set(candidates).issubset(catalog), True, "catalog coverage")
    equal(row["error"], None, "request error")
    method = row["method"]
    stage_names = ["embed_ms", "dense_ms"]
    if method != "E1":
        stage_names += ["bm25_ms", "rrf_ms"]
    if method == "E3":
        stage_names += ["rerank_ms"]
        values = [item["rerank_score"] for item in row["ranking"]]
        equal(all(math.isfinite(v) for v in values), True, "reranker scores")
    stages = [row[name] for name in stage_names]
    equal(all(math.isfinite(v) and v >= 0 for v in [*stages, row["latency_ms"], row["cpu_ms"]]),
          True, "finite timings")
    equal(sum(stages) <= row["latency_ms"] + 1e-6, True, "nested stage clocks")


def verify_tables(data, rank_index, candidate_grades):
    quality = {row["method"]: row for row in read_csv(METRICS / "quality.csv")}
    latency = {(row["method"], int(row["repeat"])): row
               for name in ("latency.csv", "latency_by_repeat.csv") for row in read_csv(METRICS / name)}
    for method in METHODS:
        scores = [probability_metrics([x["doc_id"] for x in rank_index[(1, method, qid)]["ranking"]], grades)
                  for qid, grades in candidate_grades.items()]
        equal(int(quality[method]["n"]), len(scores), "quality denominator")
        for key in METRIC_NAMES:
            near(quality[method][key], statistics.mean(row[key] for row in scores), f"{method}:{key}")
        for repeat in range(4):
            group = [r for r in data if r["method"] == method and (repeat == 0 or r["repeat"] == repeat)]
            values = [r["latency_ms"] for r in group]
            reported = latency[method, repeat]
            equal(int(reported["n"]), len(values), "latency denominator")
            stats = dict(mean_ms=statistics.mean(values), p50_ms=statistics.median(values),
                         p95_ms=statistics.quantiles(values, n=100, method="inclusive")[94],
                         min_ms=min(values), max_ms=max(values))
            for key, value in stats.items():
                near(reported[key], value, f"{method}:{repeat}:{key}")


def replay_csvs():
    # Compare the complete previously published tables to a temp-only replay.
    sys.path.insert(0, str(STUDY / "scripts"))
    import paper_tables
    import summarize
    from analyze_atlas import compare_historical

    original_questions = read_csv(STUDY / "evaluation_questions.csv")
    _, _, prior = summarize.load_run(STUDY / "results/raw/main-20261115", original_questions)
    summarize.ROOT, summarize.CSV_SOURCE, paper_tables.ROOT = ATLAS, ATLAS / "catalog.csv", ATLAS
    with tempfile.TemporaryDirectory() as scratch:
        base = Path(scratch)
        out = base / "metrics"
        sys.argv = ["summarize.py", "--run-id", RAW.name, "--out-dir", str(out)]
        summarize.main()
        grade_map = defaultdict(dict)
        for row in read_csv(ATLAS / "relevance_judgments.csv"):
            grade_map[row["question_id"]][row["doc_id"]] = int(row["candidate_grade"])
        _, _, current = summarize.load_run(RAW, read_csv(ATLAS / "evaluation_questions.csv"))
        rows = compare_historical(prior, current, grade_map)
        summarize.write_csv(out / "matched_historical_comparison.csv", rows)
        sys.argv = ["paper_tables.py", "--run-id", RAW.name, "--metrics-dir", str(out),
                    "--output", str(out / "paper_tables.md")]
        paper_tables.main()
        files = sorted(p.name for p in out.iterdir())
        equal(files, sorted(p.name for p in METRICS.iterdir()), "published artifact inventory")
        for name in files:
            equal(sha(out / name), sha(METRICS / name), name)
        presentation = replay_presentation(base, out)
    return files, presentation


def replay_presentation(base, metrics):
    import atlas_latex
    import plot_results
    import report_atlas

    root = base / "snapshot"
    root.mkdir()
    shutil.copy2(ATLAS / "snapshot_manifest.json", root)
    shutil.copytree(RAW, root / "results/raw" / RAW.name)
    shutil.copytree(metrics, root / "results/metrics" / RAW.name)
    for module in (report_atlas, atlas_latex):
        module.ATLAS = root
        sys.argv = [module.__name__, "--run-id", RAW.name]
        module.main()
    names = [f"REPORT_{RAW.name}.md", f"EXPERIMENT_{RAW.name}.tex"]
    for name in names:
        equal(sha(root / "results" / name), sha(ATLAS / "results" / name), name)
    figures = base / "figures"
    sys.argv = ["plot_results", "--metrics-dir", str(metrics), "--out-dir", str(figures)]
    plot_results.main()
    originals = ATLAS / "results/figures" / RAW.name
    for path in sorted(figures.glob("*.png")):
        equal(sha(path), sha(originals / path.name), path.name)
        names.append(path.name)
    renderer = shutil.which("pdftoppm")
    if renderer:
        for path in sorted(figures.glob("*.pdf")):
            for side, pdf in (("new", path), ("original", originals / path.name)):
                subprocess.run([renderer, "-r", "110", "-png", "-singlefile", str(pdf),
                                str(base / side)], check=True, capture_output=True)
            equal(sha(base / "new.png"), sha(base / "original.png"), path.name)
            names.append(path.name)
    return names


def replay_snapshot_inputs():
    import prepare_atlas

    names = ("catalog.csv", "evaluation_questions.csv", "relevance_judgments.csv",
             "label_recheck.csv", "snapshot_manifest.json", "configs/benchmark.json")
    with tempfile.TemporaryDirectory() as scratch:
        prepare_atlas.ATLAS = Path(scratch) / "prepared"
        prepare_atlas.CATALOG = prepare_atlas.ATLAS / "catalog.csv"
        prepare_atlas.prepare()
        for name in names:
            equal(sha(prepare_atlas.ATLAS / name), sha(ATLAS / name), name)
    return names


def main():
    AUDIT.mkdir(exist_ok=True)
    before = {p.name: sha(p) for p in sorted(RAW.iterdir())}
    manifest = read_json(RAW / "manifest.json")
    snapshot = read_json(ATLAS / "snapshot_manifest.json")
    export = STUDY / snapshot["source_file"]
    input_hashes = {name: sha(REPO / name) for name in manifest["hashes"]}
    equal(input_hashes, manifest["hashes"], "manifest hashes")
    equal(sha(export), snapshot["source_sha256"], "source export SHA")
    equal(sha(ATLAS / "catalog.csv"), snapshot["normalized_catalog_sha256"], "catalog SHA")
    equal(sha(ATLAS / "catalog.csv"), read_json(RAW / "corpus.json")["source_csv_sha256"], "indexed source SHA")
    equal(sha(STUDY / "scripts/prepare_atlas.py"), snapshot["preparation_script_sha256"], "prepare script SHA")
    equal(manifest["config"], read_json(ATLAS / "configs/benchmark.json"), "frozen configuration")
    equal(datetime.fromisoformat(manifest["finished_utc"]) > datetime.fromisoformat(manifest["started_utc"]), True,
          "run timestamps")
    catalog_rows = read_csv(ATLAS / "catalog.csv")
    catalog = {"product_" + row["ma_san_pham"]: row for row in catalog_rows}
    source = read_json(export)
    raw_ids = {"product_" + d["ma_san_pham"]["$numberLong"] for d in source}
    flagged = {"product_" + d["ma_san_pham"]["$numberLong"] for d in source if d.get("test_dataset")}
    equal(raw_ids, set(catalog), "source versus indexed IDs")
    equal((len(source), len(catalog_rows), len(catalog), manifest["config"]["expected_documents"]),
          (2853, 2853, 2853, 2853), "SKU count")
    questions = {q["question_id"]: q for q in read_csv(ATLAS / "evaluation_questions.csv")}
    historical_questions = {q["question_id"]: q["question"] for q in read_csv(STUDY / "evaluation_questions.csv")}
    equal({qid: q["question"] for qid, q in questions.items()}, historical_questions, "frozen question texts")
    data = observations()
    index = {(r["repeat"], r["method"], r["question_id"]): r for r in data}
    expected = {(r, m, q) for r in (1, 2, 3) for m in METHODS for q in questions}
    equal(len(data), 450, "raw observation count")
    equal(set(index), expected, "schedule")
    equal(manifest["errors"], 0, "manifest errors")
    for repeat in (1, 2, 3):
        equal([r["sequence"] for r in data if r["repeat"] == repeat], list(range(1, 151)), "request order")
    for row in data:
        validate_row(row, catalog)
    for repeat, method, qid in index:
        row = index[(repeat, method, qid)]
        signature = lambda obs: [r["doc_id"] for r in obs["ranking"]]
        equal(signature(row), signature(index[1, method, qid]), "rank stability")
        if method == "E3":
            equal(row["candidate_ids"], index[repeat, "E2", qid]["candidate_ids"], "ordered E2/E3 pool")
    grades = defaultdict(dict)
    for row in read_csv(ATLAS / "relevance_judgments.csv"):
        qid, doc = row["question_id"], row["doc_id"]
        field = row["evidence_source"].rsplit(":", 1)[1]
        value, evidence = norm(catalog[doc][field]), norm(row["evidence_value"])
        equal(row["adjudicated_grade"], "", "human grading status")
        equal(evidence in value if field == "thanh_phan_day_du" else evidence == value, True, "catalog evidence")
        equal(doc in grades[qid], False, "duplicate candidate labels")
        grades[qid][doc] = int(row["candidate_grade"])
    equal(set(grades), {q for q in questions if questions[q]["label_status"] == "candidate_catalog_rule"},
          "quality scope")
    verify_tables(data, index, grades)
    files, presentation = replay_csvs()
    prepared = replay_snapshot_inputs()
    union = {(qid, sku) for qid, ids in pool(data).items() for sku in ids}
    old_pool = {(r["question_id"], r["doc_id"]) for r in read_csv(METRICS / "annotation_pool.csv")}
    equal(union.issubset(old_pool), True, "published annotation pool coverage")
    label_occurrences = Counter(sku for rs in grades.values() for sku in rs)
    all_counts = Counter(q["group"] for q in questions.values())
    scored_counts = Counter(questions[q]["group"] for q in grades)
    dataset = product_audit(source, catalog, flagged, data)
    after = {p.name: sha(p) for p in sorted(RAW.iterdir())}
    equal(before, after, "raw bytes preserved")
    write_json(AUDIT / "audit_evidence.json", dict(
        raw_sha256=before, checked_manifest_hashes=input_hashes, source_export_sha256=sha(export),
        catalog_sha256=sha(ATLAS / "catalog.csv"), observations=len(data), rank_rows=4500,
        query_count=len(questions), candidate_queries=len(grades), candidate_positive_count=sum(label_occurrences.values()),
        candidate_distinct_sku=len(label_occurrences), reused_positive_sku=sum(v > 1 for v in label_occurrences.values()),
        group_counts=all_counts, scored_group_counts=scored_counts,
        paired_equal_candidate_lists=150, repeat_rank_changes=0, matching_published_resources=files,
        matching_published_presentation=presentation, matching_prepared_resources=prepared,
        strict_pool_pairs=len(union), old_pool_pairs=len(old_pool), old_pool_extras=sorted(old_pool - union),
        flagged_count=len(flagged), dataset=dataset,
    ))
    print(f"Verified {len(data)} observations, {len(files)} published tables, "
          f"{len(union)} blind pairs and unchanged raw SHA-256.")


if __name__ == "__main__":
    main()
