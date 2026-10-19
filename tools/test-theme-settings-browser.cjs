const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const path=require('node:path').join(require('node:os').tmpdir(),'codela-theme-settings-browser.html');
execFileSync(process.env.PHP_BIN||'php',['tools/test-theme-support.php'],{env:{...process.env,RENDER_THEME_SETTINGS:path}});
(async()=>{const browser=await chromium.launch(process.env.CHROMIUM_BIN?{executablePath:process.env.CHROMIUM_BIN,args:['--no-sandbox']}:{});try{
 const page=await browser.newPage({viewport:{width:390,height:844}});await page.setContent(fs.readFileSync(path,'utf8'));
 for(const file of ['admin.css','mobile/mobile.css','css/theme-settings.css'])await page.addStyleTag({content:fs.readFileSync('codela-commerce-toolkit/admin/assets/'+file,'utf8')});
 await page.locator('a[href*="nav-menus.php"]').click({trial:true});
 assert.equal(await page.locator('form').count(),1);assert.equal(await page.locator('a[href*="nav-menus.php"]').count(),1);
 await page.locator('input[type=color]').fill('#123456');await page.locator('input[type=checkbox]').check();await page.locator('input[name="theme_values[footer_text]"]').fill('Özel not');
 const data=await page.locator('form').evaluate(form=>Object.fromEntries(new FormData(form)));assert.equal(data['theme_values[accent_color]'],'#123456');assert.equal(data['theme_values[mobile_dock_enabled]'],'1');assert.equal(data['theme_values[footer_text]'],'Özel not');
 const ids=await page.locator('[id]').evaluateAll(nodes=>nodes.map(n=>n.id));assert.equal(new Set(ids).size,ids.length);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Mobile hub does not overflow');
 console.log('Single theme appearance form, native links, field submission and mobile layout passed.');
}finally{await browser.close();fs.unlinkSync(path);}})().catch(e=>{console.error(e);process.exitCode=1;});
