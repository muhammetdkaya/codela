<?php
/**
 * Test-environment-only compatibility for WP-CLI 3.x admin-context commands.
 * WooCommerce's setup wizard can exit admin_init before the next native
 * plugin/theme activation command executes. Keep browser onboarding intact.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    add_filter( 'woocommerce_enable_setup_wizard', '__return_false' );
}
