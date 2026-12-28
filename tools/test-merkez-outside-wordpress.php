<?php
/**
 * P1-54: what may leave a trial store (private-modules/merkez/trial/rules.php). Its rules are read in a process of their own.
 *   wp eval-file tools/test-merkez-outside-wordpress.php
 */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
define( 'CODELA_TRIAL', 'deneme' );
define( 'CODELA_TRIAL_STORE', [ 'id' => 1, 'state' => 'open', 'ends' => time() + DAY_IN_SECONDS, 'site' => home_url(), 'parts' => __DIR__ . '/', 'kind' => 'ev' ] );
require dirname( __DIR__ ) . '/private-modules/merkez/trial/rules.php';
$asked = [ 'method' => 'GET', 'reject_unsafe_urls' => false ];
$bring = [ 'codela' => 'bring' ] + $asked;
$cases = [
	[ true, $asked, home_url( '/wp-cron.php?doing_wp_cron' ), 'kendi saati' ],
	[ true, $bring, 'https://api.shopier.com/v1/products?limit=50&page=1', 'Shopier ürünleri' ],
	[ true, [ 'reject_unsafe_urls' => true ] + $bring, 'https://cdn.example.com/1.jpg', 'ürün fotoğrafı' ],
	[ false, $bring, 'https://cdn.example.com/1.jpg', 'denetlenmeyen adres' ],
	[ false, $bring, 'https://api.shopier.com/v1/orders', 'Shopier siparişleri' ],
	[ false, [ 'method' => 'POST' ] + $bring, 'https://api.shopier.com/v1/products?x', 'Shopier’e yazma' ],
	[ false, $asked, 'https://api.iyzipay.com/payment/test', 'ödeme firması' ],
	[ false, [ 'reject_unsafe_urls' => true ] + $asked, 'https://example.com/', 'işaretsiz istek' ],
	[ false, $asked, 'https://api.wordpress.org/core/version-check/1.7/', 'güncelleme sorusu' ],
];
foreach ( $cases as [ $free, $with, $url, $what ] ) {
	$said = codela_trial_out( false, $with, $url );
	if ( $free !== ( false === $said ) ) { WP_CLI::error( ( $free ? 'Deneme mağazasından çıkamadı: ' : 'Deneme mağazasından çıktı: ' ) . $what ); }
}
$answer = [ 'body' => 'hazır' ];
if ( $answer !== codela_trial_out( $answer, $asked, 'https://example.com/' ) ) { WP_CLI::error( 'Verilmiş cevap değişti.' ); }
WP_CLI::success( 'Deneme mağazasından yalnız ürün getirme isteği çıkar (' . ( count( $cases ) + 1 ) . ' kontrol).' );
