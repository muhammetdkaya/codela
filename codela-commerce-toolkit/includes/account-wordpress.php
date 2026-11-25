<?php
/**
 * WordPress-only account adapter. Native WordPress owns password verification,
 * cookies, registration and password reset. No alternate credential store.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_account_page_sanitize( $value ): int {
    $id = absint( $value );
    return $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
}

add_action( 'admin_init', static function(): void {
    register_setting( 'general', 'codela_account_page_id', [
        'type' => 'integer', 'sanitize_callback' => 'codela_account_page_sanitize',
    ] );
    add_settings_field( 'codela_account_page_id', __( 'Codela account page', 'codela-commerce-toolkit' ), static function(): void {
        wp_dropdown_pages( [
            'name' => 'codela_account_page_id', 'id' => 'codela_account_page_id',
            'selected' => codela_account_wordpress_page_id(), 'show_option_none' => __( 'Not configured', 'codela-commerce-toolkit' ),
            'option_none_value' => 0, 'post_status' => 'publish',
        ] );
        echo '<p class="description">' . esc_html__( 'Used only without WooCommerce. Select a dedicated public account page. Its content is replaced by the shared account view.', 'codela-commerce-toolkit' ) . '</p>';
    }, 'general' );
} );

function codela_account_wordpress_protect(): void {
    if ( ! codela_account_is_wordpress_page() ) { return; }
    if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
    nocache_headers();
}
add_action( 'template_redirect', 'codela_account_wordpress_protect', 1 );

function codela_account_wordpress_markup(): string {
    if ( ! codela_account_is_wordpress_page() ) { return ''; }
    $url = codela_account_url();
    if ( ! $url ) { return ''; }
    ob_start();
    echo '<section class="cdl-shared-account">';
    if ( ! is_user_logged_in() ) {
        do_action( 'codela_account_before_login' );
        echo '<div class="cdl-account-password">';
        echo '<h2>' . esc_html__( 'Log In' ) . '</h2>';
        // Password verification and anti-abuse integrations stay in wp-login.php.
        echo wp_login_form( [ 'echo' => false, 'redirect' => $url, 'remember' => true ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native WordPress form.
        echo '<p><a href="' . esc_url( wp_lostpassword_url( $url ) ) . '">' . esc_html__( 'Lost your password?' ) . '</a></p>';
        if ( codela_account_registration_enabled() ) {
            echo '<p><a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Register' ) . '</a></p>';
        }
        echo '</div>';
        do_action( 'codela_account_after_login' );
    } else {
        $user = wp_get_current_user();
        echo '<header class="cdl-account-profile"><div><h2>' . esc_html( $user->display_name ) . '</h2>';
        echo '<p>' . esc_html( $user->user_email ) . '</p></div>';
        echo '<a href="' . esc_url( wp_logout_url( $url ) ) . '">' . esc_html__( 'Log Out' ) . '</a></header>';
        if ( function_exists( '\\Codela\\ClientPortal\\enabled' ) && \Codela\ClientPortal\enabled() ) {
            \Codela\ClientPortal\render_endpoint();
        }
        if ( has_action( 'codela_account_signed_in' ) ) {
            echo '<details class="cdl-account-security"><summary>' . esc_html__( 'Security', 'default' ) . '</summary>';
            do_action( 'codela_account_signed_in', $user );
            echo '</details>';
        }
    }
    echo '</section>';
    return (string) ob_get_clean();
}

add_filter( 'the_content', static function( $content ) {
    if ( ! codela_account_is_wordpress_page() || ! in_the_loop() || ! is_main_query()
        || (int) get_the_ID() !== codela_account_wordpress_page_id() ) { return $content; }
    return codela_account_wordpress_markup();
}, 99 );

// The block theme's post-content renderer can run outside the classic loop.
add_filter( 'render_block_core/post-content', static function( $html, $block, $instance ) {
    if ( ! codela_account_is_wordpress_page()
        || (int) ( $instance->context['postId'] ?? 0 ) !== codela_account_wordpress_page_id()
        || str_contains( $html, 'class="cdl-shared-account"' ) ) { return $html; }
    return '<div class="wp-block-post-content">' . codela_account_wordpress_markup() . '</div>';
}, 99, 3 );
