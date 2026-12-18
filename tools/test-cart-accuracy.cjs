#!/usr/bin/env node
// 2.1 P1-3: G02's 77 baskets through the real WooCommerce checkout in three cases —
// no coupon, free shipping threshold before the coupon, threshold after the coupon —
// 231 results. Every basket is a new guest cart on the Store API (the cart engine the
// theme uses): products, coupon, Türkiye address, shipping, then a cash-on-delivery
// order. Cart and order totals must equal the expectation to the kuruş. Baskets whose
// total goes up after the coupon (G02 marks Q03 and Q59, +29 TL) are reported apart.
//
// Needs a throwaway store made by the setup recipe, served at CART_BASE_URL, and
// WP-CLI for tools/test-cart-accuracy-wordpress.php (CART_WP, CART_WP_PATH).
// Writes sepet-dogrulugu.md/.csv/.json to CART_REPORT_DIR. CART_ONLY=Q03,Q59 runs a
// subset; CART_KEEP=1 leaves the test orders and settings in place.
'use strict';
const {execFileSync}=require('child_process');
const crypto=require('crypto');
const fs=require('fs');
const path=require('path');

const BASE=(process.env.CART_BASE_URL||'').replace(/\/$/,'');
const WP=(process.env.CART_WP||'wp').split(' ').filter(Boolean);
const WP_PATH=process.env.CART_WP_PATH||'';
const REPORT=process.env.CART_REPORT_DIR||'qa/sepet';
const ONLY=new Set((process.env.CART_ONLY||'').split(',').map(s=>s.trim()).filter(Boolean));
const FIXTURES=path.join(__dirname,'..','tests','fixtures','g02');
const HELPER=path.join(__dirname,'test-cart-accuracy-wordpress.php');
// The G02 delivery's own checksums: a changed file needs a new catalog version, not an edit.
const FILES={
  catalog:['G02_katalog_1.0.0_72bc700728250547.csv','b77f3b30a9160da320b8779fe77f480f4e239530226a61f42c89eba2b82ff163'],
  baskets:['G02_sepet_beklentileri_1.0.0_72bc700728250547.csv','3df897acc522ad3c2b2b1cde4266591f3a55b5b82a6ad2687341b42101e4adda'],
};
const SCENARIOS=[
  {id:'kuponsuz',label:'Kuponsuz',coupon:false,threshold:'once'},
  {id:'esik-once',label:'Eşik kupondan önce',coupon:true,threshold:'once'},
  {id:'esik-sonra',label:'Eşik kupondan sonra',coupon:true,threshold:'sonra'},
];
const EMAIL='g02-'+crypto.randomBytes(12).toString('hex')+'@example.test';
const SHIP_TO={first_name:'Deneme',last_name:'Sepet',company:'',address_1:'Deneme Sokak 1',address_2:'',city:'İstanbul',state:'TR34',postcode:'34000',country:'TR'};
const BILL_TO={...SHIP_TO,email:EMAIL,phone:'5550000000'};

if(!BASE){console.error('CART_BASE_URL gerekli.');process.exit(2);}

