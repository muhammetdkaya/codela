<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only.

$raw = codela_b64_unserialize( get_option( 'codela_delivery_eta_settings', null ) );
$rd  = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'delivery_eta' ) : [];
$s = array_merge( [
    'cutoff_hour'    => isset( $rd['cutoff_hour'] ) ? (int) $rd['cutoff_hour'] : 16,
    'cutoff_minute'  => isset( $rd['cutoff_minute'] ) ? (int) $rd['cutoff_minute'] : 0,
    'transit_min'    => isset( $rd['transit_min'] ) ? (int) $rd['transit_min'] : 1,
    'transit_max'    => isset( $rd['transit_max'] ) ? (int) $rd['transit_max'] : 2,
    'working_days'   => ( isset( $rd['working_days'] ) && is_array( $rd['working_days'] ) ) ? array_map( 'intval', $rd['working_days'] ) : [ 1, 2, 3, 4, 5 ],
    'holidays'       => (string) ( $rd['holidays'] ?? '' ),
    'msg_before'     => (string) ( $rd['msg_before'] ?? __( 'Order within {cutoff} to ship {ship}!', 'codela-commerce-toolkit' ) ),
    'msg_after'      => (string) ( $rd['msg_after'] ?? __( 'Your order ships {ship}.', 'codela-commerce-toolkit' ) ),
    'msg_eta'        => (string) ( $rd['msg_eta'] ?? __( 'Estimated delivery: {eta}', 'codela-commerce-toolkit' ) ),
    'show_timer'     => 1,
], is_array( $raw ) ? $raw : [] );

$working = is_array( $s['working_days'] ?? null ) ? array_map( 'intval', $s['working_days'] ) : [];
$day_names = [
    1 => __( 'Mon', 'codela-commerce-toolkit' ),
    2 => __( 'Tue', 'codela-commerce-toolkit' ),
    3 => __( 'Wed', 'codela-commerce-toolkit' ),
    4 => __( 'Thu', 'codela-commerce-toolkit' ),
    5 => __( 'Fri', 'codela-commerce-toolkit' ),
    6 => __( 'Sat', 'codela-commerce-toolkit' ),
    7 => __( 'Sun', 'codela-commerce-toolkit' ),
];
$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'delivery-eta' ) : false;
$growth_url = function_exists( 'codela_suite_admin_url' )
    ? codela_suite_admin_url( 'settings', [ 'tab' => 'growth' ] )
    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=growth' );
?>

<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="delivery-eta">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="delivery-eta" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="delivery-eta"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Design + placement now live in the Conversion Tools parent module -->
        <div class="cdl-submodule-inactive-banner" style="align-items:flex-start;">
            <span style="flex-shrink:0;"><?php echo wp_kses_post( codela_render_icon( 'zap' ) ); ?></span>
            <div>
                <strong><?php esc_html_e( 'Design & placement are shared', 'codela-commerce-toolkit' ); ?></strong>
                <div><?php esc_html_e( 'The look and product-page position of every conversion widget are chosen once, together.', 'codela-commerce-toolkit' ); ?>
                    <a href="<?php echo esc_url( $growth_url ); ?>"><?php esc_html_e( 'Open Conversion Tools', 'codela-commerce-toolkit' ); ?></a>
                </div>
            </div>
        </div>

        <!-- Card 2: Timing -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'clock' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Timing', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Last order time and delivery time build the estimate automatically.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Last order time', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Orders placed before this time (on a working day) ship today; later, the next working day.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div style="display:flex; gap:6px; align-items:center; flex-shrink:0;">
                            <input type="number" name="cutoff_hour" min="0" max="23" value="<?php echo esc_attr( $s['cutoff_hour'] ); ?>" style="width:64px; text-align:center;">
                            <span>:</span>
                            <input type="number" name="cutoff_minute" min="0" max="59" value="<?php echo esc_attr( $s['cutoff_minute'] ); ?>" style="width:64px; text-align:center;">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Delivery time (business days)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Delivery takes between these many business days after dispatch.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div style="display:flex; gap:6px; align-items:center; flex-shrink:0;">
                            <input type="number" name="transit_min" min="0" max="60" value="<?php echo esc_attr( $s['transit_min'] ); ?>" style="width:64px; text-align:center;">
                            <span>&ndash;</span>
                            <input type="number" name="transit_max" min="0" max="60" value="<?php echo esc_attr( $s['transit_max'] ); ?>" style="width:64px; text-align:center;">
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Working days', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Days on which you dispatch and carriers deliver.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-w-full" style="display:flex; flex-wrap:wrap; gap:8px; margin-top:8px;">
                            <?php foreach ( $day_names as $num => $label ) : ?>
                            <label class="cdl-day-chip" style="display:inline-flex; align-items:center; gap:6px; border:1px solid #e5e7eb; border-radius:8px; padding:6px 10px; cursor:pointer;">
                                <input type="checkbox" name="working_days[]" value="<?php echo esc_attr( $num ); ?>" <?php checked( in_array( $num, $working, true ) ); ?>>
                                <span><?php echo esc_html( $label ); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Holiday dates', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="holidays" rows="4" placeholder="2026-01-01&#10;2026-04-23" style="width:100%; font-family:monospace;"><?php echo esc_textarea( $s['holidays'] ); ?></textarea>
                        </div>
                        <p class="cdl-hint"><?php esc_html_e( 'Non-shipping dates. These are skipped when calculating dispatch and delivery.', 'codela-commerce-toolkit' ); ?> <?php esc_html_e( 'One date per line, format YYYY-MM-DD.', 'codela-commerce-toolkit' ); ?></p>
                    </div>

                </div>
            </div>
        </div>

        <!-- Card 3: Messages (single-row) -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Messages', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Placeholders: {cutoff} last order time, {timer} time left, {ship} dispatch day, {eta} delivery date.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Countdown to the last order time', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Adds the time left, e.g. "2 h 14 min left", and updates it live. Use {timer} to place it inside the message yourself.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="show_timer" value="1" <?php checked( ! empty( $s['show_timer'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Before last order time', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_before" value="<?php echo esc_attr( $s['msg_before'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>

                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'After last order time', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_after" value="<?php echo esc_attr( $s['msg_after'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>

                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Delivery estimate line', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_eta" value="<?php echo esc_attr( $s['msg_eta'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>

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
