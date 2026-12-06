# Ghim sản phẩm, deal và giữ suất trong livestream mascot Syna

Ngày 07/12/2026, nhánh `syna_10_11`. Người dùng đã chọn: giữ suất 10 phút (phương án A), admin đặt giá deal (phương án A), PHP quản lý deal (cách 1), cảnh báo khi giá trong lời Syna khác giá live (phương án A).

## Mục đích

Livestream được dùng thật để bán hàng, và trọng tâm là nhân vật ảo Syna tự livestream chứ không phải người thật. Khi Syna giới thiệu sản phẩm nào thì sản phẩm đó phải nổi lên trên video, deal của nó tự mở, và khách giành suất giá live một cách công bằng, không bán quá số suất shop định giảm giá.

## Hiện trạng

Phiên live mascot là một chiến dịch trong `ai_idol_campaigns` (trạng thái `LIVE`, nền tảng `internal`). Trang `r=live` phát video dựng sẵn `master_video_path` theo giờ thực: vị trí phát bằng `(now - started_at) mod duration_seconds` (`livePosition` trong `frontend/public/assets/js/ai-idol-live.js`). Với chiến dịch `clip_library_v1`, `broadcast_engine.py` đặt `ends_at = started_at + duration_seconds` và đóng chiến dịch khi tới `ends_at`, nên buổi diễn thực tế chỉ phát một lần; chỉ chiến dịch định dạng cũ (không có `program`) mới lặp. Chiến dịch `clip_library_v1` có `program`: danh sách đoạn `{segment_id, kind, product_id, start, end}` (giây, tính trong một vòng video), do `ai-idol-service/engines/program_composer.py` ghi.

Dưới video là lưới sản phẩm cố định (`frontend/views/live.php`, khối `aiIdolLive`), ghi "Số N", giá thường, nút Thêm vào giỏ gọi `api_live_add_to_cart` với `campaign_id`. Nhánh mascot trong `LiveController::apiLiveAddToCart` không có deal, không có giới hạn. Chưa có ghim, deal, chat.

Live người thật có deal (`phien_live.danh_sach_deal`, `LiveOffer`), nhưng `so_luong_kho_deal` đang được hiểu là giới hạn của mỗi khách chứ không phải suất chung cả phiên (`LiveController.php` dòng so `$total > $limit` theo giỏ của một khách). Thiết kế này không sửa live người thật, nhưng phần giữ suất viết để dùng lại được.

Giá live được kiểm lại lúc tạo đơn: `HoaDon::taoDonHang` gọi `fetchProductPrice` gọi `LiveOffer::cartPricing` dựa trên `$_SESSION['live_cart_offers']`. Hủy đơn đi qua `CommerceAftercare::transition(..., 'cancelled', ...)`, nơi đã hoàn kho và voucher. Shop không dùng VNPay; thanh toán online là chuyển khoản QR (`hinh_thuc_thanh_toan = bank_transfer_qr`) đối soát qua SePay (webhook `admin_sepay_webhook`, đánh dấu đã trả bằng `HoaDon::markPaidByTransfer`). Đơn QR chưa trả chỉ bị hủy sau 24 giờ bởi `HoaDon::cancelExpiredQrOrders(24)`, và hàm này chỉ chạy khi khách mở trang đơn hàng (`TaiKhoanController`), cũng qua `transition`.

## Mục tiêu

1. Ghim tự động: sản phẩm Syna đang giới thiệu nổi lên thành thẻ trên video, khớp theo dòng thời gian, không cần ai bấm.
2. Deal tự động: deal của một sản phẩm mở khi Syna giới thiệu sản phẩm đó lần đầu trong buổi diễn và mở trong số phút admin đặt (không mở trước lúc Syna nhắc tới).
3. Suất chung cả chiến dịch: tổng số suất admin đặt là trần cho mọi khách cộng lại.
4. Giữ suất 10 phút khi khách bấm mua; quá hạn chưa đặt đơn thì suất trả lại.
5. Giới hạn mỗi khách, mặc định 2 suất mỗi deal, admin đổi được.
6. Phải đăng nhập tài khoản khách hàng mới giữ suất; tài khoản admin, nhân viên không mua được.
7. Khách thấy giá live, giá gốc, đã bán trên tổng suất, số suất còn, đồng hồ đóng deal, và đồng hồ suất mình đang giữ (cả ở trang live và giỏ hàng).
8. Admin đặt giá live, số suất, giới hạn mỗi khách, số phút mở cho từng sản phẩm của chiến dịch, và xem đã bán, đang giữ theo thời gian gần thực.

