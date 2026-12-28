<?php
/**
 * Kampanyalar › Sepet kuralları in the store app: offers that apply without a code (modules/growth/basket-rules).
 */

namespace Codela\Includes;

use Codela\Modules\BasketRules\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppRules {

	private const FRESH = [ 'id' => 0, 'kind' => 'items', 'every' => 3, 'off' => 100.0, 'min' => 0.0, 'by' => 'percent', 'value' => 0.0, 'category' => 0, 'sale' => true, 'last' => '', 'on' => true ];

	public static function register(): void {
		$id     = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$fields = [
			'kind'     => [ 'type' => 'string', 'enum' => [ 'items', 'over' ] ],
			'every'    => [ 'type' => 'string', 'maxLength' => 4 ],
			'off'      => [ 'type' => 'string', 'maxLength' => 10 ],
			'min'      => [ 'type' => 'string', 'maxLength' => 20 ],
			'by'       => [ 'type' => 'string', 'enum' => [ 'percent', 'amount' ] ],
			'value'    => [ 'type' => 'string', 'maxLength' => 20 ],
			'category' => [ 'type' => 'integer', 'minimum' => 0 ],
			'sale'     => [ 'type' => 'boolean' ],
			'last'     => [ 'type' => 'string', 'maxLength' => 10 ],
			'on'       => [ 'type' => 'boolean' ],
		];
		StoreAppApi::route( 'rules', 'GET', 'listing', 'edit_shop_coupons', [], self::class );
		StoreAppApi::route( 'rules', 'POST', 'create', 'publish_shop_coupons', $fields, self::class );
		StoreAppApi::route( 'rules/new', 'GET', 'fresh', 'publish_shop_coupons', [], self::class );
		StoreAppApi::route( 'rules/open', 'POST', 'open', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'rules/(?P<id>\d+)', 'GET', 'one', 'edit_shop_coupons', $id, self::class );
		StoreAppApi::route( 'rules/(?P<id>\d+)', 'POST', 'update', 'publish_shop_coupons', $id + $fields, self::class );
		StoreAppApi::route( 'rules/(?P<id>\d+)/remove', 'POST', 'remove', 'delete_shop_coupons', $id, self::class );
	}

	private static function row( array $rule ): array {
		return [ 'id' => $rule['id'], 'name' => $rule['id'] ? Rules::name( $rule ) : '', 'state' => Rules::state( $rule ), 'last' => $rule['last'], 'used' => $rule['id'] ? Rules::used( $rule ) : 0 ];
	}

	private static function detail( array $rule ): array {
		$number = static fn( $value ): string => (float) $value > 0 ? wc_format_localized_price( (string) (float) $value ) : '';
		return self::row( $rule ) + [
			'kind'       => $rule['kind'],
			'by'         => $rule['by'],
			'category'   => $rule['category'],
			'sale'       => (bool) $rule['sale'],
			'input'      => [ 'every' => (string) $rule['every'], 'off' => $number( $rule['off'] ), 'min' => $number( $rule['min'] ), 'value' => $number( $rule['value'] ) ],
			'today'      => wp_date( 'Y-m-d' ),
			'categories' => StoreAppApi::categories()['rows'],
		];
	}

	/** How many are at work, for the line on the Kampanyalar page. */
	public static function working(): int {
		return Rules::on() ? count( array_filter( Rules::all(), static fn( $rule ) => 'on' === Rules::state( $rule ) ) ) : 0;
	}

	public static function listing(): array {
		return [ 'on' => Rules::on(), 'offered' => StoreAppModules::offered( 'basket-rules' ), 'rows' => array_map( [ self::class, 'row' ], array_reverse( Rules::all() ) ) ];
	}

	public static function fresh(): array {
		return self::detail( self::FRESH );
	}

	public static function open() {
		$done = StoreAppModules::begin( 'basket-rules' );
		return is_wp_error( $done ) ? $done : self::listing();
	}

	/** Its place in the list, or null. */
	private static function find( int $id ): ?int {
		$at = array_search( $id, array_column( Rules::all(), 'id' ), true );
		return false === $at ? null : (int) $at;
	}

	public static function one( \WP_REST_Request $request ) {
		$at = self::find( (int) $request['id'] );
		return null === $at ? StoreAppApi::fail( 'missing', 404 ) : self::detail( Rules::all()[ $at ] );
	}

	/** @return array|\WP_Error The rule with what was sent written into it. */
	private static function fill( array $rule, \WP_REST_Request $request ) {
		$sent = static fn( string $name ): bool => null !== $request[ $name ];
		$rule['kind'] = $sent( 'kind' ) ? (string) $request['kind'] : $rule['kind'];
		if ( 'items' === $rule['kind'] && ( $sent( 'every' ) || $sent( 'off' ) ) ) {
			$every = trim( (string) $request['every'] );
			$off   = StorePanel::parse_price( (string) $request['off'] );
			if ( ! ctype_digit( $every ) || (int) $every < 2 || (int) $every > 12 ) {
				return StoreAppApi::fail( 'every' );
			}
			if ( ! $off || (float) $off < 1 || (float) $off > 100 ) {
				return StoreAppApi::fail( 'percent' );
			}
			$rule['every'] = (int) $every;
			$rule['off']   = (float) $off;
		}
		if ( 'over' === $rule['kind'] && ( $sent( 'min' ) || $sent( 'value' ) ) ) {
			$min   = StorePanel::parse_price( (string) $request['min'] );
			$value = StorePanel::parse_price( (string) $request['value'] );
			$by    = 'amount' === $request['by'] ? 'amount' : 'percent';
			if ( ! $min || (float) $min <= 0 ) {
				return StoreAppApi::fail( 'min' );
			}
			if ( ! $value || (float) $value <= 0 || 'percent' === $by && ( (float) $value < 1 || (float) $value > 100 ) || 'amount' === $by && (float) $value >= (float) $min ) {
				return StoreAppApi::fail( 'percent' === $by ? 'percent' : 'amount' );
			}
			$rule = [ 'min' => (float) $min, 'value' => (float) $value, 'by' => $by ] + $rule;
		}
		if ( $sent( 'category' ) ) {
			$category = (int) $request['category'];
			if ( $category && ! term_exists( $category, 'product_cat' ) ) {
				return StoreAppApi::fail( 'category' );
			}
			$rule['category'] = $category;
		}
		if ( $sent( 'last' ) && (string) $request['last'] !== $rule['last'] ) {
			$last = (string) $request['last'];
			$day  = '' === $last ? null : \DateTimeImmutable::createFromFormat( '!Y-m-d', $last, wp_timezone() );
			if ( false === $day || $day && ( $day->format( 'Y-m-d' ) !== $last || $last < wp_date( 'Y-m-d' ) ) ) {
				return StoreAppApi::fail( 'last' );
			}
			$rule['last'] = $last;
		}
		foreach ( [ 'sale', 'on' ] as $name ) {
			$rule[ $name ] = $sent( $name ) ? (bool) $request[ $name ] : $rule[ $name ];
		}
		// Two of the same would stand on an order under one name.
		foreach ( Rules::all() as $other ) {
			if ( $other['id'] !== $rule['id'] && Rules::name( $other ) === Rules::name( $rule ) ) {
				return StoreAppApi::fail( 'samerule', 409 );
			}
		}
		return $rule;
	}

	public static function create( \WP_REST_Request $request ) {
		$rules = Rules::all();
		if ( count( $rules ) >= Rules::MOST ) {
			return StoreAppApi::fail( 'mostrules', 409 );
		}
		foreach ( [ 'every', 'off', 'min', 'value' ] as $name ) {
			$request[ $name ] = (string) $request[ $name ];
		}
		$rule = self::fill( [ 'id' => max( [ 0, (int) get_option( 'codela_basket_rules_last', 0 ), ...array_column( $rules, 'id' ) ] ) + 1 ] + self::FRESH, $request );
		if ( is_wp_error( $rule ) ) {
			return $rule;
		}
		if ( ! Rules::on() ) {
			// The first rule opens the module: a rule that does nothing would only puzzle.
			$done = StoreAppModules::begin( 'basket-rules' );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		update_option( 'codela_basket_rules_last', $rule['id'], false );
		Rules::keep( [ ...$rules, $rule ] );
		return new \WP_REST_Response( self::detail( $rule ), 201 );
	}

	public static function update( \WP_REST_Request $request ) {
		$rules = Rules::all();
		$at    = self::find( (int) $request['id'] );
		if ( null === $at ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$rule = self::fill( $rules[ $at ], $request );
		if ( is_wp_error( $rule ) ) {
			return $rule;
		}
		$rules[ $at ] = $rule;
		Rules::keep( $rules );
		return self::detail( $rule );
	}

	/** Orders keep the discount and its name; only the offer ends. */
	public static function remove( \WP_REST_Request $request ) {
		$rules = Rules::all();
		$at    = self::find( (int) $request['id'] );
		if ( null === $at ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		unset( $rules[ $at ] );
		Rules::keep( $rules );
		return [ 'removed' => true ];
	}
}
