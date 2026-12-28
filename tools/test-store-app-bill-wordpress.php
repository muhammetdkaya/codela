<?php
/**
 * P1-34 acceptance on a real WordPress: Fatura in the store app.
 *   wp eval-file tools/test-store-app-bill-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Fatura kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$on = static function ( array $slugs ) use ( $kept ) {
	update_option( 'codela_active_modules', array_values( array_unique( array_merge( array_diff( (array) $kept['codela_active_modules'], [ 'finance', 'invoice-pdf' ] ), $slugs ) ) ) );
	$class = '\\Codela\\Core\\ModuleRegistry';
	if ( method_exists( $class, 'flush' ) ) { $class::instance()->flush(); }
};
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $files = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	$request->set_file_params( $files );
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$mails = [];
$catch = static function ( $done, $mail ) use ( &$mails ) { $mail['found'] = array_map( 'is_file', (array) $mail['attachments'] ); $mails[] = $mail; return true; };
add_filter( 'pre_wp_mail', $catch, 10, 2 );

$order = wc_create_order();
$order->set_address( [ 'first_name' => 'Ayşe', 'last_name' => 'Deneme', 'email' => 'fatura-deneme@example.com', 'address_1' => 'Gül Sk. 4', 'country' => 'TR', 'state' => 'TR34', 'city' => 'Kadıköy' ], 'billing' );
$order->update_meta_data( '_codela_billing_neighborhood', 'Moda Mah.' );
$order->update_meta_data( '_codela_customer_type', 'company' );
$order->update_meta_data( '_codela_company_name', 'Deneme & Kardeşler Ltd.' );
$order->update_meta_data( '_codela_tax_office', 'Kadıköy' );
$order->update_meta_data( '_codela_business_id', '1234567890' );
$order->save();
$id = $order->get_id();

$on( [] );
[ $status, $page ] = $call( 'GET', "orders/$id/bill" );
$expect( 200 === $status && ! $page['on'] && null === $page['file'] && 'off' === $call( 'GET', "orders/$id" )[1]['bill'] && 404 === $call( 'POST', "orders/$id/bill" )[0], 'Modül kapalıyken fatura eklenebiliyor.', $page );
if ( codela_is_module_active( 'checkout-pro' ) ) {
	$to = $page['to'];
	$expect( [ 'Deneme & Kardeşler Ltd.', 'Kadıköy', 'business_id', 'Moda Mah.' ] === [ $to['company'], $to['office'], $to['field'], $to['address'][0] ] && str_ends_with( $to['masked'], '7890' ) && '' !== $to['key'], 'Fatura bilgileri yanlış.', $to );
	$expect( ! str_contains( (string) wp_json_encode( [ $page, $call( 'GET', "orders/$id" )[1] ] ), '1234567890' ), 'Vergi numarası açık gitti.' );
}

$on( [ 'finance', 'invoice-pdf' ] );
require_once CODELA_PLUGIN_DIR . 'modules/finance/invoice-pdf/class-module.php'; // What the next page load does by itself.
$expect( 'none' === $call( 'GET', "orders/$id" )[1]['bill'], 'Modül açılınca fatura sayfası açılmadı.' );
$class = '\\Codela\\Modules\\InvoicePdf\\Module';
$files = new $class( null );
$pdf   = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 300]>>endobj\n" . str_repeat( "% deneme\n", 40 ) . "trailer<</Root 1 0 R>>\n%%EOF\n";
$path  = wp_tempnam( 'fatura' );
file_put_contents( $path, $pdf );
// Anything that did not come up from the browser is refused, whatever it is called.
$expect( 400 === $call( 'POST', "orders/$id/bill" )[0] && 400 === $call( 'POST', "orders/$id/bill", [ 'bill' => [ 'name' => 'fatura.pdf', 'tmp_name' => $path, 'error' => 0, 'size' => strlen( $pdf ) ] ] )[0] && 400 === $call( 'POST', "orders/$id/bill", [ 'bill' => [ 'name' => 'fatura.pdf', 'tmp_name' => ABSPATH . 'wp-config.php', 'error' => 0, 'size' => 900 ] ] )[0], 'Tarayıcıdan gelmeyen dosya alındı.' );
$stored = $files->app_store( wc_get_order( $id ), $path, 'fatura.pdf', 'panel_test' );
$expect( ! is_wp_error( $stored ), 'Fatura saklanmadı.', is_wp_error( $stored ) ? $stored->get_error_message() : null );
[ , $page ] = $call( 'GET', "orders/$id/bill" );
$expect( 'here' === $call( 'GET', "orders/$id" )[1]['bill'] && abs( $page['file']['at'] - time() ) < 120 && str_contains( $page['file']['url'], 'codela_invoice_pdf_download' ), 'Eklenen fatura sayfada yok.', $page['file'] );

[ $status ] = $call( 'POST', "orders/$id/bill/send" );
$mail = end( $mails );
$expect( 200 === $status && 1 === count( $mails ) && 'fatura-deneme@example.com' === $mail['to'] && [ true ] === $mail['found'], 'Fatura e-postası yanlış.', $mails );
$expect( 'tr_TR' !== determine_locale() || ( str_contains( $mail['message'], 'hazır' ) && ! str_contains( $mail['message'], 'Thank you' ) ), 'Fatura e-postası Türkçe değil.', $mail['message'] );

// Somebody without the right to orders, somebody signed out.
$mask = static function ( $caps ) { unset( $caps['edit_shop_orders'] ); return $caps; };
add_filter( 'user_has_cap', $mask, PHP_INT_MAX );
$expect( 403 === $call( 'GET', "orders/$id/bill" )[0] && 403 === $call( 'POST', "orders/$id/bill/remove" )[0], 'Sipariş yetkisi olmadan fatura açık.' );
remove_filter( 'user_has_cap', $mask, PHP_INT_MAX );
wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', "orders/$id/bill" )[0] && 401 === $call( 'POST', "orders/$id/bill/send" )[0] && null === $files->app_invoice( wc_get_order( $id ) ) && is_wp_error( $files->app_remove( wc_get_order( $id ) ) ), 'Ziyaretçiye fatura açık.' );
wp_set_current_user( $owner->ID );

[ $status, $page ] = $call( 'POST', "orders/$id/bill/remove" );
$expect( 200 === $status && null === $page['file'] && 'none' === $call( 'GET', "orders/$id" )[1]['bill'] && 500 === $call( 'POST', "orders/$id/bill/send" )[0] && 1 === count( $mails ), 'Silinen fatura duruyor.', $page );

unlink( $path );
$files->delete_invoice_artifacts_for_order( $id );
wc_get_order( $id )->delete( true );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
remove_filter( 'pre_wp_mail', $catch, 10 );
WP_CLI::success( "Fatura kabulü geçti ($checked kontrol)." );
