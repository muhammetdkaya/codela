<?php
/** Run with php tools/test-theme-support.php. No WordPress/database needed. */
define( 'ABSPATH', '/tmp/codela-test-wordpress/' );
define( 'CODELA_PLUGIN_DIR', dirname( __DIR__ ) . '/codela-commerce-toolkit/' );
define( 'WC_VERSION', '11.0' );
$wp_version = '6.5';
$hooks = [];
$caps = [];
$nonce_ok = false;
$multisite = false;
function add_action( $hook, $callback, ...$rest ) { $GLOBALS['hooks'][$hook][] = $callback; }
function __( $s, $d = '' ) { return $s; }
function esc_html__( $s, $d = '' ) { return $s; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['caps'][$cap] ); }
function wp_die( $msg, $title = '', $args = [] ) { throw new RuntimeException( $msg ); }
function check_admin_referer( $action ) { if ( ! $GLOBALS['nonce_ok'] ) { throw new RuntimeException( 'nonce' ); } return true; }
function is_multisite() { return $GLOBALS['multisite']; }
require CODELA_PLUGIN_DIR . 'includes/theme-support.php';
function expect( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
function denied( $op ) { try { codela_theme_authorize( $op ); } catch ( RuntimeException $e ) { return true; } return false; }
$_SERVER['REQUEST_METHOD'] = 'POST';
expect( denied('install'), 'Anonymous installation must be denied' );
$caps = [ 'manage_options'=>true ]; $nonce_ok = true;
expect( denied('install'), 'Settings capability alone must not install themes' );
$caps['install_themes'] = true; $nonce_ok = false;
expect( denied('install'), 'Invalid nonce must be denied' );
$nonce_ok = true; $_SERVER['REQUEST_METHOD'] = 'GET';
expect( denied('install'), 'GET must not mutate themes' );
$_SERVER['REQUEST_METHOD'] = 'POST';
expect( ! denied('install'), 'Authorized POST should be accepted' );
expect( denied('update'), 'Updates require update_themes' );
expect( denied('activate'), 'Activation requires switch_themes' );
expect( denied('arbitrary'), 'Unknown actions must be denied' );
$multisite = true; expect( denied('install'), 'Network installation must not use a site-level action' ); $multisite = false;
expect( [] === codela_theme_requirements(), 'Supported WordPress and WooCommerce should pass' );
$wp_version = '6.4'; expect( count(codela_theme_requirements()) === 1, 'Unsupported WordPress should be rejected' );
$root = codela_theme_package_dir();
expect( is_file($root.'templates/index.html'), 'Block theme must contain index template' );
$json = json_decode(file_get_contents($root.'theme.json'),true,512,JSON_THROW_ON_ERROR);
expect($json['version']===2, 'Theme JSON must support minimum WP version' );
foreach ( new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file ) {
 expect(!$file->isLink(), 'Package must not contain symlinks');
}
$bootstrap=file_get_contents(CODELA_PLUGIN_DIR.'codela-commerce-toolkit.php');
expect(str_contains($bootstrap,"includes/theme-support.php"),'Plugin must load bridge');
$frame=file_get_contents(CODELA_PLUGIN_DIR.'admin/views/settings-frame.php');
expect(str_contains($frame,"'security', 'theme'"),'Theme tab must be allowed in shared settings router');
echo "Theme capabilities, CSRF, method, dependency and package checks passed.\n";
