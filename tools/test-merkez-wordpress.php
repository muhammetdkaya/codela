<?php
/**
 * Codela Merkez kabulü: kim neyi görür, ekip ne yazar, destek konuşması nasıl yürür.
 *
 * wp eval-file tools/test-merkez-wordpress.php <yönetici kullanıcı adı>
 * Modül özel modül klasöründen okunuyorsa `codela_module_roots` süzgeci gerekir. Yalnız deneme sitesinde çalıştırın.
 */
use Codela\Core\ModuleRegistry;
use Codela\Modules\Merkez\Module;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

$expect = static function ( bool $ok, string $text ): void {
	if ( ! $ok ) { WP_CLI::error( 'Codela Merkez kabulü: ' . $text ); }
};
$admin = get_user_by( 'login', $args[0] ?? '' );
$expect( $admin && user_can( $admin, 'manage_options' ), 'Yönetici hesabı bulunamadı.' );
$expect( null !== ModuleRegistry::instance()->get( 'merkez' ), 'Modül tanınmıyor.' );
$expect( class_exists( Module::class ), 'Modül kapalı; önce açın.' );
$mails = [];
add_filter( 'pre_wp_mail', static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; }, 10, 2 );
$call = static function ( string $method, string $path, array $body = [] ): array {
	$request = new WP_REST_Request( $method, '/codela/v1/merkez/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$as = static fn( int $id ) => wp_set_current_user( $id );
$tag = strtolower( wp_generate_password( 6, false ) );

// Ekip mağazayı ve müşterinin üyeliğini açar; üyelik ancak adı da yazılınca açılır.
$as( $admin->ID );
$shop = [ 'name' => 'Deneme & Mağaza', 'address' => 'https://www.Deneme-' . $tag . '.com/urunler?x=1', 'stage' => 'building', 'email' => $tag . '@example.com' ];
$expect( 409 === $call( 'POST', 'shops', $shop )[0] && ! get_user_by( 'email', $shop['email'] ), 'Sormadan üyelik açıldı.' );
$expect( 400 === $call( 'POST', 'shops', $shop + [ 'open' => true ] )[0], 'Adsız üyelik açıldı.' );
foreach ( [ [ 'address' => 'adres değil' ], [ 'email' => 'x' ], [ 'name' => ' ' ], [ 'hosting' => [ 'renew' => '2027-02-31' ] ], [ 'hosting' => [ 'cost' => 'abc' ] ], [ 'domain' => [ 'account' => 'javascript:alert(1)' ] ] ] as $wrong ) {
	$expect( 400 === $call( 'POST', 'shops', $wrong + $shop + [ 'open' => true, 'person' => 'Deneme Kişi' ] )[0], 'Hatalı kayıt açıldı: ' . wp_json_encode( $wrong ) );
}
[ $status, $made ] = $call( 'POST', 'shops', $shop + [ 'open' => true, 'person' => 'Deneme Kişi', 'hosting' => [ 'firm' => 'Örnek Firma', 'plan' => 'Küçük', 'renew' => wp_date( 'Y-m-d', time() + 12 * DAY_IN_SECONDS ), 'cost' => '1.250,50' ] ] );
$owner = get_user_by( 'email', $shop['email'] );
$expect( 201 === $status && 'Deneme & Mağaza' === $made['name'] && 'deneme-' . $tag . '.com' === $made['address'], 'Mağaza eklenmedi.' );
$expect( $owner && [ 'customer' ] === array_values( $owner->roles ) && 'Deneme Kişi' === $made['owner']['name'], 'Müşteri üyeliği yanlış.' );
$expect( '1250.5' === (string) (float) $made['hosting']['cost'] && [ 'what' => 'hosting', 'days' => 12 ] === $made['renew'], 'Hosting bilgisi yanlış.' );
$path = 'shops/' . $made['id'];
$expect( 200 === $call( 'POST', $path, [ 'domain' => [ 'holder' => 'Deneme Kişi' ] ] )[0] && 'Küçük' === $call( 'GET', $path )[1]['hosting']['plan'], 'Alan adı kaydı hostingi değiştirdi.' );

// Ziyaretçi ve başka müşteri hiçbir şey göremez; mağazanın sahibi görür ama değiştiremez.
$other = wp_create_user( 'baska-' . $tag, wp_generate_password(), 'baska-' . $tag . '@example.com' );
$as( $owner->ID );
[ , $home ] = $call( 'GET', 'home' );
$expect( $made['id'] === ( $home['shop']['id'] ?? 0 ) && 1 === count( $home['shops'] ), 'Müşteri kendi mağazasını görmüyor.' );
[ $status, $talk ] = $call( 'POST', 'talks', [ 'text' => "Kargo görünmüyor\nBakar mısınız? <b>x</b>", 'topic' => 'olmayan', 'shop' => $made['id'] ] );
$expect( 201 === $status && 'Kargo görünmüyor' === $talk['title'] && 'other' === $talk['topic'] && $admin && end( $mails )['to'] === get_option( 'admin_email' ), 'Destek isteği açılmadı.' );
$expect( ! str_contains( end( $mails )['message'], 'Kargo' ), 'Mesajın kendisi e-postaya yazıldı.' );
$expect( 429 === $call( 'POST', 'talks', [ 'text' => 'Bir daha' ] )[0], 'Arka arkaya istek açıldı.' );
$say    = 'talks/' . $talk['id'];
$routes = [ [ 'GET', 'home' ], [ 'GET', $path ], [ 'POST', $path . '/check' ], [ 'GET', 'talks' ], [ 'GET', $say ], [ 'POST', $say, [ 'text' => 'x' ] ], [ 'POST', $say . '/close' ], [ 'POST', 'talks', [ 'text' => 'x' ] ] ];
$team   = [ [ 'POST', 'shops', $shop ], [ 'POST', $path, [ 'name' => 'Çalındı' ] ], [ 'POST', $path . '/remove' ] ];
foreach ( $team as $route ) { $expect( 403 === $call( ...$route )[0], 'Müşteri ekip işini yapabildi: ' . $route[1] ); }
$as( 0 );
foreach ( [ ...$routes, ...$team ] as $route ) { $expect( 401 === $call( ...$route )[0], 'Ziyaretçiye açık: ' . $route[1] ); }
$as( $other );
foreach ( $team as $route ) { $expect( 403 === $call( ...$route )[0], 'Başka müşteri ekip işini yapabildi: ' . $route[1] ); }
foreach ( [ [ 'GET', $path ], [ 'POST', $path . '/check' ], [ 'GET', $say ], [ 'POST', $say, [ 'text' => 'x' ] ], [ 'POST', $say . '/close' ], [ 'POST', 'talks', [ 'text' => 'x', 'shop' => $made['id'] ] ] ] as $route ) {
	$expect( 404 === $call( ...$route )[0], 'Başka müşteriye açık: ' . $route[0] . ' ' . $route[1] );
}
$expect( [] === $call( 'GET', 'home' )[1]['shops'] && [] === $call( 'GET', 'talks' )[1]['rows'], 'Başka müşterinin listesinde kayıt var.' );
$expect( 'Deneme & Mağaza' === get_post( $made['id'] )->post_title, 'Yetkisiz istek mağazayı değiştirdi.' );

// Konuşma: cevap müşteriye yeni görünür, okuyunca eskir; çözülen konu yazınca yeniden açılır.
$as( $admin->ID );
$expect( 1 <= $call( 'GET', 'home' )[1]['talks'], 'Ekip bekleyen mesajı görmüyor.' );
$expect( 200 === $call( 'POST', $say, [ 'text' => 'Düzelttik.' ] )[0] && end( $mails )['to'] === $shop['email'], 'Cevap gitmedi.' );
$expect( 400 === $call( 'POST', $say, [ 'text' => '  ' ] )[0], 'Boş cevap gitti.' );
$as( $owner->ID );
$expect( 1 === $call( 'GET', 'home' )[1]['talks'] && 1 === count( $call( 'GET', $path )[1]['talks'] ), 'Yeni cevap görünmüyor.' );
$read = $call( 'GET', $say )[1];
$expect( [ true, false ] === array_column( $read['messages'], 'mine' ) && 0 === $call( 'GET', 'home' )[1]['talks'], 'Okunan cevap yeni kaldı.' );
$expect( $call( 'POST', $say . '/close' )[1]['closed'] && [] === $call( 'GET', 'talks' )[1]['rows'] && 1 === count( $call( 'GET', 'talks', [ 'filter' => 'closed' ] )[1]['rows'] ), 'Konu kapanmadı.' );
$expect( false === $call( 'POST', $say, [ 'text' => 'Yine oldu' ] )[1]['closed'], 'Yazınca konu yeniden açılmadı.' );

// Kayıtlar sitenin geri kalanından okunamaz.
$as( 0 );
$expect( ! get_post_type_object( 'cdl_shop' )->public && ! get_post_type_object( 'cdl_shop_talk' )->show_in_rest && [] === get_posts( [ 's' => 'Deneme & Mağaza', 'post_type' => 'any' ] ), 'Kayıtlar siteye açık.' );

$as( $admin->ID );
$expect( true === $call( 'POST', $path . '/remove' )[1]['removed'] && 404 === $call( 'GET', $path )[0], 'Mağaza listeden silinmedi.' );
wp_delete_post( $made['id'], true );
wp_delete_post( $talk['id'], true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $owner->ID );
wp_delete_user( $other );
WP_CLI::success( 'Codela Merkez: mağaza kaydı, üyelik, yetki ve destek konuşması doğru.' );
