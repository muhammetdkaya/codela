<?php
/**
 * P1-54 acceptance on a real WordPress: products brought from a file and from Shopier.
 *   wp eval-file tools/test-store-app-bring-wordpress.php <owner-login>
 *
 * Shopier and the pictures are imitated (tools/fake-shopier.php); nothing leaves the site.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;
use Codela\Modules\ProductImport\Bring;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
require_once __DIR__ . '/fake-shopier.php';
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Ürün getirme kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_market_trendyol', 'codela_market_n11', 'woocommerce_currency' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
delete_option( 'codela_bring' );
delete_option( 'codela_market_n11' );
delete_option( 'codela_market_trendyol' );
update_option( 'woocommerce_currency', 'TRY' );
Codela\Core\ModuleRegistry::instance()->flush();
$shop = new Codela_Fake_Shopier();
add_filter( 'pre_http_request', [ $shop, 'answer' ], PHP_INT_MAX, 3 );
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $set = [] ) { $request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path ); foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); } $response = rest_do_request( $request ); return [ $response->get_status(), $response->get_data() ]; };
$mark  = 'Getir' . wp_rand( 1000, 9999 );
$mine  = static fn(): array => get_posts( [ 'post_type' => 'product', 'post_status' => [ 'publish', 'draft', 'trash' ], 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_codela_bring_job', 'orderby' => 'ID', 'order' => 'ASC' ] );
$named = static function ( string $name ) use ( $mark ) { $ids = get_posts( [ 'post_type' => 'product', 'post_status' => [ 'publish', 'draft' ], 'title' => $name, 'fields' => 'ids', 'numberposts' => 5 ] ); return 1 === count( $ids ) ? wc_get_product( $ids[0] ) : null; };
$one   = static fn( array $more = [] ) => $more + [ 'size' => '', 'color' => '', 'price' => '100', 'sale' => '', 'stock' => '5', 'sku' => '', 'code' => '', 'photo' => '' ];
$file  = static function ( array $items, bool $live = true ) use ( $call ) { [ $status, $said ] = $call( 'POST', 'bring/file', [ 'name' => 'liste.xlsx', 'count' => count( $items ), 'live' => $live ] ); if ( 200 !== $status ) { return [ $status, $said ]; } foreach ( array_chunk( $items, 25 ) as $part ) { $call( 'POST', 'bring/items', [ 'job' => $said['job']['id'], 'items' => $part ] ); } return $call( 'POST', 'bring/go', [ 'job' => $said['job']['id'], 'live' => $live ] ); };
$run   = static function ( int $most = 300 ) use ( $call ): array { for ( $n = 0; $n < $most; $n++ ) { $job = $call( 'GET', 'bring' )[1]['job']; if ( ! $job || ! in_array( $job['state'], [ 'run', 'undo' ], true ) ) { return (array) $job; } $call( 'POST', 'bring/step', [ 'job' => $job['id'] ] ); } return (array) $job; };
$made  = [];

/* ---- Who may, and nothing before. */
wp_set_current_user( 0 );
foreach ( [ [ 'GET', 'bring' ], [ 'POST', 'bring/file' ], [ 'POST', 'bring/shopier' ], [ 'POST', 'bring/undo' ] ] as [ $method, $path ] ) { $expect( in_array( $call( $method, $path, [ 'count' => 1, 'key' => 'x', 'job' => 'aaaaaaaaaaaa' ] )[0], [ 401, 403 ], true ), "Kapı açık: $path" ); }
wp_set_current_user( $owner->ID );
$expect( [ 'job' => null ] === $call( 'GET', 'bring' )[1] && ! codela_is_module_active( 'product-import' ), 'Başlamadan iş görünüyor.' );

