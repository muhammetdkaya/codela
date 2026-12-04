const assert=require('node:assert/strict'),fs=require('node:fs');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const base=process.env.SETUP_BASE_URL||'http://127.0.0.1:8895';
(async()=>{const browser=await chromium.launch(process.env.CHROMIUM_BIN?{executablePath:process.env.CHROMIUM_BIN,args:['--no-sandbox']}:{});try{
 const page=await browser.newPage({viewport:{width:1280,height:960}}),errors=[];
 // Record the originating document and stack immediately, not just the final error list.
 page.on('pageerror',e=>{
   errors.push(e.message);
   console.error('Page error:',page.url(),e.stack||String(e));
 });
 const cdp=await page.context().newCDPSession(page);
 await cdp.send('Runtime.enable');
 cdp.on('Runtime.exceptionThrown',({exceptionDetails:d})=>{
   console.error('Browser exception:',JSON.stringify({document:page.url(),text:d.text,url:d.url,line:d.lineNumber,column:d.columnNumber,description:d.exception?.description,stack:d.stackTrace}));
 });
 // Observe native and same-document transition lifecycles without touching
 // their promises or altering the test's zero-page-errors assertion.
 await page.addInitScript(()=>{
   for(const name of ['pageswap','pagereveal']) addEventListener(name,e=>{
     if(e.viewTransition) console.debug('[transition]',name,location.pathname);
   });
   addEventListener('unhandledrejection',e=>{
     console.debug('[rejection]',location.pathname,e.reason?.name,e.reason?.message);
   });
 });
 page.on('console',msg=>{if(/^\[(transition|rejection)\]/.test(msg.text()))console.log(msg.text());});
 await page.goto(base+'/wp-login.php');await page.locator('#user_login').fill('ci-admin');await page.locator('#user_pass').fill('ci-admin-local');await Promise.all([page.waitForNavigation(),page.locator('#wp-submit').click()]);
 const hub=base+'/wp-admin/admin.php?page=codela-commerce-toolkit&view=settings&tab=';
 await page.goto(hub+'genel');await page.evaluate(()=>window.themeNavigationProbe=true);

 // Brain owns notifications. No header counter asset, nonce or control.
 assert.equal(await page.locator('.cdl-header-notif__btn,script[src*="header-notifications.js"]').count(),0);
 assert(await page.evaluate(()=>typeof window.codelaHeaderNotifications==='undefined'));
 // Keep a real WordPress denial check; the dedicated PHP test exercises the
 // authorized legacy endpoint, its nonce, payload and method restrictions.
 const denied=await page.evaluate(async()=>{
   const response=await fetch(window.codelaAdmin.ajaxUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'codela_header_notification_count',nonce:'invalid'})});
   return {status:response.status,body:await response.json()};
 });
 assert.equal(denied.status,403);assert.equal(denied.body.success,false);
 
 // A theme is not a plugin module, even on sites where Storefront is installed.
 await page.goto(base+'/wp-admin/admin.php?page=codela-commerce-toolkit&view=modules');
 assert.equal(await page.locator('.cdl-theme-card').count(),0,'Storefront is removed from the module catalog');
 assert.equal(await page.getByRole('heading',{name:'Codela Storefront',exact:true}).count(),0,'No public theme install card in Modules');
 await page.goto(hub+'genel');
 assert.equal(await page.locator('.cdl-settings-sidebar-item[href*="tab=theme"]').count(),1,'Installed theme keeps its settings destination');
 await page.evaluate(()=>window.themeNavigationProbe=true);
 await page.locator('.cdl-settings-sidebar-item[href*="tab=theme"]').first().click();
 await page.locator('#codela-theme-updates').waitFor();
 assert(await page.evaluate(()=>window.themeNavigationProbe),'Theme opens through AJAX without a reload');
 assert.equal(await page.locator('link[href*="theme-settings.css"]').count(),1,'Theme assets loaded from initial entry');
 await page.locator('#codela-theme-demo[data-initialized="1"]').waitFor({state:'attached'});
 assert.equal(await page.locator('.cdl-sidebar-children a[href*="tab=theme"]').count(),4,'Storefront uses the native Codela sidebar children');
 await page.locator('.cdl-sidebar-child-link[href*="tab=theme-appearance"]').first().click();
 await page.locator('.cdl-theme-appearance').waitFor();
 assert.equal(await page.locator('input[name="theme_values[brand]"],select[name="theme_values[menu_id]"]').count(),0);
 // Validate the actual WP admin cascade; the previous browser fixture missed
 // generic module-list centering and oversized controls in live screenshots.
 const measureThemeRows = async () => page.locator('.cdl-theme-fields > .cdl-theme-field').evaluateAll(nodes => nodes.map(node => {
   const row=node.getBoundingClientRect(),label=node.querySelector('label').getBoundingClientRect(),control=node.querySelector('.cdl-theme-control').getBoundingClientRect();
   return {label:node.querySelector('label').textContent.trim(),inset:label.left-row.left,rowHeight:row.height,controlInset:row.right-control.right};
 }));
 let themeRows = await measureThemeRows();
 assert(themeRows.length>=3,'Installed theme fixture renders a vertical settings list');
 assert(themeRows.every(row=>row.inset>=-1 && row.inset<=14),'Field labels start at the left edge, not centered: '+JSON.stringify(themeRows));
 assert(themeRows.every(row=>row.controlInset>=-1 && row.controlInset<=14),'Controls share the right alignment: '+JSON.stringify(themeRows));
 assert(themeRows.every(row=>row.rowHeight<=92),'Rows remain aligned at Codela standard control sizes: '+JSON.stringify(themeRows));
 assert.equal(await page.locator('.cdl-theme-fields > .cdl-list-item').count(),0,'Compact rows do not inherit generic list-item styling');
 assert((await page.locator('.cdl-theme-shell').boundingBox()).width<=1085,'Theme panel respects its content column');
 if (await page.locator('input[name="theme_values[account_downloads_enabled]"]').count()) {
   assert(await page.getByText('Hesabımda indirmeleri göster',{exact:true}).count(),'Downloads label is localized when the deployed schema provides it');
 }
 assert(await page.locator('.cdl-theme-save-row .codela-btn').evaluate(el=>{const h=el.getBoundingClientRect().height;return h>=44&&h<=54;}),'Save button matches Codela native 44px touch target');

 await page.locator('input[name="theme_values[footer_text]"]').fill('Tarayıcı kabul notu');
 await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Kaydet',exact:true}).click()]);assert.equal(await page.locator('input[name="theme_values[accent_color]"]').count(),0,'Shared accent is not duplicated');assert.equal(await page.locator('input[name="theme_values[footer_text]"]').inputValue(),'Tarayıcı kabul notu');
 await page.goto(hub+'genel');await page.locator('input[name="sf_accent"]').fill('#234567');await Promise.all([page.waitForNavigation(),page.locator('.codela-save-bar button[type=submit]').click()]);assert.equal(await page.locator('input[name="sf_accent"]').inputValue(),'#234567');

 // Exercise the real WordPress media modal, including native compat autosave.
 await page.goto(base+'/wp-admin/upload.php?mode=grid');
 await page.locator('.attachments .attachment').first().click();
 let modal=page.locator('.media-modal');
 await modal.locator('input[type=checkbox][name$="[codela_sf_mobile_fill]"]').waitFor();
 const compatSaved=()=>page.waitForResponse(r=>r.url().includes('admin-ajax.php')&&(r.request().postData()||'').includes('action=save-attachment-compat'));
 let saved=await Promise.all([compatSaved(),modal.locator('input[type=checkbox][name$="[codela_sf_mobile_fill]"]').uncheck()]);
 assert.equal((await saved[0].json()).success,true,'Native media compat save accepts the image nonce');
 saved=await Promise.all([compatSaved(),modal.locator('select[name$="[codela_sf_focus]"]').selectOption('bottom-right')]);
 assert.equal((await saved[0].json()).success,true);
 await page.keyboard.press('Escape');
 await page.goto(base+'/wp-admin/upload.php?mode=grid');
 await page.locator('.attachments .attachment').first().click();
 modal=page.locator('.media-modal');
 assert.equal(await modal.locator('input[type=checkbox][name$="[codela_sf_mobile_fill]"]').isChecked(),false,'Mobile contain persists after a full page reload');
 assert.equal(await modal.locator('select[name$="[codela_sf_focus]"]').inputValue(),'bottom-right','Focal point persists through native media editing');
 if(process.env.SF_REPORT_DIR)await page.screenshot({path:process.env.SF_REPORT_DIR+'/image-framing-editor.png',fullPage:true});
 await page.keyboard.press('Escape');
 await page.goto(hub+'theme-demo');await page.locator('#codela-theme-demo').waitFor({state:'attached'});
  assert.equal(await page.locator('.cdl-theme-template-card').count(),2,'Two visual starter cards are always displayed');

  assert.equal(await page.locator('[data-preset-reset]').count(),2,'Each starter exposes the common test-reset controls');
  assert.equal(await page.locator('[data-template-preview]').count(),2,'Both starters expose zero-write preview links');
  const agencyHref=await page.locator('[data-template-preset="agency"] [data-template-preview]').getAttribute('href');
  assert(agencyHref.includes('codela_preset_preview=agency') && agencyHref.includes('_wpnonce='),'Agency preview is an authenticated virtual route');
  const [agencyPopup]=await Promise.all([
    page.context().waitForEvent('page'),
    page.locator('[data-template-preset="agency"] [data-template-preview]').click(),
  ]);
  await agencyPopup.locator('.codela-preset-preview-bar').waitFor();
  assert.equal(await agencyPopup.locator('.codela-preset-preview-bar nav a').count(),4,'Virtual preview contains the real four-page Agency navigation');
  assert((await agencyPopup.locator('.codela-page-layout').count())===1,'Virtual Agency preview renders editable Codela sections without a stored page');
  await agencyPopup.close();
  await page.locator('[data-template-preset="agency"] [data-preset-reset]').click();
  await page.locator('#cdl-preset-reset-dialog[open] [data-reset-summary]').waitFor();
  await page.waitForFunction(()=>!!document.querySelector('#cdl-preset-reset-dialog [data-reset-effects]')?.textContent);
  assert(await page.locator('[data-reset-submit]').isDisabled(),'Inventory cannot reset data until the administrator types a confirmation');
  await page.locator('[data-reset-cancel]').click();
  assert(!(await page.locator('#cdl-preset-reset-dialog').evaluate(d=>d.open)),'Reset inventory closes without changing site data');

  assert.equal(await page.locator('.cdl-theme-template-preview img').count(),2,'Both starter previews are real images');
  const previewImages=await page.locator('.cdl-theme-template-preview img').evaluateAll(async images=>{
    return await Promise.all(images.map(async img=>{
      img.loading='eager';
      try{await img.decode();return {ok:img.naturalWidth>100,src:img.currentSrc};}
      catch(e){return {ok:false,src:img.currentSrc,error:String(e)};}
    }));
  });
  assert(previewImages.every(img=>img.ok),'Bundled starter illustrations load: '+JSON.stringify(previewImages));
  const desktopCards=await page.locator('.cdl-theme-template-card').evaluateAll(cards=>cards.map(x=>x.getBoundingClientRect().x));
  assert(desktopCards[1]-desktopCards[0]>180,'Template cards are side by side on desktop');
  assert(await page.locator('#codela-theme-demo [data-demo-start]').isDisabled(),'Completed demo cannot import again');
 assert.equal(await page.locator('#codela-theme-demo progress').getAttribute('value'),await page.locator('#codela-theme-demo progress').getAttribute('max'));
 await page.setViewportSize({width:390,height:844});await page.goto(hub+'theme');
  const mobileCards=await page.locator('.cdl-theme-template-card').evaluateAll(cards=>cards.map(x=>({x:x.getBoundingClientRect().x,y:x.getBoundingClientRect().y})));
  assert(Math.abs(mobileCards[1].x-mobileCards[0].x)<12&&mobileCards[1].y>mobileCards[0].y+120,'Template cards stack on mobile');
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile theme hub fits');
 if(process.env.SF_REPORT_DIR){fs.mkdirSync(process.env.SF_REPORT_DIR,{recursive:true});await page.screenshot({path:process.env.SF_REPORT_DIR+'/theme-hub-mobile.png',fullPage:true});}
 await page.goto(hub+'theme-demo');if(process.env.SF_REPORT_DIR)await page.screenshot({path:process.env.SF_REPORT_DIR+'/theme-demo-mobile.png',fullPage:true});
 await page.locator('.cdl-theme-template-card[data-active="1"] [data-template-visit]').click();await page.locator('.sf-section').first().waitFor();assert.equal(await page.locator('.codela-page-layout').count(),1);assert.equal(await page.locator('.sf-section').count(),5);
 assert.equal(await page.locator('script[src*="header-notifications.js"],script[src*="theme-demo"],script[src*="page-sections-editor"],link[href*="theme-settings.css"]').count(),0,'Admin importer assets never reach shoppers');
 // Finish the native cross-document transition before capturing the complete document.
 await page.evaluate(async()=>{await document.fonts.ready;await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));if(document.activeViewTransition)await document.activeViewTransition.finished;await Promise.all(document.getAnimations().filter(a=>Number.isFinite(a.effect?.getComputedTiming().endTime)).map(a=>a.finished.catch(()=>{})));});
 const geometry=await page.evaluate(()=>({hero:document.querySelector('.sf-section--hero').getBoundingClientRect().height,height:document.documentElement.scrollHeight,footer:document.querySelector('.sf-footer').getBoundingClientRect().bottom+scrollY}));
 assert(geometry.hero>=460,'Demo uses the real full-height gallery');assert(geometry.height-geometry.footer<220,'No empty document tail after the footer');
 if(process.env.SF_REPORT_DIR){fs.writeFileSync(process.env.SF_REPORT_DIR+'/demo-geometry.json',JSON.stringify(geometry));await page.screenshot({path:process.env.SF_REPORT_DIR+'/demo-home-mobile.png',fullPage:true,animations:'disabled'});}

 const fixture=JSON.parse(fs.readFileSync(process.env.SF_REPORT_DIR+'/theme-setup.json','utf8'));
 await page.goto(base+'/?add-to-cart='+fixture.simple_product,{waitUntil:'networkidle'});
 await page.goto(fixture.cart_url);await page.locator('.wc-block-cart-items__row').first().waitFor();
 await page.goto(fixture.checkout_url);await page.locator('.wc-block-checkout__form').waitFor();await page.locator('.wc-block-components-checkout-place-order-button').waitFor();
 
  await page.goto(hub+'theme-demo');
  await page.locator('.cdl-theme-template-card[data-template-preset="agency"] [data-template-choice]').click();
  await page.waitForFunction(()=>document.querySelector('[data-template-preset="agency"]')?.classList.contains('is-active'));
  // The isolated setup fixture intentionally upgrades an older Storefront
  // package (0.1.157), which predates Card Swap/3D Scroll renderers. WordPress
  // integration above verifies the saved layout/assigned page IDs directly;
  // the browser checks the authenticated selection and reachable homepage.
  const agencyPage=await page.request.get(base+'/');
  assert.equal(agencyPage.status(),200,'Activated Agency homepage is reachable');
  await page.locator('.cdl-theme-template-card[data-template-preset="commerce"] [data-template-choice]').click();
  await page.waitForFunction(()=>document.querySelector('[data-template-preset="commerce"]')?.classList.contains('is-active'));
  const shopPage=await (await page.request.get(base+'/')).text();
  assert(shopPage.includes('sf-section--hero'),'Selected shop starter restored without data loss');
 
 // Exercise the optional Brain shell in actual WordPress, without affecting the ordinary admin.
 await page.goto(hub+'genel');
 const brainToggle=page.locator('input[name="standalone_brain_enabled"]');
 assert.equal(await brainToggle.isChecked(),false,'Standalone access defaults off');
 const off=await page.request.get(base+'/brain/',{maxRedirects:0});
 assert(!(await off.text()).includes('codela-standalone-brain'),'Disabled route does not render a management panel');
 await brainToggle.check();
 await Promise.all([page.waitForNavigation(),page.locator('.codela-save-bar button[type=submit]').click()]);
 assert.equal(await brainToggle.isChecked(),true,'Admin opt-in persists');
 const anon=await browser.newContext();
 try {
   const response=await anon.request.get(base+'/brain/',{maxRedirects:0});
   assert([301,302,303,307,308].includes(response.status()),'Anonymous request is redirected to authentication; status='+response.status()+' url='+response.url()+' location='+response.headers().location);
   assert((response.headers()['cache-control']||'').includes('no-store'),'Anonymous Brain response is not cached');
   assert(!(await response.text()).includes('codela-standalone-brain'),'No management markup in anonymous response');
 } finally { await anon.close(); }
 // Inspect the initial HTTP document before any JavaScript can repair it.
 const initialBrain=await page.request.get(base+'/brain/');
 const initialHtml=await initialBrain.text();
 assert(initialHtml.includes('Brain acceptance open') && initialHtml.includes('Brain acceptance review'),'First HTML includes both persisted pending requests');
 assert((initialBrain.headers()['cache-control']||'').includes('no-store'));
 assert((initialBrain.headers()['x-robots-tag']||'').includes('noindex'));
 await page.goto(base+'/brain/');
 const readerAccountHref=await page.locator('.cdl-workspace-account').getAttribute('href');
 assert(readerAccountHref,'Account destination is available for access regression');
 const reader=await browser.newContext();
 try {
   const readerPage=await reader.newPage();
   await readerPage.goto(base+'/wp-login.php');
   await readerPage.locator('#user_login').fill('brain-reader');
   await readerPage.locator('#user_pass').fill('reader-local-test');
   await Promise.all([readerPage.waitForNavigation(),readerPage.locator('#wp-submit').click()]);
   const forbidden=await reader.request.get(base+'/brain/');
   assert.equal(forbidden.status(),403,'Authenticated non-admin is forbidden');
   assert(!(await forbidden.text()).includes('Brain acceptance open'),'No private records in forbidden response');
   await readerPage.goto(new URL(readerAccountHref,base).href);
   assert.equal(await readerPage.locator('a[href*="/brain/"]').count(),0,'Non-admin account and header have no Brain entry');
 } finally {await reader.close();}
 await page.goto(base+'/brain/');
 await page.locator('body.codela-standalone-brain .codela-wrap[data-view="brain"]').waitFor();
 assert.equal(await page.locator('#adminmenu,#wpadminbar').count(),0,'Standalone shell does not duplicate WordPress chrome');
 assert.equal(await page.locator('.cdl-management-header .codela-primary-nav').count(),0,'Standalone Brain has no admin section selector');
 assert.equal(await page.locator('.cdl-management-header [data-cdl-menu-view]').count(),0,'No Modules or Settings tabs in standalone header');
 assert.equal(await page.locator('.cdl-settings-sidebar [data-cdl-menu-view]').count(),0,'No duplicate sidebar section selector');
 assert.equal(await page.locator('.cdl-workspace-brand img').count(),1,'One shared brand mark');
 assert.equal(await page.locator('.cdl-workspace-account .sf-agency-account-icon').count(),1,'Actual Agency account icon links directly to account');
 const accountHref=await page.locator('.cdl-workspace-account').getAttribute('href');
 assert(accountHref && !accountHref.includes('/wp-admin/'),'Profile is a customer-account destination');
 assert.equal(await page.locator('[data-cdl-search-toggle],.cdl-header-notif__btn,[data-cdl-appearance-toggle],.cdl-account-menu').count(),0,'No front search, notification, appearance switch or account popup');
 assert.equal(await page.locator('script[src*="header-notifications.js"]').count(),0,'No front polling controller');
 assert.equal(await page.locator('.cdl-compact-header .cdl-agency-glass').count(),2,'Exactly two header glass capsules');
 assert.equal(await page.locator('link#codela-agency-materials-css').count(),1,'Canonical Agency stylesheet loaded once');
 // Change appearance only through the existing settings control and verify both hosts.
 for(const mode of ['light','dark']) {
   await page.goto(hub+'genel');
   const control=page.locator('input[name="appearance_mode"][value="'+mode+'"]');
   if(!(await control.isChecked())){
     await control.check({force:true});
     await page.waitForFunction(()=>!document.querySelector('input[name="appearance_mode"]').disabled);
   }
   await page.goto(base+'/brain/');
   assert(await page.evaluate(mode=>document.body.classList.contains('codela-theme-'+mode),mode),'Shared appearance setting persists');
   for(const width of [320,390,1280]) {
     await page.setViewportSize({width,height:900});
     assert(await page.locator('.cdl-workspace-brand').isVisible(),'Brand remains visible at '+width);
     const rhythm=await page.evaluate(()=>{
       const header=document.querySelector('.cdl-management-header');
       const wrap=document.querySelector('.codela-wrap[data-view="brain"]');
       const layout=wrap.querySelector('.cdl-settings-layout');
       return {gap:layout.getBoundingClientRect().top-header.getBoundingClientRect().bottom,gutter:parseFloat(getComputedStyle(wrap).paddingLeft)};
     });
     assert(Math.abs(rhythm.gap-(width<=739?26:28))<=1,'Agency header/content rhythm at '+width+': '+JSON.stringify(rhythm));
     assert.equal(rhythm.gutter,width<=739?18:20,'Agency content gutter');
     if(mode==='dark'){
     const material=await page.evaluate(()=>{
       const header=document.querySelector('.cdl-compact-header');
       const brand=header.querySelector('.cdl-workspace-brand');
       const tools=header.querySelector('.cdl-compact-header__right');
       const card=document.querySelector('.cdl-brain-panel');
       const style=el=>getComputedStyle(el);
       return {outer:style(header).backgroundColor,outerShadow:style(header).boxShadow,outerBorder:style(header).borderTopWidth,brand:style(brand).backgroundImage,tools:style(tools).backgroundImage,card:style(card).backgroundImage,expected:style(card).getPropertyValue('--cdl-agency-card-background').trim(),sheet:style(brand).backdropFilter};
     });
     assert.equal(material.outer,'rgba(0, 0, 0, 0)','No outer header surface');
     assert.equal(material.outerShadow,'none');
     assert.equal(material.outerBorder,'0px');
     assert.equal(material.brand,material.tools,'Both capsules share one material');
     assert(material.brand.includes('linear-gradient')&&material.sheet.includes('blur(20px)'),'Approved Final Glass layers');
     const portalCardMaterial=await page.evaluate(async()=>{
       const asset=document.querySelector('link#codela-agency-materials-css').href;
       const url=new URL(asset);url.pathname=url.pathname.replace('codela-agency-materials.css','codela-client-portal.css');
       const response=await fetch(url);if(!response.ok)throw new Error('Missing real Client Portal stylesheet');
       const sheet=document.createElement('style');sheet.textContent=await response.text();document.head.append(sheet);
       const portal=document.createElement('div');portal.className='cdl-client-portal';portal.style.position='absolute';portal.style.visibility='hidden';
       const card=document.createElement('div');card.className='cdl-cp-surface';portal.append(card);document.body.append(portal);
       const props=['backgroundImage','borderTopColor','borderTopWidth','borderTopLeftRadius','boxShadow'];
       const read=el=>Object.fromEntries(props.map(key=>[key,getComputedStyle(el)[key]]));
       const result={portal:read(card),brain:read(document.querySelector('.cdl-brain-panel'))};
       portal.remove();sheet.remove();return result;
     });
     assert.deepEqual(portalCardMaterial.brain,portalCardMaterial.portal,'Real Client Portal card material and Brain card are identical');
     }
     const styles=await page.locator('.cdl-compact-header .cdl-agency-glass :is(.cdl-iconbtn,.cdl-sidebar-toggle)').evaluateAll(nodes=>nodes.map(el=>{
       const s=getComputedStyle(el);
       return {background:s.backgroundColor,image:s.backgroundImage,shadow:s.boxShadow,blur:s.backdropFilter,border:s.borderTopWidth};
     }));
     assert.equal(styles.length,2,'Only profile and menu controls');
     for(const style of styles) assert.deepEqual(style,{background:'rgba(0, 0, 0, 0)',image:'none',shadow:'none',blur:'none',border:'0px'},'Inner control has no independent glass');
     assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No horizontal overflow at '+width);
     if(width<=1100) {
       await page.locator('.cdl-sidebar-toggle').click();
       const menu=page.locator('#cdl-sidebar-popup-overlay.is-open');
       await menu.waitFor();
       assert.equal(await page.locator('.cdl-management-header [data-cdl-menu-view]').count(),0,'Standalone has no primary admin navigation');
       assert.equal(await menu.locator('[data-cdl-menu-view]').count(),0,'Contextual menu has no duplicate primary navigation');
       assert.equal(await menu.locator('.cdl-sidebar-popup-head-title').textContent(),await page.locator('.cdl-management-header').getAttribute('data-cdl-menu-title'));
       assert(await menu.evaluate(el=>el.matches(':modal')),'Native top layer, same as public menu');
       assert((await menu.locator('.cdl-sidebar-popup-close').evaluate(el=>getComputedStyle(el).backdropFilter)).includes('blur'),'Shared glass close control');
       assert((await menu.evaluate(el=>getComputedStyle(el).backgroundImage)).includes('radial-gradient'),'Shared editorial menu surface');
       assert(await page.locator('.cdl-management-header').evaluate(el=>{const r=el.getBoundingClientRect();return !el.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));}),'Header controls are behind modal, not in menu');
       assert.equal(await menu.locator('.cdl-sidebar-popup-close').count(),1);
       const cover=await menu.boundingBox();
       assert(cover.x===0 && cover.y===0 && cover.width===width && cover.height===900,'Full-screen menu surface');
       assert.equal(await menu.locator('.cdl-sidebar-popup-action').count(),0,'No front action clones');
       assert(await menu.locator('a[href*="tab=client-portal"]').isVisible());
       if(process.env.SF_REPORT_DIR)await page.screenshot({path:process.env.SF_REPORT_DIR+'/brain-menu-'+width+'-'+mode+'.png',fullPage:true});
       await menu.locator('.cdl-sidebar-popup-close').click();
       await page.locator('#cdl-sidebar-popup-overlay').waitFor({state:'hidden'});
     }else{
       assert(!(await page.locator('.cdl-sidebar-toggle').isVisible()));
       assert(await page.locator('.cdl-settings-sidebar').isVisible(),'Same navigation on desktop');
     }
   }
 }
 await page.setViewportSize({width:390,height:844});
 await page.evaluate(()=>window.brainNavigationProbe=true);
 const menu=page.locator('#cdl-sidebar-popup-overlay.is-open');
 const header=page.locator('.cdl-management-header');
 const section=view=>header.locator('[data-cdl-menu-view="'+view+'"]');
 const toggle=header.locator('.cdl-sidebar-toggle');
 await toggle.click();
 await menu.locator('a[href*="tab=client-portal"]').click();
 await page.locator('.cdl-portal-tabs').waitFor();
 await page.waitForURL(/tab=client-portal/);
 assert(await page.evaluate(()=>window.brainNavigationProbe),'Existing Brain AJAX navigation');
 await toggle.click();
 await menu.locator('.cdl-menu-section-items a[href*="tab=inbox"]').first().click();
 await page.getByText('Brain acceptance open',{exact:true}).first().waitFor();
 await page.waitForURL(/tab=inbox/);
 assert(await page.evaluate(()=>window.brainNavigationProbe),'Projects return keeps the document');
 // Technical settings remain in WordPress admin; no standalone header tab.
 await toggle.click();
 await menu.locator('.cdl-sidebar-popup-close').click();
 await page.goto(hub+'genel');
 assert(page.url().includes('/wp-admin/admin.php'));
 assert.equal(await page.locator('body.codela-standalone-brain').count(),0);
 assert.equal(await header.locator('.cdl-admin-brand').count(),0,'No redundant admin logo');
 assert.equal(await header.locator('[data-cdl-menu-view]').count(),3,'WordPress admin retains the full section registry');
 assert.equal(await header.locator('.codela-primary-nav__link.is-active').getAttribute('data-cdl-menu-view'),'settings');
 assert.equal(await header.locator('[data-cdl-search-toggle]').count(),1,'Admin search in header');
 assert.equal(await header.locator('.cdl-header-notif__btn').count(),0,'Notifications belong to Brain only');
 await page.evaluate(()=>window.adminNavigationProbe=true);
 await toggle.click();
 await menu.locator('.cdl-menu-section-items a[href*="tab=genel"]').waitFor();
 assert.equal(await menu.locator('.cdl-menu-group-toggle[aria-expanded="true"]').count(),0,'Groups start collapsed');
 const storefrontGroup=menu.locator('.cdl-settings-sidebar-group-parent[data-group="codela-storefront"]');
 await storefrontGroup.locator('.cdl-menu-group-toggle').click();
 assert(await storefrontGroup.locator('.cdl-sidebar-children').isVisible(),'Storefront child links expand');
 await storefrontGroup.locator('.cdl-menu-group-toggle').click();
 assert(!(await storefrontGroup.locator('.cdl-sidebar-children').isVisible()),'Storefront child links collapse');
 await menu.locator('.cdl-sidebar-popup-close').click();
 await section('modules').click();
 await page.waitForURL(/view=modules/);
 await page.locator('.cdl-settings-sidebar[data-cdl-menu-section="modules"]').waitFor({state:'attached'});
 assert(await page.evaluate(()=>window.adminNavigationProbe),'Admin section switching preserves AJAX document');
 assert.equal(await toggle.getAttribute('aria-expanded'),'false','Section switch closes old menu');
 await toggle.click();
 await menu.locator('.cdl-menu-section-items [data-filter="all"]').waitFor();
 await menu.locator('.cdl-sidebar-popup-close').click();
 await section('brain').click();
 await page.waitForURL(/view=brain/);
 await page.locator('.cdl-settings-sidebar[data-cdl-menu-section="brain"]').waitFor({state:'attached'});
 await toggle.click();
 await menu.locator('.cdl-menu-section-items a[href*="tab=inbox"]').first().click();
 await page.getByText('Brain acceptance review',{exact:true}).first().waitFor();
 assert.equal(await page.locator('body.codela-standalone-brain').count(),0,'Admin remains in admin context');
 assert(await page.evaluate(()=>window.adminNavigationProbe),'Admin stays in same document');
 await page.goto(base+'/brain/');
 await Promise.all([page.waitForNavigation(),page.locator('.cdl-workspace-account').click()]);
 assert.equal(new URL(page.url()).pathname,new URL(accountHref).pathname,'Profile goes to actual account without popup');
 await page.locator('.cdl-cp-account-actions a[href*="/brain/"]').waitFor();
 assert.equal(await page.locator('#codela-private-workspace-boundary').count(),1,'Private workspace entry opts out before the browser captures a snapshot');
 await page.evaluate(()=>{
   sessionStorage.removeItem('brain-return-native-transition');
   addEventListener('pageswap',event=>sessionStorage.setItem('brain-return-native-transition',event.viewTransition?'active':'none'),{once:true});
 });
 await Promise.all([page.waitForNavigation(),page.locator('.cdl-cp-account-actions a[href*="/brain/"]').click()]);
 assert.equal(await page.evaluate(()=>sessionStorage.getItem('brain-return-native-transition')),'none','Real account-to-Brain navigation does not start a native cross-document animation');
 await page.locator('body.codela-standalone-brain .cdl-brain-panel').waitFor();
 await page.goto(hub+'genel');
 await brainToggle.uncheck();
 await Promise.all([page.waitForNavigation(),page.locator('.codela-save-bar button[type=submit]').click()]);
 assert.equal(await brainToggle.isChecked(),false,'One switch restores original access behavior');
 assert.deepEqual(errors,[]);console.log('Real admin saves, visual template catalog, agency/shop switching, native menu manager and mobile frontend passed.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

