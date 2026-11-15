/* Declarative theme rows: native media picker, bounded lists and accessible sorting. */
(() => {
  const sync = root => {
    const rows = [...root.querySelector('[data-rows]').children];
    rows.forEach((row, index) => {
      const old = row.querySelector('[data-row-id]').name;
      const oldPrefix = old.slice(0, old.lastIndexOf('[_id]'));
      const prefix = `${root.dataset.name}[${index}]`;
      row.querySelectorAll('[name]').forEach(input => input.name = prefix + input.name.slice(oldPrefix.length));
      row.querySelector('[data-row-number]').textContent = `${index + 1}`;
      row.querySelector('[data-up]').disabled = index === 0;
      row.querySelector('[data-down]').disabled = index === rows.length - 1;
      if (!row.querySelector('[data-row-id]').value) row.querySelector('[data-row-id]').value = crypto.randomUUID();
    });
    root.querySelector('[data-add]').disabled = rows.length >= Number(root.dataset.max);
    root.querySelector('[data-row-status]').textContent = `${rows.length} satır`;
  };
  const init = () => document.querySelectorAll('.cdl-theme-repeater').forEach(root => {
    if (root.dataset.initialized) return;
    root.dataset.initialized = '1';
    let serial = 0, dragging;
    sync(root);
    root.addEventListener('click', event => {
      const button = event.target.closest('button'); if (!button) return;
      const row = button.closest('.cdl-theme-row');
      if (button.hasAttribute('data-add')) {
        if (root.querySelector('[data-rows]').children.length >= Number(root.dataset.max)) return;
        const fragment = root.querySelector('template').content.cloneNode(true);
        const token = `new-${++serial}`;
        fragment.querySelectorAll('[id],[for],[name],[aria-describedby]').forEach(el => ['id','for','name','aria-describedby'].forEach(attr => {
          if (el.hasAttribute(attr)) el.setAttribute(attr, el.getAttribute(attr).replaceAll('__INDEX__', token));
        }));
        root.querySelector('[data-rows]').appendChild(fragment);
        root.querySelector('[data-rows]').lastElementChild.querySelector('input:not([type=hidden]),select,textarea')?.focus();
      } else if (button.hasAttribute('data-remove')) {
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove(); (next?.querySelector('[data-remove]') || root.querySelector('[data-add]')).focus();
      } else if (button.hasAttribute('data-up') && row.previousElementSibling) row.previousElementSibling.before(row);
      else if (button.hasAttribute('data-down') && row.nextElementSibling) row.nextElementSibling.after(row);
      sync(root);
      if (button.hasAttribute('data-up') || button.hasAttribute('data-down')) row.querySelector('[data-drag]').focus();
    });
    root.addEventListener('dragstart', event => {
      if (!event.target.closest('[data-drag]')) { event.preventDefault(); return; }
      dragging = event.target.closest('.cdl-theme-row'); event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', 'theme-row');
    });
    root.addEventListener('dragover', event => { if (dragging) { event.preventDefault(); event.dataTransfer.dropEffect = 'move'; } });
    root.addEventListener('drop', event => {
      if (!dragging) return; event.preventDefault(); const target = event.target.closest('.cdl-theme-row');
      if (target && target !== dragging) target.getBoundingClientRect().top + target.offsetHeight / 2 < event.clientY ? target.after(dragging) : target.before(dragging);
      sync(root); dragging = null;
    });
    root.addEventListener('dragend', () => dragging = null);
  });
  // Secondary workflows stay collapsed, except when deep-linked from Codela.
  const revealAnchor = () => {
    if (!window.location.hash) return;
    const anchor = document.getElementById(decodeURIComponent(window.location.hash.slice(1)));
    const disclosure = anchor?.closest('.cdl-theme-extra');
    if (disclosure) disclosure.open = true;
  };
  init();
  revealAnchor();
  window.addEventListener('hashchange', revealAnchor);
  window.jQuery(document).on('codela:page-init codela:view-loaded', () => { init(); revealAnchor(); });

  // The existing protected POST forms remain the no-JS fallback. With JS the
  // expensive WordPress upgrade is isolated in a single small JSON response.
  let operationPending = false;
  document.addEventListener('submit', async event => {
    const form = event.target.closest('.cdl-theme-actions form');
    const operation = (event.submitter || form?.querySelector('[data-theme-operation]'))?.dataset.themeOperation;
    const config = window.codelaThemeManager;
    if (!form || !['check', 'update'].includes(operation) || !config?.nonce || !config?.url) return;
    event.preventDefault();
    if (operationPending) return;
    const panel = form.closest('.cdl-theme-update-panel');
    if (!panel) return;
    const status = panel.querySelector('[data-theme-status]');
    const buttons = [...panel.querySelectorAll('.cdl-theme-actions button')];
    operationPending = true;
    buttons.forEach(button => button.disabled = true);
    panel.setAttribute('aria-busy', 'true');
    status.setAttribute('role', 'status');
    status.dataset.themeCurrent = '0';
    status.hidden = false;
    status.textContent = operation === 'check' ? 'Sürüm kontrol ediliyor…' : 'Güncelleme yapılıyor… Sayfayı kapatmayın.';
    try {
      const body = new URLSearchParams({action:'codela_theme_manage',operation,nonce:config.nonce});
      const response = await fetch(config.url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()});
      const data = await response.json();
      if (!response.ok || !data.success) throw new Error(data?.data?.message || 'İşlem tamamlanamadı. Yeniden deneyin.');
      const result = data.data;
      panel.querySelector('[data-theme-installed]').textContent = result.installed;
      panel.querySelector('[data-theme-latest]').textContent = result.latest;
      const checked = panel.querySelector('[data-theme-checked]');
      if (checked) checked.textContent = result.checked;
      const updateForm = panel.querySelector('[data-theme-update-form]');
      if (updateForm) updateForm.hidden = !result.canUpdate;
      status.textContent = result.message;
      status.dataset.themeCurrent = (!result.canUpdate && result.installed === result.latest) ? '1' : '0';
    } catch (error) {
      status.setAttribute('role', 'alert');
      status.textContent = error?.message || 'Bağlantı kesildi. Sürüm durumunu yeniden kontrol edin.';
    } finally {
      operationPending = false;
      buttons.forEach(button => button.disabled = false);
      panel.removeAttribute('aria-busy');
    }
  });

  document.addEventListener('click', event => {
    const button = event.target.closest('[data-media],[data-media-clear]'); if (!button) return;
    const host = button.closest('.cdl-theme-image'), input = host.querySelector('input'), image = host.querySelector('img');
    if (button.hasAttribute('data-media-clear')) { input.value = ''; image.removeAttribute('src'); image.hidden = true; return; }
    if (!window.wp?.media) return;
    const picker = wp.media({title:'Görsel seç',library:{type:'image'},multiple:false});
    picker.on('select', () => {
      const item = picker.state().get('selection').first().toJSON();
      input.value = item.id; image.src = item.sizes?.thumbnail?.url || item.url; image.hidden = false;
    }); picker.open();
  });
})();


