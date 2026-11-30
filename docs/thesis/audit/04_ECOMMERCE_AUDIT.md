# E-commerce audit

Source exists for authentication/OTP/rate limits, customer and skin profiles, catalog/category/brand, faceted search, favorites, cart, checkout, COD/bank transfer/VNPay support, orders/status/cancellation, inventory batches, vouchers/flash sale, reviews/Q&A/notifications, staff/admin dashboards, live offers and rewards. Principal evidence: `backend/app/controllers/`, `backend/app/models/`, `backend/app/services/`, `frontend/views/`.

Static review does not prove end-to-end correctness. Highest remaining thesis-demo risks are checkout atomicity/idempotency, role/ownership parity across multiple entrypoints, payment callback behavior, voucher/stock consistency, and route parity. Do not call a controller present “tested” unless its saved artifact or a fresh run proves it.

`HoaDon.php` contains order/stock logic; `CheckoutCore.php`, `VnpayService.php`, `CustomerVoucher.php`, and `ChatOrderConfirmService.php` are compatibility-sensitive. No production mutation was executed in this audit.
