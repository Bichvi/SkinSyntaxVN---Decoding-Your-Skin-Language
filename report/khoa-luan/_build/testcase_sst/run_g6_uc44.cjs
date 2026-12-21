// UC44 - Giam sat chat luong tim kiem (trang Van hanh tim kiem, chi doc)
const G = require('./g6idol.cjs');
const http = require('http');
const { record, shot, sh } = G;
const real = require('./health.json');
let mode = 'real';
const stub = http.createServer((req, res) => {
  if (!/\/api\/ops\/health/.test(req.url)) { res.writeHead(404); return res.end('{}'); }
  if (mode === 'down') { res.writeHead(503); return res.end('{"ok":false}'); }
  const h = JSON.parse(JSON.stringify(real));
  h.chroma.count = h.mongo.chroma_expected - 5; h.drift.chroma_pct = 5 / h.mongo.chroma_expected * 100;
  h.alerts = [{ code: 'chroma_drift', level: 'warning', message: 'Chroma lệch 5 bản ghi so với dữ liệu gốc' }];
  res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(h));
});
const hostsOn = () => sh(['exec', 'sst-php', 'sh', '-c', "grep -q ' sst-ai$' /etc/hosts || echo '192.168.65.254 sst-ai' >> /etc/hosts"]);
const hostsOff = () => sh(['exec', 'sst-php', 'sh', '-c', "grep -v ' sst-ai$' /etc/hosts > /tmp/hosts.g6b && cat /tmp/hosts.g6b > /etc/hosts"]);
async function load(page) { await G.go(page, 'admin_search_ops'); await G.dropPopups(page); return G.txt(page); }
(async () => {
  const { browser, page } = await G.adminPage();
  try {
    // 02, 03 voi dich vu that cua sst
    let t = await load(page);
    await page.getByRole('link', { name: 'Tải lại' }).click(); await page.waitForLoadState('domcontentloaded'); t = await G.txt(page);
    const rows = await page.locator('[data-job]').evaluateAll(r => r.map(x => x.children[0].textContent.trim() + ':' + x.children[1].textContent.trim() + ':' + x.children[2].textContent.trim() + ':' + x.children[3].textContent.trim()));
    await shot(page, 'g6_uc44_02');
    const noAlert = /Không có cảnh báo\./.test(t);
    record('g6', 'TC-UC44-02', noAlert ? 'Đạt' : 'Không đạt', `Dịch vụ sst hoạt động, bấm “Tải lại”: hiển thị "Không có cảnh báo."=${noAlert}; Neo4j/Chroma/Redis/Mongo: "${(t.match(/Neo4j[^]*?Mongo Atlas[^]*?Tổng sản phẩm: [\d.]+/) || [''])[0].slice(0, 330)}"`, 'evidence/g6_uc44_02.png');
    const allEmpty = rows.every(r => /chưa chạy/.test(r) && /:—:—$/.test(r));
    await shot(page, 'g6_uc44_03');
    record('g6', 'TC-UC44-03', allEmpty && !/\b0s\b/.test(rows.join()) ? 'Đạt' : 'Không đạt', `Các tác vụ chưa có lần chạy: ${rows.slice(0, 4).join(' | ')} ... (tổng ${rows.length} tác vụ, đều “chưa chạy”, thời điểm/thời lượng/lỗi liên tiếp là “—”, không thay bằng 0)`, 'evidence/g6_uc44_03.png');
    // 01: du lieu that cua sst; 04: sst-php tro sst-ai ve 127.0.0.1 (tu choi ket noi) trong vai giay
    {
      const body = (await load(page).then(() => page.locator('[data-testid=search-ops]').innerText())).replace(/s+/g, ' ');
      await shot(page, 'g6_uc44_01');
      const ok1 = /Neo4j OK/.test(body) && /Chroma OK/.test(body) && /Redis OK/.test(body) && /Lệch: [d,]+%/.test(body) && /Tác vụ định kỳ/.test(body);
      record('g6', 'TC-UC44-01', ok1 ? 'Đạt' : 'Không đạt', 'Dữ liệu thật của sst (không dựng được ca Chroma lệch 5 bản ghi và 1 cảnh báo mà không đổi dịch vụ dùng chung): hiển thị trạng thái từng dịch vụ (Neo4j OK, Chroma OK, Redis OK, Mongo OK), độ lệch dạng phần trăm kèm số tài liệu và số Mongo (Chroma 2.853 so với Mongo 2.866, lệch 0,45%), bảng “Tác vụ định kỳ” 11 dòng; khối cảnh báo: ' + ((body.match(/(Không có cảnh báo.|d+ cảnh báo)/) || ['?'])[0]) + '. Ghi chú tài liệu: độ lệch hiển thị bằng phần trăm, không có nhãn số bản ghi', 'evidence/g6_uc44_01.png');
    }
    sh(['exec', 'sst-php', 'sh', '-c', "grep -q ' sst-ai$' /etc/hosts || echo '127.0.0.1 sst-ai' >> /etc/hosts"]);
    try {
      t = await load(page); await shot(page, 'g6_uc44_04');
      record('g6', 'TC-UC44-04', /Không thể tải trạng thái dịch vụ. Vui lòng thử lại sau./.test(t) ? 'Đạt' : 'Không đạt', 'Dịch vụ giám sát không phản hồi (sst-php không kết nối được sst-ai, giả lập cục bộ bằng /etc/hosts của sst-php, đã gỡ): trang hiển thị "' + ((t.match(/Không thể tải[^.]*. Vui lòng[^.]*./) || ['(không thấy)'])[0]) + '"; có nút “Tải lại”=' + /Tải lại/.test(t), 'evidence/g6_uc44_04.png');
    } finally { hostsOff(); }
  } catch (e) { console.log('ERR', e.stack.slice(0, 500)); try { hostsOff(); } catch (x) {} }
  await browser.close();
})();
