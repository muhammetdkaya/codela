/**
 * Accordion enhancement for WooCommerce product tabs.
 *
 * Woo keeps ownership of the tab markup, its own tab-switching script and any
 * third-party tab hooks. Once enhanced, a wrapper class turns the panels into
 * a stacked accordion on every viewport, driven purely by classes; without JS
 * the class is never added and Woo's tab bar keeps full control, whose inline
 * display state is never touched.
 */
(function () {
    'use strict';

    var enhanced = new WeakMap();

    function panelForTab(wrapper, tab) {
        var link = tab.querySelector('a[href^="#"]');
        var id = tab.getAttribute('aria-controls') || (link ? link.getAttribute('href').slice(1) : '');
        var panel = id ? document.getElementById(id) : null;

        if (!panel || !wrapper.contains(panel) || !panel.classList.contains('woocommerce-Tabs-panel')) {
            return null;
        }

        return panel;
    }

    function tabTitle(tab) {
        var link = tab.querySelector('a');

        return String((link || tab).textContent || '').trim();
    }

    function createTrigger(title, panel) {
        var trigger = document.createElement('button');
        var text = document.createElement('span');

        trigger.type = 'button';
        trigger.className = 'codela-product-tabs__trigger';
        trigger.setAttribute('aria-expanded', panel.classList.contains('codela-tab-open') ? 'true' : 'false');
        trigger.setAttribute('aria-controls', panel.id);
        text.textContent = title;
        trigger.appendChild(text);

        trigger.addEventListener('click', function () {
            var open = panel.classList.toggle('codela-tab-open');

            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        return trigger;
    }

    function enhanceWrapper(wrapper) {
        var tabList = wrapper.querySelector('ul.tabs, ul.wc-tabs');
        var tabs = tabList ? tabList.querySelectorAll('li') : [];
        var pairs = [];
        var triggers = [];

        if (enhanced.has(wrapper)) {
            return;
        }

        if (!tabs.length) {
            return;
        }

        Array.prototype.forEach.call(tabs, function (tab) {
            var panel = panelForTab(wrapper, tab);
            var title = tabTitle(tab);

            if (!panel || !title) {
                return;
            }

            pairs.push({ panel: panel, tab: tab, title: title });
        });

        /* Never hide Woo's native tab bar unless every visible tab has one
         * valid, unique panel. Third-party tabs then fail back as a whole. */
        if (
            pairs.length !== tabs.length ||
            pairs.some(function (entry, index) {
                return pairs.findIndex(function (candidate) {
                    return candidate.panel === entry.panel;
                }) !== index;
            })
        ) {
            return;
        }

        pairs.forEach(function (entry) {
            var panel = entry.panel;
            var tab = entry.tab;

            if (tab.classList.contains('active')) {
                panel.classList.add('codela-tab-open');
            }

            triggers.push({ panel: panel, trigger: createTrigger(entry.title, panel) });
        });

        if (!triggers.length) {
            return;
        }

        triggers.forEach(function (entry) {
            entry.panel.parentNode.insertBefore(entry.trigger, entry.panel);
        });

        enhanced.set(wrapper, true);
        wrapper.classList.add('codela-tabs-accordion');
    }

    function start() {
        var body = document.body;

        if (!body || !body.classList.contains('codela-product-layout--classic')) {
            return;
        }

        Array.prototype.forEach.call(
            document.querySelectorAll('div.product.codela-product-layout-ready .woocommerce-tabs'),
            enhanceWrapper
        );
    }

    document.addEventListener('codela:product-layout-ready', start);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}());
