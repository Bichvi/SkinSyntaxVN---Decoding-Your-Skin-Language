# Recommendation audit

## Six requested blocks

| Block | Implementation finding | LLM? | Evidence/status |
|---|---|---|---|
| Smart Search Recommend | Intent parser, accent folding, RapidFuzz cutoff 88, graph/semantic/popularity/personal branches; weights 0.35/0.30/0.20/0.15 | No LLM required | VERIFIED static: `search_service/*`, `config.py` |
| Homepage Graph Recommend | Seen weights 1.0/0.8/0.6/0.4/0.2; graph skin/concern/seen scoring | No | VERIFIED static: `home_service/service.py` |
| Similar Products | Graph similarity plus same-leaf 0.15, sold 0.05, skin 0.10; brand cap/fallback | No | VERIFIED static: `similar.py`, config |
| Smart Cart Analyze | conflict rules + missing routine steps; benefit 0.5, sold 0.3, skin 0.2, optional co-purchase 0.10 | No | VERIFIED static: `cart_analyze.py`, `active_overlaps.py` |
| Routine Recommend Hybrid V1 | Profile/query retrieval, safety filter, routine planner, conflict checker, optional rerank | Generation/explanation may call LLM; retrieval/ranking does not require it | PARTIALLY VERIFIED: `recommendation_service/*` |
| Popularity, Deal & Chatbot | Popularity/search events, PHP `PersonalizedDealRanker`, chatbot/agent tool retrieval | Mixed; ranking can be deterministic, chatbot response uses LLM | PARTIALLY VERIFIED |

BM25 uses `idf=log(1+(N-df+0.5)/(df+0.5))`, `k1=1.5`, `b=0.75`; RRF uses `(1-alpha)/(k+rank_lex)+alpha/(k+rank_sem)`, default `k=60`, code default alpha 0.5 (benchmark reports production configuration alpha 0.6). This is CONFLICTING CONFIGURATION evidence requiring effective-env confirmation. Recommendation request timeout defaults 1.35 s. Search timeout defaults 800 ms. Cross-encoder and CTR boosts are disabled by default; comments record failed latency/data gates. No overall recommendation accuracy is verified.
