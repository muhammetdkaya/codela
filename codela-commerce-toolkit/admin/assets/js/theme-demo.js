/* Starter catalog: native Codela cards, one shared installer. */
(() => {
  'use strict';
  const cardFor = preset => [...document.querySelectorAll('.cdl-theme-template-card[data-template-preset]')]
    .find(card => card.dataset.templatePreset === preset);
  const updateCard = card => {
    if (!card) return;
    const installed = card.dataset.installed === '1', active = card.dataset.active === '1';
    const badge = card.querySelector('[data-template-state]');
    const choice = card.querySelector('[data-template-choice]');
    const visit = card.querySelector('[data-template-visit]');
    const preview = card.querySelector('[data-template-preview]');
    const refresh = card.querySelector('[data-agency-refresh]');
    card.classList.toggle('is-active', active);
    if (badge) { badge.hidden = !installed; badge.textContent = active ? 'Kullanımda' : 'Kuruldu'; }
    if (choice) { choice.hidden = active; choice.disabled = false; choice.textContent = installed ? 'Uygula' : 'İçeriği yükle'; }
    if (visit) visit.hidden = !active;
    if (preview) preview.hidden = !installed || (active && preview.dataset.newAgencyPreview !== '1');
    if (refresh) refresh.hidden = !installed;
  };
  const syncCatalog = preset => {
    document.querySelectorAll('.cdl-theme-template-card[data-template-preset]').forEach(card => {
      card.dataset.active = card.dataset.templatePreset === preset ? '1' : '0';
      updateCard(card);
    });
    document.querySelectorAll('[data-demo-activate]').forEach(button => {
      if (button.hidden) return;
      const active = button.dataset.preset === preset;
      button.disabled = active;
      button.textContent = active ? 'Kullanımda' : 'Ana sayfa yap';
    });
  };
  const feedback = (message, error = false) => {
    const el = document.querySelector('[data-template-feedback]');
    if (!el) return;
    el.hidden = false;
    el.setAttribute('role', error ? 'alert' : 'status');
    el.textContent = message;
  };
  const openInstaller = preset => {
    const panel = document.querySelector('[data-theme-install-panel]'), card = cardFor(preset);
    if (!panel || !card) return;
    panel.querySelectorAll('[data-installer-preset]').forEach(item => item.hidden = item.dataset.installerPreset !== preset);
    const title = panel.querySelector('[data-theme-install-title]');
    if (title) title.textContent = (card.querySelector('h4')?.textContent || 'Şablon') + ' · İçerik kurulumu';
    panel.hidden = false;
    panel.scrollIntoView({block:'nearest',behavior:'smooth'});
  };
  const activatePreset = async preset => {
    const card = cardFor(preset), button = card?.querySelector('[data-template-choice]'), config = window.codelaThemeDemo;
    if (!card || card.dataset.installed !== '1' || button?.disabled || !config?.url || !config?.nonce) return false;
    if (button) { button.disabled = true; button.textContent = 'Uygulanıyor…'; }
    feedback('Ana sayfa ve menü düzenleniyor…');
    try {
      const body = new URLSearchParams({action:'codela_theme_preset_activate',nonce:config.nonce,preset});
      const response = await fetch(config.url,{method:'POST',credentials:'same-origin',body});
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.data?.message || 'Şablon uygulanamadı.');
      syncCatalog(result.data?.preset || preset);
      feedback(result.data?.message || 'Şablon uygulandı.');
      return true;
    } catch(error) {
      feedback(error?.message || 'İşlem tamamlanamadı.',true);
      return false;
    } finally {
      if (button) { button.disabled = false; updateCard(card); }
    }
  };
  // Existing demo content can be refreshed without reinstalling, deleting
  // products, or replacing a manually edited page.
  document.addEventListener('click', async event => {
    const button = event.target.closest('[data-agency-refresh]');
    if (!button || button.disabled) return;
    const card = button.closest('.cdl-theme-template-card[data-template-preset="agency"]');
    const config = window.codelaThemeDemo;
    if (!card || card.dataset.installed !== '1' || !config?.url || !config?.nonce) return;
    button.disabled = true;
    button.textContent = 'Yenileniyor…';
    feedback('Eski Ajans sayfaları kontrol ediliyor…');
    try {
      const body = new URLSearchParams({action:'codela_theme_agency_refresh',nonce:config.nonce});
      const response = await fetch(config.url,{method:'POST',credentials:'same-origin',body});
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.data?.message || 'Ajans sayfaları yenilenemedi.');
      const data = result.data || {};
      const preview = card.querySelector('[data-template-preview]');
      if (preview && data.preview) {
        preview.href = data.preview;
        preview.dataset.newAgencyPreview = '1';
        preview.textContent = 'Yeni Ajans’ı gör';
        preview.hidden = false;
      }
      const preserved = [...(data.preserved || []),...(data.skipped || [])];
      feedback((data.message || 'Ajans düzeni güncel.') +
        (preserved.length ? ' Korunanlar: ' + preserved.join('; ') : ''));
    } catch(error) {
      feedback(error?.message || 'Ajans sayfaları yenilenemedi.', true);
    } finally {
      button.disabled = false;
      button.textContent = 'Düzeni yenile';
    }
  });

  document.addEventListener('click',event => {
    if (event.target.closest('[data-theme-install-close]')) {
      const panel = document.querySelector('[data-theme-install-panel]');
      if (panel) panel.hidden = true;
      return;
    }
    const button = event.target.closest('[data-template-choice]');
    if (!button) return;
    const card = button.closest('.cdl-theme-template-card');
    if (!card) return;
    if (card.dataset.installed === '1') activatePreset(card.dataset.templatePreset);
    else openInstaller(card.dataset.templatePreset);
  });
  const init = () => {
    document.querySelectorAll('[data-demo-action]').forEach(root => {
      if (root.dataset.initialized) return;
      const start = root.querySelector('[data-demo-start]');
      const pause = root.querySelector('[data-demo-pause]');
      const status = root.querySelector('[role="status"]');
      const progress = root.querySelector('progress');
      const view = root.querySelector('[data-demo-view]');
      const activate = root.querySelector('[data-demo-activate]');
      const preset = activate?.dataset.preset || root.closest('[data-installer-preset]')?.dataset.installerPreset;
      if (!start || !pause || !status || !progress || !view || !preset) return;
      root.dataset.initialized = '1';
      let state;
      try { state = JSON.parse(root.dataset.state); }
      catch { status.textContent = 'Kurulum bilgileri okunamadı.'; return; }
      let running = false, stop = false;
      const render = data => {
        state = data;
        progress.max = data.total;
        progress.value = data.completed;
        status.textContent = data.error || data.message || 'Kuruluma hazır.';
        start.textContent = data.done ? 'Yüklendi' : (data.started ? 'Devam et' : 'İçeriği yükle');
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
        const card = cardFor(preset);
        if (card && data.done) {
          card.dataset.installed = '1';
          card.dataset.active = data.active ? '1' : '0';
          const preview = card.querySelector('[data-template-preview]');
          if (preview && data.home) preview.href = data.home;
          updateCard(card);
        }
        if (data.active) syncCatalog(preset);
      };
      pause.addEventListener('click',() => {
        stop = true; pause.disabled = true; pause.textContent = 'Duraklatılıyor…';
      });
      start.addEventListener('click',async () => {
        if (running || state.done) return;
        running = true; stop = false;
        start.disabled = true; pause.hidden = false; pause.disabled = false; pause.textContent = 'Duraklat';
        const configure = root.querySelector('[data-demo-configure]')?.checked ? '1' : '0';
        try {
          do {
            status.textContent = state.message || 'Yükleniyor…';
            const body = new URLSearchParams({action:root.dataset.demoAction,nonce:codelaThemeDemo.nonce,configure});
            const response = await fetch(codelaThemeDemo.url,{method:'POST',credentials:'same-origin',body});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.data?.message || 'Kurulum tamamlanamadı.');
            render(result.data);
            if (state.error) break;
          } while (!state.done && !stop && root.isConnected);
        } catch(error) { status.textContent = error?.message || 'Bağlantı kesildi. Yeniden deneyin.'; }
        finally {
          running = false; pause.hidden = true;
          start.disabled = !!state.done; start.hidden = !!state.done;
          start.textContent = state.done ? 'Yüklendi' : 'Devam et';
        }
      });
      activate?.addEventListener('click',async () => {
        if (running || !state.done || activate.disabled) return;
        const ok = await activatePreset(preset);
        if (ok) { state.active = true; status.textContent = 'Ana sayfa ve menü güncellendi.'; }
      });
    });
  };
  init();
  if (window.jQuery) window.jQuery(document).on('codela:page-init codela:view-loaded',init);
})();
