<?php
/**
 * Codela Merkez kabulü: kim neyi görür, ekip ne yazar, destek konuşması nasıl yürür.
 *
 * wp eval-file tools/test-merkez-wordpress.php <yönetici kullanıcı adı>
 * Modül özel modül klasöründen okunuyorsa `codela_module_roots` süzgeci gerekir. Yalnız deneme sitesinde çalıştırın.
 */
use Codela\Merkez\Care;
use Codela\Merkez\Plugin;
use Codela\Merkez\Photos;
use Codela\Merkez\Talks;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

$expect = static function ( bool $ok, string $text ): void {
	if ( ! $ok ) { WP_CLI::error( 'Codela Merkez kabulü: ' . $text ); }
};
$admin = get_user_by( 'login', $args[0] ?? '' );
$expect( $admin && user_can( $admin, 'manage_options' ), 'Yönetici hesabı bulunamadı.' );
$expect( class_exists( Plugin::class ), 'Codela Merkez eklentisi kapalı; önce açın.' );
$expect( str_contains( Plugin::url( 'destek' ), '/merkez/destek/' ) && ! is_subclass_of( Plugin::class, 'Codela\Core\ModuleBase' ), 'Merkez hâlâ Codela’nın modülü.' );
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

// Fotoğraf: yeniden çizilir, mühürlü durur, yalnız konuşmanın iki tarafı görür, konuşmayla silinir.
$picture = wp_tempnam( 'foto' );
$drawn   = imagecreatetruecolor( 2400, 600 );
imagefill( $drawn, 0, 0, imagecolorallocate( $drawn, 200, 80, 40 ) );
imagejpeg( $drawn, $picture );
file_put_contents( $picture, "GizliKonumBilgisi<?php echo 1;", FILE_APPEND );
$fake = wp_tempnam( 'sahte' );
file_put_contents( $fake, '<?php echo 1;' );
$as( $owner->ID );
$expect( 400 === $call( 'POST', $say . '/photo' )[0] && is_wp_error( Photos::keep( $fake ) ) && is_wp_error( Photos::keep( '/etc/passwd' ) ), 'Fotoğraf olmayan dosya alındı.' );
$name  = Photos::keep( $picture );
$file  = wp_upload_dir()['basedir'] . '/codela-merkez-photos/' . $name;
$clean = Photos::read( $name );
$expect( preg_match( '/^[a-f0-9]{40}$/', $name ) && str_starts_with( (string) file_get_contents( $file ), 'enc:v2:' ) && 1600 === getimagesizefromstring( $clean )[0] && ! str_contains( $clean, 'GizliKonum' ), 'Fotoğraf açık duruyor, küçülmedi ya da eki temizlenmedi.' );
$mails = [];
Talks::say( get_post( $talk['id'] ), '', $name );
Talks::say( get_post( $talk['id'] ), '', Photos::keep( $picture ) );
$expect( 1 >= count( $mails ), 'Arka arkaya fotoğrafta her biri için e-posta gitti.' );
$seen = $call( 'GET', $say )[1];
$expect( $name === $seen['messages'][ count( $seen['messages'] ) - 2 ]['photo'] && $seen['photo'], 'Fotoğraf konuşmada yok.' );
$give = static function ( string $path ) { ob_start(); $done = @Photos::send( $path ); return [ $done, ob_get_clean() ]; }; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Headers cannot be sent from the console.
$expect( [ true, $clean ] === $give( 'foto/' . $talk['id'] . '/' . $name . '/' ), 'Sahibi fotoğrafı göremedi.' );
$as( $admin->ID );
$expect( [ true, $clean ] === $give( 'foto/' . $talk['id'] . '/' . $name . '/' ), 'Ekip fotoğrafı göremedi.' );
foreach ( [ $other, 0 ] as $who ) {
	$as( $who );
	$expect( [ true, '' ] === $give( 'foto/' . $talk['id'] . '/' . $name . '/' ) && in_array( $call( 'POST', $say . '/photo' )[0], [ 401, 404 ], true ), 'Başkası fotoğrafı gördü ya da gönderdi.' );
}
$as( $owner->ID );
$expect( [ false, '' ] === $give( 'foto/' . $talk['id'] . '/../../wp-config.php' ) && [ true, '' ] === $give( 'foto/' . $talk['id'] . '/' . str_repeat( 'a', 40 ) ), 'Adresle oynayınca başka dosya açıldı.' );
unlink( $picture );
unlink( $fake );

