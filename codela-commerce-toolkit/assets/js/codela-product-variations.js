/**
 * Purchase enhancements for the classic single-product surface.
 *
 * Section 1 — variation pills/swatches: WooCommerce's real <select> elements
 * stay in the form and keep full ownership of the variation lifecycle. Pills
 * only mirror the selects and drive them through regular change events, so
 * every Woo event, extension hook and no-JS fallback keeps working.
 *
 * Section 2 — mobile sticky purchase bar: mirrors the real add-to-cart button
 * and submits through it; it never clones or replaces the form.
 */
(function () {
    'use strict';

    var config = window.codelaProductVariations || {};
    var i18n = config.i18n || {};
    var controllers = new WeakMap();
    var labelSequence = 0;

    function normalizeColorKey(value) {
        var text = String(value == null ? '' : value);

        try {
            text = text.toLocaleLowerCase('tr');
        } catch (error) {
            text = text.toLowerCase();
        }

        text = text.replace(/ı/g, 'i');
        if (typeof text.normalize === 'function') {
            text = text.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }

        return text.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    }

    var colorMap = (function () {
        var source = config.colorMap && typeof config.colorMap === 'object' ? config.colorMap : {};
        var map = {};

        Object.keys(source).forEach(function (key) {
            var normalized = normalizeColorKey(key);

            if (normalized) {
                map[normalized] = String(source[key] == null ? '' : source[key]).trim();
            }
        });

        return map;
    }());

    var colorAttributes = (function () {
        var source = Object.prototype.toString.call(config.colorAttributes) === '[object Array]'
            ? config.colorAttributes
            : [];
        var lookup = {};

        source.forEach(function (entry) {
            var normalized = normalizeColorKey(entry).replace(/^attribute-/, '');

            if (normalized) {
                lookup[normalized] = true;
                lookup[normalized.replace(/^pa-/, '')] = true;
            }
        });

        return lookup;
    }());

    function isSafeCssColor(value) {
        return /^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(value) || /^[a-z]+$/i.test(value);
    }

    function attributeSlug(select) {
        var name = select.getAttribute('data-attribute_name') || select.name || '';

        return normalizeColorKey(name).replace(/^attribute-/, '');
    }

    function isColorAttribute(select) {
        var slug = attributeSlug(select);
        var bare = slug.replace(/^pa-/, '');

        if (colorAttributes[slug] || colorAttributes[bare]) {
            return true;
        }

        return /(^|-)(renk|color|colour)(-|$)/.test(bare);
    }

    function colorForOption(optionData) {
        var keys = [normalizeColorKey(optionData.value), normalizeColorKey(optionData.label)];
        var index;
        var color;

        for (index = 0; index < keys.length; index += 1) {
            if (keys[index] && Object.prototype.hasOwnProperty.call(colorMap, keys[index])) {
                color = colorMap[keys[index]];
                if (color && isSafeCssColor(color)) {
                    return color;
                }
            }
        }

        return '';
    }

    /**
     * Read the complete option list. Woo prunes incompatible options from the
     * live DOM, so prefer the pristine markup it cached at init time.
     */
    function readFullOptions(select) {
        var cachedHtml = window.jQuery ? window.jQuery(select).data('attribute_html') : null;
        var source = select;
        var parsed;
        var options = [];

        if (typeof cachedHtml === 'string' && cachedHtml) {
            parsed = document.createElement('select');
            parsed.innerHTML = cachedHtml;
            source = parsed;
        }

        Array.prototype.forEach.call(source.options, function (option) {
            var value = String(option.value || '');

            if (!value) {
                return;
            }

            options.push({
                value: value,
                label: String(option.textContent || value).trim() || value
            });
        });

        return options;
    }

    function currentOptionState(select, value) {
        var index;

        for (index = 0; index < select.options.length; index += 1) {
            if (String(select.options[index].value) === value) {
                return { present: true, disabled: !!select.options[index].disabled };
            }
        }

        return { present: false, disabled: true };
    }

    function groupLabelId(select) {
        var row = select.closest ? select.closest('tr') : null;
        var label = row ? row.querySelector('th label') || row.querySelector('th') : null;

        if (!label) {
            return '';
        }

        if (!label.id) {
            labelSequence += 1;
            label.id = 'codela-variation-label-' + String(labelSequence);
        }

        return label.id;
    }

    function setSelectValue(select, value) {
        if (select.value === value) {
            return;
        }

        select.value = value;
        if (select.value !== value) {
            return;
        }

        if (window.jQuery) {
            window.jQuery(select).trigger('change');
        } else if (typeof window.Event === 'function') {
            select.dispatchEvent(new window.Event('change', { bubbles: true }));
        }
    }

    function createOptionButton(optionData, swatchColor) {
        var button = document.createElement('button');
        var swatch;
        var text;

        button.type = 'button';
        button.className = 'codela-variation-option';
        button.setAttribute('role', 'radio');
        button.setAttribute('aria-checked', 'false');
        button.setAttribute('tabindex', '-1');
        button.setAttribute('data-codela-value', optionData.value);

        if (swatchColor) {
            button.classList.add('codela-variation-option--swatch');
            button.setAttribute('aria-label', optionData.label);
            button.title = optionData.label;

            swatch = document.createElement('span');
            swatch.className = 'codela-variation-option__swatch';
            swatch.setAttribute('aria-hidden', 'true');
            swatch.style.backgroundColor = swatchColor;
            button.appendChild(swatch);
        } else {
            text = document.createElement('span');
            text.className = 'codela-variation-option__text';
            text.textContent = optionData.label;
            button.appendChild(text);
        }

        return button;
    }

    function createController(select) {
        var optionsData = readFullOptions(select);
        var isColor;
        var group;
        var buttons = [];
        var labelId;

        if (!optionsData.length) {
            return null;
        }

        isColor = isColorAttribute(select);
        group = document.createElement('div');
        group.className = 'codela-variation-group';
        group.setAttribute('role', 'radiogroup');

        labelId = groupLabelId(select);
        if (labelId) {
            group.setAttribute('aria-labelledby', labelId);
        } else {
            group.setAttribute('aria-label', String(i18n.optionsLabel || 'Product options'));
        }

        optionsData.forEach(function (optionData) {
            var swatchColor = isColor ? colorForOption(optionData) : '';
            var button = createOptionButton(optionData, swatchColor);

            buttons.push(button);
            group.appendChild(button);
        });

        function enabledButtons() {
            return buttons.filter(function (button) {
                return button.getAttribute('aria-disabled') !== 'true';
            });
        }

        function sync() {
            var selectedValue = String(select.value || '');
            var focusTarget = null;

            buttons.forEach(function (button) {
                var value = button.getAttribute('data-codela-value');
                var state = currentOptionState(select, value);
                var available = state.present && !state.disabled;
                var selected = !!selectedValue && value === selectedValue;

                button.classList.toggle('is-disabled', !available);
                button.setAttribute('aria-disabled', available ? 'false' : 'true');
                button.classList.toggle('is-selected', selected);
                button.setAttribute('aria-checked', selected ? 'true' : 'false');
                button.setAttribute('tabindex', '-1');

                if (selected) {
                    focusTarget = button;
                }
            });

            if (!focusTarget) {
                focusTarget = enabledButtons()[0] || buttons[0];
            }
            if (focusTarget) {
                focusTarget.setAttribute('tabindex', '0');
            }
        }

        function choose(button, moveFocus) {
            if (!button || button.getAttribute('aria-disabled') === 'true') {
                return;
            }

            setSelectValue(select, button.getAttribute('data-codela-value'));
            sync();

            if (moveFocus) {
                button.focus();
            }
        }

        group.addEventListener('click', function (event) {
            var button = event.target && event.target.closest
                ? event.target.closest('.codela-variation-option')
                : null;

            if (button && group.contains(button)) {
                choose(button, true);
            }
        });

        group.addEventListener('keydown', function (event) {
            var pool = enabledButtons();
            var index = pool.indexOf(document.activeElement);
            var target = null;

            if (!pool.length) {
                return;
            }

            switch (event.key) {
            case 'ArrowRight':
            case 'ArrowDown':
                target = pool[index < 0 ? 0 : (index + 1) % pool.length];
                break;
            case 'ArrowLeft':
            case 'ArrowUp':
                target = pool[index < 0 ? pool.length - 1 : (index - 1 + pool.length) % pool.length];
                break;
            case 'Home':
                target = pool[0];
                break;
            case 'End':
                target = pool[pool.length - 1];
                break;
            default:
                return;
            }

            event.preventDefault();
            choose(target, true);
        });

        select.classList.add('codela-variation-select--enhanced');
        select.setAttribute('aria-hidden', 'true');
        select.setAttribute('tabindex', '-1');
        select.insertAdjacentElement('afterend', group);
        sync();

        return { sync: sync };
    }

    function getSelects(form) {
        return form.querySelectorAll(
            'table.variations select[data-attribute_name], table.variations select[name^="attribute_"]'
        );
    }

    function syncForm(form) {
        Array.prototype.forEach.call(getSelects(form), function (select) {
            var controller = controllers.get(select);

            if (controller) {
                controller.sync();
            }
        });
    }

    function scheduleSyncForm(form) {
        if (!form || form._codelaVariationSyncScheduled) {
            return;
        }

        form._codelaVariationSyncScheduled = true;
        window.requestAnimationFrame(function () {
            form._codelaVariationSyncScheduled = false;
            if (form.isConnected) {
                syncForm(form);
            }
        });
    }

    function enhanceForm(form) {
        if (
            !form ||
            !form.matches ||
            !form.matches('div.product.codela-product-layout-ready form.variations_form')
        ) {
            return;
        }

        Array.prototype.forEach.call(getSelects(form), function (select) {
            var controller;
            var row = select.closest ? select.closest('tr') : null;

            if (
                select.hasAttribute('data-codela-variation-skip') ||
                (row && row.querySelector(
                    '.variable-items-wrapper, .cfvsw-swatches-container, .thwvsf-wrapper-ul, .woo-variation-swatches'
                ))
            ) {
                return;
            }

            if (controllers.has(select)) {
                controllers.get(select).sync();
                return;
            }

            controller = createController(select);
            if (controller) {
                controllers.set(select, controller);
            }
        });
    }

    function enhanceAll() {
        Array.prototype.forEach.call(
            document.querySelectorAll('div.product.codela-product-layout-ready form.variations_form'),
            enhanceForm
        );
    }

    function start() {
        var body = document.body;

        if (!body || !body.classList.contains('codela-product-layout--classic')) {
            return;
        }

        if (
            !body.classList.contains('codela-product-gallery--swipe') &&
            !body.classList.contains('codela-product-gallery--editorial')
        ) {
            return;
        }

        // Without Woo's variation script the form has no working lifecycle to
        // mirror; leave the native selects untouched as the safe fallback.
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.wc_variation_form) {
            return;
        }

        window.jQuery(document)
            .off('.codelaProductVariations')
            .on(
                'wc_variation_form.codelaProductVariations',
                'div.product.codela-product-layout-ready form.variations_form',
                function () {
                    enhanceForm(this);
                }
            )
            .on(
                'found_variation.codelaProductVariations reset_data.codelaProductVariations woocommerce_update_variation_values.codelaProductVariations',
                'div.product.codela-product-layout-ready form.variations_form',
                function () {
                    scheduleSyncForm(this);
                }
            )
            .on(
                'change.codelaProductVariations',
                'div.product.codela-product-layout-ready form.variations_form table.variations select',
                function () {
                    scheduleSyncForm(this.closest ? this.closest('form.variations_form') : null);
                }
            );

        enhanceAll();
    }

    document.addEventListener('codela:product-layout-ready', start);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}());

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

    var config = window.codelaProductVariations || {};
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

        if (
            !body.classList.contains('codela-product-gallery--swipe') &&
            !body.classList.contains('codela-product-gallery--editorial')
        ) {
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

        function update() {
            var scrolledPast = watchTarget.getBoundingClientRect().bottom <= 0;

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
