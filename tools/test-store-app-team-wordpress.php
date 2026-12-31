<?php
/**
 * P1-41 acceptance on a real WordPress: Ekip ve yetkiler in the store app.
 *   wp eval-file tools/test-store-app-team-wordpress.php <owner-login>
 *
 * The table below says by hand what each duty may open; every door the panel registers is tried against
 * it, so a door that is added later stays shut until somebody writes it here and in StoreAppTeam.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppTeam;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Ekip kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$kept = get_option( 'codela_settings', null );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept );
$mails = [];
$works = true;
$catch = static function ( $done, $mail ) use ( &$mails, &$works ) { $mails[] = $mail; return $works; };
add_filter( 'pre_wp_mail', $catch, PHP_INT_MAX, 2 );
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $set = [] ) {
	$request = new WP_REST_Request( $method, str_starts_with( $path, '/' ) ? $path : '/codela/v1/panel/' . $path );
	foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$as    = static function ( int $id ) { clean_user_cache( $id ); wp_set_current_user( 0 ); wp_set_current_user( $id ); };
$tag   = strtolower( wp_generate_password( 8, false ) );
$made  = [];
$found = static function ( string $email ) use ( &$made ) { $user = get_user_by( 'email', $email ); if ( $user ) { $made[ $user->ID ] = $user->ID; } return $user; };
$link  = static function ( array $mail ) { preg_match( '/[?&]key=([A-Za-z0-9]+)&(?:id=\d+|login=\S+)/', $mail['message'], $m ); return $m[1] ?? ''; };
/** What the page behind the letter does (WC_Shortcode_My_Account::reset_password, or wp-login.php). */
$choose = static function ( WP_User $user, string $key ) { $right = check_password_reset_key( $key, $user->user_login ); if ( $right instanceof WP_User ) { reset_password( $right, 'deneme-' . wp_generate_password( 12 ) ); } return $right instanceof WP_User; };

/* ------------------------------------------------------------ Inviting */

$as( $owner->ID );
$start = $call( 'GET', 'team' );
$expect( 200 === $start[0] && $start[1]['on'] && in_array( [ $owner->ID, '', true, false ], array_map( static fn( $r ) => [ $r['id'], $r['duty'], $r['you'], $r['waiting'] ], $start[1]['rows'] ), true ), 'Ekip listesi açılmadı.', $start );
$expect( [ 400, 'panel_team_name' ] === [ ( $bad = $call( 'POST', 'team', [ 'name' => ' ', 'email' => "a-$tag@example.com", 'duty' => 'cargo' ] ) )[0], $bad[1]['code'] ], 'Adsız davet geçti.', $bad );
$expect( 'panel_email' === $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => 'olmaz', 'duty' => 'cargo' ] )[1]['code'], 'Yanlış adres geçti.' );
$expect( 400 === $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => "a-$tag@example.com", 'duty' => 'administrator' ] )[0] && ! $mails, 'Olmayan görev verildi.' );
$expect( [ 409, 'panel_team_more' ] === [ ( $self = $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => $owner->user_email, 'duty' => 'cargo' ] ) )[0], $self[1]['code'] ], 'Mağaza sahibi ekibe alındı.', $self );

