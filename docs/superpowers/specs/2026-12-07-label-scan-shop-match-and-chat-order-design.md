# Quét nhãn: nhận đúng sản phẩm trong shop và chốt đơn ngay trong chat

Ngày 07/12/2026, nhánh `syna_10_11`. Người dùng đã duyệt hướng làm và phương án A.

## Mục đích

Khách chụp bảng thành phần của một sản phẩm. Nếu shop có bán sản phẩm đó, Syna phải nhận ra đúng món: đúng loại, đúng hãng, đúng dòng (cùng công thức), kể cả khi shop chỉ có dung tích khác với chai khách đang cầm. Ví dụ khách quét sữa rửa mặt CeraVe 355ml, shop có bản 473ml, 236ml, 88ml và 30ml, thì vẫn mời khách mua.

Từ thẻ kết quả, khách đi một mạch tới đặt hàng ngay trong chat. Ngoài món vừa quét, Syna gợi ý thêm vài sản phẩm cùng công dụng hợp với loại da của khách. Dưới câu trả lời có các nút bấm nhanh:
- Nhận routine với sản phẩm này
- Mua ngay
- Hỏi chi tiết sản phẩm
- Thêm vào giỏ
- Gợi ý sản phẩm cùng loại

## Hiện trạng (đã đo trên dữ liệu thật ngày 07/12)

**Bộ so khớp hiện tại** nằm ở `ai-service-flask/label_service/catalog_match.py`. Nó lọc ứng viên theo chữ trong tên (ít nhất 50% số chữ trùng), rồi xác nhận bằng độ trùng thành phần (Jaccard trên 15 thành phần đầu).

Kết quả thử với bảng thành phần thật của sữa rửa mặt CeraVe Foaming (25 thành phần):

| Tên đưa vào | Kết quả |
|---|---|
| "CeraVe Foaming Facial Cleanser 355ml" | Không khớp |
| "Foaming Cleanser" | Không khớp |
| Tên rỗng | Không khớp |
| "Sữa rửa mặt CeraVe sạch sâu 355ml" | Chỉ ra mã 1 (bản 473ml), Jaccard 0,579, bỏ qua các bản 236ml (mã 11), 88ml (mã 228) và 30ml (mã 577) |

Lý do: tên trong shop là tiếng Việt, nên nhãn tiếng Anh hầu như không qua được bước lọc theo tên. Đây có lẽ là lý do cả 8 ảnh demo đều không hiện "Có bán tại shop".

**Catalog** (`search_service/catalog.py`, 2853 sản phẩm):
- Mỗi sản phẩm có `thuong_hieu`, `loai_san_pham`, `category_keys`, `in_stock`, `price`, `sold`.
- Dung tích chỉ nằm trong tên.
- Thành phần đầy đủ (INCI) đọc bằng `search_service.cart_analyze.mongo_text_loader` (trường `full`/`sach`).
- Các bản khác dung tích của cùng dòng có cùng bảng thành phần.
- Có hai kiểu combo:
  - combo nhiều chai của cùng một món, ví dụ "[Mini] Combo 5 Sữa Rửa Mặt CeraVe Sạch Sâu … 30ml";
  - combo nhiều món khác nhau, ví dụ "Combo CeraVe Sữa Rửa Mặt … 236ml + Sữa Dưỡng Ẩm 30ml".

**Tìm kiếm lai BM25 + vector đã có sẵn** (`get_parts()["memo"].hits(q)`, BM25 kết hợp Chroma, trộn bằng RRF). Thử với tên tiếng Anh:
- "CeraVe Foaming Facial Cleanser": top 8 toàn sữa rửa mặt CeraVe, nhưng không có dòng Sạch Sâu là dòng đúng.
- "CeraVe Hydrating Facial Cleanser": ra sữa rửa mặt Naris, sai hãng.
- "La Roche-Posay Effaclar Purifying Foaming Gel": BM25 bắt được combo có chứa Effaclar nhờ chữ tiếng Anh trong trường thành phần.
- "Anessa Perfect UV …": ra đúng hãng và đúng loại.
- Lần gọi đầu mất 10,9 giây vì nạp mô hình embedding; các lần sau 0,06 đến 0,4 giây.

Kết luận: tìm kiếm lai giúp gom thêm ứng viên (nhất là khi đọc thiếu hãng), nhưng không đủ chính xác để tự quyết.

