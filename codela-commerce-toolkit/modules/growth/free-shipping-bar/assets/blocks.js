/* Free Shipping Bar — block cart and block checkout.
 * Those pages update the cart without reloading, so the bar follows
 * WooCommerce's cart data store (wc/store/cart). The amount mirrors
 * WC_Shipping_Free_Shipping::is_available(): items subtotal (with tax when
 * prices are shown incl. tax) minus discounts unless the method ignores them. */
(function (window, document) {
  'use strict';
  var wp = window.wp;
  if (!wp || !wp.data) return;

  var TRUCK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>';
  var CHECK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s);
    return d.innerHTML;
  }

  function money(minor, t) {
    var unit = typeof t.currency_minor_unit === 'number' ? t.currency_minor_unit : 2;
    var value = (minor / Math.pow(10, unit)).toFixed(unit);
    var parts = value.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, t.currency_thousand_separator || '');
    var num = parts.join(t.currency_decimal_separator || '.');
    return (t.currency_prefix || '') + num + (t.currency_suffix || '');
  }

  function render(host, cfg, cart) {
    var t = cart && cart.totals;
    if (!t || !cart.items || !cart.items.length || cart.needsShipping === false) {
      host.innerHTML = '';
      return;
    }
    var n = function (v) { return parseInt(v || '0', 10) || 0; };
    var amount = n(t.total_items) + (cfg.inclTax ? n(t.total_items_tax) : 0);
    if (!cfg.ignoreDiscounts) {
      amount -= n(t.total_discount) + (cfg.inclTax ? n(t.total_discount_tax) : 0);
    }
    var unit = typeof t.currency_minor_unit === 'number' ? t.currency_minor_unit : 2;
    var threshold = Math.round(cfg.threshold * Math.pow(10, unit));
    var remaining = Math.max(0, threshold - amount);
    var done = remaining <= 0;
    var pct = done ? 100 : Math.max(0, Math.min(100, Math.round(amount / threshold * 1000) / 10));
    var text = done
      ? esc(cfg.done)
      : esc(cfg.progress).replace('{remaining}', '<strong>' + esc(money(remaining, t)) + '</strong>');
    host.innerHTML = '<div class="cdl-fsb cdl-fsb--' + esc(cfg.context) + (done ? ' is-done' : '') + '" role="status" aria-live="polite">'
      + '<div class="cdl-fsb-text"><span class="cdl-fsb-ico">' + (done ? CHECK : TRUCK) + '</span><span>' + text + '</span></div>'
      + '<div class="cdl-fsb-track" aria-hidden="true"><span class="cdl-fsb-fill" style="width:' + pct + '%"></span></div></div>';
  }

  function start() {
    var hosts = Array.prototype.slice.call(document.querySelectorAll('[data-cdl-fsb]'));
    if (!hosts.length) return;
    var last = '';
    function update() {
      var store = wp.data.select('wc/store/cart');
      if (!store || !store.getCartData) return;
      var cart = store.getCartData();
      var key = JSON.stringify([cart && cart.totals, cart && cart.items && cart.items.length, cart && cart.needsShipping]);
      if (key === last) return;
      last = key;
      hosts.forEach(function (host) {
        var cfg;
        try { cfg = JSON.parse(host.getAttribute('data-cdl-fsb')); } catch (e) { return; }
        render(host, cfg, cart);
      });
    }
    wp.data.subscribe(update);
    update();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})(window, document);
