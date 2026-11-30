# Previous course version vs current

| Item | Previous 22-slide version | Current snapshot | Change | Evidence | Status |
|---|---|---|---|---|---|
| Architecture | PHP MVC, MongoDB, chatbot Flask, recommendation Flask | Nginx/PHP BFF + unified AI service + workers + Neo4j/Chroma/Redis + AI Idol/live services | Major expansion | old slides 6-8; Compose | VERIFIED static |
| Recommendation | LlamaIndex, port 5002, `/api/recommend/llamaindex` | Profile/hybrid/search/home/cart/similar pipelines; alias retained but Compose points to port 5001 | Old description outdated | old slides 8-9; Compose/routes | OUTDATED |
| Chatbot | 5-step RAG diagram | legacy consultation plus 10-intent/11-tool LangGraph commerce agent | Agentic commerce and stronger boundaries added | old slide 7; `agent_graph` | VERIFIED static |
| Data | MongoDB only in architecture slide | Mongo operational + Neo4j graph + Chroma vector + Redis cache/queue | Polyglot derived stores | Compose/schema docs | VERIFIED static |
| Media/live | absent | AI Idol, Celery media, scheduled broadcast, LiveKit interactive live, replay/product video | New extension | AI Idol/live source | PARTIALLY VERIFIED |
| Mobile | absent | Expo shell; several tabs remain placeholders | New prototype | `mobile/` | PARTIALLY VERIFIED |

The old domain diagram is also outdated: it models a simpler relational-style domain and omits document/graph/vector/cache/live/media/agent entities.
