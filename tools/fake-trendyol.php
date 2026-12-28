<?php
/**
 * Trendyol, imitated with the fields of its own documents, so the marketplace connection can be tried without an
 * account. Only tests load this file; nothing leaves the site.
 */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

final class Codela_Fake_Trendyol {

	public const SELLER = '107703', KEY = 'trendyol-anahtari-1', SECRET = 'trendyol-gizlisi-1';
	public array $log = [];
	/** Parcels by number, goods by barcode, and what the shop has sent. */
	public array $parcels = [], $goods = [], $hooks = [], $batches = [], $bills = [];
	/** Turned by the tests: `lose` drops the answer of the next change whose address ends so, `refuse` says no to it. */
	public string $lose = '', $refuse = '';
	public bool $down = false, $busy = false;
	public int $size = 0;
	/** Barcodes whose stock Trendyol does not take. */
	public array $locked = [];
	private array $bodies = [];
	private int $n = 3000000000;

	private static function say( $data, int $code = 200 ): array {
		return [ 'headers' => [], 'body' => null === $data ? '' : wp_json_encode( $data ), 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}
	private static function no( string $words, int $code = 400 ): array {
		return self::say( [ 'timestamp' => time() * 1000, 'exception' => 'ClientApiBusinessException', 'errors' => [ [ 'key' => 'x', 'message' => $words, 'args' => [] ] ] ], $code );
	}

	/** Questions of one kind so far. */
	public function asked( string $method, string $path ): array {
		return array_values( array_filter( $this->log, static fn( $l ) => $l[0] === $method && (bool) preg_match( '#' . $path . '#', $l[1] ) ) );
	}

	/** Something for sale there. */
	public function put( string $barcode, int $stock, string $title = 'Trendyol ürünü', string $sku = '' ): void {
		$this->goods[ $barcode ] = [ 'title' => $title, 'sku' => $sku, 'stock' => $stock ];
	}

	/** A parcel; `lines` is a list of [ barcode, how many, price of one ]. Its stock leaves the shelf there. */
	public function sell( array $lines, array $more = [] ): string {
		$id   = (string) ++$this->n;
		$at   = $more['at'] ?? time();
		$rows = [];
		foreach ( $lines as [ $barcode, $qty, $price ] ) {
			$rows[] = [ 'lineId' => ++$this->n, 'quantity' => $qty, 'barcode' => $barcode, 'stockCode' => $this->goods[ $barcode ]['sku'] ?? '', 'sku' => $barcode, 'productName' => $this->goods[ $barcode ]['title'] ?? 'Bilinmeyen ürün, one size', 'productSize' => 'Tek Ebat', 'productColor' => 'Kırmızı', 'lineGrossAmount' => $price + 10, 'lineSellerDiscount' => 10, 'lineTyDiscount' => 0, 'lineUnitPrice' => $price, 'vatRate' => $more['vat'] ?? 10, 'commission' => 13, 'currencyCode' => 'TRY', 'orderLineItemStatusName' => 'Created' ];
			if ( isset( $this->goods[ $barcode ] ) && empty( $more['split'] ) ) { $this->goods[ $barcode ]['stock'] -= $qty; }
		}
		$address = [ 'id' => 1, 'firstName' => 'Ece', 'lastName' => 'Deneme', 'company' => '', 'address1' => 'Bağ Sok. No:1 D:2', 'address2' => '', 'city' => 'İstanbul', 'cityCode' => 34, 'district' => 'Kadıköy', 'districtId' => 54, 'neighborhood' => 'Caferağa Mah', 'postalCode' => '34710', 'countryCode' => 'TR', 'fullAddress' => 'Bağ Sok. No:1 D:2 Kadıköy İstanbul', 'fullName' => 'Ece Deneme' ];
		$this->parcels[ $id ] = array_diff_key( $more, [ 'at' => 1, 'vat' => 1, 'split' => 1 ] ) + [
			'shipmentPackageId' => (int) $id, 'orderNumber' => (string) ( 10000000000 + $this->n ), 'status' => 'Created', 'shipmentPackageStatus' => 'Created', 'lastModifiedDate' => $at * 1000,
			// Istanbul's clock, written as if it were UTC.
			'orderDate' => ( $at + 3 * HOUR_IN_SECONDS ) * 1000,
			'packageGrossAmount' => array_sum( array_map( static fn( $r ) => $r['lineGrossAmount'] * $r['quantity'], $rows ) ), 'packageTotalPrice' => round( array_sum( array_map( static fn( $r ) => $r['lineUnitPrice'] * $r['quantity'], $rows ) ), 2 ), 'currencyCode' => 'TRY',
			'customerFirstName' => 'Ece', 'customerLastName' => 'Deneme', 'customerEmail' => 'pf+1@trendyolmail.com', 'identityNumber' => '11111111111', 'commercial' => false, 'micro' => false,
			'cargoProviderName' => 'Yurtiçi Kargo Marketplace', 'cargoTrackingNumber' => 7330000000000000 + $this->n, 'cargoTrackingLink' => 'https://tracking.trendyol.com/?id=1', 'agreedDeliveryDate' => ( $at + 2 * DAY_IN_SECONDS ) * 1000,
			'shipmentAddress' => $address, 'invoiceAddress' => $address + [ 'taxOffice' => '', 'taxNumber' => '' ], 'lines' => $rows,
		];
		return $id;
	}

	/** Something happens to a parcel there. */
	public function turn( string $id, string $status, array $more = [] ): void {
		$this->parcels[ $id ] = $more + [ 'status' => $status, 'shipmentPackageStatus' => $status, 'lastModifiedDate' => max( time() * 1000, $this->parcels[ $id ]['lastModifiedDate'] + 1 ) ] + $this->parcels[ $id ];
	}

	public function answer( $done, $args, $url ) {
		if ( 'apigw.trendyol.com' !== wp_parse_url( $url, PHP_URL_HOST ) ) { return $done; }
		$path = substr( (string) wp_parse_url( $url, PHP_URL_PATH ), strlen( '/integration' ) );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$raw         = (string) $args['body'];
		$body        = json_decode( $raw, true );
		$this->log[] = [ $args['method'], $path, $body ?? $raw, $query, $args ];
		if ( $this->down ) { return new WP_Error( 'http_request_failed', 'timeout' ); }
		if ( $this->busy ) { return self::say( null, 429 ); }
		if ( self::SELLER . ' - SelfIntegration' !== $args['user-agent'] ) { return self::say( null, 403 ); }
		if ( 'Basic ' . base64_encode( self::KEY . ':' . self::SECRET ) !== $args['headers']['Authorization'] ) { return self::say( [ 'status' => 401 ], 401 ); }
		if ( $this->refuse && 'GET' !== $args['method'] && str_contains( $path, $this->refuse ) ) { return self::no( 'Bu işlem yapılamaz.' ); }
		$answer = $this->work( $args['method'], $path, $raw, $body, $query, $args );
		if ( $this->lose && 'GET' !== $args['method'] && str_contains( $path, $this->lose ) ) {
			$this->lose = '';
			return new WP_Error( 'http_request_failed', 'timeout' );
		}
		return $answer;
	}

	private function work( string $method, string $path, string $raw, $body, array $query, array $args ): array {
		$me = '/sellers/' . self::SELLER;
		if ( "/order$me/orders/stream" === $path ) {
			if ( $query['lastModifiedEndDate'] - $query['lastModifiedStartDate'] > 14 * DAY_IN_SECONDS * 1000 || $query['lastModifiedStartDate'] < ( time() - 90 * DAY_IN_SECONDS ) * 1000 ) { return self::no( 'Tarih aralığı en fazla 14 gün olabilir.' ); }
			$list = array_values( array_filter( $this->parcels, static fn( $p ) => $p['lastModifiedDate'] >= $query['lastModifiedStartDate'] && $p['lastModifiedDate'] <= $query['lastModifiedEndDate'] ) );
			$from = (int) ( $query['nextCursor'] ?? 0 );
			$size = $this->size ?: (int) $query['size'];
			return self::say( [ 'size' => $size, 'hasMore' => count( $list ) > $from + $size, 'nextCursor' => (string) ( $from + $size ), 'content' => array_slice( $list, $from, $size ) ] );
		}
		if ( "/order$me/v2/orders" === $path ) {
			$one = $this->parcels[ $query['shipmentPackageIds'] ] ?? null;
			return self::say( [ 'totalElements' => $one ? 1 : 0, 'totalPages' => 1, 'page' => 0, 'size' => 50, 'content' => $one ? [ $one ] : [] ] );
		}
		if ( 'PUT' === $method && preg_match( "~^/order$me/shipment-packages/(\\d+)$~", $path, $m ) ) {
			$one = $this->parcels[ $m[1] ] ?? null;
			if ( ! $one || 'Picking' !== $body['status'] || 'Created' !== $one['status'] || array_map( static fn( $l ) => [ $l['lineId'], $l['quantity'] ], $one['lines'] ) !== array_map( static fn( $l ) => [ $l['lineId'], $l['quantity'] ], $body['lines'] ) || ! str_contains( $raw, '"params":{}' ) ) { return self::no( 'Paket statüsü uygun değil.' ); }
			$this->turn( $m[1], 'Picking' );
			return self::say( null );
		}
		if ( "/product$me/products/approved" === $path ) {
			$size  = $this->size ?: (int) $query['size'];
			$cards = [];
			foreach ( $this->goods as $barcode => $one ) {
				$cards[ $one['title'] ] ??= [ 'contentId' => crc32( $one['title'] ), 'productMainId' => 'ana', 'title' => $one['title'], 'variants' => [] ];
				$cards[ $one['title'] ]['variants'][] = [ 'barcode' => (string) $barcode, 'stockCode' => $one['sku'], 'onSale' => true, 'archived' => ! empty( $one['archived'] ), 'price' => [ 'salePrice' => 100, 'listPrice' => 120 ], 'stock' => [ 'quantity' => $one['stock'] ] ];
			}
			return self::say( [ 'totalElements' => count( $cards ), 'totalPages' => (int) ceil( count( $cards ) / $size ), 'page' => (int) $query['page'], 'size' => $size, 'nextPageToken' => 'isaret', 'content' => array_slice( array_values( $cards ), $size * (int) $query['page'], $size ) ] );
		}
		if ( "/inventory$me/products/price-and-inventory" === $path ) {
			if ( ( $this->bodies[ md5( $raw ) ] ?? 0 ) > time() - 15 * MINUTE_IN_SECONDS ) { return self::no( '15 dakika boyunca aynı isteği tekrarlı olarak atamazsınız!' ); }
			$this->bodies[ md5( $raw ) ] = time();
			$id = 'toplu-' . ( count( $this->batches ) + 1 );
			$rows = [];
			foreach ( $body['items'] as $item ) {
				$fine = isset( $this->goods[ $item['barcode'] ] ) && ! in_array( $item['barcode'], $this->locked, true ) && [ 'barcode', 'quantity' ] === array_keys( $item );
				if ( $fine ) { $this->goods[ $item['barcode'] ]['stock'] = $item['quantity']; }
				$rows[] = [ 'requestItem' => $item, 'status' => $fine ? 'SUCCESS' : 'FAILED', 'failureReasons' => $fine ? [] : [ 'Ürün kilitli olduğu için güncellenemedi.' ] ];
			}
			$this->batches[ $id ] = $rows;
			return self::say( [ 'batchRequestId' => $id ] );
		}
		if ( preg_match( "~^/product$me/products/batch-requests/(.+)$~", $path, $m ) ) {
			return isset( $this->batches[ $m[1] ] ) ? self::say( [ 'batchRequestId' => $m[1], 'items' => $this->batches[ $m[1] ], 'itemCount' => count( $this->batches[ $m[1] ] ), 'failedItemCount' => 0, 'batchRequestType' => 'ProductInventoryUpdate' ] ) : self::no( 'Bulunamadı', 404 );
		}
		if ( "$me/seller-invoice-file" === $path ) {
			preg_match( '/boundary=(\S+)$/', $args['headers']['Content-Type'], $edge );
			$parts = array_slice( explode( '--' . $edge[1], $raw ), 1, 2 );
			preg_match( '/name="shipmentPackageId"\r\n\r\n(\d+)\r\n$/', $parts[0], $id );
			preg_match( '/name="file"; filename="[^"]+\.pdf"\r\nContent-Type: application\/pdf\r\n\r\n(%PDF.*)\r\n$/s', $parts[1], $file );
			if ( ! isset( $this->parcels[ $id[1] ?? '' ], $file[1] ) ) { return self::no( 'Dosya okunamadı.' ); }
			if ( isset( $this->bills[ $id[1] ] ) ) { return self::no( 'Bu paket için fatura zaten yüklü.', 409 ); }
			$this->bills[ $id[1] ] = $file[1];
			return self::say( null, 201 );
		}
		if ( "/webhook$me/webhooks" === $path && 'POST' === $method ) {
			$this->hooks[ $id = 'kanca-' . ++$this->n ] = $body;
			return self::say( [ 'id' => $id ], 201 );
		}
		if ( 'DELETE' === $method && str_starts_with( $path, "/webhook$me/webhooks/" ) ) {
			unset( $this->hooks[ basename( $path ) ] );
			return self::say( null );
		}
		return self::say( [ 'yol' => $path ], 404 );
	}
}
