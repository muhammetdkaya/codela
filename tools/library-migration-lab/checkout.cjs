'use strict';
const assert = require('node:assert/strict'), fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium, webkit} = require('playwright');
const {allowed, ORIGIN} = require('./browser-guard.cjs');
const dir = process.env.SF_REPORT_DIR;
const seed = JSON.parse(fs.readFileSync(dir + '/order-seed.json', 'utf8'));
assert(allowed(seed.checkout));
(async () => {
  const browser = await (process.env.SF_ENGINE === 'webkit' ? webkit : chromium).launch();
  let page;
  try {
    const context = await browser.newContext({viewport:{width:390,height:844}});
    // Native Woo Store API nonce and mutation, not a mocked cart.
    const initial = await context.request.get(ORIGIN + '/wp-json/wc/store/v1/cart');
    assert(initial.ok()); const nonce = initial.headers().nonce; assert(nonce);
    const added = await context.request.post(ORIGIN + '/wp-json/wc/store/v1/cart/add-item', {headers:{Nonce:nonce}, data:{id:seed.pid, quantity:2}});
    assert(added.ok(), await added.text());
    assert.equal((await added.json()).items.find(x => x.id === seed.pid).quantity,2);
    page = await context.newPage();
    await page.goto(seed.checkout, {waitUntil:'networkidle'});
    const country = page.locator('#billing_country');
    if (await country.count()) await country.selectOption('US');
    await page.waitForFunction(() => !window.jQuery || jQuery.active === 0);
    const state = page.locator('#billing_state');
    if (await state.count()) {
      if (await state.evaluate(e => e.tagName === 'SELECT')) await state.selectOption('CA'); else await state.fill('CA');
    }
    for (const [field,value] of Object.entries({billing_first_name:'Lab', billing_last_name:'Customer', billing_email:'checkout@example.test', billing_address_1:'1 Example Street', billing_city:'Test City', billing_postcode:'90210', billing_phone:'2025550123'})) {
      const input = page.locator('#' + field); if (await input.count()) await input.fill(value);
    }
    await page.locator('#billing_first_name').press('Tab');
    await page.waitForFunction(() => !window.jQuery || jQuery.active === 0);
    assert.equal(await page.locator('input[name=payment_method]:not([value=cod])').count(),0,'No external payment gateway');
    if (await page.locator('#payment_method_cod').count()) await page.locator('#payment_method_cod').check();
    if (await page.locator('#terms').count()) await page.locator('#terms').check();
    await page.locator('#place_order').click();
    await page.waitForURL(url => allowed(url.href) && url.pathname.includes('/order-received/'), {timeout:30000});
    const orderId = Number(new URL(page.url()).pathname.match(/order-received\/(\d+)/)?.[1]); assert(orderId > 0);
    execFileSync('wp', ['--path=' + process.env.SF_WP_DIR, 'eval-file', '/opt/lab/verify-order.php'], {stdio:'inherit', env:{...process.env, SF_ORDER_ID:String(orderId), SF_ORDER_PRODUCT:String(seed.pid)}});
    await page.screenshot({path:dir + '/checkout-order-received.png', fullPage:true});
  } catch (error) {
    if (page) await page.screenshot({path:dir + '/checkout-failure.png', fullPage:true}).catch(() => {});
    throw error;
  } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode=1;});
