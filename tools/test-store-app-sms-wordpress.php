<?php
/**
 * P1-48 acceptance on a real WordPress: SMS through the shop's own Netgsm account.
 *   wp eval-file tools/test-store-app-sms-wordpress.php <owner-login>
 *
 * Netgsm is imitated (tools/fake-netgsm.php); nothing leaves the site.
 */
use Codela\Includes\StoreApp;
use Codela\Modules\Sms\Netgsm;
use Codela\Includes\StorePanel;
use Codela\Modules\Notifications\Module as Notices;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
require_once __DIR__ . '/fake-netgsm.php';
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'SMS kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_sms_netgsm', 'codela_sms_settings', 'codela_order_notifications_settings', 'timezone_string', 'gmt_offset', 'blogname', 'WPLANG' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', array_values( array_diff( (array) $kept['codela_active_modules'], [ 'sms', 'notifications', 'whatsapp' ] ) ) );
update_option( 'blogname', 'Deneme Dükkânı' );
update_option( 'gmt_offset', 0 );
foreach ( [ 'codela_sms_netgsm', 'codela_sms_settings', 'codela_order_notifications_settings' ] as $name ) { delete_option( $name ); }
foreach ( [ 'codela_sms_left', 'codela_sms_tried' ] as $name ) { delete_transient( $name ); }
Codela\Core\ModuleRegistry::instance()->flush();
foreach ( [ 'Codela\Modules\Notifications\Module' => 'notifications', 'Codela\Modules\Sms\Module' => 'notifications/sms', 'Codela\Modules\CargoTracking\Module' => 'shipping/cargo-tracking' ] as $class => $at ) { if ( ! class_exists( $class ) ) { require_once CODELA_PLUGIN_DIR . "modules/$at/class-module.php"; } }
// The module runs as it does from the first page after it was turned on.
$suite  = codela_suite();
$loaded = new ReflectionProperty( $suite, 'modules' );
$loaded->setAccessible( true );
$before = $loaded->getValue( $suite );
if ( empty( $before['sms'] ) ) { $sms = new Codela\Modules\Sms\Module( $suite ); $sms->init(); $loaded->setValue( $suite, [ 'sms' => $sms ] + $before ); }
if ( ! isset( wc_get_order_statuses()['wc-shipped'] ) ) {
	register_post_status( 'wc-shipped', [ 'label' => 'Kargoda', 'public' => true ] );
	add_filter( 'wc_order_statuses', static fn( $all ) => $all + [ 'wc-shipped' => 'Kargoda' ] );
}
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $set = [] ) { $request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path ); foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); } $response = rest_do_request( $request ); return [ $response->get_status(), $response->get_data() ]; };
add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX );
$n = new Codela_Fake_Netgsm();
add_filter( 'pre_http_request', [ $n, 'answer' ], PHP_INT_MAX, 3 );

