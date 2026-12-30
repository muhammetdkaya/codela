<?php
/** P1-92. Run on a disposable WordPress store. Walk actual forms AND the registered defaults. */
use Codela\Core\ModuleRegistry;
use Codela\Includes\StoreAppTune;
use Codela\Includes\StoreAppTechnical;
use Codela\Includes\StoreAppAutomations;
use Codela\Includes\StoreAppSettings;
use Codela\Includes\StoreApp;
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

$owner = get_user_by( 'login', $args[0] );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$expect = static function ( $condition, $message ) { if ( ! $condition ) { WP_CLI::error( $message ); } };
wp_set_current_user( $admin->ID );
$registry = ModuleRegistry::instance();
$modules = $registry->all();
$names = [ 'codela_active_modules', 'codela_settings', 'codela_fraud_settings', 'codela_cart_recovery_settings', 'codela_growth_settings', 'codela_stock_alert_settings', 'codela_canvas_state', 'codela_canvas_state_version', 'codela_checkout_pro_settings' ];
$kept = array_combine( $names, array_map( static fn( $key ) => get_option( $key, null ), $names ) );
register_shutdown_function( static function () use ( $kept ) {
	foreach ( $kept as $key => $value ) { null === $value ? delete_option( $key ) : update_option( $key, $value ); }
} );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', array_unique( array_merge( (array) $kept['codela_active_modules'], [ 'growth', 'fraud', 'cart-recovery', 'shipping', 'stock-alert', 'checkout', 'checkout-pro' ] ) ) );
$registry->flush();
$GLOBALS['wp_rest_server'] = null;

