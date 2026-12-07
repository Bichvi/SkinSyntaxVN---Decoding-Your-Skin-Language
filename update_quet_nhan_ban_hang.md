# Bàn giao: quét nhãn nhận đúng sản phẩm trong shop và chốt đơn ngay trong chat

Ngày viết: 07/12/2026. Opus lập kế hoạch. Sonnet (Claude Code) hoặc Codex thực thi.
Nhánh: `syna_10_11`. HEAD lúc viết: `c484ff0a`. Tính năng này chưa có commit nào.

## 0. Đọc trước khi làm

Đọc theo thứ tự:

1. Tài liệu này. Nó ghi trạng thái thật, các quyết định đã chốt sau khi viết plan và vị trí code cần sửa.
2. Spec: `docs/superpowers/specs/2026-12-07-label-scan-shop-match-and-chat-order-design.md`.
3. Plan: `docs/superpowers/plans/2026-12-07-label-scan-shop-match-and-chat-order.md`. Đọc mục **Global Constraints**, **Review Focus** và đúng **Task** đang làm. Không cần đọc các Task khác.
4. `AGENTS.md` ở gốc repo. Codex tự đọc file này. Sonnet cũng phải theo.

Khi các tài liệu nói khác nhau: spec thắng, rồi đến tài liệu này, rồi đến plan.

**Quy tắc bắt buộc:**

- Làm lần lượt từng phần, theo thứ tự ở mục 4. Không làm song song, không nhảy cóc.
- **GitNexus trước khi sửa symbol có sẵn:**
  - Chạy `node .gitnexus/run.cjs impact "<symbol>" --direction upstream --repo .` rồi ghi số caller và mức rủi ro vào báo cáo.
  - Nếu ra HIGH hoặc CRITICAL thì ghi rõ trong báo cáo, rồi vẫn sửa đúng phạm vi plan.
  - Nếu ra UNKNOWN thì kiểm thêm bằng `rg`.
- **TDD:** viết test trước, chạy cho thấy fail, rồi mới code.
- **Test không được chạm MongoDB Atlas.**
  - Python chạy với `MONGO_URI= MONGODB_URI= GROQ_API_KEY= GEMINI_API_KEY=`.
  - Trong `backend/tests` chỉ chạy đúng `backend/tests/unit/LabelScanTest.php`. Không chạy cả thư mục, vì nhiều script trong đó ghi dữ liệu thật.
- **Không đụng:**
  - `SimpleRecommender` / `HybridRecommender`.
  - `label_service/catalog_match.py` (test của nó phải vẫn xanh).
  - Các file không thuộc tính năng ở mục 2.2.
- **Commit, push và tiền thật:**
  - Không commit trong từng phần. Chỉ commit một lần ở bước cuối.
  - Không ghi `Co-Authored-By` Claude.
  - Không push.
  - Không bấm "Xác nhận đặt hàng".
  - Không đăng nhập bằng tài khoản thật của người dùng.
- **Viết code và báo cáo:**
  - Comment trong code: tiếng Việt, ngắn. Chữ hiển thị cho khách: tiếng Việt, không emoji trên các nút mới.
  - Sau mỗi phần, ghi báo cáo vào `.superpowers/sdd/2026-12-07-label-scan-shop-match-and-chat-order/task-<N>-report.md` theo mẫu ở mục 5. Thư mục này bị git bỏ qua, chỉ dùng làm sổ tay.
  - Ghi thêm một dòng vào `.superpowers/sdd/2026-12-07-label-scan-shop-match-and-chat-order/progress.md`, dạng `Task N: complete (...)`.

**Dừng lại hỏi người dùng khi:**

- Một bước cần thao tác không đảo ngược được: xóa dữ liệu, ghi DB thật, đặt đơn thật.
- Phần 3 không đạt được cả hai mục tiêu đo dù đã chỉnh ngưỡng.
- `git status` có thay đổi lạ ngay trong file của tính năng mà bạn không làm, tức là có phiên khác đang sửa cùng chỗ.
- Mọi trường hợp khác: tự quyết, ghi vào báo cáo dạng `Quyết định: <gì> vì <sao>; nếu sai thì <hậu quả>`, rồi làm tiếp.

## 1. Tính năng làm gì

**Khi shop có bán món khách quét:**

- Thẻ kết quả hiện đúng món: cùng hãng, cùng loại, công thức khớp.
- Thẻ hiện các dung tích shop đang bán, ví dụ quét chai CeraVe 355 ml thì vẫn mời mua bản 473 ml, 236 ml hoặc 88 ml.
- Ưu tiên bản lẻ. Chỉ hiện combo khi shop chỉ bán dạng combo.

