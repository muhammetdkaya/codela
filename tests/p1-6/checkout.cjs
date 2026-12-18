'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const base=process.env.SITE_URL;
assert.equal(process.env.GITHUB_ACTIONS,'true');
assert.equal(process.env.SITE,'/tmp/kurulum-wp');
assert.equal(base,'http://127.0.0.1:8896');
const owner={email:'magaza@example.test',pass:process.env.OWNER_PASS};
const productName='Prova Seramik Vazo',report='qa/p16';
fs.mkdirSync(report,{recursive:true});
const BASE=base, EMAIL='p16@example.test';
const SHIP_TO={first_name:'Deneme',last_name:'Sepet',company:'',address_1:'Deneme Sokak 1',address_2:'',city:'İstanbul',state:'TR34',postcode:'34000',country:'TR'};
const BILL_TO={...SHIP_TO,email:EMAIL,phone:'5550000000'};

class StoreSession{
  constructor(){this.cookies=new Map();this.token='';this.nonce='';}
  async call(method,route,body){
    const headers={Accept:'application/json'};
    if(body) headers['Content-Type']='application/json';
    if(this.token) headers['Cart-Token']=this.token;
    if(this.nonce) headers.Nonce=this.nonce;
    if(this.cookies.size) headers.Cookie=[...this.cookies].map(([k,v])=>`${k}=${v}`).join('; ');
    const res=await fetch(`${BASE}/?rest_route=/wc/store/v1/${route}`,{method,headers,body:body?JSON.stringify(body):undefined,redirect:'manual',signal:AbortSignal.timeout(60000)});
    for(const cookie of (res.headers.getSetCookie?res.headers.getSetCookie():[])){
      const pair=cookie.split(';')[0];const at=pair.indexOf('=');
      if(at>0) this.cookies.set(pair.slice(0,at).trim(),pair.slice(at+1));
    }
    this.token=res.headers.get('cart-token')||this.token;
    this.nonce=res.headers.get('nonce')||this.nonce;
    const text=await res.text();
    let data;try{data=JSON.parse(text);}catch{throw new Error(`${method} ${route}: ${res.status}, JSON değil: ${text.slice(0,160)}`);}
    if(!res.ok) throw new Error(`${method} ${route}: ${res.status} ${data.code||''} ${data.message||''}`.trim());
    return data;
  }
}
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

const evidence=[];
function inspect(stage,order=0){
 const out=execFileSync('wp',['eval-file','tests/p1-6/inspect.php',stage,String(order),'--path='+process.env.SITE],{encoding:'utf8',stdio:['ignore','pipe','inherit']});
 const {edit,...result}=JSON.parse(out.trim().split('\n').pop());
 evidence.push(result);
 console.log('P1-6 '+JSON.stringify(result));
 return {...result,edit};
}
(async()=>{
 const browser=await chromium.launch();
 try{
  const context=await browser.newContext({viewport:{width:1280,height:900}});
  await context.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const page=await login(context,owner,true);
  assert(page.url().includes('page=codela-magazam'));
  await page.goto(base+'/wp-admin/admin.php?page=codela-magazam-urun',{waitUntil:'networkidle'});
  await page.fill('#cdl-name',productName);
  await page.fill('#cdl-price','600,00');
  await page.fill('#cdl-stock','10');
  await submit(page,page.locator('.cdl-store__form button[type=submit]'));
  assert(await page.locator('.cdl-store__notice.notice-success').count()>0);
  await page.screenshot({path:report+'/01-panel.png'});
  const view=await page.locator('.cdl-store__notice a').first().getAttribute('href');
  const before=inspect('before');
  const guest=await browser.newContext();
  await guest.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const product=await guest.newPage();
  const response=await product.goto(view,{waitUntil:'networkidle'});
  assert.equal(response.status(),200);
  assert((await product.locator('body').innerText()).includes(productName));
  await product.screenshot({path:report+'/02-product.png'});
  const buyer=new StoreSession();
  const empty=await buyer.call('GET','cart');
  assert.equal(empty.items.length,0);
  await buyer.call('POST','cart/add-item',{id:before.product,quantity:1});
  const address={billing_address:BILL_TO,shipping_address:SHIP_TO};
  const cart=await buyer.call('POST','cart/update-customer',address);
  assert.equal(cart.items.length,1);
  assert.equal(cart.items[0].id,before.product);
  assert.equal(cart.items[0].quantity,1);
  assert.equal(cart.totals.currency_code,'TRY');
  assert.equal(Number(cart.totals.currency_minor_unit),2);
  assert.deepEqual(['total_items','total_shipping','total_price'].map(k=>Number(cart.totals[k])),[60000,5000,65000]);
  console.log('P1-6 cart=600.00 + 50.00 = 650.00 TRY');
  const order=await buyer.call('POST','checkout',{...address,payment_method:'cod'});
  assert(order.order_id>0);
  const checkout=inspect('checkout',order.order_id);
  assert.equal(checkout.product,before.product);
  assert.equal(new URL(checkout.edit).origin,base);
  const opened=await page.goto(checkout.edit,{waitUntil:'networkidle'});
  assert.equal(opened.status(),200);
  assert.equal(await page.locator('body#error-page').count(),0);
  assert((await page.locator('body').innerText()).includes(productName));
  await page.screenshot({path:report+'/03-order.png',fullPage:true});
  const delivered=inspect('deliver',order.order_id);
  const repeated=inspect('repeat',order.order_id);
  const readback=inspect('readback',order.order_id);
  for(const row of [repeated,readback]){
   assert.deepEqual({...row,stage:'deliver'},delivered);
  }
  await page.reload({waitUntil:'networkidle'});
  await page.screenshot({path:report+'/04-completed.png',fullPage:true});
  fs.writeFileSync(report+'/evidence.json',JSON.stringify(evidence,null,2));
  console.log('P1-6 PASS: one order, one stock reduction, one COD completion after replay. No money moved.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
