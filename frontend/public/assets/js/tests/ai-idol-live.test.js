'use strict';
// Unit tests for the pure AI Idol live logic. Run: node --test "frontend/public/assets/js/tests/**/*.test.js"
const test = require('node:test');
const assert = require('node:assert/strict');
const { livePosition } = require('../ai-idol-live.js');

test('livePosition returns the offset inside the first loop', () => {
  assert.equal(livePosition(1030, 1000, 120), 30);
});

test('livePosition wraps once the video has looped', () => {
  assert.equal(livePosition(1000 + 120 * 3 + 45, 1000, 120), 45);
  assert.equal(livePosition(1120, 1000, 120), 0);
});

test('livePosition before the start is never negative', () => {
  assert.equal(livePosition(900, 1000, 120), 0);
});

test('livePosition with zero or invalid duration is 0', () => {
  assert.equal(livePosition(1500, 1000, 0), 0);
  assert.equal(livePosition(1500, 1000, -5), 0);
  assert.equal(livePosition(1500, 1000, NaN), 0);
});

test('fullscreenLabel toggles between enter and exit labels', () => {
  const { fullscreenLabel } = require('../ai-idol-live.js');
  assert.equal(fullscreenLabel(false), 'Phóng to');
  assert.equal(fullscreenLabel(true), 'Thu nhỏ');
});

// ---- Mascot live deals (Task 8) ----
const T = require('../ai-idol-live.js')._test;
const deal = (o) => Object.assign({ product_id: 'SP1', gia_live: 90000, gia_goc: 150000, so_suat: 10, sold: 3, held: 2, remaining: 5, open: true, upcoming: false, closes_in: 300, gioi_han_moi_khach: 2 }, o || {});

test('_test is exposed for pure helpers', () => {
  assert.equal(typeof T, 'object');
});

test('pinnedDeal picks the deal of current_product, else null', () => {
  const state = { current_product: 'SP2', deals: [deal({ product_id: 'SP1' }), deal({ product_id: 'SP2', so_suat: 5 })] };
  assert.equal(T.pinnedDeal(state).product_id, 'SP2');
  assert.equal(T.pinnedDeal({ current_product: 'SPX', deals: state.deals }), null);
  assert.equal(T.pinnedDeal({ current_product: null, deals: state.deals }), null);
  assert.equal(T.pinnedDeal(null), null);
});

test('soldLabel and remainingLabel use the spec wording', () => {
  assert.equal(T.soldLabel(deal()), 'Đã bán 3/10');
  assert.equal(T.remainingLabel(deal({ remaining: 5 })), 'còn 5 suất');
  assert.equal(T.remainingLabel(deal({ remaining: 0 })), 'Hết suất');
});

test('formatCountdown renders mm:ss and clamps negatives', () => {
  assert.equal(T.formatCountdown(600), '10:00');
  assert.equal(T.formatCountdown(65), '01:05');
  assert.equal(T.formatCountdown(9.2), '00:10');
  assert.equal(T.formatCountdown(-4), '00:00');
  assert.equal(T.formatCountdown('x'), '00:00');
});

test('maxQty is min(limit left, remaining) and never negative', () => {
  assert.equal(T.maxQty(deal({ gioi_han_moi_khach: 2, remaining: 5 }), 0), 2);
  assert.equal(T.maxQty(deal({ gioi_han_moi_khach: 2, remaining: 1 }), 0), 1);
  assert.equal(T.maxQty(deal({ gioi_han_moi_khach: 2, remaining: 5 }), 1), 1);
  assert.equal(T.maxQty(deal({ gioi_han_moi_khach: 2, remaining: 5 }), 2), 0);
  assert.equal(T.maxQty(deal({ remaining: 0 }), 0), 0);
});

test('dealMode: open, soldout, or normal when closed or upcoming', () => {
  assert.equal(T.dealMode(deal()), 'open');
  assert.equal(T.dealMode(deal({ remaining: 0 })), 'soldout');
  assert.equal(T.dealMode(deal({ open: false })), 'normal');
  assert.equal(T.dealMode(deal({ open: false, upcoming: true })), 'normal');
  assert.equal(T.dealMode(null), 'normal');
  // Server reports open=false once slots run out; sold_out keeps the "Hết suất" state visible.
  assert.equal(T.dealMode(deal({ open: false, remaining: 0, sold_out: true })), 'soldout');
});

test('clock offset syncs to server now and serverNow follows it', () => {
  const off = T.clockOffset(2000, 1990000);
  assert.equal(T.serverNow(1995000, off), 2005);
  assert.equal(T.clockOffset(NaN, 5), 0);
});

test('holdSecondsLeft counts down from the sync point', () => {
  assert.equal(T.holdSecondsLeft({ expires_in: 600 }, 100, 130), 570);
  assert.equal(T.holdSecondsLeft({ expires_in: 10 }, 100, 200), 0);
  assert.equal(T.holdSecondsLeft(null, 100, 130), 0);
});

test('loginUrl sends guests to dangnhap with the live page as return target', () => {
  const url = T.loginUrl('http://localhost/CNM/index.php?r=live&view=syna#aiIdolLive');
  assert.ok(url.startsWith('index.php?r=dangnhap&return='));
  assert.equal(decodeURIComponent(url.split('return=')[1]), 'index.php?r=live&view=syna');
});

test('holdOutcome maps API responses to UI actions', () => {
  assert.deepEqual(T.holdOutcome(401, { ok: false, code: 'unauthorized' }, 'cart'), { action: 'login' });
  assert.equal(T.holdOutcome(200, { ok: true, expires_in: 600, checkout_url: 'u' }, 'buy_now').action, 'checkout');
  assert.equal(T.holdOutcome(200, { ok: true, expires_in: 600, checkout_url: 'u' }, 'buy_now').url, 'u');
  const cart = T.holdOutcome(200, { ok: true, expires_in: 600 }, 'cart');
  assert.equal(cart.action, 'notice');
  assert.equal(cart.message, 'Đã giữ suất, còn 10:00 để thanh toán');
  assert.deepEqual(T.holdOutcome(409, { ok: false, code: 'sold_out', message: 'Hết suất' }, 'cart'), { action: 'error', message: 'Hết suất' });
});
