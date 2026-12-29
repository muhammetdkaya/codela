<?php
/**
 * N11: what the shop asks the marketplace, and how its answers read (2.1 P1-45).
 * Written after developer.n11.com and what its open clients have seen on the wire, 28 December 2026: shipment
 * packages, order update, product query, price and stock tasks, task details and the SOAP call for an invoice link.
 *
 * - N11 calls nobody: orders are only asked for. Questions that follow each other within moments get the address
 *   shut out, so there is always a second between two.
 * - Times are said to be "GMT+3": where one lies in the future it is Istanbul's clock written as if it were UTC.
 * - What a line is invoiced for is `sellerInvoiceAmount`: N11's own discounts are not the seller's.
 */

namespace Codela\Modules\Marketplaces\Firms;

use Codela\Includes\StoreAppApi;
use Codela\Modules\Marketplaces\Markets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class N11 {

	public const NAME  = 'N11';
	public const SITE  = 'https://www.n11.com/';
	public const PAUSE = 1;
	private const KEY  = 'n11';
	private const API  = 'https://api.n11.com';

	private const STATES = [ 'created' => 'new', 'picking' => 'picking', 'shipped' => 'sent', 'delivered' => 'done', 'cancelled' => 'gone', 'unsupplied' => 'gone', 'unpacked' => 'split' ];
	/** N11 answers a wrong question with "500" and one of these. */
	private const MISTAKES = [ 'ConstraintViolationException', 'IllegalArgumentException', 'MethodArgumentTypeMismatchException', 'MissingServletRequestParameterException' ];

	private static float $last = 0.0;

	/* ------------------------------------------------------------ One question */

	private static function ask( string $method, string $path, array $headers, ?string $body ) {
		$wait = self::$last + self::PAUSE - microtime( true );
		$wait > 0 && usleep( (int) ( $wait * 1000000 ) );
		$answer     = wp_remote_request( self::API . $path, [ 'method' => $method, 'timeout' => 'GET' === $method ? 15 : 25, 'redirection' => 0, 'limit_response_size' => 12 * MB_IN_BYTES, 'user-agent' => 'Codela', 'headers' => $headers, 'body' => $body ] );
		self::$last = microtime( true );
		return $answer;
	}

	/** @return array|\WP_Error The answer's JSON; `market_down` when nobody knows what happened there. */
	private static function call( string $method, string $path, ?array $body = null, ?array $secret = null ) {
		$secret ??= Markets::secret( self::KEY );
		$answer   = self::ask( $method, $path, [ 'appkey' => (string) ( $secret['key'] ?? '' ), 'appsecret' => (string) ( $secret['secret'] ?? '' ), 'Accept' => 'application/json', 'Content-Type' => 'application/json' ], null === $body ? null : (string) wp_json_encode( $body ) );
		$status   = (int) wp_remote_retrieve_response_code( $answer );
		$data     = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		$data     = is_array( $data ) ? $data : null;
		$code     = is_string( $data['errorCode'] ?? null ) ? $data['errorCode'] : '';
		$word     = is_string( $data['message'] ?? null ) ? $data['message'] : '';
		if ( in_array( $status, [ 401, 403 ], true ) || $status >= 400 && ( str_ends_with( $code, 'authenticationFailed' ) || 'MissingRequestHeaderException' === $word ) ) {
			return StoreAppApi::fail( 'market_key', 409 );
		}
		if ( $status >= 400 && ( $status < 500 && ! in_array( $status, [ 408, 425, 429 ], true ) || str_starts_with( $code, 'TASK_ERR_' ) || in_array( $word, self::MISTAKES, true ) ) ) {
			return Markets::refuse( is_string( $data['errorMessage'] ?? null ) ? $data['errorMessage'] : '' );
		}
		return is_wp_error( $answer ) || $status < 200 || $status >= 300 || null === $data ? StoreAppApi::fail( 'market_down', 502 ) : $data;
	}

	/** Do these open the door? @return array|\WP_Error Whose shop it is. */
	public static function enter( array $given ) {
		if ( ! preg_match( '/^[\x21-\x7E]{8,200}$/', $given['key'] ) || ! preg_match( '/^[\x21-\x7E]{8,200}$/', $given['secret'] ) ) {
			return StoreAppApi::fail( 'market_key' );
		}
		$seen = self::call( 'GET', '/ms/product-query?page=0&size=1', null, $given );
		// A shop without a single product cannot be told by its number.
		return is_wp_error( $seen ) ? $seen : [ 'seller' => (string) ( $seen['content'][0]['sellerId'] ?? '' ) ?: 'k' . substr( md5( $given['key'] ), 0, 11 ) ];
	}

	public static function hook( string $url, string $key ): string {
		return '';
	}

	public static function unhook( string $id ): void {}

	/* ------------------------------------------------------------ Parcels */

	/** @return array{list:array,next:string}|\WP_Error */
	public static function orders( int $from, int $to, string $cursor ) {
		// Up to four hours further than now: N11 may write its times three hours ahead.
		$page = self::call( 'GET', '/rest/delivery/v1/shipmentPackages?' . http_build_query( [ 'startDate' => $from, 'endDate' => $to + 4 * HOUR_IN_SECONDS * 1000, 'orderByField' => 'true', 'orderByDirection' => 'ASC', 'page' => (int) $cursor, 'size' => 100 ] ) );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$after = (int) $cursor + 1;
		return [ 'list' => self::parcels( $page ), 'next' => ! empty( $page['content'] ) && $after < (int) ( $page['totalPages'] ?? 0 ) ? (string) $after : '' ];
	}

	/** @return array|null|\WP_Error */
	public static function one( string $package, string $number ) {
		$page = self::call( 'GET', '/rest/delivery/v1/shipmentPackages?' . http_build_query( [ 'orderNumber' => $number, 'page' => 0, 'size' => 100 ] ) );
		return is_wp_error( $page ) ? $page : ( array_values( array_filter( self::parcels( $page ), static fn( $one ) => $one['package'] === $package ) )[0] ?? null );
	}

	private static function parcels( array $page ): array {
		return array_values( array_filter( array_map( static fn( $one ) => is_array( $one ) ? self::parcel( $one ) : null, (array) ( $page['content'] ?? [] ) ) ) );
	}

	private static function parcel( array $one ): ?array {
		$id   = (string) ( $one['id'] ?? '' );
		$rows = array_filter( (array) ( $one['lines'] ?? [] ), 'is_array' );
		// What leaves N11's own depot is neither packed nor counted here.
		if ( ! ctype_digit( $id ) || $rows && ! array_filter( $rows, static fn( $line ) => 'N11' !== ( $line['sender'] ?? '' ) ) ) {
			return null;
		}
		$text  = static fn( $value, int $most = 200 ): string => is_scalar( $value ) ? mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, $most ) : '';
		$lines = [];
		foreach ( $rows as $line ) {
			$qty = (int) ( $line['quantity'] ?? 0 );
			if ( $qty < 1 || ! ctype_digit( (string) ( $line['orderLineId'] ?? '' ) ) || ! is_numeric( $line['sellerInvoiceAmount'] ?? $line['price'] ?? null ) ) {
				continue;
			}
			$paid    = is_numeric( $line['sellerInvoiceAmount'] ?? null ) ? (float) $line['sellerInvoiceAmount'] : (float) $line['price'] * $qty - (float) ( $line['sellerDiscount'] ?? 0 ) - (float) ( $line['sellerCouponDiscount'] ?? 0 );
			$kind    = array_filter( array_map( static fn( $part ) => $text( $part['value'] ?? '', 40 ), array_filter( (array) ( $line['variantAttributes'] ?? [] ), 'is_array' ) ) );
			$lines[] = [
				'id'    => (string) $line['orderLineId'],
				'code'  => $text( $line['stockCode'] ?? '', 100 ),
				'sku'   => $text( $line['barcode'] ?? '', 100 ),
				'name'  => ( $text( $line['productName'] ?? '' ) ?: 'N11 ürünü' ) . ( $kind ? ' - ' . implode( ', ', $kind ) : '' ),
				'qty'   => $qty,
				'total' => (int) round( $paid * 100 ),
				'vat'   => is_numeric( $line['vatRate'] ?? null ) ? (float) $line['vatRate'] : null,
			];
		}
		$bill    = (array) ( $one['billingAddress'] ?? [] );
		$ship    = (array) ( $one['shippingAddress'] ?? [] ) ?: $bill;
		$office  = $text( $one['taxOffice'] ?? '' ) ?: $text( $bill['taxHouse'] ?? '' );
		$digits  = static fn( ...$some ): string => (string) preg_replace( '/\D/', '', (string) ( array_values( array_filter( $some ) )[0] ?? '' ) );
		$tax_no  = $digits( $one['taxId'] ?? '', $bill['taxId'] ?? '' );
		$id_no   = $digits( $one['tcIdentityNumber'] ?? '', $bill['tcId'] ?? '' );
		$company = 10 === strlen( $tax_no ) || 11 === strlen( $tax_no ) && '' !== $office && '11111111111' !== $tax_no;
		$begun   = array_column( array_filter( (array) ( $one['packageHistories'] ?? [] ), static fn( $step ) => is_array( $step ) && 'Created' === ( $step['status'] ?? '' ) ), 'createdDate' );
		$at      = (int) ( ( $begun ? min( $begun ) : ( $one['lastModifiedDate'] ?? 0 ) ) / 1000 ) ?: time();
		$ahead   = max( $at, (int) ( ( $one['lastModifiedDate'] ?? 0 ) / 1000 ) ) > time() + MINUTE_IN_SECONDS ? 3 * HOUR_IN_SECONDS : 0;
		return [
			'package'  => $id,
			'number'   => $text( $one['orderNumber'] ?? '', 40 ),
			'state'    => self::STATES[ strtolower( (string) ( $one['shipmentPackageStatus'] ?? '' ) ) ] ?? '',
			'at'       => $at - $ahead,
			'changed'  => (int) ( $one['lastModifiedDate'] ?? 0 ),
			'currency' => 'TRY',
			'total'    => array_sum( array_column( $lines, 'total' ) ),
			'lines'    => $lines,
			'bill'     => self::address( $bill ?: $ship, $company ? '' : $text( $one['customerfullName'] ?? '' ) ),
			'ship'     => self::address( $ship, $text( $one['customerfullName'] ?? '' ) ),
			'tax'      => $company
				? [ 'company' => $text( $bill['fullName'] ?? '' ) ?: $text( $one['customerfullName'] ?? '' ), 'office' => $office, 'number' => $tax_no ]
				: ( preg_match( '/^[1-9]\d{10}$/', $id_no ) && '11111111111' !== $id_no ? [ 'company' => '', 'office' => '', 'number' => $id_no ] : null ),
			'carrier'  => $text( $one['cargoProviderName'] ?? '', 80 ),
			'code'     => preg_match( '/^[A-Za-z0-9-]{4,40}$/', (string) ( $one['cargoTrackingNumber'] ?? '' ) ) ? (string) $one['cargoTrackingNumber'] : '',
			'link'     => str_starts_with( (string) ( $one['cargoTrackingLink'] ?? '' ), 'https://' ) ? esc_url_raw( (string) $one['cargoTrackingLink'], [ 'https' ] ) : '',
			'due'      => empty( $one['agreedDeliveryDate'] ) ? 0 : (int) ( $one['agreedDeliveryDate'] / 1000 ) - $ahead,
			'own'      => false,
		];
	}

	private static function address( array $given, string $else ): array {
		$name = trim( (string) ( $given['fullName'] ?? '' ) ) ?: $else;
		$cut  = mb_strrpos( $name, ' ' );
		return Markets::address( [
			'first'        => false === $cut ? $name : mb_substr( $name, 0, $cut ),
			'last'         => false === $cut ? '' : mb_substr( $name, $cut + 1 ),
			'company'      => '',
			'line'         => $given['address'] ?? '',
			'more'         => '',
			'neighborhood' => $given['neighborhood'] ?? '',
			'district'     => $given['district'] ?? '',
			'city'         => $given['city'] ?? '',
			'postcode'     => $given['postalCode'] ?? '',
			'phone'        => $given['gsm'] ?? '',
			'country'      => preg_match( '/^[A-Z]{2}$/', (string) ( $given['countryCode'] ?? '' ) ) ? $given['countryCode'] : 'TR',
		] );
	}

	/** @return true|\WP_Error */
	public static function pick( string $package, array $lines ) {
		$done = self::call( 'PUT', '/rest/order/v1/update', [ 'lines' => array_map( static fn( $line ) => [ 'lineId' => (int) $line['id'] ], $lines ), 'status' => 'Picking' ] );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		// Each line is answered on its own; one that N11 does not know is left out of the answer.
		$fine = array_column( array_filter( (array) ( $done['content'] ?? [] ), static fn( $row ) => is_array( $row ) && 'SUCCESS' === ( $row['status'] ?? '' ) ), 'lineId' );
		$bad  = array_column( (array) ( $done['content'] ?? [] ), 'reasons' );
		return array_diff( array_column( $lines, 'id' ), array_map( 'strval', $fine ) ) ? Markets::refuse( (string) ( array_values( array_filter( $bad, 'is_string' ) )[0] ?? '' ) ) : true;
	}

	/** N11 takes a link, not a file, and shows it to the buyer. @return true|\WP_Error */
	public static function bill( array $job ) {
		$url = ( $job['link'] )();
		if ( ! str_starts_with( $url, 'https://' ) ) {
			return Markets::refuse( 'Mağazanın adresi https ile başlamalı.' );
		}
		$secret = Markets::secret( self::KEY );
		$tag    = static fn( string $name, string $value ): string => "<$name>" . htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES ) . "</$name>";
		$known  = (bool) preg_match( '/^[A-Za-z0-9]{3}20\d{11}$/', $job['no'] );
		$body   = '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:sch="http://www.n11.com/ws/schemas"><soapenv:Header/><soapenv:Body><sch:SaveLinkSellerInvoiceRequest><auth>'
			. $tag( 'appKey', (string) ( $secret['key'] ?? '' ) ) . $tag( 'appSecret', (string) ( $secret['secret'] ?? '' ) ) . '</auth>' . $tag( 'url', $url ) . $tag( 'orderNumber', $job['number'] )
			. ( $known ? $tag( 'invoiceDateTime', (string) ( $job['at'] * 1000 ) ) . $tag( 'invoiceNumber', $job['no'] ) : '' ) . '</sch:SaveLinkSellerInvoiceRequest></soapenv:Body></soapenv:Envelope>';
		$answer = self::ask( 'POST', '/ws/sellerInvoiceService/', [ 'Content-Type' => 'text/xml; charset=utf-8', 'Accept' => 'text/xml', 'SOAPAction' => '""' ], $body );
		$raw    = (string) wp_remote_retrieve_body( $answer );
		$said   = static fn( string $name ): string => preg_match( '~<(?:[\w-]+:)?' . $name . '>([^<]*)<~i', $raw, $part ) ? html_entity_decode( trim( $part[1] ), ENT_QUOTES | ENT_XML1 ) : '';
		if ( 'failure' === strtolower( $said( 'status' ) ) ) {
			return str_contains( strtolower( $said( 'errorCode' ) . $said( 'errorCategory' ) ), 'auth' ) ? StoreAppApi::fail( 'market_key', 409 ) : Markets::refuse( $said( 'errorMessage' ) );
		}
		return 200 === (int) wp_remote_retrieve_response_code( $answer ) && 'success' === strtolower( $said( 'status' ) ) ? true : StoreAppApi::fail( 'market_down', 502 );
	}

	/* ------------------------------------------------------------ Goods */

	/** Read a page for the import preview, independently of stock matching. */
	public static function catalog( int $page ) {
		return self::call( 'GET', '/ms/product-query?' . http_build_query( [ 'page' => $page, 'size' => 100, 'productStatus' => 'Active' ] ) );
	}

	/** N11 knows a product by the seller's own stock code. @return array{list:array,next:string}|\WP_Error */
	public static function goods( string $next ) {
		$page = self::call( 'GET', '/ms/product-query?' . http_build_query( [ 'page' => (int) $next, 'size' => 250 ] ) );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$list = [];
		foreach ( array_filter( (array) ( $page['content'] ?? [] ), 'is_array' ) as $one ) {
			$code = trim( (string) ( $one['stockCode'] ?? '' ) );
			if ( '' !== $code && 'N11' !== ( $one['sender'] ?? '' ) ) {
				$list[] = [ 'code' => mb_substr( $code, 0, 100 ), 'sku' => mb_substr( trim( (string) ( $one['barcode'] ?? '' ) ), 0, 100 ), 'name' => mb_substr( sanitize_text_field( (string) ( $one['title'] ?? '' ) ), 0, 120 ), 'stock' => max( 0, (int) ( $one['quantity'] ?? 0 ) ) ];
			}
		}
		$after = (int) $next + 1;
		return [ 'list' => $list, 'next' => ! empty( $page['content'] ) && $after < (int) ( $page['totalPages'] ?? 0 ) ? (string) $after : '' ];
	}

	/** @param array<string,int> $items @return string[]|\WP_Error The numbers to ask for the results with. */
	public static function send( array $items ) {
		$list = [];
		foreach ( $items as $code => $count ) {
			$list[] = [ 'stockCode' => (string) $code, 'quantity' => $count ];
		}
		$tasks = [];
		foreach ( array_chunk( $list, 1000 ) as $some ) {
			$done = self::call( 'POST', '/ms/product/tasks/price-stock-update', [ 'payload' => [ 'integrator' => 'Codela', 'skus' => $some ] ] );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			if ( 'REJECT' === ( $done['status'] ?? '' ) || empty( $done['id'] ) ) {
				return Markets::refuse( implode( ' ', array_filter( (array) ( $done['reasons'] ?? [] ), 'is_string' ) ) );
			}
			$tasks[] = (string) $done['id'];
		}
		return $tasks;
	}

	/** @return array{done:bool,bad:array}|\WP_Error */
	public static function result( string $task ) {
		$said = self::call( 'POST', '/ms/product/task-details/page-query', [ 'taskId' => (int) $task, 'pageable' => [ 'page' => 0, 'size' => 1000 ] ] );
		if ( is_wp_error( $said ) ) {
			return $said;
		}
		$bad = [];
		foreach ( array_filter( (array) ( $said['skus']['content'] ?? [] ), 'is_array' ) as $one ) {
			if ( 'FAIL' === ( $one['status'] ?? '' ) && ! empty( $one['itemCode'] ) ) {
				$bad[] = [ 'code' => mb_substr( (string) $one['itemCode'], 0, 100 ), 'why' => mb_substr( sanitize_text_field( implode( ' ', array_filter( (array) ( $one['reasons'] ?? [] ), 'is_string' ) ) ), 0, 200 ) ];
			}
		}
		return [ 'done' => in_array( $said['status'] ?? '', [ 'PROCESSED', 'REJECT' ], true ), 'bad' => $bad ];
	}
}
