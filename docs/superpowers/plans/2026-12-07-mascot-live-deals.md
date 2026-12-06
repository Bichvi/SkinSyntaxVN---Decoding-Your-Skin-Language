# Deal và giữ suất trong livestream mascot Syna — Kế hoạch thực hiện

> **Cách chạy (Opus điều phối, Sonnet code):** phiên chính Opus dùng `superpowers:subagent-driven-development`: mỗi task giao cho một subagent `model: sonnet` mới, kèm nguyên văn mục "Ràng buộc chung" và đúng task đó (cả khối Interfaces của các task trước nó dùng tới). Xong task, Opus đọc diff, chạy lại lệnh test của task, rồi mới giao task kế. Task 3, 5, 6 là phần rủi ro (tiền, suất, hủy đơn): Opus review kỹ từng dòng, đối chiếu spec mục 4 đến 6. Task 9 do Opus tự chạy trên trình duyệt. Subagent không được commit khi test chưa PASS, không sửa file ngoài danh sách Files của task; gặp chỗ spec không nói rõ thì dừng và báo lại thay vì tự đoán.
>
> **Cho người code (Sonnet hoặc Codex):** đọc `AGENTS.md` ở gốc repo và làm đúng quy trình trong đó (GitNexus impact trước khi sửa symbol có sẵn, `php -l`, test, `git diff --check`, `detect_changes` trước khi commit). Làm lần lượt từng task, mỗi task một commit, không thêm dòng Co-Authored-By. Đánh dấu `- [x]` khi xong bước.

**Mục tiêu:** Trong phiên live mascot Syna, sản phẩm đang được giới thiệu tự nổi lên, deal tự mở theo dòng thời gian video, khách giữ suất 10 phút với suất chung cả phiên, admin đặt giá và số suất.

**Kiến trúc:** PHP quản lý toàn bộ deal trong collection MongoDB mới `ai_live_deals`. Server tính sản phẩm đang giới thiệu từ `ai_idol_campaigns.program` và giờ thực. Mọi thay đổi số suất là một lệnh cập nhật nguyên tử trên một tài liệu. Dịch vụ `ai-idol-service` không bị sửa.

**Công nghệ:** PHP 8 (MVC tự viết), thư viện `mongodb/mongodb` 1.19, MongoDB Atlas, JavaScript thuần, test PHP dạng script `$check` trong `backend/tests/unit`, test JS bằng `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-07-mascot-live-deals-design.md` (đọc toàn bộ trước khi làm; spec là nguồn quyết định, kế hoạch này chỉ chia việc).

## Ràng buộc chung

- MongoDB Atlas là nơi lưu chính; không thêm phụ thuộc Redis cho tính đúng.
- Không sửa `ai-idol-service`, không sửa live người thật (`phien_live`, `LiveOffer::find/openDeals` giữ nguyên hành vi).
- PHP chỉ đọc thêm `ai_idol_jobs.product_snapshot.pricing` (chỉ đọc, chỉ cho màn hình admin).
- Giữ suất: `600` giây. Giới hạn mỗi khách mặc định `2`. Tối đa `2` lần giữ mỗi khách mỗi deal. `so_phut_mo` từ `1` tới `240`. Hạn trả tiền đơn chuyển khoản SePay: `900` giây.
- Thanh toán cho dòng giá live mascot: `cod` hoặc `bank_transfer_qr` (SePay). Ẩn `vnpay` khi giỏ thanh toán có dòng này.
- Chỉ tài khoản `khach_hang` đăng nhập mới giữ suất; `admin`, `nhanvien` bị từ chối 403.
- Test không được chạm Atlas: test đơn vị dùng fake; test tích hợp dùng MongoDB cục bộ `127.0.0.1:27017` với database tên `skinsyntax_live_test_<hậu tố>` như `e2e/live-acceptance-fixture.php`. Không chạy hàng loạt script khác trong `backend/tests` (chúng ghi DB thật).
- Chữ hiển thị tiếng Việt có dấu, đúng các câu trong spec.

## Trọng tâm khi review

