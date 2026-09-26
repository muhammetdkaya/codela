(function () {
    'use strict';

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
            return;
        }
        callback();
    }

    function initialize() {
        var root = document.getElementById('cdl-store-appearance-settings');
        if (root && root.getAttribute('data-cdl-store-appearance-ready') === 'true') {
            return;
        }

        Array.prototype.forEach.call(
            document.querySelectorAll('.cdl-store-appearance-modal[data-cdl-store-detached="true"]'),
            function (modal) {
                if (modal.parentNode) modal.parentNode.removeChild(modal);
            }
        );
        document.body.classList.remove('cdl-store-appearance-modal-open');

        if (!root) {
            return;
        }

        var scope = root.closest('.cdl-settings-content') || root.parentNode || document;
        var triggers = root.querySelectorAll('.cdl-store-appearance-trigger[data-cdl-modal-target]');
        var modals = scope.querySelectorAll('.cdl-store-appearance-modal');
        if (!root || !triggers.length || !modals.length) {
            return;
        }
        root.setAttribute('data-cdl-store-appearance-ready', 'true');

        var config = window.codelaStoreAppearance || {};
        var i18n = config.i18n || {};
        var accountModeSummary = document.getElementById('cdl-store-appearance-account-mode-summary');
        var productModeSummary = document.getElementById('cdl-store-appearance-product-mode-summary');
        var accountAccentSummary = document.getElementById('cdl-store-appearance-account-accent-summary');
        var productAccentSummary = document.getElementById('cdl-store-appearance-product-accent-summary');
        var sharedAccentSummary = document.getElementById('cdl-store-appearance-shared-accent-summary');
        var accentValueSummary = document.getElementById('cdl-store-appearance-accent-value-summary');
        var accentHidden = document.getElementById('cdl-store-appearance-accent');
        var accentPicker = document.getElementById('cdl-store-appearance-accent-picker');
        var accentHex = document.getElementById('cdl-store-appearance-accent-hex');
        var accentReset = document.getElementById('cdl-store-appearance-accent-reset');
        var preview = document.getElementById('cdl-store-appearance-preview');
        var productPreview = document.getElementById('cdl-store-appearance-product-preview');
        var accountPreview = document.getElementById('cdl-store-appearance-account-preview');
        var productPreviewMode = document.getElementById('cdl-store-appearance-product-preview-mode');
        var defaultAccent = '#720EEC';
        var lastFocus = null;

        Array.prototype.forEach.call(modals, function (modal) {
            modal.setAttribute('data-cdl-store-detached', 'true');
            document.body.appendChild(modal);
        });

        function normalizeAccent(value) {
            var normalized = String(value || '').trim().toUpperCase();
            return /^#[0-9A-F]{6}$/.test(normalized) ? normalized : '';
        }

        function currentMode(value) {
            return value === 'codela' ? 'codela' : 'theme';
        }

        function currentGalleryMode(value) {
            return value === 'swipe' || value === 'editorial' ? 'swipe' : 'theme';
        }

        function setAccent(value) {
            var normalized = normalizeAccent(value);
            if (!normalized) {
                return false;
            }

            if (accentHidden) accentHidden.value = normalized.toLowerCase();
            if (accentPicker) accentPicker.value = normalized.toLowerCase();
            if (accentHex) {
                accentHex.value = normalized;
                accentHex.removeAttribute('aria-invalid');
            }
            [accountAccentSummary, productAccentSummary, sharedAccentSummary].forEach(function (summary) {
                if (summary) summary.style.setProperty('--cdl-account-preview-accent', normalized);
            });
            if (accentValueSummary) accentValueSummary.textContent = normalized;
            if (preview) preview.style.setProperty('--cdl-store-preview-accent', normalized);

            return true;
        }

        function updatePreview(accountMode, productGalleryMode, productLabel) {
            var showAccount = currentMode(accountMode) === 'codela';
            var galleryMode = currentGalleryMode(productGalleryMode);
            var showProduct = galleryMode !== 'theme';

            if (preview) preview.hidden = !showAccount && !showProduct;
            if (accountPreview) accountPreview.hidden = !showAccount;
            if (productPreview) {
                productPreview.hidden = !showProduct;
                productPreview.setAttribute('data-gallery-mode', galleryMode);
            }
            if (productPreviewMode && productLabel) productPreviewMode.textContent = productLabel;
        }

        function updateOptionState(form) {
            if (!form) return;
            Array.prototype.forEach.call(form.querySelectorAll('.cdl-store-surface-option'), function (option) {
                var radio = option.querySelector('input[type="radio"]');
                option.classList.toggle('is-active', !!radio && radio.checked);
            });
        }

        function restoreSavedFormState(modal) {
            if (!modal) return;
            var form = modal.querySelector('.cdl-store-appearance-form');
            if (!form) return;

            var accountRadio = form.querySelector('input[name="account_mode"][value="' + currentMode(root.getAttribute('data-account-mode')) + '"]');
            var productRadio = form.querySelector('input[name="product_gallery_mode"][value="' + currentGalleryMode(root.getAttribute('data-product-gallery-mode')) + '"]');
            if (accountRadio) accountRadio.checked = true;
            if (productRadio) productRadio.checked = true;
            if (form.contains(accentHidden)) setAccent(root.getAttribute('data-accent') || defaultAccent);
            updateOptionState(form);
        }

        function updateSummaries(saved) {
            var accountMode = currentMode(saved.accountMode);
            var productGalleryMode = saved.productGalleryMode
                ? currentGalleryMode(saved.productGalleryMode)
                : (currentMode(saved.productMode) === 'codela' ? 'swipe' : 'theme');
            var productMode = productGalleryMode === 'theme' ? 'theme' : 'codela';
            var accent = normalizeAccent(saved.accentColor) || defaultAccent;

            root.setAttribute('data-account-mode', accountMode);
            root.setAttribute('data-product-mode', productMode);
            root.setAttribute('data-product-gallery-mode', productGalleryMode);
            root.setAttribute('data-accent', accent.toLowerCase());
            if (accountModeSummary && saved.accountModeLabel) accountModeSummary.textContent = saved.accountModeLabel;
            if (productModeSummary && (saved.productGalleryModeLabel || saved.productModeLabel)) {
                productModeSummary.textContent = saved.productGalleryModeLabel || saved.productModeLabel;
            }
            if (accountAccentSummary) accountAccentSummary.hidden = accountMode !== 'codela';
            if (productAccentSummary) productAccentSummary.hidden = productMode !== 'codela';
            setAccent(accent);
            updatePreview(
                accountMode,
                productGalleryMode,
                saved.productGalleryModeLabel || saved.productModeLabel || ''
            );
        }

        function errorBox(modal) {
            return modal ? modal.querySelector('.cdl-store-appearance-modal__error') : null;
        }

        function showError(modal, message) {
            var box = errorBox(modal);
            if (!box) return;
            box.textContent = String(message || i18n.genericError || '');
            box.hidden = false;
        }

        function clearError(modal) {
            var box = errorBox(modal);
            if (!box) return;
            box.textContent = '';
            box.hidden = true;
        }

        function getFocusable(modal) {
            return Array.prototype.filter.call(
                modal.querySelectorAll('button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href]'),
                function (element) { return element.offsetParent !== null; }
            );
        }

        function openModal(modal, opener) {
            if (!modal) return;
            if (modal._cdlClosingTimer) window.clearTimeout(modal._cdlClosingTimer);

            lastFocus = opener || document.activeElement;
            clearError(modal);
            modal.style.pointerEvents = '';
            modal.hidden = false;
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('cdl-store-appearance-modal-open');
            void modal.offsetWidth;
            modal.classList.add('is-open');

            var selected = modal.querySelector('input[type="radio"]:checked');
            var preferred = selected || modal.querySelector('input[type="color"], input[type="text"]');
            var focusable = getFocusable(modal);
            if (preferred && typeof preferred.focus === 'function') {
                preferred.focus();
            } else if (focusable.length) {
                focusable[0].focus();
            }
        }

        function closeModal(modal) {
            if (!modal || modal.classList.contains('is-saving')) return;

            modal.classList.remove('is-open');
            modal.style.pointerEvents = 'none';
            restoreSavedFormState(modal);
            if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('cdl-store-appearance-modal-open');
            modal._cdlClosingTimer = window.setTimeout(function () {
                modal.hidden = true;
                modal.style.display = '';
            }, 250);
        }

        function showToast(message) {
            var existing = document.querySelector('.cdl-store-appearance-toast');
            if (existing && existing.parentNode) existing.parentNode.removeChild(existing);

            var toast = document.createElement('div');
            toast.className = 'cdl-toast cdl-store-appearance-toast';
            toast.setAttribute('role', 'status');
            toast.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg><span></span>';
            var text = toast.querySelector('span');
            if (text) text.textContent = String(message || '');
            document.body.appendChild(toast);
            window.setTimeout(function () { toast.classList.add('is-visible'); }, 10);
            window.setTimeout(function () {
                toast.classList.remove('is-visible');
                window.setTimeout(function () {
                    if (toast.parentNode) toast.parentNode.removeChild(toast);
                }, 220);
            }, 2600);
        }

        Array.prototype.forEach.call(triggers, function (trigger) {
            trigger.addEventListener('click', function (event) {
                var target = document.getElementById(trigger.getAttribute('data-cdl-modal-target'));
                if (!target) return;
                event.preventDefault();
                openModal(target, trigger);
            });
        });

        Array.prototype.forEach.call(modals, function (modal) {
            var closeButton = modal.querySelector('.cdl-store-appearance-close');
            var form = modal.querySelector('.cdl-store-appearance-form');

            if (closeButton) closeButton.addEventListener('click', function () { closeModal(modal); });
            modal.addEventListener('mousedown', function (event) {
                if (event.target === modal) closeModal(modal);
            });
            modal.addEventListener('keydown', function (event) {
                if (!modal.classList.contains('is-open')) return;
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeModal(modal);
                    return;
                }
                if (event.key !== 'Tab') return;

                var focusable = getFocusable(modal);
                if (!focusable.length) return;
                var first = focusable[0];
                var last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            });

            if (!form) return;
            Array.prototype.forEach.call(form.querySelectorAll('input[type="radio"]'), function (radio) {
                radio.addEventListener('change', function () { updateOptionState(form); });
            });

            form.addEventListener('submit', function (event) {
                if (!window.fetch || !config.ajaxUrl || !config.nonce) {
                    return;
                }
                event.preventDefault();
                clearError(modal);

                if (form.contains(accentHex) && accentHex && !setAccent(accentHex.value)) {
                    accentHex.setAttribute('aria-invalid', 'true');
                    accentHex.focus();
                    showError(modal, i18n.invalidAccent || i18n.genericError || '');
                    return;
                }

                var saveButton = form.querySelector('.cdl-store-appearance-save');
                var saveLabel = saveButton ? saveButton.querySelector('span') : null;
                modal.classList.add('is-saving');
                if (saveButton) saveButton.disabled = true;
                if (saveLabel) saveLabel.textContent = i18n.saving || 'Saving...';

                var data = new window.FormData(form);
                data.set('action', 'codela_store_appearance_save');
                data.set('nonce', config.nonce);

                window.fetch(config.ajaxUrl, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin'
                }).then(function (response) {
                    return response.json().then(function (payload) {
                        if (!response.ok || !payload || !payload.success) {
                            var failure = payload && payload.data && payload.data.message ? payload.data.message : i18n.genericError;
                            throw new Error(failure || 'Save failed');
                        }
                        return payload.data || {};
                    });
                }).then(function (saved) {
                    updateSummaries(saved);
                    modal.classList.remove('is-saving');
                    if (saveButton) saveButton.disabled = false;
                    closeModal(modal);
                    showToast(saved.message || i18n.saved || '');
                }).catch(function (error) {
                    showError(modal, error && error.message ? error.message : i18n.genericError);
                }).finally(function () {
                    modal.classList.remove('is-saving');
                    if (saveButton) saveButton.disabled = false;
                    if (saveLabel) saveLabel.textContent = i18n.save || 'Save Changes';
                });
            });

            updateOptionState(form);
        });

        if (accentPicker) {
            accentPicker.addEventListener('input', function () { setAccent(accentPicker.value); });
        }
        if (accentHex) {
            accentHex.addEventListener('input', function () {
                var valid = setAccent(accentHex.value);
                if (!valid && accentHex.value.length >= 7) accentHex.setAttribute('aria-invalid', 'true');
            });
            accentHex.addEventListener('blur', function () {
                if (!setAccent(accentHex.value)) accentHex.setAttribute('aria-invalid', 'true');
            });
        }
        if (accentReset) {
            accentReset.addEventListener('click', function () { setAccent(defaultAccent); });
        }

        setAccent(accentHidden ? accentHidden.value : defaultAccent);
        updatePreview(
            root.getAttribute('data-account-mode'),
            root.getAttribute('data-product-gallery-mode'),
            productModeSummary ? productModeSummary.textContent : ''
        );
    }

    ready(function () {
        initialize();
        if (window.jQuery) {
            window.jQuery(document)
                .off('codela:page-init.codelaStoreAppearance')
                .on('codela:page-init.codelaStoreAppearance', initialize);
        }
    });
}());
