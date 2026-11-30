'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

const base = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:18082');
const liveId = process.env.E2E_LIVE_ID || '';
const out = path.resolve(process.env.E2E_OUTPUT_DIR || path.join(__dirname, '../output/live-product-preview'));

async function run() {
    if (!['127.0.0.1', 'localhost'].includes(base.hostname) || process.env.E2E_LIVE_FIXTURE !== '1') {
        throw new Error('This test only runs against the isolated loopback fixture.');
    }
    assert.match(liveId, /^\d+$/, 'E2E_LIVE_ID is required');
    fs.mkdirSync(out, {recursive: true});
    const browser = await chromium.launch({channel: process.env.E2E_CHANNEL || 'chrome'});
    try {
        const context = await browser.newContext({serviceWorkers: 'block', viewport: {width: 1280, height: 900}});
        const index = new URL('/index.php', base);
        index.search = new URLSearchParams({r: 'xulydangnhap'});
        const login = await context.request.post(index.href, {
            form: {email: 'customer1@live.skinsyntax.test', mat_khau: 'Live-fixture-only-27!'},
        });
        assert.ok(login.status() < 400, 'fixture login failed');

        const page = await context.newPage();
        await page.route('**/*', route => {
            const target = new URL(route.request().url());
            return target.origin === base.origin ? route.continue() : route.abort();
        });
        index.search = new URLSearchParams({r: 'live', id: liveId});
        const response = await page.goto(index.href, {waitUntil: 'domcontentloaded'});
        assert.equal(response.status(), 200);
        await page.locator('#btnLiveDeals').waitFor({state: 'visible'});
        assert.equal(await page.locator('#livePinnedOverlay').isVisible(), true, 'pinned product overlay is visible');
        await page.locator('#btnLiveDeals').click();

        const rows = page.locator('#liveDealsList .ss-deal');
        assert.equal(await rows.count(), 2, 'pinned and session deal are both rendered');
        const first = rows.first();
        await first.hover();
        await page.waitForTimeout(2300);
        await first.locator('.ss-deal__meta').click();
        assert.equal(await first.evaluate(node => node.classList.contains('is-preview-ready')), true);
        await page.locator('#liveProductModal').waitFor({state: 'visible'});
        assert.match(await page.locator('#liveProductModalName').innerText(), /Sản phẩm thử nghiệm 901/);
        await page.screenshot({path: path.join(out, 'live-product-preview.png'), fullPage: true});
        console.log('PASS pinned and session products render; 2.2s hover primes an immediate row-click modal');
    } finally {
        await browser.close();
    }
}

run().catch(error => {
    console.error('FAIL', error.message.split('\n')[0]);
    process.exitCode = 1;
});
