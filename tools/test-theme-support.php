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
expect( str_contains( $frame, "'theme' === \$current_tab || in_array( \$current_tab, \$theme_tabs, true )" ), 'Theme overview must expand its section submenus' );
expect( str_contains( file_get_contents( CODELA_PLUGIN_DIR . 'includes/theme-support.php' ), 'codela_theme_save_section' ), 'Only declared sections can be saved' );
echo "Declarative theme-settings shell checks passed.\n";


// Theme-owned settings contract: no real WordPress database or theme installation needed.
function get_option( $key, $fallback = false ) { return $GLOBALS['test_theme_options'][ $key ] ?? $fallback; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['test_theme_options'][ $key ] = $value; return true; }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return stripslashes( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_get_nav_menu_object( $id ) { return 5 === (int) $id ? (object) [ 'term_id' => 5 ] : false; }
function get_post_type( $id ) { return 10 === (int) $id ? 'attachment' : (42 === (int) $id ? 'product' : 'post'); }
function sanitize_textarea_field($value){return trim(strip_tags($value));}
function esc_url_raw($value,...$args){return $value;}
function wp_attachment_is_image($id){return (int)$id===10;}
function get_term($id,$taxonomy){return (int)$id===7?(object)['term_id'=>7,'name'=>'Lighting']:null;}
function is_wp_error($v){return false;}
function get_terms($args){return [(object)['term_id'=>7,'name'=>'Lighting']];}
function wp_get_attachment_image_url(...$args){return '/image.svg';}
function wp_generate_uuid4(){return bin2hex(random_bytes(16));}
function get_post_status( $id ) { return 42 === (int) $id ? 'publish' : 'draft'; }
function wp_get_theme( $slug ) {
    expect( 'codela-storefront' === $slug, 'Only the declared theme should be read' );
    return new class {
        public function exists() { return $GLOBALS['test_theme_installed']; }
        public function get( $key ) { return 'TextDomain' === $key ? 'codela-storefront' : ''; }
        public function get_stylesheet_directory() { return $GLOBALS['test_theme_root']; }
    };
}
// Render the real admin form to verify default/on/off values, not a hand-built checkbox.
function get_template() { return 'codela-storefront'; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function esc_html_e( $s, $domain = '' ) { echo esc_html( $s ); }
function admin_url( $s ) { return '/wp-admin/' . $s; }
function home_url( $s ) { return 'https://store.test' . $s; }
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="test">'; }
function submit_button() { echo '<button>Save</button>'; }
function wp_get_nav_menus() { return []; }
function selected( $a, $b ) { if ( $a === $b ) { echo 'selected'; } }
function checked( $value ) { if ( $value ) { echo 'checked="checked"'; } }
function test_theme_form() {
    $current_tab = 'theme-header';
    ob_start();
    include CODELA_PLUGIN_DIR . 'admin/views/partials/settings-theme.php';
    return ob_get_clean();
}
$test_theme_root = sys_get_temp_dir() . '/codela-settings-' . bin2hex( random_bytes( 6 ) );
$GLOBALS['test_theme_root'] = $test_theme_root;
$GLOBALS['test_theme_installed'] = true;
$GLOBALS['test_theme_options'] = [ 'codela_theme_settings' => [
    'brand' => 'Old brand', 'menu_id' => 0, 'hero_product_id' => 42,
    'footer_text' => 'Preserve this note', 'unrelated_key' => 'untouched',
] ];
mkdir( $test_theme_root . '/config', 0700, true );
$test_schema = [
    'schema_version' => 1,
    'sections' => [
        [ 'id' => 'header', 'label' => 'Header', 'fields' => [
            [ 'id' => 'brand', 'label' => 'Brand', 'type' => 'text', 'maxlength' => 20 ],
            [ 'id' => 'menu_id', 'label' => 'Main menu', 'type' => 'menu' ],
            [ 'id' => 'mobile_dock_enabled', 'label' => 'Mobile bottom navigation', 'type' => 'checkbox', 'default' => true ],
        ] ],
        [ 'id' => 'homepage', 'label' => 'Homepage', 'fields' => [
            [ 'id' => 'hero_product_id', 'label' => 'Featured product', 'type' => 'product' ],
        ] ],
        [ 'id' => 'footer', 'label' => 'Footer', 'fields' => [
            [ 'id' => 'footer_text', 'label' => 'Footer note', 'type' => 'text' ],
        ] ],
    ],
];
$test_schema_file = $test_theme_root . '/config/settings.json';
try {
    file_put_contents( $test_schema_file, json_encode( $test_schema, JSON_THROW_ON_ERROR ) );
    $sections = codela_theme_settings_sections();
    expect( [ 'header', 'homepage', 'footer' ] === array_keys( $sections ), 'Three declared theme sections should load' );
    expect( true === $sections['header']['fields']['mobile_dock_enabled']['default'], 'Schema default remains a strict boolean' );
    expect( ! codela_theme_save_section( 'unlisted', [ 'brand' => 'forged' ] ), 'Undeclared sections must be rejected' );
    expect( codela_theme_save_section( 'header', [
        'brand' => ' New <b>Shop</b> ', 'menu_id' => '5', 'footer_text' => 'should not change',
    ] ), 'Header section save should succeed' );
    $saved = codela_theme_settings();
    expect( 'New Shop' === $saved['brand'], 'Brand must be sanitized' );
    expect( 5 === $saved['menu_id'], 'Valid WordPress menu must be accepted' );
    expect( 'Preserve this note' === $saved['footer_text'], 'Saving Header must not clear Footer' );
    expect( 42 === $saved['hero_product_id'], 'Saving Header must not clear Homepage' );
    expect( 'untouched' === $saved['unrelated_key'], 'Unknown existing options must be preserved' );
    $before = $GLOBALS['test_theme_options']['codela_theme_settings'];
    expect( ! codela_theme_save_section( 'header', [ 'brand' => [ 'nested' ], 'menu_id' => 5 ] ), 'Non-scalar input must be rejected' );
    expect( $before === $GLOBALS['test_theme_options']['codela_theme_settings'], 'Rejected saves must not partially write' );
    expect( codela_theme_save_section( 'homepage', [ 'hero_product_id' => '99' ] ), 'Homepage save should succeed' );
    expect( 0 === codela_theme_settings()['hero_product_id'], 'Unpublished or unrelated product ID must be rejected' );
    expect( codela_theme_save_section( 'footer', [ 'footer_text' => 'Safe <b>note</b>' ] ), 'Footer save should succeed' );
    expect( 'Safe note' === codela_theme_settings()['footer_text'], 'Footer text must be plain text' );
    foreach ( [ '1' => true, '0' => false, '' => false ] as $raw => $expected ) {
        expect( codela_theme_save_section( 'header', [ 'brand' => 'Test', 'menu_id' => 5, 'mobile_dock_enabled' => (string) $raw ] ), 'Checkbox should accept on/off values' );
        expect( $expected === codela_theme_settings()['mobile_dock_enabled'], 'Checkbox must persist a boolean' );
        expect( 'Safe note' === codela_theme_settings()['footer_text'], 'Toggle preserves other sections' );
    }
    foreach ( [ 'yes', 'false', '2', [ '1' ] ] as $invalid ) {
        $before = $GLOBALS['test_theme_options']['codela_theme_settings'];
        expect( ! codela_theme_save_section( 'header', [ 'brand' => 'Forged', 'mobile_dock_enabled' => $invalid ] ), 'Malformed checkbox rejected' );
        expect( $before === $GLOBALS['test_theme_options']['codela_theme_settings'], 'Invalid checkbox must not partially write' );
    }
    expect( codela_theme_save_section( 'header', [ 'brand' => 'Test' ] ), 'Unchecked omission is accepted' );
    expect( false === codela_theme_settings()['mobile_dock_enabled'], 'Unchecked omission saves false' );
    expect( str_contains( test_theme_form(), 'type="hidden" name="theme_values[mobile_dock_enabled]" value="0"' ), 'Admin renders an explicit checkbox off value' );
    unset( $GLOBALS['test_theme_options']['codela_theme_settings']['mobile_dock_enabled'] );
    $form = test_theme_form();
    expect( (bool) preg_match( '/<input type="checkbox"[^>]*id="codela-theme-mobile_dock_enabled"[^>]*checked="checked"/', $form ), 'Unsaved default renders checked' );
    $GLOBALS['test_theme_options']['codela_theme_settings']['mobile_dock_enabled'] = false;
    $form = test_theme_form();
    expect( (bool) preg_match( '/<input type="checkbox"[^>]*id="codela-theme-mobile_dock_enabled"/', $form ), 'Checkbox is still rendered when disabled' );
    expect( ! preg_match( '/<input type="checkbox"[^>]*checked="checked"/', $form ), 'Saved false must not revert to schema default' );
    // Structured settings: bounded rows, stable identity, real taxonomy/media and atomic failures.
    $test_schema['sections'][] = [ 'id'=>'homepage-edit', 'label'=>'Homepage', 'fields'=>[
        [ 'id'=>'rows', 'type'=>'repeater', 'label'=>'Sections', 'max_items'=>4, 'fields'=>[
            [ 'id'=>'title', 'type'=>'text', 'label'=>'Title' ],
            [ 'id'=>'description', 'type'=>'textarea', 'label'=>'Description', 'maxlength'=>300 ],
            [ 'id'=>'image_id', 'type'=>'image', 'label'=>'Image' ],
            [ 'id'=>'category_id', 'type'=>'category', 'label'=>'Category' ],
            [ 'id'=>'source', 'type'=>'select', 'label'=>'Source', 'options'=>['new'=>'New','best_sellers'=>'Best sellers'] ],
            [ 'id'=>'url', 'type'=>'url', 'label'=>'URL' ],
        ] ],
    ] ];
    file_put_contents( $test_schema_file, json_encode( $test_schema, JSON_THROW_ON_ERROR ) );
    $row = ['_id'=>'row-one','title'=>'Safe <b>title</b>','description'=>"Line one\nLine two",'image_id'=>'10','category_id'=>'7','source'=>'new','url'=>'/shop/'];
    expect(codela_theme_save_section('homepage-edit',['rows'=>[$row]]),'Nested row saves');
    $saved=codela_theme_settings();expect($saved['rows'][0]['title']==='Safe title'&&$saved['rows'][0]['_id']==='row-one','Sanitization and stable identity');
    expect($saved['rows'][0]['description']==="Line one\nLine two",'Textarea preserves line breaks');
    $second=$row;$second['_id']='row-two';$second['source']='best_sellers';
    expect(codela_theme_save_section('homepage-edit',['rows'=>[$second,$row]]),'Explicit order saves');
    expect(codela_theme_settings()['rows'][0]['_id']==='row-two','Row order is preserved');
    foreach ([['source'=>'forged'],['image_id'=>'99'],['category_id'=>'99'],['url'=>'javascript:alert(1)'],['url'=>'//evil.test'],['title'=>['nested']],['_id'=>['invalid']]] as $mutation) {
        $before=$GLOBALS['test_theme_options']['codela_theme_settings'];
        expect(!codela_theme_save_section('homepage-edit',['rows'=>[array_replace($row,$mutation)]]),'Malformed structured field rejected');
        expect($before===$GLOBALS['test_theme_options']['codela_theme_settings'],'No partial structured writes');
    }
    expect(!codela_theme_save_section('homepage-edit',['rows'=>[$row,$row]]),'Duplicate identities rejected');
    expect(!codela_theme_save_section('homepage-edit',['rows'=>array_fill(0,5,$row)]),'Fifth section rejected');
    expect(codela_theme_save_section('homepage-edit',['rows'=>[]]),'Empty list can be saved');
    $current_tab='theme-homepage-edit';ob_start();include CODELA_PLUGIN_DIR.'admin/views/partials/settings-theme.php';$structured_form=ob_get_clean();
    expect(str_contains($structured_form,'<template>')&&str_contains($structured_form,'data-max="4"'),'Real admin renderer exposes bounded template');
    expect(str_contains($structured_form,'data-media')&&str_contains($structured_form,'data-up')&&str_contains($structured_form,'data-down'),'Real media picker and keyboard sort controls');
    if(getenv('RENDER_THEME_SETTINGS')){file_put_contents(getenv('RENDER_THEME_SETTINGS'),$structured_form);}
    echo "Nested theme settings: reorder, media, taxonomy, URL, limits and atomic validation passed.\n";

    $test_theme_installed = false;
    $GLOBALS['test_theme_installed'] = false;
    expect( [] === codela_theme_settings_sections(), 'Missing theme must expose no settings' );
    expect( ! codela_theme_save_section( 'header', [ 'brand' => 'invalid' ] ), 'Missing theme must reject saves' );
    $GLOBALS['test_theme_installed'] = true;
    file_put_contents( $test_schema_file, '{"schema_version":2,"sections":[]}' );
    expect( [] === codela_theme_settings_sections(), 'Unknown schema version must be rejected' );
} finally {
    unlink( $test_schema_file );
    rmdir( $test_theme_root . '/config' );
    rmdir( $test_theme_root );
}
echo "Theme settings schema and section-save behavior passed.\n";