// Giriş izni yalnız sahibinindir; kapatma isteği denemede çalışır, kendi hostingindeki mağazada konuşularak olur.
$own = [ [ 'POST', $path . '/access', [ 'on' => true ] ], [ 'POST', $path . '/rest', [ 'on' => true ] ] ];
$mine = [ [ 'GET', 'notices' ], [ 'POST', 'notices', [ 'at' => 1 ] ], [ 'POST', 'me', [ 'letters' => true ] ] ];
$as( 0 );
foreach ( [ ...$own, ...$mine ] as $route ) { $expect( 401 === $call( ...$route )[0], 'Ziyaretçiye açık: ' . $route[1] ); }
foreach ( [ $other, $admin->ID ] as $who ) {
	$as( $who );
	foreach ( $own as $route ) { $expect( 404 === $call( ...$route )[0], 'Sahibinden başkası karar verdi: ' . $route[1] ); }
}
$as( $owner->ID );
$expect( $call( ...$own[0] )[1]['access'] > time() + 6 * DAY_IN_SECONDS && 0 === $call( 'POST', $path . '/access', [ 'on' => false ] )[1]['access'], 'Giriş izni açılıp kapanmadı.' );
$expect( 404 === $call( ...$own[1] )[0], 'Kendi hostingindeki mağaza buradan kapandı.' );

// Bildirimler: yenileme ve cevap görünür, bakınca eskir; başkasının listesinde yoktur.
$as( $admin->ID );
$call( 'POST', $say, [ 'text' => 'Tamamdır.' ] );
$as( $owner->ID );
$news = $call( 'GET', 'notices' )[1];
$expect( [] === array_diff( [ 'renew', 'talk' ], array_column( $news['rows'], 'kind' ) ) && 2 === $call( 'GET', 'home' )[1]['fresh'], 'Bildirimler eksik.' );
$expect( 0 === $call( 'POST', 'notices', [ 'at' => time() + DAY_IN_SECONDS ] )[1]['fresh'] && get_user_meta( $owner->ID, '_cdl_merkez_seen', true ) <= time(), 'Bakılan bildirim yeni kaldı ya da gelecek de okundu sayıldı.' );
$as( $other );
$expect( [] === $call( 'GET', 'notices' )[1]['rows'], 'Başka müşteri bildirimleri gördü.' );

// Yenileme e-postası: 30 ve 7 gün kala birer kez, istemeyene hiç, gece hiç.
$hour = 12;
add_filter( 'pre_option_timezone_string', '__return_empty_string', PHP_INT_MAX );
add_filter( 'pre_option_gmt_offset', $zone = static function () use ( &$hour ) { return (string) ( $hour - (int) gmdate( 'G' ) ); }, PHP_INT_MAX );
$renew = static function ( int $days ) use ( $call, $path, $as, $admin ): void { $as( $admin->ID ); $call( 'POST', $path, [ 'hosting' => [ 'renew' => wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS ) ] ] ); $as( 0 ); };
$sent  = static function () use ( &$mails, $shop ): array { $mails = []; Care::letters(); return array_values( array_filter( $mails, static fn( $mail ) => $mail['to'] === $shop['email'] ) ); };
foreach ( [ 45 => 0, 30 => 1, 29 => 1, 7 => 1, -3 => 0 ] as $days => $many ) {
	$renew( $days );
	$expect( $many === count( $sent() ) && [] === $sent(), $days . ' gün kala yanlış sayıda e-posta gitti.' );
}
$renew( 6 );
$hour = 3;
$expect( [] === $sent(), 'Gece e-posta gitti.' );
$hour = 12;
$as( $owner->ID );
$expect( false === $call( 'POST', 'me', [ 'letters' => false ] )[1]['letters'] && [] === $sent(), 'İstemeyene e-posta gitti.' );
$expect( true === $call( 'POST', 'me', [ 'letters' => true ] )[1]['letters'], 'Hatırlatma yeniden açılmadı.' );
$letter = $sent()[0]['message'] ?? '';
$expect( str_contains( $letter, '6 gün sonra' ) && str_contains( $letter, 'Örnek Firma' ) && str_contains( $letter, '1.250,50' ), 'E-posta eksik: ' . $letter );
remove_filter( 'pre_option_timezone_string', '__return_empty_string', PHP_INT_MAX );
remove_filter( 'pre_option_gmt_offset', $zone, PHP_INT_MAX );

