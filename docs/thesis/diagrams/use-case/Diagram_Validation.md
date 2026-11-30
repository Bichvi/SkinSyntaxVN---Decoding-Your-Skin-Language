# Báo cáo kiểm tra sơ đồ Use Case

## Kết luận

| Hạng mục | Kết quả | Bằng chứng |
| --- | --- | --- |
| Tệp nguồn `.drawio` | PASS | 6/6 tệp parse XML thành công; draw.io Desktop 32.7.4 đọc và xuất được. |
| Xuất SVG | PASS | 6/6 lần xuất bằng draw.io Desktop exit code `0`. |
| Xuất PNG | PASS | 6/6 sơ đồ xuất PNG scale 2, dùng cho kiểm tra trực quan và chèn Word dự phòng. |
| Xuất PDF | PASS | Overview xuất PDF thành công. |
| Font tiếng Việt | PASS | Kiểm tra trực quan PNG: dấu tiếng Việt hiển thị đúng với Arial. |
| System boundary | PASS | Mọi sơ đồ đều có ranh giới `HỆ THỐNG SKINSYNTAXVN`; actor nằm ngoài. |
| Actor | PASS | Bốn actor người dùng khớp `current_role()` và guard controller. |
| Association | PASS | Đường liền, không mũi tên giữa actor và use case. |
| `<<include>>` | PASS | Chỉ dùng cho hành vi bắt buộc: xác nhận thông tin nhận hàng khi đặt hàng. |
| `<<extend>>` | PASS | Dùng cho nhánh tùy chọn/điều kiện: OAuth, reset mật khẩu, streaming, cá nhân hóa/giải thích, voucher/điểm, thanh toán online, hủy/đánh giá đơn, cập nhật trạng thái và bản ghi live. |
| Generalization | PASS | Customer kế thừa Guest; Administrator kế thừa Staff, dựa trên route/guard thực tế. |
| Đối chiếu mã nguồn | PASS (phân tích tĩnh) | `UseCase_Traceability.md` gắn route/handler cho từng nhóm use case tại commit đã ghi. |
| E2E nghiệp vụ | NOT RUN | Nhiệm vụ không cho phép thay đổi dữ liệu; một số luồng cần MongoDB, dịch vụ AI, OAuth hoặc cổng thanh toán thực. |
| GitNexus | BLOCKED | Project runner tồn tại nhưng `node .gitnexus/run.cjs status` không trả kết quả trong thời gian kiểm tra; không dùng chỉ mục làm bằng chứng. |

## Môi trường công cụ

| Công cụ | Trạng thái |
| --- | --- |
| Codex CLI | `0.171.0-alpha.13` |
| Node.js | `v22.18.0` |
| npm | `10.9.3` |
| WinGet | Không có trong PATH |
| draw.io registry cũ | Có entry JGraph 21.7.5 nhưng executable/thư mục đã mất; được coi là cài đặt hỏng/cũ, không sử dụng. |
| draw.io Desktop sử dụng | Bản portable chính thức `32.7.4` tại `D:\Apps\draw.io-32.7.4\draw.io.exe` |
| SHA-256 gói zip | `0d29e3481bfcf933ed6d297e561b32b427bf6c91aaf3ab3fdfc2929e50f0a318` (khớp release chính thức) |
| Codex draw.io plugin | PASS: `drawio@drawio` 1.3.1 đã cài và bật từ marketplace local `D:\Apps\drawio-mcp`; cache nhỏ tại hồ sơ Codex trên C. |

## Dung lượng và quyết định cài đặt

- Trước cài: C còn khoảng **0,35 GB**, D còn khoảng **49,04 GB**.
- Không cài NSIS/MSI vào C và không dọn/xóa dữ liệu.
- Dùng bản Windows No Installer (zip, 173 MB) chính thức trên D. Windows Electron sandbox được cấp quyền **Read & Execute** cho `ALL APPLICATION PACKAGES`; không cấp quyền ghi.
- Repository marketplace được sparse clone vào `D:\Apps\drawio-mcp` tại commit `b7941af5541ba45edb72d6db164302294bf6cb40` (khoảng 0,13 MB), sau đó đăng ký bằng đường dẫn local được Codex hỗ trợ.
- Plugin 1.3.1 được Codex cài và bật; phần ghi thêm trên C đo được khoảng 0,1 MB. Cần khởi động lại Codex Desktop hoặc mở chat mới để phiên nạp skill `/drawio:drawio`.

## Tệp đã kiểm tra

1. `SkinSyntaxVN_UseCase_Overview.drawio` / `.svg` / `.png` / `.pdf`
2. `SkinSyntaxVN_UseCase_Guest_Customer.drawio` / `.svg` / `.png`
3. `SkinSyntaxVN_UseCase_Shopping_Order.drawio` / `.svg` / `.png`
4. `SkinSyntaxVN_UseCase_AI_Consultation_Recommendation.drawio` / `.svg` / `.png`
5. `SkinSyntaxVN_UseCase_Staff.drawio` / `.svg` / `.png`
6. `SkinSyntaxVN_UseCase_Administrator.drawio` / `.svg` / `.png`

## Kiểm tra cấu trúc tự động

Quy trình tái lập:

```powershell
node docs/thesis/diagrams/use-case/generate_use_case_diagrams.js

# Parse XML
Get-ChildItem docs/thesis/diagrams/use-case/*.drawio | ForEach-Object {
  [xml](Get-Content -LiteralPath $_.FullName -Raw) | Out-Null
}

# Xuất bằng draw.io portable
D:\Apps\draw.io-32.7.4\draw.io.exe --export --format svg --crop --border 20 `
  --output output.svg input.drawio
```

## Kiểm tra nội dung và giới hạn

- Sơ đồ tổng quan cố ý dùng nhóm use case cấp cao để giữ khả năng đọc trên A4 ngang; chi tiết được tách thành năm sơ đồ.
- Không có use case quản lý thương hiệu độc lập vì không thấy route/controller tương ứng.
- Các actor hệ thống ngoài chỉ xuất hiện trong sơ đồ chi tiết nơi có interface đã xác minh.
- Association ở một số sơ đồ dày do bốn vai trò và nhiều phân hệ; nguồn `.drawio` vẫn chỉnh sửa được để tinh chỉnh theo template Word cuối cùng.
- Không đọc hoặc đưa bí mật từ `.env` vào tài liệu.

## Trạng thái Git và an toàn

- Trạng thái ban đầu đã có thay đổi của người dùng tại `backend/app/content/simple_recommender_cache.json` và nhiều tệp untracked, gồm `docs/thesis/`.
- Công việc chỉ tạo tệp mới dưới `docs/thesis/diagrams/use-case/`; không sửa mã website, database, Docker, thay đổi đã có, commit hoặc push.
- Cần đối chiếu lại `git status` ở bước bàn giao cuối để xác nhận phạm vi.