/* ---- A file. */
$items = [
	[ 'ref' => "$mark-G", 'name' => "$mark Keten Gömlek", 'about' => '<p>Rahat <script>alert(1)</script><b>kesim</b></p>', 'photos' => [ 'https://cdn.a.example/1.png', 'https://cdn.a.example/2.png', 'javascript:alert(1)', 'https://cdn.a.example/1.png' ], 'sorts' => [ "$mark Giyim > Gömlek" ], 'options' => [
		$one( [ 'size' => 'S', 'color' => 'Beyaz', 'price' => '999.90', 'sale' => '799.90', 'stock' => '3', 'sku' => "$mark-GS", 'code' => '8690000000017', 'photo' => 'https://cdn.a.example/1.png' ] ),
		$one( [ 'size' => 'M', 'color' => 'Beyaz', 'price' => '999.90', 'sale' => '799.90', 'stock' => '0', 'sku' => "$mark-GM", 'photo' => 'https://cdn.a.example/1.png' ] ),
		$one( [ 'size' => 'M', 'color' => 'Siyah, mat', 'price' => '1099', 'stock' => '2', 'sku' => "$mark-GMS", 'photo' => 'https://cdn.a.example/3.png' ] ),
		$one( [ 'size' => 'm', 'color' => 'siyah mat', 'price' => '5' ] ),
	] ],
	[ 'ref' => '', 'name' => "$mark Seramik & Kupa", 'photos' => [ 'https://cdn.a.example/yok.png' ], 'sorts' => [ "$mark Ev" ], 'options' => [ $one( [ 'price' => '249.5', 'stock' => '' ] ) ] ],
	[ 'ref' => '', 'name' => "$mark Fiyatsız", 'options' => [ $one( [ 'price' => '' ] ) ] ],
	[ 'ref' => '', 'name' => "$mark Uzun", 'about' => str_repeat( 'Uzun açıklama. ', 200 ), 'photos' => [ 'https://cdn.a.example/sahte.png' ], 'options' => [ $one( [ 'price' => '10', 'sale' => '12', 'sku' => "$mark-GS" ] ) ] ],
	[ 'ref' => '', 'name' => '   ', 'options' => [ $one() ] ],
	[ 'ref' => '', 'name' => "$mark Seramik & Kupa", 'options' => [ $one() ] ],
];
$shop->gone = [ 'https://cdn.a.example/yok.png' ];
[ $status, $said ] = $file( $items );
$expect( 200 === $status && 'run' === $said['job']['state'] && codela_is_module_active( 'product-import' ) && wp_next_scheduled( 'codela_bring_step' ), 'İş başlamadı.', $said );
$expect( 409 === $call( 'POST', 'bring/file', [ 'count' => 1 ] )[0], 'Sürerken ikinci iş başladı.' );
$job = $run();
$expect( ! codela_is_module_active( 'product-import' ) && ! wp_next_scheduled( 'codela_bring_step' ) && false === get_option( 'codela_bring_0' ), 'Bitince kapanmadı.', $job );
$shirt = $named( "$mark Keten Gömlek" );
$expect( $shirt instanceof WC_Product_Variable && 'publish' === $shirt->get_status() && 3 === count( $shirt->get_children() ) && 2 === count( $shirt->get_gallery_image_ids() ) + 1 && ! str_contains( $shirt->get_short_description(), 'script' ) && str_contains( $shirt->get_short_description(), '<b>kesim</b>' ), 'Seçenekli ürün yanlış.', $shirt ? [ $shirt->get_status(), $shirt->get_children(), $shirt->get_gallery_image_ids(), $shirt->get_short_description() ] : $job );
$detail = $call( 'GET', 'products/' . $shirt->get_id() )[1];
$expect( $detail['options'] && [ 'S', 'M' ] === $detail['options']['sizes'] && [ 'Beyaz', 'Siyah mat' ] === $detail['options']['colors'] && [ 'S|Beyaz' => 3, 'M|Beyaz' => 0, 'M|Siyah mat' => 2 ] === (array) $detail['options']['stock'], 'Panel seçenekleri tanımıyor.', $detail['options'] );
$small = array_map( 'wc_get_product', $shirt->get_children() );
$expect( [ [ '999.90', '799.90', "$mark-GS" ], [ '999.90', '799.90', "$mark-GM" ], [ '1099.00', '', "$mark-GMS" ] ] === array_map( static fn( $v ) => [ wc_format_decimal( $v->get_regular_price( 'edit' ), 2 ), $v->get_sale_price( 'edit' ) ? wc_format_decimal( $v->get_sale_price( 'edit' ), 2 ) : '', $v->get_sku( 'edit' ) ], $small ) && ! $small[0]->get_image_id( 'edit' ) && $small[2]->get_image_id( 'edit' ), 'Seçeneklerin fiyatı ya da kodu yanlış.' );
$expect( 'instock' === $small[0]->get_stock_status() && 'outofstock' === $small[1]->get_stock_status() && ( ! method_exists( $small[0], 'get_global_unique_id' ) || '8690000000017' === $small[0]->get_global_unique_id( 'edit' ) ), 'Seçeneklerin stoğu ya da barkodu yanlış.' );
$terms = get_the_terms( $shirt->get_id(), 'product_cat' );
$expect( 1 === count( $terms ) && 'Gömlek' === $terms[0]->name && "$mark Giyim" === get_term( $terms[0]->parent )->name, 'Kategori yolu kurulmadı.', $terms );
$cup = $named( "$mark Seramik & Kupa" ) ?: $named( "$mark Seramik &amp; Kupa" );
$expect( $cup && 'publish' === $cup->get_status() && 249.5 === (float) $cup->get_price() && ! $cup->get_manage_stock() && $cup->is_in_stock() && ! $cup->get_image_id(), 'Basit ürün yanlış.', $job );
$expect( 'draft' === $named( "$mark Fiyatsız" )->get_status(), 'Fiyatsız ürün yayına çıktı.' );
$expect( null === $named( "$mark Uzun" ) && 2 === $job['had'], 'Kodu mağazada olan ürün ikinci kez geldi.', $job );
$expect( 3 === $job['made'] && 1 === $job['draft'] && 1 === $job['bare'] && 6 === $job['all'], 'Sayılar yanlış.', $job );

