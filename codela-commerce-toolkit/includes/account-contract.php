<?php
/**
 * Shared WordPress account policy and routing contract.
 * This layer does not authenticate requests, create users or own credentials.
 * WooCommerce remains the native commerce adapter while installed and active.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_account_provider(): string {
    return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_page_permalink' )
        ? 'woocommerce' : 'none';
}

/** Account UI is available only through the maintained commerce provider. */
function codela_account_url(): string {
    return 'woocommerce' === codela_account_provider()
        ? (string) wc_get_page_permalink( 'myaccount' ) : '';
}
function codela_account_registration_enabled(): bool {
    return 'woocommerce' === codela_account_provider()
        && 'yes' === get_option( 'woocommerce_enable_myaccount_registration', 'no' );
}

/** Preserve the existing PIN and social-login low-privilege role boundary. */
function codela_account_is_public_user( $user ): bool {
    if ( ! $user instanceof WP_User ) { return false; }
    $roles = (array) $user->roles;
    return ! empty( $roles )
        && ! array_diff( $roles, [ 'customer', 'subscriber' ] )
        && ! user_can( $user, 'edit_posts' )
        && ! user_can( $user, 'manage_woocommerce' )
        && ! user_can( $user, 'manage_options' );
}