**Phân loại sản phẩm:**
- `vision.py` trả `product_type` thuộc một trong cleanser, toner, serum, moisturizer, sunscreen, mask, other.
- `service.py` đã có `STEP_BY_TYPE` và `cart_service.routine.step(step_key).categories` để đổi loại này ra `category_keys` của catalog.

**Đặt hàng trong chat:**
- `SYNA_AGENT_V2=1`.
- `ChatAgentGate::scopesFor` chỉ cho khách đã đăng nhập, không phải nhân viên, quyền `cart:write` và `draft:create`.
- Agent dùng công cụ `prepare_order_draft(product_ids, qty, …)` để tạo đơn nháp. Thẻ đơn hiện ra, khách tự bấm "Xác nhận đặt hàng" rồi qua OTP.
- `LabelScanController::sessionSnapshot` đã đưa kết quả quét gần nhất cho agent đọc.

## Mục tiêu

1. Nhận đúng sản phẩm theo hãng, loại và công thức. Không phụ thuộc tên tiếng Anh hay tiếng Việt.
2. Gom các bản khác dung tích của cùng dòng. Chọn sẵn bản gần dung tích quét nhất. Ưu tiên bản bán lẻ còn hàng; bản hết hàng làm mờ. Chỉ hiện combo khi dòng đó shop chỉ bán dạng combo.
3. Luôn có khối gợi ý cùng công dụng (3 món) hợp loại da trong hồ sơ.
4. Năm nút chữ (không biểu tượng) như phần Mục đích.
5. "Mua ngay" đi qua luồng đơn nháp và OTP sẵn có của Syna. Khách phải đăng nhập.
6. Có bộ test cho các trường hợp khớp và một phép đo độ chính xác trên toàn catalog.

## Ngoài phạm vi

- Sửa luồng đơn nháp, OTP và trang thanh toán.
- Đổi mô hình đọc ảnh.
- Đổi lược đồ Neo4j.
- Sửa đặc tả trong báo cáo.

## Không chấp nhận

- Gọi một sản phẩm khác loại hoặc khác hãng là "đúng sản phẩm".
- Tạo đơn khi khách chưa tự xác nhận.
- Khách vãng lai hoặc tài khoản nhân viên tạo được đơn nháp.
- Biểu tượng trên các nút.
- Bước so khớp làm việc quét chậm đi rõ rệt: mục tiêu dưới 500 ms khi đã ấm máy, và không bao giờ làm hỏng cả lượt quét.

## Phương án đã cân nhắc

- **A (chọn):** so khớp theo luật trong Flask. Các nút gửi câu có sẵn (kèm mã sản phẩm) cho agent Syna, agent dùng luồng đơn nháp và OTP đang chạy. Người dùng chọn vì muốn chốt đơn ngay trên chatbot bằng luồng đã có.
- **B:** nút "Mua ngay" gọi thẳng dịch vụ tạo đơn nháp, không qua AI. Chắc chắn hơn, nhưng phải viết lại phần hỏi địa chỉ và số điện thoại mà agent đang làm. Không chọn.
- **C:** để AI tự chọn sản phẩm từ danh sách ứng viên. Chậm, tốn thêm lượt gọi API, khó kiểm chứng. Bỏ.

Về câu hỏi dùng tìm kiếm lai BM25 và vector:
- Tìm kiếm lai chỉ dùng làm **một nguồn ứng viên**. Người quyết định vẫn là luật cứng (hãng, loại, công thức).
- So công thức bằng danh sách thành phần đã chuẩn hóa (Jaccard trên khóa INCI) vì chính xác hơn embedding. Bảng thành phần của các sữa rửa mặt giống nhau về ngữ nghĩa nên vector khó phân biệt.

## Thiết kế

### 1. Nhận ra sản phẩm (`label_service/catalog_match.py`)

**Ứng viên** là hợp của hai nguồn:
1. Tất cả sản phẩm cùng hãng, so tên hãng sau khi bỏ dấu và chữ hoa. Ví dụ CeraVe có 37 sản phẩm.
2. Kết quả tìm kiếm lai với câu "hãng + tên đọc được", lấy 20 kết quả đầu. Có giới hạn thời gian; quá hạn hoặc lỗi thì bỏ nguồn này.

Sau đó lọc ứng viên theo **loại**: `category_keys` phải giao với `categories` của bước routine ứng với `product_type`. Nếu `product_type` là "other" thì không lọc loại, nhưng ngưỡng công thức phải ở mức cao.

