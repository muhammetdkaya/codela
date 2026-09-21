(function () {
    'use strict';

    var runtimeKey = '__codelaKvkkLegacyScanRuntime';
    var runtime = window[runtimeKey] || {
        bound: false,
        instance: null,
        generation: 0,
        boot: null
    };
    window[runtimeKey] = runtime;

    function destroyLegacyScanInstance(instance) {
        if (instance && typeof instance.destroy === 'function') {
            instance.destroy();
        }
    }

    function initLegacyScan() {
        var config = window.codelaKvkkLegacyScan || null;
        var root = document.getElementById('cdl-kvkk-legacy-scan');
        var startButton = document.getElementById('cdl-kvkk-legacy-scan-start');
        var feedback = document.getElementById('cdl-kvkk-legacy-scan-feedback');
        var summary = document.getElementById('cdl-kvkk-legacy-scan-summary');
        var importForm = document.getElementById('cdl-kvkk-legacy-import-form');
        var modal = document.getElementById('cdl-kvkk-legacy-scan-modal');
        var reviewPanel = document.getElementById('cdl-kvkk-legacy-review');

        if (!config || !root || !startButton || !modal) {
            destroyLegacyScanInstance(runtime.instance);
            return;
        }

        if (
            runtime.instance
            && !runtime.instance.destroyed
            && runtime.instance.root === root
            && runtime.instance.startButton === startButton
            && runtime.instance.modal === modal
        ) {
            return;
        }

        destroyLegacyScanInstance(runtime.instance);
        createLegacyScanInstance(config, {
            root: root,
            startButton: startButton,
            feedback: feedback,
            summary: summary,
            importForm: importForm,
            modal: modal,
            reviewPanel: reviewPanel
        });
    }

    function createLegacyScanInstance(config, elements) {
        var root = elements.root;
        var startButton = elements.startButton;
        var feedback = elements.feedback;
        var summary = elements.summary;
        var importForm = elements.importForm;
        var modal = elements.modal;
        var reviewPanel = elements.reviewPanel;
        var currentState = config && config.initial ? config.initial : {};
        var polling = false;
        var starting = false;
        var closeButtons = Array.prototype.slice.call(
            modal.querySelectorAll('[data-scan-modal-close], [data-scan-modal-secondary]')
        );
        var primaryButton = modal.querySelector('[data-scan-modal-primary]');
        var instance = {
            config: config,
            root: root,
            startButton: startButton,
            modal: modal,
            generation: runtime.generation + 1,
            destroyed: false,
            controllers: [],
            waits: [],
            modalCloseTimer: 0,
            openFrame: 0,
            destroy: null
        };

        runtime.generation = instance.generation;
        runtime.instance = instance;
        startButton.dataset.codelaReady = '1';

        function isActive() {
            return !instance.destroyed
                && runtime.instance === instance
                && runtime.generation === instance.generation
                && document.documentElement.contains(root);
        }

        function number(value) {
            var parsed = parseInt(value, 10);
            return isFinite(parsed) && parsed > 0 ? parsed : 0;
        }

        function replaceNumbers(template, first, second) {
            return String(template || '')
                .replace('%1$d', String(first))
                .replace('%2$d', String(second))
                .replace('%d', String(first));
        }

        function wait(milliseconds) {
            return new Promise(function (resolve) {
                if (!isActive()) {
                    resolve(false);
                    return;
                }

                var entry = {
                    id: 0,
                    resolve: resolve
                };
                entry.id = window.setTimeout(function () {
                    var index = instance.waits.indexOf(entry);
                    if (index !== -1) {
                        instance.waits.splice(index, 1);
                    }
                    resolve(isActive());
                }, milliseconds);
                instance.waits.push(entry);
            });
        }

        function setFeedback(message, isError) {
            if (!isActive() || !feedback) return;
            feedback.textContent = String(message || '');
            feedback.hidden = !message;
            feedback.classList.toggle('is-error', !!isError);
        }

        function openModal() {
            if (!isActive()) return;
            window.clearTimeout(instance.modalCloseTimer);
            if (instance.openFrame) {
                window.cancelAnimationFrame(instance.openFrame);
            }
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            instance.openFrame = window.requestAnimationFrame(function () {
                instance.openFrame = 0;
                if (isActive()) {
                    modal.classList.add('is-open');
                }
            });
        }

        function closeModal() {
            if (!isActive()) return;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            window.clearTimeout(instance.modalCloseTimer);
            instance.modalCloseTimer = window.setTimeout(function () {
                instance.modalCloseTimer = 0;
                if (isActive() && !modal.classList.contains('is-open')) {
                    modal.style.display = 'none';
                }
            }, 260);
        }

        function resetReviewView() {
            if (!isActive()) return;
            var body = modal.querySelector('.cdl-kvkk-scan-modal__body');
            modal.classList.remove('is-reviewing');
            if (body) body.scrollTop = 0;
        }

        function showReviewResults() {
            if (!isActive()) return;
            render(currentState);
            if (!reviewPanel || reviewPanel.hidden) return;

            var primary = modal.querySelector('[data-scan-modal-primary]');
            modal.classList.add('is-reviewing');
            modal.querySelector('[data-scan-modal-title]').textContent =
                config.strings.reviewResults;
            modal.querySelector('[data-scan-modal-copy]').textContent =
                config.strings.completeNote;
            primary.textContent = config.strings.scanAgainButton;
            primary.dataset.action = 'rescan';
            primary.hidden = false;

            var body = modal.querySelector('.cdl-kvkk-scan-modal__body');
            var reviewTop = body
                ? body.scrollTop +
                    reviewPanel.getBoundingClientRect().top -
                    body.getBoundingClientRect().top -
                    12
                : 0;
            if (body && typeof body.scrollTo === 'function') {
                body.scrollTo({
                    top: Math.max(0, reviewTop),
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                        ? 'auto'
                        : 'smooth'
                });
            }
            if (!body) reviewPanel.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                    ? 'auto'
                    : 'smooth',
                block: 'start'
            });
            if (typeof reviewPanel.focus === 'function') {
                reviewPanel.focus({ preventScroll: true });
            }
        }

        function renderModal(state) {
            if (!isActive()) return;
            state = state || {};
            var status = String(state.status || 'idle');
            var candidateOrders = number(state.candidate_orders);
            var ordersScanned = Math.min(candidateOrders, number(state.orders_scanned));
            var progress = Math.max(0, Math.min(100, number(state.progress)));
            var stats = state.stats || {};
            var title = config.strings.modalRunningTitle;
            var copy = config.strings.modalRunningCopy;
            var visualLabel = candidateOrders > 0
                ? config.strings.visualRunning
                : config.strings.visualPreparing;
            var progressText = candidateOrders > 0
                ? replaceNumbers(config.strings.progress, ordersScanned, candidateOrders)
                : config.strings.preparingProgress;
            var note = config.strings.backgroundNote;
            var errorMessage = state.last_error && state.last_error.message
                ? String(state.last_error.message)
                : '';
            var primary = modal.querySelector('[data-scan-modal-primary]');
            var secondary = modal.querySelector('[data-scan-modal-secondary]');

            if (status === 'complete' && candidateOrders > 0) {
                title = config.strings.modalCompleteTitle;
                copy = config.strings.modalCompleteCopy;
                visualLabel = config.strings.visualComplete;
                note = config.strings.completeNote;
                progress = 100;
            } else if (status === 'complete') {
                title = config.strings.modalEmptyTitle;
                copy = config.strings.modalEmptyCopy;
                visualLabel = config.strings.visualComplete;
                note = config.strings.emptyNote;
                progress = 100;
            } else if (status === 'failed') {
                title = config.strings.modalFailedTitle;
                copy = errorMessage || config.strings.modalFailedCopy;
                visualLabel = config.strings.visualFailed;
            }

            modal.dataset.status = status;
            modal.querySelector('[data-scan-visual-state]').setAttribute(
                'data-scan-visual-state',
                status
            );
            modal.querySelector('[data-scan-modal-title]').textContent = title;
            modal.querySelector('[data-scan-modal-copy]').textContent = copy;
            modal.querySelector('[data-scan-visual-label]').textContent = visualLabel;
            modal.querySelector('[data-scan-modal-progress-text]').textContent = progressText;
            modal.querySelector('[data-scan-modal-percentage]').textContent =
                String(progress) + '%';
            modal.querySelector('[data-scan-modal-note]').textContent = note;

            var modalProgress = modal.querySelector('[data-scan-modal-progress]');
            modalProgress.setAttribute('aria-valuenow', String(progress));
            modal.querySelector('[data-scan-modal-progress-bar]').style.width =
                String(progress) + '%';

            Array.prototype.forEach.call(
                modal.querySelectorAll('[data-scan-modal-stat]'),
                function (element) {
                    var key = element.getAttribute('data-scan-modal-stat');
                    element.textContent = String(
                        key === 'orders_scanned' ? ordersScanned : number(stats[key])
                    );
                }
            );

            secondary.textContent = status === 'running'
                ? config.strings.continueBackground
                : config.strings.closeButton;
            primary.hidden = status !== 'failed' &&
                !(status === 'complete' && candidateOrders > 0);
            if (status === 'failed') {
                primary.textContent = config.strings.tryAgain;
                primary.dataset.action = 'retry';
            } else {
                primary.textContent = config.strings.reviewResults;
                primary.dataset.action = 'review';
            }
        }

        function render(state) {
            if (!isActive()) return;
            state = state || {};
            currentState = state;

            var status = String(state.status || 'idle');
            var candidateOrders = number(state.candidate_orders);
            var ordersScanned = Math.min(candidateOrders, number(state.orders_scanned));
            var progress = Math.max(0, Math.min(100, number(state.progress)));
            var title = config.strings.idleTitle;
            var copy = config.strings.idleCopy;
            var errorMessage = state.last_error && state.last_error.message
                ? String(state.last_error.message)
                : '';

            if (status === 'running') {
                title = config.strings.runningTitle;
                copy = config.strings.runningCopy;
            } else if (status === 'complete' && candidateOrders > 0) {
                title = config.strings.completeTitle;
                copy = config.strings.completeCopy;
            } else if (status === 'complete') {
                title = config.strings.emptyTitle;
                copy = config.strings.emptyCopy;
            } else if (status === 'failed') {
                title = config.strings.failedTitle;
                copy = errorMessage || config.strings.failedCopy;
            }

            root.dataset.status = status;
            root.querySelector('[data-scan-title]').textContent = title;
            root.querySelector('[data-scan-copy]').textContent = copy;
            startButton.querySelector('[data-scan-button-label]').textContent =
                status === 'running'
                    ? config.strings.viewScanButton
                    : (status === 'complete' && candidateOrders > 0
                        ? config.strings.reviewResults
                        : (status === 'idle'
                            ? config.strings.scanButton
                            : config.strings.scanAgainButton));
            startButton.disabled = starting;

            var progressWrap = root.querySelector('[data-scan-progress-wrap]');
            var progressTrack = root.querySelector('[role="progressbar"]');
            var progressBar = root.querySelector('[data-scan-progress-bar]');
            var progressText = root.querySelector('[data-scan-progress-text]');
            var results = root.querySelector('[data-scan-results]');

            progressWrap.hidden = status === 'idle';
            progressTrack.setAttribute('aria-valuenow', String(progress));
            progressBar.style.width = String(progress) + '%';
            progressText.textContent = candidateOrders > 0
                ? replaceNumbers(config.strings.progress, ordersScanned, candidateOrders)
                : config.strings.preparingProgress;
            results.hidden = status !== 'complete';

            var stats = state.stats || {};
            Array.prototype.forEach.call(
                root.querySelectorAll('[data-scan-stat]'),
                function (element) {
                    var key = element.getAttribute('data-scan-stat');
                    element.textContent = String(
                        key === 'candidate_orders' ? candidateOrders : number(stats[key])
                    );
                }
            );

            if (summary) {
                summary.hidden = status !== 'complete' || candidateOrders < 1;
                var summaryCount = summary.querySelector('[data-scan-summary-count]');
                if (summaryCount) {
                    summaryCount.textContent = replaceNumbers(
                        config.strings.summary,
                        candidateOrders,
                        0
                    );
                }
            }
            if (importForm) {
                importForm.hidden = status !== 'complete' || candidateOrders < 1;
            }
            if (reviewPanel) {
                reviewPanel.hidden = status !== 'complete' || candidateOrders < 1;
            }
            if (importForm) {
                var detectedSlots = Array.isArray(state.slots)
                    ? state.slots.map(String)
                    : [];
                Array.prototype.forEach.call(
                    importForm.querySelectorAll('[data-legacy-slot]'),
                    function (row) {
                        var slot = String(row.getAttribute('data-legacy-slot') || '');
                        var select = row.querySelector('select');
                        var detected = detectedSlots.indexOf(slot) !== -1;

                        row.hidden = status === 'complete' &&
                            candidateOrders > 0 &&
                            !detected;
                        if (!select) return;

                        select.required = detected;
                        if (!detected) {
                            select.value = 'skip';
                            select.dataset.autoSkip = '1';
                        } else if (select.dataset.autoSkip === '1') {
                            select.value = '';
                            delete select.dataset.autoSkip;
                        }
                    }
                );
            }
            if (status !== 'complete' || candidateOrders < 1) {
                resetReviewView();
            }

            var titles = state.titles || {};
            ['first', 'second'].forEach(function (slot) {
                var field = importForm
                    ? importForm.querySelector('[data-legacy-title="' + slot + '"]')
                    : null;
                if (field) {
                    field.textContent = String(
                        titles[slot] || config.strings.unknownTitle
                    );
                }
            });

            renderModal(state);
        }

        async function request(action, timeoutMilliseconds) {
            if (!isActive()) {
                var inactiveError = new Error('Codela legacy scan view is no longer active.');
                inactiveError.name = 'AbortError';
                throw inactiveError;
            }

            var body = new FormData();
            var controller = typeof AbortController !== 'undefined'
                ? new AbortController()
                : null;
            var timeout = window.setTimeout(function () {
                if (controller) controller.abort();
            }, number(timeoutMilliseconds) || 15000);

            body.append('action', action);
            body.append('nonce', config.nonce);
            if (controller) {
                instance.controllers.push(controller);
            }

            try {
                var response = await fetch(config.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: body,
                    signal: controller ? controller.signal : undefined
                });
                if (!isActive()) {
                    var responseInactiveError = new Error(
                        'Codela legacy scan view is no longer active.'
                    );
                    responseInactiveError.name = 'AbortError';
                    throw responseInactiveError;
                }
                var raw = await response.text();
                if (!isActive()) {
                    var bodyInactiveError = new Error(
                        'Codela legacy scan view is no longer active.'
                    );
                    bodyInactiveError.name = 'AbortError';
                    throw bodyInactiveError;
                }
                var payload = null;
                try {
                    payload = JSON.parse(raw);
                } catch (ignore) {
                    throw new Error(config.strings.invalidResponse);
                }
                if (!response.ok || !payload || !payload.success) {
                    throw new Error(
                        payload && payload.data && payload.data.message
                            ? payload.data.message
                            : config.strings.requestFailed
                    );
                }
                return payload.data || {};
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    if (!isActive()) {
                        throw error;
                    }
                    throw new Error(config.strings.timeout);
                }
                throw error;
            } finally {
                window.clearTimeout(timeout);
                if (controller) {
                    var controllerIndex = instance.controllers.indexOf(controller);
                    if (controllerIndex !== -1) {
                        instance.controllers.splice(controllerIndex, 1);
                    }
                }
            }
        }

        async function pollScan() {
            var failures = 0;
            if (
                !isActive()
                || polling
                || String(currentState.status || '') !== 'running'
            ) {
                return;
            }
            polling = true;

            try {
                while (
                    isActive()
                    && String(currentState.status || '') === 'running'
                ) {
                    if (!await wait(350)) break;
                    try {
                        var state = await request(
                            'codela_kvkk_legacy_scan_step',
                            30000
                        );
                        if (!isActive()) break;
                        failures = 0;
                        setFeedback('', false);
                        render(state);
                    } catch (error) {
                        if (!isActive() || (error && error.name === 'AbortError')) {
                            break;
                        }
                        failures += 1;
                        try {
                            var recoveredState = await request(
                                'codela_kvkk_legacy_scan_status'
                            );
                            if (!isActive()) break;
                            render(recoveredState);
                            if (String(recoveredState.status || '') !== 'running') {
                                setFeedback('', false);
                                break;
                            }
                        } catch (ignore) {
                            // Keep the original step error for the feedback.
                        }
                        setFeedback(
                            error && error.message
                                ? error.message
                                : config.strings.requestFailed,
                            true
                        );
                        if (failures >= 3) break;
                        if (!await wait(1600)) break;
                    }
                }
            } finally {
                polling = false;
            }
        }

        async function startNewScan() {
            if (!isActive() || starting) return;
            starting = true;
            resetReviewView();
            openModal();
            render({
                status: 'running',
                candidate_orders: 0,
                orders_scanned: 0,
                progress: 0,
                stats: {},
                titles: {},
                last_error: {}
            });
            startButton.disabled = true;
            startButton.querySelector('[data-scan-button-label]').textContent =
                config.strings.starting;
            setFeedback('', false);

            try {
                var state = await request('codela_kvkk_legacy_scan_start');
                if (!isActive()) return;
                render(state);
                pollScan();
            } catch (error) {
                if (!isActive() || (error && error.name === 'AbortError')) {
                    return;
                }
                var message = error && error.message
                    ? error.message
                    : config.strings.requestFailed;

                // A broken response does not necessarily mean the background
                // job failed. Ask for its status once before presenting retry.
                try {
                    var recoveredState = await request('codela_kvkk_legacy_scan_status');
                    if (!isActive()) return;
                    if (String(recoveredState.status || '') === 'running') {
                        render(recoveredState);
                        pollScan();
                        return;
                    }
                } catch (ignore) {
                    // Render the original, more useful request error below.
                }

                setFeedback(message, true);
                render({
                    status: 'failed',
                    candidate_orders: 0,
                    orders_scanned: 0,
                    progress: 0,
                    stats: {},
                    titles: {},
                    last_error: { message: message }
                });
            } finally {
                starting = false;
                if (isActive()) {
                    startButton.disabled = false;
                }
            }
        }

        function onStartButtonClick() {
            if (!isActive()) return;
            var status = String(currentState.status || '');
            if (status === 'running') {
                openModal();
                pollScan();
                return;
            }
            if (status === 'complete' && number(currentState.candidate_orders) > 0) {
                openModal();
                showReviewResults();
                return;
            }
            startNewScan();
        }

        function onModalClick(event) {
            if (event.target === modal) closeModal();
        }

        function onPrimaryClick(event) {
            if (!isActive()) return;
            if (event.currentTarget.dataset.action === 'retry') {
                startNewScan();
                return;
            }
            if (event.currentTarget.dataset.action === 'rescan') {
                startNewScan();
                return;
            }
            showReviewResults();
        }

        function onModalKeydown(event) {
            if (event.key === 'Escape' && modal.classList.contains('is-open')) {
                closeModal();
            }
        }

        instance.destroy = function () {
            if (instance.destroyed) return;
            instance.destroyed = true;
            polling = false;
            starting = false;

            startButton.removeEventListener('click', onStartButtonClick);
            closeButtons.forEach(function (button) {
                button.removeEventListener('click', closeModal);
            });
            modal.removeEventListener('click', onModalClick);
            modal.removeEventListener('keydown', onModalKeydown);
            if (primaryButton) {
                primaryButton.removeEventListener('click', onPrimaryClick);
            }

            instance.controllers.splice(0).forEach(function (controller) {
                try {
                    controller.abort();
                } catch (ignore) {
                    // The request has already completed.
                }
            });
            instance.waits.splice(0).forEach(function (entry) {
                window.clearTimeout(entry.id);
                entry.resolve(false);
            });
            window.clearTimeout(instance.modalCloseTimer);
            instance.modalCloseTimer = 0;
            if (
                instance.openFrame
                && typeof window.cancelAnimationFrame === 'function'
            ) {
                window.cancelAnimationFrame(instance.openFrame);
            }
            instance.openFrame = 0;

            delete startButton.dataset.codelaReady;
            if (runtime.instance === instance) {
                runtime.instance = null;
            }
        };

        startButton.addEventListener('click', onStartButtonClick);
        closeButtons.forEach(function (button) {
            button.addEventListener('click', closeModal);
        });
        modal.addEventListener('click', onModalClick);
        modal.addEventListener('keydown', onModalKeydown);
        if (primaryButton) {
            primaryButton.addEventListener('click', onPrimaryClick);
        }

        render(currentState);
        if (String(currentState.status || '') === 'running') {
            pollScan();
        }
    }

    runtime.boot = initLegacyScan;

    if (!runtime.bound) {
        runtime.bound = true;
        runtime.onDomReady = function () {
            runtime.boot();
        };
        runtime.onNativePageInit = function () {
            runtime.boot();
        };

        if (document.readyState === 'loading') {
            document.addEventListener(
                'DOMContentLoaded',
                runtime.onDomReady,
                { once: true }
            );
        }
        document.addEventListener(
            'codela:page-init',
            runtime.onNativePageInit
        );

        if (window.jQuery) {
            runtime.onJqueryPageInit = function () {
                runtime.boot();
            };
            window.jQuery(document)
                .off('codela:page-init.codelaKvkkLegacyScan')
                .on(
                    'codela:page-init.codelaKvkkLegacyScan',
                    runtime.onJqueryPageInit
                );
        }
    }

    if (document.readyState !== 'loading') {
        runtime.boot();
    }
}());