1. Hai khách bấm giữ suất cuối cùng cùng lúc: chỉ một người được (test tích hợp 30 yêu cầu song song cho 20 suất ở Task 3).
2. Suất hết hạn đúng lúc khách bấm Đặt hàng: đơn bị từ chối với câu "Giá sản phẩm trong phiên live vừa thay đổi. Vui lòng kiểm tra lại giỏ hàng." và không cộng `sold` (Task 5).
3. Hủy đơn gọi hai lần (admin hủy rồi job quá hạn hủy lại): suất chỉ được trả một lần (Task 6).
4. Khách sửa giỏ ở tab khác làm `AccountCartBridge` xóa `live_cart_offers`: giá live vẫn còn vì tra theo suất trong DB (Task 5).
5. Chiến dịch định dạng cũ không có `program` hoặc `program` sai dạng: trang live không lỗi, deal mở suốt thời gian `LIVE` (Task 2).

---

### Task 1: Kho deal `MascotDealStore` và cấu hình admin (đọc, lưu, kiểm tra)

**Files:**
- Create: `backend/app/models/MascotDeal.php` (class `MascotDeal`)
- Test: `backend/tests/unit/MascotDealConfigTest.php`

**Interfaces — Produces:**
- `MascotDeal::__construct($db)`; collection `ai_live_deals`, chỉ mục duy nhất `(campaign_id, product_id)` tạo trong `ensureIndexes(): void`.
- `MascotDeal::validateConfig(array $input, int $giaBan, int $sold, int $held): array` trả `['ok'=>bool, 'errors'=>string[], 'warnings'=>string[], 'value'=>array]`. Luật đúng spec mục 3: `0 < gia_live < gia_ban`; `so_suat >= 1`; `1 <= gioi_han_moi_khach <= so_suat` (mặc định 2); `1 <= so_phut_mo <= 240`; `so_suat >= sold + held`. Cảnh báo khi `so_suat` > tồn kho (tham số `?int $stock` thêm cuối).
- `MascotDeal::saveConfig(string $campaignId, string $productId, array $value, string $adminId): bool` (upsert, không đụng `sold`, `sold_by`, `holds`).
- `MascotDeal::forCampaign(string $campaignId): array` trả map `product_id => deal doc` (mảng thuần).
- `MascotDeal::counts(array $deal, int $now): array{sold:int, held:int, remaining:int}` (held = tổng `qty` của holds có `order_id` null, `released` không true, `expires_at > now`).

- [ ] Step 1: Viết `MascotDealConfigTest.php` theo kiểu `$check` có sẵn (xem `LiveBuyIntentTest.php`), các ca: giá live bằng giá bán bị lỗi; giá 0 bị lỗi; giới hạn mặc định 2; `so_phut_mo` 241 bị lỗi; hạ `so_suat` xuống dưới `sold+held` bị lỗi; `so_suat` 50 với tồn kho 20 cho cảnh báo nhưng `ok=true`; `counts` bỏ qua hold hết hạn, hold đã gắn đơn, hold `released`.
- [ ] Step 2: `php backend/tests/unit/MascotDealConfigTest.php` → FAIL (class chưa có).
- [ ] Step 3: Viết `MascotDeal` (chỉ phần trên).
- [ ] Step 4: Chạy lại → toàn PASS, exit 0. `php -l` file mới.
- [ ] Step 5: Commit `feat(live): add mascot deal store and config validation`.

### Task 2: Đồng hồ chương trình `MascotLiveClock`

**Files:**
- Create: `backend/app/services/MascotLiveClock.php`
- Test: `backend/tests/unit/MascotLiveClockTest.php`

**Interfaces — Produces:**
- `MascotLiveClock::position(int $now, int $startedAt, float $duration): float` (chuyển đúng `livePosition` trong `frontend/public/assets/js/ai-idol-live.js`).
- `MascotLiveClock::currentProduct(array $campaign, int $now): ?string` (đoạn `kind=product` có `start <= position < end`).
- `MascotLiveClock::dealWindow(array $campaign, string $productId, int $soPhutMo): ?array{opens_at:int, closes_at:int}` theo spec mục 2: `opens_at = started_at + first_start`, `closes_at = min(opens_at + so_phut_mo*60, ends_at)`; không có đoạn của sản phẩm thì `null`; chiến dịch không có `program` hợp lệ thì `['opens_at'=>started_at, 'closes_at'=>ends_at]`.
- `MascotLiveClock::dealState(array $campaign, array $deal, int $now): array{open:bool, upcoming:bool, closes_in:int}` (mở khi `status=LIVE`, `active`, trong cửa sổ, `remaining > 0`; dùng `MascotDeal::counts`).
- `$campaign` là mảng PHP với `started_at_ts`, `ends_at_ts`, `duration_seconds`, `status`, `program` (giống dữ liệu `LiveController::findAiIdolLive` trả, Task 4 bổ sung `program` và `status`).

