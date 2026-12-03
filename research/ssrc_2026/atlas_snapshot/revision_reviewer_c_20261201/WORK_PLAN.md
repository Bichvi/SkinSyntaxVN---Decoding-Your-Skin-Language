# Reviewer C revision, 1 December 2026

1. Locate and hash the English submission, matching TeX and verbatim review. Acceptance: exact title, four English PDF pages, and correspondence established. UPDATE: found research/SSRC2026_Ngoc_Vi_Retrieval_Evaluation (1).pdf, four English pages with exact requested title and authors, SHA e37e6d0432d881e743c4e927d78c44ecb617490ec82461732ec8001716ae5c3b. Original English TeX and verbatim email remain unavailable. Revised TeX is explicitly reconstructed from the PDF. The review topics supplied in chat are a checklist, not a transcript of Reviewer C.
2. Re-audit frozen inputs, independent sheets, rankings, lexical scoring and pooling. Acceptance: machine-readable checks, preserved input hashes, no invented human grades.
3. Recompute feasible analyses with query-level resampling. Acceptance: raw derived observations, CSV estimates, seed, plots and reproducible scripts; exclusions and replay clearly distinguished from retrieval reruns.
4. Attempt model/environment preflight for full retrieval, sensitivity and load benchmarks. UPDATE: downloaded the pinned public model weights to a short-path cache after a Windows long-path failure. Primary full-retrieval session measured 450 successful calls plus nine warm-ups; supplementary exclusion, load and process-start experiments are executing sequentially. Docker remains unavailable; new measurements are a separate Windows environment. No substitute timings.
5. Prepare English scientific revisions and response matrix. Acceptance: every result traceable to files; human-review and submission-source blockers visible. An English working draft is not certified as a revision of the missing submission.
6. Compile and inspect a separate PDF; leave originals untouched. Acceptance: rendered page checks, reference checks, explicit author action list.

Completion update: all eight new runs finished with MEASURED status: 450 primary calls, 450 exclusion calls, 450 load calls and three fresh-process first requests, plus 45 separately tagged warm-ups. Human grades remain absent. The canonical deliverables are SSRC_REVISED_ENGLISH.tex/pdf, with an author-review notice. Exact source-email reconciliation and author approval remain open.

Additional audit: all 1,000 first-repeat reranker pairs exceed 512 tokens; actual preprocessing matches the reconstruction for all pairs, and the full-INCI field starts beyond the retained span for all 963 pairs where it exists. No context parameter or field order was changed in response. This is recorded as a validity limitation.

Scope: new research artifacts only. Existing unrelated mobile/backend changes are preserved. No Atlas connections, Git commit/push or baseline overwrites.

Initial HEAD: f81acd7718f44b235f3784fd75afe89b4a544294.
GitNexus lookup for `human_review`: UNKNOWN / target not found. No existing symbols will be edited; new research scripts call the frozen utilities. Existing human-scoring eligibility guards are inspected and tested.
