# SYNA Running Animation Frames

Bộ gồm 6 PNG RGBA riêng biệt, mỗi ảnh 1254 x 1254 px, nền trong suốt.

## Thứ tự frame
1. `frames/frame-01.png`
2. `frames/frame-02.png`
3. `frames/frame-03.png`
4. `frames/frame-04.png`
5. `frames/frame-05.png`
6. `frames/frame-06.png`

## Gợi ý tích hợp
- Dùng 6 ảnh theo đúng thứ tự để tạo animation chạy tại chỗ.
- Bắt đầu thử ở 8–10 FPS (mỗi frame khoảng 100–125 ms), sau đó điều chỉnh theo cảm nhận thực tế.
- Giữ nguyên tỷ lệ ảnh (`object-fit: contain`), không crop đầu, tai nghe, mầm cỏ, chân hoặc đuôi.
- Có thể preload 6 ảnh để tránh khựng khi animation bắt đầu.
- Tôn trọng `prefers-reduced-motion`: chuyển sang ảnh tĩnh hoặc animation rất nhẹ.
- Dùng vòng tròn spinner CSS riêng phía sau SYNA; không xoay cả nhân vật.

## Lưu ý chất lượng
Đây là 6 pose được tạo riêng bằng AI, không phải sprite sheet được render từ một rig 3D liên tục. Hình dáng và vị trí có thể chênh nhẹ giữa các frame; hãy kiểm tra animation thực tế, điều chỉnh tốc độ và thứ tự nếu cần. Không kéo giãn hoặc morph ảnh để ép khớp. Nếu chuyển động chưa đủ mượt, dùng frame 01 làm hình chính kết hợp CSS bob/swing nhẹ, thay vì phát nhanh gây giật.
