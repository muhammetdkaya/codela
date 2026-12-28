<?php
/**
 * P1-60: ETBİS kaydı. Which links are taken, who may write one, when the Panel reminds.
 *   wp eval-file tools/test-store-app-etbis-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;
use Codela\Modules\Kvkk\Etbis;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'ETBİS kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$names = [ 'codela_settings', 'codela_active_modules', 'codela_etbis', 'codela_kvkk_settings', 'woocommerce_coming_soon' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
register_shutdown_function( static function () use ( &$kept ): void { foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); } } );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
\Codela\Core\ModuleRegistry::instance()->activate( 'kvkk' );
delete_option( 'codela_etbis' );
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $body = [] ): array {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$save = static fn( array $body ): array => $call( 'POST', 'settings/etbis', $body );
wp_set_current_user( 0 );
$expect( 401 === $save( [ 'skip' => true ] )[0], 'Ziyaretçi yazabildi.' );
wp_set_current_user( $owner->ID );
$expect( [ 'url' => '', 'skip' => false, 'site' => Etbis::SITE ] === $call( 'GET', 'settings' )[1]['etbis'], 'Boş başlangıç yanlış.' );
foreach ( [ 'deneme', '1234567890', 'https://example.com/?x=eticaret.gov.tr/', 'https://eticaret.gov.tr.example.com/abc', 'javascript:alert(1)', 'https://eticaret.gov.tr/' ] as $wrong ) { $expect( 400 === $save( [ 'link' => $wrong ] )[0] && '' === Etbis::url(), 'Başka adres alındı: ' . $wrong ); }
$right = 'https://etbis.eticaret.gov.tr/sitedogrulama/1234567890';
foreach ( [ $right, ' ' . $right . ' ', str_replace( 'https', 'http', $right ), 'etbis.eticaret.gov.tr/sitedogrulama/1234567890', '<div id="ETBIS"><a href="' . $right . '" target="_blank"><img src="data:image/jpeg;base64,AAAA"></a></div>', '&lt;a href=&quot;' . $right . '&quot;&gt;' ] as $text ) {
	$expect( 200 === $save( [ 'link' => $text ] )[0] && $right === Etbis::url(), 'Link okunamadı: ' . $text, Etbis::url() );
}
$expect( 200 === $save( [ 'link' => '' ] )[0] && '' === Etbis::url(), 'Link kaldırılamadı.' );

/* The reminder. */
$job = static fn(): bool => in_array( 'etbis', array_column( $call( 'GET', 'home' )[1]['jobs'], 'kind' ), true );
$call( 'POST', 'settings/seller', [ 'legal_name' => 'Ada Ticaret', 'address' => 'Moda Cad. 1' ] );
update_option( 'woocommerce_coming_soon', 'yes' );
$expect( ! $job(), 'Kapalı mağazaya hatırlatıldı.' );
update_option( 'woocommerce_coming_soon', 'no' );
$expect( $job(), 'Satıştaki mağazaya hatırlatılmadı.' );
$save( [ 'skip' => true ] );
$expect( ! $job(), 'Gerekmiyor denince de hatırlatıldı.' );
$save( [ 'skip' => false, 'link' => $right ] );
$expect( ! $job(), 'Link eklenince de hatırlatıldı.' );
\Codela\Core\ModuleRegistry::instance()->deactivate( 'kvkk' );
$expect( '' === Etbis::url() && null === $call( 'GET', 'settings' )[1]['etbis'] && 404 === $save( [ 'link' => $right ] )[0], 'Yasal metinler kapalıyken görünüyor.' );
WP_CLI::success( "ETBİS kabulü geçti ($checked kontrol)." );
