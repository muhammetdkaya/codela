<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct queries on WP options table to count and purge address transients; purge queries do not benefit from caching.

$checkout_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : 0;
$checkout_post    = $checkout_page_id ? get_post($checkout_page_id) : null;
$is_blocks        = $checkout_post && has_block('woocommerce/checkout', $checkout_post);
$mode_label       = $is_blocks
    ? __( 'Blocks Checkout', 'codela-commerce-toolkit' )
    : __( 'Classic Checkout (Shortcode)', 'codela-commerce-toolkit' );

$data_dir  = dirname( __DIR__ ) . '/data/il/';
$il_count  = is_dir($data_dir) ? count(glob($data_dir . '*.json')) : 0;

global $wpdb;
$like_pattern = $wpdb->esc_like( '_transient_codela_addr_' ) . '%';
$cache_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $like_pattern ) );

$address_notice_nonce       = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
$address_notice_nonce_valid = false;
if ( '' !== $address_notice_nonce && current_user_can( 'manage_options' ) ) {
    if ( wp_verify_nonce( $address_notice_nonce, 'codela_address_settings_notice' ) ) {
        $address_notice_nonce_valid = true;
    }
}
$purge_msg                  = '';
if ( $address_notice_nonce_valid && isset( $_GET['purged'] ) ) {
    /* translators: %d: number of deleted cached address records. */
    $purge_msg = sprintf( __( 'Cache cleared successfully (%d records deleted).', 'codela-commerce-toolkit' ), absint( wp_unslash( $_GET['purged'] ) ) );
}

$site_region = function_exists('codela_get_site_region') ? strtoupper((string) codela_get_site_region()) : '';
$region_active = ( $site_region === 'TR' );
?>

<div class="cdl-settings-form">

    <?php if ( $purge_msg ) : ?>
        <?php codela_render_admin_toast( $purge_msg, __( 'Address data cache has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'purged', '_wpnonce' ] ] ); ?>
    <?php endif; ?>

    <?php if ( ! $region_active ) : ?>
    <div class="cdl-submodule-inactive-banner" style="margin-bottom: 16px; background: rgba(255,59,48,0.06); border: 1px solid rgba(255,59,48,0.15); color: #991b1b;">
        <strong style="color: #b91c1c;"><?php esc_html_e( 'Region-Locked Module', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash;
        <span><?php esc_html_e( 'This module only works when the site region is set to Turkey (TR).', 'codela-commerce-toolkit' ); ?></span>
        <a href="<?php echo esc_url( admin_url('admin.php?page=codela-commerce-toolkit&view=settings&tab=genel') ); ?>"
           class="cdl-btn-enable" style="text-decoration:none; background: #ef4444; margin-left: auto;"><?php esc_html_e( 'Region Settings', 'codela-commerce-toolkit' ); ?></a>
    </div>
    <?php endif; ?>

    <div class="codela-card">
        
        <div class="codela-card-head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon">
                    <?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'map-pin' ) : '<span class="dashicons dashicons-location" aria-hidden="true"></span>' ); ?>
                </span>
                <div style="display: flex; flex-direction: column; justify-content: center; margin-left: 0;">
                    <h3 style="margin: 0; padding: 0;"><?php esc_html_e( 'System Status & Cache', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub" style="margin: 2px 0 0 0; text-align: left;"><?php esc_html_e( 'Shows province data sets and address cache.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
        </div>

        <div class="codela-card-body" style="padding: 0;">
            <div class="cdl-list-group" style="border: none; box-shadow: none; border-radius: 0 0 16px 16px; background: transparent;">
                
                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Region Compatibility', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'This module only works when the site region is set to "Turkey".', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <?php if ( $region_active ) : ?>
                        <span class="cdl-badge cdl-badge-success">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="20 6 9 17 4 12"></polyline></svg> <?php esc_html_e( 'Turkey (Active)', 'codela-commerce-toolkit' ); ?>
                        </span>
                    <?php else : ?>
                        <span class="cdl-badge cdl-badge-error">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg> <?php esc_html_e( 'Not compatible', 'codela-commerce-toolkit' ); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Checkout Page Mode', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'The checkout architecture used by your system has been detected.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <span class="cdl-badge cdl-badge-neutral">
                        <?php echo esc_html($mode_label); ?>
                    </span>
                </div>

                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Database Status', 'codela-commerce-toolkit' ); ?></strong>
                        <?php /* translators: %s: installed address dataset version. */ ?>
                        <span><?php printf( esc_html__( 'Current district/neighborhood data installed in the system (v%s).', 'codela-commerce-toolkit' ), esc_html( \Codela\Modules\Address\Module::DATA_VERSION ) ); ?></span>
                    </div>
                    <span class="cdl-badge <?php echo esc_attr( $il_count >= 81 ? 'cdl-badge-success' : 'cdl-badge-warning' ); ?>">
                        <?php
                        printf(
                            /* translators: 1: number of province data files loaded, 2: expected total (81 provinces). */
                            esc_html__( '%1$d / %2$d province data files', 'codela-commerce-toolkit' ),
                            (int) $il_count,
                            81
                        );
                        ?>
                    </span>
                </div>

                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Cache', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php /* translators: %d: number of cached address query records. */ printf( esc_html__( 'Queries cached to speed up address search (current: %d records).', 'codela-commerce-toolkit' ), (int) $cache_count ); ?></span>
                    </div>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-codela-confirm="<?php esc_attr_e( 'All address cache will be cleared. This may put extra load on your database. Are you sure?', 'codela-commerce-toolkit' ); ?>" style="margin:0;">
                        <?php wp_nonce_field('codela_addr_purge_cache'); ?>
                        <input type="hidden" name="action" value="codela_addr_purge_cache">
                        <button type="submit" class="cdl-btn-danger-light">
                            <?php esc_html_e( 'Clear Cache', 'codela-commerce-toolkit' ); ?>
                        </button>
                    </form>
                </div>

            </div>
        </div>
    </div>
</div>
