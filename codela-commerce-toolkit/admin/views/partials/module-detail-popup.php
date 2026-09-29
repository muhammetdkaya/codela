<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$popup_i18n = [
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
    'enableChildren'=> __( 'Enable all', 'codela-commerce-toolkit' ),
    'disableChildren'=> __( 'Disable all', 'codela-commerce-toolkit' ),
    'setupRequired' => __( 'Setup required', 'codela-commerce-toolkit' ),
    'error'         => __( 'Error', 'codela-commerce-toolkit' ),
    'overview'      => __( 'Overview', 'codela-commerce-toolkit' ),
    'preview'       => __( 'Preview', 'codela-commerce-toolkit' ),
    'customer' => __( 'Customer view', 'codela-commerce-toolkit' ),
    'admin' => __( 'Administrator view', 'codela-commerce-toolkit' ),
    'message' => __( 'Message example', 'codela-commerce-toolkit' ),
    'data' => __( 'Data output', 'codela-commerce-toolkit' ),
    'flow' => __( 'Automation example', 'codela-commerce-toolkit' ),
    'product' => __( 'Product page', 'codela-commerce-toolkit' ),
    'accountProduct' => __( 'My Account and product page', 'codela-commerce-toolkit' ),
    'checkout' => __( 'Checkout', 'codela-commerce-toolkit' ),
    'order' => __( 'Order details', 'codela-commerce-toolkit' ),
    'settingsBase'  => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' ),
];
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>

<div id="cdl-mdp-overlay" class="cdl-mdp-overlay-wrap" style="display:none;">
    <div id="cdl-mdp-card" role="dialog" aria-modal="true" aria-labelledby="cdl-mdp-title" aria-describedby="cdl-mdp-desc" tabindex="-1">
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
        <div id="cdl-mdp-content">
        <div id="cdl-mdp-children">
            <div class="cdl-mdp-section-head">
                <div class="cdl-mdp-section-label"><?php esc_html_e( 'Sub-modules', 'codela-commerce-toolkit' ); ?></div>
                <span id="cdl-mdp-bulk-slot"></span>
            </div>
            <div id="cdl-mdp-children-list"></div>
        </div>
        <div id="cdl-mdp-preview" hidden>
            <button type="button" id="cdl-mdp-preview-back">← <?php esc_html_e( 'Back to sub-modules', 'codela-commerce-toolkit' ); ?></button>
            <div class="cdl-mdp-preview-heading"><span><?php echo esc_html_x( 'Preview', 'module popup tab', 'codela-commerce-toolkit' ); ?></span><span class="cdl-mdp-sample-badge"><?php esc_html_e( 'Sample data', 'codela-commerce-toolkit' ); ?></span></div>
            <h4 id="cdl-mdp-preview-title"></h4>
            <p id="cdl-mdp-preview-context"></p>
            <div class="cdl-mdp-stage">
            <div id="cdl-mdp-pv-status" role="status" aria-live="polite">
                <span class="cdl-mdp-pv-loading"><?php esc_html_e( 'Loading...', 'codela-commerce-toolkit' ); ?></span>
                <span class="cdl-mdp-pv-error" hidden><?php esc_html_e( 'An error occurred', 'codela-commerce-toolkit' ); ?></span>
                <button type="button" class="cdl-mdp-pv-retry" hidden><?php esc_html_e( 'Try again', 'codela-commerce-toolkit' ); ?></button>
            </div>
            <iframe id="cdl-mdp-pv-frame" title="<?php esc_attr_e( 'Module preview', 'codela-commerce-toolkit' ); ?>" sandbox="allow-scripts" hidden></iframe>
            </div>
            <p class="cdl-mdp-pv-note"><?php esc_html_e( 'Sample data. No changes are saved.', 'codela-commerce-toolkit' ); ?></p>
        </div>
        </div>
        <div id="cdl-mdp-footer">
            <a id="cdl-mdp-btn-configure" href="#" class="button button-primary" style="display:none;"><?php esc_html_e( 'Configure', 'codela-commerce-toolkit' ); ?> →</a>
        </div>
    </div>
</div>

