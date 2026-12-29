<?php
/**
 * Trendyol: what the shop asks the marketplace, and how its answers read (2.1 P1-44).
 * Written after developers.trendyol.com, 28 December 2026: the order stream, approved products (V2), stock and price,
 * package status, invoice file and webhooks.
 *
 * Times: a parcel's `orderDate` is Istanbul's clock written as if it were UTC; every other time is a real one.
 * Money on a line is for one piece, after the seller's and Trendyol's discounts; together it is what is invoiced.
 */

namespace Codela\Modules\Marketplaces\Firms;

use Codela\Includes\StoreAppApi;
use Codela\Modules\Marketplaces\Markets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Trendyol {

	public const NAME = 'Trendyol';
	public const SITE = 'https://www.trendyol.com/';
	/** Seconds that Trendyol wants between two pages of orders. */
	public const PAUSE = 5;
	private const KEY = 'trendyol';
	private const API = 'https://apigw.trendyol.com/integration';

	/** Trendyol's word for a parcel => ours. A word that is not here changes nothing. */
	private const STATES = [
		'awaiting' => 'wait', 'verified' => 'wait', 'created' => 'new', 'picking' => 'picking', 'invoiced' => 'picking', 'repack' => 'picking',
		'shipped' => 'sent', 'atcollectionpoint' => 'sent', 'undelivered' => 'sent', 'delivered' => 'done',
		'cancelled' => 'gone', 'unsupplied' => 'gone', 'unpacked' => 'split', 'returned' => 'back', 'undeliveredandreturned' => 'back',
	];

	/* ------------------------------------------------------------ One question */

	/** @return array|\WP_Error The answer's JSON, [] for an empty one; `market_down` when nobody knows what happened there. */
	private static function call( string $method, string $path, $body = null, ?array $secret = null, string $type = 'application/json' ) {
		$secret ??= Markets::secret( self::KEY );
		$answer = wp_remote_request( self::API . str_replace( '{seller}', rawurlencode( (string) $secret['seller'] ), $path ), [
			'method'              => $method,
			'timeout'             => 'GET' === $method ? 15 : 25,
			'redirection'         => 0,
			'limit_response_size' => 12 * MB_IN_BYTES,
			// Trendyol refuses questions without this; it is the seller's own software.
			'user-agent'          => $secret['seller'] . ' - SelfIntegration',
			'headers'             => [ 'Authorization' => 'Basic ' . base64_encode( ( $secret['key'] ?? '' ) . ':' . ( $secret['secret'] ?? '' ) ), 'Accept' => 'application/json', 'Content-Type' => $type ], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Basic authentication is written this way.
			'body'                => null === $body || is_string( $body ) ? $body : (string) wp_json_encode( $body ),
		] );
		$status = (int) wp_remote_retrieve_response_code( $answer );
		$raw    = trim( (string) wp_remote_retrieve_body( $answer ) );
		$data   = '' === $raw ? [] : json_decode( $raw, true );
		if ( 401 === $status || 403 === $status ) {
			return StoreAppApi::fail( 'market_key', 409 );
		}
		if ( is_wp_error( $answer ) || $status < 200 || $status >= 500 || in_array( $status, [ 408, 425, 429 ], true ) || $status < 300 && ! is_array( $data ) ) {
			return StoreAppApi::fail( 'market_down', 502 );
		}
		if ( $status >= 300 ) {
			$words = array_map( static fn( $one ) => is_array( $one ) ? (string) ( $one['message'] ?? '' ) : '', (array) ( is_array( $data ) ? $data['errors'] ?? [] : [] ) );
			return Markets::refuse( implode( ' ', array_filter( $words ) ) ?: (string) ( is_array( $data ) && is_string( $data['message'] ?? null ) ? $data['message'] : '' ) );
		}
		return $data;
	}

	/** Do these open the door? @return array|\WP_Error Whose shop it is. */
	public static function enter( array $given ) {
		if ( ! preg_match( '/^\d{1,12}$/', $given['seller'] ) || ! preg_match( '/^[\x21-\x7E]{8,200}$/', $given['key'] ) || ! preg_match( '/^[\x21-\x7E]{8,200}$/', $given['secret'] ) ) {
			return StoreAppApi::fail( 'market_key' );
		}
		$seen = self::call( 'GET', '/product/sellers/{seller}/products/approved?page=0&size=1', null, $given );
		return is_wp_error( $seen ) ? $seen : [ 'seller' => $given['seller'] ];
	}

	/** @return string|\WP_Error */
	public static function hook( string $url, string $key ) {
		$made = self::call( 'POST', '/webhook/sellers/{seller}/webhooks', [ 'url' => $url, 'authenticationType' => 'API_KEY', 'apiKey' => $key, 'subscribedStatuses' => [] ] );
		return is_wp_error( $made ) ? $made : (string) ( $made['id'] ?? '' );
	}

	public static function unhook( string $id ): void {
		self::call( 'DELETE', '/webhook/sellers/{seller}/webhooks/' . rawurlencode( $id ) );
	}

	/* ------------------------------------------------------------ Parcels */

	/** @return array{list:array,next:string}|\WP_Error */
	public static function orders( int $from, int $to, string $cursor ) {
		$page = self::call( 'GET', '/order/sellers/{seller}/orders/stream?' . http_build_query( [ 'lastModifiedStartDate' => $from, 'lastModifiedEndDate' => $to, 'size' => 100 ] + ( '' === $cursor ? [] : [ 'nextCursor' => $cursor ] ) ) );
		return is_wp_error( $page ) ? $page : [ 'list' => self::parcels( $page ), 'next' => empty( $page['hasMore'] ) ? '' : (string) ( $page['nextCursor'] ?? '' ) ];
	}

	/** @return array|null|\WP_Error */
	public static function one( string $package, string $number ) {
		$page = self::call( 'GET', '/order/sellers/{seller}/v2/orders?' . http_build_query( [ 'shipmentPackageIds' => $package ] ) );
		return is_wp_error( $page ) ? $page : ( array_values( array_filter( self::parcels( $page ), static fn( $one ) => $one['package'] === $package ) )[0] ?? null );
	}

	private static function parcels( array $page ): array {
		return array_values( array_filter( array_map( static fn( $one ) => is_array( $one ) ? self::parcel( $one ) : null, (array) ( $page['content'] ?? [] ) ) ) );
	}

	private static function parcel( array $one ): ?array {
		$id = (string) ( $one['shipmentPackageId'] ?? '' );
		if ( ! ctype_digit( $id ) ) {
			return null;
		}
		$word  = strtolower( (string) ( $one['shipmentPackageStatus'] ?? '' ) ?: (string) ( $one['status'] ?? '' ) );
		$text  = static fn( $value, int $most = 200 ): string => is_scalar( $value ) ? mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, $most ) : '';
		$lines = [];
		foreach ( (array) ( $one['lines'] ?? [] ) as $line ) {
			$qty  = (int) ( $line['quantity'] ?? 0 );
			$each = $line['lineUnitPrice'] ?? null;
			if ( $qty < 1 || ! is_numeric( $each ) || ! ctype_digit( (string) ( $line['lineId'] ?? '' ) ) ) {
				continue;
			}
			$kind    = array_filter( [ $text( $line['productColor'] ?? '', 40 ), $text( $line['productSize'] ?? '', 40 ) ], static fn( $part ) => '' !== $part && 'Tek Ebat' !== $part );
			$lines[] = [
				'id'    => (string) $line['lineId'],
				'code'  => $text( $line['barcode'] ?? '', 100 ),
				'sku'   => $text( $line['stockCode'] ?? '', 100 ),
				'name'  => ( $text( $line['productName'] ?? '' ) ?: 'Trendyol ürünü' ) . ( $kind ? ' - ' . implode( ', ', $kind ) : '' ),
				'qty'   => $qty,
				'total' => (int) round( (float) $each * 100 ) * $qty,
				'vat'   => is_numeric( $line['vatRate'] ?? null ) ? (float) $line['vatRate'] : null,
			];
		}
		$bill  = (array) ( $one['invoiceAddress'] ?? [] );
		$ship  = (array) ( $one['shipmentAddress'] ?? [] ) ?: $bill;
		// Most buyers have given no number; Trendyol writes eleven ones then.
		$number = preg_replace( '/\D/', '', (string) ( ! empty( $one['commercial'] ) ? $bill['taxNumber'] ?? '' ?: ( $one['taxNumber'] ?? '' ) : $one['identityNumber'] ?? '' ) );
		$number = preg_match( '/^(?:\d{10}|[1-9]\d{10})$/', $number ) && '11111111111' !== $number ? $number : '';
		$tax    = ! empty( $one['commercial'] )
			? [ 'company' => $text( $bill['company'] ?? '' ) ?: $text( trim( ( $bill['firstName'] ?? '' ) . ' ' . ( $bill['lastName'] ?? '' ) ) ), 'office' => $text( $bill['taxOffice'] ?? '' ), 'number' => $number ]
			: ( 11 === strlen( $number ) ? [ 'company' => '', 'office' => '', 'number' => $number ] : null );
		$total = $one['packageTotalPrice'] ?? null;
		return [
			'package'  => $id,
			'number'   => $text( $one['orderNumber'] ?? '', 40 ),
			'state'    => self::STATES[ $word ] ?? ( self::STATES[ strtolower( (string) ( $one['status'] ?? '' ) ) ] ?? '' ),
			'at'       => ! empty( $one['orderDate'] ) ? (int) ( $one['orderDate'] / 1000 ) - 3 * HOUR_IN_SECONDS : time(),
			'changed'  => (int) ( $one['lastModifiedDate'] ?? 0 ),
			'currency' => preg_match( '/^[A-Z]{3}$/', (string) ( $one['currencyCode'] ?? $one['lines'][0]['currencyCode'] ?? '' ) ) ? (string) ( $one['currencyCode'] ?? $one['lines'][0]['currencyCode'] ) : 'TRY',
			'total'    => is_numeric( $total ) ? (int) round( (float) $total * 100 ) : array_sum( array_column( $lines, 'total' ) ),
			'lines'    => $lines,
			'bill'     => self::address( $bill ?: $ship, $one ),
			'ship'     => self::address( $ship, $one ),
			'tax'      => $tax,
			'carrier'  => trim( str_replace( 'Marketplace', '', $text( $one['cargoProviderName'] ?? '', 80 ) ) ),
			'code'     => ctype_digit( (string) ( $one['cargoTrackingNumber'] ?? '' ) ) ? (string) $one['cargoTrackingNumber'] : '',
			'link'     => self::safe( (string) ( $one['cargoTrackingLink'] ?? '' ) ),
			'due'      => (int) ( ( $one['agreedDeliveryDate'] ?? 0 ) / 1000 ),
			'own'      => 1 === (int) ( $one['whoPays'] ?? 0 ),
		];
	}

	private static function address( array $given, array $one ): array {
		return Markets::address( [
			'first'        => $given['firstName'] ?? '' ?: ( $one['customerFirstName'] ?? '' ),
			'last'         => $given['lastName'] ?? '' ?: ( $one['customerLastName'] ?? '' ),
			'company'      => $given['company'] ?? '',
			'line'         => $given['address1'] ?? '' ?: ( $given['fullAddress'] ?? '' ),
			'more'         => ( $given['address2'] ?? '' ) === ( $given['address1'] ?? '' ) ? '' : ( $given['address2'] ?? '' ),
			'neighborhood' => $given['neighborhood'] ?? '',
			'district'     => $given['district'] ?? '',
			'city'         => $given['city'] ?? '',
			'plate'        => 'TR' === ( $given['countryCode'] ?? 'TR' ) ? $given['cityCode'] ?? 0 : 0,
			'postcode'     => $given['postalCode'] ?? '',
			'phone'        => $given['phone'] ?? '',
			'country'      => preg_match( '/^[A-Z]{2}$/', (string) ( $given['countryCode'] ?? '' ) ) ? $given['countryCode'] : 'TR',
		] );
	}

	private static function safe( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return str_starts_with( $url, 'https://' ) && ( 'trendyol.com' === $host || str_ends_with( $host, '.trendyol.com' ) ) ? esc_url_raw( $url, [ 'https' ] ) : '';
	}

	/** @return true|\WP_Error */
	public static function pick( string $package, array $lines ) {
		$done = self::call( 'PUT', '/order/sellers/{seller}/shipment-packages/' . rawurlencode( $package ), [ 'lines' => array_map( static fn( $line ) => [ 'lineId' => (int) $line['id'], 'quantity' => $line['qty'] ], $lines ), 'params' => new \stdClass(), 'status' => 'Picking' ] );
		return is_wp_error( $done ) ? $done : true;
	}

	/** @return true|\WP_Error */
	public static function bill( array $job ) {
		$edge = 'codela-' . bin2hex( random_bytes( 12 ) );
		$body = "--$edge\r\nContent-Disposition: form-data; name=\"shipmentPackageId\"\r\n\r\n{$job['package']}\r\n--$edge\r\nContent-Disposition: form-data; name=\"file\"; filename=\"fatura.pdf\"\r\nContent-Type: application/pdf\r\n\r\n{$job['file']}\r\n--$edge--\r\n";
		$done = self::call( 'POST', '/sellers/{seller}/seller-invoice-file', $body, null, 'multipart/form-data; boundary=' . $edge );
		return is_wp_error( $done ) ? $done : true;
	}

	/* ------------------------------------------------------------ Goods */

	/** Read a page for the import preview, independently of stock matching. */
	public static function catalog( int $page ) {
		return self::call( 'GET', '/product/sellers/{seller}/products/approved?' . http_build_query( [ 'page' => $page, 'size' => 100 ] ) );
	}

	/** @return array{list:array,next:string}|\WP_Error `next` is a page number, or Trendyol's own mark once there are more than ten thousand. */
	public static function goods( string $next ) {
		[ $number, $mark ] = explode( '|', $next . '|' );
		$page = self::call( 'GET', '/product/sellers/{seller}/products/approved?' . http_build_query( [ 'page' => (int) $number, 'size' => 100 ] + ( '' === $mark ? [] : [ 'nextPageToken' => $mark ] ) ) );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$list = [];
		foreach ( (array) ( $page['content'] ?? [] ) as $one ) {
			foreach ( (array) ( $one['variants'] ?? [] ) as $kind ) {
				$code = trim( (string) ( $kind['barcode'] ?? '' ) );
				if ( '' === $code || ! empty( $kind['archived'] ) ) {
					continue;
				}
				$list[] = [ 'code' => mb_substr( $code, 0, 100 ), 'sku' => mb_substr( trim( (string) ( $kind['stockCode'] ?? '' ) ), 0, 100 ), 'name' => mb_substr( sanitize_text_field( (string) ( $one['title'] ?? '' ) ), 0, 120 ), 'stock' => max( 0, (int) ( $kind['stock']['quantity'] ?? 0 ) ) ];
			}
		}
		$after = (int) $number + 1;
		$more  = ! empty( $page['content'] ) && $after < (int) ( $page['totalPages'] ?? 0 );
		$mark  = ( $after + 1 ) * 100 > 10000 ? (string) ( $page['nextPageToken'] ?? '' ) : '';
		return [ 'list' => $list, 'next' => $more && ( '' !== $mark || ( $after + 1 ) * 100 <= 10000 ) ? $after . '|' . $mark : '' ];
	}

	/** @param array<string,int> $items @return string[]|\WP_Error The numbers to ask for the results with. */
	public static function send( array $items ) {
		$list = [];
		foreach ( $items as $code => $count ) {
			$list[] = [ 'barcode' => (string) $code, 'quantity' => $count ];
		}
		$batches = [];
		foreach ( array_chunk( $list, 1000 ) as $some ) {
			$done = self::call( 'POST', '/inventory/sellers/{seller}/products/price-and-inventory', [ 'items' => $some ] );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			$batches[] = (string) ( $done['batchRequestId'] ?? '' );
		}
		return array_filter( $batches ) ?: StoreAppApi::fail( 'market_down', 502 );
	}

	/** @return array{done:bool,bad:array}|\WP_Error */
	public static function result( string $batch ) {
		$said = self::call( 'GET', '/product/sellers/{seller}/products/batch-requests/' . rawurlencode( $batch ) );
		if ( is_wp_error( $said ) ) {
			return $said;
		}
		$items = array_filter( (array) ( $said['items'] ?? [] ), 'is_array' );
		$bad   = [];
		foreach ( $items as $one ) {
			if ( 'FAILED' === strtoupper( (string) ( $one['status'] ?? '' ) ) ) {
				$bad[] = [ 'code' => mb_substr( (string) ( $one['requestItem']['barcode'] ?? '' ), 0, 100 ), 'why' => mb_substr( sanitize_text_field( implode( ' ', array_filter( (array) ( $one['failureReasons'] ?? [] ), 'is_string' ) ) ), 0, 200 ) ];
			}
		}
		$busy = array_filter( $items, static fn( $one ) => 'IN_PROGRESS' === strtoupper( (string) ( $one['status'] ?? '' ) ) );
		return [ 'done' => $items && count( $items ) >= (int) ( $said['itemCount'] ?? 0 ) && ! $busy, 'bad' => $bad ];
	}
}
