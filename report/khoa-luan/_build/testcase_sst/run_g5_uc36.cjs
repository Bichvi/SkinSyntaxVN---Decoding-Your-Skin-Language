const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, flashMsg, clickWait, fill, q, stripPopups, show } = X;
const form = (p) => p.locator('form[action*="admin_category_save"]');
const cat = (name) => mongo(`db.danh_muc.findOne({ten_danh_muc:${q(name)}},{ma_danh_muc:1,parent_id:1,level:1})`);
async function open(p, edit = null) {
  if (edit) { await L.go(p, 'admin_categories'); await stripPopups(p); await p.locator(`a[href*="admin_categories&edit=${edit}"]`).first().click(); await p.waitForLoadState('domcontentloaded'); }
  else { await L.go(p, 'admin_categories'); await stripPopups(p); }
}
async function save(p, vals, { edit = null, bypass = false, extraParent = null } = {}) {
  await open(p, edit);
  const f = form(p);
  const want = vals.parent_id;
  let inj = false;
  if (want && (await f.locator(`[name=parent_id] option[value="${want}"]`).count()) === 0) { extraParent = want; inj = true; }
  if (extraParent !== null) await f.locator('[name=parent_id]').evaluate((s, v) => { const o = document.createElement('option'); o.value = v; o.text = 'X' + v; s.appendChild(o); }, String(extraParent));
  await fill(f, vals);
  if (bypass) await f.evaluate((x) => (x.noValidate = true));
  const r = await clickWait(p, f.locator('button[type=submit]'), f);
  return { ...r, inj, flash: r.navigated ? await flashMsg(p) : null };
}
async function del(p, id, mode = 'accept') {
  await open(p); page_d(p, mode);
  const f = p.locator(`form[action*="admin_category_delete"]:has(input[value="${id}"])`).first();
  if (!(await f.count())) return { missing: true, dialogs: [] };
  const nav = p.waitForNavigation({ timeout: 8000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false);
  await f.locator('button[type=submit]').click();
  const navigated = await nav;
  return { navigated, flash: navigated ? await flashMsg(p) : null, dialogs: [...p.dialogs] };
}
function page_d(p, mode) { p.dialogs.length = 0; p.dialogMode = mode; }
const NOTE = ' (the select tren giao dien chi liet ke danh muc cap 1-2 nen danh muc cha nay duoc them thu cong vao the select de gui di)';
const sd = (r) => r.missing ? 'khong co nut' : `hop thoai="${r.dialogs.join('|')}"; ${r.flash ? `"${r.flash.text}" (${r.flash.type})` : 'khong chuyen trang'}`;

(async () => {
  mongo(`(db.danh_muc.deleteMany({ten_danh_muc:/^G5 /}), 1)`);
  const { browser, page } = await session();
  try {
    // ===== 36.1-01
    const n0 = mongo(`db.danh_muc.countDocuments()`);
    let r = await save(page, { ten_danh_muc: 'G5 Serum dưỡng ẩm', parent_id: '1001' });
    const c1 = cat('G5 Serum dưỡng ẩm');
    const inTable = (await page.evaluate(() => document.body.innerText)).includes('G5 Serum dưỡng ẩm');
    await L.shot(page, 'g5_UC36.1-01');
    rec('TC-UC36.1-01', r.flash?.text === 'Đã lưu danh mục.' && c1 && c1.parent_id === 1001 && inTable ? 'Đạt' : 'Không đạt', `Them "G5 Serum dưỡng ẩm" duoi "Chăm Sóc Da Mặt" (1001): ${show(r)}; CSDL ma_danh_muc=${c1?.ma_danh_muc}, parent_id=${c1?.parent_id}, level=${c1?.level}; hien trong bang=${inTable}; tong danh muc ${n0}->${mongo('db.danh_muc.countDocuments()')}.`, 'evidence/g5_UC36.1-01.png');
    const idS = c1.ma_danh_muc;

    // ===== 02
    await open(page); await fill(form(page), { ten_danh_muc: 'G5 Roi Form' });
    await L.go(page, 'admin_dashboard');
    rec('TC-UC36.1-02', mongo(`db.danh_muc.countDocuments({ten_danh_muc:'G5 Roi Form'})`) === 0 ? 'Đạt' : 'Không đạt', `Nhap ten "G5 Roi Form" roi chuyen sang trang khac khong bam Them: so danh muc ten do trong CSDL=${mongo(`db.danh_muc.countDocuments({ten_danh_muc:'G5 Roi Form'})`)}.`);

    // ===== 03
    let a = await save(page, { ten_danh_muc: '' });
    let b = await save(page, { ten_danh_muc: '' }, { bypass: true });
    rec('TC-UC36.1-03', b.flash?.text === 'Vui lòng nhập tên danh mục.' ? 'Đạt' : 'Không đạt', `Ten danh muc rong: giao dien bi trinh duyet chan (HTML5 ${JSON.stringify(a.native)}); vuot client: ${show(b)}.`);

    // ===== 04
    a = await save(page, { ten_danh_muc: 'G5 Serum dưỡng ẩm', parent_id: '1001' });
    await L.shot(page, 'g5_UC36.1-04');
    rec('TC-UC36.1-04', a.flash?.text === 'Tên danh mục đã tồn tại. Vui lòng nhập tên khác.' ? 'Đạt' : 'Không đạt', `Them lai ten da co: ${show(a)}; so ban ghi cung ten=${mongo(`db.danh_muc.countDocuments({ten_danh_muc:'G5 Serum dưỡng ẩm'})`)}.`, 'evidence/g5_UC36.1-04.png');

    // ===== 05
    a = await save(page, { ten_danh_muc: 'G5 Cha Sai', parent_id: '999999' }, { extraParent: 999999 });
    rec('TC-UC36.1-05', a.flash?.text === 'Danh mục cha không hợp lệ.' && !cat('G5 Cha Sai') ? 'Đạt' : 'Không đạt', `Danh muc cha ma 999999 (them option vao the select): ${show(a)}.`);

    // ===== 06
    const cnt4 = mongo(`db.san_pham.countDocuments({ma_danh_muc:4})`);
    a = await save(page, { ten_danh_muc: 'G5 Con Duoi La', parent_id: '4' });
    await L.shot(page, 'g5_UC36.1-06');
    const exp6 = `Danh mục cha #4 đang chứa trực tiếp ${cnt4} sản phẩm (danh mục lá), không thể thêm danh mục con bên dưới.`;
    rec('TC-UC36.1-06', a.flash?.text === exp6 && !cat('G5 Con Duoi La') ? 'Đạt' : 'Không đạt', `Chon cha "Toner / Nước Cân Bằng Da" (#4, ${cnt4} san pham truc tiep): ${show(a)}.${a.inj ? NOTE : ''}`, 'evidence/g5_UC36.1-06.png');

    // ===== 07
    mongo(`db.runCommand({collMod:'danh_muc',validator:{ten_danh_muc:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    try { a = await save(page, { ten_danh_muc: 'G5-FAIL', parent_id: '1001' }); } finally { mongo(`db.runCommand({collMod:'danh_muc',validator:{},validationLevel:'off'})`); }
    const f7 = form(page); const btn7 = await f7.locator('button[type=submit]').innerText();
    await L.shot(page, 'g5_UC36.1-07');
    rec('TC-UC36.1-07', a.flash?.text === 'Không thể lưu danh mục lúc này.' && !cat('G5-FAIL') && /Thêm danh mục/.test(btn7) ? 'Đạt' : 'Không đạt', `Gia lap loi ghi (validator tam tren danh_muc, da go): ${show(a)}; nut "${btn7.trim()}" van con de thu lai; khong tao ban ghi.`, 'evidence/g5_UC36.1-07.png');

    // ===== 36.2
    // 01
    await open(page, idS);
    const pre = await form(page).evaluate((f) => ({ ten: f.ten_danh_muc.value, parent: f.parent_id.value, btn: f.querySelector('button[type=submit]').innerText.trim() }));
    r = await save(page, { ten_danh_muc: 'G5 Serum cấp ẩm' }, { edit: idS });
    const c2 = mongo(`db.danh_muc.findOne({ma_danh_muc:${idS}},{ten_danh_muc:1,parent_id:1})`);
    const inT2 = (await page.evaluate(() => document.body.innerText)).includes('G5 Serum cấp ẩm');
    await L.shot(page, 'g5_UC36.2-01');
    rec('TC-UC36.2-01', r.flash?.text === 'Đã lưu danh mục.' && c2.ten_danh_muc === 'G5 Serum cấp ẩm' && c2.parent_id === 1001 && inT2 && pre.ten === 'G5 Serum dưỡng ẩm' && pre.btn === 'Lưu cập nhật' ? 'Đạt' : 'Không đạt', `Bam Sua: form dien san ten="${pre.ten}", cha=${pre.parent}, nut "${pre.btn}". Doi ten thanh "G5 Serum cấp ẩm": ${show(r)}; CSDL ten=${c2.ten_danh_muc}, parent_id=${c2.parent_id}; bang hien ten moi=${inT2}.`, 'evidence/g5_UC36.2-01.png');
    // tao con de thu vong lap
    await save(page, { ten_danh_muc: 'G5 Con Serum', parent_id: String(idS) });
    const idC = cat('G5 Con Serum').ma_danh_muc;
    // 02
    await open(page, idS); await form(page).locator('[name=ten_danh_muc]').fill('G5 Doi Roi Khong Luu');
    await L.go(page, 'admin_dashboard');
    rec('TC-UC36.2-02', mongo(`db.danh_muc.findOne({ma_danh_muc:${idS}},{ten_danh_muc:1}).ten_danh_muc`) === 'G5 Serum cấp ẩm' ? 'Đạt' : 'Không đạt', `Sua ten roi chuyen trang khong Luu: ten CSDL van = "${mongo(`db.danh_muc.findOne({ma_danh_muc:${idS}},{ten_danh_muc:1}).ten_danh_muc`)}".`);
    // 03
    a = await save(page, { ten_danh_muc: '' }, { edit: idS }); b = await save(page, { ten_danh_muc: '' }, { edit: idS, bypass: true });
    rec('TC-UC36.2-03', b.flash?.text === 'Vui lòng nhập tên danh mục.' ? 'Đạt' : 'Không đạt', `Xoa trong ten: giao dien bi chan (HTML5 ${JSON.stringify(a.native)}); vuot client: ${show(b)}.`);
    // 04
    a = await save(page, { ten_danh_muc: 'Sữa Rửa Mặt' }, { edit: idS });
    rec('TC-UC36.2-04', a.flash?.text === 'Tên danh mục đã tồn tại. Vui lòng nhập tên khác.' ? 'Đạt' : 'Không đạt', `Doi ten thanh danh muc khac ("Sữa Rửa Mặt"): ${show(a)}.`);
    // 05
    const hasSelf = await (async () => { await open(page, idS); return form(page).locator(`[name=parent_id] option[value="${idS}"]`).count(); })();
    a = await save(page, { parent_id: String(idS) }, { edit: idS, extraParent: hasSelf ? null : idS });
    await L.shot(page, 'g5_UC36.2-05');
    rec('TC-UC36.2-05', a.flash?.text === 'Danh mục không thể chọn chính nó làm danh mục cha.' ? 'Đạt' : 'Không đạt', `Chon cha la chinh no (option co san trong select=${hasSelf > 0}): ${show(a)}.`, 'evidence/g5_UC36.2-05.png');
    // 06
    a = await save(page, { parent_id: String(idC) }, { edit: idS, extraParent: null });
    await L.shot(page, 'g5_UC36.2-06');
    rec('TC-UC36.2-06', a.flash?.text === 'Không thể chọn danh mục con làm danh mục cha (lỗi vòng lặp phân cấp).' && mongo(`db.danh_muc.findOne({ma_danh_muc:${idS}},{parent_id:1}).parent_id`) === 1001 ? 'Đạt' : 'Không đạt', `Chon con "G5 Con Serum" (#${idC}) lam cha cua "G5 Serum cấp ẩm": ${show(a)};${a.inj ? NOTE : ''} parent_id CSDL=${mongo(`db.danh_muc.findOne({ma_danh_muc:${idS}},{parent_id:1}).parent_id`)}.`, 'evidence/g5_UC36.2-06.png');
    // 07
    a = await save(page, { parent_id: '4' }, { edit: idS });
    rec('TC-UC36.2-07', a.flash?.text === exp6 ? 'Đạt' : 'Không đạt', `Chon cha "#4" dang co ${cnt4} san pham truc tiep: ${show(a)}.${a.inj ? NOTE : ''}`);
    // 08
    mongo(`db.runCommand({collMod:'danh_muc',validator:{ten_danh_muc:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    try { a = await save(page, { ten_danh_muc: 'G5-FAIL' }, { edit: idS }); } finally { mongo(`db.runCommand({collMod:'danh_muc',validator:{},validationLevel:'off'})`); }
    const btn8 = await form(page).locator('button[type=submit]').innerText();
    rec('TC-UC36.2-08', a.flash?.text === 'Không thể lưu danh mục lúc này.' && /Lưu cập nhật/.test(btn8) ? 'Đạt' : 'Không đạt', `Gia lap loi ghi (validator tam, da go) khi sua: ${show(a)}; nut "${btn8.trim()}" con de thu lai; ten CSDL=${mongo(`db.danh_muc.findOne({ma_danh_muc:${idS}},{ten_danh_muc:1}).ten_danh_muc`)}.`);

    // ===== 36.3
    await save(page, { ten_danh_muc: 'G5 Toner', parent_id: '1001' });
    const idT = cat('G5 Toner').ma_danh_muc;
    const d2 = await del(page, idT, 'dismiss');
    const still = mongo(`db.danh_muc.countDocuments({ma_danh_muc:${idT}})`);
    rec('TC-UC36.3-02', still === 1 && !d2.flash ? 'Đạt' : 'Không đạt', `Bam Xoa "G5 Toner" (#${idT}), chon Huy: ${sd(d2)}; ban ghi con=${still}.`);
    const d1 = await del(page, idT);
    const gone = mongo(`db.danh_muc.countDocuments({ma_danh_muc:${idT}})`);
    await L.shot(page, 'g5_UC36.3-01');
    rec('TC-UC36.3-01', d1.flash?.text === 'Đã xóa danh mục.' && gone === 0 && /Bạn có chắc muốn xóa danh mục #\d+/.test(d1.dialogs[0] || '') ? 'Đạt' : 'Không đạt', `Xoa danh muc la "G5 Toner" (khong SP, khong con): ${sd(d1)}; CSDL con lai=${gone}.`, 'evidence/g5_UC36.3-01.png');
    const d3 = await del(page, idS);
    await L.shot(page, 'g5_UC36.3-03');
    rec('TC-UC36.3-03', d3.flash?.text === 'Không thể xóa danh mục cha khi vẫn còn 1 danh mục con trực thuộc.' && mongo(`db.danh_muc.countDocuments({ma_danh_muc:${idS}})`) === 1 ? 'Đạt' : 'Không đạt', `Xoa "G5 Serum cấp ẩm" dang co 1 danh muc con: ${sd(d3)}; ban ghi con nguyen.`, 'evidence/g5_UC36.3-03.png');
    const d4 = await del(page, 4);
    await L.shot(page, 'g5_UC36.3-04');
    rec('TC-UC36.3-04', d4.flash?.text === `Không thể xóa danh mục lá đang có ${cnt4} sản phẩm. Vui lòng chuyển sản phẩm sang danh mục lá khác trước khi xóa.` ? 'Đạt' : 'Không đạt', `Xoa danh muc la #4 dang co ${cnt4} san pham: ${sd(d4)}; danh muc con trong CSDL=${mongo('db.danh_muc.countDocuments({ma_danh_muc:4})')}.`, 'evidence/g5_UC36.3-04.png');
    rec('TC-UC36.3-05', 'Không chạy được', 'Khong gia lap an toan loi ghi khi XOA: validator Mongo (collMod) chi chan them/sua chu khong chan xoa; khong duoc tat Mongo dung chung, failCommand khong duoc phep. Thong bao du phong "Không thể xóa danh mục lúc này." (QuanTri.php::deleteCategory) chua quan sat that.');
    // don dep
    mongo(`(db.danh_muc.deleteMany({ten_danh_muc:/^G5 /}), 1)`);
  } finally { try { mongo(`db.runCommand({collMod:'danh_muc',validator:{},validationLevel:'off'})`); } catch (e) {} await browser.close(); }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
