/* Free Shipping Bar — block cart and block checkout.
 * Rendered in WooCommerce's order summary sidebar (the ExperimentalOrderMeta
 * slot), i.e. the right column, and kept current from the cart data store.
 * Markup comes from the same function as every other placement (live.js). */
(function (window, document) {
  'use strict';
  var wp = window.wp, wc = window.wc;
  if (!wp || !wp.plugins || !wp.element || !wp.data || !wc || !wc.blocksCheckout || !wc.blocksCheckout.ExperimentalOrderMeta) return;
  var el = wp.element.createElement;
  var Fill = wc.blocksCheckout.ExperimentalOrderMeta;

  function Bar() {
    var cart = wp.data.useSelect(function (select) {
      var store = select('wc/store/cart');
      return store && store.getCartData ? store.getCartData() : null;
    }, []);
    var all = window.CodelaFreeShippingBarBlocks || {};
    var cfg = document.querySelector('.wp-block-woocommerce-checkout') ? all.checkout : all.cart;
    if (!cfg || !window.CodelaFsbHtml) return null;
    var markup = window.CodelaFsbHtml(cfg, cart);
    return markup ? el('div', { className: 'cdl-fsb-live cdl-fsb-live--' + cfg.context + ' cdl-fsb-live--slot', dangerouslySetInnerHTML: { __html: markup } }) : null;
  }

  wp.plugins.registerPlugin('codela-free-shipping-bar', {
    scope: 'woocommerce-checkout',
    render: function () { return el(Fill, null, el(Bar)); }
  });
})(window, document);
