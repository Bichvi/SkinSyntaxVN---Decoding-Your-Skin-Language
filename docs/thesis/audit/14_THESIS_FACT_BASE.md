# Thesis fact base

Canonical snapshot: `main@490e7c7`, 2026-11-25. This file is the source of truth for thesis/slide drafting until updated by a later evidence review.

- VERIFIED: SkinSyntaxVN is a Vietnamese beauty-commerce platform with four web actors: guest, customer, staff, admin.
- VERIFIED static: PHP MVC/BFF, Flask AI, MongoDB, Redis, ChromaDB, Neo4j, Nginx, Celery, AI Idol and optional voice/LiveKit components exist in current code/Compose.
- VERIFIED static: agent v2 has 10 intent labels and up to 11 scoped commerce tools. Legacy tool count is four and must be named separately.
- VERIFIED static: the agent prepares drafts; customer confirmation/PHP owns real order creation. Prompt engineering is not model fine-tuning.
- VERIFIED static: search/recommendation is mostly deterministic retrieval/ranking; not every block uses an LLM.
- VERIFIED benchmark: on the saved 30-query RAGAS run, hybrid rerank reached Hit@5 0.233 and mean retrieval latency 8.55 s; limitations in `12_METRICS_RECONCILIATION.md` are mandatory whenever cited.
- PARTIALLY VERIFIED: chatbot 100/100 is a composite software-behavior result, not global AI accuracy or website quality.
- VERIFIED artifact: Syna Studio normal 27/15/58 and automatic 50/32/18 on the saved 100-prompt evaluation.
- UNVERIFIED: current deployment, official title, official IUH template, overall recommendation accuracy, 42/44 vision claim, 52.5->92.5 router claim, OTP 15/15 claim.
- OUTDATED: old slide claims of a standalone LlamaIndex recommendation service on port 5002 as the current architecture.

Research framing: design and evaluate an integrated information system that supports beauty-product discovery and commerce using profile-aware, explainable recommendation and governed AI assistance. Live/AI Idol is a technical extension unless formally included.
