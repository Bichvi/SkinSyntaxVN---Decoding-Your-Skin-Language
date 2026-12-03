"""Offline Reviewer-C audit. No production/database/network calls; immutable inputs."""
import argparse
import csv
import hashlib
import json
import math
import os
import platform
import random
import statistics
import subprocess
import sys
import traceback
import zipfile
from collections import Counter, defaultdict
from datetime import datetime, timezone
from importlib.metadata import version, PackageNotFoundError
from pathlib import Path

HERE = Path(__file__).resolve().parent
ATLAS = HERE.parent
STUDY = ATLAS.parent
REPO = STUDY.parents[1]
sys.path[:0] = [str(ATLAS / "tools"), str(STUDY / "scripts"), str(REPO / "ai-service-flask")]
from common import observations, pool, read_csv, read_json, sha, probability_metrics
from review_sheet import read_review_sheet
from human_review import agreement
from audit_atlas import validate_row
import benchmark

SEED = 20261201
ITERATIONS = 5000
METHODS = ("E1", "E2", "E3")

def dump(path, data):
    path.write_text(json.dumps(data, ensure_ascii=False, indent=2, allow_nan=False) + "\n", encoding="utf-8")

def table(path, rows, fields=None):
    with path.open("x", encoding="utf-8-sig", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=fields or list(rows[0]))
        writer.writeheader()
        writer.writerows(rows)

def percentile(values, q):
    values = sorted(values)
    point = (len(values) - 1) * q
    low = int(point)
    return values[low] + (values[min(low + 1, len(values) - 1)] - values[low]) * (point - low)

def stats(values):
    return dict(mean_ms=statistics.mean(values), p50_ms=percentile(values, .5),
                p95_ms=percentile(values, .95))