**Xác nhận công thức:**
- Nạp INCI của các ứng viên còn lại trong một lần gọi `text_loader`, tính Jaccard như hiện tại.
- Điều kiện nhận:
  - cùng hãng, cùng loại và Jaccard đạt ngưỡng cùng hãng; ngưỡng hiện tại là 0,5, sẽ chỉnh theo phép đo ở mục 5;
  - hoặc Jaccard đạt ngưỡng cao (hiện 0,8).
- Điểm tên chỉ dùng để phân thắng thua khi bằng điểm.
- Khi vision không đọc được hãng, chỉ dùng nguồn tìm kiếm lai và bắt buộc đạt ngưỡng cao.

**Trường hợp mơ hồ:** hai dòng khác nhau có Jaccard chênh nhau không quá 0,05 và điểm tên không phân định được. Khi đó không tự chọn. Trả về tối đa 3 dòng để khách chọn trên thẻ ("Bạn đang cầm sản phẩm nào?").

**Gom dòng sản phẩm:**
- Hai sản phẩm cùng dòng khi cùng hãng, cùng loại và có cùng "tên gốc".
- Tên gốc là tên đã bỏ dấu và chữ hoa, rồi bỏ dung tích (số kèm ml, g, gr, oz), các nhãn trong ngoặc như "[Mini]", "(Mới)", "(Bản Mới)", và tiền tố "Combo N".
- Thêm điều kiện an toàn: Jaccard với món đã khớp từ 0,9 trở lên, hoặc INCI giống hệt.

**Combo:**
- Tên bắt đầu bằng "Combo" (sau khi bỏ "[Mini]") hoặc có dấu "+" thì là combo.
- Ưu tiên bản bán lẻ. Chỉ đưa combo vào danh sách dung tích khi dòng đó không có bản bán lẻ nào.
- Khi đó tính cả combo có món này kèm món khác.

**Dung tích:**
- Đọc từ trường mới `net_size` của vision; nếu không có thì đọc từ tên bằng regex.
- Chọn sẵn bản cùng đơn vị có chênh lệch dung tích nhỏ nhất, ưu tiên bản còn hàng.
- Không biết dung tích thì chọn bản bán lẻ còn hàng bán chạy nhất.

**Kết quả Flask:** `result.product` có thêm các trường dưới đây, đều là trường tùy chọn để không làm hỏng client cũ.
- `match_status`: "matched", "ambiguous" hoặc "none".
- `variants`: danh sách `{product_id, size_label, is_combo, in_stock}`.
- `selected_variant_id`.
- `candidates`: chỉ khi mơ hồ. Mỗi phần tử là một dòng kèm `variants` của dòng đó.
- `matched_product_id` giữ nguyên ý nghĩa, bằng `selected_variant_id`.

**Lỗi:** bất kỳ lỗi nào ở bước này cho ra "none", giữ hành vi không ném lỗi như hiện tại.

### 2. PHP (`LabelScanPresenter`, `SearchRecommendClient::validateLabelResponse`)

- Validate các trường mới (mã sản phẩm dạng số và giới hạn độ dài như các trường khác).
- `present()` tra một lần cho tất cả mã: món khớp, các bản dung tích, các dòng ứng viên, các món gợi ý.
- Gắn tên, giá, ảnh, link, trạng thái hiển thị cho từng bản.
- Bỏ các bản không còn hiển thị. Nếu bản đang chọn bị ẩn thì chọn bản kế tiếp theo cùng quy tắc.
- Không còn bản nào hiển thị thì coi như "none".
- "Không hiển thị" (shop đã ẩn sản phẩm) khác với "hết hàng". *(quyết định của người viết)*
  - Mọi bản của dòng đều hết hàng nhưng vẫn hiển thị: giữ "matched", thẻ làm mờ phần dung tích, khóa "Mua ngay" và "Thêm vào giỏ", ghi "Tạm hết hàng".
  - Ba nút còn lại vẫn dùng được.
- `presentHistory` dùng lại `present()`, nên lịch sử chat tự có giá mới.

### 3. Gợi ý cùng công dụng

