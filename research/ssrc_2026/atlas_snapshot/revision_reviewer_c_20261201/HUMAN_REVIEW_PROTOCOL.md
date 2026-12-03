# Independent human assessment and adjudication

## Current state and scope
The four supplied workbooks each contain the same 728 pairs and zero entered grades. Use the two full-evidence forms in the original annotation directory. Their independent orders and all source evidence are preserved. No separate AI judgments or inferred human values are supplied. Existing full grading guidelines remain applicable.

Only the authors' private grading materials should be shared with the assessors before independent submission. Analytical outputs here contain method identities and candidate-label diagnostics and must not be added to their blind forms. Assessors built the system and may already know products or provisional targets; method blinding cannot remove that conflict or prior exposure.

## Rubric, examples and unresolved cases
- **2:** correct SKU/variant and direct evidence for a requested product or facet.
- **1:** related evidence that supports only part of a requirement, without establishing a wrong requested SKU as correct.
- **0:** irrelevant result or demonstrably wrong SKU/size/variant.
- **Blank + source note:** evidence is insufficient to decide. This is an unresolved judgment, never a numeric zero.

If a question names the 473 ml formulation, a 236 ml SKU is 0 for that requested formulation even if both list Niacinamide. For a request for facial sunscreen, an unrelated body product sharing a filter is not a direct match. Explicit evidence controls the grade; product similarity does not.

For a comparison of 236 ml and 473 ml products, a document for the correct 236 ml SKU can be 2 for that comparison side; it cannot cover the 473 ml side. Retrieve both sides to establish set completeness. A missing manufacturing name cannot be replaced by a brand country or an unmapped numeric ID. Leave the decision unresolved if that missing field determines relevance. Missing INCI is not proof that an ingredient is absent.

## Independent submission, agreement and adjudication
1. Preserve issued row order and keys. Grade independently, include field/evidence notes, save each completed file separately, and record its hash and assessment date.
2. Run the existing checker on each sheet:
   `python ../tools/check_review_completion.py PATH_TO_SHEET.xlsx --report NEW_MISSING_REPORT.csv`
   Paths in these command examples are relative to this revision directory. A blank-sheet exit code of 2 means assessment is incomplete, not a tool failure.
3. Freeze both submissions. Run:
   `python ../tools/human_review.py merge --ngoc NGOC.xlsx --vi VI.xlsx --out NEW_INTAKE_DIRECTORY`
   Verify the actual parser with `--help`. It outputs pre-adjudication agreement, untouched individual grades, a decision template, and query dispositions. The delivered intake directory contains only the current blank submissions, not adjudicated truth.
4. Report the 3x3 matrix, exact agreement, paired denominator, missing counts, and **linear weighted kappa**, weights 1 - abs(i-j)/2. Report ranking and abstention scopes separately. The all-pair statistic may be affected by out-of-scope all-zero grades. State the weighting; do not choose linear/quadratic weights after seeing a favorable value. No paired grades means kappa is undefined. The current result is null, not 0.
5. Resolve disagreements only after agreement has been saved. Both authors inspect source fields and record a final grade and reason. Do not edit either original grade. If evidence remains insufficient, exclude the query with a reason; do not silently fill zero.
6. Both authors confirm all query dispositions. Eligible ranking queries use answerability=yes, coverage=pool (or complete only after an actual catalog-wide search), and a justified cluster_id. Other queries use excluded with partial/no/ambiguous/deferred and a reason. Q046–Q050 remain excluded from ranking regardless of tempting product matches.
7. Run the existing `human_review.py score --help` and supply both frozen sheets, adjudication, and question-review files. The script checks submission hashes, complete included pools, both confirmations and full top-10 judgment coverage. It separates pool/complete denominators and excludes queries without a judged positive. A missing grade in an included pool must raise an error.
8. Final metrics are macro-averages over **eligible queries**, using one ranking per method/query because order stability was checked. Repeats are latency replicates. The existing quality bootstrap uses 5,000 cluster resamples, seed 20261115, paired methods and author-supplied cluster IDs; it returns no interval with fewer than ten clusters. Decide query families before inspecting the final metrics.

## Coverage for comparisons and multiple documents
Before grading system outputs, authors define an inventory of requirements for each included question: product roles, size/version constraints and attributes that need evidence. Independently grade each document's support of each requirement; resolve disagreements separately. Record question_id, requirement_id, requirement_text, SKU, individual support, final support and evidence locator.

For Q027, example requirements are evidence for the 236 ml side and for the 473 ml side. This is an example of decomposition, not a supplied relevance label. Questions needing multiple attributes may require more facets. Coverage@K is the fraction of required facets supported by the top K; CompleteCoverage@K is one only when every facet is supported. These labels must come from the authors; no coverage score is available now.

## Pool completeness and interpretation
For the new primary session, use merge_human_inputs.py with repeated --ngoc/--vi arguments for the original full sheet and that author's six-row blind supplement. The combined universe has 734 distinct pairs. The supplied human_intake_extended directory was generated from blank files and contains zero actual grades. After real independent submission, merge into a new directory, save pre-adjudication agreement, complete decisions and query dispositions, then use score_reviewed_run.py --run runs/full_once --phase sequential with the same frozen input files, --decisions and --questions. The latter script rejects missing included grades; it must not be pointed at the blank delivered templates to obtain study results. For filtered-corpus ranking quality, supply independently assessed new candidates and corpus-specific query dispositions; the original 734-pair universe may still be insufficient.

Top-10 union assessment fully covers the tested methods' top-five numerators only once every included query is fully judged. It does not enumerate all relevant catalog documents. Call recall **pooled Recall@5** and construct IDCG explicitly from that same judged scope. Do not describe it as exhaustive catalog recall. Leave-one-method-out or shallow-pool quality comparisons also need real grades; the supplied pair-count analysis is not such a quality experiment.

Full-pipeline exclusion reruns may produce new candidates outside the 728-pair pool. Extend the blind pool and independently assess them before comparing relevance under exclusions. For new out-of-pool documents, fail closed rather than using grades.get(doc, 0).

