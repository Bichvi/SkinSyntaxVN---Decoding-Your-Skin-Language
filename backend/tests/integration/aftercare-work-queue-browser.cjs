// Browser acceptance against the isolated commerceAudit fixture only.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

const origin = 'http://127.0.0.1:18089';
const url = query => origin + '/index.php?' + query;
const groups = ['requested', 'waiting_return', 'waiting_refund_approval', 'incomplete'];

function mongo(script) {
    const result = execFileSync('docker', ['exec', 'commerce-audit-mongo', 'mongosh', '--quiet',
        'skinsyntax_commerce_audit', '--eval', `
        if (db.getName()!=='skinsyntax_commerce_audit' || db.hello().setName!=='commerceAudit' ||
            !db.nguoidung.findOne({id:81,is_test_account:true})) quit(2);
        ${script}
    `], {encoding:'utf8'});
    return JSON.parse(result);
}

const readCounts = `
    const count = [
        db.order_aftercare.countDocuments({status:'requested'}),
        db.order_aftercare.countDocuments({status:'approved'}) + db.order_aftercare.countDocuments({status:'awaiting_return'}),
        db.order_aftercare.countDocuments({status:'received', resolution:{$in:[null,'refund']}, refund_amount:{$gt:0}}),
        db.order_aftercare.countDocuments({status:'refund_pending'})
    ];
    print(JSON.stringify(count));
`;

async function login(page, name) {
    await page.goto(url('auth=login'), {waitUntil:'commit'});
    const form = page.locator('form[action*="xulydangnhap"]').first();
    await form.locator('[name=email]').fill(name + '@audit.skinsyntax.test');
    await form.locator('[name=mat_khau]').fill('AuditOnly#82fixture');
    await Promise.all([page.waitForNavigation({waitUntil:'commit'}), form.locator('[type=submit]').click()]);
}

async function capture(page, name) {
    if (process.env.COMMERCE_SCREENSHOTS) {
        await page.screenshot({path:path.join(process.env.COMMERCE_SCREENSHOTS, name + '.png'),animations:'disabled'});
    }
}

function follow(page, pattern, link) {
    return Promise.all([page.waitForURL(pattern,{waitUntil:'commit'}),link.click()]);
}

