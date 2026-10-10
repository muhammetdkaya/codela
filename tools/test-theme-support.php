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

$manifest = [ 'theme'=>'codela-storefront', 'version'=>'0.1.2', 'sha256'=>str_repeat('a',64), 'package'=>'https://codela.dev/wp-content/themes/codela-storefront/support/packages/codela-storefront-0.1.2.zip' ];
expect(codela_theme_manifest_valid($manifest),'Fixed vendor manifest should pass');
$bad=$manifest; $bad['package']='https://example.com/theme.zip';
expect(!codela_theme_manifest_valid($bad),'External package URL must be rejected');
$bad=$manifest; $bad['package'].='?redirect=1';
expect(!codela_theme_manifest_valid($bad),'Package queries must be rejected');
$bad=$manifest; $bad['sha256']='invalid';
expect(!codela_theme_manifest_valid($bad),'Checksum must have SHA-256 shape');
$bad=$manifest; $bad['version']=['0.1.2'];
expect(!codela_theme_manifest_valid($bad),'Malformed field types must be rejected without errors');
expect(!codela_theme_manifest_valid(null),'Missing manifest must be rejected');
function get_transient($key) { return []; }
function get_file_data($file,$headers) { return ['Version'=>'0.1.1']; }
expect(null===codela_theme_remote_package(),'Unavailable metadata must preserve bootstrap fallback');
expect('0.1.1'===codela_theme_package_version(),'Fallback must report its actual version');
echo "Independent manifest validation and offline bootstrap fallback passed.\n";

$settings_view = file_get_contents( CODELA_PLUGIN_DIR . 'admin/views/partials/settings-theme.php' );
expect( str_contains( $settings_view, 'codela_theme_settings_sections()' ), 'Theme settings must be theme-declared' );
expect( ! str_contains( $settings_view, 'name="brand"' ), 'The plugin must not hard-code theme fields' );
expect( str_contains( $frame, "theme_tabs" ), 'Theme submenus must participate in admin routing' );
expect( str_contains( file_get_contents( CODELA_PLUGIN_DIR . 'includes/theme-support.php' ), 'codela_theme_save_section' ), 'Only declared sections can be saved' );
echo "Declarative theme-settings shell checks passed.\n";
