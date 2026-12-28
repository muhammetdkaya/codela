<?php
/**
 * Kampanyalar in the store app: coupon codes.
 *
 * A coupon is WooCommerce's own record and WooCommerce works out the discount.
 * The app writes only the fields it shows; restrictions made in wp-admin stay.
 */

namespace Codela\Includes;

use Codela\Modules\BasketRules\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppCoupons {

	private const PER_PAGE = 20;
	/** Marks a coupon whose promise is free delivery, so only those open the store's free delivery early. */
	private const SHIP     = '_codela_free_delivery';

	public static function boot(): void {
		add_filter( 'woocommerce_shipping_free_shipping_is_available', [ self::class, 'free_delivery' ], 10, 3 );
		add_filter( 'woocommerce_coupon_code', [ self::class, 'typed_code' ], 20 );
	}

	public static function register(): void {
		$id     = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$fields = [
			'code'     => [ 'type' => 'string', 'maxLength' => 60 ],
			'kind'     => [ 'type' => 'string', 'enum' => [ 'percent', 'amount', 'ship' ] ],
			'value'    => [ 'type' => 'string', 'maxLength' => 20 ],
			'min'      => [ 'type' => 'string', 'maxLength' => 20 ],
			'limit'    => [ 'type' => 'string', 'maxLength' => 9 ],
			'last'     => [ 'type' => 'string', 'maxLength' => 10 ],
			'category' => [ 'type' => 'integer' ],
			'once'     => [ 'type' => 'boolean' ],
			'alone'    => [ 'type' => 'boolean' ],
			'on'       => [ 'type' => 'boolean' ],
		];
		StoreAppApi::route( 'coupons', 'GET', 'listing', 'edit_shop_coupons', [ 'page' => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ] ], self::class );
		StoreAppApi::route( 'coupons', 'POST', 'create', 'publish_shop_coupons', $fields, self::class );
		StoreAppApi::route( 'coupons/new', 'GET', 'fresh', 'publish_shop_coupons', [], self::class );
		StoreAppApi::route( 'coupons/(?P<id>\d+)', 'GET', 'one', 'edit_shop_coupons', $id, self::class );
		StoreAppApi::route( 'coupons/(?P<id>\d+)', 'POST', 'update', 'publish_shop_coupons', $id + $fields, self::class );
		StoreAppApi::route( 'coupons/(?P<id>\d+)/remove', 'POST', 'remove', 'delete_shop_coupons', $id, self::class );
	}

	/* ------------------------------------------------------------ In the shop */

	/** Free delivery that waits for an amount opens for a coupon that promises it. */
	public static function free_delivery( $available, $package, $method ) {
		if ( $available || 'min_amount' !== ( $method->requires ?? '' ) || ! StoreApp::enabled() || ! WC()->cart ) {
			return $available;
		}
		foreach ( WC()->cart->get_coupons() as $coupon ) {
			if ( $coupon->get_free_shipping() && 'yes' === $coupon->get_meta( self::SHIP ) && $coupon->is_valid() ) {
				return true;
			}
		}
		return $available;
	}

	/** "ılkbahar" and "İLKBAHAR" typed on a Turkish keyboard find the coupon ILKBAHAR. */
	public static function typed_code( $code ) {
		if ( ! is_string( $code ) || ! preg_match( '/[ıİşŞğĞüÜöÖçÇ\x{0307}]/u', $code ) || ! StoreApp::enabled() ) {
			return $code;
		}
		$plain = self::plain( $code );
		return '' !== $plain && ! self::find( $code ) && self::find( $plain, [ 'publish' ] ) ? wc_strtolower( $plain ) : $code;
	}

	private static function plain( string $code ): string {
		return strtoupper( (string) preg_replace( '/\s+/', '', remove_accents( str_replace( "\u{0307}", '', $code ) ) ) );
	}

	/** Looks past WooCommerce's own lookup, which knows only the coupons that are on. */
	public static function find( string $code, array $statuses = [ 'publish', 'draft', 'pending', 'private', 'future' ], int $except = 0 ): int {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- One indexed look for a code in use; $marks holds placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_title = %s AND ID <> %d AND post_status IN ( $marks ) LIMIT 1", [ $code, $except, ...$statuses ] ) );
	}

	/* ------------------------------------------------------------ Reading */

	/** Whether a coupon can give free delivery: the store has it, but not for every order. */
	private static function delivers(): bool {
		$zone = \WC_Shipping_Zones::get_zone_matching_package( [ 'destination' => [ 'country' => 'TR', 'state' => 'TR34', 'postcode' => '34000', 'city' => '' ] ] );
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( 'free_shipping' === $method->id && in_array( $method->requires, [ 'min_amount', 'either', 'coupon' ], true ) ) {
				return true;
			}
		}
		return false;
	}

	private static function kind( \WC_Coupon $coupon ): string {
		if ( $coupon->get_free_shipping() && (float) $coupon->get_amount() <= 0 ) {
			return 'ship';
		}
		return [ 'percent' => 'percent', 'fixed_cart' => 'amount' ][ $coupon->get_discount_type() ] ?? 'other';
	}

	private static function state( \WC_Coupon $coupon ): string {
		if ( 'publish' !== $coupon->get_status() ) {
			return 'off';
		}
		if ( $coupon->get_date_expires() && time() > $coupon->get_date_expires()->getTimestamp() ) {
			return 'ended';
		}
		if ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
			return 'spent';
		}
		return 'ship' === self::kind( $coupon ) && ! self::delivers() ? 'stuck' : 'on';
	}

	/** More than one category, chosen products or exceptions: the app keeps them, it does not draw them. */
	private static function special( \WC_Coupon $coupon ): bool {
		return count( $coupon->get_product_categories() ) > 1 || $coupon->get_product_ids() || $coupon->get_excluded_product_ids() || $coupon->get_excluded_product_categories();
	}

	/** The last day it works: WooCommerce ends a date from wp-admin at its first minute. */
	private static function last( \WC_Coupon $coupon ): string {
		$end = $coupon->get_date_expires();
		return $end ? wp_date( 'Y-m-d', $end->getTimestamp() - 1 ) : '';
	}

	private static function row( \WC_Coupon $coupon ): array {
		return [
			'id'    => $coupon->get_id(),
			'code'  => StoreAppApi::text( $coupon->get_code() ),
			'kind'  => self::kind( $coupon ),
			'value' => (float) $coupon->get_amount(),
			'min'   => (float) $coupon->get_minimum_amount(),
			'last'  => self::last( $coupon ),
			'used'  => $coupon->get_usage_count(),
			'state' => self::state( $coupon ),
		];
	}

	private static function detail( \WC_Coupon $coupon ): array {
		$special = self::special( $coupon );
		$number  = static fn( $value ): string => (float) $value > 0 ? wc_format_localized_price( (string) (float) $value ) : '';
		return self::row( $coupon ) + [
			'editable'   => 'other' !== self::kind( $coupon ),
			'edit'       => html_entity_decode( (string) get_edit_post_link( $coupon->get_id() ) ),
			'input'      => [
				'value' => $number( $coupon->get_amount() ),
				'min'   => $number( $coupon->get_minimum_amount() ),
				'limit' => $coupon->get_usage_limit() ? (string) $coupon->get_usage_limit() : '',
			],
			'category'   => $special ? -1 : (int) ( $coupon->get_product_categories()[0] ?? 0 ),
			'special'    => $special,
			'once'       => 1 === (int) $coupon->get_usage_limit_per_user(),
			'alone'      => $coupon->get_individual_use(),
		] + self::choices();
	}

	private static function choices(): array {
		return [ 'today' => wp_date( 'Y-m-d' ), 'delivers' => self::delivers(), 'categories' => StoreAppApi::categories()['rows'] ];
	}

	public static function fresh(): array {
		return [ 'id' => 0, 'code' => '', 'kind' => 'percent', 'last' => '', 'input' => [ 'value' => '', 'min' => '', 'limit' => '' ], 'category' => 0, 'special' => false, 'once' => false, 'alone' => true, 'editable' => true ] + self::choices();
	}

	public static function listing( \WP_REST_Request $request ): array {
		global $wpdb;
		$page = (int) $request['page'];
		// The codes that cart reminders make for one buyer each are not campaigns of the owner.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WP_Query cannot leave out titles by pattern.
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_status IN ( 'publish', 'draft' ) AND post_title NOT REGEXP '^cr-[0-9a-f]{8}$' ORDER BY post_date DESC, ID DESC LIMIT %d OFFSET %d", self::PER_PAGE + 1, ( $page - 1 ) * self::PER_PAGE ) );
		return [
			'rows' => array_map( static fn( $id ) => self::row( new \WC_Coupon( (int) $id ) ), array_slice( $ids, 0, self::PER_PAGE ) ),
			'page' => $page,
			'rules' => Rules::on() || StoreAppModules::offered( 'basket-rules' ) ? StoreAppRules::working() : null,
			'more' => count( $ids ) > self::PER_PAGE,
		];
	}

	private static function open( int $id, string $for = 'edit' ) {
		if ( 'shop_coupon' !== get_post_type( $id ) || ! in_array( get_post_status( $id ), [ 'publish', 'draft' ], true ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		return wc_rest_check_post_permissions( 'shop_coupon', $for, $id ) ? new \WC_Coupon( $id ) : StoreAppApi::fail( 'forbidden', 403 );
	}

	public static function one( \WP_REST_Request $request ) {
		$coupon = self::open( (int) $request['id'] );
		return is_wp_error( $coupon ) ? $coupon : self::detail( $coupon );
	}

	/* ------------------------------------------------------------ Writing */

	/** Puts the sent fields on the coupon, or says which one is wrong. Nothing is saved here. */
	private static function fill( \WC_Coupon $coupon, \WP_REST_Request $request ): ?\WP_Error {
		$sent = static fn( string $name ): bool => null !== $request[ $name ];
		if ( $sent( 'code' ) ) {
			$raw  = trim( (string) $request['code'] );
			$code = self::plain( $raw );
			if ( ! $coupon->get_id() || wc_strtolower( $raw ) !== wc_strtolower( StoreAppApi::text( $coupon->get_code() ) ) ) {
				if ( ! preg_match( '/^[A-Z0-9_-]{3,30}$/', $code ) ) {
					return StoreAppApi::fail( 'couponcode' );
				}
				if ( self::find( $code, [ 'publish', 'draft', 'pending', 'private', 'future' ], $coupon->get_id() ) ) {
					return StoreAppApi::fail( 'taken', 409 );
				}
				$coupon->set_code( $code );
			}
		}
		if ( $sent( 'kind' ) ) {
			$kind = (string) $request['kind'];
			if ( 'ship' === $kind ) {
				if ( 'ship' !== self::kind( $coupon ) && ! self::delivers() ) {
					return StoreAppApi::fail( 'nodelivery', 409 );
				}
				$coupon->set_discount_type( 'fixed_cart' );
				$coupon->set_amount( 0 );
				$coupon->set_free_shipping( true );
				$coupon->update_meta_data( self::SHIP, 'yes' );
			} else {
				$value = StorePanel::parse_price( (string) $request['value'] );
				if ( ! is_string( $value ) || (float) $value <= 0 || 'percent' === $kind && (float) $value > 100 ) {
					return StoreAppApi::fail( 'percent' === $kind ? 'percent' : 'amount' );
				}
				// Only a coupon that was nothing but free delivery loses it; one made in wp-admin may give both.
				if ( 'ship' === self::kind( $coupon ) ) {
					$coupon->set_free_shipping( false );
					$coupon->delete_meta_data( self::SHIP );
				}
				$coupon->set_discount_type( 'percent' === $kind ? 'percent' : 'fixed_cart' );
				$coupon->set_amount( $value );
			}
		}
		if ( $sent( 'min' ) ) {
			$min = StorePanel::parse_price( (string) $request['min'] );
			if ( null === $min ) {
				return StoreAppApi::fail( 'price' );
			}
			$coupon->set_minimum_amount( (float) $min > 0 ? $min : '' );
		}
		if ( $sent( 'limit' ) ) {
			$limit = trim( (string) $request['limit'] );
			if ( '' !== $limit && ! ctype_digit( $limit ) ) {
				return StoreAppApi::fail( 'stock' );
			}
			$coupon->set_usage_limit( (int) $limit );
		}
		if ( $sent( 'last' ) && (string) $request['last'] !== self::last( $coupon ) ) {
			$last = (string) $request['last'];
			$day  = '' === $last ? null : \DateTimeImmutable::createFromFormat( '!Y-m-d', $last, wp_timezone() );
			if ( false === $day || $day && ( $day->format( 'Y-m-d' ) !== $last || $last < wp_date( 'Y-m-d' ) ) ) {
				return StoreAppApi::fail( 'last' );
			}
			// The day itself counts: it ends with the next midnight.
			$coupon->set_date_expires( $day ? $day->modify( '+1 day' )->getTimestamp() : null );
		}
		if ( $sent( 'category' ) && -1 !== (int) $request['category'] ) {
			$category = (int) $request['category'];
			if ( $category && ! term_exists( $category, 'product_cat' ) ) {
				return StoreAppApi::fail( 'category' );
			}
			if ( self::special( $coupon ) ) {
				$coupon->set_product_ids( [] );
				$coupon->set_excluded_product_ids( [] );
				$coupon->set_excluded_product_categories( [] );
			}
			$coupon->set_product_categories( $category ? [ $category ] : [] );
		}
		if ( $sent( 'once' ) && (bool) $request['once'] !== ( 1 === (int) $coupon->get_usage_limit_per_user() ) ) {
			$coupon->set_usage_limit_per_user( $request['once'] ? 1 : 0 );
		}
		if ( $sent( 'alone' ) ) {
			$coupon->set_individual_use( (bool) $request['alone'] );
		}
		if ( $sent( 'on' ) ) {
			$coupon->set_status( $request['on'] ? 'publish' : 'draft' );
		}
		return null;
	}

	private static function save( \WC_Coupon $coupon ): \WC_Coupon {
		$status = (string) $coupon->get_status();
		$coupon->save();
		// WooCommerce 9.0 keeps the old status without a word: a coupon switched off would go on giving its discount.
		if ( get_post_status( $coupon->get_id() ) !== $status ) {
			wp_update_post( [ 'ID' => $coupon->get_id(), 'post_status' => $status ] );
		}
		self::forget();
		// A coupon that is on needs the box where its code is typed.
		if ( 'publish' === $status && ! wc_coupons_enabled() ) {
			update_option( 'woocommerce_enable_coupons', 'yes' );
		}
		return new \WC_Coupon( $coupon->get_id() );
	}

	/** WooCommerce remembers which code leads to which coupon; a code that was switched off or renamed must not stay there. */
	private static function forget(): void {
		\WC_Cache_Helper::invalidate_cache_group( 'coupons' );
	}

	public static function create( \WP_REST_Request $request ) {
		foreach ( [ 'code', 'kind' ] as $name ) {
			$request[ $name ] = (string) $request[ $name ];
		}
		$coupon = new \WC_Coupon();
		$coupon->set_status( 'publish' );
		$wrong = self::fill( $coupon, $request );
		return $wrong ?? new \WP_REST_Response( self::detail( self::save( $coupon ) ), 201 );
	}

	public static function update( \WP_REST_Request $request ) {
		$coupon = self::open( (int) $request['id'] );
		if ( is_wp_error( $coupon ) ) {
			return $coupon;
		}
		if ( 'other' === self::kind( $coupon ) && array_diff( array_keys( $request->get_json_params() ?: $request->get_body_params() ), [ 'on' ] ) ) {
			return StoreAppApi::fail( 'type', 409 );
		}
		return self::fill( $coupon, $request ) ?? self::detail( self::save( $coupon ) );
	}

	/** Only a code nobody has used goes away; the others are on past orders and can be switched off. */
	public static function remove( \WP_REST_Request $request ) {
		$coupon = self::open( (int) $request['id'], 'delete' );
		if ( is_wp_error( $coupon ) ) {
			return $coupon;
		}
		if ( $coupon->get_usage_count() > 0 ) {
			return StoreAppApi::fail( 'used', 409 );
		}
		$removed = (bool) wp_trash_post( $coupon->get_id() );
		self::forget();
		return [ 'removed' => $removed ];
	}
}