$paths = [];
$map = static function ( $slug, $place, $keys ) use ( &$paths ) {
	foreach ( is_array( $keys ) ? $keys : explode( ' ', $keys ) as $key ) { $paths[ $slug ][ $key ] = $place; }
};
$controls = static function ( $file ) {
	preg_match_all( '~<(?:input|select|textarea)\b[^>]*?\bname=["\x27]([a-zA-Z_0-9-]+)~i', file_get_contents( $file ), $matches );
	return array_diff( $matches[1], [ 'action', '_wpnonce', '_wp_http_referer', 'codela_module_slug', 'codela_save_nonce', 'codela_export_nonce' ] );
};
$fields = [];
foreach ( $modules as $slug => $meta ) {
	$m = StoreAppTune::module( $slug );
	if ( ! $m ) { continue; }
	$method = new ReflectionMethod( $m, 'checkout-pro' === $slug ? 'cfg' : 'defaults' );
	if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
	$fields[ $slug ] = array_keys( $method->invoke( $m ) );
	$map( $slug, 'ayarlar/a/' . $slug, array_keys( $m->panel_values() ) );
	$map( $slug, 'özellik anahtarı', 'enabled' );
}
$root = CODELA_PLUGIN_DIR;
$views = array_merge( glob( $root . 'modules/*/views/settings.php' ), glob( $root . 'modules/*/*/views/settings.php' ) );
foreach ( $views as $file ) {
	$slug = basename( dirname( $file, 2 ) );
	$fields[ $slug ] = array_merge( $fields[ $slug ] ?? [], $controls( $file ) );
}
foreach ( StoreAppTechnical::FIELDS as $slug => $keys ) { $map( $slug, 'ayarlar/teknik/ayar/' . $slug, $keys ); }
foreach ( [ 'havale' => 'eft-notify', 'azaldi' => 'stock-alert', 'bitti' => 'stock-alert', 'gecikme' => 'delay-monitor' ] as $event => $slug ) {
	$map( $slug, 'ayarlar/otomasyon/' . $event, StoreAppAutomations::MESSAGES[ $event ] );
}
foreach ( [ 'email', 'sms', 'whatsapp' ] as $way ) {
	foreach ( [ 'fraud', 'eft-notify', 'helpdesk' ] as $slug ) { $map( $slug, 'Otomasyonlar', 'notify_admin_' . $way ); }
	$map( 'helpdesk', 'Otomasyonlar › Sen cevap yazınca', 'notify_customer_' . $way );
	$map( 'stock-alert', 'Otomasyonlar › Stok', $way . '_enabled' );
}
foreach ( [ 'order-notifications', 'sms', 'whatsapp' ] as $slug ) {
	$map( $slug, 'Otomasyonlar › Yazısı', 'notify_customer enabled_events templates preserve_channels' );
}
foreach ( [ 'sms', 'whatsapp' ] as $slug ) {
	$map( $slug, 'Twilio (yalnız yazma)', 'twilio_sid twilio_token' );
	$map( $slug, 'P1-7', 'admin_phone' );
}
$map( 'payment-reminder', 'Otomasyonlar › Bekle', 'reminder_hours reminder_labels' );
$map( 'cargo-tracking', 'Otomasyonlar › Takip', 'notify_whatsapp notify_sms whatsapp_msg sms_msg' );
$map( 'cargo-tracking', 'Kargo takibi › Diğer ayarlar', 'carriers' );
$map( 'cargo-tracking', 'P1-7', 'wa_default_code wa_default_country' );
$map( 'growth', 'ayarlar/yer', 'placement' );
$map( 'store-pickup', 'ayarlar/kargo/teslim', 'address hours' );
$map( 'accounting-export', 'Raporlar › Excel', 'date_from date_to mode' );
$map( 'store-appearance', 'vitrin/renk', 'account_mode product_gallery_mode accent_color' );
$map( 'kvkk', 'Teknik › İzin kaydı ve alıcı bilgileri', 'consent_sync_api_key buyer_field_mappings' );
$map( 'kvkk', 'Teknik › Eski sözleşmeler', 'confirm_archive_import first_document_type second_document_type' );
$map( 'kvkk', 'P1-7', 'seller_legal_name seller_address seller_phone seller_email seller_tax_office seller_tax_number seller_mersis_number' );
$map( 'quote-pdf', 'P1-7', 'company_name company_address company_tax' );
$map( 'email', 'P1-7', 'admin_email' );
$map( 'whatsapp-button', 'P1-7', 'phone' );
$map( 'stock-alert', 'P1-7', 'email_to email_cc whatsapp_phone sms_phone' );
$map( 'fraud', 'P1-7', 'admin_email admin_sms' );
$map( 'fraud', 'Listeden hesaplanır', 'blacklist_enabled whitelist_enabled' );
foreach ( [ 'company_name', 'business_id', 'tax_office', 'personal_id' ] as $key ) {
	$map( 'checkout-pro', 'personal_id' === $key ? 'Teknik › Kimlik' : 'İstenen bilgiler', [ 'billing_show_' . $key, 'billing_required_' . $key ] );
}
// These are internal values, fixed labels or legacy aliases. If made editable they need a real destination.
$internal = [
	'store-appearance' => 'schema_version product_mode', 'growth' => 'design_language', 'taksit' => 'show_cart title',
	'cart-recovery' => 'require_explicit_optin', 'fraud' => 'block_message show_block_message',
	'kvkk' => 'required text_version comm_email_label pdf_email_enabled consent_sync_provider',
	'checkout-pro' => 'card_type_selector animate_sections label_saved_address label_new_address billing_fields_enabled billing_required label_individual label_corporate label_customer_type label_tckn label_vkn label_tax_office label_company settings_schema_version',
];
foreach ( $internal as $slug => $keys ) {
	$file = $modules[ $slug ]['base_dir'] . '/views/settings.php';
	$map( $slug, 'Düzenlenemeyen kayıt', array_diff( explode( ' ', $keys ), is_file( $file ) ? $controls( $file ) : [] ) );
}
foreach ( glob( $root . 'admin/views/partials/settings-*.php' ) as $file ) {
	$fields['general'] = array_merge( $fields['general'] ?? [], $controls( $file ) );
}
$map( 'general', 'WordPress görünümü ve Brain önizlemesi', 'appearance_mode standalone_brain_enabled standalone_brain_present' );
$map( 'general', 'Teknik', 'brain_autonomy_enabled cdl_brain_min_severity debug region region_modal_select sf_fit sf_corner sf_font' );
$map( 'general', 'Vitrin', 'sf_accent' );
$map( 'general', 'WordPress › Panel erişimi', 'store_app_enabled store_app_present' );
$map( 'general', 'Form bilgisi', 'operation settings_scope' );
$fields['theme'] = [];
foreach ( codela_theme_settings_sections() as $section ) { $fields['theme'] = array_merge( $fields['theme'], array_keys( $section['fields'] ) ); }
$map( 'theme', 'vitrin/renk', ( new ReflectionClass( StoreAppSettings::class ) )->getConstant( 'LOOK' ) );
$map( 'theme', 'Teknik', ( new ReflectionClass( StoreAppTechnical::class ) )->getConstant( 'PERFORMANCE' ) );
$map( 'theme', 'Şablon', 'site_experience' );
$map( 'theme', 'Ajans', 'account_projects_enabled' );
$count = 0;
$missing = [];
foreach ( $fields as $slug => $keys ) {
	foreach ( array_unique( $keys ) as $key ) {
		if ( ! isset( $paths[ $slug ][ $key ] ) ) { $missing[] = "$slug.$key"; }
		++$count;
	}
}
$expect( ! $missing, 'Panelde karşılığı olmayan ayarlar: ' . implode( ', ', $missing ) );
$expect( $count > 300, 'Eksik envanter: ' . $count );

