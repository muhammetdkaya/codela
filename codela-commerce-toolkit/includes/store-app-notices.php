<?php
/**
 * Bildirimler in the store app: what happened in the shop lately, newest first.
 *
 * No log is kept. Orders, transfer notices, messages and reviews are read where they already live;
 * the only record of its own is until when this person has looked.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppNotices {

	private const DAYS  = 14;
	private const MOST  = 40;
	private const SEEN  = '_codela_panel_notices_seen';
	private const CACHE = 'codela_panel_notices';

	public static function register(): void {
		StoreAppApi::route( 'notices', 'GET', 'listing', 'edit_shop_orders', [], self::class );
		StoreAppApi::route( 'notices', 'POST', 'looked', 'edit_shop_orders', [ 'at' => [ 'type' => 'integer', 'minimum' => 0, 'required' => true ] ], self::class );
	}

	public static function flush(): void {
		delete_transient( self::CACHE );
	}

	/** Everything of the last two weeks; kept for a minute, because the bell on the first page counts it too. */
	private static function rows(): array {
		$rows = get_transient( self::CACHE );
		if ( ! is_array( $rows ) ) {
			$since = time() - self::DAYS * DAY_IN_SECONDS;
			$rows  = StoreApp::service() ? StoreAppRequests::news( $since, self::MOST ) : array_merge( self::orders( $since ), self::transfers( $since ), self::messages( $since ), self::reviews( $since ) );
			usort( $rows, static fn( $a, $b ) => $b['at'] <=> $a['at'] );
			$rows = array_slice( $rows, 0, self::MOST );
			set_transient( self::CACHE, $rows, MINUTE_IN_SECONDS );
		}
		return $rows;
	}

	/** An order that still waits for its card payment is not news yet; one that will be paid by transfer is. */
	private static function orders( int $since ): array {
		$found = wc_get_orders( [ 'type' => 'shop_order', 'status' => array_values( array_diff( [ ...StoreAppApi::live_statuses(), 'refunded' ], [ 'pending' ] ) ), 'date_created' => '>=' . $since, 'limit' => self::MOST, 'orderby' => 'date', 'order' => 'DESC' ] );
		return array_map( static fn( $order ) => [ 'kind' => 'order', 'at' => $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0, 'id' => $order->get_id(), 'number' => $order->get_order_number(), 'name' => StoreAppApi::buyer( $order ), 'total' => (float) $order->get_total() ], $found );
	}

	/** "I have sent the money": the customer filled the form of the transfer module. */
	private static function transfers( int $since ): array {
		$class = '\Codela\Modules\EftNotify\Module';
		$rows  = [];
		foreach ( codela_is_module_active( 'eft-notify' ) && class_exists( $class ) ? $class::app_recent( $since, self::MOST ) : [] as $row ) {
			$order = wc_get_order( $row['order'] );
			if ( $order instanceof \WC_Order ) {
				$rows[] = [ 'kind' => 'transfer', 'at' => $row['at'], 'id' => $order->get_id(), 'number' => $order->get_order_number(), 'name' => StoreAppApi::buyer( $order ), 'total' => (float) $order->get_total() ];
			}
		}
		return $rows;
	}

	/** Orders whose buyer says the money is on its way, while the shop has not seen it yet; the oldest first. */
	public static function sent( int $most ): array {
		$found = [];
		foreach ( array_reverse( self::transfers( time() - 14 * DAY_IN_SECONDS ) ) as $row ) {
			$order = isset( $found[ $row['id'] ] ) ? null : wc_get_order( $row['id'] );
			if ( $order && 'on-hold' === $order->get_status() && 'wire' === StoreAppApi::order_row( $order )['state'] ) {
				$found[ $row['id'] ] = [ 'kind' => 'transfer', 'id' => $row['id'], 'number' => $row['number'], 'name' => StoreAppApi::text( $row['name'] ), 'total' => $row['total'], 'from' => 'on-hold' ];
			}
			if ( count( $found ) === $most ) {
				break;
			}
		}
		return array_values( $found );
	}

	private static function messages( int $since ): array {
		return array_map(
			static fn( $ticket ) => [ 'kind' => in_array( $ticket['type'], [ 'return', 'exchange', 'cancellation' ], true ) ? $ticket['type'] : 'message', 'at' => $ticket['at'], 'id' => $ticket['id'], 'number' => $ticket['order']['number'] ?? '', 'name' => StoreAppApi::text( $ticket['name'] ) ],
			array_values( array_filter( StoreAppPeople::asking(), static fn( $ticket ) => $ticket['at'] >= $since ) )
		);
	}

	private static function reviews( int $since ): array {
		$rows = [];
		foreach ( get_comments( [ 'type' => 'review', 'post_type' => 'product', 'status' => 'all', 'parent' => 0, 'number' => self::MOST, 'date_query' => [ [ 'column' => 'comment_date_gmt', 'after' => gmdate( 'Y-m-d H:i:s', $since ) ] ] ] ) as $review ) {
			$rows[] = [ 'kind' => 'review', 'at' => (int) mysql2date( 'U', $review->comment_date_gmt . ' +0000', false ), 'id' => (int) $review->comment_post_ID, 'review' => (int) $review->comment_ID, 'name' => StoreAppApi::text( $review->comment_author ), 'stars' => (int) get_comment_meta( $review->comment_ID, 'rating', true ), 'text' => StoreAppApi::text( wp_trim_words( wp_strip_all_tags( $review->comment_content ), 24, '…' ) ) ];
		}
		return $rows;
	}

	/** Someone who opens the panel for the first time is not greeted with two weeks of news. */
	private static function seen(): int {
		return (int) get_user_meta( get_current_user_id(), self::SEEN, true ) ?: time() - DAY_IN_SECONDS;
	}

	public static function fresh(): int {
		$seen = self::seen();
		return count( array_filter( self::rows(), static fn( $row ) => $row['at'] > $seen ) );
	}

	public static function listing(): array {
		return [ 'rows' => self::rows(), 'seen' => self::seen() ];
	}

	/** Until the newest line that was on the screen: what came while it was being read stays new. */
	public static function looked( \WP_REST_Request $request ): array {
		$at = min( time(), (int) $request['at'] );
		if ( $at > self::seen() ) {
			update_user_meta( get_current_user_id(), self::SEEN, $at );
		}
		return [ 'fresh' => self::fresh() ];
	}
}
