# Thiết kế: Admin quản lý luật xung đột thành phần

Ngày: 2026-12-12 · Nhánh: syna_10_11

## Mục đích

Admin tự thêm, sửa, bật/tắt luật "hai nhóm hoạt chất kỵ nhau" qua một trang trong admin,
không cần lập trình viên sửa `ai-service-flask/data/graph/conflict_rules.yaml`.
Luật mới phải có hiệu lực ở mọi nơi đang dùng luật xung đột: cảnh báo giỏ hàng, quét nhãn,
chatbot, gợi ý trang chủ (đều đọc chung `graph_sync.conflicts.load_rule_set()` và cạnh
`CONFLICTS_WITH` trong Neo4j).

## Mục tiêu / Không làm / Thất bại nếu

- Mục tiêu: trang admin liệt kê luật gốc (chỉ xem) và luật admin (thêm/sửa/bật/tắt/xóa);
  lưu xong thì giỏ hàng thấy cảnh báo mới trong khoảng 1 phút.
- Không làm: import Excel/CSV (để sau, dùng lại phần kiểm tra), sửa luật gốc trong YAML,
  sửa `groups` / `rank_limits`, thêm hoạt chất mới vào `ingredient_aliases.yaml`,
  cho khách hàng nhập.
- Thất bại nếu: một luật admin nhập sai làm hỏng việc nạp luật (giỏ hàng mất toàn bộ cảnh báo);
  luật dùng tên hoạt chất không có trong danh mục (luật "chết", không bắt được sản phẩm);
  test hiện có của luật gốc bị đổi kết quả.

## Các cách đã cân nhắc

- **A. Luật admin lưu MongoDB, ghép với YAML khi nạp (đã chọn).** YAML giữ nguyên, không mất khi deploy,
  bật/tắt được. Tốn code ở 3 tầng.
- B. Form ghi thẳng vào YAML: mất khi deploy lại container, dễ ghi hỏng file. Loại.
- C. A + import CSV: để giai đoạn sau.

## Thiết kế

### Dữ liệu (MongoDB Atlas, collection `conflict_rules_custom`)

```
{ rule_id: "custom_<slug>", a: [key|group], b: [key|group], severity: high|medium|low,
  timing: same_routine|same_session|ok_alternate_days, evidence: strong|moderate|limited,
  advice_vi, source, enabled: bool, created_by, updated_by, created_at, updated_at }
```
Chỉ mục duy nhất trên `rule_id`. `rule_id` luôn có tiền tố `custom_` nên không trùng luật gốc.

### AI service (chủ sở hữu luật và phần kiểm tra)

- `graph_sync/conflicts.py`: thêm hàm nạp luật admin (đang bật) từ Mongo và ghép vào `RuleSet`
  sau luật YAML. Kiểm tra từng luật admin bằng đúng các quy tắc hiện có (severity, timing,
  evidence, advice_vi, source bắt buộc) cộng thêm: mọi khóa phải có trong `ingredient_aliases.yaml`
  hoặc là tên nhóm trong `groups`. Luật admin lỗi thì **bỏ qua và ghi log**, không ném lỗi
  (luật gốc lỗi vẫn ném lỗi như cũ). Mongo không kết nối được thì chỉ dùng YAML.
- Làm mới: `load_rule_set()` mặc định giữ kết quả ghép tối đa 60 giây trong mỗi tiến trình
  (thay cho cache vĩnh viễn hiện nay), nên các worker khác nhau tự thấy luật mới.
  Gọi với `path` cụ thể (test) thì không đọc Mongo.
- API nội bộ (header `X-Internal-Token` như `SearchRecommendClient`):
  - `GET  /api/internal/conflict-rules` — luật gốc + luật admin + danh sách hoạt chất chọn được
    (khóa, INCI, tên tiếng Việt; role active/uv_filter) + tên nhóm.
  - `POST /api/internal/conflict-rules` / `PUT .../<rule_id>` / `DELETE .../<rule_id>` —
    kiểm tra, ghi Mongo, rồi chạy lại phần `--conflicts-only` (ghi lại cạnh CONFLICTS_WITH)
    và tăng cache generation Redis để bỏ cache `cart:analyze`. Trả lỗi kiểm tra theo từng trường.
  - Trả kèm số cặp INCI luật sinh ra, để admin thấy trước luật có tác dụng.

### PHP backend + giao diện admin

- `AdminConflictRuleController` (chỉ admin, có CSRF), route `admin_conflict_rules`;
  gọi API nội bộ qua một client mới theo mẫu `SearchRecommendClient`. PHP không ghi Mongo trực tiếp.
- View `frontend/views/admin/conflict_rules.php` + mục menu trong layout admin:
  bảng luật (luật gốc gắn nhãn "Gốc", chỉ xem), nút Thêm, form sửa:
  chọn nhiều hoạt chất/nhóm cho A và B (ô tìm kiếm từ danh sách API trả về),
  mức độ, thời điểm, mức bằng chứng, lời khuyên, nguồn (bắt buộc), Bật/Tắt.
  Xóa có hộp xác nhận.

## Kiểm thử

- Pytest: ghép luật, bỏ qua luật admin lỗi, khóa không có trong danh mục, Mongo hỏng → chỉ YAML,
  TTL làm mới, các endpoint (Mongo giả, không chạm Atlas: đặt rỗng MONGO_URI khi chạy).
- Test hiện có của `graph_sync` / `cart_analyze` / `label_service` phải giữ nguyên kết quả.
- PHP: `php -l`, test đơn vị cho controller/client (không ghi DB thật).
- E2E Playwright trên localhost: admin thêm luật → giỏ hàng có hai sản phẩm tương ứng hiện cảnh báo
  → tắt luật → cảnh báo biến mất. Dọn luật test sau khi chạy.

## Quyết định của người xây (mình tự chọn, bạn có thể sửa)

- Luật admin lỗi bị bỏ qua thay vì làm hỏng cả bộ luật.
- Làm mới theo TTL 60 giây thay vì phát tín hiệu qua Redis, cho đơn giản.
- Chỉ cho chọn hoạt chất có role active/uv_filter, để danh sách gọn.
- Không cho sửa luật gốc; muốn "tắt" luật gốc vẫn phải sửa YAML.