/** The clock of the shop is turned until it shows this hour. */
$clock = static function ( int $hour ): void { $off = $hour - (int) gmdate( 'G' ); $off = $off > 14 ? $off - 24 : ( $off < -12 ? $off + 24 : $off ); update_option( 'timezone_string', '' ); update_option( 'gmt_offset', $off ); };
$clock( 13 );
$orders = [];
// Each customer has a phone of their own: the messages module slows down when one number gets several at once.
$base   = wp_rand( 100000, 999000 );
$sell   = static function ( string $status = 'pending', string $phone = '', array $meta = [] ) use ( &$orders, $base ): WC_Order {
	$phone = $phone ?: '0532 1' . ( $base + count( $orders ) );
	$order = wc_create_order( [ 'status' => $status ] );
	$order->set_billing_first_name( 'Ayşe' );
	$order->set_billing_last_name( 'Yılmaz' );
	$order->set_billing_phone( $phone );
	$order->set_total( '1250' );
	foreach ( $meta as $name => $value ) { $order->update_meta_data( $name, $value ); }
	$order->save();
	return $orders[] = $order;
};
$move  = static function ( WC_Order $order, string $status ): void { $order = wc_get_order( $order->get_id() ); $order->set_status( $status ); $order->save(); };
$waits = static function ( WC_Order $order ): array { $out = []; foreach ( _get_cron_array() as $at => $events ) { foreach ( $events['codela_sms_later'] ?? [] as $event ) { if ( $order->get_id() === $event['args'][0] ) { $out[] = [ $at, $event['args'] ]; } } } return $out; };
/** Cron, as far as this order goes; `anyway` also what is meant for later. */
$run   = static function ( WC_Order $order, bool $anyway = false ) use ( $waits ): void { $who = get_current_user_id(); wp_set_current_user( 0 ); foreach ( $waits( $order ) as [ $at, $with ] ) { if ( $anyway || $at <= time() ) { wp_unschedule_event( $at, 'codela_sms_later', $with ); do_action_ref_array( 'codela_sms_later', $with ); } } wp_set_current_user( $who ); };
$page  = static fn() => $call( 'GET', 'links/sms' )[1];
$join  = static fn( string $user = '0850 303 03 03', string $key = Codela_Fake_Netgsm::KEY ) => $call( 'POST', 'links/sms', [ 'user' => $user, 'key' => $key ] );

/* Before: nothing changes for a shop without Netgsm. */
wp_set_current_user( $owner->ID );
$expect( [ 'can' => true, 'on' => false, 'broken' => '', 'header' => '', 'headers' => [], 'night' => true ] === $page() && ! $call( 'GET', 'links' )[1]['sms']['on'] && ! Netgsm::takes( 1, 'processing' ), 'Bağlanmadan bağlı görünüyor.', $page() );
foreach ( [ [ '12', 'x' ], [ '0850 303 03 03', ' ' ], [ '0850 303 03 03', 'yanlış' ], [ '0850 303 03 04', Codela_Fake_Netgsm::KEY ] ] as [ $user, $key ] ) { [ $status, $said ] = $join( $user, $key ); $expect( $status >= 400 && 'panel_sms_key' === $said['code'] && ! $page()['on'], 'Yanlış bilgi bağlandı.', [ $user, $said ] ); }
$n->headers = [];
$expect( 'panel_sms_header' === $join()[1]['code'], 'Gönderici adı olmayan hesap bağlandı.' );
$n->headers = [ 'DUKKAN', 'DUKKAN LTD' ];
$n->mood    = 'down';
$expect( 'panel_sms_down' === $join()[1]['code'], 'Cevap vermeyen Netgsm şifre hatası sayıldı.' );
$n->mood = '';

/* Connecting. */
[ $status, $seen ] = $join( '+90 850 303 0303' );
$raw = get_option( 'codela_sms_netgsm' );
$expect( 200 === $status && $seen['on'] && 'DUKKAN' === $seen['header'] && '1.240 SMS' === $seen['left'] && $seen['night'], 'Bağlanmadı.', $seen );
$expect( codela_secret_is_encrypted( $raw['key'] ) && ! str_contains( wp_json_encode( [ $seen, $page(), $call( 'GET', 'links' )[1] ], JSON_UNESCAPED_UNICODE ), Codela_Fake_Netgsm::KEY ), 'Şifre açıkta.' );
$expect( codela_is_module_active( 'sms' ) && codela_is_module_active( 'notifications' ), 'Mesaj modülleri açılmadı.' );
$expect( [ false, true, true, false, false, false ] === array_values( array_column( $seen['news'], 'on' ) ) && str_contains( $seen['news']['shipped']['text'], '[Takip linki]' ) && ! str_contains( wp_json_encode( $seen['news'] ), '{' . 'order' ), 'İlk mesajlar yanlış.', $seen['news'] );

