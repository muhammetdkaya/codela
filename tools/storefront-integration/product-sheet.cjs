// Actual WordPress/WooCommerce product composition; isolated localhost only.
const assert=require('node:assert/strict'),fs=require('node:fs');
const {chromium,webkit}=require('playwright');
const dir=process.env.SF_REPORT_DIR,seed=JSON.parse(fs.readFileSync(dir+'/seed.json','utf8'));
const engine=process.env.SF_ENGINE||'chromium';
assert(seed.products.simple.url.startsWith('http://127.0.0.1:8888/'));
(async()=>{const browser=await(engine==='webkit'?webkit:chromium).launch();const checks=[];try{
const context=await browser.newContext({viewport:{width:390,height:844},hasTouch:true,isMobile:true});
await context.addInitScript(()=>{
 const observer=new MutationObserver(()=>{
  if(document.body?.classList.contains('sf-product-sheet-ready')){
   window.__sfFirstReadyState=document.readyState;observer.disconnect();
  }
 });
 observer.observe(document,{subtree:true,childList:true,attributes:true,attributeFilter:['class']});
});
const page=await context.newPage();
for(const width of [320,390,700]){
 await page.setViewportSize({width,height:844});
 // Product readiness is its rendered native panel, not global network silence.
 // WC/media requests can remain active in WebKit after the document is loaded.
 await page.goto(seed.products.simple.url,{waitUntil:'load'});
 await page.locator('.sf-product-sheet-toggle').waitFor({state:'visible'});
 await page.waitForFunction(()=>parseFloat(getComputedStyle(document.querySelector('.woocommerce-product-gallery')).opacity)>.99);
 const toggle=page.locator('.sf-product-sheet-toggle'),track=page.locator('.woocommerce-product-gallery__wrapper'),buy=page.locator('.single_add_to_cart_button');
 assert.equal(await toggle.getAttribute('aria-expanded'),'false');assert(await buy.isVisible());
 assert.equal(await page.evaluate(()=>window.__sfFirstReadyState),'loading','Actual WordPress prints/mounts the sheet before DOMContentLoaded');
 assert.equal(await page.locator('script#codela-storefront-product-information-js').count(),1,'WordPress prints the existing adapter once');
 await page.waitForFunction(()=>{const e=document.querySelector('.sf-product-sheet');return Math.abs(e.getBoundingClientRect().height-parseFloat(getComputedStyle(e).getPropertyValue('--sf-product-closed-height')))<2});
 const titleFont=await page.locator('.sf-product-sheet-heading .product_title').evaluate(e=>getComputedStyle(e).fontSize);
 const head=await page.locator('.sf-product-sheet-header').boundingBox(),before=(await page.locator('.sf-product-sheet').boundingBox()).height;
 await page.mouse.move(head.x+head.width/2,head.y+20);await page.mouse.down();
 await page.mouse.move(head.x+head.width/2,head.y-40,{steps:6});
 assert(Math.abs((await page.locator('.sf-product-sheet').boundingBox()).height-before-60)<2,'Real sheet follows pointer while held');
 await page.mouse.move(head.x+head.width/2,head.y+20,{steps:6});await page.mouse.up();
 assert.equal(await toggle.getAttribute('aria-expanded'),'false','Reverse movement settles closed');assert.equal(await page.locator('form.cart .single_add_to_cart_button').count(),1);
 const qty=page.locator('.sf-product-purchase input.qty'),plus=page.locator('.sf-product-purchase [data-quantity-step="1"]');
 const prior=await qty.inputValue();assert.equal(await page.locator('.sf-product-purchase [data-quantity-step]').count(),2);
 await plus.click();assert(Number(await qty.inputValue())>Number(prior),'Shared quantity control changes original Woo input');
 await qty.fill(prior);await qty.dispatchEvent('change');
 for(const node of await page.locator('.cdl-fsb-text,.cdl-fsb-track,.sf-product-sheet-body .cdl-wa').all())assert(!(await node.isVisible()),'No closed shipping/contact');

 // Playwright mobile WebKit has no wheel input. Its native scrollBy still
 // runs CSS snap selection; Chromium exercises an actual partial wheel input.
 if(engine==='webkit')await page.evaluate(()=>window.scrollBy({top:450,behavior:'instant'}));
 else{await page.mouse.move(width/2,350);await page.mouse.wheel(0,450);}
 await page.waitForFunction(()=>Math.abs(document.querySelectorAll('.woocommerce-product-gallery__image')[1].getBoundingClientRect().top)<1);
 await page.waitForFunction(()=>document.querySelector('.sf-product-gallery-count').textContent==='2 / 3');
 assert.equal(await page.locator('html').evaluate(e=>getComputedStyle(e).scrollSnapType),'y mandatory');
 const photos=await page.locator('.woocommerce-product-gallery__image img:not(.zoomImg)').evaluateAll(nodes=>nodes.map(e=>({width:Number(e.getAttribute('width')),height:Number(e.getAttribute('height')),largeWidth:Number(e.dataset.large_image_width),largeHeight:Number(e.dataset.large_image_height),src:e.getAttribute('src')})));
 for(const image of photos){assert(image.width>100,'Actual Woo secondary image uses single size');assert(Math.abs(image.width/image.height-image.largeWidth/image.largeHeight)<.01,'Full-frame photo preserves the uncropped aspect ratio');assert(!/-100x100\\./.test(image.src));}
 await page.locator('.woocommerce-product-gallery__image').nth(1).locator('img').evaluate(e=>e.decode());
 const slide=page.locator('.woocommerce-product-gallery__image').nth(1),photo=slide.locator('a');
 assert.equal(await page.locator('.sf-product-gallery-thumb:visible').count(),3);
 assert.equal(await slide.locator('.zoomImg').count(),0,'No cold zoom original fetched or inserted');
 const beforeZoom=page.url(),photoEdge=await slide.evaluate(e=>scrollY+e.getBoundingClientRect().top);
 await photo.click();
 await page.waitForFunction(()=>document.querySelectorAll('.woocommerce-product-gallery__image')[1].querySelector('a').getAttribute('aria-pressed')==='true');
 assert.equal(page.url(),beforeZoom);assert.equal(await page.locator('.pswp--open').count(),0);
 assert.equal(await slide.locator('.zoomImg').count(),1,'One native Woo inline zoom image');
 assert(await buy.isVisible(),'Inline zoom keeps purchase visible');
 assert.equal(await slide.evaluate(e=>scrollY+e.getBoundingClientRect().top),photoEdge);
 await photo.press('Escape');
 await page.waitForFunction(()=>document.querySelectorAll('.woocommerce-product-gallery__image')[1].querySelector('a').getAttribute('aria-pressed')==='false');
 await photo.press('Space');
 await page.waitForFunction(()=>document.querySelectorAll('.woocommerce-product-gallery__image')[1].querySelector('a').getAttribute('aria-pressed')==='true');
 await photo.click();
 await page.waitForFunction(()=>document.querySelectorAll('.woocommerce-product-gallery__image')[1].querySelector('a').getAttribute('aria-pressed')==='false');
 const seam=await page.evaluate(()=>{const a=[...document.querySelectorAll('.woocommerce-product-gallery__image')],r=a[1].getBoundingClientRect(),img=a[1].querySelector('img').getBoundingClientRect();return{gap:Math.max(...a.slice(1).map((node,i)=>Math.abs(node.getBoundingClientRect().top-a[i].getBoundingClientRect().bottom))),padding:getComputedStyle(a[1]).paddingBottom,cover:img.bottom>=document.querySelector('.sf-product-sheet').getBoundingClientRect().top,framing:innerHeight-img.height,owner:getComputedStyle(a[1].parentElement).overflowY,refresh:getComputedStyle(document.documentElement).overscrollBehaviorY}});assert(Math.abs(seam.gap)<1&&seam.padding==='0px'&&seam.cover,'Gapless photographs under panel '+JSON.stringify(seam));assert(seam.framing>40,'Product framing uses available area '+JSON.stringify(seam));assert.equal(seam.owner,'visible');assert.equal(seam.refresh,'auto');
 const closed=await page.locator('.sf-product-sheet').evaluate(e=>e.getBoundingClientRect().height);
 assert(closed<180,'Compact native closed header '+width+' '+closed);
 assert.equal(await page.locator('.sf-product-sheet .related').count(),0);
 assert(await page.locator('.sf-product-discovery .related li.product').count()>0,'Actual native related cards after photographs');
 await page.evaluate(()=>{const e=document.querySelector('.sf-product-discovery');window.scrollTo({top:scrollY+e.getBoundingClientRect().top,behavior:'instant'})});
 await page.waitForFunction(()=>document.querySelector('.sf-product-sheet').classList.contains('is-discovering'));
 await page.waitForFunction(previous=>{const e=document.querySelector('.sf-product-sheet'),target=parseFloat(getComputedStyle(e).getPropertyValue('--sf-product-closed-height'));return target<previous-1&&Math.abs(e.getBoundingClientRect().height-target)<2},closed);
 assert((await page.locator('.sf-product-sheet').boundingBox()).height<closed,'Discovery compacts header');
 assert.equal(await page.locator('.sf-product-sheet-heading .product_title').evaluate(e=>getComputedStyle(e).fontSize),titleFont,'Actual title font is stable across photo/discovery');
 assert(await buy.isVisible());assert.equal(await toggle.getAttribute('aria-expanded'),'false');
 if(width===390)await page.screenshot({path:dir+'/'+engine+'-product-discovery.png'});
 const paint=await page.evaluate(()=>{const read=s=>getComputedStyle(document.querySelector(s)).backgroundColor;return{sheet:read('.sf-product-sheet'),button:read('.sf-menu-trigger')}});
 assert.equal(paint.sheet,paint.button,'Sheet shares soft Button background');
 await page.evaluate(()=>{const e=document.querySelectorAll('.woocommerce-product-gallery__image')[1];window.scrollTo({top:scrollY+e.getBoundingClientRect().top,behavior:'instant'})});
 await page.waitForFunction(()=>!document.querySelector('.sf-product-sheet').classList.contains('is-discovering'));
 const offset=await page.evaluate(()=>scrollY);await toggle.click();await page.locator('.sf-product-information').waitFor();assert(await page.locator('.woocommerce-product-gallery').evaluate(e=>e.inert));
 await page.locator('.sf-product-sheet-body').evaluate(e=>e.scrollTop=200);assert.equal(await page.evaluate(()=>scrollY),offset);
 const footer=await buy.boundingBox();assert(footer.y+footer.height<=845&&footer.y>740,'Native purchase anchored');
 await toggle.focus();await page.keyboard.press('Escape');assert.equal(await toggle.getAttribute('aria-expanded'),'false');
 await page.evaluate(()=>location.hash='reviews');await page.waitForFunction(()=>document.querySelector('#sf-product-section-reviews').open);assert.equal(await toggle.getAttribute('aria-expanded'),'true');
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 if(width===390){await page.waitForFunction(()=>document.querySelector('.sf-product-sheet').getBoundingClientRect().height>750);await page.screenshot({path:dir+'/'+engine+'-product-sheet-open.png'});await toggle.click();await page.waitForFunction(()=>{const e=document.querySelector('.sf-product-sheet');return e.getBoundingClientRect().height<=parseFloat(getComputedStyle(e).getPropertyValue('--sf-product-closed-height'))+2});await page.screenshot({path:dir+'/'+engine+'-product-sheet-closed.png'});}
 checks.push('Real native vertical gallery/inline zoom/three previews, independent sheet, original purchase, reviews and no overflow at '+width);
}
// Recheck the 0.1.114 grip with the actual Woo template (the isolated
// browser fixture also covers the slower-than-4s prepaint guard).
await page.setViewportSize({width:390,height:844});
await page.goto(seed.products.simple.url,{waitUntil:'load'});
await page.locator('.sf-product-sheet-toggle').waitFor({state:'visible'});
await page.waitForFunction(()=>{const e=document.querySelector('.sf-product-sheet');return Math.abs(e.getBoundingClientRect().height-parseFloat(getComputedStyle(e).getPropertyValue('--sf-product-closed-height')))<2});
assert((await page.locator('.sf-product-sheet-header').boundingBox()).height>=60,'Actual mobile header has 64px-class grip');
assert.equal(await page.locator('.sf-product-sheet-header').evaluate(e=>getComputedStyle(e).userSelect),'none','Touch grip prevents native text selection');
if(engine==='chromium'){
 const cdps=await context.newCDPSession(page),toggle=page.locator('.sf-product-sheet-toggle'),box=await toggle.boundingBox();
 const x=box.x+box.width/2,y=box.y+box.height/2,closed=(await page.locator('.sf-product-sheet').boundingBox()).height;
 const touch=(type,cy)=>cdps.send('Input.dispatchTouchEvent',{type,touchPoints:type==='touchEnd'?[]:[{x,y:cy,id:1}]});
 await touch('touchStart',y);
 for(const delta of [-2,2,-1,0])await touch('touchMove',y+delta);
 assert.equal(await page.locator('.sf-product-sheet.is-dragging').count(),0,'Real Woo touch jitter does not drag');
 await touch('touchMove',y-75);
 await page.waitForFunction(h=>Math.abs(document.querySelector('.sf-product-sheet').getBoundingClientRect().height-h-75)<2,closed);
 await page.setViewportSize({width:390,height:820});
 assert.equal(await page.locator('.sf-product-sheet.is-dragging').count(),1,'Toolbar resize preserves active real Woo touch');
 await touch('touchMove',y-40);
 await page.waitForFunction(h=>Math.abs(document.querySelector('.sf-product-sheet').getBoundingClientRect().height-h-40)<2,closed);
 await touch('touchMove',y-160);await touch('touchEnd');
 assert.equal(await toggle.getAttribute('aria-expanded'),'true','Real Woo touch release snaps open');
 await toggle.evaluate(e=>e.dispatchEvent(new MouseEvent('click',{bubbles:true,detail:1})));
 assert.equal(await toggle.getAttribute('aria-expanded'),'true','Delayed synthetic release click stays suppressed');
 await toggle.click();assert.equal(await toggle.getAttribute('aria-expanded'),'false','Fresh intentional touch still toggles');
 checks.push('Real CDP touch: 8px jitter, immediate finger tracking, toolbar resize, synthetic click and new tap');
}
// Simulate mobile toolbar height changes with stable large/small viewport
// lengths, then cross the discovery boundary repeatedly in both directions.
await page.setViewportSize({width:390,height:844});await page.goto(seed.products.simple.url,{waitUntil:'networkidle'});
await page.evaluate(()=>{document.documentElement.style.setProperty('--sf-product-viewport-small','760px');document.documentElement.style.setProperty('--sf-product-viewport-large','844px')});
const fixedEdges=await page.locator('.woocommerce-product-gallery__image').evaluateAll(nodes=>nodes.map(e=>scrollY+e.getBoundingClientRect().top));
for(let cycle=0;cycle<3;cycle++){
 await page.evaluate(()=>{const e=document.querySelector('.sf-product-discovery');window.scrollTo({top:scrollY+e.getBoundingClientRect().top,behavior:'instant'})});
 await page.waitForFunction(()=>document.querySelector('.sf-product-sheet').classList.contains('is-discovering'));
 const reserved=await page.locator('.sf-product-discovery').evaluate(e=>getComputedStyle(e).paddingBottom);
 await page.setViewportSize({width:390,height:760});
 await page.evaluate(()=>{const e=document.querySelectorAll('.woocommerce-product-gallery__image')[2];window.scrollTo({top:scrollY+e.getBoundingClientRect().top,behavior:'instant'})});
 await page.waitForFunction(()=>!document.querySelector('.sf-product-sheet').classList.contains('is-discovering'));
 await page.waitForFunction(()=>Math.abs(document.querySelectorAll('.woocommerce-product-gallery__image')[2].getBoundingClientRect().top)<1);
 const edges=await page.locator('.woocommerce-product-gallery__image').evaluateAll(nodes=>nodes.map(e=>scrollY+e.getBoundingClientRect().top));
 edges.forEach((edge,i)=>assert(Math.abs(edge-fixedEdges[i])<1,'Actual Woo photo coordinate stays fixed '+i));
 assert.equal(await page.locator('.sf-product-discovery').evaluate(e=>getComputedStyle(e).paddingBottom),reserved,'Discovery snap area does not resize with compact panel');
 await page.setViewportSize({width:390,height:844});
}
checks.push('Stable native photo coordinates and discovery reserve over three toolbar-height and panel round trips');
await page.setViewportSize({width:1280,height:900});await page.waitForFunction(()=>!document.querySelector('.sf-product-sheet'));assert.equal(await page.locator('div.product > .summary form.cart .single_add_to_cart_button').count(),1);assert.equal(await page.locator('div.product > .summary .product_title').count(),1);checks.push('Desktop original node/form restoration');
await page.setViewportSize({width:390,height:844});await page.goto(seed.products.variable.url,{waitUntil:'networkidle'});await page.locator('.single_add_to_cart_button').click();await page.waitForFunction(()=>document.querySelector('.sf-product-sheet-toggle').getAttribute('aria-expanded')==='true');await page.locator('select[name="attribute_color"]').selectOption('Red');await page.waitForFunction(id=>Number(document.querySelector('input.variation_id')?.value)===id,seed.variants.Red);await page.waitForFunction(()=>!document.querySelector('.single_add_to_cart_button').classList.contains('disabled'));await Promise.all([page.waitForNavigation({waitUntil:'networkidle'}),page.locator('.single_add_to_cart_button').click()]);const cart=await context.request.get('http://127.0.0.1:8888/wp-json/wc/store/v1/cart');assert((await cart.json()).items.some(x=>x.id===seed.variants.Red));checks.push('Missing native variation opens original selector and real variation POST reaches server cart');
await page.goto(seed.products.group.url,{waitUntil:'networkidle'});await page.locator('.single_add_to_cart_button').click();assert.equal(await page.locator('.sf-product-sheet-toggle').getAttribute('aria-expanded'),'true');assert(await page.locator('.group_table').isVisible());checks.push('Grouped product reveals original quantity table');
console.log('PRODUCT_SHEET_RESULT '+JSON.stringify({engine,checks,status:'passed'}));fs.writeFileSync(dir+'/'+engine+'-product-sheet.json',JSON.stringify({engine,checks,status:'passed'},null,2));await context.close();
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
