<?php
/**
 * Paraşüt: the official e-Fatura or e-Arşiv through the shop's own Paraşüt account (2.1 P1-43).
 * Written after devhub.parasut.com and Paraşüt's own API description (v4), 28 December 2026.
 *
 * The owner makes an application at Paraşüt DevHub and says yes to it on Paraşüt's own page; no password comes here.
 * The pass lives five minutes and is changed with another one that works only once, so changing is done by one
 * request at a time.
 */

namespace Codela\Includes\Billers;

use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppBiller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Parasut {

	public const NAME  = 'Paraşüt';
	private const API  = 'https://api.parasut.com/v4';
	private const DOOR = 'https://id.parasut.com/realms/parasut/protocol/openid-connect';
	private const PAID = [ 'wire' => 'EFT/HAVALE', 'door' => 'KAPIDAODEME', 'agent' => 'ODEMEARACISI' ];
	private const DOCS = [ 'e_archives' => 'archive', 'e_invoices' => 'invoice' ];

	/* ------------------------------------------------------------ The way in */

	/** Where Paraşüt sends the owner back to; the same address is written into the application there. */
	public static function back(): string {
		return StoreApp::url( 'ayarlar/baglantilar/parasut' );
	}

	public static function door( array $ask ): string {
		return self::DOOR . '/auth?' . http_build_query( [
			'client_id'             => $ask['id'],
			'redirect_uri'          => self::back(),
			'response_type'         => 'code',
			'scope'                 => 'openid offline_access',
			'state'                 => $ask['state'],
			'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', $ask['verifier'], true ) ), '+/', '-_' ), '=' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE writes the challenge this way.
			'code_challenge_method' => 'S256',
		], '', '&', PHP_QUERY_RFC3986 );
	}

	/** @return array|\WP_Error The passes, sealed by the caller. */
	private static function token( array $secret, array $more ) {
		$answer = StoreAppBiller::ask( 'POST', self::DOOR . '/token', [ 'Content-Type' => 'application/x-www-form-urlencoded' ], $more + [ 'client_id' => $secret['id'], 'client_secret' => $secret['secret'] ] );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$data = $answer['data'];
		if ( $answer['status'] >= 300 || ! is_string( $data['access_token'] ?? null ) || ! is_string( $data['refresh_token'] ?? null ) ) {
			return StoreAppApi::fail( 'biller_key', 409 );
		}
		return [ 'id' => $secret['id'], 'secret' => $secret['secret'], 'access' => $data['access_token'], 'refresh' => $data['refresh_token'], 'until' => time() + max( 30, (int) ( $data['expires_in'] ?? 300 ) ), 'since' => time() ];
	}

	/** The owner is back with Paraşüt's yes. @return array|\WP_Error [ passes, companies ] */
	public static function enter( array $ask, string $code ) {
		$secret = self::token( $ask, [ 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::back(), 'code_verifier' => $ask['verifier'] ] );
		if ( is_wp_error( $secret ) ) {
			return $secret;
		}
		$me = StoreAppBiller::ask( 'GET', self::API . '/me?include=user_roles,companies', [ 'Authorization' => 'Bearer ' . $secret['access'] ] );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$companies = [];
		$right     = null;
		foreach ( (array) ( $me['data']['included'] ?? [] ) as $one ) {
			if ( 'companies' === ( $one['type'] ?? '' ) && ctype_digit( (string) ( $one['id'] ?? '' ) ) ) {
				$companies[] = [ 'id' => (string) $one['id'], 'name' => mb_substr( sanitize_text_field( (string) ( $one['attributes']['name'] ?? '' ) ), 0, 120 ) ?: 'Firma ' . $one['id'] ];
			} elseif ( 'user_roles' === ( $one['type'] ?? '' ) && isset( $one['attributes']['third_party_api_access'] ) ) {
				$right = $right || ! empty( $one['attributes']['third_party_api_access'] ) && 'na' !== $one['attributes']['third_party_api_access'];
			}
		}
		if ( $me['status'] >= 300 || ! $companies || false === $right ) {
			return StoreAppApi::fail( 'biller_right', 409 );
		}
		return [ $secret, $companies ];
	}

	/** A pass that will last for the coming minute. `$rest`: how old it may grow before it is changed anyway. */
	public static function ready( int $rest = 0 ) {
		global $wpdb;
		$fresh = static function () use ( $rest ): bool {
			$secret = StoreAppBiller::secret();
			return $rest ? ( $secret['since'] ?? 0 ) > time() - $rest : ( $secret['until'] ?? 0 ) > time() + 90;
		};
		if ( $fresh() ) {
			return true;
		}
		$lock = 'codela_parasut_' . substr( md5( DB_NAME . $wpdb->prefix ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 25 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			return StoreAppApi::fail( 'biller_down', 502 );
		}
		try {
			// Whoever was before us may have changed it.
			wp_cache_delete( 'codela_biller', 'options' );
			if ( $fresh() ) {
				return true;
			}
			$old = StoreAppBiller::secret();
			if ( empty( $old['refresh'] ) ) {
				return StoreAppApi::fail( 'biller_key', 409 );
			}
			$new = self::token( $old, [ 'grant_type' => 'refresh_token', 'refresh_token' => $old['refresh'] ] );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			return StoreAppBiller::keep_secret( $new ) ? true : StoreAppApi::fail( 'failed', 500 );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		}
	}

	/* ------------------------------------------------------------ Questions */

	/** @return array|\WP_Error The whole answer; [] when there is nothing yet (204). */
	private static function call( string $method, string $path, ?array $body = null ) {
		$secret = StoreAppBiller::secret();
		$answer = StoreAppBiller::ask( $method, self::API . '/' . rawurlencode( (string) ( $secret['company'] ?? '' ) ) . $path, [ 'Authorization' => 'Bearer ' . ( $secret['access'] ?? '' ), 'Content-Type' => 'application/vnd.api+json' ], null === $body ? null : (string) wp_json_encode( $body ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 401 === $answer['status'] ) {
			// Turned away with a pass that is new: Paraşüt no longer wants us. With an old one: it is changed before the next step.
			if ( ( $secret['since'] ?? 0 ) > time() - 20 ) {
				return StoreAppApi::fail( 'biller_key', 409 );
			}
			StoreAppBiller::keep_secret( [ 'until' => 0 ] );
			return StoreAppApi::fail( 'biller_down', 502 );
		}
		if ( 403 === $answer['status'] ) {
			return StoreAppApi::fail( 'biller_right', 409 );
		}
		return $answer['status'] < 300 ? (array) $answer['data'] : StoreAppBiller::refuse( self::said( $answer['data']['errors'] ?? [] ) );
	}

	private static function said( $errors ): string {
		$words = [];
		foreach ( (array) $errors as $one ) {
			$words[] = is_array( $one ) ? (string) ( $one['detail'] ?? '' ?: $one['title'] ?? '' ) : ( is_string( $one ) ? $one : '' );
		}
		return implode( ' ', array_unique( array_filter( $words ) ) );
	}

	private static function made( $answer ) {
		return is_wp_error( $answer ) ? $answer : ( ctype_digit( (string) ( $answer['data']['id'] ?? '' ) ) ? (string) $answer['data']['id'] : StoreAppBiller::refuse( '' ) );
	}

	/** @return true|false|\WP_Error true: one step further. false: Paraşüt needs time. */
	public static function step( callable $job, array $bill, callable $keep ) {
		return empty( $bill['draft'] ) ? self::draft( $job(), $bill, $keep ) : self::official( $bill, $keep );
	}

	private static function draft( $job, array $bill, callable $keep ) {
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$to = $job['to'];
		if ( empty( $bill['contact'] ) ) {
			$number = $job['number']();
			if ( is_wp_error( $number ) ) {
				return $number;
			}
			$id = self::made( self::call( 'POST', '/contacts', [ 'data' => [ 'type' => 'contacts', 'attributes' => array_filter( [
				'name'         => $to['company'] ?: $to['first'] . ' ' . $to['last'],
				'short_name'   => $to['alias'],
				'contact_type' => $to['company'] ? 'company' : 'person',
				'account_type' => 'customer',
				'tax_number'   => $number,
				'tax_office'   => $to['office'],
				'email'        => $to['email'],
				'phone'        => $to['phone'],
				'address'      => $to['address'],
				'district'     => $to['district'],
				'city'         => $to['city'],
			] ) ] ] ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$keep( [ 'contact' => $id ] );
			return true;
		}
		$goods = StoreAppBiller::goods( $job['lines'], $bill, $keep, [ self::class, 'product' ] );
		if ( null !== $goods ) {
			return $goods;
		}
		$number = $job['number']();
		if ( is_wp_error( $number ) ) {
			return $number;
		}
		// A buyer who is on e-Fatura gets that, everybody else e-Arşiv.
		if ( ! isset( $bill['inbox'] ) ) {
			$list = '11111111111' === $number ? [] : self::call( 'GET', '/e_invoice_inboxes?' . http_build_query( [ 'filter' => [ 'vkn' => $number ] ] ) );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			$keep( [ 'inbox' => mb_substr( sanitize_text_field( (string) ( $list['data'][0]['attributes']['e_invoice_address'] ?? '' ) ), 0, 200 ) ] );
			return true;
		}
		// Asked before, but the answer never came: it may be there already.
		if ( ! empty( $bill['tried'] ) ) {
			if ( $bill['tried'] > time() - 20 ) {
				return false;
			}
			$list = self::call( 'GET', '/sales_invoices?' . http_build_query( [ 'filter' => [ 'contact_id' => $bill['contact'] ], 'sort' => '-id', 'page' => [ 'size' => 25 ] ] ) );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( (array) ( $list['data'] ?? [] ) as $one ) {
				if ( $job['order'] === (string) ( $one['attributes']['order_no'] ?? '' ) && ctype_digit( (string) $one['id'] ) ) {
					return self::kept( (string) $one['id'], $one['attributes']['net_total'] ?? null, $job, $keep );
				}
			}
		}
		$lines = [];
		foreach ( $job['lines'] as $line ) {
			$lines[] = [ 'type' => 'sales_invoice_details', 'attributes' => [ 'quantity' => $line['qty'], 'unit_price' => (float) StoreAppBiller::price( $line ), 'vat_rate' => $line['rate'], 'description' => $line['name'] ], 'relationships' => [ 'product' => [ 'data' => [ 'id' => $bill['goods'][ $line['key'] ], 'type' => 'products' ] ] ] ];
		}
		$keep( [ 'tried' => time() ] );
		$made = self::call( 'POST', '/sales_invoices', [ 'data' => [
			'type'          => 'sales_invoices',
			'attributes'    => array_filter( [
				'item_type'       => 'invoice',
				'description'     => $job['note'],
				'issue_date'      => StoreAppBiller::on_day(),
				'due_date'        => StoreAppBiller::on_day(),
				'currency'        => 'TRL',
				'order_no'        => $job['order'],
				'order_date'      => $job['day'],
				'billing_address' => $to['address'],
				'billing_phone'   => $to['phone'],
				'tax_office'      => $to['office'],
				'tax_number'      => $number,
				'district'        => $to['district'],
				'city'            => $to['city'],
			] ),
			'relationships' => [ 'details' => [ 'data' => $lines ], 'contact' => [ 'data' => [ 'id' => $bill['contact'], 'type' => 'contacts' ] ] ],
		] ] );
		if ( is_wp_error( $made ) ) {
			if ( 'biller_down' !== $made->get_error_message() ) {
				$keep( [ 'tried' => 0 ] );
			}
			return $made;
		}
		$id = (string) ( $made['data']['id'] ?? '' );
		return ctype_digit( $id ) ? self::kept( $id, $made['data']['attributes']['net_total'] ?? null, $job, $keep ) : StoreAppApi::fail( 'biller_down', 502 );
	}

	/** The shop may have this product in Paraşüt already, with its stock: found by its code. */
	public static function product( array $line ) {
		if ( '' !== $line['sku'] ) {
			$list = self::call( 'GET', '/products?' . http_build_query( [ 'filter' => [ 'code' => $line['sku'] ] ] ) );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( (array) ( $list['data'] ?? [] ) as $one ) {
				if ( $line['sku'] === (string) ( $one['attributes']['code'] ?? '' ) && empty( $one['attributes']['archived'] ) && ctype_digit( (string) ( $one['id'] ?? '' ) ) ) {
					return (string) $one['id'];
				}
			}
		}
		return self::made( self::call( 'POST', '/products', [ 'data' => [ 'type' => 'products', 'attributes' => array_filter( [ 'code' => $line['sku'], 'name' => $line['name'], 'vat_rate' => $line['rate'], 'unit' => 'Adet', 'currency' => 'TRL', 'list_price' => (float) StoreAppBiller::price( $line, 4 ) ] ) + [ 'inventory_tracking' => false ] ] ] ) );
	}

	/** The invoice stands in Paraşüt. What making it official needs is written down now: the order may change later. */
	private static function kept( string $id, $total, array $job, callable $keep ) {
		$sale = [];
		if ( $job['pay'] ) {
			$sale['internet_sale'] = array_filter( [ 'url' => $job['pay']['url'], 'payment_type' => self::PAID[ $job['pay']['type'] ], 'payment_platform' => 'agent' === $job['pay']['type'] ? $job['pay']['name'] : '', 'payment_date' => $job['pay']['date'] ] );
		}
		if ( $job['carrier'] ) {
			$sale['shipment'] = [ 'title' => $job['carrier']['title'], 'vkn' => $job['carrier']['number'], 'date' => StoreAppBiller::on_day() ];
		}
		$keep( [ 'draft' => $id, 'total' => $total, 'tried' => 0, 'sale' => $sale ] );
		return true;
	}

	/** The official document of an invoice, once there is one. */
	private static function found( string $id, callable $keep ) {
		$now = self::call( 'GET', '/sales_invoices/' . $id . '?include=active_e_document' );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$doc = $now['data']['relationships']['active_e_document']['data'] ?? null;
		if ( ! is_array( $doc ) || ! isset( self::DOCS[ $doc['type'] ?? '' ] ) || ! ctype_digit( (string) ( $doc['id'] ?? '' ) ) ) {
			return false;
		}
		$no = $now['data']['attributes']['invoice_no'] ?? '';
		foreach ( (array) ( $now['included'] ?? [] ) as $one ) {
			if ( ( $one['type'] ?? '' ) === $doc['type'] && (string) ( $one['id'] ?? '' ) === (string) $doc['id'] ) {
				$no = $one['attributes']['invoice_number'] ?? '' ?: $no;
			}
		}
		$keep( [ 'doc' => (string) $doc['id'], 'kind' => self::DOCS[ $doc['type'] ], 'no' => mb_substr( sanitize_text_field( (string) $no ), 0, 40 ), 'official' => time(), 'state' => 'waiting' ] );
		return true;
	}

	private static function official( array $bill, callable $keep ) {
		if ( ! empty( $bill['job'] ) ) {
			$now    = self::call( 'GET', '/trackable_jobs/' . rawurlencode( $bill['job'] ) );
			$status = is_wp_error( $now ) ? '' : (string) ( $now['data']['attributes']['status'] ?? '' );
			if ( is_wp_error( $now ) && 'biller_no' !== $now->get_error_message() ) {
				return $now;
			}
			if ( 'error' === $status ) {
				$keep( [ 'job' => '', 'asked' => 0 ] );
				return StoreAppBiller::refuse( self::said( $now['data']['attributes']['errors'] ?? [] ) );
			}
			if ( in_array( $status, [ 'pending', 'running' ], true ) ) {
				return false;
			}
			// Done, or so long ago that Paraşüt no longer knows the job: the invoice itself says it.
			$found = self::found( $bill['draft'], $keep );
			if ( false === $found && 'done' !== $status ) {
				$keep( [ 'job' => '' ] );
			}
			return $found;
		}
		if ( ! empty( $bill['asked'] ) ) {
			$found = self::found( $bill['draft'], $keep );
			if ( false !== $found || $bill['asked'] > time() - 2 * MINUTE_IN_SECONDS ) {
				return $found;
			}
		}
		$type = '' === $bill['inbox'] ? 'e_archives' : 'e_invoices';
		$keep( [ 'asked' => time(), 'state' => 'waiting' ] );
		$made = self::call( 'POST', '/' . $type, [ 'data' => [
			'type'          => $type,
			'attributes'    => (object) ( 'e_archives' === $type ? $bill['sale'] : [ 'scenario' => 'basic', 'to' => $bill['inbox'] ] ),
			'relationships' => [ 'e_archives' === $type ? 'sales_invoice' : 'invoice' => [ 'data' => [ 'id' => $bill['draft'], 'type' => 'sales_invoices' ] ] ],
		] ] );
		if ( is_wp_error( $made ) ) {
			if ( 'biller_down' !== $made->get_error_message() ) {
				$keep( [ 'asked' => 0 ] );
			}
			return $made;
		}
		$keep( [ 'job' => mb_substr( sanitize_text_field( (string) ( $made['data']['id'] ?? '' ) ), 0, 80 ) ] );
		return true;
	}

	/** @return string|\WP_Error '' while it is not there yet. */
	public static function pdf( array $bill ) {
		$at = self::call( 'GET', '/' . array_search( $bill['kind'], self::DOCS, true ) . '/' . $bill['doc'] . '/pdf' );
		if ( is_wp_error( $at ) ) {
			return $at;
		}
		// The address is Paraşüt's own, good for an hour. It is opened without our pass.
		$url  = (string) ( $at['data']['attributes']['url'] ?? '' );
		$file = str_starts_with( $url, 'https://' ) ? wp_safe_remote_get( $url, [ 'timeout' => 25, 'redirection' => 2, 'limit_response_size' => 11 * MB_IN_BYTES ] ) : null;
		return $file && 200 === (int) wp_remote_retrieve_response_code( $file ) ? (string) wp_remote_retrieve_body( $file ) : '';
	}
}
