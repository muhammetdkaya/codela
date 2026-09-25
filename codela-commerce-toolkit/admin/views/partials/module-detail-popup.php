<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$popup_i18n = [
    'free'          => __( 'Free',                    'codela-commerce-toolkit' ),
    'active'        => __( 'Active',                  'codela-commerce-toolkit' ),
    'inactive'      => __( 'Inactive',                'codela-commerce-toolkit' ),
    'justNow'       => __( 'Just now',                'codela-commerce-toolkit' ),
    'minAgo'        => __( 'min ago',                 'codela-commerce-toolkit' ),
    'hrAgo'         => __( 'hr ago',                  'codela-commerce-toolkit' ),
    'daysAgo'       => __( 'days ago',                'codela-commerce-toolkit' ),
    'actionsIn7d'   => __( 'actions in last 7 days',  'codela-commerce-toolkit' ),
    'subModules'    => __( 'Sub-modules',             'codela-commerce-toolkit' ),
    'configure'     => __( 'Configure',               'codela-commerce-toolkit' ),
    'config'        => __( 'Config',                  'codela-commerce-toolkit' ),
    'close'         => __( 'Close',                   'codela-commerce-toolkit' ),
    'parentOff'     => __( 'Main module is off. Your sub-module selections are preserved.', 'codela-commerce-toolkit' ),
    'selectChildren'=> __( 'Select the sub-modules you want to enable.', 'codela-commerce-toolkit' ),
    'enableChildren'=> __( 'Enable all sub-modules', 'codela-commerce-toolkit' ),
    'disableChildren'=> __( 'Disable all sub-modules', 'codela-commerce-toolkit' ),
    'settingsBase'  => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' ),
];
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>

<div id="cdl-mdp-overlay" class="cdl-mdp-overlay-wrap" style="display:none;">
    <div id="cdl-mdp-card">
        <div id="cdl-mdp-header">
            <button type="button" id="cdl-mdp-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
            <div id="cdl-mdp-header-content">
                <span id="cdl-mdp-icon"></span>
                <h3 id="cdl-mdp-title"></h3>
                <div id="cdl-mdp-badges"></div>
            </div>
        </div>
        <p id="cdl-mdp-desc"></p>
        <div id="cdl-mdp-children">
            <div class="cdl-mdp-section-label"><?php esc_html_e( 'Sub-modules', 'codela-commerce-toolkit' ); ?></div>
            <div id="cdl-mdp-children-list"></div>
        </div>
        <div id="cdl-mdp-footer">
            <a id="cdl-mdp-btn-configure" href="#" class="button button-primary" style="display:none;"><?php esc_html_e( 'Configure', 'codela-commerce-toolkit' ); ?> →</a>
        </div>
    </div>
</div>

