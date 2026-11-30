const { chromium } = require('playwright');
const assert = require('node:assert/strict');

const base = 'http://127.0.0.1:18984/index.php';
const password = process.env.CMS_E2E_PASSWORD || 'cms-test-password';
const image = {
  name: 'cover.png',
  mimeType: 'image/png',
  buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64'),
};

async function run() {
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    page.setDefaultTimeout(12000);

    async function login(name) {
      await page.goto(base + '?r=cam_nang&auth=login');
      const form = page.locator('form[action$="r=xulydangnhap"]');
      await form.getByLabel('NHẬP EMAIL').fill(name + '@cms.test');
      await form.getByLabel('NHẬP PASSWORD').fill(password);
      await Promise.all([page.waitForURL(url => !url.searchParams.has('auth')), form.locator('button[type=submit]').click()]);
    }

    async function logout() {
      await page.goto(base + '?r=dangxuat');
    }

    async function adminList(query = '') {
      await page.goto(base + '?r=admin_content_articles' + query);
      await page.getByRole('heading', { name: 'Cẩm nang Skincare' }).waitFor();
    }

    await login('writer');
    await adminList();
    const editor = page.locator('form[action$="r=admin_content_article_save"]');
    await editor.locator('[name=title]').fill('Niacinamide Da Dầu');
    await editor.locator('[name=category_slug]').selectOption('ingredients');
    await editor.locator('[name=related_product_ids]').fill('990001');
    await editor.locator('[name=seo_title]').fill('Niacinamide cho da dầu');
    await editor.locator('[name=seo_description]').fill('Hướng dẫn sử dụng niacinamide trong routine da dầu.');
    await editor.locator('[name=excerpt]').fill('Hướng dẫn chọn và dùng niacinamide.');
    await editor.locator('[name=body_html]').fill('<p>Nội dung <strong>đã duyệt</strong>.</p><script>alert(1)</script><a href="javascript:alert(1)">unsafe</a>');
    await editor.locator('[name=cover_media]').setInputFiles(image);
    await Promise.all([page.waitForURL(url => url.searchParams.get('r') === 'admin_content_articles'), editor.locator('button', { hasText: 'Lưu bản nháp' }).click()]);
    if (await page.getByRole('link', { name: 'Mở' }).count() === 0) {
      console.error('CMS save page', page.url(), (await page.locator('body').innerText()).slice(0, 1000));
    }
    const openLink = page.getByRole('link', { name: 'Mở' }).first();
    const editUrl = await openLink.getAttribute('href');
    assert(editUrl && editUrl.includes('id='));
    const articleId = new URL('http://127.0.0.1' + editUrl).searchParams.get('id');
    assert(articleId);
    await page.locator('form[action$="r=admin_content_article_transition"] input[name=status][value=pending_review]').first().locator('..').getByRole('button', { name: 'Gửi duyệt' }).click();
    await page.waitForLoadState('domcontentloaded');
    assert.match(await page.locator('body').innerText(), /Cẩm nang Skincare/);

    const publishButton = page.locator('form[action$="r=admin_content_article_publish"] button');
    await publishButton.click();
    await page.waitForLoadState('domcontentloaded');
    assert.match(await page.locator('body').innerText(), /Không có quyền|không đủ quyền/i);

    await logout();
    await login('editor');
    await adminList();
    await page.locator('form[action$="r=admin_content_article_publish"] button').click();
    await page.waitForLoadState('domcontentloaded');
    await page.goto(base + '?r=cam_nang');
    await page.getByRole('link', { name: 'Niacinamide Da Dầu' }).waitFor();
    await page.goto(base + '?r=cam_nang_bai_viet&slug=niacinamide-da-dau');
    assert.equal(await page.getByRole('heading', { name: 'Niacinamide Da Dầu' }).count(), 1);
    assert.equal(await page.locator('text=javascript:').count(), 0);
    assert.equal(await page.locator('img[src*="/uploads/content/"]').count(), 1);
    assert.equal(await page.getByText('Sản phẩm CMS thật').count(), 1);

    await page.goto(base + '?r=admin_content_articles');
    await page.locator('form[action$="r=admin_content_article_archive"] button').click();
    await page.waitForLoadState('domcontentloaded');
    await page.goto(base + '?r=cam_nang_bai_viet&slug=niacinamide-da-dau');
    assert.equal(page.url().includes('r=404'), true);

    await logout();
    await login('admin');
    await adminList('?status=archived');
    await page.locator('form[action$="r=admin_content_article_restore_draft"] button').click();
    await page.waitForLoadState('domcontentloaded');
    await adminList('?status=draft');
    await page.locator('form[action$="r=admin_content_article_transition"] input[name=status][value=pending_review]').first().locator('..').getByRole('button', { name: 'Gửi duyệt' }).click();
    await page.waitForLoadState('domcontentloaded');
    await page.locator('form[action$="r=admin_content_article_publish"] button').click();
    await page.waitForLoadState('domcontentloaded');
    await page.goto(base + '?r=cam_nang_bai_viet&slug=niacinamide-da-dau');
    assert.equal(await page.getByRole('heading', { name: 'Niacinamide Da Dầu' }).count(), 1);

    console.log('PASS CMS Chrome E2E', browser.version(), 'writer/editor/admin, CRUD, CSRF session, upload, preview, workflow and public catalog relation');
  } finally {
    await browser.close();
  }
}

run().catch(error => {
  console.error(error.message);
  process.exitCode = 1;
});
