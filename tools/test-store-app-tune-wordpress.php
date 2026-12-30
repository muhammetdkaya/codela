<?php
/**
 * P1-61: a module's own settings in the panel. One keeping for WordPress and the panel, few of them open there.
 *   wp eval-file tools/test-store-app-tune-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\SharedFields;
use Codela\Includes\StoreAppTune;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Modül ayarları kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$registry = \Codela\Core\ModuleRegistry::instance();
$slugs    = [ 'delivery-eta', 'free-shipping-bar', 'trust-badges', 'urgency-badge', 'live-visitor', 'whatsapp-button', 'cart-recovery', 'review-request', 'eft-notify', 'payment-reminder', 'checkout-pro', 'gift-wrap', 'invoice-pdf', 'quote-pdf', 'cargo-tracking', 'delay-monitor', 'stock-alert', 'helpdesk', 'fraud' ];
$names    = [ 'codela_settings', 'codela_active_modules', 'codela_disabled_modules', 'codela_cargo_settings', 'codela_public_contact', 'codela_identity_review_required' ];
foreach ( $slugs as $slug ) { $names[] = 'codela_' . str_replace( '-', '_', $slug ) . '_settings'; }
$names = array_unique( array_merge( $names, [ 'codela_order_notifications_settings', 'codela_sms_settings', 'codela_whatsapp_settings', 'codela_kvkk_settings', 'codela_quote_pdf_settings', 'codela_shared_fields', 'codela_taksit_settings', 'codela_marketplace_sync_settings' ] ) );
$kept = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
register_shutdown_function( static function () use ( &$kept ): void { foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); } } );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $body = [] ): array {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/modules' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$save = static fn( string $slug, array $answers ): array => $call( 'POST', "/$slug/settings", [ 'answers' => $answers ] );
$all  = static fn( string $slug ): array => ( new ReflectionMethod( StoreAppTune::module( $slug ), 'checkout-pro' === $slug ? 'cfg' : 'get_settings' ) )->invoke( StoreAppTune::module( $slug ) );
$row  = static function ( string $slug ) use ( $call ): array { foreach ( $call( 'GET', '' )[1]['rows'] as $top ) { foreach ( [ $top, ...$top['kids'] ] as $one ) { if ( $slug === $one['slug'] ) { return $one; } } } return []; };
if ( PHP_VERSION_ID < 80100 ) { $all = static function ( string $slug ): array { $read = new ReflectionMethod( StoreAppTune::module( $slug ), 'checkout-pro' === $slug ? 'cfg' : 'get_settings' ); $read->setAccessible( true ); return $read->invoke( StoreAppTune::module( $slug ) ); }; }

wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', '/helpdesk/settings' )[0] && 401 === $save( 'helpdesk', [] )[0], 'Ziyaretçi açabildi.' );
wp_set_current_user( $owner->ID );
$registry->deactivate( 'payment-reminder' );
$expect( 404 === $save( 'payment-reminder', [ 'email_subject' => 'x' ] )[0], 'Kapalı modülün ayarı değişti.' );
foreach ( $slugs as $slug ) { $expect( 200 === $call( 'POST', "/$slug", [ 'slug' => $slug, 'on' => true ] )[0], "$slug açılmadı." ); }

/* On means on: this one is paused in its own settings until somebody turns it on. */
$expect( ! empty( $all( 'payment-reminder' )['enabled'] ) && $row( 'payment-reminder' )['on'] && $row( 'payment-reminder' )['tune'], 'Ödeme hatırlatma açıldı ama çalışmıyor.', $row( 'payment-reminder' ) );
update_option( 'codela_cart_recovery_settings', [ 'enabled' => 0 ] + $all( 'cart-recovery' ) );
$expect( ! $row( 'cart-recovery' )['on'], 'WordPress’te duraklatılan modül açık görünüyor.' );
$call( 'POST', '/cart-recovery', [ 'slug' => 'cart-recovery', 'on' => true ] );
$expect( $row( 'cart-recovery' )['on'] && ! empty( $all( 'cart-recovery' )['enabled'] ), 'Duraklatılan modül panelden açılmadı.' );

