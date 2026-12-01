(function(){
  // Only Brain links are routed through the standalone shell; WP actions,
  // technical administration and third-party destinations remain unchanged.
  function codelaIsStandaloneBrain() {
    return typeof codelaAdmin !== 'undefined' && (codelaAdmin.standaloneBrain === '1' || codelaAdmin.standaloneBrain === true);
  }
  function codelaBrainShellUrl(href) {
    if (!codelaIsStandaloneBrain()) return href;
    try {
      var url = new URL(href, window.location.href);
      var admin = new URL(codelaAdmin.brainAdminUrl, window.location.href);
      if (url.origin !== admin.origin || url.pathname !== admin.pathname || url.searchParams.get('page') !== 'codela-commerce-toolkit' || (url.searchParams.get('view') || 'brain') !== 'brain' || url.searchParams.get('tab') === 'debug-log') return href;
      var shell = new URL(codelaAdmin.adminBaseUrl, window.location.href);
      url.searchParams.forEach(function(value,key){ shell.searchParams.set(key,value); });
      shell.searchParams.set('view','brain');
      shell.hash = url.hash;
      return shell.toString();
    } catch(e) { return href; }
  }

jQuery(function($){

  var adminI18n = (typeof codelaAdmin !== 'undefined' && codelaAdmin.i18n) ? codelaAdmin.i18n : {};

  /**
   * cdlGo( url ) - Codela AJAX nav-aware navigation helper.
   * manage.php filter clicks should use this instead of window.location.href
   * so the universal AJAX navigation system can intercept the request.
   */
  window.cdlGo = function(url) {
    if (typeof window.codelaNavigateToUrl === 'function') {
      window.codelaNavigateToUrl(String(url), true);
      return;
    }
    var a = document.createElement('a');
    a.href = String(url);
    var wrap = document.querySelector('.codela-wrap');
    if (wrap) {
      wrap.appendChild(a);
      a.click();
      if (a.parentNode) a.parentNode.removeChild(a);
    } else {
      window.location.href = url;
    }
  };
  window.toast = function toast(msg, isError){
    var iconOk  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
    var iconErr = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';
    var $t = $('<div class="cdl-toast cdl-toast--js" role="status" aria-live="polite">' +
      '<div class="cdl-toast__icon">' + (isError ? iconErr : iconOk) + '</div>' +
      '<div class="cdl-toast__body"><div class="cdl-toast__title"></div>' +
      '<div class="cdl-toast__progress"><div class="cdl-toast__progress-bar"></div></div></div>' +
    '</div>');
    if(isError){ $t.addClass('cdl-toast-error'); }
    $t.find('.cdl-toast__title').text(msg);
    $('body').append($t);
    setTimeout(function(){
      $t.addClass('cdl-toast-hide');
      setTimeout(function(){ $t.remove(); }, 450);
    }, 2500);
  };

  function codelaGetModuleInfo($card){
    if(!$card || !$card.length) return {};
    try { return JSON.parse($card.attr('data-module-info') || '{}') || {}; }
    catch(e){ return {}; }
  }

  function codelaSetModuleInfo($card, info){
    if(!$card || !$card.length) return;
    try { $card.attr('data-module-info', JSON.stringify(info || {})); } catch(e){}
  }

  function codelaApplyCurrentModuleFilter($card){
    if(!$card || !$card.length) return;
    var $wrap = $card.closest('[data-codela-filter]');
    var filter = String($wrap.find('[data-filter].is-active').first().data('filter') || 'all');

    if(filter === 'all'){
      $card.css('display', '');
      return;
    }
    if(filter.indexOf('cat:') === 0){
      $card.css('display', String($card.data('cat') || '') === filter.slice(4) ? '' : 'none');
      return;
    }
    $card.css('display', '');
  }

  function codelaSyncModuleCardState(slug, active, $source){
    slug = String(slug || '');
    var $toggles = $('.codela-module-toggle').filter(function(){
      return String($(this).data('slug') || '') === slug;
    });
    $toggles.prop('checked', !!active);

    var $card = $source && $source.length ? $source.closest('.codela-module-card') : $();
    if(!$card.length){
      $card = $('.codela-module-card').filter(function(){
        return String($(this).data('slug') || '') === slug;
      }).first();
    }
    if(!$card.length) return;

    var info = codelaGetModuleInfo($card);
    info.active = !!active;
    codelaSetModuleInfo($card, info);

    $card
      .toggleClass('is-active', !!active)
      .attr('data-active', active ? '1' : '0')
      .data('active', active ? 1 : 0);
    $card.find('.wmc-icon').attr('aria-label', active ? (adminI18n.active || 'Active') : (adminI18n.inactive || 'Inactive'));

    var $actions = $card.find('.wmc-actions').first();
    if($actions.length){
      var $config = $actions.find('.codela-action-link').first();
      if(active && info.has_page && !info.is_group){
        if(!$config.length){
          $config = $('<a class="codela-action-link" data-codela-stop-click></a>').appendTo($actions);
        }
        $config.attr('href', info.settings_url || '#').text((adminI18n.configure || 'Configure') + ' \u2192');
      }
      if($config.length){
        $config.attr('aria-hidden', active ? 'false' : 'true');
        if(active){ $config.removeAttr('tabindex'); }
        else { $config.attr('tabindex', '-1'); }
      }
    }

    codelaApplyCurrentModuleFilter($card);
  }

  function codelaCleanupSavedToasts(context){
    var root = context || document;
    $('.cdl-notice, .updated', root).each(function(){
      var text = (this.textContent || '').toLowerCase();
      if (text.indexOf('saved') !== -1 || text.indexOf('successfully') !== -1 || text.indexOf('basariyla') !== -1 || text.indexOf('başarıyla') !== -1) {
        $(this).remove();
      }
    });

    $('.cdl-toast', root).each(function(){
      var toastEl = this;
      setTimeout(function(){
        $(toastEl).addClass('cdl-toast-hide');
        setTimeout(function(){ $(toastEl).remove(); }, 450);
      }, 3000);
    });

    if (window.history && window.history.replaceState) {
      try {
        var cleanUrl = new URL(window.location.href);
        var changed = false;
        ['updated', 'settings-updated', 'legacy_migration', 'codela_notice_nonce'].forEach(function(param){
          if (cleanUrl.searchParams.has(param)) {
            cleanUrl.searchParams.delete(param);
            changed = true;
          }
        });
        if (changed) {
          window.history.replaceState({}, '', cleanUrl.toString());
        }
      } catch (e) {}
    }

    $('a[href*="updated="],a[href*="settings-updated="]', root).each(function(){
      try {
        var linkUrl = new URL(this.href);
        linkUrl.searchParams.delete('updated');
        linkUrl.searchParams.delete('settings-updated');
        this.href = linkUrl.toString();
      } catch (e) {}
    });
  }

  codelaCleanupSavedToasts(document);
  $(document).on('codela:view-loaded codela:page-init', function(e, context){
    codelaCleanupSavedToasts(context || document);
  });

  $(document).on('pointerdown mousedown touchstart click', '[data-codela-stop-click]', function(e){
    e.stopPropagation();
    if (e.type === 'click' && this.hasAttribute('data-codela-blur-parent-link')) {
      var parentLink = this.closest('a');
      if (parentLink) parentLink.blur();
    }
  });

  $(document).on('submit', 'form[data-codela-confirm]', function(e){
    var message = String(this.getAttribute('data-codela-confirm') || '').trim();
    if (message && !window.confirm(message)) {
      e.preventDefault();
    }
  });

  function codelaFindSaveButtonForForm(form, event) {
    var submitter = event && event.originalEvent ? event.originalEvent.submitter : null;
    if (submitter && $(submitter).hasClass('codela-btn--save')) {
      return $(submitter);
    }

    var $form = $(form);
    var $button = $form.find('button.codela-btn--save[type="submit"], button.codela-btn--save:not([type])').filter(':visible').first();
    if (!$button.length && form && form.id) {
      $button = $('.codela-btn--save[form]').filter(function(){
        return this.getAttribute('form') === form.id;
      }).filter(':visible').first();
    }
    return $button;
  }

  function codelaSaveButtonContent($button, html, label) {
    if ($button.is('input')) {
      $button.val(label);
    } else {
      $button.html(html);
    }
  }

  function codelaEscapeHtml(value) {
    return $('<div></div>').text(String(value || '')).html();
  }

  function codelaStoreSaveButton($button) {
    if (!$button || !$button.length) return;
    if ($button.data('codelaOriginalContent') === undefined) {
      $button.data('codelaOriginalContent', $button.is('input') ? $button.val() : $button.html());
    }
    if ($button.data('codelaOriginalDisabled') === undefined) {
      $button.data('codelaOriginalDisabled', $button.prop('disabled') ? '1' : '0');
    }
  }

  function codelaSetSaveButtonState($button, state) {
    if (!$button || !$button.length) return;
    codelaStoreSaveButton($button);

    var timer = $button.data('codelaSaveTimer');
    if (timer) {
      window.clearTimeout(timer);
      $button.removeData('codelaSaveTimer');
    }

    var savingLabel = adminI18n.saving || 'Saving...';
    var savedLabel = adminI18n.savedDone || 'Saved';
    var savingHtml = codelaEscapeHtml(savingLabel);
    var savedHtml = codelaEscapeHtml(savedLabel);
    var originalDisabled = $button.data('codelaOriginalDisabled') === '1';

    $button.removeClass('is-saving is-saved');

    if (state === 'saving') {
      $button.addClass('is-saving').prop('disabled', true);
      codelaSaveButtonContent(
        $button,
        '<span class="cdl-save-spinner" aria-hidden="true"></span><span class="cdl-save-label">' + savingHtml + '</span>',
        savingLabel
      );
      return;
    }

    if (state === 'saved') {
      $button.addClass('is-saved').prop('disabled', true);
      codelaSaveButtonContent(
        $button,
        '<svg class="cdl-save-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg><span class="cdl-save-label">' + savedHtml + '</span>',
        savedLabel
      );
      $button.data('codelaSaveTimer', window.setTimeout(function(){
        codelaSetSaveButtonState($button, 'idle');
      }, 850));
      return;
    }

    $button.prop('disabled', originalDisabled);
    codelaSaveButtonContent($button, $button.data('codelaOriginalContent') || '', $button.data('codelaOriginalContent') || '');
  }

  $(document).on('click', '[data-codela-remove-closest]', function(e){
    e.preventDefault();
    e.stopPropagation();
    var message = String(this.getAttribute('data-codela-confirm') || '').trim();
    if (message && !window.confirm(message)) {
      return;
    }
    var selector = String(this.getAttribute('data-codela-remove-closest') || '').trim();
    var target = selector ? this.closest(selector) : null;
    if (target) {
      target.remove();
    }
  });

  $(document).on('change', '.cdl-helpdesk-file-input', function(){
    var picker = this.closest('.cdl-helpdesk-file-picker');
    if (!picker) return;

    var text = picker.querySelector('.cdl-helpdesk-file-text');
    if (!text) return;

    var emptyText = text.getAttribute('data-empty') || text.textContent || '';
    var files = Array.prototype.slice.call(this.files || []);
    if (!files.length) {
      text.textContent = emptyText;
      picker.classList.remove('has-files');
      return;
    }

    text.textContent = files.map(function(file){ return file.name; }).join(', ');
    picker.classList.add('has-files');
  });

  $(document).on('change', 'select[data-codela-nav-select]', function(){
    if (!this.value) {
      return;
    }
    if (typeof window.cdlGo === 'function') {
      window.cdlGo(this.value);
    } else {
      window.location.href = this.value;
    }
  });

  var codelaRecordSearchRequest = null;
  var codelaRecordSearchSeq = 0;

  function codelaBuildRecordSearch(form){
    if (!form) {
      return null;
    }

    var url;
    try {
      url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
    } catch (e) {
      return null;
    }

    var params = {};
    url.search = '';
    new FormData(form).forEach(function(value, key){
      value = String(value || '').trim();
      if (key && value !== '') {
        params[key] = value;
        url.searchParams.set(key, value);
      }
    });
    delete params.paged;
    url.searchParams.delete('paged');

    try {
      var currentUrl = new URL(window.location.href);
      ['page', 'view', 'tab'].forEach(function(key){
        if (!params[key] && currentUrl.searchParams.get(key)) {
          params[key] = currentUrl.searchParams.get(key);
          url.searchParams.set(key, params[key]);
        }
      });
    } catch (e2) {}

    if (form.closest && form.closest('.cdl-record-panel--support')) {
      if (!params.page) {
        params.page = 'codela-commerce-toolkit';
        url.searchParams.set('page', params.page);
      }
      if (!params.view) {
        params.view = 'brain';
        url.searchParams.set('view', params.view);
      }
      if (!params.tab) {
        params.tab = 'helpdesk';
        url.searchParams.set('tab', params.tab);
      }
    }

    url = new URL(codelaBrainShellUrl(url.toString()), window.location.href);
    return { url: url, params: params };
  }

  function codelaGoRecordSearchUrl(url){
    if (!url) {
      return;
    }

    if (typeof window.cdlGo === 'function') {
      window.cdlGo(url.toString());
    } else {
      window.location.href = url.toString();
    }
  }

  // Build the same { url, params } shape as codelaBuildRecordSearch, but from a
  // link's href (used for filter tab / trash / pagination clicks).
  function codelaBuildRecordSearchFromHref(href, options){
    options = options || {};
    var url;
    try { url = new URL(href, window.location.href); } catch (e) { return null; }
    var params = {};
    url.searchParams.forEach(function(value, key){
      if (key) { params[key] = String(value || ''); }
    });
    if (!options.preservePaged) {
      delete params.paged;
      url.searchParams.delete('paged');
    }
    try {
      var currentUrl = new URL(window.location.href);
      ['page', 'view', 'tab'].forEach(function(key){
        if (!params[key] && currentUrl.searchParams.get(key)) {
          params[key] = currentUrl.searchParams.get(key);
          url.searchParams.set(key, params[key]);
        }
      });
    } catch (e2) {}
    url = new URL(codelaBrainShellUrl(url.toString()), window.location.href);
    return { url: url, params: params };
  }

  function codelaRunRecordSearch(form){
    var built = codelaBuildRecordSearch(form);
    codelaRunRecordRequest($(form).closest('.cdl-record-panel'), built);
  }

  function codelaFindMatchingRecordPanel(doc, $panel){
    var $panels = $(doc).find('.cdl-record-panel');
    if (!$panels.length) {
      return $();
    }

    var panelKey = $panel.attr('data-cdl-record-panel') || '';
    if (panelKey) {
      var $matched = $panels.filter(function(){
        return ($(this).attr('data-cdl-record-panel') || '') === panelKey;
      }).first();
      if ($matched.length) {
        return $matched;
      }
    }

    var variant = '';
    ($panel.attr('class') || '').split(/\s+/).some(function(cls){
      if (cls.indexOf('cdl-record-panel--') === 0) {
        variant = cls;
        return true;
      }
      return false;
    });
    if (variant) {
      var $variant = $panels.filter('.' + variant).first();
      if ($variant.length) {
        return $variant;
      }
    }

    return $panels.first();
  }

  // Partial AJAX update of the record panel: swaps only the filter tabs, trash
  // link, list and pagination — never the whole content area — so the sticky
  // filter bar stays put and the new list animates in (no skeleton flash).
  function codelaRunRecordRequest($panel, built){
    if (!built) {
      return;
    }

    var $list = $panel.find('.cdl-record-list').first();
    if (!$panel.length || !$list.length || typeof codelaAdmin === 'undefined' || !codelaAdmin.ajaxUrl || !codelaAdmin.nonce) {
      codelaGoRecordSearchUrl(built.url);
      return;
    }

    var requestSeq = ++codelaRecordSearchSeq;
    if (codelaRecordSearchRequest && codelaRecordSearchRequest.readyState !== 4) {
      codelaRecordSearchRequest.abort();
    }

    $panel.addClass('is-searching');
    $list.attr('aria-busy', 'true');

    codelaRecordSearchRequest = $.post(codelaAdmin.ajaxUrl, $.extend({}, built.params, {
      action: 'codela_load_view',
      nonce: codelaAdmin.nonce,
      codela_brain_shell: codelaIsStandaloneBrain() ? '1' : '0'
    }))
    .done(function(res){
      if (requestSeq !== codelaRecordSearchSeq) {
        return;
      }
      if (!res || !res.success || !res.data || !res.data.html) {
        codelaGoRecordSearchUrl(built.url);
        return;
      }

      var doc = new DOMParser().parseFromString(res.data.html, 'text/html');
      var $newPanel = codelaFindMatchingRecordPanel(doc, $panel);
      var $newList = $newPanel.find('.cdl-record-list').first();
      if (!$newList.length) {
        codelaGoRecordSearchUrl(built.url);
        return;
      }

      var $newTabs = $newPanel.find('.cdl-record-filter-tabs').first();
      if ($newTabs.length) {
        // Sync each tab's active state + count WITHOUT replacing the markup, so
        // the sliding indicator element survives and can animate smoothly.
        var $liveTabs = $panel.find('.cdl-record-filter-tabs').first();
        var $newButtons = $newTabs.find('.cdl-record-filter-tab');
        $liveTabs.find('.cdl-record-filter-tab').each(function(i){
          var $nb = $newButtons.eq(i);
          if (!$nb.length) { return; }
          $(this).attr('href', $nb.attr('href') || '#');
          $(this).toggleClass('is-active', $nb.hasClass('is-active'));
          if ($nb.attr('aria-current')) { $(this).attr('aria-current', 'page'); }
          else { $(this).removeAttr('aria-current'); }
          var $newCnt = $nb.find('.cdl-record-filter-count').first();
          var $liveCnt = $(this).find('.cdl-record-filter-count').first();
          if ($newCnt.length) {
            if ($liveCnt.length) { $liveCnt.text($newCnt.text()); }
            else { $(this).append($newCnt.clone()); }
          } else if ($liveCnt.length) { $liveCnt.remove(); }
        });
        if (typeof codelaMoveRecordIndicator === 'function') { codelaMoveRecordIndicator($liveTabs); }
      }

      var $newTrash = $newPanel.find('.cdl-record-trash-link').first();
      var $trash = $panel.find('.cdl-record-trash-link').first();
      if ($newTrash.length && $trash.length) {
        $trash.attr('href', $newTrash.attr('href') || '#');
        $trash.attr('class', $newTrash.attr('class') || 'cdl-record-trash-link');
        if ($newTrash.attr('aria-current')) {
          $trash.attr('aria-current', $newTrash.attr('aria-current'));
        } else {
          $trash.removeAttr('aria-current');
        }
      }

      var $newSearch = $newPanel.find('.cdl-record-search').first();
      var $liveSearch = $panel.find('.cdl-record-search').first();
      if ($newSearch.length && $liveSearch.length) {
        $liveSearch.attr('action', $newSearch.attr('action') || $liveSearch.attr('action') || '');
        $newSearch.find('input[type="hidden"][name]').each(function(){
          var $newInput = $(this);
          var name = $newInput.attr('name');
          var $liveInput = $liveSearch.find('input[type="hidden"][name="' + name + '"]').first();
          if ($liveInput.length) {
            $liveInput.val($newInput.val());
          } else {
            $liveSearch.prepend($newInput.clone());
          }
        });
      }

      if (($panel.attr('data-cdl-record-panel') || '') === 'cargo') {
        $(document.body).children('[data-cdl-cargo-carrier-modal]').remove();
      }

      $list.replaceWith($newList.clone());

      var $currentPagination = $panel.nextAll('.cdl-pagination').first();
      var $newPagination = $newPanel.nextAll('.cdl-pagination').first();
      if ($newPagination.length) {
        if ($currentPagination.length) {
          $currentPagination.replaceWith($newPagination.clone());
        } else {
          $panel.after($newPagination.clone());
        }
      } else {
        $currentPagination.remove();
      }

      try {
        var nextState = $.extend({}, window.history.state || {});
        nextState.wpcView = built.params.view || nextState.wpcView || 'brain';
        nextState.wpcTab = built.params.tab || nextState.wpcTab || '';
        nextState.wpcParams = $.extend({}, built.params);
        window.history.replaceState(nextState, '', built.url.toString());
      } catch (e) {}
    })
    .fail(function(xhr, statusText){
      if (requestSeq !== codelaRecordSearchSeq || statusText === 'abort') {
        return;
      }
      codelaGoRecordSearchUrl(built.url);
    })
    .always(function(){
      if (requestSeq !== codelaRecordSearchSeq) {
        return;
      }
      codelaRecordSearchRequest = null;
      $panel.removeClass('is-searching');
      $panel.find('.cdl-record-list').first().removeAttr('aria-busy');
    });
  }

  $(document).on('input search', '.cdl-record-search input[type="search"]', function(){
    var input = this;
    var form = input.form;
    if (!form) {
      return;
    }

    var previousTimer = $(input).data('cdlRecordSearchTimer');
    if (previousTimer) {
      window.clearTimeout(previousTimer);
    }

    var timer = window.setTimeout(function(){
      codelaRunRecordSearch(form);
    }, 250);
    $(input).data('cdlRecordSearchTimer', timer);
  });

  $(document).on('submit', '.cdl-record-search', function(e){
    e.preventDefault();
    var input = this.querySelector('input[type="search"]');
    if (input) {
      var timer = $(input).data('cdlRecordSearchTimer');
      if (timer) {
        window.clearTimeout(timer);
        $(input).removeData('cdlRecordSearchTimer');
      }
    }
    codelaRunRecordSearch(this);
  });

  // Filter tabs, trash link and record pagination: route through the partial
  // update instead of the full SPA nav (no skeleton flash, sticky bar stays).
  $(document).on('click', '.cdl-record-filter-tab, .cdl-record-trash-link', function(e){
    var $panel = $(this).closest('.cdl-record-panel');
    var href = this.getAttribute('href');
    if (!$panel.length || !href || href === '#') { return; }
    if (typeof codelaAdmin === 'undefined' || !codelaAdmin.ajaxUrl || !codelaAdmin.nonce) { return; }
    var built = codelaBuildRecordSearchFromHref(href);
    if (!built) { return; }
    e.preventDefault();
    if (this.blur) { this.blur(); } // drop focus so no ring flashes on click
    // Snappy active-state feedback before the request resolves.
    if ($(this).hasClass('cdl-record-filter-tab')) {
      $panel.find('.cdl-record-filter-tab').removeClass('is-active').removeAttr('aria-current');
      $(this).addClass('is-active').attr('aria-current', 'page');
      codelaMoveRecordIndicator($(this).closest('.cdl-record-filter-tabs'));
    }
    codelaRunRecordRequest($panel, built);
  });

  // Slide the active-filter indicator (header-nav style) to the active tab.
  function codelaMoveRecordIndicator($tabs){
    if (!$tabs || !$tabs.length) { return; }
    $tabs.each(function(){
      var $t = $(this);
      var $ind = $t.children('.cdl-record-filter-ind').first();
      var $active = $t.find('.cdl-record-filter-tab.is-active').first();
      if (!$ind.length) { return; }
      if (!$active.length) { $ind.removeClass('is-ready'); return; }
      var el = $active[0];
      $ind.css({ width: el.offsetWidth + 'px', transform: 'translateX(' + el.offsetLeft + 'px)' });
      $ind.addClass('is-ready');
    });
  }
  function codelaInitRecordIndicators(){
    codelaMoveRecordIndicator($('.cdl-record-filter-tabs'));
  }
  $(function(){ codelaInitRecordIndicators(); });
  $(document).on('codela:tab-change', function(){
    window.setTimeout(codelaInitRecordIndicators, 60);
  });
  var codelaRecordIndResizeTimer = null;
  $(window).on('resize', function(){
    window.clearTimeout(codelaRecordIndResizeTimer);
    codelaRecordIndResizeTimer = window.setTimeout(codelaInitRecordIndicators, 120);
  });

  $(document).on('click', '.cdl-record-panel + .cdl-pagination a[href]', function(e){
    var $panel = $(this).closest('.cdl-pagination').prevAll('.cdl-record-panel').first();
    var href = this.getAttribute('href');
    if (!$panel.length || !href || href === '#') { return; }
    if (typeof codelaAdmin === 'undefined' || !codelaAdmin.ajaxUrl || !codelaAdmin.nonce) { return; }
    var built = codelaBuildRecordSearchFromHref(href, { preservePaged: true });
    if (!built) { return; }
    e.preventDefault();
    if (this.blur) { this.blur(); }
    codelaRunRecordRequest($panel, built);
  });

  /* MODULE TOGGLE */
  // The active list is a single option: do not allow overlapping writes or
  // navigation while a write is awaiting confirmation from WordPress.
  var codelaModulePending = false;
  var codelaModuleRevision = 0;
  var codelaModuleControls = [];
  var codelaModuleAfterSave = null;

  function codelaModuleSavingMessage(){
    return adminI18n.saving || 'Saving...';
  }

  // The SPA router lives in a separate jQuery ready block below; it reaches the
  // module-save lock only through this bridge (the vars above are block-local).
  window.codelaModuleSaveState = {
    isPending: function(){ return codelaModulePending; },
    revision: function(){ return codelaModuleRevision; },
    savingMessage: codelaModuleSavingMessage,
    afterSave: function(fn){ codelaModuleAfterSave = fn; }
  };

  function codelaSetModulePending(pending, $source){
    codelaModulePending = pending;
    if(pending){
      codelaModuleRevision++;
      codelaModuleControls = [];
      $('.codela-module-toggle, .cdl-submodule-enable-btn, .js-codela-bulk-modules, .cdl-group-toggle-children').each(function(){
        var paused = this.getAttribute && this.getAttribute('data-parent-paused') === '1';
        codelaModuleControls.push({ element: this, disabled: this.disabled && !paused, checked: this.checked });
        this.disabled = true;
      });
      $source.closest('label').addClass('cdl-module-saving').attr('aria-busy', 'true');
      $('<div class="cdl-module-save-status" role="status" aria-live="polite"></div>')
        .text(codelaModuleSavingMessage()).appendTo('body');
    }else{
      codelaModuleControls.forEach(function(control){
        var el = control.element;
        el.disabled = control.disabled || !!(el.getAttribute && (el.getAttribute('data-parent-paused') === '1' || el.getAttribute('data-module-locked') === '1'));
      });
      codelaModuleControls = [];
      $('.cdl-module-saving').removeClass('cdl-module-saving').removeAttr('aria-busy');
      $('.cdl-module-save-status').remove();
      var afterSave = codelaModuleAfterSave;
      codelaModuleAfterSave = null;
      if(afterSave) afterSave();
    }
    $(document).trigger('codela:module-saving', [pending]);
  }

  // Capture before SPA handlers (which run below the document) and before
  // native form/link navigation. Refresh/closing the tab uses beforeunload.
  document.addEventListener('click', function(e){
    if(!codelaModulePending || !$(e.target).closest('a[href], .codela-module-card, .cdl-submodule-enable-btn, .js-codela-bulk-modules, .cdl-sidebar-toggle').length) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    toast(codelaModuleSavingMessage());
  }, true);
  document.addEventListener('submit', function(e){
    if(!codelaModulePending) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    toast(codelaModuleSavingMessage());
  }, true);
  window.addEventListener('beforeunload', function(e){
    if(!codelaModulePending) return;
    e.preventDefault();
    e.returnValue = '';
  });

  function codelaSyncModuleStates(activeSlugs, selectedSlugs, pausedSlugs){
    selectedSlugs = selectedSlugs || activeSlugs;
    pausedSlugs = pausedSlugs || [];
    $('.codela-module-card').each(function(){
      var $card = $(this), info = codelaGetModuleInfo($card);
      if ($card.hasClass('cdl-theme-card')) return;
      (info.children || []).forEach(function(child){
        child.active = activeSlugs.indexOf(child.slug) !== -1;
        child.selected = selectedSlugs.indexOf(child.slug) !== -1;
        child.paused = pausedSlugs.indexOf(child.slug) !== -1;
      });
      codelaSetModuleInfo($card, info);
      codelaSyncModuleCardState(String($card.data('slug') || ''), activeSlugs.indexOf(String($card.data('slug') || '')) !== -1, $card);
      $card.find('[data-child-slug]').each(function(){
        var $segment = $(this), childSlug = String($segment.attr('data-child-slug'));
        var active = activeSlugs.indexOf(childSlug) !== -1;
        $segment.toggleClass('subseg__seg--on', active).toggleClass('subseg__seg--off', !active);
        $segment.find('.cdl-tip__dot').toggleClass('cdl-tip__dot--on', active).toggleClass('cdl-tip__dot--off', !active);
        var childInfo = (info.children || []).filter(function(child){ return child.slug === childSlug; })[0];
        if(childInfo) $segment.find('.cdl-tip__text').text(childInfo.title + ' · ' + (active ? adminI18n.active : adminI18n.inactive));
      });
      var $cap = $card.find('.fw2b__cap');
      if($cap.length && $cap.attr('data-template')){
        var childTotal = $card.find('[data-child-slug]').length;
        var childActive = $card.find('[data-child-slug]').filter(function(){ return activeSlugs.indexOf(String($(this).attr('data-child-slug'))) !== -1; }).length;
        var capText = String($cap.attr('data-template')).replace('%1$d', childActive).replace('%2$d', childTotal);
        $cap.text(capText).closest('.fw2b').attr('aria-label', capText);
      }
      var needsSetup = !!info.is_group && activeSlugs.indexOf(String($card.data('slug') || '')) !== -1 &&
        (info.children || []).filter(function(child){ return !child.settings_only; }).length > 0 &&
        !(info.children || []).some(function(child){ return activeSlugs.indexOf(child.slug) !== -1; });
      $card.toggleClass('is-awaiting-setup', needsSetup);
      $card.find('.wmc-icon').attr('aria-label', needsSetup ? (adminI18n.setupRequiredDetail || 'Main module on; no sub-modules active') :
        ($card.hasClass('is-active') ? (adminI18n.active || 'Active') : (adminI18n.inactive || 'Inactive')));
      var $setupBadge = $card.find('.codela-badge-setup');
      if(needsSetup && !$setupBadge.length){
        $('<span class="codela-badge codela-badge-setup"></span>').text(adminI18n.setupRequired || 'Setup required').prependTo($card.find('.wmc-badges'));
      }else if(!needsSetup){ $setupBadge.remove(); }
    });
    $('.codela-module-toggle').each(function(){
      var $toggle = $(this), slug = String($toggle.data('slug') || '');
      var active = activeSlugs.indexOf(slug) !== -1;
      var paused = pausedSlugs.indexOf(slug) !== -1;
      var locked = $toggle.attr('data-module-locked') === '1' || $toggle.closest('.is-disabled').length > 0;
      $toggle.prop('checked', selectedSlugs.indexOf(slug) !== -1 && !locked)
        .attr('data-parent-paused', paused ? '1' : '0').prop('disabled', codelaModulePending || paused || locked);
      $toggle.closest('label').toggleClass('cdl-module-paused', paused)
        .attr('title', paused ? (adminI18n.parentModuleOff || 'Main module is off. Your sub-module selections are preserved.') : '');
      $toggle.closest('.cdl-sidebar-child').toggleClass('cdl-child-active-module', active);
      $toggle.closest('.cdl-mdp-child-row').find('.cdl-mdp-child-config').toggle(active);
    });
    $('.cdl-group-toggle-children').each(function(){
      var paused = activeSlugs.indexOf(String($(this).attr('data-group-slug'))) === -1;
      $(this).attr('data-parent-paused', paused ? '1' : '0').prop('disabled', codelaModulePending || paused);
    });
    $('.cdl-group-hint').each(function(){
      var $hint = $(this), group = String($hint.attr('data-group-slug'));
      var active = activeSlugs.indexOf(group) !== -1;
      var children = String($hint.attr('data-children') || '').split(',');
      var hasRunningChild = children.some(function(slug){ return activeSlugs.indexOf(slug) !== -1; });
      $hint.text(!active ? adminI18n.parentModuleOff : (adminI18n.setupRequiredDetail || 'Main module on; no sub-modules active.'))
        .toggle($hint.closest('.codela-module-card').length ? active && !hasRunningChild : !active || !hasRunningChild);
    });
    $('#cdl-submodule-settings-wrap').each(function(){
      var $wrap = $(this), slug = String($wrap.data('slug') || '');
      var active = activeSlugs.indexOf(slug) !== -1;
      var paused = pausedSlugs.indexOf(slug) !== -1;
      $wrap.toggleClass('cdl-submodule-is-off', !active);
      if(!paused) $wrap.find('.cdl-parent-off-banner').remove();
      if(active){
        $wrap.find('.cdl-submodule-inactive-banner').remove();
      }else if(!$wrap.find('.cdl-submodule-inactive-banner').length){
        var $banner = $('<div class="cdl-submodule-inactive-banner"></div>');
        $('<strong></strong>').text(adminI18n.moduleDisabled || 'Module disabled').appendTo($banner);
        $banner.append(document.createTextNode(' — ' + (adminI18n.enableFromSidebar || 'Use the sidebar toggle to enable this module.')));
        $('<button type="button" class="cdl-btn-enable cdl-submodule-enable-btn"></button>')
          .attr('data-slug', slug).text(adminI18n.enable || 'Enable').appendTo($banner);
        $wrap.prepend($banner);
      }
      if(paused){
        $wrap.find('.cdl-submodule-inactive-banner').first().addClass('cdl-parent-off-banner').text(adminI18n.parentModuleOff || 'Main module is off. Your sub-module selections are preserved.');
      }
    });
    $(document).trigger('codela:modules-synced', [activeSlugs, selectedSlugs, pausedSlugs]);
  }

  $(document).on('codela:page-init codela:view-loaded', function(){
    $('#cdl-submodule-settings-wrap').each(function(){
      var $wrap = $(this), slug = String($wrap.data('slug') || '');
      var paused = $('.codela-module-toggle').filter(function(){
        return String($(this).data('slug') || '') === slug && $(this).attr('data-parent-paused') === '1';
      }).length > 0;
      if(paused) $wrap.find('.cdl-submodule-inactive-banner').first().addClass('cdl-parent-off-banner').text(adminI18n.parentModuleOff || 'Main module is off. Your sub-module selections are preserved.');
    });
  });

  $(document).on('change', '.codela-module-toggle', function(){
    var $cb    = $(this);
    var slug   = $cb.data('slug');
    var active = $cb.is(':checked') ? 1 : 0;

    if(codelaModulePending){
      codelaModuleControls.forEach(function(control){
        if(control.element === $cb[0]) $cb.prop('checked', control.checked);
      });
      return;
    }
    // Keep the confirmed state visible until the server has saved the change.
    $cb.prop('checked', !active);
    if(!slug || typeof codelaAdmin === 'undefined' || $cb.prop('disabled')) return;
    codelaSaveModule($cb, slug, active, 'module');
  });

  function codelaSaveModule($source, slug, active, scope){
    codelaSetModulePending(true, $source);

    $.ajax({ url: codelaAdmin.ajaxUrl, method: 'POST', timeout: 60000, data: {
      action: 'codela_toggle_module',
      nonce:  codelaAdmin.nonce,
      slug:   slug,
      scope:  scope,
      active: String(active)
    } })
    .done(function(res){
      if(!res || !res.success){
        toast((res && res.data && res.data.message) || adminI18n.actionFailed || 'Action failed', true);
      } else {
        if(res.data && Array.isArray(res.data.active_slugs)){
          codelaSyncModuleStates(res.data.active_slugs, res.data.selected_slugs, res.data.paused_slugs);
          toast(adminI18n.savedDone || 'Saved');
        }else{
          toast(adminI18n.actionFailed || 'Action failed', true);
        }
      }
    })
    .fail(function(){
      toast(adminI18n.connectionError || 'Connection error', true);
    })
    .always(function(){ codelaSetModulePending(false); });
  }

  $(document).on('click', '.cdl-group-toggle-children', function(e){
    e.preventDefault();
    if(codelaModulePending || this.disabled) return;
    var enableAll = $(this).attr('data-active') === '1';
    // Turning everything on is easy to undo; only ask before switching all off.
    if(!enableAll && !window.confirm(adminI18n.changeAllChildren || 'Change all available sub-module selections in this group?')) return;
    codelaSaveModule($(this), $(this).attr('data-group-slug'), enableAll ? 1 : 0, 'children');
  });

  $(document).on('click', '.cdl-submodule-enable-btn', function(e){
    e.preventDefault();
    if(codelaModulePending) return;
    var slug = $(this).data('slug');
    var $sidebarToggle = $('.cdl-sidebar-child .codela-module-toggle[data-slug="' + slug + '"]:not(:disabled)').first();
    if($sidebarToggle.length){ $sidebarToggle.prop('checked', true).trigger('change'); }
  });

  $(document).on('click', '.js-codela-bulk-modules', function(e){
    e.preventDefault();
    if(typeof codelaAdmin === 'undefined' || codelaModulePending) return;

    var $btn = $(this);
    var mode = String($btn.data('bulk-mode') || '');
    var confirmText = mode === 'disable_all'
      ? (adminI18n.disableAllModulesConfirm || 'Disable all active modules?')
      : (adminI18n.enableAllModulesConfirm || 'Enable all modules available for this site?');

    if(confirmText && !window.confirm(confirmText)) return;

    codelaSetModulePending(true, $btn);
    $btn.addClass('is-loading');

    $.ajax({ url: codelaAdmin.ajaxUrl, method: 'POST', timeout: 60000, data: {
      action: 'codela_bulk_toggle_modules',
      nonce:  codelaAdmin.nonce,
      mode:   mode
    } })
    .done(function(res){
      if(!res || !res.success){
        toast((res && res.data && res.data.message) || adminI18n.actionFailed || 'Action failed', true);
        return;
      }

      codelaModuleAfterSave = function(){ window.location.reload(); };
    })
    .fail(function(){
      toast(adminI18n.connectionError || 'Connection error', true);
    })
    .always(function(){
      $btn.removeClass('is-loading');
      codelaSetModulePending(false);
    });
  });

  /* INBOX INLINE ACTIONS */
  $(document).on('click', '.js-codela-inline-action', function(e){
    e.preventDefault();

    if(typeof codelaAdmin === 'undefined') return;

    var $btn = $(this);
    var task = String($btn.data('inline-task') || '').trim();
    var confirmText = String($btn.data('inline-confirm') || '').trim();
    var payloadRaw = $btn.attr('data-inline-payload') || '{}';
    var original = $btn.text();
    var payload = {};

    if(!task){
      toast(adminI18n.actionFailed || 'Action failed', true);
      return;
    }

    try { payload = JSON.parse(payloadRaw); } catch(err) { payload = {}; }

    if(confirmText && !window.confirm(confirmText)){
      return;
    }

    $btn.prop('disabled', true).text(adminI18n.processing || 'Processing...');

    $.post(codelaAdmin.ajaxUrl, {
      action: 'codela_brain_inline_action',
      nonce:  codelaAdmin.nonce,
      task:   task,
      payload: JSON.stringify(payload)
    })
    .done(function(res){
      if(!res || !res.success){
        toast((res && res.data && res.data.message) || adminI18n.actionFailed || 'Action failed', true);
        return;
      }

      window.location.reload();
    })
    .fail(function(){
      toast(adminI18n.connectionError || 'Connection error', true);
    })
    .always(function(){
      $btn.prop('disabled', false).text(original);
    });
  });

  /* WHATSAPP PAGE */
  $(document).on('click', '.cdl-toggle', function(e){
    e.stopPropagation();
    var $btn = $(this);
    var $row = $btn.closest('.cdl-event-row');
    var key  = $row.data('event');
    var isOn = !$btn.hasClass('is-on');

    $btn.toggleClass('is-on', isOn);
    $row.toggleClass('is-on', isOn);

    $('#cdl-tpl-grid [data-event="' + key + '"]').toggleClass('cdl-hidden', !isOn);

    var anyOn = $('#cdl-tpl-grid .cdl-tpl-block:not(.cdl-hidden)').length > 0;
    var $msg = $('#cdl-no-events-msg');
    if($msg.length) $msg.toggleClass('cdl-hidden', anyOn);
  });

  $(document).on('change', '.cdl-card-head-toggle input[type="checkbox"]', function(){
    $(this).closest('.codela-card, .cdl-card').toggleClass('cdl-is-off', !this.checked);
  });

  $(document).on('change', '.cdl-evt-toggle', function(){
    $(this).closest('label').parent().find('.cdl-evt-tpl').toggle(this.checked);
  });

  $(document).on('change', '.cdl-event-row input[type="checkbox"]', function(){
    var $row  = $(this).closest('.cdl-event-row');
    var isOn  = this.checked;
    $row.toggleClass('is-on', isOn);
    var $body = $row.next('.cdl-event-body');
    if ($body.length) $body.toggle(isOn);
  });

  $(document).on('click', '.cdl-reset-btn', function(){
    if(!confirm(adminI18n.resetConfirm || 'Reset to default?')) return;
    $(this).closest('.cdl-field').find('textarea').val($(this).data('default'));
  });

  $(document).on('click', '#cdl-test-btn', function(){
    var phone = $('#cdl-test-phone').val().trim();
    var $res  = $('#cdl-test-result');
    var $btn  = $(this);

    if(!phone){
      $res.text((adminI18n.enterPhone || 'Enter a phone number')).css('color','#f59e0b').removeClass('cdl-hidden');
      return;
    }

    $btn.prop('disabled', true).text(adminI18n.sending || 'Sending...');
    $res.addClass('cdl-hidden');

    $.post(codelaAdmin.ajaxUrl, {
      action: 'codela_test_whatsapp',
      nonce:  codelaAdmin.nonce,
      phone:  phone
    })
    .done(function(res){
      $btn.prop('disabled', false).text('📲 ' + (adminI18n.sendTest || 'Send Test'));
      if(typeof res === 'string'){
        $res.text(res).css('color','#dc2626').removeClass('cdl-hidden');
        return;
      }
      if(res && res.success){
        $res.text(adminI18n.sent || 'Sent!').css('color','#16a34a').removeClass('cdl-hidden');
      } else {
        var msg = (res && res.data && res.data.message) || (adminI18n.genericError || 'An error occurred.');
        $res.text(msg).css('color','#dc2626').removeClass('cdl-hidden');
      }
    })
    .fail(function(){
      $btn.prop('disabled', false).text('📲 ' + (adminI18n.sendTest || 'Send Test'));
      $res.text(adminI18n.connectionError || 'Connection error').css('color','#dc2626').removeClass('cdl-hidden');
    });
  });

  $(document).on('submit', '#codela-whatsapp-form', function(e){
    e.preventDefault();
    if(typeof codelaAdmin === 'undefined') return;

    var $form = $(this);
    var data  = [];

    var adminPhone = ($('#cdl-admin-phone').val() || '').trim();
    if(!adminPhone){
      toast(adminI18n.adminPhoneRequired || 'Admin phone number is empty. Enter a number before saving.', true);
      return;
    }
    var $saveButton = codelaFindSaveButtonForForm(this, e);
    codelaSetSaveButtonState($saveButton, 'saving');

    $form.find('input, select, textarea').each(function(){
      var $el = $(this);
      if($el.hasClass('cdl-event-input')) return; 
      if(!$el.attr('name'))              return; 
      if($el.prop('disabled'))           return; 
      var type = ($el.attr('type') || '').toLowerCase();
      if(type === 'checkbox' && !$el.prop('checked')) return;
      if(type === 'radio'    && !$el.prop('checked')) return;

      var name = $el.attr('name');
      if(name === 'admin_phone'){
        data.push({ name: name, value: adminPhone });
        return;
      }

      data.push({ name: name, value: $el.val() || '' });
    });

    $('.cdl-event-row.is-on').each(function(){
      data.push({ name: 'enabled_events[]', value: $(this).data('event') });
    });

    data.push({ name: 'action', value: 'codela_save_whatsapp_settings' });
    data.push({ name: 'nonce',  value: codelaAdmin.nonce });

    $.post(codelaAdmin.ajaxUrl, data)
      .done(function(res){
        if(res && res.success){
          toast(adminI18n.saved || 'Saved OK');
          codelaSetSaveButtonState($saveButton, 'saved');
          var $ok = $('#codela-save-ok');
          if($ok.length){ $ok.show(); setTimeout(function(){ $ok.hide(); }, 2500); }
        } else {
          var msg = (res && res.data && res.data.message) ? res.data.message : (adminI18n.saveError || 'Save error');
          toast(msg, true);
          codelaSetSaveButtonState($saveButton, 'idle');
        }
      })
      .fail(function(){
        toast(adminI18n.connectionError || 'Connection error', true);
        codelaSetSaveButtonState($saveButton, 'idle');
      });
  });

  $(document).on('submit', 'form', function(e){
    if (e.isDefaultPrevented()) return;
    var $saveButton = codelaFindSaveButtonForForm(this, e);
    if (!$saveButton.length || $saveButton.prop('disabled')) return;

    codelaSetSaveButtonState($saveButton, 'saving');
    window.setTimeout(function(){
      if (e.isDefaultPrevented()) {
        codelaSetSaveButtonState($saveButton, 'idle');
      }
    }, 0);
  });

});

/* MODULES: FILTER + VIEW (CARD/LIST) */
jQuery(function($){

  var adminI18n = (typeof codelaAdmin !== 'undefined' && codelaAdmin.i18n) ? codelaAdmin.i18n : {};
  var appearanceMode = (typeof codelaAdmin !== 'undefined' && codelaAdmin.appearanceMode === 'dark') ? 'dark' : 'light';
  var darkMode = appearanceMode === 'dark';
  document.documentElement.classList.toggle('codela-theme-dark', darkMode);
  document.documentElement.classList.toggle('codela-theme-light', !darkMode);
  if (document.body) {
    document.body.classList.toggle('codela-theme-dark', darkMode);
    document.body.classList.toggle('codela-theme-light', !darkMode);
  }

  function applyAppearance(mode) {
    codelaAdmin.appearanceMode = mode;
    $('html,body').toggleClass('codela-theme-dark', mode === 'dark').toggleClass('codela-theme-light', mode !== 'dark');
    $('input[name="appearance_mode"]').prop('checked', false).filter('[value="' + mode + '"]').prop('checked', true);
  }
  var appearanceSaving = false;
  $(document).on('change', 'input[name="appearance_mode"]', function() { saveAppearance(this.value); });
  function saveAppearance(mode) {
    if (appearanceSaving) return;
    var previous = codelaAdmin.appearanceMode;
    appearanceSaving = true;
    $('input[name="appearance_mode"]').prop('disabled', true);
    $('[data-cdl-appearance-status]').text('');
    $.post(codelaAdmin.ajaxUrl, {action:'codela_save_appearance_mode', nonce:codelaAdmin.nonce, mode:mode})
      .done(function(response) {
        if (response && response.success) applyAppearance(response.data.mode);
        else { applyAppearance(previous); $('[data-cdl-appearance-status]').text(adminI18n.actionFailed || 'Görünüm kaydedilemedi.'); }
      }).fail(function() { applyAppearance(previous); $('[data-cdl-appearance-status]').text(adminI18n.actionFailed || 'Görünüm kaydedilemedi.'); })
      .always(function() { appearanceSaving=false; $('input[name="appearance_mode"]').prop('disabled',false); });
  }

  $(document).on('codela:page-init', function(){
    $('.codela-module-card').each(function(){ codelaApplyCurrentModuleFilter($(this)); });
  });
  $(document).on('click', '[data-codela-filter] [data-filter]', function(e){
    e.preventDefault();
    var $btn = $(this);
    var $wrap = $btn.closest('[data-codela-filter]');
    var filter = ($btn.data('filter') || 'all');

    $wrap.find('[data-filter]').removeClass('is-active');
    $btn.addClass('is-active');

    $('.codela-module-card').each(function(){
      var $card = $(this);

      if(filter === 'all'){
        $card.css('display', '');
        return;
      }

      if(filter.indexOf('cat:') === 0){
        var cat = filter.slice(4);
        $card.css('display', $card.data('cat') === cat ? '' : 'none');
        return;
      }

      $card.css('display', '');
    });

    var $sb = $btn.closest('.cdl-settings-sidebar');
    if ($sb.length) {
      $sb.removeClass('is-sidebar-open');
      $sb.find('.cdl-sidebar-toggle').removeClass('is-open');
      var newLabel = $btn.find('.cdl-settings-sidebar-text').text();
      if (newLabel) $sb.find('.cdl-sidebar-toggle-label').text(newLabel);
    }
  });

  $(document).on('click', '[data-codela-view-toggle] .codela-view-btn[data-view]', function(){
    var view = ($(this).data('view') === 'list') ? 'list' : 'grid';
    $('[data-codela-modules-grid]').toggleClass('is-list', view === 'list');
    $('[data-codela-view-toggle] .codela-view-btn[data-view]').removeClass('is-active');
    $('[data-codela-view-toggle] .codela-view-btn[data-view="'+view+'"]').addClass('is-active');
    try{ window.localStorage.setItem('codela_modules_view', view); }catch(e){}
  });

  /* KPI CARD FILTERS */
  $(document).on('click', '.cdl-kpi-card[data-cart-filter]', function(){
    var filter = $(this).attr('data-cart-filter') || 'all';
    $('.cdl-kpi-card[data-cart-filter]').removeClass('is-active');
    $(this).addClass('is-active');
    $('.cdl-cart-row').each(function(){
      $(this).toggle(filter === 'all' || $(this).attr('data-cart-status') === filter);
    });
  });

  // Single source of truth for server-side KPI filters. Each attribute maps to
  // the query param that the owning module's PHP view actually reads. The handler
  // always writes the param explicitly (including 'all') so that server-built
  // pagination links preserve the active filter instead of reverting to a default.
  // Modules differ on purpose: helpdesk reads `status`, notifications reads
  // `status_filter`, everyone else reads `wpc_filter`.
  var serverFilterMap = {
    'data-cargo-filter':   'wpc_filter',
    'data-hd-filter':      'status',
    'data-cr-filter':      'wpc_filter',
    'data-dm-filter':      'wpc_filter',
    'data-fraud-filter':   'wpc_filter',
    'data-eft-filter':     'wpc_filter',
    'data-pr-filter':      'wpc_filter',
    'data-notify-filter':  'status_filter',
    'data-webhook-filter': 'wpc_filter',
    'data-quote-filter':   'wpc_filter',
    'data-kvkk-filter':    'wpc_filter'
  };
  var serverFilterAttrs = Object.keys(serverFilterMap);
  var serverFilterSelector = serverFilterAttrs.map(function(attr){ return '.cdl-kpi-card[' + attr + ']'; }).join(',');
  // Distinct param names across all modules. Only one is meaningful on any given
  // page, so we strip every known filter param before writing the active one —
  // otherwise a stale param from a prior view lingers (e.g. ?wpc_filter=all&status=all).
  var serverFilterParams = serverFilterAttrs.map(function(attr){ return serverFilterMap[attr]; }).filter(function(p, i, a){ return a.indexOf(p) === i; });

  $(document).on('click', serverFilterSelector, function(){
    var card = this;
    var filter = 'all';
    var param = '';
    var attrName = '';
    serverFilterAttrs.some(function(attr){
      if (card.hasAttribute(attr)) {
        filter = card.getAttribute(attr) || 'all';
        param = serverFilterMap[attr];
        attrName = attr;
        return true;
      }
      return false;
    });

    if (!param) return;
    $('.cdl-kpi-card[' + attrName + ']').removeClass('is-active');
    $(card).addClass('is-active');

    var url = new URL(window.location.href);
    url.searchParams.delete('paged');
    serverFilterParams.forEach(function(p){ url.searchParams.delete(p); });
    url.searchParams.set(param, filter);

    // A grid may opt to clear sibling sub-filters when a KPI is clicked
    // (e.g. notifications resets channel_filter when a status card is chosen).
    var clearHost = card.closest('[data-filter-clear]');
    if (clearHost) {
      clearHost.getAttribute('data-filter-clear').split(',').forEach(function(p){
        p = p.trim();
        if (p) url.searchParams.delete(p);
      });
    }

    if (typeof window.cdlGo === 'function') {
      window.cdlGo(url.toString());
    } else {
      window.location.href = url.toString();
    }
  });

  function applyInitialKpiFilters(){
    // Only set the is-active class; do not trigger click.
    var filterMap = [
      { attr: 'data-initial-cargo-filter', cardAttr: 'data-cargo-filter' },
      { attr: 'data-initial-cart-filter',  cardAttr: 'data-cart-filter'  },
      { attr: 'data-initial-hd-filter',    cardAttr: 'data-hd-filter'    },
      { attr: 'data-initial-cr-filter',    cardAttr: 'data-cr-filter'    },
      { attr: 'data-initial-dm-filter',    cardAttr: 'data-dm-filter'    },
      { attr: 'data-initial-fraud-filter', cardAttr: 'data-fraud-filter' },
      { attr: 'data-initial-eft-filter',   cardAttr: 'data-eft-filter'   },
      { attr: 'data-initial-pr-filter',    cardAttr: 'data-pr-filter'    },
      { attr: 'data-initial-notify-filter',cardAttr: 'data-notify-filter'},
      { attr: 'data-initial-webhook-filter',cardAttr: 'data-webhook-filter'},
      { attr: 'data-initial-quote-filter', cardAttr: 'data-quote-filter' },
      { attr: 'data-initial-kvkk-filter',  cardAttr: 'data-kvkk-filter'  },
    ];
    filterMap.forEach(function(m) {
      var $grid = $('[' + m.attr + ']');
      if (!$grid.length) return;
      var f = $grid.attr(m.attr) || 'all';
      var sel = '[' + m.cardAttr + ']';
      $(sel).removeClass('is-active');
      $('[' + m.cardAttr + '="' + f + '"]').addClass('is-active');
    });
  }

  $(function(){ applyInitialKpiFilters(); });


  // Shared server-rendered settings dialogs, using the existing Codela modal
  // overlay/card classes. Keep controls in their owning forms and use delegated
  // handlers so native and AJAX-loaded admin views behave identically.
  var cdlSharedDialog = null, cdlSharedOpener = null, cdlSharedRootOpener = null;
  function cdlSharedFocusable(modal) {
    return Array.from(modal.querySelectorAll('button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), a[href]')).filter(function(el){ return el.getClientRects().length > 0; });
  }
  function cdlCloseSharedDialog(restore) {
    var modal = cdlSharedDialog;
    if (!modal) return;
    cdlSharedDialog = null;
    modal.classList.remove('is-open');
    modal.style.pointerEvents = 'none';
    if (restore && cdlSharedRootOpener && cdlSharedRootOpener.isConnected) cdlSharedRootOpener.focus();
    else if (modal.contains(document.activeElement)) document.activeElement.blur();
    modal.setAttribute('aria-hidden','true');
    modal._cdlSharedTimer = window.setTimeout(function(){ modal.hidden = true; modal.style.display = ''; },250);
    if (restore) { cdlSharedOpener = null; cdlSharedRootOpener = null; }
  }
  $(document).on('click','[data-cdl-dialog-open]',function(e){
    var target = document.getElementById(this.getAttribute('data-cdl-dialog-open'));
    if (!target || !target.hasAttribute('data-cdl-shared-dialog')) return;
    e.preventDefault();
    if (!cdlSharedDialog || !cdlSharedDialog.contains(this)) cdlSharedRootOpener = this;
    if (cdlSharedDialog && cdlSharedDialog !== target) cdlCloseSharedDialog(false);
    cdlSharedOpener = this;
    cdlSharedDialog = target;
    window.clearTimeout(target._cdlSharedTimer);
    target.hidden = false;
    target.style.pointerEvents = '';
    target.style.display = 'flex';
    target.setAttribute('aria-hidden','false');
    void target.offsetWidth;
    target.classList.add('is-open');
    var focusable = cdlSharedFocusable(target);
    if (focusable.length) focusable[0].focus();
  });
  $(document).on('click','[data-cdl-shared-dialog]',function(e){
    if (this === cdlSharedDialog && (e.target === this || $(e.target).closest('[data-cdl-dialog-close]').length)) {
      e.preventDefault(); cdlCloseSharedDialog(true);
    }
  });
  $(document).on('keydown',function(e){
    if (!cdlSharedDialog) return;
    if (!cdlSharedDialog.isConnected) { cdlSharedDialog = null; cdlSharedOpener = null; cdlSharedRootOpener = null; return; }
    if (e.key === 'Escape') { e.preventDefault(); cdlCloseSharedDialog(true); return; }
    if (e.key !== 'Tab') return;
    var items = cdlSharedFocusable(cdlSharedDialog), first = items[0], last = items[items.length-1];
    if (!first) { e.preventDefault(); return; }
    if (e.shiftKey && (document.activeElement === first || !cdlSharedDialog.contains(document.activeElement))) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && (document.activeElement === last || !cdlSharedDialog.contains(document.activeElement))) { e.preventDefault(); first.focus(); }
  });
  $(document).on('change','[data-cdl-dialog-choice]',function(){
    var section = document.getElementById(this.getAttribute('data-cdl-dialog-choice'));
    if (section) section.hidden = this.value !== section.getAttribute('data-cdl-dialog-choice-value');
  });

  function getBrainDetailModal() {
      var $modal = $('#cdl-brain-detail-modal');
      if ($modal.length) return $modal;

      $modal = $([
          '<div id="cdl-brain-detail-modal" class="cdl-modal-overlay cdl-brain-detail-modal" aria-hidden="true">',
              '<div class="cdl-modal-card cdl-brain-detail-modal__card" role="dialog" aria-modal="true" aria-labelledby="cdl-brain-detail-modal-title">',
                  '<div class="cdl-modal-header">',
                      '<div class="cdl-modal-title-group">',
                          '<h3 id="cdl-brain-detail-modal-title" class="cdl-brain-detail-modal__title"></h3>',
                      '</div>',
                      '<button type="button" class="cdl-modal-close cdl-brain-detail-modal__close" aria-label="Kapat">',
                          '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>',
                      '</button>',
                  '</div>',
                  '<div class="cdl-modal-body cdl-brain-detail-modal__body"></div>',
              '</div>',
          '</div>'
      ].join('')).appendTo('body');

      $modal.on('click', function(e) {
          if (e.target === this) closeBrainDetailModal();
      });
      $modal.on('click', '.cdl-modal-close', function() {
          closeBrainDetailModal();
      });

      return $modal;
  }

  function closeBrainDetailModal() {
      var $modal = $('#cdl-brain-detail-modal');
      $modal.removeClass('is-open');
      $(document).off('keydown.cdlBrainDetailModal');
      if (document.activeElement && $modal[0] && $modal[0].contains(document.activeElement)) {
          document.activeElement.blur();
      }
      $modal.attr('aria-hidden', 'true');
      setTimeout(function() { $modal.css('display', 'none'); }, 250);
  }

  function openBrainDetailModal($source) {
      if (!$source || !$source.length) return;

      var $modal = getBrainDetailModal();
      var $body = $modal.find('.cdl-brain-detail-modal__body').empty();
      var isChild = $source.hasClass('cdl-brain-child-row');
      var $detailsSource = isChild
          ? $source.find('.cdl-brain-child-diagnostics').first()
          : $source.find('.cdl-task-text > .cdl-brain-diagnostics').first();
      var title = isChild
          ? $.trim($source.find('.cdl-brain-child-title').first().text())
          : $.trim($source.find('.cdl-task-title').first().text());
      var desc = isChild
          ? $.trim($source.find('.cdl-brain-child-desc').first().text())
          : $.trim($source.find('.cdl-task-desc').first().text());
      var $details = $detailsSource.clone();

      $modal.find('.cdl-brain-detail-modal__title').text(title || 'Codela Brain');
      if (desc) {
          $('<p class="cdl-brain-detail-modal__desc"></p>').text(desc).appendTo($body);
      }

      if ($details.length) {
          $details.removeAttr('hidden').removeClass('cdl-brain-child-diagnostics').appendTo($body);
      } else {
          $('<p class="cdl-brain-detail-modal__empty"></p>').text(desc || title || '').appendTo($body);
      }

      $modal.css('display', 'flex');
      void $modal[0].offsetWidth;
      $modal.addClass('is-open').attr('aria-hidden', 'false');
      $(document).off('keydown.cdlBrainDetailModal').on('keydown.cdlBrainDetailModal', function(e) {
          if (e.key === 'Escape') closeBrainDetailModal();
      });
  }

  function shouldSkipBrainDetailClick(target) {
      return $(target).closest('a, button, input, select, textarea, label, [data-action], .cdl-task-actions, .cdl-task-confirm, .cdl-brain-child-actions, .cdl-brain-popup-actions').length > 0;
  }

  $(document).on('pointerdown mousedown touchstart', '.cdl-task-actions, .cdl-task-btn, .cdl-brain-child-actions, .cdl-brain-popup-actions', function(e) {
      e.stopPropagation();
  });

  function syncBrainOnboardingSelection($wrap) {
      if (!$wrap || !$wrap.length) return;

      var selected = [];
      var $modules = $wrap.find('.cdl-brain-onboarding__module');
      $modules.each(function() {
          var $module = $(this);
          var slug = String($module.attr('data-onboarding-module') || '').trim();
          if ($module.hasClass('is-selected') && slug) {
              selected.push(slug);
          }
      });

      var payload = { modules: selected };
      var payloadJson = JSON.stringify(payload);
      var selectedCount = selected.length;
      var totalCount = $modules.length;
      var $primary = $wrap.find('.cdl-brain-onboarding__primary');

      $wrap.find('[data-onboarding-selected-count]').text(selectedCount);
      $wrap.find('[data-onboarding-total-count]').text(totalCount);
      $wrap.find('[data-onboarding-button-count]').text(selectedCount);
      $primary
          .prop('disabled', selectedCount === 0)
          .toggleClass('is-disabled', selectedCount === 0)
          .attr('data-payload', payloadJson)
          .data('payload', payload);

      $wrap.find('.cdl-task-confirm__ok[data-action="codela_enable_recommended_modules"]')
          .attr('data-payload', payloadJson)
          .data('payload', payload);
  }

  $('.cdl-brain-onboarding').each(function() {
      syncBrainOnboardingSelection($(this));
  });

  function _getOnboardingCanvas($wrap) {
      var el = $wrap.find('.cdl-brain-flow')[0];
      return el || null;
  }

  $(document).on('click', '.cdl-brain-onboarding__module', function(e) {
      e.preventDefault();
      e.stopPropagation();

      var $module = $(this);
      var isSelected = !$module.hasClass('is-selected');
      $module.toggleClass('is-selected', isSelected).attr('aria-pressed', isSelected ? 'true' : 'false');
      var $wrap = $module.closest('.cdl-brain-onboarding');
      syncBrainOnboardingSelection($wrap);
      var canvas = _getOnboardingCanvas($wrap);
      if (canvas) updateBrainFlowCanvas(canvas);
  });

  $(document).on('click', '[data-onboarding-select-all]', function(e) {
      e.preventDefault();
      e.stopPropagation();

      var $wrap = $(this).closest('.cdl-brain-onboarding');
      $wrap.find('.cdl-brain-onboarding__module').addClass('is-selected').attr('aria-pressed', 'true');
      syncBrainOnboardingSelection($wrap);
      var canvas = _getOnboardingCanvas($wrap);
      if (canvas) updateBrainFlowCanvas(canvas);
  });

  $(document).on('click', '[data-onboarding-clear]', function(e) {
      e.preventDefault();
      e.stopPropagation();

      var $wrap = $(this).closest('.cdl-brain-onboarding');
      $wrap.find('.cdl-brain-onboarding__module').removeClass('is-selected').attr('aria-pressed', 'false');
      syncBrainOnboardingSelection($wrap);
      var canvas = _getOnboardingCanvas($wrap);
      if (canvas) updateBrainFlowCanvas(canvas);
  });

  $(document).on('mouseenter focusin', '.cdl-brain-onboarding__module', function() {
      var $module = $(this);
      var slug = String($module.attr('data-onboarding-module') || '').trim();
      var $wrap = $module.closest('.cdl-brain-onboarding');
      $wrap.find('[data-onboarding-node], [data-onboarding-link]').removeClass('is-highlighted');
      if (slug) {
          $wrap.find('[data-onboarding-node~="' + slug + '"], [data-onboarding-link~="' + slug + '"]').addClass('is-highlighted');
      }
  });

  $(document).on('mouseleave focusout', '.cdl-brain-onboarding__module', function() {
      $(this).closest('.cdl-brain-onboarding').find('[data-onboarding-node], [data-onboarding-link]').removeClass('is-highlighted');
  });

  function updateBrainFlowPaths(visual) {
      var svg = visual.querySelector('.cdl-brain-flow__links');
      if (!svg) return;
      var cr = visual.getBoundingClientRect();
      var W = cr.width, H = cr.height;
      if (!W || !H) return;

      var srcNode   = visual.querySelector('.cdl-brain-flow__node--source');
      var brainNode = visual.querySelector('.cdl-brain-flow__node--brain');
      var routes    = [
          visual.querySelector('.cdl-brain-flow__node--support'),
          visual.querySelector('.cdl-brain-flow__node--risk'),
          visual.querySelector('.cdl-brain-flow__node--update')
      ];
      if (!srcNode || !brainNode) return;

      function sx(px) { return (px / W) * 420; }
      function sy(py) { return (py / H) * 260; }
      function rc(el) {
          var r = el.getBoundingClientRect();
          return { x: sx(r.right - cr.left), y: sy(r.top + r.height / 2 - cr.top) };
      }
      function lc(el) {
          var r = el.getBoundingClientRect();
          return { x: sx(r.left - cr.left), y: sy(r.top + r.height / 2 - cr.top) };
      }
      function bz(x1, y1, x2, y2) {
          var cx = (x1 + x2) / 2;
          return 'M' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                 ' C' + cx.toFixed(1) + ' ' + y1.toFixed(1) +
                 ' ' + cx.toFixed(1) + ' ' + y2.toFixed(1) +
                 ' ' + x2.toFixed(1) + ' ' + y2.toFixed(1);
      }

      var sr   = rc(srcNode), bl = lc(brainNode), br = rc(brainNode);
      var bases = svg.querySelectorAll('.cdl-brain-flow__link-base');
      var flows = svg.querySelectorAll('.cdl-brain-flow__link-flow');
      var d0    = bz(sr.x, sr.y, bl.x, bl.y);
      if (bases[0]) bases[0].setAttribute('d', d0);
      if (flows[0]) flows[0].setAttribute('d', d0);
      routes.forEach(function(rn, i) {
          if (!rn) return;
          var rl = lc(rn), d = bz(br.x, br.y, rl.x, rl.y);
          if (bases[i + 1]) bases[i + 1].setAttribute('d', d);
          if (flows[i + 1]) flows[i + 1].setAttribute('d', d);
      });
  }

  var _brainFlowSlugState = {};

  function updateBrainFlowCanvas(visual) {
      var svg = visual.querySelector('.cdl-brain-flow__links');
      if (!svg) return;

      // Walk up to find .cdl-brain-onboarding wrapper
      var wrap = visual;
      while (wrap && !wrap.classList.contains('cdl-brain-onboarding')) wrap = wrap.parentNode;
      if (!wrap) return;

      var newState = {};
      var mods = wrap.querySelectorAll('.cdl-brain-onboarding__module.is-selected');
      for (var _si = 0; _si < mods.length; _si++) {
          var _slug = mods[_si].getAttribute('data-onboarding-module');
          if (_slug) newState[_slug] = true;
      }
      _brainFlowSlugState = newState;
      var anyActive = Object.keys(newState).length > 0;

      var flowPaths = svg.querySelectorAll('.cdl-brain-flow__link-flow');
      for (var _fi = 0; _fi < flowPaths.length; _fi++) {
          var _fp = flowPaths[_fi];
          var _fpActive;
          if (_fi === 0) {
              _fpActive = anyActive;
          } else {
              var _fpSlugs = (_fp.getAttribute('data-onboarding-link') || '').split(' ');
              _fpActive = _fpSlugs.some(function(s) { return s && newState[s]; });
          }
          _fp.classList.toggle('is-active', _fpActive);
      }
  }

  function setupBrainFlowDots(visual) {
      if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      var svg = visual.querySelector('.cdl-brain-flow__links');
      if (!svg) return;

      var old = svg.querySelectorAll('.cdl-brain-dot');
      for (var _di = 0; _di < old.length; _di++) old[_di].parentNode.removeChild(old[_di]);

      var flowPaths = svg.querySelectorAll('.cdl-brain-flow__link-flow');
      if (!flowPaths.length) return;

      var dotConfigs = [
          { duration: 1800, delay: 0 },
          { duration: 1400, delay: 0 },
          { duration: 1400, delay: -467 },
          { duration: 1400, delay: -934 },
      ];

      var allDots = [];
      var t0 = performance.now();

      for (var _pi = 0; _pi < flowPaths.length; _pi++) {
          var _path = flowPaths[_pi];
          var _cfg  = dotConfigs[_pi] || dotConfigs[1];

          var _glow = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
          _glow.setAttribute('class', 'cdl-brain-dot');
          _glow.setAttribute('r', '10');
          _glow.setAttribute('fill', '#34c759');
          _glow.setAttribute('opacity', '0');
          svg.appendChild(_glow);

          var _core = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
          _core.setAttribute('class', 'cdl-brain-dot');
          _core.setAttribute('r', '5');
          _core.setAttribute('fill', '#34c759');
          _core.setAttribute('opacity', '0');
          svg.appendChild(_core);

          allDots.push({
              core: _core, glow: _glow,
              path: _path,
              duration: _cfg.duration,
              startTime: t0 + _cfg.delay,
              isSource: _pi === 0,
              slugs: _pi === 0 ? [] : (_path.getAttribute('data-onboarding-link') || '').split(' ').filter(Boolean),
          });
      }

      if (!allDots.length) return;

      function _dotTick(now) {
          for (var _k = 0; _k < allDots.length; _k++) {
              var item    = allDots[_k];
              var elapsed = now - item.startTime;
              var phase   = ((elapsed / item.duration) % 1 + 1) % 1;
              var plen    = item.path.getTotalLength();
              if (!plen) continue;
              var pt = item.path.getPointAtLength(phase * plen);
              var cx = pt.x.toFixed(2), cy = pt.y.toFixed(2);
              item.core.setAttribute('cx', cx);
              item.core.setAttribute('cy', cy);
              item.glow.setAttribute('cx', cx);
              item.glow.setAttribute('cy', cy);

              var dotActive = item.isSource
                  ? Object.keys(_brainFlowSlugState).length > 0
                  : item.slugs.some(function(s) { return _brainFlowSlugState[s]; });

              if (!dotActive) {
                  item.core.setAttribute('opacity', '0');
                  item.glow.setAttribute('opacity', '0');
                  continue;
              }

              var op = phase < 0.08 ? phase / 0.08 : (phase > 0.88 ? (1 - phase) / 0.12 : 1);
              op = Math.max(0, Math.min(1, op));
              item.core.setAttribute('opacity', op.toFixed(2));
              item.glow.setAttribute('opacity', (op * 0.18).toFixed(2));
          }
          requestAnimationFrame(_dotTick);
      }
      requestAnimationFrame(_dotTick);
  }

  function _refreshBrainFlowPaths() {
      var els = document.querySelectorAll('.cdl-brain-flow');
      for (var i = 0; i < els.length; i++) {
          updateBrainFlowPaths(els[i]);
      }
  }

  function _initBrainFlowEl(el) {
      if (el._brainFlowInited) return;
      el._brainFlowInited = true;
      requestAnimationFrame(function() {
          requestAnimationFrame(function() {
              updateBrainFlowPaths(el);
              setupBrainFlowDots(el);
              updateBrainFlowCanvas(el);
          });
      });
  }

  var _brainFlowEls = document.querySelectorAll('.cdl-brain-flow');
  for (var _bfi = 0; _bfi < _brainFlowEls.length; _bfi++) {
      _initBrainFlowEl(_brainFlowEls[_bfi]);
  }

  if (_brainFlowEls.length) {
      window.addEventListener('load', _refreshBrainFlowPaths);
      window.addEventListener('pageshow', function(e) {
          if (e.persisted) _refreshBrainFlowPaths();
      });
      var _brainFlowTimer;
      window.addEventListener('resize', function() {
          clearTimeout(_brainFlowTimer);
          _brainFlowTimer = setTimeout(_refreshBrainFlowPaths, 80);
      });
  }

  $(document).on('codela:page-init', function() {
      var els = document.querySelectorAll('.cdl-brain-flow');
      var anyNew = false;
      for (var i = 0; i < els.length; i++) {
          if (!els[i]._brainFlowInited) {
              anyNew = true;
              _initBrainFlowEl(els[i]);
          }
      }
      if (anyNew) {
          $('.cdl-brain-onboarding').each(function() {
              syncBrainOnboardingSelection($(this));
          });
      }
  });

  $(document).on('click', '.cdl-brain-child-row', function(e) {
      if (shouldSkipBrainDetailClick(e.target)) return;
      e.preventDefault();
      e.stopPropagation();
      openBrainDetailModal($(this));
  });

  $(document).on('click', '.cdl-task-card', function(e) {
      if (shouldSkipBrainDetailClick(e.target) || $(e.target).closest('.cdl-brain-child-row').length) return;
      openBrainDetailModal($(this));
  });

  /* ACTION BUTTONS AND LIVE POLLING */
  $(document).on('click', '.cdl-task-btn', function(e) {
      e.preventDefault();
      e.stopPropagation();
      if (typeof codelaAdmin === 'undefined') return;

      var $btn  = $(this);
      var $card = $btn.closest('.cdl-task-card');
      var $childRow = $btn.closest('.cdl-brain-child-row');
      var i18n  = codelaAdmin.i18n || {};

      /* Cancel inline confirm */
      if ($btn.hasClass('cdl-task-confirm__cancel')) {
          var $a = $btn.closest('.cdl-task-actions');
          $a.removeClass('cdl-has-confirm').html($a.data('cdl-orig') || '').removeData('cdl-orig');
          return;
      }

      var task    = String($btn.data('action') || '').trim();
      var payload = $btn.data('payload') || {};

      if (!task) { toast(i18n.actionFailed || 'Action failed', true); return; }
      if (task === 'open_url' && payload.url) { window.location.href = codelaBrainShellUrl(payload.url); return; }

      /* Show inline confirm if data-confirm is set. */
      var confirmText = !$btn.hasClass('cdl-task-confirm__ok')
          ? String($btn.attr('data-confirm') || '').trim()
          : '';

      if (confirmText) {
          var $a = $btn.closest('.cdl-task-actions');
          $a.data('cdl-orig', $a.html()).addClass('cdl-has-confirm').html(
              '<div class="cdl-task-confirm">' +
                  '<span class="cdl-task-confirm__text">' + $('<span>').text(confirmText).html() + '</span>' +
                  '<div class="cdl-task-confirm__btns">' +
                      '<button type="button" class="cdl-task-btn cdl-action-primary cdl-task-confirm__ok">' +
                          $('<span>').text(i18n.confirm || 'Onayla').html() +
                      '</button>' +
                      '<button type="button" class="cdl-task-btn cdl-action-secondary cdl-task-confirm__cancel">' +
                          (i18n.cancel || 'Cancel') +
                      '</button>' +
                  '</div>' +
              '</div>'
          );
          $a.find('.cdl-task-confirm__ok').attr('data-action', $btn.attr('data-action')).attr('data-payload', $btn.attr('data-payload') || '{}');
          $a.find('.cdl-task-confirm__text').css('white-space', 'pre-wrap');
          return;
      }

      /* Fire AJAX */
      var originalHtml = $btn.html();
      $btn.prop('disabled', true).html('<span>' + (i18n.processing || 'Processing...') + '</span>');

      $.post(codelaAdmin.ajaxUrl, {
          action:  'codela_brain_inline_action',
          nonce:   codelaAdmin.nonce,
          task:    task,
          payload: JSON.stringify(payload)
      })
      .done(function(res) {
          if (!res || !res.success) {
              toast((res && res.data && res.data.message) || i18n.actionFailed || 'Action failed', true);
              return;
          }
          if (res.data && res.data.reload) {
              toast(res.data.message || i18n.updated || 'Updated OK');
              setTimeout(function(){ window.location.reload(); }, 650);
              return;
          }
          if ($card.length) {
              if ($childRow.length) {
                  toast((res.data && res.data.message) || i18n.updated || 'Updated OK');
                  setTimeout(function(){ window.location.reload(); }, 650);
                  return;
              }
              $card.slideUp(220, function() {
                  $card.remove();
                  if ($('.cdl-task-card').length === 0) window.location.reload();
              });
          }
          toast((res.data && res.data.message) || i18n.updated || 'Updated OK');
      })
      .fail(function() {
          toast(i18n.connectionError || 'Connection error', true);
          var $a = $btn.closest('.cdl-task-actions');
          var orig = $a.data('cdl-orig');
          if (orig) { $a.removeClass('cdl-has-confirm').html(orig).removeData('cdl-orig'); }
      })
      .always(function() {
          if ($.contains(document.documentElement, $btn[0])) {
              $btn.prop('disabled', false).html(originalHtml);
          }
      });
  });

  $(document).on('click', '.cdl-brain-policy-btn', function(e) {
      e.preventDefault();
      if (typeof codelaAdmin === 'undefined') return;

      var $btn = $(this);
      var payload = {};
      var raw = $btn.attr('data-payload') || '{}';
      var i18n = codelaAdmin.i18n || {};

      try {
          payload = JSON.parse(raw);
      } catch (err) {
          toast(i18n.actionFailed || 'Action failed', true);
          return;
      }

      $btn.prop('disabled', true);

      $.post(codelaAdmin.ajaxUrl, {
          action: 'codela_brain_inline_action',
          nonce: codelaAdmin.nonce,
          task: 'brain_set_policy',
          payload: JSON.stringify(payload)
      })
      .done(function(res) {
          if (!res || !res.success) {
              toast((res && res.data && res.data.message) || i18n.actionFailed || 'Action failed', true);
              return;
          }

          var $module = $btn.closest('[data-brain-policy-module]');
          var policy = (res.data && res.data.policy) || {};
          $module.find('.cdl-brain-policy-btn').removeClass('is-active');
          $btn.addClass('is-active');
          $module.find('.cdl-brain-autonomy__module-head em').text(policy.mode_label || $btn.text());
          toast((res.data && res.data.message) || i18n.updated || 'Updated OK');
      })
      .fail(function() {
          toast(i18n.connectionError || 'Connection error', true);
      })
      .always(function() {
          if ($.contains(document.documentElement, $btn[0])) {
              $btn.prop('disabled', false);
          }
      });
  });

  /* UNIVERSAL AJAX NAVIGATION */
  (function(){
    var $page = $('.codela-wrap').first();
    if (!$page.length || typeof codelaAdmin === 'undefined') return;

    var currentNavRequest = null;
    var navSeq = 0;
    var navUnlockTimer = null;
    var routeScriptCleanups = [];

    function parseUrl(url) {
      var view = '', tab = '', params = {};
      var q = url.split('?')[1] || '';
      q.split('&').forEach(function(p){
        var kv = p.split('=');
        if (kv[0] && kv[1] !== undefined) params[decodeURIComponent(kv[0])] = decodeURIComponent(kv[1]);
      });
      view = params.view || 'brain';
      tab = params.tab || '';
      if (!tab) {
        if (view === 'settings') tab = 'genel';
        else if (view === 'brain') tab = 'inbox';
      }
      params.view = view;
      params.tab = tab;
      return { view: view, tab: tab, params: params };
    }

    function isCodelaLink(href) {
      if (!href || href.indexOf('page=codela-commerce-toolkit') === -1) return false;
      if (codelaIsStandaloneBrain()) {
        try {
          var dest = new URL(codelaBrainShellUrl(href), window.location.href);
          var shell = new URL(codelaAdmin.adminBaseUrl, window.location.href);
          return dest.origin === shell.origin && dest.pathname === shell.pathname && (dest.searchParams.get('view') || 'brain') === 'brain' && dest.searchParams.get('tab') !== 'debug-log';
        } catch(e) { return false; }
      }
      return true;
    }

    function isCanvasHeavyLink(href) {
      if (!href) return false;
      if (href.indexOf('page=codela-webhooks') !== -1) return true;
      if (href.indexOf('tab=webhooks') === -1) return false;
      var parsed = parseUrl(href);
      return parsed.view !== 'brain';
    }

    function cleanupRouteScripts() {
      var cleanups = routeScriptCleanups.splice(0);
      cleanups.forEach(function(cleanup) {
        try { cleanup(); } catch(e) {}
      });
    }

    function rememberRouteCleanup(cleanup) {
      if (typeof cleanup === 'function') {
        routeScriptCleanups.push(cleanup);
      }
    }

    function executeScriptsInNode(node) {
      if (!node) return;
      cleanupRouteScripts();
      var scripts = node.querySelectorAll('script');

      var origDocAdd = document.addEventListener;
      var origWinAdd = window.addEventListener;
      var origSetInterval = window.setInterval;
      var origClearInterval = window.clearInterval;
      
      function overrideAdd(orig, fallbackTarget) {
        return function(type, listener, options) {
          if (type === 'DOMContentLoaded') {
            var target = fallbackTarget || this;
            var timer = window.setTimeout(function() {
              if (typeof listener === 'function') {
                listener.call(target);
              } else if (listener && typeof listener.handleEvent === 'function') {
                listener.handleEvent.call(listener, { type: 'DOMContentLoaded', target: document });
              }
            }, 0);
            rememberRouteCleanup(function(){ window.clearTimeout(timer); });
          } else {
            orig.call(this, type, listener, options);
            if ((this === document || this === window) && listener) {
              var boundTarget = this;
              rememberRouteCleanup(function(){
                try { boundTarget.removeEventListener(type, listener, options); } catch(e) {}
              });
            }
          }
        };
      }

      window.setInterval = function() {
        var id = origSetInterval.apply(window, arguments);
        rememberRouteCleanup(function(){ origClearInterval.call(window, id); });
        return id;
      };
      
      document.addEventListener = overrideAdd(origDocAdd, document);
      window.addEventListener = overrideAdd(origWinAdd, window);

      try {
        scripts.forEach(function(script) {
          if (script.innerText.trim()) {
            try {
              jQuery.globalEval(script.innerText);
            } catch(e) {
              console.warn('Codela script:', e);
            }
          }
        });
      } finally {
        window.setInterval = origSetInterval;
        document.addEventListener = origDocAdd;
        window.addEventListener = origWinAdd;
      }
    }

    function reinitWidgets() {
      var $currentPage = $('.codela-wrap').first();
      
      $currentPage.find('.cdl-card-head-toggle input[type="checkbox"]').each(function(){
        $(this).closest('.codela-card, .cdl-card').toggleClass('cdl-is-off', !this.checked);
      });
      
      var $grid = $currentPage.find('[data-codela-modules-grid]');
      if ($grid.length) {
        var saved = 'grid';
        try { saved = window.localStorage.getItem('codela_modules_view') || 'grid'; } catch(e) {}
        $grid.toggleClass('is-list', saved === 'list');
        $currentPage.find('[data-codela-view-toggle] .codela-view-btn[data-view]').removeClass('is-active');
        $currentPage.find('[data-codela-view-toggle] .codela-view-btn[data-view="' + saved + '"]').addClass('is-active');
      }
      $(document).trigger('codela:page-init', [$page]);
      applyInitialKpiFilters();
    }

    function clearNavUnlockTimer() {
      if (navUnlockTimer) {
        window.clearTimeout(navUnlockTimer);
        navUnlockTimer = null;
      }
    }

    function getNextRouteToken($target) {
      var nextToken = (parseInt($target.data('codelaRouteToken'), 10) || 0) + 1;
      $target.data('codelaRouteToken', nextToken);
      return nextToken;
    }

    function clearRouteReadyTimer($target) {
      var timer = $target.data('codelaRouteTimer');
      if (timer) {
        window.clearTimeout(timer);
        $target.removeData('codelaRouteTimer');
      }
    }

    function releaseContentLoading(target) {
      var $target = target ? $(target) : $('.cdl-settings-content');
      $target
        .removeClass('cdl-content-loading cdl-route-out')
        .css('pointer-events', '');
    }

    function resetContentTransition(target) {
      var $target = target ? $(target) : $('.cdl-settings-content');
      $target.each(function(){
        var $el = $(this);
        getNextRouteToken($el);
        clearRouteReadyTimer($el);
        $el
          .removeClass('cdl-content-loading cdl-route-out cdl-route-in cdl-route-ready')
          .css('pointer-events', '');
      });
    }

    function scheduleContentUnlock(requestSeq) {
      clearNavUnlockTimer();
      navUnlockTimer = window.setTimeout(function(){
        if (requestSeq !== navSeq) return;
        resetContentTransition();
      }, 1400);
    }

    // Per-tab skeleton shapes. After a tab renders we measure its real cards
    // (count + heights) and cache them here keyed by view:tab, so the next
    // visit to that tab shows a skeleton shaped like its actual content.
    var skeletonCache = {};

    function skeletonKey(view, tab) {
      return (view || '') + ':' + (tab || '');
    }

    // Count the top-level cards of a rendered panel. The skeleton for each
    // view (brain / modules / settings) has a fixed, realistic internal shape;
    // the cached count just reproduces the right NUMBER of cards on revisit,
    // so the skeleton matches that tab without inventing internal structure.
    function captureSkeleton($content) {
      if (!$content || !$content.length) return null;
      var n = 0;
      $content.first().find('.codela-card, .cdl-card, .codela-module-card').each(function(){
        if ($(this).parent().closest('.codela-card, .cdl-card, .codela-module-card').length) return;
        n++;
      });
      return n > 0 ? n : null;
    }

    function skelEl(cls, inlineStyle) {
      return '<div class="cdl-skel ' + (cls || '') + '"' + (inlineStyle ? ' style="' + inlineStyle + '"' : '') + '></div>';
    }

    // Settings: a vertical stack of cards, each with an icon + title header and
    // a few label/input field rows.
    function buildSettingsSkeleton(count) {
      var n = Math.min(Math.max(parseInt(count, 10) || 3, 1), 6);
      var head = '<div class="cdl-skel-head">' + skelEl('cdl-skel-ico')
        + '<div class="cdl-skel-col">' + skelEl('cdl-skel-l1') + skelEl('cdl-skel-l2') + '</div></div>';
      var body = '';
      for (var f = 0; f < 3; f++) {
        body += '<div class="cdl-skel-field">' + skelEl('cdl-skel-lbl') + skelEl('cdl-skel-inp') + '</div>';
      }
      var one = '<div class="cdl-skel-scard">' + head + body + '</div>';
      var html = '';
      for (var i = 0; i < n; i++) html += one;
      return '<div class="cdl-skeleton" aria-hidden="true" role="presentation">' + html + '</div>';
    }

    // Modules: a responsive grid of module cards matching the real card's
    // shape — icon + badge row, title/description body, footer with a toggle.
    function buildModulesSkeleton(count) {
      var n = Math.min(Math.max(parseInt(count, 10) || 8, 3), 12);
      var body = '<div class="cdl-skel-col">' + skelEl('cdl-skel-l1') + skelEl('cdl-skel-l2') + skelEl('cdl-skel-l3') + '</div>';
      var foot = '<div class="cdl-skel-mc-foot">' + skelEl('cdl-skel-toggle') + skelEl('cdl-skel-mc-link') + '</div>';
      var one = '<div class="cdl-skel-mcard">' + skelEl('cdl-skel-ico') + skelEl('cdl-skel-mc-badge') + body + foot + '</div>';
      var grid = '';
      for (var i = 0; i < n; i++) grid += one;
      return '<div class="cdl-skeleton" aria-hidden="true" role="presentation"><div class="cdl-skel-grid">' + grid + '</div></div>';
    }

    // Brain: a summary panel with stat tiles + a list of task rows.
    function buildBrainSkeleton() {
      var stats = skelEl('cdl-skel-stat') + skelEl('cdl-skel-stat') + skelEl('cdl-skel-stat');
      var hero = '<div class="cdl-skel-hero">' + skelEl('cdl-skel-l1', 'width:40%')
        + '<div class="cdl-skel-statrow">' + stats + '</div></div>';
      var rowCol = '<div class="cdl-skel-col">' + skelEl('cdl-skel-l1') + skelEl('cdl-skel-l2') + '</div>';
      var rowOne = '<div class="cdl-skel-listrow">' + skelEl('cdl-skel-ico') + rowCol + skelEl('cdl-skel-btn') + '</div>';
      var rows = '';
      for (var i = 0; i < 4; i++) rows += rowOne;
      var list = '<div class="cdl-skel-scard">' + skelEl('cdl-skel-l1', 'width:30%;margin-bottom:8px') + rows + '</div>';
      return '<div class="cdl-skeleton" aria-hidden="true" role="presentation">' + hero + list + '</div>';
    }

    function buildSkeleton(view, count) {
      if (view === 'modules') return buildModulesSkeleton(count);
      if (view === 'brain')   return buildBrainSkeleton();
      return buildSettingsSkeleton(count);
    }

    function beginContentTransition($content, skeletonHtml) {
      if (!$content || !$content.length) return;
      $content.each(function(){
        var $target = $(this);
        getNextRouteToken($target);
        clearRouteReadyTimer($target);
        // Replace the outgoing content with a view-shaped skeleton, rather than
        // fading to a blank panel. A blank gap during a slow fetch reads as a
        // broken page; the skeleton previews the layout that's about to arrive.
        // The real content is swapped back in by the done/finish handler.
        $target
          .removeClass('cdl-route-in cdl-route-ready cdl-route-out')
          .addClass('cdl-content-loading')
          .css('pointer-events', '')
          .html(skeletonHtml || buildSkeleton('settings'));
      });
    }

    function finishContentTransition(target) {
      var el = target && target.jquery ? target[0] : target;
      if (!el) return;

      var $target = $(el);
      var routeToken = getNextRouteToken($target);
      clearRouteReadyTimer($target);
      $target
        .removeClass('cdl-content-loading cdl-route-out cdl-route-ready')
        .addClass('cdl-route-in')
        .css('pointer-events', '');

      el.offsetHeight;
      var requestFrame = window.requestAnimationFrame || function(callback){ return window.setTimeout(callback, 16); };
      requestFrame(function(){
        if ($target.data('codelaRouteToken') !== routeToken) return;
        $target.removeClass('cdl-route-in').addClass('cdl-route-ready');
        $target.data('codelaRouteTimer', window.setTimeout(function(){
          if ($target.data('codelaRouteToken') !== routeToken) return;
          $target.removeClass('cdl-route-ready');
          $target.removeData('codelaRouteTimer');
        }, 220));
      });
    }


    function updateSidebarActive(tab) {
      var $sidebar = $page.find('.cdl-settings-sidebar');
      $sidebar.find('.cdl-settings-sidebar-item').removeClass('is-active');
      $sidebar.find('.cdl-settings-sidebar-group-parent').removeClass('is-child-active is-open');
      $sidebar.find('a.cdl-settings-sidebar-item, a.cdl-sidebar-child-link').each(function(){
        // A group header without its own settings only points at its first child.
        if ($(this).is('.cdl-sidebar-parent[data-has-settings="0"]')) return;
        var href = $(this).attr('href') || '';
        var m = href.match(/[?&]tab=([^&#]*)/);
        var linkTab = m ? m[1] : '';
        if (linkTab === tab) {
          $(this).closest('.cdl-settings-sidebar-item').addClass('is-active');
          var $gp = $(this).closest('.cdl-settings-sidebar-group-parent');
          if ($gp.length) $gp.addClass('is-child-active is-open');
          var newLabel = $(this).find('.cdl-settings-sidebar-text').text();
          if (newLabel) $sidebar.find('.cdl-sidebar-toggle-label').text(newLabel);
        }
      });
      $sidebar.removeClass('is-sidebar-open');
      $sidebar.find('.cdl-sidebar-toggle').removeClass('is-open');
      $(document).trigger('codela:tab-change');
    }

    // Groups are not toggled manually: the current page decides which group
    // is expanded (server-side on load, updateSidebarActive on SPA navigation).

    function moduleSave() {
      return window.codelaModuleSaveState || {
        isPending: function(){ return false; }, revision: function(){ return 0; },
        savingMessage: function(){ return ''; }, afterSave: function(){}
      };
    }

    function loadView(view, tab, pushHistory, extraParams, fallbackUrl) {
      if(moduleSave().isPending()){
        moduleSave().afterSave(function(){ loadView(view, tab, pushHistory, extraParams, fallbackUrl); });
        return;
      }
      var requestSeq = ++navSeq;
      var moduleRevision = moduleSave().revision();
      if (currentNavRequest && currentNavRequest.readyState !== 4) {
        currentNavRequest.abort();
      }
      var current = parseUrl(window.location.href);
      var sameView = (current.view === view);
      function openRequestedPage() {
        var target = fallbackUrl ? codelaBrainShellUrl(fallbackUrl) : codelaAdmin.adminBaseUrl + '&' + $.param(
          $.extend({}, extraParams || {}, { view: view, tab: tab })
        );
        if (target === window.location.href) window.location.reload();
        else window.location.assign(target);
      }

      // Two-part anti-flicker strategy so the skeleton never just "blinks":
      //  - SKELETON_DELAY: don't show the skeleton unless the fetch takes longer
      //    than this. Most fast local responses finish first → instant swap,
      //    no skeleton and no fade-in.
      //  - SKELETON_MIN_VISIBLE: once the skeleton IS shown, keep it on screen
      //    at least this long before swapping in content, so a borderline-fast
      //    response can't flash the skeleton for a few milliseconds.
      var SKELETON_DELAY = 220;
      var SKELETON_MIN_VISIBLE = 400;
      var loaderShown = false;
      var shownAt = 0;
      var loaderTimer = window.setTimeout(function(){
        if (requestSeq !== navSeq) return;
        loaderShown = true;
        shownAt = Date.now();
        var skelHtml = buildSkeleton(view, skeletonCache[skeletonKey(view, tab)]);
        beginContentTransition($('.cdl-settings-content'), skelHtml);
        scheduleContentUnlock(requestSeq);
      }, SKELETON_DELAY);
      function clearLoaderTimer() {
        if (loaderTimer) { window.clearTimeout(loaderTimer); loaderTimer = null; }
      }

      var postData = $.extend({ action: 'codela_load_view', nonce: codelaAdmin.nonce, view: view, tab: tab }, extraParams || {}, {codela_brain_shell: codelaIsStandaloneBrain() ? '1' : '0'});

      currentNavRequest = $.post(codelaAdmin.ajaxUrl, postData)
      .done(function(res){
        if (requestSeq !== navSeq) return;
        if (!res || !res.success || !res.data || !res.data.html) {
          openRequestedPage(); return;
        }

        var parser = new DOMParser();
        var doc = parser.parseFromString(res.data.html, 'text/html');
        var newWrap = doc.querySelector('.codela-wrap');

        if (!newWrap) { openRequestedPage(); return; }

        function applyResult() {
          if (requestSeq !== navSeq) return;
          // A navigation started before the save may contain stale switches.
          // Fetch again after saving instead of replacing the confirmed state.
          if(moduleSave().isPending() || moduleRevision !== moduleSave().revision()){
            loadView(view, tab, pushHistory, extraParams, fallbackUrl);
            return;
          }
          try {
            if (sameView) {
              var newContent = newWrap.querySelector('.cdl-settings-content');
              var oldContent = document.querySelector('.cdl-settings-content');
              if (newContent && oldContent) {
                oldContent.innerHTML = newContent.innerHTML;
              }
              var nextSidebar = newWrap.querySelector('.cdl-settings-sidebar');
              var liveSidebar = document.querySelector('.codela-wrap .cdl-settings-sidebar');
              if (nextSidebar && liveSidebar) liveSidebar.replaceWith(nextSidebar.cloneNode(true));
              updateSidebarActive(tab);
              executeScriptsInNode(oldContent);
              // Slow load → smooth fade-in; fast load → instant, but clear any
              // stale transition classes so content can't get stuck invisible.
              if (loaderShown) { finishContentTransition(oldContent); } else { resetContentTransition(oldContent); }
            } else {
              var newLayout = newWrap.querySelector('.cdl-settings-layout');
              var oldLayout = document.querySelector('.cdl-settings-layout');
              if (newLayout && oldLayout && oldLayout.parentNode) {
                oldLayout.parentNode.replaceChild(newLayout.cloneNode(true), oldLayout);
              }

              var newH1 = newWrap.querySelector('.cdl-compact-header h1');
              if (newH1) $('.cdl-compact-header h1').html(newH1.innerHTML);

              var newSlot = newWrap.querySelector('.cdl-compact-header__slot');
              if (newSlot) $('.cdl-compact-header__slot').html(newSlot.innerHTML);

              if (newWrap.className) {
                $page.attr('class', newWrap.className);
                $page.attr('data-view', view);
              }

              var liveLayout = document.querySelector('.cdl-settings-layout');
              if (liveLayout) {
                  executeScriptsInNode(liveLayout);
                  var liveContent = liveLayout.querySelector('.cdl-settings-content');
                  if (loaderShown) { finishContentTransition(liveContent); } else { resetContentTransition(liveContent); }
              }
            }

            updatePrimaryNavActive(view);
            reinitWidgets();

            // Remember this tab's real card layout so the next visit shows a
            // skeleton shaped like its actual content.
            var loadedSpec = captureSkeleton($('.cdl-settings-content'));
            if (loadedSpec) skeletonCache[skeletonKey(view, tab)] = loadedSpec;

            if (pushHistory) {
              var allParams = $.extend({}, extraParams || {});
              allParams.view = view;
              if (tab) allParams.tab = tab;
              delete allParams.action;
              delete allParams.page;
              var qs = $.param(allParams);
              var newUrl = codelaAdmin.adminBaseUrl + '&' + qs;
              window.history.pushState({ wpcView: view, wpcTab: tab, wpcParams: extraParams || {} }, '', newUrl);
            }
          } catch(e) {
            console.warn('Codela navigation:', e);
            resetContentTransition();
            openRequestedPage();
          }
        }

        // If the skeleton is already on screen, hold it for its minimum visible
        // time before swapping content in (prevents a brief flash); otherwise
        // apply immediately for an instant, skeleton-free swap.
        if (loaderShown) {
          var remaining = SKELETON_MIN_VISIBLE - (Date.now() - shownAt);
          if (remaining > 0) { window.setTimeout(applyResult, remaining); return; }
        }
        applyResult();
      })
      .fail(function(xhr, statusText){
        if (requestSeq !== navSeq || statusText === 'abort') return;
        openRequestedPage();
      })
      .always(function(){
        if (requestSeq !== navSeq) return;
        clearLoaderTimer();
        clearNavUnlockTimer();
        currentNavRequest = null;
        releaseContentLoading();
        $page.find('.cdl-settings-layout').css({ opacity: '', transition: '' });
        initIndicator();
      });
    }

    function paramsEqual(left, right) {
      var a = $.extend({}, left || {});
      var b = $.extend({}, right || {});
      delete a.action; delete b.action;
      delete a.nonce; delete b.nonce;
      var ak = Object.keys(a).sort();
      var bk = Object.keys(b).sort();
      if (ak.length !== bk.length) return false;
      for (var i = 0; i < ak.length; i++) {
        if (ak[i] !== bk[i] || String(a[ak[i]]) !== String(b[bk[i]])) return false;
      }
      return true;
    }

    function navigateToUrl(href, pushHistory) {
      if(moduleSave().isPending()){
        toast(moduleSave().savingMessage());
        return;
      }
      href = String(href || '');
      if (!href) return;
      href = codelaBrainShellUrl(href);
      if (!isCodelaLink(href) || isCanvasHeavyLink(href)) {
        window.location.href = href;
        return;
      }

      var parsed = parseUrl(href);
      var current = parseUrl(window.location.href);
      if (parsed.view === current.view && parsed.tab === current.tab && paramsEqual(parsed.params, current.params)) {
        resetContentTransition();
        return;
      }

      updatePrimaryNavActive(parsed.view);
      if (parsed.tab) { updateSidebarActive(parsed.tab); }
      loadView(parsed.view, parsed.tab, pushHistory !== false, parsed.params, href);
    }

    window.codelaNavigateToUrl = navigateToUrl;
    window.cdlGo = function(url) {
      navigateToUrl(url, true);
    };

    function moveIndicator($link) {
      var $nav = $link.closest('.codela-primary-nav');
      var $ind = $nav.find('.cdl-nav-indicator');
      if (!$ind.length) $ind = $('<span class="cdl-nav-indicator"></span>').appendTo($nav);
      var pad = parseInt($nav.css('padding-left')) || 0;
      $ind.css({ width: $link.outerWidth(), transform: 'translateX(' + ($link[0].offsetLeft - pad) + 'px)', opacity: 1 });
    }

    function updatePrimaryNavActive(view) {
      var $target = $();
      $page.find('.codela-primary-nav__link').each(function(){
        var href = $(this).attr('href') || '';
        var parsed = parseUrl(href);
        var active = parsed.view === view;
        $(this).toggleClass('is-active', active);
        if (active) {
          $(this).attr('aria-current', 'page');
          $target = $(this);
        } else {
          $(this).removeAttr('aria-current');
        }
      });
      if ($target.length) moveIndicator($target);
    }

    function initIndicator() {
      var $active = $page.find('.codela-primary-nav__link.is-active');
      if ($active.length) {
        var $nav = $active.closest('.codela-primary-nav');
        var $ind = $nav.find('.cdl-nav-indicator');
        if (!$ind.length) $ind = $('<span class="cdl-nav-indicator"></span>').appendTo($nav);
        $ind.css('transition', 'none');
        var pad = parseInt($nav.css('padding-left')) || 0;
        $ind.css({ width: $active.outerWidth(), transform: 'translateX(' + ($active[0].offsetLeft - pad) + 'px)', opacity: 1 });
        $ind[0].offsetHeight;
        $ind.css('transition', '');
      }
    }

    $page.on('click', 'a[href]', function(e){
      // A label's default action must reach its checkbox, not the SPA router.
      if ($(e.target).closest('label, input, button').length) return;
      if ($(this).is('.codela-action-link')) {
        e.preventDefault();
        e.stopImmediatePropagation();
        // A group waiting for its first sub-module has nothing to configure yet:
        // open its dialog, where the sub-modules are chosen.
        var $setupCard = $(this).closest('.codela-module-card.is-awaiting-setup.cdl-has-detail');
        if ($setupCard.length) {
          $(document).trigger('codela:open-module-detail', [$setupCard[0]]);
          return;
        }
        navigateToUrl(this.href, true);
        return;
      }
      // Module filters keep their existing in-page handler; the href is a real fallback.
      if ($(this).is('[data-filter]') && $(this).closest('[data-codela-filter]').length) return;
      // Primary navigation and the settings sidebar use the SPA router below.
      // If admin-ajax.php cannot render a view, loadView() falls back to a
      // normal page load of the requested URL (openRequestedPage), and without
      // JavaScript these remain plain links.
      // Record panel filter tabs, trash link and pagination are handled by the
      // partial record updater (no skeleton flash). Let those clicks fall
      // through to that document-level handler instead of full SPA nav.
      if ($(this).hasClass('cdl-record-filter-tab') || $(this).hasClass('cdl-record-trash-link') || $(this).hasClass('cdl-record-tool-link')) return;
      var $pg = $(this).closest('.cdl-pagination');
      if ($pg.length && $pg.prevAll('.cdl-record-panel').first().length) return;
      var href = $(this).attr('href') || '';
      if (!isCodelaLink(href)) return;
      if (isCanvasHeavyLink(href)) return;
      if ($(this).attr('target')) return;
      e.preventDefault();
      navigateToUrl(href, true);
    });

    window.addEventListener('popstate', function(e) {
      if (e.state && e.state.wpcView) {
        updatePrimaryNavActive(e.state.wpcView);
        loadView(e.state.wpcView, e.state.wpcTab || '', false, e.state.wpcParams || {});
      }
    });

    var init = parseUrl(window.location.href);
    window.history.replaceState({ wpcView: init.view, wpcTab: init.tab, wpcParams: init.params }, '', window.location.href);
    function cacheInitialSkeleton() {
      var spec = captureSkeleton($('.cdl-settings-content'));
      if (spec) skeletonCache[skeletonKey(init.view, init.tab)] = spec;
    }
    if (document.readyState === 'complete') {
      setTimeout(function(){ initIndicator(); cacheInitialSkeleton(); }, 0);
    } else {
      $(window).on('load.codela-nav', function(){ initIndicator(); cacheInitialSkeleton(); });
    }
    $(document).trigger('codela:page-init', [$page]);
  })();

  /* ─────────────────────────────────────────────────────────────────────
     Header Actions — expandable search
     ───────────────────────────────────────────────────────────────────── */
  (function initHeaderActions(){
    var root = document.querySelector('[data-cdl-header-actions]');
    if (!root) return;

    var searchIndex   = [];
    try { searchIndex   = JSON.parse(root.getAttribute('data-search-index')   || '[]'); } catch (e) {}

    /* ── Search (command-palette modal) ── */
    var searchToggle  = root.querySelector('[data-cdl-search-toggle]');
    var searchModal   = root.querySelector('[data-cdl-search-modal]');
    var searchInput   = searchModal && searchModal.querySelector('[data-cdl-search-input]');
    var searchResults = searchModal && searchModal.querySelector('[data-cdl-search-results]');
    var searchCloseButtons = searchModal ? searchModal.querySelectorAll('[data-cdl-search-close]') : [];
    var focusedIdx     = -1;
    var lastFocusedEl  = null;
    var RECENT_KEY     = 'cdl_search_recent_v1';
    var searchI18n     = (window.codelaAdmin && window.codelaAdmin.i18n) || {};

    function getRecent() {
      try {
        var recent = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
        if (!Array.isArray(recent)) return [];
        return codelaIsStandaloneBrain() ? recent.map(function(item) {
          return searchIndex.find(function(entry) { return item && entry.label === item.label; });
        }).filter(Boolean) : recent;
      }
      catch (e) { return []; }
    }
    function pushRecent(item) {
      try {
        var list = getRecent().filter(function(r){ return r && r.url !== item.url; });
        list.unshift({ label: item.label, sub: item.sub, url: item.url, icon: item.icon, group: item.group });
        list = list.slice(0, 5);
        localStorage.setItem(RECENT_KEY, JSON.stringify(codelaIsStandaloneBrain() ? list.map(function(entry) { return {label:entry.label}; }) : list));
      } catch (e) {}
    }

    function navigateSearchResult(href) {
      closeSearch();
      if (codelaIsStandaloneBrain() && typeof window.codelaNavigateToUrl === 'function') {
        window.codelaNavigateToUrl(href, true);
      } else {
        window.location.href = href;
      }
    }

    // Move the modal to body once so it sits at the top of the stacking
    // context — same trick the region modal uses.
    if (searchModal && searchModal.parentNode !== document.body) {
      document.body.appendChild(searchModal);
    }

    function openSearch() {
      if (!searchModal) return;
      lastFocusedEl = document.activeElement;
      searchModal.style.display = 'flex';
      void searchModal.offsetWidth;        // force reflow before transition
      searchModal.classList.add('is-open');
      searchToggle.setAttribute('aria-expanded', 'true');
      document.body.style.overflow = 'hidden';
      renderResults('');
      setTimeout(function(){ if (searchInput) searchInput.focus(); }, 30);
    }
    function closeSearch() {
      if (!searchModal) return;
      searchModal.classList.remove('is-open');
      setTimeout(function(){ searchModal.style.display = 'none'; }, 250);
      searchToggle.setAttribute('aria-expanded', 'false');
      document.body.style.overflow = '';
      if (searchInput) searchInput.value = '';
      focusedIdx = -1;
      if (lastFocusedEl && typeof lastFocusedEl.focus === 'function') {
        try { lastFocusedEl.focus(); } catch (e) {}
      }
    }

    function escapeHtml(s) {
      return String(s).replace(/[&<>"']/g, function(c){
        return ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' })[c];
      });
    }

    function highlight(text, query) {
      if (!query) return escapeHtml(text);
      var esc = escapeHtml(text);
      var q   = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      return esc.replace(new RegExp('(' + q + ')', 'gi'), '<mark>$1</mark>');
    }

    function itemHtml(it, q) {
      return '<a class="cdl-search-item" href="' + escapeHtml(it.url || '#') + '" data-cdl-search-result>' +
               '<span class="cdl-search-item__icon">' +
                 '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>' +
               '</span>' +
               '<span class="cdl-search-item__text">' +
                 '<span class="cdl-search-item__title">' + highlight(it.label || '', q) + '</span>' +
                 (it.sub ? '<span class="cdl-search-item__sub">' + highlight(it.sub, q) + '</span>' : '') +
               '</span>' +
             '</a>';
    }

    function renderResults(query) {
      if (!searchResults) return;
      var q = (query || '').trim().toLowerCase();

      // Empty input: show recent (or top 6 pages if no recent yet)
      if (!q) {
        var recent = getRecent();
        var label  = recent.length
          ? (searchI18n.searchRecent || 'Recent')
          : (searchI18n.searchSuggested || 'Suggested');
        var items = recent.length ? recent : searchIndex.slice(0, 6);
        var html = '<div class="cdl-search-recent">' +
                   '<div class="cdl-search-group-label">' + escapeHtml(label) + '</div>';
        items.forEach(function(it){ html += itemHtml(it, ''); });
        html += '</div>';
        searchResults.innerHTML = html;
        focusedIdx = -1;
        return;
      }

      // Score: exact title match > startsWith > includes title > includes sub
      var matches = [];
      searchIndex.forEach(function(item){
        var title = (item.label || '').toLowerCase();
        var sub   = (item.sub   || '').toLowerCase();
        var score = -1;
        if (title === q) score = 100;
        else if (title.indexOf(q) === 0) score = 60;
        else if (title.indexOf(q) >= 0) score = 40;
        else if (sub.indexOf(q) >= 0) score = 20;
        if (score >= 0) matches.push({ item: item, score: score });
      });
      matches.sort(function(a,b){ return b.score - a.score; });
      matches = matches.slice(0, 15);

      if (!matches.length) {
        searchResults.innerHTML = '<div class="cdl-search-empty">' +
          escapeHtml(searchI18n.searchEmpty || 'No results found.') +
          '</div>';
        focusedIdx = -1;
        return;
      }

      var groups = {};
      matches.forEach(function(m){
        var g = m.item.group || searchI18n.searchResultsGroup || 'Results';
        (groups[g] = groups[g] || []).push(m.item);
      });

      var html2 = '';
      Object.keys(groups).forEach(function(g){
        html2 += '<div class="cdl-search-group-label">' + escapeHtml(g) + '</div>';
        groups[g].forEach(function(it){ html2 += itemHtml(it, q); });
      });
      searchResults.innerHTML = html2;
      focusedIdx = -1;
    }

    function moveFocus(dir) {
      var items = searchResults.querySelectorAll('.cdl-search-item');
      if (!items.length) return;
      items.forEach(function(el){ el.classList.remove('is-focused'); });
      focusedIdx = (focusedIdx + dir + items.length) % items.length;
      items[focusedIdx].classList.add('is-focused');
      items[focusedIdx].scrollIntoView({ block: 'nearest' });
    }

    if (searchToggle) {
      searchToggle.addEventListener('click', function(e){ e.preventDefault(); openSearch(); });
    }

    // Click on the overlay backdrop area closes (same pattern as region modal).
    if (searchModal) {
      searchModal.addEventListener('click', function(e){
        if (e.target === searchModal) closeSearch();
      });
    }
    // Explicit close button inside the card.
    Array.prototype.forEach.call(searchCloseButtons, function(btn){
      btn.addEventListener('click', function(e){ e.preventDefault(); closeSearch(); });
    });
    if (searchInput) {
      var debounceT;
      searchInput.addEventListener('input', function(){
        clearTimeout(debounceT);
        debounceT = setTimeout(function(){ renderResults(searchInput.value); }, 80);
      });
      searchInput.addEventListener('keydown', function(e){
        if (e.key === 'Escape') { e.preventDefault(); closeSearch(); return; }
        if (e.key === 'ArrowDown') { e.preventDefault(); moveFocus(1); return; }
        if (e.key === 'ArrowUp')   { e.preventDefault(); moveFocus(-1); return; }
        if (e.key === 'Enter') {
          var items = searchResults.querySelectorAll('.cdl-search-item');
          var target = (focusedIdx >= 0 && items[focusedIdx]) ? items[focusedIdx] : (items.length === 1 ? items[0] : null);
          if (target) {
            e.preventDefault();
            // Record click as recent (parse data back from result item attributes)
            try {
              var data = {
                label: target.querySelector('.cdl-search-item__title') ? target.querySelector('.cdl-search-item__title').textContent : '',
                sub:   target.querySelector('.cdl-search-item__sub')   ? target.querySelector('.cdl-search-item__sub').textContent   : '',
                url:   target.getAttribute('href'),
                group: ''
              };
              pushRecent(data);
            } catch (e2) {}
            navigateSearchResult(target.getAttribute('href'));
          }
        }
      });
    }
    // Track click on a result so it lands in "recent"
    if (searchResults) {
      searchResults.addEventListener('click', function(e){
        var item = e.target.closest && e.target.closest('[data-cdl-search-result]');
        if (!item) return;
        try {
          pushRecent({
            label: item.querySelector('.cdl-search-item__title') ? item.querySelector('.cdl-search-item__title').textContent : '',
            sub:   item.querySelector('.cdl-search-item__sub')   ? item.querySelector('.cdl-search-item__sub').textContent   : '',
            url:   item.getAttribute('href'),
            group: ''
          });
        } catch (e2) {}
        if (codelaIsStandaloneBrain() && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey) {
          e.preventDefault();
          navigateSearchResult(item.getAttribute('href'));
        }
      });
    }

    /* ── ESC closes search modal ── */
    document.addEventListener('keydown', function(e){
      if (e.key === 'Escape') {
        if (searchModal && searchModal.classList.contains('is-open')) closeSearch();
      }
    });

    /* ── Keyboard shortcut: "/" or Cmd/Ctrl+K opens search ── */
    document.addEventListener('keydown', function(e){
      var inField = /^(input|textarea|select)$/i.test((e.target && e.target.tagName) || '') || (e.target && e.target.isContentEditable);
      if ((e.key === '/' && !inField) || ((e.metaKey || e.ctrlKey) && (e.key === 'k' || e.key === 'K'))) {
        e.preventDefault();
        openSearch();
      }
    });
  })();

});
})();
