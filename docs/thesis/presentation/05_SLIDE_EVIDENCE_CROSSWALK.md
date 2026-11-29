# Đối chiếu slide với bằng chứng

| Slide | Nội dung chính | Nguồn bằng chứng ưu tiên |
|---:|---|---|
| 1 | Bối cảnh đề tài, thương hiệu | `14_THESIS_FACT_BASE.md`, logo repository |
| 2 | Bài toán lựa chọn mỹ phẩm | `01_PROJECT_OVERVIEW.md`, `03_BUSINESS_ANALYSIS.md` |
| 3 | Mục tiêu, phạm vi, trạng thái chưa deploy | `00_AUDIT_STATUS.md`, `14_THESIS_FACT_BASE.md`, `18_OPEN_QUESTIONS.md` |
| 4 | Đồ án cũ và phiên bản hiện tại | `10_OLD_VS_CURRENT.md`, `source/old_course_slides.pdf`, source hiện tại |
| 5 | Năm phân hệ và năng lực hỗ trợ | `01_PROJECT_OVERVIEW.md`, `11_INTEGRATION_MAP.md`, `13_FEATURE_VERIFICATION_MATRIX.md` |
| 6 | Bốn nhóm tác nhân và use case | `03_BUSINESS_ANALYSIS.md`, `docs/thesis/diagrams/diagram use case.png` |
| 7 | Kiến trúc tổng thể | `02_SYSTEM_ARCHITECTURE.md`, `11_INTEGRATION_MAP.md`, manifests/config/source |
| 8 | MongoDB, Neo4j, ChromaDB, Redis | `08_DATABASE_DESIGN.md`, `02_SYSTEM_ARCHITECTURE.md` |
| 9 | Sáu khối Recommendation | `05_RECOMMENDATION_AUDIT.md`, `14_THESIS_FACT_BASE.md` |
| 10 | Legacy/Agent v2, intent, tools, OTP | `06_CHATBOT_AUDIT.md`, `13_FEATURE_VERIFICATION_MATRIX.md`, controller/agent source |
| 11 | LiveKit commerce | `02_SYSTEM_ARCHITECTURE.md`, `09_TESTING_EVIDENCE.md`, `report/live-full-e2e/*` |
| 12 | Syna Studio, human approval | `07_AI_IDOL_AUDIT.md`, AI Idol config/pipeline source, approval screenshot |
| 13 | Demo dự phòng | Ảnh E2E thật trong `report/` và video thật liệt kê trong asset register |
| 14 | Hit@5, latency, RAGAS, Vision M7 | `12_METRICS_RECONCILIATION.md`, `09_TESTING_EVIDENCE.md` |
| 15 | Đóng góp, hạn chế, hướng phát triển | `00_AUDIT_STATUS.md`, `13_FEATURE_VERIFICATION_MATRIX.md`, `18_OPEN_QUESTIONS.md` |
| 16 | Kết luận có giới hạn | `14_THESIS_FACT_BASE.md`, tổng hợp slide 2–15 |
| 17 | Sáu khối Recommendation chi tiết | `05_RECOMMENDATION_AUDIT.md` |
| 18 | BM25, RRF, TF-IDF/Cosine, weighted rating | `05_RECOMMENDATION_AUDIT.md`; công thức chỉ giữ khi có source xác minh |
| 19 | Knowledge Graph | `08_DATABASE_DESIGN.md`, schema/query source Neo4j |
| 20 | Intent và commerce tools | `06_CHATBOT_AUDIT.md`, Agent v2 source |
| 21 | Sequence đặt hàng qua chatbot | `06_CHATBOT_AUDIT.md`, controller/tool source; diagram nguồn `.drawio` |
| 22 | Kiến trúc LiveKit | `02_SYSTEM_ARCHITECTURE.md`, Live controller/config/source |
| 23 | AI Idol và human-in-the-loop | `07_AI_IDOL_AUDIT.md`, AI Idol config/pipeline source |
| 24 | Benchmark và giới hạn | `12_METRICS_RECONCILIATION.md` |
| 25 | Trạng thái kiểm thử trước bảo vệ | `09_TESTING_EVIDENCE.md`, `13_FEATURE_VERIFICATION_MATRIX.md` |
| 26 | Các điểm cần chốt | `18_OPEN_QUESTIONS.md`, `15_THESIS_TITLE_PROPOSALS.md` |

## Ranh giới diễn giải số liệu

- Hit@5 `0 → 0,200 → 0,233` chỉ thuộc benchmark 30 truy vấn và ba cấu hình tương ứng.
- Rerank `8,55 s/query` là latency trung bình trong tập đo, không phải production SLA.
- RAGAS `43/90` chỉ phản ánh số ô có judge score, không phải accuracy 47,8%.
- Vision M7 `44/50` và not-label `3/3` thuộc các phép kiểm riêng.
- Các số AI Idol normal `27/15/58` và auto `50/32/18` có thể dùng khi giải thích audit, nhưng không được cộng/gộp với Vision M7 hoặc Hit@5.