**Khi dữ liệu không phân biệt được** (hai dòng sản phẩm cùng công thức, tên quét không rõ): thẻ hỏi "Bạn đang cầm sản phẩm nào?" để khách tự chọn.

**Năm nút chữ** (không emoji):

- "Nhận routine với sản phẩm này"
- "Mua ngay"
- "Hỏi chi tiết sản phẩm"
- "Thêm vào giỏ"
- "Gợi ý sản phẩm cùng loại"

**"Mua ngay":**

- Gửi câu `Mình muốn đặt mua 1 {tên} (mã SP {id})` vào Syna. Agent hiện có tạo đơn nháp, khách xác nhận bằng OTP.
- Khách chưa đăng nhập: thấy lời nhắc đăng nhập.
- Tài khoản nhân viên: thấy "Tài khoản nhân viên không đặt hàng được".

**Khối gợi ý bên dưới thẻ:**

- Shop có bán món đã quét: gợi ý món cùng công dụng hợp da khách.
- Shop không bán: gợi ý "món tương đương", là các món có cùng hoạt chất nhiều nhất.

## 2. Trạng thái hiện tại

### 2.1 File của tính năng (đều chưa commit)

| File | Trạng thái |
|---|---|
| `ai-service-flask/label_service/shop_match.py` | xong (phần 1) |
| `ai-service-flask/scripts/dump_label_match_fixture.py` | xong (phần 1), đã chạy một lần |
| `ai-service-flask/tests/label_service/fixtures/shop_catalog_sample.json` | xong (293 sản phẩm của CeraVe, La Roche-Posay, Anessa, Cocoon, Bioderma) |
| `ai-service-flask/tests/label_service/test_shop_match.py` | xong, 18 test |
| `docs/superpowers/specs/2026-12-07-label-scan-shop-match-and-chat-order-design.md` | spec, người dùng đã duyệt |
| `docs/superpowers/plans/2026-12-07-label-scan-shop-match-and-chat-order.md` | plan |
| `update_quet_nhan_ban_hang.md` | tài liệu này |

### 2.2 File KHÔNG thuộc tính năng (không sửa, không stage, không commit)

- `backend/app/data/search_dictionary.json`: thay đổi của người dùng.
- `docs/superpowers/specs/2026-12-07-mascot-live-deals-design.md` và `docs/superpowers/plans/2026-12-07-mascot-live-deals.md`: một phiên khác đang làm.
- Toàn bộ thay đổi trong `report/` (nhiều file bị xóa): việc của người dùng.
- Còn một `git stash` cũ của `search_dictionary.json`. Không pop.

### 2.3 Phần 1 đã xong

`shop_match.identify(...)` trả `Identification(status, line, candidates)`. Chữ ký đúng như plan Task 1. Kiểm lại ngày 07/12: `pytest tests/label_service` cho 261 passed.

**Khác biệt so với plan, đã chốt, không sửa lại:**

1. **`NAME_TIEBREAK = 0.10`** (plan cũ ghi 0.25).
   - Lý do: catalog có ba dòng sữa rửa mặt CeraVe dùng y hệt một bảng thành phần:
     - "Sạch Sâu Cho Da Thường Đến Da Dầu", id 1/11/228/577;
     - "Cho Da Thường Đến Khô", id 90/36/584;
     - "Làm Sạch & Tẩy Tế Bào Chết Dịu Nhẹ".
   - Vì vậy chỉ còn tên để phân biệt, và tên khác nhau đúng một từ (chênh 0.125).
   - Phần 3 sẽ đo lại.
2. **Có bảng dịch mô tả tiếng Anh sang tiếng Việt** (`_EN_VI`, ví dụ foaming thành "sạch sâu", hydrating thành "thường đến khô"). Bảng này chỉ dùng để tính `name_score`.
3. **Dòng có bản lẻ xếp trước dòng chỉ có combo.**
4. **Hằng số đặt trong `shop_match.py`:**
   - `MAX_CANDIDATE_LINES = 3`;
   - `SEARCH_TIMEOUT_S = 1.5` (phần 2 import từ đây, không khai báo lại).
5. **Kết quả đã kiểm bằng test:**
   - Tên quét rỗng với công thức CeraVe Foaming ra `ambiguous`, không phải `matched`. Test `test_empty_name_with_brand_matches` trong plan đã được thay bằng test ambiguous.
   - "CeraVe Foaming Facial Cleanser" khớp dòng id 1.
   - "CeraVe Hydrating Facial Cleanser" khớp dòng id 90.

**Lỗi dữ liệu cần báo người dùng** (không sửa trong tính năng này): ba dòng CeraVe trên trùng bảng thành phần. Đây là lỗi nhập liệu catalog.

