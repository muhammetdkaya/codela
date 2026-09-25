// Print an isolated browser fixture as HTML. AJAX is held until a test button
// resolves it; no WordPress installation, credentials or network writes occur.
// Usage: node tools/module-toggle-fixture.cjs
const fs = require('node:fs');
const path = require('node:path');
const base = path.join(__dirname, '../codela-commerce-toolkit/admin/assets');
const source = fs.readFileSync(path.join(base, 'admin.js'), 'utf8');
function section(start, end) {
  const a = source.indexOf(start), b = source.indexOf(end, a);
  if (a < 0 || b < 0) throw new Error('Test section missing: ' + start);
  return source.slice(a, b);
}
const helpers = section('  function codelaGetModuleInfo', '  function codelaCleanupSavedToasts');
const toggles = section('  /* MODULE TOGGLE */', '  /* INBOX INLINE ACTIONS */');
const navigation = section("    $page.on('click', 'a[href]'", "    window.addEventListener('popstate'");
const mobile = fs.readFileSync(path.join(base, 'mobile/mobile.js'), 'utf8');
const css = fs.readFileSync(path.join(base, 'admin.css'), 'utf8').split(':root {')[0];
const html = `<!doctype html><html><head><meta charset="utf-8"><title>Codela module regression fixture</title>
<style>${css}</style><style>body{padding:30px;background:#eef2f7}.test-controls{margin:20px 0}label{display:inline-block;margin:10px}.codela-module-toggle{position:static!important;opacity:1!important;width:18px!important;height:18px!important}.cdl-sidebar-child{width:250px}.codela-module-card{padding:15px}#log{white-space:pre-wrap}.cdl-sidebar-popup-overlay{display:none}.cdl-sidebar-popup-overlay.is-open{display:block}</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script></head><body>
<h1>Codela module regression fixture</h1>
<div class="test-controls"><button id="success">Confirm save</button><button id="reject">Reject save</button><button id="network">Network failure</button><button id="mobile">Open mobile menu</button></div>
<div id="log" role="log"></div><div class="codela-wrap">
<a href="?page=codela-commerce-toolkit&view=settings" id="navigate">Settings navigation</a>
<div class="codela-module-card" data-slug="parent" data-module-info='{"active":false,"is_group":true,"children":[{"slug":"child","active":false,"page":true}]}'>
<div class="wmc-badges"><span class="codela-badge-passive">Inactive</span></div><label>Parent<input type="checkbox" class="codela-module-toggle" data-slug="parent" aria-label="Parent"></label></div>
<div class="cdl-settings-sidebar"><div class="cdl-settings-sidebar-group"><div class="cdl-settings-sidebar-item cdl-sidebar-child">
<a class="cdl-sidebar-child-link" href="?page=codela-commerce-toolkit&view=settings&tab=child"><span class="cdl-settings-sidebar-text">Child settings</span></a>
<label class="cdl-submodule-toggle"><input type="checkbox" class="codela-module-toggle" data-slug="child" aria-label="Sidebar child"><span class="cdl-submodule-track"></span><span class="cdl-submodule-thumb"></span></label></div></div></div>
<div class="cdl-mdp-child-row"><a class="cdl-mdp-child-config" href="?page=codela-commerce-toolkit&tab=child" style="display:none">Configure child</a><label>Popup child<input class="codela-module-toggle" data-slug="child" type="checkbox" aria-label="Popup child"></label></div>
<label class="is-disabled">Region locked<input class="codela-module-toggle" data-slug="region" type="checkbox" disabled aria-label="Region locked"></label>
<div id="cdl-submodule-settings-wrap" data-slug="child" class="cdl-submodule-is-off"><div class="cdl-submodule-inactive-banner"><button type="button" class="cdl-submodule-enable-btn" data-slug="child">Enable child</button></div></div>
<button class="js-codela-bulk-modules" data-bulk-mode="disable_all">Disable all</button></div>
<script>var codelaAdmin={ajaxUrl:'/fixture-only',nonce:'fixture',i18n:{saving:'Kaydediliyor…',savedDone:'Kaydedildi'}};${mobile}
jQuery(function($){
var adminI18n=codelaAdmin.i18n,$page=$('.codela-wrap'),pending=null,active=[];
function log(s){$('#log').append(document.createTextNode(s+'\\n'));}
window.toast=function(s){log(s);};
$.ajax=function(options){if(pending)throw Error('Overlapping request');log('REQUEST '+options.data.slug+' '+options.data.active);pending={deferred:$.Deferred(),data:options.data};return pending.deferred.promise();};
$('#success').on('click',function(){if(!pending)return;var p=pending;pending=null;var slug=p.data.scope==='children'?'child':p.data.slug;if(p.data.active==='1'){if(active.indexOf(slug)<0)active.push(slug);}else{active=active.filter(s=>s!==slug);}var parentOn=active.indexOf('parent')!==-1;p.deferred.resolve({success:true,data:{selected_slugs:active.slice(),paused_slugs:parentOn?[]:['child'],active_slugs:active.filter(s=>s!=='child'||parentOn)}});});
$('#reject').on('click',function(){if(!pending)return;var p=pending;pending=null;p.deferred.resolve({success:false,data:{message:'Rejected'}});});
$('#network').on('click',function(){if(!pending)return;var p=pending;pending=null;p.deferred.reject();});
$('#mobile').on('click',function(){window.CdlMobile.openSidebarPopup($('.cdl-settings-sidebar'),$page);});
function isCodelaLink(href){return href.indexOf('codela-commerce-toolkit')!==-1;}
function isCanvasHeavyLink(){return false;}
function navigateToUrl(){log('NAVIGATE');}
${helpers}${toggles}${navigation}
codelaSyncModuleStates([],[],['child']);
$(document).trigger('codela:page-init',[$page]);log('READY');
});</script></body></html>`;
process.stdout.write(html);
