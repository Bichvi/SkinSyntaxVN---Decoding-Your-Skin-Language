# Reviewer C revision — 01/12/2026

Open **SSRC_REVISED_ENGLISH.pdf** and **SSRC_REVISED_ENGLISH.tex**. The paper has four English pages and retains its title, authors, corresponding-author details and acknowledgment.

The source was reconstructed from the supplied four-page English PDF ending (1). Original English TeX and the verbatim Reviewer C email were not found. The response is therefore a working mapping of the topics supplied in the task. The paper and response require author approval.

## Deliverables
- RESPONSE_TO_REVIEWERS.md: topic-by-topic changes, evidence, locations and BLOCKED/PARTIAL items.
- AUDIT_AND_EXPERIMENT_REPORT.md: original-data audit, completed experiments and limitations.
- analysis/verification_status.csv: machine-readable evidence status.
- runs/: raw JSONL, manifests and supplementary console logs.
- analysis/: per-query/aggregate CSVs, bootstrap intervals, pooling, exclusions and input checks.
- figures/: reproducible scientific plots.
- HUMAN_REVIEW_PROTOCOL.md and AUTHOR_ACTIONS.md: independent assessment and remaining human work.
- human_intake/: blank 728-pair adjudication templates and null agreement result.
- human_supplement/: two separately ordered six-pair extensions with full evidence, no grades.
- human_intake_extended/: blank 734-pair templates and null agreement result.
- score_reviewed_run.py and merge_human_inputs.py: tools for actual independently completed sheets.
- REPRODUCE.md: commands, seeds, runtime differences and timing boundaries.
- CITATION_AND_POLICY_AUDIT.md and AI_USAGE_RECORD.md: sources, checks, unresolved editorial policy.
- qa/: PDF extraction/render checks and final verification.

All eight new runs completed: 450 primary full-retrieval calls, 450 filtered-corpus calls, 450 finite-load calls and three fresh-process first requests. Forty-five warmups are separately tagged. Original 450-observation baseline and the official 2,853-SKU snapshot remain unchanged.

There are **zero human grades**. No human quality metric or measured kappa is supplied. The original 728 pairs plus six new primary-run pairs require assessment if reporting quality for the new primary run. Filtered-corpus relevance comparisons need further judging.

The default source cache was initially empty and Docker unavailable. The pinned public weights were subsequently downloaded and the new experiments used Windows. Original Linux and new Windows timing values are separate experiments. The nested benchmark config retains the original seed 20261115; the new harness uses its explicit top-level seed 20261201 for scheduling, global RNGs and hash-seed checks. This is recorded rather than silently rewriting raw manifests.

analysis/audit_summary.json and environment_preflight.json preserve the **initial** audit/preflight state. Their missing-model and missing-English-PDF observations were subsequently resolved in part. Read analysis/STATUS_RESOLUTION.json, verification_status.csv and qa/FINAL_VERIFICATION.json for final status; original English TeX, verbatim review and human grades remain unavailable.

The distribution ZIP excludes model caches, temporary build probes and obsolete draft outputs. It is a revision packet for this repository and requires the official existing dataset and dependencies to rerun; it is not a standalone copy of the production system.

