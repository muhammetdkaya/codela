// Read-only lab measurements. No publishing, login or cache purge on production.
const {chromium}=require('playwright'),fs=require('node:fs'),assert=require('node:assert/strict');
const out=process.env.SF_REPORT_DIR;fs.mkdirSync(out,{recursive:true});const fixture=fs.existsSync(out+'/layout-fixture.json')?JSON.parse(fs.readFileSync(out+'/layout-fixture.json')):null;
const report={source:process.env.GITHUB_SHA,date:new Date().toISOString(),method:'Three independent cold Chromium mobile contexts, 390x844, 4x CPU, 150ms latency, 1.6Mbps down/0.75Mbps up; no server-cache purge. Synthetic fixture and public production are reported separately. Event durations are lab interactions, not field INP.',samples:[]};
const save=()=>fs.writeFileSync(out+'/layout-cold-mobile.json',JSON.stringify(report,null,2));
(async()=>{const browser=await chromium.launch();try{
for(const [name,url] of Object.entries({...fixture?{fixture:'http://127.0.0.1:8891/?page_id='+fixture.page_id}:{},production:'https://codela.dev/'})){
 for(let repeat=1;repeat<=3;repeat++){
  const context=await browser.newContext({viewport:{width:390,height:844},deviceScaleFactor:3,isMobile:true,hasTouch:true}),page=await context.newPage();
  try{
   await context.addInitScript(()=>{window.layoutMetrics={lcp:0,shifts:[],events:[]};
    new PerformanceObserver(list=>{for(const e of list.getEntries()){window.layoutMetrics.lcp=e.startTime;window.layoutMetrics.lcpElement={url:e.url,tag:e.element?.tagName,className:e.element?.className};}}).observe({type:'largest-contentful-paint',buffered:true});
    new PerformanceObserver(list=>{for(const e of list.getEntries())if(!e.hadRecentInput)window.layoutMetrics.shifts.push({at:e.startTime,value:e.value});}).observe({type:'layout-shift',buffered:true});
    new PerformanceObserver(list=>{for(const e of list.getEntries())if(e.interactionId)window.layoutMetrics.events.push({duration:e.duration,name:e.name});}).observe({type:'event',buffered:true,durationThreshold:16});});
   const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');await cdp.send('Emulation.setCPUThrottlingRate',{rate:4});
   await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:1600000/8,uploadThroughput:750000/8});
   const response=await page.goto(url,{waitUntil:'load',timeout:90000});await page.waitForTimeout(2000);
   const sample=await page.evaluate(()=>{const metrics=window.layoutMetrics;let cls=0,sum=0,first=0,last=0;for(const shift of metrics.shifts){if(shift.at-last>1000||shift.at-first>5000){sum=0;first=shift.at;}sum+=shift.value;last=shift.at;cls=Math.max(cls,sum);}
    return {lcpMs:metrics.lcp,lcpElement:metrics.lcpElement,themeVersion:document.querySelector('link[href*="styles/tokens.css"]')?.href,resources:performance.getEntriesByType('resource').map(r=>({url:r.name,bytes:r.transferSize,duration:r.duration,start:r.startTime})),cls,sections:document.querySelectorAll('.sf-section').length,domNodes:document.querySelectorAll('*').length,priorityImages:document.querySelectorAll('img[fetchpriority=high]').length,bytes:performance.getEntriesByType('resource').reduce((n,r)=>n+r.transferSize,performance.getEntriesByType('navigation')[0]?.transferSize||0),images:[...document.images].map(img=>({src:img.currentSrc,width:img.clientWidth,loading:img.loading,priority:img.fetchPriority}))};});
   Object.assign(sample,{name,repeat,status:response.status()});
   const next=page.locator('.sf-section--hero [data-gallery-next]:visible').first();
   if(await next.count()){await next.click();await page.waitForTimeout(300);sample.interactionDurations=await page.evaluate(()=>window.layoutMetrics.events.map(e=>e.duration));}
   report.samples.push(sample);save();console.log('LAYOUT_COLD_MOBILE '+JSON.stringify({name,repeat,status:sample.status,lcpMs:sample.lcpMs,cls:sample.cls,sections:sample.sections,bytes:sample.bytes,interactionDurations:sample.interactionDurations,lcpElement:sample.lcpElement,largestResources:sample.resources.filter(r=>r.bytes>15000).sort((a,b)=>a.start-b.start).slice(0,10).map(r=>({file:r.url.split('/').pop(),start:Math.round(r.start),duration:Math.round(r.duration),bytes:r.bytes}))}));
   if(name==='fixture'){assert.equal(sample.status,200);assert.equal(sample.sections,10);assert(sample.cls<=.1);}
   if(repeat===1)await page.screenshot({path:out+'/layout-'+name+'-mobile.png'});
  }catch(error){report.samples.push({name,repeat,error:error.message});save();if(name==='fixture')throw error;}
  finally{await context.close();}
 }
}
const median=values=>values.slice().sort((a,b)=>a-b)[1];report.summary={};
for(const name of ['fixture','production']){const samples=report.samples.filter(s=>s.name===name&&!s.error&&s.status===200&&s.lcpMs>0);report.summary[name]=samples.length===3?{lcpMs:median(samples.map(s=>s.lcpMs)),cls:median(samples.map(s=>s.cls)),filled:samples.every(s=>s.sections>0),limits:{lcpMs:2800,cls:.1},withinBudget:median(samples.map(s=>s.lcpMs))<=2800&&median(samples.map(s=>s.cls))<=.1}:{complete:false};}
save();console.log('LAYOUT_PERFORMANCE_SUMMARY '+JSON.stringify(report.summary));
if(fixture)assert.equal(report.summary.fixture.withinBudget,true,'Ten filled sections must pass the unchanged 2800ms LCP / 0.1 CLS budget: '+JSON.stringify(report.summary.fixture));
}finally{await browser.close();}})().catch(error=>{console.error(error);save();process.exitCode=1;});
