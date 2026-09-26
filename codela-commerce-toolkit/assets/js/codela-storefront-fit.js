/* Conversion Tools — take the corner style from the theme.
 *
 * The widgets should look like part of the store, so their corners follow the
 * theme's add-to-cart button: square buttons → square pills and panels,
 * rounded → the same radius, pill-shaped → pill badges. Boxed widgets
 * (delivery / trust) cap at 16px so large radii don't turn panels into blobs.
 * If no button is found the look's default radius stays in place. */
(function (document) {
  'use strict';

  function apply() {
    var btn = document.querySelector('.single_add_to_cart_button, form.cart button[type="submit"]');
    if (!btn || !window.getComputedStyle || !document.body) return;

    var raw  = window.getComputedStyle(btn).borderTopLeftRadius || '';
    var h    = btn.getBoundingClientRect().height || 40;
    var r    = parseFloat(raw) || 0;
    var pill = raw.indexOf('%') !== -1 ? r >= 25 : r >= h / 2 - 1;

    var style = document.body.style;
    style.setProperty('--cdl-ct-radius', pill ? '999px' : r + 'px');
    style.setProperty('--cdl-ct-box-radius', (pill ? 16 : Math.min(r, 16)) + 'px');
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', apply);
  else apply();
})(document);
