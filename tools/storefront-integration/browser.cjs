// Real WP/Woo/Codela, disposable loopback site only. No live-store writes.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const {chromium,webkit}=require('playwright');
const dir=process.env.SF_REPORT_DIR;
const seed=JSON.parse(fs.readFileSync(dir+'/seed.json','utf8'));
const origin='http://127.0.0.1:8888';
const report={versions:seed.versions,engine:process.env.SF_ENGINE||'chromium',checks:[]};
const check=(name,data={})=>{report.checks.push({name,...data});console.log('INTEGRATION_CHECK '+JSON.stringify(report.checks.at(-1)));};
function collectFrontendError(errors,e){
 if(e.message==='ResizeObserver loop completed with undelivered notifications.'){
  (report.browserNotifications??=[]).push(e.message);return;
 }
 errors.push(e.message);
}
function mode(name){for(const kind of ['cart','checkout'])execFileSync('wp',['--path='+process.env.SF_WP_DIR,'option','update','woocommerce_'+kind+'_page_id',String(seed.pageIds[name+'-'+kind])],{stdio:'pipe'});}
async function cart(context){const r=await context.request.get(origin+'/wp-json/wc/store/v1/cart');assert(r.ok());return r.json();}
async function post(context,path,data,ok=true){
 const initial=await context.request.get(origin+'/wp-json/wc/store/v1/cart');
 const r=await context.request.post(origin+'/wp-json/wc/store/v1/cart/'+path,{headers:{Nonce:initial.headers().nonce},data});
 if(ok)assert(r.ok(),path+': '+await r.text());else assert(r.status()>=400,'Expected real Woo validation failure');
 return r;
}
async function clear(context){for(const item of (await cart(context)).items)await post(context,'remove-item',{key:item.key});}
async function openCart(page){await page.locator('[data-panel="cart"]:visible').first().click();await page.locator('#sf-panel[open]').waitFor();await page.locator('#sf-cart[hidden]').waitFor({state:'detached'});}
async function badge(page,count){await page.waitForFunction(n=>[...document.querySelectorAll('.sf-badge')].every(e=>e.textContent===(n?String(n):'')),count);}
async function quantity(page,n){await page.waitForFunction(n=>window.wp?.data?.select(window.wc?.wcBlocksData?.cartStore || 'wc/store/cart')?.getCartData()?.items?.[0]?.quantity===n,n);}
async function close(page){await page.keyboard.press('Escape');await page.locator('#sf-panel').waitFor({state:'hidden'});}
async function typeValue(input,value){await input.click();await input.press('ControlOrMeta+A');await input.pressSequentially(value);await input.press('Tab');assert.equal(await input.inputValue(),value);}
(async()=>{
 const browser=await (report.engine==='webkit'?webkit:chromium).launch();
 let page;
 try{
  const context=await browser.newContext({viewport:{width:1280,height:900}});
  page=await context.newPage();const errors=[];page.on('pageerror',e=>collectFrontendError(errors,e));
  // Native archive form: existing dialog, category scope, server prices and ordering.
  await page.setViewportSize({width:390,height:844});
  for (const url of [seed.shop,seed.category]) {
   await page.goto(url,{waitUntil:'networkidle'});
   assert.equal(await page.locator('.sf-filter-trigger:visible').count(),1);
   assert.equal(await page.locator('.sf-content .woocommerce-ordering').count(),0,'Sort moved into the one filter panel');
   assert.equal(await page.locator('.sf-content .woocommerce-breadcrumb').count(),0,'Compact archive heading');
   await page.locator('.sf-filter-trigger').click();
   await page.locator('#sf-filters:not([hidden])').waitFor();
   assert.equal(await page.locator('dialog').count(),1);
   await page.locator('#sf-catalog-order').selectOption('price-desc');
   await page.locator('#sf-filters [name=min_price]').fill('15');
   await page.locator('#sf-filters [name=max_price]').fill('25');
   await Promise.all([page.waitForURL(/min_price=15/),page.locator('#sf-filters button[type=submit]').click()]);
   await page.waitForLoadState('networkidle');
   const titles=await page.locator('.sf-content .woocommerce-loop-product__title').allTextContents();
   assert(titles.some(t=>t.includes('CI Simple')),'Actual Woo includes price 20');
   assert(!titles.some(t=>t.includes('CI Cheap')||t.includes('CI Expensive')),'Actual Woo excludes prices 10 and 30');
   assert.equal(new URL(page.url()).pathname,new URL(url).pathname,'Category scope retained on submit');
   await page.locator('.sf-filter-trigger').click();
   assert.equal(await page.locator('#sf-catalog-order').inputValue(),'price-desc');
   assert.equal(await page.locator('#sf-filters [name=min_price]').inputValue(),'15');
   if(url===seed.category)await page.screenshot({path:dir+'/'+report.engine+'-catalog-filters.png'});
   await Promise.all([page.waitForURL(url),page.locator('#sf-filters .sf-filter-actions a').click()]);
   await page.waitForLoadState('networkidle');
  }
  await page.goto(seed.category+'?orderby=price-desc&min_price=&max_price=',{waitUntil:'networkidle'});
  const archiveNames=await page.locator('.sf-content .woocommerce-loop-product__title').allTextContents();
  assert(archiveNames[0].includes('CI Expensive')&&archiveNames[1].includes('CI Simple')&&archiveNames[2].includes('CI Cheap'),'Real descending order and empty/unbounded GET prices');
  check('Native shop/category header Filters, scoped price GET, persisted controls, reset and empty bounds');
  let cardPaint,menuX;
  for(const [name,url,selector] of [
   ['home',origin+'/','.sf-selection ul.products'],['shop',seed.shop,'.sf-content ul.products'],
   ['category',seed.category,'.sf-content ul.products'],
   ['search',origin+'/?s=CI&post_type=product','.sf-content ul.products'],
   ['related',seed.products.simple.url,'.related ul.products'],
  ]){
   await page.goto(url,{waitUntil:'networkidle'});
   if(name==='related')assert.equal(await page.locator('.sf-product-sheet-toggle').getAttribute('aria-expanded'),'false','Recommendations outside the closed sheet');
   const grid=page.locator(selector).first();assert(await grid.locator('li.product').count()>0,name+' native cards');
   const paint=await grid.locator('li.product:has(a.button)').first().evaluate(el=>{
    const img=getComputedStyle(el.querySelector('img')),title=getComputedStyle(el.querySelector('.woocommerce-loop-product__title')),button=getComputedStyle(el.querySelector('.button'));
    return{ratio:img.aspectRatio,fit:img.objectFit,bg:img.backgroundColor,radius:img.borderRadius,title:title.fontSize,lines:title.webkitLineClamp,button:button.backgroundColor};
   });
   assert.equal(paint.ratio,'1 / 1');assert.equal(paint.fit,'contain');assert.equal(paint.lines,'2');
   assert.equal(paint.bg,'rgba(0, 0, 0, 0)','No second card image fill');
   assert.equal(await grid.locator('.sf-product-card-footer').count(),await grid.locator('li.product').count(),'Every native card has one shared footer');
   assert.equal(await grid.locator('li.outofstock .button').count(),0,'Stockless cards have no action');
   assert.equal(await grid.locator('li.outofstock .sf-product-stock').count(),await grid.locator('li.outofstock').count(),'Stockless badge retained');
   const compactAction=grid.locator('li.product:has(a.button.sf-ui-icon-button--soft)');
   const detail=await ((await compactAction.count())?compactAction.first():grid.locator('li.product:has(a.button)').first()).evaluate(el=>{
    const footer=el.querySelector('.sf-product-card-footer'),price=footer.querySelector('.price'),button=footer.querySelector('.button');
    const p=price.getBoundingClientRect(),b=button.getBoundingClientRect();
    const glyph=button.querySelector('.sf-icon'),g=glyph?.getBoundingClientRect();
    const paint=e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return{width:r.width,height:r.height,background:s.backgroundColor,border:s.borderTopWidth,borderColor:s.borderTopColor,radius:s.borderRadius,shadow:s.boxShadow};};
    return{compact:button.matches('.product_type_simple.add_to_cart_button,.product_type_variable'),priceBottom:p.bottom,actionTop:b.top,width:el.getBoundingClientRect().width,actionWidth:b.width,actionHeight:b.height,priceX:p.x,actionX:b.x,secondary:button.classList.contains('sf-ui-button--secondary'),titleFont:getComputedStyle(el.querySelector('h2')).fontFamily,surface:button.classList.contains('sf-ui-surface'),titleWeight:getComputedStyle(el.querySelector('h2')).fontWeight,
     iconButton:button.classList.contains('sf-ui-icon-button--soft'),glyph:g?{width:g.width,height:g.height,centerX:g.x+g.width/2-b.x-b.width/2,centerY:g.y+g.height/2-b.y-b.height/2,margin:getComputedStyle(glyph).margin,marginBottom:getComputedStyle(glyph).marginBottom,display:getComputedStyle(glyph).display,position:getComputedStyle(glyph).position,transform:getComputedStyle(glyph).transform,objectFit:getComputedStyle(glyph).objectFit,boxSizing:getComputedStyle(glyph).boxSizing,rect:{x:g.x,y:g.y},target:{x:b.x,y:b.y}}:null,
     accessibleName:button.querySelector('.screen-reader-text')?.textContent?.trim()||'',nativeHref:button.getAttribute('href'),nativeProductId:button.getAttribute('data-product_id'),
     actionPaint:paint(button),headerPaint:paint(document.querySelector('.sf-menu-trigger'))};
   });
   assert(!/Georgia|Times/.test(detail.titleFont));assert(detail.actionHeight>=44);
   if(detail.compact){
    assert(detail.iconButton,'Simple/variable must use shared soft IconButton');
    assert.equal(detail.actionWidth,44,'Native IconButton 44px hit target');
    assert.equal(detail.actionHeight,44);
    assert.deepEqual(detail.actionPaint,detail.headerPaint,'Native Woo action and Header share actual IconButton material');
    assert(detail.glyph && detail.glyph.width===22 && detail.glyph.height===22,'One 22px SVG glyph');
    assert(Math.abs(detail.glyph.centerX)<.5 && Math.abs(detail.glyph.centerY)<.5,'Native glyph centered in shared target: '+JSON.stringify(detail.glyph));
    assert(detail.accessibleName.length>0 && detail.nativeHref,'Accessible label and native URL retained');
    assert(detail.priceX<detail.actionX,'Compact native price/action share the row');
   }else{
    assert(detail.secondary && detail.surface,'Grouped/external remain shared text Button');
    assert(detail.actionTop>=detail.priceBottom-1,'Grouped/external action retains its visible full-width row');
   }
   assert.equal(detail.titleWeight,'500');
   if(name==='home')console.log('ICON_DIAG '+JSON.stringify({engine:report.engine,context:name,detail}));
   (report.catalogCards??=[]).push({context:name,paint,detail});
   if(cardPaint)assert.deepEqual(paint,cardPaint,name+' shares card paint');else cardPaint=paint;
   assert.equal(await grid.evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length),2);
   const pos=await page.locator('.sf-header').evaluate(el=>({logo:el.querySelector('.sf-brand').getBoundingClientRect().x,menu:el.querySelector('.sf-header-menu').getBoundingClientRect().x}));
   assert(pos.logo<pos.menu);if(menuX!==undefined)assert(Math.abs(menuX-pos.menu)<1);else menuX=pos.menu;
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No mobile overflow: '+name);
   if(name==='home'){
    assert(await grid.locator('li.product > a.woocommerce-loop-product__link > img').evaluateAll(es=>es.length>0 && es.every(e=>e.loading==='lazy')),'Deferred home product photography (not the eager inline UI icons)');
    assert.equal(await page.locator('.sf-hero-art img').getAttribute('fetchpriority'),'high');
   }
   if(name==='related'){
    assert.equal(await page.locator('.sf-header .sf-actions a:visible').count(),1,'Product exposes Cart only');
    const parity=await page.locator('.sf-header').evaluate(el=>{
     const read=e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return{width:r.width,height:r.height,background:s.backgroundColor,image:s.backgroundImage,border:s.borderTopWidth,radius:s.borderRadius,shadow:s.boxShadow,filter:s.webkitBackdropFilter||s.backdropFilter};};
     return{menu:read(el.querySelector('.sf-menu-trigger')),cart:read(el.querySelector('.sf-cart-trigger')),group:read(el.querySelector('.sf-actions'))};
    });
    assert.deepEqual(parity.cart,parity.menu,'Real Woo Cart/Menu share the same soft IconButton');
    assert.equal(parity.cart.width,44);assert.equal(parity.cart.height,44);
    assert.equal(parity.group.width,44);assert.equal(parity.group.background,'rgba(0, 0, 0, 0)');assert.equal(parity.group.shadow,'none');
    report.headerIconButtons=parity;
   }
   await page.screenshot({path:dir+'/'+report.engine+'-shared-'+name+'.png',fullPage:true});
   // Native Woo image/title anchor now exposes a transparent full-card click
   // target. Verify price and white space point to details, Woo buttons don't.
   const firstCard=grid.locator('li.product').first();
   // Fixed mobile dock legitimately occupies the bottom ~60px of the screen;
   // scrollIntoViewIfNeeded() regards that occluded area as visible.
   // Center the card before hit testing so clicks measure card/link stacking,
   // not the persistent navigation overlay.
   await firstCard.evaluate(el=>el.scrollIntoView({block:'center',inline:'nearest',behavior:'auto'}));
   await page.waitForTimeout(130);
   const hits=await firstCard.evaluate(el=>{
    const native=el.querySelector(':scope > a.woocommerce-loop-product__link');
    const footer=el.querySelector('.sf-product-card-footer');
    const price=footer?.querySelector('.price');
    const action=footer?.querySelector('a.button');
    if(!native||!footer||!price)return {missing:true};
    const hit=(x,y)=>document.elementFromPoint(x,y)?.closest('a')||null;
    const center=e=>{const r=e.getBoundingClientRect();return [r.x+r.width/2,r.y+r.height/2];};
    const [px,py]=center(price),[fx,fy]=center(footer);
    const fr=footer.getBoundingClientRect();
    const bottom=hit(fr.x+3,fr.bottom-3);
    const actionHit=action?hit(...center(action))===action:true;
    const describe=(x,y)=>{const e=document.elementFromPoint(x,y);return e?{tag:e.tagName,classes:String(e.className||'').slice(0,160),href:e.closest('a')?.href||null,rect:e.getBoundingClientRect().toJSON()}:null;};
    const aRect=action?.getBoundingClientRect(),nRect=native.getBoundingClientRect(),cRect=el.getBoundingClientRect();
    return {price:hit(px,py)===native,footer:hit(fx,fy)===native || (action && hit(fx,fy)===action),
      bottom:bottom===native,action:actionHit,oneDetailAnchor:el.querySelectorAll(':scope > a.woocommerce-loop-product__link').length===1,
      href:native.href,diagnostics:{price:describe(px,py),footer:describe(fx,fy),button:aRect?describe(aRect.x+aRect.width/2,aRect.y+aRect.height/2):null,
       native:{rect:nRect.toJSON(),position:getComputedStyle(native).position,zIndex:getComputedStyle(native).zIndex,afterZ:getComputedStyle(native,'::after').zIndex,afterPosition:getComputedStyle(native,'::after').position},
       footerStyle:{position:getComputedStyle(footer).position,zIndex:getComputedStyle(footer).zIndex,pointerEvents:getComputedStyle(footer).pointerEvents},
       card:cRect.toJSON(),viewport:{width:innerWidth,height:innerHeight}}};
   });
   assert(!hits.missing&&hits.price&&hits.footer&&hits.bottom&&hits.action&&hits.oneDetailAnchor,name+' native Woo card hit-area: '+JSON.stringify(hits));
   (report.catalogHitAreas??=[]).push({context:name,...hits});
   if(name==='home'){
    const price=firstCard.locator('.sf-product-card-footer .price');
    await price.scrollIntoViewIfNeeded();
    const box=await price.boundingBox();assert(box,'Native price box is visible');
    await Promise.all([page.waitForURL(hits.href,{waitUntil:'domcontentloaded'}),page.mouse.click(box.x+box.width/2,box.y+box.height/2)]);
    assert.equal(page.url(),hits.href,'Clicking native price opens the real product permalink');
    await page.goto(url,{waitUntil:'networkidle'});
   }
  }
  check('Actual Woo detail navigation from price; full-card hitbox with independent native purchase action across five contexts');
  check('Shared native Woo IconButton across five contexts: Header geometry/material, centered glyph and preserved AJAX/native label');
  check('Shared native cards across home/shop/category/product search/related; stable mobile Header and lazy home thumbnails');
  await page.goto(origin+'/',{waitUntil:'networkidle'});
  const homeAdd=page.waitForResponse(r=>r.url().includes('wc-ajax=add_to_cart')&&r.request().method()==='POST');
  await page.locator('.sf-selection a.ajax_add_to_cart[data-product_id="'+seed.products.simple.id+'"]').click();assert((await homeAdd).ok());await badge(page,1);
  await page.goto(seed.pages['block-checkout'],{waitUntil:'networkidle'});
  assert.equal(await page.locator('.sf-mobile-dock').count(),0);
  assert(Math.abs((await page.locator('.sf-header-menu').boundingBox()).x-menuX)<1,'Checkout Menu slot');
  await page.goto(seed.products.out.url,{waitUntil:'networkidle'});
  assert.equal(await page.locator('.sf-product-purchase').count(),0);
  assert.equal(await page.locator('.sf-header .sf-actions a:visible').count(),0,'Out-of-stock retains dock without duplicate Cart');
  await page.goto(seed.products.simple.url,{waitUntil:'networkidle'});
  await page.locator('.sf-menu-trigger').click();await page.locator('#sf-panel[open]').waitFor();
  await page.locator('.sf-menu-secondary [data-panel="search"]').click();await page.locator('#sf-panel.is-search-panel').waitFor();
  await page.locator('.sf-search-cancel').click();await page.locator('#sf-panel').waitFor({state:'hidden'});
  check('Native home AJAX add, Menu to Search and checkout/out-of-stock Header continuity');
  await page.goto('about:blank');await clear(context);await page.setViewportSize({width:1280,height:900});
  await page.goto(seed.category,{waitUntil:'networkidle'});
  const cards=page.locator('ul.products li.product');assert.equal(await cards.count(),3);
  await page.locator('.sf-filter-trigger').click();
  await page.locator('#sf-catalog-order').selectOption('price');
  await Promise.all([page.waitForURL(/orderby=price/),page.locator('#sf-filters button[type=submit]').click()]);
  await page.waitForLoadState('networkidle');
  const ids=await page.locator('ul.products li.product [data-product_id]').evaluateAll(es=>es.map(e=>Number(e.dataset.product_id)));
  assert.deepEqual(ids,[seed.products.cheap.id,seed.products.simple.id,seed.products.expensive.id]);
  await page.goto(seed.category+'?min_price=15&max_price=25',{waitUntil:'networkidle'});
  assert.equal(await cards.count(),1);assert.equal(Number(await cards.locator('[data-product_id]').getAttribute('data-product_id')),seed.products.simple.id);
  const ajax=page.waitForResponse(r=>r.url().includes('wc-ajax=add_to_cart')&&r.request().method()==='POST');
  await page.locator('a.ajax_add_to_cart').click();assert((await ajax).ok());await badge(page,1);
  check('real category, price order/filter and native AJAX add');
  await clear(context);
  for(const kind of ['simple','out','external','group','variable']){
   await page.goto(seed.products[kind].url,{waitUntil:'networkidle'});
   const product=page.locator('div.product.type-product');assert(await product.count());
   const controls=product.locator('button.single_add_to_cart_button');
   if(kind==='out') {assert.equal(await controls.count(),0);assert.equal(await page.locator('.sf-product-purchase').count(),0);}
   else {assert.equal(await controls.count(),1);assert.equal(await controls.getAttribute('type'),'submit');}
   if(kind==='external')assert.equal(await page.locator('form.cart').getAttribute('action'),'https://example.test/external');
   if(kind==='group')assert.equal(await page.locator('.group_table input.qty').count(),2);
   if(kind==='variable'){
    if(await page.locator('.sf-product-sheet-toggle').count())await page.locator('.sf-product-sheet-toggle').click();
    await page.locator('select[name="attribute_color"]').selectOption('Red');
    await page.waitForFunction(id=>Number(document.querySelector('input.variation_id')?.value)===id,seed.variants.Red);
    await page.waitForFunction(()=>!document.querySelector('.single_add_to_cart_button').classList.contains('disabled'));
    assert(await controls.isEnabled());
    await Promise.all([page.waitForNavigation({waitUntil:'networkidle'}),controls.click()]);
    assert.equal((await cart(context)).items[0].id,seed.variants.Red);await clear(context);
    await page.goto(seed.products.variable.url,{waitUntil:'networkidle'});
    if(await page.locator('.sf-product-sheet-toggle').count())await page.locator('.sf-product-sheet-toggle').click();
    await page.locator('select[name="attribute_color"]').selectOption('Blue');
    await page.waitForFunction(()=>document.querySelector('.single_add_to_cart_button')?.classList.contains('disabled'));
   }
  }
  check('real simple, out-of-stock, grouped, external and variable product forms');
  const cacheContext=await browser.newContext();const cachePage=await cacheContext.newPage();
  const moduleFile=process.env.SF_WP_DIR+'/wp-content/themes/codela-storefront/assets/scripts/cart-controller.js';
  const moduleSource=fs.readFileSync(moduleFile,'utf8');
  try{
   await cachePage.goto(origin+'/',{waitUntil:'networkidle'});
   const oldMap=await cachePage.evaluate(()=>JSON.parse(document.querySelector('script[type="importmap"]').textContent).imports);
   fs.appendFileSync(moduleFile,'\nglobalThis.__sfCacheProbe="ci-updated";\n');
   await cachePage.reload({waitUntil:'networkidle'});
   const nextMap=await cachePage.evaluate(()=>JSON.parse(document.querySelector('script[type="importmap"]').textContent).imports);
   assert.notEqual(nextMap['codela-storefront/cart'],oldMap['codela-storefront/cart']);
   assert.equal(nextMap['codela-storefront/format'],oldMap['codela-storefront/format']);
   assert.equal(await cachePage.evaluate(()=>window.__sfCacheProbe),'ci-updated','Changed child module executes without clearing the browser cache');
   check('Real WP import map and child-module update in an existing browser cache');
  }finally{fs.writeFileSync(moduleFile,moduleSource);await cacheContext.close();}
  // Seed through the API only after the previous product document is gone:
  // its still-finishing Woo requests must not race the next test's session setup.
  await page.goto('about:blank');await clear(context);
  const rejected=await post(context,'add-item',{id:seed.products.out.id,quantity:1},false);
  assert((await rejected.json()).code);
  await post(context,'add-item',{id:seed.products.simple.id,quantity:1});
  await page.goto(seed.pages['block-cart'],{waitUntil:'networkidle'});
  await page.locator('.wc-block-components-quantity-selector__input').waitFor();await badge(page,1);
  const mutations=[];page.on('request',r=>{if(r.method()==='POST'&&r.url().includes('/wc/store/'))mutations.push(new URL(r.url()).pathname);});
  await page.locator('.wc-block-components-quantity-selector__button--plus').click();
  await quantity(page,2);await badge(page,2);
  const writesBeforeTheme=mutations.filter(p=>p.endsWith('/cart/update-item')).length;
  await openCart(page);await page.locator('#sf-cart button[data-qty="3"]').click();
  await quantity(page,3);await badge(page,3);await close(page);
  assert.equal(await page.locator('.wc-block-components-quantity-selector__input').inputValue(),'3');
  assert.equal(mutations.filter(p=>p.endsWith('/cart/update-item')).length-writesBeforeTheme,1,'One theme POST per quantity action');
  await page.evaluate(()=>wp.data.dispatch((window.wc?.wcBlocksData?.cartStore || 'wc/store/cart')).applyCoupon('ci-ten'));
  await page.waitForFunction(()=>wp.data.select((window.wc?.wcBlocksData?.cartStore || 'wc/store/cart')).getCartData().coupons.some(c=>c.code==='ci-ten'));
  assert.equal((await cart(context)).coupons[0].code,'ci-ten');
  // Real server response held across a newer theme write; no fake cart payload.
  await openCart(page);
  let releaseOld,receivedOld;const oldGate=new Promise(r=>releaseOld=r);const captured=new Promise(r=>receivedOld=r);let hold=true;
  const cartUrl=origin+'/wp-json/wc/store/v1/cart';
  const oldRoute=async route=>{
   if(hold&&route.request().method()==='GET'){
    hold=false;const response=await route.fetch();const snapshot=await response.json();receivedOld(snapshot);await oldGate;
    await route.fulfill({response}).catch(()=>{}); // Aborted stale GET is expected.
   }else await route.continue();
  };
  await page.route(cartUrl,oldRoute);
  try{
   await page.evaluate(()=>{const s=(window.wc?.wcBlocksData?.cartStore || 'wc/store/cart');return wp.data.dispatch(s).changeCartItemQuantity(wp.data.select(s).getCartData().items[0].key,2);});
   const snapshot=await Promise.race([captured,new Promise((_,reject)=>setTimeout(()=>reject(Error('Expected an actual theme refresh GET')),10000))]);
   assert.equal(snapshot.items[0].quantity,2);
   await page.locator('#sf-cart button[data-qty="4"]').click();await quantity(page,4);await badge(page,4);
   releaseOld();await page.waitForTimeout(300);await badge(page,4);assert.equal((await cart(context)).items[0].quantity,4);
   check('Delayed real Store API GET cannot overwrite a newer successful theme POST');
  }finally{releaseOld();await page.unroute(cartUrl,oldRoute);}
  await close(page);
  await page.locator('.wc-block-cart-item__remove-link').click();
  await page.waitForFunction(()=>wp.data.select((window.wc?.wcBlocksData?.cartStore || 'wc/store/cart')).getCartData().items.length===0);await badge(page,0);
  assert.equal((await cart(context)).items_count,0);
  check('Cart block ↔ theme quantity/remove, coupon and single theme POST',{mutations});
  mode('classic');await clear(context);await post(context,'add-item',{id:seed.products.simple.id,quantity:1});
  await page.goto(seed.pages['classic-cart'],{waitUntil:'networkidle'});
  await page.locator('.woocommerce-cart-form input.qty').click();
  await page.locator('.woocommerce-cart-form input.qty').press('ControlOrMeta+A');
  await page.locator('.woocommerce-cart-form input.qty').press('2');
  await page.locator('.woocommerce-cart-form input.qty').press('Tab');
  assert.equal(await page.locator('.woocommerce-cart-form input.qty').inputValue(),'2','Native keyboard edit changes quantity');
  await page.locator('button[name="update_cart"]').click();await page.waitForTimeout(600);await badge(page,2);
  await openCart(page);await page.locator('#sf-cart button[data-qty="3"]').click();await close(page);
  await page.waitForFunction(()=>document.querySelector('.woocommerce-cart-form input.qty')?.value==='3');
  assert.equal((await cart(context)).items[0].quantity,3);
  check('Classic cart ↔ theme quantity synchronization');
  await page.goto(seed.pages['classic-checkout'],{waitUntil:'networkidle'});
  for(const [field,value] of Object.entries({billing_first_name:'CI',billing_last_name:'Customer',billing_email:'customer@example.test',billing_address_1:'1 Test Street',billing_city:'Test City',billing_postcode:'90210',billing_phone:'2025550123'}))await typeValue(page.locator('#'+field),value);
  await page.waitForLoadState('networkidle');
  assert.equal(await page.locator('#billing_first_name').inputValue(),'CI','Billing fields are settled before the cart action');
  await page.locator('form.checkout').evaluate(el=>{window.__checkoutForm=el;window.__checkoutOrigin=performance.timeOrigin;});
  await openCart(page);await page.locator('#sf-cart button[data-qty="2"]').click();await close(page);
  await page.waitForFunction(()=>/×\s*2/.test(document.querySelector('.woocommerce-checkout-review-order-table')?.textContent||''));
  const checkoutEvidence=await page.evaluate(()=>({sameForm:window.__checkoutForm===document.querySelector('form.checkout'),sameDocument:window.__checkoutOrigin===performance.timeOrigin,firstName:document.querySelector('#billing_first_name')?.value}));
  assert.equal(checkoutEvidence.firstName,'CI',JSON.stringify(checkoutEvidence));
  if(await page.locator('#payment_method_cod').count())await page.locator('#payment_method_cod').check();
  if(await page.locator('#terms').count())await page.locator('#terms').check();
  await page.locator('#place_order').click();await page.waitForURL(/order-received/,{timeout:30000});
  const orderId=Number(new URL(page.url()).pathname.match(/order-received\/(\d+)/)?.[1]);assert(orderId>0);
  execFileSync('wp',['--path='+process.env.SF_WP_DIR,'eval-file','tools/storefront-integration/verify-order.php'],{stdio:'pipe',env:{...process.env,SF_ORDER_ID:String(orderId),SF_ENGINE:report.engine}});
  check('Classic checkout recalculation preserves fields; real local COD order succeeds');
  mode('block');await post(context,'add-item',{id:seed.products.cheap.id,quantity:1});
  await page.goto(seed.pages['block-checkout'],{waitUntil:'networkidle'});
  await page.locator('[data-block-name="woocommerce/checkout"]').waitFor();await badge(page,1);
  await openCart(page);await page.locator('#sf-cart button[data-qty="2"]').click();await quantity(page,2);await close(page);
  const state=await page.evaluate(()=>wp.data.select((window.wc?.wcBlocksData?.cartStore || 'wc/store/cart')).getCartData());
  assert.equal(state.items[0].quantity,2);assert.equal((await cart(context)).items[0].quantity,2);
  check('Real Checkout block consumes theme cart updates');
  // WordPress core navigation: actual delayed response, history and reload.
  await page.goto(origin+'/',{waitUntil:'networkidle'});
  if(await page.locator('#sf-content[data-wp-router-region]').count()){
   await page.evaluate(url=>{window.__sfHeader=document.querySelector('.sf-header');const a=document.createElement('a');a.href=url;a.id='ci-help';a.dataset.sfRoute='content';a.textContent='CI help';document.querySelector('.sf-shell').append(a);},seed.pages.help);
   await page.route(seed.pages.help,async route=>{await new Promise(r=>setTimeout(r,900));await route.continue();});
   const click=page.locator('#ci-help').click({noWaitAfter:true});await page.locator('.sf-route-skeleton').waitFor({state:'visible'});await click;
   await page.waitForURL(seed.pages.help);await page.locator('.sf-route-skeleton').waitFor({state:'detached'});
   assert(await page.evaluate(()=>window.__sfHeader===document.querySelector('.sf-header')));
   await page.goBack();await page.waitForURL(origin+'/');await page.goForward();await page.waitForURL(seed.pages.help);
   assert(await page.evaluate(()=>window.__sfHeader===document.querySelector('.sf-header')));
   await page.reload({waitUntil:'networkidle'});assert((await page.locator('#sf-content').innerText()).includes('CI help content'));
   check('Actual core router slow skeleton, same shell, back/forward and refresh');
  }else check('Core router unsupported: native document fallback retained');
  // The real admin endpoint, including authorization and nonce failures.
  assert.equal(errors.length,0,'Storefront JavaScript errors: '+errors.join('; '));
  await page.close();page=await context.newPage();
  page.on('pageerror',e=>{(report.adminPageErrors??=[]).push(e.message.replace(/\?[^ ]+/g,'?redacted'));});
  const denied=await context.request.post(origin+'/wp-admin/admin-ajax.php',{form:{action:'codela_sf_optimize_media',offset:0}});assert(denied.status()>=400);
  execFileSync('wp',['--path='+process.env.SF_WP_DIR,'eval-file','tools/storefront-integration/reset-batch.php'],{stdio:'pipe'});
  await page.goto(origin+'/wp-login.php',{waitUntil:'networkidle'});await page.locator('#user_login').fill('ci-admin');await page.locator('#user_pass').fill('ci-admin-local');
  await Promise.all([page.waitForURL(/\/wp-admin\//,{waitUntil:'domcontentloaded'}),page.locator('#wp-submit').click()]);
  await page.goto(origin+'/wp-admin/upload.php?page=codela-sf-media',{waitUntil:'domcontentloaded'});
  await page.waitForFunction(()=>!!window.codelaSfMedia?.nonce);
  const admin=await page.evaluate(()=>window.codelaSfMedia);assert(admin?.nonce);
  const csrf=await context.request.post(admin.url,{form:{action:'codela_sf_optimize_media',offset:0,nonce:'invalid'}});assert.equal(csrf.status(),403);
  let optimized=0;
  for(let offset=0;offset<10;offset++){
   const response=await context.request.post(admin.url,{form:{action:'codela_sf_optimize_media',offset,nonce:admin.nonce}});assert(response.ok());const result=await response.json();assert(result.success);
   if(result.data.done)break;optimized+=result.data.result.converted;
  }
  assert(optimized>0,'Actual admin batch converts an old JPEG');check('Admin batch real WebP encode, anonymous denial and nonce enforcement',{optimized});
  const customerContext=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true});
  const customerPage=await customerContext.newPage();customerPage.on('pageerror',e=>collectFrontendError(errors,e));
  page=customerPage; // Keep failure evidence on the actual account page.
  await customerPage.goto(seed.account,{waitUntil:'networkidle'});
  await typeValue(customerPage.locator('#username'),'ci-customer');await typeValue(customerPage.locator('#password'),'ci-customer-local');
  await customerPage.locator('button[name="login"]').click();
  await customerPage.locator('body.codela-my-account-layout').waitFor();
  assert.equal(await customerPage.locator('.sf-header').count(),1);
  assert.equal(await customerPage.locator('.woocommerce-MyAccount-content .sf-ui-button').count(),0,'Plugin account does not receive copied theme Button markup');
  assert.equal(await customerPage.locator('[data-panel="account"]').count(),0,'Signed-in account is a page, not guest dialog');
  await customerPage.goto(seed.account+'orders/',{waitUntil:'networkidle'});
  assert(await customerPage.locator('body.codela-my-account-layout').count());
  check('Actual Codela signed-in account/dashboard/orders ownership');await customerContext.close();
  assert.equal(errors.length,0,'Real-page JavaScript errors: '+errors.join('; '));
  report.status='passed';await context.close();
 }catch(e){report.status='failed';report.error=e.stack;if(page&&!page.isClosed()){report.url=page.url();report.debug=await page.evaluate(()=>({title:document.title,main:document.querySelector('main')?.innerText?.slice(0,4000),badges:[...document.querySelectorAll('.sf-badge')].map(e=>e.textContent),storeCount:window.wp?.data?.select('wc/store/cart')?.getCartData?.()?.items_count,scripts:[...document.scripts].filter(s=>s.src.includes('cart')).map(s=>s.src)})).catch(()=>null);await page.screenshot({path:dir+'/'+report.engine+'-failure.png',fullPage:true}).catch(()=>{});}throw e;}
 finally{fs.writeFileSync(dir+'/'+report.engine+'-acceptance.json',JSON.stringify(report,null,2));console.log('INTEGRATION_RESULT '+JSON.stringify(report));await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
