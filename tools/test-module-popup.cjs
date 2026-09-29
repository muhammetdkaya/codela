const { chromium } = require('/tmp/codela-preview-browser/node_modules/playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
(async () => {
  const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
  const page = await browser.newPage({ viewport: { width: 900, height: 780 } });
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  let slow = '', broken = '';
  await page.route('http://preview.test/**', async route => {
    const name = new URL(route.request().url()).pathname.slice(1) || 'popup-fixture.html';
    if (name === slow) await new Promise(r => setTimeout(r, 650));
    if (name === broken) return route.fulfill({ status: 503, body: 'Unavailable' });
    const path = '/tmp/codela-preview-output/' + name;
    if (!fs.existsSync(path)) throw Error('Unexpected preview request: ' + name);
    await route.fulfill({ body: fs.readFileSync(path), contentType: name.endsWith('.js') ? 'application/javascript' : 'text/html' });
  });
  await page.goto('http://preview.test/');
  const open = async slug => {
    await page.evaluate(slug => document.querySelector('.codela-module-card[data-slug="' + slug + '"]').click(), slug);
  };
  const ready = async slug => {
    await page.waitForFunction(slug => {
      const f = document.getElementById('cdl-mdp-pv-frame');
      return f && !f.hidden && f.getAttribute('src').endsWith('/' + slug + '.html');
    }, slug);
    return page.frameLocator('#cdl-mdp-pv-frame');
  };
  await open('growth');
  let frame = await ready('growth');
  assert.equal(await frame.locator('.ft-switch').count(), 4);
  await frame.locator('.ft-switch:enabled').first().waitFor();
  assert.equal(await frame.locator('.ft-switch:enabled').count(), 4);
  assert.equal(await frame.locator('.ft-stage-inner').first().evaluate(el => getComputedStyle(el).opacity), '1');
  await frame.locator('.ft-switch').first().click();
  try { await page.waitForFunction(() => popupToggleCalls.length === 1, null, { timeout: 5000 }); } catch (error) {
    console.log('Toggle diagnostic', await page.evaluate(() => ({ calls: popupToggleCalls, slug: document.querySelector('#cdl-mdp-overlay').dataset.slug, open: document.querySelector('#cdl-mdp-overlay').className, controls: [...document.querySelectorAll('#cdl-mdp-children-list input')].map(el => ({slug: el.dataset.slug, disabled: el.disabled, checked: el.checked})) })));
    await page.screenshot({ path: '/tmp/codela-preview-output/popup-toggle-failure.png' });
    throw error;
  }
  assert.equal(await page.evaluate(() => popupToggleCalls.length), 1, 'Child switch must use existing toggle bridge');
  await page.evaluate(() => jQuery(document).trigger('codela:module-saving', [false]));
  await frame.locator('.ft-switch.is-busy').waitFor({ state: 'hidden' });
  assert.equal(await frame.locator('.ft-switch.is-busy').count(), 0, 'Failed/completed saves must unlock the switch');
  // Switching a visible popup must remove the old document immediately.
  slow = 'shipping.html';
  await open('shipping');
  assert.equal(await page.locator('#cdl-mdp-pv-frame').isVisible(), false);
  assert.equal(await page.locator('#cdl-mdp-pv-status').isVisible(), true);
  await open('fraud');
  frame = await ready('fraud');
  await page.waitForTimeout(750);
  assert.equal(await frame.locator('[data-slug="fraud"]').count(), 1);
  assert.equal(await frame.locator('.ft-switch').count(), 0, 'Single modules have no popup switch');
  assert.equal(await page.locator('.cdl-mdp-pv-cta').isVisible(), false, 'Single modules have no turn-on banner');
  assert.equal(await frame.locator('.ft-head').isVisible(), false, 'Single module title is not repeated');
  // Close/reopen before the closing animation ends: the old timer must not hide the new popup.
  await page.locator('#cdl-mdp-close').click();
  await open('bank-transfer');
  await ready('bank-transfer');
  await page.waitForTimeout(300);
  assert.equal(await page.locator('#cdl-mdp-overlay').isVisible(), true);
  assert.equal(await page.locator('#cdl-mdp-content').evaluate(el => el.scrollTop), 0);
  frame = page.frameLocator('#cdl-mdp-pv-frame');
  assert.ok(await frame.locator('.pv-message[open]').count(), 'First message must show even if the feature is off');
  // Missing/failed preview reports an error and can be retried without showing stale content.
  slow = '';
  broken = 'fraud.html';
  await open('fraud');
  await page.locator('.cdl-mdp-pv-retry').waitFor({ state: 'visible', timeout: 20000 });
  assert.equal(await page.locator('.cdl-mdp-pv-retry').isVisible(), true);
  assert.equal(await page.locator('#cdl-mdp-pv-frame').isVisible(), false);
  broken = '';
  await page.locator('.cdl-mdp-pv-retry').click();
  await ready('fraud');
  for (const width of [900, 390, 320]) {
    await page.setViewportSize({ width, height: 780 });
    for (const slug of ['fraud', 'growth']) {
      await open(slug);
      const current = await ready(slug);
      await current.locator('.ft-stage-inner').first().waitFor();
      await current.locator('body').evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
      assert.ok(await page.locator('#cdl-mdp-card').evaluate(el => el.scrollWidth <= el.clientWidth), 'Popup overflow at ' + width);
      assert.ok(await page.locator('#cdl-mdp-preview').evaluate(el => el.getBoundingClientRect().top < innerHeight / 2), 'Preview should start in the first screen');
      await page.screenshot({ path: '/tmp/codela-preview-output/popup-' + slug + '-' + width + '.png' });
    }
  }
  assert.deepEqual(errors, []);
  await browser.close();
  console.log('PASS popup isolation, rapid switching, close/reopen, retry, single/group controls, initial preview, and widths');
})().catch(e => { console.error(e); process.exit(1); });
