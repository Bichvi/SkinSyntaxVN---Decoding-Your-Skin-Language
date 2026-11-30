# Cập nhật: thực nghiệm Script Council (multi-agent) so với single-agent

## Đã làm

Xây bộ công cụ thực nghiệm trong `report/ai-idol-multiagent-eval/` để so sánh ba nhánh sinh kịch bản `product_video` của Syna trên 30 sản phẩm thật (seed 20261126): A (một LLM), B1 (bản nháp Biên kịch), B2 (sau Biên tập trưởng). Không sửa `ai-idol-service/` hay `ai-idol-agent-service/`; các pha 2-5 chạy với `MONGO_URI` giả nên không ghi DB. Báo cáo đầy đủ: `report/ai-idol-multiagent-eval/BAO_CAO_THUC_NGHIEM.md`.

## File chính (trong `report/ai-idol-multiagent-eval/`)

`evalkit.py`, `export_inputs.py`, `run_single.py`, `run_council.py`, `score.py`, `judge.py`, `analyze.py`, `human_sheet.py`, `run_all.ps1`, hai file test, `inputs.json`, `raw/`, `scores.csv`, `scores_issues.jsonl`, `judge.csv`, `summary.json`, `RESULTS.md`, `figs/`, `human/`.

## Lệnh

`powershell -NoProfile -File report/ai-idol-multiagent-eval/run_all.ps1 -Phase N` với N = 1 (xuất dữ liệu), 2 (nhánh A), 3 (B1/B2), 4 (chấm tự động, strict), 5 (judge mù). Pha 6: `python report/ai-idol-multiagent-eval/analyze.py` (sinh `summary.json`, `RESULTS.md`, `figs/`). Các pha 2-5 chạy tiếp từ chỗ dừng.

## Kết quả chính

- RQ3 (B1 so với B2, được ủng hộ mạnh): không lỗi tất định 36.7% lên 93.3% (p < 0.001); lỗi tất định 0.70 xuống 0.07 (p < 0.001); judge B2 thắng 16, hòa 11, thua 0 (p < 0.001); tuân thủ +0.85 (p < 0.001). Biên tập trưởng chỉ đổi trung bình 1.35% ký tự.
- RQ1 (A so với B2): lỗi tất định 0.60 xuống 0.07 (p < 0.001); không lỗi 53.3% lên 93.3% (p < 0.001).
- RQ2 (judge A so với B2): không được ủng hộ. A thắng 12, B2 thắng 8, hòa 9 (p = 0.503); A cao hơn về tự nhiên (-0.69) và hấp dẫn (-0.86), cùng p < 0.001. Nghi nguyên nhân: prompt Biên kịch không có few-shot như prompt nhánh A.
- Chi phí: 14.22 giây so với 5.95 giây (p < 0.001); 2 lần gọi LLM so với 1.

## Chưa xong / việc tiếp theo

- Kiểm duyệt strict mới có 11/13/11 kịch bản (A/B1/B2) do hạn mức Groq theo ngày; cần chạy lại pha 4 khi hạn mức hồi, rồi chạy lại `analyze.py`.
- Judge còn 1 cặp A_vs_B2 và 3 cặp B1_vs_B2 chưa hợp lệ (hết hạn mức); chạy lại pha 5.
- Phiếu chấm người (`human/`) chưa có ai điền; cần 2-3 người chấm.
- Lỗi RAG production (`engines/knowledge_retriever.py` chuẩn hóa vector truy vấn trong khi Chroma lưu vector chưa chuẩn hóa, nên mọi sản phẩm nhận cùng 3 tài liệu): thực nghiệm dùng truy vấn đã sửa ở harness; đã sửa ở production ngày 27/11/2026 (`normalize_embeddings=False`, test `ai-idol-service/tests/test_knowledge_retriever.py`, đã build lại ai-idol-service, worker, control-worker).
- Đề xuất: thêm đoạn mẫu few-shot vào prompt Biên kịch của council rồi chạy lại thực nghiệm.
