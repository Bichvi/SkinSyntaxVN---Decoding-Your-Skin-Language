'use strict';
// E2E deal livestream mascot Syna. Chỉ chạy với server fixture loopback và MongoDB cục bộ.
// Cần: MONGO_DB_NAME=skinsyntax_live_test_*, E2E_BASE_URL=http://127.0.0.1:18081, CAMPAIGN_ID=<id chiến dịch seed>.
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const dbTool = (...args) => JSON.parse(execFileSync('php', [path.join(__dirname, 'mascot-live-deals-db.php'), ...args.map(String)], {encoding: 'utf8'}) || 'null');

const base = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:18081');
const campaignId = process.env.CAMPAIGN_ID || '';
const dbName = process.env.MONGO_DB_NAME || '';
const password = 'Live-fixture-only-27!';
const results = [];
const record = (step, ok, note = '') => { results.push({step, ok, note}); console.log((ok ? 'PASS ' : 'FAIL ') + step + (note ? ' — ' + note : '')); };
const url = (r, q = {}) => { const u = new URL('/index.php', base); u.searchParams.set('r', r); for (const [k, v] of Object.entries(q)) u.searchParams.set(k, v); return u.href; };

async function login(browser, email) {
    const ctx = await browser.newContext({serviceWorkers: 'block', viewport: {width: 1280, height: 900}});
    const page = await ctx.newPage();
    await page.goto(url('home'), {waitUntil: 'domcontentloaded'});
    const res = await ctx.request.post(url('xulydangnhap'), {form: {email, mat_khau: password}, maxRedirects: 0});
    assert.ok(res.status() < 400, 'login ' + email);
    return {ctx, page};
}

async function state(page) {
    return page.evaluate(async id => (await fetch('index.php?r=api_mascot_live_state&campaign_id=' + id)).json(), campaignId);
}

async function hold(page, qty, mode = 'cart') {
    return page.evaluate(async ([id, qty, mode]) => {
        const csrf = document.querySelector('#aiIdolLive [data-csrf]')?.dataset.csrf || document.getElementById('ssLivePage')?.dataset.csrf || '';
        const body = new URLSearchParams({csrf, campaign_id: id, product_id: '901', qty: String(qty), mode});
        const r = await fetch('index.php?r=api_mascot_live_hold', {method: 'POST', body});
        return {status: r.status, body: await r.json()};
    }, [campaignId, qty, mode]);
}

