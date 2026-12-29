<?php
/** P1-86. Run with wp eval-file tools/test-store-app-topics-wordpress.php magaza on a disposable shop. */
use Codela\Core\ModuleRegistry;
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$expect = static function ( $ok, $message ) { if ( ! $ok ) { WP_CLI::error( $message ); } };
$owner = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner && StorePanel::is_owner( $owner ), 'Mağaza sahibi bulunamadı.' );

// Inspect the actual ordered lists, not a second hand-maintained copy.
$js = file_get_contents( CODELA_PLUGIN_DIR . 'store-app/assets/topics.js' );
preg_match( '/export const inventory = \{(.*?)\n\};/s', $js, $match );
$expect( 6 === preg_match_all( '/^\s*[a-z]+: \[/m', $match[1] ?? '' ), 'Altı başlık olmalı.' );
preg_match_all( "/'([a-z0-9-]+)'/", $match[1], $slugs );
$places = array_count_values( array_merge( $slugs[1], [ 'card-payment', 'cargo-label', 'kvkk', 'store-appearance', 'product-import' ] ) );
foreach ( ModuleRegistry::instance()->all() as $slug => $meta ) {
	if ( empty( $meta['group'] ) && empty( $meta['settings_only'] ) && 'dev' !== ( $meta['type'] ?? '' ) ) {
		$expect( 1 === ( $places[ $slug ] ?? 0 ), "Özellik tek yerde olmalı: $slug" );
	}
}

$keys = [ 'codela_settings', 'codela_active_modules', 'woocommerce_bacs_accounts' ];
$kept = array_combine( $keys, array_map( static fn( $key ) => get_option( $key, null ), $keys ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$GLOBALS['wp_rest_server'] = null;
$call = static function ( $path, $on = null ) {
	$r = new WP_REST_Request( null === $on ? 'GET' : 'POST', '/codela/v1/panel/' . $path );
	if ( null !== $on ) { $r->set_param( 'on', $on ); }
	return rest_do_request( $r );
};
wp_set_current_user( 0 );
$expect( 200 !== $call( 'modules/trust-badges' )->get_status(), 'Ziyaretçi ayar okudu.' );
wp_set_current_user( $owner->ID );
update_option( 'codela_active_modules', [] );
$expect( 404 === $call( 'modules/growth' )->get_status(), 'Grup ayrı bir sayfa oldu.' );
$expect( ! isset( $call( 'modules/trust-badges' )->get_data()['values'] ), 'Kapalı özellik ayar döndürdü.' );
$expect( 200 === $call( 'modules/trust-badges', true )->get_status(), 'Özellik açılamadı.' );
$detail = $call( 'modules/trust-badges' )->get_data();
$expect( ! empty( $detail['on'] ) && isset( $detail['values']['badges'] ) && empty( $detail['wordpress'] ), 'Açık özellik ya da yönetici sınırı yanlış.' );
$expect( 404 === $call( 'modules/webhooks' )->get_status(), 'Kanvas içeriği açıldı.' );
$missing = static fn() => $call( 'settings' )->get_data()['missing'];
$gateways = WC()->payment_gateways()->payment_gateways();
$enabled = [];
foreach ( $gateways as $id => $gate ) {
	$enabled[ $id ] = $gate->enabled;
	$gate->enabled = 'no';
}
$expect( in_array( 'payment', $missing(), true ), 'Ödeme eksiği yok.' );
$gateways['bacs']->enabled = 'yes';
update_option( 'woocommerce_bacs_accounts', [ [ 'iban' => ' ' ] ] );
$expect( ! in_array( 'payment', $missing(), true ) && in_array( 'iban', $missing(), true ), 'Boş IBAN gözden kaçtı.' );
update_option( 'woocommerce_bacs_accounts', [ [ 'iban' => 'TEST' ] ] );
$expect( ! in_array( 'iban', $missing(), true ), 'Kayıttan sonra IBAN uyarısı kaldı.' );
foreach ( $gateways as $id => $gate ) { $gate->enabled = $enabled[ $id ]; }
foreach ( $kept as $key => $value ) { null === $value ? delete_option( $key ) : update_option( $key, $value ); }
WP_CLI::success( 'Ayarlar, özellik grupları, eksikler ve yetki sınırı doğru.' );
