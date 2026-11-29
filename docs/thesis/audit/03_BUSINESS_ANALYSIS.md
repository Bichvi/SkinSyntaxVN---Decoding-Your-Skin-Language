# Business analysis

| Actor | Verified capabilities | Preconditions / controls | Main evidence |
|---|---|---|---|
| Guest | browse, search/filter/sort, product detail, public discovery, view live, register/login | Mutating identity-bound actions require login | `backend/public/index.php`, `frontend/views/` |
| Customer | profile/skin survey, personalized recommendation, favorites, cart, voucher, checkout/payment, orders, reviews/Q&A, chat/agent, rewards/live interactions | Session ownership, CSRF/OTP/internal scopes depending on flow | `TaiKhoanController`, `HomeController`, `ChatAgentController`, `HoaDon.php` |
| Staff | dashboard/order processing, moderated catalog/review/chat work per route | Role checks; exact action matrix still needs runtime verification | `QuanTriController.php`, staff routes/views |
| Admin | users/staff, catalog/category/brand, orders, inventory, voucher/flash sale, reports, AI Idol/Live Studio/search ops | Admin checks and service availability | admin controllers/views, `AdminAiIdolController.php` |

Primary journey: discover -> understand fit -> cart -> checkout -> payment -> fulfilment -> review/support. AI augments discovery/explanation and may prepare a draft; PHP/customer confirmation owns the final commerce mutation. Live commerce adds video, chat, pinned offers, cart and reward interactions; it must not be conflated with scheduled prerecorded AI Idol output.
