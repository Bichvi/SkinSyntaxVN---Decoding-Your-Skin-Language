// UC41.1, 41.2, 41.3 - tao / sua / xoa phien livestream
const G = require('./g6lib.cjs');
const { mongo, record, go, txt, shot } = G;
const VON = `db.runCommand({collMod:'phien_live',validator:{tieu_de:{$not:/^G6FAIL/}},validationLevel:'strict'}).ok`;
const VOFF = `db.runCommand({collMod:'phien_live',validator:{},validationLevel:'strict'}).ok`;
const flash = (page) => page.evaluate(() => [...document.querySelectorAll('.alert-success,.alert-danger,.alert-warning')].map(a => a.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean).join(' | '));
const liveBy = (title) => mongo(`db.phien_live.findOne({tieu_de:${JSON.stringify(title)}})`);
const liveCount = (title) => mongo(`db.phien_live.countDocuments({tieu_de:${JSON.stringify(title)}})`);
function jpeg(size) { const b = Buffer.alloc(size, 0x41); Buffer.from([0xff, 0xd8, 0xff, 0xe0, 0, 16, 0x4a, 0x46, 0x49, 0x46, 0, 1, 1, 0, 0, 1, 0, 1, 0, 0]).copy(b); b[size - 2] = 0xff; b[size - 1] = 0xd9; return b; }
function gif(size) { const b = Buffer.alloc(size, 0); Buffer.from('GIF89a\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;', 'latin1').copy(b); return b; }
async function openCreate(page) { await go(page, 'admin_lives'); await G.dropPopups(page); await page.evaluate(() => switchAdminLiveTab('create')); await page.waitForSelector('#pane_create form', { state: 'visible' }); }
async function fillCreate(page, o) {
  const f = page.locator('#pane_create form');
  if (o.title !== undefined) await f.locator('[name=tieu_de]').fill(o.title);
  if (o.streamer !== undefined) await f.locator('[name=streamer]').fill(o.streamer);
  if (o.start) await f.locator('[name=khung_gio_bat_dau]').fill(o.start);
  if (o.end) await f.locator('[name=khung_gio_ket_thuc]').fill(o.end);
  if (o.publisher !== undefined) await f.locator('[name=publisher_staff_id]').selectOption(o.publisher);
  if (o.file) await f.locator('[name=thumbnail_file]').setInputFiles(o.file);
}
async function submitCreate(page, action = 'create_only', noRequired = false) {
  const f = page.locator('#pane_create form');
  if (noRequired) await page.evaluate(() => document.querySelectorAll('#pane_create form [required]').forEach(e => e.removeAttribute('required')));
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), f.locator(`button[value=${action}]`).click()]);
  await G.dropPopups(page);
}
(async () => {
  const { browser, page } = await G.adminPage();
  page._accept = true;
  page.on('dialog', async (d) => { page._dlg = d.message(); await (page._accept ? d.accept() : d.dismiss()); });
  try {
    let fl, lv, cnt;
    if (!process.env.ONLY3) {
    // chuan bi nhan vien bi khoa
    mongo(`(function(){db.nhan_vien.deleteMany({email:'nv.g6.locked@example.com'});db.nhan_vien.insertOne({ho_ten:'G6 Nhan Vien Khoa',email:'nv.g6.locked@example.com',mat_khau:'x',ma_vai_tro:NumberInt(2),ten_vai_tro:'nhanvien',trang_thai:'locked',ma_nv:NumberInt(296),created_at:new Date(),updated_at:new Date()});return 1})()`);
    mongo(`db.phien_live.deleteMany({tieu_de:/^G6/})`);
    // 41.1-01
    await openCreate(page);
    await fillCreate(page, { title: 'G6 San sale cuoi tuan', streamer: 'Lan Anh', start: '2026-12-13T20:00', end: '2026-12-13T22:00', file: { name: 'bia.jpg', mimeType: 'image/jpeg', buffer: jpeg(1024 * 1024) } });
    await submitCreate(page);
    fl = await flash(page); let d = liveBy('G6 San sale cuoi tuan'); var c;
    const inList = (await page.content()).includes('G6 San sale cuoi tuan');
    await shot(page, 'g6_uc41_1_01');
    const ok1 = d && /Đã tạo phiên LiveStream mới thành công!/.test(fl) && d.thumbnail && /live_thumbnails/.test(d.thumbnail) && inList;
    record('g6', 'TC-UC41.1-01', ok1 ? 'Đạt' : 'Không đạt', `Thông báo: "${fl}"; CSDL: ma_phong=${d && d.ma_phong}, streamer=${d && d.streamer}, thumbnail=${d && d.thumbnail}, bắt đầu=${d && d.khung_gio_bat_dau}, kết thúc=${d && d.khung_gio_ket_thuc}, trang_thai=${d && d.trang_thai}; hiện trong danh sách=${inList}`, 'evidence/g6_uc41_1_01.png');
    // 41.1-02
    const before = mongo(`db.phien_live.countDocuments()`);
    await openCreate(page); await fillCreate(page, { title: 'G6 Chua luu' });
    await page.evaluate(() => switchAdminLiveTab('list')); await page.waitForTimeout(500);
    const after = mongo(`db.phien_live.countDocuments()`); c = liveCount('G6 Chua luu');
    record('g6', 'TC-UC41.1-02', after === before && c === 0 ? 'Đạt' : 'Không đạt', `Nhập tiêu đề rồi chuyển sang tab danh sách; số phiên trước=${before}, sau=${after}; phiên "G6 Chua luu" trong CSDL=${c}`);
    // 41.1-03 tieu de trong
    await openCreate(page); await fillCreate(page, { title: '' });
    const reqBlock = await page.evaluate(() => document.querySelector('#pane_create form [name=tieu_de]').validationMessage);
    await submitCreate(page, 'create_only', true);
    fl = await flash(page); await shot(page, 'g6_uc41_1_03');
    record('g6', 'TC-UC41.1-03', /Vui lòng nhập tiêu đề cho phiên live\./.test(fl) ? 'Đạt' : 'Không đạt', `Trình duyệt chặn trước bằng required: "${reqBlock}"; sau khi gỡ thuộc tính required để gửi lên máy chủ, thông báo: "${fl}"`, 'evidence/g6_uc41_1_03.png');
    // 41.1-04 nhan vien khoa
    await openCreate(page);
    const opts = await page.locator('#pane_create [name=publisher_staff_id] option').allTextContents();
    const hasLocked = opts.some(o => /G6 Nhan Vien Khoa/.test(o));
    await page.evaluate(() => { const s = document.querySelector('#pane_create [name=publisher_staff_id]'); const o = document.createElement('option'); o.value = '296'; o.textContent = 'G6 Nhan Vien Khoa'; s.appendChild(o); });
    await fillCreate(page, { title: 'G6 NV khoa', publisher: '296' });
    await submitCreate(page);
    fl = await flash(page); c = liveCount('G6 NV khoa'); await shot(page, 'g6_uc41_1_04');
    record('g6', 'TC-UC41.1-04', /Hãy chọn tài khoản người phụ trách phát đang hoạt động\./.test(fl) && c === 0 ? 'Đạt' : 'Không đạt', `Danh sách chọn người phụ trách có hiển thị nhân viên bị khóa=${hasLocked} (nhân viên khóa phải được thêm tay vào option); thông báo: "${fl}"; phiên được tạo=${c}`, 'evidence/g6_uc41_1_04.png');
    // 41.1-05 gif 8MB
    await openCreate(page); await fillCreate(page, { title: 'G6 Anh GIF', file: { name: 'bia.gif', mimeType: 'image/gif', buffer: gif(8 * 1024 * 1024) } });
    await submitCreate(page); fl = await flash(page); c = liveCount('G6 Anh GIF'); await shot(page, 'g6_uc41_1_05');
    let ok5 = /Ảnh bìa không hợp lệ hoặc vượt quá 5 MB\. Hãy chọn JPG, PNG hoặc WebP\.|Ảnh bìa chỉ hỗ trợ JPG, PNG hoặc WebP\./.test(fl) && c === 0;
    record('g6', 'TC-UC41.1-05', ok5 ? 'Đạt' : 'Không đạt', `GIF 8 MB; thông báo: "${fl}"; phiên được tạo=${c}`, 'evidence/g6_uc41_1_05.png');
    // 41.1-05b GIF nho de xem thong bao loai tep (ghi chu)
    await openCreate(page); await fillCreate(page, { title: 'G6 Anh GIF nho', file: { name: 'bia.gif', mimeType: 'image/gif', buffer: gif(2048) } });
    await submitCreate(page); const fl5b = await flash(page);
    const note5 = `Thử thêm GIF 2 KB: "${fl5b}"`;
    const r = JSON.parse(require('fs').readFileSync(__dirname+'/results_g6.json','utf8'))['TC-UC41.1-05']; record('g6', 'TC-UC41.1-05', r.status, r.actual + '; ' + note5, r.evidence);
    // 41.1-06 loi ghi
    mongo(VON);
    try {
      await openCreate(page); await fillCreate(page, { title: 'G6FAIL tao phien' }); await submitCreate(page);
      fl = await flash(page); c = liveCount('G6FAIL tao phien'); await shot(page, 'g6_uc41_1_06');
      record('g6', 'TC-UC41.1-06', /Không thể lưu phiên live\. Hãy kiểm tra tiêu đề và kết nối dữ liệu rồi thử lại\./.test(fl) && c === 0 ? 'Đạt' : 'Không đạt', `Lỗi ghi bằng validator tạm; thông báo: "${fl}"; phiên được tạo=${c}`, 'evidence/g6_uc41_1_06.png');
      // 41.1-07
      await openCreate(page); await fillCreate(page, { title: 'G6FAIL co anh bia', file: { name: 'bia.jpg', mimeType: 'image/jpeg', buffer: jpeg(100 * 1024) } }); await submitCreate(page);
      fl = await flash(page); c = liveCount('G6FAIL co anh bia'); await shot(page, 'g6_uc41_1_07');
      record('g6', 'TC-UC41.1-07', /Ảnh bìa đã tải lên nhưng phiên chưa được lưu\. Hãy kiểm tra kết nối dữ liệu rồi thử lại\./.test(fl) && c === 0 ? 'Đạt' : 'Không đạt', `Lỗi ghi sau khi tải ảnh bìa; thông báo: "${fl}"; phiên được tạo=${c}`, 'evidence/g6_uc41_1_07.png');
    } finally { mongo(VOFF); }

    // ---------- UC41.2 ----------
    await openCreate(page); await fillCreate(page, { title: 'G6 LV phien sua', streamer: 'G6 Host', start: '2026-12-05T19:00', end: '2026-12-05T20:00' }); await submitCreate(page);
    lv = liveBy("G6 LV phien sua"); const lid = lv.ma_phong;
    const openEdit = async () => { await go(page, 'admin_lives'); await G.dropPopups(page); await page.evaluate(() => switchAdminLiveTab('list')); await page.locator(`[data-bs-target="#editLiveModal_${lid}"]`).click(); await page.waitForSelector(`#editLiveModal_${lid}.show`); };
    await openEdit();
    const M = `#editLiveModal_${lid}`;
    const pre = await page.locator(`${M} [name=tieu_de]`).inputValue();
    await page.locator(`${M} [name=tieu_de]`).fill('G6 San deal da kho');
    await page.locator(`${M} [name=khung_gio_bat_dau]`).fill('2026-12-05T20:00'); await page.locator(`${M} [name=khung_gio_ket_thuc]`).fill('2026-12-05T21:30');
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator(`${M} button[type=submit]`).click()]); await G.dropPopups(page);
    fl = await flash(page); d = mongo(`db.phien_live.findOne({ma_phong:${lid}})`);
    await shot(page, 'g6_uc41_2_01');
    record('g6', 'TC-UC41.2-01', d.tieu_de === 'G6 San deal da kho' && new RegExp(`Đã cập nhật phiên live #${lid}\\.`).test(fl) && /20:00/.test(d.khung_gio_bat_dau) && /21:30/.test(d.khung_gio_ket_thuc) ? 'Đạt' : 'Không đạt', `Hộp thoại ban đầu có tiêu đề "${pre}"; thông báo: "${fl}"; CSDL: tieu_de=${d.tieu_de}, bắt đầu=${d.khung_gio_bat_dau}, kết thúc=${d.khung_gio_ket_thuc}; URL=${page.url().replace(/.*r=/, 'r=')}`, 'evidence/g6_uc41_2_01.png');
    // 41.2-02
    await openEdit(); await page.locator(`${M} [name=tieu_de]`).fill('G6 Se khong luu');
    await page.locator(`${M} .btn-close`).click(); await page.waitForTimeout(800);
    d = mongo(`db.phien_live.findOne({ma_phong:${lid}})`);
    record('g6', 'TC-UC41.2-02', d.tieu_de === 'G6 San deal da kho' ? 'Đạt' : 'Không đạt', `Sửa tiêu đề rồi nhấn nút đóng; tiêu đề CSDL=${d.tieu_de}`);
    // 41.2-03
    await openEdit();
    await page.locator(`${M} [name=tieu_de]`).fill(''); await page.locator(`${M} [name=khung_gio_bat_dau]`).fill('');
    const vm1 = await page.locator(`${M} [name=tieu_de]`).evaluate(e => e.validationMessage); const vm2 = await page.locator(`${M} [name=khung_gio_bat_dau]`).evaluate(e => e.validationMessage);
    await page.locator(`${M} button[type=submit]`).click(); await page.waitForTimeout(1000);
    d = mongo(`db.phien_live.findOne({ma_phong:${lid}})`);
    const stillModal = await page.locator(`${M}.show`).count();
    await shot(page, 'g6_uc41_2_03');
    record('g6', 'TC-UC41.2-03', d.tieu_de === 'G6 San deal da kho' && stillModal === 1 && vm1 ? 'Đạt' : 'Không đạt', `Xóa trống Tiêu đề và Thời gian bắt đầu rồi bấm Cập nhật: trình duyệt chặn gửi form, thông báo ô tiêu đề "${vm1}", ô bắt đầu "${vm2}"; hộp thoại vẫn mở=${stillModal}; CSDL không đổi (tieu_de=${d.tieu_de})`, 'evidence/g6_uc41_2_03.png');
    // 41.2-03 ghi chu server: gui tay khong qua HTML5
    const sv = await page.evaluate(async ({ lid }) => {
      const fd = new FormData(); fd.set('csrf', document.querySelector('input[name=csrf]').value); fd.set('live_id', lid); fd.set('tieu_de', ''); fd.set('khung_gio_bat_dau', '');
      const r = await fetch('/index.php?r=admin_live_edit', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Referer: location.href } }); return r.status;
    }, { lid });
    d = mongo(`db.phien_live.findOne({ma_phong:${lid}})`);
    const r3 = JSON.parse(require('fs').readFileSync(__dirname+'/results_g6.json','utf8'))['TC-UC41.2-03'];
    record('g6', 'TC-UC41.2-03', r3.status, r3.actual + `; Ghi chú máy chủ: gửi thẳng POST với tiêu đề và giờ bắt đầu rỗng (bỏ qua kiểm tra trình duyệt) thì CSDL thành tieu_de="${d.tieu_de}", bắt đầu="${d.khung_gio_bat_dau}" (máy chủ không kiểm tra rỗng, adminLiveEdit/capNhatPhienLive)`, r3.evidence);
    mongo(`db.phien_live.updateOne({ma_phong:${lid}},{$set:{tieu_de:'G6 San deal da kho',khung_gio_bat_dau:'2026-12-05 20:00:00'}})`);
    // 41.2-04
    mongo(VON);
    try {
      await openEdit(); await page.locator(`${M} [name=tieu_de]`).fill('G6FAIL sua phien');
      await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator(`${M} button[type=submit]`).click()]); await G.dropPopups(page);
      fl = await flash(page); d = mongo(`db.phien_live.findOne({ma_phong:${lid}})`); await shot(page, 'g6_uc41_2_04');
      record('g6', 'TC-UC41.2-04', new RegExp(`Không thể cập nhật phiên live #${lid}\\.`).test(fl) && d.tieu_de === 'G6 San deal da kho' ? 'Đạt' : 'Không đạt', `Lỗi ghi bằng validator tạm; thông báo: "${fl}"; tiêu đề CSDL=${d.tieu_de}`, 'evidence/g6_uc41_2_04.png');
    } finally { mongo(VOFF); }

    }

    // ---------- UC41.3 ----------
    await openCreate(page); await fillCreate(page, { title: 'G6 LV phien xoa' }); await submitCreate(page);
    lv = liveBy("G6 LV phien xoa"); const did = lv.ma_phong;
    const delBtn = (id) => page.locator(`form[action*="admin_live_delete"] input[name=id][value="${id}"]`).locator('xpath=..').locator('button');
    await go(page, 'admin_lives'); await G.dropPopups(page); await page.evaluate(() => switchAdminLiveTab('list'));
    page._accept = false; page._dlg = null;
    await delBtn(did).click(); await page.waitForTimeout(800);
    cnt = mongo(`db.phien_live.countDocuments({ma_phong:${did}})`);
    record('g6', 'TC-UC41.3-02', cnt === 1 && page._dlg === 'Bạn có chắc chắn muốn xóa phiên phát này?' ? 'Đạt' : 'Không đạt', `Hộp thoại: "${page._dlg}"; chọn Hủy; phiên còn trong CSDL=${cnt}`);
    page._accept = true; page._dlg = null;
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), delBtn(did).click()]); await G.dropPopups(page);
    fl = await flash(page); cnt = mongo(`db.phien_live.countDocuments({ma_phong:${did}})`); const still = (await page.content()).includes('G6 LV phien xoa'); await shot(page, 'g6_uc41_3_01');
    record('g6', 'TC-UC41.3-01', cnt === 0 && /Đã xóa phiên LiveStream!/.test(fl) && !still ? 'Đạt' : 'Không đạt', `Hộp thoại: "${page._dlg}"; thông báo: "${fl}"; còn trong CSDL=${cnt}; còn trong danh sách=${still}`, 'evidence/g6_uc41_3_01.png');
    // 41.3-03: phien bi xoa truoc khi gui (khong the ep Mongo loi xoa an toan)
    await openCreate(page); await fillCreate(page, { title: 'G6 LV xoa loi' }); await submitCreate(page);
    lv = liveBy('G6 LV xoa loi'); const eid = lv.ma_phong;
    await go(page, 'admin_lives'); await G.dropPopups(page); await page.evaluate(() => switchAdminLiveTab('list'));
    mongo(`db.phien_live.deleteOne({ma_phong:${eid}})`);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), delBtn(eid).click()]); await G.dropPopups(page);
    fl = await flash(page); await shot(page, 'g6_uc41_3_03');
    record('g6', 'TC-UC41.3-03', /Không thể xóa phiên LiveStream\./.test(fl) ? 'Đạt' : 'Không đạt', `Mô phỏng lệnh xóa không thành công (không thể ép Mongo lỗi khi xóa mà không dừng dịch vụ dùng chung): bản ghi bị xóa trước khi bấm xóa, deleteOne trả 0; thông báo: "${fl}"`, 'evidence/g6_uc41_3_03.png');
  } catch (e) { console.log('ERR', e.stack); try { mongo(VOFF); } catch (x) {} }
  await browser.close();
})();
