<?php
/**
 * Sepette kalanlar in the store app: who left without paying, and a reminder with one tap.
 *
 * The carts belong to the Sepet hatırlatma module. It keeps one only when its owner has agreed to be
 * reminded, and it alone decides whether a message may go out.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppCarts {

	private const PER_PAGE = 20;

	public static function register(): void {
		$cap = 'edit_shop_orders';
		$id  = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		StoreAppApi::route( 'carts', 'GET', 'carts', $cap, [ 'page' => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ] ], self::class );
		StoreAppApi::route( 'carts/(?P<id>\d+)', 'GET', 'cart', $cap, $id, self::class );
		StoreAppApi::route( 'carts/(?P<id>\d+)/remind', 'POST', 'remind', $cap, $id, self::class );
		StoreAppApi::route( 'carts/(?P<id>\d+)/remove', 'POST', 'remove', $cap, $id, self::class );
	}

	private static function box(): ?object {
		$class = '\\Codela\\Modules\\CartRecovery\\Module';
		return codela_is_module_active( 'cart-recovery' ) && class_exists( $class ) ? new $class( null ) : null;
	}

	public static function waiting(): int {
		return self::box()?->app_waiting() ?? 0;
	}

	public static function on(): bool {
		return codela_is_module_active( 'cart-recovery' );
	}

	private static function plain( ?array $cart ): ?array {
		if ( ! $cart ) {
			return null;
		}
		$items = [];
		foreach ( $cart['items'] as $item ) {
			$product = wc_get_product( absint( $item['variation_id'] ?? 0 ) ?: absint( $item['product_id'] ?? 0 ) );
			$items[] = [
				'name'  => $product ? StoreAppApi::text( $product->get_name() ) : '',
				'image' => StoreAppApi::image( $product ),
				'qty'   => max( 1, (int) ( $item['quantity'] ?? 1 ) ),
				'total' => (float) ( $item['line_total'] ?? 0 ),
			];
		}
		$order = $cart['order'] ? wc_get_order( $cart['order'] ) : null;
		return [
			'name'  => StoreAppApi::text( $cart['name'] ),
			'items' => $items,
			'ask'   => (bool) $cart['ask'],
			'order' => $order instanceof \WC_Order ? [ 'id' => $order->get_id(), 'number' => $order->get_order_number() ] : null,
		] + $cart;
	}

	public static function carts( \WP_REST_Request $request ) {
		$box = self::box();
		if ( ! $box ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$found = $box->app_list( (int) $request['page'], self::PER_PAGE, 'open' === $request['filter'] );
		return [ 'rows' => array_values( array_filter( array_map( static fn( $id ) => self::plain( $box->app_cart( $id ) ), $found['ids'] ) ) ), 'more' => $found['more'], 'mute' => ! StoreAppModules::mail_works() ];
	}

	public static function cart( \WP_REST_Request $request ) {
		$cart = self::plain( self::box()?->app_cart( (int) $request['id'] ) );
		return $cart ?? StoreAppApi::fail( 'missing', 404 );
	}

	public static function remind( \WP_REST_Request $request ) {
		$box  = self::box();
		$cart = $box?->app_cart( (int) $request['id'] );
		if ( ! $cart || $cart['won'] ) {
			return StoreAppApi::fail( $cart ? 'changed' : 'missing', $cart ? 409 : 404 );
		}
		if ( ! $cart['ask'] || is_wp_error( $box->app_remind( $cart['id'] ) ) ) {
			return StoreAppApi::fail( $cart['ask'] ? 'cart_send' : 'cart_ask', 409 );
		}
		return self::cart( $request );
	}

	public static function remove( \WP_REST_Request $request ) {
		$box = self::box();
		if ( ! $box?->app_cart( (int) $request['id'] ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$box->app_remove( (int) $request['id'] );
		return [ 'removed' => true ];
	}
}