$people = [];
foreach ( [ 'cargo' => 'Kargo sorumlusu', 'products' => 'Ürün sorumlusu', 'support' => 'Müşteri sorumlusu', 'manager' => 'Mağaza yöneticisi' ] as $duty => $name ) {
	$mails = [];
	$sent  = $call( 'POST', 'team', [ 'name' => "Ayşe & Can $tag", 'email' => "$duty-$tag@example.com", 'duty' => $duty ] );
	$user  = $found( "$duty-$tag@example.com" );
	$expect( 200 === $sent[0] && $user && [ StoreAppTeam::ROLE ] === $user->roles && 1 === count( $mails ), "Davet gitmedi: $duty", $sent );
	$expect( str_contains( $mails[0]['message'], $name ) && str_contains( $mails[0]['message'], StoreApp::url() ) && '' !== $link( $mails[0] ) && ! str_contains( $mails[0]['message'], 'amp;' ), 'Davet mektubu yanlış.', $mails[0] );
	$row = array_values( array_filter( $sent[1]['rows'], static fn( $r ) => $r['id'] === $user->ID ) )[0] ?? [];
	$expect( $duty === $row['duty'] && $row['waiting'] && ! $row['you'] && "Ayşe & Can $tag" === $row['name'], 'Davet edilen listede yok.', $row );
	// Until the letter has been answered the account opens nothing.
	$as( $user->ID );
	$expect( '' === StoreAppTeam::duty() && ! StoreAppTeam::may_enter() && 403 === $call( 'GET', 'orders' )[0], "Davet açıkken panel açıldı: $duty" );
	$expect( ! $choose( $user, 'yanlis' . $tag ) && $choose( $user, $link( $mails[0] ) ), 'Davetteki adres çalışmadı.' );
	$as( $user->ID );
	$expect( $duty === StoreAppTeam::duty() && StoreAppTeam::may_enter(), "Şifre konunca görev başlamadı: $duty" );
	$expect( StoreApp::url() === StorePanel::login_redirect( admin_url(), '', wp_get_current_user() ), 'Girişten sonra panel açılmıyor.' );
	$people[ $duty ] = $user->ID;
	$as( $owner->ID );
}
$expect( 'panel_team_there' === $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => "cargo-$tag@example.com", 'duty' => 'manager' ] )[1]['code'], 'Aynı kişi iki kez eklendi.' );
$expect( [ 409, 'panel_changed' ] === [ ( $again = $call( 'POST', "team/{$people['cargo']}/again" ) )[0], $again[1]['code'] ], 'Giren kişiye yeniden şifre adresi gitti.', $again );

/* ------------------------------------------------------------ Every door, every duty */

