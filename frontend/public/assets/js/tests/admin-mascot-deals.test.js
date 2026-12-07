'use strict';
// Unit tests for the pure helpers of the admin "Deal livestream" panel.
// Run: node --test frontend/public/assets/js/tests/admin-mascot-deals.test.js
const test = require('node:test');
const assert = require('node:assert/strict');
const { _test } = require('../admin-mascot-deals.js');

const {
  lowestSpoken, spokenNote, programNote, formatVnd, rowModel, readForm, shouldPoll, rowHtml,
} = _test;

test('lowestSpoken picks the smallest known price', () => {
  assert.equal(lowestSpoken({ regular: 200000, flash: 150000 }), 150000);
  assert.equal(lowestSpoken({ regular: 200000 }), 200000);
  assert.equal(lowestSpoken({}), null);
  assert.equal(lowestSpoken(null), null);
  assert.equal(lowestSpoken({ regular: 'x', flash: 0 }), null);
});

test('spokenNote warns in yellow when gia_live differs from the lowest spoken price', () => {
  const note = spokenNote(120000, { regular: 200000, flash: 150000 });
  assert.equal(note.level, 'warn');
  assert.equal(note.warning, 'Syna có thể đọc giá khác với giá live, khách sẽ thấy hai giá');
  assert.match(note.info, /Giá Syna có thể nhắc trong video/);
  assert.match(note.info, /150\.000/);
});

test('spokenNote has no warning when gia_live equals the lowest spoken price', () => {
  const note = spokenNote(150000, { regular: 200000, flash: 150000 });
  assert.equal(note.level, 'info');
  assert.equal(note.warning, '');
});

test('spokenNote says the video mentions no price when there is no data', () => {
  const note = spokenNote(120000, {});
  assert.equal(note.level, 'none');
  assert.equal(note.info, 'Video không nhắc giá');
  assert.equal(note.warning, '');
});

test('spokenNote does not warn while gia_live is still empty', () => {
  const note = spokenNote(0, { regular: 200000 });
  assert.equal(note.warning, '');
  assert.match(note.info, /200\.000/);
});

test('programNote explains a campaign without a timeline', () => {
  assert.equal(programNote(false), 'Chiến dịch này không có dòng thời gian, deal mở suốt phiên');
  assert.equal(programNote(true), '');
});

test('formatVnd groups thousands with dots', () => {
  assert.equal(formatVnd(1234567), '1.234.567 đ');
  assert.equal(formatVnd(0), '0 đ');
});

test('rowModel defaults the per-guest limit to 2 and active to true for a new deal', () => {
  const model = rowModel({ product_id: 'P1', ten: 'A', gia_ban: 200000, ton_kho: 5, spoken_prices: {}, deal: null, sold: 0, held: 0 });
  assert.equal(model.gioi_han_moi_khach, 2);
  assert.equal(model.active, true);
  assert.equal(model.gia_live, '');
  assert.equal(model.so_suat, '');
  assert.equal(model.so_phut_mo, '');
});

test('rowModel keeps the stored deal values', () => {
  const model = rowModel({
    product_id: 'P1', ten: 'A', gia_ban: 200000, ton_kho: 5, spoken_prices: {}, sold: 2, held: 1,
    deal: { gia_live: 150000, so_suat: 10, gioi_han_moi_khach: 3, so_phut_mo: 45, active: false },
  });
  assert.deepEqual([model.gia_live, model.so_suat, model.gioi_han_moi_khach, model.so_phut_mo, model.active], [150000, 10, 3, 45, false]);
  assert.equal(model.sold, 2);
  assert.equal(model.held, 1);
});

test('readForm turns raw field strings into the POST payload', () => {
  const payload = readForm({ gia_live: ' 150000 ', so_suat: '10', gioi_han_moi_khach: '', so_phut_mo: '30', active: true });
  assert.deepEqual(payload, { gia_live: 150000, so_suat: 10, gioi_han_moi_khach: 2, so_phut_mo: 30, active: true });
});

test('readForm keeps blank required fields as null so the server reports them', () => {
  const payload = readForm({ gia_live: '', so_suat: 'abc', gioi_han_moi_khach: '4', so_phut_mo: '', active: false });
  assert.equal(payload.gia_live, null);
  assert.equal(payload.so_suat, null);
  assert.equal(payload.gioi_han_moi_khach, 4);
  assert.equal(payload.so_phut_mo, null);
  assert.equal(payload.active, false);
});

test('shouldPoll only while the campaign is LIVE', () => {
  assert.equal(shouldPoll('LIVE'), true);
  assert.equal(shouldPoll('live'), true);
  assert.equal(shouldPoll('SCHEDULED'), false);
  assert.equal(shouldPoll(''), false);
});

test('rowHtml escapes product names and shows sold and held', () => {
  const html = rowHtml(rowModel({
    product_id: 'P<1>', ten: '<img src=x onerror=1>', gia_ban: 200000, ton_kho: null, spoken_prices: { flash: 100000 },
    deal: { gia_live: 150000, so_suat: 10, gioi_han_moi_khach: 2, so_phut_mo: 30, active: true }, sold: 4, held: 2,
  }));
  assert.ok(!html.includes('<img src=x'));
  assert.match(html, /&lt;img/);
  assert.match(html, /Đã bán/);
  assert.match(html, /Syna có thể đọc giá khác với giá live, khách sẽ thấy hai giá/);
});
