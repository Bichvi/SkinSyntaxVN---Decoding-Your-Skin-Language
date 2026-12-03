# Audit and experimental report: atlas-20261115 revision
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

The new primary session contains 6 distinct query–SKU pairs outside the old pool (9 method-specific slots). human_supplement contains independently shuffled, full-field, ungraded CSVs for both authors. The original 728-row forms are untouched. Original-plus-new judging requires 734 distinct pairs. Exclusion reruns introduce additional outside-pool results; human quality under exclusions remains unavailable.

tools/human_review.py is the original-run merge/adjudication/scoring workflow. score_reviewed_run.py binds original and supplemental independent files to decisions, rejects altered individual grades, checks both query confirmations, requires complete included scopes, filters SKU excluded from an arm, rejects unstable repeats, and fails on unjudged documents. It computes paired cluster intervals only after actual assessments; it has not produced study human metrics. Supplemental sheets can be supplied with repeated --ngoc/--vi arguments. See HUMAN_REVIEW_PROTOCOL.md.

## Corpus quality
There are 2853 unique IDs and no duplicate normalized names. Test-marked SKU: 380; missing full INCI: 157; overlap: 23; missing key-ingredient fields: 653; both ingredient fields absent: 36; unknown/missing skin type: 517; unknown/missing volume: 58. Placeholder strings such as Unknown count as missing, rather than as real field values.

Across 41 leaf categories, test records occupy 20 categories and unflagged records 21, with zero category overlap. Removing test records therefore changes category composition as well as provenance. Shared descriptions occur in 459 groups covering 1,663 SKU; shared nonempty INCI in 468 groups covering 1,717 SKU. These are text duplicates, not necessarily duplicate products. Brand/origin/manufacturing identifiers are not silently mapped using historical data.

analysis/dataset_profile.json and sensitivity_corpus_membership.csv give category counts and exclusions. Corpus arms are full=2853, no_test=2473, has_full_inci=2696, both=2339. Baseline remains full=2853. Removing products can make a query unanswerable and changes lexical statistics/ANN index construction; quality comparison requires corpus-specific scope review.

## Actual lexical implementation
The function's docstring writes standard BM25, but the executed denominator is 1 + k1*(1-b+b*length/avg_length), with tf only in the numerator. This is a BM25-inspired length-normalized term-frequency scorer, not canonical Okapi BM25. k1=1.5, b=.75; IDF=log(1+(N-df+.5)/(df+.5)). Repeated query tokens contribute repeatedly. Tokenization retains Vietnamese letters, lowercases, splits whitespace, and removes one-character tokens. Metadata is appended to content, duplicating some fields. No Vietnamese word segmentation or term-frequency saturation is applied.

Four actual lexical-index rebuilds on the full 50-query set are recorded in lexical_sensitivity_rankings.csv. All 499 logged lexical-score values available in original E2/E3 outputs match recomputation exactly. Lexical top10 orders change on 14, 7 and 22 queries for no_test, has_full_inci and both, with mean overlaps .974, .950 and .920. These are component rankings, not E2/E3 quality or full-pipeline sensitivity.

## New full-retrieval comparison
| method | queries | calls | mean_ms | ci95 | median_ms | p95_ms |
| --- | --- | --- | --- | --- | --- | --- |
| E1 | 50 | 150 | 3.121 | 2.128 to 5.025 | 2.123 | 3.059 |
| E2 | 50 | 150 | 31.825 | 30.162 to 33.530 | 31.541 | 42.128 |
| E3_once | 50 | 150 | 2227.853 | 2209.199 to 2248.316 | 2203.211 | 2415.058 |

Primary scope: offline query embedding through returned top10, shared corpus/index/models, fixed original hyperparameters and pinned weights. E3_once executes one logged score call on exactly twenty pairs in all 150 measurements. Nine warmups are separately tagged and excluded from the 450 measured calls. No logit replay or retained-top10 rescoring is included in this primary timing.

