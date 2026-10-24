const assert = require('node:assert/strict');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fixture = require('./mobile-menu-fixture.cjs');
const html = fixture(require.resolve('jquery/dist/jquery.min.js'));
(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.route('https://fixture.test/**', route => route.fulfill({ contentType: 'text/html', body: html }));
    for (const width of [320, 390, 768, 1100]) {
      for (const dark of [false, true]) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('https://fixture.test/');
        if (dark) await page.locator('#theme').click();
        const menu = page.getByRole('button', { name: 'Menü', exact: true });
        const overlay = page.locator('#cdl-sidebar-popup-overlay');
        const notification = overlay.getByRole('link', { name: 'Bildirimler', exact: true });
        const search = overlay.getByRole('button', { name: 'Ara', exact: true });
        await menu.click();
        const check = async label => {
          await notification.waitFor({ state: 'visible' });
          await overlay.evaluate(async el => { await Promise.all(el.getAnimations({ subtree: true }).map(a => a.finished.catch(() => {}))); });
          const geometry = await notification.evaluate(el => {
            const r = el.getBoundingClientRect(), style = getComputedStyle(el);
            return { radius: style.borderTopLeftRadius, height: r.height, width: r.width, left: r.left, right: r.right, viewport: innerWidth };
          });
          assert.equal(geometry.radius, '12px', `${width}/${dark}/${label}: rectangular notification target`);
          assert(geometry.height >= 44 && geometry.width > 44, `${width}/${dark}/${label}: touch target ${JSON.stringify(geometry)}`);
          assert(geometry.left >= 0 && geometry.right <= geometry.viewport, 'Notification fits viewport');
          assert.equal(await search.evaluate(e => getComputedStyle(e).borderTopLeftRadius), '12px', 'Search and notifications share shape');
          assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'No horizontal overflow');
        };
        await check('default');
        await notification.hover(); await check('hover');
        await notification.focus(); await check('focus');
        const box = await notification.boundingBox();
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.mouse.down(); await check('active'); await page.mouse.up();
        await page.waitForFunction(() => document.querySelector('#status').textContent.startsWith('Navigation 1'));
        await menu.click(); await check('reopen');
        await page.getByRole('button', { name: 'Kapat', exact: true }).click();
        await menu.click(); await page.keyboard.press('Escape');
        await menu.click(); await search.click();
        assert(await page.locator('#fixture-search').isVisible(), 'Search remains usable');
        await page.getByRole('button', { name: 'Close search' }).click();
        assert(await menu.evaluate(e => e === document.activeElement), 'Search restores menu focus');
        await page.goBack();
        await page.waitForFunction(() => document.querySelector('#status').textContent === 'History ');
        await page.goForward();
        await page.waitForFunction(() => document.querySelector('#status').textContent === 'History ?view=brain');
        await menu.click(); await check('history/reopen');
        await notification.click();
        assert.equal(await page.locator('#status').textContent(), 'Navigation 2 ?view=brain', 'No duplicate handlers after reopen/history');
        await page.setViewportSize({ width: 1440, height: 900 });
        assert.equal(await page.locator('#source-notification').evaluate(e => getComputedStyle(e).borderTopLeftRadius), '50%', 'Desktop circle unchanged');
      }
    }
    assert.deepEqual(errors, []);
    console.log('Mobile menu: 4 widths × 2 themes, default/hover/focus/active, reopen/search/history and desktop preservation passed.');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
