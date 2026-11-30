# Testing evidence

| Evidence | Result | Qualification |
|---|---|---|
| Chatbot 100 cases, 2026-09-10 | 100/100 reported | 83 live API + 15 fixtures + 2 PHP sessions; final result combines reruns, not one homogeneous run |
| RAGAS 2026-11-17 | 30 queries × 3 configs; 43/90 judge-scored | Silver labels, single judge, quota gaps; not a production guarantee |
| Label scan M7, 2026-11-05 | 44/50 active ingredients; not-label 3/3; p50 6032 ms, p95 17343 ms, n=8 | Conflicts with supplied 42/44-on-5-images claim |
| AI Idol prompt set | Normal 27/15/58; auto 50/32/18 | Saved report; not rerun at current HEAD |
| AI Idol unit note | 190 passed, 1 skipped in recorded subset | Reported by artifact; current HEAD rerun not performed |

Test scripts existing is not proof of passing. This audit intentionally did not call paid models, modify databases, place orders, publish media, or run live campaigns.
