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
        assert.equal(await page.locator('#wpbody-content').evaluate(e=>getComputedStyle(e).zIndex),'1','Native dialog leaves WordPress stacking intact');
        assert(await overlay.evaluate(el=>el.matches(':modal')),'Native top-layer modal');
        assert.equal(await overlay.locator('h2').textContent(),'Brain');
        assert.equal(await overlay.locator('.codela-primary-nav, [data-cdl-search-toggle], .cdl-header-notif__btn').count(),0,'No duplicate header actions');
        assert(await overlay.getByText('Projeler',{exact:true}).isVisible());
        await overlay.evaluate(async el=>{await Promise.all(el.getAnimations({subtree:true}).map(a=>a.finished.catch(()=>{})));});
        const bounds=await header.boundingBox(), panel=await overlay.boundingBox();
        assert(panel.y===0 && panel.x===0 && panel.width===width && panel.height===844,'Menu covers entire viewport');
        const close=overlay.locator('.cdl-sidebar-popup-close');
        assert(await close.evaluate(el=>{const r=el.getBoundingClientRect();return el.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));}),'Only dialog close control is exposed');
        assert(await header.evaluate(el=>{const r=el.getBoundingClientRect();return !el.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));}),'Header is covered by the native modal');
        assert.equal(await header.locator('.cdl-compact-header__right').evaluate(e=>e.getBoundingClientRect().height),44,'Site-matched capsule height');
        assert.equal(await header.locator('.codela-primary-nav').evaluate(e=>e.getBoundingClientRect().height),44,'Equal capsule height');
        const glass=await close.evaluate(e=>getComputedStyle(e).backdropFilter);
        assert(glass.includes('blur'),'Shared close-button glass');
        assert((await overlay.evaluate(e=>getComputedStyle(e).backgroundImage)).includes('radial-gradient'),'Shared public editorial canvas');
        const shared=await overlay.evaluate(el=>{
          const publicShell=document.createElement('div');
          publicShell.className='sf-shell has-editorial-menu';
          publicShell.innerHTML='<div id="sf-panel" class="is-menu-panel"><div class="sf-panel-top"><button class="sf-close"></button></div><ul class="sf-menu-list"><li><a href="#">Public link</a></li></ul></div></div>';
          document.body.classList.add('cdl-shared-agency');
          document.body.append(publicShell);
          const read=(node,props)=>Object.fromEntries(props.map(p=>[p,getComputedStyle(node)[p]]));
          const compare=(a,b,props)=>[read(a,props),read(b,props)];
          const result=[
            compare(el,publicShell.querySelector('#sf-panel'),['backgroundImage','backgroundColor','color']),
            compare(el.querySelector('.cdl-sidebar-popup-close'),publicShell.querySelector('.sf-close'),['backgroundImage','borderRadius','backdropFilter','boxShadow']),
            compare(el.querySelector('.cdl-menu-row-label'),publicShell.querySelector('.sf-menu-list a'),['fontSize','fontWeight','letterSpacing','lineHeight','color'])
          ];
          publicShell.remove();document.body.classList.remove('cdl-shared-agency');
          return result;
        });
        for(const [management,publicMenu] of shared)assert.deepEqual(management,publicMenu,'One shared editorial style for both host selectors');
        await close.click();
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
        await close.click();
        await header.getByText('Modüller',{exact:true}).click();
        await toggle.click();
        assert.equal(await overlay.locator('h2').textContent(),'Modüller');
        assert(await overlay.getByText('Tüm modüller',{exact:true}).isVisible());
        await close.click();
        await page.locator('#source-search').click();
        assert(await page.locator('#fixture-search').isVisible());
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        await page.getByRole('button',{name:'Close search'}).click();
        assert.equal(await page.locator('.cdl-header-notif__btn').count(),0,'No redundant notification control');
        await toggle.click(); await page.keyboard.press('Escape');
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        await toggle.click(); await close.click();
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        assert.equal(await page.locator('#wpbody-content').evaluate(e=>getComputedStyle(e).zIndex),'1','Restore normal stacking after close');
        await checkFit();
        await page.setViewportSize({width:1440,height:900});
        assert.equal(await page.locator('#source-search').evaluate(e=>getComputedStyle(e).borderTopLeftRadius),'50%');
      }
    }
    assert.deepEqual(errors,[]);
    console.log('Contextual menu: four widths, two themes, header navigation, closed groups, shared editorial materials, native modal, search, full-screen coverage and keyboard passed.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
