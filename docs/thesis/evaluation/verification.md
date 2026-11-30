# Bằng chứng kiểm thử và giới hạn nghiệm thu

## Kiểm chứng phiên bản câu hỏi v3

Ngày 30/11/2026, trên nhánh `dev` từ commit `7350169`.

| Kiểm tra | Kết quả |
| --- | --- |
| `php backend/tests/unit/SurveyServiceTest.php` | PASS. Kiểm tra 5 câu mỗi bộ, ID duy nhất, lịch sử v1/v2, mẫu số và thống kê từng câu, kể cả câu chỉ có Không áp dụng. |
| `node scripts/e2e/feature-survey.e2e.cjs` | PASS tại 390, 820 và 1440 px. Kiểm tra đủ các vai trò, không chọn sẵn, lỗi và thành công SYNA qua cả JSON/SSE fixture, lưu thật qua endpoint khảo sát, lọc và đối chiếu MongoDB với Dashboard, CSV và JSON. |
| `python -m pytest tests/agent_graph/test_graph.py tests/agent_graph/test_routes.py -q` (trong `ai-service-flask`) | 140 PASS. Kiểm tra nhận diện lượt tư vấn hoàn tất và hồi quy hợp đồng stream. |
| `php backend/tests/unit/ChatSseRelayTest.php` và `node --test frontend/public/assets/js/tests/chat-agent-stream.test.js` | 32/32 PHP và 22/22 JavaScript PASS. |

Trình duyệt chạy ứng dụng PHP thật ở loopback với database fixture `skinsyntax_survey_test_v3r04` riêng biệt. Sau bài kiểm tra có 6 lượt hợp lệ (1 lượt v1, 2 lượt v2, 3 lượt v3), 23 câu có điểm và 3 lựa chọn Không áp dụng. Đây là số liệu fixture. Ảnh nằm trong `output/playwright/survey-v3/`. Không dùng phản hồi khảo sát thật hay dịch vụ mô hình thật trong lần kiểm tra trình duyệt này.

## Kiểm chứng phiên bản khảo sát ban đầu

Ngày kiểm tra: 25/11/2026 (Asia/Bangkok). Baseline: `39a548a28f5c015f056b5b4e03281d16bdd7fa39`.

## Kết quả đã có

| Hạng mục | Lệnh/bằng chứng | Trạng thái |
| --- | --- | --- |
| PHP syntax | `php -l` trên service, controller, partial, dashboard, admin header và test mới | PASS |
| JavaScript syntax | `node --check frontend/public/assets/js/survey-feedback.js` | PASS |
| Validation và thống kê thuần | `php backend/tests/unit/SurveyServiceTest.php` | PASS |
| Hồi quy route PHP | `php backend/tests/unit/BrokenRoutesWiringTest.php` | PASS, 87 assertions |
| Hồi quy thẻ sản phẩm gợi ý | `php backend/tests/recommendation_step_card_render_test.php` | PASS, 37/37 |
| Hồi quy giải thích gợi ý | `php backend/tests/recommendation_explainer_test.php` | PASS, 24/24 |
| Trình duyệt Chrome với MongoDB local | `node scripts/e2e/feature-survey.e2e.cjs` | PASS trên fixture, xem phạm vi bên dưới |
| Kiểm tra whitespace của diff | `git diff --check` | PASS |

Unit test bao phủ: template theo role; đủ 5 câu recommendation; thiếu câu; question ID giả; rating ngoài 1–5; role giả; interaction hết hạn; idempotency cùng interaction; tách lịch sử interaction khác; không lưu raw user ID; dữ liệu v1 chỉ tính một câu; export một hàng/câu trả lời.

## Kiểm chứng qua trình duyệt và database

Chrome chạy qua Playwright ở viewport 390, 820 và 1440 px. Kiểm tra ba vai trò đăng nhập, Customer xem kết quả do engine content-based tạo từ danh mục fixture, bỏ qua và mở lại, gửi thiếu câu, rating ngoài 1–5, gửi thành công, retry kèm trường danh tính tự khai, từ chối quyền thống kê của Guest/Customer/Staff, lọc theo vai trò/phiên bản/thời gian, hai định dạng CSV và trạng thái rỗng. Unit test bổ sung trường hợp đổi vai trò hoặc đổi tài khoản khi dùng lại interaction.

`php scripts/e2e/survey-fixture.php --count` đối chiếu trực tiếp MongoDB local. Bộ fixture có 1 lượt v1, 3 lượt v2 và 15 câu v2 mức 4. Dashboard mặc định v2 hiển thị 3 người, 3 lượt, 15 câu, trung bình 4,00 và 100% mức 4–5. Khi chọn tất cả, hệ thống đọc 4 lượt và 16 câu, trong đó 1 câu thuộc v1. Các con số này chỉ phục vụ kiểm thử.

Ảnh trước chỉnh sửa nằm trong `output/playwright/survey/`. Ảnh sau nằm trong `output/playwright/survey-after/`, gồm khảo sát theo vai trò, hộp SYNA, dashboard desktop, mobile và dark mode.

### Nghiệm thu bổ sung ngày 25–26/11/2026

