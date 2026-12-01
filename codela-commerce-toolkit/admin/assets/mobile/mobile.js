/**
 * Codela Commerce Toolkit — Mobile JS
 * mobile.js  |  Depends on: admin.js (jquery)
 *
 * Handles:
 *   - Sidebar popup (mobile menu overlay)
 *   - Sidebar toggle button injection into header
 *
 * Communication with admin.js via custom jQuery events:
 *   codela:page-init   → fired by admin.js after each AJAX page load
 *   codela:tab-change  → fired by admin.js after sidebar tab changes
 */
(function($) {
    'use strict';

    var mobileI18n = (typeof codelaAdmin !== 'undefined' && codelaAdmin.i18n) ? codelaAdmin.i18n : {};
    var menuLabel  = mobileI18n.menu || 'Menu';
    var closeLabel = mobileI18n.close || 'Close';
    var closeTimer;
    var mobileQuery = window.matchMedia('(max-width: 1100px)');

    function escapeHtml(value) {
        return $('<div>').text(String(value || '')).html();
    }

    /* ── SVG icons ─────────────────────────────────────────────────────────── */
    var hamburgerSvg = [
        '<svg viewBox="0 0 24 24" width="18" height="18" fill="none"',
        ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">',
        '<line x1="3" y1="6" x2="21" y2="6"/>',
        '<line x1="3" y1="12" x2="21" y2="12"/>',
        '<line x1="3" y1="18" x2="21" y2="18"/>',
        '</svg>'
    ].join('');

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
                '<div class="cdl-sidebar-popup-card">',
                    '<div class="cdl-sidebar-popup-head">',
                        '<div class="cdl-sidebar-popup-head-main">',
                            '<div class="cdl-sidebar-popup-brand"></div>',
                            '<span class="cdl-sidebar-popup-head-title">' + escapeHtml(menuLabel) + '</span>',
                        '</div>',
                        '<button type="button" class="cdl-sidebar-popup-close" aria-label="' + escapeHtml(closeLabel) + '">',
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
            if (e.key === 'Escape') closeSidebarPopup();
        });

        return $p;
    }

    /* ── Open popup ────────────────────────────────────────────────────────── */
    function openSidebarPopup($sb, $page) {
        var $overlay = getSidebarPopup();
        var $body    = $overlay.find('.cdl-sidebar-popup-body').empty();
        var $brand   = $page.find('.cdl-admin-brand').first();
        var $brandSlot = $overlay.find('.cdl-sidebar-popup-brand').empty();

        if ($brand.length) {
            $brandSlot.append($brand.clone(false).addClass('cdl-admin-brand--popup'));
        }

        // Title from active primary navigation.
        var pageTitle = $page.find('.codela-primary-nav__link.is-active .codela-primary-nav__label').text().trim() || menuLabel;
        $overlay.find('.cdl-sidebar-popup-head-title').text(pageTitle);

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
        if ($actions.children().length) $body.append($actions);

        // Clone sidebar groups
        $sb.find('.cdl-settings-sidebar-group, .cdl-settings-sidebar-footer-link').each(function() {
            $body.append($(this).clone(true));
        });

        // Popup item click → proxy to real sidebar item → close
        $body.find('a.cdl-settings-sidebar-item, .cdl-settings-sidebar-item[data-filter], .cdl-sidebar-child-link').off('click.cdlSbPopup').on('click.cdlSbPopup', function(e) {
            if ($(e.target).closest('label, input, button').length) return;
            e.preventDefault();
            var href       = $(this).attr('href') || '';
            var dataFilter = $(this).attr('data-filter') || '';
            closeSidebarPopup();

            if (dataFilter) {
                var $real = $sb.find('.cdl-settings-sidebar-item[data-filter="' + dataFilter + '"]');
                if ($real.length) $real.trigger('click');
            } else if (href && href !== '#') {
                if (typeof window.codelaNavigateToUrl === 'function') window.codelaNavigateToUrl(href, true);
                else window.location.href = href;
            }
        });


        clearTimeout(closeTimer);
        $overlay.css({ display: 'flex', pointerEvents: 'all' });
        $overlay[0].offsetWidth; // force reflow
        $overlay.addClass('is-open');
    }

    /* ── Close popup ───────────────────────────────────────────────────────── */
    function closeSidebarPopup() {
        var $overlay = $('#cdl-sidebar-popup-overlay');
        $overlay.removeClass('is-open').css('pointerEvents', 'none');
        clearTimeout(closeTimer);
        closeTimer = setTimeout(function() { $overlay.css('display', 'none'); }, 280);
    }

    /* ── Inject hamburger into header __left ───────────────────────────────── */
    function initSidebarToggle($page) {
        $page.find('.cdl-settings-sidebar').each(function() {
            var $headerLeft = $page.find(document.body.classList.contains('codela-standalone-brain') ? '.cdl-compact-header__right' : '.cdl-compact-header__left');
            if (!$headerLeft.length) return;
            $page.addClass('cdl-has-mobile-menu');
            if ($headerLeft.find('.cdl-sidebar-toggle').length) return;
            var $btn = $('<button type="button" class="cdl-sidebar-toggle" aria-label="' + escapeHtml(menuLabel) + '">' + hamburgerSvg + '</button>');
            if (document.body.classList.contains('codela-standalone-brain')) $headerLeft.append($btn);
            else $headerLeft.prepend($btn);
            $(this).removeClass('is-sidebar-open');
        });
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
    });

    $(document).on('codela:tab-change', function() {
        closeSidebarPopup();
    });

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

