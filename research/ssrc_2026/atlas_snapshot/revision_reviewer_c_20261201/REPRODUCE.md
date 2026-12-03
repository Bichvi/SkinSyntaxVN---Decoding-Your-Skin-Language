# Reproduction instructions

Run from the repository root in PowerShell. Use fresh output directories; baseline and original sheets are read-only inputs.

```powershell
$rev = 'research/ssrc_2026/atlas_snapshot/revision_reviewer_c_20261201'
python -X utf8 "$rev/audit_revision.py" --out "$rev/analysis_recheck"
python -X utf8 "$rev/inventory_submission.py"
python -X utf8 "$rev/make_figures.py"
python -X utf8 "$rev/summarize_followup.py"
```

The audit independently rechecks hashes, all 450 original observations, pair keys, sheet grades, candidate/unjudged coverage, pool depths, query-block intervals, four lexical corpora and 499 logged lexical scores. Its initial preflight captures the empty default model cache; later downloaded pins and measured-run manifests supersede that initial availability observation. Audit resampling uses 5,000 draws, seed 20261201. Generated tables/figures may be recreated; immutable raw inputs must not be overwritten.

## Model and full retrieval runs
The pinned public models were downloaded with only JSON, safetensors and tokenizer data. Remote Python/training scripts were not downloaded or executed. The cache is outside the study packet:
`D:/xampp/htdocs/.ssrc-models`.
Use `download_models.py` if the weights are missing; check available disk capacity. The two model revisions are in the frozen config and download log.

```powershell
$env:PYTHONHASHSEED = '20261201'
$env:OMP_NUM_THREADS = '4'
python -u -X utf8 "$rev/benchmark_full_once.py" --cache 'D:/xampp/htdocs/.ssrc-models' --out "$rev/runs/NEW_full" --arm full
python -u -X utf8 "$rev/supplementary_once.py" --cache 'D:/xampp/htdocs/.ssrc-models' --out "$rev/runs/NEW_no_test" --arm no_test --mode sensitivity
python -u -X utf8 "$rev/supplementary_once.py" --cache 'D:/xampp/htdocs/.ssrc-models' --out "$rev/runs/NEW_has_inci" --arm has_full_inci --mode sensitivity
python -u -X utf8 "$rev/supplementary_once.py" --cache 'D:/xampp/htdocs/.ssrc-models' --out "$rev/runs/NEW_both" --arm no_test_has_full_inci --mode sensitivity
python -u -X utf8 "$rev/supplementary_once.py" --cache 'D:/xampp/htdocs/.ssrc-models' --out "$rev/runs/NEW_load" --arm full --mode load
python -u -X utf8 "$rev/benchmark_full_once.py" --cache 'D:/xampp/htdocs/.ssrc-models' --out "$rev/runs/NEW_cold_E1" --arm full --cold-method E1
```

Repeat the final command in a new process for E2 and E3_once. Run each experiment **sequentially**, without another benchmark competing for the CPU. The suite runner automates the fixed named supplementary runs after the primary manifest reaches MEASURED; it must not be rerun into existing directories.

The primary session has 450 measurements plus nine separately tagged warm-ups. Each sensitivity arm has one pass over 50 queries per method plus nine warm-ups; this is ranking sensitivity, not a quality experiment. The finite-load sweep uses one 50-query batch per method/worker combination. It reports both service time and response time including executor waiting. A fresh-process startup trial includes loading and index construction, with OS caches left intact. None of these calls traverse HTTP, Atlas or an LLM.

Use the recorded Windows package versions in run manifests for the new measurements. The historical Docker environment uses other versions and is a separate experiment. Chroma HNSW multithreaded building is not guaranteed bitwise deterministic. Fixed seeds are not a guarantee of identical candidates on another platform.

## Human assessment
Use the commands and safeguards in HUMAN_REVIEW_PROTOCOL.md. The existing human scorer is deliberately not run on the blank sheets. Its cluster bootstrap seed is 20261115, distinct from the new timing-analysis seed 20261201. Every reported sample count must refer to eligible queries rather than repeated calls.

## Typesetting and checks
```powershell
tectonic --untrusted --keep-logs --keep-intermediates "$rev/SSRC_REVISED_ENGLISH.tex"
python -X utf8 "$rev/check_pdf.py"
python -X utf8 -m unittest discover -s research/ssrc_2026/atlas_snapshot/tools -p 'test_*.py' -v
python -X utf8 -m unittest discover -s $rev -p 'test_revision.py' -v
```

Tectonic uses its XeTeX engine; this is not a claim that a standalone XeLaTeX binary was run. A standalone XeLaTeX installation can compile the source twice with `-no-shell-escape`. Times New Roman is used for consistency with the supplied PDF. Keep generated table inputs and figures next to the TeX source. The report remains subject to author approval and missing-review reconciliation.

