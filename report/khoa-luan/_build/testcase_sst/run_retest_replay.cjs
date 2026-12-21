// Chay lai TC-UC08-03: phien da ket thuc co ban ghi (tep mp4 cuc bo do ffmpeg tao, dat dung duong dan ma nguon doc).
const X = require('./rtlive.cjs');
const { rec, mongo, shot } = X;
const J = JSON.stringify;
(async () => {
  X.flush();
  const size = 95627;
  X.mkLive(971003, 'RT Xem lại có bản ghi', { trang_thai: 'replay_ready', stream_state: 'offline', recording_status: 'replay_ready', recording_storage: 'local', recording_file_path: 'uploads/live_recordings/rt_replay_971003.mp4', url_ban_ghi: '/uploads/live_recordings/rt_replay_971003.mp4', recording_mime: 'video/mp4', recording_size: size, recording_error: '' });
  const V = await X.openX({ args: X.ARGS });
  const { page } = V;
  const reqs = []; page.on('response', (r) => { if (/api_live_recording|rt_replay/.test(r.url())) reqs.push(r.status() + ' ' + r.url().replace(/(sig|exp)=[^&]+/g, '$1=***').replace(/.*index\.php/, 'index.php').slice(0, 90)); });
  await page.goto(X.BASE + '/index.php?r=live', { waitUntil: 'domcontentloaded', timeout: 90000 }); await page.waitForTimeout(3000);
  const filt = await page.evaluate(() => { const b = [...document.querySelectorAll('[data-session-filter]')].find((x) => /Xem lại/.test(x.textContent)); if (!b) return null; b.click(); return [...document.querySelectorAll('.ss-session')].filter((a) => !a.hidden && a.offsetParent).map((a) => a.dataset.status + '|' + (a.querySelector('strong') || {}).textContent.trim().slice(0, 40)); });
  await shot(page, 'retest_uc08_03_list');
  await page.goto(X.BASE + '/index.php?r=live&id=971003', { waitUntil: 'domcontentloaded', timeout: 90000 }); await page.waitForTimeout(6000);
  const info = () => page.evaluate(() => {
    const m = document.getElementById('ssLivePage');
    const T = (s) => [...document.querySelectorAll(s)].map((e) => e.innerText.replace(/\s+/g, ' ').trim()).filter(Boolean).slice(0, 4);
    const vids = [...document.querySelectorAll('video')].map((v) => ({ src: (v.currentSrc || v.src || '').replace(/(sig|exp)=[^&]+/g, '$1=***').replace(/^.*index\.php/, 'index.php').slice(0, 80), w: v.videoWidth, d: +v.duration.toFixed(2) || 0, t: +v.currentTime.toFixed(2), paused: v.paused, ready: v.readyState, err: v.error && v.error.code }));
    return { st: m && m.dataset.liveStatus, badge: T('.ss-badge'), wait: T('#liveWaitingMessage, .ss-player__empty'), vids, body: document.body.innerText.replace(/\s+/g, ' ') };
  });
  const i1 = await info();
  // bam phat neu co nut
  const clicked = 'gọi phát trên thẻ video bản ghi';
  await page.evaluate(() => { const v = [...document.querySelectorAll('video')].find((x) => /api_live_recording/.test(x.currentSrc || x.src || '')); if (v) { v.muted = true; v.play().catch(() => {}); } });
  await page.waitForTimeout(4000);
  const i2 = await info();
  await shot(page, 'retest_uc08_03');
  const unavailable = /Bản ghi không khả dụng/.test(i2.body);
  const ok = i2.st === 'replay_ready' && /XEM LẠI|Xem lại/i.test(i2.badge.join(' ')) && !unavailable && i2.vids.some((v) => v.w > 0 && v.d > 0 && v.t > 0);
  rec('TC-UC08-03', ok ? 'Đạt' : 'Không đạt', `(bản ghi là tệp mp4 cục bộ 6 giây do ffmpeg tạo, đặt tại public/uploads/live_recordings/rt_replay_971003.mp4 trong volume uploads của sst; hệ thống không tự ghi được trong môi trường thử vì không có R2/Egress; CSDL: recording_status=replay_ready, recording_storage=local, recording_file_path, ${size} byte, video/mp4) Phiên #971003 “RT Xem lại có bản ghi” (CSDL: ${J(X.live(971003))}). Khách vãng lai lọc “Xem lại” trong danh sách: ${J(filt)}. Mở phòng: data-live-status=${i2.st}, nhãn=${J(i2.badge)}, thông báo vùng phát=${J(i2.wait)}, có chữ “Bản ghi không khả dụng”=${unavailable}; thẻ video=${J(i2.vids)} (trước khi phát: ${J(i1.vids)}; thao tác=${clicked}, đợi 4 giây); yêu cầu mạng bản ghi: ${J(reqs.slice(0, 4))}.`, 'evidence/retest_uc08_03.png');
  await V.browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