// Saatlik kontrol: açılmayan mağaza haber olur, çalışma süresi bir günlük ölçümden sonra görünür.
$answer = 200;
add_filter( 'pre_http_request', static function () use ( &$answer ) { return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => $answer, 'message' => '' ], 'cookies' => [], 'filename' => null ]; } );
$as( $admin->ID );
$call( 'POST', $path, [ 'stage' => 'open' ] );
Care::watch();
$expect( null === $call( 'GET', $path )[1]['uptime'] && [ 1, 1 ] === get_post_meta( $made['id'], '_cdl_shop_days', true )[ wp_date( 'Y-m-d' ) ], 'Bir kontrol günlük süre sayıldı.' );
$answer = 500;
Care::watch();
$as( $owner->ID );
$expect( in_array( 'down', array_column( $call( 'GET', 'notices' )[1]['rows'], 'kind' ), true ), 'Açılmayan mağaza haber verilmedi.' );
update_post_meta( $made['id'], '_cdl_shop_days', [ wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) => [ 24, 24 ] ] + (array) get_post_meta( $made['id'], '_cdl_shop_days', true ) );
$expect( [ 'share' => 96.15, 'days' => 2 ] === $call( 'GET', $path )[1]['uptime'], 'Çalışma süresi yanlış: ' . wp_json_encode( $call( 'GET', $path )[1]['uptime'] ) );