/* ---- The same file again; a new one with a long text, a picture that is none, and a price above its sale. */
$before = count( $mine() );
$file( $items ); $job = $run();
$expect( 0 === $job['made'] && 5 === $job['had'] && $before === count( $mine() ), 'Aynı dosya ikinci kez ürün yarattı.', $job );
$items[3]['options'][0]['sku'] = "$mark-UZUN";
$file( [ $items[3] ], false ); $job = $run();
$long = $named( "$mark Uzun" );
$expect( 1 === $job['made'] && 1 === $job['bare'] && $long && 'draft' === $long->get_status() && '' === $long->get_sale_price() && strlen( $long->get_description() ) > 2000 && strlen( $long->get_short_description() ) < 700 && "$mark-UZUN" === $long->get_sku(), 'Uzun açıklama ya da taslak seçimi yanlış.', $job );

/* ---- Taking it back: what was sold stays. */
$sold = [ [ 'name' => "$mark Satılan", 'options' => [ $one() ] ], [ 'name' => "$mark Satılmayan", 'options' => [ $one() ] ] ];
$file( $sold ); $job = $run();
update_post_meta( $named( "$mark Satılan" )->get_id(), 'total_sales', 1 );
$expect( 409 === $call( 'POST', 'bring/undo', [ 'job' => 'aaaaaaaaaaaa' ] )[0], 'Başka işin ürünleri geri alındı.' );
$expect( 'undo' === $call( 'POST', 'bring/undo', [ 'job' => $job['id'] ] )[1]['job']['state'], 'Geri alma başlamadı.' );
$job = $run();
$expect( 'undone' === $job['state'] && 1 === $job['made'] && $named( "$mark Satılan" ) && ! $named( "$mark Satılmayan" ) && $named( "$mark Uzun" ) && ! codela_is_module_active( 'product-import' ), 'Geri alma yanlış.', $job );
$file( $sold ); $job = $run();
$expect( 1 === $job['made'] && 1 === $job['had'], 'Çöpteki ürün yeniden getirilemiyor.', $job );