## Ngoài phạm vi

Live người thật (giữ nguyên hành vi hiện tại). Ghi đơn theo phiên, báo cáo doanh thu theo phiên hay hoa hồng host (người dùng đã bỏ). Chat và Syna trả lời trong phiên mascot (đợt sau). Voucher trong phiên mascot. Syna tự đề xuất giá. Sửa `ai-idol-service`. Sửa đặc tả báo cáo.

## Không chấp nhận

Bán vượt tổng số suất, kể cả khi nhiều khách bấm cùng lúc. Tính giá live cho đơn không có suất hợp lệ. Khách kéo dài suất vô hạn bằng cách bấm lại. Giá, số lượng hay trạng thái mở deal lấy từ dữ liệu trình duyệt gửi lên. Mở deal được bằng cách chỉnh đồng hồ máy khách.

## Phương án đã cân nhắc

Cách 1 (chọn): PHP quản lý deal trong MongoDB, server tự tính sản phẩm đang giới thiệu từ `program` và giờ thực; dịch vụ AI giữ nguyên. Đúng ranh giới PHP lo bán hàng, tiền và suất nằm một chỗ.

Cách 2: cấu hình deal lúc tạo chiến dịch bên `ai-idol-service`. Không chọn: logic tiền chia giữa Python và PHP, phải sửa và triển khai lại dịch vụ AI, đổi giá phút chót phải đi vòng.

Cách 3: tạo kèm một `phien_live` cho mỗi chiến dịch để dùng lại code live người thật. Không chọn: phải giả tín hiệu phát của LiveKit, mô hình deal cũ đang sai kiểu suất; để dành ý dùng lại cho phần chat ở đợt sau.

Giá trong lời Syna khác giá live: A (chọn) cảnh báo trên màn hình admin; B bắt buộc giá live bằng giá Syna nói (không chọn vì mất quyền đổi giá phút chót); C đặt deal lúc tạo chiến dịch để Syna đọc đúng giá live (để đợt sau vì phải sửa dịch vụ AI).

Giữ suất: A (chọn) giữ 10 phút khi bấm mua; B chỉ trừ suất khi đặt đơn xong (không chọn vì khách bị báo hết suất ngay lúc thanh toán). Giá: A (chọn) admin đặt; B Syna tự đề xuất trong khung (không chọn đợt này vì rủi ro tiền thật).

## Thiết kế

### 1. Dữ liệu

Collection mới `ai_live_deals`, một tài liệu cho mỗi cặp chiến dịch và sản phẩm, chỉ mục duy nhất `(campaign_id, product_id)`:

- `campaign_id`, `product_id`
- cấu hình: `gia_live` (đồng, số nguyên), `so_suat`, `gioi_han_moi_khach` (mặc định 2), `so_phut_mo`, `active` (bool)
- đếm: `sold` (tổng suất đã thành đơn), `sold_by` (map chủ sở hữu sang số suất đã thành đơn)
- `holds`: mảng `{hold_id, owner, qty, gia_live, created_at, expires_at, order_id, released}`; `order_id` null nghĩa là đang giữ, có `order_id` nghĩa là đã chuyển thành đơn (giữ lại để tra khi hủy đơn). `gia_live` là giá chụp lại lúc giữ suất: khách trả đúng giá đã thấy khi bấm, admin sửa giá sau đó chỉ áp cho suất giữ mới.
- `updated_at`, `updated_by`

`owner` là mã tài khoản khách hàng đăng nhập. Suất đang giữ là phần tử có `order_id` null và `expires_at` lớn hơn hiện tại; phần tử hết hạn bị bỏ qua khi đếm và bị dọn ở lần ghi kế tiếp (không cần tác vụ nền).

Mọi thay đổi số đếm (giữ, chuyển thành đơn, trả) là một lệnh cập nhật nguyên tử trên đúng một tài liệu (findOneAndUpdate với điều kiện hoặc update dạng pipeline của MongoDB), để hai yêu cầu đồng thời không cùng lấy suất cuối. Không dựa vào Redis cho tính đúng.

### 2. Đồng hồ chương trình

Lớp PHP mới (ví dụ `MascotLiveClock`) chuyển công thức `livePosition` sang PHP và trả về cho một chiến dịch tại thời điểm `now`:

