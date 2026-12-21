# RAGAS benchmark: seed variance and bootstrap confidence intervals

- Date: 2026-12-21
- n = 30 queries
- Faithfulness judge seeds: 42, 123, 2026
- Bootstrap: seed 42, 10000 resamples, 95% percentile CI

## Table 1. Metrics per configuration

| Metric | semantic | hybrid_rrf | hybrid_rerank |
|---|---|---|---|
| Hit@5 | 0.667 [0.500; 0.833] | 0.700 [0.533; 0.867] | 0.733 [0.567; 0.867] |
| MRR@10 | 0.541 [0.382; 0.700] | 0.641 [0.476; 0.792] | 0.555 [0.408; 0.703] |
| nDCG@10 | 0.357 [0.256; 0.457] | 0.409 [0.302; 0.516] | 0.411 [0.295; 0.531] |
| Precision@5 (labels) | 0.353 [0.240; 0.467] | 0.400 [0.280; 0.520] | 0.447 [0.313; 0.587] |
| Recall@10 (labels) | 0.340 [0.243; 0.440] | 0.367 [0.267; 0.470] | 0.397 [0.287; 0.513] |
| Faithfulness (mean ± std, 3 seeds) | 0.626 ± 0.011 | 0.669 ± 0.024 | 0.698 ± 0.002 |
| Retrieval latency, mean s/query | 0.02 | 0.08 | 5.28 |

## Table 2. Faithfulness per judge seed

| Seed | semantic | hybrid_rrf | hybrid_rerank |
|---|---|---|---|
| 42 | 0.623 (n=30/30) | 0.642 (n=30/30) | 0.701 (n=30/30) |
| 123 | 0.617 (n=30/30) | 0.688 (n=30/30) | 0.696 (n=30/30) |
| 2026 | 0.639 (n=30/30) | 0.678 (n=30/30) | 0.697 (n=30/30) |

## Table 3. Paired differences (bootstrap over queries)

| Metric | hybrid_rrf − semantic | hybrid_rerank − hybrid_rrf |
|---|---|---|
| Hit@5 | +0.033 [-0.067; 0.167], P(≤0)=0.39 | +0.033 [-0.100; 0.167], P(≤0)=0.41 |
| MRR@10 | +0.100 [-0.002; 0.214], P(≤0)=0.03 | -0.086 [-0.242; 0.070], P(≤0)=0.86 |
| nDCG@10 | +0.052 [0.002; 0.104], P(≤0)=0.02 | +0.002 [-0.064; 0.065], P(≤0)=0.47 |
| Precision@5 (labels) | +0.047 [-0.020; 0.120], P(≤0)=0.11 | +0.047 [-0.047; 0.140], P(≤0)=0.15 |
| Recall@10 (labels) | +0.027 [-0.017; 0.070], P(≤0)=0.10 | +0.030 [-0.020; 0.083], P(≤0)=0.14 |

## Table 4. Paired Faithfulness differences (per-query mean over judge seeds, bootstrap over queries)

| Pair | Difference [95% CI] | P(≤0) | n |
|---|---|---|---|
| hybrid_rrf − semantic | +0.043 [-0.021; 0.105] | 0.09 | 30 |
| hybrid_rerank − hybrid_rrf | +0.029 [-0.053; 0.110] | 0.25 | 30 |
| hybrid_rerank − semantic | +0.072 [-0.009; 0.152] | 0.04 | 30 |

## Method

- Retrieval is deterministic for a fixed query, so seeds do not change Hit/MRR/nDCG/Precision. The uncertainty comes from the 30-query sample, hence a percentile bootstrap over queries (seed 42, 10000 resamples; CI bounds are the sorted-resample values at index int(q*(n_boot-1))). Paired differences resample the same query indices for both configurations; P(≤0) is the share of resamples with a difference ≤ 0.
- Faithfulness is re-judged by the LLM on the SAME stage-A answers under each seed at temperature 0, so the spread (sample std over seeds) measures judge variance only, not generator variance. Means are over valid (non-NaN) samples.
