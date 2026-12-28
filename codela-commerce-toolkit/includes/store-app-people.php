<?php
/**
 * Data for the store app's Mesajlar and Müşteriler pages.
 *
 * Messages are the support module's tickets; answering and changing a status go
 * through the module, so the customer is told as its settings say. Customers are
 * read from the orders themselves: a guest who ordered twice is one person, found
 * by e-mail. The address of a customer page holds an order number, never a
 * person's e-mail.
 */

namespace Codela\Includes;

use Codela\Modules\CargoLabel\Geliver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppPeople {

	private const PER_PAGE     = 20;
	private const RETURN_CARGO = 'codela_panel_return_cargo';

	/** Orders that make someone a customer; unpaid attempts and cancelled ones do not. */
	private const COUNTED = [ 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-shipped', 'wc-kargoda', 'wc-pickup', 'wc-refunded' ];

	/** What the owner may do with a request, by its kind and where it stands. */
	private const STEPS = [
		'return' => [ 'in-review' => [ 'approved', 'rejected' ], 'open' => [ 'approved', 'rejected' ], 'answered' => [ 'approved', 'rejected' ], 'awaiting-customer-action' => [ 'approved', 'rejected', 'resolved' ], 'approved' => [ 'resolved' ] ],
		'other'  => [ 'in-review' => [ 'resolved' ], 'open' => [ 'resolved' ], 'answered' => [ 'resolved' ], 'awaiting-customer-action' => [ 'resolved' ], 'approved' => [ 'resolved' ] ],
	];

	public static function register(): void {
		$cap     = 'edit_shop_orders';
		$id      = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$listing = [
			'filter' => [ 'type' => 'string', 'default' => 'all' ],
			'page'   => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ],
		];
		StoreAppApi::route( 'messages', 'GET', 'messages', $cap, $listing, self::class );
		StoreAppApi::route( 'messages/(?P<id>\d+)', 'GET', 'message', $cap, $id, self::class );
		StoreAppApi::route( 'messages/(?P<id>\d+)', 'POST', 'answer', $cap, $id + [
			'text'  => [ 'type' => 'string', 'default' => '', 'maxLength' => 5000 ],
			'to'    => [ 'type' => 'string', 'default' => '' ],
			'from'  => [ 'type' => 'string', 'default' => '' ],
			'count' => [ 'type' => 'integer', 'default' => -1 ],
		], self::class );
		StoreAppApi::route( 'messages/(?P<id>\d+)/cargo', 'POST', 'cargo', $cap, $id + [
			'carrier' => [ 'type' => 'string', 'required' => true, 'maxLength' => 60 ],
			'code'    => [ 'type' => 'string', 'required' => true, 'maxLength' => 40 ],
		], self::class );
		StoreAppApi::route( 'customers', 'GET', 'customers', $cap, $listing, self::class );
		StoreAppApi::route( 'customers/(?P<id>\d+)', 'GET', 'customer', $cap, $id, self::class );
	}

	/* ---------------------------------------------------------- Messages */

	public static function support_on(): bool {
		return codela_is_module_active( 'helpdesk' ) && post_type_exists( 'codela_ticket' ) && class_exists( '\\Codela\\Modules\\Helpdesk\\Module' );
	}

	private static function desk(): ?object {
		$class = '\\Codela\\Modules\\Helpdesk\\Module';
		return self::support_on() ? new $class( null ) : null;
	}

	public static function waiting(): int {
		return self::support_on() ? \Codela\Modules\Helpdesk\Module::waiting_count() : 0;
	}

	/** The latest conversations where the customer wrote last. */
	public static function asking(): array {
		$desk = self::waiting() ? self::desk() : null;
		return $desk ? array_values( array_filter( array_map( [ $desk, 'app_ticket' ], $desk->app_list( false, 1, 20 )['ids'] ), static fn( $ticket ) => $ticket && $ticket['waiting'] ) ) : [];
	}

	/** One request as a line, for a notice about it. */
	public static function ticket_row( int $id ): ?array {
		$desk = self::support_on() ? self::desk() : null;
		return $desk ? $desk->app_ticket( $id ) : null;
	}

	/** Returns and exchanges that wait for a yes or a no, the oldest first. */
	public static function claims( int $most ): array {
		$found = [];
		foreach ( array_reverse( array_filter( self::asking(), static fn( $ticket ) => $ticket['order'] && in_array( $ticket['type'], [ 'return', 'exchange' ], true ) ) ) as $line ) {
			$ticket = self::desk()?->app_ticket( $line['id'], true );
			$order  = $ticket ? wc_get_order( $ticket['order']['id'] ) : null;
			if ( $order instanceof \WC_Order && in_array( 'approved', self::steps( $ticket ), true ) ) {
				$row     = StoreAppApi::order_row( $order );
				$found[] = [ 'kind' => $ticket['type'], 'id' => $ticket['id'], 'name' => StoreAppApi::text( $ticket['name'] ), 'goods' => $row['goods'], 'total' => $row['total'], 'from' => $ticket['status'], 'count' => count( $ticket['messages'] ) ];
			}
			if ( count( $found ) === $most ) {
				break;
			}
		}
		return $found;
	}

	/** The customers waiting for an answer, as one line of the day's list; the ones already shown above it are left out. */
	public static function job( array $shown = [] ): ?array {
		$count = self::waiting() - count( $shown );
		$first = array_values( array_filter( self::asking(), static fn( $ticket ) => ! in_array( $ticket['id'], $shown, true ) ) );
		return $first ? [ 'kind' => 'reply', 'count' => $count, 'id' => $first[0]['id'], 'names' => array_values( array_unique( array_map( static fn( $ticket ) => StoreAppApi::text( $ticket['name'] ), array_slice( $first, 0, 3 ) ) ) ) ] : null;
	}

	private static function steps( array $ticket ): array {
		if ( $ticket['closed'] ) {
			return [ 'reopen' ];
		}
		$steps = self::STEPS[ in_array( $ticket['type'], [ 'return', 'exchange' ], true ) ? 'return' : 'other' ][ $ticket['status'] ] ?? [ 'resolved' ];
		// Whether something comes back is money: the owner or the manager says yes or no.
		return StoreAppTeam::narrow() ? array_values( array_diff( $steps, [ 'approved', 'rejected' ] ) ) : $steps;
	}

	private static function plain( array $ticket ): array {
		$ticket['name'] = StoreAppApi::text( $ticket['name'] );
		if ( isset( $ticket['messages'] ) ) {
			$ticket['subject'] = StoreAppApi::text( $ticket['subject'] );
			foreach ( $ticket['messages'] as $n => $message ) {
				$ticket['messages'][ $n ]['text'] = StoreAppApi::text( $message['text'] );
			}
			$ticket['steps'] = self::steps( $ticket );
			$ticket['cargo'] = self::return_cargo( $ticket );
			$ticket['ideas'] = StoreAppJobs::ways()['reply'];
			$order           = $ticket['waiting'] && $ticket['order'] ? wc_get_order( $ticket['order']['id'] ) : null;
			if ( $order instanceof \WC_Order ) {
				// Where the order stands, for the answer Brain writes on the page.
				$cargo            = StoreAppApi::cargo( $order );
				$ticket['order'] += [ 'state' => StoreAppApi::order_row( $order )['state'], 'physical' => StoreAppApi::has_physical( $order ), 'carrier' => array_column( $cargo['carriers'], 'name', 'id' )[ $cargo['carrier'] ] ?? '', 'tracking' => $cargo['tracking'] ];
			}
		}
		return $ticket;
	}

	public static function messages( \WP_REST_Request $request ) {
		$desk = self::desk();
		if ( ! $desk ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$found = $desk->app_list( 'closed' === $request['filter'], (int) $request['page'], self::PER_PAGE );
		return [
			'rows' => array_map( [ self::class, 'plain' ], array_values( array_filter( array_map( [ $desk, 'app_ticket' ], $found['ids'] ) ) ) ),
			'more' => $found['more'],
			'mute' => ! StoreAppModules::mail_works(),
		];
	}

	public static function message( \WP_REST_Request $request ) {
		$ticket = self::desk()?->app_ticket( (int) $request['id'], true );
		return $ticket ? self::plain( $ticket ) : StoreAppApi::fail( 'missing', 404 );
	}

	/** An answer or a decision, for the conversation as it was on the screen. */
	public static function answer( \WP_REST_Request $request ) {
		$desk   = self::desk();
		$id     = (int) $request['id'];
		$ticket = $desk?->app_ticket( $id, true );
		if ( ! $ticket ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$ticket = self::plain( $ticket );
		$to     = (string) $request['to'];
		$text   = trim( (string) $request['text'] );
		if ( '' === $to ) {
			if ( '' === $text ) {
				return StoreAppApi::fail( 'empty' );
			}
			if ( $ticket['closed'] ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$done = $desk->app_reply( $id, $text );
		} else {
			// A customer who has just written more should be read before being told "çözüldü".
			if ( ! in_array( $to, $ticket['steps'], true ) || $ticket['status'] !== (string) $request['from'] || (int) $request['count'] !== count( $ticket['messages'] ) ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$done = $desk->app_status( $id, 'reopen' === $to ? ( in_array( $ticket['type'], [ 'return', 'exchange' ], true ) ? 'in-review' : 'open' ) : $to );
		}
		return is_wp_error( $done ) ? StoreAppApi::fail( 'failed', 500 ) : self::message( $request );
	}

	/** How the product comes back: the code given for this request, and the one given last time, which is usually the same. */
	private static function return_cargo( array $ticket ): ?array {
		if ( ! in_array( $ticket['type'], [ 'return', 'exchange' ], true ) ) {
			return null;
		}
		$given = (array) get_post_meta( $ticket['id'], '_codela_return_cargo', true ) + [ 'carrier' => '', 'code' => '' ];
		$last  = (array) get_option( self::RETURN_CARGO, [] ) + [ 'carrier' => '', 'code' => '' ];
		$tool  = '\Codela\Modules\CargoTracking\Module';
		return [
			'open'     => 'approved' === $ticket['status'],
			'carrier'  => (string) $given['carrier'],
			'code'     => (string) $given['code'],
			'last'     => [ 'carrier' => (string) $last['carrier'], 'code' => (string) $last['code'] ],
			// Through the shop's own Geliver account: the parcel that was bought for this request.
			'geliver'  => $ticket['order'] && Geliver::on(),
			'parcel'   => $ticket['order'] ? Geliver::of( wc_get_order( $ticket['order']['id'] ), $ticket['id'] ) : null,
			'carriers' => codela_is_module_active( 'cargo-tracking' ) && class_exists( $tool ) ? array_values( array_unique( array_map( static fn( $one, $key ) => (string) ( $one['label'] ?? $key ), $tool::carriers(), array_keys( $tool::carriers() ) ) ) ) : [],
		];
	}

	/** Gives the customer the code, as a message in the conversation. */
	public static function cargo( \WP_REST_Request $request ) {
		$desk   = self::desk();
		$id     = (int) $request['id'];
		$ticket = $desk?->app_ticket( $id, true );
		$cargo  = $ticket ? self::return_cargo( $ticket ) : null;
		if ( ! $cargo ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		if ( ! $cargo['open'] ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$given = [ 'carrier' => trim( sanitize_text_field( $request['carrier'] ) ), 'code' => trim( sanitize_text_field( $request['code'] ) ) ];
		if ( '' === $given['carrier'] || ! preg_match( '~^[\p{L}\p{N}][\p{L}\p{N} ./-]{2,39}$~u', $given['code'] ) ) {
			return StoreAppApi::fail( 'return_code' );
		}
		$bought = $cargo['parcel'] && $cargo['parcel']['barcode'] === $given['code'];
		if ( ! self::tell_code( $desk, $id, $given, $bought ? $cargo['parcel']['url'] : '' ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		if ( ! $bought ) {
			update_option( self::RETURN_CARGO, $given, false );
		}
		return self::message( $request );
	}

	private static function tell_code( object $desk, int $id, array $given, string $label = '' ): bool {
		$text = sprintf( "İade kargo kodunuz: %1\$s (%2\$s)\nPaketi %2\$s şubesine götürüp bu kodu söylemeniz yeterli.", $given['code'], $given['carrier'] ) . ( $label ? "\nYazıcınız varsa etiketi pakete yapıştırın: $label" : '' );
		if ( is_wp_error( $desk->app_reply( $id, $text ) ) ) {
			return false;
		}
		update_post_meta( $id, '_codela_return_cargo', $given );
		return true;
	}

	/* The three questions Geliver asks about a request whose parcel it brings back. */

	public static function order_of( int $id ): int {
		$ticket = self::desk()?->app_ticket( $id );
		return $ticket && in_array( $ticket['type'], [ 'return', 'exchange' ], true ) ? (int) ( $ticket['order']['id'] ?? 0 ) : 0;
	}

	public static function approved( int $id ): bool {
		return self::order_of( $id ) && 'approved' === self::desk()->app_ticket( $id )['status'];
	}

	/** Whether the customer has the code of the label that was bought. */
	public static function given( int $id ): bool {
		$order = wc_get_order( self::order_of( $id ) );
		$code  = $order instanceof \WC_Order ? (string) ( Geliver::of( $order, $id )['barcode'] ?? '' ) : '';
		return '' !== $code && $code === ( (array) get_post_meta( $id, '_codela_return_cargo', true ) + [ 'code' => '' ] )['code'];
	}

	/** The label was just bought: its code goes to the customer. When it cannot, the page still offers to send it. */
	public static function hand( int $id, array $label ): bool {
		$desk = self::desk();
		return $desk && ! empty( $label['barcode'] ) && self::tell_code( $desk, $id, [ 'carrier' => $label['firm'], 'code' => $label['barcode'] ], $label['url'] );
	}

	/** The label is gone, and with it the code. */
	public static function unhand( int $id ): void {
		delete_post_meta( $id, '_codela_return_cargo' );
	}

	/* --------------------------------------------------------- Customers */

	public static function hpos(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	private static function counted(): array {
		return array_values( array_intersect( self::COUNTED, array_keys( wc_get_order_statuses() ) ) );
	}

	/** One line per e-mail, the latest first. The last order stands for the person. */
	public static function customers( \WP_REST_Request $request ): array {
		global $wpdb;
		$states = self::counted();
		$marks  = implode( ',', array_fill( 0, count( $states ), '%s' ) );
		$limits = [ self::PER_PAGE + 1, ( (int) $request['page'] - 1 ) * self::PER_PAGE ];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Grouping orders by e-mail; WooCommerce has no function for it. $marks holds placeholders only.
		if ( self::hpos() ) {
			$found = $wpdb->get_results( $wpdb->prepare(
				"SELECT MAX( id ) AS last, COUNT(*) AS orders FROM {$wpdb->prefix}wc_orders
				WHERE type = 'shop_order' AND status IN ( {$marks} ) AND billing_email <> ''
				GROUP BY billing_email ORDER BY MAX( date_created_gmt ) DESC, last DESC LIMIT %d OFFSET %d",
				...$states, ...$limits
			) );
		} else {
			$found = $wpdb->get_results( $wpdb->prepare(
				"SELECT MAX( p.ID ) AS last, COUNT(*) AS orders FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_billing_email' AND m.meta_value <> ''
				WHERE p.post_type = 'shop_order' AND p.post_status IN ( {$marks} )
				GROUP BY m.meta_value ORDER BY MAX( p.post_date_gmt ) DESC, last DESC LIMIT %d OFFSET %d",
				...$states, ...$limits
			) );
		}
		// phpcs:enable
		$rows = [];
		foreach ( array_slice( (array) $found, 0, self::PER_PAGE ) as $line ) {
			$order = wc_get_order( (int) $line->last );
			if ( $order instanceof \WC_Order ) {
				$rows[] = [ 'id' => $order->get_id(), 'name' => self::name( $order ), 'city' => self::city( $order ), 'orders' => (int) $line->orders ];
			}
		}
		return [ 'rows' => $rows, 'more' => count( (array) $found ) > self::PER_PAGE ];
	}

	/** The people behind these orders, each once, with how many orders they have. */
	public static function of( array $orders, int $most ): array {
		$found = [];
		foreach ( $orders as $order ) {
			$email = strtolower( $order->get_billing_email() );
			if ( '' === $email || isset( $found[ $email ] ) || ! in_array( 'wc-' . $order->get_status(), self::counted(), true ) ) {
				continue;
			}
			$count           = wc_get_orders( [ 'type' => 'shop_order', 'billing_email' => $email, 'status' => self::counted(), 'limit' => 1, 'return' => 'ids', 'paginate' => true ] )->total;
			$found[ $email ] = [ 'id' => $order->get_id(), 'name' => self::name( $order ), 'city' => self::city( $order ), 'orders' => (int) $count ];
			if ( count( $found ) === $most ) {
				break;
			}
		}
		return array_values( $found );
	}

	private static function name( \WC_Order $order ): string {
		return StoreAppApi::text( trim( $order->get_formatted_billing_full_name() ) ?: trim( $order->get_formatted_shipping_full_name() ) );
	}

	/** The province by name; WooCommerce keeps it as "TR34". */
	private static function city( \WC_Order $order ): string {
		$state = $order->get_billing_state() ?: $order->get_shipping_state();
		$names = (array) WC()->countries->get_states( $order->get_billing_country() ?: 'TR' );
		return StoreAppApi::text( (string) ( $names[ $state ] ?? $order->get_billing_city() ) );
	}

	public static function customer( \WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || ! wc_rest_check_post_permissions( 'shop_order', 'edit', $order->get_id() ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$email = (string) $order->get_billing_email();
		$all   = '' === $email ? [ $order ] : wc_get_orders( [ 'type' => 'shop_order', 'billing_email' => $email, 'status' => array_diff( array_keys( wc_get_order_statuses() ), [ 'wc-checkout-draft' ] ), 'limit' => 50, 'orderby' => 'date', 'order' => 'DESC' ] );
		$kept  = array_filter( $all, static fn( $one ) => in_array( 'wc-' . $one->get_status(), self::counted(), true ) );
		$last  = reset( $all ) ?: $order;
		$user  = $last->get_customer_id() ? get_userdata( $last->get_customer_id() ) : ( $email ? get_user_by( 'email', $email ) : null );
		return [
			'id'      => $order->get_id(),
			'name'    => self::name( $last ),
			'city'    => self::city( $last ),
			'email'   => $email,
			'phone'   => (string) $last->get_billing_phone(),
			'address' => array_values( array_filter( array_map( 'trim', explode( "\n", StoreAppApi::text( wp_strip_all_tags( str_replace( [ '<br/>', '<br />', '<br>' ], "\n", (string) ( $last->get_formatted_shipping_address() ?: $last->get_formatted_billing_address() ) ) ) ) ) ) ) ),
			'member'  => $user instanceof \WP_User ? (int) strtotime( $user->user_registered . ' UTC' ) : 0,
			'count'   => count( $kept ),
			'total'   => (float) array_sum( array_map( static fn( $one ) => (float) $one->get_total() - (float) $one->get_total_refunded(), $kept ) ),
			'orders'  => array_map( [ StoreAppApi::class, 'order_row' ], array_values( $all ) ),
		];
	}
}