| Hạng mục | Kết quả |
| --- | --- |
| `node scripts/e2e/feature-survey.e2e.cjs` | PASS trên Chrome ở 390/820/1440 px. Bao phủ chưa chọn điểm, gửi thiếu, Escape, focus, bỏ qua, gửi thành công, đổi tài khoản, quyền admin, empty state, light/dark mode, CSV và JSON. Thang điểm fixture v1/v2 tạo hai mức hiển thị khi chọn mọi phiên bản. |
| Hai PHP worker, cùng MongoDB và session | PASS. Hai request đồng thời cho interaction chưa được lưu trả một lần ghi mới và một lần xác nhận trùng. Các retry sau đó vẫn giữ nguyên số bản ghi. |
| Migration trên MongoDB test riêng | PASS cho dry run, apply hai lần, và từ chối database test khác có hai khóa trùng trước khi ghi index. |
| SYNA | PASS kiểm tra hiển thị sau phản hồi thành công và vẫn ẩn sau lỗi bằng HTTP fixture trong widget thật. Chưa kiểm thử lưu phản hồi qua backend AI đang chạy. |
| Nhãn relevance | PASS kiểm tra hợp đồng công cụ ghép nhãn và bộ tính metric với hai mục kiểm thử. Chưa có bộ nhãn cho catalog thật. |
| Cấu hình Compose | PASS với `docker compose config --quiet --no-env-resolution` trên ba manifest web, dùng `.env.example` và giá trị giả cho biến bắt buộc. Kiểm tra không khởi động service. |
| GitNexus | BLOCKED do npm trả `EACCES`. Đã rà thủ công ba entrypoint PHP, hai handler khảo sát, các view và nhánh JSON/SSE của widget. |
| Production | Chưa nghiệm thu module mới trên production. Probe AI local cổng 5000/5001 không kết nối được. Cần xác nhận secret, index, gói phát hành web và smoke trên staging có AI và danh mục phù hợp. |

Để lặp bài kiểm tra đồng thời, chạy thêm cùng lệnh PHP dev server ở cổng 8714, dùng cùng `MONGO_DB_NAME` và `session.save_path`. Sau đó đặt `SURVEY_PARALLEL_SERVER=1` cho tiến trình Playwright. Hai worker chỉ chạy qua loopback.

### Chạy lại trên Windows

Trong thư mục gốc repo, với MongoDB local lắng nghe trên `127.0.0.1:27017`, dùng tên database test mới cho mỗi lần chạy:

```powershell
$env:MONGO_DB_NAME = 'skinsyntax_survey_test_run01'
php scripts/e2e/survey-fixture.php
$surveySessionDir = New-Item -ItemType Directory -Force (Join-Path (Split-Path (Get-Location).Path) 'output/survey-test-sessions')
$surveyPrepend = (Resolve-Path scripts/e2e/survey-fixture.php).Path
php -d "session.save_path=$($surveySessionDir.FullName)" -d "auto_prepend_file=$surveyPrepend" -S 127.0.0.1:8713
```

Mở terminal thứ hai ở thư mục repo, chạy bài kiểm thử và truy vấn đối chiếu:

```powershell
$env:SURVEY_CHROMIUM = 'C:/Program Files/Google/Chrome/Application/chrome.exe'
node scripts/e2e/feature-survey.e2e.cjs
$env:MONGO_DB_NAME = 'skinsyntax_survey_test_run01'
php scripts/e2e/survey-fixture.php --count
```

## Giới hạn

- Chưa có dữ liệu người dùng thật nên chưa có kết luận mức hài lòng.
- Chưa tạo chỉ mục MongoDB; đây là thay đổi vận hành cần người quản trị xác nhận.
- Expo hiện chỉ dẫn người dùng sang website cho khảo sát da; module Likert đánh giá trải nghiệm chưa có native screen tương ứng, nên chưa sửa mobile trong phạm vi này.
- Precision/Recall/F1/nDCG của recommendation production chưa nghiệm thu do thiếu ground truth relevance hoàn chỉnh; kết quả CF trong repo dùng dữ liệu synthetic.
- Tần suất 14 ngày dựa trên `localStorage`; xóa storage hoặc đổi trình duyệt sẽ làm mới lời mời. Server vẫn ngăn duplicate trong cùng interaction.
- Chưa kiểm tra thiết bị vật lý, Safari, backend AI đang chạy hoặc toàn bộ luồng chatbot, livestream và checkout. GitNexus CLI không trả kết quả, phạm vi caller được rà soát thủ công.

## Tệp thay đổi

- Backend và cấu hình: `backend/app/services/SurveyService.php`, `backend/app/controllers/TaiKhoanController.php`, `.env.example`.
- Giao diện: `frontend/views/partials/feature_feedback.php`, `frontend/views/admin/feature_feedback.php`, `frontend/views/admin/layouts/header.php`, `frontend/public/assets/css/survey-feedback.css`, `frontend/public/assets/css/survey-dashboard.css`, `frontend/public/assets/js/survey-feedback.js`.
- Kiểm thử: `backend/tests/unit/SurveyServiceTest.php`, `scripts/e2e/feature-survey.e2e.cjs`, `scripts/e2e/survey-fixture.php`.
- Tài liệu: `docs/thesis/evaluation/` và `docs/skinsyntax-live-rcm-evaluation.md`.
- Bản cập nhật nghiệm thu thêm điểm tích hợp `frontend/views/components/ai_chat_widget.php`, script index `scripts/survey-indexes.php` và công cụ ghép nhãn `scripts/prepare-recommendation-evaluation.py`. Bộ tình huống pilot và quy trình phát hành nằm cùng thư mục đánh giá.
