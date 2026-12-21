# Phát lại livestream Syna: thiết kế

Ngày: 08/12/2026. Trạng thái: chờ duyệt.

## 1. Mục đích

Admin bấm một nút để một phiên live Syna (KOC ảo) đã kết thúc lên sóng lại như phiên đang phát. Khách vào `/live` thấy "Đang phát", video chạy theo giờ thật, thẻ sản phẩm đang giới thiệu và deal (nếu phiên có cài) hoạt động như lần phát đầu. Dùng cho hai việc: có một phiên đang phát khi demo trước hội đồng bảo vệ, và để cửa hàng phát lại phiên cũ nhằm bán thêm.

## 2. Mục tiêu, không làm, điều phải tránh

Mục tiêu:
- Trong trang quản trị AI Idol, mỗi phiên Syna đã phát xong và có bản ghi có nút **Phát lại livestream**. Bấm là phát ngay.
- Phiên phát lại hiện ở `/live` đúng như một phiên Syna đang `LIVE`: video, thẻ sản phẩm đang giới thiệu, danh sách "Đang phát", deal và giữ suất.
- Admin thấy phiên đang phát lại, còn bao lâu, và có nút **Kết thúc** để dừng sớm.
- Chạy được cả trên localhost lẫn web thật, kể cả khi máy không có file video gốc.

Không làm:
- Không phát lại live do nhân viên dẫn (`phien_live`, LiveKit). Người dùng chọn cách C: chỉ Syna.
- Không ghi chữ "phát lại" cho khách: khách thấy như phiên đang phát.
- Không mở deal mới, không đặt lại số suất (phương án 2). Deal của phiên gốc có thì dùng nguyên trạng, kể cả số đã bán cộng dồn; không có thì khách mua theo giá thường.
- Không hẹn giờ phát.
- Không sửa `ai-idol-service`. Không đổi logic deal, giữ suất, thanh toán.

Điều phải tránh (làm xong mà dính thì coi như hỏng):
- Phát lại làm phiên gốc đổi trạng thái, mất bản ghi xem lại, hoặc kích hoạt lại việc đăng video lên trang sản phẩm.
- Hai phiên Syna cùng đang phát một lúc.
- Trang `/live` lỗi khi bản ghi phát lại hỏng hoặc thiếu dữ liệu.

## 3. Ràng buộc

- MongoDB Atlas dùng chung giữa localhost và skinsyntaxvn.app. Bản ghi phát lại tạo ở localhost sẽ hiện trên web thật **khi web thật đã chạy code mới**; trước khi deploy, web thật không đọc collection mới nên không thấy gì.
- Video gốc (`master_video_path`) chỉ có ở máy đã dựng phiên. Bản ghi xem lại trên R2 (`replay.video_url`, công khai) thì máy nào cũng đọc được.
- Mọi chỗ PHP đọc "phiên Syna đang phát" đều đi qua `LiveController::findAiIdolLive` (trang `/live`, video, deal, giữ suất, thanh toán). Riêng màn hình cài deal của admin đọc thẳng campaign (`AdminAiIdolController::liveDealCampaign`).
- `ai-idol-service` tự đóng campaign `LIVE` khi quá `ends_at` rồi đăng video sản phẩm và bản ghi. Vì vậy phát lại **không được** đặt campaign về `LIVE`.
- Test không chạm Atlas (xem `AGENTS.md` và memory dự án): test đơn vị dùng fake, test tích hợp dùng MongoDB cục bộ `skinsyntax_live_test_*`.

## 4. Các cách đã cân nhắc

| Cách | Mô tả | Được | Mất |
|---|---|---|---|
| A | Phát lại cả live nhân viên lẫn Syna, mỗi lần tạo phiên mới | Demo được cả mua qua SYNA có OTP | Phải làm thêm chế độ phát bản ghi cho trang live nhân viên, khối lượng gấp đôi |
| B | Bật lại chính phiên cũ về đang phát | Nhanh | Trộn bình luận, suất, đơn với phiên gốc; mất trạng thái xem lại; với Syna còn kích hoạt lại việc đăng video của `ai-idol-service` |
| **C (chọn)** | Như A nhưng chỉ phiên Syna | Gọn, đủ cho demo deal và giữ suất | Không có cảnh hỏi @syna và mua có OTP (chỉ có ở live nhân viên) |