function wp(...args){
  const out=execFileSync(WP[0],[...WP.slice(1),'eval-file',HELPER,...args,...(WP_PATH?[`--path=${WP_PATH}`]:[])],{encoding:'utf8',stdio:['ignore','pipe','inherit'],maxBuffer:32*1024*1024});
  return out.trim().split('\n').filter(Boolean).pop()||'';
}
function readCsv([name,sha]){
  const raw=fs.readFileSync(path.join(FIXTURES,name));
  const digest=crypto.createHash('sha256').update(raw).digest('hex');
  if(digest!==sha) throw new Error(`${name} G02 teslimindeki dosyayla aynı değil (SHA-256 ${digest}).`);
  const [head,...lines]=raw.toString('utf8').replace(/^\uFEFF/,'').split(/\r?\n/).filter(Boolean);
  const keys=head.split(';');
  return lines.map(line=>Object.fromEntries(line.split(';').map((v,i)=>[keys[i],v])));
}
const tl=k=>`${(k/100).toLocaleString('tr-TR',{minimumFractionDigits:2,maximumFractionDigits:2})} TL`;
const signed=k=>`${k>0?'+':k<0?'−':''}${tl(Math.abs(k))}`;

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
function cartTotals(cart){
  const t=cart.totals;const scale=10**(2-Number(t.currency_minor_unit));
  const k=v=>Math.round(Number(v)*scale);
  return {items:k(t.total_items),discount:k(t.total_discount),shipping:k(t.total_shipping),total:k(t.total_price)};
}
async function checkout(basket,scenario,ctx){
  const s=new StoreSession();
  await s.call('GET','cart');
  for(const line of basket.lines){
    const item=ctx.items[line.code];
    await s.call('POST','cart/add-item',{id:item.id,quantity:line.qty,variation:item.variation});
  }
  if(scenario.coupon) await s.call('POST','cart/apply-coupon',{code:ctx.coupon});
  let cart=await s.call('POST','cart/update-customer',{billing_address:BILL_TO,shipping_address:SHIP_TO});
  const pkg=(cart.shipping_rates||[])[0]||{shipping_rates:[]};
  const rates=pkg.shipping_rates||[];
  const free=rates.find(r=>r.method_id==='free_shipping');
  const flat=rates.find(r=>r.method_id==='flat_rate');
  const preselected=(rates.find(r=>r.selected)||{}).method_id||'';
  // A shopper takes free shipping when it is offered (Codela's free shipping bar does the same).
  const pick=free||flat;
  if(pick&&!pick.selected) cart=await s.call('POST','cart/select-shipping-rate',{package_id:pkg.package_id,rate_id:pick.rate_id});
  const totals=cartTotals(cart);
  const order=await s.call('POST','checkout',{billing_address:BILL_TO,shipping_address:SHIP_TO,payment_method:'cod'});
  return {cart:totals,free:!!free,flat:!!flat,preselected,orderId:order.order_id,orderStatus:order.status};
}
function expect(basket,scenario,ctx){
  const discount=scenario.coupon?Math.min(ctx.discount,basket.total):0;
  const counted=scenario.threshold==='sonra'?basket.total-discount:basket.total;
  const shipping=counted>=ctx.threshold?0:ctx.shipping;
  return {items:basket.total,discount,shipping,total:basket.total-discount+shipping,free:shipping===0};
}
const same=(a,b)=>a&&b&&['items','discount','shipping','total'].every(k=>a[k]===b[k]);

async function main(){
  fs.mkdirSync(REPORT,{recursive:true});
  const catalog=readCsv(FILES.catalog);
  const rows=readCsv(FILES.baskets);
  const price=Object.fromEntries(catalog.map(r=>[r['Seçenek kodu'],Number(r['Birim fiyat (kuruş)'])]));
  const baskets=rows.map(r=>{
    const codes=[r['1. seçenek kodu'],r['2. seçenek kodu']].filter(Boolean);
    const lines=[...new Set(codes)].map(code=>({code,qty:codes.filter(c=>c===code).length}));
    const total=Number(r['Beklenen ürün toplamı (kuruş)']);
    const sum=codes.reduce((n,c)=>n+price[c],0);
    if(sum!==total||codes.length!==Number(r['Toplam adet'])) throw new Error(`${r['Sepet kimliği']} G02 içinde tutarsız.`);
    const names=codes.map(c=>catalog.find(x=>x['Seçenek kodu']===c)['Ürün adı']);
    return {id:r['Sepet kimliği'],type:r['Sepet türü'],lines,codes,total,risk:r['Risk işareti']||'',label:names.join(' + ')};
  });
  if(catalog.length!==11||baskets.length!==77||new Set(baskets.map(b=>b.codes.slice().sort().join('+'))).size!==77) throw new Error('G02 sözleşmesi 11 seçenek ve 77 benzersiz sepet bekliyor.');
  const run=ONLY.size?baskets.filter(b=>ONLY.has(b.id)):baskets;

  if(!run.length||(ONLY.size&&run.length!==ONLY.size)) throw new Error('Bilinmeyen CART_ONLY sepet kimliği.');
  const ctx=JSON.parse(wp('hazirla',path.join(FIXTURES,FILES.catalog[0]),EMAIL,BASE));
  const results=[];
  try{
    for(const c of catalog){
      const item=ctx.items[c['Seçenek kodu']];
      if(item.price!==price[c['Seçenek kodu']]) throw new Error(`${c['Seçenek kodu']} ${c['Ürün adı']}: mağazada ${tl(item.price)}, katalogda ${tl(price[c['Seçenek kodu']])}. Demo fiyatı değiştiyse yeni G02 katalog sürümü gerekir.`);
    }
    console.log(`WordPress ${ctx.wordpress}, WooCommerce ${ctx.woocommerce}: ${run.length} sepet × ${SCENARIOS.length} durum.`);
    let threshold='';
    for(const scenario of SCENARIOS){
      if(threshold!==scenario.threshold){wp('esik',scenario.threshold);threshold=scenario.threshold;}
      const started=Date.now();
      for(const basket of run){
        const row={basket:basket.id,scenario:scenario.id,expected:expect(basket,scenario,ctx)};
        try{Object.assign(row,await checkout(basket,scenario,ctx));}catch(error){row.error=String(error.message||error);}
        results.push(row);
      }
      const done=results.filter(r=>r.scenario===scenario.id);
      console.log(`${scenario.label}: ${done.length} sepet, ${done.filter(r=>r.error).length} hata, ${((Date.now()-started)/1000).toFixed(0)} sn.`);
    }
    const ids=results.filter(r=>r.orderId).map(r=>r.orderId);
    if(new Set(ids).size!==ids.length) throw new Error('Aynı sipariş birden çok sepette kullanıldı.');
    const orders={};
    for(let i=0;i<ids.length;i+=80) Object.assign(orders,JSON.parse(wp('siparisler',ids.slice(i,i+80).join(','))));
    for(const row of results){
      const scenario=SCENARIOS.find(s=>s.id===row.scenario);
      row.order=row.orderId?orders[row.orderId]:null;
      const problems=[];
      if(row.error) problems.push(row.error);
      else{
        if(!same(row.cart,row.expected)) problems.push('sepet tutarı farklı');
        if(row.free!==row.expected.free) problems.push(row.expected.free?'ücretsiz kargo sunulmadı':'ücretsiz kargo hak edilmeden sunuldu');
        if(!row.flat) problems.push('ücretli kargo sunulmadı');
        if(!row.order) problems.push('sipariş okunamadı');
        else{
          if(!same(row.order,row.expected)) problems.push('sipariş tutarı farklı');
          if(row.order.methods.join()!==(row.expected.free?'free_shipping':'flat_rate')) problems.push(`siparişteki kargo: ${row.order.methods.join()||'yok'}`);
          if(scenario.coupon!==row.order.coupons.includes(ctx.coupon)) problems.push('siparişteki kupon beklenen gibi değil');
          if(row.order.payment!=='cod'||row.order.email!==EMAIL) problems.push('siparişin ödeme veya adres bilgisi beklenen gibi değil');
        }
      }
      row.ok=!problems.length;row.problems=problems;
    }
  }finally{
    if(process.env.CART_KEEP!=='1') console.log(wp('temizle'));
  }
  report(run,results,ctx);
}

