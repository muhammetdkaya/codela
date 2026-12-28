<?php
/**
 * KolayBi, Bizim Hesap and Paraşüt, imitated with the fields of their own documents, so the invoice connection can be
 * tried without an account. Only tests load this file; nothing leaves the site.
 */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

final class Codela_Fake_Invoice_Firms {

	public array $log = [];
	public array $made = [ 'contacts' => [], 'products' => [], 'drafts' => [], 'official' => [], 'sent' => [] ];
	/** Turned by the tests: `lose` drops the answer of the next question whose address ends so, `refuse` says no to it. */
	public string $lose = '', $refuse = '';
	public bool $down = false, $slow = false, $einvoice = false, $right = true, $broken_job = false;
	public float $wrong = 0.0;
	public int $companies = 1, $refreshed = 0;
	public string $key = 'kolaybi-anahtari-1', $token = 'kolaybi-token-1', $pass = 'parasut-erisim-1', $renew = 'parasut-yenile-1', $challenge = '';
	private int $n = 1000;

	private static function say( $data, int $code = 200 ): array {
		return [ 'headers' => [], 'body' => null === $data ? '' : wp_json_encode( $data ), 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}

	public static function file(): string {
		return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\n" . str_repeat( "% fatura\n", 200 ) . "trailer<</Root 1 0 R>>\n%%EOF\n";
	}

	/** Questions of one kind so far. */
	public function asked( string $method, string $path ): array {
		return array_values( array_filter( $this->log, static fn( $l ) => $l[0] === $method && (bool) preg_match( '#' . $path . '#', $l[1] ) ) );
	}

	public function answer( $done, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( ! in_array( $host, [ 'ofis-api.kolaybi.com', 'ofis-sandbox-api.kolaybi.com', 'bizimhesap.com', 'api.parasut.com', 'id.parasut.com', 'dosya.parasut.example.com' ], true ) ) {
			return $done;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$body        = is_array( $args['body'] ) ? $args['body'] : json_decode( (string) $args['body'], true );
		$this->log[] = [ $args['method'], $path, $body, $query, $host ];
		if ( $this->down ) {
			return new WP_Error( 'http_request_failed', 'timeout' );
		}
		if ( $this->refuse && 'POST' === $args['method'] && str_ends_with( $path, $this->refuse ) ) {
			return self::say( [ 'success' => false, 'message' => 'Kontör yetersiz.', 'errors' => [ [ 'title' => 'Hata', 'detail' => 'Kontör yetersiz.' ] ], 'error' => 'Kontör yetersiz.' ], 422 );
		}
		$answer = match ( $host ) {
			'bizimhesap.com' => $this->bizimhesap( $body ),
			'id.parasut.com' => $this->door( $body ),
			'api.parasut.com' => $this->parasut( $args, $path, $body, $query ),
			'dosya.parasut.example.com' => [ 'body' => self::file() ] + self::say( null ),
			default => $this->kolaybi( $args, substr( $path, strlen( '/kolaybi/v1' ) ), $body, $query ),
		};
		if ( $this->lose && 'POST' === $args['method'] && str_ends_with( $path, $this->lose ) ) {
			$this->lose = '';
			return new WP_Error( 'http_request_failed', 'timeout' );
		}
		return $answer;
	}

	private function kolaybi( array $args, string $path, $body, array $query ): array {
		$ok = static fn( $data ) => self::say( [ 'success' => true, 'data' => $data ] );
		if ( 'deneme-kanali' !== ( $args['headers']['Channel'] ?? '' ) ) { return self::say( [ 'success' => false, 'message' => 'Kanal yok' ], 404 ); }
		if ( '/access_token' === $path ) { return $this->key === $body['api_key'] ? $ok( $this->token ) : self::say( [ 'success' => false ], 401 ); }
		if ( 'Bearer ' . $this->token !== ( $args['headers']['Authorization'] ?? '' ) ) { return self::say( [ 'success' => false ], 401 ); }
		$id = ++$this->n;
		if ( '/associates' === $path ) {
			$this->made['contacts'][ $id ] = $body;
			return $ok( [ 'id' => $id, 'address' => [ [ 'id' => $id + 50000 ] ] ] );
		}
		if ( '/products' === $path ) {
			$this->made['products'][ $id ] = $body;
			return $ok( [ 'id' => $id ] );
		}
		if ( '/invoices' === $path && 'GET' === $args['method'] ) {
			$list = array_filter( $this->made['drafts'], static fn( $d ) => (string) $d['contact_id'] === (string) $query['associate_id'] );
			return $ok( array_map( static fn( $key, $d ) => [ 'document_id' => $key, 'description' => $d['description'], 'grand_total' => $d['grand_total'] ], array_keys( $list ), $list ) );
		}
		if ( '/invoices' === $path ) {
			$total = 0.0;
			foreach ( $body['items'] as $line ) { $total += round( (float) $line['quantity'] * (float) $line['unit_price'], 4 ) * ( 1 + $line['vat_rate'] / 100 ); }
			$total = round( $total, 2 ) + $this->wrong;
			$this->made['drafts'][ $id ] = $body + [ 'grand_total' => $total ];
			return $ok( [ 'document_id' => $id, 'grand_total' => $total ] );
		}
		$paper = fn( int $draft ): array => [ 'uuid' => $this->made['official'][ $draft ], 'no' => 'KLB2026' . str_pad( (string) $draft, 9, '0', STR_PAD_LEFT ), 'scenario' => 'EARSIVFATURA', 'status' => 'sent_to_provider' ];
		if ( '/invoices/e-document/create' === $path ) {
			$draft = (int) $body['document_id'];
			if ( isset( $this->made['official'][ $draft ] ) || ! isset( $this->made['drafts'][ $draft ] ) ) { return self::say( [ 'success' => false, 'message' => 'Taslak yok' ], 404 ); }
			$this->made['official'][ $draft ] = wp_generate_uuid4();
			return $ok( $paper( $draft ) );
		}
		if ( '/invoices/e-document/view' === $path ) {
			return $this->slow ? self::say( [ 'success' => false, 'message' => 'Hazır değil' ], 404 ) : $ok( [ 'src' => base64_encode( self::file() ), 'output_type' => 'pdf' ] );
		}
		$draft = (int) basename( $path );
		return $ok( ( isset( $this->made['official'][ $draft ] ) ? $paper( $draft ) : [ 'uuid' => null, 'no' => null ] ) + [ 'document_id' => $draft ] );
	}

	private function bizimhesap( $body ): array {
		if ( 'FIRMA123456789' !== $body['firmId'] ) { return self::say( [ 'error' => 'Firma bulunamadı', 'guid' => '', 'url' => '' ] ); }
		$this->made['sent'][] = $body;
		return self::say( [ 'error' => '', 'guid' => 'G' . ++$this->n, 'url' => 'https://bizimhesap.com/web/ngn/doc/ngnorder?id=' . $this->n ] );
	}

	private function door( $body ): array {
		if ( 'istemci-1' !== $body['client_id'] || 'istemci-gizli-1' !== $body['client_secret'] ) { return self::say( [ 'error' => 'invalid_client' ], 401 ); }
		if ( 'authorization_code' === $body['grant_type'] ) {
			$proof = rtrim( strtr( base64_encode( hash( 'sha256', $body['code_verifier'], true ) ), '+/', '-_' ), '=' );
			if ( 'dogru-kod' !== $body['code'] || $proof !== $this->challenge ) { return self::say( [ 'error' => 'invalid_grant' ], 400 ); }
		} else {
			// The old one works once.
			if ( $this->renew !== $body['refresh_token'] ) { return self::say( [ 'error' => 'invalid_grant' ], 400 ); }
			++$this->refreshed;
			$this->pass  = 'parasut-erisim-' . ( $this->refreshed + 1 );
			$this->renew = 'parasut-yenile-' . ( $this->refreshed + 1 );
		}
		return self::say( [ 'access_token' => $this->pass, 'refresh_token' => $this->renew, 'expires_in' => 300 ] );
	}

	private function parasut( array $args, string $path, $body, array $query ): array {
		if ( 'Bearer ' . $this->pass !== ( $args['headers']['Authorization'] ?? '' ) ) { return self::say( [ 'errors' => [ [ 'title' => 'Unauthorized' ] ] ], 401 ); }
		if ( '/v4/me' === $path ) {
			$list = [ [ 'id' => '1', 'type' => 'user_roles', 'attributes' => [ 'third_party_api_access' => $this->right ] ] ];
			for ( $i = 1; $i <= $this->companies; $i++ ) { $list[] = [ 'id' => (string) ( 700 + $i ), 'type' => 'companies', 'attributes' => [ 'name' => "Deneme Firması $i" ] ]; }
			return self::say( [ 'data' => [ 'id' => '9', 'type' => 'users' ], 'included' => $list ] );
		}
		if ( ! preg_match( '#^/v4/70\d(/.*)$#', $path, $part ) ) { return self::say( [ 'errors' => [] ], 404 ); }
		$path = $part[1];
		$id   = ++$this->n;
		$kind = [ '/contacts' => 'contacts', '/products' => 'products', '/sales_invoices' => 'drafts' ][ $path ] ?? '';
		if ( '/products' === $path && 'GET' === $args['method'] ) {
			return self::say( [ 'data' => 'STOK-1' === ( $query['filter']['code'] ?? '' ) ? [ [ 'id' => '55', 'type' => 'products', 'attributes' => [ 'code' => 'STOK-1', 'archived' => false ] ] ] : [] ] );
		}
		if ( '/sales_invoices' === $path && 'GET' === $args['method'] ) {
			$list = array_filter( $this->made['drafts'], static fn( $d ) => ( $d['data']['relationships']['contact']['data']['id'] ?? '' ) === $query['filter']['contact_id'] );
			return self::say( [ 'data' => array_map( static fn( $key, $d ) => [ 'id' => (string) $key, 'type' => 'sales_invoices', 'attributes' => $d['data']['attributes'] + [ 'net_total' => $d['net'] ] ], array_keys( $list ), $list ) ] );
		}
		if ( $kind ) {
			$more = [];
			if ( 'drafts' === $kind ) {
				$total = 0.0;
				foreach ( $body['data']['relationships']['details']['data'] as $line ) { $total += $line['attributes']['quantity'] * $line['attributes']['unit_price'] * ( 1 + $line['attributes']['vat_rate'] / 100 ); }
				$body['net'] = (string) ( round( $total, 2 ) + $this->wrong );
				$more        = [ 'net_total' => $body['net'] ];
			}
			$this->made[ $kind ][ $id ] = $body;
			return self::say( [ 'data' => [ 'id' => (string) $id, 'attributes' => $more ] ], 201 );
		}
		if ( '/e_invoice_inboxes' === $path ) { return self::say( [ 'data' => $this->einvoice ? [ [ 'id' => '1', 'attributes' => [ 'e_invoice_address' => 'urn:mail:defaultpk@firma.example.com' ] ] ] : [] ] ); }
		if ( in_array( $path, [ '/e_archives', '/e_invoices' ], true ) ) {
			$draft = (int) ( $body['data']['relationships']['sales_invoice']['data']['id'] ?? $body['data']['relationships']['invoice']['data']['id'] );
			if ( isset( $this->made['official'][ $draft ] ) ) { return self::say( [ 'errors' => [ [ 'title' => 'Hata', 'detail' => 'Fatura zaten resmileşmiş.' ] ] ], 422 ); }
			if ( ! $this->broken_job ) { $this->made['official'][ $draft ] = [ 'type' => substr( $path, 1 ), 'body' => $body ]; }
			return self::say( [ 'data' => [ 'id' => 'is-' . $draft, 'type' => 'trackable_jobs', 'attributes' => [ 'status' => 'running' ] ] ], 201 );
		}
		if ( str_starts_with( $path, '/trackable_jobs/' ) ) {
			return self::say( [ 'data' => [ 'id' => basename( $path ), 'attributes' => $this->broken_job ? [ 'status' => 'error', 'errors' => [ 'Vergi numarası hatalı.' ] ] : [ 'status' => $this->slow ? 'running' : 'done' ] ] ] );
		}
		if ( str_starts_with( $path, '/sales_invoices/' ) ) {
			$draft = (int) basename( $path );
			$paper = $this->made['official'][ $draft ] ?? null;
			return self::say( [ 'data' => [ 'id' => (string) $draft, 'attributes' => [], 'relationships' => [ 'active_e_document' => [ 'data' => $paper ? [ 'id' => (string) ( $draft + 90000 ), 'type' => $paper['type'] ] : null ] ] ], 'included' => $paper ? [ [ 'id' => (string) ( $draft + 90000 ), 'type' => $paper['type'], 'attributes' => [ 'invoice_number' => 'PRS2026' . str_pad( (string) $draft, 9, '0', STR_PAD_LEFT ) ] ] ] : [] ] );
		}
		if ( str_ends_with( $path, '/pdf' ) ) { return self::say( [ 'data' => [ 'id' => '1', 'attributes' => [ 'url' => 'https://dosya.parasut.example.com/fatura.pdf' ] ] ] ); }
		return self::say( [ 'errors' => [] ], 404 );
	}
}