<?php codela_enqueue_inline_style( 'codela-inline-style-70c64c932a', codela_capture_output( static function() { ?>.cdl-mdp-overlay-wrap { position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 99999; background: rgba(15, 23, 42, 0.4); backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px); display: flex; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.25s ease; pointer-events: none; }
.cdl-mdp-overlay-wrap.is-open { opacity: 1; pointer-events: all; }
#cdl-mdp-card { background: #ffffff; border-radius: 20px; width: 100%; max-width: 460px; max-height: 90vh; overflow-y: auto; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); transform: scale(0.95) translateY(15px); transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1); display: flex; flex-direction: column; }
.cdl-mdp-overlay-wrap.is-open #cdl-mdp-card { transform: scale(1) translateY(0); }
#cdl-mdp-header { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 36px 24px 24px; border-bottom: 1px solid #f1f5f9; text-align: center; }
#cdl-mdp-header-content { display: flex; flex-direction: column; align-items: center; gap: 10px; width: 100%; }
#cdl-mdp-icon { display: flex; align-items: center; justify-content: center; width: 60px; height: 60px; background: #0866fe; color: #fff; border: 1px solid rgba(0,0,0,0.08); border-radius: 16px; flex-shrink: 0; margin-bottom: 4px; box-shadow: 0 6px 16px rgba(0,0,0,0.06); }
#cdl-mdp-icon svg { width: 30px; height: 30px; color: inherit; }
#cdl-mdp-title { margin: 0; font-size: 20px; font-weight: 700; color: #0f172a; line-height: 1.2; }
#cdl-mdp-badges { display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; align-items: center; margin-top: 2px; }
#cdl-mdp-close { position: absolute; top: 16px; right: 16px; background: #f1f5f9; border: none; color: #64748b; cursor: pointer; padding: 0; display: flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; flex-shrink: 0; transition: all 0.2s; }
#cdl-mdp-close:hover { background: #e2e8f0; color: #ef4444; }
#cdl-mdp-desc { margin: 0; padding: 20px 24px 0; font-size: 13.5px; line-height: 1.6; color: #64748b; text-align: center; }
#cdl-mdp-children { padding: 20px 24px 0; }
.cdl-mdp-section-label { font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #94a3b8; margin-bottom: 8px; }
#cdl-mdp-children-list { display: flex; flex-direction: column; gap: 6px; }
.cdl-mdp-child-row { display: flex; align-items: center; gap: 9px; padding: 10px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid #e2e8f0; }
.cdl-mdp-child-name { flex: 1; font-size: 13px; font-weight: 600; color: #0f172a; }
.cdl-mdp-child-config { font-size: 11px; font-weight: 600; color: #0866fe; text-decoration: none; white-space: nowrap; }
.cdl-mdp-child-config:hover { text-decoration: underline; }
#cdl-mdp-footer { display: flex; align-items: center; justify-content: center; gap: 10px; padding: 20px 24px; border-top: 1px solid #e2e8f0; margin-top: 20px; }
#cdl-mdp-footer:empty { display: none; }
@media screen and (max-width: 782px) { .cdl-mdp-overlay-wrap { padding: 16px !important; box-sizing: border-box !important; } }<?php } )  ); ?>

<?php codela_enqueue_inline_script( 'codela-inline-script-4ecf416033', codela_capture_output( function() use ( $popup_i18n ) { ?>jQuery(function($) {
    var popupI18n = <?php echo wp_json_encode( $popup_i18n ); ?>;
    
    // Document-level listener remains valid after AJAX replaces module elements.
    $(document)
        .off('click.cdlPopup')
        .on('click.cdlPopup', '.cdl-has-detail', function(e) {
            if ($(e.target).closest('label, input, button, a, .codela-switch, .codela-slider, .codela-module-toggle').length) return;
            e.preventDefault();
            try {
                var moduleData = JSON.parse($(this).attr('data-module-info'));
                openCodelaPopup(moduleData, this);
            } catch(err) { console.error('Codela: Invalid module data', err); }
        });

    $(document)
        .off('click.cdlPopupClose')
        .on('click.cdlPopupClose', '#cdl-mdp-close, .cdl-mdp-overlay-wrap', function(e) {
            if (e.target === this || $(this).closest('#cdl-mdp-close').length) closeCodelaPopup();
        });

    $(document).off('keydown.cdlPopup').on('keydown.cdlPopup', function(e) {
        if (e.key === 'Escape') closeCodelaPopup();
    });

    function getBadge(cls, label) { return '<span class="codela-badge ' + cls + '">' + label + '</span>'; }

    function openCodelaPopup(data, srcCard) {
        var $overlay = $('.cdl-mdp-overlay-wrap').last();
        if (!$overlay.length) return;

        $overlay.find('#cdl-mdp-icon').html(srcCard ? $(srcCard).find('.wmc-icon').html() : '');
        $overlay.find('#cdl-mdp-title').text(data.title || '');
        $overlay.find('#cdl-mdp-desc').text(data.subtitle || '');
        
        var b = getBadge('codela-badge-free', popupI18n.free);
        b += getBadge(data.active ? 'codela-badge-active' : 'codela-badge-passive', data.active ? popupI18n.active : popupI18n.inactive);
        $overlay.find('#cdl-mdp-badges').html(b);

        var $childWrap = $overlay.find('#cdl-mdp-children');
        var $childList = $overlay.find('#cdl-mdp-children-list').empty();

        if (data.is_group && data.children && data.children.length) {
            var $hint = $('<p class="cdl-group-hint"></p>').attr('data-group-slug', data.slug)
                .attr('data-children', data.children.map(function(c){ return c.slug; }).join(','))
                .text(data.active ? popupI18n.selectChildren : popupI18n.parentOff)
                .toggle(!data.active || !data.children.some(function(c){ return c.selected; }));
            $childList.append($hint);
            var $bulk = $('<div class="cdl-group-actions"></div>').appendTo($childList);
            [true, false].forEach(function(enable){
                $('<button type="button" class="button cdl-group-toggle-children"></button>')
                    .attr('data-group-slug', data.slug).attr('data-active', enable ? '1' : '0')
                    .attr('data-parent-paused', data.active ? '0' : '1').prop('disabled', !data.active)
                    .text(enable ? popupI18n.enableChildren : popupI18n.disableChildren).appendTo($bulk);
            });
            $.each(data.children, function(index, c) {
                var cfg    = c.page ? '<a href="' + popupI18n.settingsBase + c.slug + '" class="cdl-mdp-child-config"' + (c.active ? '' : ' style="display:none"') + ' data-codela-stop-click>' + popupI18n.config + ' →</a>' : '';
                var toggle = (!c.disabled) ? '<label class="codela-switch' + (c.paused ? ' cdl-module-paused' : '') + '" style="transform:scale(.78);transform-origin:right center;" data-codela-stop-click><input class="codela-module-toggle" type="checkbox" data-slug="' + c.slug + '" data-parent-paused="' + (c.paused ? '1' : '0') + '"' + (c.selected ? ' checked' : '') + (c.paused ? ' disabled' : '') + '><span class="codela-slider"></span></label>' : '';
                var rowClass = 'cdl-mdp-child-row';
                $childList.append('<div class="' + rowClass + '"><span class="cdl-mdp-child-name">' + c.title + '</span>' + cfg + toggle + '</div>');
                $childList.children().last().find('input').attr('aria-label', c.title)
                    .closest('label').attr('title', c.paused ? popupI18n.parentOff : c.title);
            });
            $childWrap.show();
        } else {
            $childWrap.hide();
        }

        var $btnCfg = $overlay.find('#cdl-mdp-btn-configure');
        if (data.active && data.has_page && !data.is_group) {
            $btnCfg.attr('href', data.settings_url).css('display', 'inline-flex');
        } else {
            $btnCfg.hide();
        }

        $overlay.css({ display: 'flex', pointerEvents: 'all' });
        $overlay[0].offsetWidth; 
        $overlay.addClass('is-open');
    }

    function closeCodelaPopup() {
        var $overlay = $('.cdl-mdp-overlay-wrap');
        $overlay.removeClass('is-open').css('pointerEvents', 'none');
        setTimeout(function() { $overlay.hide(); }, 250);
    }
});<?php } )  ); ?>
