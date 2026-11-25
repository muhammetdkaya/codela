<?php
/** Full test-cleanup regression runs only AFTER the public browser acceptance. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function preset_test_check( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
}

// WP-CLI starts without an authenticated user. Exercise the same privileges
// as the administrator who invokes the real installer/reset endpoints.
wp_set_current_user( 1 );
preset_test_check( current_user_can( 'manage_options' ) && current_user_can( 'publish_pages' ),
    'Isolated cleanup fixture uses an authorized administrator' );

$state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
$commerce_state = get_option( CODELA_DEMO_STATE, [] );
preset_test_check( ! empty( $state['done'] ) && ! empty( $commerce_state['done'] ),
    'Both presets remain installed before the isolated cleanup phase' );
$merchant = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 's' => 'Merchant page', 'posts_per_page' => 10 ] );
$merchant_id = 0;
foreach ( $merchant as $post ) {
    if ( 'KEEP THIS CONTENT' === get_post_field( 'post_content', $post->ID ) ) { $merchant_id = (int) $post->ID; }
}
preset_test_check( $merchant_id > 0, 'Merchant-owned page exists' );
$merchant_product_id = 0;
$products = get_posts( [ 'post_type' => 'product', 'post_status' => 'publish', 's' => 'Merchant product', 'posts_per_page' => 20 ] );
foreach ( $products as $product ) {
    if ( ! get_post_meta( $product->ID, '_codela_demo_key', true ) ) { $merchant_product_id = (int) $product->ID; }
}
preset_test_check( $merchant_product_id > 0, 'Unowned WooCommerce product exists' );
$checkout = wc_get_page_id( 'checkout' );
$cart = wc_get_page_id( 'cart' );
$shop = wc_get_page_id( 'shop' );
$myaccount = wc_get_page_id( 'myaccount' );
$merchant_content = get_post_field( 'post_content', $merchant_id );

// A stale legacy preview is a Codela-owned row and must be pruned once.
$old_preview = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'private',
    'post_title' => 'Legacy private preview',
    'meta_input' => [ '_codela_agency_preview_version' => '3',
        '_codela_agency_preview_source' => (string) $state['pages']['home'] ] ], true );
preset_test_check( ! is_wp_error( $old_preview ) && $old_preview, 'Legacy preview fixture created' );
$agency_plan = codela_preset_reset_plan( 'agency' );
preset_test_check( in_array( $old_preview, $agency_plan['owned']['preview'], true ), 'Plan locates old preview' );
$agency_signature = codela_preset_reset_signature( $agency_plan );
preset_test_check( get_post( $old_preview ) !== null, 'Plan is read-only' );
$rejected = false;
try { codela_preset_reset_execute( 'agency', 'test', 'invalid-signature' ); }
catch ( RuntimeException $error ) { $rejected = true; }
preset_test_check( $rejected && get_post( $old_preview ), 'Stale confirmation never deletes data' );
$agency_result = codela_preset_reset_execute( 'agency', 'test', $agency_signature );
preset_test_check( 'test' === $agency_result['mode']
    && null === get_post( $old_preview )
    && [] === get_option( CODELA_AGENCY_DEMO_STATE, [] ), 'Agency reset removes its journal and legacy preview' );
preset_test_check( 'KEEP THIS CONTENT' === get_post_field( 'post_content', $merchant_id )
    && wc_get_product( $merchant_product_id ), 'Agency reset preserves unrelated merchant data' );

// After reset an owned starter is recreated, but no ordinary slug is adopted.
$agency_result = codela_agency_demo_step( true );
preset_test_check( empty( $agency_result['error'] ), 'Agency clean installer starts again' );
for ( $i = 0; $i < 12 && empty( $agency_result['done'] ); ++$i ) {
    $agency_result = codela_agency_demo_step( true );
    preset_test_check( empty( $agency_result['error'] ), 'Agency clean reinstall: ' . ( $agency_result['error'] ?? '' ) );
}
preset_test_check( ! empty( $agency_result['done'] ), 'Clean Agency starter can be fully reinstalled' );
$new_agency_state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
foreach ( [ 'home', 'hizmetler', 'hakkimizda', 'iletisim' ] as $key ) {
    $id = (int) ( $new_agency_state['pages'][ $key ] ?? 0 );
    preset_test_check( $id > 0 && get_post( $id )
        && get_post_meta( $id, '_codela_agency_demo_key', true ) === 'codela-agency-starter:1:' . $key,
        'Clean Agency install owns its newly created ' . $key . ' page' );
}

preset_test_check( codela_theme_preset_is_active( 'agency' ),
    'Configured fresh installation activates the verified Agency homepage' );
foreach ( $new_agency_state['pages'] as $id ) {
    preset_test_check( 'publish' === get_post_status( $id )
        && '' === get_post_meta( $id, '_codela_preset_suspended', true ), 'Configured installation restores staged page' );
}
foreach ( $commerce_state['page'] as $id ) {
    preset_test_check( 'draft' === get_post_status( $id )
        && 'commerce' === get_post_meta( $id, '_codela_preset_suspended', true ), 'Configured install suspends former template pages' );
}

$commerce_plan = codela_preset_reset_plan( 'commerce' );
preset_test_check( count( $commerce_plan['owned']['product'] ) === 10
    && count( $commerce_plan['owned']['attachment'] ) === 10
    && count( $commerce_plan['owned']['category'] ) > 0, 'Commerce inventory contains tagged product, image and category samples' );
preset_test_check( ! $commerce_plan['blocked'], 'Standalone demo samples after fixture order cleanup: ' . implode( ' | ', $commerce_plan['blocked'] ) );
$commerce_result = codela_preset_reset_execute( 'commerce', 'test', codela_preset_reset_signature( $commerce_plan ) );
preset_test_check( 'test' === $commerce_result['mode']
    && [] === get_option( CODELA_DEMO_STATE, [] ), 'Commerce sample installer journal cleared after cleanup' );
preset_test_check( wc_get_product( $merchant_product_id ) !== false
    && get_post_field( 'post_content', $merchant_id ) === $merchant_content
    && $checkout === wc_get_page_id( 'checkout' ) && $cart === wc_get_page_id( 'cart' )
    && $shop === wc_get_page_id( 'shop' ) && $myaccount === wc_get_page_id( 'myaccount' ),
    'Checkout/cart/shop/account, merchant product and own page remain untouched' );
$after_plan = codela_preset_reset_plan( 'commerce' );
preset_test_check( ! $after_plan['owned']['product']
    && ! $after_plan['owned']['attachment']
    && ! $after_plan['owned']['category'], 'Sample products/images/categories do not accumulate after repeated resets' );
preset_test_check( (int) get_option( 'page_on_front' ) !== (int) ( $commerce_state['page']['home'] ?? 0 ),
    'Reset never leaves a deleted sample homepage assigned' );

// A separate tagged fixture remains in the database with a real order,
// proving cleanup is blocked without requiring that order to be deleted.
$manifest = codela_theme_demo_manifest();
$sold = new WC_Product_Simple();
$sold->set_name( 'Codela order safety fixture' );
$sold->set_sku( 'CDL-SAFETY-ORDER' );
$sold->set_regular_price( '5' );
$sold->set_status( 'publish' );
$sold_id = $sold->save();
update_post_meta( $sold_id, '_codela_demo_key',
    $manifest['id'] . ':' . $manifest['version'] . ':product:order-safety' );
$order = wc_create_order();
$order->add_product( wc_get_product( $sold_id ), 1 );
$order->save();
$blocked_plan = codela_preset_reset_plan( 'commerce' );
preset_test_check( in_array( $sold_id, $blocked_plan['owned']['product'], true )
    && ! empty( $blocked_plan['blocked'] ), 'Live order-linked samples block destructive test reset' );
$blocked = false;
try { codela_preset_reset_execute( 'commerce', 'test', codela_preset_reset_signature( $blocked_plan ) ); }
catch ( RuntimeException $error ) { $blocked = true; }
preset_test_check( $blocked && wc_get_product( $sold_id ) && wc_get_order( $order->get_id() ),
    'Rejected cleanup preserves the real order and its linked product' );


echo "Codela preset cleanup confirmed: legacy preview removal, order protection, real merchant preservation, zero sample image buildup, clean Agency reinstall.\n";