**Chưa làm:** chưa có ai review độc lập phần 1. Xem bước 0.

## 3. Môi trường và lệnh

Máy Windows. Lệnh viết cho Git Bash. Thư mục gốc là `C:/xampp/htdocs/CNM/SkinSyntaxVN---Decoding-Your-Skin-Language`.

| Việc | Lệnh (chạy từ đâu) |
|---|---|
| Test Python label | `cd ai-service-flask && MONGO_URI= MONGODB_URI= GROQ_API_KEY= GEMINI_API_KEY= ../.venv/Scripts/python.exe -m pytest tests/label_service -q` |
| Test Python agent | cùng tiền tố, `tests/agent_graph/test_tools.py tests/agent_graph/test_invariants.py tests/agent_graph/test_routes.py -q` |
| Test PHP | `php backend/tests/unit/LabelScanTest.php` (gốc repo) |
| Cú pháp PHP | `php -l <file>` |
| Test JS | `node --test frontend/public/assets/js/tests/label-scan.test.js` |
| Cú pháp JS | `node --check frontend/public/assets/js/ai-chat-label-scan.js` |
| Nạp lại Flask | `docker compose restart ai-service`, rồi đợi `docker ps` báo `skinsyntax-ai ... (healthy)` |
| Chạy script trong container | `MSYS_NO_PATHCONV=1 docker exec skinsyntax-ai python scripts/<tên>.py` (container mount `ai-service-flask` vào `/app`) |
| E2E | `NODE_PATH="$LOCALAPPDATA/npm-cache/_npx/9833c18b2d85bc59/node_modules" node e2e/label-scan.e2e.cjs` (web ở `http://127.0.0.1:8080`) |
| GitNexus | `node .gitnexus/run.cjs impact "<symbol>" --direction upstream --repo .` và `node .gitnexus/run.cjs detect-changes --scope all --repo .`. Nếu chỉ mục cũ thì chạy trước `node .gitnexus/run.cjs analyze --index-only`. |

Ghi chú:

- Trong Git Bash, `docker cp` và `docker exec` cần `MSYS_NO_PATHCONV=1`, nếu không đường dẫn `/app/...` bị đổi sai.
- Code PHP và JS có hiệu lực ngay. Code Flask phải restart `ai-service`.
- Lần gọi tìm kiếm hybrid đầu tiên sau khi restart mất khoảng 11 giây, các lần sau 0,06 đến 0,4 giây.

## 4. Các bước còn lại

### Bước 0: Review phần 1 (làm trước phần 2)

Đọc `shop_match.py` và `test_shop_match.py` đối chiếu với plan Task 1 (mục Semantics) và mục 2.3 ở trên. Kiểm các điểm:

- `identify` không bao giờ ném lỗi. Lỗi từ `text_loader` hoặc `search` đều ra `NONE`, hoặc bỏ nguồn search.
- `text_loader` được gọi tối đa hai lần mỗi lượt.
- Lọc loại theo `type_categories`. Với `None`, chỉ ngưỡng `HIGH_JACCARD` được nhận.
- So hãng qua `norm_brand`. Hãng rỗng thì chỉ dùng nguồn search.
- Quy tắc chọn dung tích đúng plan. Tối đa 3 ứng viên.

Lỗi nặng thì sửa ngay, có test kèm. Lỗi nhỏ thì ghi vào báo cáo `task-0-report.md`.

### Phần 2: Nối bộ đối chiếu vào luồng quét, đọc dung tích, gợi ý cùng công dụng và món tương đương

Làm đúng plan Task 2. Các vị trí code hiện tại và quyết định bổ sung như sau.

**Vị trí code:**

- `ai-service-flask/label_service/vision.py`:
  - `SYSTEM_PROMPT` ở dòng 19 (danh sách khóa JSON ở dòng 21 đến 22);
  - `class LabelText` ở dòng 43;
  - `_parse` ở dòng 122.
- `ai-service-flask/label_service/service.py`:
  - `class LabelRequest` ở dòng 55, `_opt_str` ở dòng 77, `parse_request` ở dòng 86;
  - `_blank` ở dòng 194;
  - `LabelAnalyzeService.__init__` ở dòng 225;
  - `_analyze`:
    - bước 1 (vision) ở dòng 287;
    - bước 3 (match) ở dòng 322 đến 333;
    - loại món trong giỏ ở dòng 342;
    - bước 8 (gợi ý) ở dòng 402 đến 409;
  - `_alternatives` ở dòng 459 (chỉ có một nơi gọi, dòng 406);
  - `_save` ở dòng 487;
  - `get_label_service` ở dòng 519.
- Catalog: `self.catalog.products()` trả list dict; `self.catalog.get(pid)` trả một dict (`search_service/catalog.py` dòng 193, 213).

