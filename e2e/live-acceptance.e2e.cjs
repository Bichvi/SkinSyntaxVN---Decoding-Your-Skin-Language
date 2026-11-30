'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

const base = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:18081');
const cloud = process.env.E2E_LIVE_ENABLE_CLOUD === '1';
const recordToCloud = cloud && process.env.E2E_LIVE_RECORDING !== '0';
const browserRecording = recordToCloud && process.env.E2E_LIVE_RECORDING === 'browser';
const evidence = path.resolve(process.env.E2E_LIVE_EVIDENCE_DIR || path.join(__dirname, '../docs/thesis/livestream/evidence'));
const password = 'Live-fixture-only-27!';
const results = [];
const record = (step, data = {}) => {
    results.push({status: 'PASS', step, ...data});
    console.log(JSON.stringify(results.at(-1)));
};
function url(route, fields = {}) {
    const target = new URL('/index.php', base);
    target.search = new URLSearchParams({r: route, ...fields});
    return target.href;
}
async function post(context, route, form) {
    return context.request.post(url(route), {form, maxRedirects: 0, timeout: 20000});
}
async function json(context, route, fields) {
    const response = await context.request.get(url(route, fields), {timeout: 15000});
    return response.json();
}
async function waitFor(check, timeout = 40000) {
    const end = Date.now() + timeout;
    while (Date.now() < end) {
        const value = await check();
        if (value) return value;
        await new Promise(resolve => setTimeout(resolve, 750));
    }
    throw new Error('Timed out waiting for the expected application state');
}
async function create(context, form, cover) {
    const response = cover
        ? await context.request.post(url('admin_live_create'), {multipart: {...form, thumbnail_file: cover}, maxRedirects: 0})
        : await post(context, 'admin_live_create', form);
    assert.equal(response.status(), 302);
    const location = new URL(response.headers().location, base);
    assert.equal(location.searchParams.get('r'), 'live_studio', 'Creation must open the new Studio');
    return location.searchParams.get('id');
}
async function mediaBytes(page) {
    return page.evaluate(async () => {
        const totals = {audio: 0, video: 0};
        for (const connection of window.liveTestConnections) {
            const stats = await connection.getStats();
            for (const stat of stats.values()) {
                if (stat.type === 'inbound-rtp' && Object.hasOwn(totals, stat.kind)) {
                    totals[stat.kind] += stat.bytesReceived || 0;
                }
            }
        }
        return totals;
    });
}

