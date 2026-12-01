<?php
/** Execute the production count endpoint and enqueue boundary without a WordPress install. */
namespace Codela\Admin {
    // Asset timestamps are irrelevant to this isolated enqueue test.
    function filemtime( $path ) { return 1; }
}

namespace {
    define( 'ABSPATH', '/tmp/codela-unit-wp/' );
    define( 'CODELA_PLUGIN_DIR', dirname( __DIR__ ) . '/codela-commerce-toolkit/' );
    define( 'CODELA_PLUGIN_URL', 'https://store.test/wp-content/plugins/codela/' );

    $hooks = [];
    $caps = [];
    $scripts = [];
    $localized = [];
    $nonce_checks = [];
    $plural_calls = [];
    $brain_count = 0;
    $brain_reads = 0;

    function expect( $value, $message ) {
        if ( ! $value ) { throw new \RuntimeException( $message ); }
    }
    function add_action( $name, $callback, ...$rest ) { $GLOBALS['hooks'][$name][] = $callback; }
    function current_user_can( $cap ) { return ! empty( $GLOBALS['caps'][$cap] ); }
    function __( $text, $domain = '' ) { return 'Notifications' === $text ? 'Bildirimler' : $text; }
    function _n( $single, $plural, $count, $domain ) {
        $GLOBALS['plural_calls'][] = [ $single, $plural, $count, $domain ];
        return '%d okunmamış bildirim';
    }
    function admin_url( $path ) { return 'https://store.test/wp-admin/' . $path; }
    function wp_create_nonce( $action ) { return 'nonce:' . $action; }
    function check_ajax_referer( $action, $query_arg = false, $stop = true ) {
        $GLOBALS['nonce_checks'][] = [ $action, $query_arg, $stop ];
        return ( $_REQUEST[$query_arg] ?? '' ) === wp_create_nonce( $action ) ? 1 : false;
    }
    function codela_get_brain_total_urgent_count() {
        ++$GLOBALS['brain_reads'];
        return $GLOBALS['brain_count'];
    }
    function codela_get_brain_tasks( ...$args ) { throw new \RuntimeException( 'Count endpoint must not fetch task contents.' ); }
    function codela_bump_brain_cache_version() { throw new \RuntimeException( 'Polling must not clear Brain cache.' ); }
    function delete_transient( $key ) { throw new \RuntimeException( 'Polling must not delete cached data.' ); }
    function wp_enqueue_style( ...$args ) {}
    function wp_add_inline_style( $handle, $css ) { $GLOBALS['inline_styles'][$handle] = $css; }
    function absint( $value ) { return abs( (int) $value ); }
    function sanitize_hex_color( $value ) { return preg_match('/^#[a-f0-9]{6}$/i', $value) ? $value : null; }
    function apply_filters( $name, $value, ...$args ) { return $value; }
    require CODELA_PLUGIN_DIR . 'includes/store-appearance.php';
    require CODELA_PLUGIN_DIR . 'includes/agency-design.php';
    function wp_enqueue_script( $handle, $src, $deps, $version, $footer ) {
        $GLOBALS['scripts'][$handle] = compact( 'src', 'deps', 'version', 'footer' );
    }
    function wp_localize_script( $handle, $object, $data ) {
        $GLOBALS['localized'][$object] = [ 'handle' => $handle, 'data' => $data ];
    }
    function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
    function wp_unslash( $value ) { return stripslashes( $value ); }
    function get_option( $key, $default = false ) { return $default; }

    class JsonResponse extends \RuntimeException {
        public $success;
        public $data;
        public $status;
        public function __construct( $success, $data, $status ) {
            parent::__construct( 'JSON response' );
            $this->success = $success;
            $this->data = $data;
            $this->status = $status;
        }
    }
    function wp_send_json_success( $data, $status = 200 ) { throw new JsonResponse( true, $data, $status ); }
    function wp_send_json_error( $data, $status = 200 ) { throw new JsonResponse( false, $data, $status ); }

    require CODELA_PLUGIN_DIR . 'admin/class-admin.php';
    $admin = new \Codela\Admin\Admin();
    $admin->register_ajax();
    $hook = 'wp_ajax_codela_header_notification_count';
    expect( count( $hooks[$hook] ?? [] ) === 1, 'Register the authenticated count endpoint once.' );
    expect( ! isset( $hooks['wp_ajax_nopriv_codela_header_notification_count'] ), 'No unauthenticated count endpoint.' );
    expect( $hooks[$hook][0] === [ $admin, 'ajax_header_notification_count' ], 'Hook uses the production handler.' );