**Quyết định bổ sung:**

1. **Danh sách sản phẩm cho `identify`:** `products = self.catalog.products()` nếu có catalog. Nếu `catalog` là `None` hoặc lỗi thì dùng `[]` (khi đó ra `NONE`).
2. **`type_categories`:** lấy `frozenset(step.categories)` với `step = self.cart_service.routine.step(STEP_BY_TYPE[ptype])` khi `ptype` có trong `STEP_BY_TYPE` và có step. Ngược lại là `None`.
3. **`scan_keys`:** `[k for k, _ in pairs]`. **`net_size`:** `req.net_size or label.net_size`. Lấy ở bước 1 giống cách lấy `name`, `brand`. Với đường dán chữ (`ingredients_text`) thì là `req.net_size`.
4. **Tìm kiếm có giới hạn thời gian:**
   - Trong `service.py` khai báo `_SEARCH_POOL = ThreadPoolExecutor(max_workers=2)` ở cấp module.
   - Thêm hàm `_timed_search(fn, timeout=shop_match.SEARCH_TIMEOUT_S)`, trả về một callable `(q) -> list[str]`. Callable này gọi `future.result(timeout)`. Khi hết giờ hoặc lỗi thì trả `[]` và chỉ log `type(exc).__name__`.
   - `LabelAnalyzeService.__init__` thêm tham số `search: Callable[[str], Sequence[str]] | None = None`.
   - `get_label_service` truyền `_timed_search(lambda q: [str(h.product["id"]) for h in get_parts()["memo"].hits(q)])`.
5. **Sau khi `identify`:**
   - **`matched`:**
     - `sel = line.selected_variant_id`;
     - `matched_id = sel`, `match_score = line.score`;
     - `name` là `ten_san_pham` của `self.catalog.get(sel)`, cắt 200 ký tự, dự phòng là tên quét;
     - nếu `ptype == "other"` thì `ptype = self._type_from_catalog(sel)`;
     - `variants = [{"product_id", "size_label", "is_combo", "in_stock"}]` theo đúng thứ tự `line.variants`.
   - **`ambiguous`:**
     - `matched_id = None`, `match_score = None`, `variants = []`, `selected_variant_id = None`;
     - `candidates = [{"name": line.name, "variants": [...cùng dạng...], "selected_variant_id": line.selected_variant_id}]`, tối đa 3.
   - **`none`:** mọi danh sách rỗng, `selected_variant_id = None`.
   - `result["product"]` có thêm `net_size`, `match_status`, `variants`, `selected_variant_id`, `candidates`. Giữ `matched_product_id` và `match_score`.
6. **Loại trùng:**
   - Đặt `exclude_ids` là mọi `product_id` trong `variants` của dòng đã khớp (rỗng nếu không khớp).
   - Ở dòng 342, `cart_ids` loại mọi id trong `exclude_ids`. Lý do: không so xung đột một món với chính nó ở dung tích khác.
   - Đổi tham số `matched_id` của `_alternatives` thành `exclude_ids: set[str]`, giữ vị trí tham số. Thay `if pid == matched_id` bằng `if pid in exclude_ids`. Chạy impact cho `_alternatives` trước.
7. **Bước 8, thay khối dòng 402 đến 409:**
   ```
   gentle = fit.verdict in ("caution", "avoid") or any(c["severity"] == "high" for c in conflicts)
   alternatives, kind = [], ("gentler" if gentle else "same_use")
   if step_key:
       if match_status == "none":
           alternatives = find_equivalents(...)   # bọc try, lỗi thì []
           if alternatives: kind = "similar_formula"
       if not alternatives:
           alternatives = self._alternatives(step_key, cart_all, exclude_ids, profile, rules, cart_pairs, cart_cats)  # giữ try/except cũ
   result["alternatives_kind"] = kind
   ```
   Nghĩa là gợi ý cùng công dụng giờ luôn chạy khi biết loại sản phẩm, không chỉ khi da không hợp. Các test cũ khẳng định "không có gợi ý khi hợp da" (ví dụ `test_k05_oily_acne_good_no_alternatives`) sẽ phải sửa theo hành vi mới. Ghi rõ trong báo cáo test nào đã sửa và vì sao.
