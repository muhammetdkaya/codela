'use strict';
const assert = require('node:assert/strict');
const {allowed, install} = require('./browser-guard.cjs');
for (const url of ['http://127.0.0.1:8888','http://127.0.0.1:8888/','http://127.0.0.1:8888/wp-json/?x=1']) assert(allowed(url));
for (const url of ['https://127.0.0.1:8888/','http://127.0.0.1:88880/','http://127.0.0.1:8888.evil.test/','http://localhost:8888/','http://127.0.0.1:8888@evil.test/','http://user@127.0.0.1:8888/','http://2130706433:8888/','http://127.0.0.1:80/','//127.0.0.1:8888/','file:///tmp/a','https://example.test/','http://[::1]:8888/','http://127.0.0.1:8888\n.evil.test/']) assert(!allowed(url),url);
(async () => {
  let options, http, ws;
  const context = {route: async (_, cb) => {http = cb;}, routeWebSocket: async (_, cb) => {ws = cb;}};
  const factory = () => ({launch: async () => ({newContext: async o => {options = o; return context;}, newPage: async () => null})});
  const pw = {chromium: factory(), webkit: factory()}; install(pw);
  for (const name of ['chromium','webkit']) {
    const b = await pw[name].launch(); assert.equal(await b.newContext({serviceWorkers: 'allow'}),context);
    assert.equal(options.serviceWorkers,'block');
    let result; const route = url => ({request: () => ({url: () => url}), continue: () => {result='continue';}, abort: () => {result='abort';}});
    http(route('http://127.0.0.1:8888/x')); assert.equal(result,'continue');
    http(route('https://example.test/')); assert.equal(result,'abort');
    ws({close: () => {result='closed';}}); assert.equal(result,'closed');
    await assert.rejects(b.newPage());
  }
  console.log('Browser guards passed: strict origins, HTTP routes, blocked service workers/WebSockets and no unguarded newPage.');
})().catch(e => {console.error(e); process.exitCode=1;});
