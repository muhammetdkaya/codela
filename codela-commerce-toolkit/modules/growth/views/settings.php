<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global.

$ct        = codela_conversion_tools_settings();
$lang      = (string) $ct['design_language'];
$placement = (array) $ct['placement'];

$lang_cards = [
    'editorial' => [ 'title' => __( 'Editorial', 'codela-commerce-toolkit' ), 'ref' => __( 'Monochrome · borderless · uppercase', 'codela-commerce-toolkit' ) ],
    'soft'      => [ 'title' => __( 'Soft', 'codela-commerce-toolkit' ),      'ref' => __( 'Rounded · light surface · warm accent', 'codela-commerce-toolkit' ) ],
    'line'      => [ 'title' => __( 'Line', 'codela-commerce-toolkit' ),      'ref' => __( 'Thin outline · compact · neutral', 'codela-commerce-toolkit' ) ],
    'bold'      => [ 'title' => __( 'Contrast', 'codela-commerce-toolkit' ),  'ref' => __( 'Solid blocks · high contrast', 'codela-commerce-toolkit' ) ],
];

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

        <!-- Card 1: Design language -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'zap' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Design language', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'One look, applied to all four conversion widgets so they read as a single block.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-design-grid cdl-w-full">
                            <?php foreach ( $lang_cards as $key => $meta ) : ?>
                            <label class="cdl-select-card cdl-design-card <?php echo esc_attr( $lang === $key ? 'is-active' : '' ); ?>">
                                <input type="radio" name="design_language" value="<?php echo esc_attr( $key ); ?>" <?php checked( $lang, $key ); ?> data-cdl-lang>
                                <div class="cdl-select-card__indicator"><svg width="11" height="11" viewBox="0 0 11 11" fill="none"><path d="M1 5l3 3 6-6" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
                                <div class="cdl-select-card__body">
                                    <span class="cdl-design-title"><?php echo esc_html( $meta['title'] ); ?></span>
                                    <span class="cdl-sub" style="font-size:11px;"><?php echo esc_html( $meta['ref'] ); ?></span>
                                </div>
                            </label>
                            <?php endforeach; ?>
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

<?php codela_enqueue_inline_script( 'codela-growth-design', codela_capture_output( static function() { ?>(function(){
    document.querySelectorAll('.cdl-design-card input[type="radio"]').forEach(function(r){
        r.addEventListener('change', function(){
            document.querySelectorAll('.cdl-design-card').forEach(function(c){ c.classList.remove('is-active'); });
            if (this.checked) this.closest('.cdl-design-card').classList.add('is-active');
        });
    });
})();<?php } ), [] ); ?>
