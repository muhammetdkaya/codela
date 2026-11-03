'use strict';
const assert = require('node:assert/strict');
const http = require('node:http');
const pw = require('playwright');
const {ORIGIN} = require('./browser-guard.cjs');
(async () => {
  const server = http.createServer((req,res) => {
    res.setHeader('Content-Type','text/html');
    res.end('<!doctype html><title>Loopback guard test</title><img src="https://external.example.test/not-sent.png">');
  });
  await new Promise((resolve,reject) => {server.once('error',reject);server.listen(8888,'127.0.0.1',resolve);});
  let browser;
  try {
    browser = await pw[process.env.SF_ENGINE || 'chromium'].launch();
    const context = await browser.newContext();
    const page = await context.newPage();
    const blocked = page.waitForEvent('requestfailed', req => req.url() === 'https://external.example.test/not-sent.png');
    await page.goto(ORIGIN, {waitUntil:'load'});
    assert.equal(await page.title(),'Loopback guard test');
    const request = await blocked;
    assert(request.failure(), 'External browser request must fail');
    console.log('Actual '+(process.env.SF_ENGINE || 'chromium')+' browser permits loopback and blocks external HTTP before WordPress activation.');
  } finally {if(browser) await browser.close(); await new Promise(resolve => server.close(resolve));}
})().catch(error => {console.error(error); process.exitCode=1;});
