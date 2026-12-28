<?php
/**
 * İade in the store app: giving money back for products that return, or a plain amount.
 *
 * The refund is WooCommerce's own record (wc_create_refund): stock, e-mails, reports and the
 * "refunded" status follow from it. What each quantity is worth is worked out here once and sent
 * to the screen, so the amount on the button and the amount given back cannot differ.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppRefund {

	/** Above this many of one product the screen offers all of them or none. */
	private const STEPS = 200;

	public static function register(): void {
		$id = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		StoreAppApi::route( 'orders/(?P<id>\d+)/refund', 'GET', 'one', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/refund', 'POST', 'create', 'edit_shop_orders', $id + [
			'from'   => [ 'type' => 'string', 'required' => true ],
			'seen'   => [ 'type' => 'number', 'required' => true ],
			'total'  => [ 'type' => 'number', 'required' => true ],
			'lines'  => [ 'type' => 'object', 'default' => [], 'additionalProperties' => [ 'type' => 'integer', 'minimum' => 0 ] ],
			'extra'  => [ 'type' => 'boolean', 'default' => false ],
			'amount' => [ 'type' => 'string', 'default' => '', 'maxLength' => 20 ],
			'stock'  => [ 'type' => 'boolean', 'default' => false ],
			'card'   => [ 'type' => 'boolean', 'default' => false ],
		], self::class );
	}

	/** Money that came in and has not gone back yet. */
	public static function open( \WC_Order $order ): bool {
		return (float) $order->get_remaining_refund_amount() > 0
			&& ! in_array( $order->get_status(), [ 'pending', 'on-hold', 'failed', 'cancelled', 'refunded' ], true )
			&& ( $order->get_date_paid() || $order->has_status( 'completed' ) );
	}

	/** What has gone back so far, newest first. */
	public static function past( \WC_Order $order ): array {
		return array_map( static fn( $refund ) => [
			'at'     => $refund->get_date_created() ? $refund->get_date_created()->getTimestamp() : 0,
			'amount' => (float) $refund->get_amount(),
			'card'   => (bool) $refund->get_refunded_payment(),
		], array_values( $order->get_refunds() ) );
	}

	/** The payment company takes the money back by itself; otherwise the owner sends it and only the record is made here. */
	private static function by_card( \WC_Order $order ): bool {
		$gateway = wc_get_payment_gateway_by_order( $order );
		return $gateway && $gateway->supports( 'refunds' ) && $gateway->can_refund_order( $order );
	}

	/** What is left of an order line after earlier refunds, without and with its taxes. */
	private static function rest( \WC_Order $order, \WC_Order_Item $item ): array {
		$type = $item->get_type();
		$net  = (float) $item->get_total() - $order->get_total_refunded_for_item( $item->get_id(), $type );
		$tax  = [];
		foreach ( (array) ( $item->get_taxes()['total'] ?? [] ) as $rate => $value ) {
			$tax[ $rate ] = (float) $value - $order->get_tax_refunded_for_item( $item->get_id(), $rate, $type );
		}
		return [ 'net' => $net, 'tax' => $tax, 'sum' => round( $net + array_sum( $tax ), wc_get_price_decimals() ) ];
	}

	/**
	 * Every product line that can come back with what 0, 1, 2 … of it are worth. A discount kept as a
	 * negative fee (a transfer discount, for example) is spread over the products it was given for.
	 */
	private static function parts( \WC_Order $order ): array {
		$digits = wc_get_price_decimals();
		$lines  = [];
		foreach ( $order->get_items() as $id => $item ) {
			$left = $item instanceof \WC_Order_Item_Product ? $item->get_quantity() - abs( $order->get_qty_refunded_for_item( $id ) ) : 0;
			if ( $left <= 0 ) {
				continue;
			}
			$rest  = self::rest( $order, $item );
			// A piece is worth its own price. What an earlier refund kept back from another piece does not come back with it.
			$part  = $left / $item->get_quantity();
			$fair  = $part * ( (float) $item->get_total() + (float) $item->get_total_tax() );
			if ( $rest['net'] + array_sum( $rest['tax'] ) - $fair > ( count( $order->get_refunds() ) + 1 ) / 10 ** $digits ) {
				$rest = [ 'net' => $part * (float) $item->get_total(), 'tax' => array_map( static fn( $tax ) => $part * (float) $tax, (array) ( $item->get_taxes()['total'] ?? [] ) ) ];
			}
			$steps = (float) (int) $left === (float) $left && $left <= self::STEPS ? (int) $left : 1;
			$sums  = [];
			for ( $n = 0; $n <= $steps; $n++ ) {
				$sums[] = max( 0.0, round( ( $rest['net'] + array_sum( $rest['tax'] ) ) * $n / $steps, $digits ) );
			}
			$lines[ $id ] = [ 'item' => $item, 'left' => $left, 'steps' => $steps, 'sums' => $sums, 'cut' => array_fill( 0, $steps + 1, 0.0 ) ] + $rest;
		}
		$extra = [];
		$cuts  = [];
		foreach ( $order->get_items( [ 'shipping', 'fee' ] ) as $id => $item ) {
			$rest = self::rest( $order, $item );
			if ( $rest['sum'] > 0 ) {
				$extra[ $id ] = $rest;
			} elseif ( $rest['sum'] < 0 ) {
				$cuts[ $id ] = $rest;
			}
		}
		$cut   = round( array_sum( array_column( $cuts, 'sum' ) ), $digits );
		$worth = array_sum( array_map( static fn( $line ) => end( $line['sums'] ), $lines ) );
		if ( $cut < 0 && $worth > 0 ) {
			$open = $cut;
			$last = array_key_last( $lines );
			foreach ( $lines as $id => $line ) {
				$share = $id === $last ? $open : round( $cut * end( $line['sums'] ) / $worth, $digits );
				$open  = round( $open - $share, $digits );
				foreach ( $line['sums'] as $n => $sum ) {
					$lines[ $id ]['cut'][ $n ]  = $n === $line['steps'] ? $share : round( $share * $n / $line['steps'], $digits );
					$lines[ $id ]['sums'][ $n ] = max( 0.0, round( $sum + $lines[ $id ]['cut'][ $n ], $digits ) );
				}
			}
		}
		$more = round( array_sum( array_column( $extra, 'sum' ) ), $digits );
		$rest = (float) $order->get_remaining_refund_amount();
		// Everything that is left comes to what is left of the order, whatever the roundings on the way were. A larger
		// gap is money kept back on purpose in an earlier refund (a deduction): that does not return by itself.
		$full = round( $more + array_sum( array_map( static fn( $line ) => end( $line['sums'] ), $lines ) ), $digits );
		$full = $rest - $full > ( count( $lines ) + count( $extra ) + count( $cuts ) ) / 10 ** $digits ? $full : $rest;
		return [ 'lines' => $lines, 'extra' => $extra, 'cuts' => $cuts, 'cut' => $cut, 'more' => $more, 'rest' => $rest, 'full' => $full ];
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
		$parts = self::parts( $order );
		$lines = [];
		$stock = false;
		foreach ( $parts['lines'] as $id => $line ) {
			$product = $line['item']->get_product();
			$stock   = $stock || $product && $product->managing_stock() && $line['item']->get_meta( '_reduced_stock', true );
			$lines[] = [ 'id' => $id, 'name' => StoreAppApi::text( $line['item']->get_name() ), 'image' => StoreAppApi::image( $product ), 'left' => $line['left'], 'sums' => $line['sums'] ];
		}
		return $out + [
			'status' => $order->get_status(),
			'seen'   => (float) $order->get_total_refunded(),
			'rest'   => $parts['rest'],
			'full'   => $parts['full'],
			'lines'  => $lines,
			'extra'  => $parts['more'],
			'fees'   => count( $parts['extra'] ) > count( array_intersect_key( $parts['extra'], $order->get_items( 'shipping' ) ) ),
			'cut'    => $parts['cut'] < 0,
			'stock'  => $stock,
			'card'   => self::by_card( $order ),
		];
	}

	/** The chosen products as WooCommerce wants them, and what they come to. */
	private static function chosen( array $parts, array $picked, bool $extra ): array {
		$items = [];
		$sum   = 0.0;
		$cut   = 0.0;
		$all   = $extra || ! $parts['extra'];
		foreach ( $parts['lines'] as $id => $line ) {
			$n   = min( $line['steps'], (int) ( $picked[ $id ] ?? 0 ) );
			$all = $all && $n === $line['steps'];
			if ( $n < 1 ) {
				continue;
			}
			$share        = $n / $line['steps'];
			$items[ $id ] = [ 'qty' => $line['left'] * $share, 'refund_total' => $line['net'] * $share, 'refund_tax' => array_map( static fn( $tax ) => $tax * $share, $line['tax'] ) ];
			$sum         += $line['sums'][ $n ];
			$cut         += $line['cut'][ $n ];
		}
		$whole = [ 'cuts' => $cut < 0 ? $cut / $parts['cut'] : 0, 'extra' => $extra ? 1 : 0 ];
		foreach ( $whole as $kind => $share ) {
			foreach ( $share ? $parts[ $kind ] : [] as $id => $rest ) {
				$items[ $id ] = [ 'qty' => 0, 'refund_total' => $rest['net'] * $share, 'refund_tax' => array_map( static fn( $tax ) => $tax * $share, $rest['tax'] ) ];
			}
		}
		$sum += $extra ? $parts['more'] : 0;
		return [ $items, $all ? $parts['full'] : min( $parts['rest'], round( $sum, wc_get_price_decimals() ) ) ];
	}

	public static function create( \WP_REST_Request $request ) {
		global $wpdb;
		// Money goes back once: a second tap, or a second person, is told that the order is changing.
		// The order is read behind the lock, so another refund that has just ended is already in it.
		$lock = 'codela_refund_' . substr( md5( DB_NAME . $wpdb->prefix . (int) $request['id'] ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			return StoreAppApi::fail( 'changed', 409 );
		}
		try {
			return self::give_back( $request );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		}
	}

	private static function give_back( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$order  = StoreAppApi::load_order( $id );
		$digits = wc_get_price_decimals();
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( ! self::open( $order ) || $request['from'] !== $order->get_status() || round( (float) $request['seen'], $digits ) !== round( (float) $order->get_total_refunded(), $digits ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$parts = self::parts( $order );
		if ( '' !== trim( $request['amount'] ) ) {
			$items  = [];
			$amount = StorePanel::parse_price( $request['amount'] );
			if ( ! is_numeric( $amount ) || $amount <= 0 || (float) $amount > $parts['rest'] ) {
				return StoreAppApi::fail( 'refund' );
			}
			$amount = round( (float) $amount, $digits );
		} else {
			[ $items, $amount ] = self::chosen( $parts, (array) $request['lines'], (bool) $request['extra'] );
		}
		if ( $amount <= 0 ) {
			return StoreAppApi::fail( 'refund' );
		}
		// The owner agreed to the amount on the button, not to whatever it has become.
		if ( round( (float) $request['total'], $digits ) !== round( $amount, $digits ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$card = $request['card'] && self::by_card( $order );
		if ( $request['card'] && ! $card ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		// When all the money has gone back the order is over, also if a free gift was not among what returned.
		$over = static fn( $partial, $order_id ) => (int) $order_id === $id ? $amount < $parts['rest'] : $partial;
		add_filter( 'woocommerce_order_is_partially_refunded', $over, 10, 2 );
		$refund = wc_create_refund( [
			'order_id'       => $id,
			'amount'         => wc_format_decimal( $amount, $digits ),
			'reason'         => '',
			'line_items'     => $items,
			'refund_payment' => $card,
			'restock_items'  => $items && $request['stock'],
		] );
		remove_filter( 'woocommerce_order_is_partially_refunded', $over, 10 );
		$text = html_entity_decode( wp_strip_all_tags( wc_price( $amount, [ 'currency' => $order->get_currency() ] ) ) );
		if ( is_wp_error( $refund ) ) {
			// What the payment company answered is kept where the owner can read it later.
			$order->add_order_note( sprintf( 'İade yapılamadı (%1$s): %2$s', $text, wp_strip_all_tags( $refund->get_error_message() ) ), 0, true );
			return StoreAppApi::fail( $card ? 'refused' : 'failed', $card ? 409 : 500 );
		}
		$order = wc_get_order( $id );
		$order->add_order_note( sprintf( $card ? '%s iade edildi, para ödeme firmasından geri gönderildi.' : '%s iade kaydedildi, parayı mağaza gönderir.', $text ), 0, true );
		return StoreAppApi::order_detail( wc_get_order( $id ) );
	}
}
