// P1-5b Mağazam: the store owner sees five headings, is refused admin-only screens,
// adds a product, opens an order, removes untouched samples; the administrator keeps everything.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const base=(process.env.SETUP_BASE_URL||'http://127.0.0.1:8896').replace(/\/$/,'');
const report=process.env.SETUP_REPORT_DIR||'qa/magazam';
const owner={email:process.env.OWNER_EMAIL,pass:process.env.OWNER_PASS};
const admin={user:process.env.ADMIN_USER,pass:process.env.ADMIN_PASS};
const orderUrl=process.env.ORDER_URL||'';
const productName=process.env.PRODUCT_NAME||'Kurulum Testi Vazo';
fs.mkdirSync(report,{recursive:true});
const shot=async(page,name)=>page.screenshot({path:path.join(report,name+'.png'),fullPage:true});
// Panel forms post to admin-post.php and come back with ?codela_notice=.
const submit=async(page,button)=>{await Promise.all([page.waitForURL(url=>String(url).includes('codela_notice='),{timeout:30000}),button.click()]);await page.waitForLoadState('networkidle');};
// The owner signs in where shoppers do (My Account); the administrator through wp-admin.
async function login(context,who,viaAccount){
 const page=await context.newPage();
 if(viaAccount){
  // Storefront's My Account asks for the email first, then the password.
  await page.goto(base+'/wp-login.php',{waitUntil:'networkidle'});
  const email=page.locator('input[type=email]:visible').first();
  await email.fill(who.email);await email.press('Enter');
  await page.locator('#password').waitFor({state:'visible',timeout:15000});
  await page.fill('#password',who.pass);
  await Promise.all([page.waitForURL(url=>String(url).includes('/wp-admin/'),{timeout:30000}),page.locator('button[name=login]').click()]);
 }else{
  await page.goto(base+'/wp-login.php?redirect_to='+encodeURIComponent(base+'/wp-admin/'),{waitUntil:'domcontentloaded'});
  await page.fill('#user_login',who.user);await page.fill('#user_pass',who.pass);
  await Promise.all([page.waitForLoadState('domcontentloaded'),page.click('#wp-submit')]);
 }
 await page.waitForLoadState('networkidle');
 return page;
}
const refused=async(page,url)=>{
 const response=await page.goto(base+url,{waitUntil:'domcontentloaded'});
 assert.equal(response.status(),403,'Mağaza sahibi şu ekranı açabildi: '+url);
};
(async()=>{
 const browser=await chromium.launch(process.env.CHROMIUM_BIN?{executablePath:process.env.CHROMIUM_BIN,args:['--no-sandbox']}:{});
 try{
  for(const [label,viewport] of [['masaustu',{width:1280,height:900}],['mobil',{width:390,height:844}]]){
   const context=await browser.newContext(viewport.width<600?{viewport,isMobile:true,hasTouch:true}:{viewport});
   const page=await login(context,owner,true);
   assert(page.url().includes('page=codela-magazam'),'Giriş Mağazam\'ı açmadı: '+page.url());
   assert.equal(await page.locator('body#error-page').count(),0);
   await shot(page,'magazam-'+label);
   if(label==='masaustu'){
    const links=await page.$$eval('#adminmenu > li.menu-top > a',as=>as.map(a=>a.getAttribute('href')));
    assert.equal(links.length,5,'Sol menüde beş başlık yok: '+links.join(' | '));
    for(const part of ['page=codela-magazam','post_type=product','page=codela-magazam-vitrin','page=codela-magazam-ayarlar'])assert(links.some(h=>h.includes(part)),'Menüde yok: '+part);
    assert(links.some(h=>h.includes('wc-orders')||h.includes('post_type=shop_order')),'Menüde Siparişler yok');
    for(const url of ['/wp-admin/plugins.php','/wp-admin/themes.php','/wp-admin/site-editor.php','/wp-admin/options-general.php','/wp-admin/user-new.php','/wp-admin/admin.php?page=codela-commerce-toolkit','/wp-admin/admin.php?page=wc-settings&tab=advanced','/wp-admin/admin.php?page=wc-settings&tab=integration','/wp-admin/admin.php?page=wc-status'])await refused(page,url);
    for(const action of ['product','settings','storefront','visibility','remove_demo']){
     const denied=await context.request.post(base+'/wp-admin/admin-post.php',{form:{action:'codela_store_'+action,_wpnonce:'invalid'},maxRedirects:0});
     assert.equal(denied.status(),403,action+' geçersiz nonce ile reddedilmedi');
    }
    // Quick add product.
    await page.goto(base+'/wp-admin/admin.php?page=codela-magazam-urun',{waitUntil:'networkidle'});
    await shot(page,'hizli-urun-'+label);
    await page.fill('#cdl-name',productName);await page.fill('#cdl-price','1.250,50');await page.fill('#cdl-stock','5');await page.fill('#cdl-newcat','Test kategorisi');
    await submit(page,page.locator('.cdl-store__form button[type=submit]'));
    assert(await page.locator('.cdl-store__notice.notice-success').count()>0,'Ürün kaydı başarı bildirimi göstermedi');
    const view=await page.locator('.cdl-store__notice a').first().getAttribute('href');
    const product=await context.newPage();
    const response=await product.goto(view,{waitUntil:'domcontentloaded'});
    assert.equal(response.status(),200);
    const text=await product.locator('body').innerText();
    assert(text.includes(productName)&&text.includes('₺'),'Yeni ürün mağazada TL fiyatla görünmüyor');
    await product.close();
    // Order opened from the native WooCommerce screen.
    if(orderUrl){
     const res=await page.goto(orderUrl,{waitUntil:'domcontentloaded'});
     assert.equal(res.status(),200);assert.equal(await page.locator('body#error-page').count(),0,'Sipariş ekranı açılmadı');
     await shot(page,'siparis-'+label);
    }
    // Remove untouched samples.
    await page.goto(base+'/wp-admin/admin.php?page=codela-magazam',{waitUntil:'networkidle'});
    const remove=page.locator('form.cdl-store__inline:has(input[value="codela_store_remove_demo"]) button');
    assert(await remove.count()>0,'Örnek ürünleri kaldır düğmesi yok');
    await submit(page,remove);
    assert(await page.locator('.cdl-store__notice.notice-success').count()>0,'Örnek ürün kaldırma bildirimi yok');
    const launch=page.locator('form.cdl-store__inline:has(input[value="launch"]) button');
    if(await launch.count()>0){
     await submit(page,launch.first());
     assert(await page.locator('.cdl-store__notice.notice-success').count()>0,'Yayına alma bildirimi yok');
    }
   }
   for(const [slug,name] of [['codela-magazam-vitrin','vitrin'],['codela-magazam-ayarlar','ayarlar']]){
    await page.goto(base+'/wp-admin/admin.php?page='+slug,{waitUntil:'networkidle'});
    assert.equal(await page.locator('body#error-page').count(),0,name+' açılmadı');
    if(label==='masaustu'){
     const action=name==='vitrin'?'codela_store_storefront':'codela_store_visibility';
     const form=page.locator('form:has(input[name=action][value="'+action+'"])').first();
     if(name==='vitrin'||await form.count()){
      const _wpnonce=await form.locator('input[name=_wpnonce]').inputValue();
      const invalid=name==='vitrin'?[{accent:'#123456'},{logo_id:'',accent:'bad'},{logo_id:'-1',accent:'#123456'}]:[{},{visibility:'bad'}];
      for(const fields of invalid){
       const result=await context.request.post(base+'/wp-admin/admin-post.php',{form:{action,_wpnonce,...fields},maxRedirects:0});
       assert.equal(result.status(),302);
       assert.match(new URL(result.headers().location,base).searchParams.get('codela_notice'),/^invalid(_logo)?$/);
      }
     }
    }
    await shot(page,name+'-'+label);
   }
   await context.close();
  }
  // The administrator keeps the full admin.
  const context=await browser.newContext({viewport:{width:1280,height:900}});
  const page=await login(context,admin,false);
  const links=await page.$$eval('#adminmenu > li.menu-top > a',as=>as.map(a=>a.getAttribute('href')));
  assert(links.some(h=>h.includes('page=codela-commerce-toolkit')),'Yönetici Codela menüsünü görmüyor');
  assert(links.some(h=>h.includes('plugins.php')),'Yönetici eklentiler menüsünü görmüyor');
  const res=await page.goto(base+'/wp-admin/admin.php?page=codela-magazam',{waitUntil:'networkidle'});
  assert.equal(res.status(),200);assert.equal(await page.locator('body#error-page').count(),0,'Yönetici Mağazam\'ı açamadı');
  await context.close();
  console.log('Mağazam kabulü tamam: beş başlık, yasak ekranlar, hızlı ürün, sipariş, örnek ürünler, yönetici erişimi.');
 }finally{await browser.close();}
})().catch(error=>{
 console.error(error);
 if(process.env.GITHUB_ACTIONS)console.log('::error title=Mağazam testi::'+String(error&&error.message||error).slice(0,900).replace(/%/g,'%25').replace(/\r?\n/g,'%0A'));
 process.exit(1);
});