/* ---- Many at once: the clock alone finishes it. A product that stops the work twice is passed over. */
$many = [];
for ( $n = 0; $n < 60; $n++ ) { $many[] = [ 'ref' => "$mark-T$n", 'name' => "$mark Toplu $n", 'options' => [ $one( [ 'sku' => "$mark-T$n" ] ) ] ]; }
$file( $many );
$half = get_option( 'codela_bring' ); $half['tried'] = 2; update_option( 'codela_bring', $half );
wp_set_current_user( 0 );
for ( $n = 0; $n < 40 && Bring::linked(); $n++ ) { Bring::later(); }
$expect( 0 === get_current_user_id(), 'Saat, işi başlatanın yerinde kaldı.' );
wp_set_current_user( $owner->ID );
$job = $call( 'GET', 'bring' )[1]['job'];
$expect( 'done' === $job['state'] && 59 === $job['made'] && 1 === $job['missed'] && 'broke' === $job['bad'][0]['why'] && 60 === $job['done'] && 'publish' === $named( "$mark Toplu 59" )->get_status() && $owner->ID === (int) get_post( $named( "$mark Toplu 59" )->get_id() )->post_author, 'Toplu iş bitmedi.', $job );

/* ---- Stopping. */
$file( array_map( static fn( $n ) => [ 'name' => "$mark Yarım $n", 'options' => [ $one() ] ], range( 1, 30 ) ) );
$job = $call( 'GET', 'bring' )[1]['job'];
$expect( 'done' === $call( 'POST', 'bring/stop', [ 'job' => $job['id'] ] )[1]['job']['state'] && ! Bring::linked() && false === get_option( 'codela_bring_0' ), 'Durmadı.' );