async function run() {
    if (!['127.0.0.1', 'localhost'].includes(base.hostname) || !/^skinsyntax_live_test_[a-z0-9]+$/.test(dbName) || !/^[a-f0-9]{24}$/.test(campaignId)) {
        throw new Error('Needs loopback fixture server, a skinsyntax_live_test_* database and CAMPAIGN_ID.');
    }
    const browser = await chromium.launch({channel: process.env.E2E_CHANNEL || 'chrome', args: ['--autoplay-policy=no-user-gesture-required']});
    try {
        // 1. Admin đặt deal 3 suất, giới hạn 2.
        const admin = await login(browser, 'admin@live.skinsyntax.test');
        await admin.page.goto(url('admin_ai_idol'), {waitUntil: 'domcontentloaded'});
        const save = await admin.page.evaluate(async id => {
            const r = await fetch('index.php?r=admin_ai_idol_save_live_deal', {method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({campaign_id: id, product_id: '901', gia_live: 89000, so_suat: 3, gioi_han_moi_khach: 2, so_phut_mo: 120, active: true, csrf: window.AI_IDOL_CSRF || ''})});
            return {status: r.status, body: await r.json()};
        }, campaignId);
        record('Admin lưu deal 3 suất, giới hạn 2, giá 89.000', save.status === 200 && save.body.ok === true, JSON.stringify(save.body).slice(0, 160));
        const panel = await admin.page.evaluate(async id => (await fetch('index.php?r=admin_ai_idol_live_deals&campaign_id=' + id)).json(), campaignId);
        record('Màn hình admin đọc lại deal', panel.ok === true && (panel.products || []).some(p => String(p.product_id) === '901' && p.deal && p.deal.so_suat === 3));

        // 2. Khách 1 thấy thẻ ghim, giữ 2 suất, đặt COD.
        const c1 = await login(browser, 'customer1@live.skinsyntax.test');
        await c1.page.goto(url('live', {view: 'syna'}), {waitUntil: 'domcontentloaded'});
        await c1.page.waitForTimeout(5000);
        const pinnedText = await c1.page.locator('#aiIdolPinned').innerText().catch(() => '');
        record('Khách 1 thấy thẻ "Đang giới thiệu"', /Đang giới thiệu/.test(pinnedText), pinnedText.replace(/\s+/g, ' ').slice(0, 120));
        const s1 = await state(c1.page);
        const d1 = (s1.deals || []).find(d => String(d.product_id) === '901');
        record('Trạng thái: deal 901 đang mở, còn 3 suất', !!d1 && d1.open === true && d1.remaining === 3, JSON.stringify(d1 || {}));
        const h1 = await hold(c1.page, 2);
        record('Khách 1 giữ 2 suất', h1.status === 200 && h1.body.ok === true, JSON.stringify(h1.body).slice(0, 160));
        await c1.page.goto(url('giohang'), {waitUntil: 'domcontentloaded'});
        const cartText = await c1.page.locator('body').innerText();
        record('Giỏ khách 1 hiện giá live 89.000', /89[.,]000/.test(cartText));
        record('Giỏ khách 1 có đồng hồ suất', /\d{1,2}:\d{2}/.test(cartText));
        await c1.page.goto(url('thanhtoan'), {waitUntil: 'domcontentloaded'});
        const vnpayVisible = await c1.page.locator('input[value="vnpay"]').count();
        record('Thanh toán ẩn VNPay khi có giá live', vnpayVisible === 0);

        // 3. Khách 2 thấy còn 1 suất, giữ 1.
        const c2 = await login(browser, 'customer2@live.skinsyntax.test');
        await c2.page.goto(url('live', {view: 'syna'}), {waitUntil: 'domcontentloaded'});
        const s2 = await state(c2.page);
        const d2 = (s2.deals || []).find(d => String(d.product_id) === '901');
        record('Khách 2 thấy còn 1 suất', !!d2 && d2.remaining === 1, JSON.stringify(d2 || {}));
        const h2 = await hold(c2.page, 1);
        record('Khách 2 giữ 1 suất', h2.status === 200 && h2.body.ok === true, JSON.stringify(h2.body).slice(0, 160));

        // 4. Khách 3 bị hết suất.
        const c3 = await login(browser, 'customer3@live.skinsyntax.test');
        await c3.page.goto(url('live', {view: 'syna'}), {waitUntil: 'domcontentloaded'});
        await c3.page.waitForTimeout(5000);
        const h3 = await hold(c3.page, 1);
        record('Khách 3 giữ suất bị từ chối hết suất', h3.status === 409 && h3.body.code === 'sold_out', JSON.stringify(h3.body).slice(0, 160));
        const c3text = await c3.page.locator('#aiIdolLive').innerText().catch(() => '');
        record('Giao diện khách 3 hiện "Hết suất"', /Hết suất/.test(c3text));

        // 5. Khách lạ bấm giữ suất → 401.
        const guestCtx = await browser.newContext();
        const guest = await guestCtx.newPage();
        await guest.goto(url('live', {view: 'syna'}), {waitUntil: 'domcontentloaded'});
        const hg = await hold(guest, 1);
        record('Khách chưa đăng nhập bị 401', hg.status === 401 && hg.body.code === 'unauthorized');

        // 6. Quá hạn SePay: giả lập một hold đã gắn đơn chuyển khoản quá hạn, gọi trạng thái → suất được trả.
        const fakeOrder = 990001;
        const exp = dbTool('expire', campaignId, '12', fakeOrder);
        record('Giả lập đơn SePay của khách 2 quá hạn', exp && exp.ok === true);
        const s4 = await state(c3.page);
        const d4 = (s4.deals || []).find(d => String(d.product_id) === '901');
        const order = dbTool('order', fakeOrder);
        record('Đơn SePay quá hạn bị hủy', !!order && /cancel|huy/i.test(order.trang_thai), JSON.stringify(order));
        record('Suất được trả: còn 1 suất', !!d4 && d4.remaining === 1, JSON.stringify(d4 || {}));
    } catch (error) {
        record('Lỗi chạy kịch bản', false, String(error && error.message || error).slice(0, 300));
    } finally {
        await browser.close();
    }
    const failed = results.filter(r => !r.ok).length;
    console.log(`\n${results.length - failed} passed, ${failed} failed`);
    process.exitCode = failed ? 1 : 0;
}

run();