$id    = '(?P<id>\d+)';
$back  = '(?P<ticket>\d+)';
$open  = [
	'cargo'    => [ 'GET counts', 'GET orders', 'GET labels', "GET orders/$id", "GET orders/$id/label/file", "GET orders/$id/label", "POST orders/$id/label", "POST orders/$id/label/buy", "POST orders/$id/label/cancel", "POST orders/$id/market/pick" ],
	'products' => [ 'GET products', 'POST products', "GET products/$id", "POST products/$id", "POST products/$id/options", 'GET categories', 'POST photos' ],
	'support'  => [ 'GET counts', 'GET orders', "GET orders/$id", 'GET messages', "GET messages/$id", "POST messages/$id/cargo", "GET messages/$back/cargo/label", "POST messages/$back/cargo/label", "POST messages/$back/cargo/label/buy", "POST messages/$back/cargo/label/cancel", 'GET customers', "GET customers/$id", 'GET reviews', "GET reviews/$id", "POST reviews/$id" ],
];
$values = [
	"POST orders/$id"   => [ 'do', [ 'confirm', 'ship', 'part', 'call', 'finish', 'cancel', 'note', 'unnote' ], [ 'cargo' => [ 'ship', 'part', 'call', 'finish', 'note', 'unnote' ], 'support' => [ 'note', 'unnote' ] ] ],
	"POST messages/$id" => [ 'to', [ '', 'approved', 'rejected', 'resolved', 'reopen' ], [ 'support' => [ '', 'resolved', 'reopen' ] ] ],
];
$owners = '~^(team|history|technical|quotes|outbox|links|payment|phones|settings/seller|settings/etbis|settings/notices|settings/templates|settings/automations|settings/presets|bring/market)(/|$)~';
$doors  = [];
foreach ( rest_get_server()->get_routes( 'codela/v1' ) as $route => $handlers ) {
	if ( ! str_starts_with( $route, '/codela/v1/panel/' ) ) { continue; }
	foreach ( $handlers as $handler ) { foreach ( array_keys( $handler['methods'] ) as $method ) { $doors[ $method . ' ' . substr( $route, 17 ) ] = $handler['permission_callback']; } }
}
$expect( count( $doors ) > 60, 'Panelin kapıları bulunamadı.', count( $doors ) );
foreach ( [ 'cargo', 'products', 'support', 'manager', 'owner', 'guest' ] as $duty ) {
	$as( $people[ $duty ] ?? ( 'owner' === $duty ? $owner->ID : 0 ) );
	foreach ( $doors as $door => $may ) {
		[ $method, $path ] = explode( ' ', $door, 2 );
		foreach ( $values[ $door ][1] ?? [ null ] as $value ) {
			$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
			if ( null !== $value ) { $request->set_param( $values[ $door ][0], $value ); }
			$right = match ( $duty ) {
				'owner'   => ! preg_match( '~^(technical(/|$)|team/[^/]+/access$)~', $path ),
				'guest'   => false,
				'manager' => ! preg_match( $owners, $path ),
				default   => null === $value ? in_array( $door, $open[ $duty ], true ) : in_array( $value, $values[ $door ][2][ $duty ] ?? [], true ),
			};
			// A shop has no Talepler, for anybody; tools/test-store-app-requests-wordpress.php opens them on a service site.
			$right = $right && ! preg_match( '~^requests(/|$)~', $path );
			$expect( $right === ( true === $may( $request ) ), ( $right ? 'Açık olması gereken kapı kapalı' : 'Kapalı olması gereken kapı açık' ) . ": $duty → $door " . wp_json_encode( $value ) );
		}
	}
	if ( in_array( $duty, [ 'owner', 'guest' ], true ) ) { continue; }
	// The rights are on loan to the panel's doors: WordPress and WooCommerce themselves stay shut.
	foreach ( [ StorePanel::CAP, 'edit_shop_orders', 'edit_products', 'manage_woocommerce', 'edit_posts', 'upload_files', 'moderate_comments', 'list_users', 'create_users', 'edit_users', 'promote_users' ] as $cap ) {
		$expect( ! current_user_can( $cap ), "Yetki hesapta kaldı: $duty → $cap" );
	}
	foreach ( [ '/wc/v3/orders', '/wc/v3/products', '/wc/v3/customers', '/wc/v3/settings', '/wp/v2/users' ] as $path ) {
		$seen = $call( 'GET', $path );
		$expect( 403 === $seen[0] || 401 === $seen[0] || '/wp/v2/users' === $path && 200 === $seen[0] && ! array_filter( $seen[1], static fn( $u ) => isset( $u['email'] ) ), "Panelin dışında kapı açık: $duty → $path", $seen[0] );
	}
	$expect( 403 === $call( 'POST', '/wc/v3/products', [ 'name' => 'x' ] )[0] && 403 === $call( 'POST', '/wp/v2/users', [ 'username' => 'x', 'email' => 'x@example.com', 'password' => 'x' ] )[0], "Panelin dışından kayıt eklendi: $duty" );
}

/* ------------------------------------------------------------ A day's work */

$product = new WC_Product_Simple();
$product->set_props( [ 'name' => "Ekip deneme $tag", 'regular_price' => '100' ] );
$product->save();
$orders = [];
$sell   = static function ( string $status ) use ( $product, &$orders ): WC_Order {
	$order = wc_create_order( [ 'status' => 'pending' ] );
	$order->add_product( $product, 1 );
	$address = [ 'first_name' => 'Ece', 'last_name' => 'Deneme', 'address_1' => 'Yol 1', 'city' => 'Kadıköy', 'state' => 'TR34', 'country' => 'TR', 'email' => 'ece@example.com', 'phone' => '05320000000' ];
	$order->set_address( $address, 'billing' );
	$order->set_address( $address, 'shipping' );
	$order->set_payment_method( 'bacs' );
	$order->calculate_totals();
	$order->save();
	$order->update_status( $status );
	return $orders[] = $order;
};
$ready = $sell( 'processing' );
$wire  = $sell( 'on-hold' );
$path  = static fn( WC_Order $order ): string => 'orders/' . $order->get_id();

