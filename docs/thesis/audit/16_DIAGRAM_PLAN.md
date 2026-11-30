# Diagram plan

| Diagram | Need | Evidence base / scope |
|---|---|---|
| Use Case | Required | Four actors; update old slide and remove invalid include/extend usage |
| Activity | Required | Customer discovery-to-order; separate AI Idol approval pipeline |
| Sequence | Required | Chat message -> PHP -> Flask/LangGraph -> tools -> PHP; checkout confirmation boundary |
| Domain model | Required | Operational business concepts, not physical Mongo schema |
| Component | Required | Nginx/PHP/AI/workers/stores/AI Idol/live |
| Deployment | Required | Compose services, networks, volumes, external providers |
| Data flow | Useful | Catalog source -> Redis events -> Neo4j/Chroma/cache |
| Mongo document model | Required | Collections/embedded/reference keys from models |
| Neo4j knowledge graph | Required | Verified labels/relations in schema/migrations |
| Recommendation pipeline | Required | Six blocks; annotate which are non-LLM |
| Chatbot pipeline | Required | Legacy vs agent v2; draft/order trust boundary |
| AI Idol pipeline | Backup/core if included | Assisted/autopilot, approval, queues, render, scheduled/internal/RTMP distinctions |

No final UML should be drawn until open route/schema questions are closed.
