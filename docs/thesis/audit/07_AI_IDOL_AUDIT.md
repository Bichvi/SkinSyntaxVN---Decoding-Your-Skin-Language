# AI Idol / Syna Studio audit

Verified static pipeline: authorized PHP admin/staff request -> AI Idol API/agent intent and brief -> product resolver/catalog constraints -> campaign/script -> machine/script-council review -> policy-dependent human approval -> TTS -> avatar/render/FFmpeg -> video validation/storage -> schedule -> broadcast/publication status. Components: PHP admin, `ai-idol-service`, agent service (Groq/script council; CrewAI dependency/config), avatar sidecar, Celery/Beat, MongoDB, Redis, ChromaDB and optional RTMP.

Modes/policies include assisted/autopilot and automatic preview/publish controls; Compose explicitly defaults `AI_IDOL_AGENT_ALLOW_AUTO_PUBLISH=false`. Queues are separated into media, control/agent and broadcast. Retry/backoff, idempotent publication, duplicate guards, temporary cleanup and human approval tests exist. Source/tests show 16:9 1280x720 and 9:16 720x1280 records; exact effective FPS/codec/duration vary by engine/config and require runtime artifact probing before thesis claims.

Distinction: product video is prerecorded; scheduled/internal broadcast replays prepared media; external RTMP depends on configured/approved platform targets; LiveKit interactive live has host/viewer/chat/pin/buy code and is a separate real-time subsystem. A scheduled video must not be called interactive livestream.
