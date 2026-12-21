// Ham dung chung cho cac ca LiveKit (phien live that voi LiveKit server cuc bo).
const R = require('./rtlib.cjs');
const { mongo, q } = R;
const ARGS = ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--host-resolver-rules=MAP sst-livekit 127.0.0.1', '--disable-features=WebRtcHideLocalIpsWithMdns', '--autoplay-policy=no-user-gesture-required'];
/** Tao phien live thu bang cach sao chep phien #25 trong du lieu goc. */
function mkLive(ma, title, extra = {}) {
  const set = JSON.stringify({
    ma_phong: ma, tieu_de: title, streamer: 'RT Streamer', trang_thai: 'scheduled', stream_state: 'offline', stream_last_seen: null,
    ma_san_pham_ghim: '112', gia_uu_dai_live: 99000, server_livekit_url: 'ws://sst-livekit:7880', tu_dong_recording: false,
    recording_status: 'not_started', recording_storage: '', recording_file_path: '', url_ban_ghi: '', active_voucher: null,
    khung_gio_bat_dau: '2026-12-05T08:00', khung_gio_ket_thuc: '2026-12-05T23:00', luot_xem: 0, ...extra,
  });
  return mongo(`(function(){db.phien_live.deleteMany({ma_phong:${ma}});const b=db.phien_live.findOne({ma_phong:25});delete b._id;Object.assign(b,${set});db.phien_live.insertOne(b);return b.ma_phong})()`);
}
const live = (ma) => mongo(`db.phien_live.findOne({ma_phong:${ma}},{trang_thai:1,stream_state:1,stream_source:1,stream_last_seen:1,recording_status:1,recording_error:1,_id:0})`);
async function adminStudio(ma, opts = {}) {
  const s = await R.openX({ args: ARGS, ctxOpts: { permissions: ['camera', 'microphone'] } });
  await R.login(s.page, 'admin.rt@example.com');
  await R.go(s.page, 'live_studio', `&id=${ma}`); await s.page.waitForTimeout(3500); await R.dropPopups(s.page);
  return s;
}
const studioState = (page) => page.evaluate(() => {
  const vis = (id) => { const e = document.getElementById(id); return e ? (getComputedStyle(e).display !== 'none' ? 'hiện' : 'ẩn') : 'không có'; };
  const t = (id) => { const e = document.getElementById(id); return e ? e.textContent.replace(/\s+/g, ' ').trim() : null; };
  return { btnGoLive: vis('btnGoLive'), btnPause: vis('btnPauseLive'), btnEnd: vis('btnEndLive'), liveTag: vis('studioLiveTag'), previewTag: vis('studioPreviewTag'), chatLiveStatus: t('chatLiveStatus'), txtConnection: t('txtConnection'), txtRecording: t('txtRecording'), alert: t('studioAlertText'), alertShown: (document.getElementById('studioAlertBox') || {}).style ? document.getElementById('studioAlertBox').style.display : null };
});
module.exports = { ...R, ARGS, mkLive, live, adminStudio, studioState };