$as( $people['cargo'] );
$seen = $call( 'GET', $path( $ready ) );
$shut = static fn( array $o ): array => [ $o['canCancel'], $o['canRefund'], $o['canEdit'], $o['bill'], $o['told'], $o['payUrl'], $o['edit'] ];
$none = [ false, false, false, 'shut', null, '', '' ];
$expect( 200 === $seen[0] && 'ship' === $seen[1]['next'] && $none === $shut( $seen[1] ), 'Kargo sorumlusu siparişi yanlış görüyor.', $seen );
$wait = $call( 'GET', $path( $wire ) )[1];
$expect( '' === $wait['next'] && $none === $shut( $wait ), 'Kargo sorumlusuna ödeme onayı gösteriliyor.', $wait );
$expect( 403 === $call( 'POST', $path( $wire ), [ 'do' => 'confirm', 'from' => 'on-hold' ] )[0] && 'on-hold' === wc_get_order( $wire->get_id() )->get_status(), 'Kargo sorumlusu ödeme onayladı.' );
$expect( 403 === $call( 'POST', $path( $ready ), [ 'do' => 'cancel', 'from' => 'processing' ] )[0] && 200 !== $call( 'POST', $path( $ready ) . '/refund' )[0] && 'processing' === wc_get_order( $ready->get_id() )->get_status(), 'Kargo sorumlusu iptal ya da iade etti.' );
$expect( 200 === ( $noted = $call( 'POST', $path( $ready ), [ 'do' => 'note', 'text' => 'Kapıcıya bırak' ] ) )[0] && "Ayşe & Can $tag" === $noted[1]['notes'][0]['by'], 'Notu kimin yazdığı görünmüyor.', $noted );
$gone = $call( 'POST', $path( $ready ), [ 'do' => 'ship', 'from' => 'processing' ] );
$expect( 200 === $gone[0] && 'shipped' === wc_get_order( $ready->get_id() )->get_status() && in_array( "Ayşe & Can $tag", array_column( $gone[1]['history'], 'by' ), true ), 'Kargo sorumlusu kargoya veremedi.', $gone );
$expect( ! current_user_can( 'edit_shop_orders' ), 'Yetki istekten sonra kaldı.' );
$counts = $call( 'GET', 'counts' )[1];
$expect( ! array_diff( array_keys( $counts['queues'] ), [ 'late' ] ) && ! $counts['missingCount'], 'Kargo görevlisi başka işin sayısını gördü.' );
foreach ( [ 'wire', 'review' ] as $filter ) {
	$expect( 403 === $call( 'GET', 'orders', [ 'filter' => $filter ] )[0], "Kargo görevlisi özel listeyi açtı: $filter" );
}
$expect( [ 0, 0 ] === [ $counts['waiting'], $counts['fresh'] ] && $counts['ready'] === (int) wc_orders_count( 'processing' ), 'Menüdeki sayılar yanlış.', $counts );
$boot = StoreAppTeam::with( static fn() => StoreApp::boot_data() );
$expect( [ 'cargo', '', null, false, false, false ] === [ $boot['duty'], $boot['team'], $boot['phone'], $boot['links'], $boot['carts'], $boot['can']['products'] ], 'Panel kargo sorumlusuna fazlasını açıyor.', $boot );

$as( $people['products'] );
$new = $call( 'POST', 'products', [ 'name' => "Ekip ürünü $tag", 'price' => '50' ] );
$expect( in_array( $new[0], [ 200, 201 ], true ) && '' === $new[1]['edit'], 'Ürün sorumlusu ürün ekleyemedi.', $new );
$expect( 200 === $call( 'GET', 'products/' . $new[1]['id'] )[0] && 403 === $call( 'GET', $path( $ready ) )[0] && 403 === $call( 'GET', 'home' )[0] && 403 === $call( 'GET', 'reports' )[0], 'Ürün sorumlusu siparişi ya da ciroyu görüyor.' );
$added = wc_get_product( $new[1]['id'] );

