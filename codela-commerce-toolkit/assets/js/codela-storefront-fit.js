/* Storefront components — take the corner style from the theme.
 *
 * Codela's storefront components should look like part of the store, so their
 * corners follow the theme's primary button on the current page: add to cart
 * on product pages, "Proceed to checkout" in the cart, "Place order" at
 * checkout (classic or block). Square buttons → square components, rounded →
 * the same radius, pill-shaped → pill badges. Boxed components cap at 16px so
 * large radii don't turn panels into blobs. Block cart/checkout render their
 * buttons after load, so the script waits briefly for them. If no button is
 * found the default radius stays in place. */
(function (window, document) {
  'use strict';

  var SELECTORS = [
    '.single_add_to_cart_button',
    'form.cart button[type="submit"]',
    '.wc-proceed-to-checkout .checkout-button',
    '.wc-block-cart__submit-button',
    '#place_order',
    '.wc-block-components-checkout-place-order-button',
    '.woocommerce a.button.alt, .woocommerce button.button.alt'
  ];

  function findButton() {
    for (var i = 0; i < SELECTORS.length; i++) {
      var el = document.querySelector(SELECTORS[i]);
      if (el && el.getBoundingClientRect().height > 0) return el;
    }
    return null;
  }

  function apply(btn) {
    var raw  = window.getComputedStyle(btn).borderTopLeftRadius || '';
    var h    = btn.getBoundingClientRect().height || 40;
    var r    = parseFloat(raw) || 0;
    var pill = raw.indexOf('%') !== -1 ? r >= 25 : r >= h / 2 - 1;
    var style = document.body.style;
    style.setProperty('--cdl-ct-radius', pill ? '999px' : r + 'px');
    style.setProperty('--cdl-ct-box-radius', (pill ? 16 : Math.min(r, 16)) + 'px');
  }

  function start() {
    if (!window.getComputedStyle || !document.body) return;
    var btn = findButton();
    if (btn) { apply(btn); return; }
    if (!window.MutationObserver) return;
    // Block cart/checkout: the button appears once the block has rendered.
    var observer = new MutationObserver(function () {
      var found = findButton();
      if (found) { apply(found); observer.disconnect(); }
    });
    observer.observe(document.body, { childList: true, subtree: true });
    window.setTimeout(function () { observer.disconnect(); }, 8000);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})(window, document);