8. **`equivalents.py`** (module mới, chữ ký đúng plan):
   - **Đầu vào:**
     - `active_keys` = khóa của `refs` có `role == "active"`, bỏ trùng, giữ thứ tự;
     - `active_names = {k: display.get(k) or k}`;
     - `products_by_id = {str(p["id"]): p for p in products}`;
     - `keep = lambda pid, cand_pairs: rules is None or evaluate(cand_pairs, profile, rules, 1.0).verdict not in ("caution", "avoid")`.
   - **Nguồn ứng viên:** chỉ lấy từ `search(query)[:SEARCH_TOP_K]`. Khi `search` là `None` thì trả `[]`.
   - **Lọc:** còn hàng, đúng loại.
   - **Sắp xếp và lấy:** theo `(share, jaccard)` giảm dần, lấy tối đa 3.
   - **INCI của ứng viên:** tải một lần bằng `text_loader` (`full`, nếu thiếu thì `sach`), rồi parse bằng `parse_ingredients(text, aliases)`.
   - **Bảng tên loại tiếng Việt:** khai báo `TYPE_LABEL_VI` trong `equivalents.py`.
   - Chỉ gọi khi `match_status == "none"` **và** biết loại (`step_key` có giá trị), đúng spec.
9. **`_blank`:** `product` có thêm:
   - `"net_size": ""`
   - `"match_status": "none"`
   - `"variants": []`
   - `"selected_variant_id": None`
   - `"candidates": []`

   Ở gốc kết quả có thêm `"alternatives_kind": "same_use"`.
10. **Kiểm tra request:** `parse_request` nhận thêm `net_size` (tùy chọn, chuỗi, tối đa 20 ký tự sau khi strip). Sai kiểu hoặc dài hơn thì `LabelValidationError("net_size")`. Dùng `_opt_str` sẵn có nếu hợp.
11. **Vision:** thêm khóa `net_size` vào danh sách trong `SYSTEM_PROMPT`, kèm câu "dung tích hoặc khối lượng in trên nhãn, ví dụ \"355 ml\"; để rỗng nếu không thấy". Trong `LabelText` thêm `net_size: str = ""`. `_parse` dùng `_clean_text(data.get("net_size"), 20)`.
12. **`_save`:** không cần sửa. `label_scan` đã lưu nguyên kết quả, nên tự có các khóa mới.

**Test bắt buộc:** đúng danh sách ở plan Task 2 bước 1, cộng thêm `test_cart_excludes_all_variants_of_matched_line`.

**PASS khi:**

- `pytest tests/label_service -q` xanh hết, gồm các test của phần 1.
- `pytest tests/label_service/test_catalog_match.py` vẫn xanh.

### Phần 3: Đo độ chính xác, chỉnh ngưỡng

Làm đúng plan Task 3, thêm các điểm sau:

- Script đọc Atlas **chỉ đọc**, chạy trong container. Đây không phải test. Tuyệt đối không ghi.
- **Tốc độ:** nạp sẵn INCI cho toàn bộ catalog, khoảng 2.853 món.
  - Gọi `mongo_text_loader` theo lô 200 id và lưu vào dict.
  - Truyền vào `identify` một `text_loader` chỉ đọc từ dict đó.
  - Không gọi Atlas 2.853 lần.
- **Loại sản phẩm và `type_categories`:** dùng `svc = get_label_service()`, rồi lấy `svc._type_from_catalog(pid)` và `svc.cart_service.routine.step(...)`.
- **"Bản lẻ":** `not shop_match.is_combo(name)`.
- **In thêm hai mục để người dùng sửa dữ liệu:**
  - (a) Các cặp dòng sản phẩm khác `base_name` nhưng trùng hệt bảng thành phần, gồm id, tên và hãng, tối đa 30 cặp.
  - (b) Số ca `ambiguous` do trùng công thức.
- **Mục tiêu:** `wrong < 1%` và `correct + correct_ambiguous >= 95%`.
  - Chỉ chỉnh hằng số trong `shop_match.py`. Test phần 1 phải vẫn xanh, kể cả Foaming khớp dòng 1 và Hydrating khớp dòng 90.
  - Không đạt cả hai thì dừng, báo người dùng các con số và lựa chọn đánh đổi.
- Ghi con số cuối cùng vào báo cáo và vào mục 6 của tài liệu này.

### Phần 4: PHP kiểm tra và làm giàu dữ liệu

Làm đúng plan Task 4.

**Vị trí code:**

- `backend/app/services/SearchRecommendClient.php`:
  - `LABEL_ALT_REASONS` ở dòng 375 (thêm `'similar_formula'`);
  - `validateLabelResponse` ở dòng 378;
  - khối `product` ở dòng 415 đến 422;
  - khối `alternatives` ở dòng 523 (giữ giới hạn 3 món, `reason_params` tối đa 4 mục, mỗi mục tối đa 80 ký tự).
- `backend/app/services/LabelScanPresenter.php`:
  - `present` ở dòng 12 (gom id ở dòng 15 đến 34, xử lý món khớp ở dòng 45 đến 52);
  - `presentHistory` ở dòng 111;
  - `card` ở dòng 134;
  - `detailUrl` ở dòng 146.
