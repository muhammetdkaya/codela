<?php
/**
 * Data for the store app: orders, products and the day at a glance.
 *
 * Every write goes through WooCommerce's own objects and the owning Codela
 * module, so e-mails, stock and hooks behave as they do in wp-admin. Errors are
 * short codes; the app holds the wording.
 */

namespace Codela\Includes;

use Codela\Modules\BackInStock\Waiting;
use Codela\Modules\CargoLabel\Geliver;
use Codela\Modules\CargoTracking\Parcels;
use Codela\Modules\Kvkk\Etbis;
use Codela\Modules\Marketplaces\Markets;
use Codela\Modules\Profit\Ledger;
use Codela\Modules\StorePickup\Pickup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppApi {

	public const NS        = 'codela/v1';
	public const DAY_CACHE = 'codela_store_app_day';
	private const PER_PAGE = 20;

	/** Filter key => WooCommerce statuses. */
	/** What the order protection writes on an order it is not sure about. */
	private const DOUBTS = [ 'review', 'blocked' ];
	private const ORDER_FILTERS = [
		'ready'  => [ 'processing' ],
		'wait'   => [ 'on-hold', 'pending' ],
		'ship'   => [ 'shipped', 'kargoda' ],
		'pickup' => [ Pickup::STATUS ],
		'done'   => [ 'completed' ],
		'closed' => [ 'refunded', 'cancelled', 'failed' ],
	];

	public static function register(): void {
		// Somebody asks another door of the site, a basket for instance: the panel's own are not built for that.
		$asked = (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' );
		if ( ! StoreApp::enabled() || '' !== $asked && ! str_contains( $asked, '/panel' ) ) {
			return;
		}
		$id      = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$listing = [
			'filter' => [ 'type' => 'string', 'default' => 'all' ],
			'page'   => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ],
		];
		self::route( 'home', 'GET', 'home', 'edit_shop_orders' );
		self::route( 'counts', 'GET', 'counts', 'edit_shop_orders' );
		self::route( 'orders', 'GET', 'orders', 'edit_shop_orders', $listing );
		self::route( 'orders/(?P<id>\d+)', 'GET', 'order', 'edit_shop_orders', $id );
		self::route( 'orders/(?P<id>\d+)', 'POST', 'order_action', 'edit_shop_orders', $id + [
			'do'       => [ 'type' => 'string', 'required' => true, 'enum' => [ 'review', 'confirm', 'ship', 'part', 'call', 'finish', 'cancel', 'note', 'unnote' ] ],
			'from'     => [ 'type' => 'string', 'default' => '' ],
			'carrier'  => [ 'type' => 'string', 'default' => '' ],
			'tracking' => [ 'type' => 'string', 'default' => '', 'maxLength' => 60 ],
			'notify'   => [ 'type' => 'boolean', 'default' => true ],
			'text'     => [ 'type' => 'string', 'default' => '', 'maxLength' => 1000 ],
			'note'     => [ 'type' => 'integer', 'default' => 0 ],
			// Sent in parts: order line => pieces in this parcel, and how many parcels the screen knew of.
			'items'    => [ 'type' => 'object', 'default' => [], 'additionalProperties' => [ 'type' => 'integer', 'minimum' => 0 ] ],
			'sent'     => [ 'type' => 'integer', 'default' => 0, 'minimum' => 0 ],
		] );
		self::route( 'products', 'GET', 'products', 'edit_products', $listing );
		$fields = [
			'name'        => [ 'type' => 'string', 'maxLength' => 200 ],
			'description' => [ 'type' => 'string', 'maxLength' => 5000 ],
			'price'       => [ 'type' => 'string' ],
			'sale'        => [ 'type' => 'string' ],
			'stock'       => [ 'type' => 'string' ],
			'visible'     => [ 'type' => 'boolean' ],
			'category'    => [ 'type' => 'integer', 'minimum' => 0 ],
			'newCategory' => [ 'type' => 'string', 'maxLength' => 80 ],
			'photos'      => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'maxItems' => 12 ],
			'sku'         => [ 'type' => 'string', 'maxLength' => 60 ],
			'barcode'     => [ 'type' => 'string', 'maxLength' => 20 ],
			'weight'      => [ 'type' => 'string' ],
			'cost'        => [ 'type' => 'string', 'maxLength' => 20 ],
			'variants'    => [ 'type' => 'object' ],
		];
		self::route( 'products', 'POST', 'product_create', 'publish_products', $fields );
		self::route( 'products/(?P<id>\d+)', 'GET', 'product', 'edit_products', $id );
		self::route( 'products/(?P<id>\d+)', 'POST', 'product_update', 'edit_products', $id + $fields );
		self::route( 'categories', 'GET', 'categories', 'edit_products' );
		self::route( 'photos', 'POST', 'photo', 'upload_files' );
		StoreAppHistory::register();
		StoreAppJobs::register();
		StoreAppSettings::register();
		StoreAppModules::register();
		StoreAppPresets::register();
		StoreAppTechnical::register();
		StoreAppAutomations::register();
		StoreAppOutbox::register( $listing, $id );
		StoreAppMoney::register();
		StoreAppPeople::register();
		StoreAppReports::register();
		StoreAppFigures::register();
		StoreAppRules::register();
		StoreAppContents::register();
		StoreAppRequests::register();
		StoreAppCoupons::register();
		StoreAppRefund::register();
		StoreAppEdit::register();
		StoreAppBill::register();
		StoreAppCarts::register();
		StoreAppNew::register();
		StoreAppReviews::register();
		StoreAppGoods::register();
		StoreAppNotices::register();
		StoreAppLink::register();
		StoreAppBrain::register();
		StoreAppOptions::register();
		StoreAppPhone::register();
		StoreAppTeam::register();
		StoreAppConnections::register();
	}

	/** Every route asks for the store capability first, then for the one its records need. A helper's duty has its own list of doors (StoreAppTeam). */
	public static function route( string $path, string $method, string $handler, string $cap, array $args = [], string $owner = self::class ): void {
		register_rest_route( self::NS, '/panel/' . $path, [
			'methods'             => $method,
			'callback'            => static fn( \WP_REST_Request $request ) => StoreAppTeam::with( static fn() => 'POST' === $method ? StoreAppHistory::follow( $path, $request, static fn() => $owner::$handler( $request ) ) : $owner::$handler( $request ) ),
			'permission_callback' => static fn( \WP_REST_Request $request ) => StoreAppTeam::may( $path, $method, $cap, $request ),
			'args'                => $args,
		] );
	}

	public static function fail( string $code, int $status = 400 ): \WP_Error {
		return new \WP_Error( 'panel_' . $code, $code, [ 'status' => $status ] );
	}

	/** WordPress stores "&" as "&amp;" for most users; the app escapes on its own, so it gets the plain character. */
	public static function text( string $value ): string {
		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5 );
	}

	/* ------------------------------------------------------------- Orders */

	public static function load_order( int $id ) {
		$order = wc_get_order( $id );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || in_array( $order->get_status(), [ 'checkout-draft', 'auto-draft', 'trash' ], true ) ) {
			return self::fail( 'missing', 404 );
		}
		return wc_rest_check_post_permissions( 'shop_order', 'edit', $id ) ? $order : self::fail( 'forbidden', 403 );
	}

	/**
	 * One change at a time for an order: a second tap, a second person and a refund wait outside.
	 * The order is read behind the lock, so what has just ended is already in it.
	 */
	public static function alone( int $id, callable $run ) {
		global $wpdb;
		$lock = 'codela_refund_' . substr( md5( DB_NAME . $wpdb->prefix . $id ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			return self::fail( 'changed', 409 );
		}
		try {
			return $run();
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		}
	}

	/** The neighbourhood is kept by the address module beside WooCommerce's own fields. */
	public static function neighborhood( \WC_Order $order, string $side ): string {
		return (string) $order->get_meta( "_codela_{$side}_neighborhood" );
	}

	private static function in_review( \WC_Order $order ): bool {
		return codela_is_module_active( 'fraud' ) && in_array( $order->get_meta( '_codela_fraud_status' ), self::DOUBTS, true ) && in_array( $order->get_status(), [ 'on-hold', 'processing', 'pending' ], true );
	}

	/** What the owner needs to decide about a doubtful order; null for every other one. */
	private static function guard( \WC_Order $order ): ?array {
		if ( ! self::in_review( $order ) ) {
			return null;
		}
		$email = $order->get_billing_email();
		$facts = [];
		if ( $email && 1 === count( wc_get_orders( [ 'type' => 'shop_order', 'billing_email' => $email, 'limit' => 2, 'return' => 'ids' ] ) ) ) {
			$facts[] = [ 'kind' => 'first' ];
		}
		if ( $order->has_shipping_address() && $order->get_shipping_state() && $order->get_billing_state() && $order->get_shipping_state() !== $order->get_billing_state() ) {
			$states  = WC()->countries->get_states( $order->get_billing_country() ) ?: [];
			$facts[] = [ 'kind' => 'apart', 'from' => self::text( $states[ $order->get_billing_state() ] ?? $order->get_billing_state() ), 'to' => self::text( $states[ $order->get_shipping_state() ] ?? $order->get_shipping_state() ) ];
		}
		return array_merge( \Codela\Modules\Fraud\Module::reasons( $order ), $facts );
	}

	/** Orders that wait for the owner's yes, by status. */
	private static function doubtful( array $statuses ): array {
		return codela_is_module_active( 'fraud' ) ? array_map( 'intval', wc_get_orders( [
			'type' => 'shop_order', 'status' => $statuses, 'limit' => -1, 'return' => 'ids', 'orderby' => 'date', 'order' => 'ASC',
			'meta_key' => '_codela_fraud_status', 'meta_value' => self::DOUBTS, 'meta_compare' => 'IN', // phpcs:ignore WordPress.DB.SlowDBQuery -- A short list of open orders.
		] ) ) : [];
	}

	/** One word the app styles and names; third-party statuses keep WooCommerce's own label. */
	private static function state( \WC_Order $order ): array {
		$status = $order->get_status();
		if ( self::in_review( $order ) ) {
			return [ 'review', '' ];
		}
		if ( in_array( $status, [ 'on-hold', 'pending' ], true ) ) {
			return [ 'bacs' === $order->get_payment_method() ? 'wire' : 'wait', '' ];
		}
		foreach ( self::ORDER_FILTERS as $key => $statuses ) {
			if ( in_array( $status, $statuses, true ) ) {
				return [ 'closed' === $key ? $status : $key, Markets::packing( $order ) ? 'Hazırlanıyor' : ( 'ready' === $key && Parcels::sent( $order ) ? 'Bir kısmı yolda' : '' ) ];
			}
		}
		return [ 'other', wc_get_order_status_name( $status ) ];
	}

	/** The one step the order waits for, worked out here so the button and the check always agree. A marketplace's order moves by itself. */
	public static function next_step( \WC_Order $order ): string {
		if ( Markets::is( $order ) ) {
			return '';
		}
		[ $state ] = self::state( $order );
		return match ( $state ) {
			'wire', 'wait' => 'confirm',
			'ready'        => Pickup::is( $order ) ? 'call' : ( $order->needs_shipping_address() || self::has_physical( $order ) ? 'ship' : 'finish' ),
			'ship', 'pickup' => 'finish',
			'review'         => 'review',
			default        => '',
		};
	}

	public static function has_physical( \WC_Order $order ): bool {
		foreach ( $order->get_items() as $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			if ( ! $product || $product->needs_shipping() ) {
				return true;
			}
		}
		return false;
	}

	/** Only an order nobody has paid for may be cancelled here, also one that was turned away at the door; paid money goes back through İade (StoreAppRefund). */
	private static function can_cancel( \WC_Order $order ): bool {
		return ! Markets::is( $order ) && ! $order->get_date_paid() && in_array( $order->get_status(), [ 'pending', 'on-hold' ], true )
			|| 'cod' === $order->get_payment_method() && ( 'processing' === $order->get_status() || ! $order->get_date_paid() && in_array( $order->get_status(), [ ...self::ORDER_FILTERS['ship'], Pickup::STATUS ], true ) );
	}

	public static function image( $product, string $size = 'woocommerce_thumbnail' ): string {
		$id = $product instanceof \WC_Product ? (int) $product->get_image_id() : 0;
		if ( ! $id && $product instanceof \WC_Product_Variation ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$id     = $parent ? (int) $parent->get_image_id() : 0;
		}
		return $id ? (string) wp_get_attachment_image_url( $id, $size ) : '';
	}

	public static function buyer( \WC_Order $order ): string {
		$name = trim( $order->get_formatted_billing_full_name() );
		return '' !== $name ? $name : trim( $order->get_formatted_shipping_full_name() );
	}

	public static function order_row( \WC_Order $order ): array {
		$items           = $order->get_items();
		$first           = reset( $items );
		[ $state, $own ] = self::state( $order );
		return [
			'id'     => $order->get_id(),
			'number' => $order->get_order_number(),
			'name'   => self::buyer( $order ),
			'at'     => $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0,
			'total'  => (float) $order->get_total(),
			'state'  => $state,
			'label'  => $own,
			'via'    => Markets::label( $order ),
			'image'  => $first instanceof \WC_Order_Item_Product ? self::image( $first->get_product() ) : '',
			'goods'  => $first ? self::text( $first->get_name() ) . ( count( $items ) > 1 ? ' +' . ( count( $items ) - 1 ) : '' ) : '',
		];
	}

	private static function listed_statuses(): array {
		return array_values( array_diff( array_keys( wc_get_order_statuses() ), [ 'wc-checkout-draft' ] ) );
	}

	/** Orders that stand: everything but the closed ones. */
	public static function live_statuses(): array {
		return array_values( array_diff( array_map( static fn( string $status ): string => substr( $status, 3 ), self::listed_statuses() ), self::ORDER_FILTERS['closed'] ) );
	}

	/** Money that has not arrived is not a sale yet. */
	public static function paid_statuses(): array {
		return array_values( array_diff( self::live_statuses(), self::ORDER_FILTERS['wait'] ) );
	}

	public static function orders( \WP_REST_Request $request ) {
		$filter = (string) $request['filter'];
		$query  = [
			'type'     => 'shop_order',
			'status'   => isset( self::ORDER_FILTERS[ $filter ] ) ? self::ORDER_FILTERS[ $filter ] : self::listed_statuses(),
			'limit'    => self::PER_PAGE,
			'page'     => (int) $request['page'],
			'orderby'  => 'date',
			'order'    => 'DESC',
			'paginate' => true,
		];
		if ( in_array( $filter, [ 'wire', 'review', 'late' ], true ) ) {
			if ( ! self::available( $filter ) ) {
				return new \WP_Error( 'closed', 'Bu listeyi açamazsın.', [ 'status' => 403 ] );
			}
			// HPOS does not consistently honour 'include'. Page the same IDs as the badge.
			$ids    = self::order_ids( $filter );
			$offset = ( $query['page'] - 1 ) * self::PER_PAGE;
			$orders = array_filter( array_map( 'wc_get_order', array_slice( $ids, $offset, self::PER_PAGE ) ) );
			return [
				'rows' => array_values( array_map( [ self::class, 'order_row' ], $orders ) ),
				'more' => count( $ids ) > $offset + self::PER_PAGE,
			];
		}
		$found = wc_get_orders( $query );
		return [
			'rows' => array_map( [ self::class, 'order_row' ], $found->orders ),
			'more' => $found->max_num_pages > (int) $request['page'],
		];
	}

	public static function order( \WP_REST_Request $request ) {
		$order = self::load_order( (int) $request['id'] );
		return is_wp_error( $order ) ? $order : self::order_detail( $order );
	}

	public static function order_detail( \WC_Order $order ): array {
		$items = [];
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$options = array_map( static fn( $meta ) => wp_strip_all_tags( $meta->display_key . ': ' . $meta->display_value ), array_values( $item->get_formatted_meta_data( '_', true ) ) );
			$product = $item->get_product();
			$items[] = [
				'name'    => self::text( $item->get_name() ),
				'options' => self::text( implode( ', ', $options ) ),
				'qty'     => $item->get_quantity(),
				'total'   => (float) $order->get_line_subtotal( $item, true ),
				'image'   => self::image( $product ),
				'product' => $item->get_product_id(),
			];
		}
		$address = $order->has_shipping_address() ? 'shipping' : 'billing';
		$country = $order->{"get_{$address}_country"}();
		$region  = $order->{"get_{$address}_state"}();
		$region  = WC()->countries->get_states( $country )[ $region ] ?? $region;
		$lines   = array_values( array_filter( [
			$order->{"get_{$address}_company"}(),
			self::neighborhood( $order, $address ),
			$order->{"get_{$address}_address_1"}(),
			$order->{"get_{$address}_address_2"}(),
			trim( implode( ' ', array_filter( [ $order->{"get_{$address}_postcode"}(), $order->{"get_{$address}_city"}() ] ) ) . ( $region ? ', ' . $region : '' ), ', ' ),
		] ) );
		$phone = method_exists( $order, 'get_shipping_phone' ) && $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();
		$fees  = 0.0;
		foreach ( $order->get_fees() as $fee ) {
			$fees += (float) $fee->get_total() + (float) $fee->get_total_tax();
		}
		$notes   = [];
		$history = [];
		foreach ( wc_get_order_notes( [ 'order_id' => $order->get_id(), 'type' => 'internal' ] ) as $note ) {
			$entry = [ 'by' => 'system' === $note->added_by ? '' : self::text( (string) $note->added_by ), 'id' => (int) $note->id, 'text' => trim( self::text( wp_strip_all_tags( $note->content ) ) ), 'at' => $note->date_created ? $note->date_created->getTimestamp() : 0 ];
			if ( get_comment_meta( $note->id, '_codela_store_note', true ) ) {
				$notes[] = $entry;
			} else {
				$history[] = $entry;
			}
		}
		$paid = $order->get_date_paid();
		$next = self::next_step( $order );
		return StoreAppTeam::trim( self::order_row( $order ) + Parcels::page( $order, 'ship' === $next && ! Geliver::of( $order ) ) + [
			'status'    => $order->get_status(),
			'next'      => $next,
			'guard'     => self::guard( $order ),
			'canCancel' => self::can_cancel( $order ),
			'canRefund' => StoreAppRefund::open( $order ),
			'canEdit'   => StoreAppEdit::open( $order ),
			'bill'      => StoreAppBill::state( $order ),
			'refunds'   => StoreAppRefund::past( $order ),
			'items'     => $items,
			'shipping'  => (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(),
			'discount'  => (float) $order->get_total_discount( false ),
			'fees'      => $fees,
			'refunded'  => (float) $order->get_total_refunded(),
			'physical'  => self::has_physical( $order ),
			'pickup'    => Pickup::is( $order ) ? Pickup::where( $order ) : null,
			'to'        => trim( $order->{"get_formatted_{$address}_full_name"}() ),
			'phone'     => $phone,
			'email'     => $order->get_billing_email(),
			'address'   => $lines,
			'city'      => $region ?: $order->{"get_{$address}_city"}(),
			'note'      => $order->get_customer_note(),
			'method'    => $order->get_payment_method_title(),
			'payUrl'    => $order->needs_payment() ? $order->get_checkout_payment_url() : '',
			'paidAt'    => $paid ? $paid->getTimestamp() : 0,
			'told'      => self::told( $order ),
			'cargo'     => self::cargo( $order ),
			'parcel'    => Geliver::of( $order ),
			'market'    => Markets::of( $order ),
			'notes'     => $notes,
			'history'   => $history,
			'edit'      => html_entity_decode( $order->get_edit_order_url() ),
		] );
	}

	/** The buyer's word that the money was sent, with the receipt; only while it is being waited for. */
	private static function told( \WC_Order $order ): ?array {
		$class = '\Codela\Modules\EftNotify\Module';
		$told  = in_array( $order->get_status(), [ 'pending', 'on-hold' ], true ) && codela_is_module_active( 'eft-notify' ) && class_exists( $class ) ? $class::app_of( $order->get_id() ) : null;
		return $told ? array_merge( $told, [ 'bank' => self::text( $told['bank'] ), 'amount' => self::text( $told['amount'] ) ] ) : null;
	}

	/** Tracking belongs to the cargo module; without it the order is only marked as shipped. */
	private static function cargo_module() {
		return codela_is_module_active( 'cargo-tracking' ) && class_exists( '\Codela\Modules\CargoTracking\Module' ) ? '\Codela\Modules\CargoTracking\Module' : null;
	}

	public static function cargo( \WC_Order $order ): array {
		$module = self::cargo_module();
		if ( ! $module ) {
			return [ 'on' => false, 'carriers' => [], 'carrier' => '', 'tracking' => '', 'url' => '' ];
		}
		$slug     = (string) $order->get_meta( $module::META_CARRIER );
		$tracking = (string) $order->get_meta( $module::META_TRACKING );
		$carriers = [];
		foreach ( $module::carriers() as $key => $carrier ) {
			$carriers[] = [ 'id' => (string) $key, 'name' => (string) ( $carrier['label'] ?? $key ) ];
		}
		return [
			'on'       => true,
			'carriers' => $carriers,
			'carrier'  => $slug,
			'tracking' => $tracking,
			'url'      => $slug && $tracking ? (string) $module::get_track_url( $slug, $tracking ) : '',
		];
	}

	public static function order_action( \WP_REST_Request $request ) {
		$order = self::load_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$do = (string) $request['do'];
		if ( 'note' === $do || 'unnote' === $do ) {
			return self::order_note( $order, $request );
		}
		// The screen may be older than the order: someone else, or a payment, may have moved it on.
		if ( $request['from'] !== $order->get_status() ) {
			return self::fail( 'changed', 409 );
		}
		if ( 'cancel' === $do ) {
			if ( ! self::can_cancel( $order ) ) {
				return self::fail( 'paid', 409 );
			}
			$order->update_status( 'cancelled', '', true );
			return self::order_detail( wc_get_order( $order->get_id() ) );
		}
		if ( 'part' === $do ) {
			return self::alone( $order->get_id(), static fn() => self::part( (int) $request['id'], $request ) );
		}
		if ( self::next_step( $order ) !== $do ) {
			return self::fail( 'changed', 409 );
		}
		if ( 'review' === $do ) {
			\Codela\Modules\Fraud\Module::clear( $order );
		} elseif ( 'confirm' === $do ) {
			// Same step as wp-admin: WooCommerce records the payment date and reduces stock on this change.
			$order->update_status( 'processing', '', true );
		} elseif ( 'finish' === $do ) {
			$order->update_status( 'completed', '', true );
		} elseif ( 'call' === $do ) {
			Pickup::call( $order );
		} else {
			$sent = self::ship( $order, sanitize_key( $request['carrier'] ), sanitize_text_field( $request['tracking'] ), (bool) $request['notify'] );
			if ( is_wp_error( $sent ) ) {
				return $sent;
			}
		}
		return self::order_detail( wc_get_order( $order->get_id() ) );
	}

	/** Some of it goes now; when that is all that is left, it is the order's ordinary shipment. */
	private static function part( int $id, \WP_REST_Request $request ) {
		$order = self::load_order( $id );
		if ( is_wp_error( $order ) || 'ship' !== self::next_step( $order ) || Geliver::of( $order ) ) {
			return is_wp_error( $order ) ? $order : self::fail( 'changed', 409 );
		}
		$carrier  = sanitize_key( $request['carrier'] );
		$tracking = sanitize_text_field( $request['tracking'] );
		$sent     = Parcels::send( $order, (array) $request['items'], $carrier, $tracking, (bool) $request['notify'], (int) $request['sent'] ) ?? self::ship( $order, $carrier, $tracking, (bool) $request['notify'] );
		return is_wp_error( $sent ) ? $sent : self::order_detail( wc_get_order( $id ) );
	}

	public static function ship( \WC_Order $order, string $carrier, string $tracking, bool $notify ) {
		$module = self::cargo_module();
		if ( $module && '' !== $tracking ) {
			if ( ! isset( $module::carriers()[ $carrier ] ) ) {
				return self::fail( 'carrier' );
			}
			if ( ! ( new $module( null ) )->update_tracking_info( $order->get_id(), $carrier, $tracking, $notify ) ) {
				return self::fail( 'failed', 500 );
			}
			$order = wc_get_order( $order->get_id() );
		}
		if ( ! in_array( $order->get_status(), [ 'shipped', 'kargoda', 'completed' ], true ) ) {
			$order->update_status( 'shipped', '', true );
		}
		return true;
	}

	/** The owner's own notes are ordinary private order notes with a mark, so wp-admin shows them too. */
	private static function order_note( \WC_Order $order, \WP_REST_Request $request ) {
		if ( 'unnote' === $request['do'] ) {
			$note = wc_get_order_note( (int) $request['note'] );
			$row  = get_comment( (int) $request['note'] );
			if ( ! $note || ! $row || (int) $row->comment_post_ID !== $order->get_id() || ! get_comment_meta( $note->id, '_codela_store_note', true ) ) {
				return self::fail( 'missing', 404 );
			}
			wc_delete_order_note( (int) $note->id );
			return self::order_detail( $order );
		}
		$text = trim( sanitize_textarea_field( $request['text'] ) );
		if ( '' === $text ) {
			return self::fail( 'empty' );
		}
		$id = $order->add_order_note( $text, 0, true );
		if ( ! $id ) {
			return self::fail( 'failed', 500 );
		}
		update_comment_meta( $id, '_codela_store_note', 1 );
		return self::order_detail( $order );
	}

	/* ----------------------------------------------------------- Products */

	public static function load_product( int $id ) {
		$product = wc_get_product( $id );
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) || in_array( $product->get_status(), [ 'trash', 'auto-draft' ], true ) ) {
			return self::fail( 'missing', 404 );
		}
		return wc_rest_check_post_permissions( 'product', 'edit', $id ) ? $product : self::fail( 'forbidden', 403 );
	}

	private static function low_limit( \WC_Product $product ): int {
		return (int) wc_get_low_stock_amount( $product );
	}

	/** Pieces on hand, or null when nobody counts this product. */
	private static function stock( \WC_Product $product ): ?int {
		if ( $product->is_type( 'variable' ) && ! $product->get_manage_stock() ) {
			$sum = null;
			foreach ( $product->get_children() as $child ) {
				$variation = wc_get_product( $child );
				if ( $variation && true === $variation->get_manage_stock() ) {
					$sum = (int) $sum + (int) $variation->get_stock_quantity();
				}
			}
			return $sum;
		}
		return $product->get_manage_stock() ? (int) $product->get_stock_quantity() : null;
	}

	/** Which sizes or colours are running out: the product's own total says nothing about them. */
	private static function short_variants( \WC_Product $product ): array {
		$short = [];
		if ( ! $product->is_type( 'variable' ) || $product->get_manage_stock() ) {
			return $short;
		}
		foreach ( $product->get_children() as $child ) {
			$variation = wc_get_product( $child );
			if ( $variation && true === $variation->get_manage_stock() && (int) $variation->get_stock_quantity() <= self::low_limit( $variation ) ) {
				$short[] = [ 'name' => self::text( wp_strip_all_tags( wc_get_formatted_variation( $variation, true, false ) ) ), 'left' => (int) $variation->get_stock_quantity() ];
			}
		}
		return $short;
	}

	public static function product_row( \WC_Product $product ): array {
		$variable = $product->is_type( 'variable' );
		$stock    = self::stock( $product );
		return [
			'id'      => $product->get_id(),
			'name'    => self::text( $product->get_name() ),
			'image'   => self::image( $product ),
			'price'   => '' === (string) $product->get_price() ? null : (float) $product->get_price(),
			'regular' => $variable ? (float) $product->get_variation_regular_price( 'min' ) : (float) $product->get_regular_price(),
			'upto'    => $variable ? (float) $product->get_variation_price( 'max' ) : null,
			'stock'   => $stock,
			'inStock' => $product->is_in_stock(),
			'low'     => null !== $stock && $stock > 0 && $stock <= self::low_limit( $product ),
			'visible' => 'publish' === $product->get_status(),
			'sample'  => (bool) $product->get_meta( '_codela_demo_key' ),
		];
	}

	public static function products( \WP_REST_Request $request ): array {
		$filter = (string) $request['filter'];
		$query  = [
			'status'   => 'draft' === $filter ? [ 'draft', 'pending', 'private' ] : ( in_array( $filter, [ 'low', 'out' ], true ) ? [ 'publish' ] : [ 'publish', 'draft', 'pending', 'private' ] ),
			'limit'    => self::PER_PAGE,
			'page'     => (int) $request['page'],
			'orderby'  => 'date',
			'order'    => 'DESC',
			'paginate' => true,
		];
		if ( 'out' === $filter ) {
			$query['stock_status'] = 'outofstock';
		} elseif ( 'low' === $filter ) {
			$query['include'] = self::low_ids() ?: [ 0 ];
		}
		$found = wc_get_products( $query );
		return [
			'rows' => array_map( [ self::class, 'product_row' ], $found->products ),
			'more' => $found->max_num_pages > (int) $request['page'],
		];
	}

	/** Published products at or under their own low-stock limit, sold-out ones included. */
	public static function low_ids(): array {
		global $wpdb;
		$limit = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's own lookup table; no API lists low stock with per-product limits.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT IF( p.post_type = 'product_variation', p.post_parent, p.ID )
			FROM {$wpdb->wc_product_meta_lookup} l
			INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id AND p.post_status = 'publish'
			INNER JOIN {$wpdb->posts} product ON product.ID = IF( p.post_type = 'product_variation', p.post_parent, p.ID ) AND product.post_status = 'publish' AND product.post_type = 'product'
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = l.product_id AND m.meta_key = '_low_stock_amount' AND m.meta_value <> ''
			WHERE l.stock_quantity IS NOT NULL AND l.stock_quantity <= COALESCE( CAST( m.meta_value AS SIGNED ), %d )
			LIMIT 500",
			$limit
		) ) );
	}

	public static function product( \WP_REST_Request $request ) {
		$product = self::load_product( (int) $request['id'] );
		return is_wp_error( $product ) ? $product : self::product_detail( $product );
	}

	public static function product_detail( \WC_Product $product ): array {
		$photos = [];
		foreach ( array_filter( array_merge( [ (int) $product->get_image_id() ], array_map( 'intval', $product->get_gallery_image_ids() ) ) ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'woocommerce_thumbnail' );
			if ( $url ) {
				$photos[] = [ 'id' => $id, 'url' => $url ];
			}
		}
		$variants = [];
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child ) {
				$variation = wc_get_product( $child );
				if ( ! $variation instanceof \WC_Product_Variation ) {
					continue;
				}
				$variants[] = [
					'id'      => $child,
					'name'    => self::text( wp_strip_all_tags( wc_get_formatted_variation( $variation, true, false ) ) ),
					'price'   => $variation->get_regular_price( 'edit' ),
					'sale'    => $variation->get_sale_price( 'edit' ),
					'stock'   => true === $variation->get_manage_stock() ? (int) $variation->get_stock_quantity() : null,
					'inStock' => $variation->is_in_stock(),
				];
			}
		}
		$terms       = get_the_terms( $product->get_id(), 'product_cat' );
		// WooCommerce's stand-in category means that nobody has chosen one yet.
		$terms       = is_array( $terms ) ? array_values( array_filter( $terms, static fn( $term ) => (int) get_option( 'default_product_cat' ) !== $term->term_id ) ) : [];
		$description = $product->get_short_description( 'edit' );
		return self::product_row( $product ) + [
			'type'        => $product->get_type(),
			'editable'    => $product->is_type( [ 'simple', 'variable' ] ),
			'description' => self::plain( $description ),
			// Text someone has formatted in WordPress is shown, never flattened by a save from here.
			'formatted'   => (bool) preg_match( '/<(?!\/?(p|br)\b)[a-z]/i', $description ),
			'priceInput'  => $product->get_regular_price( 'edit' ),
			'saleInput'   => $product->get_sale_price( 'edit' ),
			'photos'      => $photos,
			'variants'    => $variants,
			'options'     => StoreAppOptions::of( $product ),
			'categories'  => array_map( static fn( $term ) => [ 'id' => $term->term_id, 'name' => self::text( $term->name ) ], $terms ),
			'sku'         => $product->get_sku( 'edit' ),
			'barcode'     => method_exists( $product, 'get_global_unique_id' ) ? $product->get_global_unique_id( 'edit' ) : '',
			'weight'      => $product->get_weight( 'edit' ),
			'weightUnit'  => (string) get_option( 'woocommerce_weight_unit', 'kg' ),
			'shipped'     => ! $product->is_virtual(),
			'reviews'     => StoreAppReviews::of( $product->get_id() ),
			'waiting'     => Waiting::count( $product ),
			// What a piece costs the shop is nobody's business but the owner's; not sent unless it is asked for.
			'cost'        => Ledger::on() && ! StoreAppTeam::narrow() ? [ 'value' => wc_format_localized_price( (string) Ledger::cost( $product->get_id() ) ) ] : null,
		] + StoreAppGoods::of( $product ) + [
			'view'        => (string) $product->get_permalink(),
			'edit'        => StoreAppTeam::duty() ? '' : html_entity_decode( (string) get_edit_post_link( $product->get_id(), 'raw' ) ),
		];
	}

	private static function plain( string $html ): string {
		return trim( self::text( wp_strip_all_tags( preg_replace( [ '/<br\s*\/?>/i', '/<\/p>\s*/i' ], [ "\n", "\n\n" ], $html ) ) ) );
	}

	/** Regular and sale price together, or an error code. */
	private static function price_pair( string $regular, string $sale ) {
		// The same reading as the wp-admin form, so one price never means two things.
		$regular = StorePanel::parse_price( $regular );
		$sale    = StorePanel::parse_price( $sale );
		if ( null === $regular || null === $sale ) {
			return self::fail( 'price' );
		}
		if ( '' !== $sale && ( '' === $regular || (float) $sale >= (float) $regular ) ) {
			return self::fail( 'sale' );
		}
		return [ $regular, $sale ];
	}

	public static function set_stock( \WC_Product $product, string $value ) {
		$value = trim( $value );
		if ( '' === $value ) {
			$product->set_manage_stock( false );
			$product->set_stock_status( 'instock' );
			return true;
		}
		if ( ! preg_match( '/^\d{1,8}$/', $value ) ) {
			return self::fail( 'stock' );
		}
		$product->set_manage_stock( true );
		$product->set_stock_quantity( (int) $value );
		return true;
	}

	public static function product_create( \WP_REST_Request $request ) {
		$product = new \WC_Product_Simple();
		$product->set_status( 'draft' );
		if ( '' === trim( (string) $request['name'] ) ) {
			return self::fail( 'name' );
		}
		return self::save_product( $product, $request, true );
	}

	public static function product_update( \WP_REST_Request $request ) {
		$product = self::load_product( (int) $request['id'] );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		if ( ! $product->is_type( [ 'simple', 'variable' ] ) ) {
			return self::fail( 'type', 409 );
		}
		return self::save_product( $product, $request );
	}

	/** Only the fields that were sent change. Everything is checked before anything is saved. */
	private static function save_product( \WC_Product $product, \WP_REST_Request $request, bool $new = false ) {
		$sent     = static fn( string $key ): bool => null !== $request[ $key ];
		$variable = $product->is_type( 'variable' );
		if ( $sent( 'name' ) ) {
			$name = trim( sanitize_text_field( $request['name'] ) );
			if ( '' === $name ) {
				return self::fail( 'name' );
			}
			$product->set_name( $name );
		}
		if ( $sent( 'description' ) ) {
			$product->set_short_description( wp_kses_post( sanitize_textarea_field( $request['description'] ) ) );
		}
		if ( ! $variable && ( $sent( 'price' ) || $sent( 'sale' ) ) ) {
			$pair = self::price_pair( (string) ( $request['price'] ?? wc_format_localized_price( $product->get_regular_price( 'edit' ) ) ), (string) ( $request['sale'] ?? wc_format_localized_price( $product->get_sale_price( 'edit' ) ) ) );
			if ( is_wp_error( $pair ) ) {
				return $pair;
			}
			$product->set_regular_price( $pair[0] );
			$product->set_sale_price( $pair[1] );
		}
		if ( ! $variable && $sent( 'stock' ) ) {
			$stock = self::set_stock( $product, (string) $request['stock'] );
			if ( is_wp_error( $stock ) ) {
				return $stock;
			}
		}
		if ( $sent( 'sku' ) || $sent( 'barcode' ) ) {
			try {
				if ( $sent( 'sku' ) ) {
					$product->set_sku( wc_clean( $request['sku'] ) );
				}
				if ( $sent( 'barcode' ) && method_exists( $product, 'set_global_unique_id' ) ) {
					$product->set_global_unique_id( preg_replace( '/\D/', '', $request['barcode'] ) );
				}
			} catch ( \WC_Data_Exception $error ) {
				return self::fail( 'code', 409 );
			}
		}
		if ( $sent( 'weight' ) ) {
			$weight = str_replace( ',', '.', trim( (string) $request['weight'] ) );
			if ( ! preg_match( '/^(\d{1,5}(\.\d{1,3})?)?$/', $weight ) ) {
				return self::fail( 'weight' );
			}
			$product->set_weight( $weight );
		}
		$cost = $sent( 'cost' ) && Ledger::on() && ! StoreAppTeam::narrow() ? (string) $request['cost'] : null;
		if ( null !== $cost && null === StorePanel::parse_price( $cost ) ) {
			return self::fail( 'price' );
		}
		if ( $sent( 'photos' ) ) {
			$photos = array_values( array_unique( array_filter( array_map( 'absint', (array) $request['photos'] ), 'wp_attachment_is_image' ) ) );
			$product->set_image_id( $photos[0] ?? 0 );
			$product->set_gallery_image_ids( array_slice( $photos, 1 ) );
		}
		$variations = $sent( 'variants' ) && $variable ? self::checked_variants( $product, (array) $request['variants'] ) : [];
		if ( is_wp_error( $variations ) ) {
			return $variations;
		}
		if ( $sent( 'visible' ) && $request['visible'] ) {
			if ( ! current_user_can( 'publish_products' ) ) {
				return self::fail( 'forbidden', 403 );
			}
			if ( '' === (string) ( $variable ? $product->get_price() : $product->get_regular_price( 'edit' ) ) ) {
				return self::fail( 'noprice', 409 );
			}
			if ( $product->is_downloadable() && ! $variable && ! $product->get_downloads() ) {
				return self::fail( 'nofile', 409 );
			}
		}
		if ( $sent( 'visible' ) ) {
			$product->set_status( $request['visible'] ? 'publish' : 'draft' );
		}
		// The category comes last: a new one is created only when the rest of the form is sound.
		$category = self::requested_category( $request );
		if ( is_wp_error( $category ) ) {
			return $category;
		}
		if ( null !== $category ) {
			$product->set_category_ids( $category ? [ $category ] : [] );
		}
		foreach ( $variations as $variation ) {
			$variation->save();
		}
		$id = $product->save();
		if ( null !== $cost ) {
			Ledger::set_cost( $id, $cost );
		}
		if ( ! $id ) {
			return self::fail( 'failed', 500 );
		}
		if ( $variations ) {
			\WC_Product_Variable::sync( $id );
		}
		$response = rest_ensure_response( self::product_detail( wc_get_product( $id ) ) );
		if ( $new ) {
			$response->set_status( 201 );
		}
		return $response;
	}

	private static function requested_category( \WP_REST_Request $request ) {
		$name = null === $request['newCategory'] ? '' : trim( sanitize_text_field( $request['newCategory'] ) );
		if ( '' !== $name ) {
			$found = term_exists( $name, 'product_cat' );
			if ( ! $found ) {
				if ( ! current_user_can( 'manage_product_terms' ) ) {
					return self::fail( 'forbidden', 403 );
				}
				$found = wp_insert_term( $name, 'product_cat' );
			}
			return is_wp_error( $found ) ? self::fail( 'category' ) : (int) $found['term_id'];
		}
		if ( null === $request['category'] ) {
			return null;
		}
		$id = (int) $request['category'];
		return ! $id || term_exists( $id, 'product_cat' ) ? $id : self::fail( 'category' );
	}

	/** Variations of this product only, each checked before the first one is saved. */
	private static function checked_variants( \WC_Product $product, array $input ) {
		$children = array_map( 'intval', $product->get_children() );
		$changed  = [];
		foreach ( $input as $id => $values ) {
			$variation = in_array( (int) $id, $children, true ) ? wc_get_product( (int) $id ) : null;
			if ( ! $variation instanceof \WC_Product_Variation || ! is_array( $values ) ) {
				return self::fail( 'missing', 404 );
			}
			if ( isset( $values['price'] ) || isset( $values['sale'] ) ) {
				$pair = self::price_pair( (string) ( $values['price'] ?? wc_format_localized_price( $variation->get_regular_price( 'edit' ) ) ), (string) ( $values['sale'] ?? wc_format_localized_price( $variation->get_sale_price( 'edit' ) ) ) );
				if ( is_wp_error( $pair ) ) {
					return $pair;
				}
				$variation->set_regular_price( $pair[0] );
				$variation->set_sale_price( $pair[1] );
			}
			if ( isset( $values['stock'] ) ) {
				$stock = self::set_stock( $variation, (string) $values['stock'] );
				if ( is_wp_error( $stock ) ) {
					return $stock;
				}
			}
			$changed[] = $variation;
		}
		return $changed;
	}

	public static function categories(): array {
		$terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name', 'number' => 300 ] );
		if ( is_wp_error( $terms ) ) {
			return [ 'rows' => [] ];
		}
		$default = (int) get_option( 'default_product_cat' );
		$rows    = [];
		foreach ( $terms as $term ) {
			if ( $term->term_id !== $default ) {
				$rows[] = [ 'id' => $term->term_id, 'name' => self::text( $term->name ) ];
			}
		}
		return [ 'rows' => $rows ];
	}

	public static function photo( \WP_REST_Request $request ) {
		$file = $request->get_file_params()['photo'] ?? null;
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ?? '' ) ) {
			return self::fail( 'photo' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_handle_sideload( [ 'name' => sanitize_file_name( (string) $file['name'] ), 'tmp_name' => $file['tmp_name'] ], 0, null, [
			'test_form' => false,
			'mimes'     => [ 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ],
		] );
		if ( is_wp_error( $id ) ) {
			return self::fail( 'photo' );
		}
		return [ 'id' => $id, 'url' => (string) wp_get_attachment_image_url( $id, 'woocommerce_thumbnail' ) ];
	}

	/* --------------------------------------------------------------- Home */

	public static function flush_day(): void {
		delete_transient( self::DAY_CACHE );
		StoreAppReports::flush();
		StoreAppNotices::flush();
	}

	/** Today and yesterday, order by order: the chart is drawn from the same numbers as the total. */
	private static function day(): array {
		$today  = new \DateTimeImmutable( 'today', wp_timezone() );
		$cached = get_transient( self::DAY_CACHE );
		if ( is_array( $cached ) && ( $cached['date'] ?? '' ) === $today->format( 'Y-m-d' ) ) {
			return $cached;
		}
		$yesterday = $today->modify( '-1 day' );
		$orders    = wc_get_orders( [
			'type'         => 'shop_order',
			'status'       => self::listed_statuses(),
			'date_created' => '>=' . $yesterday->getTimestamp(),
			'limit'        => 2000,
			'orderby'      => 'date',
			'order'        => 'ASC',
		] );
		$data      = [ 'date' => $today->format( 'Y-m-d' ), 'count' => 0, 'today' => [], 'yesterday' => [] ];
		$live      = self::live_statuses();
		$paid      = self::paid_statuses();
		foreach ( $orders as $order ) {
			if ( ! $order->get_date_created() ) {
				continue;
			}
			$at     = $order->get_date_created()->getTimestamp();
			$is_now = $at >= $today->getTimestamp();
			if ( $is_now && in_array( $order->get_status(), $live, true ) ) {
				++$data['count'];
			}
			if ( ! in_array( $order->get_status(), $paid, true ) ) {
				continue;
			}
			$value = (float) $order->get_total() - (float) $order->get_total_refunded();
			$hour  = round( ( $at - ( $is_now ? $today : $yesterday )->getTimestamp() ) / HOUR_IN_SECONDS, 3 );
			$data[ $is_now ? 'today' : 'yesterday' ][] = $is_now ? [ $hour, $value, self::buyer( $order ) ] : [ $hour, $value ];
		}
		set_transient( self::DAY_CACHE, $data, 5 * MINUTE_IN_SECONDS );
		return $data;
	}

	/** Today's and yesterday's sales hour by hour, and what time it is now. */
	public static function hours(): array {
		$day = self::day();
		return [
			'today'     => $day['today'],
			'yesterday' => $day['yesterday'],
			'now'       => round( ( time() - ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp() ) / HOUR_IN_SECONDS, 3 ),
		];
	}

	/** How many products there are and how many of them customers can see: the first day's one step depends on it. */
	private static function shelf(): array {
		$count = (array) wp_count_posts( 'product' );
		$sum   = static fn( array $statuses ): int => (int) array_sum( array_map( static fn( $status ) => (int) ( $count[ $status ] ?? 0 ), $statuses ) );
		return [ 'all' => $sum( [ 'publish', 'draft', 'pending', 'private', 'future' ] ), 'live' => $sum( [ 'publish' ] ) ];
	}

	/** A store that opened with sample products has none of its own yet: what it looks like is then worth more than an empty day. */
	private static function newborn( int $orders ): array {
		$count   = static fn( array $more ): int => (int) ( new \WP_Query( $more + [ 'post_type' => 'product', 'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future' ], 'posts_per_page' => 1, 'fields' => 'ids' ] ) )->found_posts;
		$samples = $orders ? 0 : $count( [ 'meta_key' => '_codela_demo_key' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only until the first order.
		return $samples && $samples === $count( [] ) ? [ 'cover' => StoreAppSettings::cover() ] : [];
	}

	/** The presence of a key permits the filter even when its list is empty. */
	private const QUEUES = [
		'quote' => 'quote-pdf', 'kalan' => 'notifications',
		'wire' => 'eft-notify', 'review' => 'fraud', 'late' => 'delay-monitor',
		'wait' => 'payment-reminder', 'open' => 'cart-recovery', 'low' => 'stock-alert', 'hold' => 'review-request',
	];

	private static function available( string $filter ): bool {
		$duty = StoreAppTeam::narrow();
		if ( $duty && ! ( 'late' === $filter && 'cargo' === $duty ) ) {
			return false;
		}
		return codela_is_module_active( self::QUEUES[ $filter ] ) && ! StoreAppTune::paused( self::QUEUES[ $filter ] ) && match ( $filter ) {
			'quote', 'kalan' => ! StoreAppTeam::duty() && StoreAppOutbox::on( self::QUEUES[ $filter ] ),
			'hold' => StoreAppReviews::on(),
			'low'  => current_user_can( 'edit_products' ),
			default => current_user_can( 'edit_shop_orders' ),
		};
	}

	private static function order_ids( string $filter ): array {
		return match ( $filter ) {
			'wire'   => array_column( StoreAppNotices::sent( PHP_INT_MAX ), 'id' ),
			'review' => self::doubtful( [ 'pending', 'on-hold', 'processing' ] ),
			'late'   => class_exists( \Codela\Modules\DelayMonitor\Module::class ) ? ( new \Codela\Modules\DelayMonitor\Module( null ) )->late_ids() : [],
		};
	}

	private static function queues(): array {
		$counts = [];
		foreach ( array_keys( self::QUEUES ) as $filter ) {
			if ( self::available( $filter ) ) {
				$counts[ $filter ] = match ( $filter ) {
					'wait' => array_sum( array_map( 'wc_orders_count', self::ORDER_FILTERS['wait'] ) ),
					'open' => StoreAppCarts::waiting(),
					'quote' => StoreAppOutbox::waiting(),
					'kalan' => StoreAppOutbox::failed(),
					'low'  => count( self::low_ids() ),
					'hold' => StoreAppReviews::waiting(),
					default => count( self::order_ids( $filter ) ),
				};
			}
		}
		return $counts;
	}

	/** The numbers beside the menu, asked again after every change. A helper sees those of the duty. */
	public static function counts(): array {
		if ( StoreApp::service() ) {
			return [ 'queues' => [], 'missingCount' => 0, 'ready' => 0, 'waiting' => 0, 'asked' => StoreAppRequests::waiting(), 'fresh' => StoreAppTeam::narrow() ? 0 : StoreAppNotices::fresh() ];
		}
		$narrow = StoreAppTeam::narrow();
		return [
			'queues'  => self::queues(),
			'missingCount' => count( StoreAppSettings::missing() ),
			'ready'   => 'products' === $narrow ? 0 : (int) wc_orders_count( 'processing' ),
			'waiting' => in_array( $narrow, [ '', 'support' ], true ) ? StoreAppPeople::waiting() : 0,
			'fresh'   => $narrow ? 0 : StoreAppNotices::fresh(),
		];
	}

	public static function home(): array {
		if ( StoreApp::service() ) {
			return StoreAppRequests::home() + self::counts();
		}
		$day  = self::day();
		$jobs = [];
		// What only the owner can say yes or no to stands on its own; the lines below do not repeat it.
		$asks  = array_slice( array_merge( StoreAppPeople::claims( 2 ), StoreAppNotices::sent( 2 ) ), 0, 2 );
		$shown = static fn( bool $orders ): array => array_column( array_filter( $asks, static fn( $ask ) => $orders === ( 'transfer' === $ask['kind'] ) ), 'id' );
		$ids   = static fn( array $statuses, array $extra = [] ): array => wc_get_orders( $extra + [ 'type' => 'shop_order', 'status' => $statuses, 'limit' => 3, 'return' => 'ids', 'paginate' => true, 'orderby' => 'date', 'order' => 'ASC' ] )->orders;
		$stopped = StoreAppTeam::narrow() ? [] : self::doubtful( [ 'pending', 'on-hold', 'processing' ] );
		if ( $stopped ) {
			$order  = wc_get_order( $stopped[0] );
			$jobs[] = [ 'kind' => 'guard', 'count' => count( $stopped ), 'id' => $stopped[0], 'number' => $order->get_order_number(), 'name' => self::buyer( $order ) ];
		}
		foreach ( [ 'ready' => 'processing', 'wait' => 'on-hold' ] as $kind => $status ) {
			$skip  = array_values( array_unique( array_merge( 'wait' === $kind ? $shown( true ) : [], $stopped ? self::doubtful( [ $status ] ) : [] ) ) );
			$count = (int) wc_orders_count( $status ) - count( $skip );
			if ( $count > 0 ) {
				$jobs[] = [ 'kind' => $kind, 'count' => $count, 'orders' => array_map( static fn( $id ) => wc_get_order( $id )->get_order_number(), $ids( [ $status ], $skip ? [ 'exclude' => $skip ] : [] ) ) ];
			}
		}
		$reply = StoreAppPeople::job( $shown( false ) );
		if ( $reply ) {
			$jobs[] = $reply;
		}
		$new = StoreAppReviews::waiting();
		if ( $new ) {
			$jobs[] = [ 'kind' => 'review', 'count' => $new ];
		}
		$low = self::low_ids();
		if ( $low ) {
			foreach ( wc_get_products( [ 'include' => $low, 'status' => 'publish', 'limit' => 5, 'orderby' => 'date' ] ) as $product ) {
				$short  = self::short_variants( $product );
				$jobs[] = [ 'kind' => 'stock', 'product' => $product->get_id(), 'name' => self::text( $product->get_name() ), 'left' => (int) self::stock( $product ), 'options' => $short, 'count' => count( $low ) ];
			}
		}
		if ( ! StoreAppTeam::duty() && Etbis::due() ) {
			$jobs[] = [ 'kind' => 'etbis' ];
		}
		$orders = (int) array_sum( array_map( 'wc_orders_count', array_intersect( [ 'processing', 'on-hold', 'completed', 'shipped', Pickup::STATUS ], self::live_statuses() ) ) );
		/** Whoever runs the store for its owner may add what its own part of the page needs. */
		return (array) apply_filters( 'codela_store_app_home', self::hours() + self::newborn( $orders ) + [
			'count'     => $day['count'],
			'orders'    => $orders,
			'products'  => self::shelf(),
			'asks'      => $asks,
			'jobs'      => $jobs,
			'did'       => StoreAppTeam::narrow() ? 0 : StoreAppJobs::today(),
		] + self::counts() );
	}
}
