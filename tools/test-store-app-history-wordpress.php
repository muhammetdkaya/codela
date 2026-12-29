<?php
/**
 * P1-71 and P1-72 acceptance on a real WordPress: what was changed in the panel, and what the shop finished by itself.
 *   wp eval-file tools/test-store-app-history-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppHistory;
use Codela\Includes\StoreAppChanges;
use Codela\Includes\StoreAppJobs;
use Codela\Includes\StoreAppTeam;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Geçmiş kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

global $wpdb;
$names = [ 'codela_settings', 'codela_active_modules', StoreAppJobs::WAYS, 'woocommerce_store_address' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
delete_option( StoreAppJobs::WAYS );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) ];
};
$lines = static fn(): array => $call( 'GET', 'history' )[1]['rows'];
$start = $lines()[0]['id'] ?? 0;
$origin = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}codela_panel_log" ); // phpcs:ignore WordPress.DB
$new   = static function () use ( &$start, $lines ): array { return array_values( array_filter( $lines(), static fn( $row ) => $row['id'] > $start ) ); };
$mark  = static function () use ( &$start, $lines ): void { $start = $lines()[0]['id'] ?? 0; };

/* ------------------------------------------------ Every door that changes something is known */
$doors = [];
foreach ( rest_get_server()->get_routes( 'codela/v1' ) as $route => $handlers ) {
	$path = preg_replace( '~^/codela/v1/panel/~', '', $route, 1, $ours );
	foreach ( $ours ? $handlers : [] as $handler ) {
		if ( ! empty( $handler['methods']['POST'] ) && ! StoreAppHistory::knows( $path ) && ! in_array( $path, StoreAppHistory::QUIET, true ) ) { $doors[] = $path; }
	}
}
$expect( ! $doors, 'Geçmişin tanımadığı kapı var.', $doors );

/* ------------------------------------------------ A product: old and new, and nothing when nothing changed */
[ $status, $product ] = $call( 'POST', 'products', [ 'name' => 'Geçmiş & gömlek', 'price' => '890', 'stock' => '4' ] );
$rows = $new();
$expect( 201 === $status && 1 === count( $rows ) && 'product.new' === $rows[0]['what'] && 'Geçmiş & gömlek' === $rows[0]['info']['name'] && 'urunler/' . $product['id'] === $rows[0]['to'] && $owner->display_name === $rows[0]['who'], 'Yeni ürün yazılmadı.', $rows );
$mark();
$call( 'POST', "products/{$product['id']}", [ 'price' => '950', 'stock' => '10' ] );
$rows = $new();
$expect( 1 === count( $rows ) && 'product' === $rows[0]['what'] && [ [ 890 ], [ 950 ] ] == $rows[0]['info']['price'] && [ 4, 10 ] === $rows[0]['info']['stock'] && ! isset( $rows[0]['info']['sale'], $rows[0]['info']['visible'] ), 'Eski ve yeni fiyat yazılmadı.', $rows );
$mark();
$expect( 200 === $call( 'POST', "products/{$product['id']}", [ 'price' => '950', 'stock' => '10' ] )[0] && ! $new(), 'Değişmeyen ürün geçmişe girdi.', $new() );
$expect( 400 <= $call( 'POST', "products/{$product['id']}", [ 'price' => 'abc' ] )[0] && ! $new(), 'Kabul edilmeyen fiyat geçmişe girdi.', $new() );
$call( 'POST', "products/{$product['id']}", [ 'description' => 'Yumuşak keten.' ] );
$rows = $new();
$expect( 1 === count( $rows ) && [ 'name' => 'Geçmiş & gömlek' ] === $rows[0]['info'], 'Yazısı değişen ürün yazılmadı.', $rows );