/* Saving a page as it is changes nothing, in any module; what is not on the page stays as well. */
$same = static fn( $what ) => json_decode( str_replace( '\r\n', '\n', wp_json_encode( $what ) ), true );
foreach ( $slugs as $slug ) {
	delete_option( 'cargo-tracking' === $slug ? 'codela_cargo_settings' : 'codela_' . str_replace( '-', '_', $slug ) . '_settings' );
	'payment-reminder' === $slug && $call( 'POST', "/$slug", [ 'slug' => $slug, 'on' => true ] );
	$before = $all( $slug );
	$seen   = $call( 'GET', "/$slug/settings" );
	$expect( 200 === $seen[0] && $seen[1]['values'] && '' === $seen[1]['wordpress'], "$slug sayfası açılmadı.", $seen );
	$again = $save( $slug, $seen[1]['values'] + [ 'enabled' => 0, 'admin_email' => 'baska@example.com', 'block_threshold' => 1 ] );
	$expect( 200 === $again[0] && $same( $before ) == $same( array_intersect_key( $all( $slug ), $before ) ) && $same( $seen[1]['values'] ) == $same( $again[1]['values'] ), "$slug olduğu gibi kaydedilince değişti.", [ $before, $all( $slug ) ] );
}

$extra = [
	'urgency-badge' => 'stock_enable timer_enable timer_mode timer_end timer_hours timer_msg disable_mobile',
	'live-visitor' => 'disable_mobile', 'whatsapp-button' => 'msg_general', 'quote-pdf' => 'catalog_type catalog_ids',
	'fraud' => 'address_repeat_enabled address_repeat_days address_repeat_count ip_repeat_enabled ip_repeat_days ip_repeat_count min_amount_enabled min_amount blocked_countries_enabled blocked_countries blacklist_ips excluded_user_ids min_account_age_days',
	'eft-notify' => 'auto_order_note auto_status', 'review-request' => 'all_products target_categories',
	'cargo-tracking' => 'auto_status preparing_alert_hours', 'delay-monitor' => 'auto_note',
	'stock-alert' => 'cooldown_hours', 'gift-wrap' => 'fee_label note_label note_placeholder', 'payment-reminder' => 'max_reminders',
];
foreach ( $extra as $slug => $fields ) {
	$values = $call( 'GET', "/$slug/settings" )[1]['values'];
	$expect( ! array_diff( explode( ' ', $fields ), array_keys( $values ) ), "$slug eksik ayar." );
}
$expect( 'selected' === $save( 'quote-pdf', [ 'catalog_type' => 'selected', 'catalog_ids' => '3,4' ] )[1]['values']['catalog_type'], 'Teklif ürün seçimi.' );
$expect( 1 === (int) $save( 'live-visitor', [ 'disable_mobile' => 1 ] )[1]['values']['disable_mobile'], 'Telefonda gizleme.' );

/* What is written is read, bounded and cleaned by the module itself. */
$seen = $save( 'delivery-eta', [ 'cutoff_hour' => 14, 'cutoff_minute' => 30, 'transit_min' => 4, 'transit_max' => 2, 'working_days' => [ 1, 3, 9 ], 'holidays' => "2099-04-23\nyarın", 'show_timer' => 0 ] )[1]['values'];
$expect( [ 14, 30, 4, 4, [ 1, 3 ], '2099-04-23', 0 ] === [ $seen['cutoff_hour'], $seen['cutoff_minute'], $seen['transit_min'], $seen['transit_max'], $seen['working_days'], $seen['holidays'], $seen['show_timer'] ], 'Teslimat tahmini yanlış okundu.', $seen );
$seen = $save( 'review-request', [ 'delay_days' => 999, 'email_body' => "Merhaba <script>x</script>{billing_first_name}\n{review_url}", 'email_subject' => [ 'dizi' ] ] )[1]['values'];
$expect( 90 === $seen['delay_days'] && ! str_contains( $seen['email_body'], '<script' ) && str_contains( $seen['email_body'], '{review_url}' ) && '' === $seen['email_subject'], 'Yorum isteme temizlenmedi.', $seen );
$seen = $save( 'payment-reminder', [ 'reminders' => [ [ 'hours' => 48, 'label' => '2 gün sonra' ], [ 'hours' => 6, 'label' => '6 saat sonra' ] ] ] )[1]['values'];
$expect( [ 6, 48 ] === array_column( $seen['reminders'], 'hours' ) && ! empty( $all( 'payment-reminder' )['enabled'] ), 'Hatırlatmalar sıraya girmedi.', $seen['reminders'] );
$tiers = [ [ 'min_amount' => 0, 'max_amount' => 0, 'coupon_enabled' => 1, 'coupon_type' => 'percent', 'coupon_value' => 15, 'expiry_hours' => 48 ] ];
$expect( 15.0 === (float) $save( 'cart-recovery', [ 'coupon_segments' => $tiers ] )[1]['values']['coupon_segments'][0]['coupon_value'], 'Sepet kuponu kaydedilmedi.' );
$expect( 29.9 === (float) $save( 'gift-wrap', [ 'fee_amount' => '29.90', 'note_enabled' => 0 ] )[1]['values']['fee_amount'], 'Hediye paketi ücreti yanlış.' );
$badges = $call( 'GET', '/trust-badges/settings' )[1]['values']['badges'];
$badges[0] = [ 'label' => 'Güvenli <b>ödeme</b>', 'icon' => 'yok' ] + $badges[0];
$badges = $save( 'trust-badges', [ 'badges' => $badges ] )[1]['values']['badges'];
$expect( 4 === count( $badges ) && 'Güvenli ödeme' === $badges[0]['label'] && '' === $badges[0]['icon'], 'Rozet temizlenmedi.', $badges[0] );

