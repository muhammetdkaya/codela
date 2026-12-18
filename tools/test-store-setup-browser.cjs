// P1-2 store setup recipe: the finished store, seen by a visitor, with screenshots.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const base=process.env.SETUP_BASE_URL||'http://127.0.0.1:8896';
const urls=JSON.parse(process.env.SETUP_URLS||'{}');
const report=process.env.SETUP_REPORT_DIR||'qa/kurulum';
const locale=process.env.SETUP_LOCALE||'';
fs.mkdirSync(report,{recursive:true});
(async()=>{
 const browser=await chromium.launch(process.env.CHROMIUM_BIN?{executablePath:process.env.CHROMIUM_BIN,args:['--no-sandbox']}:{});
 const summary=[];
 try{
  const visit=async(name,url,viewport,check)=>{
   const context=await browser.newContext(viewport.width<600?{viewport,isMobile:true,hasTouch:true}:{viewport});
   const page=await context.newPage(),errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   const response=await page.goto(url,{waitUntil:'networkidle'});
   assert.equal(response.status(),200,name+': '+url+' HTTP '+response.status());
   const text=await page.locator('body').innerText();
   assert(!/Fatal error|Warning:|Notice:|Deprecated:/.test(text),name+': sayfada PHP hatası var');
   const lang=await page.evaluate(()=>document.documentElement.lang);
   // WordPress takes <html lang> from the translation ("tr" for tr_TR), not always the full locale.
   if(locale)assert.equal(lang.split('-')[0].toLowerCase(),locale.split('_')[0].toLowerCase(),name+': sayfa dili beklenen değil ('+lang+')');
   if(check)await check(page,text);
   assert.deepEqual(errors,[],name+': tarayıcı hatası');
   await page.screenshot({path:path.join(report,name+'.png'),fullPage:true});
   summary.push({name,url,lang,title:await page.title()});
   await context.close();
  };
  const desktop={width:1280,height:900},mobile={width:390,height:844};
  await visit('ana-sayfa-masaustu',base+'/',desktop);
  await visit('ana-sayfa-mobil',base+'/',mobile);
  // Product grids can finish painting after network idle; wait for a price before reading it.
  const priced=async(page,message)=>{
   await page.locator('.woocommerce-Price-amount').first().waitFor({timeout:20000}).catch(()=>{});
   if((await page.locator('body').innerText()).includes('₺'))return;
   // Say why: no price element, a hidden one, or a price without the TL sign.
   const seen=await page.evaluate(()=>{const all=[...document.querySelectorAll('.woocommerce-Price-amount')];return{count:all.length,visible:all.filter(e=>e.offsetParent!==null).length,inSource:document.body.textContent.includes('₺'),first:(all[0]||{}).outerHTML||'',template:document.body.className};});
   throw new Error(message+' — '+JSON.stringify(seen).slice(0,700));
  };
  await visit('magaza-mobil',urls.shop,mobile,async(page)=>priced(page,'Mağaza sayfasında TL fiyat yok'));
  await visit('urun-mobil',urls.product,mobile,async(page)=>{
   await priced(page,'Ürün sayfasında TL fiyat yok');
   assert(await page.locator('form.cart').count()>0,'Ürün sayfasında sepete ekleme formu yok');
  });
  fs.writeFileSync(path.join(report,'ozet.json'),JSON.stringify(summary,null,1));
  console.log('Kurulum ekran görüntüleri hazır: '+summary.map(s=>s.name).join(', '));
 }finally{await browser.close();}
})().catch(error=>{
 console.error(error);
 // A public annotation: Actions logs need a sign-in, the run page does not.
 if(process.env.GITHUB_ACTIONS)console.log('::error title=Kurulum ekran testi::'+String(error&&error.message||error).slice(0,900).replace(/%/g,'%25').replace(/\r?\n/g,'%0A'));
 process.exit(1);
});
