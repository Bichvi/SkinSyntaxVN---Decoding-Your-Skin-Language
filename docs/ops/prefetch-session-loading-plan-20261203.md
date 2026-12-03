# Sửa prefetch và loading theo phiên — 03/12/2026

Baseline dev 5b57b4e; giữ các thay đổi có sẵn. Không deploy/Atlas mutation.

Chẩn đoán: prefetch bị tắt cho tài khoản; snapshot chỉ cho guest trống giỏ/hồ sơ; đăng ký worker chờ window.load; live card chỉ nhận hover tên; deadline navigation 20 giây có thể đánh lỗi khi server còn làm việc.

Quyết định COMBINE: tái sử dụng worker snapshot, single flight và Redis hiện có. Cho phép snapshot trong RAM theo tab/phiên đối với storefront đã đăng nhập, chỉ nhận phản hồi có scope opaque khớp server. Trước khi phát lại snapshot riêng phải kiểm tra context qua endpoint sau AccountAccess guard. POST/login/logout xóa cache; dashboard/admin, cart, order, checkout không được snapshot. Không ghi HTML riêng vào Cache Storage/localStorage/Redis.

Triển khai: (1) test đỏ hover home khi đăng nhập; (2) scope/session lock/worker registration/card intent; (3) cùng một deadline document hợp lý, không biến loader thành bước bắt buộc; (4) browser thật qua proxy PHP local, 390/820/1440, privacy/auth/error và hồi quy cache.

GitNexus index chậm 5 commit: chitiet LOW, 3 caller trực tiếp (lower bound); preparePublicCache/releasePrefetchSession/product-prefetch handle/begin UNKNOWN. Đã kiểm tra thủ công: 3 PHP entrypoints, header/footer, 3 SW entrypoints, worker handle/storeNavigation, navigation events và các bộ regression. Không coi UNKNOWN là unused.

Tiêu chí: hover dưới 2,2 giây không request; đủ thời gian có prefetch thật; click dùng payload/request đang chạy; private hit có context guard, không khác phiên; không loader khi cache sẵn; chậm mới hiện >250 ms; nội dung sẵn không chờ animation; không request retry tự động trùng; dashboard/cart/checkout vẫn network.

Đã triển khai và kiểm chứng: [báo cáo](prefetch-session-loading-20261203.md). Private customer/admin 36 PASS ở 3 viewport; guest restoration 33 PASS; real localhost hover/cached navigation không hiện loader. First worker/client generation/first private snapshot/late navigation có unit checks. Chưa deploy. Cold homepage vẫn chậm và được ghi riêng, không tuyên bố đã giải quyết thời gian server đầu tiên.
