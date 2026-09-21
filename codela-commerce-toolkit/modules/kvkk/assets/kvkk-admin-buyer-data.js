(function () {
    'use strict';

    var runtimeKey = '__codelaKvkkBuyerDataRuntime';
    var runtime = window[runtimeKey] || {
        bound: false,
        instance: null,
        boot: null
    };
    window[runtimeKey] = runtime;

    function config() {
        return window.codelaKvkkBuyerData || {};
    }

    function strings() {
        return config().strings || {};
    }

    function text(key, fallback) {
        var value = strings()[key];
        return typeof value === 'string' && value ? value : fallback;
    }

    function normalizeContext(candidate) {
        if (candidate && candidate.jquery && candidate[0]) {
            return candidate[0];
        }
        if (candidate && candidate.nodeType) {
            return candidate;
        }
        return document;
    }

    function queryWithin(scope, selector) {
        if (scope && scope.matches && scope.matches(selector)) {
            return scope;
        }
        return scope && scope.querySelector ? scope.querySelector(selector) : null;
    }

    function removeChildren(node) {
        while (node && node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function errorMessage(error, fallback) {
        if (error && typeof error.message === 'string' && error.message) {
            return error.message;
        }
        return fallback;
    }

    function responseMessage(payload, fallback) {
        if (
            payload
            && payload.data
            && typeof payload.data.message === 'string'
            && payload.data.message
        ) {
            return payload.data.message;
        }
        return fallback;
    }

    async function request(operation, values, controller) {
        var options = config();
        var body = new URLSearchParams();
        var mappings = values.mappings || {};

        body.set('action', options.action || 'codela_kvkk_buyer_data');
        body.set('nonce', options.nonce || '');
        body.set('operation', operation);

        Object.keys(mappings).forEach(function (field) {
            body.set('mappings[' + field + ']', mappings[field]);
        });

        if (values.orderId) {
            body.set('order_id', values.orderId);
        }
        if (operation === 'save' && values.revision) {
            body.set('revision', values.revision);
        }

        var response = await window.fetch(options.ajaxUrl || window.ajaxurl || '', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: body.toString(),
            signal: controller ? controller.signal : undefined,
            keepalive: operation === 'save'
        });

        var payload;
        try {
            payload = await response.json();
        } catch (parseError) {
            throw new Error(text('invalidResponse', 'The server returned an invalid response.'));
        }

        if (!response.ok || !payload || payload.success !== true || !payload.data) {
            var requestError = new Error(
                responseMessage(payload, text('invalidResponse', 'The server returned an invalid response.'))
            );
            requestError.status = response.status;
            requestError.data = payload && payload.data && typeof payload.data === 'object'
                ? payload.data
                : null;
            throw requestError;
        }

        return payload.data;
    }

    function selectedMappings(instance) {
        var mappings = {};
        instance.selects.forEach(function (select) {
            var field = select.getAttribute('data-buyer-field') || '';
            var source = String(select.value || '').trim();
            if (field && source) {
                mappings[field] = source;
            }
        });
        return mappings;
    }

    function applyMappings(instance, mappings) {
        mappings = mappings && typeof mappings === 'object' ? mappings : {};
        instance.selects.forEach(function (select) {
            var field = select.getAttribute('data-buyer-field') || '';
            var mapped = field ? mappings[field] : '';
            var source = Array.isArray(mapped)
                ? String(mapped[0] || '')
                : (typeof mapped === 'string' ? mapped : '');
            select.value = source;
        });
    }

    function updateMode(instance) {
        var custom = Object.keys(selectedMappings(instance)).length > 0;
        instance.status.textContent = custom
            ? text('customMapping', 'Custom mapping')
            : text('automatic', 'Automatic');
        instance.status.classList.toggle('is-active', custom);
    }

    function updateConflictState(instance) {
        var hasConflicts = instance.conflicts.size > 0;
        instance.warning.hidden = !hasConflicts;
        instance.warning.textContent = text('selectionRequired', 'Selection required');
        instance.conflictSummary.hidden = !hasConflicts;
        instance.conflictSummary.textContent = hasConflicts
            ? text('selectionRequired', 'Selection required')
            : '';

        instance.selects.forEach(function (select) {
            var field = select.getAttribute('data-buyer-field') || '';
            if (instance.conflicts.has(field)) {
                select.setAttribute('aria-invalid', 'true');
                select.setAttribute('aria-describedby', instance.conflictSummary.id);
            } else {
                select.removeAttribute('aria-invalid');
                if (
                    select.getAttribute('aria-describedby') === instance.warning.id
                    || select.getAttribute('aria-describedby') === instance.conflictSummary.id
                ) {
                    select.removeAttribute('aria-describedby');
                }
            }
        });
    }

    function setSaveStatus(instance, message, state) {
        instance.saveStatus.textContent = message || '';
        instance.saveStatus.dataset.state = state || '';
        instance.saveStatus.classList.toggle('is-success', state === 'success');
        instance.saveStatus.classList.toggle('is-error', state === 'error');
    }

    function appendResultRow(container, label, value, status) {
        var row = document.createElement('div');
        var title = document.createElement('span');
        var valueWrap = document.createElement('span');
        var copy = document.createElement('span');
        var badge = document.createElement('span');

        row.className = 'cdl-kvkk-buyer-result__line';
        title.textContent = String(label || '');
        copy.textContent = String(value || text('emptyValue', 'No value found'));

        badge.className = 'cdl-badge';
        if (status === 'found') {
            badge.classList.add('cdl-badge-success');
            badge.textContent = text('found', 'Found');
        } else if (status === 'conflict') {
            badge.classList.add('cdl-badge-warning');
            badge.textContent = text('conflict', 'Review');
        } else {
            badge.classList.add('cdl-badge-neutral');
            badge.textContent = text('missing', 'Missing');
        }

        valueWrap.appendChild(copy);
        valueWrap.appendChild(badge);
        row.appendChild(title);
        row.appendChild(valueWrap);
        container.appendChild(row);
    }

    function appendResultNote(container, message, isError) {
        var row = document.createElement('div');

        row.className = 'cdl-kvkk-buyer-result__warning';
        row.classList.toggle('is-error', Boolean(isError));
        row.textContent = String(message || '');
        container.appendChild(row);
    }

    function renderPreview(instance, preview, candidateCount) {
        var order = preview && preview.order && typeof preview.order === 'object'
            ? preview.order
            : {};
        var profile = preview && preview.profile && typeof preview.profile === 'object'
            ? preview.profile
            : {};
        var lines = preview && Array.isArray(preview.buyer_lines)
            ? preview.buyer_lines
            : [];

        removeChildren(instance.results);
        instance.results.classList.add('cdl-kvkk-buyer-result');
        instance.results.hidden = false;

        appendResultRow(
            instance.results,
            String(order.label || order.number || ''),
            text('profile', 'Buyer profile') + ': ' + String(profile.label || ''),
            profile.key === 'unknown' ? 'conflict' : 'found'
        );

        if (!lines.length) {
            appendResultNote(instance.results, text('noBuyerData', 'No buyer data was returned for this order.'), false);
        } else {
            lines.forEach(function (line) {
                if (!line || typeof line !== 'object') {
                    return;
                }
                var hasValue = typeof line.has_value === 'boolean'
                    ? line.has_value
                    : String(line.value || '').trim() !== '';
                var value = hasValue ? String(line.value || '') : '';
                appendResultRow(
                    instance.results,
                    line.label || line.key || '',
                    value,
                    line.status || (hasValue ? 'found' : 'empty')
                );
            });
        }

        if (candidateCount > 0) {
            appendResultNote(
                instance.results,
                text('candidateAdded', 'Detected options were added to the relevant mapping lists. Nothing was selected automatically.'),
                false
            );
        }
    }

    function addCandidateOptions(instance, candidates) {
        var added = 0;
        if (!Array.isArray(candidates)) {
            return added;
        }

        candidates.forEach(function (candidate) {
            if (!candidate || typeof candidate !== 'object') {
                return;
            }

            var id = String(candidate.id || '').trim();
            var label = String(candidate.label || id).trim();
            var suggestedFor = Array.isArray(candidate.suggested_for)
                ? candidate.suggested_for
                : [];
            if (!id) {
                return;
            }

            if (!suggestedFor.length) {
                suggestedFor = Object.keys(instance.selectByField);
            }

            suggestedFor.forEach(function (field) {
                var select = instance.selectByField[String(field || '')];
                if (!select) {
                    return;
                }

                var existingOption = null;
                Array.prototype.some.call(select.options, function (option) {
                    if (option.value === id) {
                        existingOption = option;
                        return true;
                    }
                    return false;
                });
                if (existingOption) {
                    existingOption.textContent = label || id;
                    return;
                }

                var option = document.createElement('option');
                option.value = id;
                option.textContent = label || id;
                option.dataset.codelaBuyerCandidate = '1';
                select.appendChild(option);
                added += 1;
            });
        });

        return added;
    }

    function removeStaleCandidateOptions(instance) {
        instance.selects.forEach(function (select) {
            Array.prototype.slice.call(
                select.querySelectorAll('option[data-codela-buyer-candidate="1"]')
            ).forEach(function (option) {
                if (!option.selected) {
                    option.remove();
                }
            });
        });
    }

    function setPreviewMessage(instance, message, isError) {
        removeChildren(instance.results);
        instance.results.hidden = false;
        appendResultNote(instance.results, message, isError);
    }

    function abortController() {
        return typeof window.AbortController === 'function'
            ? new window.AbortController()
            : null;
    }

    async function flushMappingQueue(instance) {
        if (instance.saveInFlight) {
            return;
        }

        instance.saveInFlight = true;
        while (instance.pendingMappings) {
            var mappings = instance.pendingMappings;
            instance.pendingMappings = null;
            setSaveStatus(instance, text('saving', 'Saving…'), 'pending');

            try {
                var saved = await request(
                    'save',
                    {
                        mappings: mappings,
                        revision: instance.mappingRevision
                    },
                    null
                );
                instance.confirmedMappings = Object.assign({}, mappings);
                if (saved && typeof saved.revision === 'string' && saved.revision) {
                    instance.mappingRevision = saved.revision;
                }
                if (!instance.pendingMappings) {
                    setSaveStatus(instance, text('saved', 'Saved'), 'success');
                }
            } catch (error) {
                if (
                    error
                    && error.status === 409
                    && error.data
                    && error.data.mappings
                    && typeof error.data.revision === 'string'
                ) {
                    instance.pendingMappings = null;
                    instance.mappingRevision = error.data.revision;
                    instance.confirmedMappings = Object.assign({}, error.data.mappings);
                    applyMappings(instance, instance.confirmedMappings);
                    instance.conflicts = new Set();
                    instance.previewConflicts = new Set();
                    removeChildren(instance.results);
                    instance.results.hidden = true;
                    updateMode(instance);
                    updateConflictState(instance);
                    setSaveStatus(
                        instance,
                        text('error', 'Error') + ': ' + errorMessage(error, text('saveError', 'The mapping could not be saved.')),
                        'error'
                    );
                    continue;
                }
                if (!instance.pendingMappings) {
                    applyMappings(instance, instance.confirmedMappings);
                    instance.conflicts = new Set(instance.previewConflicts);
                    removeChildren(instance.results);
                    instance.results.hidden = true;
                    updateMode(instance);
                    updateConflictState(instance);
                    setSaveStatus(
                        instance,
                        text('error', 'Error') + ': ' + errorMessage(error, text('saveError', 'The mapping could not be saved.')),
                        'error'
                    );
                }
            }
        }
        instance.saveInFlight = false;
    }

    function saveMappings(instance) {
        instance.pendingMappings = Object.assign({}, selectedMappings(instance));
        flushMappingQueue(instance);
    }

    async function previewOrder(instance) {
        var orderId = String(instance.orderInput.value || '').trim().replace(/^#\s*/, '');
        if (!/^\d+$/.test(orderId) || Number(orderId) < 1) {
            setPreviewMessage(
                instance,
                text('error', 'Error') + ': ' + text('enterOrder', 'Select a recent order or enter a valid order ID.'),
                true
            );
            instance.orderInput.focus();
            return;
        }

        if (instance.previewController) {
            instance.previewController.abort();
        }
        instance.previewController = abortController();
        instance.previewSequence += 1;
        var sequence = instance.previewSequence;

        instance.previewButton.disabled = true;
        instance.previewButton.setAttribute('aria-busy', 'true');
        setPreviewMessage(instance, text('testing', 'Testing…'), false);

        try {
            var preview = await request(
                'preview',
                {
                    mappings: selectedMappings(instance),
                    orderId: orderId
                },
                instance.previewController
            );
            if (sequence !== instance.previewSequence) {
                return;
            }

            var conflicts = Array.isArray(preview.conflicts) ? preview.conflicts : [];
            instance.conflicts = new Set(
                conflicts.map(function (conflict) {
                    return conflict && typeof conflict === 'object'
                        ? String(conflict.field || '')
                        : '';
                }).filter(Boolean)
            );
            instance.previewConflicts = new Set(instance.conflicts);
            updateConflictState(instance);
            if (instance.conflicts.size > 0) {
                instance.advanced.open = true;
            }

            removeStaleCandidateOptions(instance);
            var candidateCount = addCandidateOptions(instance, preview.candidates);
            renderPreview(instance, preview, candidateCount);
        } catch (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            if (sequence !== instance.previewSequence) {
                return;
            }
            setPreviewMessage(
                instance,
                text('error', 'Error') + ': ' + errorMessage(error, text('testError', 'The order could not be tested.')),
                true
            );
        } finally {
            if (sequence === instance.previewSequence) {
                instance.previewButton.disabled = false;
                instance.previewButton.removeAttribute('aria-busy');
            }
        }
    }

    function focusableElements(modal) {
        return Array.prototype.filter.call(
            modal.querySelectorAll('button, [href], input, select, textarea, summary, [tabindex]:not([tabindex="-1"])'),
            function (element) {
                return !element.disabled
                    && !element.hidden
                    && element.getAttribute('aria-hidden') !== 'true'
                    && element.offsetParent !== null;
            }
        );
    }

    function openModal(instance) {
        if (instance.closeTimer) {
            window.clearTimeout(instance.closeTimer);
        }
        instance.lastFocus = document.activeElement;
        instance.modal.style.display = 'flex';
        instance.modal.setAttribute('aria-hidden', 'false');
        instance.trigger.setAttribute('aria-expanded', 'true');
        if ('inert' in HTMLElement.prototype) {
            instance.inertedElements = [];
            Array.prototype.forEach.call(document.body.children, function (element) {
                if (element !== instance.modal && !element.inert) {
                    element.inert = true;
                    instance.inertedElements.push(element);
                }
            });
        }
        window.requestAnimationFrame(function () {
            instance.modal.classList.add('is-open');
            instance.closeButton.focus();
        });
    }

    function closeModal(instance, restoreFocus) {
        instance.modal.classList.remove('is-open');
        instance.modal.setAttribute('aria-hidden', 'true');
        instance.trigger.setAttribute('aria-expanded', 'false');
        instance.inertedElements.forEach(function (element) {
            element.inert = false;
        });
        instance.inertedElements = [];
        if (instance.closeTimer) {
            window.clearTimeout(instance.closeTimer);
        }
        instance.closeTimer = window.setTimeout(function () {
            if (instance.modal.getAttribute('aria-hidden') === 'true') {
                instance.modal.style.display = 'none';
            }
        }, 220);

        if (restoreFocus !== false && document.contains(instance.trigger)) {
            instance.trigger.focus();
        }
    }

    function destroyInstance(instance, removeModal) {
        if (!instance) {
            return;
        }

        instance.trigger.removeEventListener('click', instance.onOpen);
        instance.closeButton.removeEventListener('click', instance.onClose);
        instance.modal.removeEventListener('click', instance.onModalClick);
        document.removeEventListener('keydown', instance.onKeyDown);
        document.removeEventListener('focusin', instance.onFocusIn);
        instance.previewButton.removeEventListener('click', instance.onPreview);
        instance.orderInput.removeEventListener('keydown', instance.onOrderKeyDown);
        instance.orderInput.removeEventListener('input', instance.onOrderInput);
        instance.selects.forEach(function (select) {
            select.removeEventListener('change', instance.onSelectChange);
        });

        if (instance.previewController) {
            instance.previewController.abort();
        }
        if (instance.closeTimer) {
            window.clearTimeout(instance.closeTimer);
        }
        instance.inertedElements.forEach(function (element) {
            element.inert = false;
        });
        instance.inertedElements = [];

        delete instance.trigger.dataset.codelaBuyerDataReady;
        if (removeModal && instance.modal.parentNode) {
            instance.modal.parentNode.removeChild(instance.modal);
        }
        if (runtime.instance === instance) {
            runtime.instance = null;
        }
    }

    function createInstance(trigger, modal) {
        var closeButton = modal.querySelector('#cdl-close-kvkk-buyer-data');
        var page = trigger.closest('.cdl-settings-content')
            || trigger.closest('.codela-settings-content')
            || document;
        var status = page.querySelector('#cdl-kvkk-buyer-data-status')
            || document.getElementById('cdl-kvkk-buyer-data-status');
        var warning = page.querySelector('#cdl-kvkk-buyer-data-warning')
            || document.getElementById('cdl-kvkk-buyer-data-warning');
        var conflictSummary = modal.querySelector('#cdl-kvkk-buyer-data-conflict-summary');
        var saveStatus = modal.querySelector('#cdl-kvkk-buyer-data-save-status');
        var orderInput = modal.querySelector('#cdl-kvkk-buyer-data-order');
        var previewButton = modal.querySelector('#cdl-kvkk-buyer-data-preview');
        var results = modal.querySelector('#cdl-kvkk-buyer-data-results');
        var advanced = modal.querySelector('#cdl-kvkk-buyer-data-advanced');
        var selects = Array.prototype.slice.call(modal.querySelectorAll('[data-buyer-map-select]'));

        if (
            !closeButton
            || !status
            || !warning
            || !conflictSummary
            || !saveStatus
            || !orderInput
            || !previewButton
            || !results
            || !advanced
            || !selects.length
        ) {
            return null;
        }

        var instance = {
            trigger: trigger,
            modal: modal,
            closeButton: closeButton,
            status: status,
            warning: warning,
            conflictSummary: conflictSummary,
            saveStatus: saveStatus,
            orderInput: orderInput,
            previewButton: previewButton,
            results: results,
            advanced: advanced,
            selects: selects,
            selectByField: {},
            conflicts: new Set(),
            previewConflicts: new Set(),
            lastFocus: null,
            closeTimer: null,
            saveInFlight: false,
            pendingMappings: null,
            confirmedMappings: {},
            previewController: null,
            previewSequence: 0,
            mappingRevision: typeof config().revision === 'string' ? config().revision : '',
            inertedElements: []
        };

        selects.forEach(function (select) {
            var field = select.getAttribute('data-buyer-field') || '';
            if (field) {
                instance.selectByField[field] = select;
            }
        });
        instance.confirmedMappings = Object.assign({}, selectedMappings(instance));

        instance.onOpen = function () {
            openModal(instance);
        };
        instance.onClose = function () {
            closeModal(instance, true);
        };
        instance.onModalClick = function (event) {
            if (event.target === modal) {
                closeModal(instance, true);
            }
        };
        instance.onKeyDown = function (event) {
            if (!modal.classList.contains('is-open')) {
                return;
            }
            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal(instance, true);
                return;
            }
            if (event.key !== 'Tab') {
                return;
            }

            var focusable = focusableElements(modal);
            if (!focusable.length) {
                return;
            }
            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        };
        instance.onFocusIn = function (event) {
            if (
                modal.classList.contains('is-open')
                && event.target
                && !modal.contains(event.target)
            ) {
                instance.closeButton.focus();
            }
        };
        instance.onSelectChange = function (event) {
            if (instance.previewController) {
                instance.previewController.abort();
                instance.previewController = null;
            }
            instance.previewSequence += 1;
            instance.previewButton.disabled = false;
            instance.previewButton.removeAttribute('aria-busy');
            var field = event.currentTarget.getAttribute('data-buyer-field') || '';
            if (field && event.currentTarget.value) {
                instance.conflicts.delete(field);
            }
            removeChildren(instance.results);
            instance.results.hidden = true;
            updateMode(instance);
            updateConflictState(instance);
            saveMappings(instance);
        };
        instance.onPreview = function () {
            previewOrder(instance);
        };
        instance.onOrderKeyDown = function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                previewOrder(instance);
            }
        };
        instance.onOrderInput = function () {
            if (instance.previewController) {
                instance.previewController.abort();
                instance.previewController = null;
            }
            instance.previewSequence += 1;
            instance.previewButton.disabled = false;
            instance.previewButton.removeAttribute('aria-busy');
            removeChildren(instance.results);
            instance.results.hidden = true;
        };

        trigger.addEventListener('click', instance.onOpen);
        closeButton.addEventListener('click', instance.onClose);
        modal.addEventListener('click', instance.onModalClick);
        document.addEventListener('keydown', instance.onKeyDown);
        document.addEventListener('focusin', instance.onFocusIn);
        previewButton.addEventListener('click', instance.onPreview);
        orderInput.addEventListener('keydown', instance.onOrderKeyDown);
        orderInput.addEventListener('input', instance.onOrderInput);
        selects.forEach(function (select) {
            select.addEventListener('change', instance.onSelectChange);
        });

        trigger.dataset.codelaBuyerDataReady = '1';
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
        updateMode(instance);
        updateConflictState(instance);

        return instance;
    }

    function findModal(trigger) {
        var page = trigger.closest('.cdl-settings-content')
            || trigger.closest('.codela-settings-content')
            || trigger.parentElement
            || document;
        var modal = page.querySelector
            ? page.querySelector('#cdl-kvkk-buyer-data-modal')
            : null;

        if (!modal && runtime.instance && runtime.instance.trigger === trigger) {
            modal = runtime.instance.modal;
        }
        return modal;
    }

    function boot(candidate) {
        var scope = normalizeContext(candidate);
        var trigger = queryWithin(scope, '#cdl-open-kvkk-buyer-data');

        if (!trigger && scope !== document) {
            if (runtime.instance && !document.contains(runtime.instance.trigger)) {
                destroyInstance(runtime.instance, true);
            }
            return;
        }
        if (!trigger) {
            trigger = document.querySelector('#cdl-open-kvkk-buyer-data');
        }
        if (!trigger) {
            if (runtime.instance && !document.contains(runtime.instance.trigger)) {
                destroyInstance(runtime.instance, true);
            }
            return;
        }

        if (
            runtime.instance
            && runtime.instance.trigger === trigger
            && document.contains(runtime.instance.modal)
        ) {
            return;
        }

        var modal = findModal(trigger);
        if (!modal) {
            return;
        }

        if (runtime.instance) {
            destroyInstance(runtime.instance, runtime.instance.modal !== modal);
        }
        document.querySelectorAll('#cdl-kvkk-buyer-data-modal').forEach(function (candidateModal) {
            if (candidateModal !== modal && candidateModal.parentNode) {
                candidateModal.parentNode.removeChild(candidateModal);
            }
        });

        document.body.appendChild(modal);
        runtime.instance = createInstance(trigger, modal);
    }

    runtime.boot = boot;

    if (!runtime.bound) {
        runtime.bound = true;
        runtime.onDomReady = function () {
            runtime.boot(document);
        };
        runtime.onNativePageInit = function (event) {
            var detail = event && event.detail ? event.detail : null;
            runtime.boot(detail && detail.page ? detail.page : detail);
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', runtime.onDomReady);
        }
        document.addEventListener('codela:page-init', runtime.onNativePageInit);
    }

    if (window.jQuery) {
        window.jQuery(document)
            .off('codela:page-init.codelaKvkkBuyerData')
            .on('codela:page-init.codelaKvkkBuyerData', function (event, page) {
                runtime.boot(page || document);
            });
    }

    if (document.readyState !== 'loading') {
        runtime.boot(document);
    }
}());
