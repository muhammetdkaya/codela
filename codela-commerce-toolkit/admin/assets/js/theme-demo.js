/* Native, resumable demo installers with explicit visual preset activation. */
(() => {
    'use strict';

    const syncCatalog = preset => {
        document.querySelectorAll('[data-template-preset]').forEach(card => {
            const selected = card.dataset.templatePreset === preset;
            card.classList.toggle('is-active', selected);
            const badge = card.querySelector('[data-template-state]');
            const button = card.querySelector('[data-demo-activate]');
            if (badge && !badge.hidden) badge.textContent = selected ? 'Kullanımda' : 'Kuruldu';
            if (button && !button.hidden) {
                button.disabled = selected;
                button.textContent = selected ? 'Kullanımda' : 'Ana sayfa yap';
            }
        });
    };

    const init = () => {
        document.querySelectorAll('[data-demo-action]').forEach(root => {
            if (root.dataset.initialized) return;
            const start = root.querySelector('[data-demo-start]');
            const pause = root.querySelector('[data-demo-pause]');
            const status = root.querySelector('[role="status"]');
            const progress = root.querySelector('progress');
            const view = root.querySelector('[data-demo-view]');
            const activate = root.querySelector('[data-demo-activate]');
            if (!start || !pause || !status || !progress || !view) return;
            root.dataset.initialized = '1';

            let state;
            try { state = JSON.parse(root.dataset.state); }
            catch { status.textContent = 'Şablonun kayıtlı bilgileri okunamadı.'; return; }
            let running = false, stop = false;

            const render = data => {
                state = data;
                progress.max = data.total;
                progress.value = data.completed;
                status.textContent = data.error || data.message || 'Kuruluma hazır.';
                start.textContent = data.done ? 'Demo yüklendi' : (data.started ? 'Kaldığı yerden devam et' : 'Demoyu yükle');
                start.disabled = !!data.done || running;
                start.hidden = !!data.done;
                if (data.done && data.home) { view.href = data.home; view.hidden = false; }
                if (data.started) {
                    const option = root.querySelector('.cdl-demo-options');
                    if (option) option.hidden = true;
                }
                if (activate) {
                    activate.hidden = !data.done;
                    activate.disabled = !!data.active;
                    activate.textContent = data.active ? 'Kullanımda' : 'Ana sayfa yap';
                }
                const badge = root.closest('[data-template-preset]')?.querySelector('[data-template-state]');
                if (badge) {
                    badge.hidden = !data.done;
                    if (data.done) badge.textContent = data.active ? 'Kullanımda' : 'Kuruldu';
                }
                if (data.active && activate) syncCatalog(activate.dataset.preset);
            };

            pause.addEventListener('click', () => {
                stop = true;
                pause.disabled = true;
                pause.textContent = 'Duraklatılıyor…';
            });
            start.addEventListener('click', async () => {
                if (running || state.done) return;
                running = true; stop = false;
                start.disabled = true;
                pause.hidden = false; pause.disabled = false; pause.textContent = 'Duraklat';
                const configure = root.querySelector('[data-demo-configure]')?.checked ? '1' : '0';
                try {
                    do {
                        status.textContent = state.message || 'Kurulum başlatılıyor…';
                        const body = new URLSearchParams({
                            action: root.dataset.demoAction,
                            nonce: codelaThemeDemo.nonce,
                            configure
                        });
                        const response = await fetch(codelaThemeDemo.url, {
                            method: 'POST', credentials: 'same-origin', body
                        });
                        const result = await response.json();
                        if (!response.ok || !result.success) {
                            throw new Error(result.data?.message || 'İstek tamamlanamadı. Yeniden deneyin.');
                        }
                        render(result.data);
                        if (state.error) break;
                    } while (!state.done && !stop && root.isConnected);
                } catch (error) {
                    status.textContent = error.message || 'Bağlantı kesildi. Yeniden deneyin.';
                } finally {
                    running = false;
                    pause.hidden = true;
                    start.disabled = !!state.done;
                    start.hidden = !!state.done;
                    start.textContent = state.done ? 'Demo yüklendi' : 'Kaldığı yerden devam et';
                }
            });

            activate?.addEventListener('click', async () => {
                if (running || !state.done || activate.disabled) return;
                const config = window.codelaThemeDemo;
                if (!config?.url || !config?.nonce) return;
                activate.disabled = true;
                status.textContent = 'Ana sayfa ve menü atanıyor…';
                try {
                    const body = new URLSearchParams({
                        action: 'codela_theme_preset_activate',
                        nonce: config.nonce,
                        preset: activate.dataset.preset
                    });
                    const response = await fetch(config.url, {
                        method: 'POST', credentials: 'same-origin', body
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        throw new Error(result.data?.message || 'Şablon etkinleştirilemedi.');
                    }
                    state.active = true;
                    status.textContent = result.data.message;
                    syncCatalog(result.data.preset);
                } catch (error) {
                    activate.disabled = false;
                    status.textContent = error.message || 'Bağlantı kesildi. Yeniden deneyin.';
                }
            });
        });
    };
    init();
    window.jQuery(document).on('codela:page-init codela:view-loaded', init);
})();