The original Docker environment could not start; initial cache checks found no pins. Pinned public weights were downloaded after a Windows long-path failure. The measured environment is Windows/Python3.12.7/PyTorch2.12.0/sentence-transformers5.5.1/Chroma1.4.1, four CPU threads. It differs from original Linux/Python3.11.16/PyTorch2.13.0+cpu/ST6.0.0/Chroma1.5.9. Historical-to-new differences cannot be attributed solely to removing rescoring.

Raw new manifests retain the frozen baseline config (including its original seed=20261115), while the harness's top-level effective seed=20261201 controls scheduling, global RNGs and the launch-time PYTHONHASHSEED check. The effective seed is explicit; nested historical metadata is not silently edited after the runs. Four PyTorch intra-op threads and one inter-op thread are set; process affinity/core quotas are not imposed in the Windows experiments.

The new run has 150 stable method/query orders and 150 matching E2/E3_once candidate lists. Relative to historical orders, E1 matches 47/50, E2 46/50, E3_once 46/50. This is not a ranking-equivalence replication. The old fixed-candidate replay separately preserves 150/150 orders and a maximum shared-logit difference 4.77e-7; its timing is component-only and excluded from the primary table.

The pinned cross-encoder uses a 512-token pair limit with no document chunking. analysis/tokenizer_truncation.json/csv verify tokenization against actual CrossEncoder preprocessing: all 1,000 first-repeat candidate pairs exceed the limit; all 963 pairs with available full INCI place that field's beginning beyond the retained span. This is a preprocessing observation, not a neural attribution or a quality experiment. Ingredient words may still appear in earlier descriptions/key-ingredient fields. The context limit and field ordering were not tuned on the evaluation set.

Seed=20261201 for the new schedule and timing resampling. CIs use 5,000 paired query-block draws, preserving three repeats/method and cross-method pairing. They describe variability among designed topics in one session. They are not quality intervals, 150-independent-query intervals, or deployment uncertainty. Raw outliers are retained. Related-topic dependence may remain; multithreaded HNSW builds need not be bitwise reproducible.

## Completed run inventory
| run | status | raw_rows | warmup_rows | measured_rows | errors |
| --- | --- | --- | --- | --- | --- |
| cold_E1 | MEASURED | 1 | 0 | 1 | 0 |
| cold_E2 | MEASURED | 1 | 0 | 1 | 0 |
| cold_E3_once | MEASURED | 1 | 0 | 1 | 0 |
| full_once | MEASURED | 459 | 9 | 450 | 0 |
| has_full_inci | MEASURED | 159 | 9 | 150 | 0 |
| load_full | MEASURED | 459 | 9 | 450 | 0 |
| no_test | MEASURED | 159 | 9 | 150 | 0 |
| no_test_has_full_inci | MEASURED | 159 | 9 | 150 | 0 |

Raw observations and configurations are in runs/. The primary and supplementary processes run sequentially rather than contending with each other. Ordinary desktop background activity is not controlled. Every successful reranker call is recorded with input count; failed experiments would remain visible.

## Full-pipeline exclusion ranking sensitivity
| arm | method | corpus_size | n_queries | changed_orders | mean_top10_overlap | new_outside_original_pool_pairs | repetitions |
| --- | --- | --- | --- | --- | --- | --- | --- |
| no_test | E1 | 2473 | 50 | 6 | 0.97 | 10 | 1 |
| no_test | E2 | 2473 | 50 | 10 | 0.968 | 12 | 1 |
| no_test | E3_once | 2473 | 50 | 11 | 0.9380000000000001 | 24 | 1 |
| has_full_inci | E1 | 2696 | 50 | 13 | 0.9420000000000001 | 10 | 1 |
| has_full_inci | E2 | 2696 | 50 | 16 | 0.924 | 15 | 1 |
| has_full_inci | E3_once | 2696 | 50 | 14 | 0.956 | 18 | 1 |
| no_test_has_full_inci | E1 | 2339 | 50 | 13 | 0.9380000000000001 | 17 | 1 |
| no_test_has_full_inci | E2 | 2339 | 50 | 20 | 0.924 | 23 | 1 |
| no_test_has_full_inci | E3_once | 2339 | 50 | 14 | 0.932 | 29 | 1 |

