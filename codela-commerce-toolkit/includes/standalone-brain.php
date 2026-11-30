<?php
/**
 * Opt-in, theme-independent shell for the existing Brain admin views.
 * No new authentication, permissions, storage or module implementations.
 */
defined( 'ABSPATH' ) || exit;

function codela_brain_shell_enabled(): bool {
    $settings = get_option( 'codela_settings', [] );
    return is_array( $settings ) && ! empty( $settings['standalone_brain_enabled'] );
}

function codela_brain_shell_url( array $args = [] ): string {
    return add_query_arg( array_merge( $args, [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain' ] ), home_url( '/brain/' ) );
}

/** Match only the exact route, respecting subdirectory installations. */
function codela_brain_shell_matches_path( string $url ): bool {
    $path = wp_parse_url( $url, PHP_URL_PATH );
    $expected = wp_parse_url( home_url( '/brain/' ), PHP_URL_PATH );
    return is_string( $path ) && is_string( $expected ) && untrailingslashit( $path ) === untrailingslashit( $expected );
}

/** Never take over a real WordPress page or other resolved content. */
function codela_brain_shell_path_available(): bool {
    return ! get_page_by_path( 'brain', OBJECT, [ 'page', 'post' ] );
}

function codela_brain_shell_same_origin( string $url, string $base ): bool {
    $a = wp_parse_url( $url );
    $b = wp_parse_url( $base );
    if ( ! is_array( $a ) || ! is_array( $b ) || isset( $a['user'] ) || isset( $a['pass'] ) ) { return false; }
    $scheme_a = strtolower( (string) ( $a['scheme'] ?? '' ) );
    $scheme_b = strtolower( (string) ( $b['scheme'] ?? '' ) );
    return in_array( $scheme_a, [ 'https', 'http' ], true ) && $scheme_a === $scheme_b
        && strtolower( (string) ( $a['host'] ?? '' ) ) === strtolower( (string) ( $b['host'] ?? '' ) )
        && (int) ( $a['port'] ?? ( 'https' === $scheme_a ? 443 : 80 ) ) === (int) ( $b['port'] ?? ( 'https' === $scheme_b ? 443 : 80 ) );
}

/** Convert only canonical Codela Brain navigation destinations. Keep actual
 * admin-post.php, admin-ajax.php, technical settings and third-party URLs intact.
 */
function codela_brain_shell_map_url( string $url, ?string $admin = null ): string {
    $admin = $admin ?? admin_url( 'admin.php' );
    if ( ! codela_brain_shell_same_origin( $url, $admin ) || wp_parse_url( $url, PHP_URL_PATH ) !== wp_parse_url( $admin, PHP_URL_PATH ) ) { return $url; }
    $args = [];
    parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
    if ( 'codela-commerce-toolkit' !== ( $args['page'] ?? '' ) || 'brain' !== ( $args['view'] ?? 'brain' ) ) { return $url; }
    // System logs are technical administration, not part of this pilot.
    if ( 'debug-log' === ( $args['tab'] ?? '' ) ) { return $url; }
    $mapped = codela_brain_shell_url( $args );
    $fragment = wp_parse_url( $url, PHP_URL_FRAGMENT );
    return is_string( $fragment ) && '' !== $fragment ? $mapped . '#' . $fragment : $mapped;
}

function codela_brain_shell_rendering(): bool {
    return ! empty( $GLOBALS['codela_brain_shell_rendering'] );
}

/** Restrict URL mapping to the rendering call; do not affect WordPress globally. */
function codela_brain_shell_render( callable $render ) {
    $admin = admin_url( 'admin.php' );
    $previous = codela_brain_shell_rendering();
    $filter = static function ( $url ) use ( $admin ) {
        return codela_brain_shell_map_url( (string) $url, $admin );
    };
    $GLOBALS['codela_brain_shell_rendering'] = true;
    add_filter( 'admin_url', $filter, 20 );
    try { return $render(); }
    finally {
        remove_filter( 'admin_url', $filter, 20 );
        $GLOBALS['codela_brain_shell_rendering'] = $previous;
    }
}

/** Admin POST actions retain their original nonce/capability checks. Only the
 * successful redirect destination is mapped, and only for a verified Brain
 * referrer on this site. No new mutation endpoint is exposed.
 */
function codela_brain_shell_post_redirect( $location ) {
    if ( ! codela_brain_shell_enabled() || ! current_user_can( 'manage_options' ) || ! codela_brain_shell_path_available() ) { return $location; }
    $referer = wp_get_referer();
    // WordPress nonce fields usually store a relative, same-site request path.
    if ( is_string( $referer ) && str_starts_with( $referer, '/' ) && ! str_starts_with( $referer, '//' ) && ! str_contains( $referer, '\\' ) ) {
        $origin = wp_parse_url( home_url( '/' ) );
        $referer = $origin['scheme'] . '://' . $origin['host'] . ( isset( $origin['port'] ) ? ':' . $origin['port'] : '' ) . $referer;
    }
    if ( ! is_string( $referer ) || ! codela_brain_shell_same_origin( $referer, home_url( '/' ) ) || ! codela_brain_shell_matches_path( $referer ) ) { return $location; }
    return codela_brain_shell_map_url( (string) $location );
}

function codela_brain_shell_mark_private(): void {
    if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
    nocache_headers();
    header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
    header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
    header( 'X-Frame-Options: SAMEORIGIN', true );
    header( 'Referrer-Policy: same-origin', true );
}

// A cache drop-in or CDN may run before WordPress plugins. Deployments must
// also exclude /brain/ from full-page caching before enabling this pilot.
function codela_brain_shell_prepare_request( $wp ): void {
    if ( ! codela_brain_shell_enabled() || ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) { return; }
    if ( ! codela_brain_shell_matches_path( wp_unslash( $_SERVER['REQUEST_URI'] ) ) || ! codela_brain_shell_path_available() ) { return; }
    if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }

    // With plain permalinks WP may treat an unmatched path as the homepage,
    // rather than a 404. Reserve only the exact opted-in route; never override
    // a matched rewrite rule or a request that resolves explicit WP content.
    if ( empty( $wp->matched_rule ) ) {
        $query = (array) $wp->query_vars;
        if ( isset( $query['page'] ) && 'codela-commerce-toolkit' === $query['page'] ) {
            unset( $query['page'] );
        }
        if ( ! array_diff_key( $query, [ 'error' => true ] ) ) {
            $wp->query_vars = [ 'error' => '404' ];
        }
    }
}
add_action( 'parse_request', 'codela_brain_shell_prepare_request', 1 );

add_action( 'admin_init', static function () {
    // Only the standard authenticated form dispatcher, never ordinary admin navigation.
    global $pagenow;
    if ( codela_brain_shell_enabled() && 'admin-post.php' === $pagenow && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        add_filter( 'wp_redirect', 'codela_brain_shell_post_redirect', 20 );
    }
} );

add_action( 'template_redirect', 'codela_brain_shell_dispatch', -100 );

function codela_brain_shell_dispatch(): void {
    if ( ! codela_brain_shell_enabled() || ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) || ! codela_brain_shell_matches_path( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) { return; }
    if ( ! codela_brain_shell_path_available() || ! is_404() ) { return; }
    codela_brain_shell_mark_private();
    if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) { status_header( 405 ); exit; }
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( wp_login_url( codela_brain_shell_url() ) );
        exit;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
    }
    $view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'brain';
    $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'inbox';
    if ( 'brain' !== $view || 'debug-log' === $tab ) {
        wp_safe_redirect( admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' ) );
        exit;
    }
    // Only after authorization: reuse WP admin helpers and the existing Brain view.
    require_once ABSPATH . 'wp-admin/includes/admin.php';
    require_once CODELA_PLUGIN_DIR . 'includes/admin-ui.php';
    require_once CODELA_PLUGIN_DIR . 'admin/class-admin.php';
    $_GET['page'] = 'codela-commerce-toolkit';
    $_GET['view'] = 'brain';
    $_REQUEST['page'] = 'codela-commerce-toolkit';
    $_REQUEST['view'] = 'brain';
    $admin = new \Codela\Admin\Admin();
    $settings = get_option( 'codela_settings', [] );
    $mode = is_array( $settings ) && 'dark' === ( $settings['appearance_mode'] ?? '' ) ? 'dark' : 'light';
    $html = codela_brain_shell_render( static function() {
        return codela_capture_output( static function() {
            require CODELA_PLUGIN_DIR . 'admin/views/brain.php';
        } );
    } );
    if ( ! is_string( $html ) || '' === trim( $html ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' ) );
        exit;
    }
    codela_brain_shell_render( static function() use ( $admin ) {
        $admin->enqueue_assets( 'codela-standalone-brain' );
    } );
    status_header( 200 );
    if ( 'HEAD' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { exit; }
    ?><!doctype html>
<html <?php language_attributes(); ?> class="codela-theme-<?php echo esc_attr( $mode ); ?>">
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title><?php esc_html_e( 'Codela Brain', 'codela-commerce-toolkit' ); ?></title>
    <?php wp_print_styles(); wp_print_head_scripts(); ?>
</head>
<body class="wp-core-ui codela-standalone-brain codela-theme-<?php echo esc_attr( $mode ); ?>">
    <div id="wpwrap"><main id="wpcontent"><div id="wpbody"><div id="wpbody-content">
        <?php
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Existing trusted Brain template escapes its own dynamic output.
        echo $html;
        ?>
    </div></div></main></div>
    <?php wp_print_footer_scripts(); ?>
</body>
</html><?php
    exit;
}
