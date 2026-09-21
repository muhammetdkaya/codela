<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only.

// Icon set lives on the module class; make it available even when the module
// is inactive (its class is not auto-loaded in that case).
if ( ! class_exists( '\\Codela\\Modules\\TrustBadges\\Module' ) ) {
    $tb_class_file = __DIR__ . '/../class-module.php';
    if ( file_exists( $tb_class_file ) ) {
        require_once $tb_class_file;
    }
}
$has_class  = class_exists( '\\Codela\\Modules\\TrustBadges\\Module' );
$icon_meta  = $has_class ? \Codela\Modules\TrustBadges\Module::badge_icons() : [];
$max_slots  = $has_class ? \Codela\Modules\TrustBadges\Module::MAX_SLOTS : 4;

$raw   = codela_b64_unserialize( get_option( 'codela_trust_badges_settings', null ) );
$s_raw = is_array( $raw ) ? $raw : [];
$rd    = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'trust_badges' ) : [];
$rd_badges    = ( isset( $rd['badges'] ) && is_array( $rd['badges'] ) ) ? array_values( $rd['badges'] ) : [];
$saved_badges = ( isset( $s_raw['badges'] ) && is_array( $s_raw['badges'] ) ) ? array_values( $s_raw['badges'] ) : [];

$code_default = [
    [ 'type' => 'icon', 'icon' => 'lock',   'image_id' => 0, 'image_url' => '', 'label' => __( 'Secure Payment', 'codela-commerce-toolkit' ) ],
    [ 'type' => 'icon', 'icon' => 'wallet', 'image_id' => 0, 'image_url' => '', 'label' => __( 'Cash on Delivery', 'codela-commerce-toolkit' ) ],
    [ 'type' => 'icon', 'icon' => 'return', 'image_id' => 0, 'image_url' => '', 'label' => __( 'Free Returns', 'codela-commerce-toolkit' ) ],
    [ 'type' => 'icon', 'icon' => 'truck',  'image_id' => 0, 'image_url' => '', 'label' => __( 'Fast Shipping', 'codela-commerce-toolkit' ) ],
];

$badges = [];
for ( $i = 0; $i < $max_slots; $i++ ) {
    $slot = $saved_badges[ $i ] ?? $rd_badges[ $i ] ?? $code_default[ $i ] ?? [ 'type' => 'icon', 'icon' => '', 'image_id' => 0, 'image_url' => '', 'label' => '' ];
    $badges[] = [
        'type'      => ( isset( $slot['type'] ) && 'image' === $slot['type'] ) ? 'image' : 'icon',
        'icon'      => (string) ( $slot['icon'] ?? '' ),
        'image_url' => (string) ( $slot['image_url'] ?? '' ),
        'image_id'  => (int) ( $slot['image_id'] ?? 0 ),
        'label'     => (string) ( $slot['label'] ?? '' ),
    ];
}

$placeholder_glyph = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>';
$img_glyph         = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><path d="M21 15l-5-5L5 21"></path></svg>';
$clear_glyph       = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'trust-badges' ) : false;
$growth_url = function_exists( 'codela_suite_admin_url' )
    ? codela_suite_admin_url( 'settings', [ 'tab' => 'growth' ] )
    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=growth' );
?>

