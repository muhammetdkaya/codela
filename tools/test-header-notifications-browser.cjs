const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fixture = require('./mobile-menu-fixture.cjs');
// Even a cached legacy polling script must not request counts without its control.
const controller = fs.readFileSync(path.join(__dirname, '../codela-commerce-toolkit/admin/assets/header-notifications.js'), 'utf8');
const html = fixture(require.resolve('jquery/dist/jquery.min.js')).replace('</body>', '<script>var codelaHeaderNotifications={ajaxUrl:"/count",nonce:"test-nonce"};</script><script>'+controller+'</script></body>');
(async()=>{
 const browser=await chromium.launch();
 try{
  const page=await browser.newPage({viewport:{width:390,height:844}});
  await page.clock.install();
  const errors=[];let requests=0;
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('https://fixture.test/**',route=>{
   if(new URL(route.request().url()).pathname==='/count'){requests++;return route.fulfill({status:500,body:'unexpected request'});}
   return route.fulfill({contentType:'text/html',body:html});
  });
  await page.goto('https://fixture.test/');
  await page.clock.fastForward(120000);
  assert.equal(await page.locator('.cdl-header-notif__btn').count(),0);
  await page.locator('.cdl-sidebar-toggle').click();
  assert.equal(await page.locator('#cdl-sidebar-popup-overlay .cdl-header-notif__btn').count(),0);
  await page.clock.fastForward(120000);
  await page.locator('#cdl-sidebar-popup-overlay .cdl-sidebar-popup-close').click();
  await page.locator('[data-cdl-menu-view="modules"]').click();
  await page.clock.fastForward(120000);
  assert.equal(requests,0,'No redundant count polling in either menu state or after navigation');
  assert.deepEqual(errors,[]);
  console.log('No duplicate notification icon or background polling; Brain owns notifications.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
