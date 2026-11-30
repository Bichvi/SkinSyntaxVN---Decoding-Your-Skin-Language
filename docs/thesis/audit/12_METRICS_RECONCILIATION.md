# Metrics reconciliation

| Claim supplied | Finding | Status |
|---|---|---|
| Chatbot 100/100 | Source report exists; mixed 83 API + 15 fixture + 2 PHP session and later reruns | PARTIALLY VERIFIED |
| Router 52.5% -> 92.5% on 40 | Canonical artifact not located | UNVERIFIED |
| OTP E2E 15/15 steps | Canonical single report not located | UNVERIFIED |
| Hit@5 0 -> 0.233 | RAGAS full summary: semantic 0, hybrid RRF 0.200, rerank 0.233 | VERIFIED for that benchmark only |
| Faithfulness 0.335 and 0.328 | Current full summary reports 0.192/0.324/0.323; values differ | CONFLICTING EVIDENCE |
| CPU rerank ~8.5 s | 8.55 s mean in full benchmark | VERIFIED for recorded environment |
| Vision 42/44 on 5 images | M7 report says 44/50 across five label images (8 total inputs) | CONFLICTING EVIDENCE |
| Syna Studio auto 50/32/18 | Exact report table found | VERIFIED artifact |
| Syna Studio normal 27/15/58 | Exact report table found | VERIFIED artifact |
| Overall recommendation accuracy | No confirmed overall measure | UNVERIFIED |

Never combine judge-scored RAGAS, label ranking metrics, intent accuracy, software test pass counts, and E2E steps into one “AI accuracy” number.
