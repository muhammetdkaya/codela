<?php
/**
 * Yeni sipariş in the store app: a sale made on the phone or over the counter, written down by the owner.
 *
 * It becomes an ordinary WooCommerce order at today's prices: stock, reports, invoice and refunds follow
 * from it. Whoever wants the customer to pay by themselves sends a payment link instead (StoreAppLink).
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppNew {

	private const MOST = 20;
	/** How the money came or will come: [ gateway, what the order says, where the order starts ]. */
	private const PAYS = [
		'ship' => [ 'paid' => [ '', 'Ödendi', 'processing' ], 'wire' => [ 'bacs', 'Havale', 'on-hold' ], 'door' => [ 'cod', 'Kapıda ödeme', 'processing' ] ],
		'hand' => [ 'cash' => [ '', 'Nakit', 'completed' ], 'card' => [ '', 'Mağazada kart', 'completed' ], 'paid' => [ '', 'Havale', 'completed' ] ],
	];

	public static function register(): void {
		$text = static fn( int $length ) => [ 'type' => 'string', 'default' => '', 'maxLength' => $length ];
		StoreAppApi::route( 'orders/new', 'GET', 'form', 'edit_shop_orders', [], self::class );
		StoreAppApi::route( 'orders/new', 'POST', 'create', 'edit_shop_orders', [
			'key'      => [ 'type' => 'string', 'required' => true, 'pattern' => '^[a-z0-9]{16,40}$' ],
			'lines'    => [ 'type' => 'object', 'required' => true, 'additionalProperties' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 999 ] ],
			'way'      => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( self::PAYS ) ],
			'pay'      => [ 'type' => 'string', 'required' => true ],
			'fee'      => $text( 20 ),
			'discount' => $text( 20 ),
			'total'    => [ 'type' => 'number', 'required' => true ],
			'name'     => $text( 120 ),
			'phone'    => $text( 30 ),
			'email'    => $text( 200 ),
			'street'   => $text( 200 ),
			'city'     => $text( 80 ),
			'state'    => $text( 80 ),
		], self::class );
	}

	private static function states(): array {
		return (array) ( WC()->countries->get_states( WC()->countries->get_base_country() ) ?: [] );
	}

	/** What the second page asks: the provinces, and what delivery usually costs here. */
	public static function form(): array {
		$states = [];
		foreach ( self::states() as $code => $name ) {
			$states[] = [ 'code' => (string) $code, 'name' => StoreAppApi::text( $name ) ];
		}
		return [ 'states' => $states, 'shipping' => array_intersect_key( StoreAppMoney::shipping(), array_flip( [ 'mode', 'fee', 'limit' ] ) ) ];
	}

	/** An amount as it is typed in this shop; nothing written is nothing asked. */
	private static function amount( string $raw ): ?float {
		$value = StorePanel::parse_price( $raw );
		return null === $value ? null : (float) $value;
	}

	/** @return array<int, array{\WC_Product, int}>|\WP_Error */
	private static function lines( array $wanted ) {
		$lines = [];
		foreach ( array_slice( $wanted, 0, self::MOST, true ) as $id => $count ) {
			$product = wc_get_product( (int) $id );
			$parent  = $product instanceof \WC_Product_Variation ? wc_get_product( $product->get_parent_id() ) : $product;
			$offer   = StoreAppLink::offer( $parent );
			if ( ! $offer || $parent !== $product && ! in_array( (int) $id, array_column( $offer['options'], 'id' ), true ) || $parent === $product && $offer['options'] ) {
				return StoreAppApi::fail( 'edit_stock', 409 );
			}
			$most = $product->get_max_purchase_quantity();
			if ( $most > 0 && $count > $most ) {
				return StoreAppApi::fail( 'edit_stock', 409 );
			}
			$lines[] = [ $product, (int) $count ];
		}
		return $lines ?: StoreAppApi::fail( 'edit_empty' );
	}

	private static function buyer( \WP_REST_Request $request ) {
		$out  = array_map( static fn( $key ) => trim( sanitize_text_field( $request[ $key ] ) ), [ 'name' => 'name', 'phone' => 'phone', 'email' => 'email', 'street' => 'street', 'city' => 'city', 'state' => 'state' ] );
		$ship = 'ship' === $request['way'];
		if ( $ship && ( '' === $out['name'] || '' === $out['street'] || '' === $out['city'] || self::states() && ! isset( self::states()[ $out['state'] ] ) ) ) {
			return StoreAppApi::fail( 'edit_address' );
		}
		if ( '' !== $out['email'] && ! is_email( $out['email'] ) ) {
			return StoreAppApi::fail( 'email' );
		}
		if ( ( $ship || '' !== $out['phone'] ) && ! ( \WC_Validation::is_phone( $out['phone'] ) && strlen( (string) preg_replace( '/\D+/', '', $out['phone'] ) ) >= 10 ) ) {
			return StoreAppApi::fail( 'phone' );
		}
		$words = explode( ' ', (string) preg_replace( '/\s+/u', ' ', $out['name'] ) );
		$last  = count( $words ) > 1 ? array_pop( $words ) : '';
		$place = $ship ? [ 'address_1' => $out['street'], 'city' => $out['city'], 'state' => $out['state'], 'country' => WC()->countries->get_base_country() ] : [];
		return [
			'billing'  => [ 'first_name' => implode( ' ', $words ), 'last_name' => $last, 'phone' => $out['phone'], 'email' => $out['email'] ] + $place,
			'shipping' => $ship ? [ 'first_name' => implode( ' ', $words ), 'last_name' => $last ] + $place : [],
		];
	}

	public static function create( \WP_REST_Request $request ) {
		global $wpdb;
		// The same form sent twice (a lost answer, a second tap) is one order.
		$name = 'codela_new_order_' . substr( md5( DB_NAME . $wpdb->prefix . get_current_user_id() . $request['key'] ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', $name ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			return StoreAppApi::fail( 'failed', 500 );
		}
		try {
			$made = (int) get_transient( $name );
			if ( ! $made ) {
				$made = self::write( $request );
				if ( is_wp_error( $made ) ) {
					return $made;
				}
				set_transient( $name, $made, HOUR_IN_SECONDS );
			}
			$order = StoreAppApi::load_order( $made );
			return is_wp_error( $order ) ? $order : StoreAppApi::order_detail( $order );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		}
	}

	/** @return int|\WP_Error */
	private static function write( \WP_REST_Request $request ) {
		$pay = self::PAYS[ $request['way'] ][ $request['pay'] ] ?? null;
		if ( ! $pay ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$fee = 'ship' === $request['way'] ? self::amount( $request['fee'] ) : 0.0;
		$off = self::amount( $request['discount'] );
		if ( null === $fee || null === $off ) {
			return StoreAppApi::fail( 'fee' );
		}
		$lines = self::lines( (array) $request['lines'] );
		$buyer = is_wp_error( $lines ) ? $lines : self::buyer( $request );
		if ( is_wp_error( $buyer ) ) {
			return $buyer;
		}
		$digits = wc_get_price_decimals();
		$goods  = array_sum( array_map( static fn( $line ) => round( (float) wc_get_price_including_tax( $line[0], [ 'qty' => $line[1] ] ), $digits ), $lines ) );
		if ( $off > $goods ) {
			return StoreAppApi::fail( 'new_discount' );
		}
		// The owner agreed to the amount on the button; a price that has changed since then is shown first.
		if ( round( (float) $request['total'], $digits ) !== round( $goods - $off + $fee, $digits ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$order = wc_create_order( [ 'status' => 'pending', 'created_via' => 'admin' ] );
		if ( is_wp_error( $order ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		$order->set_address( $buyer['billing'], 'billing' );
		if ( $buyer['shipping'] ) {
			$order->set_address( $buyer['shipping'], 'shipping' );
		}
		foreach ( $lines as [ $product, $count ] ) {
			$net  = (float) wc_get_price_excluding_tax( $product, [ 'qty' => $count ] );
			$item = $order->get_item( $order->add_product( $product, $count, [ 'subtotal' => $net, 'total' => $goods > 0 ? $net * ( 1 - $off / $goods ) : $net ] ), false );
			$item && $item->save();
		}
		if ( $request['way'] === 'ship' ) {
			$item = new \WC_Order_Item_Shipping();
			// What is typed is what the customer pays; the tax is inside it.
			$rates = wc_tax_enabled() ? \WC_Tax::find_shipping_rates( [ 'country' => $buyer['billing']['country'], 'state' => $buyer['billing']['state'], 'postcode' => '', 'city' => $buyer['billing']['city'] ] ) : [];
			$item->set_props( [ 'method_title' => $fee > 0 ? 'Kargo' : 'Ücretsiz kargo', 'method_id' => $fee > 0 ? 'flat_rate' : 'free_shipping', 'total' => $fee - array_sum( \WC_Tax::calc_inclusive_tax( $fee, $rates ) ) ] );
			$order->add_item( $item );
		}
		$order->set_payment_method( $pay[0] );
		$order->set_payment_method_title( $pay[1] );
		$order->update_meta_data( '_wc_order_attribution_source_type', 'admin' );
		// The shop does not need to be told about its own order.
		$order->set_new_order_email_sent( true );
		$order->calculate_totals();
		// Price and tax are rounded line by line: a kuruş that got lost on the way goes back to the first product.
		$gap  = round( $goods - $off + $fee - (float) $order->get_total(), $digits );
		$item = current( $order->get_items() );
		if ( 0.0 !== $gap && abs( $gap ) <= 0.05 && (float) $item->get_total() > 0.1 ) {
			$taxes = $item->get_taxes();
			$rate  = array_key_first( $taxes['total'] ?? [] );
			if ( null === $rate ) {
				$item->set_total( (float) $item->get_total() + $gap );
			} else {
				$taxes['total'][ $rate ] = round( (float) $taxes['total'][ $rate ], $digits ) + $gap;
				$item->set_taxes( $taxes );
			}
			$item->save();
			$order->update_taxes();
			$order->calculate_totals( false );
		}
		$order->update_status( $pay[2], 'Mağaza sahibi panelden ekledi.', true );
		return $order->get_id();
	}
}
