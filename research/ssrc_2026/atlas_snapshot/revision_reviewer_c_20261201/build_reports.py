"""Generate evidence-linked reports from completed artifacts, never estimated runs."""
import csv
import json
import sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE.parent/"tools"))
from common import read_csv,read_json,sha
A=HERE/"analysis"
def md(rows,fields):
    return "| "+" | ".join(fields)+" |\n| "+" | ".join("---" for _ in fields)+" |\n"+"\n".join("| "+" | ".join(str(r.get(k,"")) for k in fields)+" |" for r in rows)
def measured(name):
    p=HERE/"runs"/name/"manifest.json"
    return p.exists() and read_json(p)["status"]=="MEASURED"
def main():
    primary=read_json(A/"full_once_summary.json")
    profile=read_json(A/"dataset_profile.json")
    ci=read_csv(A/"full_once_latency_ci.csv")
    sens=read_csv(A/"full_sensitivity_summary.csv") if (A/"full_sensitivity_summary.csv").exists() else []
    load=read_csv(A/"load_throughput.csv") if (A/"load_throughput.csv").exists() else []
    cold=read_csv(A/"cold_start.csv") if (A/"cold_start.csv").exists() else []
    runs=[]
    for path in sorted((HERE/"runs").iterdir()):
        if not path.is_dir() or not (path/"manifest.json").exists(): continue
        meta=read_json(path/"manifest.json")
        rows=[]
        if (path/"observations.jsonl").exists():
            with (path/"observations.jsonl").open(encoding="utf-8") as f: rows=[json.loads(x) for x in f]
        runs.append(dict(run=path.name,status=meta["status"],raw_rows=len(rows),
                         warmup_rows=sum(r.get("phase")=="warmup" for r in rows),
                         measured_rows=sum(r.get("phase")!="warmup" for r in rows),
                         errors=sum(bool(r.get("error")) for r in rows)))
    latency=[]
    for method,point in primary["points"].items():
        interval=next(r for r in ci if r["method_or_pair"]==method and r["metric"]=="mean_ms")
        latency.append(dict(method=method,queries=50,calls=150,mean_ms=f'{point["mean_ms"]:.3f}',
                            ci95=f'{float(interval["ci95_low"]):.3f} to {float(interval["ci95_high"]):.3f}',
                            median_ms=f'{point["p50_ms"]:.3f}',p95_ms=f'{point["p95_ms"]:.3f}'))
    report=f"""# Audit and experimental report: atlas-20261115 revision
Date: 1 December 2026, Asia/Bangkok. This is a technical evidence audit, not human verification or author approval.

## Document identification and limits
The supplied English file is research/SSRC2026_Ngoc_Vi_Retrieval_Evaluation (1).pdf: four pages, exact requested title and authors, SHA-256 e37e6d0432d881e743c4e927d78c44ecb617490ec82461732ec8001716ae5c3b. The task named a file ending (1)(1); byte identity to that separately named file is not established. Original English TeX was not found. The revised source is reconstructed from the English PDF, not recovered from the Vietnamese ZIP sources.

The original six-page Vietnamese PDF and five-page Vietnamese archived revision are inventoried separately in analysis/submission_search_inventory.json. None is substituted for the submitted English article. Original title, authors, corresponding-author details and acknowledgment are preserved from the English PDF. Verbatim Reviewer C email is still unavailable; the response matrix uses only the topics supplied in the task.

## Immutable primary evidence
The official source export has 2,853 Atlas SKU, SHA-256 083badbef7b4374e060876c3a3d0aaf3814cf45c77f7df994caefeb25422067f. Normalized catalog SHA-256: e8fe017f8e0e7490bd6911f162663b725691eb62d5b285c677995a8ec55cc9e9. The original three raw files match the previously audited hashes. The five source/config/query hashes in the baseline manifest also match current files. See analysis/baseline_code_hashes.csv, audit_summary.json and evidence_registry.csv.

All original 450 observations are valid: 50 queries x 3 methods x 3 repetitions, no request errors, ten distinct returned SKU and twenty distinct candidates per call, 4,500 ranking entries. All 150 method/query orders are stable across repetitions. E2/E3 have identical candidate lists in 150 paired trials. The historical 6,377-row CSV is not used as the primary corpus or a source of reported quality values.

Ten official-snapshot summary artifacts and six prepared snapshot inputs were regenerated in temporary directories and matched byte-for-byte (16/16). See analysis/published_artifact_replay.json. The old matched_historical_comparison.csv is hashed and quarantined; its obsolete-corpus results are not included in this paper. No published table or source dataset was overwritten.

## Human labels and selection bias
Both original and full-evidence versions of both author forms have 728 distinct, matching pair keys and zero entered grades. Full forms retain different reviewer orders, 485 SKU, 13,442 complete evidence lines, and correct links. The 2,853-SKU evidence export matches source fields. See analysis/full_evidence_verification.log and human_sheet_audit.csv.

There are zero paired human grades. Weighted kappa, human precision/recall/nDCG, adjudicated quality intervals and human error rates are unavailable. human_intake/agreement.json records null kappa, not zero. Its adjudication/disposition CSVs are blank templates; they are not a final judgment set.

The catalog candidate file has 30 proposed positive pairs on 26 queries, 27 inside the 728-pair pool and three outside. Thus 701 pool pairs lack even a candidate grade, while all 728 lack human grades. Legacy exploratory scoring treats missing candidate grades as zero; it does not establish nonrelevance. Within the 26-query subset, unjudged top10 slots are 240/260 E1, 235/260 E2, 233/260 E3. Candidate values are independently reproduced in analysis/candidate_quality_exploratory.csv and remain labeled unvalidated.

The query set is catalog-informed. Selecting only queries with retained targets favors questions with available fields; absent SKU/missing manufacturing-name fields caused exclusions. Thirty positives cover only 25 distinct SKU, with five reused target identities. Author-assessors have a conflict/prior-exposure risk. No claim of representative sampling or external expert validation is made.

The existing preselected 24-query, 350-pair priority subset uses prompt-category quotas and a deterministic hash, not retrieval scores. It is a practical assessment sample, not a representative estimate over all 50 queries or real traffic. Keep all deferred topics explicit.

## Pooling analysis and metric safeguards
Depth1/5/10 unions contain 105/443/728 pairs. Omitting E1/E2/E3 from depth10 loses 50/25/146 unique pairs. These are structural counts; without human labels they do not measure leave-one-system-out effectiveness. See pool_depth_and_leave_one_system_out.csv, pool_summary.json and figures/pool_coverage.pdf.

Fully judging the pool covers these methods' top5 numerators but not all catalog positives or ideal gains. Call final results pooled Recall@5 and pool-based nDCG@5 unless authors actually establish complete relevance coverage. An unknown grade is not 0; no-positive queries have undefined Recall/nDCG and are reported separately. Q046–Q050 are abstention tasks, with no recorded generated responses or measured refusal accuracy.

The new primary session contains {primary["distinct_new_query_sku_pairs"]} distinct query–SKU pairs outside the old pool ({primary["outside_original_pool_method_slots"]} method-specific slots). human_supplement contains independently shuffled, full-field, ungraded CSVs for both authors. The original 728-row forms are untouched. Original-plus-new judging requires 734 distinct pairs. Exclusion reruns introduce additional outside-pool results; human quality under exclusions remains unavailable.

tools/human_review.py is the original-run merge/adjudication/scoring workflow. score_reviewed_run.py binds original and supplemental independent files to decisions, rejects altered individual grades, checks both query confirmations, requires complete included scopes, filters SKU excluded from an arm, rejects unstable repeats, and fails on unjudged documents. It computes paired cluster intervals only after actual assessments; it has not produced study human metrics. Supplemental sheets can be supplied with repeated --ngoc/--vi arguments. See HUMAN_REVIEW_PROTOCOL.md.

## Corpus quality
There are {profile["products"]} unique IDs and no duplicate normalized names. Test-marked SKU: 380; missing full INCI: 157; overlap: 23; missing key-ingredient fields: 653; both ingredient fields absent: 36; unknown/missing skin type: {profile["missing_skin_type"]}; unknown/missing volume: {profile["missing_volume"]}. Placeholder strings such as Unknown count as missing, rather than as real field values.

Across 41 leaf categories, test records occupy 20 categories and unflagged records 21, with zero category overlap. Removing test records therefore changes category composition as well as provenance. Shared descriptions occur in 459 groups covering 1,663 SKU; shared nonempty INCI in 468 groups covering 1,717 SKU. These are text duplicates, not necessarily duplicate products. Brand/origin/manufacturing identifiers are not silently mapped using historical data.

analysis/dataset_profile.json and sensitivity_corpus_membership.csv give category counts and exclusions. Corpus arms are full=2853, no_test=2473, has_full_inci=2696, both=2339. Baseline remains full=2853. Removing products can make a query unanswerable and changes lexical statistics/ANN index construction; quality comparison requires corpus-specific scope review.

## Actual lexical implementation
The function's docstring writes standard BM25, but the executed denominator is 1 + k1*(1-b+b*length/avg_length), with tf only in the numerator. This is a BM25-inspired length-normalized term-frequency scorer, not canonical Okapi BM25. k1=1.5, b=.75; IDF=log(1+(N-df+.5)/(df+.5)). Repeated query tokens contribute repeatedly. Tokenization retains Vietnamese letters, lowercases, splits whitespace, and removes one-character tokens. Metadata is appended to content, duplicating some fields. No Vietnamese word segmentation or term-frequency saturation is applied.

Four actual lexical-index rebuilds on the full 50-query set are recorded in lexical_sensitivity_rankings.csv. All 499 logged lexical-score values available in original E2/E3 outputs match recomputation exactly. Lexical top10 orders change on 14, 7 and 22 queries for no_test, has_full_inci and both, with mean overlaps .974, .950 and .920. These are component rankings, not E2/E3 quality or full-pipeline sensitivity.

## New full-retrieval comparison
{md(latency,["method","queries","calls","mean_ms","ci95","median_ms","p95_ms"])}

Primary scope: offline query embedding through returned top10, shared corpus/index/models, fixed original hyperparameters and pinned weights. E3_once executes one logged score call on exactly twenty pairs in all 150 measurements. Nine warmups are separately tagged and excluded from the 450 measured calls. No logit replay or retained-top10 rescoring is included in this primary timing.

The original Docker environment could not start; initial cache checks found no pins. Pinned public weights were downloaded after a Windows long-path failure. The measured environment is Windows/Python3.12.7/PyTorch2.12.0/sentence-transformers5.5.1/Chroma1.4.1, four CPU threads. It differs from original Linux/Python3.11.16/PyTorch2.13.0+cpu/ST6.0.0/Chroma1.5.9. Historical-to-new differences cannot be attributed solely to removing rescoring.

Raw new manifests retain the frozen baseline config (including its original seed=20261115), while the harness's top-level effective seed=20261201 controls scheduling, global RNGs and the launch-time PYTHONHASHSEED check. The effective seed is explicit; nested historical metadata is not silently edited after the runs. Four PyTorch intra-op threads and one inter-op thread are set; process affinity/core quotas are not imposed in the Windows experiments.

The new run has 150 stable method/query orders and 150 matching E2/E3_once candidate lists. Relative to historical orders, E1 matches 47/50, E2 46/50, E3_once 46/50. This is not a ranking-equivalence replication. The old fixed-candidate replay separately preserves 150/150 orders and a maximum shared-logit difference 4.77e-7; its timing is component-only and excluded from the primary table.

The pinned cross-encoder uses a 512-token pair limit with no document chunking. analysis/tokenizer_truncation.json/csv verify tokenization against actual CrossEncoder preprocessing: all 1,000 first-repeat candidate pairs exceed the limit; all 963 pairs with available full INCI place that field's beginning beyond the retained span. This is a preprocessing observation, not a neural attribution or a quality experiment. Ingredient words may still appear in earlier descriptions/key-ingredient fields. The context limit and field ordering were not tuned on the evaluation set.

Seed=20261201 for the new schedule and timing resampling. CIs use 5,000 paired query-block draws, preserving three repeats/method and cross-method pairing. They describe variability among designed topics in one session. They are not quality intervals, 150-independent-query intervals, or deployment uncertainty. Raw outliers are retained. Related-topic dependence may remain; multithreaded HNSW builds need not be bitwise reproducible.

## Completed run inventory
{md(runs,["run","status","raw_rows","warmup_rows","measured_rows","errors"])}

Raw observations and configurations are in runs/. The primary and supplementary processes run sequentially rather than contending with each other. Ordinary desktop background activity is not controlled. Every successful reranker call is recorded with input count; failed experiments would remain visible.

## Full-pipeline exclusion ranking sensitivity
{md(sens,["arm","method","corpus_size","n_queries","changed_orders","mean_top10_overlap","new_outside_original_pool_pairs","repetitions"]) if sens else "NOT RUN/INCOMPLETE"}

These rebuild the dense and lexical indexes and execute actual fusion/reranking; they are distinct from deleting entries from old rankings. Each arm has one ranking pass over fifty queries per method. They are post-review exploratory sensitivity analyses, with no hyperparameter tuning and no human quality claims. Outside-pool pair counts in this table are per method; they are not deduplicated across methods.

## Finite-batch load and process-start observations
{md(load,["method","workers","requests","completed","errors","successful_qps","service_p50_ms","service_p95_ms","response_p95_ms","n_batches"]) if load else "PARTIAL: finite-load run not completed when this report was generated."}

Load uses one closed batch of fifty queries per method and worker count (1,2,4), shared read-only models and index, four PyTorch threads per process, and a shuffled block order. response_ms includes executor waiting; service_ms starts when a worker runs the request. QPS is successful completions divided by entire batch wall time. This is not a sustained arrival-rate test, an HTTP benchmark, or a production capacity guarantee. No repeated-batch CIs are claimed.

{md(cold,["method","query","n","model_load_s","index_build_s","first_query_ms","process_to_first_result_ms"]) if cold else "PARTIAL: fresh-process startup trials not completed when this report was generated."}

Startup trials are one Q001 request per fresh process, including model loading/index construction in process-to-first-result timing. The common harness initializes both models even for E1/E2, so this is not minimal configuration-specific startup. OS file caches are not flushed; interpreter startup is outside the internal timer. These trials do not establish disk-cold startup or a startup distribution.

## Remaining validity and submission gates
Human judgments, pre-adjudication agreement, final quality, coverage labels and refusal behavior remain BLOCKED. Production HTTP/LLM latency and real concurrency capacity remain NOT RUN. The exact English TeX and verbatim review email remain unavailable. Metadata/public-reference checks do not constitute human scientific approval. See CITATION_AND_POLICY_AUDIT.md, AI_USAGE_RECORD.md and AUTHOR_ACTIONS.md. The paper retains an author-review notice; submission_ready is false.
"""
    (HERE/"AUDIT_AND_EXPERIMENT_REPORT.md").write_text(report,encoding="utf-8")
    status=[
        dict(topic="Source PDF and matching LaTeX",status="PARTIAL",evidence="English 4-page PDF identified; English source reconstructed; original TeX and exact (1)(1) identity not recovered"),
        dict(topic="Verbatim Reviewer C mapping",status="BLOCKED",evidence="Email unavailable; response uses topics supplied in task"),
        dict(topic="Independent human judgments and kappa",status="BLOCKED",evidence="0 paired grades; null kappa; immutable blind forms and workflow prepared"),
        dict(topic="Pooling coverage analysis",status="PARTIAL",evidence="Depth/unique-contribution counts measured; graded pool/bias metrics blocked on judgments"),
        dict(topic="Sensitivity exclusions",status="PARTIAL" if len(sens)==9 else "IN_PROGRESS",evidence=f"{len(sens)//3}/3 full retrieval arms measured; quality blocked on judgments"),
        dict(topic="Same-session E1/E2/E3_once",status="MEASURED",evidence="450 measured calls; 150 one-score-call E3 trials"),
        dict(topic="Cold/startup and concurrency",status="PARTIAL",evidence=f"{len(cold)}/3 fresh-process points; {len(load)}/9 finite batches; HTTP/disk-cold not measured"),
        dict(topic="Lexical scorer terminology",status="ADDRESSED",evidence="Executed formula stated; BM25-inspired label; 499 logged scores reproduced"),
        dict(topic="Seeds and query statistics",status="ADDRESSED",evidence="5000 paired query-block draws; 50 queries not 150 independent questions"),
        dict(topic="Redundant rescoring/replay",status="ADDRESSED",evidence="Excluded from new primary timing; historical/replay controls retained separately"),
        dict(topic="Related work",status="PARTIAL",evidence="Primary records checked; one automated timeout retained; author verification remains"),
        dict(topic="AI policy and acknowledgment",status="PARTIAL",evidence="Original acknowledgment preserved; accessible SSRC pages did not establish AI-specific rule"),
    ]
    with (A/"verification_status.csv").open("w",encoding="utf-8-sig",newline="") as f:
        w=csv.DictWriter(f,fieldnames=("topic","status","evidence"));w.writeheader();w.writerows(status)
    response="""# Response to Reviewer C — working draft
Paper: Evaluating the Trade-off Between Retrieval Quality and Latency in Vietnamese Skincare Product Search  
Authors: Lâm Nguyễn Mỹ Ngọc and Vũ Bích Vi  
Revision date: 1 December 2026

This response is based on the review topics supplied in the task. The verbatim 30 November email was not available, so comments are not quoted or presented as an exhaustive transcription. Reconcile this draft with the original email before submission. Source is the four-page English PDF ending (1), hash e37e6d0432d881e743c4e927d78c44ecb617490ec82461732ec8001716ae5c3b. The matching original English TeX was unavailable; the revised source was reconstructed from that PDF.

"""
    response+=md(status,["topic","status","evidence"])
    response+="""

## C1. Human relevance judgments and inter-rater agreement — BLOCKED
Both full-evidence forms retain 728 pairs and independent orders, but neither contains grades. We do not report measured kappa or human quality. Section III-C specifies the 0/1/2 rubric, unresolved evidence, linear weights and pre-adjudication computation. human_intake/agreement.json reports n_paired=0 and null kappa. HUMAN_REVIEW_PROTOCOL.md specifies independent submission, freezing/hash checks, agreement before adjudication, and author-confirmed query eligibility. Completion requires actual assessment by both authors.

## C2. Pooling and unjudged documents — PARTIAL
Sections III-C and IV-B distinguish candidate targets from human labels, and pooled denominators from catalog-wide relevance. Figure 2 and analysis/pool_depth_and_leave_one_system_out.csv report depth1/5/10 counts and unique contributions; these are not graded leave-one-system-out metrics. The old exploration's implicit zero handling is disclosed. Human scoring rejects unjudged included documents. The new primary run introduces six distinct additional pairs; independently shuffled ungraded extensions are provided. Quality and pooling-bias effects remain blocked on actual grades and supplemental coverage.

## C3. Test-marked and missing-INCI exclusions — PARTIAL
Sections III-A and IV-C report the fixed full corpus and separate filtered arms. The experiments rebuild indexes; they do not present deleted old ranks as reruns. Corpus sizes are 2853/2473/2696/2339, with 23 records shared by the two exclusions. Full ranking changes, exposure diagnostics and lexical-only experiments are separately labeled in analysis/. No human quality improvement is claimed. Category shift, one index build/pass per sensitivity arm, absent targets and new unjudged outputs limit interpretation.

## C4. Same-session end-to-end comparison, startup and load — PARTIAL
Section III-D defines the offline full-retrieval boundary. Section IV-A/Table I/Figure 1 report a new same-session E1/E2/E3-once experiment on all fifty queries with three repetitions and nine excluded warmups. Runs for finite batches and fresh processes are documented in the experimental report. Offline service/queue timing is not production HTTP or LLM response time; OS caches are not flushed and startup trials are unreplicated. These remaining boundaries are explicit rather than described as completed production validation.

## C5. Lexical retrieval terminology — ADDRESSED
Section III-B, Eq. 2 gives the executed denominator with constant 1. The scorer is named BM25-inspired length-normalized term-frequency scoring, with metadata duplication and tokenization described. The supplied English PDF had already noted the denominator difference; this revision makes the full formula and implications explicit. The original code and all original results remain unchanged. Four lexical rebuilds reproduce 499 logged scores exactly.

## C6. Seed, uncertainty and query-level statistics — ADDRESSED WITH LIMITATIONS
Section III-D and Table I report seed 20261201 and 5,000 paired bootstrap draws over fifty query blocks, retaining all three repetitions and method pairing. Both historical seed 20261115 and software/model pins remain recorded. Intervals describe designed queries within one session; no significance claim or population-wide sampling interpretation is attached. The future human-quality script uses author-defined dependent-query clusters and a separately stated seed. No quality CI is fabricated before assessment.

## C7. Redundant rescoring and replay — ADDRESSED
The primary E3-once path scores twenty pairs once; all 150 calls have score_calls=[20]. It never replays saved logits or rescores the retained ten for timing. Original E3 and the fixed-candidate replay remain archived separately. Section IV-A notes that the replay preserves 150/150 orders, whereas the new full run matches historical orders on 47/50 E1, 46/50 E2 and 46/50 E3 queries. Different platforms/packages prevent attributing all timing changes to the optimization.

## C8. Vietnamese retrieval and production-search work — PARTIAL PENDING AUTHOR CHECK
Section II adds Vietnamese Context Search, multi-domain Vietnamese retrieval, ESCI product-search assessment and tail-latency context, while retaining relevant original references. Primary records were opened and metadata checked. One automated arXiv lookup timed out; the primary Nogueira page was checked separately. A 2025 arXiv DOI suggestion was not assigned to the distinct 2024 PACLIC proceedings record. See CITATION_AND_POLICY_AUDIT.md for sources and residual author checks.

## Editorial and authorship notes
Title and authors are unchanged. Emails, corresponding-author designations and acknowledgment are preserved from the supplied English PDF. The accessible public SSRC pages did not establish an AI-specific disclosure rule; no compliance statement or invented disclosure was inserted. AI_USAGE_RECORD.md documents assistance scope for author review. The revised article and this response require author approval; no submission has been made.
"""
    (HERE/"RESPONSE_TO_REVIEWERS.md").write_text(response,encoding="utf-8")
    (A/"run_inventory.json").write_text(json.dumps(runs,indent=2)+"\n")
    print("Reports written; measured rows:",sum(r["measured_rows"] for r in runs),"human grades: 0")
if __name__=="__main__": main()

