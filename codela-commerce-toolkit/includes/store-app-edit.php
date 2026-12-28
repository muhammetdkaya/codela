<?php
/**
 * Siparişi düzenle in the store app: how many, which size, and where it goes.
 *
 * What was agreed at the door stays agreed: a piece keeps the price it was sold for, whatever the
 * product costs today, and its share of the order's discount goes with it. Counts change only while
 * the money has not come in; what has been paid for goes back through İade (StoreAppRefund). The
 * order lines, totals and stock are WooCommerce's own.
 */

namespace Codela\Includes;

use Codela\Modules\CargoLabel\Geliver;
use Codela\Modules\CargoTracking\Parcels;
use Codela\Modules\EInvoice\Invoices;
use Codela\Modules\Marketplaces\Markets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppEdit {

	private const MOST = 99;

	public static function register(): void {
		$id   = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$text = static fn( int $length ) => [ 'type' => 'string', 'maxLength' => $length ];
		StoreAppApi::route( 'orders/(?P<id>\d+)/edit', 'GET', 'one', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/edit', 'POST', 'save', 'edit_shop_orders', $id + [
			'from'    => [ 'type' => 'string', 'required' => true ],
			'seen'    => [ 'type' => 'string', 'required' => true ],
			'counts'  => [ 'type' => 'object', 'default' => [], 'additionalProperties' => [ 'type' => 'integer', 'minimum' => 0 ] ],
			'kinds'   => [ 'type' => 'object', 'default' => [], 'additionalProperties' => [ 'type' => 'integer', 'minimum' => 1 ] ],
			'address' => [ 'type' => 'object', 'default' => [], 'additionalProperties' => false, 'properties' => [ 'name' => $text( 120 ), 'phone' => $text( 30 ), 'neighborhood' => $text( 100 ), 'street' => $text( 200 ), 'more' => $text( 200 ), 'city' => $text( 80 ), 'state' => $text( 80 ), 'postcode' => $text( 12 ) ] ],
			'notify'  => [ 'type' => 'boolean', 'default' => false ],
		], self::class );
	}

	/** It has not left the shop yet. */
	private static function waiting( \WC_Order $order ): bool {
		return in_array( $order->get_status(), [ 'pending', 'on-hold', 'processing' ], true );
	}

	private static function counts_open( \WC_Order $order ): bool {
		return ! $order->get_refunds() && ! Parcels::sent( $order ) && ! Geliver::of( $order ) && ! Invoices::holds( $order ) && ( ! $order->get_date_paid() && in_array( $order->get_status(), [ 'pending', 'on-hold' ], true ) || 'cod' === $order->get_payment_method() && 'processing' === $order->get_status() );
	}

	private static function kinds_open( \WC_Order $order ): bool {
		return self::waiting( $order ) && ! $order->get_refunds() && ! Parcels::sent( $order ) && ! Invoices::holds( $order );
	}

	private static function address_open( \WC_Order $order ): bool {
		// A printed label carries the address and what is collected at the door: it is cancelled first.
		return self::waiting( $order ) && ! Geliver::of( $order ) && ( $order->has_shipping_address() || $order->needs_shipping_address() );
	}

	/** Is there anything to change? Asked for every order page, so it looks no further than it must. */
	public static function open( \WC_Order $order ): bool {
		if ( Markets::is( $order ) ) {
			return false;
		}
		if ( self::counts_open( $order ) || self::address_open( $order ) ) {
			return true;
		}
		if ( self::kinds_open( $order ) ) {
			foreach ( $order->get_items() as $item ) {
				if ( count( self::choices( $item ) ) > 1 ) {
					return true;
				}
			}
		}
		return false;
	}

	/** What the screen was drawn from. Another change in between makes its answer worthless. */
	private static function stamp( \WC_Order $order ): string {
		$lines = array_map( static fn( $item ) => [ $item->get_id(), $item->get_quantity(), $item->get_variation_id() ], array_values( $order->get_items() ) );
		return md5( (string) wp_json_encode( [ $lines, $order->get_total(), self::address( $order ) ] ) );
	}

	/** A coupon or another discount was worked out for the cart as it was: fewer pieces carry less of it, more pieces would earn more than was promised. */
	private static function discounted( \WC_Order $order ): bool {
		foreach ( $order->get_items() as $item ) {
			if ( round( (float) $item->get_subtotal() - (float) $item->get_total(), 2 ) > 0 ) {
				return true;
			}
		}
		foreach ( $order->get_fees() as $fee ) {
			if ( (float) $fee->get_total() < 0 ) {
				return true;
			}
		}
		return (bool) $order->get_items( 'coupon' );
	}

	/** The most of a line that can be sent: what is in it and what is still on the shelf. */
	private static function most( \WC_Order $order, \WC_Order_Item_Product $item ): int {
		$now     = (int) $item->get_quantity();
		$product = $item->get_product();
		if ( ! $product || self::discounted( $order ) || $product->is_sold_individually() ) {
			return $now;
		}
		if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
			return $product->is_in_stock() ? max( $now, self::MOST ) : $now;
		}
		$free  = max( 0, (int) $product->get_stock_quantity() - (int) wc_get_held_stock_quantity( $product, $order->get_id() ) );
		$taken = (float) $item->get_meta( '_reduced_stock', true ) > 0;
		return max( $now, min( self::MOST, $taken ? $now + $free : $free ) );
	}

	/** The sizes and colours this line can become: same price, enough of it left. */
	private static function choices( $item ): array {
		$now = $item instanceof \WC_Order_Item_Product && $item->get_variation_id() ? $item->get_product() : null;
		if ( ! $now instanceof \WC_Product_Variation || ! self::exact( $now ) ) {
			return [];
		}
		$parent = wc_get_product( $now->get_parent_id() );
		$out    = [];
		foreach ( $parent ? $parent->get_children() : [] as $id ) {
			$one = (int) $id === $now->get_id() ? $now : wc_get_product( $id );
			if ( ! $one instanceof \WC_Product_Variation || $one->get_id() !== $now->get_id() && ( ! self::exact( $one ) || 'publish' !== $one->get_status() || (float) $one->get_price() !== (float) $now->get_price() || ! $one->is_in_stock() || ! $one->has_enough_stock( $item->get_quantity() ) ) ) {
				continue;
			}
			$out[] = [ 'id' => $one->get_id(), 'name' => StoreAppApi::text( wp_strip_all_tags( wc_get_formatted_variation( $one, true, false ) ) ) ];
		}
		return $out;
	}

	/** A variation for "any size" does not say which one was bought. */
	private static function exact( \WC_Product_Variation $one ): bool {
		$parts = $one->get_variation_attributes();
		return $parts && ! in_array( '', $parts, true );
	}

	private static function side( \WC_Order $order ): string {
		return $order->has_shipping_address() ? 'shipping' : 'billing';
	}

	private static function address( \WC_Order $order ): array {
		$side = self::side( $order );
		$get  = static fn( string $key ): string => (string) $order->{"get_{$side}_{$key}"}();
		return [
			'name'         => trim( $order->{"get_formatted_{$side}_full_name"}() ),
			'phone'        => 'shipping' === $side && '' !== $get( 'phone' ) ? $get( 'phone' ) : $order->get_billing_phone(),
			'neighborhood' => StoreAppApi::neighborhood( $order, $side ),
			'street'       => $get( 'address_1' ),
			'more'         => $get( 'address_2' ),
			'city'         => $get( 'city' ),
			'state'        => $get( 'state' ),
			'postcode'     => $get( 'postcode' ),
		];
	}

	private static function states( \WC_Order $order ): array {
		return (array) ( WC()->countries->get_states( $order->{'get_' . self::side( $order ) . '_country'}() ?: WC()->countries->get_base_country() ) ?: [] );
	}

	public static function one( \WP_REST_Request $request ) {
		$order = StoreAppApi::load_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$out = [ 'id' => $order->get_id(), 'number' => $order->get_order_number(), 'name' => StoreAppApi::buyer( $order ), 'open' => self::open( $order ) ];
		if ( ! $out['open'] ) {
			return $out;
		}
		$counts = self::counts_open( $order );
		$kinds  = self::kinds_open( $order );
		$items  = [];
		foreach ( $order->get_items() as $id => $item ) {
			$qty     = (float) $item->get_quantity();
			$whole   = $qty >= 1 && floor( $qty ) === $qty;
			$most    = $counts && $whole ? self::most( $order, $item ) : 0;
			$choices = $kinds ? self::choices( $item ) : [];
			$items[] = [
				'id'      => $id,
				// The size stands in its own list below the name.
				'name'    => StoreAppApi::text( count( $choices ) > 1 ? $item->get_product()->get_title() : $item->get_name() ),
				'image'   => StoreAppApi::image( $item->get_product() ),
				'qty'     => $qty,
				'most'    => $most,
				'sum'     => self::worth( $item ),
				'sums'    => $most ? array_map( static fn( $n ) => self::worth( $item, $n / $qty ), range( 0, $most ) ) : [],
				'kind'    => $item->get_variation_id(),
				'choices' => count( $choices ) > 1 ? $choices : [],
			];
		}
		$states = [];
		foreach ( self::address_open( $order ) ? self::states( $order ) : [] as $code => $name ) {
			$states[] = [ 'code' => (string) $code, 'name' => StoreAppApi::text( $name ) ];
		}
		return $out + [
			'status'  => $order->get_status(),
			'seen'    => self::stamp( $order ),
			'counts'  => $counts,
			'cut'     => $counts && self::discounted( $order ),
			'total'   => (float) $order->get_total(),
			'fixed'   => self::fixed( $order ),
			'items'   => $items,
			'address' => self::address_open( $order ) ? self::address( $order ) : null,
			'states'  => $states,
			'mail'    => '' !== $order->get_billing_email(),
		];
	}

	/** What a share of a line comes to, rounded the way WooCommerce rounds a line, so the button and the order agree to the last kuruş. */
	private static function worth( \WC_Order_Item $item, float $share = 1 ): float {
		$net   = (float) $item->get_total() * $share;
		$taxes = array_map( static fn( $tax ) => (float) $tax * $share, (array) ( $item->get_taxes()['total'] ?? [] ) );
		return 'yes' === get_option( 'woocommerce_tax_round_at_subtotal' ) ? $net + array_sum( $taxes ) : round( $net, wc_get_price_decimals() ) + array_sum( array_map( static fn( $tax ) => (float) wc_round_tax_total( $tax ), $taxes ) );
	}

	/** What a discount kept as a negative fee takes off, and everything that stays whatever the counts are. */
	private static function fixed( \WC_Order $order ): array {
		$out = [ 'off' => 0.0, 'stay' => (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() ];
		foreach ( $order->get_fees() as $fee ) {
			$sum = (float) $fee->get_total() + (float) $fee->get_total_tax();
			$out[ $sum < 0 ? 'off' : 'stay' ] += $sum;
		}
		return $out;
	}

	public static function save( \WP_REST_Request $request ) {
		return StoreAppApi::alone( (int) $request['id'], static fn() => self::change( $request ) );
	}

	private static function change( \WP_REST_Request $request ) {
		$order = StoreAppApi::load_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( $request['from'] !== $order->get_status() || ! hash_equals( self::stamp( $order ), $request['seen'] ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		// Everything is looked at before anything is written.
		$counts = [];
		$kinds  = [];
		$left   = 0;
		$items  = $order->get_items();
		foreach ( $items as $id => $item ) {
			$now = $item->get_quantity();
			$new = (int) ( $request['counts'][ $id ] ?? $now );
			if ( isset( $request['counts'][ $id ] ) && (float) $new !== (float) $now ) {
				if ( ! self::counts_open( $order ) || floor( (float) $now ) !== (float) $now ) {
					return StoreAppApi::fail( 'changed', 409 );
				}
				if ( $new > self::most( $order, $item ) ) {
					return StoreAppApi::fail( 'edit_stock', 409 );
				}
				$counts[ $id ] = $new;
			}
			$left += isset( $counts[ $id ] ) ? $new : 1;
			$kind  = (int) ( $request['kinds'][ $id ] ?? 0 );
			if ( $kind && $kind !== $item->get_variation_id() && 0 !== ( $counts[ $id ] ?? 1 ) ) {
				$one = wc_get_product( $kind );
				if ( ! self::kinds_open( $order ) || ! in_array( $kind, array_column( self::choices( $item ), 'id' ), true ) || ! $one->has_enough_stock( $counts[ $id ] ?? $now ) ) {
					return StoreAppApi::fail( 'edit_stock', 409 );
				}
				$kinds[ $id ] = $one;
			}
		}
		if ( ! $left ) {
			return StoreAppApi::fail( 'edit_empty' );
		}
		$place = self::address_open( $order ) ? self::place( $order, (array) $request['address'] ) : [];
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		if ( ! $counts && ! $kinds && ! $place ) {
			return StoreAppApi::order_detail( $order );
		}
		$told = [];
		if ( $counts || $kinds ) {
			$told = self::lines( $order, $counts, $kinds );
			$order = wc_get_order( $order->get_id() );
		}
		if ( $place ) {
			foreach ( $place as $key => $value ) {
				str_starts_with( $key, '_' ) ? $order->update_meta_data( $key, $value ) : $order->{"set_{$key}"}( $value );
			}
			$order->save();
			$told[] = 'Teslimat bilgisi değişti.';
		}
		$order->add_order_note( implode( "\n", $told ), 0, true );
		if ( $request['notify'] && ( $counts || $kinds ) && '' !== $order->get_billing_email() ) {
			self::tell( $order );
		}
		return StoreAppApi::order_detail( wc_get_order( $order->get_id() ) );
	}

	/** Lines, discount, taxes, total and stock. Returns what happened, for the order's history. */
	private static function lines( \WC_Order $order, array $counts, array $kinds ): array {
		require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		$worth  = static fn(): float => array_sum( array_map( static fn( $item ) => self::worth( $item ), $order->get_items() ) );
		$cut    = static fn(): float => array_sum( array_map( static fn( $item ) => (float) $item->get_subtotal() - (float) $item->get_total(), $order->get_items() ) );
		$before = [ $worth(), $cut(), (float) $order->get_total() ];
		$took   = (bool) \WC_Data_Store::load( 'order' )->get_stock_reduced( $order->get_id() );
		$told   = [];
		foreach ( $order->get_items() as $id => $item ) {
			if ( ! isset( $counts[ $id ] ) && ! isset( $kinds[ $id ] ) ) {
				continue;
			}
			$now    = (int) $item->get_quantity();
			$new    = $counts[ $id ] ?? $item->get_quantity();
			$name   = StoreAppApi::text( $item->get_name() );
			// Stock follows only where this line has taken from it.
			$counted = (float) $item->get_meta( '_reduced_stock', true ) > 0;
			if ( 0 === $new ) {
				$counted && wc_maybe_adjust_line_item_product_stock( $item, 0 );
				$order->remove_item( $id );
				$told[] = $name . ' çıkarıldı.';
				continue;
			}
			if ( isset( $kinds[ $id ] ) ) {
				$counted && wc_maybe_adjust_line_item_product_stock( $item, 0 );
				$old = StoreAppApi::text( wp_strip_all_tags( wc_get_formatted_variation( $item->get_product(), true, false ) ) );
				$item->set_product( $kinds[ $id ] );
				$told[]  = sprintf( '%1$s: %2$s → %3$s', StoreAppApi::text( $kinds[ $id ]->get_title() ), $old, StoreAppApi::text( wp_strip_all_tags( wc_get_formatted_variation( $kinds[ $id ], true, false ) ) ) );
				$counted = $took;
			}
			if ( isset( $counts[ $id ] ) ) {
				$share = $new / $now;
				$item->set_quantity( $new );
				$item->set_subtotal( (float) $item->get_subtotal() * $share );
				$item->set_total( (float) $item->get_total() * $share );
				$item->set_taxes( array_map( static fn( $kind ) => array_map( static fn( $tax ) => (float) $tax * $share, (array) $kind ), $item->get_taxes() ) );
				$told[] = sprintf( '%1$s: %2$d → %3$d adet', $name, $now, $new );
			}
			$item->save();
			$counted && wc_maybe_adjust_line_item_product_stock( $item );
		}
		if ( $counts ) {
			self::shrink( $order, $before[0] > 0 ? $worth() / $before[0] : 1, $before[1] > 0 ? $cut() / $before[1] : 1 );
			$order->update_taxes();
			$order->calculate_totals( false );
			$say    = static fn( float $sum ): string => html_entity_decode( wp_strip_all_tags( wc_price( $sum, [ 'currency' => $order->get_currency() ] ) ) );
			$told[] = sprintf( 'Toplam: %1$s → %2$s', $say( $before[2] ), $say( (float) $order->get_total() ) );
		} else {
			$order->save();
		}
		return $told;
	}

	/** A discount goes down with the pieces it was given for. */
	private static function shrink( \WC_Order $order, float $worth, float $cut ): void {
		foreach ( $order->get_fees() as $fee ) {
			if ( (float) $fee->get_total() < 0 ) {
				$fee->set_amount( (float) $fee->get_total() * $worth );
				$fee->set_total( (float) $fee->get_total() * $worth );
				$fee->set_taxes( [ 'total' => array_map( static fn( $tax ) => (float) $tax * $worth, (array) ( $fee->get_taxes()['total'] ?? [] ) ) ] );
				$fee->save();
			}
		}
		foreach ( $order->get_items( 'coupon' ) as $coupon ) {
			$coupon->set_discount( (float) $coupon->get_discount() * $cut );
			$coupon->set_discount_tax( (float) $coupon->get_discount_tax() * $cut );
			$coupon->save();
		}
	}

	/** The new values as the order's own fields; only what has changed. */
	private static function place( \WC_Order $order, array $new ) {
		$old = self::address( $order );
		$new = array_map( static fn( $value ) => trim( sanitize_text_field( $value ) ), $new ) + $old;
		$new = array_diff_assoc( $new, $old );
		if ( ! $new ) {
			return [];
		}
		$states = self::states( $order );
		if ( array_filter( array_intersect_key( [ 'name' => 1, 'street' => 1, 'city' => 1 ], $new ), static fn( $one, $key ) => '' === $new[ $key ], ARRAY_FILTER_USE_BOTH ) || isset( $new['state'] ) && $states && ! isset( $states[ $new['state'] ] ) ) {
			return StoreAppApi::fail( 'edit_address' );
		}
		if ( isset( $new['phone'] ) && ! ( \WC_Validation::is_phone( $new['phone'] ) && strlen( (string) preg_replace( '/\D+/', '', $new['phone'] ) ) >= 10 ) ) {
			return StoreAppApi::fail( 'phone' );
		}
		$side = self::side( $order );
		// Whoever gave one address for both still has one address.
		$both  = 'shipping' === $side && ! array_filter( [ 'first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ], static fn( $key ) => $order->{"get_shipping_{$key}"}() !== $order->{"get_billing_{$key}"}() );
		$names = [ 'street' => 'address_1', 'more' => 'address_2', 'city' => 'city', 'state' => 'state', 'postcode' => 'postcode' ];
		$out   = [];
		foreach ( $both ? [ 'shipping', 'billing' ] : [ $side ] as $one ) {
			foreach ( array_intersect_key( $names, $new ) as $from => $to ) {
				$out[ "{$one}_{$to}" ] = $new[ $from ];
			}
			if ( isset( $new['name'] ) ) {
				$words                      = explode( ' ', (string) preg_replace( '/\s+/u', ' ', $new['name'] ) );
				$last                       = count( $words ) > 1 ? array_pop( $words ) : '';
				$out[ "{$one}_first_name" ] = implode( ' ', $words );
				$out[ "{$one}_last_name" ]  = $last;
			}
			if ( isset( $new['neighborhood'] ) ) {
				$out[ "_codela_{$one}_neighborhood" ] = $new['neighborhood'];
			}
			if ( isset( $new['city'] ) && '' !== (string) $order->get_meta( "_codela_{$one}_district" ) ) {
				$out[ "_codela_{$one}_district" ] = $new['city'];
			}
		}
		if ( isset( $new['phone'] ) ) {
			$out[ 'shipping' === $side && '' !== $order->get_shipping_phone() ? 'shipping_phone' : 'billing_phone' ] = $new['phone'];
		}
		return $out;
	}

	/** WooCommerce's own "order details" e-mail, sent the way its order page sends it. */
	private static function tell( \WC_Order $order ): void {
		// phpcs:disable WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own hooks.
		do_action( 'woocommerce_before_resend_order_emails', $order, 'customer_invoice' );
		WC()->payment_gateways();
		WC()->shipping();
		WC()->mailer()->customer_invoice( $order );
		do_action( 'woocommerce_after_resend_order_email', $order, 'customer_invoice' );
		// phpcs:enable
	}
}
