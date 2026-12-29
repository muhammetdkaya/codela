<?php
/**
 * What is left of the sales of a period (P1-66): the cost of the goods, cargo, card fees, the marketplaces' share
 * and ads are taken off. Tax, rent and wages are not in it, and the page says so.
 *
 * The cost of a product is kept where WooCommerce keeps its own cost of goods, so both read the same number.
 */

namespace Codela\Modules\Profit;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ledger {

	public const COST   = '_cogs_total_value';
	/** Accepted outbound Geliver offer in kuruş. Zero is a valid cost. */
	public const DELIVERY = '_codela_geliver_fee_try_minor';
	private const KEPT  = 'codela_profit_settings';
	/** What the owner writes once: a share of card payments and of marketplace sales in percent, the price of one parcel, ads in a month. */
	private const COSTS = [ 'card' => 100, 'market' => 100, 'cargo' => 1000000, 'ads' => 100000000 ];
	/** Money that comes without a card firm in between. */
	private const FREE  = [ '', 'bacs', 'cheque', 'cod', 'other' ];

	public static function on(): bool {
		return codela_is_module_active( 'profit' );
	}

	/** @return array{card:float,market:float,cargo:float,ads:float,told:bool} */
	public static function costs(): array {
		$kept = (array) get_option( self::KEPT, [] );
		return array_map( static fn( $key ) => (float) ( $kept[ $key ] ?? 0 ), array_combine( array_keys( self::COSTS ), array_keys( self::COSTS ) ) ) + [ 'told' => (bool) $kept ];
	}

	/** The code of what is wrong, or null when it was kept. */
	public static function set_costs( array $sent ): ?string {
		$costs = [];
		foreach ( self::COSTS as $key => $most ) {
			$value = StorePanel::parse_price( (string) ( $sent[ $key ] ?? '' ) );
			if ( null === $value || (float) $value > $most ) {
				return $most > 100 ? 'price' : 'rate';
			}
			$costs[ $key ] = (float) $value;
		}
		update_option( self::KEPT, $costs, false );
		return null;
	}

	/** What one piece costs the shop; null when nobody has written it. */
	public static function cost( int $product ): ?float {
		$cost = get_post_meta( $product, self::COST, true );
		return is_numeric( $cost ) ? (float) $cost : null;
	}

	public static function set_cost( int $product, string $written ): ?string {
		$value = StorePanel::parse_price( $written );
		if ( null === $value ) {
			return 'price';
		}
		'' === $value ? delete_post_meta( $product, self::COST ) : update_post_meta( $product, self::COST, wc_format_decimal( $value ) );
		return null;
	}

	/**
	 * @param array $totals Order id => what is left of its total after returns.
	 * @param array $goods  What was sold in them: id, name, count, total.
	 */
	public static function book( array $totals, array $goods, int $days ): array {
		$costs = self::costs();
		$out   = [ 'sales' => array_sum( $totals ), 'goods' => 0.0, 'cargo' => 0.0, 'card' => 0.0, 'market' => 0.0, 'ads' => $costs['ads'] / 30 * $days ];
		$measured = 0;
		$estimated = 0;
		foreach ( self::ways( array_keys( $totals ) ) as $id => $way ) {
			$total = (float) $totals[ $id ];
			if ( $way['market'] ) {
				$out['market'] += $total * $costs['market'] / 100;
			} elseif ( ! in_array( $way['method'], self::FREE, true ) ) {
				$out['card'] += $total * $costs['card'] / 100;
			}
			if ( isset( $way['fee'] ) ) {
				$out['cargo'] += $way['fee'] / 100;
				++$measured;
			} elseif ( $way['parcel'] ) {
				$out['cargo'] += $costs['cargo'];
				++$estimated;
			}
		}
		$rows    = [];
		$unknown = [];
		foreach ( $goods as $row ) {
			$cost = $row['id'] ? self::cost( (int) $row['id'] ) : null;
			if ( null === $cost ) {
				$unknown[] = $row;
				continue;
			}
			$out['goods'] += $cost * $row['count'];
			$rows[]        = [ 'left' => round( $row['total'] - $cost * $row['count'], 2 ), 'cost' => $cost ] + $row;
		}
		usort( $rows, static fn( array $a, array $b ): int => $b['left'] <=> $a['left'] );
		$out         = array_map( static fn( float $sum ): float => round( $sum, 2 ), array_map( 'floatval', $out ) );
		$out['left'] = round( $out['sales'] - $out['goods'] - $out['cargo'] - $out['card'] - $out['market'] - $out['ads'], 2 );
		return $out + [ 'labels' => $measured, 'averages' => $estimated, 'rows' => $rows, 'unknown' => $unknown, 'count' => count( $totals ) ];
	}