async function main() {
    const before = mongo(readCounts);
    const seed = mongo(`
        const run=db.commerce_test_sequences.findOneAndUpdate({_id:'aftercare-work-queue'},
            {$inc:{value:1}},{upsert:true,returnDocument:'after'}).value;
        const id=1725000000+run*100;
        const rows=[
            {status:'requested'}, {status:'accepted'}, {status:'approved'}, {status:'awaiting_return'},
            {status:'received',resolution:'refund',refund_amount:100},
            {status:'received',refund_amount:200},
            {status:'received',resolution:'exchange',refund_amount:100},
            {status:'received',resolution:'refund',refund_amount:0},
            {status:'exchange_manual',resolution:'exchange'},
            {status:'refund_pending'}, {status:'refund_pending',refund_state:'pending'},
            {status:'refund_pending',refund_state:'processing'}, {status:'refund_pending',refund_state:'failed'},
            {status:'refunded'}, {status:'closed'}, {status:'rejected'}
        ];
        for (const [i,row] of rows.entries()) {
            db.hoa_don.insertOne({ma_hoa_don:id+i,ma_kh:81,trang_thai:'completed',tong_tien:500,
                payment_status:'paid',hinh_thuc_thanh_toan:'cod',ngay_dat:new Date()});
            db.order_aftercare.insertOne({_id:'work-queue:'+run+':'+i,order_id:id+i,customer_id:81,
                kind:'return',reason:'defective',refund_amount:500,created_at:new Date(),...row});
        }
        print(JSON.stringify(id));
    `);
    const after = mongo(readCounts);
    assert.deepEqual(after.map((count, index) => count - before[index]), [1,2,2,4]);
    console.log('PASS four MongoDB group deltas, including exclusion of zero cash, exchange and completed cases');

    const browser = await chromium.launch({channel:'chrome'});
    try {
        const newPage = async width => {
            const context = await browser.newContext({viewport:{width,height:width===390?844:980},
                hasTouch:width===390, serviceWorkers:'block', reducedMotion:'reduce'});
            await context.route('**/*', route => {
                return new URL(route.request().url()).origin === origin ? route.continue() : route.abort();
            });
            await context.addInitScript(() => sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1'));
            return await context.newPage();
        };

        for (const width of [1440,390]) {
            for (const [account,dashboard] of [['admin','admin_dashboard'],['nhanvien','staff_dashboard']]) {
                const page = await newPage(width);
                page.setDefaultTimeout(15000);
                await login(page, account);
                assert.equal(new URL(page.url()).searchParams.get('r'), dashboard);
                if (account==='nhanvien') assert.equal((await page.request.get(url('r=admin_dashboard'))).status(),403);
                const card = page.getByRole('region', {name:'Hậu mãi cần xử lý'});
                await card.waitFor();
                const sidebar = page.locator('#adminSidebar');
                const menu = sidebar.locator('a[title="Đổi trả & hoàn tiền"]');
                const firstMenu = sidebar.locator('[data-admin-sidebar-link]').filter({hasText:'Đơn hàng'}).first();
                assert.equal(await firstMenu.evaluate(link => link.nextElementSibling.textContent.trim()), 'Đổi trả & hoàn tiền');
                for (const [index, group] of groups.entries()) {
                    const metric = card.locator('[data-aftercare-queue="' + group + '"]');
                    assert.equal(Number((await metric.locator('strong').innerText()).replace(/\./g,'')), after[index]);
                }
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
                await card.evaluate(element=>element.scrollIntoView({block:'center',behavior:'instant'}));
                await capture(page, account + '-' + width + '-dashboard');
                await follow(page, '**/index.php?r=admin_aftercare', card.getByRole('link',{name:'Mở quản lý hậu mãi'}));
                assert.equal(await page.getByRole('link',{name:'Yêu cầu đổi trả',exact:true}).getAttribute('aria-current'),'page');
                await page.goto(url('r='+dashboard),{waitUntil:'commit'});

                for (const [index, group] of groups.entries()) {
                    const metric = card.locator('[data-aftercare-queue="' + group + '"]');
                    await follow(page, '**/index.php?r=admin_aftercare*', metric);
                    const params = new URL(page.url()).searchParams;
                    assert.equal(params.get('status'), group);
                    const tab = group==='incomplete' ? 'Quản lý hoàn tiền' : 'Yêu cầu đổi trả';
                    const active = page.getByRole('link', {name:tab, exact:true});
                    await active.waitFor();
                    assert.equal(await active.getAttribute('aria-current'), 'page');
                    assert.equal(await menu.getAttribute('aria-current'), 'page');
                    assert.equal(await page.locator('#aftercare-status').inputValue(), group);
                    const pagination = await page.getByRole('navigation', {name:'Phân trang yêu cầu'}).innerText();
                    assert.equal(Number(pagination.match(/([\d,]+) yêu cầu/)[1].replaceAll(',','')), after[index]);
                    const offsets = [[0],[2,3],[4,5],[9,10,11,12]][index];
                    for (const offset of offsets) {
                        assert.ok((await page.locator('tbody').innerText()).includes('#'+(seed+offset)));
                    }
                    await page.goto(url('r='+dashboard),{waitUntil:'commit'});
                }
                if (width===390) await page.locator('#sidebarToggleBtn').click();
                await menu.waitFor();
                await capture(page, account + '-' + width + '-sidebar');
                await follow(page, '**/index.php?r=admin_aftercare', menu);
                assert.equal(await menu.getAttribute('aria-current'), 'page');
                const detail = page.getByRole('link', {name:'Xem chi tiết'}).first();
                await follow(page, '**/index.php?r=order_aftercare*', detail);
                assert.equal(await menu.getAttribute('aria-current'),'location');
                await page.context().close();
                console.log('PASS ' + account + ' ' + width + 'px: dashboard counts, four filters and tabs, sidebar and detail');
            }
        }
        const buyer = await newPage(390);
        const guest = await buyer.request.get(url('r=staff_dashboard'),{maxRedirects:0});
        assert.equal(guest.status(),302);
        await login(buyer,'buyer');
        for (const route of ['admin_dashboard','staff_dashboard','admin_aftercare']) {
            const response = await buyer.request.get(url('r='+route));
            assert.equal(response.status(),403);
            assert.doesNotMatch(await response.text(), /data-aftercare-queue|aftercare-work-heading/);
        }
        assert.deepEqual(mongo(readCounts), after, 'Dashboard navigation must not change the queues');
        console.log('PASS customer and guest restrictions; counts unchanged after browsing');
    } finally {
        await browser.close();
    }
}

main().catch(error => {console.error(error);process.exitCode=1;});
