const assert = require('node:assert/strict');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fixture = require('./mobile-menu-fixture.cjs');
const html = fixture(require.resolve('jquery/dist/jquery.min.js'));
(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage(), errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.route('https://fixture.test/**', route => route.fulfill({contentType:'text/html',body:html}));
    for (const width of [320,390,768,1100]) {
      for (const dark of [false,true]) {
        await page.setViewportSize({width,height:844});
        await page.goto('https://fixture.test/');
        if(dark) await page.locator('#theme').click();
        const toggle=page.locator('.cdl-sidebar-toggle'), overlay=page.locator('#cdl-sidebar-popup-overlay');
        const header=page.locator('.cdl-management-header');
        const checkFit=async()=> {
          assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No horizontal overflow');
          for(const selector of ['[data-cdl-menu-view="settings"]','#source-search','.cdl-sidebar-toggle']){
            const rect=await page.locator(selector).boundingBox();
            assert(rect && rect.x>=0 && rect.x+rect.width<=width+1,'Header fits: '+selector);
          }
        };
        await checkFit();
        assert.equal(await page.locator('#wpbody-content').evaluate(e=>getComputedStyle(e).zIndex),'1','Fixture reproduces WordPress stacking context');
        await toggle.click();
        assert.equal(await page.locator('#wpbody-content').evaluate(e=>getComputedStyle(e).zIndex),'auto','Release ancestor stacking context only while open');
        assert.equal(await overlay.locator('h2').textContent(),'Brain');
        assert.equal(await overlay.locator('.codela-primary-nav, [data-cdl-search-toggle], .cdl-header-notif__btn').count(),0,'No duplicate header actions');
        assert(await overlay.getByText('Projeler',{exact:true}).isVisible());
        await overlay.evaluate(async el=>{await Promise.all(el.getAnimations({subtree:true}).map(a=>a.finished.catch(()=>{})));});
        const bounds=await header.boundingBox(), panel=await overlay.boundingBox();
        assert(panel.y===0 && panel.x===0 && panel.width===width && panel.height===844,'Menu covers entire viewport');
        const menuTitle=await overlay.locator('h2').boundingBox();
        assert(menuTitle.y>=bounds.y+bounds.height,'Content clears header');
        assert(await toggle.evaluate(el=>{const r=el.getBoundingClientRect();return el.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));}),'Original header stays above full-screen menu');
        assert.equal(await header.locator('.cdl-compact-header__right').evaluate(e=>e.getBoundingClientRect().height),44,'Site-matched capsule height');
        assert.equal(await header.locator('.codela-primary-nav').evaluate(e=>e.getBoundingClientRect().height),44,'Equal capsule height');
        const glass=await overlay.locator('.cdl-sidebar-popup-card').evaluate(e=>getComputedStyle(e).backdropFilter);
        assert(glass.includes('blur'),'Backdrop is real blur');
        await header.getByText('Ayarlar',{exact:true}).click();
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        await toggle.click();
        assert.equal(await overlay.locator('h2').textContent(),'Ayarlar');
        const group=overlay.getByRole('button',{name:'Storefront',exact:true});
        assert.equal(await group.getAttribute('aria-expanded'),'false');
        assert(!await overlay.getByText('Şablonlar',{exact:true}).isVisible());
        await group.click();
        assert(await overlay.getByText('Şablonlar',{exact:true}).isVisible());
        await group.click();
        assert(!await overlay.getByText('Şablonlar',{exact:true}).isVisible());
        await header.getByText('Modüller',{exact:true}).click();
        await toggle.click();
        assert.equal(await overlay.locator('h2').textContent(),'Modüller');
        assert(await overlay.getByText('Tüm modüller',{exact:true}).isVisible());
        await page.locator('#source-search').click();
        assert(await page.locator('#fixture-search').isVisible());
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        await page.getByRole('button',{name:'Close search'}).click();
        assert.equal(await page.locator('.cdl-header-notif__btn').count(),0,'No redundant notification control');
        await toggle.click(); await page.keyboard.press('Escape');
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        await toggle.click(); await toggle.click();
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        assert.equal(await page.locator('#wpbody-content').evaluate(e=>getComputedStyle(e).zIndex),'1','Restore normal stacking after close');
        await checkFit();
        await page.setViewportSize({width:1440,height:900});
        assert.equal(await page.locator('#source-search').evaluate(e=>getComputedStyle(e).borderTopLeftRadius),'50%');
      }
    }
    assert.deepEqual(errors,[]);
    console.log('Contextual menu: four widths, two themes, header navigation, closed groups, real blur, search, full-screen coverage and keyboard passed.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