def resample_latency(raw, out):
    grouped = defaultdict(list)
    for r in raw:
        grouped[r["method"], r["question_id"]].append(r["latency_ms"])
    qids = sorted({r["question_id"] for r in raw})
    table(out / "latency_query_blocks.csv", [
        dict(method=m, question_id=q, n_repeats=len(grouped[m,q]),
             query_mean_ms=statistics.mean(grouped[m,q]),
             **{f"repeat_{i+1}_ms": t for i,t in enumerate(grouped[m,q])})
        for m in METHODS for q in qids])
    rng = random.Random(SEED)
    samples = {m: defaultdict(list) for m in METHODS}
    differences = defaultdict(list)
    for _ in range(ITERATIONS):
        draw = rng.choices(qids, k=len(qids))
        sampled_stats = {m: stats([v for q in draw for v in grouped[m,q]]) for m in METHODS}
        for m in METHODS:
            for k,v in sampled_stats[m].items():
                samples[m][k].append(v)
        for a,b in (("E2","E1"),("E3","E2")):
            differences[a+"-"+b].append(sampled_stats[a]["mean_ms"]-sampled_stats[b]["mean_ms"])
    rows=[]
    for m in METHODS:
        point = stats([r["latency_ms"] for r in raw if r["method"] == m])
        for metric,value in point.items():
            rows.append(dict(method_or_pair=m, metric=metric, estimate=value,
                             ci95_low=percentile(samples[m][metric],.025),
                             ci95_high=percentile(samples[m][metric],.975),
                             n_queries=50, n_observations=150, resamples=ITERATIONS, seed=SEED,
                             status="historical_latency_including_E3_rescoring"))
    for pair,draw in differences.items():
        a,b=pair.split("-")
        point=statistics.mean([statistics.mean(grouped[a,q])-statistics.mean(grouped[b,q]) for q in qids])
        rows.append(dict(method_or_pair=pair,metric="paired_mean_difference_ms",estimate=point,
                         ci95_low=percentile(draw,.025),ci95_high=percentile(draw,.975),
                         n_queries=50,n_observations=300,resamples=ITERATIONS,seed=SEED,
                         status="historical_same_session_descriptive"))
    table(out / "latency_query_bootstrap.csv", rows)

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out",type=Path,required=True)
    args=parser.parse_args()
    args.out.mkdir(parents=True,exist_ok=False)
    out=args.out
    raw_path=ATLAS/"results/raw/atlas-20261115"
    source=STUDY/"atlas_san_pham.json"
    manifest=read_json(raw_path/"manifest.json")
    expected=read_json(ATLAS/"audit/audit_evidence.json")
    hashes={p.name:sha(p) for p in raw_path.iterdir() if p.is_file()}
    assert hashes==expected["raw_sha256"],"Frozen raw hashes changed"
    input_files=[source,ATLAS/"catalog.csv",ATLAS/"evaluation_questions.csv",
                 ATLAS/"relevance_judgments.csv",STUDY/"ssrc_2026.zip"]
    input_files=[p for p in input_files if p.exists()]
    input_hashes={str(p.relative_to(REPO)):sha(p) for p in input_files}
    assert sha(source)==expected["source_export_sha256"]
    assert sha(ATLAS/"catalog.csv")==expected["catalog_sha256"]
    code_hashes=[dict(file=p,recorded=h,current=sha(REPO/p),matches=sha(REPO/p)==h)
                 for p,h in manifest["hashes"].items()]
    table(out/"baseline_code_hashes.csv",code_hashes)
    source_rows=read_json(source)
    catalog={f'product_{r["ma_san_pham"]}':r for r in read_csv(ATLAS/"catalog.csv")}
    assert len(catalog)==len(source_rows)==2853
    raw=observations()
    counts=Counter((r["method"],r["repeat"]) for r in raw)
    assert counts==Counter({(m,r):50 for m in METHODS for r in (1,2,3)})
    index={}
    for row in raw:
        validate_row(row,catalog)
        key=row["method"],row["question_id"],row["repeat"]
        assert key not in index
        index[key]=row
    stability=[]
    for m in METHODS:
        for q in sorted({r["question_id"] for r in raw}):
            ids=[[d["doc_id"] for d in index[m,q,r]["ranking"]] for r in (1,2,3)]
            stability.append(dict(method=m,question_id=q,identical_order=ids[0]==ids[1]==ids[2]))
    table(out/"ranking_repeat_stability.csv",stability)
    blind=pool(raw)
    expected_pairs={(q,d.removeprefix("product_")) for q,ds in blind.items() for d in ds}
    assert len(expected_pairs)==728
    forms=[]
    form_values={}
    for p in sorted((ATLAS/"annotation").glob("Phieu_*.xlsx")):
        rows=[r for _,r in read_review_sheet(p)]
        keys=[(r["question_id"],r["sku"]) for r in rows]
        assert len(keys)==len(set(keys))==728 and set(keys)==expected_pairs
        points=Counter(r["grade"].strip() for r in rows)
        forms.append(dict(file=p.name,sha256=sha(p),pairs=len(rows),blank=points[""],
                          valid=sum(points[str(i)] for i in range(3)),
                          invalid=sum(n for v,n in points.items() if v not in {"","0","1","2"})))
        input_hashes[str(p.relative_to(REPO))]=sha(p)
        form_values[p.name]={(r["question_id"],r["sku"]): int(r["grade"]) if r["grade"].strip() in {"0","1","2"} else None for r in rows}
    table(out/"human_sheet_audit.csv",forms)
    a=form_values["Phieu_Ngoc_Day_Du.xlsx"]
    b=form_values["Phieu_Vi_Day_Du.xlsx"]
    agr=agreement([(a[k],b[k]) for k in sorted(expected_pairs)])
    agr.update(status="BLOCKED_no_paired_human_grades" if agr["n_paired"]==0 else "PARTIAL_pending_author_confirmation",
               weights="linear agreement weights 1 - abs(a-b)/2; pre-adjudication only",
               order_independent=set(a)==set(b),
               reviewer_orders_differ=[r["question_id"]+":"+r["sku"] for _,r in read_review_sheet(ATLAS/"annotation/Phieu_Ngoc_Day_Du.xlsx")]!=[r["question_id"]+":"+r["sku"] for _,r in read_review_sheet(ATLAS/"annotation/Phieu_Vi_Day_Du.xlsx")])
    dump(out/"human_agreement_status.json",agr)
    candidate=defaultdict(dict)
    for r in read_csv(ATLAS/"relevance_judgments.csv"):
        candidate[r["question_id"]][r["doc_id"]]=int(r["candidate_grade"])
    candidate_pairs={(q,d) for q,ds in candidate.items() for d in ds}
    pool_rows=[]
    for q in sorted(blind):
        lists={m:[d["doc_id"] for d in index[m,q,1]["ranking"]] for m in METHODS}
        for depth in (1,5,10):
            union=set().union(*(set(v[:depth]) for v in lists.values()))
            for m in METHODS:
                others=set().union(*(set(v[:depth]) for n,v in lists.items() if n!=m))
                mine=set(lists[m][:depth])
                pool_rows.append(dict(question_id=q,depth=depth,method=m,union_pairs=len(union),
                                      own_pairs=len(mine),unique_contribution=len(mine-others),
                                      overlap_with_others=len(mine&others),
                                      known_candidate_pairs=len({(q,d) for d in union}&candidate_pairs),
                                      human_judged_pairs=sum(a.get((q,d.removeprefix("product_"))) is not None and b.get((q,d.removeprefix("product_"))) is not None for d in union)))
    table(out/"pool_depth_and_leave_one_system_out.csv",pool_rows)
    quality=[]
    coverage=[]
    for m in METHODS:
        for q,grades in candidate.items():
            order=[d["doc_id"] for d in index[m,q,1]["ranking"]]
            quality.append(dict(method=m,question_id=q,label_status="unvalidated_catalog_candidate_only",
                                **probability_metrics(order,grades)))
        for k in (5,10):
            orders=[[d["doc_id"] for d in index[m,q,1]["ranking"][:k]] for q in candidate]
            known=sum((q,d) in candidate_pairs for q,ids in zip(candidate,orders) for d in ids)
            coverage.append(dict(method=m,k=k,n_queries=len(candidate),retrieved_slots=sum(map(len,orders)),
                                 known_candidate_slots=known,unknown_slots=sum(map(len,orders))-known,
                                 human_judged_slots=0 if agr["n_paired"]==0 else None))
    table(out/"candidate_quality_by_query.csv",quality)
    table(out/"candidate_unjudged_coverage.csv",coverage)
    table(out/"candidate_quality_exploratory.csv",[
        dict(method=m,n_queries=len(candidate),label_status="unvalidated_catalog_candidate_only",
             **{k:statistics.mean(r[k] for r in quality if r["method"]==m)
                for k in ("precision_at_5","recall_at_5","mrr_at_10","ndcg_at_5","hit_at_5")})
        for m in METHODS])
    flagged={f'product_{r["ma_san_pham"]["$numberLong"]}' for r in source_rows if r.get("test_dataset")}
    missing={d for d,r in catalog.items() if not r["thanh_phan_day_du"].strip()}
    assert (len(flagged),len(missing),len(flagged&missing))==(380,157,23)
    arms={"full":set(catalog),"no_test":set(catalog)-flagged,
          "has_full_inci":set(catalog)-missing,"no_test_has_full_inci":set(catalog)-flagged-missing}
    table(out/"sensitivity_corpus_membership.csv",[
        dict(doc_id=d,test_marked=d in flagged,missing_full_inci=d in missing,
             **{k:d in ids for k,ids in arms.items()}) for d in sorted(catalog)])
    retention=[]
    for arm,allowed in arms.items():
        for m in METHODS:
            for q in sorted(blind):
                for k in (5,10):
                    ids=[d["doc_id"] for d in index[m,q,1]["ranking"][:k]]
                    retention.append(dict(arm=arm,corpus_size=len(allowed),method=m,question_id=q,k=k,
                                          original_slots=k,retained_slots=len(set(ids)&allowed),
                                          removed_slots=len(set(ids)-allowed),
                                          status="rank_filter_diagnostic_no_retrieval_rerun"))
    table(out/"sensitivity_rank_exposure.csv",retention)
    resample_latency(raw,out)
    lexical={"status":"NOT_RUN"}
    try:
        # Reuse the exact repository scorer and document construction, never fit/tune.
        from chatbot_service.hybrid_search import BM25Search
        benchmark.CONFIG=manifest["config"]
        benchmark.CSV_SOURCE=ATLAS/"catalog.csv"
        documents,_=benchmark.corpus()
        queries=read_csv(ATLAS/"evaluation_questions.csv")
        lexical_rows=[]
        score_checks=[]
        for arm,allowed in arms.items():
            engine=BM25Search([d for d in documents if d["id"] in allowed])
            for q in queries:
                hits=engine.search(q["question"],k=20)
                for rank,(doc,score) in enumerate(hits,1):
                    lexical_rows.append(dict(arm=arm,corpus_size=len(allowed),question_id=q["question_id"],
                                             rank=rank,doc_id=doc,lexical_score=score,
                                             scope="lexical_component_only_not_E2_or_E3"))
                if arm=="full":
                    tokens=engine._tokenize(q["question"])
                    for m in ("E2","E3"):
                        for d in index[m,q["question_id"],1]["ranking"]:
                            if d.get("bm25_score") is not None:
                                actual=engine._calculate_bm25(tokens,d["doc_id"])
                                score_checks.append(abs(actual-d["bm25_score"]))
        table(out/"lexical_sensitivity_rankings.csv",lexical_rows)
        lexical=dict(status="MEASURED_lexical_component_only",arms={k:len(v) for k,v in arms.items()},
                     questions_per_arm=50,matching_logged_scores=len(score_checks),
                     max_abs_logged_score_difference=max(score_checks,default=None))
    except Exception:
        (out/"lexical_failure.txt").write_text(traceback.format_exc(),encoding="utf-8")
        lexical=dict(status="BLOCKED",reason="See lexical_failure.txt")
    env={"os":platform.platform(),"python":platform.python_version(),"cpu":platform.processor(),
         "cpu_count":os.cpu_count(),"packages":{}}
    for package in ("torch","sentence-transformers","chromadb","numpy","transformers","huggingface-hub"):
        try: env["packages"][package]=version(package)
        except PackageNotFoundError: env["packages"][package]=None
    docker=subprocess.run(["docker","images","--format","{{.Repository}} {{.ID}}"],capture_output=True,text=True,timeout=45)
    (out/"docker_preflight.txt").write_text(docker.stdout+docker.stderr,encoding="utf-8")
    env["docker_exit_code"]=docker.returncode
    os.environ["HF_HUB_OFFLINE"]="1"
    os.environ["TRANSFORMERS_OFFLINE"]="1"
    from huggingface_hub.constants import HF_HUB_CACHE
    from huggingface_hub import snapshot_download
    model_preflight=[]
    for model,revision in ((manifest["embedding"],manifest["config"]["embedding_revision"]),
                           (manifest["reranker"],manifest["config"]["reranker_revision"])):
        try:
            path=snapshot_download(model,revision=revision,local_files_only=True)
            model_preflight.append(dict(model=model,revision=revision,status="AVAILABLE",path=path))
        except Exception as e:
            model_preflight.append(dict(model=model,revision=revision,status="MISSING",
                                        error=f"{type(e).__name__}: {e}"))
    env["model_cache"]=HF_HUB_CACHE
    env["model_preflight"]=model_preflight
    dump(out/"environment_preflight.json",env)
    archive=REPO/"research/ssrc_2026.zip"
    if archive.exists():
        with zipfile.ZipFile(archive) as z:
            table(out/"provided_archive_inventory.csv",[
                dict(member=i.filename,bytes=i.file_size,sha256=hashlib.sha256(z.read(i)).hexdigest())
                for i in z.infolist() if not i.is_dir()])
    dump(out/"audit_summary.json",dict(
        timestamp_utc=datetime.now(timezone.utc).isoformat(),baseline_raw_sha256=hashes,
        immutable_inputs=input_hashes,manifest_code_checks=code_hashes,
        observations=len(raw),queries=50,repeats=3,observations_per_method=150,
        stable_query_method_orders=sum(r["identical_order"] for r in stability),
        query_method_orders=len(stability),
        e2_e3_candidate_order_matches=sum(index["E2",q,r]["candidate_ids"]==index["E3",q,r]["candidate_ids"] for q in blind for r in (1,2,3)),
        pool_pairs=len(expected_pairs),candidate_pairs=len(candidate_pairs),candidate_queries=len(candidate),
        candidate_pairs_in_pool=len(candidate_pairs&{(q,d) for q,ds in blind.items() for d in ds}),
        human_forms=forms,human_agreement=agr,
        corpus_sizes={k:len(v) for k,v in arms.items()},test_missing_overlap=len(flagged&missing),
        lexical_sensitivity=lexical,bootstrap_seed=SEED,bootstrap_resamples=ITERATIONS,
        end_to_end_rerun_status="BLOCKED_missing_pinned_model_cache_and_Docker_unavailable",
        source_submission_status="BLOCKED_exact_English_PDF_TeX_and_verbatim_review_not_found"))
    assert hashes=={p.name:sha(p) for p in raw_path.iterdir() if p.is_file()}
    assert all(sha(REPO/p)==h for p,h in input_hashes.items()),"An immutable input changed"
    print(json.dumps(dict(raw_observations=len(raw),pool_pairs=len(expected_pairs),
                          paired_human_grades=agr["n_paired"],lexical=lexical),ensure_ascii=False))

if __name__=="__main__":
    main()

