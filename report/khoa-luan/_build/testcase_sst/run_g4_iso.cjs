// Cac ca can trang thai rong / loi doc CSDL: chay tren ngan xep rieng g4x (http://localhost:8194, CSDL skinsyntax_g4x), khong dung chung voi nhom khac.
const { L, rec, clean } = require('./g4h.cjs');
const { chromium } = require('C:/Users/GIGABYTE/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const B = 'http://localhost:8194';
const mg = (js) => { const out = execFileSync('docker', ['exec', '-i', 'sst-mongo', 'mongosh', '--quiet', 'skinsyntax_g4x', '--file', '/dev/stdin'], { input: `print("@@"+EJSON.stringify((function(){return (${js})})()))`, encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }); return JSON.parse(out.slice(out.lastIndexOf('@@') + 2).trim()); };
(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, locale: 'vi-VN' }); const p = await ctx.newPage(); p.setDefaultTimeout(20000);
  const go = async (r, q = '') => { for (let i = 0; i < 3; i++) { try { return await p.goto(`${B}/index.php?r=${r}${q}`, { waitUntil: 'domcontentloaded', timeout: 60000 }); } catch (e) { await p.waitForTimeout(1500); } } };
  await go('dangnhap');
  const lg = await p.evaluate(async () => { const f = [...document.querySelectorAll('form')].find((x) => /xulydangnhap/.test(x.getAttribute('action') || x.outerHTML)); const fd = new FormData(f); const em = [...f.querySelectorAll('input')].find((i) => /email|login|tai|user/i.test(i.name)); fd.set(em.name, 'nv.g4@example.com'); fd.set(f.querySelector('input[type=password]').name, 'Abcd@1234'); const r = await fetch('/index.php?r=xulydangnhap', { method: 'POST', body: fd, credentials: 'same-origin' }); return r.url; });
  console.log('login', lg);
  const cleanState = () => { for (const c of ['hoa_don', 'thong_bao', 'thong_bao_src', 'lich_su_chat', 'danh_gia_san_pham', 'hoi_dap_san_pham', 'danh_gia', 'chi_tiet_hoa_don']) { try { mg(`db.getCollection('${c}').drop()`); } catch (e) {} } };
  cleanState();
  // ===== 26-05
  await go('staff_dashboard'); await p.waitForTimeout(1500);
  const body = clean(await p.innerText('body')); await L.shot(p, 'g4_iso_26_05');
  const nums = body.match(/ĐƠN CHỜ XỬ LÝ (\d+).*?CHAT CHỜ PHẢN HỎI (\d+).*?ĐÁNH GIÁ CẦN CHĂM SÓC (\d+).*?HỎI ĐÁP SẢN PHẨM (\d+)/i);
  const emptyMsgs = ['Hiện chưa có tin nhắn chat mới.', 'Tất cả thắc mắc sản phẩm đã được giải đáp.', 'Không có công việc đang chờ.'].map(m => [m, body.includes(m)]);
  const items = await p.locator('.staff-task-item').count();
  rec('TC-UC26-05', nums && nums.slice(1).every(x => x === '0') && items === 0 ? 'Đạt' : 'Không đạt', `Chạy trên ngăn xếp riêng g4x (CSDL trống đơn, chat, đánh giá, hỏi đáp, cổng 8194): các thẻ số lượng đơn/chat/đánh giá/hỏi đáp = ${nums ? nums.slice(1).join('/') : 'n/a'}; số mục công việc trong danh sách=${items}; thông báo trống: ${JSON.stringify(emptyMsgs)}; chú thích khối đơn: ${/Đơn Cần Xác Nhận[\s\S]{0,200}/.test(body) ? clean((body.match(/Đơn Cần Xác Nhận.{0,120}/) || [''])[0]) : ''}`, 'evidence/g4_iso_26_05.png');
  // ===== 27-02
  await p.click('#adminNotificationButton'); await p.waitForTimeout(500);
  const menu = clean(await p.locator('.admin-notification-menu').innerText()); await L.shot(p, 'g4_iso_27_02');
  const need = ['Chưa có đơn hàng mới cần xử lý.', 'Chưa có đánh giá mới cần phản hồi.', 'Chưa có câu hỏi sản phẩm mới.', 'Chưa có cuộc chat mới cần phản hồi.'];
  rec('TC-UC27-02', need.every(n => menu.includes(n)) ? 'Đạt' : 'Không đạt', `Ngăn xếp riêng g4x không có đơn/đánh giá/hỏi đáp/chat: khung "Thông báo hệ thống" hiển thị: ${menu}`, 'evidence/g4_iso_27_02.png');
  // ===== 32.2-02
  await go('staff_chats'); await p.waitForTimeout(1500); const chat = clean(await p.innerText('body')); await L.shot(p, 'g4_iso_32_2_02');
  rec('TC-UC32.2-02', chat.includes('Chưa có cuộc hội thoại nào.') && chat.includes('Chưa chọn cuộc hội thoại') ? 'Đạt' : 'Không đạt', `Ngăn xếp riêng g4x chưa có tin nhắn khách: trang Chat hỗ trợ hiển thị "Chưa có cuộc hội thoại nào."=${chat.includes('Chưa có cuộc hội thoại nào.')} và "Chưa chọn cuộc hội thoại"=${chat.includes('Chưa chọn cuộc hội thoại')}`, 'evidence/g4_iso_32_2_02.png');
  // ===== 26-06: nguon danh gia ngung hoat dong (view loi)
  mg(`db.createView('danh_gia_san_pham','san_pham',[{$addFields:{boom:{$divide:[1,0]}}}])`);
  let r6, t6, st6;
  try { const resp = await go('staff_dashboard'); st6 = resp.status(); await p.waitForTimeout(1500); t6 = clean(await p.innerText('body')); } finally { mg(`db.danh_gia_san_pham.drop()`); }
  await L.shot(p, 'g4_iso_26_06');
  const lines6 = ['Đánh Giá Cần Trả Lời', 'ĐƠN CHỜ XỬ LÝ'].map(k => [k, t6.includes(k)]);
  rec('TC-UC26-06', st6 === 200 && /ĐƠN CHỜ XỬ LÝ/.test(t6) && /Đánh Giá Cần Trả Lời/.test(t6) ? 'Đạt' : 'Không đạt', `${st6 === 200 ? '' : '[CODE] '}Giả lập nguồn đánh giá hỏng cục bộ trên CSDL riêng g4x (danh_gia_san_pham là view lỗi chia cho 0, đã gỡ): trang staff_dashboard trả HTTP ${st6}; có dựng phần còn lại=${JSON.stringify(lines6)}; nội dung đầu trang: "${t6.slice(0, 220)}"`, 'evidence/g4_iso_26_06.png');
  // ===== 28.1-04: nguon don hang hong
  mg(`db.getCollection('hoa_don').drop()`); mg(`db.createView('hoa_don','san_pham',[{$addFields:{boom:{$divide:[1,0]}}}])`);
  let s8, t8, al8 = [];
  try { const resp = await go('staff_orders', '&detail=1'); s8 = resp.status(); await p.waitForTimeout(1200); t8 = clean(await p.innerText('body')); al8 = await p.$$eval('.alert', a => a.map(x => x.innerText.trim())); } finally { mg(`db.hoa_don.drop()`); }
  await L.shot(p, 'g4_iso_28_1_04');
  rec('TC-UC28.1-04', s8 === 200 && !/Chi tiết đơn hàng/.test(t8) && /Xử lý đơn hàng/.test(t8) ? 'Đạt' : 'Không đạt', `${s8 === 200 ? '' : '[CODE] '}Nguồn dữ liệu đơn hàng hỏng cục bộ (CSDL riêng g4x, hoa_don là view lỗi, đã gỡ), mở staff_orders&detail=1: HTTP ${s8}; có tiêu đề trang "Xử lý đơn hàng"=${/Xử lý đơn hàng/.test(t8)}; có khối "Chi tiết đơn hàng"=${/Chi tiết đơn hàng/.test(t8)}; cảnh báo=${JSON.stringify(al8)}; đầu trang: "${(t8 || '').slice(0, 200)}"`, 'evidence/g4_iso_28_1_04.png');
  // ===== 27-04: nhom hoi dap khong nhan duoc du lieu (thong bao loai hoi dap bi loi, nhom khac van doc duoc)
  const now = 'new Date()';
  mg(`(function(){db.createCollection('thong_bao_src');db.thong_bao_src.insertMany([{ma_thong_bao:1,loai:'new_cod',tieu_de:'Đơn hàng mới COD',noi_dung:'Đơn hàng mới COD #1',ma_hoa_don:1,tong_tien:100000,da_doc:false,created_at:${now}},{ma_thong_bao:2,loai:'hoi_dap_moi',tieu_de:'Hỏi đáp mới',noi_dung:'G4 hoi',da_doc:false,created_at:${now}}]);db.createView('thong_bao','thong_bao_src',[{$addFields:{boom:{$cond:[{$in:['$loai',['hoi_dap_moi','question']]},{$divide:[1,{$subtract:[{$strLenCP:'$loai'},{$strLenCP:'$loai'}]}]},0]}}}]);return 1})()`);
  let s4, t4;
  try { const resp = await go('staff_orders'); s4 = resp.status(); await p.waitForTimeout(1000); if (s4 === 200 && (await p.locator('#adminNotificationButton').count())) { await p.click('#adminNotificationButton'); await p.waitForTimeout(500); t4 = clean(await p.locator('.admin-notification-menu').innerText()); } else t4 = clean(await p.innerText('body')); } finally { mg(`db.thong_bao.drop()`); mg(`db.thong_bao_src.drop()`); }
  await L.shot(p, 'g4_iso_27_04');
  rec('TC-UC27-04', s4 === 200 && /Chưa có câu hỏi sản phẩm mới\./.test(t4) && !/Fatal|Exception/i.test(t4) ? 'Đạt' : 'Không đạt', `${s4 === 200 ? '' : '[CODE] '}Giả lập đọc lỗi dữ liệu thông báo nhóm hỏi đáp trên CSDL riêng g4x (view lỗi cho riêng bản ghi loại hỏi đáp, đã gỡ): HTTP ${s4}; khung thông báo: "${(t4 || '').slice(0, 400)}"`, 'evidence/g4_iso_27_04.png');
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