/* Protection: a name on a list turns the list on, and a high amount alone is enough to look. */
$save( 'fraud', [ 'blacklist_emails' => "kotu@example.com\n", 'whitelisted_emails' => '', 'max_amount_enabled' => 1, 'max_amount' => '7500' ] );
$seen = $all( 'fraud' );
$expect( $seen['blacklist_enabled'] && $seen['max_amount_score'] >= $seen['review_threshold'] && 7500.0 === (float) $seen['max_amount'], 'Sipariş koruması yazılanı uygulamıyor.', $seen );
$save( 'fraud', [ 'blacklist_emails' => '', 'blacklist_phones' => '' ] );
$expect( '' !== trim( $all( 'fraud' )['blacklist_ips'] ) || ! $all( 'fraud' )['blacklist_enabled'], 'Boş liste açık kaldı.' );

/* Checkout: the company's questions; the tax number is asked only when it can be kept safely. */
$seen = $save( 'checkout-pro', [ 'company_name' => 'ask', 'tax_office' => 'no', 'max_saved_addresses' => 3 ] )[1]['values'];
$expect( [ 'ask', 'no', 3 ] === [ $seen['company_name'], $seen['tax_office'], $seen['max_saved_addresses'] ], 'Fatura soruları kaydedilmedi.', $seen );
$save( 'checkout-pro', [ 'business_id' => 'no' ] );
$seen = $save( 'checkout-pro', [ 'business_id' => 'must' ] );
$safe = codela_identity_production_writes_ready();
$expect( $safe ? 200 === $seen[0] : 409 === $seen[0] && 'panel_secure' === ( $seen[1]['code'] ?? '' ) && 'no' === $call( 'GET', '/checkout-pro/settings' )[1]['values']['business_id'], 'Vergi no güvenli saklanamazken soruldu.', $seen );
$expect( empty( $all( 'checkout-pro' )['billing_show_personal_id'] ) === empty( $all( 'checkout-pro' )['personal_id_capture_purpose'] ), 'TC kimlik no panelden değişti.' );

/* The button writes to the shop's own number when it has none of its own. */
update_option( 'codela_public_contact', [ 'whatsapp' => '+905321112233' ] );
$expect( '905321112233' === $call( 'GET', '/whatsapp-button/settings' )[1]['values']['number'] || '' !== $all( 'whatsapp-button' )['phone'], 'WhatsApp düğmesi mağazanın numarasını kullanmıyor.', $call( 'GET', '/whatsapp-button/settings' )[1]['values'] );

