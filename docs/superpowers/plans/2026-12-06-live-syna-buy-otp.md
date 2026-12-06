# Mua hàng qua Syna trong live có OTP: kế hoạch triển khai

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Khách gõ `@syna` muốn mua một sản phẩm đang bán trong phiên live thì thấy thẻ xác nhận, nhận OTP email, nhập đúng mã thì sang `r=thanhtoan`.

**Architecture:** Thêm service thuần `LiveBuyIntent` (nhận ý muốn mua, không chạm DB). `apiLiveSyna` gọi nó trước `liveSynaAnswer`, lưu `buy_offer` vào tin trả lời của Syna. Hai route mới trong `LiveController` dùng lại `ChatOrderOtp`, `Mailer`, `RateLimiter` và `apiLiveAddToCart` (chế độ `buy_now=1`). Giao diện vẽ thẻ trong `renderMessage`.

**Tech Stack:** PHP 8 (MVC tự viết, MongoDB), JS thuần, test PHP chạy trực tiếp bằng `php <file>`.

**Spec:** `docs/superpowers/specs/2026-12-06-live-syna-buy-otp-design.md`

## Global Constraints

- Chỉ sản phẩm trong phiên (`live_product_ids`/deal đang mở). Không khớp thì giữ nguyên câu chuyển hướng cũ của `liveSynaAnswer`.
- Không đổi hành vi nút Mua ngay hiện có, không đổi chữ ký `liveSynaAnswer` (test `live_syna_scope_test.php` gọi nó qua reflection).
- Mã OTP không nằm trên URL, không ghi log trừ khi `Mailer::isDemo()` (giống `ChatAgentController::sendOtp`).
- Khóa OTP live: sub = `'live:' . $audience['id']`, draftId = `'live:' . $room . ':' . $productId . ':' . $dealId . ':' . $qty`.
- Nhân viên/admin bị chặn (403), khách chưa đăng nhập 401, giới hạn gửi mã `RateLimiter::shared()->hit('live_order_otp', $sub, 3, 600)`.
- Số lượng 1 đến 10.
- KHÔNG chạy các script khác trong `backend/tests` (chúng ghi DB thật). Chỉ chạy file test nêu trong kế hoạch.
- Không commit trong lúc làm; phiên chính commit sau khi review. Không ghi Co-Authored-By.

## Review Focus

- Người xem khác (không phải người hỏi) nhận lịch sử chat: không được có `buy_offer` → test ở Task 2.
- Deal hết hạn hoặc bị xóa giữa lúc gửi mã và xác nhận: confirm phải trả lỗi của `apiLiveAddToCart`, không chuyển trang.
- Câu hỏi thường có chữ "lấy"/"mua" nhưng là hỏi giá ("mua ở đâu", "giá mua") vẫn có thể ra thẻ: chấp nhận được miễn chỉ khớp 1 sản phẩm trong phiên; câu "không mua" phải ra `none` → test Task 1.
- Câu nhắc tới thương hiệu có ở 2 sản phẩm → `many`, không hiện thẻ → test Task 1.
- Nhập sai mã 5 lần → khóa, thẻ cho gửi lại mã (dựa vào `ChatOrderOtp`).

---

### Task 1: Service `LiveBuyIntent`

**Files:**
- Create: `backend/app/services/LiveBuyIntent.php`
- Test: `backend/tests/unit/LiveBuyIntentTest.php` (mẫu: `ChatOrderOtpTest.php`, in `PASS/FAIL`, exit 1 nếu có FAIL)

**Interfaces:**
- Produces: `final class LiveBuyIntent { public static function match(string $question, array $products): array }`
  - `$products`: `[productId => productDoc]` (đúng `$orderedLiveProducts` trong `liveSynaAnswer`, có `ten_san_pham`, `thuong_hieu`, `loai_san_pham`).
  - Trả `['status' => 'none']`, `['status' => 'one', 'product_id' => string, 'quantity' => int]` hoặc `['status' => 'many', 'product_ids' => string[]]`.

- [ ] **Step 1: Viết test** với 3 sản phẩm giả: `'901' => Sữa rửa mặt Hada Labo đỏ (thuong_hieu Hada Labo, loai sua rua mat)`, `'902' => Kem dưỡng Hada Labo (Hada Labo, kem duong)`, `'903' => Serum Klairs (Klairs, serum)`. Các khẳng định:
  - `match('tui muốn mua 1 sản phẩm sữa rửa mặt hadalabo màu đỏ', $p)` → `one`, `901`, qty 1
  - `match('chốt 2 serum klairs', $p)` → `one`, `903`, qty 2
  - `match('cho mình mua hada labo', $p)` → `many`, `['901','902']`
  - `match('mua 1 kem chống nắng', $p)` → `none`
  - `match('serum klairs giá bao nhiêu', $p)` → `none` (không có từ mua)
  - `match('không mua serum klairs đâu', $p)` → `none`
  - `match('mua 50 serum klairs', $p)` → qty 10