- [ ] Step 1: Test các ca: trước lần giới thiệu đầu là `upcoming`; sản phẩm có 2 đoạn lấy đoạn đầu; cửa sổ bị cắt ở `ends_at`; sản phẩm không có trong `program` → không deal; `program` rỗng hoặc sai dạng → mở suốt phiên; `position` khi `duration` = 0 trả 0; deal hết suất → `open=false`.
- [ ] Step 2: Chạy → FAIL. Step 3: Viết lớp. Step 4: Chạy → PASS, `php -l`.
- [ ] Step 5: Commit `feat(live): compute mascot live product and deal windows`.

### Task 3: Giữ suất, chuyển thành đơn, trả suất (nguyên tử)

**Files:**
- Modify: `backend/app/models/MascotDeal.php`
- Test: `backend/tests/unit/MascotDealHoldTest.php` (logic thuần, fake) và `backend/tests/integration/mascot_deal_concurrency_test.php` (MongoDB cục bộ, database `skinsyntax_live_test_*`, tự từ chối nếu `MONGO_URI` không phải `127.0.0.1`)

**Interfaces — Produces:**
- `MascotDeal::hold(string $campaignId, string $productId, string $owner, int $qty, int $now): array` trả `['ok'=>true,'hold_id'=>string,'qty'=>int,'gia_live'=>int,'expires_at'=>int]` hoặc `['ok'=>false,'code'=>'sold_out'|'limit'|'hold_quota'|'inactive'|'not_found']`. Một lệnh `findOneAndUpdate` dạng pipeline: dọn hold hết hạn chưa gắn đơn, kiểm `sold + held + qty <= so_suat`, `sold_by[owner] + held_of_owner + qty <= gioi_han_moi_khach`, số hold từng tạo của owner < 2 (trừ khi đang có hold còn hạn: khi đó đổi `qty`, giữ nguyên `expires_at`), chụp `gia_live` vào hold. Kết quả cấp hay không đọc từ tài liệu trả về.
- `MascotDeal::activeHold(string $campaignId, string $productId, string $owner, int $now): ?array`
- `MascotDeal::activeHoldForOwner(string $owner, string $productId, int $now): ?array` (dùng cho giá giỏ; tra mọi chiến dịch đang có hold còn hạn của owner cho sản phẩm).
- `MascotDeal::changeHoldQty(string $holdId, string $owner, int $qty, int $now): bool` (chỉ giảm; `qty=0` là trả suất).
- `MascotDeal::commitHold(string $holdId, string $owner, int $qty, int $orderId, ?int $payBy, int $now): bool` (nguyên tử: hold còn hạn, chưa gắn đơn, `qty <= hold.qty` → gắn `order_id`, `pay_by`, cộng `sold`, `sold_by[owner]`).
- `MascotDeal::releaseForOrder(int $orderId): int` (trả số suất đã trả; đặt `released=true` trong cùng lệnh, gọi lại trả 0).
- `MascotDeal::expiredUnpaidOrders(?string $campaignId, int $now): int[]` (các `order_id` có `pay_by < now`, chưa `released`).

- [ ] Step 1: Test thuần (fake collection như `live_pin_queue_test.php`, hoặc tách phần tính điều kiện thành hàm tĩnh `MascotDeal::canGrant(array $deal, string $owner, int $qty, int $now): string` trả `''` hoặc mã lỗi và test hàm đó): hết suất, vượt giới hạn mỗi khách tính cả đã mua, lần giữ thứ 3 bị `hold_quota`, bấm lại khi đang giữ không gia hạn, hold hết hạn trả suất, `commitHold` từ chối hold hết hạn, `releaseForOrder` gọi hai lần chỉ trả một lần.
- [ ] Step 2: Test tích hợp: deal 20 suất, giới hạn 1, 30 owner khác nhau gửi `hold` song song (dùng `pcntl_fork` nếu có, nếu không thì `proc_open` 30 tiến trình PHP) → đúng 20 `ok`, `held` = 20. Chạy: `MONGO_URI=mongodb://127.0.0.1:27017 MONGO_DB_NAME=skinsyntax_live_test_<hậu tố> php backend/tests/integration/mascot_deal_concurrency_test.php`.
- [ ] Step 3: Chạy → FAIL. Step 4: Viết. Step 5: Chạy cả hai → PASS.
- [ ] Step 6: Commit `feat(live): atomic mascot slot holds, commit and release`.

