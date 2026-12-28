<?php
/**
 * P1-9 store app acceptance on a real WordPress. Run with WP-CLI on a store made by the setup recipe:
 *   wp eval-file tools/test-store-app-wordpress.php <owner-login>
 *
 * Drives the REST routes the way the app does: who may enter, that only the step an
 * order waits for can be taken, and that prices and stock are written as WooCommerce's.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppCoupons;
use Codela\Includes\StoreAppReports;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$expect = static function ( $condition, string $message ) { if ( ! $condition ) { WP_CLI::error( 'Mağaza uygulaması kabulü: ' . $message ); } };
$owner  = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$settings = get_option( 'codela_settings', [] );
$switch   = static function ( bool $on ) {
	$now = (array) get_option( 'codela_settings', [] );
	$now[ StoreApp::SETTING ] = $on ? 1 : 0;
	update_option( 'codela_settings', $now );
	// Routes are registered once per server object.
	$GLOBALS['wp_rest_server'] = null;
};
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};

// Off by default: no address, no data, and the wp-admin panel stays the owner's start page.
$switch( false );
wp_set_current_user( $owner->ID );
$expect( 404 === $call( 'GET', 'orders' )[0], 'Kapalıyken veri veriyor.' );
$expect( StorePanel::home_url() === StorePanel::url(), 'Kapalıyken sahip panele yönleniyor.' );
$switch( true );
$expect( StorePanel::home_url() === StoreApp::url(), 'Açıkken sahip panele yönlenmiyor.' );

$product = new WC_Product_Simple();
$product->set_name( 'Uygulama Testi' );
$product->set_regular_price( '100' );
$product->set_manage_stock( true );
$product->set_stock_quantity( 5 );
$product->save();
$order = wc_create_order();
$order->add_product( $product, 2 );
$order->set_billing_first_name( 'Deneme' );
$order->set_payment_method( 'bacs' );
$order->calculate_totals();
$order->update_status( 'on-hold' );
$path = 'orders/' . $order->get_id();

// Nobody else gets in, and a missing store capability closes every route.
$private = [ [ 'GET', 'settings' ], [ 'GET', 'storefront' ], [ 'POST', 'settings/store' ], [ 'POST', 'settings/contact' ], [ 'POST', 'settings/notices' ], [ 'POST', 'storefront/look' ], [ 'GET', 'modules' ], [ 'POST', 'modules/growth' ], [ 'GET', 'payment' ], [ 'POST', 'payment/turn' ], [ 'POST', 'payment/accounts' ], [ 'GET', 'shipping' ], [ 'POST', 'shipping' ], [ 'POST', 'settings/seller' ], [ 'GET', 'messages' ], [ 'GET', 'messages/1' ], [ 'POST', 'messages/1' ], [ 'GET', 'customers' ], [ 'GET', 'customers/1' ] ];
$routes = [ ...$private, [ 'GET', 'home' ], [ 'GET', 'phones' ], [ 'POST', 'phones' ], [ 'POST', 'phones/test' ], [ 'POST', 'phones/0123456789abcdef/remove' ], [ 'GET', 'brain' ], [ 'POST', 'brain' ], [ 'POST', 'brain/do' ], [ 'GET', 'link/products' ], [ 'POST', 'products/' . $product->get_id() . '/options' ], [ 'GET', 'reports' ], [ 'GET', 'coupons' ], [ 'GET', 'coupons/new' ], [ 'POST', 'coupons' ], [ 'GET', 'orders' ], [ 'GET', $path ], [ 'POST', $path ], [ 'GET', 'products' ], [ 'POST', 'products' ], [ 'GET', 'products/' . $product->get_id() ], [ 'POST', 'products/' . $product->get_id() ], [ 'GET', 'categories' ], [ 'POST', 'photos' ] ];
$valid  = [ 'do' => 'cancel', 'from' => 'on-hold', 'name' => 'X', 'on' => true, 'method' => 'wire', 'mode' => 'free' ];
wp_set_current_user( 0 );
foreach ( $routes as [ $method, $route ] ) {
	$expect( 401 === $call( $method, $route, 'POST' === $method ? $valid : [] )[0], 'Ziyaretçiye açık: ' . $method . ' ' . $route );
}
wp_set_current_user( $owner->ID );
$mask = static function ( $caps ) { unset( $caps[ StorePanel::CAP ] ); return $caps; };
add_filter( 'user_has_cap', $mask, PHP_INT_MAX );
foreach ( $routes as [ $method, $route ] ) {
	$expect( 403 === $call( $method, $route, 'POST' === $method ? $valid : [] )[0], 'Mağaza yetkisi olmadan açık: ' . $method . ' ' . $route );
}
remove_filter( 'user_has_cap', $mask, PHP_INT_MAX );
$expect( 'on-hold' === wc_get_order( $order->get_id() )->get_status(), 'Yetkisiz istek siparişi değiştirdi.' );

// One step at a time, in order, and only from the state that was on the screen.
$step = static fn( string $do, string $from, array $more = [] ) => $call( 'POST', $path, [ 'do' => $do, 'from' => $from ] + $more );
$expect( 409 === $step( 'ship', 'on-hold' )[0], 'Ödenmemiş sipariş kargoya verilebildi.' );
$expect( 409 === $step( 'confirm', 'processing' )[0], 'Eski ekrandan gelen istek kabul edildi.' );
[ $status, $data ] = $step( 'confirm', 'on-hold' );
$fresh = wc_get_order( $order->get_id() );
$expect( 200 === $status && 'processing' === $fresh->get_status() && $fresh->get_date_paid() && 'ship' === $data['next'], 'Havale onayı işlenmedi.' );
$expect( 3 === (int) wc_get_product( $product->get_id() )->get_stock_quantity(), 'Stok tek kez düşmedi.' );
$expect( 409 === $step( 'cancel', 'processing' )[0], 'Ödenmiş sipariş iptal edilebildi.' );
$expect( 200 === $step( 'ship', 'processing' )[0] && 'shipped' === wc_get_order( $order->get_id() )->get_status(), 'Kargoya verilmedi.' );
$expect( 200 === $step( 'finish', 'shipped' )[0] && 'completed' === wc_get_order( $order->get_id() )->get_status(), 'Teslim edilmedi.' );
$expect( 3 === (int) wc_get_product( $product->get_id() )->get_stock_quantity(), 'Stok yeniden düştü.' );

// Notes: the owner's own can go, the shop's history cannot.
[ , $data ] = $call( 'POST', $path, [ 'do' => 'note', 'text' => 'Kapıya bırakma' ] );
$expect( 'Kapıya bırakma' === ( $data['notes'][0]['text'] ?? '' ) && $data['history'], 'Not eklenmedi.' );
$expect( 404 === $call( 'POST', $path, [ 'do' => 'unnote', 'note' => $data['history'][0]['id'] ] )[0], 'Geçmiş kaydı silinebildi.' );
$expect( [] === $call( 'POST', $path, [ 'do' => 'unnote', 'note' => $data['notes'][0]['id'] ] )[1]['notes'], 'Not silinmedi.' );

// Products: a wrong field changes nothing, a right one is WooCommerce's own value.
$item = 'products/' . $product->get_id();
$expect( 400 === $call( 'POST', $item, [ 'name' => 'Değişti', 'price' => '100', 'sale' => '120' ] )[0] && 'Uygulama Testi' === wc_get_product( $product->get_id() )->get_name(), 'Hatalı form yarım kaydedildi.' );
$expect( 200 === $call( 'POST', $item, [ 'price' => '1.250,50', 'sale' => '999', 'stock' => '7' ] )[0], 'Ürün kaydedilmedi.' );
$saved = wc_get_product( $product->get_id() );
$expect( 1250.5 === (float) $saved->get_regular_price() && 999.0 === (float) $saved->get_price() && 7 === (int) $saved->get_stock_quantity(), 'Fiyat veya stok yanlış.' );
$expect( 404 === $call( 'GET', 'orders/' . $product->get_id() )[0] && 404 === $call( 'GET', 'products/' . $order->get_id() )[0], 'Başka türden kayıt açıldı.' );
[ $status, $made ] = $call( 'POST', 'products', [ 'name' => 'Yeni & taze', 'price' => '', 'visible' => true ] );
$expect( 409 === $status, 'Fiyatsız ürün yayına alındı.' );
$shelf = $call( 'GET', 'home' )[1]['products'];
[ $status, $made ] = $call( 'POST', 'products', [ 'name' => 'Yeni & taze', 'price' => '50', 'visible' => false ] );
$expect( 201 === $status && 'Yeni & taze' === $made['name'] && false === $made['visible'], 'Yeni ürün eklenmedi.' );
$expect( [ 'all' => $shelf['all'] + 1, 'live' => $shelf['live'] ] === $call( 'GET', 'home' )[1]['products'], 'Panel satışa kapalı ürünü yanlış saydı.' );

// Raporlar: the money that has arrived, returns taken off, each sale under the place it came from.
$report = static fn( string $period ) => $call( 'GET', 'reports', [ 'period' => $period ] )[1];
$sum    = static fn( array $list, string $kind, string $name ) => array_sum( array_column( array_filter( $list, static fn( $row ) => $kind === $row['kind'] && $name === $row['name'] ), 'total' ) );
$was    = $report( 'week' );
$extra  = [];
foreach ( [ 'processing' => 3, 'on-hold' => 1, 'cancelled' => 1 ] as $status => $quantity ) {
	$sale = wc_create_order();
	$sale->add_product( $saved, $quantity, [ 'subtotal' => 100 * $quantity, 'total' => 100 * $quantity ] );
	$sale->update_meta_data( '_wc_order_attribution_source_type', 'utm' );
	$sale->update_meta_data( '_wc_order_attribution_utm_source', 'l.instagram.com' );
	$sale->update_meta_data( '_wc_order_attribution_utm_medium', 'cpc' );
	$sale->calculate_totals( false );
	$sale->set_status( $status );
	$sale->save();
	$extra[ $status ] = $sale;
}
$line = array_key_first( $extra['processing']->get_items() );
wc_create_refund( [ 'order_id' => $extra['processing']->get_id(), 'amount' => 100, 'line_items' => [ $line => [ 'qty' => 1, 'refund_total' => 100, 'refund_tax' => [] ] ] ] );
$now = $report( 'week' );
$expect( 200.0 === round( $now['total'] - $was['total'], 2 ) && 2 === $now['count'] - $was['count'] && 2.0 === (float) ( $now['units'] - $was['units'] ), 'Rapor satışı yanlış topladı.' );
$expect( 1 === $now['waiting']['count'] - $was['waiting']['count'] && 100.0 === round( $now['waiting']['total'] - $was['waiting']['total'], 2 ), 'Ödeme bekleyen sipariş yanlış sayıldı.' );
$expect( 200.0 === round( $sum( $now['sources'], 'ad', 'Instagram' ) - $sum( $was['sources'], 'ad', 'Instagram' ), 2 ), 'Satışın geldiği yer yanlış.' );
$expect( 7 === count( $now['days'] ) && 30 === count( $report( 'month' )['days'] ) && wp_date( 'Y-m-d' ) === end( $now['days'] )['date'], 'Rapor günleri yanlış.' );
$today = $report( 'day' );
$expect( abs( $today['total'] - array_sum( array_column( $today['today'], 1 ) ) ) < 0.01, 'Panel ile rapor bugünü farklı topladı.' );
$expect( [ 'site', 'Google' ] === StoreAppReports::source( [ 'source_type' => 'organic', 'utm_source' => 'google' ] ) && [ 'direct', '' ] === StoreAppReports::source( [ 'source_type' => 'typein', 'utm_source' => '(direct)' ] ) && [ 'unknown', '' ] === StoreAppReports::source( [] ), 'Kaynak adı yanlış.' );
foreach ( $extra as $sale ) {
	$sale->delete( true );
}

// Kampanyalar: WooCommerce's own coupons; a wrong field changes nothing and what the app does not show stays.
foreach ( [ [ 'kind' => 'percent', 'value' => '150' ], [ 'kind' => 'amount', 'value' => '0' ], [ 'kind' => 'percent', 'value' => '10', 'last' => '2020-01-01' ], [ 'kind' => 'percent', 'value' => '10', 'min' => 'abc' ] ] as $wrong ) {
	$expect( 400 === $call( 'POST', 'coupons', [ 'code' => 'UYGULAMATESTI' ] + $wrong )[0] && ! wc_get_coupon_id_by_code( 'UYGULAMATESTI' ), 'Hatalı kupon açıldı: ' . wp_json_encode( $wrong ) );
}
$last = wp_date( 'Y-m-d', time() + 3 * DAY_IN_SECONDS );
[ $status, $data ] = $call( 'POST', 'coupons', [ 'code' => 'uygulama testı', 'kind' => 'percent', 'value' => '12,5', 'min' => '1.250', 'limit' => '3', 'last' => $last, 'once' => true, 'alone' => true ] );
$expect( 201 === $status && 'on' === $data['state'] && $last === $data['last'], 'Kupon açılmadı.' );
$coupon  = new WC_Coupon( 'UYGULAMATESTI' );
$expect( $data['id'] === $coupon->get_id() && 12.5 === (float) $coupon->get_amount() && 1250.0 === (float) $coupon->get_minimum_amount() && 3 === $coupon->get_usage_limit() && 1 === (int) $coupon->get_usage_limit_per_user() && $coupon->get_individual_use(), 'Kupon yanlış kaydedildi.' );
$expect( $coupon->get_date_expires()->getTimestamp() === ( new DateTimeImmutable( $last, wp_timezone() ) )->modify( '+1 day' )->getTimestamp(), 'Kupon son gününde geçmiyor.' );
$expect( 409 === $call( 'POST', 'coupons', [ 'code' => 'UYGULAMATESTI', 'kind' => 'amount', 'value' => '5' ] )[0], 'Aynı kod iki kez açıldı.' );
$coupon->set_product_ids( [ $product->get_id() ] );
$coupon->set_email_restrictions( [ 'yalniz@example.com' ] );
$coupon->save();
$where = 'coupons/' . $coupon->get_id();
$expect( 200 === $call( 'POST', $where, [ 'kind' => 'amount', 'value' => '50', 'category' => -1 ] )[0], 'Kupon değişmedi.' );
$coupon = new WC_Coupon( $coupon->get_id() );
$expect( 'fixed_cart' === $coupon->get_discount_type() && [ $product->get_id() ] === $coupon->get_product_ids() && [ 'yalniz@example.com' ] === $coupon->get_email_restrictions(), 'Uygulamanın göstermediği sınır silindi.' );
$expect( 'off' === $call( 'POST', $where, [ 'on' => false ] )[1]['state'] && 'draft' === get_post_status( $coupon->get_id() ) && ! wc_get_coupon_id_by_code( 'UYGULAMATESTI' ), 'Kupon kapanmadı.' );
$expect( 409 === $call( 'POST', 'coupons', [ 'code' => 'UYGULAMATESTI', 'kind' => 'amount', 'value' => '5' ] )[0], 'Kapalı kuponun kodu yeniden kullanıldı.' );
$expect( 'on' === $call( 'POST', $where, [ 'on' => true ] )[1]['state'] && 'uygulamatesti' === strtolower( StoreAppCoupons::typed_code( 'uygulamatestı' ) ), 'Türkçe klavyeyle yazılan kod bulunamadı.' );
$call( 'POST', $where, [ 'code' => 'UYGULAMAYENI' ] );
$expect( ! wc_get_coupon_id_by_code( 'UYGULAMATESTI' ) && $coupon->get_id() === wc_get_coupon_id_by_code( 'UYGULAMAYENI' ), 'Kodu değişen kupon eski koduyla geçiyor.' );
$coupon->increase_usage_count();
$expect( 409 === $call( 'POST', $where . '/remove' )[0], 'Kullanılan kupon silindi.' );
$expect( 404 === $call( 'GET', 'coupons/' . $product->get_id() )[0], 'Kupon olmayan kayıt açıldı.' );
wp_delete_post( $coupon->get_id(), true );

// Ayarlar and Vitrin: the same records WordPress and WooCommerce read, and wrong input changes nothing.
$names   = [ 'blogname', 'woocommerce_store_address', 'woocommerce_store_city', 'woocommerce_store_postcode', 'woocommerce_default_country', 'woocommerce_email_from_address', 'woocommerce_coming_soon', 'codela_public_contact', 'woocommerce_notify_low_stock' ];
$before  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
$shop    = [ 'name' => 'Uygulama & Test', 'address' => 'Deneme Sk. 1', 'city' => 'Kadıköy', 'postcode' => '34710', 'state' => 'TR34', 'email' => 'magaza@example.com' ];
$expect( 400 === $call( 'POST', 'settings/store', [ 'state' => 'US' ] + $shop )[0] && get_option( 'woocommerce_store_address', null ) === $before['woocommerce_store_address'], 'Hatalı mağaza bilgisi kaydedildi.' );
[ $status, $data ] = $call( 'POST', 'settings/store', $shop );
$expect( 200 === $status && 'TR:TR34' === get_option( 'woocommerce_default_country' ) && 'Uygulama & Test' === $data['store']['name'] && $data['complete'], 'Mağaza bilgileri kaydedilmedi.' );
if ( StorePanel::coming_soon_supported() ) {
	$expect( false === $call( 'POST', 'settings/status', [ 'open' => false ] )[1]['open'] && ! StorePanel::is_launched(), 'Mağaza kapanmadı.' );
	$expect( true === $call( 'POST', 'settings/status', [ 'open' => true ] )[1]['open'] && StorePanel::is_launched(), 'Mağaza açılmadı.' );
}
$expect( 400 === $call( 'POST', 'settings/contact', [ 'phone' => '0532 11' ] )[0], 'Eksik telefon kaydedildi.' );
$expect( false === $call( 'POST', 'settings/notices', [ 'low' => false ] )[1]['notices']['low'] && 'no' === get_option( 'woocommerce_notify_low_stock' ), 'Bildirim kapanmadı.' );
$home = array_values( array_filter( $call( 'GET', 'storefront' )[1]['pages'], static fn( $page ) => $page['home'] && $page['sections'] ) )[0] ?? null;
if ( $home ) {
	$layout = get_post_meta( $home['id'], CODELA_LAYOUT_META, true );
	$text   = get_post_field( 'post_content', $home['id'], 'raw' );
	$first  = $home['sections'][0];
	$where  = 'storefront/pages/' . $home['id'];
	$expect( 404 === $call( 'POST', $where, [ 'section' => 'olmayan', 'set' => [ 'enabled' => false ] ] )[0], 'Olmayan bölüm değişti.' );
	[ $status, $data ] = $call( 'POST', $where, [ 'section' => $first['id'], 'set' => [ 'enabled' => ! $first['enabled'], 'id' => 'baska' ] ] );
	$after = array_values( array_filter( $data['pages'] ?? [], static fn( $page ) => $page['home'] ) )[0]['sections'][0] ?? [];
	$expect( 200 === $status && $first['id'] === $after['id'] && $first['enabled'] !== $after['enabled'], 'Ana sayfa bölümü değişmedi.' );
	$expect( 200 === $call( 'POST', $where, [ 'section' => $first['id'], 'set' => [ 'enabled' => $first['enabled'] ] ] )[0], 'Ana sayfa bölümü geri dönmedi.' );
	$expect( get_post_meta( $home['id'], CODELA_LAYOUT_META, true ) === $layout && get_post_field( 'post_content', $home['id'], 'raw' ) === $text, 'Bölüm kaydı sayfanın geri kalanını değiştirdi.' );
}
// Mesajlar: the owner answers through the support module; the customer is told, and a stale screen decides nothing.
$chosen = get_option( 'codela_active_modules', [] );
update_option( 'codela_active_modules', array_values( array_diff( (array) $chosen, [ 'helpdesk' ] ) ) );
$expect( 404 === $call( 'GET', 'messages' )[0], 'Destek kapalıyken mesajlar açık.' );
update_option( 'codela_active_modules', array_values( array_unique( array_merge( (array) $chosen, [ 'helpdesk' ] ) ) ) );
$class = '\\Codela\\Modules\\Helpdesk\\Module';
if ( ! class_exists( $class ) ) {
	require_once CODELA_PLUGIN_DIR . 'modules/helpdesk/class-module.php';
}
( new $class( null ) )->register_cpt();
$buyer = wp_insert_user( [ 'user_login' => 'uygulama-test-' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'uygulama-test-' . wp_rand() . '@example.com', 'role' => 'customer' ] );
$order->set_customer_id( $buyer );
$order->set_billing_email( 'alici@example.com' );
$order->save();
$ticket = wp_insert_post( [ 'post_type' => 'codela_ticket', 'post_status' => 'publish', 'post_title' => 'İade talebi', 'post_author' => $buyer ] );
foreach ( [ '_ticket_order_id' => $order->get_id(), '_ticket_status' => 'in-review', '_ticket_type' => 'return', '_ticket_last_update' => time() ] as $name => $value ) {
	update_post_meta( $ticket, $name, $value );
}
wp_insert_comment( [ 'comment_post_ID' => $ticket, 'comment_type' => 'wpc_ticket', 'comment_content' => 'Rengi farklı', 'user_id' => $buyer, 'comment_approved' => 1 ] );
$talk = $call( 'GET', 'messages/' . $ticket )[1];
$expect( 1 === count( $talk['messages'] ?? [] ) && false === $talk['messages'][0]['mine'] && $talk['waiting'] && [ 'approved', 'rejected' ] === $talk['steps'], 'Konuşma okunmadı.' );
$expect( in_array( $ticket, array_column( $call( 'GET', 'messages' )[1]['rows'], 'id' ), true ) && $call( 'GET', 'home' )[1]['waiting'] >= 1, 'Bekleyen mesaj listede yok.' );
$expect( 409 === $call( 'POST', 'messages/' . $ticket, [ 'to' => 'approved', 'from' => 'in-review', 'count' => 0 ] )[0] && 409 === $call( 'POST', 'messages/' . $ticket, [ 'to' => 'resolved', 'from' => 'in-review', 'count' => 1 ] )[0], 'Eski ekran karar verdi.' );
$expect( false === $talk['mail'] || codela_is_module_active( 'email' ), 'E-posta kapalıyken haber gidecek deniyor.' );
$expect( 200 === $call( 'POST', 'modules/mail' )[0] && codela_is_module_active( 'email' ), 'E-postalar açılmadı.' );
// Modules load when a request starts; this one began before the e-mail module was on.
if ( ! codela_suite()->get_module( 'email' ) ) {
	require_once CODELA_PLUGIN_DIR . 'modules/notifications/email/class-module.php';
	$loaded = new ReflectionProperty( codela_suite(), 'modules' );
	$loaded->setAccessible( true );
	$loaded->setValue( codela_suite(), [ 'email' => new \Codela\Modules\Email\Module( null ) ] + $loaded->getValue( codela_suite() ) );
}
$letters = [];
$post    = static function ( $done, $mail ) use ( &$letters ) { $letters[] = $mail; return true; };
add_filter( 'pre_wp_mail', $post, 10, 2 );
[ $status, $talk ] = $call( 'POST', 'messages/' . $ticket, [ 'text' => 'Kargo kodunu gönderiyoruz' ] );
$expect( 200 === $status && 2 === count( $talk['messages'] ) && $talk['messages'][1]['mine'] && ! $talk['waiting'], 'Cevap kaydedilmedi.' );
$expect( (bool) array_filter( $letters, static fn( $mail ) => in_array( 'alici@example.com', (array) $mail['to'], true ) ), 'Müşteriye haber gitmedi.' );
$expect( 'approved' === ( $call( 'POST', 'messages/' . $ticket, [ 'to' => 'approved', 'from' => $talk['status'], 'count' => 2 ] )[1]['status'] ?? '' ), 'İade onaylanmadı.' );
// The cargo code is a message, stays with the request, and is ready for the next one. An answer does not take the approval back.
$expect( 400 === $call( 'POST', "messages/$ticket/cargo", [ 'carrier' => 'Aras Kargo', 'code' => '<b>' ] )[0] && 400 === $call( 'POST', "messages/$ticket/cargo", [ 'carrier' => ' ', 'code' => '123456' ] )[0], 'Boş ya da bozuk iade kodu gitti.' );
$kept_code = get_option( 'codela_panel_return_cargo', null );
[ $status, $talk ] = $call( 'POST', "messages/$ticket/cargo", [ 'carrier' => 'Aras Kargo', 'code' => ' IADE-123456 ' ] );
$expect( 200 === $status && 'approved' === $talk['status'] && 3 === count( $talk['messages'] ) && str_contains( end( $talk['messages'] )['text'], 'IADE-123456 (Aras Kargo)' ) && 'IADE-123456' === $talk['cargo']['code'] && 'Aras Kargo' === $talk['cargo']['last']['carrier'], 'İade kargo kodu müşteriye gitmedi.' );
null === $kept_code ? delete_option( 'codela_panel_return_cargo' ) : update_option( 'codela_panel_return_cargo', $kept_code, false );
$expect( 200 === $call( 'POST', 'messages/' . $ticket, [ 'to' => 'resolved', 'from' => 'approved', 'count' => 3 ] )[0] && 409 === $call( 'POST', "messages/$ticket/cargo", [ 'carrier' => 'Aras Kargo', 'code' => '123456' ] )[0] && 409 === $call( 'POST', 'messages/' . $ticket, [ 'text' => 'Geç kaldım' ] )[0], 'Kapanan konuşmaya yazıldı.' );
remove_filter( 'pre_wp_mail', $post, 10 );

// Müşteriler: one line per e-mail, the page by order number.
$people = array_values( array_filter( $call( 'GET', 'customers' )[1]['rows'], static fn( $row ) => $row['id'] === $order->get_id() ) );
$person = $call( 'GET', 'customers/' . $order->get_id() )[1];
$expect( 1 === count( $people ) && 1 === $people[0]['orders'] && 'alici@example.com' === $person['email'] && 1 === $person['count'] && 1 === count( $person['orders'] ), 'Müşteri sayfası yanlış.' );
$expect( 404 === $call( 'GET', 'customers/' . $product->get_id() )[0], 'Sipariş olmayan kayıttan müşteri açıldı.' );
wp_delete_post( $ticket, true );
wp_delete_user( $buyer );
update_option( 'codela_active_modules', $chosen );

// Modüller: the owner switches what works at once; keys, rates and legal texts stay with the administrator.
$seen = array_column( $call( 'GET', 'modules' )[1]['rows'], 'slug' );
$expect( in_array( 'growth', $seen, true ) && ! array_intersect( [ 'kvkk', 'webhooks', 'notifications', 'taksit' ], $seen ), 'Sahibe yanlış modüller açık.' );
$expect( 404 === $call( 'POST', 'modules/kvkk', [ 'on' => false ] )[0] && 404 === $call( 'POST', 'modules/webhooks', [ 'on' => true ] )[0], 'Sahip yönetici modülünü değiştirdi.' );
$chosen = get_option( 'codela_active_modules', [] );
$admins = get_users( [ 'role' => 'administrator', 'number' => 1 ] );
if ( $admins ) {
	wp_set_current_user( $admins[0]->ID );
	update_option( 'codela_active_modules', array_values( array_diff( (array) $chosen, [ 'growth', 'trust-badges' ] ) ) );
	$expect( 409 === $call( 'POST', 'modules/trust-badges', [ 'on' => true ] )[0], 'Üst modül kapalıyken alt modül açıldı.' );
	$expect( 404 === $call( 'POST', 'modules/olmayan', [ 'on' => true ] )[0], 'Olmayan modül açıldı.' );
	$expect( 200 === $call( 'POST', 'modules/growth', [ 'on' => true ] )[0] && codela_is_module_active( 'growth' ) && ! codela_is_module_active( 'trust-badges' ), 'Modül açılmadı.' );
	$expect( 200 === $call( 'POST', 'modules/growth', [ 'on' => false ] )[0] && ! codela_is_module_active( 'growth' ), 'Modül kapanmadı.' );
	wp_set_current_user( $owner->ID );
}
update_option( 'codela_active_modules', $chosen );

// Payment and delivery: WooCommerce's own records, and nothing half saved.
$money = [];
foreach ( [ 'woocommerce_bacs_accounts', 'woocommerce_bacs_settings', 'woocommerce_cod_settings', 'woocommerce_shipping_hide_rates_when_free' ] as $name ) {
	$money[ $name ] = get_option( $name, null );
}
$mails = [];
$catch = static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; };
add_filter( 'pre_wp_mail', $catch, 10, 2 );
$bank = WC()->payment_gateways()->payment_gateways()['bacs'];
$bank->update_option( 'enabled', 'no' );
$bank->enabled = 'no';
update_option( 'woocommerce_bacs_accounts', [] );
$entry = [ 'name' => 'Deneme Satıcı', 'bank' => 'Deneme Bank', 'iban' => 'tr33 0006 1005 1978 6457 8413 26' ];
$expect( 409 === $call( 'POST', 'payment/turn', [ 'method' => 'wire', 'on' => true ] )[0] && 'no' === $bank->enabled, 'Hesapsız havale açıldı.' );
$expect( 400 === $call( 'POST', 'payment/accounts', [ 'iban' => 'TR33 0006 1005 1978 6457 8413 27' ] + $entry )[0] && [] === get_option( 'woocommerce_bacs_accounts' ), 'Hatalı IBAN kaydedildi.' );
[ $status, $data ] = $call( 'POST', 'payment/accounts', $entry );
$expect( 200 === $status && true === $data['wire'] && 'TR33 0006 1005 1978 6457 8413 26' === get_option( 'woocommerce_bacs_accounts' )[0]['iban'], 'Hesap kaydedilmedi.' );
$told = array_filter( $mails, static fn( $mail ) => str_contains( (string) $mail['message'], '1326' ) );
$expect( 1 === count( $told ) && ! array_filter( $mails, static fn( $mail ) => str_contains( (string) $mail['message'], '6457' ) ), 'Hesap değişikliği haber verilmedi veya IBAN açık yazıldı.' );
$expect( 404 === $call( 'POST', 'payment/accounts', [ 'key' => 'eski' ] + $entry )[0] && 1 === count( get_option( 'woocommerce_bacs_accounts' ) ), 'Eski ekran hesabı değiştirdi.' );
$expect( 409 === $call( 'POST', 'payment/accounts', [ 'key' => $data['accounts'][0]['key'], 'remove' => true ] )[0], 'Havale açıkken son hesap silindi.' );
remove_filter( 'pre_wp_mail', $catch, 10 );
$rates = static function (): string {
	$zone = WC_Shipping_Zones::get_zone_matching_package( [ 'destination' => [ 'country' => 'TR', 'state' => 'TR06', 'postcode' => '06000', 'city' => '' ] ] );
	return implode( ' ', array_map( static fn( $method ) => $method->id . ':' . ( 'flat_rate' === $method->id ? (float) str_replace( ',', '.', $method->get_option( 'cost' ) ) : (float) $method->get_option( 'min_amount' ) . $method->get_option( 'requires' ) ), array_filter( $zone->get_shipping_methods( true ), static fn( $method ) => in_array( $method->id, [ 'flat_rate', 'free_shipping' ], true ) ) ) );
};
$then  = $call( 'GET', 'shipping' )[1];
$zones = count( WC_Shipping_Zones::get_zones() );
if ( 'custom' !== $then['mode'] ) {
	$expect( 400 === $call( 'POST', 'shipping', [ 'mode' => 'threshold', 'fee' => 'abc', 'limit' => '1500' ] )[0] && $call( 'GET', 'shipping' )[1] === $then, 'Hatalı kargo ücreti kaydedildi.' );
	$expect( 'threshold' === ( $call( 'POST', 'shipping', [ 'mode' => 'threshold', 'fee' => '89,90', 'limit' => '2.000' ] )[1]['mode'] ?? '' ) && 'free_shipping:2000min_amount flat_rate:89.9' === $rates(), 'Kargo sınırı yanlış: ' . $rates() );
	$expect( 200 === $call( 'POST', 'shipping', [ 'mode' => 'fixed', 'fee' => '50' ] )[0] && 'flat_rate:50' === $rates(), 'Sabit kargo yanlış: ' . $rates() );
	$expect( 200 === $call( 'POST', 'shipping', [ 'mode' => 'free' ] )[0] && str_starts_with( $rates(), 'free_shipping:' ) && ! str_contains( $rates(), 'flat_rate' ) && ! str_contains( $rates(), 'min_amount' ), 'Ücretsiz kargo yanlış: ' . $rates() );
	if ( in_array( $then['mode'], [ 'threshold', 'fixed', 'free' ], true ) ) {
		$back = [ 'mode' => $then['mode'], 'fee' => str_replace( '.', wc_get_price_decimal_separator(), $then['fee'] ), 'limit' => str_replace( '.', wc_get_price_decimal_separator(), $then['limit'] ) ];
		$expect( 200 === $call( 'POST', 'shipping', $back )[0] && $zones === count( WC_Shipping_Zones::get_zones() ), 'Kargo ayarı geri dönmedi.' );
	}
}
foreach ( $money as $name => $value ) {
	null === $value ? delete_option( $name ) : update_option( $name, $value );
}

foreach ( $before as $name => $value ) {
	null === $value ? delete_option( $name ) : update_option( $name, $value );
}

// The menu grows with the shop and never shrinks.
$stage = get_option( 'codela_panel_stage', null );
$inside = static function ( string $name, ...$with ) { $method = new ReflectionMethod( StoreApp::class, $name ); $method->setAccessible( true ); return $method->invoke( null, ...$with ); };
$grown  = static function ( array $kept, int $orders, bool $open ) use ( $inside ): array {
	$next = $inside( 'grow', $kept, $orders, $open );
	update_option( 'codela_panel_stage', $next, false );
	return $next;
};
$first = [ 'stage' => 0, 'from' => 0, 'at' => 0 ];
$expect( 3 === $grown( $first, 12, true )['stage'] && [] === StoreApp::boot_data()['joined'], 'Siparişleriyle gelen mağazaya sayfalar yeni diye gösterildi.' );
$one = $grown( $first, 0, false );
$two = $grown( $one, 1, false );
$expect( 1 === $one['stage'] && 2 === $two['stage'] && time() - $two['at'] < 60, 'İlk siparişte menü büyümedi.' );
$expect( 2 === $grown( $one, 0, true )['stage'] && $two === $grown( $two, 0, false ), 'Açılan mağazada menü büyümedi ya da sonra küçüldü.' );
$expect( 3 === $grown( $two, 10, true )['stage'] && [ 'musteriler', 'raporlar', 'kampanyalar' ] === StoreApp::boot_data()['joined'], 'Onuncu siparişte sayfalar gelmedi.' );
update_option( 'codela_panel_stage', [ 'stage' => 3, 'from' => 2, 'at' => time() - 4 * DAY_IN_SECONDS ], false );
$expect( [] === StoreApp::boot_data()['joined'], '“Yeni” üç günden sonra da duruyor.' );
delete_option( 'codela_panel_stage' );
$expect( StoreApp::stage()['stage'] > 1 && StoreApp::stage() === get_option( 'codela_panel_stage' ), 'Siparişi olan mağaza hazırlanıyor sayıldı.' );
foreach ( [ 1 => 'vitrin', 2 => 'siparisler', 3 => 'siparisler' ] as $step => $middle ) {
	$parts = $inside( 'menus', $step, true );
	$expect( [ '', $middle, 'urunler' ] === array_keys( $parts['tabs'] ) && 9 === count( $parts['tabs'] + $parts['menu'] + $parts['rest'] ), 'Menüde sayfa kayboldu: ' . $step . ' ' . wp_json_encode( array_map( 'array_keys', $parts ) ) );
}
null === $stage ? delete_option( 'codela_panel_stage' ) : update_option( 'codela_panel_stage', $stage, false );

$order->delete( true );
$product->delete( true );
wc_get_product( $made['id'] )->delete( true );
update_option( 'codela_settings', $settings );
WP_CLI::success( 'Mağaza uygulaması: giriş, sipariş adımları, not, fiyat, stok, raporlar, kuponlar, mesajlar, müşteriler, ayarlar, vitrin, modüller, ödeme ve kargo doğru.' );
