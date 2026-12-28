<?php
/**
 * KolayBi: the official e-Fatura or e-Arşiv through the shop's own KolayBi account (2.1 P1-43).
 * Written after developer.kolaybi.com, 28 December 2026. KolayBi itself decides between e-Fatura and e-Arşiv.
 */

namespace Codela\Includes\Billers;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppBiller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Kolaybi {

	public const NAME = 'KolayBi';
	private const LIVE = 'https://ofis-api.kolaybi.com/kolaybi/v1';
	private const TEST = 'https://ofis-sandbox-api.kolaybi.com/kolaybi/v1';
	private const PAID = [ 'wire' => 'bank-transfer', 'door' => 'pay-at-door', 'agent' => 'payment-platform' ];

	/** The key opens the door: what we keep from now on, or the refusal. */
	public static function enter( string $key, string $channel, bool $test ) {
		if ( ! preg_match( '/^[\x21-\x7E]{8,500}$/', $key ) || ! preg_match( '/^[^\x00-\x1F\x7F]{1,200}$/u', $channel ) ) {
			return StoreAppApi::fail( 'biller_key' );
		}
		$answer = StoreAppBiller::ask( 'POST', ( $test ? self::TEST : self::LIVE ) . '/access_token', [ 'Channel' => $channel, 'Content-Type' => 'application/json' ], (string) wp_json_encode( [ 'api_key' => $key ] ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$token = $answer['data']['data'] ?? '';
		return $answer['status'] < 300 && is_string( $token ) && preg_match( '/^[\x21-\x7E]{8,4000}$/', $token ) ? [ 'key' => $key, 'channel' => $channel, 'token' => $token ] : StoreAppApi::fail( 'biller_key', 409 );
	}

	/** @return array|\WP_Error What stands under `data` in the answer. */
	private static function call( string $method, string $path, array $body = [], int $size = 2 * MB_IN_BYTES ) {
		$secret = StoreAppBiller::secret();
		foreach ( [ false, true ] as $second ) {
			if ( $second ) {
				// The pass was changed at KolayBi: nothing has happened there, so the question may be asked again.
				$secret = self::enter( (string) ( $secret['key'] ?? '' ), (string) ( $secret['channel'] ?? '' ), StoreAppBiller::test() );
				if ( is_wp_error( $secret ) ) {
					return $secret;
				}
				StoreAppBiller::keep_secret( $secret );
			}
			$answer = StoreAppBiller::ask( $method, ( StoreAppBiller::test() ? self::TEST : self::LIVE ) . $path, [ 'Authorization' => 'Bearer ' . ( $secret['token'] ?? '' ), 'Channel' => $secret['channel'] ?? '' ], $body ?: null, $size );
			if ( is_wp_error( $answer ) || 401 !== $answer['status'] ) {
				break;
			}
		}
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 401 === $answer['status'] ) {
			return StoreAppApi::fail( 'biller_key', 409 );
		}
		if ( $answer['status'] >= 300 || false === ( $answer['data']['success'] ?? true ) ) {
			return StoreAppBiller::refuse( self::said( $answer['data'] ) );
		}
		return (array) ( $answer['data']['data'] ?? [] );
	}

	private static function said( $data ): string {
		$words = is_array( $data ) ? [ $data['message'] ?? '', ...array_values( (array) ( $data['errors'] ?? [] ) ) ] : [];
		$words = array_map( static fn( $one ) => is_array( $one ) ? implode( ' ', array_filter( $one, 'is_string' ) ) : ( is_string( $one ) ? $one : '' ), $words );
		return implode( ' ', array_unique( array_filter( $words ) ) );
	}

	/** @return true|false|\WP_Error true: one step further. false: KolayBi needs time. */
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
			$made = self::call( 'POST', '/associates', array_filter( [
				'name'           => $to['company'] ?: $to['first'],
				'surname'        => $to['company'] ? '' : $to['last'],
				'identity_no'    => $number,
				'tax_office'     => $to['office'],
				'alias'          => $to['alias'],
				'associate_type' => 'customer',
				'email'          => $to['email'],
				'phone'          => $to['phone'],
			] ) + [ 'addresses' => [ 'address' => $to['address'], 'district' => $to['district'], 'city' => $to['city'], 'country' => 'Türkiye', 'address_type' => 'invoice' ] ] );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			$contact = (string) ( $made['id'] ?? '' );
			$address = (string) ( $made['address'][0]['id'] ?? '' );
			if ( ! ctype_digit( $contact ) || ! ctype_digit( $address ) ) {
				return StoreAppBiller::refuse( '' );
			}
			$keep( [ 'contact' => $contact, 'address' => $address ] );
			return true;
		}
		$goods = StoreAppBiller::goods( $job['lines'], $bill, $keep, static function ( array $line ) {
			$made = self::call( 'POST', '/products', [ 'name' => $line['name'], 'product_type' => 'goods' === $line['kind'] ? 'good' : 'service', 'vat_rate' => $line['rate'], 'price' => StoreAppBiller::price( $line, 2 ), 'price_currency' => 'try' ] );
			return is_wp_error( $made ) ? $made : ( ctype_digit( (string) ( $made['id'] ?? '' ) ) ? (string) $made['id'] : StoreAppBiller::refuse( '' ) );
		} );
		if ( null !== $goods ) {
			return $goods;
		}
		// Asked before, but the answer never came: it may be there already.
		if ( ! empty( $bill['tried'] ) ) {
			if ( $bill['tried'] > time() - 20 ) {
				return false;
			}
			$list = self::call( 'GET', '/invoices?' . http_build_query( [ 'type' => 'sale_invoice', 'associate_id' => $bill['contact'], 'description' => $job['note'] ] ) );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list['data'] ?? $list as $one ) {
				$id = (string) ( $one['document_id'] ?? $one['id'] ?? '' );
				if ( is_array( $one ) && ctype_digit( $id ) && $job['note'] === trim( (string) ( $one['description'] ?? '' ) ) ) {
					$keep( [ 'draft' => $id, 'total' => $one['grand_total'] ?? null, 'tried' => 0 ] );
					return true;
				}
			}
		}
		$items = [];
		foreach ( $job['lines'] as $line ) {
			$items[] = [ 'product_id' => $bill['goods'][ $line['key'] ], 'quantity' => rtrim( rtrim( number_format( $line['qty'], 4, '.', '' ), '0' ), '.' ), 'unit_price' => StoreAppBiller::price( $line ), 'vat_rate' => $line['rate'], 'description' => $line['name'] ];
		}
		$body = [
			'contact_id'      => $bill['contact'],
			'address_id'      => $bill['address'],
			'order_date'      => StoreAppBiller::on_day( null, 'Y-m-d H:i:s' ),
			'currency'        => 'try',
			'description'     => $job['note'],
			'items'           => $items,
			'order_reference' => [ 'serial_no' => $job['order'], 'issue_date' => $job['day'] ],
		];
		if ( $job['pay'] ) {
			$body['internet_sale'] = array_filter( [ 'url' => $job['pay']['url'], 'payment_type' => self::PAID[ $job['pay']['type'] ], 'payment_platform' => 'agent' === $job['pay']['type'] ? $job['pay']['name'] : '', 'payment_date' => $job['pay']['date'] ] );
			if ( $job['carrier'] ) {
				$body['internet_sale_shipment'] = [ 'carrier_company' => $job['carrier']['title'], 'carrier_company_tax_number' => $job['carrier']['number'], 'carrier_date' => StoreAppBiller::on_day() ];
			}
		}
		$keep( [ 'tried' => time() ] );
		$made = self::call( 'POST', '/invoices', $body );
		if ( is_wp_error( $made ) ) {
			if ( 'biller_down' !== $made->get_error_message() ) {
				$keep( [ 'tried' => 0 ] );
			}
			return $made;
		}
		$id = (string) ( $made['document_id'] ?? '' );
		if ( ! ctype_digit( $id ) ) {
			return StoreAppApi::fail( 'biller_down', 502 );
		}
		$keep( [ 'draft' => $id, 'total' => $made['grand_total'] ?? null, 'tried' => 0 ] );
		return true;
	}

	private static function official( array $bill, callable $keep ) {
		$read = static function ( array $data ) use ( $keep ): bool {
			$uuid = (string) ( $data['uuid'] ?? '' );
			if ( ! preg_match( '/^[A-Za-z0-9-]{16,64}$/', $uuid ) || empty( $data['no'] ) ) {
				return false;
			}
			$keep( [ 'uuid' => $uuid, 'no' => mb_substr( sanitize_text_field( (string) $data['no'] ), 0, 40 ), 'kind' => str_contains( strtoupper( (string) ( $data['scenario'] ?? '' ) ), 'ARSIV' ) ? 'archive' : ( empty( $data['scenario'] ) ? '' : 'invoice' ), 'official' => time(), 'state' => 'waiting' ] );
			return true;
		};
		if ( ! empty( $bill['asked'] ) ) {
			$now = self::call( 'GET', '/invoices/' . $bill['draft'] );
			if ( is_wp_error( $now ) || $read( $now ) ) {
				return is_wp_error( $now ) ? $now : true;
			}
			if ( $bill['asked'] > time() - 2 * MINUTE_IN_SECONDS ) {
				return false;
			}
		}
		$keep( [ 'asked' => time(), 'state' => 'waiting' ] );
		$made = self::call( 'POST', '/invoices/e-document/create', [ 'document_id' => $bill['draft'] ] );
		if ( is_wp_error( $made ) ) {
			if ( 'biller_down' !== $made->get_error_message() ) {
				$keep( [ 'asked' => 0 ] );
			}
			return $made;
		}
		return $read( $made );
	}

	/** @return string|\WP_Error '' while it is not there yet. */
	public static function pdf( array $bill ) {
		$file = self::call( 'GET', '/invoices/e-document/view?uuid=' . rawurlencode( $bill['uuid'] ), [], 16 * MB_IN_BYTES );
		return is_wp_error( $file ) ? $file : (string) base64_decode( (string) ( $file['src'] ?? '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- KolayBi sends the PDF this way; the invoice module checks what it is.
	}
}
