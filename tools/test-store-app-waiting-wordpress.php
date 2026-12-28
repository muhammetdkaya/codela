<?php
/**
 * P1-58: Stok gelince haber. Who may ask, what is kept, who is told, and that nothing of it stays behind.
 *   wp eval-file tools/test-store-app-waiting-wordpress.php <owner-login>
 */
use Codela\Core\ModuleRegistry;
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;
use Codela\Modules\BackInStock\Waiting;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
global $wpdb;
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Stok haberi kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$modules = get_option( 'codela_active_modules' );
$panel   = get_option( 'codela_settings' );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $panel );
$forget  = static function (): void { foreach ( [ 5, 77, 9, 10 ] as $n ) { delete_transient( 'codela_waiting_' . substr( hash_hmac( 'sha256', '203.0.113.' . $n, wp_salt( 'nonce' ) ), 0, 32 ) ); } };
$forget();
$made    = [];
$table   = $wpdb->prefix . 'codela_waiting';
register_shutdown_function( static function () use ( $modules, $panel, $forget, &$made, $wpdb, $table ): void {
	$forget();
	update_option( 'codela_settings', $panel );
	foreach ( $made as $one ) { $one->delete( true ); }
	$wpdb->query( "DELETE FROM $table WHERE email LIKE '%@waiting.example.com'" );
	wp_unschedule_hook( 'codela_waiting_send' );
	update_option( 'codela_active_modules', $modules );
} );
$mails = [];
$works = true;
add_filter( 'pre_wp_mail', static function ( $done, $mail ) use ( &$mails, &$works ) { $mails[] = $mail; return $works; }, 99, 2 );
$ask = static function ( int $product, string $email, array $more = [], string $from = '203.0.113.5' ): array {
	$_SERVER['REMOTE_ADDR'] = $from;
	$request = new WP_REST_Request( 'POST', '/codela/v1/waiting' );
	foreach ( [ 'product' => $product, 'email' => $email ] + $more as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$rows = static fn( int $id ): array => $wpdb->get_col( $wpdb->prepare( "SELECT email FROM $table WHERE product_id = %d ORDER BY id", $id ) );
$make = static function ( array $more ) use ( &$made ): WC_Product_Simple {
	$product = new WC_Product_Simple();
	$product->set_props( $more + [ 'name' => 'Beklenen & kupa', 'regular_price' => '100', 'status' => 'publish', 'manage_stock' => true, 'stock_quantity' => 0 ] );
	$product->save();
	return $made[] = $product;
};

/* Off: no door, no box. */
$registry = ModuleRegistry::instance();
$registry->deactivate( 'back-in-stock' );
$cup = $make( [] );
$expect( 0 === Waiting::count( $cup ), 'Kapalıyken bekleyen sayıldı.' );
$registry->activate( 'growth' );
$registry->activate( 'back-in-stock' );
Waiting::offer();
Waiting::install();
// This process may have made its e-mails before the module was on.
WC()->mailer()->init();
$GLOBALS['wp_rest_server'] = null;

/* Asking. */
$full  = $make( [ 'stock_quantity' => 3 ] );
$draft = $make( [ 'status' => 'draft' ] );
$later = $make( [ 'backorders' => 'yes' ] );
$expect( 400 === $ask( $cup->get_id(), 'yanlış' )[0], 'Yanlış e-posta alındı.' );
foreach ( [ $draft->get_id(), 999999999, $owner->ID ] as $wrong ) { $expect( 404 === $ask( $wrong, 'a@waiting.example.com' )[0], 'Satışta olmayan ürün beklendi: ' . $wrong ); }
foreach ( [ $full, $later ] as $here ) { $expect( 200 === $ask( $here->get_id(), 'a@waiting.example.com' )[0] && ! $rows( $here->get_id() ), 'Satın alınabilen ürün için adres saklandı.' ); }
$expect( 200 === $ask( $cup->get_id(), 'robot@waiting.example.com', [ 'site' => 'x' ] )[0] && ! $rows( $cup->get_id() ), 'Tuzağa düşen kaydedildi.' );
$first = $ask( $cup->get_id(), ' Ela@Waiting.example.com ' );
$again = $ask( $cup->get_id(), 'ela@waiting.example.com' );
$expect( 200 === $first[0] && $first === $again && [ 'ela@waiting.example.com' ] === $rows( $cup->get_id() ), 'Aynı kişi iki kez yazıldı ya da cevap onu ele verdi.', [ $first, $again, $rows( $cup->get_id() ) ] );
for ( $n = 0, $status = 200; $n < 40 && 200 === $status; $n++ ) { $status = $ask( $cup->get_id(), "k$n@waiting.example.com", [], '203.0.113.77' )[0]; }
$expect( 429 === $status && $n > 5, 'Bir ziyaretçi sınırsız adres bıraktı.', $n );
$expect( Waiting::count( $cup ) === count( $rows( $cup->get_id() ) ) && 21 === Waiting::count( $cup ), 'Bekleyen sayısı yanlış.', Waiting::count( $cup ) );
wp_set_current_user( $owner->ID );
$seen = rest_do_request( new WP_REST_Request( 'GET', '/codela/v1/panel/products/' . $cup->get_id() ) )->get_data();
$expect( 21 === $seen['waiting'], 'Panelde bekleyen yazmıyor.' );
$expect( ! str_contains( wp_json_encode( $seen ), 'waiting.example.com' ), 'Panele müşteri adresi gitti.' );

/* It is back. */
$next = static fn( int $id ) => wp_next_scheduled( 'codela_waiting_send', [ $id ] );
$fill = static function ( WC_Product $product, int $count ): void { $fresh = wc_get_product( $product->get_id() ); $fresh->set_stock_quantity( $count ); $fresh->save(); };
$mails = [];
Waiting::send( $cup->get_id() );
$expect( ! $mails && ! $next( $cup->get_id() ), 'Ürün gelmeden haber gitti.' );
$fill( $cup, 4 );
$expect( $next( $cup->get_id() ) > time() + 60, 'Stok girilince haber sıraya girmedi ya da hemen gidiyor.' );
$fill( $cup, 0 );
$mails = [];
Waiting::send( $cup->get_id() );
$expect( ! $mails && 21 === count( $rows( $cup->get_id() ) ), 'Yanlışlıkla girilip geri alınan stok haber oldu.' );
$fill( $cup, 4 );
$works = false;
Waiting::send( $cup->get_id() );
$expect( 1 === count( $mails ) && 21 === count( $rows( $cup->get_id() ) ), 'Posta çalışmıyorken liste harcandı.', [ count( $mails ), count( $rows( $cup->get_id() ) ) ] );
$works = true;
$mails = [];
wp_clear_scheduled_hook( 'codela_waiting_send', [ $cup->get_id() ] );
Waiting::send( $cup->get_id() );
$expect( 21 === count( $mails ) && 21 === count( array_unique( array_column( $mails, 'to' ) ) ) && ! $rows( $cup->get_id() ), 'Herkese bir kez gitmedi ya da adresler silinmedi.', count( $mails ) );
$expect( str_contains( $mails[0]['subject'], 'Beklenen & kupa' ) && str_contains( $mails[0]['message'], (string) wp_parse_url( $cup->get_permalink(), PHP_URL_PATH ) ) && ! str_contains( $mails[0]['message'], 'waiting.example.com' ), 'Mesaj yanlış.', $mails[0]['subject'] );
$mails = [];
Waiting::send( $cup->get_id() );
$expect( ! $mails, 'İkinci kez haber gitti.' );

/* More people than one round takes, somebody who waited too long. */
$many = $make( [] );
for ( $n = 0; $n < 30; $n++ ) { $wpdb->insert( $table, [ 'product_id' => $many->get_id(), 'email' => "c$n@waiting.example.com", 'asked_at' => $n ? time() : time() - 200 * DAY_IN_SECONDS ] ); }
$fill( $many, 1 );
wp_clear_scheduled_hook( 'codela_waiting_send', [ $many->get_id() ] );
$mails = [];
Waiting::send( $many->get_id() );
$expect( 24 === count( $mails ) && 5 === count( $rows( $many->get_id() ) ) && $next( $many->get_id() ), 'Uzun liste bölünmedi.', [ count( $mails ), count( $rows( $many->get_id() ) ) ] );

/* One size of a product. */
$shirt = new WC_Product_Variable();
$size  = new WC_Product_Attribute();
$size->set_name( 'Beden' );
$size->set_options( [ 'S', 'M' ] );
$size->set_visible( true );
$size->set_variation( true );
$shirt->set_props( [ 'name' => 'Beklenen gömlek', 'status' => 'publish', 'attributes' => [ $size ] ] );
$shirt->save();
$made[] = $shirt;
$kids   = [];
foreach ( [ 'S' => 0, 'M' => 5 ] as $name => $count ) {
	$kid = new WC_Product_Variation();
	$kid->set_props( [ 'parent_id' => $shirt->get_id(), 'attributes' => [ 'beden' => $name ], 'regular_price' => '300', 'status' => 'publish', 'manage_stock' => true, 'stock_quantity' => $count ] );
	$kid->save();
	$kids[ $name ] = $kid;
}
WC_Product_Variable::sync( $shirt->get_id() );
$expect( 200 === $ask( $kids['S']->get_id(), 'beden@waiting.example.com', [], '203.0.113.9' )[0] && [ 'beden@waiting.example.com' ] === $rows( $kids['S']->get_id() ) && 1 === Waiting::count( wc_get_product( $shirt->get_id() ) ), 'Tükenen beden beklenemedi.' );
$fill( $kids['S'], 2 );
$expect( (bool) $next( $kids['S']->get_id() ), 'Beden gelince haber sıraya girmedi.' );

/* A person's own data, and a product that goes for good. */
$data = Waiting::export( 'Beden@waiting.example.com' );
$expect( 1 === count( $data['data'] ) && str_contains( $data['data'][0]['data'][0]['value'], 'gömlek' ), 'Kişinin kendi kaydı çıkmadı.' );
$expect( true === Waiting::erase( 'beden@waiting.example.com' )['items_removed'] && ! $rows( $kids['S']->get_id() ), 'Kişinin kaydı silinmedi.' );
$gone = $make( [] );
$ask( $gone->get_id(), 'silinen@waiting.example.com', [], '203.0.113.10' );
$id = $gone->get_id();
$expect( 1 === count( $rows( $id ) ), 'Silinecek ürün beklenemedi.' );
wc_get_product( $id )->delete( true );
$expect( ! $rows( $id ), 'Silinen ürünün bekleyenleri kaldı.' );

/* The box. */
$expect( str_contains( Waiting::box( 5, true ), 'data-product="5"' ) && str_contains( Waiting::box( 0, false ), ' hidden>' ), 'Kutu yanlış.' );
WP_CLI::success( "Stok haberi kabulü geçti ($checked kontrol)." );
