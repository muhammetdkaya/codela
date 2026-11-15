const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const path=require('node:path').join(require('node:os').tmpdir(),'codela-theme-settings-browser.html');
const repeaterPath=path.replace('.html','-repeater.html');
const integrationsPath=path.replace('.html','-integrations.html');
execFileSync(process.env.PHP_BIN||'php',['tools/test-theme-support.php'],{env:{...process.env,RENDER_THEME_SETTINGS:path,RENDER_THEME_REPEATER:repeaterPath,RENDER_THEME_INTEGRATIONS:integrationsPath}});
(async()=>{const browser=await chromium.launch(process.env.CHROMIUM_BIN?{executablePath:process.env.CHROMIUM_BIN,args:['--no-sandbox']}:{});try{
 const page=await browser.newPage({viewport:{width:390,height:844}}),pageErrors=[];page.on('pageerror',error=>pageErrors.push(error.message));
 // A secure origin supplies the same native crypto.randomUUID used by WP over HTTPS.
 await page.route('https://store.test/',route=>route.fulfill({contentType:'text/html; charset=utf-8',body:fs.readFileSync(path,'utf8')}));await page.goto('https://store.test/');
 for(const file of ['admin.css','admin-dark.css','mobile/mobile.css','css/theme-settings.css'])await page.addStyleTag({content:fs.readFileSync('codela-commerce-toolkit/admin/assets/'+file,'utf8').replace(/^\uFEFF/,'')});

 assert.equal(await page.locator('.cdl-theme-appearance').count(),1);assert.equal(await page.locator('a[href*="nav-menus.php"]').count(),0);assert(await page.locator('#codela-theme-updates').count());assert.equal(await page.locator('.cdl-theme-template-grid').count(),0,'Appearance no longer duplicates starter cards');
 await page.locator('input[type=color]').fill('#123456');await page.locator('input[type=checkbox][name="theme_values[mobile_dock_enabled]"]').check();await page.locator('input[name="theme_values[footer_text]"]').fill('Özel not');
 const data=await page.locator('.cdl-theme-appearance').evaluate(form=>Object.fromEntries(new FormData(form)));assert.equal(data['theme_values[accent_color]'],'#123456');assert.equal(data['theme_values[mobile_dock_enabled]'],'1');assert.equal(data['theme_values[footer_text]'],'Özel not');
 // One true vertical column: field labels and controls share compact rows,
 // independent of the theme's old category grouping.
 const fields=page.locator('.cdl-theme-fields > .cdl-theme-field');
 assert.equal(await fields.count(),3,'All test-schema fields render in one group');
 assert.deepEqual(await fields.locator('label').allTextContents(),['Footer notu','Mobil alt menü','Accent'],'Footer note precedes native switches and remaining fields');
 assert.equal(await page.locator('.cdl-theme-fields > .cdl-list-item').count(),0,'Compact rows are isolated from generic module-list CSS');
 assert.equal(await page.locator('.cdl-theme-section').count(),0,'Category headers do not consume extra rows');
 assert(await page.locator('input[name="theme_values[footer_text]"]').evaluate(el=>el.getBoundingClientRect().height>=44),'Appearance text input uses native 44px minimum height');
 assert(await page.locator('.cdl-theme-fields > .cdl-theme-field-copy label').count()===0,'Rows retain their paired label and control structure');
 assert.equal(await page.locator('.cdl-theme-shell').count(),1,'Appearance uses one native settings panel');
 const ids=await page.locator('[id]').evaluateAll(nodes=>nodes.map(n=>n.id));assert.equal(new Set(ids).size,ids.length);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Mobile hub does not overflow');
 // Native on/off submission, label activation and Space remain usable at every width.
 fs.mkdirSync('qa',{recursive:true});
 const dock=page.getByRole('switch',{name:'Mobil alt menü',exact:true});
 for(const mode of ['light','dark'])for(const width of [320,390,600,768,1024,1440]){
  await page.setViewportSize({width,height:900});
  await page.evaluate(mode=>{document.documentElement.className=`codela-theme-${mode}`;document.body.className=`codela-theme-${mode}`;},mode);
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`Theme hub fits ${mode} ${width}px`);
  assert(await dock.evaluate(el=>{const r=el.getBoundingClientRect();return r.width>=44&&r.height>=44;}),'Switch has a 44px target');
  assert(await dock.evaluate(el=>{const r=el.nextElementSibling.getBoundingClientRect();return Math.abs(r.width-42)<1&&Math.abs(r.height-24)<1;}),'Theme switch matches shared 42 by 24 Codela control');
  assert(await page.locator('.cdl-theme-fields').evaluate(el=>getComputedStyle(el).display==='block'),'Appearance stays single-column at every width');
  const measured=await page.locator('.cdl-theme-fields > .cdl-theme-field').evaluateAll(nodes=>nodes.map(node=>{
   const label=node.querySelector('label').getBoundingClientRect(),row=node.getBoundingClientRect(),ctrl=node.querySelector('.cdl-theme-control').getBoundingClientRect();
   return {left:label.left-row.left,right:row.right-ctrl.right,height:row.height};
  }));
  assert(measured.every(x=>x.left>=-1&&x.left<=14&&x.right>=-1&&x.right<=14&&x.height<=92),'Controls align and rows match native Codela sizing: '+JSON.stringify({mode,width,measured}));
  await dock.uncheck();
  assert.equal(await page.locator('.cdl-theme-appearance').evaluate(form=>new FormData(form).get('theme_values[mobile_dock_enabled]')),'0','Unchecked switch submits the hidden zero');
  await page.locator('label[for="codela-theme-mobile_dock_enabled"]').click();assert(await dock.isChecked(),'Text label toggles the setting');
  await dock.focus();await page.keyboard.press('Space');assert(!await dock.isChecked(),'Space toggles the native checkbox');
  assert(await dock.evaluate(el=>!!document.getElementById(el.getAttribute('aria-describedby'))?.textContent),'Help text remains associated');
  assert(await page.locator('.cdl-theme-appearance').evaluate(form=>new FormData(form).get('theme_values[footer_text]')==='Özel not'),'Other fields survive toggle changes');
  if([390,1440].includes(width)){await page.locator('.cdl-theme-hub').scrollIntoViewIfNeeded();await page.screenshot({path:`qa/theme-hub-${mode}-${width}.png`,fullPage:true});}
 }
 await page.emulateMedia({reducedMotion:'reduce'});assert.equal(await dock.evaluate(el=>getComputedStyle(el.nextElementSibling).transitionDuration),'0s');await page.emulateMedia({reducedMotion:'no-preference'});
 await page.evaluate(()=>{document.documentElement.className='codela-theme-light';document.body.className='codela-theme-light';});
 if(process.env.STOREFRONT_GOOGLE_SOURCE){
  // Sidebar navigation swaps to the separately rendered connections screen.
  await page.locator('.cdl-settings-content').evaluate((el,html)=>{
    el.innerHTML=new DOMParser().parseFromString(html,'text/html').querySelector('.cdl-settings-content').innerHTML;
  },fs.readFileSync(integrationsPath,'utf8'));
  assert(await page.locator('#codela-theme-integrations').count());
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
 await page.addScriptTag({content:fs.readFileSync('codela-commerce-toolkit/admin/assets/js/theme-settings.js','utf8')});
 // Network-bound upgrades use one AJAX request, not a heavy HTML installation
 // page; existing forms still provide a non-JS fallback.
 await page.evaluate(()=>{window.codelaThemeManager={url:'/theme-action',nonce:'test-nonce'};});
 let ajaxRequests=0;
 await page.route('https://store.test/theme-action',async route=>{
  ajaxRequests++;
  const action=new URLSearchParams(route.request().postData()).get('operation');
  const data=action==='update'
   ?{installed:'0.1.143',latest:'0.1.143',canUpdate:false,message:'Tema güncel.',checked:'13.11.2026 19:00'}
   :{installed:'0.1.141',latest:'0.1.143',canUpdate:true,message:'Yeni sürüm hazır.',checked:'13.11.2026 18:00'};
  await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({success:true,data})});
 });
 await page.locator('button[data-theme-operation="check"]').click();
 await page.getByText('Yeni sürüm hazır.',{exact:true}).waitFor();
 assert.equal(await page.locator('[data-theme-latest]').innerText(),'0.1.143');
 await page.locator('button[data-theme-operation="update"]').click();
 await page.getByText('Tema güncel.',{exact:true}).waitFor({state:'attached'});
 assert(!(await page.locator('[data-theme-status]').isHidden()),'Update result remains readable beneath the compact version controls');
 assert.equal(await page.locator('[data-theme-installed]').innerText(),'0.1.143');
 assert(await page.locator('[data-theme-update-form]').isHidden());
 assert.equal(ajaxRequests,2,'Check and upgrade use one request each');

 await page.locator('.cdl-settings-content').evaluate((el,html)=>{el.innerHTML=html;},fs.readFileSync(repeaterPath,'utf8'));
 await page.evaluate(()=>{window.panelListeners.forEach(fn=>fn());window.panelListeners.forEach(fn=>fn());});
 await page.locator('[data-add]').click();await page.locator('[data-add]').click();
 assert.equal(await page.locator('[data-rows] > .cdl-theme-row').count(),2,'Repeated AJAX events do not bind twice');
 assert(await page.locator('[data-rows] input[type=text]').evaluateAll(inputs=>inputs.every(el=>el.labels.length===1&&!!document.getElementById(el.getAttribute('aria-describedby')))),'Cloned rows retain unique labels and descriptions');
 await page.locator('[data-rows] input[type=text]').nth(0).fill('First');await page.locator('[data-rows] input[type=text]').nth(1).fill('Second');
 await page.locator('[data-down]').first().click();
 assert.equal(await page.locator('input[name="theme_values[slides][0][title]"]').inputValue(),'Second','Move controls update the submitted order');
 await page.locator('[data-remove]').first().click();assert.equal(await page.locator('input[name="theme_values[slides][0][title]"]').inputValue(),'First','Removal keeps contiguous submitted names');
 await page.addScriptTag({content:fs.readFileSync('codela-commerce-toolkit/admin/assets/js/theme-demo.js','utf8')});
 await page.evaluate(()=>{
  window.codelaThemeDemo={url:'/ajax',nonce:'fixture'};window.demoCalls=0;
  window.fetch=async()=>{window.demoCalls++;return{ok:true,json:async()=>({success:true,data:{total:1,completed:1,done:true,message:'Done'}})}};
  document.querySelector('.cdl-settings-content').innerHTML='<div data-installer-preset="commerce"><div id="codela-theme-demo" data-demo-action="codela_theme_demo" data-state="{&quot;done&quot;:false}"><button data-demo-start>Start</button><button data-demo-pause hidden>Pause</button><p role="status"></p><progress></progress><a data-demo-view hidden></a></div></div>';
  window.panelListeners.forEach(fn=>fn());window.panelListeners.forEach(fn=>fn());
 });
 await page.locator('[data-demo-start]').click();
 await page.waitForFunction(()=>window.demoCalls===1 && document.querySelector('[data-demo-start]').disabled);
 assert.equal(await page.evaluate(()=>window.demoCalls),1,'AJAX-inserted demo initializes once without reload');
 // Production preference CSS with long channel labels and native radio groups.
 fs.mkdirSync('qa',{recursive:true});
 const source=fs.readFileSync('codela-commerce-toolkit/includes/consent-center.php','utf8');
 const prefsCSS=source.slice(source.indexOf('            .codela-prefs{'),source.indexOf('\nCSS',source.indexOf('            .codela-prefs{')));
 for(const width of [320,390,800,801,1000,1280,1440]){
  await page.setViewportSize({width,height:900});
  await page.setContent(`<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>*{box-sizing:border-box}body{margin:0;font-family:Arial}main{max-width:1080px;padding:20px;margin:auto}@media(min-width:801px){main{padding-left:300px}}${prefsCSS}</style></head><body><main><section class="codela-prefs"><h2>Tercihlerim</h2><form><div class="codela-prefs-section"><div class="codela-prefs-purpose"><div class="codela-prefs-purpose-copy"><strong>Uzun tercih açıklaması</strong><span>ÇokUzunBitişikBirTercihAçıklamasıVeBildirimKanalıAdıİleYerleşimKontrolü</span></div><div class="codela-prefs-channels"><div class="codela-prefs-channel"><span class="codela-prefs-channel-label">WhatsApp ve e-posta bildirimleri</span><div class="codela-prefs-choice"><label><input type="radio" name="choice" value="yes"><span>İzin ver</span></label><label><input type="radio" name="choice" value="no"><span>İzin verme</span></label></div></div></div></div></div></form></section></main></body></html>`);
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`Preferences fit ${width}px`);
  const choice=page.locator('.codela-prefs-choice');assert((await choice.boundingBox()).height>=44,'Radio labels retain touch target');
  await choice.locator('label').last().click();assert(await choice.locator('input[value=no]').isChecked(),'Native preference selection works');
  if([320,1280].includes(width))await page.screenshot({path:`qa/preferences-${width}.png`,fullPage:true});
 }
 assert.deepEqual(pageErrors,[],'Theme controllers do not throw browser errors');
 console.log('Unified theme page, light/dark responsive controls, native switch submission, protected forms, AJAX repeaters/demo and responsive preference controls passed.');
}finally{await browser.close();fs.unlinkSync(path);fs.unlinkSync(repeaterPath);fs.unlinkSync(integrationsPath);}})().catch(e=>{console.error(e);process.exitCode=1;});