async function run() {
    if (!['127.0.0.1', 'localhost'].includes(base.hostname) || process.env.E2E_LIVE_FIXTURE !== '1') {
        throw new Error('The acceptance runner requires an isolated loopback fixture server.');
    }
    fs.mkdirSync(evidence, {recursive: true});
    const browser = await chromium.launch({
        channel: process.env.E2E_CHANNEL || 'chrome',
        args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--autoplay-policy=no-user-gesture-required'],
    });
    let host, csrf, id, onAir = false;
    let stage = 'Sign in with isolated browser profiles';
    try {
        const contexts = {};
        for (const name of ['admin', 'host', 'assistant', 'other', 'customer1', 'customer2']) {
            const context = await browser.newContext({serviceWorkers: 'block', viewport: {width: 1280, height: 850}});
            await context.route('**/*', route => {
                const request = new URL(route.request().url());
                const livekitSdk = request.hostname === 'cdn.jsdelivr.net' && request.pathname.startsWith('/npm/livekit-client@');
                const replayMedia = browserRecording && request.hostname.endsWith('.r2.cloudflarestorage.com') &&
                    route.request().resourceType() === 'media';
                if (request.origin === base.origin || livekitSdk || replayMedia || route.request().resourceType() === 'fetch') {
                    return route.continue();
                }
                return route.abort();
            });
            const response = await post(context, 'xulydangnhap', {email: name + '@live.skinsyntax.test', mat_khau: password});
            assert.ok(response.status() < 400, 'Fixture login request failed');
            contexts[name] = context;
        }
        host = contexts.host;
        const adminPage = await contexts.admin.newPage();
        const admin = await adminPage.goto(url('admin_lives'), {waitUntil: 'domcontentloaded'});
        assert.equal(admin.status(), 200);
        if (browserRecording) {
            assert.equal(admin.headers()['x-skinsyntax-fixture-recording'], 'browser',
                'Set E2E_LIVE_RECORDING=browser on the fixture server before a browser-only recording test');
        }
        const adminCsrf = await adminPage.locator('form[action*="admin_live_create"] input[name="csrf"]').first().inputValue();
        record('Admin fixture session opened with six separate browser contexts');

        stage = 'Create scheduled session and assign a real staff member';
        const title = 'E2E Livestream ' + new Date().toISOString();
        const localTime = date => date.toLocaleString('sv-SE', {timeZone: 'Asia/Ho_Chi_Minh'}).replace(' ', 'T').slice(0, 16);
        const coverPath = path.join(__dirname, '../frontend/public/assets/images/logo-header.webp');
        id = await create(contexts.admin, {csrf: adminCsrf, tieu_de: title, action: 'create_and_studio',
            hinh_thuc_phat: 'schedule', khung_gio_bat_dau: localTime(new Date()),
            khung_gio_ket_thuc: localTime(new Date(Date.now() + 3600000)), tu_dong_recording: recordToCloud ? '1' : ''},
            {name: 'cover.webp', mimeType: 'image/webp', buffer: fs.readFileSync(coverPath)});
        assert.match(id, /^[12]\d{9}$/);
        assert.equal((await json(contexts.admin, 'api_live_products', {id})).data.status, 'scheduled');
        const revisedTitle = title + ' · đã chỉnh sửa';
        const edit = await post(contexts.admin, 'admin_live_edit', {csrf: adminCsrf, live_id: id, tieu_de: revisedTitle});
        assert.equal(edit.status(), 302);
        assert.equal((await json(contexts.admin, 'api_live_products', {id})).data.title, revisedTitle);
        await adminPage.goto(url('live_studio', {id}), {waitUntil: 'domcontentloaded'});
        const coverSrc = await adminPage.locator('.studio-topbar__cover img').getAttribute('src');
        const coverQuery = new URL(coverSrc, base).searchParams;
        assert.equal(coverQuery.get('r'), 'api_live_products');
        assert.match(coverQuery.get('cover'), /^[a-f0-9]{32}\.webp$/);
        const servedCover = await contexts.admin.request.get(new URL(coverSrc, base).href);
        assert.equal(servedCover.headers()['content-type'], 'image/webp');
        assert.deepEqual(await servedCover.body(), fs.readFileSync(coverPath));
        await adminPage.locator('summary').filter({hasText: 'Phân công phiên live'}).click();
        await adminPage.locator('#studioPublisher').selectOption('2');
        const assignment = adminPage.waitForResponse(response => response.url().includes('r=api_live_manage'));
        await adminPage.getByRole('button', {name: 'Lưu người phụ trách'}).click();
        assert.equal((await (await assignment).json()).ok, true);
        await adminPage.locator('#studioSupport').selectOption('3');
        await adminPage.locator('[data-studio-assignment] [name="pin"]').check();
        await adminPage.locator('[data-studio-assignment] [name="moderate"]').check();
        await adminPage.locator('[data-studio-assignment] [name="voucher"]').check();
        const invitation = adminPage.waitForResponse(response => response.url().includes('r=api_live_manage'));
        await adminPage.getByRole('button', {name: 'Lưu quyền hỗ trợ'}).click();
        assert.equal((await (await invitation).json()).ok, true);
        const immediate = await create(contexts.admin, {csrf: adminCsrf, tieu_de: title + ' · gán trước',
            action: 'create_and_studio', hinh_thuc_phat: 'now', publisher_staff_id: '2'});
        assert.equal((await json(contexts.admin, 'api_live_products', {id: immediate})).data.status, 'ready');
        assert.equal((await host.request.get(url('live_studio', {id: immediate}))).status(), 200);
        record('Create and edit scheduled sessions, assign at creation or in Studio, grant assistant permissions', {id});
        const privateRoom = await create(contexts.admin, {csrf: adminCsrf, tieu_de: title + ' · nội bộ',
            action: 'create_and_studio', hinh_thuc_phat: 'now', publisher_staff_id: '2', quyen_xem: 'private'});
        assert.equal((await host.request.get(url('live_studio', {id: privateRoom}))).status(), 200);
        for (const name of ['customer1', 'customer2', 'other']) {
            for (const route of ['api_live_products', 'api_live_chat_history', 'api_live_token', 'api_live_recording_status']) {
                const denied = await contexts[name].request.get(url(route, {id: privateRoom}));
                assert.equal(denied.status(), 404, route + ' private room boundary');
            }
            const page = await contexts[name].request.get(url('live', {id: privateRoom}));
            assert.ok(!(await page.text()).includes(title + ' · nội bộ'));
        }
        record('Private room is visible to assigned host and hidden from both customers and unrelated staff');

        stage = 'Verify real account permissions and browser preview';
        const hostPage = await host.newPage();
        assert.equal((await hostPage.goto(url('live_studio', {id}), {waitUntil: 'domcontentloaded'})).status(), 200);
        csrf = await hostPage.evaluate(() => CSRF_TOKEN);
        const assistantPage = await contexts.assistant.newPage();
        assert.equal((await assistantPage.goto(url('live_studio', {id}), {waitUntil: 'domcontentloaded'})).status(), 200);
        assert.equal(await assistantPage.locator('#btnGoLive').count(), 0);
        const assistantCsrf = await assistantPage.evaluate(() => CSRF_TOKEN);
        assert.equal((await contexts.other.request.get(url('live_studio', {id}))).status(), 403);
        const denied = await post(contexts.assistant, 'api_live_stream_state', {
            csrf: assistantCsrf, live_id: id, state: 'ended',
        });
        assert.equal(denied.status(), 403);
        await assistantPage.close();
        await adminPage.close();
        await hostPage.waitForFunction(() => document.querySelector('#studioPreviewVideo')?.videoWidth > 0 ||
            [...document.querySelectorAll('video')].some(video => video.videoWidth > 0));
        await hostPage.locator('#studioCameraBackdrop').setInputFiles(coverPath);
        await hostPage.locator('#studioClearBackdrop').waitFor({state: 'visible'});
        await hostPage.locator('#studioClearBackdrop').click();
        await hostPage.locator('#studioClearBackdrop').waitFor({state: 'hidden'});
        record('Assigned host and assistant can open Studio, assistant cannot publish, unrelated staff denied, fake preview and camera backdrop render');

        stage = 'Open the scheduled room in two signed-in customer browsers';
        const viewers = [];
        for (const name of ['customer1', 'customer2']) {
            const context = contexts[name];
            await context.addInitScript(() => {
                window.liveTestConnections = [];
                const Original = window.RTCPeerConnection;
                window.RTCPeerConnection = class extends Original {
                    constructor(...args) {
                        super(...args);
                        window.liveTestConnections.push(this);
                    }
                };
            });
            const page = await context.newPage();
            await page.goto(url('live', {id}), {waitUntil: 'domcontentloaded'});
            assert.equal(await page.locator('#ssLivePage').getAttribute('data-signed-in'), '1');
            assert.equal(await page.locator('#ssLivePage').getAttribute('data-live-id'), id);
            assert.equal(await page.locator('#ssLivePage').getAttribute('data-live-status'), 'scheduled');
            await page.locator('#liveChatCollapse').click();
            await page.locator('#liveChatPanel').waitFor({state: 'hidden'});
            await page.locator('#liveChatExpand').click();
            await page.locator('#liveChatPanel').waitFor({state: 'visible'});
            viewers.push({context, page});
        }
        record('Two signed-in customers independently open the same scheduled room');
        if (!cloud) return;

        stage = 'Publish fake camera/microphone to LiveKit and start server recording';
        let heartbeats = 0;
        hostPage.on('response', response => {
            if (response.ok() && response.url().includes('r=api_live_stream_state') &&
                new URLSearchParams(response.request().postData() || '').get('state') === 'heartbeat') {
                heartbeats++;
            }
        });
        const liveState = hostPage.waitForResponse(response => response.url().includes('r=api_live_stream_state'), {timeout: 30000});
        const studioAlert = hostPage.locator('#studioAlertBox').waitFor({state: 'visible', timeout: 30000})
            .then(async () => { throw new Error(await hostPage.locator('#studioAlertText').innerText()); });
        const [goLive] = await Promise.all([Promise.race([liveState, studioAlert]), hostPage.locator('#btnGoLive').click()]);
        const transition = await goLive.json().catch(() => ({}));
        assert.ok(goLive.ok() && transition.ok, 'Studio go-live HTTP ' + goLive.status() +
            (transition.message ? ' · ' + transition.message : ''));
        onAir = true;
        if (browserRecording) assert.equal(transition.recording_mode, 'browser', transition.recording_notice || 'Browser recording was not selected');
        await waitFor(async () => (await json(host, 'api_live_products', {id})).data.status === 'live');
        await hostPage.locator('#btnEndLive').waitFor({state: 'visible'});
        record('LiveKit video verified by server and session became live');

        if (browserRecording) {
            stage = 'Record briefly in Studio and upload one MP4 directly to R2';
            const uploads = [];
            hostPage.on('response', response => {
                if (response.request().method() === 'PUT' && new URL(response.url()).hostname.endsWith('.r2.cloudflarestorage.com')) {
                    uploads.push(response.status());
                }
            });
            await hostPage.locator('#txtRecording').getByText('Đang ghi dự phòng trên trình duyệt').waitFor();
            await new Promise(resolve => setTimeout(resolve, 6000));
            await endAndVerifyReplay();
            assert.deepEqual(uploads, [200], 'Studio must make one successful direct PUT');
            record('Studio uploaded one MP4 directly to R2', {http: uploads[0]});
            return;
        }

        stage = 'Same live room and growing inbound audio/video in two customer contexts';
        const discovery = await viewers[0].context.request.get(url('live'), {timeout: 30000});
        assert.equal(discovery.status(), 200);
        assert.ok((await discovery.text()).includes('data-live-id="' + id + '" data-live-status="live"'));
        for (const [index, {context, page}] of viewers.entries()) {
            await page.waitForFunction(() => document.querySelector('#livekitRemoteVideo')?.videoWidth > 0);
            const first = await waitFor(async () => {
                const bytes = await mediaBytes(page);
                return bytes.audio > 0 && bytes.video > 0 ? bytes : null;
            });
            const second = await waitFor(async () => {
                const bytes = await mediaBytes(page);
                return bytes.audio > first.audio && bytes.video > first.video ? bytes : null;
            });
            const grant = await json(context, 'api_live_token', {id});
            assert.equal(grant.data.can_publish, false);
            record('Customer receives inbound media', {viewer: index + 1, before: first, after: second});
            await page.screenshot({path: path.join(evidence, 'viewer-' + (index + 1) + '.png')});
        }
        await hostPage.screenshot({path: path.join(evidence, 'studio.png')});

        stage = 'Studio and customer exchange chat';
        const first = viewers[0];
        await first.page.locator('#liveChatInput').fill('E2E khách hàng hỏi trong phiên');
        await first.page.locator('#liveChatInput').press('Enter');
        await hostPage.locator('#studioChatBody').getByText('E2E khách hàng hỏi trong phiên').waitFor();
        await hostPage.locator('#studioChatInput').fill('E2E người phát trả lời khách');
        await hostPage.locator('#studioChatInput').press('Enter');
        for (const {page} of viewers) await page.locator('#liveChatBox').getByText('E2E người phát trả lời khách').waitFor();
        record('Studio and both customers exchange chat');
        stage = 'Assistant pin switches in both viewers and customer adds the offer to cart';
        const manage = async (action, fields = {}) => {
            const response = await post(contexts.assistant, 'api_live_manage', {
                csrf: assistantCsrf, room_id: id, action, ...fields,
            });
            assert.equal((await response.json()).ok, true);
        };
        for (const product of ['901', '902']) {
            await manage('product_pin', {product_id: product, so_luong_kho_deal: '4', gia_uu_dai_live: '99000'});
            for (const {page} of viewers) {
                await page.waitForFunction(sku => document.querySelector('#livePinnedOverlayName')?.textContent.includes(sku), product);
            }
        }
        await first.page.locator('#livePinnedOverlay').click();
        const cart = first.page.waitForResponse(response => response.url().includes('r=api_live_add_to_cart'));
        await first.page.locator('#btnModalAddToCart').click();
        assert.equal((await (await cart).json()).ok, true);
        await manage('product_unpin');
        record('Assistant pin switches in both viewers and customer adds the offer to cart');

        stage = 'Enable SYNA for the current session';
        const assistance = await post(contexts.admin, 'api_live_manage', {csrf: adminCsrf, room_id: id, action: 'syna', enabled: '1'});
        assert.equal((await assistance.json()).ok, true);
        const customerCsrf = await first.page.locator('#ssLivePage').getAttribute('data-csrf');
        const ask = async (message, nonce) => {
            const response = await post(first.context, 'api_live_chat', {
                csrf: customerCsrf, room_id: id, message, client_message_id: nonce,
            });
            assert.equal(response.status(), 200);
            return response.json();
        };
        stage = 'SYNA greeting and room-scoped persisted chat';
        if (process.env.E2E_LIVE_TEST_SYNA_CATALOG === '1') {
            for (const product of ['901', '902']) {
                await manage('deal_add', {product_id: product, so_luong_kho_deal: '4', gia_uu_dai_live: '99000'});
            }
        }
        assert.equal((await ask('Đang mở bán mấy sản phẩm trong phiên?', 'e2e-plain-syna')).ai_status, 'none');
        const greeting = await ask('@syna', 'e2e-greet-syna');
        assert.equal(greeting.ai_status, 'canned_greeting');
        assert.equal(greeting.syna_chat.reply_to, greeting.id);
        const history = await json(viewers[1].context, 'api_live_chat_history', {room_id: id});
        assert.ok(history.data.some(message => message.id === greeting.syna_chat.id));
        assert.deepEqual((await json(viewers[1].context, 'api_live_chat_history', {room_id: immediate})).data, []);
        record('SYNA greeting replies to the tagged message and persists only in the current session');

        if (process.env.E2E_LIVE_TEST_SYNA_CATALOG === '1') {
            stage = 'SYNA generates a reply with the current offers via Redis';
            const question = await ask('@syna đang mở bán mấy sản phẩm trong phiên?', 'e2e-tagged-syna');
            assert.equal(question.ai_status, 'pending');
            const reply = await first.context.request.post(url('api_live_syna'), {
                form: {csrf: customerCsrf, room_id: id, message_id: question.id}, timeout: 35000,
            });
            const answer = await reply.json();
            assert.equal(answer.ai_status, 'answered');
            assert.equal(answer.syna_chat.reply_to, question.id);
            assert.match(answer.syna_chat.message, /mã 901/);
            assert.match(answer.syna_chat.message, /mã 902/);
            record('Tagged SYNA reply lists both active offers');
        }

        stage = 'Customer sees and claims the active voucher';
        const voucher = await post(contexts.admin, 'api_live_quick_voucher', {csrf: adminCsrf, room_id: id,
            ma_code: 'E2E' + id, ten_voucher: 'E2E Live', gia_tri_giam: '10000', so_luong: '5'});
        assert.equal((await voucher.json()).ok, true);
        const clear = await post(contexts.assistant, 'api_live_end_voucher', {csrf: assistantCsrf, room_id: id});
        assert.equal((await clear.json()).ok, true);
        const drop = await post(contexts.assistant, 'api_live_drop_voucher', {
            csrf: assistantCsrf, room_id: id, ma_code: 'E2E' + id, thoi_luong_phut: '5',
        });
        assert.equal((await drop.json()).ok, true);
        for (const {page} of viewers) await page.locator('#liveVoucherPopup').waitFor({state: 'visible'});
        const claim = first.page.waitForResponse(response => response.url().includes('r=api_live_claim_voucher'));
        await first.page.locator('#btnClaimVoucher').click();
        assert.equal((await (await claim).json()).ok, true);
        record('Assistant puts an existing voucher on air and customer claims it');
        stage = 'Customer receives media after reload and network interruption';
        await first.page.reload({waitUntil: 'commit'});
        await waitFor(async () => (await mediaBytes(first.page)).video > 0);
        await first.context.setOffline(true);
        await new Promise(resolve => setTimeout(resolve, 2000));
        await first.context.setOffline(false);
        await first.page.reload({waitUntil: 'commit'});
        await waitFor(async () => (await mediaBytes(first.page)).video > 0);
        record('Customer receives media after reload and network interruption');
        await waitFor(() => heartbeats > 0);
        record('Studio renews publisher state during the broadcast', {heartbeats});

        await endAndVerifyReplay();

        async function endAndVerifyReplay() {
            stage = 'End session, verify R2 metadata and replay range';
            hostPage.on('dialog', dialog => dialog.accept());
            await hostPage.locator('#btnEndLive').click();
            await waitFor(async () => ['ended', 'replay_ready', 'recording_failed'].includes((await json(host, 'api_live_products', {id})).data.status));
            onAir = false;
            for (const {context} of viewers) assert.equal((await context.request.get(url('api_live_token', {id}))).status(), 409);
            record('Studio ends the session and no viewer can mint a live grant');
            if (!recordToCloud) return;
            const first = viewers[0];
            const final = await waitFor(async () => {
                const data = await json(first.context, 'api_live_recording_status', {id});
                if (data.recording_status === 'recording_failed') throw new Error('Recording failed');
                return data.recording_available ? data : null;
            }, 90000);
            assert.match(final.recording_mime, /^video\/mp4/);
            assert.ok(final.recording_size > 0);
            const replayUrl = new URL(final.recording_url, base).href;
            if (browserRecording) {
                const redirect = await first.context.request.get(replayUrl, {maxRedirects: 0, headers: {Range: 'bytes=0-15'}});
                assert.equal(redirect.status(), 307);
                const objectUrl = new URL(redirect.headers().location);
                assert.ok(objectUrl.hostname.endsWith('.r2.cloudflarestorage.com'));
                assert.ok(objectUrl.searchParams.has('X-Amz-Signature'));
                objectUrl.search = '';
                const unsigned = await first.context.request.get(objectUrl.href, {maxRedirects: 0});
                const unsignedStatus = unsigned.status();
                const missingAuthorization = unsignedStatus === 400 &&
                    /<Code>InvalidArgument<\/Code>\s*<Message>Authorization<\/Message>/.test(await unsigned.text());
                assert.ok(unsignedStatus === 403 || missingAuthorization, 'Unsigned object request must be denied');
                record('R2 S3 endpoint denies unsigned access to the uploaded object', {http: unsignedStatus});
            }
            const range = await first.context.request.get(replayUrl, {headers: {Range: 'bytes=0-15'}});
            assert.equal(range.status(), 206);
            assert.equal((await range.body()).length, 16);
            assert.match(range.headers()['content-type'], /^video\/mp4/);
            await first.page.goto(url('live', {id}), {waitUntil: 'domcontentloaded'});
            await first.page.waitForFunction(() => {
                const video = document.querySelector('#replayVideoPlayer');
                return video && Number.isFinite(video.duration) && video.duration > 1;
            });
            const playback = await first.page.locator('#replayVideoPlayer').evaluate(async video => {
                video.pause();
                const target = video.duration / 2;
                const result = new Promise(resolve => {
                    const timeout = setTimeout(() => resolve(false), 7000);
                    video.addEventListener('seeked', () => { clearTimeout(timeout); resolve(true); }, {once: true});
                });
                video.currentTime = target;
                return {duration: video.duration, seeked: await result, time: video.currentTime, videoWidth: video.videoWidth};
            });
            assert.ok(playback.seeked && playback.time > 0 && playback.videoWidth > 0);
            await first.page.screenshot({path: path.join(evidence, 'replay.png')});
            record('Private R2 MP4 verified and seekable in customer replay', {size: final.recording_size, mime: final.recording_mime, rangeStatus: 206, ...playback});
        }
    } catch (error) {
        const detail = error.message.split('\n')[0].replace(/([?&](?:X-Amz-[\w-]+|sig|token)=)[^&\s'"]+/gi, '$1[redacted]');
        results.push({status: 'FAIL', step: stage, category: error.name, detail});
        console.error(JSON.stringify(results.at(-1)));
        process.exitCode = 1;
    } finally {
        if (onAir && host && id && csrf) {
            await post(host, 'api_live_stream_state', {live_id: id, csrf, state: 'ended'}).catch(() => {});
        }
        await browser.close();
        const filename = process.env.E2E_LIVE_RECORDING === 'browser' ? 'browser-recording-run.json' :
            recordToCloud ? 'cloud-run.json' : cloud ? 'media-run.json' : 'local-run.json';
        fs.writeFileSync(path.join(evidence, filename), JSON.stringify(results, null, 2) + '\n');
    }
}

run().catch(error => {
    console.error(error.name, error.message.split('\n')[0]);
    process.exitCode = 1;
});