- Mở rộng `_alternatives` hoặc thêm một hàm bên cạnh, theo quy ước giữ thuật toán gợi ý cũ.
- Lấy ứng viên cùng bước routine qua `cart_service.step_candidates` với loại da trong hồ sơ.
- Bỏ các món cùng dòng với món đã khớp, bỏ các món bị `skin_fit` đánh giá thận trọng hoặc nên tránh. Lấy 3 món.
- Hiện cả khi món quét hợp da.
- Tiêu đề khối:
  - "Gợi ý thay thế dịu nhẹ hơn" khi món quét không hợp da hoặc xung đột mạnh, như hiện tại;
  - "Cùng công dụng, hợp da {loại da}" khi hồ sơ có loại da;
  - "Cùng công dụng" khi chưa có loại da.
- Neo4j lỗi thì ẩn khối và thêm cảnh báo `graph_degraded`, như hiện tại.

**Món tương đương khi shop không bán** (người dùng thêm ngày 07/12): khi kết quả là "none" và biết loại sản phẩm, khối gợi ý thay bằng các món có thành phần gần nhất. Cách làm:
- **Tìm ứng viên:** gọi tìm kiếm lai với câu "{loại tiếng Việt} {tên tối đa 5 hoạt chất chính}" (các thành phần có `highlight`), lấy 20 kết quả đầu, dùng cùng giới hạn thời gian như phần so khớp.
- **Lọc:** giữ món cùng loại và còn hàng.
- **Chấm điểm:** nạp INCI của các món còn lại. Điểm chính là tỉ lệ hoạt chất chính của món quét có mặt trong món ứng viên; điểm phụ là Jaccard.
- **Ngưỡng:** nhận khi trùng ít nhất 1 hoạt chất chính và tỉ lệ từ 0,34 trở lên. Nếu món quét không có hoạt chất chính nào thì dùng Jaccard từ 0,3 trở lên.
- **Chọn món:** bỏ các món bị `skin_fit` đánh giá thận trọng hoặc nên tránh, lấy 3 món.
- **Dữ liệu trả về:** mỗi món có `reason_code` mới là "similar_formula", `reason_params` là tối đa 3 tên hoạt chất trùng; `alternatives_kind` là "similar_formula".
- **Tiêu đề khối:** "Shop chưa bán món này, đây là các món có thành phần gần giống nhất". Dòng lý do dưới mỗi món là "Cùng hoạt chất: {danh sách}".
- **Không tìm được món nào** (hoặc tìm kiếm lỗi, quá hạn): quay về khối "Cùng công dụng" như trên.

### 4. Thẻ trong widget (`ai-chat-label-scan.js`, `.css`)

**Phần đầu thẻ:**
- Tên dòng, hãng, loại, "Có bán tại shop".
- Hàng nút chọn dung tích ghi "Bạn quét bản 355ml, shop có:", bản đang chọn được đánh dấu, bản hết hàng làm mờ và không chọn được.
- Chọn dung tích thì đổi giá, link, và đổi mã sản phẩm mà "Mua ngay" và "Thêm vào giỏ" dùng.
- Khi mơ hồ: hiện "Bạn đang cầm sản phẩm nào?" với tối đa 3 dòng. Chọn một dòng thì vẽ lại phần đầu thẻ bằng dữ liệu `candidates`, không gọi lại server.

**Năm nút chữ:** thay hai nút gợi ý câu hỏi cũ. Nút "Dùng … chung với … được không?" vẫn giữ khi có xung đột với giỏ.

| Nút | Hành động |
|---|---|
| Nhận routine với sản phẩm này | gửi "Xếp routine sáng/tối có {tên} (mã SP {id}) cho da của mình" |
| Mua ngay | xem quy tắc riêng bên dưới |
| Hỏi chi tiết sản phẩm | gửi "Cho mình biết chi tiết {tên} (mã SP {id}): công dụng, cách dùng, ai nên dùng" |
| Thêm vào giỏ | dùng trình xử lý `[data-ai-add-cart]` có sẵn với bản đang chọn |
| Gợi ý sản phẩm cùng loại | gửi "Gợi ý thêm {loại} cùng công dụng với {tên}, hợp da của mình" |

**Quy tắc của nút "Mua ngay":**
- Khách đã đăng nhập: gửi "Mình muốn đặt mua 1 {tên đầy đủ của bản đang chọn} (mã SP {id})". Agent chuẩn bị đơn nháp và hiện thẻ đơn như khi khách tự chat.
- Khách vãng lai: không gửi gì. Hiện dòng "Bạn cần đăng nhập để đặt hàng ngay trong chat" kèm link đăng nhập.
- Tài khoản nhân viên: hiện dòng "Tài khoản nhân viên không đặt hàng được".
- Widget phải biết được vai trò này mà không lộ dữ liệu khác.