$call = static function ( $path, $body = [] ) {
	$request = new WP_REST_Request( $body ? 'POST' : 'GET', '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	return rest_do_request( $request );
};
$change = static fn( $slug, $values ) => $call( 'technical', [ 'key' => 'form-' . $slug, 'value' => wp_json_encode( $values ) ] );
wp_set_current_user( $owner->ID );
$expect( 403 === $change( 'fraud', [ 'review_threshold' => 60 ] )->get_status(), 'Yönetici olmayan kişi teknik ayar yazdı.' );
$old = StoreAppTune::module( 'fraud' )->get_settings();
$call( 'modules/fraud/settings', [ 'answers' => [ 'review_threshold' => 97 ] ] );
$expect( $old['review_threshold'] === StoreAppTune::module( 'fraud' )->get_settings()['review_threshold'], 'Özellik formu teknik ayar yazdı.' );
$growth = $call( 'modules/growth/settings', [ 'answers' => [ 'delivery-eta' => 'aftercart' ] ] );
$expect( 200 === $growth->get_status() && 'aftercart' === codela_conversion_tools_settings()['placement']['delivery-eta'], 'Yerleşim kaydedilemedi.' );
$expect( 409 === $call( 'modules/growth/settings', [ 'answers' => [ 'delivery-eta' => 'unknown' ] ] )->get_status(), 'Geçersiz yerleşim.' );
$flows = $call( 'settings/automations' )->get_data();
$write = static fn( $key, $fields ) => $call( 'settings/automations', [ 'revision' => $flows['revision'], 'op' => 'messages', 'key' => $key, 'fields' => $fields ] );
$expect( 200 === $write( 'azaldi', [ 'email_subject_low' => '<b>Stok</b>' ] )->get_status(), 'Stok otomasyonu yazılamadı.' );
$expect( 'Stok' === StoreAppTune::module( 'stock-alert' )->get_settings()['email_subject_low'], 'Stok iletisi ortak doğrulamadan geçmedi.' );
$expect( 200 !== $write( 'azaldi', [ 'email_subject_nostock' => 'Hata' ] )->get_status(), 'Başka olayın metni değişti.' );
wp_set_current_user( $admin->ID );
$technical = $call( 'technical' )->get_data();
$expect( ! str_contains( wp_json_encode( $technical ), 'consent_sync_api_key' ), 'İzin anahtarı panelde.' );
$expect( 200 !== $change( 'fraud', [ 'admin_sms' => '123' ] )->get_status(), 'Farklı sayfaya ait alan yazıldı.' );
$expect( 200 !== $change( 'checkout-pro', [ 'personal_id' => 'must', 'personal_id_capture_purpose' => '' ] )->get_status(), 'Amaçsız kimlik toplama.' );
$expect( 200 === $change( 'fraud', [ 'review_threshold' => 95, 'block_threshold' => 70 ] )->get_status(), 'Puanlar kaydedilemedi.' );
$expect( 70 === StoreAppTune::module( 'fraud' )->get_settings()['review_threshold'], 'WordPress eşik kuralı uygulanmadı.' );
$expect( 200 === $change( 'cart-recovery', [ 'retention_days' => 999 ] )->get_status() && 365 === StoreAppTune::module( 'cart-recovery' )->get_settings()['retention_days'], 'Saklama süresi doğrulanmadı.' );
WP_CLI::success( "$count alan, " . count( $views ) . ' WordPress formu, yetki ve ortak kayıt denetimi geçti.' );
