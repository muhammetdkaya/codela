/* One user-started request at a time; durable progress belongs to WordPress. */
(() => {
    'use strict';
    const init = () => {
    document.querySelectorAll('[data-demo-action]').forEach(root => {
    if (root.dataset.initialized) return;
    root.dataset.initialized = '1';
    const start = root.querySelector('[data-demo-start]'), pause = root.querySelector('[data-demo-pause]');
    const status = root.querySelector('[role="status"]'), progress = root.querySelector('progress'), view = root.querySelector('[data-demo-view]');
    let running = false, stop = false, state = JSON.parse(root.dataset.state);
    const render = data => {
        state = data; progress.max = data.total; progress.value = data.completed;
        status.textContent = data.error || data.message;
        start.textContent = data.done ? 'Demo yüklendi' : 'Kaldığı yerden devam et';
        start.disabled = data.done || running;
        if (data.done && data.home) { view.href = data.home; view.hidden = false; }
        if (data.started) { const option = root.querySelector('.cdl-demo-options'); if (option) option.hidden = true; }
    };
    pause.addEventListener('click', () => { stop = true; pause.disabled = true; pause.textContent = 'Duraklatılıyor…'; });
    start.addEventListener('click', async () => {
        if (running || state.done) return;
        running = true; stop = false; start.disabled = true; pause.hidden = false; pause.disabled = false; pause.textContent = 'Duraklat';
        const configure = root.querySelector('[data-demo-configure]')?.checked ? '1' : '0';
        try {
            do {
                status.textContent = state.message || 'Kurulum başlatılıyor…';
                const body = new URLSearchParams({action: root.dataset.demoAction, nonce: codelaThemeDemo.nonce, configure});
                const response = await fetch(codelaThemeDemo.url, {method: 'POST', credentials: 'same-origin', body});
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.data?.message || 'İstek tamamlanamadı. Sayfayı yenileyip devam edin.');
                render(result.data);
                if (state.error) break;
            } while (!state.done && !stop && root.isConnected);
        } catch (error) { status.textContent = error.message || 'Bağlantı kesildi. Yeniden deneyerek devam edebilirsiniz.'; }
        finally { running = false; pause.hidden = true; start.disabled = state.done; start.textContent = state.done ? 'Demo yüklendi' : 'Kaldığı yerden devam et'; }
    });
    });
    };
    init();
    window.jQuery(document).on('codela:page-init codela:view-loaded', init);
})();