**Sản phẩm shop không bán:** chỉ hiện "Nhận routine với sản phẩm này", "Hỏi chi tiết sản phẩm" và "Gợi ý sản phẩm cùng loại". Các câu gửi đi không có mã SP.

**Agent:** thêm vào prompt một dòng: khi câu của khách có "(mã SP N)" và ý muốn mua, gọi `prepare_order_draft` với `product_ids=["N"]`, `scope` "mentioned_items". Không tự đổi sang món khác.
- `qty` là dict theo mã sản phẩm (`{"N": 1}`).
- Có thể bỏ `qty`, vì `ChatDraftService::checkoutItems` mặc định là 1 và không cần món nằm sẵn trong giỏ.

**Lịch sử chat:** các trường mới nằm trong `label_scan` đã lưu, nên khi mở lại hội thoại thẻ vẫn có dung tích và các nút.

### 5. Kiểm thử

**pytest** trên catalog giả (fixture), không chạm Atlas:
- khớp đúng dung tích;
- khác dung tích, chọn bản gần nhất (355ml ra 473ml);
- nhãn tiếng Anh;
- tên rỗng nhưng có hãng;
- cùng hãng khác loại, phải không khớp;
- cùng tên khác hãng, phải không khớp;
- thành phần đọc thiếu, không khớp nhầm;
- combo bị loại khi có bản lẻ;
- chỉ có combo, combo được hiện;
- bản hết hàng không được chọn sẵn;
- hai dòng gần giống, ra trạng thái mơ hồ;
- tìm kiếm lai lỗi hoặc quá hạn vẫn khớp được qua nguồn cùng hãng.

**Dữ liệu fixture:** ghi lại một lần từ dữ liệu thật vào `tests/label_service/fixtures`, gồm nhóm CeraVe và vài hãng khác có INCI thật. Không gọi DB khi chạy test.

**Phép đo độ chính xác (script, chạy tay trong container, chỉ đọc):**
- Với mỗi sản phẩm bán lẻ có INCI, giả lập một lượt quét gồm hãng, loại và INCI, không có tên.
- Đo tỉ lệ khớp đúng dòng và tỉ lệ khớp nhầm.
- Dùng kết quả để chốt các ngưỡng.
- Cách tính *(quyết định của người viết)*:
  - **Khớp nhầm** là ra sản phẩm khác hãng, khác loại, hoặc khác công thức (Jaccard dưới 0,9).
  - Hai mục cùng hãng, cùng loại, cùng công thức nhưng tên tiếng Việt khác nhau thì không tính là nhầm. Thẻ sẽ hiện chúng ở khối "Bạn đang cầm sản phẩm nào?" để khách chọn theo tên.
  - Trường hợp này được đếm riêng là "đúng nhưng mơ hồ".
- Mục tiêu: khớp nhầm dưới 1%, khớp đúng dòng từ 95% trở lên trên các sản phẩm có INCI đầy đủ.

**Các test khác:**
- PHP: test thuần cho validate và present với các trường mới, chọn lại bản khi bản đang chọn bị ẩn.
- JS (`label-scan.test.js`):
  - hàng dung tích;
  - đổi dung tích làm đổi mã ở các nút;
  - năm nút và không có biểu tượng;
  - bộ nút khi sản phẩm không có trong shop;
  - khối "Bạn đang cầm sản phẩm nào?";
  - nút "Mua ngay" khi là khách vãng lai, nhân viên và khách đã đăng nhập (kiểm câu được gửi).
- E2E với phản hồi quét giả:
  - thẻ, dung tích, các nút;
  - "Thêm vào giỏ" với bản đã chọn;
  - khách vãng lai bấm "Mua ngay" thấy lời mời đăng nhập.
- E2E thật một lần: đăng nhập tài khoản test, bấm "Mua ngay", thấy thẻ đơn nháp. Không bấm xác nhận để khỏi tạo đơn thật.

## Để lại cho người làm

- Câu chữ cụ thể.
- Regex dung tích và tên gốc.
- Giới hạn thời gian cho tìm kiếm lai (gợi ý 1,5 giây) và việc làm ấm khi khởi động.
- Kiểu dáng CSS theo thẻ hiện có.
- Cách widget biết vai trò khách: có thể dùng dữ liệu đã có trên thẻ widget.
- Giá trị ngưỡng cuối cùng, theo phép đo.
