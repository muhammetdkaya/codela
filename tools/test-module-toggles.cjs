// Focused state-machine checks; DOM rendering is covered separately by the
// module-toggle-fixture.cjs manual browser fixture.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../codela-commerce-toolkit/admin/assets/admin.js'), 'utf8');
const code = source.slice(source.indexOf('  /* MODULE TOGGLE */'), source.indexOf('  /* INBOX INLINE ACTIONS */'));
const handlers = {}, captures = {}, windowEvents = {}, requests = [], messages = [], signals = [];
const parent = { slug: 'parent', checked: false, disabled: false };
const child = { slug: 'child', checked: false, disabled: false };
const locked = { slug: 'locked', checked: false, disabled: true };
const controls = [parent, child, locked];
controls.forEach(c => { c.attributes = {}; c.getAttribute = name => c.attributes[name] || null; });
const document = { addEventListener: (event, fn) => { captures[event] = fn; } };
const window = { addEventListener: (event, fn) => { windowEvents[event] = fn; }, confirm: () => true, location: { reload() {} } };
class Collection extends Array {
  each(fn) { this.forEach((el, i) => fn.call(el, i, el)); return this; }
  on(event, selector, fn) { handlers[event + ':' + selector] = fn; return this; }
  trigger(event, args) { signals.push({ event, args }); return this; }
  prop(key, value) { if (arguments.length === 1) return this[0]?.[key]; return this.each(function() { this[key] = value; }); }
  data(key) { return key === 'slug' ? this[0]?.slug : this[0]?.[key]; }
  is(selector) { return selector === ':checked' && !!this[0]?.checked; }
  closest(selector) { return this[0]?.link || selector === 'label' ? new Collection({}) : new Collection(); }
  addClass() { return this; } removeClass() { return this; }
  attr() { return this; } removeAttr() { return this; }
  text() { return this; } appendTo() { return this; } remove() { return this; }
}
function $(value) {
  if (typeof value !== 'string') return new Collection(value);
  if (value === '.codela-module-toggle, .cdl-submodule-enable-btn, .js-codela-bulk-modules, .cdl-group-toggle-children') return new Collection(...controls);
  return new Collection();
}
$.ajax = options => {
  const callbacks = {};
  const request = { options, resolve(value) { callbacks.done(value); callbacks.always(); }, reject() { callbacks.fail(); callbacks.always(); } };
  requests.push(request);
  const chain = { done(fn) { callbacks.done = fn; return chain; }, fail(fn) { callbacks.fail = fn; return chain; }, always(fn) { callbacks.always = fn; return chain; } };
  return chain;
};
const context = vm.createContext({ $, document, window, codelaAdmin: { ajaxUrl: 'fixture', nonce: 'valid' }, adminI18n: {}, toast: s => messages.push(s), sync: (slugs, selected = slugs, paused = []) => { controls.forEach(c => { c.checked = selected.includes(c.slug); c.attributes['data-parent-paused'] = paused.includes(c.slug) ? '1' : '0'; }); } });
vm.runInContext(code + '\ncodelaSyncModuleStates = sync;', context);
const change = handlers['change:.codela-module-toggle'];
function click(control) { control.checked = !control.checked; change.call(control); }
function event(target = {}) { return { target, prevented: false, stopped: false, preventDefault() { this.prevented = true; }, stopImmediatePropagation() { this.stopped = true; } }; }
click(parent);
assert.equal(requests.length, 1);
assert.equal(signals.at(-1).event, 'codela:module-saving');
assert.equal(signals.at(-1).args[0], true, 'Preview controls must know when a save starts.');
assert.equal(requests[0].options.data.active, '1');
assert.equal(parent.checked, false, 'Do not show success before the server responds.');
assert(controls.every(c => c.disabled), 'Block overlapping active-list writes.');
click(child);
assert.equal(requests.length, 1, 'A second change while saving must not send another request.');
assert.equal(child.checked, false);
const link = event({ link: true }); captures.click(link);
assert(link.prevented && link.stopped, 'Prevent navigation before lower-level SPA handlers.');
const unload = event(); windowEvents.beforeunload(unload);
assert(unload.prevented, 'Warn before closing/reloading during a write.');
const submit = event(); captures.submit(submit);
assert(submit.prevented, 'Prevent competing form submission.');
requests[0].resolve({ success: true, data: { active_slugs: ['parent'] } });
assert.equal(parent.checked, true);
assert.equal(parent.disabled, false);
assert.equal(locked.disabled, true, 'Never unlock region/development restrictions.');
const idleLink = event({ link: true }); captures.click(idleLink);
assert.equal(idleLink.prevented, false, 'Navigation resumes after saving.');
click(parent);
assert.equal(parent.checked, true, 'Keep the confirmed ON state while disabling.');
requests[1].resolve({ success: false, data: { message: 'Rejected' } });
assert.equal(parent.checked, true, 'Server rejection retains the exact previous state.');
assert.equal(parent.disabled, false);
click(child); requests[2].reject();
assert.equal(child.checked, false, 'Network failure must not appear successful.');
assert.equal(child.disabled, false, 'Network failure must release the control lock.');
assert.equal(signals.at(-1).args[0], false, 'Preview controls must unlock after a failed save.');
click(child); requests[3].resolve({ success: true, data: { active_slugs: ['parent', 'child'] } });
click(parent); requests[4].resolve({ success: true, data: { active_slugs: [], selected_slugs: ['child'], paused_slugs: ['child'] } });
assert.equal(parent.checked, false);
assert.equal(child.checked, true, 'A paused child retains its chosen state.');
assert.equal(child.disabled, true, 'A paused child must remain locked after the request completes.');
click(parent); requests[5].resolve({ success: true, data: { active_slugs: ['parent', 'child'], selected_slugs: ['parent', 'child'], paused_slugs: [] } });
assert.equal(child.checked, true);
assert.equal(child.disabled, false, 'Re-enabling the master must unlock the preserved child choice.');
assert.equal(locked.disabled, true);
console.log('Module toggle state-machine checks passed.');