- `backend/app/controllers/LabelScanController.php`:
  - vòng chuyển `product_name`, `brand` ở dòng 328 (chỉ ở đường dán chữ);
  - `sessionSnapshot` ở dòng 145;
  - `lookup` ở dòng 573 (`SanPham::findVisibleByIds`).

**Quyết định bổ sung:**

1. **Kiểm tra dữ liệu (validate):**
   - Mỗi variant gồm:
     - `product_id` đúng `PRODUCT_ID_PATTERN`;
     - `size_label` là chuỗi, cắt 20 ký tự;
     - `is_combo` và `in_stock` ép về bool.
   - `candidates[*]`:
     - `name` cắt 200 ký tự;
     - `variants` cùng quy tắc;
     - `selected_variant_id` phải nằm trong `variants` của nó, nếu không thì lấy variant đầu.
   - Khóa `alternatives_kind` ở gốc kết quả: ngoài tập cho phép thì đặt `"gentler"`.
2. **Làm giàu dữ liệu (present):**
   - Gom vào **một** lần `lookup` mọi id: món khớp, mọi variant, mọi variant của candidates, xung đột, gợi ý.
   - Mỗi variant còn hiển thị được gộp thêm `name`, `price`, `image_url`, `url`. Dùng lại `self::card($id, $row)` để cùng định dạng với thẻ gợi ý.
   - Sau khi chọn lại, cập nhật `product.name`, `product.url`, `product.matched_product_id` theo variant được chọn.
3. **`sessionSnapshot`:** không cần sửa. Nó đã đọc `matched_product_id`, mà giá trị này bằng variant đang chọn. Thêm một check khẳng định điều đó.
4. **Controller:** chuyển `net_size` riêng (cắt 20 ký tự), không gộp vào vòng 200 ký tự.

**PASS khi:**

- `php backend/tests/unit/LabelScanTest.php` báo `N passed, 0 failed`.
- `php -l` sạch trên ba file.

### Phần 5: Widget (các ô dung tích, khung chọn, năm nút, quy tắc mua)

Làm đúng plan Task 5.

**Vị trí code trong `frontend/public/assets/js/ai-chat-label-scan.js`:**

- `SKIN_LABELS` ở dòng 8 (đã có, viết hoa chữ đầu; tiêu đề dùng `.toLowerCase()`);
- `baseFields` ở dòng 120;
- `followUpTexts` ở dòng 146;
- `renderHeader` ở dòng 206 đến 222;
- `renderAlternatives` ở dòng 346 đến 371;
- `renderFollowUps` ở dòng 373;
- `renderCard` ở dòng 379 đến 413;
- `init` ở dòng 468;
- `toMessage` ở dòng 508;
- bộ xử lý click ở dòng 584 đến 624;
- `_test` ở dòng 641.

**Vị trí code trong `frontend/views/components/ai_chat_widget.php`:**

- `SkinSyntaxLabelScan.init({...})` ở dòng 3412 đến 3429;
- bộ xử lý `[data-ai-add-cart]` khoảng dòng 3220 đến 3250 (POST `them_gio_hang_ajax`, trả `{ok, cart_count}`).

**Quyết định bổ sung:**

1. **`role` và `loginUrl`:**
   - Widget gọi `renderCard` ngoài closure của `init`, nên lưu `deps.role = opts.role || 'guest'` và `deps.loginUrl = opts.loginUrl || 'index.php?auth=login'` ngay trong `init`.
   - Trong PHP thêm:
     - `role: <?= json_encode(function_exists('current_role') ? current_role() : 'guest') ?>,`
     - `loginUrl: '<?= (defined('BASE_URL') && trim(BASE_URL) !== '') ? rtrim(BASE_URL, '/') . '/index.php?auth=login' : 'index.php?auth=login' ?>',`
2. **Lưu lựa chọn dung tích hoặc dòng:** không dựng lại cả message.
   - Thêm vào `init` trong PHP một option `patchMessage: function (id, patch) { ... Object.assign(messages[index], patch); saveMessages(); renderMessages(); }`.
   - JS dùng `opts.patchMessage(msgId, { labelScan: next })`, và gán `results[msgId] = next`. Nếu thiếu `patchMessage` thì dùng `replaceMessage` như plan.
   - Lý do: tin lịch sử còn `products`, `timestamp`, `content` riêng. Dựng lại sẽ làm mất chúng.
   - Lựa chọn chỉ lưu trong sessionStorage. Mở lại hội thoại từ server thì về lựa chọn ban đầu. Chấp nhận được.
