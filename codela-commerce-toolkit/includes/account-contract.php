<?php
/**
 * Shared WordPress account policy and routing contract.
 * This layer does not authenticate requests, create users or own credentials.
 * WooCommerce remains the native commerce adapter while installed and active.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_account_provider(): string {
    return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_page_permalink' )
        ? 'woocommerce' : 'wordpress';
}

/** Empty means no account page is configured; callers must not invent routes. */
function codela_account_url(): string {
    if ( 'woocommerce' === codela_account_provider() ) {
        return (string) wc_get_page_permalink( 'myaccount' );
    }
    $page_id = codela_account_wordpress_page_id();
    return $page_id ? (string) get_permalink( $page_id ) : '';
}

/** Only a deliberately selected, published public page is an account route. */
function codela_account_wordpress_page_id(): int {
    // Existing sites already have an explicitly assigned Woo account page.
    // Reuse that ID when no standalone override has ever been saved, without
    // modifying content, permalink, or the original WooCommerce option.
    $saved = get_option( 'codela_account_page_id', false );
    $page_id = absint( false === $saved ? get_option( 'woocommerce_myaccount_page_id', 0 ) : $saved );
    if ( ! $page_id || 'page' !== get_post_type( $page_id ) || 'publish' !== get_post_status( $page_id ) ) {
        return 0;
    }
    return $page_id;
}

function codela_account_is_wordpress_page(): bool {
    $id = codela_account_wordpress_page_id();
    return 'wordpress' === codela_account_provider() && $id > 0 && is_page( $id );
}

/** Only public registration policy; identity providers must enforce their own checks too. */
function codela_account_registration_enabled(): bool {
    if ( 'woocommerce' === codela_account_provider() ) {
        return 'yes' === get_option( 'woocommerce_enable_myaccount_registration', 'no' );
    }
    // Multisite registration has separate network policy; not enabled by this adapter.
    return ! is_multisite() && (bool) get_option( 'users_can_register', false )
        && 'subscriber' === get_option( 'default_role', 'subscriber' );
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
