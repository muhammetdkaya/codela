<?php
/**
 * P1-30 acceptance on a real WordPress: sizes and colours of a product in the store app.
 *   wp eval-file tools/test-store-app-options-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Beden ve renk kabulü: ' . $message . ( null === $seen ? '' : ' — ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$settings = get_option( 'codela_settings' );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $settings );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};

$plain = new WC_Product_Simple();
$cloth = new WC_Product_Attribute();
$cloth->set_name( 'Kumaş' );
$cloth->set_options( [ 'Keten' ] );
$cloth->set_visible( true );
$plain->set_props( [ 'name' => 'Seçenek denemesi', 'regular_price' => '200', 'sale_price' => '150', 'manage_stock' => true, 'stock_quantity' => 9, 'status' => 'publish', 'sku' => 'SCN-' . wp_rand(), 'attributes' => [ $cloth ] ] );
$plain->save();
$id   = $plain->get_id();
$set  = static fn( $sizes, $colors = [], $stock = [] ) => $call( 'POST', "products/$id/options", [ 'sizes' => $sizes, 'colors' => $colors, 'stock' => $stock ] );
$kids = static function () use ( $id ): array {
	$out = [];
	foreach ( wc_get_product( $id )->get_children() as $child ) {
		$one = wc_get_product( $child );
		$out[ implode( '|', $one->get_attributes() ) ] = [ $child, (float) $one->get_regular_price(), (float) $one->get_sale_price(), $one->get_manage_stock() ? $one->get_stock_quantity() : null ];
	}
	return $out;
};

// Nothing changes with a wrong field.
foreach ( [ [ range( 1, 9 ) ], [ [ 'S' ], range( 1, 9 ) ], [ [ str_repeat( 'x', 31 ) ] ], [ [ 'S' ], [], [ 'S|' => '-1' ] ], [ [ 'S' ], [], [ 'S|' => 'çok' ] ] ] as $wrong ) {
	$wrong[0] = array_map( 'strval', $wrong[0] );
	$wrong[1] = array_map( 'strval', $wrong[1] ?? [] );
	$expect( 400 === $set( ...$wrong )[0] && 'simple' === wc_get_product( $id )->get_type(), 'Hatalı seçenek kaydedildi.', $wrong );
}

// One product becomes three sizes: price and discount go along, pieces as they were written.
[ $status, $data ] = $set( [ 'S', ' M ', 'L', 's', '' ], [], [ 'S|' => '3', 'M|' => '4', 'L|' => '' ] );
$first = $kids();
$expect( 200 === $status && [ 'S', 'M', 'L' ] === $data['options']['sizes'] && 3 === count( $data['variants'] ), 'Bedenler kurulmadı.', $data );
$expect( [ 200.0, 150.0, 3 ] === array_slice( $first['S'], 1 ) && [ 200.0, 150.0, null ] === array_slice( $first['L'], 1 ), 'Fiyat ya da stok yanlış.', $first );
$whole = wc_get_product( $id );
$expect( $whole->is_type( 'variable' ) && 'publish' === $whole->get_status() && $whole->get_sku() === $plain->get_sku() && isset( $whole->get_attributes()['kumas'] ) && $whole->is_in_stock() && 150.0 === (float) $whole->get_price(), 'Ürünün kendisi bozuldu.' );
$expect( $first === ( $set( [ 'S', 'M', 'L' ], [], [ 'S|' => '3', 'M|' => '4', 'L|' => '' ] ) ? $kids() : [] ), 'Aynı kayıt seçenekleri yeniden kurdu.' );

// A price of its own stays; colours are added without losing what is on the shelf.
$call( 'POST', "products/$id", [ 'variants' => [ $first['M'][0] => [ 'price' => '250', 'sale' => '' ] ] ] );
$set( [ 'S', 'M', 'L' ], [ 'Ekru', 'Siyah' ], [ 'S|Siyah' => '0' ] );
$both = $kids();
$expect( 6 === count( $both ) && $first['S'][0] === $both['S|Ekru'][0] && 3 === $both['S|Ekru'][3] && 0 === $both['S|Siyah'][3], 'Renk eklenince eski bedenler kayboldu.', $both );
$expect( [ $first['M'][0], 250.0, 0.0, 4 ] === $both['M|Ekru'], 'Seçeneğin kendi fiyatı değişti.', $both['M|Ekru'] );
$expect( [ 'S|Ekru', 'S|Siyah', 'M|Ekru', 'M|Siyah', 'L|Ekru', 'L|Siyah' ] === array_keys( $both ), 'Seçeneklerin sırası karıştı.', array_keys( $both ) );

// Another order, one size less, one colour less; then no colour at all.
$set( [ 'M', 'S' ], [ 'Siyah', 'Ekru' ] );
$less = $kids();
$expect( [ 'M|Siyah', 'M|Ekru', 'S|Siyah', 'S|Ekru' ] === array_keys( $less ) && $both['S|Ekru'] === $less['S|Ekru'] && null === get_post( $both['L|Ekru'][0] ), 'Kalan seçenek değişti ya da silinen durdu.', $less );
$set( [ 'M', 'S' ], [ 'Ekru' ] );
$set( [ 'M', 'S' ] );
$sizes = $kids();
$expect( [ 'M', 'S' ] === array_keys( $sizes ) && $both['M|Ekru'][0] === $sizes['M'][0] && 3 === $sizes['S'][3], 'Renkler kalkınca bedenler kayboldu.', $sizes );

// None left: one product again.
$data = $set( [] )[1];
$one  = wc_get_product( $id );
$expect( $one->is_type( 'simple' ) && [ 'sizes' => [], 'colors' => [] ] === array_slice( $data['options'], 0, 2 ) && 7 === $one->get_stock_quantity() && 250.0 === (float) $one->get_price() && isset( $one->get_attributes()['kumas'] ) && ! $one->get_children(), 'Ürün tek parçaya dönmedi.', [ $one->get_stock_quantity(), $one->get_price() ] );

// Options made another way in WordPress are read, never rebuilt.
$set( [ 'S', 'M' ] );
$any = wc_get_product( $kids()['S'][0] );
$any->set_attributes( [ 'beden' => '' ] );
$any->save();
$before = $kids();
$expect( null === $call( 'GET', "products/$id" )[1]['options'] && 409 === $set( [ 'XL' ] )[0] && $before === $kids(), 'WordPress’te kurulan seçenek değişti.' );

// Only someone who may edit products.
$less = static function ( $caps ) { unset( $caps['edit_products'] ); return $caps; };
add_filter( 'user_has_cap', $less, PHP_INT_MAX );
$expect( 403 === $set( [ 'S' ] )[0], 'Ürün yetkisi olmadan seçenek değişti.' );
remove_filter( 'user_has_cap', $less, PHP_INT_MAX );

wc_get_product( $id )->delete( true );
update_option( 'codela_settings', $settings );
WP_CLI::success( "Beden ve renk kabulü geçti ($checked kontrol)." );
