<?php
/**
 * N11, imitated with the fields that its documents and its open clients describe, so the marketplace connection can be
 * tried without an account. Only tests load this file; nothing leaves the site.
 */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

final class Codela_Fake_N11 {

	public const KEY = 'n11-anahtari-1', SECRET = 'n11-sifresi-1';
	public array $log = [], $parcels = [], $goods = [], $tasks = [], $bills = [];
	/** Turned by the tests: `lose` drops the answer of the next change whose address holds this, `locked` are stock codes that are not taken. */
	public string $lose = '';
	public bool $down = false;
	public int $size = 0;
	/** Hours that N11's clock is written ahead. */
	public int $ahead = 0;
	public array $locked = [];
	private int $n = 510000000;

	private static function say( $data, int $code = 200 ): array {
		return [ 'headers' => [], 'body' => is_string( $data ) ? $data : wp_json_encode( $data ), 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}
	private function clock( int $at ): int { return ( $at + $this->ahead * HOUR_IN_SECONDS ) * 1000; }

	public function asked( string $method, string $path ): array {
		return array_values( array_filter( $this->log, static fn( $l ) => $l[0] === $method && str_contains( $l[1], $path ) ) );
	}

	public function put( string $code, int $stock, string $title = 'N11 ürünü', array $more = [] ): void {
		$this->goods[ $code ] = $more + [ 'n11ProductId' => 700000 + count( $this->goods ), 'sellerId' => 4455, 'stockCode' => $code, 'title' => $title, 'barcode' => null, 'saleStatus' => 'On_Sale', 'quantity' => $stock, 'salePrice' => 100, 'listPrice' => 120, 'sender' => 'SELLER' ];
	}

	/** `lines`: [ stock code, how many, price of one, seller's discount, N11's discount ]. */
	public function sell( array $lines, array $more = [] ): string {
		$id   = (string) ++$this->n;
		$at   = $more['at'] ?? time();
		$rows = [];
		foreach ( $lines as $line ) {
			[ $code, $qty, $price, $less, $gift ] = $line + [ 3 => 0, 4 => 0 ];
			$rows[] = [ 'orderLineId' => ++$this->n, 'productId' => 1, 'productName' => $this->goods[ $code ]['title'] ?? 'Bilinmeyen', 'stockCode' => $code, 'barcode' => $this->goods[ $code ]['barcode'] ?? null, 'quantity' => $qty, 'price' => $price, 'dueAmount' => $price * $qty - $less - $gift, 'sellerInvoiceAmount' => $price * $qty - $less, 'sellerDiscount' => $less, 'sellerCouponDiscount' => 0, 'mallDiscount' => $gift, 'orderItemLineItemStatusName' => 'Created', 'vatRate' => 20, 'sender' => $more['sender'] ?? 'SELLER', 'variantAttributes' => [ [ 'name' => 'Renk', 'value' => 'Mavi' ] ] ];
			if ( isset( $this->goods[ $code ] ) ) { $this->goods[ $code ]['quantity'] -= $qty; }
		}
		$home = [ 'fullName' => 'Ece Su Deneme', 'address' => 'Bağ Sok. No:1 D:2', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'neighborhood' => 'Caferağa', 'postalCode' => '34710', 'gsm' => '5320000000', 'tcId' => '' ];
		$this->parcels[ $id ] = array_diff_key( $more, [ 'at' => 1, 'sender' => 1 ] ) + [
			'id' => (int) $id, 'orderNumber' => '2026' . $this->n, 'shipmentPackageStatus' => 'Created', 'customerId' => 9, 'customerfullName' => 'Ece Su Deneme', 'customerEmail' => 'ece@n11mail.example.com', 'tcIdentityNumber' => null, 'taxId' => null, 'taxOffice' => null,
			'billingAddress' => $home + [ 'taxId' => null, 'taxHouse' => null, 'invoiceType' => 1, 'countryCode' => 'TR' ], 'shippingAddress' => $home, 'cargoProviderName' => 'Aras Kargo', 'cargoTrackingNumber' => 'N' . $this->n, 'cargoTrackingLink' => 'https://kargo.example.com/' . $id, 'totalAmount' => 1, 'lastModifiedDate' => $this->clock( $at ), 'agreedDeliveryDate' => $this->clock( $at + 2 * DAY_IN_SECONDS ), 'micro' => null,
			'lines' => $rows, 'packageHistories' => [ [ 'status' => 'Created', 'createdDate' => $this->clock( $at ) ] ],
		];
		return $id;
	}

	public function turn( string $id, string $status ): void {
		$this->parcels[ $id ] = [ 'shipmentPackageStatus' => $status, 'lastModifiedDate' => max( $this->clock( time() ), $this->parcels[ $id ]['lastModifiedDate'] + 1 ) ] + $this->parcels[ $id ];
	}

	public function answer( $done, $args, $url ) {
		if ( 'api.n11.com' !== wp_parse_url( $url, PHP_URL_HOST ) ) { return $done; }
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$body        = json_decode( (string) $args['body'], true );
		$this->log[] = [ $args['method'], $path, $body ?? (string) $args['body'], $query, microtime( true ) ];
		if ( $this->down ) { return new WP_Error( 'http_request_failed', 'timeout' ); }
		$answer = str_starts_with( $path, '/ws/' ) ? $this->envelope( $path, (string) $args['body'] ) : $this->work( $args['method'], $path, $body, $query, $args['headers'] );
		if ( $this->lose && 'GET' !== $args['method'] && str_contains( $path, $this->lose ) ) {
			$this->lose = '';
			return new WP_Error( 'http_request_failed', 'timeout' );
		}
		return $answer;
	}

	private function envelope( string $path, string $raw ): array {
		$said = static fn( string $inner ) => self::say( '<?xml version="1.0"?><SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"><SOAP-ENV:Body><SaveLinkSellerInvoiceResponse>' . $inner . '</SaveLinkSellerInvoiceResponse></SOAP-ENV:Body></SOAP-ENV:Envelope>' );
		$no   = static fn( string $code, string $words ) => $said( "<result><status>failure</status><errorCode>$code</errorCode><errorMessage>$words</errorMessage></result>" );
		$xml  = simplexml_load_string( $raw );
		$ask  = $xml->children( 'soapenv', true )->Body->children( 'sch', true )->SaveLinkSellerInvoiceRequest->children();
		if ( self::KEY !== (string) $ask->auth->appKey || self::SECRET !== (string) $ask->auth->appSecret ) { return $no( 'SELLER_API.authenticationFailed', 'Kimlik' ); }
		if ( ! in_array( (string) $ask->orderNumber, array_column( $this->parcels, 'orderNumber' ), true ) ) { return $no( 'SELLER_API.order.not.found', 'Sipariş bulunamadı.' ); }
		if ( ! preg_match( '~^https://.+\.pdf$~', (string) $ask->url ) ) { return $no( 'SELLER_API.invalid', 'Adres uygun değil &amp; açılmıyor.' ); }
		$this->bills[ (string) $ask->orderNumber ] = [ (string) $ask->url, (string) $ask->invoiceNumber ];
		return $said( '<result><status>success</status></result>' );
	}

	private function work( string $method, string $path, $body, array $query, array $head ): array {
		$rest = str_starts_with( $path, '/rest/' );
		if ( self::KEY !== ( $head['appkey'] ?? '' ) || self::SECRET !== ( $head['appsecret'] ?? '' ) ) {
			return $rest ? self::say( [ 'code' => 400, 'status' => 'failure', 'errorCode' => 'SELLER_API.authenticationFailed', 'errorMessage' => 'x' ], 400 ) : self::say( [ '@type' => 'SellerApiUserUnauthorizedException' ], 401 );
		}
		if ( '/rest/delivery/v1/shipmentPackages' === $path ) {
			$list = array_values( array_filter( $this->parcels, static fn( $p ) => isset( $query['orderNumber'] ) ? $p['orderNumber'] === $query['orderNumber'] : 'true' === $query['orderByField'] && $p['lastModifiedDate'] >= $query['startDate'] && $p['lastModifiedDate'] <= min( $query['endDate'], $query['startDate'] + 15 * DAY_IN_SECONDS * 1000 ) ) );
			$size = $this->size ?: (int) $query['size'];
			return self::say( [ 'pageCount' => 1, 'totalPages' => (int) ceil( count( $list ) / $size ), 'page' => (int) $query['page'], 'size' => $size, 'content' => array_slice( $list, $size * (int) $query['page'], $size ) ] );
		}
		if ( '/rest/order/v1/update' === $path && 'PUT' === $method && 'Picking' === $body['status'] ) {
			$rows = [];
			foreach ( $body['lines'] as $line ) {
				foreach ( $this->parcels as $id => $one ) {
					if ( in_array( $line['lineId'], array_column( $one['lines'], 'orderLineId' ), true ) ) {
						$fine   = 'Created' === $one['shipmentPackageStatus'] || ! empty( $picked[ $id ] );
						$rows[] = [ 'lineId' => $line['lineId'], 'status' => $fine ? 'SUCCESS' : 'FAIL', 'reasons' => $fine ? null : 'Sipariş onaylamak için uygun statüde değildir.' ];
						if ( $fine && empty( $picked[ $id ] ) ) { $picked[ $id ] = true; $this->turn( (string) $id, 'Picking' ); }
					}
				}
			}
			return self::say( [ 'content' => $rows ] );
		}
		if ( '/ms/product-query' === $path ) {
			$size = $this->size ?: (int) $query['size'];
			return self::say( [ 'content' => array_slice( array_values( $this->goods ), $size * (int) $query['page'], $size ), 'totalElements' => count( $this->goods ), 'totalPages' => (int) ceil( count( $this->goods ) / $size ), 'number' => (int) $query['page'] ] );
		}
		if ( '/ms/product/tasks/price-stock-update' === $path ) {
			if ( empty( $body['payload']['integrator'] ) || empty( $body['payload']['skus'] ) ) { return self::say( [ 'errorCode' => 'TASK_ERR_001', 'errorMessage' => 'Eksik bilgi' ], 500 ); }
			$rows = [];
			foreach ( $body['payload']['skus'] as $sku ) {
				$fine = isset( $this->goods[ $sku['stockCode'] ] ) && ! in_array( $sku['stockCode'], $this->locked, true ) && [ 'stockCode', 'quantity' ] === array_keys( $sku );
				if ( $fine ) { $this->goods[ $sku['stockCode'] ]['quantity'] = $sku['quantity']; }
				$rows[] = [ 'itemCode' => $sku['stockCode'], 'status' => $fine ? 'SUCCESS' : 'FAIL', 'reasons' => $fine ? [] : [ 'Ürün satışa kapalı.' ] ];
			}
			$this->tasks[ $id = 9000 + count( $this->tasks ) ] = $rows;
			return self::say( [ 'id' => $id, 'type' => 'SKU_UPDATE', 'status' => 'IN_QUEUE', 'reasons' => [] ] );
		}
		if ( '/ms/product/task-details/page-query' === $path ) {
			$rows = $this->tasks[ $body['taskId'] ] ?? null;
			return self::say( null === $rows ? (object) [] : [ 'taskId' => $body['taskId'], 'status' => 'PROCESSED', 'skus' => [ 'content' => $rows, 'last' => true, 'totalPages' => 1 ] ] );
		}
		return self::say( [ 'yol' => $path ], 404 );
	}
}
