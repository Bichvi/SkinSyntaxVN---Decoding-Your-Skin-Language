# Integration map

| Producer | Consumer | Contract/data | Control/fallback |
|---|---|---|---|
| Browser | PHP MVC/BFF | page routes, JSON, SSE | session, CSRF, role checks |
| PHP | Flask AI | chat/agent/search/home/recommend/label HTTP | timeouts, circuit breakers, deterministic/PHP fallbacks |
| Flask/PHP | MongoDB | operational documents | authoritative business data |
| Catalog worker | Neo4j/Chroma | product/category/tag/vector synchronization | Redis Stream retry/dead-letter; rebuildable derived stores |
| PHP | Redis | cache, rate limits, search events, counters | soft degradation documented |
| Agent | PHP internal controller | scoped cart/draft/order calls | HMAC/token scopes, ownership checks; no direct real-order creation |
| PHP admin | AI Idol API/Celery | campaigns/jobs/approval/publication | role check, human-in-loop, retries |
| Live UI | LiveKit/PHP | realtime media/chat/offers/cart | login required for identity-bound actions |
