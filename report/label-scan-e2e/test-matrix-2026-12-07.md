# Test matrix label-scan va Syna chat (2026-12-07)

Moi truong: container skinsyntax-ai (healthy, formula index san sang sau ~10 s vi cache), site http://127.0.0.1:8080. Khong sua code, khong ghi MongoDB, khong dang nhap.
Luu y: process `docker exec` rieng khong co Chroma (log "catalog vectorstore unavailable", "label shop search failed: TimeoutError" o lan goi dau, "label alternatives failed: RuntimeError" o case 14b); ket qua Part A co the khac so voi server dang chay o nhung muc dung vector search.

## Part A - service-level (analyze voi INCI that, khong anh)

| # | Case | match_status | selected | variants | alternatives (kind, so luong) | warnings | ms | Ket qua |
|---|---|---|---|---|---|---|---|---|
| 1 | CeraVe Foaming EN + brand + 355ml (INCI SP1) | matched | 1 | 1,11,228,577 (ten 473ml) | same_use, 3 (Eucerin gel 1000/266, Cosrx 4365) | cart_empty, profile_missing | 2595 | PASS (1 la size gan 355 nhat, 473 vs 236 cach gan nhu nhau) |
| 2 | CeraVe Hydrating EN (INCI SP90) | matched | 90 | 90,36,584 | same_use, 3 (cung bo Eucerin/Cosrx) | nt | 538 | PASS |
| 3 | INCI CeraVe, ten rong, brand CeraVe | ambiguous | none | - | 0; 3 candidates (Da thuong den kho, Lam sach & Tay te bao, Sach sau) | nt | 190 | PASS |
| 4 | Cocoon Sen Hau Giang toner (203), ten+brand rong, type toner | matched | 788 | 788,203,1481 | same_use, 3 (Klairs, Simple) | nt | 224 | PASS (selected 788 la 140ml, khong phai 203) |
| 5 | nhu 4, type cleanser | none | none | - | same_use, 3 (gel rua mat Eucerin/Cosrx) | nt | 102 | PASS theo ky vong "none"; luu y goi y la sua rua mat cho mot toner |
| 6 | nhu 4, type other | matched | 788 | 788,203,1481 | same_use, 3 | nt | 90 | PASS (other khong chan khop) |
| 7a | LRP 45 ten+brand | matched | 45 | 45,1616 | 0 | nt | 178 | PASS |
| 7b | LRP 45 chi brand | matched | 45 | 45,1616 | 0 | nt | 155 | PASS |
| 7c | LRP 45 chi ten VN | matched | 45 | 45,1616 | 0 | nt | 134 | PASS |
| 7d | Anessa 16 ten EN+brand, sunscreen | matched | 16 | 16,343 | same_use, 3 (Sunplay, Skin1004) | nt | 169 | PASS |
| 7e | Anessa 16 chi brand | matched | 16 | 16,343 | same_use, 3 | nt | 142 | PASS |
| 7f | Bioderma 5, "Sensibio H2O" + brand | ambiguous | none | - | 0; 2 candidates (da dau / da nhay cam) | nt | 138 | FAIL nhe: ten Sensibio = da nhay cam nhung van hoi lai; co the do 2 SKU tay trang Bioderma INCI gan giong |
| 7g | Bioderma 5 chi ten EN | ambiguous | none | - | 0; 2 candidates | nt | 132 | nhu 7f |
| 7h | Cocoon bi dao 54 ten+brand | ambiguous | none | - | 0; 2 candidates (54 va ban "Cocoon Bi Dao" trung lap) | nt | 433 | PASS chap nhan (catalog co 2 dong gan trung) |
| 7i | Cocoon bi dao 54 chi brand | ambiguous | none | - | 0; 2 candidates | nt | 446 | PASS chap nhan |
| 7j | Some By Mi toner 447 ten+brand | matched | 447 | 447,4310 | same_use, 3 | nt | 165 | PASS |
| 7k | Some By Mi 447 chi brand | matched | 447 | 447,4310 | same_use, 3 | nt | 178 | PASS |
| 7l | Skin1004 serum 50 chi ten | matched | 50 | 50,350,3103 | same_use, 3 (Megaduo goi y la gel tri mun, lech cong dung) | low_recognition | 119 | PASS (goi y alternatives it lien quan) |
| 8a | Chi ban combo (LRP gel combo 3, id 18) | ambiguous | none | - | 0; 2 candidates (gel LRP 400ml, tui refill) | nt | 198 | FAIL: ky vong hien combo, nhung khong co variant is_combo=true nao xuat hien |
| 8b | Combo mask nghe (72), brand Cocoon | matched | 202 | 202,709 | 0 | nt | 311 | PASS (khop SP le; khong hien combo) |
| 9 | Variant het hang | N/A | - | - | - | - | - | SKIP: catalog khong co SP in_stock=False; moi variant tra ve in_stock=true. Logic chip het hang duoc phu boi mock Part B (PASS) |
| 10 | Inolab INCI, type serum | none | none | - | similar_formula, 1 (1764 Gel Azderma giam mun 15g) | nt | 90 | PASS (1 goi y, lien quan vua: gel mun/azelaic) |
| 11 | Maybelline remover, type other | none | none | - | same_use, 0 | nt | 7 | PASS |
| 12 | Van ban rac ngan "abc xyz ??" | status ok, match none | - | - | 0 | low_recognition | 6 | FAIL nhe: ky vong unreadable, tra "ok" |
| 12b | Van ban rac dai (lorem ipsum) | unreadable | - | - | 0 | none | 0 | PASS |
| 13 | Nuoc uong Aquafina (ten+text) | status ok, match none | - | - | 0 | low_recognition | 104 | FAIL: ky vong out_of_scope; code chi tra out_of_scope tren duong anh (service.py:368,379), duong text khong |
| 14 | Cocoon 203 override oily+sensitive | matched | 788 | 788,203,1481 | gentler_fits_skin, 2 (Simple 1157, 240) | cart_empty | 102 | PASS |
| 14b | CeraVe INCI + dry/non-sensitive | ambiguous | none | - | 0 | nt | 160 | PASS (ambiguous nhu case 3) |

