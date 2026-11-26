/* Codela Client Portal: small native interaction adapter, no SPA/auth override. */
(() => {
  'use strict';
  let previousFocus = null;
  let previousOverflow = null;

  const requestForm = () => document.querySelector('[data-cdl-request-form]');
  function openRequest(title, deliveryId) {
    const form = requestForm();
    if (!form) return;
    form.hidden = false;
    const kind = form.querySelector('[data-cdl-request-kind]');
    const delivery = form.querySelector('[data-cdl-request-delivery]');
    const titleInput = form.querySelector('[data-cdl-request-title]');
    if (kind) kind.value = deliveryId ? 'revision' : 'request';
    if (delivery) delivery.value = deliveryId || '0';
    if (titleInput) {
      titleInput.value = title ? 'Revizyon: ' + title : '';
      // Do not summon the mobile keyboard before explicit input.
    }
    form.scrollIntoView({block:'nearest',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
  }
  function closeRequest() {
    const form = requestForm();
    if (!form) return;
    form.hidden = true;
    form.reset();
  }

  function closeDrawer() {
    const drawer = document.querySelector('[data-cdl-drawer="brief"]');
    if (!drawer || drawer.hidden) return;
    drawer.hidden = true;
    if (previousOverflow !== null) document.body.style.overflow = previousOverflow;
    previousOverflow = null;
    if (previousFocus && document.contains(previousFocus)) previousFocus.focus({preventScroll:true});
    previousFocus = null;
  }
  function openDrawer() {
    const drawer = document.querySelector('[data-cdl-drawer="brief"]');
    if (!drawer) return;
    closeRequest();
    previousFocus = document.activeElement;
    previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    drawer.hidden = false;
    const close = drawer.querySelector('[data-cdl-drawer-close]');
    if (close) close.focus({preventScroll:true});
  }

  document.addEventListener('click', event => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) return;
    const trigger = target.closest('[data-cdl-drawer-open],[data-cdl-drawer-close],[data-cdl-request-open],[data-cdl-request-close],[data-cdl-revision]');
    if (trigger && !trigger.closest('[data-cdl-client-portal]')) return;
    if (trigger && trigger.hasAttribute('data-cdl-drawer-open')) { openDrawer(); return; }
    if (trigger && trigger.hasAttribute('data-cdl-drawer-close')) { closeDrawer(); return; }
    if (trigger && trigger.hasAttribute('data-cdl-request-open')) { openRequest('',0); return; }
    if (trigger && trigger.hasAttribute('data-cdl-request-close')) { closeRequest(); return; }
    if (trigger && trigger.hasAttribute('data-cdl-revision')) {
      openRequest(trigger.getAttribute('data-cdl-title') || '', trigger.getAttribute('data-cdl-revision') || '0');
      return;
    }
    const backdrop = target.closest('[data-cdl-drawer="brief"]');
    if (backdrop && target === backdrop) closeDrawer();
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const open = document.querySelector('[data-cdl-drawer="brief"]:not([hidden])');
    if (open) { event.preventDefault(); closeDrawer(); }
    else if (requestForm() && !requestForm().hidden) { event.preventDefault(); closeRequest(); }
  });
  document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.closest('[data-cdl-client-portal]')) return;
    const button = form.querySelector('[data-cdl-confirm]');
    if (button && !window.confirm(button.getAttribute('data-cdl-confirm') || 'Onaylıyor musun?')) {
      event.preventDefault();
      return;
    }
    const submit = form.querySelector('button[type=submit]');
    if (submit) { submit.disabled = true; submit.setAttribute('aria-busy','true'); }
  });
})();
