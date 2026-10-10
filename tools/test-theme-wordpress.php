<?php
/** wp eval-file tools/test-theme-wordpress.php setup|verify in an isolated WP/WooCommerce install. */
function codela_test_check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }
if ( 'setup' === ( $args[0] ?? '' ) ) {
    wp_set_current_user( 1 );
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    $before = get_template();
    $zip = codela_theme_build_zip();
    codela_test_check( ! is_wp_error( $zip ), 'ZIP creation failed' );
    $upgrader = new Theme_Upgrader( new Automatic_Upgrader_Skin() );
    $result = $upgrader->install( $zip ); wp_delete_file( $zip );
    codela_test_check( true === $result, 'WordPress theme installation failed: ' . print_r($result,true) );
    codela_test_check( $before === get_template(), 'Installing must not activate the theme' );
    $theme = wp_get_theme( 'codela-storefront' );
    codela_test_check( $theme->exists() && ! $theme->errors(), 'WordPress must recognize valid theme' );
    foreach ( [ 'visible', 'hidden', 'catalog', 'search' ] as $visibility ) {
        $p = new WC_Product_Simple(); $p->set_name( 'Kıvrım ' . $visibility ); $p->set_status('publish'); $p->set_regular_price('1250'); $p->set_sku('CDL-'.$visibility); $p->set_catalog_visibility($visibility); $p->save();
    }
    $p = new WC_Product_Simple(); $p->set_name('Kıvrım private'); $p->set_status('draft'); $p->set_sku('CDL-private'); $p->save();
    $p = new WC_Product_Simple(); $p->set_name('Kıvrım password'); $p->set_status('publish'); $p->set_sku('CDL-password'); $p->save(); wp_update_post(['ID'=>$p->get_id(),'post_password'=>'test']);
    switch_theme('codela-storefront');
    echo "ZIP installed through Theme_Upgrader; separate activation confirmed.\n";
} else {
    codela_test_check( wp_is_block_theme() && codela_sf_ready(), 'Theme dependencies and block theme detection' );
    foreach ( ['CDL-visible'=>1,'CDL-search'=>1,'CDL-hidden'=>0,'CDL-catalog'=>0,'CDL-private'=>0,'CDL-password'=>0] as $q=>$count ) {
        $r = new WP_REST_Request('GET','/codela/v1/theme/search');$r->set_param('q',$q);
        $response = rest_do_request($r);
        codela_test_check( 200 === $response->get_status() && count($response->get_data())===$count, 'SKU visibility: '.$q );
    }
    $r=new WP_REST_Request('GET','/codela/v1/theme/search');$r->set_param('q','Kıvrım');
    codela_test_check(count(rest_do_request($r)->get_data())===2,'Title search must honor search visibility');
    $r=new WP_REST_Request('GET','/codela/v1/theme/search');$r->set_param('q','x');
    codela_test_check(rest_do_request($r)->get_status()===400,'Short query validation');
    $r=new WP_REST_Request('GET','/codela/v1/theme/search');$r->set_param('q',str_repeat('x',81));
    codela_test_check(rest_do_request($r)->get_status()===400,'Long query validation');
    $header=do_blocks('<!-- wp:codela/storefront-header /-->');
    codela_test_check(str_contains($header,'sf-panel') && str_contains($header,'data-wp-interactive'),'Header renders interactive shell');
    codela_test_check(!str_contains($header,'wc_store_api'),'No expiring cart nonce in cacheable markup');
    $home=codela_sf_home();codela_test_check(str_contains($home,'sf-hero'),'Product homepage renders');
    $catalog=do_blocks('<!-- wp:woocommerce/legacy-template {"template":"archive-product"} /-->');
    codela_test_check(!str_contains($catalog,"You're using the ClassicTemplate block"),'WooCommerce catalog template recognized');
    wp_set_current_user(1);ob_start();include CODELA_PLUGIN_DIR.'admin/views/partials/settings-theme.php';$admin=ob_get_clean();
    codela_test_check(str_contains($admin,'codela_theme') && str_contains($admin,'operation'),'Theme settings form renders');
    load_textdomain('codela-storefront',get_template_directory().'/languages/tr_TR.mo','tr_TR');
    $visible = wc_get_product(wc_get_product_id_by_sku('CDL-visible'));
    $visible->set_manage_stock(true); $visible->set_stock_quantity(2); $visible->save();
    WC()->cart->empty_cart();
    $request = new WP_REST_Request('POST','/wc/store/v1/cart/add-item');
    $request->set_header('Nonce',wp_create_nonce('wc_store_api')); $request->set_param('id',$visible->get_id()); $request->set_param('quantity',1);
    $response=rest_do_request($request); codela_test_check($response->get_status() >= 200 && $response->get_status() < 300,'Store API add item: ' . wp_json_encode($response->get_data()));
    $item=$response->get_data()['items'][0];
    $request = new WP_REST_Request('POST','/wc/store/v1/cart/update-item');
    $request->set_header('Nonce',wp_create_nonce('wc_store_api')); $request->set_param('key',$item['key']); $request->set_param('quantity',2);
    $response=rest_do_request($request); codela_test_check(200===$response->get_status() && 2===$response->get_data()['items'][0]['quantity'],'Store API quantity');
    $request->set_param('quantity',3); codela_test_check(rest_do_request($request)->get_status()>=400,'Stock limit enforced by WooCommerce');
    $request = new WP_REST_Request('POST','/wc/store/v1/cart/remove-item'); $request->set_header('Nonce',wp_create_nonce('wc_store_api')); $request->set_param('key',$item['key']);
    $response=rest_do_request($request);codela_test_check(200===$response->get_status() && 0===$response->get_data()['items_count'],'Store API remove item');
    echo "REST visibility, query validation, header, homepage, catalog, admin and cart/stock checks passed.\n";
}
