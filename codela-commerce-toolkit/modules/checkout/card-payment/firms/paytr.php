<?php
/**
 * PayTR's language: its payment page inside a frame of the shop's own (iFrame API), what became of a payment, and
 * money back. Written after dev.paytr.com, 28 December 2026.
 *
 * PayTR tells the shop about each payment at one address that the owner writes in PayTR's panel. The shop does not
 * depend on it: it also asks by itself.
 */

namespace Codela\Modules\CardPayment\Firms;

use Codela\Includes\StoreAppApi;
use Codela\Modules\CardPayment\Cards;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Paytr {

	public const NAME  = 'PayTR';
	public const MONEY = [ 'TRY' => 'TL', 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'RUB' => 'RUB' ];
	/** Minutes a page stays open at PayTR. */
	public const OPEN  = 30;

	private const HOME    = 'https://www.paytr.com/odeme/';
	/** "There is no successful payment under this number": the keys are right, the money has not come. */
	private const NOTHING = '004';

	private static function sign( array $who, string $text ): string {
		return base64_encode( hash_hmac( 'sha256', $text, $who['key'], true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PayTR's signature.
	}

	/** The keys as they were typed, or what is wrong with them. Asking after a payment that never was moves nothing. */
	public static function enter( array $given ) {
		$who = [ 'shop' => trim( $given['shop'] ), 'key' => trim( $given['key'] ), 'secret' => trim( $given['secret'] ) ];
		if ( ! preg_match( '/^\d{3,12}$/D', $who['shop'] ) || ! preg_match( '/^[^\s]{6,100}$/D', $who['key'] ) || ! preg_match( '/^[^\s]{6,100}$/D', $who['secret'] ) ) {
			return StoreAppApi::fail( 'card_key', 422 );
		}
		$said = self::status( $who, 'codela' . bin2hex( random_bytes( 6 ) ) );
		if ( is_wp_error( $said ) ) {
			return $said;
		}
		return 'success' === ( $said['status'] ?? '' ) || self::NOTHING === (string) ( $said['err_no'] ?? '' ) ? $who : StoreAppApi::fail( 'card_key', 409 );
	}

	private static function status( array $who, string $ref ) {
		return Cards::ask_firm( self::HOME . 'durum-sorgu', [ 'body' => [ 'merchant_id' => $who['shop'], 'merchant_oid' => $ref, 'paytr_token' => self::sign( $who, $who['shop'] . $ref . $who['secret'] ) ] ] );
	}

	/**
	 * A payment page at PayTR for this order.
	 *
	 * @param array $job ref, cents, money, back (address), split (may pay in instalments), test.
	 * @return array|\WP_Error token and url.
	 */
	public static function open( array $who, \WC_Order $order, array $job ) {
		$goods = array_map( static fn( $one ) => [ Cards::cut( $one['name'], 120 ), number_format( $one['cents'] / 100, 2, '.', '' ), 1 ], Cards::goods( $order, $job['cents'] ) );
		$body  = [
			'merchant_id'       => $who['shop'],
			'user_ip'           => Cards::visitor( $order ),
			'merchant_oid'      => $job['ref'],
			'email'             => $order->get_billing_email(),
			'payment_amount'    => (string) $job['cents'],
			'user_basket'       => base64_encode( (string) wp_json_encode( $goods, JSON_UNESCAPED_UNICODE ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PayTR's basket.
			'no_installment'    => $job['split'] ? '0' : '1',
			'max_installment'   => '0',
			'currency'          => self::MONEY[ $job['money'] ],
			'test_mode'         => $job['test'] ? '1' : '0',
		];
		$body += [
			'paytr_token'       => self::sign( $who, implode( '', $body ) . $who['secret'] ),
			'user_name'         => Cards::cut( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ), 60 ),
			'user_address'      => Cards::cut( Cards::place( $order, 'billing' ) . ' ' . Cards::town( $order, 'billing' ), 400 ),
			'user_phone'        => Cards::phone( $order ),
			'merchant_ok_url'   => $job['back'],
			'merchant_fail_url' => $job['back'],
			'timeout_limit'     => (string) self::OPEN,
			'debug_on'          => $job['test'] ? '1' : '0',
			'lang'              => str_starts_with( get_locale(), 'tr' ) ? 'tr' : 'en',
		];
		$said = Cards::ask_firm( self::HOME . 'api/get-token', [ 'body' => $body ] );
		if ( is_wp_error( $said ) ) {
			return $said;
		}
		$token = (string) ( $said['token'] ?? '' );
		return 'success' !== ( $said['status'] ?? '' ) || ! preg_match( '/^[\w-]{16,200}$/D', $token ) ? Cards::no( (string) ( $said['reason'] ?? '' ) ) : [ 'token' => $token, 'url' => self::HOME . 'guvenli/' . $token ];
	}

	/** What became of it, asked by the shop. Same answers as Iyzico::ask; PayTR does not tell a refusal from a page still open. */
	public static function ask( array $who, string $ref, array $try ) {
		$said = self::status( $who, $ref );
		if ( is_wp_error( $said ) ) {
			return $said;
		}
		if ( 'success' !== ( $said['status'] ?? '' ) ) {
			return self::NOTHING === (string) ( $said['err_no'] ?? '' ) ? [ 'state' => 'waiting', 'why' => '' ] : StoreAppApi::fail( 'card_down', 502 );
		}
		// The page of PayTR's document does not say whether these are lira or kuruş; the order's own amount tells.
		$plain = (string) $try['cents'] === (string) ( $said['payment_amount'] ?? '' );
		$cents = static fn( $value ): int => $plain ? (int) $value : Cards::cents( $value );
		return [
			'state' => 'paid',
			'id'    => $ref,
			'cents' => $cents( $said['payment_amount'] ?? 0 ),
			'total' => $cents( $said['payment_total'] ?? 0 ),
			'money' => (string) ( array_search( (string) ( $said['currency'] ?? 'TL' ), self::MONEY, true ) ?: ( $said['currency'] ?? '' ) ),
			'count' => max( 1, (int) ( $said['taksit'] ?? 1 ) ),
			'last'  => substr( (string) preg_replace( '/\D/', '', (string) ( $said['masked_pan'] ?? '' ) ), -4 ),
			'test'  => ! empty( $said['test_mode'] ),
		];
	}

	/** PayTR's own word about a payment; null when it does not carry PayTR's signature. */
	public static function heard( array $who, array $said ): ?array {
		foreach ( [ 'merchant_oid', 'status', 'total_amount', 'hash' ] as $field ) {
			if ( ! is_string( $said[ $field ] ?? null ) ) {
				return null;
			}
		}
		if ( ! hash_equals( self::sign( $who, $said['merchant_oid'] . $who['secret'] . $said['status'] . $said['total_amount'] ), $said['hash'] ) ) {
			return null;
		}
		$word = static fn( string $field ): string => is_string( $said[ $field ] ?? null ) ? $said[ $field ] : '';
		if ( 'success' !== $said['status'] ) {
			return [ 'state' => 'failed', 'why' => sanitize_text_field( $word( 'failed_reason_msg' ) ) ];
		}
		return [
			'state' => 'paid',
			'id'    => $said['merchant_oid'],
			// Only the total is covered by the signature: what was asked for is on the order.
			'cents' => null,
			'total' => (int) $said['total_amount'],
			'money' => (string) ( array_search( $word( 'currency' ) ?: 'TL', self::MONEY, true ) ?: $word( 'currency' ) ),
			'count' => max( 1, (int) $word( 'installment_count' ) ),
			'last'  => '',
			'test'  => '1' === $word( 'test_mode' ),
		];
	}

	/** @return true|\WP_Error An answer that got lost is looked for among the refunds PayTR knows of. */
	public static function give_back( array $who, array $paid, int $cents ) {
		$amount = number_format( $cents / 100, 2, '.', '' );
		$mark   = 'codela' . bin2hex( random_bytes( 8 ) );
		$said   = Cards::ask_firm( self::HOME . 'iade', [ 'body' => [ 'merchant_id' => $who['shop'], 'merchant_oid' => $paid['ref'], 'return_amount' => $amount, 'reference_no' => $mark, 'paytr_token' => self::sign( $who, $who['shop'] . $paid['ref'] . $amount . $who['secret'] ) ] ] );
		if ( is_wp_error( $said ) ) {
			$known = self::status( $who, $paid['ref'] );
			return ! is_wp_error( $known ) && str_contains( (string) wp_json_encode( $known['returns'] ?? '' ), $mark ) ? true : $said;
		}
		return 'success' === ( $said['status'] ?? '' ) ? true : Cards::no( (string) ( $said['err_msg'] ?? '' ), (string) ( $said['err_no'] ?? '' ) );
	}
}