/* ------------------------------------------------ An order, without its customer */
$order = wc_create_order( [ 'status' => 'on-hold' ] );
$order->add_product( wc_get_product( $product['id'] ), 1 );
$order->set_address( [ 'first_name' => 'Gizemnur', 'last_name' => 'Saklıoğlu', 'email' => 'gizemnur@example.com', 'phone' => '05321112233' ], 'billing' );
$order->set_payment_method( 'bacs' );
$order->calculate_totals();
$order->save();
$mark();
$done = $call( 'POST', 'orders/' . $order->get_id(), [ 'do' => 'confirm', 'from' => 'on-hold' ] );
$rows = $new();
$expect( 200 === $done[0] && 1 === count( $rows ) && 'order.confirm' === $rows[0]['what'] && (string) $order->get_order_number() === $rows[0]['info']['name'] && 'siparisler/' . $order->get_id() === $rows[0]['to'], 'Sipariş yazılmadı.', [ $done[0], $rows ] );
$mark();
$expect( 409 === $call( 'POST', 'orders/' . $order->get_id(), [ 'do' => 'confirm', 'from' => 'on-hold' ] )[0] && ! $new(), 'Yapılmayan iş geçmişe girdi.', $new() );
$call( 'POST', 'orders/' . $order->get_id(), [ 'do' => 'note', 'text' => 'Gizli not' ] );
$table = $wpdb->prefix . 'codela_panel_log';
$all   = wp_json_encode( $wpdb->get_col( "SELECT info FROM $table" ), JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.DB
$expect( 'order.note' === $new()[0]['what'] && ! preg_match( '/Gizemnur|Saklı|05321112233|Gizli not/u', $all ), 'Müşteri ya da not geçmişe girdi.', $all );

/* ------------------------------------------------ Settings, a coupon and a page */
$store = $call( 'GET', 'settings' )[1]['store'];
$store = [ 'name' => $store['name'], 'email' => $store['email'], 'address' => 'Deneme Cad. 1', 'city' => $store['city'] ?: 'Kadıköy', 'postcode' => $store['postcode'], 'state' => $store['state'] ?: 'TR34' ];
$call( 'POST', 'settings/store', $store );
$mark();
$expect( 200 === $call( 'POST', 'settings/store', $store )[0] && ! $new(), 'Değişmeyen ayar geçmişe girdi.', $new() );
$call( 'POST', 'settings/store', [ 'address' => 'Deneme Cad. 2' ] + $store );
$expect( [ 'set.store' ] === array_column( $new(), 'what' ), 'Ayar yazılmadı.', $new() );
// P1-8: the panel keeps one entry, with a masked before/after, even when WordPress changes an option underneath it.
$changes = $new()[0]['info']['changes'] ?? [];
$expect( ! empty( $changes ) && ! str_contains( wp_json_encode( $changes ), 'Deneme Cad.' ), 'Paneldeki ayar farkı eksik ya da adres açık yazıldı.' );
$mark();
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$screen_before = $GLOBALS['current_screen'] ?? null;
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
set_current_screen( 'dashboard' );
wp_set_current_user( $admin->ID );
$secret = 'test-' . wp_generate_uuid4();
$private = 'hidden-' . wp_generate_uuid4();
$fixture = 'codela_history_example_settings';
$settings_before = get_option( 'codela_theme_settings', null );
$original = get_option( $fixture, null );
$values = array_fill_keys( [ 'api_key', 'access_token', 'password', 'encryption_key', 'webhook_secret', 'unknown' ], $secret );
$values += array_fill_keys( [ 'admin_phone', 'seller_email', 'seller_address', 'seller_tax_number' ], $private );
$values['privatecustomername'] = $private;
$values['templates'] = [ 'inner' => $secret ];
$values['enabled'] = 0;
$was = get_option( 'codela_settings', [] );
try {
	update_option( $fixture, codela_b64_serialize( $values ) );
	$values['enabled'] = 1;
	update_option( $fixture, codela_b64_serialize( $values ) );
	update_option( $fixture, codela_b64_serialize( $values ) );
	$theme = (array) $settings_before;
	$theme['menu_design'] = 'standard' === ( $theme['menu_design'] ?? '' ) ? 'editorial' : 'standard';
	update_option( 'codela_theme_settings', $theme );
	update_option( 'codela_settings', [ 'accent_color' => '#123fed' ] + (array) $was );
	$rows = $new();
	$expect( 4 === count( $rows ) && [ 'setting' ] === array_values( array_unique( array_column( $rows, 'what' ) ) ) && $rows[0]['who'] === $admin->display_name, 'Yönetim ekranındaki ayarlar doğru sayıda veya doğru kişiyle kaydedilmedi.' );
	$diff = $rows[2]['info']['changes'][0] ?? [];
	$expect( 'Kapalı' === ( $diff['before'] ?? null ) && 'Açık' === ( $diff['after'] ?? null ), 'Açık veya kapalı değeri eksik.' );
	$expect( '#123fed' === ( $rows[0]['info']['changes'][0]['after'] ?? '' ) && ! empty( $rows[1]['info']['changes'] ), 'Genel veya tema ayarı eski ve yeni değerleriyle okunmadı.' );
	$plain = wp_json_encode( $rows[3]['info']['changes'], JSON_UNESCAPED_UNICODE );
	$expect( str_contains( $plain, 'Değişti' ) && str_contains( $plain, '•••' ), 'Gizli alan ve kişisel bilgi ayrılmadı.' );
	$db = implode( '', $wpdb->get_col( "SELECT info FROM $table" ) ); // phpcs:ignore WordPress.DB
	foreach ( [ $plain, $db, wp_json_encode( $rows ) ] as $text ) {
		$expect( ! str_contains( $text, $secret ) && ! str_contains( $text, $private ), 'Hassas bir değer kayda girdi.' );
	}
	ob_start();
	StoreAppChanges::page();
	$page = ob_get_clean();
	$expect( str_contains( $page, '#123fed' ) && ! str_contains( $page, $secret ) && ! str_contains( $page, $private ), 'Yönetim ekranında güvenli fark gösterilemedi.' );
	$mark();
	$failed = false;
	$fail = static function ( $sql ) use ( $table, &$failed ) {
		if ( str_starts_with( $sql, "INSERT INTO `$table`" ) ) {
			$failed = true;
			throw new RuntimeException( 'Deneme' );
		}
		return $sql;
	};
	add_filter( 'query', $fail );
	try {
		$saved = update_option( $fixture, [ 'enabled' => 1 ] );
	} finally {
		remove_filter( 'query', $fail );
	}
	$expect( $failed && $saved && 1 === ( get_option( $fixture )['enabled'] ?? 0 ) && ! $new(), 'Geçmiş tablosuna yazılamayınca ayar da durdu.' );
	$expect( ! str_contains( strtolower( $db ), 'privatecustomername' ), 'Değişken bir alan adı geçmişe girdi.' );
	wp_set_current_user( $owner->ID );
	ob_start();
	StoreAppChanges::page();
	$expect( '' === ob_get_clean(), 'Yönetim izni olmayan bir hesap yönetici ekranını açabildi.' );
	update_option( $fixture, [ 'enabled' => 0 ] );
	$expect( ! $new(), 'Yönetim izni olmayan bir hesap yönetici işlemi yazabildi.' );
} finally {
	$GLOBALS['current_screen'] = $screen_before;
	wp_set_current_user( $owner->ID );
	null === $original ? delete_option( $fixture ) : update_option( $fixture, $original );
	null === $settings_before ? delete_option( 'codela_theme_settings' ) : update_option( 'codela_theme_settings', $settings_before );
	update_option( 'codela_settings', $was );
}

$mark();
$coupon = $call( 'POST', 'coupons', [ 'code' => 'GECMIS5', 'kind' => 'percent', 'value' => '5' ] )[1]['id'];
$call( 'POST', "coupons/$coupon", [ 'kind' => 'percent', 'value' => '10' ] );
$call( 'POST', "coupons/$coupon/remove" );
$rows = $new();
$expect( [ 'coupon.remove', 'coupon.edit', 'coupon.new' ] === array_column( $rows, 'what' ) && 'GECMIS5' === strtoupper( $rows[0]['info']['name'] ) && '' === $rows[2]['to'], 'Kupon yazılmadı.', $rows );
$mark();
$page = $call( 'POST', 'contents', [ 'kind' => 'page', 'title' => 'Geçmiş sayfası', 'text' => 'Bir' ] )[1]['id'];
$call( 'POST', "contents/$page", [ 'text' => 'İki' ] );
$expect( [ 'content.edit', 'content.new' ] === array_column( $new(), 'what' ) && "vitrin/icerik/$page" === $new()[0]['to'], 'Sayfa yazılmadı.', $new() );
$mark();
$call( 'POST', 'settings/status', [ 'open' => ! StorePanel::is_launched() ] );
$call( 'POST', 'settings/status', [ 'open' => ! StorePanel::is_launched() ] );
$rows = array_column( $new(), 'what' );
sort( $rows );
$expect( [ 'shop.off', 'shop.on' ] === $rows, 'Mağazanın açılıp kapanması yazılmadı.', $rows );

/* ------------------------------------------------ Only the owner reads it */
StoreAppTeam::keep_role( true );
$helper = wp_insert_user( [ 'user_login' => 'gecmis-yonetici', 'user_pass' => wp_generate_password(), 'user_email' => 'gecmis-yonetici@example.com', 'role' => StoreAppTeam::ROLE ] );
update_user_option( $helper, 'codela_duty', 'manager' );
wp_set_current_user( $helper );
$expect( 403 === $call( 'GET', 'history' )[0], 'Ekipten biri geçmişi okudu.' );
$mark = static function () use ( &$start, $wpdb, $table ): void { $start = (int) $wpdb->get_var( "SELECT MAX(id) FROM $table" ); }; // phpcs:ignore WordPress.DB
$mark();
$call( 'POST', "products/{$product['id']}", [ 'price' => '990' ] );
wp_set_current_user( $owner->ID );
$expect( 'gecmis-yonetici' === ( $new()[0]['who'] ?? '' ) && true === $call( 'GET', 'history' )[1]['team'], 'Yardımcının değişikliği adıyla görünmedi.', $new() );

/* ------------------------------------------------ P1-77: the WordPress personal data tools */
$writers = apply_filters( 'wp_privacy_personal_data_exporters', [] );
$erasers = apply_filters( 'wp_privacy_personal_data_erasers', [] );
$export  = $writers['codela-panel-log']['callback'] ?? null;
$erase   = $erasers['codela-panel-log']['callback'] ?? null;
$expect( is_callable( $export ) && is_callable( $erase ), 'Kişisel veri araçları panel geçmişini kapsamıyor.' );
$address = get_userdata( $helper )->user_email;
$prior   = StoreAppJobs::done();
StoreAppHistory::write( $owner->ID, 'team.edit', $helper );
StoreAppHistory::write( $owner->ID, 'product', $helper ); // Same numeric ID, another kind.
$ids = array_column( $new(), 'id' );
$expect( ! $export( 'nobody@example.invalid' )['data'] && ! $erase( 'nobody@example.invalid' )['items_removed'], 'Bilinmeyen hesap için kayıt bulundu.' );
$items = $export( $address );
$expect( $items['done'] && 2 === count( $items['data'] ) && ! str_contains( wp_json_encode( $items, JSON_UNESCAPED_UNICODE ), 'gömlek' ) && ! str_contains( wp_json_encode( $items ), 'price' ) && ! str_contains( wp_json_encode( $items ), $owner->display_name ), 'Dışa aktarma başka kişiyi veya ürün bilgisini içerdi.' );
$result = $erase( $address );
$expect( $result['done'] && $result['items_removed'] && ! $result['items_retained'] && ! $erase( $address )['items_removed'] && ! $export( $address )['data'], 'Hesap bağı kaldı ya da silme tekrarda değişti.' );
$after = $new();
$expect( $ids === array_column( $after, 'id' ) && '' === $after[2]['who'] && 'product' === $after[2]['what'] && ! isset( $after[1]['info']['name'] ) && $owner->display_name === $after[1]['who'] && (int) StoreAppHistory::rows( 'id = %d', [ $ids[0] ] )[0]->thing === $helper && $prior === StoreAppJobs::done(), 'Anonimleştirme başka kaydı etkiledi veya Brain işi sayıldı.' );

/* ------------------------------------------------ What the shop does by itself */
$own   = static fn(): array => array_column( $call( 'GET', 'brain/done' )[1]['rows'], 'count', 'what' );
$first = $own();
do_action( 'codela_shop_did', 'cart' );
$expect( $first === $own(), 'Sahibin kendi bastığı düğme mağazanın işi sayıldı.' );
wp_set_current_user( 0 );
do_action( 'codela_shop_did', 'cart' );
do_action( 'codela_shop_did', 'cart' );
do_action( 'codela_shop_did', 'market:trendyol' );
do_action( 'codela_shop_did', 'başka' );
wp_set_current_user( $owner->ID );
$now = $own();
$expect( 2 === $now['cart'] - ( $first['cart'] ?? 0 ) && 1 === $now['market:trendyol'] - ( $first['market:trendyol'] ?? 0 ) && ! array_filter( $lines(), static fn( $row ) => 'cart' === $row['what'] ), 'Mağazanın işi sayılmadı.', $now );
$expect( $call( 'GET', 'home' )[1]['did'] >= 2, 'Ana sayfa biten işleri söylemiyor.' );

/* ------------------------------------------------ The night: photos, and taking it back */
require_once ABSPATH . 'wp-admin/includes/image.php';
$photo = static function ( string $name, bool $jpeg ) use ( $product ): int {
	$file  = trailingslashit( wp_upload_dir()['path'] ) . $name;
	$image = imagecreatetruecolor( 900, 900 );
	// Grain, like in a real photo: without it a PNG is smaller than anything.
	for ( $i = 0; $i < 810000; ++$i ) { $x = $i % 900; $y = intdiv( $i, 900 ); $grain = wp_rand( 0, 8 ); imagesetpixel( $image, $x, $y, ( 90 + intdiv( $x, 9 ) + $grain ) << 16 | ( 80 + intdiv( $y, 9 ) + $grain ) << 8 | 110 + $grain ); }
	$jpeg ? imagejpeg( $image, $file, 95 ) : imagepng( $image, $file );
	$id = wp_insert_attachment( [ 'post_mime_type' => $jpeg ? 'image/jpeg' : 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ], $file );
	// The way it was before the theme made light photos: the old sizes are JPEG.
	$plain = static fn() => [];
	add_filter( 'image_editor_output_format', $plain, 99 );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	remove_filter( 'image_editor_output_format', $plain, 99 );
	return $id;
};
$main  = $photo( 'gecmis-ana.jpg', true );
$other = $photo( 'gecmis-iki.png', false );
$told  = $photo( 'gecmis-uc.jpg', true );
update_post_meta( $told, '_wp_attachment_image_alt', 'Kendi yazdığım' );
$item = wc_get_product( $product['id'] );
$item->set_image_id( $main );
$item->set_gallery_image_ids( [ $other, $told ] );
$item->save();
$alt    = static fn( int $id ): string => (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
$sizes  = wp_get_attachment_metadata( $main )['sizes'];
$before = [ $own()['alts'] ?? 0, $own()['light'] ?? 0 ];
wp_set_current_user( 0 );
do { StoreAppJobs::night(); $next = wp_next_scheduled( StoreAppJobs::MORE, [ 0 ] ); wp_unschedule_hook( StoreAppJobs::MORE ); } while ( $next );
wp_set_current_user( $owner->ID );
$expect( 'Geçmiş & gömlek' === $alt( $main ) && 'Geçmiş & gömlek, fotoğraf 2' === $alt( $other ) && 'Kendi yazdığım' === $alt( $told ) && ( $own()['alts'] ?? 0 ) >= $before[0] + 2, 'Fotoğraf açıklamaları yazılmadı.', [ $alt( $main ), $alt( $other ), $alt( $told ), $own() ] );
$theme = function_exists( 'codela_sf_optimize_existing_image' ) && wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] );
if ( $theme ) {
	$light = wp_get_attachment_metadata( $main )['sizes'];
	$expect( $light !== $sizes && 'image/webp' === $light['thumbnail']['mime-type'] && is_file( dirname( get_attached_file( $main ) ) . '/' . $sizes['thumbnail']['file'] ) && codela_sf_png_webp_sources( $other ) && ( $own()['light'] ?? 0 ) >= $before[1] + 2, 'Fotoğraflar hafiflemedi.', [ $light, $own() ] );
}
$count = $own();
wp_set_current_user( 0 );
StoreAppJobs::night();
wp_unschedule_hook( StoreAppJobs::MORE );
wp_set_current_user( $owner->ID );
$expect( $count === $own(), 'Bitmiş iş ikinci gece yeniden sayıldı.', [ $count, $own() ] );
update_post_meta( $other, '_wp_attachment_image_alt', 'Sonradan değiştirdim' );
foreach ( $call( 'GET', 'brain/done' )[1]['rows'] as $row ) {
	if ( $row['undo'] && $row['at'] > time() - HOUR_IN_SECONDS ) { $call( 'POST', "brain/done/{$row['id']}/undo" ); }
}
$expect( '' === $alt( $main ) && 'Sonradan değiştirdim' === $alt( $other ) && 'Kendi yazdığım' === $alt( $told ) && empty( $own()['alts'] ), 'Açıklamalar geri alınmadı.', [ $alt( $main ), $alt( $other ), $own() ] );
if ( $theme ) {
	$expect( $sizes === wp_get_attachment_metadata( $main )['sizes'] && ! codela_sf_png_webp_sources( $other ), 'Fotoğraflar eski haline dönmedi.', wp_get_attachment_metadata( $main )['sizes'] );
}
wp_set_current_user( 0 );
StoreAppJobs::night();
wp_unschedule_hook( StoreAppJobs::MORE );
wp_set_current_user( $owner->ID );
$expect( '' === $alt( $main ) && $sizes === wp_get_attachment_metadata( $main )['sizes'], 'Geri alınan iş yeniden yapıldı.' );
$cart = array_values( array_filter( $call( 'GET', 'brain/done' )[1]['rows'], static fn( $row ) => 'cart' === $row['what'] ) )[0]['id'];
$expect( 409 === $call( 'POST', "brain/done/$cart/undo" )[0], 'Giden mesaj geri alındı sayıldı.' );