	/** The page of the panel with numbers of no real shop, for the module's preview: name, what stands beside it, share. */
	public static function sample(): array {
		$rows = [];
		foreach ( [ __( 'Sales', 'codela-commerce-toolkit' ) => 9720, __( 'Cost of the goods', 'codela-commerce-toolkit' ) => 4600, __( 'Ads', 'codela-commerce-toolkit' ) => 800, __( 'Cargo', 'codela-commerce-toolkit' ) => 600, __( 'Card fees', 'codela-commerce-toolkit' ) => 292, __( 'Left to you', 'codela-commerce-toolkit' ) => 3428 ] as $name => $sum ) {
			$rows[] = [ $name, html_entity_decode( wp_strip_all_tags( wc_price( $sum, [ 'decimals' => 0 ] ) ), ENT_QUOTES, 'UTF-8' ), $sum / 97.2 ];
		}
		return $rows;
	}

	/**
	 * How each order was paid and sent.
	 *
	 * @return array<int,array{method:string,market:bool,parcel:bool,fee?:int}>
	 */
	private static function ways( array $ids ): array {
		global $wpdb;
		$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$out  = [];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Many orders at once; table names are WordPress's own, every value goes through prepare().
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
			$marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( $hpos
				? "SELECT o.id, o.payment_method AS method, d.created_via AS via FROM {$wpdb->prefix}wc_orders o LEFT JOIN {$wpdb->prefix}wc_order_operational_data d ON d.order_id = o.id WHERE o.id IN ( $marks )"
				: "SELECT p.ID AS id, m.meta_value AS method, v.meta_value AS via FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_payment_method' LEFT JOIN {$wpdb->postmeta} v ON v.post_id = p.ID AND v.meta_key = '_created_via' WHERE p.ID IN ( $marks )", $chunk ) );
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->id ] = [ 'method' => (string) $row->method, 'market' => isset( \Codela\Modules\Marketplaces\Markets::FIRMS[ (string) $row->via ] ), 'parcel' => false ];
			}
			// One narrow lookup per batch, with neither a remote request nor a shipping address.
			$meta = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
			$key = $hpos ? 'order_id' : 'post_id';
			$fees = $wpdb->get_results( $wpdb->prepare( "SELECT $key AS id, meta_value AS fee FROM $meta WHERE meta_key = %s AND $key IN ( $marks )", array_merge( [ self::DELIVERY ], $chunk ) ) );
			foreach ( (array) $fees as $row ) {
				if ( isset( $out[ (int) $row->id ] ) && preg_match( '/^[0-9]{1,12}$/D', (string) $row->fee ) ) {
					$out[ (int) $row->id ]['fee'] = (int) $row->fee;
				}
			}
			// A service or a file has no line of delivery, an order fetched from the shop has one that costs nothing.
			$sent = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT i.order_id FROM {$wpdb->prefix}woocommerce_order_items i INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id AND m.meta_key = 'method_id' WHERE i.order_item_type = 'shipping' AND m.meta_value NOT IN ( 'local_pickup', 'pickup_location' ) AND i.order_id IN ( $marks )", $chunk ) );
			foreach ( $sent as $id ) {
				if ( isset( $out[ (int) $id ] ) ) {
					$out[ (int) $id ]['parcel'] = true;
				}
			}
		}
		// phpcs:enable
		return $out;
	}
}