// Kişinin bilgileri: yalnız kendisininki, kod çalıştırmadan; WordPress'in dışa aktarma ve silme araçlarında da.
ob_start();
@Care::send_file(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The console has already written; headers cannot be sent here.
$file = ob_get_clean();
$expect( str_contains( $file, 'Deneme Kişi' ) && str_contains( $file, 'Yine oldu' ) && str_contains( $file, 'Örnek Firma' ) && ! str_contains( $file, '<b>x</b>' ), 'Bilgi dosyası eksik ya da kod taşıyor.' );
$as( $other );
ob_start();
@Care::send_file(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
$expect( ! str_contains( ob_get_clean(), 'Deneme Kişi' ), 'Başkasının bilgisi indirildi.' );
$parts = apply_filters( 'wp_privacy_personal_data_exporters', [] )['codela-merkez']['callback']( $shop['email'] );
$expect( 3 === count( $parts['data'] ) && $parts['done'], 'WordPress dışa aktarması eksik.' );
$gone = apply_filters( 'wp_privacy_personal_data_erasers', [] )['codela-merkez']['callback']( $shop['email'] );
$expect( ! is_file( $file ), 'Silinen konuşmanın fotoğrafı duruyor.' );
$expect( $gone['items_removed'] && $gone['items_retained'] && null === get_post( $talk['id'] ) && get_post( $made['id'] ), 'Silme isteği konuşmayı bıraktı ya da mağaza kaydını sildi.' );

// Hizmet veren müşteri deneme açmaz, teklif ister; tür kişide değil, açılan site kaydında durur.
$trials = get_option( 'codela_merkez_trials' );
$terms  = get_option( 'codela_merkez_terms' );
$as( 0 );
$expect( 401 === $call( 'POST', 'ask', [ 'name' => 'Ada Mimarlık' ] )[0], 'Üye olmayan teklif istedi.' );
update_option( 'codela_merkez_trials', [ 'who' => 'team' ] + (array) $trials );
$as( $other );
$expect( 409 === $call( 'POST', 'ask', [ 'name' => 'Ada Mimarlık' ] )[0], 'Üyelere kapalıyken teklif istendi.' );
$pages = array_map( static fn( $name ) => wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $name, 'post_content' => 'metin' ] ), [ 'member' => 'Sözleşme', 'notice' => 'Aydınlatma' ] );
update_option( 'codela_merkez_terms', $pages );
update_option( 'codela_merkez_trials', [ 'who' => 'members', 'samples' => [ 'ev' => 'ready' ] ] + (array) $trials );
$expect( 400 === $call( 'POST', 'ask', [ 'name' => '  ' ] )[0], 'Adsız teklif istendi.' );
$before = count( $mails );
[ $status, $wish ] = $call( 'POST', 'ask', [ 'name' => 'Ada & Mimarlık' ] );
$expect( 201 === $status && 'Ada & Mimarlık' === $wish['name'] && true === $wish['service'] && 'building' === $wish['stage'] && null === $wish['trial'], 'Teklif isteği kaydedilmedi.' );
$expect( $before + 1 === count( $mails ) && end( $mails )['to'] === get_option( 'admin_email' ) && ! str_contains( end( $mails )['message'], 'Mimarlık' ), 'Ekibe haber gitmedi ya da isteğin kendisi yazıldı.' );
$expect( 409 === $call( 'POST', 'ask', [ 'name' => 'İkinci' ] )[0] && 1 === count( $call( 'GET', 'home' )[1]['shops'] ), 'İki kez dokununca iki kayıt açıldı.' );
$expect( '' !== \Codela\Merkez\Terms::accepted( $other ), 'Sözleşme kabulü saklanmadı.' );
$expect( 403 === $call( 'POST', 'shops/' . $wish['id'], [ 'service' => false ] )[0], 'Üye site türünü değiştirdi.' );
$as( $owner->ID );
$expect( 404 === $call( 'POST', 'shops/' . $wish['id'] . '/drop' )[0] && false === $call( 'GET', $path )[1]['service'], 'Başkasının isteği geri alındı ya da mağaza hizmet sitesi sayıldı.' );
$as( $admin->ID );
$expect( str_contains( wp_json_encode( $call( 'GET', 'talks' )[1], JSON_UNESCAPED_UNICODE ), 'Hizmet veren bir site istiyorum' ), 'İstek ekibin listesinde yok.' );
$expect( true === $call( 'POST', 'shops/' . $wish['id'], [ 'name' => 'Ada' ] )[1]['service'] && false === $call( 'POST', 'shops/' . $wish['id'], [ 'service' => false ] )[1]['service'] && true === $call( 'POST', 'shops/' . $wish['id'], [ 'service' => true ] )[1]['service'], 'Ekip türü düzeltemedi ya da başka alan türü sildi.' );
$as( $other );
$expect( 200 === $call( 'POST', 'shops/' . $wish['id'] . '/drop' )[0] && true === $call( 'GET', 'home' )[1]['open'], 'İstek geri alınmadı; üye yeniden seçemiyor.' );
[ , $wish2 ] = $call( 'POST', 'ask', [ 'name' => 'Ada' ] );
$as( $admin->ID );
$call( 'POST', 'shops/' . $wish2['id'], [ 'address' => 'ada-' . $tag . '.com' ] );
$as( $other );
$expect( 404 === $call( 'POST', 'shops/' . $wish2['id'] . '/drop' )[0], 'Kurulan site müşteri tarafından silindi.' );
foreach ( [ ...$pages, $wish['id'], $wish2['id'], ...get_posts( [ 'post_type' => Talks::TYPE, 'author' => $other, 'fields' => 'ids', 'numberposts' => -1 ] ) ] as $id ) { wp_delete_post( $id, true ); }
foreach ( [ 'codela_merkez_trials' => $trials, 'codela_merkez_terms' => $terms ] as $name => $value ) { false === $value ? delete_option( $name ) : update_option( $name, $value ); }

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
WP_CLI::success( 'Codela Merkez: mağaza kaydı, üyelik, yetki, destek konuşması ve fotoğrafı, bildirim, hatırlatma ve kişisel bilgiler doğru.' );
