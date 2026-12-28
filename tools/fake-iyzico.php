<?php
/** A stand-in for iyzico (docs.iyzico.com, iyzipay-php 2.0.64): keys and signatures, payment pages, what became of them, refunds. */
final class Codela_Fake_Iyzico {
	public const KEY    = 'AbCdEf0123456789live';
	public const SECRET = 'GhIjKl0123456789secret';

	public array $log     = [];
	/** token => the request that opened it, `said` what became of it. */
	public array $pages   = [];
	public array $refunds = [];
	/** '' works, 'down' never answers, 'broken' answers rubbish, anything else is iyzico's own refusal. */
	public string $mood   = '';
	/** The key pairs it knows. */
	public array $keys    = [ self::KEY => self::SECRET, 'sandbox-AbCdEf0123' => 'sandbox-GhIjKl0123' ];

	public function answer( $done, array $args, string $url ) {
		if ( ! preg_match( '~^https://(sandbox-)?api\.iyzipay\.com(/.*)$~', $url, $at ) ) {
			return $done;
		}
		$body = json_decode( (string) $args['body'], true );
		$this->log[] = [ $at[2], $body, $at[1] ];
		if ( 'down' === $this->mood ) {
			return new WP_Error( 'http_request_failed', 'timeout' );
		}
		if ( 'broken' === $this->mood ) {
			return $this->give( 502, '<html>bakım</html>' );
		}
		[ $kind, $sign ] = explode( ' ', $args['headers']['Authorization'] ) + [ '', '' ];
		parse_str( str_replace( [ '&randomKey:', '&signature:', 'apiKey:' ], [ '&salt=', '&sign=', 'key=' ], base64_decode( $sign ) ), $got );
		$secret = $this->keys[ $got['key'] ?? '' ] ?? null;
		if ( 'IYZWSv2' !== $kind || null === $secret || str_starts_with( $got['key'], 'sandbox-' ) !== (bool) $at[1] ) {
			return $this->no( '1001', 'api bilgileri bulunamadı' );
		}
		if ( ! hash_equals( hash_hmac( 'sha256', $got['salt'] . $at[2] . $args['body'], $secret ), $got['sign'] ) ) {
			return $this->no( '1000', 'Geçersiz imza' );
		}
		if ( '/payment/iyzipos/installment' === $at[2] ) {
			return $this->give( 200, [ 'status' => 'success', 'installmentDetails' => [] ] );
		}
		if ( '' !== $this->mood ) {
			return $this->no( '10051', $this->mood );
		}
		if ( '/payment/iyzipos/checkoutform/initialize/auth/ecom' === $at[2] ) {
			$sum = array_sum( array_map( static fn( $one ) => round( (float) $one['price'] * 100 ), $body['basketItems'] ) );
			foreach ( [ 'id', 'name', 'surname', 'identityNumber', 'email', 'registrationAddress', 'city', 'country', 'ip' ] as $field ) {
				if ( '' === (string) ( $body['buyer'][ $field ] ?? '' ) ) {
					return $this->no( '5000', "buyer.$field gönderilmesi zorunludur" );
				}
			}
			foreach ( [ $body['shippingAddress'], $body['billingAddress'] ] as $place ) {
				if ( array_filter( [ 'address', 'contactName', 'city', 'country' ], static fn( $field ) => '' === (string) ( $place[ $field ] ?? '' ) ) ) {
					return $this->no( '5001', 'adres eksik' );
				}
			}
			foreach ( $body['basketItems'] as $one ) {
				if ( (float) $one['price'] <= 0 || '' === $one['id'] || '' === $one['name'] || '' === $one['category1'] || ! in_array( $one['itemType'], [ 'PHYSICAL', 'VIRTUAL' ], true ) ) {
					return $this->no( '5002', 'Kırılım eksik' );
				}
			}
			if ( (int) $sum !== (int) round( (float) $body['price'] * 100 ) ) {
				return $this->no( '5062', 'Gönderilen tutar tüm kırılımların toplam tutarına eşit olmalıdır' );
			}
			$token = 'tok-' . bin2hex( random_bytes( 8 ) );
			$this->pages[ $token ] = [ 'body' => $body, 'said' => [ 'paymentStatus' => 'INIT_THREEDS' ] ];
			return $this->give( 200, [ 'status' => 'success', 'conversationId' => $body['conversationId'], 'token' => $token, 'checkoutFormContent' => '<script></script>', 'tokenExpireTime' => 1800, 'paymentPageUrl' => 'https://' . $at[1] . 'cpp.iyzipay.com?token=' . $token . '&lang=tr' ] );
		}
		if ( '/payment/iyzipos/checkoutform/auth/ecom/detail/' === $at[2] ) {
			$page = $this->pages[ $body['token'] ] ?? null;
			return $page ? $this->give( 200, [ 'status' => 'success', 'conversationId' => $body['conversationId'], 'token' => $body['token'], 'basketId' => $page['body']['basketId'], 'currency' => $page['body']['currency'] ] + $page['said'] ) : $this->no( '5111', 'token bulunamadı' );
		}
		if ( '/v2/payment/refund' === $at[2] ) {
			$paid = array_filter( $this->pages, static fn( $page ) => ( $page['said']['paymentId'] ?? '' ) === $body['paymentId'] );
			$left = $paid ? round( reset( $paid )['said']['paidPrice'] * 100 ) - array_sum( array_map( static fn( $one ) => $one['paymentId'] === $body['paymentId'] ? round( (float) $one['price'] * 100 ) : 0, $this->refunds ) ) : -1;
			if ( round( (float) $body['price'] * 100 ) > $left ) {
				return $this->no( '5093', 'İade tutarı ödeme tutarından büyük olamaz' );
			}
			$this->refunds[] = $body;
			return $this->give( 200, [ 'status' => 'success', 'paymentId' => $body['paymentId'], 'price' => (float) $body['price'], 'currency' => 'TRY' ] );
		}
		return $this->give( 404, [ 'status' => 'failure', 'errorCode' => '404' ] );
	}

	/** The customer pays on the page: with instalments the bank takes more than was asked for. */
	public function pay( string $token, array $more = [] ): void {
		$body = $this->pages[ $token ]['body'];
		$this->pages[ $token ]['said'] = $more + [ 'paymentStatus' => 'SUCCESS', 'paymentId' => (string) wp_rand( 10000000, 99999999 ), 'fraudStatus' => 1, 'price' => (float) $body['price'], 'paidPrice' => (float) $body['paidPrice'], 'installment' => 1, 'lastFourDigits' => '4242' ];
	}

	private function no( string $code, string $text ): array {
		return $this->give( 200, [ 'status' => 'failure', 'errorCode' => $code, 'errorMessage' => $text, 'locale' => 'tr' ] );
	}

	private function give( int $status, $body ): array {
		return [ 'headers' => [], 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'response' => [ 'code' => $status, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}
}
