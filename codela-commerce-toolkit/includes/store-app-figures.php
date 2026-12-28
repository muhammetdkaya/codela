<?php
/**
 * The three pages under Raporlar that work through a module (P1-66): how far visitors get, what is left of the
 * sales, and the orders as a table for Excel. The report says which of them are on; each is opened on its own page.
 */

namespace Codela\Includes;

use Codela\Core\ModuleRegistry;
use Codela\Modules\Profit\Ledger;
use Codela\Modules\VisitorCount\Steps;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppFigures {

	private const TOOLS = [ 'visitor-count', 'profit', 'accounting-export' ];
	private const PAGE  = 100;

	public static function register(): void {
		$period = [ 'period' => [ 'type' => 'string', 'default' => 'week', 'enum' => array_keys( StoreAppReports::DAYS ) ] ];
		StoreAppApi::route( 'reports/open', 'POST', 'open', StorePanel::CAP, [ 'slug' => [ 'type' => 'string', 'enum' => self::TOOLS, 'required' => true ] ], self::class );
		StoreAppApi::route( 'reports/steps', 'GET', 'steps', 'edit_shop_orders', $period, self::class );
		StoreAppApi::route( 'reports/profit', 'GET', 'profit', StorePanel::CAP, $period, self::class );
		StoreAppApi::route( 'reports/profit/costs', 'POST', 'costs', StorePanel::CAP, $period + array_fill_keys( [ 'card', 'market', 'cargo', 'ads' ], [ 'type' => 'string', 'default' => '', 'maxLength' => 20 ] ), self::class );
		StoreAppApi::route( 'reports/profit/goods', 'POST', 'goods', StorePanel::CAP, $period + [ 'costs' => [ 'type' => 'object', 'required' => true, 'additionalProperties' => [ 'type' => 'string', 'maxLength' => 20 ] ] ], self::class );
		StoreAppApi::route( 'reports/sheet', 'GET', 'sheet', 'edit_shop_orders', [
			'span' => [ 'type' => 'string', 'required' => true, 'enum' => [ 'week', 'month', 'last', 'year' ] ],
			'page' => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1 ],
		], self::class );
	}

	/** Which of these the report may lead to: on, off but may be opened here, or not at all. */
	public static function of( string $period ): array {
		$tools = [];
		foreach ( self::TOOLS as $slug ) {
			if ( codela_is_module_active( $slug ) || StoreAppModules::offered( $slug ) ) {
				$tools[ $slug ] = codela_is_module_active( $slug );
			}
		}
		$steps = ! empty( $tools['visitor-count'] ) ? Steps::count( StoreAppReports::start( $period )->format( 'Y-m-d' ) )['steps'] : null;
		return [ 'tools' => (object) $tools, 'steps' => $steps ];
	}

	public static function open( \WP_REST_Request $request ) {
		$registry = ModuleRegistry::instance();
		$slug     = (string) $request['slug'];
		if ( ! StoreAppModules::offered( $slug ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$registry->migrate_group_selections();
		$above = sanitize_key( (string) ( $registry->get( $slug )['parent'] ?? '' ) );
		if ( $above && ! $registry->is_active( $above ) ) {
			// Opening the group would also wake what the owner once put to sleep in it.
			if ( array_filter( (array) ( $registry->get( $above )['children'] ?? [] ), static fn( $child ) => $child !== $slug && $registry->is_selected( $child ) ) ) {
				return StoreAppApi::fail( 'parent', 409 );
			}
			codela_enable_module( $above );
			$registry->activate( $above );
		}
		codela_enable_module( $slug );
		if ( ! $registry->activate( $slug ) || ! $registry->is_active( $slug ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		if ( 'visitor-count' === $slug ) {
			Steps::install();
		}
		return [ 'on' => true ];
	}

	/* ------------------------------------------------------------ Visitors */

	public static function steps( \WP_REST_Request $request ) {
		if ( ! Steps::on() ) {
			return [ 'on' => false ];
		}
		$from  = StoreAppReports::start( (string) $request['period'] )->format( 'Y-m-d' );
		$found = Steps::count( $from );
		return [ 'on' => true, 'since' => $found['since'] > $from ? $found['since'] : '', 'steps' => $found['steps'] ];
	}

	/* ------------------------------------------------------------ What is left */

	public static function profit( \WP_REST_Request $request ): array {
		if ( ! Ledger::on() ) {
			return [ 'on' => false ];
		}
		$period = (string) $request['period'];
		$sales  = StoreAppReports::sales( $period );
		$book   = Ledger::book( $sales, StoreAppReports::goods( array_keys( $sales ) ), StoreAppReports::DAYS[ $period ] );
		$show   = static fn( array $row ): array => array_intersect_key( $row, [ 'left' => 0, 'cost' => 0 ] ) + StoreAppReports::product( $row );
		// Deleted products can no longer be given a cost; the page only says that they are not in the sum.
		$lost            = array_filter( $book['unknown'], static fn( $row ) => ! $row['id'] || ! wc_get_product( $row['id'] ) );
		$book['unknown'] = array_map( $show, array_slice( array_values( array_diff_key( $book['unknown'], $lost ) ), 0, 50 ) );
		$book['lost']    = count( $lost );
		$book['rows']    = array_map( $show, array_slice( $book['rows'], 0, 50 ) );
		$costs           = Ledger::costs();
		return [ 'on' => true, 'costs' => [ 'told' => $costs['told'] ] + array_map( static fn( $key ) => $costs[ $key ] ? wc_format_localized_price( (string) $costs[ $key ] ) : '', array_combine( [ 'card', 'market', 'cargo', 'ads' ], [ 'card', 'market', 'cargo', 'ads' ] ) ), 'markets' => (bool) StoreAppConnections::linked( 'marketplaces' ) ] + $book;
	}

	public static function costs( \WP_REST_Request $request ) {
		$wrong = Ledger::set_costs( [ 'card' => $request['card'], 'market' => $request['market'], 'cargo' => $request['cargo'], 'ads' => $request['ads'] ] );
		return $wrong ? StoreAppApi::fail( $wrong ) : self::profit( $request );
	}

	public static function goods( \WP_REST_Request $request ) {
		$costs = array_slice( (array) $request['costs'], 0, 200, true );
		foreach ( $costs as $id => $written ) {
			if ( ! wc_get_product( (int) $id ) || null === StorePanel::parse_price( (string) $written ) ) {
				return StoreAppApi::fail( 'price' );
			}
		}
		foreach ( $costs as $id => $written ) {
			Ledger::set_cost( (int) $id, (string) $written );
		}
		return self::profit( $request );
	}

	/* ------------------------------------------------------------ Excel */

	/** Orders of a span, a page at a time; the app puts the pages into one file. */
	public static function sheet( \WP_REST_Request $request ) {
		if ( ! codela_is_module_active( 'accounting-export' ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$zone         = wp_timezone();
		$today        = new \DateTimeImmutable( 'today', $zone );
		[ $from, $to ] = [
			'week'  => [ $today->modify( '-6 days' ), $today ],
			'month' => [ $today->modify( 'first day of this month' ), $today ],
			'last'  => [ $today->modify( 'first day of last month' ), $today->modify( 'last day of last month' ) ],
			'year'  => [ $today->setDate( (int) $today->format( 'Y' ), 1, 1 ), $today ],
		][ (string) $request['span'] ];
		$found = wc_get_orders( [
			'type' => 'shop_order', 'status' => array_merge( StoreAppApi::live_statuses(), [ 'refunded', 'cancelled' ] ), 'limit' => self::PAGE, 'page' => (int) $request['page'], 'paginate' => true,
			'orderby' => 'ID', 'order' => 'ASC', 'date_created' => $from->getTimestamp() . '...' . ( $to->modify( '+1 day' )->getTimestamp() - 1 ),
		] );
		return [
			'from' => $from->format( 'Y-m-d' ),
			'to'   => $to->format( 'Y-m-d' ),
			'rows' => array_map( [ self::class, 'line' ], $found->orders ),
			'more' => $found->max_num_pages > (int) $request['page'],
			'all'  => (int) $found->total,
		];
	}

	private static function line( \WC_Order $order ): array {
		$row   = StoreAppApi::order_row( $order );
		$goods = [];
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product ) {
				$goods[] = [ StoreAppApi::text( $item->get_name() ), $item->get_product() ? $item->get_product()->get_sku() : '', $item->get_quantity(), round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 ) ];
			}
		}
		return [
			'number'   => $row['number'],
			'at'       => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i' ) : '',
			'name'     => $row['name'],
			'company'  => StoreAppApi::text( $order->get_billing_company() ),
			'city'     => StoreAppApi::text( (string) ( WC()->countries->get_states( $order->get_billing_country() )[ $order->get_billing_state() ] ?? $order->get_billing_city() ) ),
			'state'    => $row['state'],
			'label'    => $row['label'],
			'via'      => $row['via'],
			'physical' => StoreAppApi::has_physical( $order ),
			'method'   => StoreAppApi::text( $order->get_payment_method_title() ),
			'goods'    => $goods,
			'discount' => round( (float) $order->get_total_discount( false ), 2 ),
			'shipping' => round( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(), 2 ),
			'tax'      => round( (float) $order->get_total_tax() - (float) $order->get_total_tax_refunded(), 2 ),
			'total'    => (float) $order->get_total(),
			'refunded' => (float) $order->get_total_refunded(),
		];
	}
}
