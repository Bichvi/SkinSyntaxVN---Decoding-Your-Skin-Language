# Nhận xu khi tương tác trong livestream mascot Syna — Thiết kế

## Mục đích

Tăng tương tác của khách trong phiên live Syna. Xu thưởng cho việc khách chủ động làm (hỏi, trả lời câu đố, bấm, chia sẻ), không thưởng cho việc treo tab. Dùng lại ví xu và sổ `RewardLedger` có sẵn, không làm ví mới.

## Không làm

- Không đổi luật điểm danh, xem video quảng bá, trần 300 xu/ngày của chúng.
- Không đụng live người thật, không sửa `ai-idol-service`.
- Không cho xu khi chưa đăng nhập (vẫn được chơi câu đố).

## Cách đã chọn

Làm cả hai: (1) nhiệm vụ trong phiên, (2) câu đố popup. Cách "mưa xu" bị loại vì tương tác nông, dễ bấm bằng bot.

## Luật xu

- Trần riêng cho livestream: **100 xu/ngày/khách** (ngày theo `Asia/Ho_Chi_Minh`), tách khỏi trần 300 xu chung. Vượt trần thì cắt bớt như `RewardRules::trimToCap`.
- Chỉ tài khoản `khach_hang` đăng nhập.

| Hành động | Xu | Giới hạn |
|---|---|---|
| Hỏi Syna 1 câu (≥ 5 ký tự sau khi bỏ khoảng trắng) | 1 | 5 câu mỗi phiên |
| Xem 10 phút (tab đang hiện và video đang phát) | 5 | mỗi mốc 10 phút một lần, theo phiên |
| Bấm xem thẻ sản phẩm đang ghim | 2 | 1 lần mỗi phiên |
| Thả tim hoặc bình luận | 1 | 1 lần mỗi phiên |
| Chia sẻ phiên live | 4 | 1 lần mỗi phiên |
| Trả lời đúng câu đố | 1 | mỗi câu một lần |

Mỗi lần cộng có khóa chống trùng trong `RewardLedger` (dạng `live:<campaign>:<customer>:<hành động>:<chỉ số>`). Thời gian xem tính phía server từ nhịp gửi định kỳ, dùng `RewardRules::clampCredit` để chống gửi dồn.

## Câu đố

- **Nguồn:** AI sinh 2–3 câu mỗi sản phẩm của chiến dịch từ tên, mô tả, thành phần trong MongoDB; mỗi câu 3–4 đáp án, đúng 1. Lưu trạng thái `draft`. Admin xem, sửa, xóa, duyệt (`approved`). Chỉ câu `approved` được hiện.
- **Khi hiện:** sau khi đoạn giới thiệu sản phẩm (`program`, `kind=product`) kết thúc, hiện một câu đã duyệt của sản phẩm đó. Chiến dịch không có `program`: mỗi 5 phút một câu ngẫu nhiên.
- **Giao diện:** popup nhỏ góc phải dưới màn hình, câu hỏi + nút đáp án. Đúng: "Chính xác! +1 xu". Sai: "Oops, chưa đúng rồi" và tô đáp án đúng. Chưa đăng nhập đúng: "Đăng nhập để nhận xu". Tự đóng sau 60 giây. Mỗi câu một lần chọn (server ghi nhận lần đầu).
- **Chấm:** server chấm; đáp án đúng không gửi xuống trình duyệt trước khi khách chọn.

## Giao diện khác

- Khung "Nhiệm vụ hôm nay" cạnh video: danh sách nhiệm vụ, dấu tick khi xong, "Đã nhận x/100 xu hôm nay".
- Thông báo nhỏ "+n xu" khi cộng.

## Để người làm quyết

- Gọi AI sinh câu hỏi qua đường LLM có sẵn trong `ai-service-flask` (thêm endpoint) hay PHP gọi trực tiếp: chọn cách khớp ranh giới dịch vụ trong `AGENTS.md` (PHP không gắn vào nội bộ AI).
- Tên collection, cách tổ chức màn hình admin, chi tiết CSS.
