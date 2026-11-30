async (page) => {
  const origin = 'https://skinsyntaxvn.app';
  await page.goto(origin + '/', { waitUntil: 'commit' });
  const widget = page.locator('[data-ai-chat-widget]');
  await widget.waitFor({ state: 'visible', timeout: 45000 });
  await page.waitForLoadState('domcontentloaded', { timeout: 45000 });
  const enabled = await widget.getAttribute('data-agent-v2');
  if (enabled !== '1') throw Error('Agent widget flag ' + enabled);
  const close = page.locator('[data-welcome-close]').first();
  await close.waitFor({ state: 'visible', timeout: 1600 }).catch(() => undefined);
  if (await close.isVisible()) await close.click();
  await page.locator('[data-welcome-backdrop]').waitFor({ state: 'hidden' });
  await page.waitForFunction(() => typeof window.openSynaChat === 'function');
  const trigger = widget.locator('[data-ai-chat-toggle]');
  if (await trigger.isVisible()) await trigger.click();
  else await page.locator('[data-syna-open-chat]').click();
  await widget.locator('[data-ai-chat-input]').fill(
    'Tìm một serum Niacinamide cho da dầu dưới 300.000 đồng trong cửa hàng. Tư vấn ngắn và ghi đúng tên, giá.'
  );
  const observed = page.waitForResponse(
    response => new URL(response.url()).searchParams.get('r') === 'ai_chat_agent_stream',
    { timeout: 60000 }
  );
  await widget.locator('[data-ai-chat-submit]').click();
  const response = await observed;
  const stream = await response.text();
  const events = [...stream.matchAll(/^event: ([a-z_]+)/gm)].map(match => match[1]);
  if (response.status() !== 200 || !events.includes('token') || !events.includes('ui')
    || events.filter(event => event === 'done').length !== 1 || events.includes('error') || events.includes('cart_effect')) {
    throw Error('Agent events: ' + events.join(','));
  }
  return { events, widgetRemainsOpen: await widget.locator('[data-ai-chat-input]').isVisible() };
}