- `position`: vị trí trong vòng video.
- `current_product`: `product_id` của đoạn `kind=product` có `start <= position < end`, hoặc null.
- với mỗi sản phẩm: `first_start` là `start` nhỏ nhất trong các đoạn `kind=product` của nó. Với `clip_library_v1` không tính vòng lặp: `opens_at = started_at + first_start`, `closes_at = min(opens_at + so_phut_mo * 60, ends_at)`. Deal mở khi `opens_at <= now < closes_at`, chiến dịch đang `LIVE`, `active` và còn suất. `closes_in = closes_at - now`. Trước `opens_at` trạng thái là "sắp mở" (khách thấy giá thường, chưa giữ được suất).

Sản phẩm có trong `product_ids` nhưng không có đoạn nào trong `program` (clip lỗi hoặc bị bỏ) thì không có deal; trang live hiện tại cũng đã ẩn các sản phẩm này. Chiến dịch không có `program` (định dạng cũ, có lặp) thì không có ghim tự động và deal mở suốt thời gian `LIVE`; màn hình admin ghi rõ điều này.

Trình duyệt chỉ dùng cùng công thức để vẽ thẻ ghim khớp hình, lấy độ lệch giờ từ trường `now` của server. Việc mở deal, giá và suất luôn do server quyết.

### 3. Màn hình admin

Trên trang quản trị KOC ảo, ở chi tiết chiến dịch, thêm khối "Deal livestream": mỗi sản phẩm trong `product_ids` một dòng với giá bán hiện tại, ô giá live, số suất, giới hạn mỗi khách, số phút mở, công tắc bật, và hai số đã bán, đang giữ (tự làm mới vài giây một lần khi chiến dịch `LIVE`).

Kiểm tra khi lưu: `0 < gia_live < gia_ban`; `so_suat >= 1`; `1 <= gioi_han_moi_khach <= so_suat`; `1 <= so_phut_mo <= 240`; không cho hạ `so_suat` xuống dưới `sold + đang giữ`. Cảnh báo (không chặn) khi `so_suat` lớn hơn tồn kho.

Giá trong lời Syna (người dùng chọn phương án A): video dựng sẵn có thể đọc giá lấy lúc dựng video. Cạnh ô giá live hiện "Giá Syna có thể nhắc trong video", đọc từ `ai_idol_jobs.product_snapshot.pricing` của job thuộc chiến dịch và sản phẩm đó: `regular_price` (giá thường) và `flash.flash_price` (giá flash, nếu có). Khi `gia_live` khác giá thấp nhất trong các giá này thì hiện cảnh báo vàng "Syna có thể đọc giá khác với giá live, khách sẽ thấy hai giá" nhưng vẫn cho lưu. Không có dữ liệu giá thì ghi "Video không nhắc giá". Trên thẻ khách, giá live ghi nhãn "Giá live áp dụng". Không xóa deal đã có người giữ hoặc mua, chỉ tắt `active`. Tắt `active` (dừng khẩn) chặn suất giữ mới nhưng vẫn tôn trọng suất đang giữ tới khi hết hạn, để khách đang thanh toán không bị đổi giá giữa chừng. Route mới đặt trong `backend/app/routes/ai_idol.php`, đi qua lớp kiểm quyền của `AdminAiIdolController`, có CSRF.

### 4. API cho khách

- `GET` trạng thái phiên mascot theo `campaign_id`: `now`, `current_product`, danh sách deal `{product_id, gia_live, gia_goc, so_suat, sold, held, remaining, open, closes_in, gioi_han_moi_khach}` và suất của chính người hỏi `{product_id, qty, expires_in}`. Không lưu cache. Trang live gọi định kỳ vài giây một lần.
- `POST` giữ suất: CSRF, đăng nhập, không phải admin hay nhân viên, `campaign_id`, `product_id`, `qty`, `mode` (`buy_now` hoặc `cart`). Server kiểm chiến dịch `LIVE`, deal đang mở theo đồng hồ server, rồi chạy lệnh nguyên tử: dọn suất hết hạn, kiểm `sold + đang giữ + qty <= so_suat` và `sold_by[owner] + đang giữ của owner + qty <= gioi_han_moi_khach`, thêm suất với `expires_at = now + 600`. Mỗi khách chỉ có một suất đang giữ cho mỗi deal; bấm lại khi đang giữ thì đổi số lượng trong giới hạn nhưng không gia hạn `expires_at`. Mỗi khách được giữ tối đa 2 lần cho một deal (lần đầu và một lần thử lại sau khi suất cũ hết hạn), để không thể giữ suất nối đuôi suốt thời gian deal mở. Thành công thì đặt dòng sản phẩm trong giỏ đúng bằng số suất giữ (nếu sản phẩm đã có trong giỏ với giá thường thì số lượng được thay bằng số suất giữ và khách được báo) và ghi `$_SESSION['live_cart_offers'][product_id] = {kind: 'mascot', campaign, hold_id, quantity}`; với `buy_now` thì chuẩn bị `checkout_items` như nút Mua ngay hiện có và trả `checkout_url`. Thất bại trả mã lỗi rõ: chưa đăng nhập, deal đã đóng, hết suất, vượt giới hạn mỗi khách.
- Nút Thêm vào giỏ giá thường của nhánh mascot trong `apiLiveAddToCart` giữ nguyên cho sản phẩm không có deal hoặc deal đang đóng.

