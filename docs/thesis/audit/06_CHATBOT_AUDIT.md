# SYNA chatbot audit

The current system has competing/adjacent paths: legacy consultation at `/api/chat/auto` and LangGraph commerce agent at `/api/agent/chat`. Do not describe one as the other. The v2 router defines 10 labels: ADVISE, PRODUCT_INFO, KNOWLEDGE, BUY, CART, ORDER_STATUS, STORE_SUPPORT, SKIN_SURVEY, SMALLTALK, OUT_OF_SCOPE (`agent_graph/router.py`). Fast rules handle obvious continuations/order patterns; structured LLM routing is the fallback.

The commerce agent exposes up to 11 scoped tools: search/get/compare product, check conflicts, view/add/remove cart, checkout defaults, prepare order draft, reorder, and order status (`agent_graph/tools.py`). It uses LangGraph, Pydantic, tool calling and provider fallback. Legacy `chatbot_service/agent.py` separately defines four tools, so “tool count” must name the pipeline.

Verified order boundary: prompt and code state that `prepare_order_draft` creates/updates only a draft; customer confirmation and PHP perform the transaction. HMAC/scoped internal calls and ownership checks exist. OTP confirmation routes/services exist, but the supplied “15/15 steps” metric was not located as a canonical single report and remains UNVERIFIED.

RAG may use Chroma/BM25/RRF, Neo4j graph tools, web search when configured, conversational context and reranking. It reduces unsupported answers but does not eliminate hallucination.
