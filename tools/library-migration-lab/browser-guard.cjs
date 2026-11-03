'use strict';
const ORIGIN = 'http://127.0.0.1:8888';
function allowed(url) {
  if (typeof url !== 'string' || !/^http:\/\/127\.0\.0\.1:8888(?:\/|$)/.test(url)) return false;
  try { const p = new URL(url); return p.origin === ORIGIN && !p.username && !p.password; }
  catch { return false; }
}
async function protect(context) {
  await context.route('**/*', route => allowed(route.request().url()) ? route.continue() : route.abort('blockedbyclient'));
  await context.routeWebSocket('**/*', socket => socket.close());
  return context;
}
function install(playwright) {
  for (const engine of ['chromium', 'webkit']) {
    const launch = playwright[engine].launch.bind(playwright[engine]);
    playwright[engine].launch = async (...args) => {
      const browser = await launch(...args);
      const original = browser.newContext.bind(browser);
      browser.newContext = async options => protect(await original({...options, serviceWorkers: 'block'}));
      // Current acceptance files use newContext. Refuse an unguarded convenience path.
      browser.newPage = async () => { throw new Error('Use a guarded browser.newContext().newPage().'); };
      return browser;
    };
  }
}
module.exports = {allowed, install, protect, ORIGIN};
if (process.env.CODELA_LAB_RUNTIME === '1') install(require('playwright'));