### 5. Thanh toán và đơn hàng

Nguồn sự thật của giá live mascot là suất trong `ai_live_deals`, tra theo người đang đăng nhập và `product_id`, không phải dấu trong phiên làm việc. Lý do: `AccountCartBridge` xóa `live_cart_offers` mỗi khi giỏ phiên lệch giỏ tài khoản (sửa giỏ ở tab khác hoặc ứng dụng di động), trong khi suất vẫn đang giữ. `LiveOffer::cartPricing` nhận thêm loại `mascot`: trả `gia_live` của suất khi suất tồn tại, thuộc đúng người đang đăng nhập, còn hạn, chưa gắn đơn và số lượng dòng không vượt số suất giữ. Ngược lại trả giá thường như hiện nay.

Khi đang giữ suất, dòng sản phẩm đó trong giỏ bị khóa ở số suất giữ: không tăng được (thông báo "giá live chỉ áp dụng cho số suất bạn đang giữ"); giảm số lượng thì giảm suất giữ tương ứng và trả phần dư; xóa dòng thì trả suất. Muốn mua thêm giá thường thì đặt đơn khác sau.

Dòng giá live mascot thanh toán bằng COD hoặc chuyển khoản QR qua SePay (người dùng xác nhận shop dùng SePay, không dùng VNPay). Trang thanh toán ẩn lựa chọn VNPay khi giỏ thanh toán có dòng này.

Khi `HoaDon::taoDonHang` tạo đơn có dòng giá live mascot: chuyển suất thành đơn bằng lệnh nguyên tử (gắn `order_id`, cộng `sold` và `sold_by[owner]`) trước khi ghi đơn; nếu suất đã hết hạn thì báo "Giá sản phẩm trong phiên live vừa thay đổi" như luồng hiện có. Nếu ghi đơn thất bại sau khi đã chuyển suất thì trả suất lại (cùng kiểu hoàn kho khi tạo đơn lỗi). Sau khi đặt đơn thì xóa `live_cart_offers` của sản phẩm như hiện nay.

Đơn chuyển khoản SePay: suất đã gắn đơn không còn hết hạn theo 10 phút, nhưng đơn có hạn trả tiền 15 phút kể từ lúc đặt (ghi trên suất là `pay_by`, và trang thông tin chuyển khoản sau khi đặt hiện đồng hồ đếm ngược và câu "Chuyển khoản trong 15 phút để giữ giá live"). Quá hạn mà SePay chưa báo đã nhận tiền thì đơn bị hủy qua `transition` với lý do "Quá hạn thanh toán suất giá live" và suất được trả ở bước 6. Việc quét đơn quá hạn chạy lười, không cần tác vụ nền: mỗi lần gọi API trạng thái phiên mascot và API giữ suất, quét các suất đã gắn đơn QR có `pay_by` đã qua của chiến dịch đó; cộng thêm một lần quét cho mọi chiến dịch khi khách mở trang đơn hàng, cạnh `cancelExpiredQrOrders`. Đơn COD không có hạn trả tiền. Tiền SePay về sau khi đơn đã bị hủy được xử lý theo luồng hoàn tiền hiện có, ngoài phạm vi.

### 6. Hủy đơn

Trong `CommerceAftercare::transition` khi chuyển sang `cancelled`, gọi hàm trả suất theo `order_id`: trừ `sold` và `sold_by[owner]` đúng số suất của đơn, đánh dấu phần tử giữ là đã trả. Làm một lần duy nhất cho mỗi đơn (đánh dấu trên đơn hoặc trên phần tử giữ để gọi lại không trừ hai lần). Tồn kho vẫn do code hiện có hoàn lại.

### 7. Giao diện khách

Trong khối `aiIdolLive` của `live.php` và `ai-idol-live.js`:

