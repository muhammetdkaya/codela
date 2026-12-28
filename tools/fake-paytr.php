<?php
/** A stand-in for PayTR (dev.paytr.com): signatures, payment pages, what became of them, its call to the shop, refunds. */
final class Codela_Fake_Paytr {
	public const SHOP   = '123456';
	public const KEY    = 'aBcDeFgHiJkLmNoP';
	public const SECRET = 'QrStUvWxYz012345';

	public array $log     = [];
	/** merchant_oid => the request that opened it, `said` what became of it. */
	public array $pages   = [];
	public array $refunds = [];
	/** '' works, 'down' never answers, 'lost' does the work and never answers, anything else is PayTR's refusal. */
	public string $mood   = '';

	private static function sign( string $text ): string {
		return base64_encode( hash_hmac( 'sha256', $text . self::SECRET, self::KEY, true ) );
	}

	public function answer( $done, array $args, string $url ) {
		if ( ! str_starts_with( $url, 'https://www.paytr.com/odeme/' ) ) {
			return $done;
		}
		$path = substr( $url, strlen( 'https://www.paytr.com/odeme/' ) );
		$body = (array) $args['body'];
		$this->log[] = [ $path, $body ];
		if ( 'down' === $this->mood ) {
			return new WP_Error( 'http_request_failed', 'timeout' );
		}
		if ( self::SHOP !== $body['merchant_id'] ) {
			return $this->give( [ 'status' => 'error', 'err_no' => '001', 'err_msg' => 'merchant_id gecersiz' ] );
		}
		if ( 'api/get-token' === $path ) {
			$fields = [ 'merchant_id', 'user_ip', 'merchant_oid', 'email', 'payment_amount', 'user_basket', 'no_installment', 'max_installment', 'currency', 'test_mode' ];
			if ( ! hash_equals( self::sign( implode( '', array_map( static fn( $field ) => $body[ $field ], $fields ) ) ), $body['paytr_token'] ) ) {
				return $this->give( [ 'status' => 'failed', 'reason' => 'paytr_token gecersiz' ] );
			}
			foreach ( [ 'user_name' => 60, 'user_address' => 400, 'user_phone' => 20, 'email' => 100, 'merchant_ok_url' => 400, 'merchant_fail_url' => 400, 'user_ip' => 39 ] as $field => $most ) {
				if ( '' === $body[ $field ] || mb_strlen( $body[ $field ] ) > $most ) {
					return $this->give( [ 'status' => 'failed', 'reason' => "Gecersiz alan: $field" ] );
				}
			}
			$goods = json_decode( base64_decode( $body['user_basket'] ), true );
			if ( ! ctype_alnum( $body['merchant_oid'] ) || strlen( $body['merchant_oid'] ) > 64 || isset( $this->pages[ $body['merchant_oid'] ] ) || ! ctype_digit( $body['payment_amount'] ) || ! is_array( $goods ) || 3 !== count( $goods[0] ) ) {
				return $this->give( [ 'status' => 'failed', 'reason' => 'Gecersiz istek' ] );
			}
			if ( '' !== $this->mood ) {
				return $this->give( [ 'status' => 'failed', 'reason' => $this->mood ] );
			}
			$token = bin2hex( random_bytes( 32 ) );
			$this->pages[ $body['merchant_oid'] ] = [ 'body' => $body, 'token' => $token, 'said' => null ];
			return $this->give( [ 'status' => 'success', 'token' => $token ] );
		}
		if ( 'durum-sorgu' === $path ) {
			if ( ! hash_equals( self::sign( $body['merchant_id'] . $body['merchant_oid'] ), $body['paytr_token'] ) ) {
				return $this->give( [ 'status' => 'error', 'err_no' => '002', 'err_msg' => 'paytr_token gecersiz' ] );
			}
			$said = $this->pages[ $body['merchant_oid'] ]['said'] ?? null;
			return $said && 'success' === $said['status']
				? $this->give( [ 'status' => 'success', 'payment_amount' => $this->lira( $this->pages[ $body['merchant_oid'] ]['body']['payment_amount'] ), 'payment_total' => $this->lira( $said['total'] ), 'payment_date' => '2026-12-28 12:00:00', 'currency' => $this->pages[ $body['merchant_oid'] ]['body']['currency'], 'taksit' => (string) $said['count'], 'masked_pan' => '455359******4242', 'test_mode' => $said['test'], 'returns' => array_values( array_filter( $this->refunds, static fn( $one ) => $one['merchant_oid'] === $body['merchant_oid'] ) ) ] )
				: $this->give( [ 'status' => 'error', 'err_no' => '004', 'err_msg' => 'merchant_oid ile basarili odeme bulunamadi' ] );
		}
		if ( 'iade' === $path ) {
			if ( ! hash_equals( self::sign( $body['merchant_id'] . $body['merchant_oid'] . $body['return_amount'] ), $body['paytr_token'] ) || ! preg_match( '/^\d+\.\d\d$/', $body['return_amount'] ) || ! ctype_alnum( $body['reference_no'] ) ) {
				return $this->give( [ 'status' => 'error', 'err_no' => '002', 'err_msg' => 'paytr_token gecersiz' ] );
			}
			$cents = static fn( string $lira ): int => (int) round( (float) $lira * 100 );
			$back  = array_sum( array_map( static fn( $one ) => $one['merchant_oid'] === $body['merchant_oid'] ? $cents( $one['return_amount'] ) : 0, $this->refunds ) );
			if ( empty( $this->pages[ $body['merchant_oid'] ]['said'] ) || $back + $cents( $body['return_amount'] ) > (int) $this->pages[ $body['merchant_oid'] ]['body']['payment_amount'] ) {
				return $this->give( [ 'status' => 'error', 'err_no' => '006', 'err_msg' => 'Toplam iade tutari odeme tutarindan fazla olamaz' ] );
			}
			$this->refunds[] = $body;
			return 'lost' === $this->mood ? new WP_Error( 'http_request_failed', 'timeout' ) : $this->give( [ 'status' => 'success', 'is_test' => 0, 'merchant_oid' => $body['merchant_oid'], 'return_amount' => $body['return_amount'] ] );
		}
		return $this->give( [ 'status' => 'error', 'err_no' => '404' ] );
	}

