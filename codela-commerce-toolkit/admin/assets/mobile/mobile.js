/**
 * Codela Commerce Toolkit — Mobile JS
 * mobile.js  |  Depends on: admin.js (jquery)
 *
 * Handles:
 *   - Sidebar popup (mobile menu overlay)
 *   - Shared management menu and section navigation
 *
 * Communication with admin.js via custom jQuery events:
 *   codela:page-init   → fired by admin.js after each AJAX page load
 */
(function($) {
    'use strict';

    var mobileI18n = (typeof codelaAdmin !== 'undefined' && codelaAdmin.i18n) ? codelaAdmin.i18n : {};
    var menuLabel  = mobileI18n.menu || 'Menu';
    var closeLabel = mobileI18n.close || 'Close';
    var closeTimer, menuRequest, menuGeneration = 0, menuTrigger, previousOverflow;
    var mobileQuery = window.matchMedia('(max-width: 1100px)');

    function escapeHtml(value) {
        return $('<div>').text(String(value || '')).html();
    }

    /* ── SVG icons ─────────────────────────────────────────────────────────── */
    var closeSvg = [
        '<svg viewBox="0 0 24 24" width="18" height="18" fill="none"',
        ' stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">',
        '<line x1="18" y1="6" x2="6" y2="18"/>',
        '<line x1="6" y1="6" x2="18" y2="18"/>',
        '</svg>'
    ].join('');

    /* ── Popup DOM (created once, reused) ──────────────────────────────────── */
    function getSidebarPopup() {
        var $p = $('#cdl-sidebar-popup-overlay');
        if ($p.length) return $p;

        $p = $([
            '<div id="cdl-sidebar-popup-overlay" class="cdl-sidebar-popup-overlay">',
                '<div class="cdl-sidebar-popup-card cdl-agency-menu" role="dialog" aria-modal="true" aria-labelledby="cdl-menu-title">',
                    '<div class="cdl-sidebar-popup-head">',
                        '<span id="cdl-menu-title" class="cdl-sidebar-popup-head-title">' + escapeHtml(menuLabel) + '</span>',
                        '<button type="button" class="cdl-sidebar-popup-close cdl-agency-menu-close" aria-label="' + escapeHtml(closeLabel) + '">',
                            closeSvg,
                        '</button>',
                    '</div>',
                    '<div class="cdl-sidebar-popup-body"></div>',
                '</div>',
            '</div>'
        ].join(''));

        $('body').append($p);

        $p.on('click', function(e) {
            if (e.target === this) closeSidebarPopup();
        });
        $p.on('click', '.cdl-sidebar-popup-close', function() {
            closeSidebarPopup();
        });
        $(document).on('keydown.cdlSidebarPopup', function(e) {
            if (!$p.hasClass('is-open')) return;
            if (e.key === 'Escape') { e.preventDefault(); closeSidebarPopup(); }
            if (e.key === 'Tab') {
                var controls=$p.find('a[href],button:not(:disabled)').filter(':visible');
                if (!controls.length) return;
                var first=controls[0],last=controls[controls.length-1];
                if (e.shiftKey && document.activeElement===first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement===last) { e.preventDefault(); first.focus(); }
            }
        });

        return $p;
    }

    /* ── Open popup ────────────────────────────────────────────────────────── */
    function openSidebarPopup($sb, $page) {
        var $overlay = getSidebarPopup();
        ++menuGeneration;
        if (menuRequest) menuRequest.abort();
        var $body    = $overlay.find('.cdl-sidebar-popup-body').empty();
        var current = $sb.attr('data-cdl-menu-section') || 'brain';
        menuTrigger = $page.find('.cdl-sidebar-toggle').first();
        menuTrigger.attr('aria-expanded','true');
        $overlay.find('.cdl-sidebar-popup-head-title').text(menuLabel);
        var $sections = $sb.children('.codela-primary-nav').clone(false);
        $body.append($sections);
        var $items = $('<div class="cdl-menu-section-items"></div>').appendTo($body);

        // Reuse the existing actions and labels; the original search controller
        // remains the only owner of the modal, index and keyboard shortcuts.
        var $actions = $('<div class="cdl-sidebar-popup-actions"></div>');
        $page.find('[data-cdl-search-toggle], .cdl-header-notif__btn').each(function() {
            var $source = $(this);
            var $action = $source.clone(false).removeAttr('id data-cdl-search-toggle aria-expanded');
            $action.addClass('cdl-sidebar-popup-action');
            $action.append($('<span class="cdl-sidebar-popup-action-label"></span>').text($source.attr('aria-label')));
            $action.on('click', function(e) {
                e.preventDefault();
                closeSidebarPopup();
                // Search returns focus here when closed, not to a hidden menu item.
                $page.find('.cdl-sidebar-toggle').first().trigger('focus');
                if ($source.is('[data-cdl-search-toggle]')) {
                    $source[0].click();
                } else {
                    var href = $source.attr('href');
                    if (typeof window.codelaNavigateToUrl === 'function') window.codelaNavigateToUrl(href, true);
                    else window.location.href = href;
                }
            });
            $actions.append($action);
        });
        if ($actions.children().length) $items.after($actions);

        // Section lists are generated by the same PHP views as the desktop sidebar.
        // No second module/settings registry and no full page render on a tab switch.
        function selectSection(view) {
            $sections.find('[data-cdl-menu-view]').each(function() {
                var selected = $(this).attr('data-cdl-menu-view') === view;
                $(this).toggleClass('is-active', selected);
                if (selected) $(this).attr('aria-current','page'); else $(this).removeAttr('aria-current');
            });
        }
        function showSection($source, view) {
            $items.empty().removeAttr('aria-busy').scrollTop(0);
            $source.children('.cdl-settings-sidebar-group, .cdl-settings-sidebar-footer-link').each(function() {
                $items.append($(this).clone(false));
            });
            if (view !== current) {
                $items.find('.is-active').removeClass('is-active');
                $items.find('[aria-current="page"]').removeAttr('aria-current');
            }
            selectSection(view);
        }
        showSection($sb,current);
        $sections.on('click','[data-cdl-menu-view]',function(e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            var view = $(this).attr('data-cdl-menu-view');
            if (!['brain','modules','settings'].includes(view)) return;
            var generation = ++menuGeneration;
            if (menuRequest) menuRequest.abort();
            selectSection(view);
            if (view === current) { showSection($sb,view); return; }
            $items.attr('aria-busy','true').empty().append($('<p class="cdl-menu-status" role="status"></p>').text(mobileI18n.loading || '…'));
            menuRequest = $.post(codelaAdmin.ajaxUrl,{
                action:'codela_load_view', nonce:codelaAdmin.nonce, view:view, menu_only:'1',
                codela_brain_shell: document.body.classList.contains('codela-standalone-brain') && view==='brain' ? '1':'0'
            }).done(function(res) {
                if (generation!==menuGeneration) return;
                var doc = res && res.success && res.data && new DOMParser().parseFromString(res.data.html,'text/html');
                var source = doc && doc.querySelector('.cdl-settings-sidebar');
                if (source) showSection($(source),view);
                else showFailure(view);
            }).fail(function(xhr,status) { if(status!=='abort' && generation===menuGeneration) showFailure(view); });
        });
        function showFailure(view) {
            $items.removeAttr('aria-busy').empty();
            var $link=$sections.find('[data-cdl-menu-view="'+view+'"]').first();
            $items.append($('<a class="cdl-settings-sidebar-item"></a>').attr('href',$link.attr('href')).text($link.text()));
        }
        $items.on('click','a.cdl-settings-sidebar-item, .cdl-sidebar-child-link',function(e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || $(e.target).closest('label,input,button').length) return;
            e.preventDefault();
            var href=$(this).attr('href')||'';
            var filter=$(this).attr('data-filter')||'';
            closeSidebarPopup();
            if (filter && current==='modules') {
                var $real=$sb.find('[data-filter]').filter(function(){return $(this).attr('data-filter')===filter;}).first();
                if ($real.length) $real.trigger('click');
            } else if (href && href!=='#') {
                if (typeof window.codelaNavigateToUrl==='function') window.codelaNavigateToUrl(href,true);
                else window.location.href=href;
            }
        });
        // Only the existing authorized technical links are shown across contexts.
        if (document.body.classList.contains('codela-standalone-brain')) {
            var home=$page.find('.cdl-workspace-brand').attr('href');
            if(home) $body.append($('<a class="cdl-settings-sidebar-footer-link"></a>').attr('href',home).text(mobileI18n.backToSite || '← Siteye dön'));
        }
        clearTimeout(closeTimer);
        $overlay.css({ display: 'flex', pointerEvents: 'all' });
        $overlay[0].offsetWidth; // force reflow
        if (!$overlay.hasClass('is-open')) previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        $overlay.addClass('is-open');
        $overlay.find('.cdl-sidebar-popup-close').trigger('focus');
    }

    /* ── Close popup ───────────────────────────────────────────────────────── */
    function closeSidebarPopup() {
        var $overlay = $('#cdl-sidebar-popup-overlay');
        if (!$overlay.hasClass('is-open')) return;
        ++menuGeneration;
        if (menuRequest) menuRequest.abort();
        document.body.style.overflow = previousOverflow || '';
        if (menuTrigger) menuTrigger.attr('aria-expanded','false').trigger('focus');
        $overlay.removeClass('is-open').css('pointerEvents', 'none');
        clearTimeout(closeTimer);
        closeTimer = setTimeout(function() { $overlay.css('display', 'none'); }, 280);
    }

    function initSidebarToggle($page) {
        $page.toggleClass('cdl-has-mobile-menu',!!$page.find('.cdl-settings-sidebar').length);
    }

    /* ── Page-level click delegation ───────────────────────────────────────── */
    function bindPageEvents($page) {
        $page.off('click.cdlMobileToggle').on('click.cdlMobileToggle', '.cdl-sidebar-toggle', function(e) {
            e.preventDefault();
            var $sb = $page.find('.cdl-settings-sidebar');
            openSidebarPopup($sb, $page);
        });

        $page.off('click.cdlMobileSbItem').on('click.cdlMobileSbItem', '.cdl-settings-sidebar-item', function(e) {
            if ($(e.target).closest('label, input, button').length) return;
            $(this).closest('.cdl-settings-sidebar').removeClass('is-sidebar-open');
            closeSidebarPopup();
        });
    }

    /* ── Public API (called by admin.js via events) ─────────────────────────── */
    $(document).on('codela:page-init', function(e, $page) {
        initSidebarToggle($page);
        bindPageEvents($page);
        // A view response can arrive after the user has reopened the menu.
        // Rebind its source rather than closing the newly opened interaction.
        if ($('#cdl-sidebar-popup-overlay').hasClass('is-open')) {
            document.body.style.overflow = previousOverflow || '';
            openSidebarPopup($page.find('.cdl-settings-sidebar'), $page);
        }
    });

    $(function() {
        var $page = $('.codela-wrap').first();
        if ($page.length) {
            initSidebarToggle($page);
            bindPageEvents($page);
        }
    });
    window.addEventListener('popstate', closeSidebarPopup);

    mobileQuery.addEventListener('change', function(e) {
        if (!e.matches) closeSidebarPopup();
    });

    // Expose for direct calls if needed
    window.CdlMobile = {
        openSidebarPopup:  openSidebarPopup,
        closeSidebarPopup: closeSidebarPopup,
        initSidebarToggle: initSidebarToggle
    };

})(jQuery);

