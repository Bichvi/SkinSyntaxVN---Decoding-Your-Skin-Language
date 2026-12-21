'use strict';
// Unit tests for the pure helpers of the admin "Phát lại livestream" panel.
// Run: node --test frontend/public/assets/js/tests/admin-syna-rerun.test.js
const test = require('node:test');
const assert = require('node:assert/strict');
const { _test } = require('../admin-syna-rerun.js');

const { formatRemaining, panelModel, listHtml, activeHtml, remainingFor, isStale } = _test;

test('formatRemaining renders mm:ss, clamps negatives, uses h:mm:ss from one hour', () => {
  assert.equal(formatRemaining(0), '00:00');
  assert.equal(formatRemaining(65), '01:05');
  assert.equal(formatRemaining(-3), '00:00');
  assert.equal(formatRemaining(3599), '59:59');
  assert.equal(formatRemaining(3600), '1:00:00');
  assert.equal(formatRemaining(3725), '1:02:05');
  assert.equal(formatRemaining(NaN), '00:00');
});

test('panelModel is active when a rerun is running', () => {
  const m = panelModel({ now: 100, active: { rerun_id: 'r1', campaign_id: 'c1', name: 'A', ends_at_ts: 160 }, campaigns: [] });
  assert.equal(m.mode, 'active');
  assert.equal(m.active.rerun_id, 'r1');
});

test('panelModel is idle when nothing runs but campaigns can be replayed', () => {
  const m = panelModel({ now: 100, active: null, campaigns: [{ id: 'c1', name: 'A', completed_at_ts: 50 }] });
  assert.equal(m.mode, 'idle');
  assert.equal(m.campaigns.length, 1);
});

test('panelModel is empty when there is nothing to replay', () => {
  assert.equal(panelModel({ now: 1, active: null, campaigns: [] }).mode, 'empty');
  assert.equal(panelModel(null).mode, 'empty');
  assert.equal(panelModel({}).mode, 'empty');
});

test('remainingFor counts from the server clock offset', () => {
  // server now=1000, client Date.now()=5000s at fetch; later client 5010s => server 1010
  assert.equal(remainingFor(1060, 1000, 5000, 5010), 50);
  assert.equal(remainingFor(1060, 1000, 5000, 5100), 0);
});

test('listHtml escapes campaign names and carries the campaign id', () => {
  const html = listHtml([{ id: 'abc123', name: '<b>x</b>', completed_at_ts: 0 }]);
  assert.ok(!html.includes('<b>x</b>'));
  assert.match(html, /&lt;b&gt;x&lt;\/b&gt;/);
  assert.match(html, /data-rerun-start="abc123"/);
  assert.match(html, /Phát lại livestream/);
});

test('activeHtml shows the name escaped, the customer link and the end button', () => {
  const html = activeHtml({ rerun_id: 'r1', campaign_id: 'c1', name: '<i>n</i>', ends_at_ts: 10 }, 125);
  assert.ok(!html.includes('<i>n</i>'));
  assert.match(html, /Đang phát lại · còn 02:05/);
  assert.match(html, /index\.php\?r=live&amp;view=syna|index\.php\?r=live&view=syna/);
  assert.match(html, /target="_blank"/);
  assert.match(html, /data-rerun-stop="r1"/);
});

test('isStale discards a response captured before a newer start/stop action', () => {
  assert.equal(isStale(3, 3), false);
  assert.equal(isStale(3, 4), true);
  assert.equal(isStale(0, 1), true);
});
