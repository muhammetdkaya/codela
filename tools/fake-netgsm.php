<?php
/** A stand-in for Netgsm (netgsm.com.tr/dokuman): the subscriber's names, what is left, and the messages it was given. */
final class Codela_Fake_Netgsm {
	public const USER = '8503030303';
	public const KEY  = 'Alt:kullanıcı-1';

	public array $log     = [];
	public array $sent    = [];
	public array $headers = [ 'DUKKAN', 'DUKKAN LTD' ];
	public array $balance = [ [ 'amount' => 1240, 'balance_name' => 'Adet SMS' ], [ 'amount' => '15', 'balance_name' => 'Kredi Bakiye' ] ];
	public string $key    = self::KEY;
	/** '' works, 'down' never answers, 'broken' answers rubbish, a number is Netgsm's own error. */
	public string $mood   = '';

	public function answer( $done, array $args, string $url ) {
		if ( ! str_starts_with( $url, 'https://api.netgsm.com.tr/' ) ) {
			return $done;
		}
		$path = substr( $url, strlen( 'https://api.netgsm.com.tr/' ) );
		$body = json_decode( (string) $args['body'], true );
		$this->log[] = [ $args['method'], $path, $body ];
		if ( 'down' === $this->mood ) {
			return new WP_Error( 'http_request_failed', 'timeout' );
		}
		if ( 'broken' === $this->mood ) {
			return $this->give( 502, '<html>bakım</html>' );
		}
		$right = 'Basic ' . base64_encode( self::USER . ':' . $this->key ) === $args['headers']['Authorization'];
		if ( ! $right ) {
			return $this->give( 406, [ 'code' => '30', 'jobid' => null, 'description' => 'credentials' ] );
		}
		if ( 'GET sms/rest/v2/msgheader' === $args['method'] . ' ' . $path ) {
			return $this->give( 200, [ 'code' => '00', 'msgheaders' => $this->headers, 'description' => 'success' ] );
		}
		if ( 'POST balance' === $args['method'] . ' ' . $path ) {
			return self::USER === $body['usercode'] && $this->key === $body['password'] && 3 === $body['stip'] ? $this->give( 200, [ 'balance' => $this->balance ] ) : $this->give( 200, [ 'code' => '30' ] );
		}
		if ( 'POST sms/rest/v2/send' !== $args['method'] . ' ' . $path ) {
			return $this->give( 404, [ 'code' => '70' ] );
		}
		if ( '' !== $this->mood ) {
			return $this->give( 406, [ 'code' => $this->mood, 'jobid' => null, 'description' => 'error message' ] );
		}
		if ( ! in_array( $body['msgheader'], $this->headers, true ) ) {
			return $this->give( 406, [ 'code' => '40', 'jobid' => null, 'description' => 'header' ] );
		}
		foreach ( $body['messages'] as $one ) {
			if ( ! preg_match( '/^(?:5\d{9}|00\d{8,15})$/', $one['no'] ) || '' === trim( $one['msg'] ) ) {
				return $this->give( 406, [ 'code' => '70', 'jobid' => null, 'description' => 'parameter' ] );
			}
			$this->sent[] = $one + [ 'header' => $body['msgheader'], 'encoding' => $body['encoding'], 'iys' => $body['iysfilter'] ];
		}
		return $this->give( 200, [ 'code' => '00', 'jobid' => '1737721534260505' . count( $this->sent ), 'description' => 'queued' ] );
	}

	private function give( int $status, $body ): array {
		return [ 'headers' => [], 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'response' => [ 'code' => $status, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}
}
