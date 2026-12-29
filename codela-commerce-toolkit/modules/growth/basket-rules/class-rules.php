<?php
/**
 * Offers that apply by themselves (P1-67): "3 al 2 öde", "2. ürüne %50", "1.500 ₺ üstüne %15".
 *
 * WooCommerce gives the discount: while the basket earns a rule, a coupon that exists only in memory stands in it.
 * So tax, the lines of the order, the invoice and a later return all work as they do for any coupon. An offer on
 * pieces is turned into a share of the products it covers; the order remembers that share, not the rule.
 *
 * One rule at a time: the one that gives the customer most. A coupon that says it does not mix keeps rules out.
 */

namespace Codela\Modules\BasketRules;

use Codela\Includes\StoreAppApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rules {

	private const KEPT = 'codela_basket_rules';
	public const MOST  = 20;

	/** What the basket earns now; null until it is asked, [] when nothing. */
	private static ?array $now = null;

	public static function on(): bool {
		return codela_is_module_active( 'basket-rules' );
	}

	public static function work(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'woocommerce_before_calculate_totals', [ self::class, 'weigh' ], 99 );
		add_filter( 'woocommerce_get_shop_coupon_data', [ self::class, 'coupon' ], 10, 2 );
		add_filter( 'woocommerce_cart_totals_coupon_label', [ self::class, 'label' ], 10, 2 );
		add_filter( 'woocommerce_cart_totals_coupon_html', [ self::class, 'plain' ], 10, 2 );
		add_action( 'woocommerce_single_product_summary', [ self::class, 'on_product' ], 12 );
		add_action( 'woocommerce_before_cart_totals', [ self::class, 'on_cart' ] );
		// The block preloads cart data during page rendering, before the first REST request.
		if ( did_action( 'init' ) ) {
			self::store_api();
		} else {
			add_action( 'init', [ self::class, 'store_api' ], 30 );
		}
		add_filter( 'render_block_woocommerce/cart', [ self::class, 'cart_block' ] );
	}

	/* ------------------------------------------------------------ The list */

	/** @return array<int,array{id:int,kind:string,every:int,off:float,min:float,by:string,value:float,category:int,sale:bool,last:string,on:bool}> */
	public static function all(): array {
		return array_values( array_filter( (array) get_option( self::KEPT, [] ), 'is_array' ) );
	}

	public static function keep( array $rules ): void {
		self::$now = null;
		update_option( self::KEPT, array_values( $rules ), true );
	}

	public static function state( array $rule ): string {
		return empty( $rule['on'] ) ? 'off' : ( $rule['last'] && $rule['last'] < wp_date( 'Y-m-d' ) ? 'ended' : 'on' );
	}

	/** Said to the customer and written on the order, so it also tells the rules apart. */
	public static function name( array $rule ): string {
		$percent = static fn( float $number ): string => str_replace( '.', wc_get_price_decimal_separator(), (string) $number );
		if ( 'over' === $rule['kind'] ) {
			$money = static fn( float $sum ): string => str_replace( "\u{00A0}", ' ', html_entity_decode( wp_strip_all_tags( wc_price( $sum, [ 'decimals' => floor( $sum ) === $sum ? 0 : wc_get_price_decimals() ] ) ), ENT_QUOTES, 'UTF-8' ) );
			$name  = 'percent' === $rule['by']
				/* translators: 1: basket total, 2: percent. */
				? sprintf( __( '%2$s%% off over %1$s', 'codela-commerce-toolkit' ), $money( $rule['min'] ), $percent( $rule['value'] ) )
				/* translators: 1: basket total, 2: amount of money. */
				: sprintf( __( '%2$s off over %1$s', 'codela-commerce-toolkit' ), $money( $rule['min'] ), $money( $rule['value'] ) );
		} else {
			$name = 100.0 === (float) $rule['off']
				/* translators: 1: pieces taken, 2: pieces paid. */
				? sprintf( __( 'Buy %1$d pay %2$d', 'codela-commerce-toolkit' ), $rule['every'], $rule['every'] - 1 )
				/* translators: 1: which piece, 2: percent. */
				: sprintf( __( 'Item %1$d is %2$s%% off', 'codela-commerce-toolkit' ), $rule['every'], $percent( $rule['off'] ) );
		}
		$term = $rule['category'] ? get_term( $rule['category'], 'product_cat' ) : null;
		return StoreAppApi::text( $term instanceof \WP_Term ? $name . ' · ' . $term->name : $name );
	}

	/** On how many orders it stands. */
	public static function used( array $rule ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Counted for the owner's list only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT order_id) FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_type = 'coupon' AND order_item_name = %s", wc_format_coupon_code( self::name( $rule ) ) ) );
	}

	/* ------------------------------------------------------------ In the basket */

	private static function covers( array $rule, \WC_Product $product ): bool {
		$id = $product->get_parent_id() ?: $product->get_id();
		return ! ( $rule['category'] && ! in_array( $rule['category'], wc_get_product_cat_ids( $id ), true ) ) && ! ( empty( $rule['sale'] ) && $product->is_on_sale() );
	}

	/** Shared by the discount and the cart reminder. */
	private static function eligible( array $rule, array $lines ): array {
		$prices = [];
		$all    = 0.0;
		foreach ( $lines as $line ) {
			$product = $line['data'] ?? null;
			$count   = (int) ( $line['quantity'] ?? 0 );
			if ( ! $product instanceof \WC_Product || $count < 1 ) {
				continue;
			}
			// The sums the customer sees: with tax where the shop shows it.
			$price = (float) wc_get_price_to_display( $product );
			if ( $price > 0 && self::covers( $rule, $product ) ) {
				$all   += $price * $count;
				$prices = [ ...$prices, ...array_fill( 0, min( $count, 500 ), $price ) ];
			}
		}
		return [ $prices, $all ];
	}

	/** What one rule gives this basket, as the coupon that gives it; null when it is not earned. */
	public static function gives( array $rule, array $lines ): ?array {
		[ $prices, $all ] = self::eligible( $rule, $lines );
		if ( ! $prices ) {
			return null;
		}
		$coupon = [ 'discount_type' => 'percent', 'individual_use' => false, 'product_categories' => $rule['category'] ? [ (int) $rule['category'] ] : [], 'exclude_sale_items' => empty( $rule['sale'] ) ];
		if ( 'over' === $rule['kind'] ) {
			if ( $all < (float) $rule['min'] ) {
				return null;
			}
			$percent = 'percent' === $rule['by'] ? (float) $rule['value'] : min( 100, (float) $rule['value'] / $all * 100 );
		} else {
			$times = intdiv( count( $prices ), (int) $rule['every'] );
			if ( ! $times ) {
				return null;
			}
			sort( $prices );
			// The cheapest ones are given away, as every shop says on its door.
			$percent = array_sum( array_slice( $prices, 0, $times ) ) * (float) $rule['off'] / 100 / $all * 100;
		}
		return $percent > 0 ? [ 'worth' => $all * $percent / 100, 'coupon' => [ 'amount' => round( $percent, 8 ) ] + $coupon ] : null;
	}

	/** The best rule for the basket: its code and its coupon, or []. */
	private static function best(): array {
		if ( null !== self::$now ) {
			return self::$now;
		}
		$best  = [];
		$lines = WC()->cart ? WC()->cart->get_cart_contents() : [];
		foreach ( $lines ? self::all() : [] as $rule ) {
			$found = 'on' === self::state( $rule ) ? self::gives( $rule, $lines ) : null;
			if ( $found && $found['worth'] > ( $best['worth'] ?? 0 ) ) {
				$best = [ 'code' => wc_format_coupon_code( self::name( $rule ) ), 'name' => self::name( $rule ) ] + $found;
			}
		}
		return self::$now = $best;
	}

	/** Before the sums are made: the coupon of the earned rule goes in, the one of a lost rule goes out. */
	public static function weigh( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || $cart !== WC()->cart ) {
			return;
		}
		self::$now = null;
		$best      = self::best();
		$ours      = array_map( static fn( $rule ) => wc_format_coupon_code( self::name( $rule ) ), self::all() );
		$had       = $cart->get_applied_coupons();
		$own       = array_values( array_diff( $had, $ours ) );
		foreach ( $best ? $own : [] as $code ) {
			if ( ( new \WC_Coupon( $code ) )->get_individual_use() ) {
				$best = [];
				break;
			}
		}
		$want = $best ? [ ...$own, $best['code'] ] : $own;
		if ( $want !== $had ) {
			$cart->set_applied_coupons( $want );
		}
	}

	/** The coupon behind the code. Typed by hand it gives nothing the basket has not earned. */
	public static function coupon( $data, $code ) {
		if ( $data || ! is_string( $code ) || '' === $code || ! WC()->cart ) {
			return $data;
		}
		$best = self::best();
		return $best && wc_format_coupon_code( $code ) === $best['code'] ? $best['coupon'] : $data;
	}

	private static function ours( $coupon ): bool {
		return $coupon instanceof \WC_Coupon && $coupon->get_virtual() && ( self::best()['code'] ?? '' ) === $coupon->get_code();
	}

	public static function label( $label, $coupon ) {
		return self::ours( $coupon ) ? esc_html( self::best()['name'] ) : $label;
	}

	/** Nobody has to take away what comes by itself. */
	public static function plain( $html, $coupon ) {
		return self::ours( $coupon ) ? preg_replace( '#\s*<a [^>]*woocommerce-remove-coupon.*?</a>#s', '', (string) $html ) : $html;
	}

	/* ------------------------------------------------------------ On the product */

	/** Only the first threshold, and never alongside an earned rule or an exclusive coupon. */
	private static function reminder(): string {
		$cart = WC()->cart;
		if ( ! $cart || $cart->is_empty() || self::best() ) {
			return '';
		}
		foreach ( $cart->get_coupons() as $coupon ) {
			if ( $coupon->get_individual_use() ) {
				return '';
			}
		}
		foreach ( self::all() as $rule ) {
			if ( 'items' !== $rule['kind'] || 'on' !== self::state( $rule ) ) {
				continue;
			}
			[ $prices ] = self::eligible( $rule, $cart->get_cart_contents() );
			if ( count( $prices ) + 1 === (int) $rule['every'] ) {
				return self::name( $rule );
			}
		}
		return '';
	}

	public static function on_cart(): void {
		$name = self::reminder();
		if ( '' !== $name ) {
			echo self::line( $name, __( 'Add 1 more item', 'codela-commerce-toolkit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in line().
		}
	}

	/** The block reuses WooCommerce's own cart updates without a second request. */
	public static function store_api(): void {
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			woocommerce_store_api_register_endpoint_data( [
				'endpoint'        => 'cart',
				'namespace'       => 'codela-basket-rules',
				'data_callback'   => static function (): array {
					$name = self::reminder();
					return [ 'name' => $name, 'message' => '' !== $name ? __( 'Add 1 more item', 'codela-commerce-toolkit' ) : '' ];
				},
				'schema_callback' => static fn() => array_fill_keys( [ 'name', 'message' ], [ 'type' => 'string', 'readonly' => true ] ),
				'schema_type'     => ARRAY_A,
			] );
		}
	}

	public static function cart_block( string $content ): string {
		if ( self::all() && ! is_admin() ) {
			wp_enqueue_script( 'codela-basket-rule-cart', plugins_url( 'cart.js', __FILE__ ), [ 'wp-plugins', 'wp-element', 'wp-data', 'wc-blocks-checkout' ], (string) filemtime( __DIR__ . '/cart.js' ), true );
		}
		return $content;
	}

	public static function on_product(): void {
		global $product;
		if ( ! $product instanceof \WC_Product || ! $product->is_purchasable() ) {
			return;
		}
		foreach ( self::all() as $rule ) {
			if ( 'on' === self::state( $rule ) && self::covers( $rule, $product ) ) {
				$free = 'items' === $rule['kind'] ? ( 100.0 === (float) $rule['off'] ? __( 'The cheapest one is free. No code needed.', 'codela-commerce-toolkit' ) : __( 'The cheapest one is discounted. No code needed.', 'codela-commerce-toolkit' ) ) : __( 'Applied in the basket. No code needed.', 'codela-commerce-toolkit' );
				echo self::line( self::name( $rule ), $free ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in line().
				return;
			}
		}
	}

	public static function line( string $name, string $more ): string {
		return '<p class="codela-basket-rule" style="display:flex;align-items:center;gap:10px;margin:12px 0;padding:10px 14px;border:1px solid currentColor;border-radius:14px;font-size:14px;line-height:1.35">'
			. '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:none"><path d="M20 12v8H4v-8M2.5 7.5h19V12h-19zM12 7.5V20M12 7.5S11 3 8 3a2.2 2.2 0 0 0 0 4.5h4zm0 0S13 3 16 3a2.2 2.2 0 0 1 0 4.5h-4z"/></svg>'
			. '<span><strong>' . esc_html( $name ) . '</strong><br>' . esc_html( $more ) . '</span></p>';
	}
}