### Task 4: API khách: trạng thái phiên và giữ suất

**Files:**
- Modify: `backend/app/controllers/LiveController.php` (thêm `apiMascotLiveState()`, `apiMascotLiveHold()`; `findAiIdolLive` trả thêm `program` và `status`)
- Modify: `backend/public/index.php`, `frontend/public/index.php`, `index.php` (thêm `case 'api_mascot_live_state'`, `case 'api_mascot_live_hold'` giống cách `api_live_add_to_cart` được khai báo ở cả ba; thêm vào danh sách route JSON/POST giống `api_live_order_confirm` tại `backend/public/index.php:242`)
- Test: `backend/tests/unit/MascotLiveApiTest.php`

**Interfaces:**
- Consumes: Task 1, 2, 3.
- Produces: `GET r=api_mascot_live_state&campaign_id=` → JSON `{ok, now, current_product, deals:[{product_id, gia_live, gia_goc, so_suat, sold, held, remaining, open, upcoming, closes_in, gioi_han_moi_khach}], my_holds:[{product_id, qty, expires_in}]}`, header `Cache-Control: no-store`; mỗi lần gọi hủy đơn quá hạn của chiến dịch (Task 6). `POST r=api_mascot_live_hold` (csrf `live_csrf`, `campaign_id`, `product_id`, `qty`, `mode=buy_now|cart`) → thành công `{ok:true, hold_id, expires_in, cart_count, message, checkout_url|null}`; lỗi `{ok:false, code, message}` với 401 `unauthorized`, 403 `forbidden`, 409 `closed`/`sold_out`, 422 `limit`/`hold_quota`. Thành công: đặt `$_SESSION['gio_hang'][pid] = qty` (thay số cũ), ghi `$_SESSION['live_cart_offers'][pid] = ['kind'=>'mascot','campaign'=>..., 'hold_id'=>..., 'quantity'=>qty]`; `buy_now` chuẩn bị `checkout_items` như `apiLiveAddToCart` dòng `if ($quickBuy)`.
- Nhánh mascot cũ trong `apiLiveAddToCart` (giá thường) giữ nguyên.

- [ ] Step 1: Test controller với fake (theo kiểu `LiveAudienceTest.php`): khách chưa đăng nhập 401, nhân viên 403, deal chưa mở 409, thành công ghi session đúng khóa, `mode=cart` thay số lượng cũ.
- [ ] Step 2: FAIL → Step 3: viết → Step 4: PASS, `php -l` 4 file.
- [ ] Step 5: Commit `feat(live): mascot live state and slot hold API`.

### Task 5: Giá giỏ, khóa số lượng, thanh toán, tạo đơn

**Files:**
- Modify: `backend/app/services/LiveOffer.php` (`cartPricing`: nhánh `kind=mascot` dùng `MascotDeal::activeHoldForOwner`, không phụ thuộc dấu phiên)
- Modify: `backend/app/controllers/HomeController.php` (cập nhật số lượng giỏ quanh dòng 1660–1745: dòng đang giữ suất không tăng được, giảm gọi `changeHoldQty`, xóa dòng trả suất; trang thanh toán ẩn `vnpay` khi có dòng giá live mascot; chặn `hinh_thuc_thanh_toan=vnpay` phía server cho trường hợp này)
- Modify: `backend/app/models/HoaDon.php` (`taoDonHang` quanh dòng 740–880: trước khi ghi đơn gọi `commitHold` cho mỗi dòng giá live mascot với `payBy = now+900` nếu `bank_transfer_qr`, ngược lại `null`; `commitHold` false → ném `RuntimeException` câu "Giá sản phẩm trong phiên live vừa thay đổi. Vui lòng kiểm tra lại giỏ hàng."; ghi đơn lỗi sau khi đã commit → `releaseForOrder`)
- Modify: `frontend/views/thanhtoan.php` (ẩn khối VNPay theo biến từ controller)
- Test: `backend/tests/unit/MascotCheckoutTest.php`

