// UC17-05 va UC18.4-04 tren PHP rieng cong 8194 (SePay/QR/webhook gia, my.sepay.vn tro ve 127.0.0.1 trong container sst-x8194)
const G = require('./g3lib.cjs'); const L = require('./lib.cjs');
const B = 'http://localhost:8194';
const only = process.argv[2] ? process.argv[2].split(',') : null; const want = (c) => !only || only.includes(c);
(async () => {
  G.flush();
  const u = G.mkUser('c6');
  const o = await L.open(); const page = o.page;
  await page.goto(B + '/index.php?r=dangnhap', { waitUntil: 'domcontentloaded' });
  await page.evaluate(async ([e]) => { const f = [...document.querySelectorAll('form')].find((x) => /xulydangnhap/.test(x.getAttribute('action') || x.outerHTML)); const fd = new FormData(f); const em = [...f.querySelectorAll('input')].find((i) => /email|login|tai|user/i.test(i.name)); fd.set(em.name, e); fd.set(f.querySelector('input[type=password]').name, 'Abcd@1234'); await fetch('/index.php?r=xulydangnhap', { method: 'POST', body: fd, credentials: 'same-origin' }); }, [u.email]);
  const wh = (body) => G.sh(['exec', 'sst-x8194', 'sh', '-c', `curl -s -X POST -H 'Content-Type: application/json' -H "X-Webhook-Secret: $BANK_TRANSFER_WEBHOOK_SECRET" -d '${JSON.stringify(body)}' 'http://127.0.0.1:8194/index.php?r=admin_sepay_webhook' -w ' HTTP%{http_code}'`]);
  const qrOrder = (h, total) => G.seedOrder({ ma_kh: u.ma_kh, method: 'bank_transfer_qr', pay: 'Chờ chuyển khoản', hoursAgo: h, total, items: [[960001, 1, total - 30000]], extra: { payment_expires_at: new Date(Date.now() + 22 * 3600e3) } });
  const camon = async (id) => { await page.goto(`${B}/index.php?r=camon&ma_hoa_don=${id}`, { waitUntil: 'domcontentloaded', timeout: 60000 }); await page.evaluate(() => document.querySelectorAll('[class*=welcome],[id*=welcome],.modal-backdrop').forEach(e => e.remove())); };
  if (want('TC-UC18.4-04')) {
    const id = qrOrder(2, 500000);
    const calls = []; page.on('response', async (r) => { if (/sepay|check_payment|kiem_tra|payment_status/i.test(r.url())) { try { calls.push({ u: r.url().replace(B, '').slice(0, 90), s: r.status(), b: (await r.text()).slice(0, 220) }); } catch (e) {} } });
    await camon(id); await page.waitForTimeout(3000);
    const manual = await page.$('#manualCheckButton, [id*=manualCheck], button[data-manual-check]'); if (manual) { await manual.click().catch(() => {}); await page.waitForTimeout(6000); }
    const msg = await page.evaluate(() => { const e = document.querySelector('[data-payment-message],#paymentCheckMessage,[id*=PaymentMessage],[id*=paymentMessage]'); return e ? e.innerText.trim() : null; });
    const txt = await page.evaluate(() => document.body.innerText);
    const has = /Tạm thời chưa kết nối được\. Hệ thống sẽ tự động thử lại\./.test(txt);
    const od = G.order(id); await G.shot(page, 'uc18_4_04');
    L.record('g3', 'TC-UC18.4-04', has && od.status_thanh_toan === 'Chờ chuyển khoản' ? 'Đạt' : 'Không đạt', `${has ? '' : '[CODE] '}Dữ liệu: PHP riêng cổng 8194 (container sst-x8194), SEPAY_API_TOKEN/SEPAY_ACCOUNT_NUMBER giả, my.sepay.vn trỏ về 127.0.0.1 nên không gọi ra ngoài; đơn QR #${id} 500000. Nút kiểm tra thủ công có=${!!manual}; lời gọi=${JSON.stringify(calls)}; khung thông báo=${JSON.stringify(msg)}; trang có câu đặc tả=${has}; đơn giữ status_thanh_toan=${od.status_thanh_toan}`, 'evidence/uc18_4_04.png');
  }
  if (want('TC-UC17-05')) {
    const id = qrOrder(1, 500000);
    await camon(id); const hasQr = await page.evaluate(() => !!document.querySelector('#qrImageDisplay, img[src*="vietqr"], img[alt*="QR"]'));
    const w = wh({ transferType: 'in', amount: 500000, content: 'SKIN HD' + id, referenceCode: 'G3REFX' + id }); const od = G.order(id);
    await camon(id); const t = await page.evaluate(() => document.body.innerText); const m = (t.match(/Đã nhận tiền[^\n]*!/) || ['(không thấy)'])[0]; await G.shot(page, 'uc17_05');
    L.record('g3', 'TC-UC17-05', hasQr && /Đã thanh toán/.test(od.status_thanh_toan) ? 'Đạt' : 'Không đạt', `PHP riêng cổng 8194, cấu hình QR/webhook/SePay giả: đơn QR #${id} ở "Chờ chuyển khoản", hiện mã QR=${hasQr}; webhook khớp mã đơn và đủ tiền: ${w}; đơn sau webhook status_thanh_toan=${od.status_thanh_toan}, trang camon hiển thị "${m}"`, 'evidence/uc17_05.png');
  }
  await o.browser.close();
})().catch(e => { console.error(e); process.exit(1); });
