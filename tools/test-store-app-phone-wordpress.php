<?php
/**
 * P1-31 acceptance on a real WordPress: news on the owner's phone.
 *   wp eval-file tools/test-store-app-phone-wordpress.php <owner-login>
 *
 * Plays the phone itself: it makes a key, takes what the store sends to the push service, checks the
 * store's signature and opens the notice with code of its own. Nothing leaves this machine.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppPhone;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Telefona bildirim kabulü: ' . $message . ( null === $seen ? '' : ' — ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$settings = get_option( 'codela_settings' );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $settings );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
delete_user_meta( $owner->ID, '_codela_panel_phones' );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$b64  = static fn( string $raw ): string => rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
$raw  = static fn( string $text ): string => (string) base64_decode( strtr( $text, '-_', '+/' ) );
$pem  = static fn( string $point ): string => "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $point ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
$self = static function ( string $name, ...$with ) { $method = new ReflectionMethod( StoreAppPhone::class, $name ); $method->setAccessible( true ); return $method->invoke( null, ...$with ); };

// The example of RFC 8291, letter by letter.
$point  = 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8';
$sample = openssl_pkey_new( [ 'ec' => [ 'curve_name' => 'prime256v1', 'd' => $raw( 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw' ), 'x' => substr( $raw( $point ), 1, 32 ), 'y' => substr( $raw( $point ), 33 ) ] ] );
$sealed = $self( 'seal', 'When I grow up, I want to be a watermelon', $raw( 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4' ), $raw( 'BTBZMqHH6r4Tts7J_aSIgg' ), [ $sample, $raw( $point ) ], $raw( 'DGv6ra1nlYgDCS1FRnbzlw' ) );
$expect( 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN' === $b64( $sealed ), 'Şifreleme standarda uymuyor.' );

// A phone, and the push service that answers for it.
$phone = static function ( string $host = 'web.push.apple.com' ) use ( $b64 ): array {
	$key = openssl_pkey_new( [ 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ] );
	$ec  = openssl_pkey_get_details( $key )['ec'];
	return [ 'own' => $key, 'send' => [ 'endpoint' => "https://$host/" . wp_generate_password( 40, false ), 'key' => $b64( "\x04" . str_pad( $ec['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $ec['y'], 32, "\0", STR_PAD_LEFT ) ), 'auth' => $b64( random_bytes( 16 ) ), 'name' => 'iphone' ] ];
};
$sent   = [];
$answer = 201;
add_filter( 'pre_http_request', static function ( $done, $with, $url ) use ( &$sent, &$answer ) {
	if ( ! preg_match( '#^https://(web\.push\.apple|fcm\.googleapis)\.com/#', $url ) ) { return $done; }
	$sent[] = [ 'url' => $url ] + $with;
	return is_wp_error( $answer ) ? $answer : [ 'headers' => [], 'body' => '', 'response' => [ 'code' => $answer, 'message' => '' ], 'cookies' => [], 'filename' => null ];
}, PHP_INT_MAX, 3 );
$read = static function ( array $phone, array $one ) use ( $raw, $pem ): array {
	$body = $one['body'];
	$salt = substr( $body, 0, 16 );
	$from = substr( $body, 21, 65 );
	$safe = substr( $body, 86 );
	$ikm  = hash_hkdf( 'sha256', openssl_pkey_derive( $pem( $from ), $phone['own'], 32 ), 32, "WebPush: info\0" . $raw( $phone['send']['key'] ) . $from, $raw( $phone['send']['auth'] ) );
	$text = openssl_decrypt( substr( $safe, 0, -16 ), 'aes-128-gcm', hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt ), OPENSSL_RAW_DATA, hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt ), substr( $safe, -16 ) );
	return (array) json_decode( rtrim( (string) $text, "\x02" ), true );
};

// Only a real push service is accepted, with a real key.
$mine = $phone();
foreach ( [ [ 'endpoint' => 'http://web.push.apple.com/x' ], [ 'endpoint' => 'https://127.0.0.1/x' ], [ 'endpoint' => 'https://web.push.apple.com.kotu.com/x' ], [ 'endpoint' => 'https://web.push.apple.com:8443/x' ], [ 'endpoint' => 'https://a@web.push.apple.com/x' ], [ 'endpoint' => '' ], [ 'key' => $b64( "\x04" . str_repeat( 'a', 64 ) ) ], [ 'key' => 'x' ], [ 'auth' => 'x' ] ] as $wrong ) {
	$expect( 400 === $call( 'POST', 'phones', $wrong + $mine['send'] )[0], 'Uydurma adres ya da anahtar kabul edildi.', $wrong );
}
$expect( [] === $sent && [] === $call( 'GET', 'phones' )[1]['phones'], 'Reddedilen telefon yazıldı.' );
[ $status, $added ] = $call( 'POST', 'phones', $mine['send'] );
$expect( 200 === $status && 1 === count( $added['phones'] ) && ! isset( $added['phones'][0]['endpoint'], $added['phones'][0]['auth'] ), 'Telefon eklenmedi ya da adresi geri verildi.', $added );
$expect( 1 === count( $call( 'POST', 'phones', $mine['send'] )[1]['phones'] ), 'Aynı telefon iki kez yazıldı.' );

// The first notice: signed by the store, for this service, readable by the phone alone.
$expect( 200 === $call( 'POST', 'phones/test' )[0] && 1 === count( $sent ), 'Deneme bildirimi gitmedi.' );
$expect( 'Bildirimler açık' === $read( $mine, $sent[0] )['title'], 'Telefon bildirimi açamadı.' );
preg_match( '/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/', $sent[0]['headers']['Authorization'], $pass );
$claim = json_decode( $raw( $pass[2] ), true );
$sign  = $raw( $pass[3] );
$whole = static fn( string $n ): string => ( $n = ltrim( $n, "\0" ) ) && ord( $n[0] ) > 127 ? "\0" . $n : $n;
$der   = chr( 2 ) . chr( strlen( $whole( substr( $sign, 0, 32 ) ) ) ) . $whole( substr( $sign, 0, 32 ) ) . chr( 2 ) . chr( strlen( $whole( substr( $sign, 32 ) ) ) ) . $whole( substr( $sign, 32 ) );
$expect( 64 === strlen( $sign ) && 1 === openssl_verify( $pass[1] . '.' . $pass[2], "\x30" . chr( strlen( $der ) ) . $der, $pem( $raw( $pass[4] ) ), OPENSSL_ALGO_SHA256 ), 'Mağazanın imzası doğrulanmadı.' );
$expect( 'https://web.push.apple.com' === $claim['aud'] && $claim['exp'] > time() && $claim['exp'] < time() + DAY_IN_SECONDS && StoreAppPhone::boot_data()['key'] === $pass[4], 'İmzanın içeriği yanlış.', $claim );
$expect( ! str_contains( wp_json_encode( get_option( 'codela_panel_push_keys' ) ), 'PRIVATE' ), 'Mağazanın gizli anahtarı açık duruyor.' );

// An order: once, when it is really one, without the customer's name.
$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Bildirim & deneme', 'regular_price' => '1290', 'status' => 'publish' ] );
$product->save();
$order = static function ( string $status, string $via = 'checkout' ) use ( $product ): WC_Order {
	$one = wc_create_order( [ 'created_via' => $via ] );
	$one->add_product( $product, 1 );
	$one->set_billing_first_name( 'Gizlenecekad' );
	$one->set_billing_email( 'bildirim@example.com' );
	$one->calculate_totals();
	$one->save();
	if ( 'pending' !== $status ) { $one->update_status( $status ); }
	return $one;
};
$sent = [];
$one  = $order( 'pending' );
StoreAppPhone::flush();
$expect( [] === $sent, 'Ödenmemiş sipariş haber verildi.' );
$one->update_status( 'processing' );
$expect( [] === $sent, 'Bildirim müşterinin sayfasını bekletti.' );
StoreAppPhone::flush();
$text = $sent ? $read( $mine, $sent[0] ) : [];
$expect( 1 === count( $sent ) && str_starts_with( $text['title'], 'Yeni sipariş · ' ) && str_contains( $text['title'], '1.290' ) && 'Bildirim & deneme' === $text['body'] && StoreApp::url( 'siparisler/' . $one->get_id() ) === $text['url'], 'Sipariş bildirimi yanlış.', $text );
$expect( ! str_contains( wp_json_encode( $text ), 'Gizlenecekad' ), 'Kilit ekranında müşterinin adı var.' );
$one->update_status( 'completed' );
StoreAppPhone::flush();
$expect( 1 === count( $sent ), 'Aynı sipariş ikinci kez haber verildi.' );
$two = $order( 'on-hold' );
StoreAppPhone::flush();
$expect( 2 === count( $sent ) && str_contains( $read( $mine, $sent[1] )['body'], 'Ödeme bekleniyor' ), 'Havaleli sipariş haber verilmedi.' );
do_action( 'codela_store_app_news', 'transfer', $two->get_id() );
do_action( 'codela_store_app_news', 'transfer', $two->get_id() );
do_action( 'codela_store_app_news', 'baska', $two->get_id() );
StoreAppPhone::flush();
$expect( 3 === count( $sent ) && str_starts_with( $read( $mine, $sent[2] )['title'], 'Havale bildirildi' ), 'Havale bildirimi yanlış.' );
$three = $order( 'processing', 'admin' );
StoreAppPhone::flush();
$expect( 3 === count( $sent ), 'Mağaza sahibinin kendi girdiği sipariş haber verildi.' );

// A busy service is tried once more; a phone that is gone is forgotten; one that keeps refusing too.
$answer = 503;
do_action( 'codela_store_app_news', 'order', $one->get_id() );
StoreAppPhone::flush();
$waits = as_get_scheduled_actions( [ 'hook' => 'codela_panel_push', 'status' => 'pending' ], 'ids' );
$expect( 1 === count( $waits ) && 1 === count( $call( 'GET', 'phones' )[1]['phones'] ), 'Meşgul servis için yeniden deneme kurulmadı.' );
as_unschedule_all_actions( 'codela_panel_push' );
$answer = 403;
for ( $n = 0; $n < 4; $n++ ) { StoreAppPhone::send( 'order', $one->get_id() ); }
$answer = 201;
StoreAppPhone::send( 'order', $one->get_id() );
$answer = 403;
for ( $n = 0; $n < 4; $n++ ) { StoreAppPhone::send( 'order', $one->get_id() ); }
$expect( 1 === count( $call( 'GET', 'phones' )[1]['phones'] ), 'Arada ulaşılan telefon silindi.' );
StoreAppPhone::send( 'order', $one->get_id() );
$expect( [] === $call( 'GET', 'phones' )[1]['phones'], 'Hep reddeden telefon duruyor.' );
$call( 'POST', 'phones', $mine['send'] );
$answer = 410;
StoreAppPhone::send( 'order', $one->get_id() );
$expect( [] === $call( 'GET', 'phones' )[1]['phones'], 'Bildirimi kapatan telefon duruyor.' );
$answer = 201;

// One phone, one person: whoever signed in last. Six phones at most. The old address goes with the new one.
$second = wp_insert_user( [ 'user_login' => 'bildirim' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'b' . wp_rand() . '@example.com', 'role' => StorePanel::ROLE ] );
$call( 'POST', 'phones', $mine['send'] );
wp_set_current_user( $second );
$call( 'POST', 'phones', $mine['send'] );
wp_set_current_user( $owner->ID );
$expect( [] === $call( 'GET', 'phones' )[1]['phones'], 'Telefon önceki kişiye de haber veriyor.' );
wp_set_current_user( $second );
$expect( 1 === count( $call( 'GET', 'phones' )[1]['phones'] ), 'Telefon yeni kişiye yazılmadı.' );
$sent = [];
( new WP_User( $second ) )->set_role( 'customer' );
StoreAppPhone::send( 'order', $one->get_id() );
$expect( [] === $sent, 'Yetkisi alınan kişiye haber gitti.' );
( new WP_User( $second ) )->set_role( StorePanel::ROLE );
wp_set_password( wp_generate_password(), $second );
$expect( '' === get_user_meta( $second, '_codela_panel_phones', true ), 'Şifre değişince telefon susmadı.' );
wp_set_current_user( $owner->ID );
for ( $n = 0; $n < 8; $n++ ) { $last = $call( 'POST', 'phones', $phone( 'fcm.googleapis.com' )['send'] )[1]; }
$expect( 6 === count( $last['phones'] ), 'Telefon sayısı sınırsız.' );
$swap = $call( 'POST', 'phones', $mine['send'] + [ 'old' => $last['id'] ] )[1];
$expect( 6 === count( $swap['phones'] ) && ! in_array( $last['id'], array_column( $swap['phones'], 'id' ), true ), 'Adresi değişen telefon iki kez duruyor.' );
$left = $call( 'POST', 'phones/' . $swap['id'] . '/remove' )[1]['phones'];
$expect( 5 === count( $left ) && ! in_array( $swap['id'], array_column( $left, 'id' ), true ), 'Telefon kapanmadı.' );

add_filter( 'codela_store_app_phones', '__return_false' );
$expect( null === StoreAppPhone::boot_data() && 409 === $call( 'POST', 'phones', $mine['send'] )[0], 'Kapalı mağazada telefon eklendi.' );
remove_filter( 'codela_store_app_phones', '__return_false' );

foreach ( [ $one, $two, $three ] as $each ) { $each->delete( true ); }
$product->delete( true );
wp_delete_user( $second );
delete_user_meta( $owner->ID, '_codela_panel_phones' );
as_unschedule_all_actions( 'codela_panel_push' );
update_option( 'codela_settings', $settings );
WP_CLI::success( "Telefona bildirim kabulü geçti ($checked kontrol)." );