- [ ] Step 1: Test: giá live chỉ khi hold của chính owner, còn hạn, `qty <= hold.qty`; giá lấy từ hold (admin đổi `gia_live` sau không ảnh hưởng); dòng giỏ không tăng quá hold và trả thông báo "Giá live chỉ áp dụng cho số suất bạn đang giữ."; `vnpay` bị từ chối khi có dòng giá live mascot; hold hết hạn lúc tạo đơn → ném đúng câu trên và `sold` không đổi; xóa `live_cart_offers` khỏi phiên vẫn ra giá live.
- [ ] Step 2: FAIL → Step 3: viết (chạy GitNexus impact cho `cartPricing`, `taoDonHang` trước, báo rủi ro) → Step 4: PASS; chạy lại `LiveOfferTest.php`, `CheckoutCoreTest.php`, `CartCheckoutShippingTest.php`, `HoaDonStockEventTest.php` (đều là test thuần) → PASS.
- [ ] Step 5: Commit `feat(live): mascot live price in cart and checkout`.

### Task 6: Hủy đơn và quá hạn SePay trả suất

**Files:**
- Modify: `backend/app/services/CommerceAftercare.php` (trong `transition` nhánh `$target==='cancelled'`, cạnh `restoreVoucher`: gọi `MascotDeal::releaseForOrder($orderId)`)
- Modify: `backend/app/models/MascotDeal.php` (`cancelExpiredLiveTransfers(?string $campaignId, int $now): int` — với mỗi `order_id` từ `expiredUnpaidOrders` mà đơn còn chưa thanh toán (`payment_status` khác `paid`) thì gọi `CommerceAftercare::transition($id,'cancelled','Quá hạn thanh toán suất giá live',['role'=>'system','id'=>'payment_expiry','name'=>'Hệ thống'])`)
- Modify: `backend/app/controllers/TaiKhoanController.php:340` (gọi thêm `cancelExpiredLiveTransfers(null, time())`)
- Modify: `frontend/views` trang thông tin chuyển khoản sau đặt đơn (tìm view hiện QR theo mã đơn): với đơn có dòng giá live mascot hiện đồng hồ 15 phút và câu "Chuyển khoản trong 15 phút để giữ giá live".
- Test: `backend/tests/unit/MascotDealReleaseTest.php`

- [ ] Step 1: Test: hủy đơn trả suất; hủy lần hai không trả thêm; đơn SePay quá 900 giây chưa trả bị hủy và trả suất; SePay đã trả (`markPaidByTransfer`) trước hạn thì không bị hủy; đơn COD không bao giờ bị hủy vì hạn.
- [ ] Step 2: FAIL → Step 3: viết (impact `transition`) → Step 4: PASS.
- [ ] Step 5: Commit `feat(live): release mascot slots on cancel and SePay expiry`.

### Task 7: Màn hình admin "Deal livestream"

**Files:**
- Create: `backend/app/controllers/AdminAiIdolController.php` thêm action `liveDeals()` (GET) và `saveLiveDeal()` (POST, CSRF) — file đã có, chỉ thêm method
- Modify: `backend/app/routes/ai_idol.php` (`'admin_ai_idol_live_deals' => ['GET','liveDeals']`, `'admin_ai_idol_save_live_deal' => ['POST','saveLiveDeal']`)
- Modify: JS hiển thị chi tiết chiến dịch trong trang `admin_ai_idol` (tìm nơi gọi `admin_ai_idol_campaign`; thêm khối "Deal livestream" mới trong file mới `frontend/public/assets/js/admin-mascot-deals.js`)
- Test: `backend/tests/unit/AdminMascotDealsTest.php`, `frontend/public/assets/js/tests/admin-mascot-deals.test.js`