3. **`renderHeader`:**
   - Bỏ nút `.ai-label-card__addcart` (🛒). Chỉ còn một nút "Thêm vào giỏ" trong hàng năm nút.
   - Đổi "✓ Có bán tại shop" thành "Có bán tại shop".
4. **Nút "Thêm vào giỏ"** dùng `data-ai-add-cart="{id đang chọn}"` và **không** có `data-ls-action`, để bộ xử lý giỏ hàng có sẵn của widget nhận click. Bốn nút còn lại dùng `data-ls-action` là `routine`, `buy`, `details`, `similar`.
5. **Chip câu hỏi xung đột:** chỉ giữ chip `Dùng {tên} chung với {món khác} được không?` (khi có xung đột), đặt trước năm nút. Bỏ chip "có hợp với da mình không?" và chip routine cũ. Sửa test `I4` theo hành vi mới.
6. **`{tên}` trong câu gửi:** tên variant đang chọn (`variant.name` do PHP gắn), qua `truncateName` (60 ký tự). Mã SP mới là thứ xác định món, nên tên rút gọn không sao. Khi shop không bán thì dùng `product.name`.
7. **Kết quả cũ:**
   - Kết quả không có `match_status` nhưng có `matched_product_id`: coi là `matched` với một món. Không hiện ô dung tích. Các nút dùng `matched_product_id`.
   - Không có cả hai: chế độ "shop không bán".
8. **Hết hàng:**
   - Ô hết hàng có `disabled` và chữ "Hết hàng".
   - Mọi variant hết hàng thì "Mua ngay" và "Thêm vào giỏ" bị `disabled`, kèm ghi chú "Tạm hết hàng".
9. **Lời nhắc đăng nhập khi bấm "Mua ngay":**
   - Chèn một lần, kiểm bằng `card.querySelector('[data-ls-login-note]')`.
   - `renderMessages` vẽ lại sẽ xóa lời nhắc. Chấp nhận được.
10. **Gợi ý "món tương đương":** dòng lý do của mỗi thẻ là `'Cùng hoạt chất: ' + reason_params.join(', ')`. Đặt nó vào `summary` của `mapped`.
11. **CSS mới:**
    - Các lớp: `.ai-label-card__variants`, `.ai-label-card__chip` (kèm trạng thái `[aria-pressed="true"]` và `:disabled`), `.ai-label-card__picker`, `.ai-label-card__actions`, `.ai-label-card__note`.
    - Dùng lại biến màu đang có trong `frontend/public/assets/css/ai-chat-label-scan.css`.
12. **Không sửa:** các emoji cũ khác trong thẻ (⚠️ cảnh báo, ✏️ "Sửa nếu đọc sai", 📷 ghi chú ảnh). Chúng nằm ngoài phạm vi.

**Test bắt buộc:** đúng danh sách ở plan Task 5 bước 1, cộng thêm `patchMessage is used when provided`.

**PASS khi:**

- `node --test frontend/public/assets/js/tests/label-scan.test.js` xanh hết.
- `node --check` sạch.
- `php -l frontend/views/components/ai_chat_widget.php` sạch.

### Phần 6: Quy tắc cho agent khi gặp "(mã SP N)"

- Thêm đúng bullet ở plan Task 6 bước 2 vào `AGENT_PROMPT` trong `ai-service-flask/agent_graph/prompts.py`, trong mục `# Chuẩn bị đơn (BUY)` (dòng 108), trước `# Tra đơn`.
- **Không đổi `PROMPT_VERSION`.** Giá trị `"2026-11-17.1"` đang được khẳng định ở `tests/agent_graph/test_prompts_llm.py:29` và `tests/agent_graph/test_tools.py:1001`.
- **Test mới** `tests/agent_graph/test_prompt_scan_buy.py`:
  - Cắt mục giống `test_tools.py:1002`: `AGENT_PROMPT.split("# Chuẩn bị đơn", 1)[1].split("# Tra đơn", 1)[0]`.
  - Khẳng định trong mục có `(mã SP`, `prepare_order_draft`, `mentioned_items` và `không đổi sang sản phẩm khác`.
- **PASS khi:** test mới cùng `test_tools.py`, `test_invariants.py` và `test_routes.py` xanh. Không chạy `test_prompts_llm.py` nếu nó gọi model thật.

### Phần 7: Kiểm thử đầu cuối

Làm đúng plan Task 7, thêm các điểm sau:

- **Khởi động lại Flask** trước khi chạy: `docker compose restart ai-service`.
- **Phần MOCK** ở `e2e/label-scan.e2e.cjs` dòng 143 đến 151:
  - Mock trả về đúng dạng PHP gửi ra trình duyệt (`{ok: true, result: {...}}` sau khi làm giàu), không phải dạng Flask.
  - Theo dõi lệnh giỏ hàng: `mp.route('**/index.php?r=them_gio_hang_ajax*', ...)`. Ghi lại `request().postData()` (FormData có `product_id`), rồi trả `{"ok":true,"cart_count":1}`.
  - Theo dõi `ai_chat_agent_stream`: khi khách vãng lai bấm "Mua ngay" thì **không** được có request nào.