	private function lira( $cents ): string {
		return str_replace( '.', ',', (string) ( $cents / 100 ) );
	}

	/** The customer pays on the page. @return array What PayTR then tells the shop. */
	public function pay( string $oid, array $more = [] ): array {
		$body = $this->pages[ $oid ]['body'];
		$said = $more + [ 'status' => 'success', 'total' => (int) $body['payment_amount'], 'count' => 1, 'test' => (int) $body['test_mode'] ];
		$this->pages[ $oid ]['said'] = $said;
		return array_filter( [
			'merchant_oid'       => $oid,
			'status'             => $said['status'],
			'total_amount'       => (string) $said['total'],
			'hash'               => base64_encode( hash_hmac( 'sha256', $oid . self::SECRET . $said['status'] . $said['total'], self::KEY, true ) ),
			'payment_type'       => 'card',
			'currency'           => 'success' === $said['status'] ? $body['currency'] : null,
			'payment_amount'     => 'success' === $said['status'] ? $body['payment_amount'] : null,
			'failed_reason_code' => 'success' === $said['status'] ? null : '0',
			'failed_reason_msg'  => 'success' === $said['status'] ? null : ( $said['why'] ?? 'Yetersiz bakiye' ),
			'test_mode'          => $said['test'] ? '1' : null,
		], static fn( $value ) => null !== $value );
	}

	private function give( array $body ): array {
		return [ 'headers' => [], 'body' => wp_json_encode( $body ), 'response' => [ 'code' => 200, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}
}
