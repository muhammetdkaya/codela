/**
 * Codela Checkout Pro — Birleşik JS
 * checkout-pro.js + invoice fields classic JS + invoice fields blocks JS
 */
(function ($) {
    'use strict';

    var cfg = window.codelaCheckoutPro || {};

    // ── Util ─────────────────────────────────────────────────────────
    function debounce(fn, ms) {
        var t;
        return function () {
            var self = this, args = arguments;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(self, args); }, ms);
        };
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]);
        });
    }

    // ── 1. FATURA TİPİ TOGGLE ────────────────────────────────────────
    function normalizeType(t) {
        t = (t || '').toString().toLowerCase();
        if (t === 'corporate' || t === 'kurumsal' || t === 'business' || t === 'kurum') return 'company';
        if (t === 'bireysel' || t === 'personal' || t === 'ind') return 'individual';
        if (t !== 'company' && t !== 'individual') return 'individual';
        return t;
    }

    function getTypeVal() {
        var sel = document.querySelector('.codela-segment-btn.is-active');
        if (sel) return sel.getAttribute('data-type');
        var nsel = document.querySelector('select[name="codela_customer_type"], #codela_customer_type');
        return nsel ? nsel.value : 'individual';
    }

    function initTypeToggle() {
        if (!$('#codela-cp-type-selector').length && !$('#codela_customer_type').length) return;
        if (!cfg.cardTypeSelector) return;

        $(document).on('click', '.codela-cp-toggle-btn', function () {
            applyType($(this).data('type'), true, 'toggle');
        });

        var $native  = $('#codela_customer_type');
        var current  = $('#codela-cp-type-selector').data('current') || ($native.length ? $native.val() : '') || 'individual';
        applyType(normalizeType(current), true, 'init');
    }

    function applyType(type, updateNative, source) {
        type = normalizeType(type);
        var $btns   = $('.codela-cp-toggle-btn');
        var $native = $('#codela_customer_type');
        $btns.removeClass('is-active');
        $btns.filter('[data-type="' + type + '"]').addClass('is-active');
        if (updateNative && $native.length) {
            $native.val(type).trigger('change');
        }
        toggleInvoiceFields(type);
        if (source === 'toggle' || source === 'init') {
            autoSelectDefaultAddressForType(type);
        }
    }

    function autoSelectDefaultAddressForType(type) {
        if (!cfg.isLoggedIn) return;
        $(document).trigger('codela-checkout-type-changed', [type]);
    }

    // ── 2. INVOICE FIELDS ALAN GÖSTER / GİZLE ───────────────────────────────
    function toggleInvoiceFields(type) {
        if (!cfg.invoiceFieldsEnabled) return;
        type = normalizeType(type);
        
        var schema = cfg.checkoutSchema || {};
        var isSet = function (v) { return v !== false && v !== '0' && v !== '' && v !== 0 && v !== undefined; };

        var allowPersonalId = schema.show_personal_id !== undefined ? isSet(schema.show_personal_id) : true;
        var allowBusinessId = schema.show_business_id !== undefined ? isSet(schema.show_business_id) : true;
        var allowTaxOffice = schema.show_tax_office !== undefined ? isSet(schema.show_tax_office) : true;
        var allowCompany = schema.show_company_name !== undefined ? isSet(schema.show_company_name) : true;
        
        var country = $('#billing_country').val() || '';
        // Region schema is the source of truth here.
        // Do not hard-disable the personal/company tax fields just because the
        // checkout country is not TR; EU / US / Global repurpose these fields.

        var show = function (id, visible) {
            var el = document.getElementById(id);
            if (!el) return;
            el.classList.toggle('codela-hidden', !visible);
            $(el)[visible ? 'slideDown' : 'slideUp'](160);
        };

        if (type === 'company') {
            show('codela_personal_id_field', false);
            show('codela_business_id_field', allowBusinessId);
            show('codela_tax_office_field', allowTaxOffice);
            show('codela_company_name_field', allowCompany);
        } else {
            show('codela_personal_id_field', allowPersonalId);
            show('codela_business_id_field', false);
            show('codela_tax_office_field', false);
            show('codela_company_name_field', false);
        }
    }


    function ensureClassicFieldLabel($field, labelText, required) {
        if (!$field.length) return;
        var $input = $field.find('input, select, textarea').first();
        var inputId = $input.attr('id') || '';
        var fallbackLabel = labelText || ($input.attr('data-codela-label') || $input.attr('placeholder') || '');
        if (!fallbackLabel) return;

        var $label = $field.find('label').first();
        if (!$label.length) {
            $label = $('<label class="codela-cp-field-label"></label>');
            if (inputId) $label.attr('for', inputId);
            $field.prepend($label);
        }

        var html = '<span class="codela-cp-label-text">' + escapeHtml(fallbackLabel) + '</span>';
        if (required) {
            html += ' <abbr class="required" title="' + escapeHtml(cfg.requiredText || '') + '">*</abbr>';
        }
        $label.html(html);
    }

    function updateFieldRequiredState(fieldSelector, required) {
        var $field = $(fieldSelector);
        if (!$field.length) return;
        var $input = $field.find('input, select, textarea').first();
        if ($input.length) {
            $input.prop('required', !!required);
            if (required) {
                $input.attr('aria-required', 'true');
            } else {
                $input.removeAttr('aria-required');
            }
        }
        $field.find('abbr.required, span.required, .required, span.optional').remove();
    }

    function forceClassicSchemaLabels() {
        if (!cfg.invoiceFieldsEnabled) return;
        var schema = cfg.checkoutSchema || {};
        var labels = $.extend({}, cfg.fieldLabels || {}, schema.labels || {});
        var fields = (schema.fields || {});
        var companyFields = fields.company || {};
        var individualFields = fields.individual || {};

        var map = [
            { selector: '#codela_personal_id_field', label: labels.personal_id || '', required: !!(individualFields.personal_id && individualFields.personal_id.required) },
            { selector: '#codela_business_id_field', label: labels.business_id || '', required: !!(companyFields.business_id && companyFields.business_id.required) },
            { selector: '#codela_tax_office_field', label: labels.tax_office || '', required: !!(companyFields.tax_office && companyFields.tax_office.required) },
            { selector: '#codela_company_name_field', label: labels.company_name || labels.company || '', required: !!(companyFields.company_name && companyFields.company_name.required) }
        ];

        map.forEach(function (item) {
            var $field = $(item.selector);
            if (!$field.length) return;
            updateFieldRequiredState(item.selector, item.required);
            ensureClassicFieldLabel($field, item.label, item.required);
        });
    }

    // ── 3. INVOICE FIELDS - Apple Segmented Control (Classic Checkout) ──────
    function initAppleSegmentedControl() {
        if (!cfg.invoiceFieldsEnabled) return;

        $(document).on('click', '.codela-segment-btn', function () {
            var type = $(this).data('type');
            $('.codela-segment-btn').removeClass('is-active');
            $(this).addClass('is-active');
            var $select = $('select[name="codela_customer_type"], #codela_customer_type');
            if ($select.length) $select.val(type).trigger('change');
            toggleInvoiceFields(type);
            forceClassicSchemaLabels();
        });

        $(document).on('click', '#codela-invoice-edit', function (e) {
            e.preventDefault();
            $('.codela-invoice-field').show();
            $('#codela-invoice-togglebar').remove();
            toggleInvoiceFields(getTypeVal());
        });


        function forceReorderFields() {
            var $wrapper = $('#codela-cp-billing-form-wrap .woocommerce-billing-fields__field-wrapper').first();
            if (!$wrapper.length) return;

            var order = [
                'codela_customer_type_field', 'codela_personal_id_field', 'codela_business_id_field',
                'codela_tax_office_field', 'codela_company_name_field', 'billing_company_field',
                'billing_first_name_field', 'billing_last_name_field',
                'billing_country_field', 'billing_state_field', 'billing_city_field',
                'billing_neighborhood_field', 'billing_address_1_field', 'billing_address_2_field',
                'billing_postcode_field', 'billing_phone_field', 'billing_email_field'
                // Gift wrap renders its own card (with its note inside); it must
                // not be pulled into the billing form.
            ];

            $.each(order, function (i, id) {
                var $f = $('#' + id);
                if ($f.length) $wrapper.append($f);
            });

            $wrapper.children('.form-row').each(function () {
                var elId = $(this).attr('id');
                if (!elId || $.inArray(elId, order) === -1) $wrapper.append($(this));
            });
        }

        function collapseIfPrefilled() {
            if (document.body && document.body.classList.contains('codela-checkout-pro-active')) return;
            var keys = ['codela_customer_type', 'codela_personal_id', 'codela_business_id', 'codela_tax_office', 'codela_company_name'];
            var hasValue = keys.some(function (k) {
                var el = document.querySelector('[name="' + k + '"], #' + k);
                return el && (el.value || '').trim() !== '';
            });
            if (!hasValue) return;

            var $wrappers = $('.codela-invoice-field');
            if (!$wrappers.length || $('#codela-invoice-togglebar').length) return;

            var iconSvg = '<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>';
            var barHtml = '<div id="codela-invoice-togglebar" class="codela-summary-card">'
                + '<div class="codela-summary-left"><div class="codela-summary-icon">' + iconSvg + '</div>'
                + '<div><div class="codela-summary-title">' + escapeHtml(cfg.invoiceSummaryTitle || '') + '</div>'
                + '<div class="codela-summary-desc">' + escapeHtml(cfg.invoiceSummaryDesc || '') + '</div></div></div>'
                + '<button type="button" class="codela-summary-edit-btn" id="codela-invoice-edit">' + escapeHtml(cfg.editText || '') + '</button>'
                + '</div>';

            $wrappers.first().before(barHtml);
            $wrappers.hide();
        }

        function runClassic() {
            toggleInvoiceFields(getTypeVal());
            forceReorderFields();
        }

        $(document).ready(function(){ runClassic(); forceClassicSchemaLabels(); });
        $(document.body).on('updated_checkout', function () {
            setTimeout(function () {
                toggleInvoiceFields(getTypeVal());
                forceClassicSchemaLabels();
                collapseIfPrefilled();
                forceReorderFields();
            }, 50);
        });

        // Listen to billing country change
        $(document.body).on('change', '#billing_country', function () {
            toggleInvoiceFields(getTypeVal());
            forceClassicSchemaLabels();
        });

        setTimeout(function () {
            forceClassicSchemaLabels();
            toggleInvoiceFields(getTypeVal());
        }, 30);
    }

    // ── 4. INVOICE FIELDS - WooCommerce Blocks ──────────────────────────────
    function initBlocksInvoiceFields() {
        if (!cfg.invoiceFieldsEnabled) return;

        var schema = cfg.checkoutSchema || {};
        var fieldLabels = $.extend({}, cfg.fieldLabels || {}, schema.labels || {});
        var labelPersonalId = fieldLabels.personal_id || '';
        var labelBusinessId = fieldLabels.business_id || '';
        var labelTaxOffice = fieldLabels.tax_office || '';
        var labelCompany = fieldLabels.company || fieldLabels.company_name || '';
        var fieldLabelAliases = cfg.fieldLabelAliases || {};
        var LABEL_MAP = {
            individual: { show: [labelPersonalId], hide: [labelBusinessId, labelTaxOffice, labelCompany] },
            company:    { show: [labelBusinessId, labelTaxOffice, labelCompany], hide: [labelPersonalId] }
        };

        function findFieldByLabel(labelText) {
            if (!labelText) return null;
            var labels = document.querySelectorAll(
                '.wc-block-checkout__additional-fields label, .wc-block-components-text-input label, .wc-block-components-select label'
            );
            for (var i = 0; i < labels.length; i++) {
                if (labels[i].textContent.trim().indexOf(labelText) === 0) {
                    var p = labels[i];
                    for (var d = 0; d < 5; d++) {
                        p = p.parentElement;
                        if (!p) break;
                        if (p.tagName === 'DIV' && (
                            p.classList.contains('wc-block-components-form-token-field') ||
                            p.classList.contains('wc-block-components-text-input') ||
                            p.classList.contains('wc-block-components-select') ||
                            p.classList.contains('wc-block-checkout__additional-fields-section') ||
                            (p.className || '').indexOf('wc-block-components') !== -1
                        )) return p;
                    }
                }
            }
            return null;
        }

        function toggleBlocksFields(type) {
            type = type || 'individual';
            var map = LABEL_MAP[type] || LABEL_MAP['individual'];
            
            var country = '';
            
            // 1. Try WooCommerce Data Store (Blocks)
            if (typeof window.wp !== 'undefined' && window.wp.data && window.wp.data.select) {
                var wcStore = window.wp.data.select('wc/store/checkout');
                if (wcStore && typeof wcStore.getBillingData === 'function') {
                    var bData = wcStore.getBillingData();
                    if (bData && bData.country) country = bData.country;
                }
            }
            
            // 2. Try Classic Input if mixed or fallback
            if (!country) {
                var countryInput = document.getElementById('billing_country');
                if (countryInput) country = countryInput.value;
            }
            
            // 3. Fall back to region default country only if nothing else is known
            if (!country) country = (cfg.regionCountry || '');

            var schema = cfg.checkoutSchema || {};
            var isSet = function (v) { return v !== false && v !== '0' && v !== '' && v !== 0 && v !== undefined; };
            var allowPersonalId = schema.show_personal_id !== undefined ? isSet(schema.show_personal_id) : true;
            var allowBusinessId = schema.show_business_id !== undefined ? isSet(schema.show_business_id) : true;
            var allowTaxOffice = schema.show_tax_office !== undefined ? isSet(schema.show_tax_office) : true;
            var allowCompany = schema.show_company_name !== undefined ? isSet(schema.show_company_name) : true;

            // Region schema already decides which fields are valid.
            // Non-TR regions still need the personal/company tax field slots.

            var hideLabels = map.hide ? map.hide.slice() : [];
            var showLabels = map.show ? map.show.slice() : [];

            var toHideGlobally = [];
            if (!allowPersonalId) toHideGlobally = toHideGlobally.concat(fieldLabelAliases.personal_id || [labelPersonalId]);
            if (!allowBusinessId) toHideGlobally = toHideGlobally.concat(fieldLabelAliases.business_id || [labelBusinessId]);
            if (!allowTaxOffice) toHideGlobally = toHideGlobally.concat(fieldLabelAliases.tax_office || [labelTaxOffice]);
            if (!allowCompany) toHideGlobally = toHideGlobally.concat(fieldLabelAliases.company || [labelCompany]);

            toHideGlobally.forEach(function(lbl) {
                if (hideLabels.indexOf(lbl) === -1) hideLabels.push(lbl);
                var showIdx = showLabels.indexOf(lbl);
                if (showIdx !== -1) showLabels.splice(showIdx, 1);
            });

            hideLabels.forEach(function (lbl) {
                var el = findFieldByLabel(lbl);
                if (el) { el.style.display = 'none'; el.setAttribute('aria-hidden', 'true'); }
            });
            showLabels.forEach(function (lbl) {
                var el = findFieldByLabel(lbl);
                if (el) { el.style.display = ''; el.removeAttribute('aria-hidden'); }
            });
        }

        function getBlocksType() {
            var selects = document.querySelectorAll(
                '.wc-block-checkout__additional-fields select, .wc-block-components-select__select'
            );
            for (var i = 0; i < selects.length; i++) {
                if (selects[i].value === 'individual' || selects[i].value === 'company') {
                    return selects[i].value;
                }
            }
            return 'individual';
        }

        var blockObserver = null;

        function startBlocksObserver() {
            var target = document.querySelector('.wc-block-checkout__additional-fields, .wp-block-woocommerce-checkout-order-information-block');
            if (!target) { setTimeout(startBlocksObserver, 300); return; }

            toggleBlocksFields(getBlocksType());

            target.addEventListener('change', function (e) {
                var el = e && e.target;
                if (!el || el.tagName !== 'SELECT') return;
                toggleBlocksFields(el.value);
            });

            if (blockObserver) blockObserver.disconnect();
            blockObserver = new MutationObserver(function () { toggleBlocksFields(getBlocksType()); });
            blockObserver.observe(target, { childList: true, subtree: true, attributes: false });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () { setTimeout(startBlocksObserver, 500); });
        } else {
            setTimeout(startBlocksObserver, 500);
        }
    }

    function setField(sel, val) {
        var $el = $(sel);
        if ($el.length) $el.val(val).trigger('change');
    }

    // ── 5. ANİMASYON ─────────────────────────────────────────────────
    function initAnimations() {
        if (!cfg.animateSections) return;
        var $els = $('#codela-cp-address-manager, #codela-cp-billing-form-wrap');
        $els = $els.filter(function () { return this && this.offsetParent !== null; });
        if (!$els.length) return;
        $els.addClass('codela-cp-animate');
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (e) {
                    if (e.isIntersecting) { $(e.target).addClass('is-visible'); io.unobserve(e.target); }
                });
            }, { threshold: 0.05 });
            $els.each(function () { io.observe(this); });
        } else {
            $els.addClass('is-visible');
        }
    }

    // ── INIT ──────────────────────────────────────────────────────────
    $(function () {
        initTypeToggle();
        initAppleSegmentedControl();
        initBlocksInvoiceFields();
        initAnimations();

        $(document.body).on('updated_checkout', debounce(function () {
            var $activeBtn = $('.codela-cp-toggle-btn.is-active');
            if ($activeBtn.length) toggleInvoiceFields($activeBtn.data('type'));
        }, 120));
    });

})(jQuery);
