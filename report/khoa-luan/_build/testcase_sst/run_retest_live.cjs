// Chay lai TC-UC41.4-01, TC-UC41.4-05, TC-UC08-01 voi LiveKit server THAT chay cuc bo (sst-livekit), camera/micro gia cua Chrome.
const X = require('./rtlive.cjs');
const { rec, mongo, q, shot, sh } = X;
const TAG = '(dịch vụ ngoài giả lập cục bộ: LiveKit server thật chạy cục bộ sst-livekit, camera/micro giả của Chrome) ';
const J = JSON.stringify;
const phpLog = (grep) => { try { return sh(['logs', '--tail', '80', 'sst-php']).concat(sh(['logs', '--tail', '0', 'sst-php'])).toString(); } catch (e) { return (e.stdout || '') + (e.stderr || ''); } };
function trackLog(ma) { let out = ''; try { const r = require('node:child_process').spawnSync('docker', ['logs', '--tail', '300', 'sst-php'], { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }); out = (r.stdout || '') + (r.stderr || ''); } catch (e) {} return out.split('\n').filter((l) => l.includes('live_id=' + ma) && /(track_probe_result|publish_confirm|token_issued)/.test(l)).map((l) => l.replace(/^.*\[SkinSyntax Live\] /, '')).slice(-6); }
const viewInfo = (page) => page.evaluate(() => {
  const m = document.getElementById('ssLivePage');
  const T = (s) => [...document.querySelectorAll(s)].map((e) => e.innerText.replace(/\s+/g, ' ').trim()).filter(Boolean).slice(0, 4);
  const vids = [...document.querySelectorAll('video')].map((v) => ({ w: v.videoWidth, h: v.videoHeight, t: +v.currentTime.toFixed(2), paused: v.paused, ready: v.readyState }));
  return { st: m && m.dataset.liveStatus, badge: T('.ss-badge'), wait: T('#liveWaitingMessage, .ss-player__empty'), vids, chatInput: !!document.querySelector('#liveChatInput, textarea, input[name=message], [id*=hatInput]'), chatText: T('.ss-chat, #liveChat').join(' ').slice(0, 160), body: document.body.innerText.replace(/\s+/g, ' ') };
});
(async () => {
  X.flush();
  // ============ Phien A: TC-UC41.4-01 va TC-UC08-01 ============
  X.mkLive(971001, 'RT Chăm sóc da mùa hè');
  const A = await X.adminStudio(971001);
  const before = await X.studioState(A.page); const dbBefore = X.live(971001);
  await shot(A.page, 'retest_uc41_4_01_before');
  await A.page.click('#btnGoLive');
  await A.page.waitForFunction(() => document.getElementById('btnGoLive').style.display === 'none' || !!(document.getElementById('studioAlertText') || {}).textContent, null, { timeout: 40000 }).catch(() => {});
  await A.page.waitForTimeout(2500);
  const after = await X.studioState(A.page); const dbAfter = X.live(971001);
  await shot(A.page, 'retest_uc41_4_01');
  // nguoi xem (khach vang lai) trong context khac
  const V = await X.openX({ args: X.ARGS });
  await V.page.goto(X.BASE + '/index.php?r=live', { waitUntil: 'domcontentloaded', timeout: 90000 }); await V.page.waitForTimeout(3500);
  const filt = await V.page.evaluate(() => { const b = [...document.querySelectorAll('[data-session-filter]')].find((x) => /Đang phát/.test(x.textContent)); if (!b) return null; b.click(); return [...document.querySelectorAll('.ss-session')].filter((a) => !a.hidden && a.offsetParent).map((a) => a.dataset.status + '|' + (a.querySelector('strong') || {}).textContent.trim().slice(0, 40)); });
  await shot(V.page, 'retest_uc08_01_list');
  await V.page.goto(X.BASE + '/index.php?r=live&id=971001', { waitUntil: 'domcontentloaded', timeout: 90000 });
  await V.page.waitForTimeout(12000);
  const vi = await viewInfo(V.page);
  await V.page.waitForTimeout(2500);
  const vi2 = await viewInfo(V.page);
  await shot(V.page, 'retest_uc08_01');
  const playing = vi2.vids.some((v) => v.w > 0 && v.t > vi.vids.reduce((a, v2) => Math.max(a, v2.t), 0) - 0.01 && !v.paused) && vi2.vids.some((v) => v.w > 0);
  const price = /99\.000/.test(vi2.body), pin = /Megaduo/.test(vi2.body);
  const dbV = X.live(971001);
  // 41.4-01 ket qua
  const ok0101 = dbAfter.trang_thai === 'live' && dbAfter.stream_state === 'live' && after.liveTag === 'hiện' && /Đang phát/.test(vi2.badge.join(' ') + vi2.body.slice(0, 2000));
  rec('TC-UC41.4-01', ok0101 ? 'Đạt' : 'Không đạt', TAG + `Quản trị viên mở Live Studio phiên #971001 (CSDL trước: trang_thai=${dbBefore.trang_thai}, stream_state=${dbBefore.stream_state}; giao diện trước: nút Bắt đầu phát=${before.btnGoLive}, nhãn phát=${before.liveTag}, "${before.chatLiveStatus}", "${before.txtRecording}"). Bấm “Bắt đầu phát trực tiếp” với camera/micro giả (trình duyệt xuất bản video+audio lên LiveKit thật). Sau đó giao diện: nút Bắt đầu phát=${after.btnGoLive}, Tạm dừng=${after.btnPause}, Kết thúc=${after.btnEnd}, nhãn trực tiếp=${after.liveTag}, trạng thái chat="${after.chatLiveStatus}", kết nối="${after.txtConnection}", ghi hình="${after.txtRecording}", cảnh báo="${after.alert || 'không'}". CSDL sau: trang_thai=${dbAfter.trang_thai}, stream_state=${dbAfter.stream_state}, stream_source=${dbAfter.stream_source}, recording_status=${dbAfter.recording_status} (phiên không bật tu_dong_recording nên không bắt đầu ghi hình). Nhật ký máy chủ: ${J(trackLog(971001))}. Phía người xem: nhãn trên phòng xem=${J(vi2.badge)}, data-live-status=${vi2.st}.`, 'evidence/retest_uc41_4_01.png');
  const ok0801 = vi2.st === 'live' && playing && pin && price && vi2.chatInput && (filt || []).some((x) => /RT Chăm sóc da/.test(x));
  rec('TC-UC08-01', ok0801 ? 'Đạt' : 'Không đạt', TAG + `Phiên #971001 “RT Chăm sóc da mùa hè” đang được quản trị viên phát thật (context trình duyệt khác giữ phát). Khách vãng lai (chưa đăng nhập) mở danh sách live, lọc “Đang phát”: ${J(filt)}. Mở phòng xem: data-live-status=${vi2.st}, nhãn=${J(vi2.badge)}; thẻ video=${J(vi2.vids)} (đo lại sau 2,5 giây: currentTime tăng=${playing}); sản phẩm ghim “Megaduo” hiện=${pin}; giá ưu đãi 99.000 hiện=${price}; khung bình luận có ô nhập=${vi2.chatInput} (${vi2.chatText}). CSDL: trang_thai=${dbV.trang_thai}, stream_state=${dbV.stream_state}.`, 'evidence/retest_uc08_01.png');
  await V.browser.close();
  // ket thuc phien A de don dep
  await A.page.evaluate(() => { window.confirm = () => true; }); await A.page.click('#btnEndLive').catch(() => {}); await A.page.waitForTimeout(3000);
  await A.browser.close();

  // ============ Phien B: TC-UC41.4-05 ============
  X.mkLive(971002, 'RT Phiên không có luồng hình');
  const B = await X.adminStudio(971002);
  await B.page.route('**/index.php?r=api_live_stream_state*', async (route) => {
    const body = route.request().postData() || '';
    if (/state=live/.test(body)) {
      // Thu hoi luong hinh khoi LiveKit truoc khi may chu kiem tra (LiveKit that khong con video track nao)
      await B.page.evaluate(async () => { for (const p of [...room.localParticipant.videoTrackPublications.values()]) { await room.localParticipant.unpublishTrack(p.track); } });
      await new Promise((r) => setTimeout(r, 500));
    }
    await route.continue();
  });
  const b0 = X.live(971002);
  await B.page.click('#btnGoLive');
  await B.page.waitForFunction(() => !!(document.getElementById('studioAlertText') || {}).textContent, null, { timeout: 40000 }).catch(() => {});
  await B.page.waitForTimeout(1500);
  const bs = await X.studioState(B.page); const b1 = X.live(971002);
  await shot(B.page, 'retest_uc41_4_05');
  const okB = /LiveKit chưa xác nhận luồng hình ảnh đang phát\./.test(bs.alert || '') && b1.trang_thai === b0.trang_thai && b1.stream_state === b0.stream_state;
  rec('TC-UC41.4-05', okB ? 'Đạt' : 'Không đạt', TAG + `Phiên #971002 đang chờ (CSDL trước: trang_thai=${b0.trang_thai}, stream_state=${b0.stream_state}). Trong lúc bấm “Bắt đầu phát trực tiếp”, trình duyệt kết nối LiveKit thật nhưng bị thu hồi luồng hình (unpublishTrack video) trước khi máy chủ kiểm tra, nên LiveKit không có video track nào. Thông báo trên Studio: "${bs.alert}"; nút Bắt đầu phát hiện lại=${bs.btnGoLive}, nhãn trực tiếp=${bs.liveTag}; CSDL sau: trang_thai=${b1.trang_thai}, stream_state=${b1.stream_state} (giữ nguyên). Nhật ký máy chủ: ${J(trackLog(971002))}.`, 'evidence/retest_uc41_4_05.png');
  await B.browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