$as( $people['support'] );
$expect( ! $call( 'GET', 'counts' )[1]['queues'] && 403 === $call( 'GET', 'orders', [ 'filter' => 'late' ] )[0], 'Destek görevlisi kargo listesini gördü.' );
$expect( '' === $call( 'GET', $path( $wire ) )[1]['next'] && 403 === $call( 'POST', $path( $wire ), [ 'do' => 'confirm', 'from' => 'on-hold' ] )[0] && 403 === $call( 'GET', 'home' )[0], 'Müşteri sorumlusu ödeme onaylıyor.' );
$expect( StoreAppTeam::talks() && 200 === $call( 'GET', 'customers' )[0], 'Müşteri sorumlusu müşterileri göremiyor.' );

$as( $people['manager'] );
$whole = $call( 'GET', $path( $wire ) )[1];
$expect( 'confirm' === $whole['next'] && $whole['canCancel'] && $whole['canEdit'] && '' === $whole['edit'], 'Yönetici siparişi yönetemiyor.', $whole );
$expect( 200 === $call( 'POST', $path( $wire ), [ 'do' => 'confirm', 'from' => 'on-hold' ] )[0] && 'processing' === wc_get_order( $wire->get_id() )->get_status(), 'Yönetici ödemeyi onaylayamadı.' );
$set = $call( 'GET', 'settings' );
$expect( 200 === $set[0] && null === $set[1]['seller'] && [] === $set[1]['links'] && ! $set[1]['user']['admin'], 'Yönetici satıcı bilgilerini ya da yönetici adreslerini görüyor.', $set );
foreach ( [ 'bank-transfer', 'eft-notify', 'payment-reminder' ] as $slug ) { $expect( 404 === $call( 'POST', "modules/$slug", [ 'on' => false ] )[0], "Yönetici ödeme modülünü kapatabiliyor: $slug" ); }
$inner = StoreAppTeam::with( static fn() => [ current_user_can( StorePanel::CAP ), $call( 'GET', 'payment' )[0], $call( 'GET', 'team' )[0], $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => "arka-$tag@example.com", 'duty' => 'manager' ] )[0], current_user_can( 'create_users' ), current_user_can( 'manage_options' ) ] );
$expect( [ true, 403, 403, 403, false, false ] === $inner, 'Ödünç yetki başka bir kapıyı açtı.', $inner );
$expect( ! current_user_can( StorePanel::CAP ), 'Yöneticinin yetkisi istekten sonra kaldı.' );

// P1-96: WooCommerce's own shop manager opens the panel as a manager does, and nothing that is the owner's.
$chief = wp_insert_user( [ 'user_login' => "chief-$tag", 'user_email' => "chief-$tag@example.com", 'user_pass' => wp_generate_password( 20 ), 'role' => 'shop_manager' ] );
$made[ $chief ] = $chief;
$as( $chief );
$expect( 'manager' === StoreAppTeam::duty() && StoreAppTeam::may_enter() && ! StoreAppTeam::technical() && 200 === $call( 'GET', 'home' )[0] && 200 === $call( 'GET', 'orders' )[0], 'WooCommerce mağaza yöneticisi panele giremiyor.' );
foreach ( [ 'team', 'payment', 'history', 'technical' ] as $door ) { $expect( 403 === $call( 'GET', $door )[0], "WooCommerce mağaza yöneticisi sahibin sayfasını açtı: $door" ); }
$expect( 403 === $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => "sef-$tag@example.com", 'duty' => 'manager' ] )[0] && ! current_user_can( StorePanel::CAP ), 'WooCommerce mağaza yöneticisi ekibe kişi ekledi ya da yetkisi kaldı.' );
$as( $owner->ID );
$expect( ! in_array( $chief, array_column( $call( 'GET', 'team' )[1]['rows'], 'id' ), true ) && 404 === $call( 'POST', "team/$chief/remove" )[0] && [ 'shop_manager' ] === array_values( get_userdata( $chief )->roles ), 'WooCommerce mağaza yöneticisi ekip kaydı sayıldı.' );

