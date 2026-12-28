<?php
/**
 * Shopier's products (api.shopier.com/v1). Read with the owner's own access key, which is forgotten when the
 * products are in. Its document could not be read when this was written; the calls and fields were taken from a
 * published client for it (npm @bbangg/shopier 1.0.7, 14 March 2026).
 */

namespace Codela\Modules\ProductImport\Firms;

use Codela\Includes\StoreAppApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Shopier {

	private const API = 'https://api.shopier.com/v1/products';
	public const PAGE = 50;

	/** One page of the shop's products, newest first. @return array|\WP_Error items and all (how many there are). */
	public static function page( string $key, int $page ) {
		$answer = wp_remote_get( add_query_arg( [ 'limit' => self::PAGE, 'page' => $page, 'sort' => 'dateDesc' ], self::API ), [
			'timeout'             => 25,
			'redirection'         => 0,
			'limit_response_size' => 8 * MB_IN_BYTES,
			'user-agent'          => 'Codela/' . CODELA_VERSION,
			'codela'              => 'bring', // A trial store lets only these out (private-modules/merkez/trial/rules.php).
			'headers'             => [ 'Authorization' => 'Bearer ' . $key, 'Accept' => 'application/json' ],
		] );
		$status = wp_remote_retrieve_response_code( $answer );
		if ( 401 === $status ) {
			return StoreAppApi::fail( 'bring_key', 409 );
		}
		if ( 403 === $status ) {
			return StoreAppApi::fail( 'bring_shut', 409 );
		}
		$list = 200 === $status ? json_decode( (string) wp_remote_retrieve_body( $answer ), true ) : null;
		if ( ! is_array( $list ) || $list && ! array_is_list( $list ) ) {
			// 429 too: a shop with many products is asked again a little later.
			return StoreAppApi::fail( 'bring_down', 502 );
		}
		$all = (int) wp_remote_retrieve_header( $answer, 'shopier-pagination-total-items' );
		return [ 'items' => array_values( array_filter( array_map( [ self::class, 'item' ], array_filter( $list, 'is_array' ) ) ) ), 'seen' => count( $list ), 'all' => max( $all, count( $list ) ) ];
	}

	/** Shopier's product in the words of Bring. */
	private static function item( array $p ): ?array {
		$text = static fn( $value ): string => is_scalar( $value ) ? (string) $value : '';
		if ( '' === $text( $p['id'] ?? '' ) || '' === trim( $text( $p['title'] ?? '' ) ) ) {
			return null;
		}
		$money = (array) ( $p['priceData'] ?? [] );
		$cut   = ! empty( $money['discount'] ) && (float) $text( $money['discountedPrice'] ?? '' ) > 0;
		$price = [ 'price' => $text( $money['price'] ?? '' ), 'sale' => $cut ? $text( $money['discountedPrice'] ) : '' ];
		$media = array_values( array_filter( (array) ( $p['media'] ?? [] ), static fn( $one ) => is_array( $one ) && ! empty( $one['url'] ) ) );
		usort( $media, static fn( $a, $b ) => (int) ( $a['placement'] ?? 0 ) <=> (int) ( $b['placement'] ?? 0 ) );
		$options = [];
		foreach ( (array) ( $p['variants'] ?? [] ) as $one ) {
			$parts = [ 'size' => [], 'color' => [] ];
			foreach ( array_values( (array) ( $one['selectionTitle'] ?? [] ) ) as $n => $name ) {
				$kind = $text( array_values( (array) ( $one['variationTitle'] ?? [] ) )[ $n ] ?? '' );
				$parts[ preg_match( '/renk|colou?r/iu', $kind ) ? 'color' : 'size' ][] = $text( $name );
			}
			$own       = $text( $one['priceData']['price'] ?? '' );
			$options[] = [
				'size'  => implode( ' ', $parts['size'] ),
				'color' => implode( ' ', $parts['color'] ),
				'stock' => $text( $one['stockQuantity'] ?? '' ),
				'photo' => $text( $one['media'][0]['url'] ?? '' ),
				// An option with a price of its own has no discount of its own.
			] + ( (float) $own > 0 && (float) $own !== (float) $price['price'] ? [ 'price' => $own, 'sale' => '' ] : $price );
		}
		return [
			'ref'     => $text( $p['id'] ),
			'name'    => $text( $p['title'] ),
			'about'   => $text( $p['description'] ?? '' ),
			'photos'  => array_column( $media, 'url' ),
			'sorts'   => array_column( array_filter( (array) ( $p['categories'] ?? [] ), 'is_array' ), 'title' ),
			'virtual' => 'digital' === ( $p['type'] ?? '' ),
			'options' => $options ?: [ $price + [ 'size' => '', 'color' => '', 'stock' => $text( $p['stockQuantity'] ?? '' ) ] ],
		];
	}
}
