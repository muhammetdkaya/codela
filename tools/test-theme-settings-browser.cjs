const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const path=require('node:path').join(require('node:os').tmpdir(),'codela-theme-settings-browser.html');
execFileSync(process.env.PHP_BIN||'php',['tools/test-theme-support.php'],{env:{...process.env,RENDER_THEME_SETTINGS:path}});
(async()=>{const browser=await chromium.launch(process.env.CHROMIUM_BIN?{executablePath:process.env.CHROMIUM_BIN,args:['--no-sandbox']}:{});try{
 const page=await browser.newPage({viewport:{width:390,height:844}});await page.setContent(fs.readFileSync(path,'utf8'));
 for(const file of ['admin.css','mobile/mobile.css','css/theme-settings.css'])await page.addStyleTag({content:fs.readFileSync('codela-commerce-toolkit/admin/assets/'+file,'utf8').replace(/^\uFEFF/,'')});
 await page.locator('a[href*="nav-menus.php"]').click({trial:true});
 assert.equal(await page.locator('form').count(),process.env.STOREFRONT_GOOGLE_SOURCE?2:1);assert.equal(await page.locator('a[href*="nav-menus.php"]').count(),1);
 await page.locator('input[type=color]').fill('#123456');await page.locator('input[type=checkbox][name="theme_values[mobile_dock_enabled]"]').check();await page.locator('input[name="theme_values[footer_text]"]').fill('Özel not');
 const data=await page.locator('form').first().evaluate(form=>Object.fromEntries(new FormData(form)));assert.equal(data['theme_values[accent_color]'],'#123456');assert.equal(data['theme_values[mobile_dock_enabled]'],'1');assert.equal(data['theme_values[footer_text]'],'Özel not');
 const ids=await page.locator('[id]').evaluateAll(nodes=>nodes.map(n=>n.id));assert.equal(new Set(ids).size,ids.length);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Mobile hub does not overflow');
 if(process.env.STOREFRONT_GOOGLE_SOURCE){
  const original=await page.locator('.cdl-settings-content').innerHTML();
  // AJAX navigation inserts the same server-rendered fragment without a reload.
  await page.locator('.cdl-settings-content').evaluate((el,html)=>{el.innerHTML=html},original);
  const form=page.locator('#sf-google-settings form');
  assert.equal(await form.locator('input[name=sf_google_secret]').inputValue(),'');
  assert(!await page.content().then(html=>html.includes('secret-not-rendered')));
  assert.equal(await form.locator('input[name=sf_google_id]').inputValue(),'fixture.apps.googleusercontent.com');
  await form.locator('input[name=sf_google_secret]').fill('new-fixture-secret');
  await form.locator('button[type=submit]').click({trial:true});
  const submitted=await form.evaluate(el=>Object.fromEntries(new FormData(el)));
  assert.equal(submitted.action,'codela_sf_google_save');assert.equal(submitted.sf_google_secret,'new-fixture-secret');assert(!Object.keys(submitted).some(k=>k.startsWith('theme_values')));
  for(const width of [390,1280]){await page.setViewportSize({width,height:900});await form.scrollIntoViewIfNeeded();assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));await form.locator('button').click({trial:true});if(width===390)assert((await form.boundingBox()).width>250,'Mobile panel uses the available width');for(const id of ['#sf-google-id','#sf-google-secret','#sf-google-callback'])assert(await form.locator(id).evaluate(e=>{const r=e.getBoundingClientRect(),p=e.parentElement.getBoundingClientRect();return r.height>=44&&r.right<=p.right+1}),'Shared credential fields fit their parent at touch size');fs.mkdirSync('qa',{recursive:true});await page.screenshot({path:`qa/theme-google-${width}.png`,fullPage:true});}
 }
 // The first document can be another Codela tab. Existing scripts must bind
 // a newly inserted theme/demo view exactly once after each panel event.
 await page.addScriptTag({content:`window.panelListeners=[];window.jQuery=()=>({on:(events,fn)=>window.panelListeners.push(fn)});`});
 await page.addScriptTag({content:fs.readFileSync('codela-commerce-toolkit/admin/assets/js/theme-demo.js','utf8')});
 await page.evaluate(()=>{
  window.codelaThemeDemo={url:'/ajax',nonce:'fixture'};window.demoCalls=0;
  window.fetch=async()=>{window.demoCalls++;return{ok:true,json:async()=>({success:true,data:{total:1,completed:1,done:true,message:'Done'}})}};
  document.querySelector('.cdl-settings-content').innerHTML='<div id="codela-theme-demo" data-state="{&quot;done&quot;:false}"><button data-demo-start>Start</button><button data-demo-pause hidden>Pause</button><p role="status"></p><progress></progress><a data-demo-view hidden></a></div>';
  window.panelListeners.forEach(fn=>fn());window.panelListeners.forEach(fn=>fn());
 });
 await page.locator('[data-demo-start]').click();
 await page.waitForFunction(()=>window.demoCalls===1 && document.querySelector('[data-demo-start]').disabled);
 assert.equal(await page.evaluate(()=>window.demoCalls),1,'AJAX-inserted demo initializes once without reload');
 console.log('Single theme appearance form, native links, field submission and mobile layout passed.');
}finally{await browser.close();fs.unlinkSync(path);}})().catch(e=>{console.error(e);process.exitCode=1;});

