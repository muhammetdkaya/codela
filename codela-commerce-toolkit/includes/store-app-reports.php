<?php
/**
 * Raporlar in the store app: what was sold, what sold best and where the buyers came from.
 *
 * Read from the orders themselves, not from WooCommerce Analytics: its tables are
 * filled later in the background and can be switched off. A sale means the same
 * as on the Panel page: the money has arrived, returns are taken off.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Sums over many orders; loading them one by one would take minutes in a busy store. Table names are WordPress's own, every value goes through prepare(). Answers are cached.
final class StoreAppReports {

	public const CACHE = 'codela_store_app_report_';
	/** Period => days it covers, today included. */
	public const DAYS  = [ 'day' => 1, 'week' => 7, 'month' => 30 ];
	private const CHUNK = 500;
	private const TOP   = 10;

	/** The same shop is written in many ways in a link. */
	private const SITES = [
		'odeme-linki' => 'Ödeme linki',
		'google' => 'Google', 'instagram' => 'Instagram', 'ig' => 'Instagram', 'facebook' => 'Facebook', 'fb' => 'Facebook', 'meta' => 'Meta',
		'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'youtu' => 'YouTube', 'twitter' => 'X', 't.co' => 'X', 'x' => 'X', 'pinterest' => 'Pinterest', 'whatsapp' => 'WhatsApp', 'wa' => 'WhatsApp',
		'yandex' => 'Yandex', 'bing' => 'Bing', 'chatgpt' => 'ChatGPT', 'openai' => 'ChatGPT', 'linktr' => 'Linktree', 'linkedin' => 'LinkedIn', 'telegram' => 'Telegram', 'newsletter' => 'E-posta', 'email' => 'E-posta',
	];

	public static function register(): void {
		StoreAppApi::route( 'reports', 'GET', 'report', 'edit_shop_orders', [ 'period' => [ 'type' => 'string', 'default' => 'week', 'enum' => array_keys( self::DAYS ) ] ], self::class );
	}

	public static function flush(): void {
		foreach ( array_keys( self::DAYS ) as $period ) {
			delete_transient( self::CACHE . $period );
		}
	}

	private static function hpos(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	private static function marks( array $values, string $mark = '%d' ): string {
		return implode( ',', array_fill( 0, count( $values ), $mark ) );
	}

	/** Orders made since a moment, each with what is left of its total after returns. */
	private static function orders( \DateTimeImmutable $from ): array {
		global $wpdb;
		$statuses = array_map( static fn( string $status ): string => str_starts_with( $status, 'wc-' ) ? $status : 'wc-' . $status, StoreAppApi::live_statuses() );
		$marks    = self::marks( $statuses, '%s' );
		$since    = $from->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		if ( self::hpos() ) {
			$sql = "SELECT o.id, o.date_created_gmt AS made, o.status, o.total_amount
				+ COALESCE( ( SELECT SUM( r.total_amount ) FROM {$wpdb->prefix}wc_orders r WHERE r.parent_order_id = o.id AND r.type = 'shop_order_refund' ), 0 ) AS total
				FROM {$wpdb->prefix}wc_orders o WHERE o.type = 'shop_order' AND o.status IN ( $marks ) AND o.date_created_gmt >= %s";
		} else {
			$sql = "SELECT p.ID AS id, p.post_date_gmt AS made, p.post_status AS status, CAST( t.meta_value AS DECIMAL( 26, 8 ) )
				+ COALESCE( ( SELECT SUM( CAST( m.meta_value AS DECIMAL( 26, 8 ) ) ) FROM {$wpdb->posts} r INNER JOIN {$wpdb->postmeta} m ON m.post_id = r.ID AND m.meta_key = '_order_total' WHERE r.post_parent = p.ID AND r.post_type = 'shop_order_refund' ), 0 ) AS total
				FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_order_total'
				WHERE p.post_type = 'shop_order' AND p.post_status IN ( $marks ) AND p.post_date_gmt >= %s";
		}
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, [ ...$statuses, $since ] ) );
	}

	/** Products of these orders with returns taken off, best seller first. */
	public static function goods( array $ids ): array {
		global $wpdb;
		$found = [];
		$parts = [ 'i.order_id' => '' ];
		// A return is an order of its own with negative lines; it belongs to the order it was made for.
		$parts[ self::hpos() ? 'r.parent_order_id' : 'r.post_parent' ] = self::hpos()
			? "INNER JOIN {$wpdb->prefix}wc_orders r ON r.id = i.order_id AND r.type = 'shop_order_refund'"
			: "INNER JOIN {$wpdb->posts} r ON r.ID = i.order_id AND r.post_type = 'shop_order_refund'";
		foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
			foreach ( $parts as $column => $join ) {
				$marks = self::marks( $chunk );
				$rows  = $wpdb->get_results( $wpdb->prepare(
					"SELECT p.meta_value AS id, MAX( i.order_item_name ) AS name, SUM( q.meta_value ) AS count, SUM( l.meta_value ) + SUM( COALESCE( x.meta_value, 0 ) ) AS total
					FROM {$wpdb->prefix}woocommerce_order_items i $join
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta p ON p.order_item_id = i.order_item_id AND p.meta_key = '_product_id'
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta q ON q.order_item_id = i.order_item_id AND q.meta_key = '_qty'
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta l ON l.order_item_id = i.order_item_id AND l.meta_key = '_line_total'
					LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta x ON x.order_item_id = i.order_item_id AND x.meta_key = '_line_tax'
					WHERE i.order_item_type = 'line_item' AND $column IN ( $marks ) GROUP BY p.meta_value",
					$chunk
				) );
				foreach ( (array) $rows as $row ) {
					$key           = $row->id ? 'p' . $row->id : 'n' . $row->name;
					$found[ $key ] = [
						'id'    => (int) $row->id,
						'name'  => $found[ $key ]['name'] ?? $row->name,
						'count' => ( $found[ $key ]['count'] ?? 0 ) + (float) $row->count,
						'total' => ( $found[ $key ]['total'] ?? 0 ) + (float) $row->total,
					];
				}
			}
		}
		$found = array_filter( $found, static fn( array $row ): bool => $row['count'] > 0 );
		usort( $found, static fn( array $a, array $b ): int => [ $b['count'], $b['total'] ] <=> [ $a['count'], $a['total'] ] );
		return $found;
	}

	private static function products( array $ids ): array {
		$found = self::goods( $ids );
		return [
			'units' => array_sum( array_column( $found, 'count' ) ),
			'rows'  => array_map( [ self::class, 'product' ], array_slice( $found, 0, self::TOP ) ),
		];
	}

	/** The first day of a period, today included. */
	public static function start( string $period ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . ( self::DAYS[ $period ] - 1 ) . ' days' );
	}

	/** Paid orders of a period: id => what is left of the total after returns. */
	public static function sales( string $period ): array {
		$paid = StoreAppApi::paid_statuses();
		$out  = [];
		foreach ( self::orders( self::start( $period ) ) as $row ) {
			if ( in_array( substr( $row->status, 3 ), $paid, true ) ) {
				$out[ (int) $row->id ] = (float) $row->total;
			}
		}
		return $out;
	}

	/** The product as it is called today; one that was deleted keeps the name on the order. */
	public static function product( array $row ): array {
		$product = $row['id'] ? wc_get_product( $row['id'] ) : null;
		$known   = $product instanceof \WC_Product && 'trash' !== $product->get_status();
		$image   = $known && $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) : '';
		return [
			'id'    => $known ? $row['id'] : 0,
			'name'  => StoreAppApi::text( $known ? $product->get_name() : (string) $row['name'] ),
			'image' => (string) $image,
			'count' => $row['count'],
			'total' => round( $row['total'], 2 ),
		];
	}

	/** Where the buyers of these orders came from, as WooCommerce's own order attribution wrote it down. */
	private static function sources( array $totals ): array {
		global $wpdb;
		$prefix = '_wc_order_attribution_';
		$keys   = [ $prefix . 'source_type', $prefix . 'utm_source', $prefix . 'utm_medium' ];
		$told   = [];
		foreach ( array_chunk( array_keys( $totals ), self::CHUNK ) as $chunk ) {
			$marks = self::marks( $chunk );
			$from  = self::hpos() ? "SELECT order_id AS id, meta_key AS name, meta_value AS value FROM {$wpdb->prefix}wc_orders_meta WHERE order_id" : "SELECT post_id AS id, meta_key AS name, meta_value AS value FROM {$wpdb->postmeta} WHERE post_id";
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "$from IN ( $marks ) AND meta_key IN ( %s, %s, %s )", [ ...$chunk, ...$keys ] ) ) as $row ) {
				$told[ (int) $row->id ][ substr( $row->name, strlen( $prefix ) ) ] = (string) $row->value;
			}
		}
		$found = [];
		foreach ( $totals as $id => $total ) {
			[ $kind, $name ] = self::source( $told[ $id ] ?? [] );
			$key             = $kind . '|' . $name;
			$found[ $key ]   = [ 'kind' => $kind, 'name' => $name, 'count' => ( $found[ $key ]['count'] ?? 0 ) + 1, 'total' => ( $found[ $key ]['total'] ?? 0 ) + $total ];
		}
		// What could not be told comes last, however much it is.
		usort( $found, static fn( array $a, array $b ): int => [ 'unknown' === $a['kind'], $b['total'], $b['count'] ] <=> [ 'unknown' === $b['kind'], $a['total'], $a['count'] ] );
		return array_map( static fn( array $row ): array => [ 'total' => round( $row['total'], 2 ) ] + $row, array_slice( $found, 0, self::TOP ) );
	}

	/** [ kind, name ]: `site` and `ad` carry a name, the others are named by the app. */
	public static function source( array $told ): array {
		$type = $told['source_type'] ?? '';
		$raw  = strtolower( trim( $told['utm_source'] ?? '', " \t\n\r()" ) );
		if ( in_array( $type, [ 'admin', 'mobile_app' ], true ) ) {
			return [ 'manual', '' ];
		}
		if ( 'typein' === $type || 'direct' === $raw ) {
			return [ 'direct', '' ];
		}
		if ( '' === $type || '' === $raw ) {
			return [ 'unknown', '' ];
		}
		// "l.instagram.com", "m.facebook.com" and "com.google.android" name a site too.
		$host = (string) preg_replace( '/^(www|l|lm|m|mobile|web|out|api|com|org|android-app:\/\/com)\./', '', $raw );
		$name = self::SITES[ $host ] ?? '';
		foreach ( '' === $name ? explode( '.', $host ) : [] as $label ) {
			$name = $name ?: ( self::SITES[ $label ] ?? '' );
		}
		$name = $name ?: self::text_of( $host );
		$paid = (bool) preg_match( '/^(cpc|ppc|cpm|cpv|paid.*|.*[_-]paid|display|ads?)$/i', $told['utm_medium'] ?? '' );
		return [ $paid ? 'ad' : 'site', $name ];
	}

	private static function text_of( string $host ): string {
		$host = mb_substr( sanitize_text_field( $host ), 0, 40 );
		return str_contains( $host, '.' ) ? $host : mb_convert_case( str_replace( [ '_', '-' ], ' ', $host ), MB_CASE_TITLE );
	}

	private static function build( string $period ): array {
		$zone  = wp_timezone();
		$days  = self::DAYS[ $period ];
		$today = new \DateTimeImmutable( 'today', $zone );
		$start = $today->modify( '-' . ( $days - 1 ) . ' days' );
		$early = $start->modify( "-$days days" );
		// The same stretch before this one, up to the same hour: a morning is not compared with whole days.
		$until = ( new \DateTimeImmutable( 'now', $zone ) )->modify( "-$days days" );
		$bars  = [];
		for ( $i = 0; $i < $days; $i++ ) {
			$bars[ $start->modify( "+$i days" )->format( 'Y-m-d' ) ] = [ 'total' => 0.0, 'count' => 0 ];
		}
		$paid   = StoreAppApi::paid_statuses();
		$sales  = [];
		$before = 0.0;
		$count  = 0;
		$wait   = [ 'count' => 0, 'total' => 0.0 ];
		foreach ( self::orders( $early ) as $row ) {
			$made = ( new \DateTimeImmutable( $row->made, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone );
			$sold = in_array( substr( $row->status, 3 ), $paid, true );
			if ( $made < $start ) {
				$before += $sold && $made <= $until ? (float) $row->total : 0;
				continue;
			}
			++$count;
			if ( ! $sold ) {
				++$wait['count'];
				$wait['total'] += (float) $row->total;
				continue;
			}
			$sales[ (int) $row->id ] = (float) $row->total;
			$date                    = $made->format( 'Y-m-d' );
			if ( isset( $bars[ $date ] ) ) {
				$bars[ $date ]['total'] += (float) $row->total;
				++$bars[ $date ]['count'];
			}
		}
		$products = self::products( array_keys( $sales ) );
		return [
			'period'   => $period,
			'date'     => $today->format( 'Y-m-d' ),
			'total'    => round( array_sum( $sales ), 2 ),
			'before'   => round( $before, 2 ),
			'count'    => $count,
			'average'  => $sales ? round( array_sum( $sales ) / count( $sales ), 2 ) : 0,
			'units'    => $products['units'],
			'waiting'  => $wait,
			'days'     => array_map( static fn( string $date, array $bar ): array => [ 'date' => $date, 'total' => round( $bar['total'], 2 ), 'count' => $bar['count'] ], array_keys( $bars ), $bars ),
			'products' => $products['rows'],
			'sources'  => $sales ? self::sources( $sales ) : [],
		];
	}

	public static function report( \WP_REST_Request $request ): array {
		$period = (string) $request['period'];
		$report = get_transient( self::CACHE . $period );
		if ( ! is_array( $report ) || ( $report['date'] ?? '' ) !== wp_date( 'Y-m-d' ) ) {
			$report = self::build( $period );
			set_transient( self::CACHE . $period, $report, 5 * MINUTE_IN_SECONDS );
		}
		return $report + StoreAppFigures::of( $period ) + [ 'started' => StoreApp::sold() ] + ( 'day' === $period ? StoreAppApi::hours() : [] );
	}
}
// phpcs:enable
