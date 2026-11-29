# Source inventory

Audit snapshot: `main@490e7c7`, 2026-11-25. Status vocabulary: VERIFIED, PARTIALLY VERIFIED, UNVERIFIED, CONFLICTING EVIDENCE, OUTDATED.

| Source | Name/topic | Slides | Read | Access | Extracted | Missing / verification need |
|---|---|---:|---:|---|---|---|
| `https://claude.ai/artifact/R6tRHZLqrrKAYjBqGpkJKe` | Artifact 01 - Chatbot Pipeline (name supplied by user) | UNVERIFIED | 0 | Blocked: Claude challenge HTTP 403 | None | Entire Artifact; logged-in rendered access or export required |
| `https://claude.ai/artifact/MHR84S5cxQupJGtsfLTjFN#slide-f697c0e1823b` | Artifact 02 | UNVERIFIED | 0 | Inaccessible to direct web tool | None | Title, slide count, all slides |
| `https://claude.ai/artifact/L1pnEhocshDwQmWZrkMYRT#slide-08c58764b66e` | Artifact 03 | UNVERIFIED | 0 | Inaccessible to direct web tool | None | Title, slide count, all slides |
| `https://claude.ai/artifact/FjefvYeTsUjvgYfWavhuzS#slide-5c46bf92a8a8` | Artifact 04 | UNVERIFIED | 0 | Inaccessible to direct web tool | None | Title, slide count, all slides |
| `https://claude.ai/artifact/YG5HaSVwBwNXBqZP5n4niF#slide-89312899c87f` | Artifact 05 | UNVERIFIED | 0 | Inaccessible to direct web tool | None | Title, slide count, all slides |
| `docs/thesis/source/old_course_slides.pdf` | `Nhom2_Slide_KLTN`, previous course version | 22 | 22 | Local PDF | Text extracted; all pages rendered; architecture/use-case/domain/recommendation slides visually inspected | This is not the current thesis baseline |
| `report/THESIS_WRITING_DRAFT.md`, `report/USECASE_SPEC.md`, `report/DATABASE_ANALYSIS.md` | Existing thesis/use-case/database drafts | n/a | Relevant sections | Local | Used as secondary evidence | Must be reconciled with current code before submission |
| `report/chatbot-test-100/run-2026-09-10/*` | Chatbot 100-case evidence | n/a | Summary and referenced artifacts | Local | Scope/method/results recorded | Not a single homogeneous run/commit |
| `ai-service-flask/report/ragas-benchmark/run-20261116-full/*` | RAGAS/retrieval benchmark | n/a | Summary + JSON metrics | Local | Dataset/config/metrics recorded | Only 43/90 judge-scored; silver labels |
| `report/label-scan-e2e/results.md` | Vision label scan M7 | n/a | Complete report | Local | 8-image smoke and 44/50 active recall recorded | Does not support the supplied 42/44 claim |
| `report/ai-idol-testcases/prompt-test-100-ketqua.md` | Syna Studio 100 prompts, two modes | n/a | Complete summary and case table | Local | 27/15/58 and 50/32/18 recorded | Results belong to the recorded snapshot, not current HEAD rerun |

See `claude/ACCESS_BLOCKED_2026-11-25.md` for the access audit.