/* ---- Shopier. */
$look = static fn( string $key = Codela_Fake_Shopier::KEY ) => $call( 'POST', 'bring/shopier', [ 'key' => $key ] );
$expect( 'panel_bring_key' === $look( 'kısa' )[1]['code'] && 'panel_bring_key' === $look( str_repeat( 'x', 40 ) )[1]['code'] && 'panel_bring_none' === $look()[1]['code'], 'Yanlış anahtar ya da boş mağaza kabul edildi.', $look() );
foreach ( [ '403' => 'panel_bring_shut', '429' => 'panel_bring_down', '500' => 'panel_bring_down', 'down' => 'panel_bring_down' ] as $mood => $code ) { $shop->mood = (string) $mood; $expect( $code === $look()[1]['code'], "Shopier $mood yanlış okundu." ); }
$shop->mood = '';
$base = wp_rand( 1000000, 8000000 );
for ( $n = 0; $n < 57; $n++ ) { $shop->products[] = Codela_Fake_Shopier::product( $base + $n, [ 'title' => "$mark Kolye $n" ] ); }
$shop->products[0] = Codela_Fake_Shopier::product( $base, [ 'title' => "$mark Yüzük", 'priceData' => [ 'price' => '500.00', 'discount' => true, 'discountedPrice' => '450.00' ], 'variants' => [
	[ 'variationTitle' => [ 'Beden', 'Renk' ], 'selectionTitle' => [ '14', 'Altın' ], 'stockQuantity' => 2, 'media' => [ [ 'url' => 'https://cdn.shopier.example/altin.png' ] ], 'priceData' => [ 'price' => '500.00' ] ],
	[ 'variationTitle' => [ 'Beden', 'Renk' ], 'selectionTitle' => [ '16', 'Gümüş' ], 'stockQuantity' => 0, 'media' => [], 'priceData' => [ 'price' => '350.00' ] ],
] ] );
$shop->products[1] = Codela_Fake_Shopier::product( $base + 1, [ 'title' => "$mark Kalıp", 'type' => 'digital', 'media' => [] ] );
[ $status, $said ] = $look( '  ' . Codela_Fake_Shopier::KEY . ' ' );
$expect( 200 === $status && 57 === $said['job']['all'] && 'ready' === $said['job']['state'] && 20 === count( $said['first'] ) && [ 'name' => "$mark Yüzük", 'photo' => "https://cdn.shopier.example/$base-1.png", 'price' => '450.00', 'many' => 2 ] === $said['first'][0] && ! codela_is_module_active( 'product-import' ), 'Shopier listesi yanlış.', $said );
$expect( ! str_contains( wp_json_encode( [ $said, $call( 'GET', 'bring' ), get_option( 'codela_bring' ) ] ), Codela_Fake_Shopier::KEY ), 'Shopier anahtarı açıkta.' );
$expect( 200 === $call( 'POST', 'bring/go', [ 'job' => $said['job']['id'] ] )[0], 'Shopier işi başlamadı.' );
$shop->mood = '429';
$call( 'POST', 'bring/step', [ 'job' => $said['job']['id'] ] );
$expect( 'down' === $call( 'GET', 'bring' )[1]['job']['why'] && Bring::linked(), 'Shopier bekletince iş koptu.', $call( 'GET', 'bring' ) );
$shop->mood = '';
$job = $run();
$expect( 'done' === $job['state'] && 57 === $job['made'] && '' === get_option( 'codela_bring' )['key'], 'Shopier ürünleri gelmedi ya da anahtar duruyor.', $job );
$ring = $named( "$mark Yüzük" );
$pair = array_map( 'wc_get_product', $ring->get_children() );
$expect( [ '500.00 450.00 2', '350.00  0' ] === array_map( static fn( $v ) => wc_format_decimal( $v->get_regular_price(), 2 ) . ' ' . ( $v->get_sale_price() ? wc_format_decimal( $v->get_sale_price(), 2 ) : '' ) . ' ' . $v->get_stock_quantity(), $pair ) && [ 'beden' => '14', 'renk' => 'Altın' ] === $pair[0]->get_attributes() && $pair[0]->get_image_id( 'edit' ), 'Shopier seçenekleri yanlış.', array_map( static fn( $v ) => [ $v->get_attributes(), $v->get_regular_price(), $v->get_sale_price() ], $pair ) );
$expect( $named( "$mark Kalıp" )->is_virtual() && ! $named( "$mark Kolye 5" )->is_virtual() && 2 === count( $named( "$mark Kolye 5" )->get_gallery_image_ids() ) + 1 && str_contains( (string) get_post_meta( $named( "$mark Kolye 5" )->get_image_id(), '_wp_attachment_image_alt', true ), 'Kolye 5' ), 'Dijital ürün ya da fotoğraf sırası yanlış.' );
$said = $look()[1]; $call( 'POST', 'bring/go', [ 'job' => $said['job']['id'] ] ); $job = $run();
$expect( 0 === $job['made'] && 57 === $job['had'], 'Shopier ikinci kez aynı ürünleri getirdi.', $job );
$shop->products[] = Codela_Fake_Shopier::product( $base + 99, [ 'title' => "$mark Yeni Kolye" ] );
$said = $look()[1]; $call( 'POST', 'bring/go', [ 'job' => $said['job']['id'] ] ); $shop->mood = '401'; $job = $run();
$expect( 'done' === $job['state'] && 'key' === $job['why'] && ! Bring::linked(), 'Geçersiz kalan anahtar işi bitirmedi.', $job );

