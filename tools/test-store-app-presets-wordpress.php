<?php
/** P1-90. Only on a disposable store with Storefront and the recipe installed. */
use Codela\Includes\StoreApp;
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$expect = static function ( $ok, $why ) { if ( ! $ok ) { WP_CLI::error( $why ); } };
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) get_option( 'codela_settings' ) );
$GLOBALS['wp_rest_server'] = null;
remove_all_filters( 'codela_site_templates' ); // Codela Nokta may stand on this site; its own test covers it.
$call = static function ( $slug = '', $sample = false ) {
	$r = new WP_REST_Request( $slug ? 'POST' : 'GET', '/codela/v1/panel/settings/presets' );
	if ( $slug ) {
		$r->set_param( 'slug', $slug );
		$r->set_param( 'sample', $sample );
	}
	return rest_do_request( $r );
};
wp_set_current_user( 0 );
$expect( 401 === $call( 'giyim' )->get_status(), 'Misafir şablon değiştirdi.' );
wp_set_current_user( get_user_by( 'login', $args[0] )->ID );
$expect( 200 === $call()->get_status() && [ 'ev', 'giyim', 'kozmetik', 'genel' ] === array_keys( $call()->get_data()['choices'] ), 'Şablon sırası.' );
$expect( 403 === $call( 'agency' )->get_status(), 'Ajans göründü.' );
// Another plugin's template: listed by its own name, draws over the front page, and steps back when one of ours is chosen.
$over = false;
$bring = static function ( $all ) use ( &$over ) {
	return $all + [ 'agency' => [ 'name' => 'Sahte', 'set' => '__return_true' ], 'bozuk' => [ 'name' => 'Kapısız' ], 'kapak' => [ 'name' => 'Kapak', 'preview' => 'https://example.test/', 'on' => $over, 'set' => static function ( $on ) use ( &$over ) { $over = $on; } ] ];
};
$expect( [] === (array) $call()->get_data()['more'] && '' === codela_site_template(), 'Kimse getirmeden şablon var.' );
add_filter( 'codela_site_templates', $bring );
$front = get_option( 'page_on_front' );
$expect( 403 === $call( 'kapak' )->get_status() && [] === (array) $call()->get_data()['more'] && ! $over, 'Mağaza sahibi getirilen şablonu gördü ya da seçti.' );
wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0]->ID );
$expect( [ 'ev', 'giyim', 'kozmetik', 'genel', 'kapak' ] === array_keys( $call()->get_data()['choices'] ), 'Getirilen şablon listede değil ya da bozuğu girdi.' );
$expect( 200 === $call( 'kapak' )->get_status() && $over && 'kapak' === $call()->get_data()['current'] && 'https://example.test/' === codela_site_look() && $front === get_option( 'page_on_front' ), 'Getirilen şablon seçilemedi ya da sayfa değişti.' );
$expect( 200 === $call( 'genel' )->get_status() && ! $over && home_url( '/' ) === codela_site_look() && 'genel' === $call()->get_data()['current'], 'Mağaza şablonu seçilince kapak kaldı.' );
wp_set_current_user( get_user_by( 'login', $args[0] )->ID );
remove_filter( 'codela_site_templates', $bring );
$own = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Kendi sayfam', 'post_content' => 'Kendi yazım' ] );
$mode = get_option( 'codela_theme_settings' )['site_experience'] ?? null;
$goods = get_posts( [ 'post_type' => 'product', 'numberposts' => -1, 'fields' => 'ids' ] );
$orders = wc_get_orders( [ 'limit' => -1, 'return' => 'ids' ] );
$before = get_option( 'page_on_front' );
$result = $call( 'giyim' );
$expect( 200 === $result->get_status(), 'Giyim açılamadı. ' . wp_json_encode( $result->get_data() ) );
$first = (int) get_option( 'page_on_front' );
$expect( $first && $first !== (int) $before && 'giyim' === $call()->get_data()['current'], 'Ana sayfa.' );
$expect( $goods === get_posts( [ 'post_type' => 'product', 'numberposts' => -1, 'fields' => 'ids' ] ), 'İstenmeden ürün eklendi.' );
wp_update_post( [ 'ID' => $first, 'post_title' => 'Benim değiştirdiğim başlık' ] );
$expect( 200 === $call( 'kozmetik', true )->get_status() && $first !== (int) get_option( 'page_on_front' ), 'Kozmetik kurulamadı.' );
$state = get_option( 'codela_storefront_demo' );
$expect( 6 === count( $state['product'] ) && ! empty( $state['category']['cilt-bakimi'] ), 'Örnekler.' );
$expect( 200 === $call( 'giyim' )->get_status() && $first === (int) get_option( 'page_on_front' ) && 'Benim değiştirdiğim başlık' === get_the_title( $first ), 'Önceki sayfa korunmadı.' );
$expect( 'Kendi yazım' === get_post_field( 'post_content', $own ) && 'publish' === get_post_status( $own ) && $mode === ( get_option( 'codela_theme_settings' )['site_experience'] ?? null ), 'Kişinin yazısı veya site tipi değişti.' );
$expect( ! array_diff( $goods, get_posts( [ 'post_type' => 'product', 'numberposts' => -1, 'fields' => 'ids' ] ) ) && $orders === wc_get_orders( [ 'limit' => -1, 'return' => 'ids' ] ), 'Ürün veya sipariş değişti.' );
$expect( 200 === $call( 'ev' )->get_status(), 'Ev şablonuna dönülemedi.' );
WP_CLI::success( 'Dört şablon, seçim, örnek ürünler, geri dönüş ve koruma.' );