**Interfaces:** `GET` trả `{ok, campaign:{id,name,status,has_program}, products:[{product_id, ten, gia_ban, ton_kho, spoken_prices:{regular?:int, flash?:int}, deal:{gia_live, so_suat, gioi_han_moi_khach, so_phut_mo, active}|null, sold, held}]}`; `spoken_prices` đọc `ai_idol_jobs` theo `campaign_id` + `product_id`, trường `product_snapshot.pricing.regular_price` và `product_snapshot.pricing.flash.flash_price`; lỗi dữ liệu → `{}`.

- [ ] Step 1: Test PHP: lưu sai luật trả lỗi tiếng Việt; tắt `active` không xóa holds; không có quyền admin → bị chặn như các route AI Idol khác. Test JS: cảnh báo vàng "Syna có thể đọc giá khác với giá live, khách sẽ thấy hai giá" khi `gia_live` khác giá thấp nhất trong `spoken_prices`; không có giá → "Video không nhắc giá"; không có `program` → ghi "Chiến dịch này không có dòng thời gian, deal mở suốt phiên".
- [ ] Step 2: FAIL → Step 3: viết; tự làm mới `sold`, `held` mỗi 5 giây khi `status=LIVE` → Step 4: `php backend/tests/unit/AdminMascotDealsTest.php`, `node --test frontend/public/assets/js/tests/admin-mascot-deals.test.js` → PASS.
- [ ] Step 5: Commit `feat(live): admin mascot live deal panel`.

### Task 8: Giao diện khách: thẻ ghim, deal, giỏ hàng

**Files:**
- Modify: `frontend/views/live.php` (khối `aiIdolLive`, dòng ~335–375: thêm `data-csrf` có sẵn, vùng thẻ ghim trên video, thanh tiến độ trên từng thẻ)
- Modify: `frontend/public/assets/js/ai-idol-live.js` (gọi `api_mascot_live_state` mỗi 4 giây, đồng bộ giờ bằng `now`, vẽ thẻ "Đang giới thiệu", nút "Giữ suất và mua" → `api_mascot_live_hold` `mode=buy_now`, nút phụ "Thêm vào giỏ" `mode=cart`, chọn số lượng `1..min(gioi_han còn lại, remaining)`, "Hết suất", deal đóng thì nút giá thường cũ)
- Modify: `frontend/public/assets/css/ai-idol-live.css`
- Modify: `frontend/views/giohang.php`, `frontend/views/thanhtoan.php` (đồng hồ suất đang giữ; hết giờ hiện "Suất giá live đã hết hạn, sản phẩm về giá thường" và tải lại)
- Test: mở rộng `frontend/public/assets/js/tests/ai-idol-live.test.js`

- [ ] Step 1: Test JS (hàm thuần xuất qua `_test` như file test hiện có): chọn thẻ ghim theo `current_product`; nhãn "Đã bán x/y", "còn n suất"; định dạng đồng hồ `mm:ss`; giới hạn số lượng; chưa đăng nhập (401) → chuyển `r=dangnhap` kèm quay lại trang live.
- [ ] Step 2: `node --test frontend/public/assets/js/tests/ai-idol-live.test.js` FAIL → Step 3: viết → Step 4: PASS.
- [ ] Step 5: Commit `feat(live): mascot live pinned card, deal progress and hold buttons`.

### Task 9: Kiểm tra cuối trên trình duyệt

- [ ] Dựng server fixture cục bộ theo `docs/thesis/livestream/LIVESTREAM_SETUP_GUIDE.md` (database `skinsyntax_live_test_*`, cổng 18081). Seed thêm một chiến dịch `ai_idol_campaigns` `LIVE`, `platforms:['internal']`, có `program` 2 sản phẩm và `master_video_path` trỏ một file mp4 nhỏ có sẵn.
- [ ] Kịch bản: admin đặt deal 3 suất giới hạn 2 → khách 1 giữ 2 suất, đặt COD → khách 2 thấy "còn 1 suất", giữ 1 → khách 3 thấy "Hết suất" → khách 2 chọn chuyển khoản, chỉnh `pay_by` quá hạn trong DB thử, gọi trạng thái → đơn bị hủy, còn 1 suất.
- [ ] Ghi kết quả PASS/FAIL từng bước vào `update_mascot_live_deals.md` (quy ước tên `update_<tên>.md`), kể cả phần chưa chạy được và lý do.
- [ ] `git diff --check`, `detect_changes --scope staged`, commit `docs(live): mascot live deals verification`.