<?php codela_enqueue_inline_style( 'codela-inline-style-70c64c932a', codela_capture_output( static function() { ?>.cdl-mdp-overlay-wrap { position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 99999; background: rgba(15, 23, 42, 0.4); backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px); display: flex; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.25s ease; pointer-events: none; }
.cdl-mdp-overlay-wrap.is-open { opacity: 1; pointer-events: all; }
#cdl-mdp-card { background: #ffffff; border-radius: 20px; width: 100%; max-width: 460px; transition: max-width .25s ease; max-height: 90vh; overflow-y: auto; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); padding-bottom: 24px; box-sizing: border-box; transform: scale(0.95) translateY(15px); transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1); display: flex; flex-direction: column; }
.cdl-mdp-overlay-wrap.is-open #cdl-mdp-card { transform: scale(1) translateY(0); }
/* One screen: each feature card carries its own switch and preview; the
   plain child list stays in the DOM as the control source but is hidden. */
#cdl-mdp-card.has-preview { max-width: 640px; }

#cdl-mdp-card.has-preview #cdl-mdp-children .cdl-mdp-section-head { margin-bottom: 0; }
#cdl-mdp-preview { padding: 12px 24px 0; }
#cdl-mdp-preview[hidden] { display: none; }
.cdl-mdp-pv-note { margin: 10px 0 0; color: #94a3b8; font-size: 11.5px; line-height: 1.45; text-align: center; }
#cdl-mdp-pv-frame { display: block; width: 100%; height: 320px; border: 0; background: transparent; }
.cdl-mdp-pv-cta { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 0 0 12px; padding: 12px 14px; border: 1px solid #fde68a; border-radius: 12px; background: #fffbeb; color: #78350f; font-size: 13px; }
.cdl-mdp-pv-cta[hidden] { display: none; }
.cdl-mdp-pv-enable { flex-shrink: 0; padding: 8px 14px; border: 0; border-radius: 8px; background: var(--accent, #3858e9); color: #fff; font-size: 13px; font-weight: 600; cursor: pointer; }
@media (prefers-reduced-motion: reduce) { #cdl-mdp-card { transition: none; } }
#cdl-mdp-header { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 36px 24px 24px; border-bottom: 1px solid #f1f5f9; text-align: center; }
#cdl-mdp-header-content { display: flex; flex-direction: column; align-items: center; gap: 10px; width: 100%; }
#cdl-mdp-icon { display: flex; align-items: center; justify-content: center; width: 60px; height: 60px; background: #f1f5f9; color: #64748b; border: 1px solid rgba(15,23,42,0.08); border-radius: 16px; flex-shrink: 0; margin-bottom: 4px; box-shadow: none; transition: background-color .25s ease, border-color .25s ease, color .25s ease, box-shadow .25s ease; }
#cdl-mdp-icon[data-state="active"] { background: var(--cdl-module-active-green, #34c759); border-color: var(--cdl-module-active-green, #34c759); color: #fff; box-shadow: 0 6px 16px rgba(48,209,88,0.2); }
#cdl-mdp-icon[data-state="setup"] { background: #d99a20; border-color: #d99a20; color: #fff; box-shadow: 0 6px 16px rgba(217,154,32,0.2); }
@media (prefers-reduced-motion: reduce) { #cdl-mdp-icon { transition: none; } }
#cdl-mdp-icon svg { width: 30px; height: 30px; color: inherit; }
#cdl-mdp-title { margin: 0; font-size: 20px; font-weight: 700; color: #0f172a; line-height: 1.2; }
#cdl-mdp-badges { display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; align-items: center; margin-top: 2px; }
#cdl-mdp-close { position: absolute; top: 16px; right: 16px; background: #f1f5f9; border: none; color: #64748b; cursor: pointer; padding: 0; display: flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; flex-shrink: 0; transition: all 0.2s; }
#cdl-mdp-close:hover { background: #e2e8f0; color: #ef4444; }
#cdl-mdp-desc { margin: 0; padding: 20px 24px 0; font-size: 13.5px; line-height: 1.6; color: #64748b; text-align: center; }
#cdl-mdp-children { padding: 20px 24px 0; }
.cdl-mdp-section-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
.cdl-mdp-section-label { font-size: 12px; font-weight: 600; color: #64748b; }
.cdl-mdp-bulk { background: none; border: 0; padding: 2px 0; margin: 0; font-size: 12px; font-weight: 600; color: var(--accent, #3858e9); cursor: pointer; }
.cdl-mdp-bulk:hover { text-decoration: underline; }
.cdl-mdp-bulk:focus-visible { outline: 2px solid var(--accent, #3858e9); outline-offset: 2px; border-radius: 4px; }
.cdl-mdp-bulk:disabled { color: #94a3b8; cursor: not-allowed; text-decoration: none; }
#cdl-mdp-children-list .cdl-group-hint { margin: 0 0 8px; }
#cdl-mdp-children-list { display: flex; flex-direction: column; gap: 6px; }
.cdl-mdp-child-row { display: flex; align-items: center; gap: 9px; padding: 10px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid #e2e8f0; }
.cdl-mdp-child-name { flex: 1; font-size: 13px; font-weight: 600; color: #0f172a; }
.cdl-mdp-child-config { font-size: 11px; font-weight: 600; color: var(--accent, #3858e9); text-decoration: none; white-space: nowrap; }
.cdl-mdp-child-config:hover { text-decoration: underline; }
#cdl-mdp-footer { display: flex; align-items: center; justify-content: center; gap: 10px; padding: 20px 24px 0; border-top: 1px solid #e2e8f0; margin-top: 20px; }
#cdl-mdp-footer:empty { display: none; }
.cdl-mdp-overlay-wrap { transition: opacity .15s ease; }
#cdl-mdp-card, .cdl-mdp-overlay-wrap.is-open #cdl-mdp-card { transform: none; transition: none; }
#cdl-mdp-card { max-height: min(90vh, 900px); max-height: min(90dvh, 900px); overflow: hidden; padding-bottom: 0; }
#cdl-mdp-header { flex-shrink: 0; padding: 18px 56px 18px 20px; text-align: left; align-items: stretch; }
#cdl-mdp-header-content { flex-direction: row; justify-content: flex-start; gap: 12px; }
#cdl-mdp-icon { width: 40px; height: 40px; border-radius: 11px; margin: 0; }
#cdl-mdp-icon svg { width: 22px; height: 22px; }
#cdl-mdp-title { font-size: 18px; flex: 1; min-width: 0; }
#cdl-mdp-badges { margin: 0; }
#cdl-mdp-badges:empty { display: none; }
#cdl-mdp-content { overflow-y: auto; overscroll-behavior: contain; min-height: 0; padding-bottom: 20px; }
#cdl-mdp-desc { padding: 14px 20px 0; text-align: left; }
#cdl-mdp-children { padding: 16px 20px 0; }
#cdl-mdp-preview { padding: 16px 20px 0; }
.cdl-mdp-preview-label { font-size: 12px; font-weight: 650; color: #334155; }
.cdl-mdp-pv-note { margin: 4px 0 14px; text-align: left; color: #64748b; }
#cdl-mdp-pv-frame[hidden], #cdl-mdp-pv-status[hidden], #cdl-mdp-pv-status [hidden] { display: none; }
#cdl-mdp-pv-status { min-height: 160px; display: flex; align-items: center; justify-content: center; gap: 12px; border: 1px solid #e3e3e8; border-radius: 14px; background: #fbfbfd; color: #64748b; font-size: 13px; }
.cdl-mdp-pv-retry { border: 1px solid #cbd5e1; border-radius: 8px; padding: 6px 10px; background: #fff; cursor: pointer; }
#cdl-mdp-footer { flex-shrink: 0; justify-content: flex-end; padding: 14px 20px; margin: 0; background: #fff; }
@media screen and (max-width: 782px) { .cdl-mdp-overlay-wrap { padding: 12px !important; box-sizing: border-box !important; } #cdl-mdp-header-content { flex-wrap: wrap; } #cdl-mdp-badges { margin-left: 52px; } }

/* Module controls and the read-only output occupy separate surfaces. */
#cdl-mdp-card{max-width:620px}
#cdl-mdp-card.has-preview{max-width:780px}
#cdl-mdp-card.is-group.has-preview{max-width:1040px}
#cdl-mdp-desc{padding:14px 20px;flex-shrink:0}
#cdl-mdp-content{display:flex;padding-bottom:0}
#cdl-mdp-children{flex:1;min-width:0;padding:6px 20px 22px}
#cdl-mdp-card.is-group.has-preview #cdl-mdp-children{flex:0 0 30%;box-sizing:border-box;padding-right:16px}
#cdl-mdp-children-list{gap:8px}
.cdl-mdp-child-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px 14px;padding:15px;border:1px solid #e3e7ec;border-radius:12px;background:#fff}
.cdl-mdp-child-row.is-preview-selected{border-color:#a8b8ce;background:#f5f8fc}
.cdl-mdp-child-name{min-width:0;line-height:1.45}
.cdl-mdp-child-actions{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:12px}
.cdl-mdp-child-preview{display:inline-flex;align-items:center;gap:6px;border:0;background:none;padding:0;color:#334155;font:inherit;font-size:12px;cursor:pointer}
.cdl-mdp-child-preview svg{width:16px;height:16px}
.cdl-mdp-child-preview[aria-pressed="true"]{color:var(--accent,#3858e9);font-weight:650}
#cdl-mdp-preview{flex:1;min-width:0;padding:20px 24px;background:#f1f3f5;border-top:1px solid #e6e9ed}
#cdl-mdp-card.is-group.has-preview #cdl-mdp-preview{border-top:0;border-left:1px solid #e6e9ed}
.cdl-mdp-preview-heading{display:flex;align-items:center;justify-content:space-between;gap:10px;color:#64748b;font-size:11px;font-weight:600}
.cdl-mdp-sample-badge{padding:3px 8px;border:1px solid #d8dee6;border-radius:99px;background:#fff;color:#64748b;font-size:10px;white-space:nowrap}
#cdl-mdp-preview-title{margin:12px 0 3px;font-size:15px;line-height:1.4;color:#334155}
#cdl-mdp-preview-context{margin:0 0 18px;color:#64748b;font-size:12px;line-height:1.5}
.cdl-mdp-stage{max-width:560px;margin:0 auto;background:#fff;border:1px solid #dfe4ea;border-radius:10px;overflow:hidden;box-shadow:0 6px 18px rgba(31,41,55,.04)}
#cdl-mdp-pv-status{border:0;border-radius:0;background:#fff}
#cdl-mdp-pv-frame{background:#fff}
.cdl-mdp-pv-note{text-align:center;color:#7b8794;font-size:11px;margin:12px 0 0}
#cdl-mdp-preview-back{display:none;border:0;padding:0;background:none;color:#334155;font:inherit;font-size:12px;cursor:pointer;margin-bottom:16px}
@media(max-width:700px){#cdl-mdp-card.is-group.has-preview #cdl-mdp-children{display:none}#cdl-mdp-card.is-group.has-preview #cdl-mdp-preview-back{display:inline-flex}#cdl-mdp-card.is-group.has-preview #cdl-mdp-preview{border-left:0;border-top:1px solid #e6e9ed}#cdl-mdp-preview{padding:16px}}

/* ── Polish layer ──────────────────────────────────────────────────
   Independent scroll areas (list and preview scroll on their own, so the
   preview surface is always painted to the bottom), an expanding dialog
   when a preview opens, and calm transitions between features. */
#cdl-mdp-card,.cdl-mdp-overlay-wrap.is-open #cdl-mdp-card{transition:max-width .38s cubic-bezier(.2,.8,.2,1)}
#cdl-mdp-content{flex:1 1 auto;min-height:0;overflow:hidden;padding-bottom:0;display:flex}
#cdl-mdp-children{flex:1 1 100%;min-height:0;overflow-y:auto;overscroll-behavior:contain;transition:flex-basis .38s cubic-bezier(.2,.8,.2,1)}
#cdl-mdp-card.is-group.has-preview #cdl-mdp-children{flex:0 0 30%}
#cdl-mdp-preview{min-height:0;overflow-y:auto;overscroll-behavior:contain;display:flex;flex-direction:column}
#cdl-mdp-preview:not([hidden]){animation:cdlPvIn .34s cubic-bezier(.2,.8,.2,1) both}
@keyframes cdlPvIn{from{opacity:0;transform:translateX(18px)}to{opacity:1;transform:none}}
.cdl-mdp-stage{flex-shrink:0;width:100%;transition:opacity .2s ease}
#cdl-mdp-preview[aria-busy="true"] .cdl-mdp-stage{opacity:.75}
#cdl-mdp-pv-frame:not([hidden]){animation:cdlPvFade .22s ease both}
@keyframes cdlPvFade{from{opacity:0}to{opacity:1}}
#cdl-mdp-card.is-group.has-preview .cdl-mdp-child-row{cursor:pointer;transition:border-color .15s ease,background-color .15s ease}
#cdl-mdp-card.is-group.has-preview .cdl-mdp-child-row:not(.is-preview-selected):hover{border-color:#c5d0dd;background:#fafbfd}
@media(max-width:700px){#cdl-mdp-card.is-group.has-preview #cdl-mdp-children{flex-basis:auto}}
@media(prefers-reduced-motion:reduce){#cdl-mdp-card,.cdl-mdp-overlay-wrap.is-open #cdl-mdp-card,#cdl-mdp-children,.cdl-mdp-stage{transition:none}#cdl-mdp-preview:not([hidden]),#cdl-mdp-pv-frame:not([hidden]){animation:none}}
<?php } )  ); ?>

<?php codela_enqueue_inline_script( 'codela-inline-script-4ecf416033', codela_capture_output( function() use ( $popup_i18n ) { ?>jQuery(function($) {
    var popupI18n = <?php echo wp_json_encode( $popup_i18n ); ?>;
    var closeTimer = null, previewTimer = null, returnFocus = null;

    function startPreview(url) {
        clearTimeout(previewTimer);
        var $overlay = $('.cdl-mdp-overlay-wrap').last();
        var $old = $overlay.find('#cdl-mdp-pv-frame');
        // Hold the stage at the previous preview's height while the next one loads.
        var lastHeight = $old.is(':visible') ? Math.round($old.outerHeight()) : 0;
        $overlay.find('#cdl-mdp-pv-status').css('min-height', lastHeight > 160 ? lastHeight + 'px' : '');
        // A new browsing context cannot flash the previous module or accept its late messages.
        var $frame = $('<iframe>', { id: 'cdl-mdp-pv-frame', title: $old.attr('title'), sandbox: 'allow-scripts', hidden: true });
        $old.replaceWith($frame);
        var $status = $overlay.find('#cdl-mdp-pv-status').prop('hidden', !url);
        $status.find('.cdl-mdp-pv-loading').prop('hidden', false);
        $status.find('.cdl-mdp-pv-error, .cdl-mdp-pv-retry').prop('hidden', true);
        $overlay.find('#cdl-mdp-preview').attr('aria-busy', url ? 'true' : 'false');
        $overlay.data('preview-url', url || '');
        if (!url) return;
        $frame.attr('src', url);
        previewTimer = setTimeout(function(){
            if ($frame[0] !== document.getElementById('cdl-mdp-pv-frame')) return;
            $status.find('.cdl-mdp-pv-loading').prop('hidden', true);
            $status.find('.cdl-mdp-pv-error, .cdl-mdp-pv-retry').prop('hidden', false);
            $overlay.find('#cdl-mdp-preview').attr('aria-busy', 'false');
        }, 15000);
    }
    $(document).off('click.cdlPreviewRetry').on('click.cdlPreviewRetry', '.cdl-mdp-pv-retry', function(){
        startPreview($('.cdl-mdp-overlay-wrap').last().data('preview-url'));
    });
    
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

    $(document).off('codela:open-module-detail.cdlPopup').on('codela:open-module-detail.cdlPopup', function(e, card){
        try { openCodelaPopup(JSON.parse($(card).attr('data-module-info')), card); } catch(err) {}
    });

    $(document)
        .off('click.cdlPopupClose')
        .on('click.cdlPopupClose', '#cdl-mdp-close, .cdl-mdp-overlay-wrap', function(e) {
            if (e.target === this || $(this).closest('#cdl-mdp-close').length) closeCodelaPopup();
        });

    $(document).off('keydown.cdlPopup').on('keydown.cdlPopup', function(e) {
        if (e.key === 'Escape') closeCodelaPopup();
    });

    function previewContext(slug) {
        if (['email','sms','whatsapp','stock-alert','delay-monitor','payment-reminder','cart-recovery','review-request'].indexOf(slug) !== -1) return popupI18n.message;
        if (['accounting-export','marketplace-sync'].indexOf(slug) !== -1) return popupI18n.data;
        if (slug === 'webhooks') return popupI18n.flow;
        if (slug === 'fraud') return popupI18n.admin + ' · ' + popupI18n.order;
        if (['checkout-pro','address','gift-wrap'].indexOf(slug) !== -1) return popupI18n.customer + ' · ' + popupI18n.checkout;
        if (slug === 'store-appearance') return popupI18n.customer + ' · ' + popupI18n.accountProduct;
        if (['live-visitor','delivery-eta','urgency-badge','trust-badges','taksit','quote-pdf'].indexOf(slug) !== -1) return popupI18n.customer + ' · ' + popupI18n.product;
        return popupI18n.customer + ' · ' + popupI18n.order;
    }
    function selectPreview(slug, title) {
        var $o = $('.cdl-mdp-overlay-wrap').last(), data = $o.data('module') || {};
        if (!data.preview_url) return;
        var $current = $o.find('.cdl-mdp-child-row.is-preview-selected');
        if ($current.length && $current.attr('data-child-slug') === slug && $o.find('#cdl-mdp-pv-frame').attr('src')) return;
        if (data.is_group && !(data.children || []).some(function(c){return c.slug === slug;})) return;
        var url = new URL(data.preview_url, window.location.href);
        url.searchParams.set('feature', slug);
        $o.find('#cdl-mdp-card').addClass('has-preview');
        $o.find('#cdl-mdp-preview').prop('hidden', false);
        $o.find('#cdl-mdp-preview-title').text(title || data.title);
        $o.find('#cdl-mdp-preview-context').text(previewContext(slug));
        $o.find('.cdl-mdp-child-row').each(function(){
            var selected = $(this).attr('data-child-slug') === slug;
            $(this).toggleClass('is-preview-selected', selected).find('.cdl-mdp-child-preview').attr('aria-pressed', selected ? 'true' : 'false');
        });
        $o.find('#cdl-mdp-content').scrollTop(0);
        startPreview(url.toString());
    }
    $(document).off('click.cdlChildPreview').on('click.cdlChildPreview', '.cdl-mdp-child-preview', function(){
        selectPreview($(this).attr('data-slug'), $(this).closest('.cdl-mdp-child-row').find('.cdl-mdp-child-name').text());
    });
    // While a preview is open, the whole row selects its feature; switches and
    // links inside the row keep their own behaviour.
    $(document).off('click.cdlRowPreview').on('click.cdlRowPreview', '#cdl-mdp-card.is-group.has-preview .cdl-mdp-child-row', function(e){
        if ($(e.target).closest('a, label, input, button, .codela-switch').length) return;
        var slug = $(this).attr('data-child-slug');
        if (slug) selectPreview(slug, $(this).find('.cdl-mdp-child-name').text());
    });
    $(document).off('click.cdlPreviewBack').on('click.cdlPreviewBack', '#cdl-mdp-preview-back', function(){
        var $o = $('.cdl-mdp-overlay-wrap').last(), $selected = $o.find('.cdl-mdp-child-preview[aria-pressed="true"]');
        startPreview('');
        $o.find('#cdl-mdp-card').removeClass('has-preview');
        $o.find('#cdl-mdp-preview').prop('hidden', true);
        $o.find('.cdl-mdp-child-row').removeClass('is-preview-selected').find('.cdl-mdp-child-preview').attr('aria-pressed','false');
        $selected.trigger('focus');
    });
    // The sandboxed preview reports its content height; size the frame to it.
    $(window).off('message.cdlPreview').on('message.cdlPreview', function(ev){
        var d = ev.originalEvent && ev.originalEvent.data;
        var frame = document.getElementById('cdl-mdp-pv-frame');
        if (!d || !frame || ev.originalEvent.source !== frame.contentWindow) return;
        if (typeof d.codelaPreviewHeight === 'number') {
            frame.style.height = Math.max(120, Math.min(12000, d.codelaPreviewHeight)) + 'px';
        }
        if (d.codelaPreviewReady) {
            clearTimeout(previewTimer);
            $(frame).prop('hidden', false);
            $('#cdl-mdp-pv-status').prop('hidden', true);
            $('#cdl-mdp-preview').attr('aria-busy', 'false');

        }
        if (d.codelaPreviewEscape) closeCodelaPopup();
    });

    function openCodelaPopup(data, srcCard, mode) {
        var $overlay = $('.cdl-mdp-overlay-wrap').last();
        if (!$overlay.length) return;
        clearTimeout(closeTimer);
        returnFocus = srcCard || document.activeElement;
        $overlay.data('module', data);
        $overlay.find('#cdl-mdp-card').toggleClass('is-group', !!data.is_group);
        var hasPreview = !!data.preview_url && !data.is_group;
        $overlay.find('#cdl-mdp-card').toggleClass('has-preview', hasPreview);
        $overlay.find('#cdl-mdp-preview').prop('hidden', !hasPreview);
        startPreview('');
        if (hasPreview) selectPreview(data.slug, data.title);

        $overlay.attr('data-slug', data.slug || '');
        $overlay.find('#cdl-mdp-icon').html(srcCard ? $(srcCard).find('.wmc-icon').html() : '');
        $overlay.find('#cdl-mdp-title').text(data.title || '');
        $overlay.find('#cdl-mdp-desc').text(data.subtitle || '');
        
        $overlay.find('#cdl-mdp-badges').empty();

        var $childWrap = $overlay.find('#cdl-mdp-children');
        var $childList = $overlay.find('#cdl-mdp-children-list').empty();

        if (data.is_group && data.children && data.children.length) {
            var $hint = $('<p class="cdl-group-hint"></p>').attr('data-group-slug', data.slug)
                .attr('data-children', data.children.map(function(c){ return c.slug; }).join(','))
                .text(data.active ? popupI18n.selectChildren : popupI18n.parentOff)
                .toggle(!data.active || !data.children.some(function(c){ return c.active; }));
            $childList.append($hint);
            $overlay.find('#cdl-mdp-bulk-slot').empty().append(
                $('<button type="button" class="cdl-group-toggle-children cdl-mdp-bulk"></button>')
                    .attr('data-group-slug', data.slug)
                    .attr('data-parent-paused', data.active ? '0' : '1').prop('disabled', !data.active)
            );
            $.each(data.children, function(index, c) {
                c.paused = !data.active || !!c.paused;
                var cfg    = c.page ? '<a href="' + popupI18n.settingsBase + c.slug + '" class="cdl-mdp-child-config"' + (c.active ? '' : ' style="display:none"') + ' data-codela-stop-click>' + popupI18n.configure + ' →</a>' : '';
                var toggle = (!c.disabled) ? '<label class="codela-switch' + (c.paused ? ' cdl-module-paused' : '') + '" style="transform:scale(.78);transform-origin:right center;" data-codela-stop-click><input class="codela-module-toggle" type="checkbox" data-slug="' + c.slug + '" data-parent-paused="' + (c.paused ? '1' : '0') + '"' + (c.selected ? ' checked' : '') + (c.paused ? ' disabled' : '') + '><span class="codela-slider"></span></label>' : '';
                var rowClass = 'cdl-mdp-child-row';
                $childList.append('<div class="' + rowClass + '"><span class="cdl-mdp-child-name"></span>' + toggle + '<div class="cdl-mdp-child-actions">' + cfg + '</div></div>');
                var $row = $childList.children().last().attr('data-child-slug', c.slug);
                $row.find('.cdl-mdp-child-name').text(c.title);
                if (data.preview_url) $('<button type="button" class="cdl-mdp-child-preview" aria-pressed="false"></button>').attr('data-slug', c.slug)
                    .html('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>')
                    .append(document.createTextNode(popupI18n.preview)).prependTo($row.find('.cdl-mdp-child-actions'));
                $childList.children().last().find('input').attr('aria-label', c.title)
                    .closest('label').attr('title', c.paused ? popupI18n.parentOff : c.title);
            });
            $childWrap.show();
        } else {
            $childWrap.hide();
        }

        var $btnCfg = $overlay.find('#cdl-mdp-btn-configure');
        var showCfg = !!(data.active && data.has_page && !data.is_group);
        if (showCfg) {
            $btnCfg.attr('href', data.settings_url).css('display', 'inline-flex');
        } else {
            $btnCfg.hide();
        }
        $overlay.find('#cdl-mdp-footer').toggle(showCfg);

        syncPopupState();

        $overlay.css({ display: 'flex', pointerEvents: 'all' });
        $overlay[0].offsetWidth; 
        $overlay.addClass('is-open');
        $overlay.find('#cdl-mdp-content').scrollTop(0);
        $overlay.find('#cdl-mdp-card')[0].focus({ preventScroll: true });
    }

    // Mirror the source card's state (icon colour, badge, bulk action) and keep
    // it in sync while sub-modules are switched inside the popup.
    function syncPopupState() {
        var $overlay = $('.cdl-mdp-overlay-wrap').last();
        var slug = String($overlay.attr('data-slug') || '');
        if (!slug) return;
        var $card = $('.codela-module-card').filter(function(){ return String($(this).data('slug')) === slug; }).first();
        if (!$card.length) return;



        var state = 'off';
        if ($card.hasClass('is-disabled')) state = 'error';
        else if ($card.hasClass('is-awaiting-setup')) state = 'setup';
        else if ($card.hasClass('is-active')) state = 'active';
        $overlay.find('#cdl-mdp-icon').attr('data-state', state);

        var $badges = $overlay.find('#cdl-mdp-badges').empty();
        if (state === 'setup') $('<span class="codela-badge codela-badge-setup"></span>').text(popupI18n.setupRequired).appendTo($badges);
        if (state === 'error') $('<span class="codela-badge codela-badge-error"></span>').text(popupI18n.error).appendTo($badges);

        var info = {};
        try { info = JSON.parse($card.attr('data-module-info') || '{}') || {}; } catch (err) {}
        var available = (info.children || []).filter(function(c){ return !c.disabled; });
        var allOn = available.length > 0 && available.every(function(c){ return c.selected; });
        var $bulk = $overlay.find('.cdl-mdp-bulk');
        $bulk.attr('data-active', allOn ? '0' : '1')
            .text(allOn ? popupI18n.disableChildren : popupI18n.enableChildren)
            .toggle(available.length > 1);
    }

    $(document).off('codela:modules-synced.cdlPopup codela:module-saving.cdlPopup').on('codela:modules-synced.cdlPopup codela:module-saving.cdlPopup', function(){
        if ($('.cdl-mdp-overlay-wrap').last().hasClass('is-open')) { syncPopupState(); }
    });

    function closeCodelaPopup() {
        var $overlay = $('.cdl-mdp-overlay-wrap');
        if (!$overlay.hasClass('is-open')) return;
        $overlay.removeClass('is-open').css('pointerEvents', 'none');
        clearTimeout(closeTimer);
        clearTimeout(previewTimer);
        startPreview('');
        closeTimer = setTimeout(function() { $overlay.hide(); }, 250);
        if (returnFocus && document.contains(returnFocus)) returnFocus.focus({ preventScroll: true });
    }

    $(document).off('click.cdlPopupConfig').on('click.cdlPopupConfig', '.cdl-mdp-child-config, #cdl-mdp-btn-configure', function(e) {
        e.preventDefault();
        e.stopImmediatePropagation();
        var url = this.href;
        closeCodelaPopup();
        if (typeof window.codelaNavigateToUrl === 'function') window.codelaNavigateToUrl(url, true);
        else window.location.assign(url);
    });
});<?php } )  ); ?>