Về deal, người dùng chọn **phương án 2**: không đụng deal (so với phương án 1 là đặt lại số suất mỗi lần phát).

## 5. Thiết kế

### 5.1 Lưu phiên phát lại

Collection mới `ai_live_reruns`, mỗi lần bấm là một tài liệu:

| Trường | Ý nghĩa |
|---|---|
| `campaign_id` | id phiên Syna gốc (chuỗi 24 hex) |
| `video_url` | chép từ `replay.video_url` lúc bấm |
| `duration_seconds` | `replay.duration`, thiếu thì `duration_seconds` của campaign |
| `started_at`, `ends_at` | lúc bấm; `ends_at = started_at + (ends_at − started_at của phiên gốc)`, thiếu thì 1800 giây, kẹp 60 đến 43200 giây (cùng biên với `broadcast_engine`) |
| `ended_at`, `ended_by` | khi admin bấm Kết thúc; đồng thời đặt `ends_at = ended_at` |
| `created_by`, `created_at` | id admin, thời điểm tạo |

Chỉ mục: `{ends_at: -1}`. Campaign gốc **không bị sửa**.

Phiên phát lại "đang phát" khi `started_at <= now < ends_at`. Hết giờ là tự kết thúc, không cần job dọn.

### 5.2 Đọc: `findAiIdolLive`

Giữ nguyên nhánh hiện tại (campaign `LIVE` thật). Nếu không có campaign `LIVE` thật thì tìm phiên phát lại đang phát mới nhất (lọc theo `campaign_id` khi hàm được gọi kèm id), nạp campaign gốc theo `campaign_id` (bất kể trạng thái) và trả về **đúng hình dạng mảng hiện có**:
- `id`, `name`, `product_ids`, `numbers`, `program`: lấy từ campaign gốc.
- `started_at_ts`, `ends_at_ts`: lấy từ phiên phát lại.
- `duration_seconds`: lấy từ phiên phát lại.
- `status`: `'LIVE'`, để `MascotLiveClock::dealState` và luồng giữ suất chạy như phiên thật.
- Thêm `video_url` (bản ghi R2) và `rerun_id`. Phiên thật không có hai khóa này.

Campaign gốc thiếu hoặc lỗi thì trả `null` như hiện nay, không ném lỗi.

Hệ quả nhờ dùng chung một hàm:
- Video, thẻ sản phẩm đang giới thiệu, danh sách "Đang phát", trạng thái deal, giữ suất và kiểm tra lúc thanh toán đều tự nhận phiên phát lại.
- Cửa sổ deal tính từ `started_at` của lần phát lại, nên deal mở lại đúng nhịp video.
- Số suất dùng chung tài liệu deal của campaign gốc (phương án 2).

`AdminAiIdolController::liveDealCampaign` (màn hình cài deal của admin) đọc thẳng campaign với trạng thái gốc nên không đổi.

### 5.3 Video ở trang `/live`

Trong `frontend/views/live.php`, nếu `$aiIdolLive['video_url']` có giá trị thì thẻ `<video id="aiIdolLiveVideo">` dùng URL đó. Nếu không thì giữ route `ai_idol_live_video` như cũ. `ai-idol-live.js` vẫn tua theo `data-started-at`/`data-duration` và vẫn có `loop`, nên video vài phút sẽ phát lặp đến hết thời lượng như lần phát thật. `streamAiIdolLiveVideo` không đổi.

### 5.4 Trang quản trị AI Idol

