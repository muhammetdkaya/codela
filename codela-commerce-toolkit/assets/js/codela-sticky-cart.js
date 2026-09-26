/**
 * Mobile sticky cart bar (Store Appearance).
 *
 * Own markup, added only on phones once the shopper scrolls past the real
 * add-to-cart button. It mirrors that button — including its colours, corners
 * and type, read at runtime — and proxies clicks to it, so WooCommerce keeps
 * full ownership of validation and submission. The theme's product page is
 * never restyled.
 */
/**
 * Section 2 — mobile sticky purchase bar.
 *
 * Watches the real add-to-cart button with an IntersectionObserver; once the
 * user scrolls past it the bar slides in from the bottom (<782px only, CSS
 * gated). The bar's button proxies a click to the real button, so WooCommerce
 * keeps full ownership of validation and submission.
 */
(function () {
    'use strict';

    var config = window.codelaStickyCart || {};
    var i18n = config.i18n || {};
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function emptyVariationSelects(form) {
        var selects = form.querySelectorAll('table.variations select');

        return Array.prototype.filter.call(selects, function (select) {
            return !String(select.value || '');
        });
    }

    function focusSelectOrPills(select) {
        var group = select.nextElementSibling;
        var target = select;

        if (group && group.classList && group.classList.contains('codela-variation-group')) {
            target = group.querySelector('.codela-variation-option[tabindex="0"]') || group;
        }

        if (target && typeof target.focus === 'function') {
            try {
                target.focus({ preventScroll: true });
            } catch (error) {
                target.focus();
            }
        }
    }

    function start() {
        var body = document.body;
        var productRoot;
        var summary;
        var form;
        var realButton;
        var stockNotice;
        var watchTarget;
        var isVariationsForm;
        var outOfStock;
        var bar;
        var info;
        var title;
        var price;
        var barButton;
        var priceSource;
        var originalPriceHtml;
        var titleSource;
        var unavailable;
        var observer;
        var stateObserver;
        var frame = 0;

        if (!body || !body.classList.contains('codela-product-layout--classic')) {
            return;
        }

        if (!body.classList.contains('codela-product-gallery--swipe')) {
            return;
        }

        if (!('IntersectionObserver' in window)) {
            return;
        }

        if (document.querySelector('.codela-sticky-cart')) {
            return;
        }

        productRoot = document.querySelector('div.product.codela-product-layout-ready');
        summary = productRoot ? productRoot.querySelector('.summary') : null;
        if (summary && summary.parentElement !== productRoot) {
            summary = null;
        }
        if (!summary) {
            return;
        }

        form = summary.querySelector('form.cart');
        realButton = form ? form.querySelector('.single_add_to_cart_button') : null;
        stockNotice = summary.querySelector('.stock.out-of-stock');
        watchTarget = realButton || stockNotice;
        if (!watchTarget) {
            return;
        }

        isVariationsForm = !!(form && form.classList.contains('variations_form'));
        outOfStock = !realButton;
        unavailable = outOfStock;

        titleSource = productRoot.querySelector('.product_title');
        priceSource = summary.querySelector('.price');
        originalPriceHtml = priceSource ? priceSource.innerHTML : '';

        bar = document.createElement('div');
        bar.className = 'codela-sticky-cart';

        info = document.createElement('div');
        info.className = 'codela-sticky-cart__info';

        title = document.createElement('span');
        title.className = 'codela-sticky-cart__title';
        title.textContent = titleSource ? String(titleSource.textContent || '').trim() : '';

        price = document.createElement('span');
        price.className = 'codela-sticky-cart__price';
        price.innerHTML = originalPriceHtml;

        barButton = document.createElement('button');
        barButton.type = 'button';
        barButton.className = 'codela-sticky-cart__button';

        // Wear the theme's own add-to-cart button: colours, corners, type.
        if (realButton && window.getComputedStyle) {
            (function () {
                var cs = window.getComputedStyle(realButton);
                var props = {
                    '--cdl-sticky-bg': cs.backgroundColor,
                    '--cdl-sticky-ink': cs.color,
                    '--cdl-sticky-radius': cs.borderTopLeftRadius,
                    '--cdl-sticky-font': cs.fontFamily,
                    '--cdl-sticky-weight': cs.fontWeight,
                    '--cdl-sticky-transform': cs.textTransform,
                    '--cdl-sticky-tracking': cs.letterSpacing
                };
                Object.keys(props).forEach(function (key) {
                    var value = props[key];
                    // A transparent theme button would vanish on the bar; keep the fallback then.
                    if (key === '--cdl-sticky-bg' && /rgba\(.*,\s*0\)|transparent/.test(value)) return;
                    if (value) bar.style.setProperty(key, value);
                });
            }());
        }

        function setUnavailable(state) {
            unavailable = state;
            barButton.disabled = state;
            barButton.classList.toggle('is-passive', state);
            barButton.textContent = state
                ? String(
                    (stockNotice && String(stockNotice.textContent || '').trim()) ||
                    i18n.outOfStock ||
                    'Out of stock'
                )
                : String(
                    (realButton && String(realButton.textContent || '').trim()) ||
                    i18n.addToCart ||
                    'Add to cart'
                );
        }

        setUnavailable(outOfStock);

        info.appendChild(title);
        info.appendChild(price);
        bar.appendChild(info);
        bar.appendChild(barButton);
        document.body.appendChild(bar);

        barButton.addEventListener('click', function () {
            var missing;

            if (unavailable || !realButton) {
                return;
            }

            if (isVariationsForm) {
                missing = emptyVariationSelects(form);
                if (missing.length) {
                    form.scrollIntoView({
                        behavior: reducedMotion ? 'auto' : 'smooth',
                        block: 'center'
                    });
                    window.setTimeout(function () {
                        focusSelectOrPills(missing[0]);
                    }, reducedMotion ? 0 : 250);
                    return;
                }
            }

            realButton.click();
        });

        // Many themes pin their own bar to the bottom of phone screens (account,
        // search, cart shortcuts). Measure whatever fixed element occupies the
        // bottom edge and sit directly above it instead of hiding under it.
        function bottomObstruction() {
            var vh = window.innerHeight || document.documentElement.clientHeight;
            var vw = window.innerWidth || document.documentElement.clientWidth;
            var cover = 0;
            [0.15, 0.5, 0.85].forEach(function (fx) {
                var stack = document.elementsFromPoint ? document.elementsFromPoint(vw * fx, vh - 2) : [];
                stack.forEach(function (el) {
                    var node = el;
                    while (node && node !== document.body && node !== document.documentElement) {
                        if (node === bar || bar.contains(node)) return;
                        var pos = window.getComputedStyle(node).position;
                        if (pos === 'fixed' || pos === 'sticky') {
                            var rect = node.getBoundingClientRect();
                            if (rect.bottom >= vh - 1 && rect.height < vh * 0.4) {
                                cover = Math.max(cover, Math.ceil(vh - rect.top));
                            }
                            return;
                        }
                        node = node.parentElement;
                    }
                });
            });
            return cover;
        }

        function placeAboveThemeBars() {
            var offset = bottomObstruction();
            bar.style.bottom = offset ? offset + 'px' : '';
            bar.classList.toggle('is-stacked', !!offset);
        }

        function update() {
            var scrolledPast = watchTarget.getBoundingClientRect().bottom <= 0;
            if (scrolledPast && !bar.classList.contains('is-visible')) {
                placeAboveThemeBars();
            }

            bar.classList.toggle('is-visible', scrolledPast);
            body.classList.toggle('codela-sticky-cart-visible', scrolledPast);
        }

        function scheduleUpdate() {
            if (frame) {
                return;
            }
            frame = window.requestAnimationFrame(function () {
                frame = 0;
                update();
            });
        }

        // IntersectionObserver is the primary signal; the passive scroll
        // listener guarantees delivery where observer notifications throttle.
        observer = new window.IntersectionObserver(update);
        observer.observe(watchTarget);
        window.addEventListener('scroll', scheduleUpdate, { passive: true });
        window.addEventListener('resize', scheduleUpdate, { passive: true });
        window.addEventListener('resize', function () {
            if (bar.classList.contains('is-visible')) {
                placeAboveThemeBars();
            }
        }, { passive: true });

        // Mirror Woo's add-to-cart button lifecycle classes (loading, added).
        if (realButton && window.MutationObserver) {
            stateObserver = new window.MutationObserver(function () {
                barButton.classList.toggle('loading', realButton.classList.contains('loading'));
                barButton.classList.toggle('added', realButton.classList.contains('added'));
            });
            stateObserver.observe(realButton, { attributes: true, attributeFilter: ['class'] });
        }

        if (isVariationsForm && window.jQuery) {
            window.jQuery(form)
                .on('found_variation.codelaStickyCart', function (event, variation) {
                    if (variation && typeof variation.price_html === 'string' && variation.price_html) {
                        price.innerHTML = variation.price_html;
                    }
                    if (variation) {
                        setUnavailable(!variation.is_in_stock || variation.is_purchasable === false);
                    }
                })
                .on('reset_data.codelaStickyCart hide_variation.codelaStickyCart', function () {
                    price.innerHTML = originalPriceHtml;
                    setUnavailable(false);
                });
        }
    }

    document.addEventListener('codela:product-layout-ready', start);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}());