These rebuild the dense and lexical indexes and execute actual fusion/reranking; they are distinct from deleting entries from old rankings. Each arm has one ranking pass over fifty queries per method. They are post-review exploratory sensitivity analyses, with no hyperparameter tuning and no human quality claims. Outside-pool pair counts in this table are per method; they are not deduplicated across methods.

## Finite-batch load and process-start observations
| method | workers | requests | completed | errors | successful_qps | service_p50_ms | service_p95_ms | response_p95_ms | n_batches |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| E3_once | 2 | 50 | 50 | 0 | 0.45918088263358914 | 3970.9909000011976 | 5387.940595000691 | 104940.52662500144 | 1 |
| E3_once | 4 | 50 | 50 | 0 | 0.6932502640566288 | 5701.875499999005 | 5873.840185000881 | 68935.46214999478 | 1 |
| E1 | 1 | 50 | 50 | 0 | 650.3345971049681 | 1.370199999655597 | 1.7039649981597904 | 68.71076000461471 | 1 |
| E2 | 2 | 50 | 50 | 0 | 33.120858609172735 | 58.830999998463085 | 80.7017450017156 | 1437.9265950003173 | 1 |
| E2 | 4 | 50 | 50 | 0 | 34.72159048221896 | 112.93110000042361 | 172.84958000054758 | 1387.4517399999604 | 1 |
| E3_once | 1 | 50 | 50 | 0 | 0.44135658119923504 | 2259.158300003037 | 2394.9801050010137 | 107748.78532999719 | 1 |
| E1 | 2 | 50 | 50 | 0 | 1069.2808444639438 | 1.6803500002424698 | 2.30698500163271 | 42.86182500072755 | 1 |
| E2 | 1 | 50 | 50 | 0 | 33.07767597572938 | 30.515599995851517 | 38.31261499944958 | 1441.1357900011353 | 1 |
| E1 | 4 | 50 | 50 | 0 | 1404.900856256425 | 2.6578999968478456 | 3.2681849988875906 | 31.754644999455195 | 1 |

Load uses one closed batch of fifty queries per method and worker count (1,2,4), shared read-only models and index, four PyTorch threads per process, and a shuffled block order. response_ms includes executor waiting; service_ms starts when a worker runs the request. QPS is successful completions divided by entire batch wall time. This is not a sustained arrival-rate test, an HTTP benchmark, or a production capacity guarantee. No repeated-batch CIs are claimed.

| method | query | n | model_load_s | index_build_s | first_query_ms | process_to_first_result_ms |
| --- | --- | --- | --- | --- | --- | --- |
| E1 | Q001 | 1 | 7.924277600002824 | 16.254835500003537 | 33.20969999913359 | 27049.688900006004 |
| E2 | Q001 | 1 | 7.782335600000806 | 15.803379500001029 | 52.08580000180518 | 26311.872400001448 |
| E3_once | Q001 | 1 | 8.012543800003186 | 15.392077500000596 | 2225.9459999986575 | 28239.567800002987 |

Startup trials are one Q001 request per fresh process, including model loading/index construction in process-to-first-result timing. The common harness initializes both models even for E1/E2, so this is not minimal configuration-specific startup. OS file caches are not flushed; interpreter startup is outside the internal timer. These trials do not establish disk-cold startup or a startup distribution.

## Remaining validity and submission gates
Human judgments, pre-adjudication agreement, final quality, coverage labels and refusal behavior remain BLOCKED. Production HTTP/LLM latency and real concurrency capacity remain NOT RUN. The exact English TeX and verbatim review email remain unavailable. Metadata/public-reference checks do not constitute human scientific approval. See CITATION_AND_POLICY_AUDIT.md, AI_USAGE_RECORD.md and AUTHOR_ACTIONS.md. The paper retains an author-review notice; submission_ready is false.