/* An order's news: not during the visitor's own request, once, in the shop's words. */
$one = $sell();
$move( $one, 'processing' );
$expect( ! $n->sent && 1 === count( $waits( $one ) ) && $waits( $one )[0][0] <= time(), 'Mesaj müşterinin sayfasını bekletti ya da sıraya girmedi.', $waits( $one ) );
$run( $one );
$expect( 1 === count( $n->sent ) && [ '5321' . $base, 'DUKKAN', 'TR', '0' ] === [ $n->sent[0]['no'], $n->sent[0]['header'], $n->sent[0]['encoding'], $n->sent[0]['iys'] ] && 'Deneme Dükkanı: ' . $one->get_order_number() . ' numaralı siparişiniz alındı, hazırlanıyor. Teşekkür ederiz.' === $n->sent[0]['msg'], 'Mesaj yanlış gitti.', $n->sent );
foreach ( [ 'on-hold', 'processing' ] as $status ) { $move( $one, $status ); $run( $one ); }
$expect( 1 === count( $n->sent ), 'Aynı haber iki kez gitti.', $n->sent );
$move( $one, 'completed' );
$expect( [] === $waits( $one ), 'Kapalı haber sıraya girdi.' );
$two = $sell();
$move( $two, 'processing' );
$move( $two, 'cancelled' );
$run( $two );
$expect( 1 === count( $n->sent ), 'İptal edilen siparişe “alındı” gitti.', $n->sent );

/* Night: in the morning, over ten minutes. */
$clock( 23 );
$three = $sell();
$move( $three, 'processing' );
$when  = $waits( $three )[0][0] ?? 0;
$local = ( new DateTimeImmutable( '@' . $when ) )->setTimezone( wp_timezone() );
$expect( '09' === $local->format( 'H' ) && (int) $local->format( 'i' ) < 10 && $when > time() + 9 * HOUR_IN_SECONDS && $when < time() + 11 * HOUR_IN_SECONDS, 'Gece gelen haber sabaha kalmadı.', $local->format( 'c' ) );
$run( $three, true );
$expect( 1 === count( $n->sent ) && 1 === count( $waits( $three ) ), 'Geç kalan cron gece mesaj attı.' );
$clock( 5 );
$four = $sell();
$move( $four, 'processing' );
$expect( $waits( $four )[0][0] - time() < 5 * HOUR_IN_SECONDS, 'Sabaha karşı gelen haber ertesi güne kaldı.' );
$call( 'POST', 'links/sms/night', [ 'on' => false ] );
$five = $sell();
$move( $five, 'processing' );
$run( $five );
$expect( 2 === count( $n->sent ), 'Gece izni verilince de gitmedi.' );
$call( 'POST', 'links/sms/night', [ 'on' => true ] );
$clock( 13 );

/* Cargo: the firm and the link, and no broken sentence without them. */
$module = 'Codela\Modules\CargoTracking\Module';
$active = codela_is_module_active( 'cargo-tracking' );
if ( ! $active ) { foreach ( [ 'shipping', 'cargo-tracking' ] as $slug ) { Codela\Core\ModuleRegistry::instance()->activate( $slug ); } }
$six = $sell( 'processing', '+49 170 1' . $base, [ $module::META_CARRIER => 'yurtici', $module::META_TRACKING => '123456789012' ] );
$move( $six, 'shipped' );
$run( $six );
$last = end( $n->sent );
$expect( '00491701' . $base === $last['no'] && preg_match( '~ile yola çıktı\. Takip: https?://\S+123456789012~', $last['msg'] ) && ! str_contains( $last['msg'], '{' ), 'Kargo mesajı yanlış.', $last );
$seven = $sell( 'processing' );
$move( $seven, 'shipped' );
$run( $seven );
$expect( 'Deneme Dükkanı: ' . $seven->get_order_number() . ' numaralı siparişiniz yola çıktı.' === end( $n->sent )['msg'], 'Takipsiz kargo mesajı yarım kaldı.', end( $n->sent ) );

