const G = require('./g3lib.cjs');
const only = process.argv[2] ? process.argv[2].split(',') : null;
const want = (c) => !only || only.includes(c);
const safe = async (c, fn) => { if (!want(c)) return; try { await fn(); } catch (e) { G.record(c, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };
const WID = '[data-ai-chat-widget]';
async function openChat(page) {
  await G.go(page, 'home'); await G.dismissPopups(page); await page.waitForTimeout(1500);
  await page.evaluate(() => document.querySelector('[data-ai-chat-toggle]').click()); await page.waitForTimeout(800);
}
const widgetText = (page) => page.evaluate((w) => document.querySelector(w).innerText.replace(/\n+/g, ' | '), WID);
async function sendUi(page, text, waitMs = 90000) {
  await page.evaluate(([t]) => { const i = document.querySelector('[data-ai-chat-input]'); i.value = t; i.dispatchEvent(new Event('input', { bubbles: true })); }, [text]);
  await page.evaluate(() => document.querySelector('.ai-chat-widget__submit').click());
  const t0 = Date.now(); let last = '';
  while (Date.now() - t0 < waitMs) {
    await page.waitForTimeout(2500);
    const busy = await page.evaluate(() => !!document.querySelector('[data-ai-chat-widget] [class*=typing], [data-ai-chat-widget] .is-loading, [data-ai-chat-widget] [aria-busy=true]'));
    const txt = await widgetText(page);
    if (!busy && txt === last && Date.now() - t0 > 6000) break; last = txt;
  }
  return widgetText(page);
}
(async () => {
  G.flush();
  await safe('TC-UC25-01', async () => {
    const { browser, page } = await G.open({ serviceWorkers: 'block' });
    await openChat(page);
    const out = await sendUi(page, 'Da dầu mụn nên dùng sản phẩm nào?');
    const cards = await page.evaluate(() => document.querySelectorAll('[data-ai-chat-widget] [class*=product-card], [data-ai-chat-widget] [class*=product]').length);
    const paras = await page.evaluate(() => document.querySelectorAll('[data-ai-chat-widget] [class*=message]').length);
    const ls = await page.evaluate(() => Object.keys(localStorage).filter((k) => /ai|chat/i.test(k)).map((k) => k + ':' + localStorage.getItem(k).length));
    await G.shot(page, 'uc25_01');
    console.log('WIDGET25-01', out.slice(0, 1500), 'cards', cards, 'ls', JSON.stringify(ls));
    const reply = out.split('Da dầu mụn nên dùng sản phẩm nào?').pop() || '';
    G.record('TC-UC25-01', reply.replace(/[\s|]/g, '').length > 80 ? 'Đạt' : 'Không đạt', `Khách vãng lai hỏi "Da dầu mụn nên dùng sản phẩm nào?": nhận câu trả lời (${reply.length} ký tự): "${reply.replace(/\s*\|\s*/g, ' ').slice(0, 350)}"; số phần tử thẻ sản phẩm=${cards}; lịch sử lưu trên thiết bị (localStorage/sessionStorage): ${JSON.stringify(ls)}`, 'evidence/uc25_01.png');
    await browser.close();
  });
  await safe('TC-UC25-02', async () => {
    const { browser, page } = await G.open({ serviceWorkers: 'block' });
    await openChat(page);
    const out = await sendUi(page, 'a'.repeat(2001), 20000);
    const api = await page.evaluate(async () => { const r = await fetch('/index.php?r=ai_chat_agent_stream', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'text/event-stream' }, body: JSON.stringify({ message: 'a'.repeat(2001) }) }); return { status: r.status, body: (await r.text()).slice(0, 200) }; });
    const api0 = await page.evaluate(async () => { const r = await fetch('/index.php?r=ai_chat_agent_stream', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ message: '   ' }) }); return { status: r.status, body: (await r.text()).slice(0, 200) }; });
    await G.shot(page, 'uc25_02');
    const ui = out.includes('Tin nhắn phải có từ 1 đến 2000 ký tự.');
    G.record('TC-UC25-02', /Tin nhắn phải có từ 1 đến 2000 ký tự\./.test(api.body) && ui ? 'Đạt' : 'Không đạt', `${ui ? '' : '[CODE] Máy chủ trả đúng câu nhưng giao diện không hiển thị nó (chat-agent-stream.js:79 ném "Agent response unavailable" khi HTTP 400). '}Tin nhắn 2001 ký tự: API ai_chat_agent_stream HTTP ${api.status} ${api.body}; tin trống: HTTP ${api0.status} ${api0.body}; hiển thị trong khung chat="${ui ? 'có câu thông báo' : out.replace(/\s*\|\s*/g, ' ').slice(-250)}"`, 'evidence/uc25_02.png');
    await browser.close();
  });
  await safe('TC-UC25-04', async () => {
    const { browser, page } = await G.open({ serviceWorkers: 'block' });
    await G.go(page, 'home');
    const r = await page.evaluate(async () => { const out = {}; for (const route of ['chat_order_confirm', 'chat_order_otp']) { const x = await fetch('/index.php?r=' + route, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ draft_id: 'draft-x', otp: '123456', csrf: 'x' }) }); out[route] = x.status + ' ' + (await x.text()).slice(0, 200); } return out; });
    G.record('TC-UC25-04', /Vui lòng đăng nhập để xác nhận đơn hàng\./.test(r.chat_order_confirm) ? 'Đạt' : 'Không đạt', `Khách chưa đăng nhập xác nhận đơn nháp: chat_order_confirm -> ${r.chat_order_confirm}; chat_order_otp -> ${r.chat_order_otp}`);
    await browser.close();
  });
  await safe('TC-UC25-06', async () => {
    const { browser, page } = await G.open({ serviceWorkers: 'block' });
    await page.route('**/index.php?r=ai_chat_agent_stream*', (r) => r.fulfill({ status: 404, contentType: 'application/json', body: JSON.stringify({ fallback: true }) }));
    await page.route('**/index.php?r=ai_chat_assistant*', (r) => r.fulfill({ status: 502, contentType: 'application/json', body: JSON.stringify({ ok: false }) }));
    await openChat(page);
    const out = await sendUi(page, 'Da dầu nên dùng gì?', 25000); await G.shot(page, 'uc25_06');
    G.record('TC-UC25-06', /AI hiện chưa phản hồi được\. Vui lòng thử lại sau\./.test(out) ? 'Đạt' : 'Không đạt', `Giả lập dịch vụ AI ngừng (page.route trả HTTP 502 {ok:false} cho ai_chat_assistant, đường dự phòng của Syna): khung chat hiển thị sau câu hỏi: "${(out.split('Da dầu nên dùng gì?').pop() || '').replace(/\s*\|\s*/g, ' ').slice(0, 300)}"`, 'evidence/uc25_06.png');
    await browser.close();
  });
  await safe('TC-UC25-07', async () => {
    const { browser, page } = await G.open({ serviceWorkers: 'block' });
    await page.route('**/index.php?r=ai_chat_agent_stream*', (r) => r.fulfill({ status: 404, contentType: 'application/json', body: JSON.stringify({ fallback: true }) }));
    await page.route('**/index.php?r=ai_chat_assistant*', (r) => r.fulfill({ status: 200, contentType: 'application/json', body: '{khong phai json <<<' }));
    await openChat(page);
    const out = await sendUi(page, 'Da dầu nên dùng gì?', 25000); await G.shot(page, 'uc25_07');
    G.record('TC-UC25-07', /Phản hồi AI không hợp lệ\./.test(out) ? 'Đạt' : 'Không đạt', `Giả lập AI trả dữ liệu sai cấu trúc (đường dự phòng ai_chat_assistant trả chuỗi không phải JSON): khung chat hiển thị sau câu hỏi: "${(out.split('Da dầu nên dùng gì?').pop() || '').replace(/\s*\|\s*/g, ' ').slice(0, 300)}"`, 'evidence/uc25_07.png');
    await browser.close();
  });
})();
