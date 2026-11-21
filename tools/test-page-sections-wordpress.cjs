const {chromium,webkit}=require('playwright'),assert=require('node:assert/strict'),fs=require('node:fs');
const base='http://127.0.0.1:8891',fixture=JSON.parse(fs.readFileSync(process.env.SF_REPORT_DIR+'/layout-fixture.json'));
(async()=>{for(const engine of [chromium,webkit]){const browser=await engine.launch();let debugPage;try{
for(const width of [390,1280]){
 const context=await browser.newContext({viewport:{width,height:844},reducedMotion:'reduce'}),page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.addInitScript(()=>{window.codelaMetrics={lcp:0,cls:0};if(PerformanceObserver.supportedEntryTypes.includes('largest-contentful-paint'))new PerformanceObserver(list=>{for(const e of list.getEntries())window.codelaMetrics.lcp=e.startTime;}).observe({type:'largest-contentful-paint',buffered:true});if(PerformanceObserver.supportedEntryTypes.includes('layout-shift'))new PerformanceObserver(list=>{for(const e of list.getEntries())if(!e.hadRecentInput)window.codelaMetrics.cls+=e.value;}).observe({type:'layout-shift',buffered:true});});
 for(const id of [fixture.page_id,fixture.other_id]){await page.goto(base+'/?page_id='+id,{waitUntil:'networkidle'});const metrics=await page.evaluate(()=>({...window.codelaMetrics,dom:document.querySelectorAll('*').length,resources:performance.getEntriesByType('resource').map(e=>({name:new URL(e.name).pathname,bytes:e.transferSize,duration:e.duration}))}));fs.appendFileSync(process.env.SF_REPORT_DIR+'/layout-performance.jsonl',JSON.stringify({engine:engine.name(),width,page:id,...metrics})+'\n');assert(metrics.cls<=.1,'Reserved layout prevents CLS: '+metrics.cls);assert.equal(await page.locator('.sf-section').count(),10);assert.equal(await page.locator('.codela-page-layout').count(),1,'Only one visible page layout root');assert.equal(await page.locator('main#sf-content h1').count(),1,'One H1 '+page.url()+' '+JSON.stringify(await page.locator('main#sf-content h1').allTextContents()));assert.equal(await page.locator('img[fetchpriority=high]').count(),1,'One priority image '+page.url()+' '+JSON.stringify(await page.locator('img[fetchpriority=high]').evaluateAll(imgs=>imgs.map(img=>({src:img.src,cls:img.className})))));assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));assert.equal(await page.locator('script[src*="page-sections-editor"]').count(),0);assert.equal(await page.locator('script[src*="gallery-horizontal"]').count(),1);assert.equal(await page.locator('script[src*="gallery-defer"]').count(),0);assert.equal(await page.locator('[data-gallery-controls]:visible').count(),4);const gallery=page.locator('[data-sf-gallery]').first();await gallery.locator('[data-gallery-next]').click();await page.waitForFunction(()=>document.querySelector('[data-gallery-count]').textContent==='2 / 2');}
 await page.goto(base+'/?page_id='+fixture.content_id,{waitUntil:'networkidle'});
 assert.equal(await page.locator('.sf-section--story,.sf-section--info,.sf-section--contact').count(),3,'Content modules render on ordinary page');
 assert.equal(await page.locator('main#sf-content h1').count(),1);
 assert.equal(await page.locator('[data-sf-gallery],iframe,script[src*="gallery-horizontal"],script[src*="page-sections-editor"]').count(),0,'Static modules need no gallery/map/editor runtime');
 assert.equal(await page.locator('.sf-section--contact a[href="tel:+902125550000"]').count(),1);
 assert.equal(await page.locator('.sf-section--contact a[href="mailto:hello@example.test"]').count(),1);
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Content modules fit '+width);
 if(width===390)await page.screenshot({path:process.env.SF_REPORT_DIR+'/content-modules-'+engine.name()+'.png',fullPage:true});
 await page.goto(base+'/?page_id='+fixture.classic_id,{waitUntil:'networkidle'});assert.equal(await page.locator('.wp-block-post-content p').filter({hasText:'Classic paragraph one'}).count(),1,'Plain text keeps native paragraph formatting beside meta sections');
 await page.goto(base+'/?page_id='+fixture.plain_id,{waitUntil:'networkidle'});assert.equal(await page.locator('link[href*="sections.css"],script[src*="gallery-horizontal"],script[src*="page-sections-editor"]').count(),0,'Plain pages load no layout assets');await context.close();
}
const page=await browser.newPage({viewport:{width:1280,height:1000}}),errors=[];debugPage=page;
page.on('pageerror',e=>{
 // WordPress 6.5's core template loader sometimes requests a redundant
 // //page REST template and rejects it via CORS; it is unrelated to Codela.
 // Preserve failures for every other request and for the layout editor itself.
 if(/access control checks/i.test(e.message)){
   const route=e.message.match(/[?&]rest_route=([^&\s]+)/);
   if(route){
     let pathname='';
     try{pathname=decodeURIComponent(route[1]);}catch{pathname='';}
     if(/^\/wp\/v2\/(?:settings|templates(?:\/.*)?|themes|wp_pattern_category)(?:\/|$)/.test(pathname))return;
   }
  }
 errors.push(e.message);console.error('ADMIN PAGE ERROR',e.stack);
});page.on('dialog',dialog=>dialog.accept());
await page.goto(base+'/wp-login.php');await page.locator('#user_login').fill('ci-admin');await page.locator('#user_pass').fill('ci-admin-local');await Promise.all([page.waitForURL('**/wp-admin/**'),page.locator('#wp-submit').click()]);await page.waitForLoadState('networkidle');
const open=async id=>{
 // Gutenberg and the plugin may keep background REST requests open: wait for the editor itself, not network idleness.
 await page.goto(base+'/wp-admin/post.php?post='+id+'&action=edit',{waitUntil:'domcontentloaded'});
 await page.waitForFunction(()=>!!window.wp?.data?.select('core/editor')?.getCurrentPostId());
 const welcome=page.locator('.components-modal__screen-overlay');if(await welcome.count())await page.keyboard.press('Escape');
 await page.locator('#codela-page-layout-app').waitFor({state:'attached'});
 // WordPress 7 has a native collapsed/resizable Meta Boxes pane. Use its own toggle.
 await page.waitForFunction(()=>{const panel=document.getElementById('codela-page-layout-app');return panel?.getClientRects().length&&panel.checkVisibility?panel.checkVisibility()||!!document.querySelector('.edit-post-meta-boxes-main__presenter button'):!!document.querySelector('.edit-post-meta-boxes-main__presenter button')||panel?.offsetHeight>0;});
 if(!await page.locator('#codela-page-layout-app').isVisible()){const toggle=page.locator('.edit-post-meta-boxes-main__presenter button').first();await toggle.focus();await page.keyboard.press('Enter');}
 await page.locator('#codela-page-layout-app').waitFor();await page.locator('#codela-page-layout').scrollIntoViewIfNeeded();
 assert(new URL(page.url()).pathname.endsWith('/post.php'),'Native page URL remains intact');
 assert.equal(await page.locator('#editor').count(),1,'Native WordPress editor remains');
 assert.equal(await page.locator('#codela-page-layout #editor,#codela-page-layout iframe[name="editor-canvas"]').count(),0,'Panel is outside text canvas');
 assert(await page.locator('#codela-page-layout').evaluate(el=>!el.closest('.block-editor-block-list__layout,.editor-styles-wrapper,.block-editor-writing-flow')),'Panel has no canvas ancestor');
 // The mounted metabox and core/editor store, not networkidle, are the readiness contract.
};
const root=()=>page.evaluate(()=>wp.blocks.parse(wp.data.select('core/editor').getEditedPostAttribute('meta')._codela_page_layout)[0]);
const save=async()=>{await page.evaluate(async()=>{
  await wp.data.dispatch('core/editor').savePost();
  const store=wp.data.select('core/editor');
  if(store.didPostSaveRequestFail()){
   const error=store.getLastPostSaveError?.()||store.getPostSaveError?.()||null;
   throw new Error('Native save failed: '+JSON.stringify({
    code:error?.code||null,status:error?.data?.status||null,message:error?.message||null,
    isLocked:store.isPostSavingLocked?.()||false,postId:store.getCurrentPostId()
   }));
  }
 });};
await open(fixture.page_id);assert.equal(await page.locator('#codela-page-layout').getByText('Bu sayfa aktif ana sayfadır.',{exact:false}).count(),1,'Assigned front page status is visible');const originals=await page.evaluate(ids=>Promise.all(ids.map(id=>wp.apiFetch({path:'/wp/v2/pages/'+id+'?context=edit'}))),[fixture.page_id,fixture.plain_id,fixture.legacy_id,fixture.classic_id]);
await page.locator('.cdl-section-summary').first().waitFor();
assert.equal(await page.locator('.cdl-section-summary').count(),10);assert(await page.locator('.cdl-layout-add > button').isDisabled(),'Ten-section UI guard');assert.equal(await page.locator('.cdl-layout-add > button').count(),1);
const nativeText=await page.evaluate(()=>wp.data.select('core/editor').getEditedPostContent());assert(nativeText.includes('Native page text is preserved'));assert(!nativeText.includes('codela/page-layout'));
await page.locator('.cdl-section-title').nth(1).click();const items=(await root()).innerBlocks[1].attributes.data.items;
await page.getByLabel('Görünüm',{exact:true}).selectOption('bands');await page.getByLabel('Görünüm',{exact:true}).selectOption('carousel');assert.deepEqual((await root()).innerBlocks[1].attributes.data.items,items);
const id=(await root()).innerBlocks[1].attributes.data.id;
await page.locator('.cdl-section-editor').nth(1).getByRole('button',{name:'Bölümü aşağı taşı',exact:true}).click();assert.equal((await root()).innerBlocks[2].attributes.data.id,id);
await page.locator('.cdl-section-title[aria-expanded="true"]').click();await page.locator('.cdl-section-editor').nth(2).getByRole('button',{name:'Bölümü sürükle',exact:true}).dragTo(page.locator('.cdl-section-editor').nth(4));assert.equal((await root()).innerBlocks[4].attributes.data.id,id);
await page.locator('.cdl-section-title').first().click();await page.locator('.cdl-layout-item').first().getByRole('button',{name:/^1\./}).click();await page.getByRole('button',{name:'Görseli değiştir',exact:true}).first().click();await page.locator('.media-modal').waitFor();await page.locator('.media-modal-close').click();
const marker='Alt panel taslak '+engine.name();await page.getByLabel('Başlık',{exact:true}).first().fill(marker);
assert.equal(await page.getByRole('button',{name:'Gerçek önizleme',exact:true}).count(),0,'Embedded real preview was removed');
assert.equal(await page.locator('#codela-page-layout iframe').count(),0,'No embedded frontend document');
// Core autosave/preview remains independent of the removed custom preview UI.
await page.evaluate(()=>wp.data.dispatch('core/editor').autosave({isPreview:true}));
const published=await page.request.get(base+'/?page_id='+fixture.page_id);assert(!(await published.text()).includes(marker),'Native autosave does not publish panel changes');
await save();await open(fixture.page_id);await page.locator('.cdl-section-summary').first().waitFor();assert.equal((await root()).innerBlocks[0].attributes.data.items[0].title,marker);assert.equal(await page.evaluate(()=>wp.data.select('core/editor').getEditedPostContent()),nativeText,'Text bytes preserved after panel save/reload');
assert.equal(await page.evaluate(()=>wp.data.select('core/block-editor').getBlocks().some(b=>b.name==='codela/page-layout')),false,'No layout block inserted into native content');
await page.setViewportSize({width:390,height:844});await page.locator('#codela-page-layout').scrollIntoViewIfNeeded();await page.screenshot({path:process.env.SF_REPORT_DIR+'/layout-below-editor-'+engine.name()+'.png',fullPage:true});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile panel fits');await page.setViewportSize({width:1280,height:1000});
// Explicit legacy move is undoable and preserves unrelated paragraph content.
await open(fixture.legacy_id);await page.getByRole('button',{name:'Mevcut düzeni alt panele taşı',exact:true}).click();await page.locator('.cdl-section-summary').first().waitFor();assert((await root()).innerBlocks.length===10);assert((await page.evaluate(()=>wp.data.select('core/editor').getEditedPostContent())).includes('Native page text is preserved'));await save();await open(fixture.legacy_id);await page.locator('.cdl-section-summary').first().waitFor();assert.equal(await page.evaluate(()=>wp.data.select('core/block-editor').getBlocks().some(b=>b.name==='codela/page-layout')),false);
// Plain page gains only a meta section; native undo and save keep text intact.
await open(fixture.plain_id);assert.equal(await page.locator('#codela-page-layout').getByText('Bu sayfa ana sayfa olarak atanmadı.',{exact:false}).count(),1,'Ordinary published page shows its actual destination');await page.locator('.cdl-layout-add > button').click();await page.getByRole('button',{name:'Ürünler Yeni ürünler veya çok satanlar'}).click();await page.evaluate(()=>wp.data.dispatch('core/editor').undo());await page.waitForFunction(()=>!wp.data.select('core/editor').getEditedPostAttribute('meta')._codela_page_layout||wp.blocks.parse(wp.data.select('core/editor').getEditedPostAttribute('meta')._codela_page_layout)[0].innerBlocks.length===0);await page.locator('.cdl-layout-add > button').click();await page.getByRole('button',{name:'Ürünler Yeni ürünler veya çok satanlar'}).click();assert.equal(await page.locator('.cdl-section-title[aria-expanded="true"]').count(),1,'New section opens automatically');await page.getByLabel('Bölüm başlığı',{exact:true}).last().fill('Alt panel ürünleri');await save();await open(fixture.plain_id);await page.locator('.cdl-section-title').waitFor();assert.equal((await root()).innerBlocks[0].attributes.data.title,'Alt panel ürünleri');
// A fresh section opens at its content action; a second section collapses the first.
await page.locator('.cdl-layout-add > button').click();await page.getByRole('button',{name:'Vitrin Fotoğraf ağırlıklı üst vitrin'}).click();
assert.equal(await page.locator('.cdl-section-title[aria-expanded="true"]').count(),1);
const hero=page.locator('.cdl-section-editor').first();
assert(await hero.getByRole('button',{name:'Görselleri seç',exact:true}).isVisible());
await hero.getByRole('button',{name:'Görselleri seç',exact:true}).click();
const media=page.locator('.media-modal');await media.waitFor();
await media.getByRole('tab',{name:'Media Library',exact:true}).click();
await media.locator('.attachment[data-id="'+fixture.image+'"]').click();
await media.locator('.attachment[data-id="'+fixture.image2+'"]').click({modifiers:['ControlOrMeta']});
await media.locator('.media-button-select').click();await media.waitFor({state:'hidden'});
await page.waitForFunction(()=>wp.blocks.parse(wp.data.select('core/editor').getEditedPostAttribute('meta')._codela_page_layout)[0].innerBlocks[0].attributes.data.items.length===2);
const batch=(await root()).innerBlocks[0].attributes.data.items;
assert.deepEqual(batch.map(item=>item.image_id).sort((a,b)=>a-b),[fixture.image,fixture.image2].sort((a,b)=>a-b));
assert.notEqual(batch[0].id,batch[1].id,'Each selected image becomes a distinct editable slide');
assert(await hero.getByLabel('Başlık',{exact:true}).first().isVisible(),'First selected slide opens for content');
assert.equal(await hero.getByLabel('Mobil görsel · isteğe bağlı',{exact:true}).count(),0,'Advanced controls are not mounted until requested');
await hero.getByLabel('Başlık',{exact:true}).first().fill('Toplu görsel başlığı');
// Opening a section twice reuses media metadata instead of refetching each image.
let mediaReads=0;const countMedia=request=>{if(/rest_route=%2Fwp%2Fv2%2Fmedia%2F|\/wp\/v2\/media\//.test(request.url()))mediaReads++;};page.on('request',countMedia);
await hero.locator('.cdl-section-title').click();await hero.locator('.cdl-section-title').click();await hero.getByLabel('Başlık',{exact:true}).first().waitFor();
assert.equal(mediaReads,0,'Selected media metadata is shared across field remounts');page.off('request',countMedia);
await page.locator('.cdl-layout-add > button').click();await page.getByRole('button',{name:'Kategoriler 6 farklı kategori yerleşimi'}).click();await page.getByRole('button',{name:/^Görünüm seç: Kompakt kartlar/}).click();
const categories=page.locator('.cdl-section-editor').last();await categories.getByRole('button',{name:'+ Kategori ekle',exact:true}).click();
await categories.getByText('Kategori seçilmediği için bu öğe sitede görünmeyecek.',{exact:true}).waitFor();
await categories.getByRole('button',{name:'Layout lighting',exact:true}).click();
assert.equal((await root()).innerBlocks.at(-1).attributes.data.items[0].term_id,fixture.category);
assert.equal(await categories.getByText('Kategori seçilmediği için bu öğe sitede görünmeyecek.',{exact:true}).count(),0);
await categories.locator('.cdl-layout-section-actions').getByRole('button',{name:'Sil',exact:true}).click();
assert.equal((await root()).innerBlocks.length,2);await page.getByRole('button',{name:'Bölümü geri al',exact:true}).click();
assert.equal((await root()).innerBlocks.at(-1).attributes.data.items[0].term_id,fixture.category,'Section undo preserves content');
await save();await open(fixture.plain_id);assert.equal((await root()).innerBlocks[0].attributes.data.items[0].title,'Toplu görsel başlığı','Batch content survives native save/reload');
// UI budget guards prevent invalid duplicate/add/quantity actions, not just failed saves.
await page.evaluate(()=>{const meta=wp.data.select('core/editor').getEditedPostAttribute('meta'),root=wp.blocks.parse(meta._codela_page_layout)[0];const product=root.innerBlocks.find(b=>b.name==='codela/section-products');root.innerBlocks=Array.from({length:4},(_,i)=>wp.blocks.createBlock('codela/section-products',{data:{...product.attributes.data,id:'budget-'+i,limit:12}}));wp.data.dispatch('core/editor').editPost({meta:{...meta,_codela_page_layout:wp.blocks.serialize(root)}});});
await page.waitForFunction(()=>document.querySelectorAll('.cdl-section-title').length===4&&document.querySelector('.cdl-layout-heading p')?.textContent.includes('48 / 48'));
await page.locator('.cdl-section-title').first().click();assert(await page.getByRole('button',{name:'Çoğalt',exact:true}).isDisabled());
// Native WP7's resized metabox can clip the Add control at its bottom status strip in WebKit.
// Use its real keyboard activation here; pointer add actions are exercised above.
await page.locator('.cdl-layout-add > button').focus();await page.keyboard.press('Enter');await page.locator('.cdl-layout-type-picker').first().waitFor();assert(await page.getByRole('button',{name:'Ürünler Ürün sınırına ulaşıldı'}).isDisabled());
await page.getByLabel('Ürün adedi',{exact:true}).selectOption('8');
assert(await page.getByLabel('Ürün adedi',{exact:true}).locator('option[value="12"]').isEnabled(),'Own quantity is credited in capacity calculation');
await page.locator('.cdl-section-title').nth(1).click();assert(await page.getByRole('button',{name:'Çoğalt',exact:true}).isDisabled(),'Four free slots do not permit duplicating twelve products');
await page.locator('.cdl-section-title').first().click();await page.getByLabel('Ürün adedi',{exact:true}).selectOption('4');
await page.getByRole('button',{name:'Çoğalt',exact:true}).click();assert.equal((await root()).innerBlocks.length,5);assert.equal((await root()).innerBlocks.reduce((n,b)=>n+b.attributes.data.limit,0),44);
// Restore the saved user-facing fixture before moving to the next editor.
await page.evaluate(async id=>{const record=await wp.apiFetch({path:'/wp/v2/pages/'+id+'?context=edit'});wp.data.dispatch('core/editor').editPost({meta:record.meta});},fixture.plain_id);
// Starting layouts are one undoable native meta edit; they never replace text.
await open(fixture.plain_id);
const contentBefore=await page.evaluate(()=>wp.data.select('core/editor').getEditedPostContent());
await page.evaluate(()=>{const meta=wp.data.select('core/editor').getEditedPostAttribute('meta');wp.data.dispatch('core/editor').editPost({meta:{...meta,_codela_page_layout:''}});});
await page.getByRole('button',{name:'Hakkımızda düzeni ekle',exact:true}).click();
assert.equal((await root()).innerBlocks.length,1,'New About starter is a single section');
assert.equal((await root()).innerBlocks[0].name,'codela/section-agency-about');
assert.equal((await root()).innerBlocks[0].attributes.data.items.length,3,'Three reusable principle rows');
assert.equal(await page.getByRole('button',{name:'İletişim düzeni ekle',exact:true}).count(),0,'Starters disappear once populated');
await page.evaluate(()=>wp.data.dispatch('core/editor').undo());
await page.getByRole('button',{name:'İletişim düzeni ekle',exact:true}).waitFor();
await page.getByRole('button',{name:'İletişim düzeni ekle',exact:true}).click();assert.equal((await root()).innerBlocks.length,1,'Contact starter');
await page.evaluate(()=>wp.data.dispatch('core/editor').undo());
await page.getByRole('button',{name:'Hakkımızda düzeni ekle',exact:true}).click();
const aboutSection=page.locator('.cdl-section-editor').first();
if(await aboutSection.locator('.cdl-section-title').getAttribute('aria-expanded')!=='true')await aboutSection.locator('.cdl-section-title').click();
await aboutSection.getByLabel('Yaklaşım başlığı',{exact:true}).fill('Az karmaşa. Daha iyi deneyim.');
await aboutSection.locator('.cdl-layout-item-title').first().click();
await aboutSection.getByLabel('Başlık',{exact:true}).fill('Önce doğru çözüm');
assert.equal((await root()).innerBlocks[0].attributes.data.items.length,3,'About editable as one component');
// Keep the independent story/info regression below; load its original two
// modules after exercising the new About starter, without writing site data.
await page.evaluate(()=>{
 const item=(id,title,body)=>({id,enabled:true,title,body});
 const story=wp.blocks.createBlock('codela/section-story',{data:{schemaVersion:1,id:'editor-story-test',enabled:true,variant:'image-left',title:'Hikâyemiz',description:'',items:[item('story-first','', '')]}});
 const info=wp.blocks.createBlock('codela/section-info',{data:{schemaVersion:1,id:'editor-info-test',enabled:true,variant:'grid',title:'Değerlerimiz',description:'',items:[item('info-a','',''),item('info-b','',''),item('info-c','','')]}});
 const layout=wp.blocks.serialize(wp.blocks.createBlock('codela/page-layout',{schemaVersion:1},[story,info]));
 const meta=wp.data.select('core/editor').getEditedPostAttribute('meta')||{};
 wp.data.dispatch('core/editor').editPost({meta:{...meta,_codela_page_layout:layout}});
});
await page.locator('.cdl-section-editor').nth(1).waitFor();
const firstStory=page.locator('.cdl-section-title').first();
if (await firstStory.getAttribute('aria-expanded') !== 'true') await firstStory.click();
const storySection=page.locator('.cdl-section-editor').first();
await storySection.locator('.cdl-layout-item-title').first().click();
await storySection.getByLabel('Başlık',{exact:true}).fill('Marka hikâyesi');
const longStory='Uzun marka hikâyemiz. '.repeat(60);
await storySection.getByLabel('Metin',{exact:true}).fill(longStory);
await storySection.getByLabel('Görünüm',{exact:true}).selectOption('image-right');
await page.locator('.cdl-section-title').nth(1).click();
const infoSection=page.locator('.cdl-section-editor').nth(1);
await infoSection.locator('.cdl-layout-item-title').first().click();
await infoSection.getByLabel('Başlık',{exact:true}).first().fill('Özenli üretim');await infoSection.getByLabel('Metin',{exact:true}).first().fill('Kalıcı değerler.');
await page.locator('.cdl-layout-add > button').click();await page.getByRole('button',{name:'İletişim bilgileri Telefon, e-posta, adres ve saatler'}).click();
await page.getByLabel('Telefon',{exact:true}).fill('+90 (212) 555 00 00');await page.getByLabel('E-posta',{exact:true}).fill('hello@example.test');await page.getByLabel('Adres',{exact:true}).fill('Adres birinci satır\nİkinci satır');await page.getByLabel('Çalışma saatleri',{exact:true}).fill('09:00–18:00');await page.getByLabel('Yol tarifi bağlantısı · isteğe bağlı',{exact:true}).fill('https://example.com/map');
await page.locator('.cdl-section-editor').last().locator('.cdl-layout-section-actions').getByRole('button',{name:'Çoğalt',exact:true}).click();
assert.equal((await root()).innerBlocks.length,4,'Contact duplication supported without item array');
await page.locator('.cdl-section-editor').last().locator('.cdl-layout-section-actions').getByRole('button',{name:'Sil',exact:true}).click();
await save();await open(fixture.plain_id);await page.locator('.cdl-section-title').first().waitFor();
const savedModules=(await root()).innerBlocks;assert.equal(savedModules.length,3);assert.equal(savedModules[0].attributes.data.items[0].body,longStory);assert.equal(savedModules[0].attributes.data.variant,'image-right');assert.equal(savedModules[2].attributes.data.email,'hello@example.test');assert.equal(await page.evaluate(()=>wp.data.select('core/editor').getEditedPostContent()),contentBefore,'Content module native save keeps text bytes');
let contentOutput='',contentStatus=0;
for(let attempt=0;attempt<3;attempt++){
 const contentResponse=await page.request.get(base+'/?page_id='+fixture.plain_id+'&codela_qa='+attempt,{headers:{'Cache-Control':'no-cache'}});
 contentStatus=contentResponse.status();
 contentOutput=await contentResponse.text();
 if(contentOutput.includes('Marka hikâyesi')&&contentOutput.includes('tel:+902125550000'))break;
 if(attempt<2)await page.waitForTimeout(350*(attempt+1));
}
assert(contentOutput.includes('Marka hikâyesi')&&contentOutput.includes('tel:+902125550000'),
 'Saved modules render through native meta: HTTP '+contentStatus+
 ' story='+contentOutput.includes('Marka hikâyesi')+' phone='+contentOutput.includes('tel:+902125550000'));
assert(!contentOutput.includes('<iframe'),'No embedded map');
// Classic editor uses a native normal-context metabox and the same page form.
await page.goto(base+'/wp-admin/post.php?post='+fixture.classic_id+'&action=edit&layout_classic=1',{waitUntil:'domcontentloaded'});await page.locator('.cdl-layout-add > button').waitFor();assert.equal(await page.locator('#post #codela-page-layout-app').count(),1);assert.equal(await page.locator('#postdivrich').count(),1);
await page.locator('#content-html').click();const originalClassic=await page.locator('#content').inputValue();await page.locator('#codela-page-layout').scrollIntoViewIfNeeded();await page.locator('.cdl-layout-add > button').click();await page.getByRole('button',{name:'Ürünler Yeni ürünler veya çok satanlar'}).click();assert.equal(await page.locator('.cdl-section-title[aria-expanded="true"]').count(),1,'New section opens automatically');await page.getByLabel('Bölüm başlığı',{exact:true}).last().fill('Classic alt panel');await Promise.all([page.waitForNavigation(),page.locator('#publish').click()]);
const classic=await page.evaluate(async id=>wp.apiFetch({path:'/wp/v2/pages/'+id+'?context=edit'}),fixture.classic_id);assert.equal(classic.content.raw.replace(/\r\n/g,'\n'),originalClassic.replace(/\r\n/g,'\n'),'Classic native form preserves text (HTML form CRLF normalized)');assert(classic.meta._codela_page_layout.includes('Classic alt panel'),'Classic native submit saves sections');const classicHtml=await (await page.request.get(base+'/?page_id='+fixture.classic_id)).text();assert(classicHtml.includes('<p>Classic paragraph one</p>')&&classicHtml.includes('<p>Classic paragraph two</p>'),'Native paragraph formatting survives the separate panel');
await page.evaluate(async records=>{for(const record of records)await wp.apiFetch({path:'/wp/v2/pages/'+record.id,method:'POST',data:{content:record.content.raw,meta:{_codela_page_layout:record.meta._codela_page_layout}}});},originals);
assert.deepEqual(errors,[]);console.log(engine.name()+' native bottom panel, text isolation, batch media, cached reads, reorder, budget guards, section undo, native autosave, save/reload, legacy and classic passed');
}catch(error){if(debugPage&&!debugPage.isClosed()){await debugPage.screenshot({path:process.env.SF_REPORT_DIR+'/layout-failure-'+engine.name()+'.png',fullPage:true}).catch(()=>{});fs.writeFileSync(process.env.SF_REPORT_DIR+'/layout-failure-'+engine.name()+'.txt',await debugPage.locator('body').innerText().catch(()=>''));}throw error;}finally{await browser.close();}}})().catch(error=>{console.error(error);process.exit(1);});