/* Whom the shop may not write to. */
$count = count( $n->sent );
$eight = $sell( 'pending', '', [ '_codela_market' => [ 'firm' => 'trendyol', 'number' => '1', 'package' => '1', 'state' => 'new' ], '_codela_market_package' => 'trendyol-sms' ] );
$eight->set_created_via( 'trendyol' );
$eight->save();
$move( $eight, 'processing' );
$run( $eight );
$expect( [] === $waits( $eight ) && 'skipped_market' === Notices::notify( [ 'channel' => 'sms', 'to' => '05321112233', 'message' => 'x', 'order_id' => $eight->get_id(), 'recipient_type' => 'customer' ] ) && $count === count( $n->sent ), 'Pazaryeri müşterisine SMS gitti.' );
$nine = $sell( 'pending', '0312 111 22 33' );
$move( $nine, 'processing' );
$run( $nine );
$expect( $count === count( $n->sent ), 'Sabit telefona SMS denendi.' );

/* Trouble there. */
$ten = $sell();
$n->mood = 'down';
$move( $ten, 'processing' );
$run( $ten );
$again = $waits( $ten );
$expect( 1 === count( $again ) && 1 === $again[0][1][2] && $again[0][0] > time() + 4 * MINUTE_IN_SECONDS && '' === $page()['broken'], 'Cevap gelmeyince yeniden denenmedi.', $again );
$run( $ten, true );
$run( $ten, true );
$expect( [] === $waits( $ten ), 'Sonsuza kadar deneniyor.' );
$eleven = $sell();
$n->mood = '';
$n->key  = 'değişti';
$move( $eleven, 'processing' );
$run( $eleven );
$expect( [] === $waits( $eleven ) && 'key' === $page()['broken'] && 'key' === $call( 'GET', 'links' )[1]['sms']['broken'], 'Değişen şifre söylenmedi.', $page() );
$expect( 200 === $join( '8503030303', 'değişti' )[0] && '' === $page()['broken'], 'Yeni şifreyle bağlanmadı.' );
$twelve = $sell();
$n->mood = '80';
$move( $twelve, 'processing' );
$run( $twelve );
$expect( [] === $waits( $twelve ) && str_contains( $page()['why'], 'sınırı doldu' ), 'Netgsm’in sebebi söylenmedi.', $page()['why'] );
$n->mood = '';

/* Every other SMS of the plugin leaves the same way; one that sells is checked with İYS, plain words cost less. */
$expect( true === Notices::notify( [ 'channel' => 'sms', 'to' => '+90 533 4' . $base, 'message' => 'Sepetin bekliyor, 100 ₺ indirim', 'source' => 'cart-recovery' ] ), 'Sepet hatırlatması gitmedi.' );
$last = end( $n->sent );
$expect( [ '5334' . $base, '11', 'Sepetin bekliyor, 100 TL indirim', 'UTF-8' ] === [ $last['no'], $last['iys'], $last['msg'], $last['encoding'] ] && '' === $page()['why'], 'Ticari mesaj İYS’siz ya da pahalı gitti.', $last );
Notices::notify( [ 'channel' => 'sms', 'to' => '05335' . $base, 'message' => 'Merhaba 🎁', 'source' => 'deneme' ] );
$expect( 'UNICODE' === end( $n->sent )['encoding'], 'Emojili mesaj bozuldu.' );