/* P1-92. Allow the customer-facing text, never registry or provider credentials. */
foreach ( [ 'kvkk', 'taksit', 'marketplace-sync', 'sms', 'whatsapp' ] as $slug ) {
	$registry->activate( $slug );
	$values = $call( 'GET', "/$slug/settings" );
	$expect( 200 === $values[0] && ! array_intersect( array_keys( $values[1]['values'] ), [ 'consent_sync_api_key', 'twilio_sid', 'twilio_token', 'seller_tax_number' ] ), "$slug alan sınırı." );
}
$expect( 409 === $save( 'kvkk', [ 'ms_enabled' => 1, 'mesafeli_satis' => '' ] )[0], 'Boş sözleşme kabul edildi.' );
$expect( 409 === $save( 'marketplace-sync', [ 'csv_url' => 'file:///tmp/not-a-feed' ] )[0], 'Geçersiz dosya adresi kabul edildi.' );
$rates = $save( 'taksit', [ 'banks' => [ 'deneme' => [ 'enabled' => 1, 'label' => 'Deneme', 'rates' => [ 3 => '4,25' ] ] ] ] );
$expect( 4.25 === (float) ( $rates[1]['values']['banks']['deneme']['rates'][3] ?? 0 ), 'Taksit oranı.' );
// P1-7: each pair has one owner. Seed the legacy options as they were before an upgrade.
require_once CODELA_PLUGIN_DIR . 'modules/notifications/sms/class-module.php';
require_once CODELA_PLUGIN_DIR . 'modules/notifications/whatsapp/class-module.php';
require_once CODELA_PLUGIN_DIR . 'modules/kvkk/class-module.php';
require_once CODELA_PLUGIN_DIR . 'modules/finance/quote-pdf/class-module.php';
require_once CODELA_PLUGIN_DIR . 'modules/growth/whatsapp-button/class-module.php';
$notify = new Codela\Modules\Sms\Module( null );
$wa     = new Codela\Modules\Whatsapp\Module( null );
$pdf    = new Codela\Modules\QuotePdf\Module( null );
$chat   = new Codela\Modules\WhatsappButton\Module( null );
$terms  = new Codela\Modules\Kvkk\Module( null );
$seed   = static function ( $slug, $values ) { update_option( "codela_{$slug}_settings", codela_b64_serialize( $values ) ); };
$num    = '1' . str_repeat( '0', 10 );
$seed( 'sms', [ 'admin_phone' => 'hat-a', 'quiet_hours_start' => 18 ] );
$seed( 'whatsapp', [] );
$seed( 'kvkk', [ 'seller_tax_office' => 'Örnek birim' ] );
$seed( 'quote_pdf', [ 'company_name' => 'Örnek kuruluş', 'company_address' => 'Yapay adres', 'company_tax' => str_repeat( '0', 10 ), 'valid_days' => 12 ] );
$seed( 'whatsapp_button', [ 'phone' => $num ] );
update_option( 'codela_public_contact', [ 'district' => 'Deneme' ] );
delete_option( 'codela_shared_fields' );
if ( class_exists( SharedFields::class ) ) { SharedFields::migrate(); }
$expect( 'hat-a' === $wa->get_settings()['admin_phone'] && 'hat-a' === $notify->get_settings()['admin_phone'], 'SMS ve WhatsApp telefonları ayrıldı.' );
$expect( '+' . $num === codela_public_contact()['whatsapp'] && $num === $chat->get_settings()['phone'] && 'Deneme' === codela_public_contact()['district'], 'Mağazanın iletişim bilgisi kayboldu.' );
$read = static fn( $key ) => codela_b64_unserialize( get_option( "codela_{$key}_settings" ) );
$expect( 'Örnek kuruluş' === $terms->seller_details()['legal_name'] && 'Yapay adres' === $terms->seller_details()['address'] && str_repeat( '0', 10 ) === $terms->seller_details()['tax_number'] && 'Örnek birim' === $terms->seller_details()['tax_office'], 'Teklif bilgileri satıcıya taşınmadı.' );
$before = $read( 'kvkk' );
SharedFields::migrate();
$expect( $read( 'kvkk' ) === $before && ! isset( $read( 'quote_pdf' )['company_name'] ) && 12 === $read( 'quote_pdf' )['valid_days'] && ! isset( $read( 'sms' )['admin_phone'] ) && ! isset( $read( 'whatsapp_button' )['phone'] ), 'Taşımada ikinci kopya kaldı veya başka ayar değişti.' );
$terms->save_seller_details( [ 'legal_name' => 'Yeni kuruluş' ] );
$expect( 'Yeni kuruluş' === $pdf->get_settings()['company_name'], 'Teklif eski unvanı okudu.' );
$seed( 'whatsapp', [ 'admin_phone' => 'hat-b' ] );
$expect( 'hat-b' === $notify->get_settings()['admin_phone'], 'SMS yeni numarayı görmedi.' );
$seed( 'sms', [ 'admin_phone' => 'hat-c' ] );
delete_option( 'codela_shared_fields' );
SharedFields::migrate();
SharedFields::migrate();
$expect( 'hat-c' === $notify->get_settings()['admin_phone'] && 'hat-b' === $wa->get_settings()['admin_phone'], 'Çelişen telefonlardan biri sessizce seçildi.' );
$expect( ! SharedFields::resolve( 'notify', 'sms' ), 'Mağaza kullanıcısı yöneticiye ait seçimi yaptı.' );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
wp_set_current_user( $admin->ID );
$expect( SharedFields::resolve( 'notify', 'sms' ) && 'hat-c' === $wa->get_settings()['admin_phone'] && ! SharedFields::resolve( 'notify', 'sms' ), 'Seçim uygulanmadı ya da tekrarlandı.' );
$local = SharedFields::take( 'quote_pdf', [ 'company_name' => 'Üçüncü kuruluş', 'valid_days' => 20 ], true );
$expect( [ 'valid_days' => 20 ] === $local && 'Üçüncü kuruluş' === $terms->seller_details()['legal_name'] && 'Yapay adres' === $terms->seller_details()['address'], 'Teklifteki değişiklik sözleşmeye geçmedi.' );
SharedFields::take( 'sms', [ 'admin_phone' => '' ], true );
$expect( '' === $notify->get_settings()['admin_phone'] && '' === $wa->get_settings()['admin_phone'], 'Boşaltılan telefon geri geldi.' );
SharedFields::take( 'whatsapp_button', [ 'phone' => $num . '2' ], true );
$expect( '+' . $num . '2' === codela_public_contact()['whatsapp'], 'Düğmedeki numara mağazaya geçmedi.' );
$seed( 'quote_pdf', [ 'company_tax' => 'Serbest açıklama' ] );
delete_option( 'codela_shared_fields' );
SharedFields::migrate();
$expect( ! SharedFields::resolve( 'tax', 'quote_pdf' ) && 'Serbest açıklama' === $pdf->get_settings()['company_tax'] && str_repeat( '0', 10 ) === $terms->seller_details()['tax_number'], 'Açıklama vergi numarasına dönüştürüldü.' );
$expect( SharedFields::resolve( 'tax', 'kvkk' ) && $pdf->get_settings()['company_tax'] === $terms->seller_details()['tax_number'], 'Satıcı bilgileri seçimi yansımadı.' );
wp_set_current_user( $owner->ID );

