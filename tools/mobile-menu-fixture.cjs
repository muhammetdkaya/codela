// Isolated admin-menu fixture: real CSS/mobile controller, no WordPress data or writes.
const fs = require('node:fs');
const path = require('node:path');
function fixture(jqueryPath, baseline = false) {
  const root = path.join(__dirname, '../codela-commerce-toolkit/admin/assets');
  const read = p => fs.readFileSync(path.join(root, p), 'utf8').replace(/^\uFEFF/, '');
  let mobileCss = read('mobile/mobile.css');
  if (baseline) mobileCss = mobileCss.replace('border-radius: 12px !important; gap: 8px;', 'border-radius: 12px; gap: 8px;');
  const svg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/></svg>';
  return `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mobile menu regression fixture</title>
<style>${read('admin.css')}</style><style>${mobileCss}</style><style>${read('admin-dark.css')}</style>
<style>body{margin:0;padding:16px;background:#eef2f7}.codela-wrap{margin:0!important}.test-controls{margin:12px 0}#status{white-space:pre-wrap}#fixture-search{position:fixed;inset:60px 20px;background:white;z-index:99999;padding:24px}#fixture-search[hidden]{display:none}</style>
<script>${fs.readFileSync(jqueryPath, 'utf8')}</script></head><body>
<div class="test-controls"><button id="theme">Toggle dark mode</button></div><div id="status" role="status">Ready</div>
<div class="codela-wrap"><div class="cdl-compact-header"><div class="cdl-compact-header__left"><h1>Brain</h1><button type="button" class="cdl-sidebar-toggle" aria-label="Menü">${svg}</button></div><div class="cdl-compact-header__right"><button id="source-search" class="cdl-iconbtn" data-cdl-search-toggle aria-label="Ara" aria-expanded="false">${svg}</button><a id="source-notification" href="?view=brain" class="cdl-iconbtn cdl-header-notif__btn" aria-label="Bildirimler">${svg}<span class="cdl-iconbtn__badge">99+</span></a></div></div><aside class="cdl-settings-sidebar" data-cdl-menu-section="brain"><nav class="codela-primary-nav"><a href="?view=brain" data-cdl-menu-view="brain" class="codela-primary-nav__link is-active">Brain</a></nav><div class="cdl-settings-sidebar-group"><a class="cdl-settings-sidebar-item" href="?view=settings">Settings</a></div></aside></div>
<div id="fixture-search" hidden><button id="close-search">Close search</button><input aria-label="Search query"></div>
<script>var codelaAdmin={i18n:{menu:'Menü',close:'Kapat'}};${read('mobile/mobile.js')}
jQuery(function($){const page=$('.codela-wrap');let navigations=0;const status=document.getElementById('status');window.codelaNavigateToUrl=function(url,push){if(push)history.pushState({},'',url);status.textContent='Navigation '+(++navigations)+' '+location.search;};window.addEventListener('popstate',()=>{window.CdlMobile.closeSidebarPopup();status.textContent='History '+location.search;});$('#source-search').on('click',()=>{document.getElementById('fixture-search').hidden=false;});$('#close-search').on('click',()=>{document.getElementById('fixture-search').hidden=true;$('.cdl-sidebar-toggle').trigger('focus');});$('#theme').on('click',()=>document.documentElement.classList.toggle('codela-theme-dark'));$(document).trigger('codela:page-init',[page]);});</script></body></html>`;
}
module.exports = fixture;
if (require.main === module) process.stdout.write(fixture(process.argv[2] || require.resolve('jquery/dist/jquery.min.js'), process.argv.includes('--baseline')));