- Thẻ "Đang giới thiệu" phủ góc video cho `current_product`: ảnh, tên, giá live và giá gốc gạch, thanh "Đã bán x/y", "còn n suất", đồng hồ đóng deal, nút "Giữ suất và mua".
- Lưới sản phẩm: thẻ có deal mở hiện như trên; deal đóng hiện giá thường và nút Thêm vào giỏ hiện có; hết suất hiện "Hết suất".
- Chọn số lượng từ 1 tới `min(gioi_han_moi_khach - đã giữ hoặc đã mua, còn lại)`.
- Chưa đăng nhập: nút dẫn tới đăng nhập rồi quay về trang live.
- Giữ thành công với `cart`: thông báo "Đã giữ suất, còn 10:00 để thanh toán", cập nhật số trên giỏ. Với `buy_now`: chuyển sang trang thanh toán.
- Giỏ hàng (`giohang.php`) và trang thanh toán hiện đồng hồ suất đang giữ cho dòng giá live mascot; hết giờ thì báo "Suất giá live đã hết hạn, sản phẩm về giá thường" và tải lại giá.

```
┌───────────── video Syna ─────────────┐
│                  ┌─────────────────┐ │
│                  │ ĐANG GIỚI THIỆU │ │
│                  │ Serum B5 199k   │ │
│                  │ Còn 6/20 · 04:12│ │
│                  │ [Giữ suất & mua]│ │
└──────────────────┴─────────────────┘─┘
```

## Ràng buộc

MongoDB Atlas là nơi lưu chính, không quay về Mongo cục bộ. PHP không gọi vào chi tiết bên trong dịch vụ AI; chỉ đọc các trường chiến dịch PHP đã đọc (`started_at`, `ends_at`, `duration_seconds`, `program`, `product_ids`), cộng thêm một chỗ đọc mới, chỉ đọc, chỉ cho màn hình admin: `ai_idol_jobs.product_snapshot.pricing` theo `campaign_id` và `product_id`. Thiếu hay sai dạng dữ liệu này thì bỏ qua cảnh báo, không làm hỏng màn hình. Giữ nguyên dạng phản hồi của các API hiện có. Không log thông tin cá nhân của khách. Script trong `backend/tests` hiện ghi DB thật: test mới phải dùng fake hoặc database thử nghiệm cục bộ có tên riêng như `e2e/live-acceptance-fixture.php`, không chạm Atlas.

## Kiểm thử

- Đơn vị: đồng hồ chương trình (trước lần giới thiệu đầu là "sắp mở", sản phẩm có nhiều đoạn lấy đoạn đầu, deal bị cắt ở `ends_at`, sản phẩm không có trong `program`, chiến dịch định dạng cũ không có `program`); kiểm tra cấu hình admin; `cartPricing` loại mascot (suất của người khác, hết hạn, vượt số lượng, giá chụp lúc giữ không đổi khi admin sửa giá); khóa số lượng dòng giỏ đang giữ suất; giới hạn 2 lần giữ; ẩn VNPay khi có dòng giá live mascot.
- Tích hợp trên MongoDB cục bộ có database thử riêng: 30 yêu cầu giữ đồng thời cho deal 20 suất thì đúng 20 thành công; giới hạn mỗi khách; hết hạn trả suất; chuyển thành đơn; hủy đơn trả suất đúng một lần; đơn chuyển khoản SePay quá 15 phút chưa trả thì bị hủy và trả suất; SePay báo đã trả trong hạn thì suất giữ nguyên là đã bán.
- E2E trên server fixture cục bộ: admin đặt deal, khách thấy thẻ ghim và đồng hồ, giữ suất, thanh toán COD, khách thứ hai thấy số suất giảm.

## Quyết định do Claude chọn (người dùng xem khi duyệt)

Deal mở từ lần giới thiệu đầu, không lặp (vì buổi diễn phát một lần). Giá chốt lúc giữ suất. Dừng khẩn vẫn tôn trọng suất đang giữ. Tối đa 2 lần giữ mỗi khách mỗi deal. Dòng giỏ đang giữ suất bị khóa số lượng; giá live tra theo suất trong database. Dòng giá live thanh toán COD hoặc chuyển khoản SePay; đơn SePay có hạn trả tiền 15 phút, quét lười. Giới hạn mỗi khách mặc định 2. Sản phẩm không có đoạn giới thiệu thì không có deal.

## Để người xây quyết

Tên route và tên lớp cụ thể, chu kỳ làm mới (đề xuất 3 đến 5 giây), cách vẽ thanh tiến độ và đồng hồ theo phong cách trang hiện có, cách dọn phần tử giữ cũ khỏi mảng `holds` sau khi chiến dịch kết thúc.
