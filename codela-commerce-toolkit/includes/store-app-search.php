<?php
/**
 * Ara in the store app: one box for orders, customers and products.
 *
 * WooCommerce finds the orders (number, name, e-mail, phone, address, product) and the products
 * (name, stock code); a customer is somebody whose own name, e-mail or phone holds what was typed.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppSearch {

	private const EACH = 8;
	/** Orders looked at for the people behind them. */
	private const NEAR = 60;

	public static function register(): void {
		StoreAppApi::route( 'search', 'GET', 'find', 'edit_shop_orders', [ 'q' => [ 'type' => 'string', 'default' => '', 'maxLength' => 80 ] ], self::class );
	}

	public static function find( \WP_REST_Request $request ): array {
		$text = trim( sanitize_text_field( ltrim( trim( (string) $request['q'] ), '#' ) ) );
		if ( mb_strlen( $text ) < 2 && ! ctype_digit( $text ) ) {
			return [ 'orders' => [], 'customers' => [], 'products' => [] ];
		}
		$ids = array_map( 'intval', wc_order_search( $text ) );
		rsort( $ids );
		$orders = [];
		foreach ( array_slice( $ids, 0, self::NEAR ) as $id ) {
			$order = wc_get_order( $id );
			if ( $order instanceof \WC_Order && 'shop_order' === $order->get_type() && ! in_array( $order->get_status(), [ 'checkout-draft', 'auto-draft', 'trash' ], true ) ) {
				$orders[] = $order;
			}
		}
		// The order whose number was typed comes before those that only mention it.
		usort( $orders, static fn( $a, $b ) => ( $b->get_order_number() === $text ) <=> ( $a->get_order_number() === $text ) );
		return [
			'orders'    => array_map( [ StoreAppApi::class, 'order_row' ], array_slice( $orders, 0, self::EACH ) ),
			'customers' => StoreAppPeople::among( $orders, $text, self::EACH ),
			'products'  => current_user_can( 'edit_products' ) ? self::products( $text ) : [],
		];
	}

	private static function products( string $text ): array {
		$ids  = array_filter( array_map( 'intval', \WC_Data_Store::load( 'product' )->search_products( $text, '', false, true, self::EACH * 2 ) ) );
		$rows = [];
		foreach ( array_unique( $ids ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof \WC_Product && ! $product->is_type( 'variation' ) && in_array( $product->get_status(), [ 'publish', 'draft', 'pending', 'private' ], true ) ) {
				$rows[] = StoreAppApi::product_row( $product );
			}
		}
		return array_slice( $rows, 0, self::EACH );
	}
}