- [ ] **Step 2:** `php backend/tests/unit/LiveBuyIntentTest.php` → FAIL (class chưa có).
- [ ] **Step 3: Cài đặt.** Dùng `SupportKnowledge::fold()` để bỏ dấu, hạ chữ. Ý muốn mua: regex `\b(mua|dat|chot|lay|cho minh|cho toi|cho tui|order)\b` và không có `\b(khong|chua|ko) (muon )?mua\b`. Số lượng: số nguyên đầu tiên trong câu, kẹp 1..10, mặc định 1. So khớp: gộp `hadalabo` ↔ `hada labo` bằng cách so trên chuỗi đã bỏ khoảng trắng; một sản phẩm khớp khi chuỗi tên/thương hiệu/loại (đã fold, bỏ khoảng trắng) chứa ít nhất một "cụm nhận diện" từ câu: thương hiệu hoặc loại xuất hiện trong câu. Chấm điểm = số trường (thương hiệu, loại, từ riêng của tên dài ≥ 3 ký tự như "do", "klairs") xuất hiện trong câu; lấy các sản phẩm điểm cao nhất; 1 sản phẩm → `one`, nhiều → `many`, điểm 0 → `none`.
- [ ] **Step 4:** chạy lại test → mọi dòng PASS.

### Task 2: Nối vào `apiLiveSyna` và lịch sử chat

**Files:**
- Modify: `backend/app/controllers/LiveController.php` (`apiLiveSyna` ~1280-1356, `publicLiveChat` ~1141, `apiLiveChatHistory` ~1617)
- Modify: `backend/app/models/PhienLive.php` (`getLichSuChat` ~594-606: thêm `'buy_offer' => isset($item['buy_offer']) ? (array)$item['buy_offer'] : null`)
- Test: `backend/tests/unit/LiveBuyOfferVisibilityTest.php`

**Interfaces:**
- Consumes: `LiveBuyIntent::match`.
- Produces: tin Syna lưu `buy_offer = ['owner' => sender_id người hỏi, 'room' => $room, 'product_id', 'deal_id', 'name', 'price' (giá live, float), 'quantity' (int)]`.
  - `private static function viewerBuyOffer(?array $offer, string $viewerId): ?array` trong `LiveController`: trả `null` nếu offer rỗng hoặc `owner !== $viewerId`, ngược lại trả offer bỏ khóa `owner`.

- [ ] **Step 1: Test** gọi `viewerBuyOffer` qua `ReflectionMethod`: owner đúng → có `product_id`, không có `owner`; owner khác → `null`; `null` → `null`.
- [ ] **Step 2:** chạy → FAIL.
- [ ] **Step 3:** Trong closure của `LiveSyna::run` ở `apiLiveSyna`: sau khi dựng `$job`, tính danh sách sản phẩm trong phiên còn bán (tái dùng `findManyByIds` + `isProductAvailable` như `liveSynaAnswer`), gọi `LiveBuyIntent::match($job['ai_question'], ...)`.
  - `one`: tìm deal bằng `LiveOffer::find($current, $productId, time())`; nếu không có deal mở thì bỏ qua (đi luồng cũ). Có deal thì gán biến bắt theo tham chiếu `$buyOffer` (dùng `use (&$buyOffer)`), trả câu: `"Syna đã chuẩn bị đơn cho bạn: {tên} · {giá} đ × {qty}. Bấm Xác nhận đặt hàng bên dưới, Syna sẽ gửi mã OTP qua email để xác nhận nhé."`
  - `many`: trả `"Trong phiên có vài sản phẩm khớp:\n• {tên} (mã {id})…\nBạn nói rõ tên sản phẩm muốn mua giúp Syna nhé."`
  - `none`: gọi `liveSynaAnswer` như cũ.
  - Khi lưu `$savedReply` thêm `'buy_offer' => $buyOffer` (chỉ khi khác null). `owner` = `$job['sender_id']`.
- [ ] **Step 4:** `publicLiveChat(array $message, string $viewerId = '')` thêm `'buy_offer' => self::viewerBuyOffer(...)`; trong `apiLiveSyna` truyền `$job['sender_id']`. Trong `apiLiveChatHistory` sau khi lấy `$history`, map từng phần tử: `$item['buy_offer'] = self::viewerBuyOffer($item['buy_offer'] ?? null, $this->liveAudience($live)['id'])` (khi `$live` null thì bỏ khóa).
- [ ] **Step 5:** chạy `LiveBuyOfferVisibilityTest.php`, `live_syna_scope_test.php`, `live_pin_queue_test.php` → PASS; `php -l` các file sửa.