- **Phần chạy thật:**
  - Ảnh thật nằm ở `report/label-scan-e2e/inputs` (chưa có ảnh CeraVe). Nếu không có ảnh CeraVe, dùng ô dán thành phần, gửi INCI CeraVe Foaming với tên "CeraVe Foaming Facial Cleanser", hãng CeraVe, loại cleanser.
  - Giữa hai lần gọi ảnh phải cách ít nhất 65 giây, vì Groq miễn phí chỉ khoảng 1 ảnh mỗi phút.
- **Phần đăng nhập rồi bấm "Mua ngay":**
  - **Không** dùng tài khoản thật của người dùng.
  - Chỉ chạy khi repo có tài khoản test khai báo rõ trong file seed hoặc fixture.
  - Nếu không có, ghi `E2E logged-in buy NOT RUN` và để người dùng tự kiểm theo các bước ở mục 6.
  - Dù trường hợp nào cũng không bấm "Xác nhận đặt hàng".

### Bước cuối: review toàn nhánh, kiểm tra, commit

1. **Review toàn bộ thay đổi** so với spec:
   - Nếu chạy bằng Claude Code: mở một subagent review trên model mạnh nhất.
   - Nếu chạy bằng Codex: tự review theo danh sách Review Focus trong plan.
   - Sửa lỗi nặng, chạy lại test liên quan.
2. **Chạy lại toàn bộ:** pytest `tests/label_service`, các test agent ở phần 6, `LabelScanTest.php`, test JS, `node --check`, `php -l`.
3. **Kiểm khoảng trắng:** `git diff --check` trên các file của tính năng.
4. **GitNexus:** chạy `node .gitnexus/run.cjs detect-changes --scope all --repo .` và ghi mức rủi ro. Các lần commit trước của luồng quét nhãn đều ra CRITICAL vì file nối nhiều nơi. Đó là bình thường, chỉ cần ghi lại.
5. **Stage đúng file của tính năng** (mục 2.1 cộng các file sửa ở phần 2 đến 7), không dùng `git add -A`.
   - Message gợi ý: `feat(label-scan): match scans to shop lines with size variants, quick actions and in-chat ordering`.
   - Không ghi Co-Authored-By Claude.
   - Không push.
6. **Cập nhật tài liệu:** mục 6 của tài liệu này (kết quả, con số đo phần 3, việc còn lại), và dòng tóm tắt trong `update.md`.

## 5. Mẫu báo cáo sau mỗi phần

```
# Task N report: DONE | DONE_WITH_CONCERNS | BLOCKED
Files: <danh sách file sửa/tạo>
GitNexus impact: <symbol> -> <số caller>, risk <mức>
Tests: <lệnh> -> <kết quả>
Quyết định: <gì> vì <sao>; nếu sai thì <hậu quả>
Test cũ đã sửa: <tên test> vì <hành vi mới>
Còn mở: <việc chưa làm, lý do>
```

## 6. Kết quả và việc cho người dùng (điền khi xong)

- Kết quả đo phần 3: _chưa có_.
- Danh sách cặp sản phẩm trùng bảng thành phần (để sửa dữ liệu): _chưa có_.
- **Người dùng tự kiểm bằng tay sau khi xong:**
  1. Đăng nhập tài khoản khách và mở chat Syna.
  2. Dán thành phần CeraVe Foaming (tên "CeraVe Foaming Facial Cleanser", dung tích 355ml). Thẻ phải hiện "Có bán tại shop" cùng các ô dung tích.
  3. Bấm ô 236ml, rồi "Mua ngay". Syna phải tạo thẻ đơn nháp đúng món 236ml.
  4. Bấm "Xác nhận đặt hàng" chỉ khi muốn đặt thật.

## 7. Rủi ro đã biết

- **Trùng công thức trong catalog:** khách có thể phải chọn dòng sản phẩm nhiều hơn mong muốn cho tới khi dữ liệu được sửa.
- **Lượt quét đầu sau khi restart:** tìm kiếm hybrid chạy nguội mất khoảng 11 giây, vượt ngưỡng 1,5 giây. Lượt đó chỉ đối chiếu theo hãng, nên món tên lạ hoặc thiếu hãng có thể ra "không bán".
- **Hai phiên làm việc song song:** repo đang có phiên khác (mascot live deals). Trước khi commit, xem `git status` và chỉ stage file của tính năng này.
