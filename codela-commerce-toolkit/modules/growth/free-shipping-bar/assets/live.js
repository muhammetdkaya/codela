/* Free Shipping Bar — keeps the bar current where the page itself does not:
 *  - block cart / block checkout: WooCommerce's cart data store (wc/store/cart);
 *  - product pages (often cached): the visitor's own cart from the Store API,
 *    refreshed after add-to-cart.
 * The amount mirrors WC_Shipping_Free_Shipping::is_available(): items
 * subtotal (with tax when prices are shown incl. tax) minus discounts unless
 * the method ignores them. Display only; nothing is written. */
(function (window, document) {
  'use strict';

  var TRUCK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>';
  var CHECK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s);
    return d.innerHTML;
  }

  function money(minor, t) {
    var unit = typeof t.currency_minor_unit === 'number' ? t.currency_minor_unit : 2;
    var parts = (minor / Math.pow(10, unit)).toFixed(unit).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, t.currency_thousand_separator || '');
    return (t.currency_prefix || '') + parts.join(t.currency_decimal_separator || '.') + (t.currency_suffix || '');
  }

  function row(cfg, cls, icon, text, pct) {
    return '<div class="cdl-fsb cdl-fsb--' + esc(cfg.context) + cls + '" role="status" aria-live="polite">'
      + '<div class="cdl-fsb-text"><span class="cdl-fsb-ico">' + icon + '</span><span>' + text + '</span></div>'
      + (pct === null ? '' : '<div class="cdl-fsb-track" aria-hidden="true"><span class="cdl-fsb-fill" style="width:' + pct + '%"></span></div>')
      + '</div>';
  }

  // Bar markup for a cart (Store API or data store shape); '' when nothing to show.
  function html(cfg, cart) {
    var t = cart && cart.totals;
    var items = cart && cart.items ? cart.items.length : 0;
    var needsShipping = cart ? (cart.needsShipping !== undefined ? cart.needsShipping : cart.needs_shipping) : true;
    if (!t || !items || needsShipping === false) {
      return cfg.empty
        ? row(cfg, ' is-empty', TRUCK, esc(cfg.empty).replace('{threshold}', '<strong>' + esc(cfg.emptyThreshold) + '</strong>'), null)
        : '';
    }
    var n = function (v) { return parseInt(v || '0', 10) || 0; };
    var amount = n(t.total_items) + (cfg.inclTax ? n(t.total_items_tax) : 0);
    if (!cfg.ignoreDiscounts) {
      amount -= n(t.total_discount) + (cfg.inclTax ? n(t.total_discount_tax) : 0);
    }
    var unit = typeof t.currency_minor_unit === 'number' ? t.currency_minor_unit : 2;
    var threshold = Math.round(cfg.threshold * Math.pow(10, unit));
    var remaining = Math.max(0, threshold - amount);
    if (remaining <= 0) {
      return row(cfg, ' is-done', CHECK, esc(cfg.done), 100);
    }
    var pct = Math.max(0, Math.min(100, Math.round(amount / threshold * 1000) / 10));
    return row(cfg, '', TRUCK, esc(cfg.progress).replace('{remaining}', '<strong>' + esc(money(remaining, t)) + '</strong>'), pct);
  }
  // Shared with the block cart/checkout slot (blocks-slot.js).
  window.CodelaFsbHtml = html;

  function render(host, cfg, cart) {
    host.innerHTML = html(cfg, cart);
  }

  function each(hosts, cart) {
    hosts.forEach(function (host) {
      var cfg;
      try { cfg = JSON.parse(host.getAttribute('data-cdl-fsb')); } catch (e) { return; }
      render(host, cfg, cart);
    });
  }

  function start() {
    var hosts = Array.prototype.slice.call(document.querySelectorAll('[data-cdl-fsb]'));
    if (!hosts.length) return;

    // Block cart / checkout: follow the data store.
    var wp = window.wp;
    var storeHosts = hosts.filter(function (h) { return !/"storeApi":"http/.test(h.getAttribute('data-cdl-fsb') || ''); });
    if (storeHosts.length && wp && wp.data && wp.data.select) {
      var last = '';
      var update = function () {
        var store = wp.data.select('wc/store/cart');
        if (!store || !store.getCartData) return;
        var cart = store.getCartData();
        var key = JSON.stringify([cart && cart.totals, cart && cart.items && cart.items.length, cart && cart.needsShipping]);
        if (key === last) return;
        last = key;
        each(storeHosts, cart);
      };
      wp.data.subscribe(update);
      update();
    }

    // Product pages: the visitor's own cart from the Store API.
    var apiHosts = hosts.filter(function (h) { return storeHosts.indexOf(h) === -1; });
    if (apiHosts.length && window.fetch) {
      var url = JSON.parse(apiHosts[0].getAttribute('data-cdl-fsb')).storeApi;
      var refresh = function () {
        window.fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (cart) { if (cart) each(apiHosts, cart); })
          .catch(function () {});
      };
      refresh();
      if (window.jQuery) window.jQuery(document.body).on('added_to_cart removed_from_cart wc_fragments_refreshed', refresh);
      document.body.addEventListener('wc-blocks_added_to_cart', refresh);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})(window, document);