Tong Part A: 29 case chay, 24 PASS, 4 FAIL (7f/7g tinh la 1 nguyen nhan: tinh 2; 8a; 12; 13), 1 SKIP (9).
Dem chinh xac: PASS 23, FAIL 5 (7f, 7g, 8a, 12, 13), SKIP 1 (9).

## Part B - e2e/label-scan.e2e.cjs (Playwright, guest, Groq that cach 65 s)

Ket qua: 33 PASS, 1 FAIL (exit 1, "FAIL: 1/34").
- FAIL: "Live photo 7: low_recognition warning strip" (anh that photo 7; kha nang vision/Groq tra ket qua khac, khong hien the canh bao).
- Lan chay dau voi out_dir mac dinh loi `UNKNOWN open ...live-03-not-label.png` (file anh cu khoa/ghi khong duoc tren Windows); chay lai voi out_dir tam thi cho ket qua tren.
- Moi block mock (shop match, ambiguous, not sold, guest Mua ngay, XSS, 375px) deu PASS.

## Part C - chat agent (guest, widget -> ai_chat_agent_stream)

| # | Cau hoi | Cards (id) | Text trong tra loi | Khop? | Ghi chu |
|---|---|---|---|---|---|
| 1 | "ben ban co sen hau giang cocoon khong" | 1125 Nuoc Tay Trang Cocoon Sen Hau Giang 500ml | cung SP 1125, 206.000d | Khop | Chi tra 1 SP; bo sot toner 203/788/1481, SRM 340 |
| 2 | Routine sang/toi co Nuoc Can Bang Cocoon Sen Hau Giang (ma 203) | 13 Kem chong nang Skin1004 (1 card) | Text noi toner 203, SRM Cetaphil 4429, chong nang 13 | Lech | Card chi co 13; khong co card 203 va 4429. Lan dau gap loi "Minh gap su co" (LLM 429/413 va Gemini invalid request), thu lai thi OK |
| 3 | Chi tiet ... (ma 203) | khong ui event moi; card 13 cu con dinh tu luot truoc | Text ve toner Cocoon 310ml, gia 179.000d | Lech | Khong hien card 203, card cu 13 hien lai; gia 179.000d can doi chieu catalog |
| 4 | Dat mua 1 SRM CeraVe (ma 1) | khong card | "Ban can dang nhap ..." + ui login_required, link dang nhap 1 | Dung | 0 draft card, khong tao don |

Part C: 2 PASS (1, 4), 2 FAIL (2, 3: card khong khop ten/ma trong text).