/* ------------------------------------------------------------ Changing and leaving */

$as( $owner->ID );
$row = static fn( array $data, int $id ): array => array_values( array_filter( $data['rows'], static fn( $r ) => $r['id'] === $id ) )[0] ?? [];
$new = $call( 'POST', "team/{$people['cargo']}", [ 'duty' => 'support' ] );
$expect( 200 === $new[0] && 'support' === $row( $new[1], $people['cargo'] )['duty'], 'Görev değişmedi.', $new );
$as( $people['cargo'] );
$expect( 200 === $call( 'GET', 'messages' )[0] || 404 === $call( 'GET', 'messages' )[0], 'Yeni görev başlamadı.' );
$expect( 403 === $call( 'POST', $path( $ready ), [ 'do' => 'finish', 'from' => 'shipped' ] )[0], 'Eski görev sürüyor.' );
$as( $owner->ID );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0] ?? null;
$access = "team/{$people['cargo']}/access";
$expect( 403 === $call( 'POST', $access, [ 'panel' => true, 'technical' => true ] )[0], 'Mağaza sahibi teknik yetki verdi.' );
$as( $admin->ID );
$expect( 200 === $call( 'POST', $access, [ 'panel' => true, 'technical' => true ] )[0], 'Yönetici yetki veremedi.' );
$as( $people['cargo'] );
$technical = $call( 'GET', 'technical' );
$expect( 200 === $technical[0] && empty( $technical[1]['ajax'] ) && 403 === $call( 'POST', 'technical', [ 'key' => 'encryption' ] )[0], 'Teknik ekran yönetici sırrını açtı.' );
$as( $admin->ID );
$call( 'POST', $access, [ 'panel' => false, 'technical' => true ] );
$as( $people['cargo'] );
$expect( ! StoreAppTeam::may_enter() && 403 === $call( 'GET', 'technical' )[0] && 403 === $call( 'GET', 'orders' )[0], 'Panel kapısı açık kaldı.' );
$as( $owner->ID );
foreach ( array_filter( [ $owner->ID, $admin->ID ?? 0, 99999999 ] ) as $other ) {
	$expect( 404 === $call( 'POST', "team/$other", [ 'duty' => 'cargo' ] )[0] && 404 === $call( 'POST', "team/$other/remove" )[0] && 404 === $call( 'POST', "team/$other/again" )[0], 'Ekipten olmayan birine dokunuldu.', $other );
}
$expect( StorePanel::is_owner( get_userdata( $owner->ID ) ), 'Mağaza sahibinin rolü değişti.' );
$token = WP_Session_Tokens::get_instance( $people['cargo'] )->create( time() + HOUR_IN_SECONDS );
$out   = $call( 'POST', "team/{$people['cargo']}/remove" );
$left  = get_userdata( $people['cargo'] );
$expect( 200 === $out[0] && ! $row( $out[1], $people['cargo'] ) && $left && [ 'customer' ] === array_values( $left->roles ) && ! WP_Session_Tokens::get_instance( $left->ID )->verify( $token ), 'Çıkarılan kişinin hesabı ya da oturumu yanlış kaldı.', $out );
$as( $people['cargo'] );
$expect( ! StoreAppTeam::may_enter() && 403 === $call( 'GET', 'orders' )[0] && 403 === $call( 'GET', 'messages' )[0], 'Çıkarılan kişi hâlâ giriyor.' );

/* ------------------------------------------------------------ Somebody opened an account with that address before */