    function request_count( $method = 'POST', $nonce = 'nonce:codela_header_notifications' ) {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = 'POST' === $method && null !== $nonce ? [ 'nonce' => $nonce ] : [];
        $_GET = 'GET' === $method ? [ 'nonce' => $nonce ] : [];
        $_REQUEST = array_merge( $_GET, $_POST );
        try {
            call_user_func( $GLOBALS['hooks']['wp_ajax_codela_header_notification_count'][0] );
        } catch ( JsonResponse $response ) {
            return $response;
        }
        throw new \RuntimeException( 'Endpoint must terminate with a JSON response.' );
    }
    function expect_denied( $status, $method = 'POST', $nonce = 'nonce:codela_header_notifications' ) {
        $reads_before = $GLOBALS['brain_reads'];
        $response = request_count( $method, $nonce );
        expect( ! $response->success && $status === $response->status, 'Reject the request with the expected HTTP status.' );
        expect( array_keys( $response->data ) === [ 'message' ], 'Denied responses expose no counts or task data.' );
        expect( $GLOBALS['brain_reads'] === $reads_before, 'Denied requests never read Brain data.' );
    }

    // A valid nonce is not authorization for a subscriber or shop manager.
    foreach ( [ [], [ 'read' => true ], [ 'manage_woocommerce' => true ] ] as $caps ) {
        expect_denied( 403 );
    }
    expect( [] === $nonce_checks, 'Capability is checked before nonce verification or data access.' );
    $caps = [ 'manage_options' => true ];
    expect_denied( 405, 'GET' );
    expect_denied( 405, 'PUT' );
    expect_denied( 405, '' );
    expect_denied( 403, 'POST', null );
    expect_denied( 403, 'POST', [ 'invalid' ] );
    expect_denied( 403, 'POST', 'invalid' );
    expect_denied( 403, 'POST', 'nonce:codela_admin' );
    expect( count( $nonce_checks ) === 2, 'Missing or malformed nonces fail without reaching WordPress verification.' );

    foreach ( [ 0, 1, 12, 123, 1200, -3 ] as $brain_count ) {
        $before = $brain_reads;
        $response = request_count();
        $expected_count = max( 0, $brain_count );
        expect( $response->success && 200 === $response->status, 'Authorized POST succeeds.' );
        expect( $response->data === [
            'count' => $expected_count,
            'label' => $expected_count > 0 ? $expected_count . ' okunmamış bildirim' : 'Bildirimler',
        ], 'Only a nonnegative count and localized accessible label are returned.' );
        expect( $brain_reads === $before + 1, 'Read the existing total once without enumerating notification contents.' );
        expect( is_int( $response->data['count'] ), 'Counts retain integer type, including zero.' );
    }
    foreach ( $nonce_checks as $check ) {
        expect( $check === [ 'codela_header_notifications', 'nonce', false ], 'All verifications use the dedicated nonce action.' );
    }
    expect( count( $plural_calls ) === 4, 'Positive counts use localized plural formatting.' );
    foreach ( $plural_calls as $call ) {
        expect( $call[0] === '%d unread notification' && $call[1] === '%d unread notifications' && $call[3] === 'codela-commerce-toolkit', 'Reuse the existing translated header labels.' );
    }

    // The controller/configuration only load in authorized Codela admin screens.
    $_GET = [];
    $admin->enqueue_assets( 'dashboard' );
    expect( [] === $scripts && [] === $localized, 'No polling assets on unrelated admin screens.' );
    $admin->enqueue_assets( 'toplevel_page_codela-commerce-toolkit' );
    expect( isset( $scripts['codela-header-notifications'] ), 'Enqueue the dedicated controller.' );
    $asset = $scripts['codela-header-notifications'];
    expect( $asset['src'] === CODELA_PLUGIN_URL . 'admin/assets/header-notifications.js', 'Use the plugin-owned asset.' );
    expect( $asset['deps'] === [ 'jquery', 'codela-admin' ] && true === $asset['footer'], 'Load after the existing admin shell in the footer.' );
    expect( $localized['codelaHeaderNotifications'] === [
        'handle' => 'codela-header-notifications',
        'data' => [ 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => 'nonce:codela_header_notifications' ],
    ], 'Localize only the AJAX URL and dedicated nonce under the agreed name.' );
    $caps = [];
    $scripts = [];
    $localized = [];
    $admin->enqueue_assets( 'toplevel_page_codela-commerce-toolkit' );
    expect( ! isset( $scripts['codela-header-notifications'] ) && ! isset( $localized['codelaHeaderNotifications'] ), 'No count controller or nonce for users without manage_options.' );

    echo "Header notification count authorization, nonce, POST-only, minimal payload, localization and enqueue checks passed.\n";
}
