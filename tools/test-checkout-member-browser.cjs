// Klasik kasa: giriş yapmış ama kayıtlı adresi olmayan üye sipariş verebilir.
// Hazırlığı tools/test-checkout-member-wordpress.php yapar. Yalnız deneme sitesinde çalıştırın.
'use strict';
const assert=require('node:assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const base=(process.env.CHECKOUT_BASE_URL||'').replace(/\/$/,'');
const env=name=>{assert(process.env[name],name+' gerekli.');return process.env[name];};
(async()=>{
 const browser=await chromium.launch(process.env.CHROMIUM_BIN?{executablePath:process.env.CHROMIUM_BIN,args:['--no-sandbox']}:{});
 try{
  const context=await browser.newContext({viewport:{width:390,height:844}});
  // The sign-in itself is not what is tested here, and a store may show its own form instead of wp-login.php.
  await context.request.post(base+'/wp-login.php',{form:{log:env('CHECKOUT_LOGIN'),pwd:env('CHECKOUT_PASS'),testcookie:'1','wp-submit':'x'},headers:{Cookie:'wordpress_test_cookie=WP%20Cookie%20check'}});
  assert((await context.cookies()).some(c=>c.name.startsWith('wordpress_logged_in_')),'Üye girişi yapılamadı.');
  const page=await context.newPage();
  await page.goto(base+'/?add-to-cart='+env('CHECKOUT_PRODUCT'));
  await page.goto(base+'/'+env('CHECKOUT_PATH')+'/',{waitUntil:'networkidle'});
  assert.equal(await page.locator('#codela-checkout-address-overview').count(),0,'Adresi olmayan üyeye kayıtlı adres kutusu gösterildi.');
  // The fields as the form asks for them: lists filled one after another, then everything else.
  await page.evaluate(async()=>{
   const form=document.querySelector('form.checkout'),wait=ms=>new Promise(r=>setTimeout(r,ms));
   const field=name=>form.querySelector(`[name="${name}"]`);
   const set=(name,value)=>{const el=field(name);if(!el)return;el.value=value;window.jQuery(el).trigger('change');};
   set('billing_first_name','Deneme');set('billing_last_name','Üye');set('billing_phone','05320000000');set('billing_address_1','Deneme Sokak 1');set('billing_postcode','34710');
   for(const [name,typed] of [['billing_state','TR34'],['billing_city','Kadıköy'],['billing_neighborhood','Deneme']]){
    const el=field(name);if(!el)continue;
    if(el.tagName!=='SELECT'){set(name,typed);continue;}
    for(let n=0;n<40&&![...el.options].some(o=>o.value);n++)await wait(250);
    const options=[...el.options].map(o=>o.value).filter(Boolean);
    set(name,options.includes(typed)?typed:options[0]||'');await wait(500);
   }
  });
  await page.waitForLoadState('networkidle');
  await page.evaluate(()=>document.querySelectorAll('form.checkout .validate-required input[type=checkbox],form.checkout input[name=codela_ms_accept],form.checkout input[name=codela_ob_accept],form.checkout input[name=terms]').forEach(el=>{el.checked=true;}));
  const answer=page.waitForResponse(r=>r.url().includes('wc-ajax=checkout'),{timeout:20000}).catch(()=>null);
  await page.evaluate(()=>window.jQuery('form.checkout').trigger('submit'));
  const sent=await answer;
  assert(sent,'Sipariş hiç gönderilmedi: kasadaki bir denetim sessizce durdurdu.');
  const done=await page.waitForURL(/order-received|key=wc_order/,{timeout:30000}).then(()=>true,()=>false);
  assert(done,'Sipariş alınmadı: '+(await page.locator('.woocommerce-error,.woocommerce-NoticeGroup,.wc-block-components-notice-banner').allInnerTexts()).join(' ').replace(/\s+/g,' ').slice(0,500));
  console.log('Kayıtlı adresi olmayan üyenin siparişi alındı.');
 }finally{await browser.close();}
})().catch(error=>{
 console.error(error);
 if(process.env.GITHUB_ACTIONS)console.log('::error title=Üye kasası::'+String(error&&error.message||error).slice(0,900).replace(/%/g,'%25').replace(/\r?\n/g,'%0A'));
 process.exit(1);
});