$early = wp_insert_user( [ 'user_login' => "erken-$tag", 'user_email' => "erken-$tag@example.com", 'user_pass' => 'saldirgan-parola', 'role' => 'customer' ] );
$made[ $early ] = $early;
$as( $owner->ID );
$mails = [];
$call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => "erken-$tag@example.com", 'duty' => 'manager' ] );
$as( $early );
$expect( 1 === count( $mails ) && ! StoreAppTeam::may_enter() && 403 === $call( 'GET', 'orders' )[0], 'Adresi önceden kapan kişi panele girdi.' );
// Changing the account's address does not carry the invitation along.
wp_update_user( [ 'ID' => $early, 'user_email' => "baska-$tag@example.com" ] );
$user = get_userdata( $early );
$choose( $user, get_password_reset_key( $user ) );
$as( $early );
$expect( ! StoreAppTeam::may_enter(), 'Adres değişince davet başka birine geçti.' );
$as( $owner->ID );
$expect( 404 === $call( 'POST', "team/$early/again" )[0], 'Değişen adrese davet gitti.' );
wp_update_user( [ 'ID' => $early, 'user_email' => "erken-$tag@example.com" ] );
$expect( [ 429, 'panel_team_wait' ] === [ ( $soon = $call( 'POST', "team/$early/again" ) )[0], $soon[1]['code'] ], 'Davet üst üste gönderildi.', $soon );
update_user_option( $early, 'codela_duty_asked', [ 'at' => time() - 120, 'email' => "erken-$tag@example.com" ] );
$mails = [];
$expect( 200 === $call( 'POST', "team/$early/again" )[0] && 1 === count( $mails ), 'Davet yeniden gitmedi.' );
$expect( $choose( get_userdata( $early ), $link( $mails[0] ) ), 'İkinci davetin adresi çalışmadı.' );
$as( $early );
$expect( 'manager' === StoreAppTeam::duty() && ! wp_check_password( 'saldirgan-parola', get_userdata( $early )->user_pass, $early ), 'Eski parola yaşıyor ya da görev başlamadı.' );
$as( $owner->ID );
$call( 'POST', "team/$early/remove" );
$expect( [ 'customer' ] === array_values( get_userdata( $early )->roles ), 'Müşteri hesabı bozuldu.' );

// A letter that does not leave takes the account with it.
$works = false;
$fail  = $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => "gitmedi-$tag@example.com", 'duty' => 'cargo' ] );
$expect( [ 500, 'panel_team_mail' ] === [ $fail[0], $fail[1]['code'] ] && ! $found( "gitmedi-$tag@example.com" ), 'Gitmeyen davetin hesabı kaldı.', $fail );
$works = true;
add_filter( 'codela_store_app_team', '__return_false' );
$expect( [ 403, 'soon' ] === [ $call( 'POST', 'team', [ 'name' => 'Deneme', 'email' => "deneme-$tag@example.com", 'duty' => 'cargo' ] )[0], StoreApp::boot_data()['team'] ] && 200 === $call( 'GET', 'team' )[0] && ! $found( "deneme-$tag@example.com" ), 'Deneme mağazasında davet gitti.' );
remove_filter( 'codela_store_app_team', '__return_false' );
// The role holds nothing, whatever another plugin gives it.
get_role( StoreAppTeam::ROLE )->add_cap( 'manage_woocommerce' );
StoreAppTeam::keep_role();
$expect( [ 'read' => true ] === array_filter( get_role( StoreAppTeam::ROLE )->capabilities ), 'Ekip rolüne yetki eklenmiş kaldı.' );

require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $made as $user ) { wp_delete_user( $user ); }
foreach ( $orders as $one ) { $one->delete( true ); }
$added->delete( true );
$product->delete( true );
null === $kept ? delete_option( 'codela_settings' ) : update_option( 'codela_settings', $kept );
remove_filter( 'pre_wp_mail', $catch, PHP_INT_MAX );
wp_set_current_user( 0 );
WP_CLI::success( "Ekip kabulü geçti ($checked kontrol, " . count( $doors ) . ' kapı)' );