/* The owner's own words. */
[ $status, $seen ] = $call( 'POST', 'links/sms/news', [ 'news' => 'done', 'on' => true, 'text' => "Merhaba [Ad], [Tutar] tutarındaki [Sipariş no] teslim edildi. <b>[Mağaza]</b>" ] );
$expect( 200 === $status && $seen['news']['done']['on'] && 'Merhaba [Ad], [Tutar] tutarındaki [Sipariş no] teslim edildi. [Mağaza]' === $seen['news']['done']['text'] && $seen['news']['taken']['on'], 'Yazı saklanmadı.', $seen['news'] );
$thirteen = $sell( 'processing' );
$move( $thirteen, 'completed' );
$run( $thirteen );
$expect( 'Merhaba Ayşe Yılmaz, ' === mb_substr( end( $n->sent )['msg'], 0, 21 ) && preg_match( '/1[.,]?250.* tutarındaki ' . $thirteen->get_order_number() . ' teslim edildi\. Deneme Dükkanı$/u', end( $n->sent )['msg'] ), 'Sahibin yazısı yanlış doldu.', end( $n->sent ) );
$expect( 422 === $call( 'POST', 'links/sms/news', [ 'news' => 'done', 'on' => true, 'text' => '  ' ] )[0] && 400 === $call( 'POST', 'links/sms/news', [ 'news' => 'yok', 'on' => true, 'text' => 'x' ] )[0], 'Boş yazı ya da bilinmeyen haber kaydedildi.' );
$call( 'POST', 'links/sms/news', [ 'news' => 'done', 'on' => false, 'text' => 'x' ] );
$expect( ! $page()['news']['done']['on'], 'Haber kapanmadı.' );
$expect( 'DUKKAN LTD' === $call( 'POST', 'links/sms/header', [ 'header' => 'DUKKAN LTD' ] )[1]['header'] && 409 === $call( 'POST', 'links/sms/header', [ 'header' => 'BANKA' ] )[0], 'Başkasının adı seçildi.' );

/* One to try. */
$count = count( $n->sent );
$expect( 422 === $call( 'POST', 'links/sms/try', [ 'phone' => '0312 111 22 33' ] )[0] && 200 === $call( 'POST', 'links/sms/try', [ 'phone' => '0535 000 11 22' ] )[0] && 429 === $call( 'POST', 'links/sms/try', [ 'phone' => '0535 000 11 22' ] )[0], 'Deneme mesajı yanlış.' );
$expect( $count + 1 === count( $n->sent ) && [ '5350001122', 'DUKKAN LTD' ] === [ end( $n->sent )['no'], end( $n->sent )['header'] ], 'Deneme mesajı gitmedi.' );
$expect( 401 === ( static function () use ( $call ) { $who = get_current_user_id(); wp_set_current_user( 0 ); $answer = $call( 'POST', 'links/sms/try', [ 'phone' => '0535 000 11 22' ] ); wp_set_current_user( $who ); return $answer[0]; } )(), 'Giriş yapmayan mesaj attı.' );

/* A trial store sends nothing. */
$no = static fn() => false;
add_filter( 'codela_store_app_links', $no );
$expect( ! $page()['on'] && 403 === $join()[0] && 409 === $call( 'POST', 'links/sms/try', [ 'phone' => '0535 000 11 22' ] )[0], 'Deneme mağazası SMS atıyor.' );
remove_filter( 'codela_store_app_links', $no );

/* Leaving: what waits is dropped, Twilio's owner keeps the module. */
$fourteen = $sell();
$move( $fourteen, 'processing' );
$gone = $call( 'POST', 'links/sms/remove' )[1];
$expect( ! $gone['on'] && [] === $waits( $fourteen ) && ! codela_is_module_active( 'sms' ) && ! get_option( 'codela_sms_netgsm' ), 'Bağlantı kesilmedi.', $gone );
$n->key = Codela_Fake_Netgsm::KEY;
update_option( 'codela_sms_settings', [ 'twilio_sid' => 'x', 'twilio_token' => 'y', 'twilio_sender' => 'z' ] );
$join();
$call( 'POST', 'links/sms/remove' );
$expect( codela_is_module_active( 'sms' ), 'Twilio kullanan mağazanın SMS’i kapandı.' );

foreach ( $orders as $order ) { foreach ( $waits( $order ) as [ $at, $with ] ) { wp_unschedule_event( $at, 'codela_sms_later', $with ); } wc_get_order( $order->get_id() )->delete( true ); }
foreach ( [ 'codela_sms_left', 'codela_sms_tried' ] as $name ) { delete_transient( $name ); }
$loaded->setValue( $suite, $before );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
Codela\Core\ModuleRegistry::instance()->flush();
WP_CLI::success( "SMS kabulü tamam: $checked kontrol." );
