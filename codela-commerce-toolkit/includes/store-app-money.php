<?php
/**
 * Data for the store app's money pages: how customers pay, what delivery costs
 * and who the seller is.
 *
 * WooCommerce's own records are the only ones: the bank transfer and cash on
 * delivery gateways, the bank accounts and the shipping zone that serves Turkey.
 * Card payment is a module's (modules/checkout/card-payment);
 * other plugins' payment methods are listed, never changed. A shipping setup the
 * app cannot describe in three words is left to WordPress.
 */

namespace Codela\Includes;

use Codela\Modules\CardPayment\Cards;
use Codela\Modules\CardPayment\Gateway;
use Codela\Modules\Kvkk\Etbis;
use Codela\Modules\StorePickup\Pickup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppMoney {

	/** The two methods that need no contract with a payment company. */
	private const OWN = [ 'wire' => 'bacs', 'door' => 'cod' ];

	/** English factory texts a Turkish customer should not meet; anything else is the merchant's own wording. */
	private const FACTORY = [
		'bacs' => [ 'title' => [ 'Direct bank transfer', 'Havale / EFT' ], 'description' => [ 'Make your payment directly into our bank account. Please use your Order ID as the payment reference. Your order will not be shipped until the funds have cleared in our account.', 'Ödemeni banka hesabımıza gönder, açıklamaya sipariş numaranı yaz. Ödeme gelince siparişin hazırlanır.' ] ],
		'cod'  => [ 'title' => [ 'Cash on delivery', 'Kapıda ödeme' ], 'description' => [ 'Pay with cash upon delivery.', 'Ödemeni teslimatta yaparsın.' ], 'instructions' => [ 'Pay with cash upon delivery.', 'Ödemeni teslimatta yaparsın.' ] ],
	];

	public static function register(): void {
		$cap   = 'manage_woocommerce';
		$text  = static fn( int $max ): array => [ 'type' => 'string', 'default' => '', 'maxLength' => $max ];
		$route = static fn( string $path, string $method, string $handler, array $args = [] ) => StoreAppApi::route( $path, $method, $handler, $cap, $args, self::class );
		$route( 'payment', 'GET', 'payment' );
		$route( 'payment/turn', 'POST', 'turn', [
			'method' => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( self::OWN ) ],
			'on'     => [ 'type' => 'boolean', 'required' => true ],
		] );
		$route( 'payment/accounts', 'POST', 'save_account', [ 'key' => $text( 32 ), 'name' => $text( 100 ), 'bank' => $text( 60 ), 'iban' => $text( 40 ), 'remove' => [ 'type' => 'boolean', 'default' => false ] ] );
		$route( 'shipping', 'GET', 'shipping' );
		$route( 'shipping', 'POST', 'save_shipping', [
			'mode'  => [ 'type' => 'string', 'required' => true, 'enum' => [ 'threshold', 'fixed', 'free' ] ],
			'fee'   => $text( 20 ),
			'limit' => $text( 20 ),
		] );
		Pickup::register();
		Etbis::register();
		$route( 'settings/seller', 'POST', 'save_seller', [ 'address' => $text( 500 ) ] + array_fill_keys( [ 'legal_name', 'phone', 'email', 'tax_office', 'tax_number', 'mersis_number' ], $text( 200 ) ) );
	}

	/* ----------------------------------------------------------- Payment */

	private static function accounts(): array {
		$list = get_option( 'woocommerce_bacs_accounts', [] );
		return array_values( array_filter( is_array( $list ) ? $list : [], 'is_array' ) );
	}

	/** Which account the owner was looking at: a list changed elsewhere in the meantime no longer matches. */
	private static function key( array $account ): string {
		return md5( (string) wp_json_encode( $account ) );
	}

	public static function missing_iban(): bool {
		$wire = WC()->payment_gateways()->payment_gateways()['bacs'] ?? null;
		return $wire && 'yes' === $wire->enabled && ! array_filter( self::accounts(), static fn( $a ) => '' !== trim( (string) ( $a['iban'] ?? '' ) ) );
	}

	public static function payment(): array {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$others   = [];
		foreach ( $gateways as $gateway ) {
			if ( in_array( $gateway->id, self::OWN, true ) || $gateway instanceof Gateway || 'cheque' === $gateway->id && 'yes' !== $gateway->enabled ) {
				continue;
			}
			$others[] = [
				'id'   => $gateway->id,
				'name' => StoreAppApi::text( wp_strip_all_tags( (string) ( $gateway->get_method_title() ?: $gateway->get_title() ) ) ),
				'on'   => 'yes' === $gateway->enabled,
				'link' => admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . sanitize_title( $gateway->id ) ),
			];
		}
		$cards = array_filter( Cards::link(), static fn( $one ) => $one['on'] );
		$out   = [ 'cards' => array_map( static fn( $firm, $one ) => [ 'firm' => $firm, 'name' => Cards::name( $firm ), 'on' => $one['shown'], 'test' => $one['test'] ], array_keys( $cards ), $cards ), 'others' => $others, 'accounts' => array_map( static fn( $a ) => [
			'key'  => self::key( $a ),
			'name' => (string) ( $a['account_name'] ?? '' ),
			'bank' => (string) ( $a['bank_name'] ?? '' ),
			'iban' => (string) ( $a['iban'] ?? '' ),
		], self::accounts() ) ];
		foreach ( self::OWN as $name => $id ) {
			$out[ $name ] = isset( $gateways[ $id ] ) ? 'yes' === $gateways[ $id ]->enabled : null;
		}
		return $out;
	}

	private static function switch_gateway( string $id, bool $on ): bool {
		$gateway = WC()->payment_gateways()->payment_gateways()[ $id ] ?? null;
		if ( ! $gateway ) {
			return false;
		}
		if ( $on ) {
			foreach ( self::FACTORY[ $id ] as $field => [ $factory, $turkish ] ) {
				if ( trim( (string) $gateway->get_option( $field ) ) === $factory ) {
					$gateway->update_option( $field, $turkish );
				}
			}
		}
		$gateway->update_option( 'enabled', $on ? 'yes' : 'no' );
		$gateway->enabled = $on ? 'yes' : 'no';
		return true;
	}

	public static function turn( \WP_REST_Request $request ) {
		$id = self::OWN[ (string) $request['method'] ];
		$on = (bool) $request['on'];
		if ( $on && 'bacs' === $id && ! self::accounts() ) {
			return StoreAppApi::fail( 'noiban', 409 );
		}
		return self::switch_gateway( $id, $on ) ? self::payment() : StoreAppApi::fail( 'failed', 409 );
	}

	/** A Turkish IBAN with its check digits, in groups of four; '' when it is not one. */
	private static function iban( string $raw ): string {
		$iban = strtoupper( (string) preg_replace( '/[\s\x{00A0}.-]+/u', '', $raw ) );
		if ( ! preg_match( '/^TR\d{24}$/D', $iban ) ) {
			return '';
		}
		// T = 29, R = 27: country and check digits go to the end, the rest is one long number.
		$rest = 0;
		foreach ( str_split( substr( $iban, 4 ) . '2927' . substr( $iban, 2, 2 ) ) as $digit ) {
			$rest = ( $rest * 10 + (int) $digit ) % 97;
		}
		return 1 === $rest ? trim( chunk_split( $iban, 4, ' ' ) ) : '';
	}

	public static function save_account( \WP_REST_Request $request ) {
		$list = self::accounts();
		$key  = (string) $request['key'];
		$at   = '' === $key ? null : array_search( $key, array_map( [ self::class, 'key' ], $list ), true );
		if ( false === $at ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		if ( $request['remove'] ) {
			if ( null === $at ) {
				return StoreAppApi::fail( 'missing', 404 );
			}
			$gateway = WC()->payment_gateways()->payment_gateways()['bacs'] ?? null;
			if ( 1 === count( $list ) && $gateway && 'yes' === $gateway->enabled ) {
				return StoreAppApi::fail( 'lastiban', 409 );
			}
			$changed = $list[ $at ];
			unset( $list[ $at ] );
		} else {
			$name = sanitize_text_field( (string) $request['name'] );
			$bank = sanitize_text_field( (string) $request['bank'] );
			$iban = self::iban( (string) $request['iban'] );
			if ( '' === $name || '' === $bank ) {
				return StoreAppApi::fail( 'account' );
			}
			if ( '' === $iban ) {
				return StoreAppApi::fail( 'iban' );
			}
			$changed = array_merge( [ 'account_number' => '', 'sort_code' => '', 'bic' => '' ], null === $at ? [] : $list[ $at ], [ 'account_name' => $name, 'bank_name' => $bank, 'iban' => $iban ] );
			if ( null === $at ) {
				$list[] = $changed;
			} else {
				$list[ $at ] = $changed;
			}
		}
		$list = array_values( $list );
		update_option( 'woocommerce_bacs_accounts', $list );
		self::tell_about_account( (string) $changed['iban'], (bool) $request['remove'] );
		// The first account is what bank transfer was waiting for.
		if ( ! $request['remove'] && 1 === count( $list ) && null === $at ) {
			self::switch_gateway( 'bacs', true );
		}
		return self::payment();
	}

	/** Money goes to this account: the site's own address hears about every change, whoever made it. */
	private static function tell_about_account( string $iban, bool $removed ): void {
		$last = substr( (string) preg_replace( '/\s+/', '', $iban ), -4 );
		wp_mail(
			(string) get_option( 'admin_email' ),
			sprintf( '%s: havale hesabı %s', StoreAppApi::text( (string) get_option( 'blogname' ) ), $removed ? 'kaldırıldı' : 'değişti' ),
			sprintf( "Sonu %s olan havale hesabı %s.\n\nYapan: %s\nZaman: %s\n\nBunu sen yapmadıysan hemen şifreni değiştir ve hesaplarını kontrol et:\n%s", $last, $removed ? 'kaldırıldı' : 'kaydedildi', wp_get_current_user()->display_name, wp_date( 'd.m.Y H:i' ), StoreApp::url( 'ayarlar/odeme' ) )
		);
	}

	/* ---------------------------------------------------------- Delivery */

	private static function zone(): \WC_Shipping_Zone {
		return \WC_Shipping_Zones::get_zone_matching_package( [ 'destination' => [ 'country' => 'TR', 'state' => 'TR34', 'postcode' => '34000', 'city' => '' ] ] );
	}

	/** True when a zone or rule treats parts of Turkey differently: three choices cannot describe that. */
	private static function split( \WC_Shipping_Zone $zone ): bool {
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			foreach ( $data['zone_locations'] as $place ) {
				$here = 'state' === $place->type && str_starts_with( $place->code, 'TR:' );
				if ( $here || 'postcode' === $place->type && (int) $data['zone_id'] === $zone->get_id() ) {
					return true;
				}
			}
		}
		return false;
	}

	/** @return array{mode: string, fee: string, limit: string, flat: ?object, free: ?object} */
	private static function read_shipping(): array {
		$zone = self::zone();
		$out  = [ 'mode' => 'none', 'fee' => '', 'limit' => '', 'flat' => null, 'free' => null ];
		$on   = [];
		foreach ( $zone->get_shipping_methods( false ) as $method ) {
			$slot = [ 'flat_rate' => 'flat', 'free_shipping' => 'free' ][ $method->id ] ?? '';
			if ( 'yes' === $method->enabled ) {
				if ( ! $slot && ! in_array( $method->id, [ 'local_pickup', 'pickup_location' ], true ) || $slot && isset( $on[ $slot ] ) ) {
					return [ 'mode' => 'custom' ] + $out;
				}
				if ( $slot ) {
					$on[ $slot ]  = true;
					$out[ $slot ] = $method;
				}
			} elseif ( $slot && ! $out[ $slot ] ) {
				$out[ $slot ] = $method;
			}
		}
		if ( self::split( $zone ) ) {
			return [ 'mode' => 'custom' ] + $out;
		}
		$cost     = $out['flat'] ? str_replace( ',', '.', trim( (string) $out['flat']->get_option( 'cost' ) ) ) : '';
		$requires = $out['free'] ? (string) $out['free']->get_option( 'requires' ) : '';
		if ( isset( $on['flat'] ) ) {
			$classes = array_filter( (array) $out['flat']->instance_settings, static fn( $value, $key ) => preg_match( '/^(class_cost_|no_class_cost)/', (string) $key ) && '' !== trim( (string) $value ), ARRAY_FILTER_USE_BOTH );
			if ( $classes || '' !== $cost && ! is_numeric( $cost ) ) {
				return [ 'mode' => 'custom' ] + $out;
			}
		}
		if ( isset( $on['free'] ) && ! in_array( $requires, [ '', 'min_amount' ], true ) || isset( $on['free'], $on['flat'] ) && '' === $requires || isset( $on['free'] ) && ! isset( $on['flat'] ) && '' !== $requires ) {
			return [ 'mode' => 'custom' ] + $out;
		}
		$out['fee']   = is_numeric( $cost ) ? $cost : '';
		$out['limit'] = $out['free'] && is_numeric( $out['free']->get_option( 'min_amount' ) ) && (float) $out['free']->get_option( 'min_amount' ) > 0 ? (string) $out['free']->get_option( 'min_amount' ) : '';
		$out['mode']  = isset( $on['flat'], $on['free'] ) ? 'threshold' : ( isset( $on['flat'] ) ? 'fixed' : ( isset( $on['free'] ) ? 'free' : 'none' ) );
		return $out;
	}

	public static function shipping(): array {
		$now   = self::read_shipping();
		$short = static fn( string $value ): string => '' === $value ? '' : ( floor( (float) $value ) === (float) $value ? (string) (int) $value : wc_format_decimal( $value, wc_get_price_decimals() ) );
		return [
			'mode'  => $now['mode'],
			'fee'   => $short( $now['fee'] ),
			'limit' => $short( $now['limit'] ),
			'link'  => admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
			'pickup' => Pickup::page(),
		];
	}

	/** Change one method of the zone; it is added when the zone has none. */
	private static function set_method( \WC_Shipping_Zone $zone, ?object $method, string $id, bool $on, array $set, int $order ): void {
		global $wpdb;
		if ( ! $method ) {
			if ( ! $on ) {
				return;
			}
			$method = \WC_Shipping_Zones::get_shipping_method( $zone->add_shipping_method( $id ) );
		}
		if ( $on ) {
			$method->init_instance_settings();
			$titles = [ 'flat_rate' => [ 'Flat rate', 'Standart kargo' ], 'free_shipping' => [ 'Free shipping', 'Ücretsiz kargo' ] ][ $id ];
			$values = $method->instance_settings;
			if ( in_array( $values['title'] ?? '', [ '', $titles[0] ], true ) ) {
				$values['title'] = $titles[1];
			}
			update_option( $method->get_instance_option_key(), apply_filters( 'woocommerce_shipping_' . $id . '_instance_settings_values', array_merge( $values, $set ), $method ) );
		}
		// The same table and hook WooCommerce's own switch uses; it has no function for it.
		$wpdb->update( $wpdb->prefix . 'woocommerce_shipping_zone_methods', [ 'is_enabled' => $on ? 1 : 0, 'method_order' => $order ], [ 'instance_id' => $method->instance_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		do_action( 'woocommerce_shipping_zone_method_status_toggled', $method->instance_id, $id, $zone->get_id(), $on ? 1 : 0 );
	}

	public static function save_shipping( \WP_REST_Request $request ) {
		$now = self::read_shipping();
		if ( 'custom' === $now['mode'] ) {
			return StoreAppApi::fail( 'custom', 409 );
		}
		$mode  = (string) $request['mode'];
		$fee   = 'free' === $mode ? '0' : StorePanel::parse_price( (string) $request['fee'] );
		$limit = 'threshold' === $mode ? StorePanel::parse_price( (string) $request['limit'] ) : '0';
		if ( null === $fee || '' === $fee || null === $limit || '' === $limit || 'threshold' === $mode && (float) $limit <= 0 || 'fixed' === $mode && (float) $fee <= 0 ) {
			return StoreAppApi::fail( 'fee' );
		}
		$zone = self::zone();
		if ( 0 === $zone->get_id() ) {
			$zone = new \WC_Shipping_Zone();
			$zone->set_zone_name( 'Türkiye' );
			$zone->set_locations( [ [ 'code' => 'TR', 'type' => 'country' ] ] );
			$zone->save();
			$now = [ 'flat' => null, 'free' => null ] + $now;
		}
		// Free delivery comes first in the list, so it is the one chosen when the cart reaches it.
		$free = 'threshold' === $mode ? [ 'requires' => 'min_amount', 'min_amount' => $limit, 'ignore_discounts' => 'yes' ] : [ 'requires' => '' ];
		self::set_method( $zone, $now['free'], 'free_shipping', 'fixed' !== $mode, $free, 1 );
		self::set_method( $zone, $now['flat'], 'flat_rate', 'free' !== $mode, [ 'cost' => $fee ], 2 );
		if ( 'threshold' === $mode ) {
			update_option( 'woocommerce_shipping_hide_rates_when_free', 'yes' );
		}
		\WC_Cache_Helper::invalidate_cache_group( 'shipping_zones' );
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		return self::shipping();
	}

	/* ------------------------------------------------------------ Seller */

	private static function contracts(): ?object {
		$class = '\\Codela\\Modules\\Kvkk\\Module';
		return codela_is_module_active( 'kvkk' ) && class_exists( $class ) ? new $class( null ) : null;
	}

	/** Null when the shop has no contracts to print them in. */
	public static function seller(): ?array {
		return self::contracts()?->seller_details();
	}

	public static function save_seller( \WP_REST_Request $request ) {
		$contracts = self::contracts();
		if ( ! $contracts ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		if ( '' !== trim( (string) $request['email'] ) && ! is_email( trim( (string) $request['email'] ) ) ) {
			return StoreAppApi::fail( 'email' );
		}
		if ( '' === trim( (string) $request['legal_name'] ) || '' === trim( (string) $request['address'] ) ) {
			return StoreAppApi::fail( 'address' );
		}
		return $contracts->save_seller_details( $request->get_params() ) ? StoreAppSettings::settings() : StoreAppApi::fail( 'failed', 500 );
	}
}
