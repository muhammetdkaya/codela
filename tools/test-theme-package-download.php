<?php
/**
 * Deterministic transport acceptance: verified ZIP is required and GitHub
 * transient failures are diagnosed without weakening hash/archive validation.
 */
$root = sys_get_temp_dir() . '/codela-theme-updates-' . bin2hex( random_bytes( 5 ) ) . '/';
mkdir( $root . 'wp-admin/includes', 0770, true );
file_put_contents( $root . 'wp-admin/includes/file.php', '<?php // isolated WordPress stubs' );
file_put_contents( $root . 'wp-admin/includes/class-pclzip.php', '<?php // isolated PclZip stub' );
define( 'ABSPATH', $root );
define( 'CODELA_VERSION', '1.2.7' );
define( 'WC_VERSION', '9.0.2' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['wp_version'] = '6.5.5';
$GLOBALS['calls'] = [];
$GLOBALS['responses'] = [];
$GLOBALS['good'] = 'verified-codela-storefront-archive-fixture';
$GLOBALS['release'] = [
    'theme' => 'codela-storefront',
    'version' => '0.1.244',
    'package' => 'https://github.com/muhammetdkaya/codela-storefront/releases/download/v0.1.244/codela-storefront-0.1.244.zip',
    'sha256' => hash( 'sha256', $GLOBALS['good'] ),
    'requires' => [ 'wordpress' => '6.5', 'php' => '8.0', 'woocommerce' => '9.0', 'codela' => '1.2.5' ],
    'changes' => [],
];
class WP_Error {
    public function __construct( public string $code, public string $message = '' ) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
}
class PclZip {
    public function __construct( private string $filename ) {}
    public function listContent(): array {
        return [
            [ 'filename' => 'codela-storefront/templates/index.html', 'size' => 80 ],
            [ 'filename' => 'codela-storefront/style.css', 'size' => 80 ],
        ];
    }
}
function add_action(...$args) {}
function add_filter(...$args) {}
function get_site_transient( $name ) { return [ 'manifest' => $GLOBALS['release'] ]; }
function is_wp_error( $result ): bool { return $result instanceof WP_Error; }
function wp_tempnam( $name ) { return tempnam( sys_get_temp_dir(), 'sf-theme-' ); }
function wp_delete_file( $path ) { if ( is_file( $path ) ) { unlink( $path ); } }
function wp_remote_retrieve_response_code( $response ) { return (int) ( $response['response']['code'] ?? 0 ); }
function wp_safe_remote_get( $url, $args = [] ) {
    $GLOBALS['calls'][] = [ $url, $args ];
    $reply = array_shift( $GLOBALS['responses'] );
    if ( ! is_array( $reply ) || ! empty( $reply['error'] ) ) {
        return new WP_Error( 'http_request_failed', 'temporary network failure' );
    }
    file_put_contents( $args['filename'], (string) ( $reply['body'] ?? '' ) );
    return [ 'response' => [ 'code' => (int) ( $reply['status'] ?? 200 ) ] ];
}
function expect( $ok, string $description ): void {
    if ( ! $ok ) { throw new RuntimeException( $description ); }
}
require __DIR__ . '/../codela-commerce-toolkit/includes/theme-updates.php';
expect( codela_theme_manifest_valid( $GLOBALS['release'] ), 'Release fixture validated' );
function run_cases( array $responses, $should_succeed, string $failure_fragment = '', int $expected_attempts = 1 ): void {
    $GLOBALS['responses'] = $responses;
    $GLOBALS['calls'] = [];
    $result = codela_theme_build_zip();
    if ( $should_succeed ) {
        expect( is_string( $result ) && is_file( $result ), 'Valid package accepted' );
        wp_delete_file( $result );
    } else {
        expect( $result instanceof WP_Error && 'codela_theme_download' === $result->code, 'Invalid download rejected' );
        expect( str_contains( $result->get_error_message(), $failure_fragment ), 'Failure identifies safe diagnostic category' );
    }
    expect( count( $GLOBALS['calls'] ) === $expected_attempts, 'Network retry count as expected' );
    foreach ( $GLOBALS['calls'] as $call ) {
        expect( $call[0] === $GLOBALS['release']['package'], 'Requests use trusted pinned URL' );
        expect( $call[1]['redirection'] === 5 && $call[1]['stream'] === true &&
            $call[1]['limit_response_size'] === 5 * 1024 * 1024, 'Safe bounded transport preserved' );
    }
}
run_cases( [ [ 'status' => 200, 'body' => $GLOBALS['good'] ] ], true );
run_cases( [ [ 'error' => true ], [ 'status' => 200, 'body' => $GLOBALS['good'] ] ], true, '', 2 );
run_cases( [ [ 'status' => 503 ], [ 'status' => 200, 'body' => $GLOBALS['good'] ] ], true, '', 2 );
run_cases( [ [ 'status' => 403, 'body' => 'forbidden' ] ], false, 'HTTP 403', 1 );
run_cases( [ [ 'status' => 200, 'body' => 'corrupt' ], [ 'status' => 200, 'body' => 'corrupt' ] ], false, 'SHA-256', 2 );
run_cases( [ [ 'error' => true ], [ 'error' => true ] ], false, 'GitHub bağlantısını', 2 );
unlink( $root . 'wp-admin/includes/file.php' );
unlink( $root . 'wp-admin/includes/class-pclzip.php' );
rmdir( $root . 'wp-admin/includes' );
rmdir( $root . 'wp-admin' );
rmdir( $root );
echo "Theme ZIP download/retry/checksum diagnostics accepted\n";