function report(run,results,ctx){
  const by=(id,sc)=>results.find(r=>r.basket===id&&r.scenario===sc);
  const failed=results.filter(r=>!r.ok);
  // Baskets that cost more after the coupon, measured at the real checkout.
  const rises=run.map(b=>{
    const plain=by(b.id,'kuponsuz'),after=by(b.id,'esik-sonra'),before=by(b.id,'esik-once');
    return {b,plain,after,before,diff:plain&&after&&after.order&&plain.order?after.order.total-plain.order.total:null,beforeDiff:plain&&before&&before.order&&plain.order?before.order.total-plain.order.total:null};
  });
  const rising=rises.filter(r=>r.diff>0);
  const flagged=run.filter(b=>b.risk);
  const ids=list=>list.map(b=>b.id).sort().join();
  const risesOk=ids(rising.map(r=>r.b))===ids(flagged)&&rising.every(r=>r.diff===ctx.shipping-ctx.discount)&&rises.every(r=>r.beforeDiff===null||r.beforeDiff<0);
  const preselectMiss=results.filter(r=>r.free&&r.preselected&&r.preselected!=='free_shipping').length;

  const md=[];
  md.push(`### Sepet doğruluğu (G02) — WordPress ${ctx.wordpress}, WooCommerce ${ctx.woocommerce}`,'');
  md.push(`Kural: ücretsiz kargo eşiği ${tl(ctx.threshold)}, kargo ${tl(ctx.shipping)}, sepet kuponu ${tl(ctx.discount)}. Her sepet yeni bir misafir sepeti; Store API ile ürün, kupon, Türkiye adresi, kargo ve kapıda ödeme siparişi.`,'');
  md.push('| Durum | Sepet | Kuruşu kuruşuna eşleşen | Ücretsiz kargo |','|---|---:|---:|---:|');
  for(const sc of SCENARIOS){
    const rows=results.filter(r=>r.scenario===sc.id);
    md.push(`| ${sc.label} | ${rows.length} | ${rows.filter(r=>r.ok).length} | ${rows.filter(r=>r.free).length} |`);
  }
  md.push(`| **Toplam** | **${results.length}** | **${results.length-failed.length}** | |`,'');
  md.push('#### Kupon sonrası toplamı artan sepetler','');
  md.push('Eşik kupondan sonra hesaplanınca indirim sepeti eşiğin altına düşürür; kargo ücreti indirimden büyük olduğu için müşteri kuponla daha çok öder.','');
  md.push('| Sepet | Ürünler | Ürün toplamı | Kuponsuz | Eşik kupondan önce | Eşik kupondan sonra | Fark (sonra − kuponsuz) |','|---|---|---:|---:|---:|---:|---:|');
  for(const r of rises.filter(r=>r.diff>0||r.b.risk)){
    md.push(`| ${r.b.id}${r.b.risk?' ⚠':''} | ${r.b.label} | ${tl(r.b.total)} | ${r.plain&&r.plain.order?tl(r.plain.order.total):'—'} | ${r.before&&r.before.order?tl(r.before.order.total):'—'} | ${r.after&&r.after.order?tl(r.after.order.total):'—'} | ${r.diff===null?'—':signed(r.diff)} |`);
  }
  md.push('',risesOk?`Artan sepetler G02'nin işaretledikleriyle aynı (${flagged.map(b=>b.id).join(', ')}; her biri ${signed(ctx.shipping-ctx.discount)}); eşik kupondan önce hesaplanınca hiçbir sepet artmıyor.`:'**Artan sepetler G02 beklentisiyle aynı değil.**','');
  if(preselectMiss) md.push(`Not: ${preselectMiss} sepette ücretsiz kargo sunulduğu hâlde WooCommerce ücretli kargoyu önceden seçmişti; test ücretsiz kargoyu seçti.`,'');
  if(failed.length){
    md.push('#### Eşleşmeyenler','','| Sepet | Durum | Beklenen | Sepet API | Sipariş | Sorun |','|---|---|---:|---:|---:|---|');
    for(const r of failed.slice(0,40)){
      const sc=SCENARIOS.find(s=>s.id===r.scenario);
      md.push(`| ${r.basket} | ${sc.label} | ${tl(r.expected.total)} | ${r.cart?tl(r.cart.total):'—'} | ${r.order?tl(r.order.total):'—'} | ${r.problems.join('; ').replace(/\|/g,'/')} |`);
    }
    if(failed.length>40) md.push('',`…ve ${failed.length-40} satır daha (sepet-dogrulugu.csv).`);
    md.push('');
  }
  fs.writeFileSync(path.join(REPORT,'sepet-dogrulugu.md'),md.join('\n')+'\n');

  const head=['Sepet','Durum','Ürünler','Beklenen ürün','Beklenen indirim','Beklenen kargo','Beklenen toplam','Sepet ürün','Sepet indirim','Sepet kargo','Sepet toplam','Sipariş','Sipariş toplamı','Ücretsiz kargo sunuldu','Sonuç','Sorun'];
  const csv=[head.join(';')];
  for(const r of results){
    const b=run.find(x=>x.id===r.basket),sc=SCENARIOS.find(s=>s.id===r.scenario);
    const k=v=>v===undefined||v===null?'':(v/100).toFixed(2).replace('.',',');
    csv.push([r.basket,sc.label,b.label,k(r.expected.items),k(r.expected.discount),k(r.expected.shipping),k(r.expected.total),
      k(r.cart&&r.cart.items),k(r.cart&&r.cart.discount),k(r.cart&&r.cart.shipping),k(r.cart&&r.cart.total),
      r.orderId||'',k(r.order&&r.order.total),r.free===undefined?'':(r.free?'evet':'hayır'),r.ok?'eşleşti':'EŞLEŞMEDİ',(r.problems||[]).join(', ')].map(v=>String(v).replace(/;/g,',')).join(';'));
  }
  fs.writeFileSync(path.join(REPORT,'sepet-dogrulugu.csv'),'\uFEFF'+csv.join('\n')+'\n');
  fs.writeFileSync(path.join(REPORT,'sepet-dogrulugu.json'),JSON.stringify({wordpress:ctx.wordpress,woocommerce:ctx.woocommerce,rules:{threshold:ctx.threshold,shipping:ctx.shipping,discount:ctx.discount},results},null,1));
  console.log(md.join('\n'));
  const total=run.length*SCENARIOS.length;
  if(failed.length||results.length!==total||!risesOk){
    console.error(`Sepet doğruluğu: ${results.length-failed.length}/${total} eşleşti${risesOk?'':'; kupon sonrası artan sepetler beklenenden farklı'}.`);
    process.exitCode=1;
  }else{
    console.log(`Sepet doğruluğu tamam: ${total}/${total} sonuç kuruşu kuruşuna eşleşti.`);
  }
}

main().catch(error=>{console.error(`Sepet doğruluğu: ${error.message||error}`);process.exitCode=1;});
