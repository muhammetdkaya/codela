<?php
/**
 * P1-37 acceptance on a real WordPress: Yorumlar in the store app.
 *   wp eval-file tools/test-store-app-reviews-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppNotices;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Yorum kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'woocommerce_enable_reviews' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'woocommerce_enable_reviews', 'yes' );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . strtok( $path, '?' ) );
	parse_str( (string) wp_parse_url( $path, PHP_URL_QUERY ), $query );
	foreach ( $query + $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$job = static fn(): int => (int) ( array_values( array_filter( $call( 'GET', 'home' )[1]['jobs'], static fn( $line ) => 'review' === $line['kind'] ) )[0]['count'] ?? 0 );

$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Yorum & deneme', 'regular_price' => '100', 'reviews_allowed' => true ] );
$product->save();
$pid    = $product->get_id();
$write  = static function ( string $name, int $stars, string $text, bool $bought ) use ( $pid ): int {
	$id = wp_insert_comment( [ 'comment_post_ID' => $pid, 'comment_type' => 'review', 'comment_author' => $name, 'comment_author_email' => 'yorum-deneme@example.com', 'comment_content' => $text, 'comment_approved' => 0 ] );
	update_comment_meta( $id, 'rating', $stars );
	update_comment_meta( $id, 'verified', $bought ? 1 : 0 );
	return $id;
};
$before = $job();
$good   = $write( 'Selin & Ela', 5, "Çok güzel\n<script>x</script>geldi", true );
$bad    = $write( 'Mert', 2, 'Rengi soluk', false );
$list   = $call( 'GET', "reviews?product=$pid" )[1];
$expect( [ $bad, $good ] === array_column( $list['rows'], 'id' ) && [ true, true ] === array_column( $list['rows'], 'waiting' ) && [ false, true ] === array_column( $list['rows'], 'bought' ) && 'Selin & Ela' === $list['rows'][1]['name'] && 'Yorum & deneme' === $list['rows'][1]['product']['name'], 'Liste yanlış.', $list );
$expect( $before + 2 === $job() && [ 'count' => 2, 'waiting' => 2 ] === $call( 'GET', "products/$pid" )[1]['reviews'], 'Bekleyen yorum sayısı yanlış.' );
StoreAppNotices::flush();
$expect( in_array( $good, array_column( $call( 'GET', 'notices' )[1]['rows'], 'review' ), true ), 'Bildirim yoruma gitmiyor.' );

[ $status, $page ] = $call( 'POST', "reviews/$good", [ 'do' => 'show' ] );
$expect( 200 === $status && ! $page['waiting'] && ! str_contains( $page['text'], '<' ) && 1 === (int) wc_get_product( $pid )->get_review_count() && 5.0 === (float) wc_get_product( $pid )->get_average_rating(), 'Yorum yayınlanmadı ya da puana girmedi.', $page );
$expect( ! in_array( $good, array_column( $call( 'GET', 'reviews?filter=hold' )[1]['rows'], 'id' ), true ) && in_array( $bad, array_column( $call( 'GET', 'reviews?filter=hold' )[1]['rows'], 'id' ), true ), 'Bekleyenler süzülmedi.' );

// Answering puts the review out as well; the answer is not a review and has no stars.
$expect( 400 === $call( 'POST', "reviews/$bad", [ 'do' => 'reply', 'text' => " \n" ] )[0] && $call( 'GET', "reviews/$bad" )[1]['waiting'], 'Boş cevap gitti.' );
[ $status, $page ] = $call( 'POST', "reviews/$bad", [ 'do' => 'reply', 'text' => "Üzgünüz\n<b>Yenisini</b> gönderelim" ] );
$expect( 200 === $status && ! $page['waiting'] && 1 === count( $page['answers'] ) && "Üzgünüz\nYenisini gönderelim" === $page['answers'][0]['text'] && 2 === (int) wc_get_product( $pid )->get_review_count() && 3.5 === (float) wc_get_product( $pid )->get_average_rating(), 'Cevap yanlış yazıldı ya da yorum sayıldı.', [ $page, wc_get_product( $pid )->get_review_count() ] );
$answer = $page['answers'][0]['id'];
$expect( 404 === $call( 'GET', "reviews/$answer" )[0] && 2 === count( $call( 'GET', "reviews?product=$pid" )[1]['rows'] ), 'Cevap yorum gibi listelendi.' );
$expect( [] === $call( 'POST', "reviews/$bad", [ 'do' => 'unreply' ] )[1]['answers'] && $call( 'POST', "reviews/$good", [ 'do' => 'hide' ] )[1]['waiting'] && 1 === (int) wc_get_product( $pid )->get_review_count(), 'Cevap silinmedi ya da yorum yayından kalkmadı.' );

// Only reviews, only for whoever may moderate, only while the shop takes them.
$other = wp_insert_comment( [ 'comment_post_ID' => (int) wp_insert_post( [ 'post_title' => 'Yorum yazısı', 'post_status' => 'publish' ] ), 'comment_content' => 'x', 'comment_approved' => 0 ] );
$expect( 404 === $call( 'POST', "reviews/$other", [ 'do' => 'show' ] )[0] && 400 === $call( 'POST', "reviews/$good", [ 'do' => 'delete' ] )[0], 'Yorum olmayan kayıt değişti.' );
$mask = static function ( $caps ) { unset( $caps['moderate_comments'] ); return $caps; };
add_filter( 'user_has_cap', $mask, PHP_INT_MAX );
$expect( 403 === $call( 'GET', 'reviews' )[0] && 403 === $call( 'POST', "reviews/$good", [ 'do' => 'show' ] )[0] && null === $call( 'GET', "products/$pid" )[1]['reviews'], 'Yetkisi olmadan yorumlar açık.' );
remove_filter( 'user_has_cap', $mask, PHP_INT_MAX );
wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', 'reviews' )[0], 'Ziyaretçiye açık.' );
wp_set_current_user( $owner->ID );
update_option( 'woocommerce_enable_reviews', 'no' );
$expect( null === $call( 'GET', "products/$pid" )[1]['reviews'] && 0 === $job(), 'Yorum kapalıyken iş çıktı.' );

wp_delete_post( (int) get_comment( $other )->comment_post_ID, true );
foreach ( [ $good, $bad, $answer ] as $id ) { wp_delete_comment( $id, true ); }
$product->delete( true );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
StoreAppNotices::flush();
WP_CLI::success( "Yorum kabulü geçti ($checked kontrol)." );