- Route mới, chỉ admin (`checkAdmin` và CSRF như các route POST AI Idol khác):
  - `GET admin_ai_idol_reruns`: phiên phát lại đang phát (nếu có) cùng danh sách phiên Syna có thể phát lại. Điều kiện: `platforms` chứa `internal`, trạng thái `COMPLETED` hoặc `PARTIAL_FAILURE`, có `replay.video_url`. Truy vấn giống `findAiIdolReplays`.
  - `POST admin_ai_idol_rerun_start` (`campaign_id`): từ chối nếu có campaign `LIVE` thật hoặc một phiên phát lại khác đang phát, với câu "Đang có phiên Syna phát trên kênh nội bộ. Hãy kết thúc phiên đó trước." Từ chối nếu campaign không đủ điều kiện. Thành công thì tạo tài liệu như mục 5.1.
  - `POST admin_ai_idol_rerun_stop` (`rerun_id`): đặt `ended_at`, `ended_by`, `ends_at = now`. Gọi khi phiên đã hết thì vẫn trả thành công.
- Giao diện, trong `frontend/views/admin/ai_idol/index.php`:
  - Một khối "Phát lại livestream" liệt kê các phiên Syna phát lại được, mỗi phiên có nút **Phát lại livestream** và một hộp xác nhận ngắn.
  - Khi đang phát lại: hiện tên phiên, "còn mm:ss", link mở `/live?view=syna`, và nút **Kết thúc**.
  - Vị trí và kiểu dáng do người làm quyết, theo giao diện admin hiện có.
- Nhân viên không thấy và không gọi được các route này (lựa chọn của người viết: yêu cầu nói "tài khoản quản trị").

### 5.5 Những gì không đổi

- Danh sách "Xem lại" vẫn hiện bản ghi của phiên gốc như cũ.
- Bình luận trong phiên Syna giữ đúng như hiện nay với phiên `LIVE` thật: phát lại không thêm hay bớt gì.
- Live nhân viên và quy tắc ưu tiên giữa live nhân viên và live Syna (`$preferAiLive`) giữ nguyên.

## 6. Kiểm thử

- **Test đơn vị (PHP, kiểu `$check` trong `backend/tests/unit`)**:
  - Hàm thuần chọn phiên phát lại và tính `ends_at`: kẹp biên, thiếu thời lượng gốc, đã bấm Kết thúc, chưa tới giờ.
  - Ghép mảng trả về của `findAiIdolLive` cho phiên phát lại: đúng khóa, `status` là `LIVE`, có `video_url`.
  - Campaign `LIVE` thật thắng phiên phát lại.
  - Campaign gốc thiếu thì trả `null`.
- **Route admin**:
  - Không phải admin nhận 403.
  - Thiếu CSRF bị từ chối.
  - Đang có phiên phát thì không bắt đầu thêm phiên.
  - Bấm dừng hai lần vẫn ổn.
  - Dùng fake hoặc MongoDB cục bộ, không chạm Atlas.
- **Lint**: `php -l` các file đổi; `node --test` cho `ai-idol-live.js` nếu có sửa JS.
- **E2E trên localhost**, có người dùng đồng ý vì có ghi lên Atlas:
  1. Admin bấm Phát lại phiên "Syna tư vấn 5 sản phẩm · 11/11".
  2. Khách vãng lai mở `/live` và thấy video R2 đang chạy cùng thẻ sản phẩm.
  3. Admin bấm Kết thúc, `/live` trở về trạng thái không có phiên Syna.
  4. Kiểm tra campaign gốc vẫn `COMPLETED` và bản ghi xem lại vẫn còn.

## 7. Phần để người làm quyết

- Vị trí, chữ và kiểu dáng của khối "Phát lại livestream" trong trang admin, theo giao diện sẵn có.
- Tên hàm và vị trí lớp phụ trợ cho phần chọn phiên phát lại. Có thể là một service nhỏ kiểu `MascotLiveClock` để test thuần.
- Cách admin nhận cập nhật "còn mm:ss": đếm ở trình duyệt từ `ends_at` là đủ.

## 8. Lựa chọn của người viết (người dùng nên xem lại)

1. Chỉ admin được phát lại, nhân viên không.
2. Thời lượng phát lại bằng thời lượng lần phát gốc (thường 30 phút, video lặp), có nút Kết thúc để dừng sớm.
3. Đang có phiên Syna phát (thật hoặc phát lại) thì không cho bắt đầu thêm.
4. Video phát lại lấy từ bản ghi R2, không dùng file gốc.
