# Response to Reviewer C — working draft
Paper: Evaluating the Trade-off Between Retrieval Quality and Latency in Vietnamese Skincare Product Search  
Authors: Lâm Nguyễn Mỹ Ngọc and Vũ Bích Vi  
Revision date: 1 December 2026

This response is based on the review topics supplied in the task. The verbatim 30 November email was not available, so comments are not quoted or presented as an exhaustive transcription. Reconcile this draft with the original email before submission. Source is the four-page English PDF ending (1), hash e37e6d0432d881e743c4e927d78c44ecb617490ec82461732ec8001716ae5c3b. The matching original English TeX was unavailable; the revised source was reconstructed from that PDF.

| topic | status | evidence |
| --- | --- | --- |
| Source PDF and matching LaTeX | PARTIAL | English 4-page PDF identified; English source reconstructed; original TeX and exact (1)(1) identity not recovered |
| Verbatim Reviewer C mapping | BLOCKED | Email unavailable; response uses topics supplied in task |
| Independent human judgments and kappa | BLOCKED | 0 paired grades; null kappa; immutable blind forms and workflow prepared |
| Pooling coverage analysis | PARTIAL | Depth/unique-contribution counts measured; graded pool/bias metrics blocked on judgments |
| Sensitivity exclusions | PARTIAL | 3/3 full retrieval arms measured; quality blocked on judgments |
| Same-session E1/E2/E3_once | MEASURED | 450 measured calls; 150 one-score-call E3 trials |
| Cold/startup and concurrency | PARTIAL | 3/3 fresh-process points; 9/9 finite batches; HTTP/disk-cold not measured |
| Lexical scorer terminology | ADDRESSED | Executed formula stated; BM25-inspired label; 499 logged scores reproduced |
| Seeds and query statistics | ADDRESSED | 5000 paired query-block draws; 50 queries not 150 independent questions |
| Redundant rescoring/replay | ADDRESSED | Excluded from new primary timing; historical/replay controls retained separately |
| Related work | PARTIAL | Primary records checked; one automated timeout retained; author verification remains |
| AI policy and acknowledgment | PARTIAL | Original acknowledgment preserved; accessible SSRC pages did not establish AI-specific rule |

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