/* P1-83. Connected stores only. A preview reads a catalog and never writes stock, prices or products. */
$preview = static fn( string $firm, int $page = 0 ) => $call( 'POST', 'bring/market', [ 'firm' => $firm, 'page' => $page ] );
wp_set_current_user( 0 );
$expect( 401 === $preview( 'trendyol' )[0], 'Ziyaretçiye pazaryeri açıldı.' );
wp_set_current_user( $owner->ID );
$expect( 404 === $preview( 'trendyol' )[0], 'Bağlı olmayan pazaryeri açıldı.' );
$sent = [];
$ask = wp_rand( 10, 90 );
$fake = static function ( $prior, $args, $url ) use ( &$sent, $mark, $ask ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! in_array( $host, [ 'apigw.trendyol.com', 'api.n11.com' ], true ) ) { return $prior; }
	$sent[] = $args['method'];
	$variant = static fn( $n ) => [ 'barcode' => $mark . $n, 'stockCode' => $mark . '-' . $n, 'stock' => [ 'quantity' => $n ], 'price' => [ 'salePrice' => $ask, 'listPrice' => $ask + 1 ], 'attributes' => [ [ 'attributeName' => 'Beden', 'attributeValue' => 'No' . $n ] ] ];
	$one = [ 'title' => "$mark Üst", 'contentId' => $mark, 'variants' => [ $variant( 1 ), $variant( 2 ), [ 'archived' => true ] + $variant( 3 ) ] ];
	$two = [ 'title' => "$mark Alt", 'n11ProductId' => $mark, 'stockCode' => "$mark-4", 'quantity' => 3, 'currencyType' => 'TL', 'salePrice' => $ask, 'status' => 'Active' ];
	$rows = 'api.n11.com' === $host ? [ $two, [ 'sender' => 'N11' ] + $two, [ 'status' => 'Suspended' ] + $two ] : [ $one ];
	return [ 'response' => [ 'code' => 200 ], 'body' => wp_json_encode( [ 'content' => $rows, 'totalPages' => 2 ] ), 'headers' => [] ];
};
add_filter( 'pre_http_request', $fake, PHP_INT_MAX, 3 );
$identity = wp_generate_uuid4();
foreach ( [ 'trendyol', 'n11' ] as $firm ) {
	update_option( 'codela_market_' . $firm, [ 'seller' => $mark, 'secret' => codela_encrypt_secret( wp_json_encode( [ 'key' => $identity, 'secret' => wp_generate_uuid4() ] ) ) ] );
}
Codela\Core\ModuleRegistry::instance()->activate( 'marketplaces' );
$initial = $mine();
[ $status, $ty ] = $preview( 'trendyol' );
$expect( 200 === $status && 1 === count( $ty['items'] ) && 2 === count( $ty['items'][0]['options'] ) && $ty['more'], 'Trendyol ürün ve beden ayrımı hatalı.' );
$pick = $ty['items'][0]['options'][1];
$expect( 'No2' === $pick['size'] && '2' === $pick['stock'] && (float) $pick['sale'] === (float) $ask && '' === $pick['code'], 'Beden, stok, satış fiyatı veya barkod yanlış.' );
[ $status, $nn ] = $preview( 'n11', 1 );
$expect( 200 === $status && 1 === count( $nn['items'] ) && ! $nn['more'] && "$mark-4" === $nn['items'][0]['options'][0]['sku'], 'N11 satıcı ürünü ya da son sayfa hatalı.' );
$expect( $initial === $mine() && ! str_contains( wp_json_encode( [ $nn, $ty ] ), $identity ) && [ 'GET', 'GET' ] === $sent, 'Önizleme bir şey yazdı veya bağlantı bilgisi taşıdı.' );
$expect( 400 === $preview( 'other' )[0] && 400 === $preview( 'n11', -1 )[0], 'Tanınmayan firma veya sayfa açıldı.' );
$file( [ ...$ty['items'], ...$nn['items'] ], false );
$got = $run();
$expect( 2 === $got['made'] && 2 === $got['draft'] && 2 === count( $named( "$mark Üst" )->get_children() ), 'Önizlemedeki ürünler taslak olarak gelmedi.' );
$file( $nn['items'], false );
$expect( 1 === $run()['had'] && [ 'GET', 'GET' ] === $sent, 'Yeniden aktarım ürünü tekrarladı veya dışarı yazdı.' );
remove_filter( 'pre_http_request', $fake, PHP_INT_MAX );

/* Clean up. */
global $wpdb;
foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'product', 'attachment' ) AND ( post_title LIKE %s )", $wpdb->esc_like( $mark ) . '%' ) ) as $id ) { $product = wc_get_product( $id ); $product ? $product->delete( true ) : wp_delete_attachment( $id, true ); }
foreach ( get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'name__like' => $mark ] ) as $term ) { foreach ( get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'parent' => $term->term_id ] ) as $child ) { wp_delete_term( $child->term_id, 'product_cat' ); } wp_delete_term( $term->term_id, 'product_cat' ); }
$takı = get_term_by( 'name', 'Takı', 'product_cat' ); if ( $takı && ! $takı->count ) { wp_delete_term( $takı->term_id, 'product_cat' ); }
delete_option( 'codela_bring' );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
Codela\Core\ModuleRegistry::instance()->flush();
WP_CLI::success( "Ürün getirme kabulü geçti ($checked kontrol)." );
