const { chromium } = require('/tmp/codela-preview-browser/node_modules/playwright');
const fs = require('node:fs');
(async () => {
  const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', headless: true, args: ['--no-sandbox'] });
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  for (const width of [560, 320]) {
    await page.setViewportSize({ width, height: 900 });
    for (const file of fs.readdirSync('/tmp/codela-preview-output').filter(name => name.endsWith('.html'))) {
      await page.goto('file:///tmp/codela-preview-output/' + file);
      if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(file + ' overflows at ' + width);
      if (file === 'checkout.html') {
        await page.locator('#codela_gift_wrap').uncheck();
        if (await page.locator('#codela_gift_note_field').isVisible()) throw Error('Gift note stays visible');
        await page.locator('#codela_gift_wrap').check();
        if (!await page.locator('#codela_gift_note_field').isVisible()) throw Error('Gift note stays hidden');
      }
      if (file === 'helpdesk.html') {
        const type = page.locator('#codela_ticket_type');
        await type.selectOption(await type.locator('option').last().getAttribute('value'));
        if (!await page.locator('#codela_ticket_subject option').count()) throw Error('Support subjects missing');
      }
      if (await page.locator('button[type=submit]:enabled,input[type=file]:enabled,input[name=codela_fraud_status]:enabled').count()) throw Error(file + ' permits a write action');
      await page.screenshot({ path: '/tmp/codela-preview-output/' + file + '-' + width + '.png', fullPage: true });
      console.log('PASS UI ' + file + ' width=' + width);
    }
  }
  await browser.close();
  if (errors.length) throw Error(errors.join('\n'));
})().catch(error => { console.error(error); process.exit(1); });
