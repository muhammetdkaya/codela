/**
 * Codela Commerce Toolkit — contextual mobile menu.
 * The shared header owns primary navigation and search.
 * The popup only reuses the current server-rendered sidebar.
 */
(function($) {
    'use strict';
    var i18n = (typeof codelaAdmin !== 'undefined' && codelaAdmin.i18n) || {};
    var menuLabel = i18n.menu || 'Menu', closeLabel = i18n.close || 'Close';
    var closeTimer, menuTrigger, previousOverflow, activeHeader;
    var mobileQuery = window.matchMedia('(max-width: 1100px)');
    var groupId = 0;
    var arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>';

    function getSidebarPopup() {
        var $p = $('#cdl-sidebar-popup-overlay');
        if ($p.length) return $p;
        $p = $('<div id="cdl-sidebar-popup-overlay" class="cdl-sidebar-popup-overlay" aria-hidden="true"><div class="cdl-sidebar-popup-card" role="region" aria-labelledby="cdl-menu-title"><div class="cdl-sidebar-popup-body"><h2 id="cdl-menu-title" class="cdl-sidebar-popup-head-title" tabindex="-1"></h2><nav class="cdl-menu-section-items" aria-labelledby="cdl-menu-title"></nav></div></div></div>').appendTo('body');
        $(document).on('keydown.cdlSidebarPopup', function(e) {
            if (!$p.hasClass('is-open')) return;
            if (e.key === 'Escape') { e.preventDefault(); closeSidebarPopup(); return; }
            if (e.key === 'Tab') {
                var controls = activeHeader.find('a[href],button:not(:disabled)').add($p.find('a[href],button:not(:disabled)')).filter(':visible').toArray();
                if (!controls.length) return;
                var first = controls[0], last = controls[controls.length - 1], index = controls.indexOf(document.activeElement);
                if (e.shiftKey && (index <= 0)) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && (index < 0 || document.activeElement === last)) { e.preventDefault(); first.focus(); }
            }
        });
        return $p;
    }

    function updateMenuPosition() {
        if (!activeHeader || !activeHeader.length) return;
        var rect = activeHeader[0].getBoundingClientRect();
        getSidebarPopup()[0].style.setProperty('--cdl-menu-content-top', Math.max(0, Math.ceil(rect.bottom)) + 'px');
    }

    function prepareGroups($items) {
        var $groups = $items.find('.cdl-settings-sidebar-group-parent');
        function toggle($group, open) {
            $group.toggleClass('is-open', open);
            $group.find('.cdl-menu-group-toggle').attr('aria-expanded', String(open));
            $group.children('.cdl-sidebar-children').prop('hidden', !open);
        }
        $groups.each(function() {
            var $group = $(this), $children = $group.children('.cdl-sidebar-children');
            var $parent = $group.find('.cdl-sidebar-parent').first();
            if (!$children.length || !$parent.length) return;
            var id = 'cdl-popup-group-' + (++groupId);
            $children.attr('id', id);
            // A parent with independent settings keeps its own page as the first child.
            // Storefront's original target is already present in its child list.
            if ($parent.attr('data-has-settings') === '1') {
                var $ownLink = $parent.clone(false).removeClass('cdl-sidebar-parent').removeAttr('data-has-settings');
                $children.prepend($ownLink);
            }
            var $button = $('<button type="button" class="cdl-settings-sidebar-item cdl-menu-group-toggle" aria-expanded="false"></button>')
                .attr('aria-controls', id)
                .append($parent.find('.cdl-settings-sidebar-text').clone(false), arrow);
            $parent.replaceWith($button);
            toggle($group, false);
            $button.on('click', function() {
                var open = $button.attr('aria-expanded') !== 'true';
                $groups.each(function() { toggle($(this), false); });
                if (open) toggle($group, true);
            });
        });
    }

    function openSidebarPopup($sb, $page) {
        if (!$sb.length || !mobileQuery.matches) return;
        var $overlay = getSidebarPopup(), $items = $overlay.find('.cdl-menu-section-items').empty();
        activeHeader = $page.find('.cdl-management-header').first();
        menuTrigger = activeHeader.find('.cdl-sidebar-toggle').first();
        if (!menuTrigger.length) return;
        var current = $sb.attr('data-cdl-menu-section') || 'brain';
        var title = activeHeader.find('[data-cdl-menu-view="' + current + '"]').text().trim() || menuLabel;
        $overlay.find('.cdl-sidebar-popup-head-title').text(title);
        $sb.children('.cdl-settings-sidebar-group, .cdl-settings-sidebar-footer-link').each(function() {
            $items.append($(this).clone(false));
        });
        prepareGroups($items);
        $items.off('click.cdlMenuLink').on('click.cdlMenuLink','a.cdl-settings-sidebar-item, .cdl-sidebar-child-link',function(e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || $(e.target).closest('label,input,button').length) return;
            e.preventDefault();
            var href = $(this).attr('href') || '', filter = $(this).attr('data-filter') || '';
            closeSidebarPopup();
            if (filter && current === 'modules') {
                var $real = $sb.find('[data-filter]').filter(function(){return $(this).attr('data-filter') === filter;}).first();
                if ($real.length) { $real.trigger('click'); return; }
            }
            if (href && href !== '#') {
                if (typeof window.codelaNavigateToUrl === 'function') window.codelaNavigateToUrl(href,true);
                else window.location.href = href;
            }
        });
        if (document.body.classList.contains('codela-standalone-brain')) {
            var home = activeHeader.find('.cdl-workspace-brand').attr('href');
            if (home) $items.append($('<a class="cdl-settings-sidebar-footer-link"></a>').attr('href',home).text(i18n.backToSite || '← Siteye dön'));
        }
        clearTimeout(closeTimer);
        if (!$overlay.hasClass('is-open')) previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        menuTrigger.attr({'aria-expanded':'true','aria-label':closeLabel});
        document.body.classList.add('cdl-context-menu-open');
        activeHeader.addClass('cdl-menu-header-active');
        updateMenuPosition();
        $overlay.css('display','flex').attr('aria-hidden','false');
        $overlay[0].offsetWidth;
        $overlay.addClass('is-open');
        $items.scrollTop(0);
    }

    function closeSidebarPopup(restoreFocus) {
        var $overlay = $('#cdl-sidebar-popup-overlay');
        if (!$overlay.hasClass('is-open')) return;
        document.body.style.overflow = previousOverflow || '';
        if (menuTrigger) {
            menuTrigger.attr({'aria-expanded':'false','aria-label':menuLabel});
            if (restoreFocus !== false) menuTrigger.trigger('focus');
        }
        $overlay.removeClass('is-open').attr('aria-hidden','true');
        if (activeHeader) activeHeader.removeClass('cdl-menu-header-active');
        document.body.classList.remove('cdl-context-menu-open');
        clearTimeout(closeTimer);
        closeTimer = setTimeout(function(){ $overlay.css('display','none'); }, 240);
    }

    function initSidebarToggle($page) {
        $page.toggleClass('cdl-has-mobile-menu', !!$page.find('.cdl-settings-sidebar').length);
    }

    function bindPageEvents($page) {
        $page.off('click.cdlMobileToggle').on('click.cdlMobileToggle','.cdl-management-header .cdl-sidebar-toggle',function(e) {
            e.preventDefault();
            if ($('#cdl-sidebar-popup-overlay').hasClass('is-open')) closeSidebarPopup();
            else openSidebarPopup($page.find('.cdl-settings-sidebar').first(),$page);
        });
        // Capture header actions before the SPA router or search controller.
        var header = $page.find('.cdl-management-header')[0];
        if (header && !header.cdlMenuBound) {
            header.cdlMenuBound = true;
            header.addEventListener('click',function(e){
                if (e.target.closest('[data-cdl-menu-view], [data-cdl-search-toggle], .cdl-workspace-account, .cdl-workspace-brand')) closeSidebarPopup(false);
            },true);
        }
    }

    $(document).on('codela:page-init', function(e,$page) {
        closeSidebarPopup(false);
        initSidebarToggle($page);
        bindPageEvents($page);
    });
    $(function(){
        var $page = $('.codela-wrap').first();
        if ($page.length) { initSidebarToggle($page); bindPageEvents($page); }
    });
    window.addEventListener('popstate',function(){closeSidebarPopup(false);});
    window.addEventListener('resize',function(){
        if ($('#cdl-sidebar-popup-overlay').hasClass('is-open')) updateMenuPosition();
    });
    mobileQuery.addEventListener('change',function(e){if(!e.matches) closeSidebarPopup(false);});
    window.CdlMobile = {openSidebarPopup:openSidebarPopup,closeSidebarPopup:closeSidebarPopup,initSidebarToggle:initSidebarToggle};
})(jQuery);
