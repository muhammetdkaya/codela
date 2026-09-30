const { chromium } = require('/tmp/codela-preview-browser/node_modules/playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
(async () => {
  const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
  const page = await browser.newPage({ viewport: { width: 1200, height: 900 } });
  const errors = [], requests = [];
  page.on('pageerror', e => errors.push(e.message));
  let slow = '', broken = '';
  await page.route('http://preview.test/**', async route => {
    const url = new URL(route.request().url());
    let name = url.pathname.slice(1) || 'popup-fixture.html';
    const feature = url.searchParams.get('feature');
    if (feature) name = name.replace('.html', '--' + feature + '.html');
    requests.push(name);
    if (name === slow) await new Promise(r => setTimeout(r, 650));
    if (name === broken) return route.fulfill({ status: 503, body: 'Unavailable' });
    const path = '/tmp/codela-preview-output/' + name;
    if (!fs.existsSync(path)) throw Error('Unexpected preview request: ' + name);
    await route.fulfill({ body: fs.readFileSync(path), contentType: name.endsWith('.js') ? 'application/javascript' : 'text/html' });
  });
  await page.goto('http://preview.test/');
  const open = slug => page.evaluate(slug => document.querySelector('.codela-module-card[data-slug="' + slug + '"]').click(), slug);
  const select = slug => page.locator('.cdl-mdp-child-preview[data-slug="' + slug + '"]').click();
  const ready = async feature => {
    await page.waitForFunction(feature => {
      const f = document.getElementById('cdl-mdp-pv-frame');
      return f && !f.hidden && new URL(f.src).searchParams.get('feature') === feature;
    }, feature);
    const frame = page.frameLocator('#cdl-mdp-pv-frame');
    await frame.locator('.ft-stage-inner').first().waitFor();
    return frame;
  };
  await open('growth');
  assert.equal(await page.locator('#cdl-mdp-preview').isVisible(), false);
  assert.equal(await page.locator('#cdl-mdp-pv-frame').getAttribute('src'), null, 'Group must not load all previews automatically');
  // One switch per sub-module of the group (read from the card, not hard-coded).
  const growthChildren = await page.evaluate(() => {
    const info = JSON.parse(document.querySelector('.codela-module-card[data-slug="growth"]').getAttribute('data-module-info'));
    return (info.children || []).filter(c => !c.disabled).length;
  });
  assert.ok(growthChildren >= 4, 'Conversion Tools keeps its sub-modules');
  assert.equal(await page.locator('#cdl-mdp-children-list input').count(), growthChildren);
  await page.locator('#cdl-mdp-children-list input').first().check();
  assert.equal(await page.evaluate(() => popupToggleCalls.length), 1);
  await select('live-visitor');
  let frame = await ready('live-visitor');
  assert.equal(await frame.locator('section.ft').count(), 1);
  assert.equal(await frame.locator('.ft-switch,.ft-config').count(), 0, 'Preview has no module controls');
  assert.equal(await page.evaluate(() => popupToggleCalls.length), 1, 'Preview selection must not change activation');
  assert.equal(await page.locator('#cdl-mdp-children').isVisible(), true);
  assert.ok(await page.locator('#cdl-mdp-preview').evaluate(el => el.getBoundingClientRect().left > document.getElementById('cdl-mdp-children').getBoundingClientRect().left + 100));
  // A slow feature must not leave the old output visible or win a later selection.
  slow = 'growth--delivery-eta.html';
  await select('delivery-eta');
  assert.equal(await page.locator('#cdl-mdp-pv-frame').isVisible(), false);
  assert.equal(await page.locator('#cdl-mdp-pv-status').isVisible(), true);
  await select('urgency-badge');
  frame = await ready('urgency-badge');
  await page.waitForTimeout(750);
  assert.equal(await frame.locator('section.ft[data-slug="urgency-badge"]').count(), 1);
  await open('fraud');
  frame = await ready('fraud');
  assert.equal(await page.locator('#cdl-mdp-children').isVisible(), false);
  assert.equal(await frame.locator('.ft-switch,.ft-head').count(), 0);
  assert.match(await page.locator('#cdl-mdp-preview-context').innerText(), /Administrator/);
  await page.locator('#cdl-mdp-close').click();
  await open('bank-transfer');
  await page.waitForTimeout(300);
  assert.equal(await page.locator('#cdl-mdp-overlay').isVisible(), true);
  assert.equal(await page.locator('#cdl-mdp-preview').isVisible(), false);
  await select('payment-reminder');
  frame = await ready('payment-reminder');
  assert.ok(await frame.locator('.pv-message[open]').count());
  broken = 'fraud--fraud.html';
  await open('fraud');
  await page.locator('.cdl-mdp-pv-retry').waitFor({ state: 'visible', timeout: 20000 });
  assert.equal(await page.locator('#cdl-mdp-pv-frame').isVisible(), false);
  broken = '';
  await page.locator('.cdl-mdp-pv-retry').click();
  await ready('fraud');
  for (const width of [1200, 820, 390, 320]) {
    await page.setViewportSize({ width, height: 900 });
    await open('growth');
    await page.screenshot({ path: '/tmp/codela-preview-output/split-list-' + width + '.png' });
    await select('live-visitor');
    frame = await ready('live-visitor');
    await frame.locator('body').evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
    assert.equal(await page.locator('#cdl-mdp-children').isVisible(), width > 700);
    assert.equal(await page.locator('#cdl-mdp-preview-back').isVisible(), width <= 700);
    assert.ok(await page.locator('#cdl-mdp-card').evaluate(el => el.scrollWidth <= el.clientWidth));
    await page.screenshot({ path: '/tmp/codela-preview-output/split-preview-' + width + '.png' });
    if (width <= 700) {
      await page.locator('#cdl-mdp-preview-back').click();
      assert.equal(await page.locator('#cdl-mdp-children').isVisible(), true);
      assert.equal(await page.locator('#cdl-mdp-preview').isVisible(), false);
      assert.equal(await page.locator('#cdl-mdp-pv-frame').getAttribute('src'), null);
      await select('trust-badges');
      await ready('trust-badges');
    }
    await open('fraud');
    frame = await ready('fraud');
    await frame.locator('body').evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
    assert.ok(await page.locator('#cdl-mdp-card').evaluate(el => el.scrollWidth <= el.clientWidth));
    await page.screenshot({ path: '/tmp/codela-preview-output/split-single-' + width + '.png' });
  }
  assert.deepEqual(errors, []);
  await browser.close();
  console.log('PASS separate controls/output, feature selection, late responses, single preview, retry, and mobile back navigation');
})().catch(e => { console.error(e); process.exit(1); });
