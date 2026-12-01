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


/** Shared account/workspace destinations. This is navigation, never authorization. */
function codela_workspace_links( string $context = 'site' ): array {
    if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) { return []; }
    if ( ! function_exists( 'codela_brain_shell_enabled' ) || ! codela_brain_shell_enabled() || ! codela_brain_shell_path_available() ) { return []; }
    if ( 'brain' !== $context ) {
        return [ 'brain' => [ 'label' => __( 'Codela Brain', 'codela-commerce-toolkit' ), 'url' => codela_brain_shell_url() ] ];
    }
    $links = [];
    $account = codela_account_url();
    if ( '' !== $account ) {
        $links['account'] = [ 'label' => __( 'My account', 'codela-commerce-toolkit' ), 'url' => $account ];
    }
    $links['site'] = [ 'label' => __( 'Back to site', 'codela-commerce-toolkit' ), 'url' => home_url( '/' ) ];
    $links['admin'] = [ 'label' => __( 'WordPress administration', 'codela-commerce-toolkit' ), 'url' => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings' ) ];
    return $links;
}

/** Shared agency presentation contract. No option writes or theme dependency. */
function codela_workspace_design_tokens(): array {
    return [
        'agency-accent' => '#d6a676',
        'agency-canvas' => '#09090c',
        'agency-surface' => '#19181e',
        'agency-line' => '#302f35',
        'agency-ink' => '#f4f3f7',
        'agency-muted' => '#b1aeb7',
        'agency-header' => 'rgba(34,34,36,.92)',
        'agency-hit' => '44px',
    ];
}

function codela_workspace_design_css(): string {
    $css = ':root{';
    foreach ( codela_workspace_design_tokens() as $key => $value ) {
        $css .= '--cdl-' . $key . ':' . $value . ';';
    }
    return $css . '}';
}
