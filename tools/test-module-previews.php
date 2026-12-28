<?php
/** Run with wp eval-file in a disposable WordPress + WooCommerce installation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
function preview_check( $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
}
if ( ! function_exists( 'codela_module_preview_providers' ) ) {
    require CODELA_PLUGIN_DIR . 'includes/module-preview.php';
}
// Exercise disabled modules: obtaining a preview must not activate them.
$registry = \Codela\Core\ModuleRegistry::instance();
$registry->set_active( [] );
// Configure distinctive values to ensure we are seeing saved settings, not demo markup.
$gift = codela_module_preview_instance( 'gift-wrap' );
preview_check( (bool) $gift, 'Gift module loads without activation' );
$s = $gift->get_settings();
$s['label'] = 'PREVIEW-GIFT-CUSTOM';
$s['fee_amount'] = 17.5;
update_option( 'codela_gift_wrap_settings', codela_b64_serialize( $s ) );
$taksit = codela_module_preview_instance( 'taksit' );
$s = $taksit->get_settings();
$s['banks'] = [ 'fixture' => [ 'label' => 'PREVIEW-BANK', 'enabled' => 1, 'rates' => [ 3 => 0, 6 => 10 ] ] ];
update_option( 'codela_taksit_settings', codela_b64_serialize( $s ) );
$kvkk = codela_module_preview_instance( 'kvkk' );
$s = $kvkk->get_settings();
$s['ms_enabled'] = 1;
$s['mesafeli_satis'] = 'PREVIEW-CONTRACT {{order_number}}';
update_option( 'codela_kvkk_settings', codela_b64_serialize( $s ) );
$sample = codela_module_preview_sample_order();
preview_check( 0 === $sample->get_id(), 'Sample order must not borrow a real database ID' );
preview_check( '1042' === $sample->get_order_number(), 'Sample order has a display-only number' );
$sample->update_meta_data( '_preview_only', 'sample' );
preview_check( 'sample' === $sample->get_meta( '_preview_only' ), 'Sample metadata stays in memory' );

// Refuse writes and network traffic while rendering; cron/send paths are never invoked.
$writes = [];
$guard = static function( $sql ) use ( &$writes ) {
    if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $sql ) ) {
        $writes[] = $sql;
        throw new RuntimeException( 'Preview attempted a database write: ' . substr( $sql, 0, 90 ) );
    }
    return $sql;
};
add_filter( 'query', $guard );
$no_http = static function() { throw new RuntimeException( 'Preview attempted HTTP' ); };
$no_mail = static function() { throw new RuntimeException( 'Preview attempted email' ); };
add_filter( 'pre_http_request', $no_http );
add_filter( 'pre_wp_mail', $no_mail );
$expected = [
    'growth' => 'codela-live-visitor-container', 'notifications' => 'nt-mail',
    'shipping' => 'cdl-pb-card', 'checkout' => 'PREVIEW-GIFT-CUSTOM',
    'finance' => 'cdl-quote-cta', 'fraud' => 'cdl-fraud-widget', 'bank-transfer' => 'cdl-eft-form', 'taksit' => 'PREVIEW-BANK',
    'helpdesk' => 'codela_ticket_type', 'kvkk' => 'PREVIEW-CONTRACT',
    'cart-recovery' => 'pv-message', 'review-request' => 'pv-message',
    'store-appearance' => 'woocommerce-product-gallery__image', 'marketplace-sync' => 'pv-feed', 'webhooks' => 'pv-node--trigger',
    'marketplaces' => 'pv-node--trigger', 'measurement' => 'pv-node--trigger', 'product-import' => 'pv-node--trigger',
];
// Every sub-module card must be present and non-empty for every module.
$registry_all = \Codela\Core\ModuleRegistry::instance()->all();
foreach ( $registry_all as $registered_slug => $registered ) {
    if ( empty( $registered['parent'] ) && empty( $registered['settings_only'] ) ) {
        preview_check( isset( $expected[ $registered_slug ] ), 'Top-level preview coverage missing: ' . $registered_slug );
    }
}
@mkdir( '/tmp/codela-preview-output' );
foreach ( $expected as $slug => $marker ) {
    $providers = codela_module_preview_providers();
    preview_check( isset( $providers[ $slug ] ), 'Provider missing: ' . $slug );
    $html = $providers[ $slug ]();
    preview_check( str_contains( $html, $marker ), 'Real output missing: ' . $slug );
    preview_check( str_contains( $html, "form-action 'none'" ), 'Missing form isolation: ' . $slug );
    preview_check( str_contains( $html, "connect-src 'none'" ), 'Missing request isolation: ' . $slug );
    // Standalone artifacts retain actual CSS/JS for visual inspection without a running server.
    $inline_assets = static fn( $document ) => preg_replace_callback( '~<link rel="stylesheet" href="([^"]+)">|<script src="([^"]+)"></script>~', static function( $m ) {
        $is_css = ! empty( $m[1] );
        $url = html_entity_decode( $is_css ? $m[1] : $m[2] );
        if ( 0 !== strpos( $url, CODELA_PLUGIN_URL ) ) { return $m[0]; }
        $path = CODELA_PLUGIN_DIR . explode( '?', substr( $url, strlen( CODELA_PLUGIN_URL ) ) )[0];
        if ( ! is_file( $path ) ) { return $m[0]; }
        return $is_css ? '<style>' . file_get_contents( $path ) . '</style>' : '<script>' . file_get_contents( $path ) . '</script>';
    }, $document );
    $standalone = $inline_assets( $html );
    file_put_contents( '/tmp/codela-preview-output/' . $slug . '.html', $standalone );
    $kids = [];
    foreach ( $registry_all as $k => $c ) {
        if ( ( $c['parent'] ?? '' ) === $slug && empty( $c['settings_only'] ) ) { $kids[] = $k; }
    }
    foreach ( $kids ?: [ $slug ] as $kid ) {
        preview_check( (bool) preg_match( '~<section class="ft[^"]*" data-slug="' . preg_quote( $kid, '~' ) . '">(.*?)</section>~s', $html, $card ), 'Card missing: ' . $slug . '/' . $kid );
        preview_check( ! str_contains( $card[1], 'class="ft-empty"' ), 'Card empty: ' . $slug . '/' . $kid );
        $_GET['feature'] = $kid;
        $selected = $providers[ $slug ]();
        unset( $_GET['feature'] );
        preview_check( 1 === preg_match_all( '~<section class="ft[^"]*" data-slug="([^"]+)"~', $selected, $selected_cards ), 'Selection must show exactly one feature' );
        preview_check( $kid === $selected_cards[1][0], 'Selection showed a different feature' );
        file_put_contents( '/tmp/codela-preview-output/' . $slug . '--' . $kid . '.html', $inline_assets( $selected ) );
    }
    $switches = substr_count( $html, 'class="ft-switch"' );
    preview_check( 0 === $switches, 'Preview must not contain activation controls: ' . $slug );
    echo "PASS provider $slug, " . count( $kids ?: [ $slug ] ) . " feature cards\n";
}
// Session-bound checkout and pure preview must have identical feature output.
$_POST['codela_gift_wrap'] = '1';
$_POST['codela_gift_note'] = 'A <b>gift</b>';
$live = codela_capture_output( static function() use ( $gift ) { $gift->render_custom_checkout_box(); } );
preview_check( $live === $gift->render_markup( true, 'A gift' ), 'Gift live/preview output drift' );
unset( $_POST['codela_gift_wrap'], $_POST['codela_gift_note'] );
// No authorization checks may be bypassed on the live support entry.
$helpdesk = codela_module_preview_instance( 'helpdesk' );
$sample->set_customer_id( get_current_user_id() + 1000 );
$blocked = codela_capture_output( static function() use ( $helpdesk, $sample ) { $helpdesk->render_order_support_box( $sample ); } );
preview_check( '' === $blocked, 'Live support must retain ownership checks' );
$eft = codela_module_preview_instance( 'eft-notify' );
$sample->set_payment_method( 'cod' );
preview_check( '' === codela_capture_output( static function() use ( $eft, $sample ) { $eft->render_eft_panel_section( $sample ); } ), 'Live EFT must retain eligibility checks' );
preview_check( [] === $writes, 'Preview wrote to the database' );
preview_check( [] === $registry->active_slugs(), 'Preview activated a module' );
remove_filter( 'query', $guard );
// Lift the network/mail guards too: WordPress spawns cron over HTTP on
// shutdown, which otherwise ends the run with a fatal error (non-zero exit).
remove_filter( 'pre_http_request', $no_http );
remove_filter( 'pre_wp_mail', $no_mail );
echo "PASS no persistence, network, email, activation; live guards retained\n";