<?php codela_enqueue_inline_style( 'codela-trust-badges-admin', codela_capture_output( static function() { ?>
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-slot { gap:10px; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-row { display:flex; gap:10px; align-items:center; flex-wrap:nowrap; width:100%; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-num { color:#94a3b8; font-weight:600; min-width:16px; flex-shrink:0; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-controls { display:inline-flex; gap:4px; align-items:center; flex-shrink:0; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-chip { position:relative; width:32px; height:32px; display:inline-flex; align-items:center; justify-content:center; border:1px solid #e5e7eb; border-radius:8px; background:#fff; color:#64748b; cursor:pointer; padding:0; transition:border-color .15s, color .15s, box-shadow .15s; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-chip svg { width:19px; height:19px; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-chip:hover { border-color:#cbd5e1; color:#334155; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-chip.is-active { border-color:#16a34a; color:#16a34a; box-shadow:inset 0 0 0 1px #16a34a; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-icontrigger::after { content:""; position:absolute; right:2px; bottom:2px; border-left:3px solid transparent; border-right:3px solid transparent; border-top:4px solid currentColor; opacity:.45; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-thumb { max-width:24px; max-height:24px; border-radius:3px; display:block; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-sep { width:1px; height:22px; background:#e5e7eb; margin:0 3px; flex-shrink:0; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-clear:hover { color:#dc2626; border-color:#fecaca; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-labelinput { flex:1 1 auto; min-width:0; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-iconmenu { display:none; margin-left:26px; padding:6px; border:1px solid #e5e7eb; border-radius:10px; background:#fff; box-shadow:0 6px 18px rgba(0,0,0,.08); grid-template-columns:repeat(6,34px); gap:5px; width:max-content; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-slot.is-open .cdl-tb-iconmenu { display:grid; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-iconopt { width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border:1px solid #e5e7eb; border-radius:8px; background:#fff; color:#475569; cursor:pointer; padding:0; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-iconopt svg { width:20px; height:20px; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-iconopt:hover { border-color:#16a34a; color:#16a34a; }
#cdl-submodule-settings-wrap[data-slug="trust-badges"] .cdl-tb-iconopt.is-active { border-color:#16a34a; color:#16a34a; box-shadow:inset 0 0 0 1px #16a34a; }
<?php } ) ); ?>

<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="trust-badges">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="trust-badges" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="trust-badges"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="cdl-submodule-inactive-banner" style="align-items:flex-start;">
            <span style="flex-shrink:0;"><?php echo wp_kses_post( codela_render_icon( 'zap' ) ); ?></span>
            <div>
                <strong><?php esc_html_e( 'Design & placement are shared', 'codela-commerce-toolkit' ); ?></strong>
                <div><?php esc_html_e( 'The look and product-page position of every conversion widget are chosen once, together.', 'codela-commerce-toolkit' ); ?>
                    <a href="<?php echo esc_url( $growth_url ); ?>"><?php esc_html_e( 'Open Conversion Tools', 'codela-commerce-toolkit' ); ?></a>
                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Badges', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Pick an icon or upload your own image for each. Shown 4-across on desktop, 2-across on mobile.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <?php foreach ( $badges as $i => $b ) :
                        $icon_on = ( 'icon' === $b['type'] && '' !== $b['icon'] );
                        $img_on  = ( 'image' === $b['type'] && '' !== $b['image_url'] );
                        $trigger_svg = isset( $icon_meta[ $b['icon'] ] ) ? $icon_meta[ $b['icon'] ]['svg'] : $placeholder_glyph;
                    ?>
                    <div class="cdl-list-item cdl-list-item--col cdl-tb-slot" data-index="<?php echo esc_attr( $i ); ?>">
                        <div class="cdl-tb-row">
                            <span class="cdl-tb-num">#<?php echo (int) $i + 1; ?></span>

                            <input type="hidden" class="cdl-tb-type" name="badges[<?php echo esc_attr( $i ); ?>][type]" value="<?php echo esc_attr( $b['type'] ); ?>">
                            <input type="hidden" class="cdl-tb-icon" name="badges[<?php echo esc_attr( $i ); ?>][icon]" value="<?php echo esc_attr( $b['icon'] ); ?>">
                            <input type="hidden" class="cdl-tb-image-id" name="badges[<?php echo esc_attr( $i ); ?>][image_id]" value="<?php echo esc_attr( $b['image_id'] ); ?>">
                            <input type="hidden" class="cdl-tb-image-url" name="badges[<?php echo esc_attr( $i ); ?>][image_url]" value="<?php echo esc_attr( $b['image_url'] ); ?>">

                            <div class="cdl-tb-controls">
                                <button type="button" class="cdl-tb-chip cdl-tb-icontrigger <?php echo esc_attr( $icon_on ? 'is-active' : '' ); ?>" title="<?php esc_attr_e( 'Select icon', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Select icon', 'codela-commerce-toolkit' ); ?>" aria-haspopup="true">
                                    <span class="cdl-tb-trigger-ico"><?php echo $trigger_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bundled constant SVG. ?></span>
                                </button>

                                <span class="cdl-tb-sep"></span>

                                <button type="button" class="cdl-tb-chip cdl-tb-imgchip <?php echo esc_attr( $img_on ? 'is-active' : '' ); ?>" title="<?php esc_attr_e( 'Image', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Image', 'codela-commerce-toolkit' ); ?>">
                                    <img class="cdl-tb-thumb" src="<?php echo esc_url( $b['image_url'] ); ?>" alt="" style="display:<?php echo $img_on ? 'block' : 'none'; ?>;">
                                    <span class="cdl-tb-imgglyph" style="display:<?php echo $img_on ? 'none' : 'inline-flex'; ?>;"><?php echo $img_glyph; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bundled constant SVG. ?></span>
                                </button>

                                <button type="button" class="cdl-tb-chip cdl-tb-clear" title="<?php esc_attr_e( 'None', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'None', 'codela-commerce-toolkit' ); ?>"><?php echo $clear_glyph; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bundled constant SVG. ?></button>
                            </div>

                            <input type="text" class="cdl-tb-labelinput" name="badges[<?php echo esc_attr( $i ); ?>][label]" value="<?php echo esc_attr( $b['label'] ); ?>" placeholder="<?php esc_attr_e( 'Label (optional)', 'codela-commerce-toolkit' ); ?>">
                        </div>

                        <div class="cdl-tb-iconmenu" role="menu">
                            <?php foreach ( $icon_meta as $key => $meta ) : ?>
                            <button type="button" class="cdl-tb-iconopt <?php echo esc_attr( ( $icon_on && $b['icon'] === $key ) ? 'is-active' : '' ); ?>" data-icon="<?php echo esc_attr( $key ); ?>" title="<?php echo esc_attr( $meta['label'] ); ?>" aria-label="<?php echo esc_attr( $meta['label'] ); ?>"><?php echo $meta['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bundled constant SVG. ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    </div><!-- /#cdl-submodule-settings-wrap -->

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_script( 'codela-trust-badges-admin', codela_capture_output( static function() { ?>(function(){
    var PLACEHOLDER = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>';

    function closeAll(){ document.querySelectorAll('.cdl-tb-slot.is-open').forEach(function(s){ s.classList.remove('is-open'); }); }
    document.addEventListener('click', closeAll);

    document.querySelectorAll('.cdl-tb-slot').forEach(function(slot){
        var typeEl = slot.querySelector('.cdl-tb-type');
        var iconEl = slot.querySelector('.cdl-tb-icon');
        var idEl   = slot.querySelector('.cdl-tb-image-id');
        var urlEl  = slot.querySelector('.cdl-tb-image-url');
        var trigger = slot.querySelector('.cdl-tb-icontrigger');
        var trigIco = slot.querySelector('.cdl-tb-trigger-ico');
        var menu   = slot.querySelector('.cdl-tb-iconmenu');
        var opts   = slot.querySelectorAll('.cdl-tb-iconopt');
        var imgChip = slot.querySelector('.cdl-tb-imgchip');
        var thumb   = slot.querySelector('.cdl-tb-thumb');
        var glyph   = slot.querySelector('.cdl-tb-imgglyph');
        var clearBtn = slot.querySelector('.cdl-tb-clear');

        function refresh(){
            var type = typeEl.value, icon = iconEl.value, url = urlEl.value;
            trigger.classList.toggle('is-active', type === 'icon' && !!icon);
            opts.forEach(function(o){ o.classList.toggle('is-active', o.getAttribute('data-icon') === icon && !!icon); });
            var imgOn = (type === 'image' && !!url);
            if (imgChip) imgChip.classList.toggle('is-active', imgOn);
            if (thumb) thumb.style.display = url ? 'block' : 'none';
            if (glyph) glyph.style.display = url ? 'none' : 'inline-flex';
        }

        trigger.addEventListener('click', function(e){
            e.stopPropagation();
            var open = !slot.classList.contains('is-open');
            closeAll();
            if (open) slot.classList.add('is-open');
        });
        if (menu) menu.addEventListener('click', function(e){ e.stopPropagation(); });

        opts.forEach(function(o){
            o.addEventListener('click', function(){
                typeEl.value = 'icon';
                iconEl.value = o.getAttribute('data-icon');
                var svg = o.querySelector('svg');
                trigIco.innerHTML = svg ? svg.outerHTML : PLACEHOLDER;
                slot.classList.remove('is-open');
                refresh();
            });
        });

        if (imgChip) imgChip.addEventListener('click', function(e){
            e.stopPropagation();
            if (!window.wp || !wp.media) return;
            var frame = wp.media({ title: '<?php echo esc_js( __( 'Select badge image', 'codela-commerce-toolkit' ) ); ?>', button: { text: '<?php echo esc_js( __( 'Use image', 'codela-commerce-toolkit' ) ); ?>' }, multiple: false });
            frame.on('select', function(){
                var a = frame.state().get('selection').first().toJSON();
                idEl.value = a.id || '';
                urlEl.value = a.url || '';
                if (thumb) thumb.src = a.url || '';
                typeEl.value = 'image';
                refresh();
            });
            frame.open();
        });

        if (clearBtn) clearBtn.addEventListener('click', function(e){
            e.stopPropagation();
            typeEl.value = 'icon';
            iconEl.value = '';
            idEl.value = '';
            urlEl.value = '';
            if (thumb) thumb.src = '';
            trigIco.innerHTML = PLACEHOLDER;
            refresh();
        });

        refresh();
    });
})();<?php } ) ); ?>
