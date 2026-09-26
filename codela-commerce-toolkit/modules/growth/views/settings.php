<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global.

$ct        = codela_conversion_tools_settings();
$fit       = (string) $ct['fit'];
$corner    = (string) $ct['corner'];
$font      = (string) $ct['font'];
$placement = (array) $ct['placement'];

$fit_cards = [
    'auto'   => [ 'title' => __( 'Automatic', 'codela-commerce-toolkit' ), 'ref' => __( 'Font and corners follow your theme.', 'codela-commerce-toolkit' ) ],
    'manual' => [ 'title' => __( 'Manual', 'codela-commerce-toolkit' ),    'ref' => __( 'Choose the corners and font yourself.', 'codela-commerce-toolkit' ) ],
];
$corners = codela_conversion_tools_corners();
$fonts   = codela_conversion_tools_fonts();

$widget_labels = [
    'live-visitor'  => __( 'Live visitor', 'codela-commerce-toolkit' ),
    'urgency-badge' => __( 'Urgency + countdown', 'codela-commerce-toolkit' ),
    'delivery-eta'  => __( 'Delivery estimate', 'codela-commerce-toolkit' ),
    'trust-badges'  => __( 'Trust badges', 'codela-commerce-toolkit' ),
];

$anchors = codela_conversion_tools_anchors();
$widgets = codela_conversion_tools_widgets();
?>

<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="growth">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div class="cdl-flex-col cdl-gap-4">

        <!-- Card 1: Theme fit -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'zap' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Theme fit', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'The widgets use one light, neutral design. Decide whether it adapts to your theme on its own.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-design-grid cdl-w-full">
                            <?php foreach ( $fit_cards as $key => $meta ) : ?>
                            <label class="cdl-select-card cdl-design-card <?php echo esc_attr( $fit === $key ? 'is-active' : '' ); ?>">
                                <input type="radio" name="fit" value="<?php echo esc_attr( $key ); ?>" <?php checked( $fit, $key ); ?> data-cdl-fit>
                                <div class="cdl-select-card__indicator"><svg width="11" height="11" viewBox="0 0 11 11" fill="none"><path d="M1 5l3 3 6-6" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
                                <div class="cdl-select-card__body">
                                    <span class="cdl-design-title"><?php echo esc_html( $meta['title'] ); ?></span>
                                    <span class="cdl-sub" style="font-size:11px;"><?php echo esc_html( $meta['ref'] ); ?></span>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-ct-manual" <?php echo 'manual' === $fit ? '' : 'hidden'; ?>>
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Corners', 'codela-commerce-toolkit' ); ?></strong>
                        </div>
                        <div class="cdl-ct-corners" role="radiogroup" aria-label="<?php esc_attr_e( 'Corners', 'codela-commerce-toolkit' ); ?>">
                            <?php foreach ( $corners as $key => $meta ) : ?>
                            <label class="cdl-ct-corner <?php echo esc_attr( $corner === $key ? 'is-active' : '' ); ?>">
                                <input type="radio" name="corner" value="<?php echo esc_attr( $key ); ?>" <?php checked( $corner, $key ); ?>>
                                <span class="cdl-ct-corner__shape" style="border-radius:<?php echo esc_attr( 'pill' === $key ? '999px' : $meta['radius'] ); ?>"></span>
                                <span class="cdl-ct-corner__label"><?php echo esc_html( $meta['label'] ); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-ct-manual" <?php echo 'manual' === $fit ? '' : 'hidden'; ?>>
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Font', 'codela-commerce-toolkit' ); ?></strong>
                        </div>
                        <div class="cdl-field-narrow">
                            <select name="font">
                                <?php foreach ( $fonts as $key => $meta ) : ?>
                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $font, $key ); ?>><?php echo esc_html( $meta['label'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Placement -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'map-pin' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Placement', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Choose where each widget sits on the product page.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <?php foreach ( $widgets as $wslug ) : ?>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php echo esc_html( $widget_labels[ $wslug ] ?? $wslug ); ?></strong>
                        </div>
                        <div class="cdl-field-narrow">
                            <select name="placement[<?php echo esc_attr( $wslug ); ?>]" class="cdl-ct-place" data-mv="<?php echo esc_attr( $wslug ); ?>">
                                <?php foreach ( $anchors as $akey => $ameta ) : ?>
                                <option value="<?php echo esc_attr( $akey ); ?>" <?php selected( $placement[ $wslug ] ?? '', $akey ); ?>><?php echo esc_html( $ameta['label'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    </div>

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_style( 'codela-growth-fit', '.cdl-ct-manual{align-items:center}.cdl-ct-manual[hidden]{display:none!important}.cdl-ct-manual .cdl-field-narrow{width:auto;max-width:none;flex:0 0 auto}.cdl-ct-manual select{width:200px;max-width:100%}.cdl-ct-corners{display:flex;flex-wrap:wrap;gap:8px}.cdl-ct-corner{display:flex;align-items:center;gap:8px;padding:7px 12px 7px 9px;border:1px solid rgba(15,23,42,.12);border-radius:10px;cursor:pointer;background:#fff;transition:border-color .15s,box-shadow .15s}.cdl-ct-corner input{position:absolute;opacity:0;pointer-events:none}.cdl-ct-corner__shape{width:26px;height:16px;border:1.5px solid #6e6e73;background:#f5f5f7;flex-shrink:0}.cdl-ct-corner__label{font-size:12.5px;font-weight:500}.cdl-ct-corner.is-active{border-color:var(--accent);box-shadow:0 0 0 1px var(--accent)}.cdl-ct-corner.is-active .cdl-ct-corner__shape{border-color:var(--accent)}.cdl-ct-corner:focus-within{box-shadow:0 0 0 3px var(--accent-soft)}' ); ?>
<?php codela_enqueue_inline_script( 'codela-growth-design', codela_capture_output( static function() { ?>(function(){
    function sync(group, cls){
        document.querySelectorAll(group).forEach(function(r){
            r.addEventListener('change', function(){
                document.querySelectorAll(group).forEach(function(o){ o.closest(cls).classList.toggle('is-active', o.checked); });
            });
        });
    }
    sync('.cdl-design-card input[name="fit"]', '.cdl-design-card');
    sync('.cdl-ct-corner input[name="corner"]', '.cdl-ct-corner');
    document.querySelectorAll('input[name="fit"]').forEach(function(r){
        r.addEventListener('change', function(){
            var manual = this.value === 'manual' && this.checked;
            document.querySelectorAll('.cdl-ct-manual').forEach(function(row){ row.hidden = !manual; });
        });
    });
})();<?php } ), [] ); ?>