/* ------------------------------------------------ The two switches */
StoreAppJobs::plan();
$expect( (bool) wp_next_scheduled( StoreAppJobs::NIGHT ), 'Gece işi sıraya girmedi.' );
$mark();
$ways = $call( 'POST', 'brain/ways', [ 'auto' => false ] )[1];
$expect( false === $ways['auto'] && true === $ways['reply'] && ! wp_next_scheduled( StoreAppJobs::NIGHT ) && 'set.brain' === $new()[0]['what'], 'Kapatılan gece işi durmadı.', $ways );
delete_post_meta( $main, '_codela_brain_left' );
StoreAppJobs::night();
$expect( '' === $alt( $main ), 'Kapalıyken fotoğrafa dokundu.' );
$expect( false === $call( 'POST', 'brain/ways', [ 'reply' => false ] )[1]['reply'] && false === $call( 'GET', 'brain/ways' )[1]['auto'], 'Öteki anahtar da değişti.' );

// The panel can be disabled before a request reaches WordPress.
for ( $n = 0; $n < 51; $n++ ) {
	StoreAppHistory::write( $helper, 'product', $product['id'] );
}
update_option( 'codela_settings', [ StoreApp::SETTING => 0 ] + (array) $kept['codela_settings'] );
$early = $export( $address, 1 );
$late  = $export( $address, 2 );
$all   = array_merge( $early['data'], $late['data'] );
$expect( ! $early['done'] && $late['done'] && 50 === count( $early['data'] ) && 51 === count( array_unique( array_column( $all, 'item_id' ) ) ), 'Dışa aktarma sayfalarında bir değişiklik kayboldu ya da tekrarlandı.' );
$expect( $erase( $address )['items_removed'] && ! $export( $address )['data'], 'Panel kapalıyken hesap bağlantısı kaldı.' );

/* ------------------------------------------------ As it was */
foreach ( [ $main, $other, $told ] as $id ) {
	$folder = dirname( get_attached_file( $id ) );
	wp_delete_attachment( $id, true );
	array_map( 'unlink', array_merge( glob( $folder . '/gecmis-*' ) ?: [], glob( $folder . "/codela-sf-$id-*.webp" ) ?: [] ) );
}
$order->delete( true );
wc_get_product( $product['id'] )->delete( true );
wp_delete_post( $coupon, true );
wp_delete_post( $page, true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $helper );
$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id > %d", $origin ) ); // phpcs:ignore WordPress.DB
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_codela\\_brain\\_%'" ); // phpcs:ignore WordPress.DB
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
StoreAppJobs::plan();
WP_CLI::success( "Değişiklik geçmişi ve Brain'in işleri kabulü geçti: $checked denetim." );
