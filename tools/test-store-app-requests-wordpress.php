<?php
/**
 * P1-99 acceptance on a real WordPress: the panel of a site that offers a service, and its Talepler.
 *   wp eval-file tools/test-store-app-requests-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppNotices;
use Codela\Includes\StoreAppPhone;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$kept    = get_option( 'codela_settings', null );
$made    = [];
$people  = [];
// The records of the test never stay behind, also when it stops halfway.
$clean   = static function () use ( &$made, &$people, $kept ): void {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	array_map( static fn( $id ) => wp_delete_post( $id, true ), $made );
	array_map( 'wp_delete_user', $people );
	update_option( 'codela_settings', $kept );
	StoreAppNotices::flush();
};
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked, $clean ) { ++$checked; if ( ! $condition ) { $clean(); WP_CLI::error( 'Talep kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ) && ! user_can( $owner, 'manage_options' ), 'Mağaza sahibi hesabı bulunamadı.' );
$admin   = (int) get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ] )[0];
$person  = static function ( string $role, string $duty = '' ) use ( &$people ): int {
	$id = wp_insert_user( [ 'user_login' => 'talep-' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'user_email' => wp_generate_password( 8, false ) . '@example.com', 'role' => $role ] );
	$duty && update_user_option( $id, 'codela_duty', $duty );
	return $people[] = $id;
};
\Codela\Includes\StoreAppTeam::keep_role( true );
$manager  = $person( 'codela_store_helper', 'manager' );
$cargo    = $person( 'codela_store_helper', 'cargo' );
$customer = $person( 'customer' );

$kind = static function ( string $kind ) use ( $kept ): void {
	update_option( 'codela_settings', [ StoreApp::SETTING => 1, StoreApp::KIND => $kind ] + (array) $kept );
	StoreAppNotices::flush();
};
$as   = static fn( int $user ) => wp_set_current_user( $user );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . strtok( $path, '?' ) );
	parse_str( (string) wp_parse_url( $path, PHP_URL_QUERY ), $query );
	foreach ( $query + $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$kind( 'shop' );
$GLOBALS['wp_rest_server'] = null;
$news = [];
add_action( 'codela_store_app_news', static function ( $what, $id ) use ( &$news ): void { $news[] = [ $what, $id ]; }, 1, 2 );
$write = static function ( string $name, string $reach, string $text ) use ( &$made ): int { return $made[] = \Codela\ClientPortal\store_public_quote( $name, $reach, $text ); };

// A shop, also one that comes from an older version without the setting, is what it was.
$as( $owner->ID );
$expect( 200 === $call( 'GET', 'orders' )[0] && 403 === $call( 'GET', 'requests' )[0] && ! StoreApp::boot_data()['service'] && ! isset( $call( 'GET', 'counts' )[1]['asked'] ), 'Mağaza paneli değişti.' );
update_option( 'codela_settings', array_diff_key( [ StoreApp::SETTING => 1 ] + (array) $kept, [ StoreApp::KIND => 1 ] ) );
$expect( ! StoreApp::service(), 'Ayarı olmayan site mağaza sayılmadı.' );

// Only the administrator says what the site is.
$expect( 403 === $call( 'POST', 'technical', [ 'key' => StoreApp::KIND, 'value' => 'service' ] )[0] && ! StoreApp::service(), 'Mağaza sahibi site türünü değiştirdi.' );
$as( $admin );
$expect( 400 === $call( 'POST', 'technical', [ 'key' => StoreApp::KIND, 'value' => 'baska' ] )[0] && ! StoreApp::service(), 'Bilinmeyen tür kaydedildi.' );
$expect( 200 === $call( 'POST', 'technical', [ 'key' => StoreApp::KIND, 'value' => 'service' ] )[0] && StoreApp::service() && 'service' === $call( 'GET', 'technical' )[1]['kind'], 'Tür kaydedilmedi.' );

remove_all_filters( 'codela_site_templates' ); // Codela Nokta may stand on this site and bring a template.
// The doors of the shop are closed for everybody, those of the site are open.
foreach ( [ $admin, $owner->ID, $manager ] as $user ) {
	$as( $user );
	foreach ( [ 'orders', 'products', 'customers', 'messages', 'coupons', 'rules', 'reports', 'carts', 'reviews', 'links', 'modules', 'payment', 'shipping', 'quotes', 'outbox', 'brain', 'categories', 'settings/presets', 'settings/automations' ] as $path ) {
		$expect( in_array( $call( 'GET', $path )[0], [ 403, 404 ], true ), "Hizmet sitesinde mağaza kapısı açık: $path", $user );
	}
	foreach ( [ 'home', 'counts', 'notices', 'requests', 'contents', 'storefront', 'settings' ] as $path ) {
		$expect( 200 === $call( 'GET', $path )[0], "Hizmet sitesinde kapı kapalı: $path", $user );
	}
}
// A template of the site's own is the one thing to choose there, and only for the administrator.
add_filter( 'codela_site_templates', static fn( $all ) => $all + [ 'kapak' => [ 'name' => 'Kapak', 'set' => '__return_true' ] ] );
$as( $admin );
$expect( [ 'kapak' ] === array_keys( $call( 'GET', 'settings/presets' )[1]['choices'] ), 'Hizmet sitesinde mağaza şablonları listelendi.' );
$as( $owner->ID );
$expect( in_array( $call( 'GET', 'settings/presets' )[0], [ 403, 404 ], true ), 'Hizmet sitesinin sahibi şablon kapısını açtı.' );
remove_all_filters( 'codela_site_templates' );
$as( $owner->ID );
$expect( [] === $call( 'GET', 'settings' )[1]['missing'] && 0 === $call( 'GET', 'counts' )[1]['missingCount'], 'Hizmet sitesinde satış eksiği görünüyor.' );

// A request of the site's own form.
$before = $call( 'GET', 'home' )[1];
$first  = $write( 'Ela & Can İnşaat', '+90 532 000 00 00', "Web sitesi istiyoruz.\nAcelesi var <b>çok</b>" );
$second = $write( 'Deniz', 'deniz@example.com', str_repeat( 'Uzun bir istek ', 20 ) );
$expect( [ 'request', $first ] === $news[0] && [ 'request', $second ] === $news[1], 'Yeni istek haber verilmedi.', $news );
$home = $call( 'GET', 'home' )[1];
$expect( $before['open'] + 2 === $home['open'] && $before['month'] + 2 === $home['month'] && [ $second, $first ] === array_slice( array_column( $home['rows'], 'id' ), 0, 2 ) && $home['open'] === $home['asked'], 'Panel istekleri saymadı.', $home );
$one = $call( 'GET', "requests/$first" )[1];
$expect( 'Ela & Can İnşaat' === $one['name'] && '+90 532 000 00 00' === $one['phone'] && '' === $one['email'] && 'open' === $one['status'] && str_starts_with( $one['text'], "Web sitesi istiyoruz.\nAcelesi var" ) && abs( time() - $one['at'] ) < 60, 'İstek doğru okunmadı.', $one );
$list = $call( 'GET', 'requests' )[1];
$expect( 'deniz@example.com' === $list['rows'][0]['email'] && '' === $list['rows'][0]['phone'] && mb_strlen( $list['rows'][0]['text'] ) <= 91, 'Liste doğru değil.', $list['rows'][0] );
$bell = $call( 'GET', 'notices' );
StoreAppNotices::flush();
$bell = $call( 'GET', 'notices' )[1]['rows'];
$expect( 'request' === $bell[0]['kind'] && [] === array_diff( array_column( $bell, 'kind' ), [ 'request' ] ), 'Bildirimlerde istek yok ya da mağaza haberi var.', $bell );

// The locked screen does not say who asked.
$words = ( new ReflectionMethod( StoreAppPhone::class, 'words' ) )->invoke( null, 'request', $first );
$expect( str_ends_with( $words['url'], "/panel/talepler/$first/" ) && ! str_contains( wp_json_encode( $words, JSON_UNESCAPED_UNICODE ), 'Ela' ), 'Kilit ekranı yanlış.', $words );
$expect( null === ( new ReflectionMethod( StoreAppPhone::class, 'words' ) )->invoke( null, 'request', get_option( 'page_on_front' ) ?: 1 ), 'İstek olmayan kayıt haber oldu.' );

// How far it has come: one change at a time, and nothing else of the record changes.
$text = get_post( $first )->post_content;
$expect( 200 === $call( 'POST', "requests/$first", [ 'to' => 'review', 'from' => 'open' ] )[0] && 'review' === $call( 'GET', "requests/$first" )[1]['status'], 'Durum kaydedilmedi.' );
$expect( 409 === $call( 'POST', "requests/$first", [ 'to' => 'done', 'from' => 'open' ] )[0] && 'review' === $call( 'GET', "requests/$first" )[1]['status'], 'Eski ekran yeni durumu ezdi.' );
$expect( 400 === $call( 'POST', "requests/$first", [ 'to' => 'silindi', 'from' => 'review' ] )[0] && $text === get_post( $first )->post_content, 'Bilinmeyen durum ya da yazı değişti.' );
$expect( in_array( $first, array_column( $call( 'GET', 'requests?filter=review' )[1]['rows'], 'id' ), true ) && ! in_array( $first, array_column( $call( 'GET', 'requests?filter=open' )[1]['rows'], 'id' ), true ) && $before['open'] + 1 === $call( 'GET', 'counts' )[1]['asked'], 'Süzgeç yanlış.' );
$page = (int) wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Talep denemesi' ] );
$made[] = $page;
$expect( 404 === $call( 'GET', "requests/$page" )[0] && 404 === $call( 'POST', "requests/$page", [ 'to' => 'done', 'from' => 'open' ] )[0] && '' === get_post_meta( $page, '_cdl_portal_request_status', true ), 'Başka bir kayıt istek gibi açıldı.' );

// Nobody else reads who asked.
foreach ( [ 0, $customer, $cargo ] as $user ) {
	$as( $user );
	$expect( in_array( $call( 'GET', 'requests' )[0], [ 401, 403 ], true ) && in_array( $call( 'GET', "requests/$first" )[0], [ 401, 403 ], true ) && in_array( $call( 'POST', "requests/$first", [ 'to' => 'done', 'from' => 'review' ] )[0], [ 401, 403 ], true ), 'Yetkisiz kişi isteği gördü.', $user );
}
$as( $manager );
$expect( 200 === $call( 'POST', "requests/$first", [ 'to' => 'done', 'from' => 'review' ] )[0], 'Site yöneticisi durumu değiştiremedi.' );
$as( $owner->ID );
$expect( 400 === $call( 'POST', 'team', [ 'name' => 'Kargo', 'email' => 'kargo-talep@example.com', 'duty' => 'cargo' ] )[0] && ! email_exists( 'kargo-talep@example.com' ), 'Hizmet sitesine kargo sorumlusu eklendi.' );
$expect( in_array( 'request.review', array_column( $call( 'GET', 'history?all=1' )[1]['rows'], 'what' ), true ), 'Değişiklik geçmişe yazılmadı.' );

// Back to a shop: everything is where it was.
$as( $admin );
$expect( 200 === $call( 'POST', 'technical', [ 'key' => StoreApp::KIND, 'value' => 'shop' ] )[0], 'Mağazaya dönülmedi.' );
$as( $owner->ID );
$expect( 200 === $call( 'GET', 'orders' )[0] && 403 === $call( 'GET', "requests/$first" )[0] && get_post( $first ), 'Mağazaya dönünce panel eksik.' );
$clean();
WP_CLI::success( "Hizmet sitesinin paneli ve talepler: $checked denetim geçti." );
