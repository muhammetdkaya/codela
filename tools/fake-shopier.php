<?php
/** A stand-in for Shopier's product list and for the servers that hold the pictures. */
final class Codela_Fake_Shopier {
	public const KEY = 'eyJhbGciOiJSUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.imza_imza-imza';

	public array $log      = [];
	public array $products = [];
	/** '' works, a number is the answer's status, 'down' never answers. */
	public string $mood    = '';
	/** Pictures that are not there, or not pictures. */
	public array $gone     = [];
	public array $fetched  = [];

	public static function product( int $id, array $more = [] ): array {
		return $more + [
			'id' => (string) $id, 'title' => "Shopier ürünü $id", 'description' => "<p>Açıklama $id</p>", 'type' => 'physical', 'dateCreated' => '2026-12-01T10:00:00+0300', 'url' => "https://www.shopier.com/$id",
			'media' => [ [ 'id' => 'b', 'type' => 'image', 'url' => "https://cdn.shopier.example/$id-2.png", 'placement' => 2 ], [ 'id' => 'a', 'type' => 'image', 'url' => "https://cdn.shopier.example/$id-1.png", 'placement' => 1 ] ],
			'priceData' => [ 'currency' => 'TRY', 'price' => '299.90', 'discount' => false, 'discountedPrice' => '0', 'shippingPrice' => '0' ],
			'stockStatus' => 'inStock', 'stockQuantity' => 7, 'shippingPayer' => 'buyerPays', 'categories' => [ [ 'id' => '1', 'title' => 'Takı' ] ], 'variants' => [], 'options' => [], 'singleOption' => false,
		];
	}

	public function answer( $done, array $args, string $url ) {
		if ( str_starts_with( $url, 'https://api.shopier.com/v1/products' ) ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $ask );
			$this->log[] = $ask;
			if ( 'down' === $this->mood ) {
				return new WP_Error( 'http_request_failed', 'timeout' );
			}
			if ( '' !== $this->mood ) {
				return $this->give( (int) $this->mood, [ 'code' => 'x', 'message' => 'x' ] );
			}
			if ( 'Bearer ' . self::KEY !== $args['headers']['Authorization'] ) {
				return $this->give( 401, [ 'code' => 'unauthorized' ] );
			}
			$all = count( $this->products );
			return $this->give( 200, array_slice( $this->products, ( (int) $ask['page'] - 1 ) * (int) $ask['limit'], (int) $ask['limit'] ), [ 'shopier-pagination-page' => $ask['page'], 'shopier-pagination-limit' => $ask['limit'], 'shopier-pagination-total-pages' => (string) ceil( $all / (int) $ask['limit'] ), 'shopier-pagination-total-items' => (string) $all ] );
		}
		if ( preg_match( '~^https://cdn\.[\w.]+\.example/~', $url ) ) {
			$this->fetched[] = $url;
			if ( in_array( $url, $this->gone, true ) ) {
				return $this->give( 404, 'yok' );
			}
			$picture = imagecreatetruecolor( 40, 40 );
			imagefill( $picture, 0, 0, imagecolorallocate( $picture, crc32( $url ) & 255, 120, 90 ) );
			ob_start();
			imagepng( $picture );
			$bytes = str_contains( $url, 'sahte' ) ? '<?php echo 1;' : ob_get_contents();
			ob_end_clean();
			file_put_contents( $args['filename'], $bytes );
			return $this->give( 200, '' );
		}
		return $done;
	}

	private function give( int $status, $body, array $head = [] ): array {
		return [ 'headers' => $head, 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'response' => [ 'code' => $status, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}
}
