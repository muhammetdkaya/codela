const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fixture = require('./mobile-menu-fixture.cjs');
const controller = fs.readFileSync(path.join(__dirname, '../codela-commerce-toolkit/admin/assets/header-notifications.js'), 'utf8');
const html = fixture(require.resolve('jquery/dist/jquery.min.js')).replace('</body>', `<script>var codelaHeaderNotifications={ajaxUrl:'/count',nonce:'test-nonce'};</script><script>${controller}</script></body>`);
(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    await page.clock.install();
    let count = 0, reply = { count: 3, label: '3 unread notifications' }, status = 200;
    let held = null, hold = false;
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('https://fixture.test/**', async route => {
      if (new URL(route.request().url()).pathname !== '/count') return route.fulfill({ contentType: 'text/html', body: html });
      count++;
      assert.equal(route.request().method(), 'POST');
      const data = new URLSearchParams(route.request().postData());
      assert.equal(data.get('action'), 'codela_header_notification_count');
      assert.equal(data.get('nonce'), 'test-nonce');
      if (hold) { held = route; return; }
      return route.fulfill({ status, contentType: 'application/json', body: status === 400 ? '0' : JSON.stringify({ success: true, data: reply }) });
    });
    await page.goto('https://fixture.test/');
    await page.waitForFunction(() => window.codelaHeaderNotificationPoller);
    const source = page.locator('#source-notification');
    const menu = page.getByRole('button', { name: 'Menü', exact: true });
    const overlay = page.locator('#cdl-sidebar-popup-overlay');
    const notificationButtons = page.locator('.cdl-header-notif__btn');
    async function tick(ms) { await page.clock.fastForward(ms); }
    async function label(value) { await page.waitForFunction(value => document.querySelector('#source-notification').getAttribute('aria-label') === value, value); }
    assert.equal(count, 0, 'Initial server-rendered state avoids redundant request');
    await tick(30000); await label(reply.label);
    assert.equal(await source.locator('.cdl-iconbtn__badge').textContent(), '3');
    await menu.click();
    assert.equal(await overlay.locator('.cdl-header-notif__btn').count(), 0, 'No duplicate notification control in contextual menu');
    assert.equal(await notificationButtons.count(), 1, 'One header notification control');
    assert(await source.isVisible(), 'Header notifications remain visible with menu open');
    assert.equal(await source.locator('.cdl-iconbtn__badge').textContent(), '3', 'Opening menu preserves fresh header badge');
    reply = { count: 100, label: '100 unread notifications' };
    await tick(30000); await label(reply.label);
    assert.equal(await source.locator('.cdl-iconbtn__badge').textContent(), '100', 'Header updates while menu is open');
    assert.equal(await source.locator('.cdl-iconbtn__badge--large').count(), 1);
    assert.equal(await source.getAttribute('aria-label'), reply.label);
    assert.equal(await overlay.locator('.cdl-header-notif__btn').count(), 0, 'Polling never creates a duplicate menu control');
    reply = { count: 0, label: 'Notifications' };
    await tick(30000); await label(reply.label);
    assert.equal(await page.locator('.cdl-header-notif__btn .cdl-iconbtn__badge').count(), 0, 'Zero removes the single header badge');
    reply = { count: 7, label: '7 unread notifications' };
    await tick(30000); await label(reply.label);

    // Background tabs do not poll; visibility/focus bursts create only one request.
    await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, value: true }); document.dispatchEvent(new Event('visibilitychange')); });
    const beforeHidden = count;
    await tick(120000); assert.equal(count, beforeHidden);
    hold = true;
    await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, value: false }); document.dispatchEvent(new Event('visibilitychange')); for (let i=0;i<10;i++) window.dispatchEvent(new Event('focus')); });
    await tick(1); await page.waitForFunction(() => true);
    for (let i=0;i<100 && !held;i++) await new Promise(resolve => setTimeout(resolve, 10));
    assert(held, 'Resume triggers one pending request');
    await page.evaluate(() => { for (let i=0;i<10;i++) { window.dispatchEvent(new Event('focus')); jQuery(document).trigger('codela:page-init', [jQuery('.codela-wrap')]); } });
    await tick(1000); assert.equal(count, beforeHidden + 1, 'No overlapping requests or duplicate navigation handlers');
    const finished = page.waitForResponse('https://fixture.test/count');
    await held.fulfill({ status: 500, body: 'temporary error' }); await finished; hold = false;
    await page.waitForTimeout(0);
    assert.equal(await source.getAttribute('aria-label'), '7 unread notifications', 'Failure preserves known count');
    const failedCount = count;
    await tick(30000); assert.equal(count, failedCount, 'First failure backs off beyond regular interval');
    reply = { count: 2, label: '2 unread notifications' };
    await tick(30000); await label(reply.label);
    status = 403;
    const denied = page.waitForResponse('https://fixture.test/count');
    await tick(30000); await denied; await page.waitForTimeout(0);
    const stoppedCount = count;
    await tick(300000); assert.equal(count, stoppedCount, 'Expired authorization stops polling');
    assert.equal(await source.getAttribute('aria-label'), '2 unread notifications');
    // WordPress's real unauthenticated dispatcher uses 400 / 0, not 403.
    status = 400;
    await page.goto('https://fixture.test/');
    await page.waitForFunction(() => window.codelaHeaderNotificationPoller);
    const loggedOut = page.waitForResponse('https://fixture.test/count');
    await tick(30000); await loggedOut; await page.waitForTimeout(0);
    const loggedOutCount = count;
    await tick(300000); assert.equal(count, loggedOutCount, 'WordPress logged-out response stops polling');
    assert.deepEqual(errors, []);
    console.log('Header counter: foreground cadence, zero/large counts, single header control with menu open/closed, visibility resume, single flight, backoff and authorization expiry passed.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
