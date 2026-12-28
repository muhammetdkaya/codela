<?php
/**
 * iyzico's language: its own payment page (Checkout Form), what became of a payment, and money back.
 * Written after docs.iyzico.com and iyzico's PHP library 2.0.64, 28 December 2026.
 *
 * Keys that begin with "sandbox-" belong to iyzico's practice world, which has its own address.
 */

namespace Codela\Modules\CardPayment\Firms;

use Codela\Includes\StoreAppApi;
use Codela\Modules\CardPayment\Cards;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Iyzico {

	public const NAME  = 'iyzico';
	public const MONEY = [ 'TRY' => 'TRY', 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'NOK' => 'NOK', 'CHF' => 'CHF' ];

	private const LIVE  = 'https://api.iyzipay.com';
	private const TEST  = 'https://sandbox-api.iyzipay.com';
	/** How iyzico says that it does not know the keys, or that the signature made with them is wrong. */
	private const NO_KEY = [ '1000', '1001' ];

	public static function test( array $who ): bool {
		return str_starts_with( $who['key'], 'sandbox-' );
	}

	/** The keys as they were typed, or what is wrong with them. Asking which cards may pay in instalments moves nothing. */
	public static function enter( array $given ) {
		$who = [ 'key' => trim( $given['key'] ), 'secret' => trim( $given['secret'] ) ];
		if ( ! preg_match( '/^[\w-]{8,120}$/D', $who['key'] ) || ! preg_match( '/^[\w-]{8,120}$/D', $who['secret'] ) || self::test( $who ) !== str_starts_with( $who['secret'], 'sandbox-' ) ) {
			return StoreAppApi::fail( 'card_key', 422 );
		}
		$answer = self::call( $who, '/payment/iyzipos/installment', [ 'locale' => 'tr', 'conversationId' => 'codela', 'binNumber' => '554960', 'price' => '100.0' ] );
		return is_wp_error( $answer ) ? $answer : $who;
	}

	/** @return array|\WP_Error iyzico's answer; an error carries its own words in `note`. */
	private static function call( array $who, string $path, array $body ) {
		// The signature covers the very letters that are sent.
		$text = (string) json_encode( $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Exactly as iyzico's library writes it.
		$salt = bin2hex( random_bytes( 8 ) );
		$sign = hash_hmac( 'sha256', $salt . $path . $text, $who['secret'] );
		$data = Cards::ask_firm( ( self::test( $who ) ? self::TEST : self::LIVE ) . $path, [
			'headers' => [
				'Authorization' => 'IYZWSv2 ' . base64_encode( "apiKey:{$who['key']}&randomKey:$salt&signature:$sign" ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- iyzico's signature.
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			],
			'body'    => $text,
		] );
		if ( is_wp_error( $data ) || 'success' === ( $data['status'] ?? '' ) ) {
			return $data;
		}
		$code = (string) ( $data['errorCode'] ?? '' );
		return in_array( $code, self::NO_KEY, true ) ? StoreAppApi::fail( 'card_key', 409 ) : Cards::no( (string) ( $data['errorMessage'] ?? '' ), $code );
	}

	/** 1250.50 is "1250.5" and 100 is "100.0", as in iyzico's library. */
	private static function price( int $cents ): string {
		$text = rtrim( number_format( $cents / 100, 2, '.', '' ), '0' );
		return str_ends_with( $text, '.' ) ? $text . '0' : $text;
	}

	private static function address( \WC_Order $order, string $side ): array {
		$of = static fn( string $field ): string => trim( (string) $order->{"get_{$side}_$field"}() );
		return [
			'address'     => Cards::cut( Cards::place( $order, $side ), 200 ),
			'zipCode'     => $of( 'postcode' ),
			'contactName' => Cards::cut( trim( $of( 'first_name' ) . ' ' . $of( 'last_name' ) ), 100 ),
			'city'        => Cards::cut( Cards::town( $order, $side ), 60 ),
			'country'     => Cards::land( $of( 'country' ) ),
		];
	}

	/**
	 * A payment page at iyzico for this order.
	 *
	 * @param array $job ref, cents, money, back (address), split (may pay in instalments).
	 * @return array|\WP_Error token and url.
	 */
	public static function open( array $who, \WC_Order $order, array $job ) {
		$bill = self::address( $order, 'billing' );
		$ship = $order->has_shipping_address() ? self::address( $order, 'shipping' ) : $bill;
		$goods = [];
		foreach ( Cards::goods( $order, $job['cents'] ) as $n => $one ) {
			$goods[] = [ 'id' => (string) $one['id'], 'price' => self::price( $one['cents'] ), 'name' => Cards::cut( $one['name'], 120 ), 'category1' => Cards::cut( $one['sort'], 60 ), 'itemType' => $one['real'] ? 'PHYSICAL' : 'VIRTUAL' ];
		}
		$answer = self::call( $who, '/payment/iyzipos/checkoutform/initialize/auth/ecom', array_filter( [
			'locale'              => str_starts_with( get_locale(), 'tr' ) ? 'tr' : 'en',
			'conversationId'      => $job['ref'],
			'price'               => self::price( $job['cents'] ),
			'basketId'            => $order->get_order_number(),
			'paymentGroup'        => 'PRODUCT',
			'buyer'               => [
				'id'                  => $order->get_customer_id() ? 'u' . $order->get_customer_id() : 'o' . $order->get_id(),
				'name'                => Cards::cut( $order->get_billing_first_name(), 60 ),
				'surname'             => Cards::cut( $order->get_billing_last_name(), 60 ),
				// iyzico wants a number here; its own WooCommerce plugin sends this one, and nobody's real one leaves the shop.
				'identityNumber'      => '11111111111',
				'email'               => $order->get_billing_email(),
				'gsmNumber'           => Cards::phone( $order ),
				'registrationAddress' => $bill['address'],
				'city'                => $bill['city'],
				'country'             => $bill['country'],
				'zipCode'             => $bill['zipCode'],
				'ip'                  => Cards::visitor( $order ),
			],
			'shippingAddress'     => $ship,
			'billingAddress'      => $bill,
			'basketItems'         => $goods,
			'callbackUrl'         => $job['back'],
			'currency'            => self::MONEY[ $job['money'] ],
			'paidPrice'           => self::price( $job['cents'] ),
			'enabledInstallments' => $job['split'] ? null : [ 1 ],
		], static fn( $value ) => null !== $value ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$url = (string) ( $answer['paymentPageUrl'] ?? '' );
		return empty( $answer['token'] ) || ! preg_match( '~^https://[\w-]+\.(?:iyzipay|iyzico)\.com[/?]~', $url ) ? StoreAppApi::fail( 'card_down', 502 ) : [ 'token' => (string) $answer['token'], 'url' => $url ];
	}

	/**
	 * What became of it.
	 *
	 * @return array|\WP_Error state (paid, review, failed, waiting) and, when money has moved, id, cents, total, money, count, last; why for a refusal.
	 */
	public static function ask( array $who, string $ref, array $try ) {
		$said = self::call( $who, '/payment/iyzipos/checkoutform/auth/ecom/detail/', [ 'locale' => 'tr', 'conversationId' => $ref, 'token' => $try['token'] ] );
		if ( is_wp_error( $said ) ) {
			// iyzico answered, but there is no payment behind this page (yet).
			return 'card_no' === $said->get_error_message() ? [ 'state' => 'waiting', 'why' => Cards::why( $said ) ] : $said;
		}
		$status = (string) ( $said['paymentStatus'] ?? '' );
		$fraud  = (int) ( $said['fraudStatus'] ?? 1 );
		if ( 'SUCCESS' !== $status || -1 === $fraud ) {
			return [ 'state' => 'FAILURE' === $status || -1 === $fraud ? 'failed' : 'waiting', 'why' => sanitize_text_field( (string) ( $said['errorMessage'] ?? '' ) ) ];
		}
		return [
			'state' => 0 === $fraud ? 'review' : 'paid',
			'id'    => (string) ( $said['paymentId'] ?? '' ),
			'cents' => Cards::cents( $said['price'] ?? 0 ),
			'total' => Cards::cents( $said['paidPrice'] ?? 0 ),
			'money' => (string) ( $said['currency'] ?? '' ),
			'count' => max( 1, (int) ( $said['installment'] ?? 1 ) ),
			'last'  => preg_replace( '/\D/', '', (string) ( $said['lastFourDigits'] ?? '' ) ),
			'test'  => self::test( $who ),
		];
	}

	/** @return true|\WP_Error */
	public static function give_back( array $who, array $paid, int $cents ) {
		$answer = self::call( $who, '/v2/payment/refund', [ 'locale' => 'tr', 'conversationId' => $paid['ref'], 'paymentId' => $paid['id'], 'price' => self::price( $cents ), 'ip' => Cards::here() ] );
		return is_wp_error( $answer ) ? $answer : true;
	}
}