### Task 3: Route OTP và xác nhận

**Files:**
- Modify: `backend/app/controllers/LiveController.php` (thêm 2 action cạnh `apiLiveAddToCart`)
- Modify: `index.php`, `backend/public/index.php`, `frontend/public/index.php` (thêm `case` route; thêm `api_live_order_confirm` vào các danh sách route đang chứa `api_live_add_to_cart` để `AccountCartBridge::begin` chạy)
- Test: `backend/tests/unit/BrokenRoutesWiringTest.php` chạy lại (đã có, kiểm route trỏ đúng hàm)

**Interfaces:**
- Consumes: `buy_offer` (Task 2), `ChatOrderOtp`, `ChatOrderOtpException`, `Mailer::fromEnv()/send/maskEmail/validAddress/isDemo`, `ChatAgentController::otpEmailHtml(string $code)`, `RateLimiter::shared()->hit`.
- Produces:
  - `public function apiLiveOrderOtp(): void` (route `api_live_order_otp`). POST: `csrf`, `room_id`, `message_id` (id tin Syna). Kiểm: `livePost`, đăng nhập, không phải admin/nhanvien, phiên `status === 'live'`, tin Syna thuộc phòng (`$model->getChat($room, $messageId)`) có `buy_offer.owner === liveAudience id`, deal còn mở, email tài khoản hợp lệ. Gửi mã, trả `{ok, email_masked, expires_in: 300, resend_in: 60}`. Lỗi trả `{ok:false, code, message}` với mã HTTP của exception.
  - `public function apiLiveOrderConfirm(): void` (route `api_live_order_confirm`). POST: `csrf`, `room_id`, `message_id`, `otp`. Kiểm như trên rồi `verify`; đúng thì `consume`, gán `$_POST` `product_id`, `deal_id`, `quantity`, `room_id`, `buy_now='1'` và gọi `$this->apiLiveAddToCart()` (trả `checkout_url`).
- [ ] **Step 1:** cài 2 action, đăng ký route ở cả 3 file index.
- [ ] **Step 2:** `php -l` 4 file; `php backend/tests/unit/BrokenRoutesWiringTest.php` → PASS.

### Task 4: Thẻ mua trong chat live

**Files:**
- Modify: `frontend/public/assets/js/live-commerce.js` (`renderMessage` ~164)
- Modify: `frontend/views/live.php` (CSS cạnh `.ss-live-syna-target` ~138)

**Interfaces:**
- Consumes: `message.buy_offer` `{room, product_id, deal_id, name, price, quantity}`, route Task 3, helper `json(route, params, fields)` có sẵn.

- [ ] **Step 1:** Khi `message.is_ai && message.buy_offer`, thêm khối `.ss-live-buy`: dòng tên · giá (định dạng `toLocaleString('vi-VN')` + ' đ') × số lượng; nút **Xác nhận đặt hàng**. Bấm → `json('api_live_order_otp', {}, {message_id: message.id})`; ok thì hiện "Mã đã gửi tới {email_masked}", ô nhập 6 số (`inputmode="numeric"`, `autocomplete="one-time-code"`), nút **Xác nhận**, nút **Gửi lại mã** đếm ngược `resend_in` giây. Xác nhận → `json('api_live_order_confirm', {}, {message_id, otp})`; có `checkout_url` thì `location.assign(...)`, lỗi hiện `message` trong khối. Trạng thái thẻ giữ trong một `Map` theo `message.id` để `loadChat` vẽ lại không mất ô đang nhập (loadChat thay toàn bộ DOM mỗi lần lịch sử đổi).
- [ ] **Step 2:** `node --check frontend/public/assets/js/live-commerce.js`.

### Task 5: Kiểm tra cuối (phiên chính làm)

- [ ] Chạy 4 test unit nêu trên.
- [ ] Server fixture (DB `skinsyntax_live_test_<mới>`, `REDIS_URL=redis://127.0.0.1:6380`, `MAIL_DEMO_MODE=1`): khách gõ `@syna mua serum ...`, thấy thẻ; người khác không thấy; gửi mã (đọc mã demo trong log server), nhập sai rồi đúng, sang `r=thanhtoan` với sản phẩm và giá live.
- [ ] `git diff --check`, GitNexus `detect-changes --scope staged`, commit.