// P1-82. Only the customer text, never the connection, merchant message or an unrelated event.
$templates = static function ( array $write = [] ): array {
	$request = new WP_REST_Request( $write ? 'POST' : 'GET', '/codela/v1/panel/settings/templates' );
	foreach ( $write as $key => $value ) { $request->set_param( $key, $value ); }
	$r = rest_do_request( $request );
	return [ $r->get_status(), $r->get_data() ];
};
$edit = static fn( string $item, string $way, string $body, bool $on = true ): array => $templates( [ 'item' => $item, 'channels' => [ $way => [ 'text' => $body, 'on' => $on ] ] ] );
$registry->activate( 'notifications' );
$registry->activate( 'sms' );
$registry->activate( 'order-notifications' );
$registry->activate( 'email' );
$registry->deactivate( 'whatsapp' );
$registry->deactivate( 'review-request' );
[ $status, $list ] = $templates();
$expect( 200 === $status && isset( $list['items']['processing']['sms'], $list['items']['cart']['email'] ) && ! isset( $list['items']['processing']['whatsapp'], $list['items']['review'] ), 'Mesaj şablonları açık modüllerle uyuşmuyor.' );
$expect( 404 === $edit( 'review', 'sms', 'örnek' )[0] && 404 === $edit( 'new_order', 'sms', 'örnek' )[0] && 400 === $edit( 'processing', 'whatsapp', 'örnek' )[0], 'Kapalı kanal ya da yönetici mesajı değişti.' );
$before = $all( 'cart-recovery' );
$expect( 400 === $edit( 'cart', 'sms', 'Bağlantı yok' )[0] && $before === $all( 'cart-recovery' ), 'Sepet bağlantısı olmadan kaydedildi.' );
$message = 'Örnek {first_name} {recovery_link}';
$expect( 200 === $edit( 'cart', 'sms', $message )[0] && $message === $all( 'cart-recovery' )['sms_msg'] && $before['email_body'] === $all( 'cart-recovery' )['email_body'], 'Sepet kanalı tek başına kaydedilmedi.' );
$expect( 200 === $edit( 'cargo', 'sms', 'Takip {tracking_no}' )[0] && 'Takip {tracking_no}' === $all( 'cargo-tracking' )['sms_msg'], 'Kargo metni aynı kaynaktan okunmadı.' );
$prior = \Codela\Modules\Notifications\Module::get_order_notification_settings();
$prior['notify_customer']['sms'] = 0;
$prior['enabled_events']['sms'] = [ 'new_order', 'status_completed' ];
\Codela\Modules\Notifications\Module::save_sanitized_order_notification_settings( $prior );
$expect( 200 === $edit( 'processing', 'sms', 'Hazır {order_id}' )[0], 'Sipariş şablonu yazılamadı.' );
$current = \Codela\Modules\Notifications\Module::get_order_notification_settings();
$expect( [ 'new_order', 'status_processing' ] === $current['enabled_events']['sms'], 'Tek seçim başka sipariş olaylarını da açtı.' );
$expect( 'Hazır {order_id}' === $current['templates']['sms']['status_processing'] && $prior['templates']['whatsapp'] === $current['templates']['whatsapp'] && $prior['templates']['sms']['new_order'] === $current['templates']['sms']['new_order'], 'Başka metin değişti.' );
$expect( 200 === $edit( 'processing', 'sms', 'Hazır {order_id}', false )[0] && ! $templates()[1]['items']['processing']['sms']['on'], 'Mesaj kapatılamadı.' );
$expect( 400 === $edit( 'processing', 'sms', '   ' )[0] && 400 === $edit( 'processing', 'sms', str_repeat( 'a', 2001 ) )[0], 'Boş veya uzun metin kaydedildi.' );
$expect( 400 === $templates( [ 'item' => 'cart', 'channels' => [ 'sms' => [ 'text' => $message, 'on' => true, 'admin_phone' => 'test' ] ] ] )[0], 'Yabancı ayar kabul edildi.' );
$designed = '<p>Örnek {recovery_link}</p>';
$save( 'cart-recovery', [ 'email_body' => $designed ] );
$expect( true === $templates()[1]['items']['cart']['email']['drawn'] && '' === $templates()[1]['items']['cart']['email']['text'], 'Tasarlanmış metin düz yazı olarak açıldı.' );
$mail = [ 'subject' => 'Yeni konu', 'on' => true, 'text' => '' ];
$expect( 200 === $templates( [ 'item' => 'cart', 'channels' => [ 'email' => $mail ] ] )[0] && $designed === $all( 'cart-recovery' )['email_body'], 'Konu değişince e-posta tasarımı kayboldu.' );
$expect( 400 === $templates( [ 'item' => 'cart', 'channels' => [ 'email' => [ 'text' => 'Metin' ] + $mail ] ] )[0], 'Tasarlanmış e-posta düz yazıyla değiştirilebildi.' );
$encoded = wp_json_encode( $templates()[1] );
$expect( ! str_contains( $encoded, 'admin_phone' ) && ! str_contains( $encoded, 'api_key' ) && ! str_contains( $encoded, 'new_order' ), 'Bağlantı veya yönetici ayarı döndü.' );
wp_set_current_user( 0 );
$expect( 401 === $templates()[0] && 401 === $edit( 'processing', 'sms', 'deneme' )[0], 'Oturumsuz kişi şablon gördü veya yazabildi.' );
wp_set_current_user( $owner->ID );

WP_CLI::success( "Modül ayarları kabulü geçti ($checked kontrol)." );
