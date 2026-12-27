/**
 * Codela Hesabım — Adres Defteri (tek yapı: Drawer)
 * Checkout sayfasında da birebir aynı şekilde çalışır.
 */
(function ($) {
    'use strict';

    var cfg       = window.codelaMyAccountPro || {};
    var ajaxUrl   = cfg.ajaxUrl  || '';
    var nonce     = cfg.nonce    || '';
    var i18n      = cfg.i18n     || {};
    var invoiceFields   = cfg.invoiceFieldsEnabled !== false;
    var maxAddr   = parseInt(cfg.maxAddresses || 5, 10);
    var addresses = Array.isArray(cfg.addresses) ? cfg.addresses : [];
    var editingId = null;
    var addrNonce = cfg.addressNonce || '';
    var useSelects = !! cfg.addressSelects;
    var isCheckout = !! cfg.isCheckout;
    var allowDifferentShipping = cfg.allowDifferentShipping !== false;
    var selectedAddressId = null;
    var selectedShippingId = null;
    var shippingSelectionExplicit = false;
    var activePickerContext = 'billing';
    var drawerUsage = null;
    var drawerCountry = cfg.regionCountry || '';
    var needsShipping = cfg.needsShipping !== false
        && cfg.needsShipping !== ''
        && cfg.needsShipping !== 0
        && cfg.needsShipping !== '0';
    var districtRequestToken = 0;
    var neighborhoodRequestToken = 0;

    function setVal(id, val) {
        var el = document.getElementById(id);
        if (el) el.value = val || '';
    }

    // P1.4 (C3): when an identity field is prefilled with a MASK ("on file"),
    // show it read-only with a "change" affordance instead of an editable field
    // full of asterisks. Leaving it untouched submits the mask, which the server
    // resolves to the real value (resolve-on-mask); clicking change clears it for
    // fresh input; blurring it empty restores the mask so the value is not lost.
    function injectIdentityMaskStyle() {
        if (document.getElementById('codela-identity-onfile-style')) return;
        var st = document.createElement('style');
        st.id = 'codela-identity-onfile-style';
        st.textContent =
            '.codela-identity-onfile{letter-spacing:.08em;color:#475569;}' +
            '.codela-identity-change-btn,.codela-identity-remove-btn{margin-top:8px;background:none;border:0;padding:0;' +
            'color:inherit;cursor:pointer;font:600 11px/1.4 inherit;letter-spacing:.06em;text-transform:uppercase;text-decoration:underline;text-underline-offset:3px;}' +
            '.codela-identity-remove-btn{margin-left:14px;opacity:.72;}' +
            '.codela-identity-change-btn[hidden],.codela-identity-remove-btn[hidden]{display:none;}';
        document.head.appendChild(st);
    }
    function clearIdentityMaskControls() {
        ['codela-maa-form-personal-id', 'codela-maa-form-business-id'].forEach(function (id) {
            var input = document.getElementById(id);
            if (!input) return;
            input.value = '';
            input.readOnly = false;
            input.classList.remove('codela-identity-onfile');
            input.removeAttribute('data-codela-mask');
            var node = input.nextElementSibling;
            while (node && node.classList && (
                node.classList.contains('codela-identity-change-btn') ||
                node.classList.contains('codela-identity-remove-btn')
            )) {
                var next = node.nextElementSibling;
                node.remove();
                node = next;
            }
        });
    }
    function removeSavedIdentity(btn) {
        if (isCheckout || !btn || btn.disabled) return;
        if (!window.confirm(i18n.removeSavedIdentityConfirm || 'Remove all optional saved identity copies from your profile and address book? Historical order and invoice records will not be changed.')) return;

        var body = new URLSearchParams();
        body.set('action', 'codela_cui_remove_identity');
        body.set('nonce', nonce);
        document.querySelectorAll('.codela-identity-change-btn,.codela-identity-remove-btn').forEach(function (control) {
            control.disabled = true;
        });
        fetch(ajaxUrl || '/wp-admin/admin-ajax.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (response) {
            return response.json();
        }).then(function (res) {
            if (!res || !res.success || !res.data) {
                throw new Error((res && res.data && res.data.message) || 'remove_failed');
            }
            addresses = Array.isArray(res.data.list) ? res.data.list : addresses;
            clearIdentityMaskControls();
            closeDrawer();
            renderGrid();
            window.alert(res.data.message || i18n.removeSavedIdentity || 'Saved identity information was removed.');
        }).catch(function (error) {
            document.querySelectorAll('.codela-identity-change-btn,.codela-identity-remove-btn').forEach(function (control) {
                control.disabled = false;
            });
            window.alert((error && error.message && error.message !== 'remove_failed')
                ? error.message
                : (i18n.removeSavedIdentityFailed || 'Saved identity information could not be removed safely. Please try again or contact support.'));
        });
    }
    function enhanceMaskedIdentity(id) {
        var el = document.getElementById(id);
        if (!el) return;
        var v = String(el.value || '');
        var next = el.nextElementSibling;
        var hasBtn = next && next.classList && next.classList.contains('codela-identity-change-btn');
        if (v.indexOf('*') < 0) { // real/empty value -> plain editable field
            el.readOnly = false;
            el.classList.remove('codela-identity-onfile');
            if (hasBtn) {
                var remove = next.nextElementSibling;
                next.remove();
                if (remove && remove.classList && remove.classList.contains('codela-identity-remove-btn')) remove.remove();
            }
            el.removeAttribute('data-codela-mask');
            return;
        }
        injectIdentityMaskStyle();
        el.setAttribute('data-codela-mask', v);
        el.readOnly = true;
        el.classList.add('codela-identity-onfile');
        if (hasBtn) {
            next.removeAttribute('hidden');
            var existingRemove = next.nextElementSibling;
            if (!isCheckout && existingRemove && existingRemove.classList && existingRemove.classList.contains('codela-identity-remove-btn')) {
                existingRemove.removeAttribute('hidden');
            }
            return;
        }
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'codela-identity-change-btn';
        btn.textContent = i18n.change || 'Değiştir';
        btn.addEventListener('click', function () {
            el.readOnly = false;
            el.value = '';
            el.classList.remove('codela-identity-onfile');
            btn.setAttribute('hidden', 'hidden');
            el.focus();
        });
        el.addEventListener('blur', function () {
            if (el.readOnly) return;
            if (String(el.value || '').trim() === '') {
                el.value = el.getAttribute('data-codela-mask') || '';
                el.readOnly = true;
                el.classList.add('codela-identity-onfile');
                btn.removeAttribute('hidden');
            }
        });
        el.insertAdjacentElement('afterend', btn);
        if (!isCheckout) {
            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'codela-identity-remove-btn';
            removeBtn.textContent = i18n.removeSavedIdentity || 'Remove saved identity';
            removeBtn.addEventListener('click', function () { removeSavedIdentity(removeBtn); });
            btn.insertAdjacentElement('afterend', removeBtn);
        }
    }

    // P1.5: authorized, audited reveal of a masked identity value on the order
    // details panel. Only rendered for users who pass the server capability
    // check; the endpoint re-verifies capability + nonce and sets no-store.
    function remaskRevealedIdentity(btn) {
        if (!btn) { return; }
        var wrap = btn.closest('.cdl-billing-profile');
        var field = btn.getAttribute('data-field');
        var target = wrap && wrap.querySelector('.cdl-id-masked[data-field="' + field + '"]');
        if (target) { target.textContent = target.getAttribute('data-masked') || ''; }
        window.clearTimeout(btn.__codelaRemaskTimer);
        btn.setAttribute('data-revealed', '0');
        btn.textContent = i18n.reveal || 'Reveal';
    }
    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest ? e.target.closest('.cdl-reveal-id') : null;
        if (!btn) { return; }
        e.preventDefault();
        var wrap = btn.closest('.cdl-billing-profile');
        if (!wrap) { return; }
        var field = btn.getAttribute('data-field');
        if (btn.getAttribute('data-revealed') === '1') {
            remaskRevealedIdentity(btn);
            return;
        }
        var body = new URLSearchParams();
        body.set('action', 'codela_reveal_identity');
        body.set('nonce', wrap.getAttribute('data-nonce') || '');
        body.set('order_id', wrap.getAttribute('data-order') || '');
        body.set('field', field);
        btn.disabled = true;
        fetch(ajaxUrl || '/wp-admin/admin-ajax.php', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res && res.success && res.data) {
                var t = wrap.querySelector('.cdl-id-masked[data-field="' + field + '"]');
                if (t) {
                    t.setAttribute('data-masked', res.data.masked || t.textContent || '');
                    t.textContent = res.data.value;
                }
                btn.disabled = false;
                btn.setAttribute('data-revealed', '1');
                btn.textContent = i18n.hide || 'Hide';
                window.clearTimeout(btn.__codelaRemaskTimer);
                btn.__codelaRemaskTimer = window.setTimeout(function () {
                    remaskRevealedIdentity(btn);
                }, 15000);
            } else {
                btn.disabled = false;
                window.alert((res && res.data && res.data.message) || i18n.revealFailed || 'Reveal failed');
            }
        }).catch(function () {
            btn.disabled = false;
            window.alert(i18n.revealFailed || 'Reveal failed');
        });
    });
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { return; }
        document.querySelectorAll('.cdl-billing-profile .cdl-reveal-id[data-revealed="1"]').forEach(function (btn) {
            remaskRevealedIdentity(btn);
        });
    });
    function getVal(id) {
        var el = document.getElementById(id);
        return el ? (el.value || '') : '';
    }
    function escHtml(s) {
        return String(s || '').replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]);
        });
    }
    function escAttr(s) { return escHtml(s); }
    function addressSupports(addr, context) {
        var usage = addr && Array.isArray(addr.usage) ? addr.usage : ['billing', 'shipping'];
        return usage.indexOf(context) !== -1;
    }
    function findAddress(id) {
        var found = null;
        addresses.forEach(function (addr) {
            if (String(addr.id) === String(id)) found = addr;
        });
        return found;
    }
    function validationState(addr, context) {
        var validation = addr && addr.validation && addr.validation[context];
        if (!validation || validation.applicable === false) {
            return { applicable: !!addr && addressSupports(addr, context), valid: true, errors: [] };
        }
        return {
            applicable: validation.applicable !== false,
            valid: validation.valid !== false,
            errors: Array.isArray(validation.errors) ? validation.errors : []
        };
    }
    function validationLabels(addr, context) {
        var labels = [];
        validationState(addr, context).errors.forEach(function (error) {
            var label = error && error.label ? String(error.label) : '';
            if (label && labels.indexOf(label) === -1) labels.push(label);
        });
        return labels;
    }
    function addressIncomplete(addr, context) {
        var state = validationState(addr, context);
        return state.applicable && !state.valid;
    }
    function validationStatusText(addr, context) {
        var labels = validationLabels(addr, context);
        var template = i18n.missingFields || 'Missing or invalid: %s';
        return labels.length
            ? String(template).replace('%s', labels.join(', '))
            : (i18n.incomplete || 'Incomplete information');
    }

    // ── District / Neighborhood AJAX (TR region) ──────────────────────────
    function normTr(s) {
        if (!s) return '';
        try { return String(s).trim().toLocaleUpperCase('tr-TR'); } catch(e) { return String(s).trim().toUpperCase(); }
    }
    // Capitalise only the first letter (Turkish-aware: i→İ), mirroring the block card.
    function titleCaseFirst(s) {
        s = String(s == null ? '' : s).trim();
        if (!s) return '';
        try { return s.charAt(0).toLocaleUpperCase('tr-TR') + s.slice(1); }
        catch (e) { return s.charAt(0).toUpperCase() + s.slice(1); }
    }
    function fillSelect(id, placeholder, items, selected) {
        var el = document.getElementById(id);
        if (!el || el.tagName !== 'SELECT') return;
        var selNorm = normTr(selected);
        var resolved = selected;
        for (var i = 0; i < items.length; i++) {
            if (normTr(items[i]) === selNorm) { resolved = items[i]; break; }
        }
        var html = '<option value="">' + escHtml(placeholder) + '</option>';
        for (var j = 0; j < items.length; j++) {
            html += '<option value="' + escHtml(items[j]) + '"' + (resolved && String(resolved) === String(items[j]) ? ' selected' : '') + '>' + escHtml(items[j]) + '</option>';
        }
        el.innerHTML = html;
        if (resolved) el.value = resolved;
    }
    function loadDistricts(state, savedCity, savedNeigh) {
        if (!useSelects || !addrNonce || !state) return;
        var $city = $('#codela-maa-form-city');
        var $neigh = $('#codela-maa-form-neighborhood');
        if ($city[0] && $city[0].tagName === 'SELECT') {
            $city.html('<option value="">' + escHtml(i18n.loading || 'Loading…') + '</option>');
        }
        if ($neigh[0] && $neigh[0].tagName === 'SELECT') {
            $neigh.html('<option value="">' + escHtml(i18n.selectNeighborhood || 'Select neighborhood') + '</option>');
        }
        var token = ++districtRequestToken;
        $.post(ajaxUrl, { action: 'codela_address_get_districts', nonce: addrNonce, state: state })
        .done(function(res) {
            if (token !== districtRequestToken) return;
            var items = (res && res.success && res.data && res.data.items) ? res.data.items : [];
            fillSelect('codela-maa-form-city', i18n.selectDistrict || 'Select district', items, savedCity);
            if (getVal('codela-maa-form-city') && savedNeigh !== undefined) {
                loadNeighborhoods(state, getVal('codela-maa-form-city'), savedNeigh);
            }
        })
        .fail(function() {
            if (token !== districtRequestToken) return;
            fillSelect('codela-maa-form-city', i18n.selectDistrict || 'Select district', [], '');
        });
    }
    function loadNeighborhoods(state, district, savedNeigh) {
        if (!useSelects || !addrNonce || !state || !district) return;
        var $neigh = $('#codela-maa-form-neighborhood');
        if (!($neigh[0] && $neigh[0].tagName === 'SELECT')) return;
        $neigh.html('<option value="">' + escHtml(i18n.loading || 'Loading…') + '</option>');
        var token = ++neighborhoodRequestToken;
        $.post(ajaxUrl, { action: 'codela_address_get_neighborhoods', nonce: addrNonce, state: state, district: district })
        .done(function(res) {
            if (token !== neighborhoodRequestToken) return;
            var items = (res && res.success && res.data && res.data.items) ? res.data.items : [];
            fillSelect('codela-maa-form-neighborhood', i18n.selectNeighborhood || 'Select neighborhood', items, savedNeigh);
        })
        .fail(function() {
            if (token !== neighborhoodRequestToken) return;
            fillSelect('codela-maa-form-neighborhood', i18n.selectNeighborhood || 'Select neighborhood', [], '');
        });
    }
    // ─────────────────────────────────────────────────────────────────────

    function svgEdit() {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>';
    }
    function svgTrash() {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>';
    }
    function svgPlus() {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 5v14"/><path d="M5 12h14"/></svg>';
    }

    function buildCard(addr) {
        var type      = addr.type || 'individual';
        var typeLabel = type === 'company' ? (i18n.company || 'Corporate') : (i18n.individual || 'Individual');
        var badgeCls  = type === 'company' ? 'codela-cp-badge--company' : 'codela-cp-badge--individual';
        var data      = addr.data || {};
        var summary   = addr.summary || {};
        var inv       = addr.invoice || {};
        var nameLine  = [data.first_name, data.last_name].filter(Boolean).join(' ') || summary.name || '';
        var addrLine  = [data.address_1, data.neighborhood, data.city, data.state].filter(Boolean).join(', ');
        if (!addrLine) addrLine = [summary.district, summary.city, summary.state].filter(Boolean).join(', ');
        var invHtml   = '';

        var schema = cfg.checkoutSchema || {};
        var isSet = function(v) { return v !== false && v !== '0' && v !== '' && v !== 0 && v !== undefined; };
        
        var showPersonalId    = schema.show_personal_id !== undefined ? isSet(schema.show_personal_id) : true;
        var showBusinessId     = schema.show_business_id !== undefined ? isSet(schema.show_business_id) : true;
        var showCompany = schema.show_company_name !== undefined ? isSet(schema.show_company_name) : true;
        
        var labels = schema.labels || {};
        var personalPrefix = labels.personal_id ? labels.personal_id + ': ' : '';
        var businessPrefix  = labels.business_id ? labels.business_id + ': ' : '';

        if (invoiceFields) {
            if (type === 'individual') {
                if (showPersonalId && inv.personal_id) {
                    var t = String(inv.personal_id);
                    invHtml = personalPrefix + escHtml(t.substring(0, 3) + '*'.repeat(Math.max(0, t.length - 5)) + t.slice(-2));
                }
            } else if (type === 'company') {
                var parts = [];
                if (showCompany && inv.company_name) {
                    parts.push(escHtml(inv.company_name));
                }
                if (showBusinessId && inv.business_id) {
                    parts.push(businessPrefix + escHtml(inv.business_id));
                }
                invHtml = parts.join(' &mdash; ');
            }
        }

        var isSelected = isCheckout && selectedAddressId === String(addr.id);
        var isShipping = isCheckout && selectedShippingId === String(addr.id);
        var incomplete = addressIncomplete(addr, 'billing') || addressIncomplete(addr, 'shipping');
        var cardCls = 'codela-maa-card' + (isCheckout ? ' codela-maa-card--selectable' : '') + (isSelected ? ' is-selected' : '') + (isShipping ? ' is-shipping' : '') + (incomplete ? ' is-incomplete' : '');
        var canAdd = (! maxAddr || addresses.length < maxAddr);
        var radioHtml = isCheckout
            ? '<div class="codela-maa-card__radio"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></div>'
            : '';
        var shippingHtml = isCheckout && allowDifferentShipping
            ? '<label class="codela-shipping-choice"><input type="radio" name="codela_shipping_address_id" value="' + escAttr(addr.id) + '"' + (isShipping ? ' checked' : '') + '><span>' + escHtml(i18n.shippingAddress || 'Shipping address') + '</span></label>'
            : '';

        var addrBlockLines = [];
        if (nameLine) addrBlockLines.push('<span class="codela-maa-card__addr-line">' + escHtml(nameLine) + '</span>');
        if (addrLine) addrBlockLines.push('<span class="codela-maa-card__addr-line">' + escHtml(addrLine) + '</span>');
        if (invHtml)  addrBlockLines.push('<span class="codela-maa-card__addr-line codela-maa-card__addr-line--inv">' + invHtml + '</span>');
        if (incomplete) addrBlockLines.push('<span class="codela-maa-card__addr-line codela-maa-card__addr-line--error">' + escHtml(i18n.incomplete || 'Incomplete information') + '</span>');
        var addrBlockHtml = addrBlockLines.length
            ? '<div class="codela-maa-card__addr-block">' + addrBlockLines.join('') + '</div>'
            : '';

        return '<div class="' + cardCls + '" data-id="' + escAttr(addr.id) + '">' +
            radioHtml +
            '<span class="codela-maa-card__name">' + escHtml(titleCaseFirst(addr.label) || (i18n.address || 'Address')) + '</span>' +
            '<span class="codela-maa-card__badge ' + badgeCls + '">' + escHtml(typeLabel) + '</span>' +
            shippingHtml +
            addrBlockHtml +
            '<div class="codela-maa-card__actions">' +
                '<button type="button" class="codela-maa-icon-btn codela-maa-edit-btn" data-id="' + escAttr(addr.id) + '" title="' + escHtml(i18n.editAddress || 'Edit') + '" aria-label="' + escHtml(i18n.editAddress || 'Edit') + '">' + svgEdit() + '</button>' +
                (isCheckout && canAdd ? '<button type="button" class="codela-maa-icon-btn codela-maa-add-card-btn" title="' + escHtml(i18n.drawerAdd || 'Add New Address') + '" aria-label="' + escHtml(i18n.drawerAdd || 'Add New Address') + '">' + svgPlus() + '</button>' : '') +
                (addresses.length > 1 ? '<button type="button" class="codela-maa-icon-btn codela-maa-icon-btn--danger codela-maa-del-btn" data-id="' + escAttr(addr.id) + '" title="' + escHtml(i18n.deleteAddress || 'Delete') + '" aria-label="' + escHtml(i18n.deleteAddress || 'Delete') + '">' + svgTrash() + '</button>' : '') +
            '</div>' +
        '</div>';
    }

    function selectedIdFor(context) {
        return context === 'shipping' ? selectedShippingId : selectedAddressId;
    }

    function addressSummary(addr, context) {
        if (!addr) return i18n.noAddress || 'No address selected';
        var data = addr.data || {};
        var summary = addr.summary || {};
        var name = [data.first_name, data.last_name].filter(Boolean).join(' ') || summary.name || '';
        var place = [
            data.address_1 || summary.address_1,
            data.neighborhood || summary.neighborhood,
            data.district || data.city || summary.district || summary.city,
            data.state || summary.state
        ].filter(Boolean).join(', ');
        var type = addr.type === 'company' ? (i18n.company || 'Corporate') : (i18n.individual || 'Individual');
        var prefix = context === 'billing' ? type + ' · ' : '';
        return prefix + [name, place].filter(Boolean).join(' — ');
    }

    function updateCheckoutSummary(context) {
        var id = selectedIdFor(context);
        var addr = id ? findAddress(id) : null;
        var selector = context === 'shipping' ? '#codela-checkout-delivery-content' : '#codela-checkout-billing-content';
        var sectionSelector = context === 'shipping' ? '#codela-checkout-delivery-summary' : '#codela-checkout-billing-summary';
        var statusSelector = context === 'shipping' ? '#codela-checkout-delivery-status' : '#codela-checkout-billing-status';
        var incomplete = !addr || addressIncomplete(addr, context);
        $(selector).text(addressSummary(addr, context));
        $(sectionSelector)
            .toggleClass('is-incomplete', incomplete)
            .attr('aria-invalid', incomplete ? 'true' : null);
        $(statusSelector)
            .prop('hidden', !incomplete)
            .text(addr ? validationStatusText(addr, context) : (i18n.noAddress || 'No address selected'));
        $(sectionSelector).find('.codela-checkout-address-summary__change')
            .text(incomplete ? (i18n.fix || 'Fix') : (i18n.change || 'Change'));
    }

    function buildPickerCard(addr, context) {
        var selected = String(selectedIdFor(context) || '') === String(addr.id);
        var typeLabel = addr.type === 'company' ? (i18n.company || 'Corporate') : (i18n.individual || 'Individual');
        var incomplete = addressIncomplete(addr, context);
        return '<div class="codela-maa-picker-card' + (selected ? ' is-selected' : '') + (incomplete ? ' is-incomplete' : '') + '" data-id="' + escAttr(addr.id) + '" data-context="' + escAttr(context) + '">' +
            '<span class="codela-maa-picker-card__check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg></span>' +
            '<span class="codela-maa-picker-card__body"><strong>' + escHtml(titleCaseFirst(addr.label) || (i18n.address || 'Address')) + '</strong>' +
            '<span>' + escHtml(addressSummary(addr, context)) + '</span>' +
            (incomplete ? '<span class="codela-maa-picker-card__error">' + escHtml(validationStatusText(addr, context)) + '</span>' : '') + '</span>' +
            (context === 'billing' ? '<span class="codela-maa-card__badge">' + escHtml(typeLabel) + '</span>' : '') +
            '<span class="codela-maa-picker-card__actions">' +
                '<button type="button" class="codela-maa-icon-btn codela-maa-picker-edit" data-id="' + escAttr(addr.id) + '" title="' + escHtml(i18n.editAddress || 'Edit') + '" aria-label="' + escHtml(i18n.editAddress || 'Edit') + '">' + svgEdit() + '</button>' +
                (addresses.length > 1 ? '<button type="button" class="codela-maa-icon-btn codela-maa-icon-btn--danger codela-maa-picker-delete" data-id="' + escAttr(addr.id) + '" title="' + escHtml(i18n.deleteAddress || 'Delete') + '" aria-label="' + escHtml(i18n.deleteAddress || 'Delete') + '">' + svgTrash() + '</button>' : '') +
            '</span>' +
        '</div>';
    }

    function renderPicker() {
        var $list = $('#codela-maa-picker-list');
        if (!$list.length) return;
        var usable = addresses.filter(function (addr) { return addressSupports(addr, activePickerContext); });
        if (!usable.length) {
            $list.html('<div class="codela-maa-empty"><div class="codela-maa-empty__title">' + escHtml(i18n.emptyTitle || 'No saved addresses yet') + '</div><div class="codela-maa-empty__sub">' + escHtml(i18n.emptySubtitle || 'Add a new address to continue.') + '</div></div>');
        } else {
            $list.html(usable.map(function (addr) { return buildPickerCard(addr, activePickerContext); }).join(''));
        }
        $('#codela-maa-picker-add').toggle(!maxAddr || addresses.length < maxAddr);
    }

    function openPicker(context) {
        activePickerContext = context === 'shipping' ? 'shipping' : 'billing';
        $('#codela-maa-picker-title').text(activePickerContext === 'shipping'
            ? (i18n.chooseDelivery || 'Choose a delivery address')
            : (i18n.chooseBilling || 'Choose billing details'));
        $('#codela-maa-picker-add').text(activePickerContext === 'shipping'
            ? (i18n.addDelivery || 'Add delivery address')
            : (i18n.addBilling || 'Add billing details'));
        renderPicker();
        var $overlay = $('#codela-maa-picker-overlay');
        $overlay.css('display', 'flex');
        requestAnimationFrame(function () { $overlay.addClass('is-open'); });
        $('body').css('overflow', 'hidden');
    }

    function closePicker() {
        var $overlay = $('#codela-maa-picker-overlay');
        $overlay.removeClass('is-open');
        $('body').css('overflow', '');
        setTimeout(function () {
            if (!$overlay.hasClass('is-open')) $overlay.css('display', 'none');
        }, 280);
    }

    function localPickupSelected() {
        var value = $('input[name^="shipping_method"]:checked').val() || '';
        return String(value).indexOf('local_pickup') === 0;
    }

    function deliveryAddressRequired() {
        return needsShipping && allowDifferentShipping && !localPickupSelected();
    }

    function renderCheckoutOverview() {
        if (!isCheckout) return;
        $('#codela-checkout-delivery-summary').toggle(deliveryAddressRequired());
        updateCheckoutSummary('billing');
        updateCheckoutSummary('shipping');
        if ($('#codela-maa-picker-overlay').hasClass('is-open')) renderPicker();
        syncNativeShippingUi();
    }

    function guardIncompleteCheckoutAddresses() {
        if (!isCheckout) return;
        var contexts = ['billing'];
        if (deliveryAddressRequired()) contexts.unshift('shipping');

        for (var i = 0; i < contexts.length; i++) {
            var context = contexts[i];
            var addr = findAddress(selectedIdFor(context));
            if (addr && !addressIncomplete(addr, context)) continue;

            updateCheckoutSummary(context);
            var selector = context === 'shipping' ? '#codela-checkout-delivery-summary' : '#codela-checkout-billing-summary';
            var el = document.querySelector(selector);
            if (el && typeof el.scrollIntoView === 'function') {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            $(selector).addClass('codela-address-needs-attention');
            setTimeout(function () {
                $('.codela-address-needs-attention').removeClass('codela-address-needs-attention');
            }, 900);
            return false;
        }
        return;
    }

    function renderGrid() {
        if (isCheckout) {
            renderCheckoutOverview();
            return;
        }
        var $grid = $('#codela-maa-grid');
        if (!$grid.length) return;
        $grid.empty();

        if (!addresses.length) {
            $grid.html(
                '<div class="codela-maa-empty">' +
                '<div class="codela-maa-empty__icon">📭</div>' +
                '<div class="codela-maa-empty__title">' + escHtml(i18n.emptyTitle || 'No saved addresses yet') + '</div>' +
                '<div class="codela-maa-empty__sub">' + escHtml(i18n.emptySubtitle || 'Add a new address to speed up checkout.') + '</div>' +
                '</div>'
            );
        } else {
            addresses.forEach(function (addr) { $grid.append(buildCard(addr)); });
        }

        var $addBtn = $('#codela-maa-add-btn');
        var $limitNote = $('.codela-maa-limit-note');
        if (isCheckout) {
            // On checkout the "add new address" affordance is the + icon inside the
            // selected card (see buildCard), so the standalone button is hidden.
            $addBtn.hide();
            $limitNote.remove();
        } else if (addresses.length >= maxAddr) {
            $addBtn.hide();
            if (!$limitNote.length) {
                $addBtn.after('<span class="codela-maa-limit-note">' + escHtml((i18n.maxAddresses || 'Maximum %d addresses').replace('%d', maxAddr)) + '</span>');
            }
        } else {
            $addBtn.show();
            $limitNote.remove();
        }

        syncNativeShippingUi();
    }

    /**
     * Saved-address cards already own the delivery-address choice. Keep the
     * WooCommerce checkbox and fields in the DOM for checkout processing, but
     * hide the duplicate controls from the customer.
     */
    function syncNativeShippingUi() {
        if (!isCheckout) return;

        var managesShipping = deliveryAddressRequired()
            && addresses.some(function (addr) { return addressSupports(addr, 'shipping'); })
            && $('#codela-checkout-address-overview').length > 0;
        $('body').toggleClass('codela-cp-manages-native-shipping', managesShipping);

        if (!managesShipping) return;

        var $toggle = $('#ship-to-different-address-checkbox, input[name="ship_to_different_address"]').first();
        if ($toggle.length && !$toggle.prop('checked')) {
            $toggle.prop('checked', true).trigger('change');
        }
    }

    function applyDrawerType(type) {
        type = type === 'company' ? 'company' : 'individual';
        $('.codela-maa-type-btn').removeClass('is-active');
        $('.codela-maa-type-btn[data-type="' + type + '"]').addClass('is-active');
        
        if (type === 'company') {
            $('#codela-maa-inv-individual').hide();
            $('#codela-maa-inv-company').show();
        } else {
            $('#codela-maa-inv-company').hide();
            $('#codela-maa-inv-individual').show();
        }
    }

    function clearDrawerErrors() {
        $('#codela-maa-form-error').prop('hidden', true).text('');
        $('.codela-maa-form-group.has-error').removeClass('has-error')
            .find('input, select, textarea').removeAttr('aria-invalid');
    }

    function showDrawerError(message, fieldErrors) {
        var $error = $('#codela-maa-form-error');
        $error.text(message || i18n.checkFields || 'Please check the highlighted fields.').prop('hidden', false);

        var fieldMap = {
            first_name: 'codela-maa-form-fname',
            last_name: 'codela-maa-form-lname',
            address_1: 'codela-maa-form-addr1',
            address_2: 'codela-maa-form-addr2',
            country: '',
            state: 'codela-maa-form-state',
            city: 'codela-maa-form-city',
            district: 'codela-maa-form-city',
            neighborhood: 'codela-maa-form-neighborhood',
            postcode: 'codela-maa-form-postcode',
            phone: 'codela-maa-form-phone',
            email: 'codela-maa-form-email',
            personal_id: 'codela-maa-form-personal-id',
            business_id: 'codela-maa-form-business-id',
            tax_office: 'codela-maa-form-tax-office',
            company_name: 'codela-maa-form-company-name'
        };
        var first = null;
        (Array.isArray(fieldErrors) ? fieldErrors : []).forEach(function (error) {
            var id = error && fieldMap[error.field] ? fieldMap[error.field] : '';
            if (!id) return;
            var $input = $('#' + id);
            $input.attr('aria-invalid', 'true').closest('.codela-maa-form-group').addClass('has-error');
            if (!first) first = $input;
        });
        if (first && first.length) first.trigger('focus');
    }

    function openDrawer(addrId, context, resolvedAddress) {
        editingId = addrId || null;
        var addr = resolvedAddress || null;
        if (editingId && !addr) {
            addresses.forEach(function (a) { if (String(a.id) === String(editingId)) addr = a; });
        }

        if (editingId && (!addr || !addr.data)) {
            clearDrawerErrors();
            $('#codela-maa-save-btn').text(i18n.loadingAddress || 'Loading address...').prop('disabled', true);
            var $loadingOverlay = $('#codela-maa-overlay');
            $loadingOverlay.css('display', 'flex');
            requestAnimationFrame(function () { $loadingOverlay.addClass('is-open'); });
            $('body').css('overflow', 'hidden');
            resolveAddress(editingId, function (fullAddress) {
                openDrawer(editingId, context, fullAddress);
            }, function () {
                showDrawerError(i18n.connectionError || 'Connection error. Please try again.', []);
            });
            return;
        }

        var normalizedContext = context === 'shipping' ? 'shipping' : (context === 'billing' ? 'billing' : '');
        drawerUsage = addr && Array.isArray(addr.usage)
            ? addr.usage.slice()
            : (normalizedContext ? [normalizedContext] : ['billing', 'shipping']);

        var data = addr ? (addr.data || {}) : {};
        var inv  = addr ? (addr.invoice || {}) : {};
        var type = inv.customer_type || (addr && addr.type) || 'individual';
        var countryContext = normalizedContext === 'shipping' ? 'shipping' : 'billing';
        var nativeCountry = isCheckout ? $('#' + countryContext + '_country').val() : '';
        drawerCountry = data.country || nativeCountry || cfg.regionCountry || '';
        clearDrawerErrors();

        setVal('codela-maa-form-label',        addr ? (addr.label || '') : '');
        setVal('codela-maa-form-fname',        data.first_name || '');
        setVal('codela-maa-form-lname',        data.last_name || '');
        setVal('codela-maa-form-addr1',        data.address_1 || '');
        setVal('codela-maa-form-addr2',        data.address_2 || '');
        setVal('codela-maa-form-postcode',     data.postcode || '');
        setVal('codela-maa-form-phone',        data.phone || '');
        setVal('codela-maa-form-email',        data.email || '');
        setVal('codela-maa-form-personal-id',  inv.personal_id || '');
        setVal('codela-maa-form-business-id',  inv.business_id || '');
        setVal('codela-maa-form-tax-office',   inv.tax_office || '');
        setVal('codela-maa-form-company-name', inv.company_name || '');
        // P1.4 (C3): render masked "on file" identity values read-only + change.
        enhanceMaskedIdentity('codela-maa-form-personal-id');
        enhanceMaskedIdentity('codela-maa-form-business-id');

        // State: select veya text input olabilir
        var $stateEl = $('#codela-maa-form-state');
        if ($stateEl.length) {
            $stateEl.val(data.state || '');
        }

        var savedDistrict = data.city || data.district || '';
        var savedNeighborhood = data.neighborhood || '';

        // City / neighborhood: load selects or plain text
        if (useSelects && data.state) {
            loadDistricts(data.state, savedDistrict, savedNeighborhood);
        } else {
            setVal('codela-maa-form-city',         savedDistrict);
            setVal('codela-maa-form-neighborhood', savedNeighborhood);
        }

        applyDrawerType(type);
        $('#codela-maa-drawer-title').text(editingId
            ? (i18n.drawerEdit || 'Edit Address')
            : (normalizedContext === 'shipping' ? (i18n.addDelivery || 'Add delivery address') : (i18n.addBilling || i18n.drawerAdd || 'Add New Address')));
        $('#codela-maa-save-btn').text(i18n.save || 'Save').prop('disabled', false);

        var $overlay = $('#codela-maa-overlay');
        $overlay.toggleClass('is-shipping-context', normalizedContext === 'shipping' && drawerUsage.indexOf('billing') === -1);
        $overlay.css('display', 'flex');
        requestAnimationFrame(function () { $overlay.addClass('is-open'); });
        $('body').css('overflow', 'hidden');
        setTimeout(function () { $('#codela-maa-form-label').trigger('focus'); }, 260);
    }

    function closeDrawer() {
        var $overlay = $('#codela-maa-overlay');
        $overlay.removeClass('is-open');
        $('body').css('overflow', '');
        editingId = null;
        drawerUsage = null;
        drawerCountry = cfg.regionCountry || '';
        setTimeout(function () {
            if (!$overlay.hasClass('is-open')) $overlay.css('display', 'none');
        }, 280);
    }

    function buildPayload() {
        var type = $('.codela-maa-type-btn.is-active').data('type') || 'individual';
        return {
            id: editingId || '',
            label: getVal('codela-maa-form-label'),
            type: type,
            usage: drawerUsage || ['billing', 'shipping'],
            data: {
                first_name: getVal('codela-maa-form-fname'),
                last_name: getVal('codela-maa-form-lname'),
                address_1: getVal('codela-maa-form-addr1'),
                address_2: getVal('codela-maa-form-addr2'),
                neighborhood: getVal('codela-maa-form-neighborhood'),
                city: getVal('codela-maa-form-city'),
                district: getVal('codela-maa-form-city'),
                state: getVal('codela-maa-form-state'),
                postcode: getVal('codela-maa-form-postcode'),
                phone: getVal('codela-maa-form-phone'),
                email: getVal('codela-maa-form-email'),
                country: drawerCountry || cfg.regionCountry || ''
            },
            invoice: {
                customer_type: type,
                personal_id: getVal('codela-maa-form-personal-id'),
                business_id: getVal('codela-maa-form-business-id'),
                tax_office: getVal('codela-maa-form-tax-office'),
                company_name: getVal('codela-maa-form-company-name')
            }
        };
    }

    function saveAddress() {
        var $btn = $('#codela-maa-save-btn');
        clearDrawerErrors();
        $btn.text(i18n.saving || 'Saving…').prop('disabled', true);
        var payload = buildPayload();

        $.post(ajaxUrl, {
            action: 'codela_cui_save_address',
            nonce: nonce,
            address: JSON.stringify(payload)
        }).done(function (res) {
            if (res && res.success) {
                addresses = (res.data && res.data.list) ? res.data.list : addresses;
                // Checkout: kaydedilen adresi otomatik seç
                var savedId = payload.id || (editingId || '');
                if (isCheckout) {
                    // Yeni adres ise listeden bul
                    if (!savedId && addresses.length) {
                        savedId = addresses[addresses.length - 1].id;
                    }
                    if (activePickerContext === 'shipping') {
                        selectedShippingId = String(savedId);
                        shippingSelectionExplicit = true;
                    } else {
                        selectedAddressId = String(savedId);
                    }
                }
                renderGrid();
                $btn.text(i18n.saved || 'Saved');
                setTimeout(function () {
                    closeDrawer();
                    if (isCheckout && savedId) {
                        if (activePickerContext === 'shipping') {
                            selectShippingAddress(savedId, true);
                        } else {
                            selectAddress(savedId);
                        }
                    }
                }, 500);
            } else {
                var msg = (res && res.data && (res.data.message || res.data)) ? (res.data.message || res.data) : 'An error occurred.';
                showDrawerError(msg, res && res.data ? res.data.field_errors : []);
                $btn.text(i18n.save || 'Save').prop('disabled', false);
            }
        }).fail(function (xhr) {
            var msg = i18n.connectionError || 'Connection error. Please try again.';
            var fieldErrors = [];
            if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                msg = xhr.responseJSON.data.message;
                fieldErrors = xhr.responseJSON.data.field_errors || [];
            }
            showDrawerError(msg, fieldErrors);
            $btn.text(i18n.save || 'Save').prop('disabled', false);
        });
    }

    function deleteAddress(id) {
        if (!confirm(i18n.deleteConfirm || 'Are you sure you want to delete this address?')) return;
        $.post(ajaxUrl, {
            action: 'codela_cui_delete_address',
            nonce: nonce,
            address_id: id
        }).done(function (res) {
            if (res && res.success) {
                addresses = (res.data && res.data.list) ? res.data.list : addresses;
                // Checkout: silinen adres seçiliyse başka adres seç
                if (isCheckout && selectedAddressId === String(id)) {
                    selectedAddressId = null;
                }
                if (isCheckout && selectedShippingId === String(id)) {
                    selectedShippingId = null;
                    shippingSelectionExplicit = false;
                }
                renderGrid();
                if (isCheckout) {
                    if (addresses.length) {
                        autoSelectDefault();
                    } else {
                        selectedAddressId = null;
                        $('#codela_selected_address_id').val('');
                        $('body').removeClass('codela-cp-enhanced-ready');
                        $('#codela-cp-billing-form-wrap').slideDown(220);
                    }
                }
            } else {
                var msg = (res && res.data && (res.data.message || res.data)) ? (res.data.message || res.data) : 'An error occurred.';
                alert(msg);
            }
        }).fail(function (xhr) {
            var msg = i18n.connectionError || 'Connection error. Please try again.';
            if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                msg = xhr.responseJSON.data.message;
            }
            alert(msg);
        });
    }

    function resolveAddress(id, callback, onError) {
        var addr = null;
        addresses.forEach(function (a) { if (String(a.id) === String(id)) addr = a; });
        if (!addr) {
            if (typeof onError === 'function') onError();
            return;
        }
        if (addr.data) {
            callback(addr);
            return;
        }
        $.post(ajaxUrl, {
            action: 'codela_cp_get_address',
            nonce: nonce,
            address_id: id
        }).done(function (res) {
            if (!res || !res.success || !res.data || !res.data.address) {
                if (typeof onError === 'function') onError();
                return;
            }
            addr = res.data.address;
            addresses = addresses.map(function (a) {
                return String(a.id) === String(id) ? addr : a;
            });
            callback(addr);
        }).fail(function () {
            if (typeof onError === 'function') onError();
        });
    }

    // ── Checkout: Adres Seçimi & Billing / Shipping Doldurma ─────────
    function afterAddressHydrated(callback) {
        if (typeof window.codelaAddressWhenReady === 'function') {
            window.codelaAddressWhenReady(callback);
            return;
        }
        callback();
    }

    function selectAddress(id) {
        var selected = findAddress(id);
        if (!selected || !addressSupports(selected, 'billing')) return;
        selectedAddressId = String(id);
        $('.codela-maa-card').removeClass('is-selected');
        $('.codela-maa-card[data-id="' + id + '"]').addClass('is-selected');
        $('#codela_selected_address_id').val(id);
        updateCheckoutSummary('billing');
        closePicker();

        resolveAddress(id, function (addr) {
            fillCheckoutForm(addr);
            $('#codela-cp-billing-form-wrap').hide();
            $('body').addClass('codela-cp-enhanced-ready');
            updateCheckoutSummary('billing');
            if (!shippingSelectionExplicit && deliveryAddressRequired()) {
                selectDefaultShipping();
            } else {
                afterAddressHydrated(function () {
                    $(document.body).trigger('update_checkout');
                });
            }
        }, function () {
            // Address could not be loaded: fall back to the native form.
            $('body').removeClass('codela-cp-enhanced-ready');
            $('#codela-cp-billing-form-wrap').show();
        });
    }

    function fillCheckoutForm(addr) {
        var data = addr.data || {};
        var inv  = addr.invoice || {};

        function setF(sel, val, preserveNonEmpty) {
            var $el = $(sel);
            if (preserveNonEmpty && $el.length && String($el.val() || '').trim() !== '') return;
            if ($el.length) $el.val(val || '').trigger('change');
        }

        setF('#billing_first_name', data.first_name);
        setF('#billing_last_name', data.last_name);
        setF('#billing_address_1', data.address_1);
        setF('#billing_address_2', data.address_2);
        setF('#billing_postcode', data.postcode);
        setF('#billing_phone', data.phone);
        setF('#billing_email', data.email, true);
        setF('#billing_country', data.country || cfg.regionCountry || '');

        var district = data.district || data.city || '';
        var $city = $('#billing_city');
        var $neighborhood = $('#billing_neighborhood');
        if ($city.length) {
            $city.val(district).attr('data-codela-selected', district).data('codela-selected', district);
        }
        if ($neighborhood.length) {
            $neighborhood.val(data.neighborhood || '')
                .attr('data-codela-selected', data.neighborhood || '')
                .data('codela-selected', data.neighborhood || '');
        }
        setF('#billing_district', district);

        // State (select veya text olabilir)
        var $state = $('#billing_state');
        if ($state.length) {
            if ($state.prop('tagName') === 'SELECT') {
                $state.val(data.state || '').attr('data-codela-preserve-selection', '1').trigger('change');
            } else {
                setF('#billing_state', data.state);
                setF('#billing_city', district);
                setF('#billing_neighborhood', data.neighborhood);
            }
        }

        // Invoice fields
        var type = inv.customer_type || addr.type || 'individual';
        setF('#codela_customer_type', type);
        setF('#codela_personal_id', inv.personal_id);
        setF('#codela_business_id', inv.business_id);
        setF('#codela_tax_office', inv.tax_office);
        setF('#codela_company_name', inv.company_name);

        // Type toggle tetikle (checkout-pro.js'teki)
        var $typeBtn = $('.codela-cp-toggle-btn[data-type="' + type + '"]');
        if ($typeBtn.length) $typeBtn.trigger('click');
    }

    function selectShippingAddress(id, explicit, resolvedAddress) {
        var selected = findAddress(id);
        if (!selected || !addressSupports(selected, 'shipping')) return;
        selectedShippingId = String(id);
        if (explicit) shippingSelectionExplicit = true;
        $('.codela-maa-card').removeClass('is-shipping');
        $('.codela-maa-card[data-id="' + id + '"]').addClass('is-shipping');
        $('input[name="codela_shipping_address_id"]').prop('checked', false);
        $('input[name="codela_shipping_address_id"][value="' + id + '"]').prop('checked', true);
        $('#codela_shipping_address_id').val(id);
        updateCheckoutSummary('shipping');
        closePicker();

        var apply = function (addr) {
            fillShippingForm(addr);
            updateCheckoutSummary('shipping');
            afterAddressHydrated(function () {
                $(document.body).trigger('update_checkout');
            });
        };
        if (resolvedAddress && resolvedAddress.data) {
            apply(resolvedAddress);
        } else {
            resolveAddress(id, apply);
        }
    }

    function fillShippingForm(addr) {
        if (!allowDifferentShipping) return;

        var data = addr.data || {};
        var $toggle = $('#ship-to-different-address-checkbox');
        if ($toggle.length && !$toggle.prop('checked')) {
            $toggle.prop('checked', true).trigger('change');
        }

        function setShipping(field, value) {
            var $el = $('#shipping_' + field);
            if ($el.length) $el.val(value || '').trigger('change');
        }

        setShipping('first_name', data.first_name);
        setShipping('last_name', data.last_name);
        setShipping('company', '');
        setShipping('address_1', data.address_1);
        setShipping('address_2', data.address_2);
        setShipping('postcode', data.postcode);
        setShipping('phone', data.phone);
        setShipping('country', data.country || cfg.regionCountry || '');

        var district = data.district || data.city || '';
        var $city = $('#shipping_city');
        var $neighborhood = $('#shipping_neighborhood');
        if ($city.length) $city.val(district).attr('data-codela-selected', district).data('codela-selected', district);
        if ($neighborhood.length) $neighborhood.val(data.neighborhood || '').attr('data-codela-selected', data.neighborhood || '').data('codela-selected', data.neighborhood || '');

        var $state = $('#shipping_state');
        if ($state.length) {
            $state.val(data.state || '').attr('data-codela-preserve-selection', '1').trigger('change');
        }
        if (!$state.length || $state.prop('tagName') !== 'SELECT') {
            setShipping('city', district);
            setShipping('neighborhood', data.neighborhood);
        }
    }

    function autoSelectDefault() {
        if (!addresses.length) return;
        var curType = cfg.currentCustomerType || 'individual';
        var defaults = cfg.defaultAddresses || {};
        var targetId = defaults[curType] || '';

        // Varsayılan adresi bul
        if (targetId) {
            var found = false;
            addresses.forEach(function (a) {
                if (String(a.id) === String(targetId) && addressSupports(a, 'billing')) found = true;
            });
            if (found) { selectAddress(targetId); return; }
        }

        // Varsayılan yoksa aynı tipteki ilk adresi seç
        for (var i = 0; i < addresses.length; i++) {
            if ((addresses[i].type || 'individual') === curType && addressSupports(addresses[i], 'billing')) {
                selectAddress(addresses[i].id);
                return;
            }
        }

        // Hiç eşleşme yoksa ilk adresi seç
        for (var j = 0; j < addresses.length; j++) {
            if (addressSupports(addresses[j], 'billing')) {
                selectAddress(addresses[j].id);
                return;
            }
        }
    }

    function selectDefaultShipping() {
        if (!deliveryAddressRequired()) return;
        var targetId = cfg.defaultShippingAddress || '';
        var target = targetId ? findAddress(targetId) : null;
        if (target && addressSupports(target, 'shipping')) {
            selectShippingAddress(target.id, false);
            return;
        }
        for (var i = 0; i < addresses.length; i++) {
            if (addressSupports(addresses[i], 'shipping')) {
                selectShippingAddress(addresses[i].id, false);
                return;
            }
        }
    }

    // ── Event Bindings ────────────────────────────────────────────────
    $(document)
        .on('click', '#codela-maa-add-btn', function () { openDrawer(); })
        .on('click', '.codela-maa-add-card-btn', function (e) { e.stopPropagation(); openDrawer(); })
        .on('click', '.codela-maa-edit-btn', function (e) { e.stopPropagation(); openDrawer($(this).data('id')); })
        .on('click', '.codela-maa-del-btn', function (e) { e.stopPropagation(); deleteAddress($(this).data('id')); })
        .on('click', '.codela-checkout-address-summary__change', function () { openPicker($(this).data('codela-address-context')); })
        .on('click', '#codela-maa-picker-close', function () { closePicker(); })
        .on('click', '#codela-maa-picker-add', function () {
            closePicker();
            openDrawer(null, activePickerContext);
        })
        .on('click', '.codela-maa-picker-card', function (e) {
            if ($(e.target).closest('.codela-maa-picker-card__actions').length) return;
            var id = $(this).data('id');
            var addr = findAddress(id);
            if (addressIncomplete(addr, activePickerContext)) {
                closePicker();
                openDrawer(id, activePickerContext);
                return;
            }
            if (activePickerContext === 'shipping') selectShippingAddress(id, true);
            else selectAddress(id);
        })
        .on('click', '.codela-maa-picker-edit', function (e) {
            e.stopPropagation();
            closePicker();
            openDrawer($(this).data('id'), activePickerContext);
        })
        .on('click', '.codela-maa-picker-delete', function (e) {
            e.stopPropagation();
            deleteAddress($(this).data('id'));
        })
        .on('click', '#codela-maa-close-btn, #codela-maa-cancel-btn', function () { closeDrawer(); })
        .on('click', '.codela-maa-type-btn', function () { applyDrawerType($(this).data('type')); })
        .on('click', '#codela-maa-save-btn', function () { saveAddress(); })
        .on('input change', '.codela-maa-form-group input, .codela-maa-form-group select', function () {
            $(this).removeAttr('aria-invalid').closest('.codela-maa-form-group').removeClass('has-error');
        })
        .on('click', '#codela-maa-overlay', function (e) { if (e.target === this) closeDrawer(); })
        .on('click', '#codela-maa-picker-overlay', function (e) { if (e.target === this) closePicker(); })
        .on('keydown', function (e) { if (e.key === 'Escape') closeDrawer(); })
        .on('blur change', '#codela-maa-form-state', function () {
            if (!useSelects) return;
            var state = $.trim($(this).val());
            if (state) loadDistricts(state, '', '');
        })
        .on('change', '#codela-maa-form-city', function () {
            if (!useSelects) return;
            var state = $.trim($('#codela-maa-form-state').val());
            if (state) loadNeighborhoods(state, $(this).val(), '');
        });

    // Checkout: kart tıklama ile adres seçimi
    if (isCheckout) {
        $(document).on('click', '.codela-maa-card', function (e) {
            if ($(e.target).closest('.codela-maa-edit-btn, .codela-maa-del-btn, .codela-shipping-choice').length) return;
            var id = $(this).data('id');
            if (id) selectAddress(id);
        });
        $(document).on('click', '.codela-shipping-choice', function (e) { e.stopPropagation(); });
        $(document).on('change', 'input[name="codela_shipping_address_id"]', function (e) {
            e.stopPropagation();
            if (this.checked) selectShippingAddress(this.value, true);
        });
        $(document.body).on('updated_checkout', renderCheckoutOverview);

        // Type toggle değiştiğinde varsayılan adresi yeniden seç
        $(document).on('codela-checkout-type-changed', function (e, type) {
            cfg.currentCustomerType = type;
            autoSelectDefault();
        });
    }

    $(function () {
        // The checkout fallback timer only reveals the native form when this
        // script never booted; slow address lookups are handled below.
        if (document.body) document.body.classList.add('codela-cp-script-alive');
        // Someone without a saved address fills in the native form: there is nothing to pick,
        // and WooCommerce checks that form itself.
        if (isCheckout && $('#codela-checkout-address-overview').length) {
            $('form.checkout').off('checkout_place_order.codelaAddressCompleteness')
                .on('checkout_place_order.codelaAddressCompleteness', guardIncompleteCheckoutAddresses);
        }
        if (isCheckout && $('#codela-checkout-address-overview').length) {
            var initialBillingId = String($('#codela_selected_address_id').val() || '');
            var initialShippingId = String($('#codela_shipping_address_id').val() || '');
            if (initialBillingId && findAddress(initialBillingId) && addressSupports(findAddress(initialBillingId), 'billing')) {
                selectedAddressId = initialBillingId;
            }
            if (initialShippingId && findAddress(initialShippingId) && addressSupports(findAddress(initialShippingId), 'shipping')) {
                selectedShippingId = initialShippingId;
            }
            renderCheckoutOverview();
            if (addresses.length) autoSelectDefault();
            return;
        }
        if ($('#codela-maa-grid').length) {
            renderGrid();
            // Checkout: sayfa yüklendiğinde varsayılan adresi seç
            if (isCheckout && addresses.length) {
                autoSelectDefault();
            }
        }
    });
})(jQuery);
