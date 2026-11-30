# System architecture

## Verified static component map

Browser/Expo -> Nginx 1.27 -> PHP 8.2 MVC/BFF -> MongoDB 7 and Redis 7. PHP calls Flask `ai-service` on port 5001 for chat, agent, search, recommendation, label and home endpoints. Flask reads MongoDB, ChromaDB 0.5.20, Neo4j 5.26 and Redis. `search-worker` flushes search events; `catalog-worker` incrementally synchronizes catalog-derived stores. AI Idol uses Flask/Gunicorn, Redis DB 2, MongoDB, ChromaDB, Celery workers (`media`, `control/agent`, `broadcast`) and Beat. Nginx exposes the PHP surface. Optional services include voice TTS and LiveKit voice agent (`docker-compose.yml`).

Authentication/authorization stays at PHP/session and scoped internal-agent tokens. `ChatAgentInternalController` maps routes to `cart:write`, `draft:create`, and `order:read`; the AI is not the transaction owner. Redis failure is designed as soft degradation for search/cache (`docs/redis/conventions.md`). Neo4j is a rebuildable Mongo-derived graph and is never written back (`docs/neo4j/schema.md`).

Deployment code exists, but deployment status is UNVERIFIED and the user states the website is not deployed.
