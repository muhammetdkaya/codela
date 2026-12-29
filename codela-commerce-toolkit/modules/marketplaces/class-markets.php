<?php
/**
 * Pazaryerleri: orders from a marketplace fall into the shop, and the stock stays the same in both places (2.1 P1-44).
 *
 * What a marketplace is asked, and how its answers read, lives in its own class (firms/); here is what
 * the shop does with them.
 *
 * - A parcel at the marketplace is one order here, found again by its number there: it is never written twice.
 *   When a parcel is split or partly cancelled there, the old order is cancelled and the new parcels come in.
 * - Orders move only as the marketplace says; nothing is confirmed, sent, cancelled or refunded from here, and
 *   its buyer hears nothing from the shop: no e-mail address is kept.
 * - Stock leaves the shop only after the owner has said once whose numbers are right. Orders are read first, then
 *   stock is sent, so what was just sold there is not offered again.
 * - A notice from outside is only a reason to ask; what it claims is not believed.
 * - The buyer's own identity or tax number is not kept: it is asked for again when an invoice is made.
 */

namespace Codela\Modules\Marketplaces;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppBill;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StorePanel;
use Codela\Modules\EInvoice\Invoices;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Markets {

	/** Marketplace => [ its class, the short name in the address it calls (Trendyol refuses addresses that hold its own name) ]. */
	public const FIRMS = [ 'trendyol' => [ Firms\Trendyol::class, 'ty' ], 'n11' => [ Firms\N11::class, 'nn' ] ];

	private const OPTION  = 'codela_market_';
	/** On an order: what the marketplace says about the parcel; its number on its own, to find the order by. */
	private const META    = '_codela_market';
	private const PACKAGE = '_codela_market_package';
	/** The key of the link to its invoice, for a marketplace that takes no file. */
	private const DOOR    = '_codela_market_door';
	/** On an order's line: the line's number there, its code there, and its VAT rate. */
	private const LINE    = '_codela_market_line';
	private const CODE    = '_codela_market_code';
	public const VAT      = '_codela_vat_rate';
	/** On a product, followed by the marketplace: its codes there with their stock; and "send the stock". */
	private const GOODS   = '_codela_market_goods_';
	private const SEND    = '_codela_market_send_';
	private const EVERY   = 'codela_market_sync';
	private const NOW     = 'codela_market_now';
	private const BILL    = 'codela_market_bill';
	private const MOST    = 20000;
	private const LIST    = 100;

	private const TARGET = [ 'wait' => 'on-hold', 'new' => 'processing', 'picking' => 'processing', 'sent' => 'shipped', 'done' => 'completed', 'gone' => 'cancelled', 'split' => 'cancelled', 'back' => 'cancelled' ];
	private const RANK   = [ 'pending' => -1, 'on-hold' => 0, 'processing' => 1, 'shipped' => 2, 'kargoda' => 2, 'completed' => 3 ];
	private const WHY    = [ 'gone' => 'Sipariş %s tarafında iptal edildi.', 'split' => 'Paket %s tarafında bölündü; yeni paketler ayrı sipariş olarak geldi.', 'back' => 'Paket alıcıya teslim edilemedi, geri dönüyor.' ];

	/** The marketplace whose numbers are being written here: they are not sent back to it. */
	private static string $quiet = '';
	/** @var array<int,string> Buyers' numbers, only as long as this request lasts. */
	private static array $numbers = [];

	public static function boot(): void {
		add_filter( 'cron_schedules', static fn( array $all ): array => $all + [ 'codela_five_minutes' => [ 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Codela: 5 dakikada bir' ] ] ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Orders are waited for; each look is one small question.
		add_action( self::EVERY, static fn( $firm ) => self::work( (string) $firm, 40 ) );
		add_action( self::NOW, static fn( $firm ) => self::work( (string) $firm, 40 ) );
		add_action( self::BILL, [ self::class, 'later_bill' ] );
		add_action( 'rest_api_init', [ self::class, 'hear' ] );
		if ( wp_doing_cron() || is_admin() ) {
			add_action( 'init', static fn() => array_map( [ self::class, 'wake' ], array_keys( self::FIRMS ) ) );
		}
		foreach ( [ 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock' ] as $hook ) {
			add_action( $hook, [ self::class, 'stocked' ] );
		}
		foreach ( [ 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status' ] as $hook ) {
			add_action( $hook, static fn( $id, $status, $product = null ) => self::stocked( $product ?: wc_get_product( $id ) ), 10, 3 );
		}
	}

	public static function register(): void {
		$text = static fn( int $max ): array => [ 'type' => 'string', 'required' => true, 'minLength' => 1, 'maxLength' => $max ];
		$firm = [ 'firm' => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( self::FIRMS ) ] ];
		$id   = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$base = 'links/market/(?P<firm>[a-z0-9]+)';
		StoreAppApi::route( $base, 'POST', 'connect', StorePanel::CAP, $firm + [ 'seller' => [ 'type' => 'string', 'default' => '', 'maxLength' => 12 ], 'key' => $text( 200 ), 'secret' => $text( 200 ) ], self::class );
		StoreAppApi::route( $base . '/work', 'POST', 'push', StorePanel::CAP, $firm, self::class );
		StoreAppApi::route( $base . '/match', 'POST', 'match_again', StorePanel::CAP, $firm, self::class );
		StoreAppApi::route( $base . '/stock', 'POST', 'settle', StorePanel::CAP, $firm + [ 'right' => [ 'type' => 'string', 'required' => true, 'enum' => [ 'shop', 'market', 'off' ] ] ], self::class );
		StoreAppApi::route( $base . '/remove', 'POST', 'disconnect', StorePanel::CAP, $firm, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/market/pick', 'POST', 'pick', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/market/bill', 'POST', 'bill', 'edit_shop_orders', $id, self::class );
	}

	/* ------------------------------------------------------------ The connection */

	private static function kept( string $firm ): array {
		return (array) get_option( self::OPTION . $firm, [] ) + [ 'seller' => '', 'secret' => '', 'hook' => '', 'joined' => 0, 'since' => 0, 'end' => 0, 'cursor' => '', 'at' => 0, 'stock' => false, 'stock_at' => 0, 'job' => null, 'found' => null, 'batches' => [], 'bad' => [], 'again' => 0, 'snag' => null, 'broken' => '' ];
	}

	/** Another request may have written meanwhile: only what changes is changed. */
	private static function keep( string $firm, array $change ): void {
		wp_cache_delete( self::OPTION . $firm, 'options' );
		update_option( self::OPTION . $firm, $change + self::kept( $firm ), false );
	}

	/** Keys never leave the server. */
	public static function secret( string $firm ): array {
		$kept   = self::kept( $firm );
		$secret = '' === $kept['secret'] ? null : json_decode( codela_decrypt_secret( $kept['secret'] ), true );
		return [ 'seller' => $kept['seller'] ] + ( is_array( $secret ) ? $secret : [] );
	}

	public static function linked(): bool {
		return (bool) array_filter( array_keys( self::FIRMS ), static fn( $firm ) => '' !== self::kept( $firm )['secret'] );
	}

	private static function on( string $firm ): bool {
		return isset( self::FIRMS[ $firm ] ) && '' !== self::kept( $firm )['secret'] && StoreAppConnections::runs( 'marketplaces' );
	}

	/** Names only. Opening product import does not wake stock sync or change a connection. */
	public static function catalogs(): array {
		$names = [];
		foreach ( array_keys( self::FIRMS ) as $firm ) {
			if ( self::on( $firm ) ) {
				$names[ $firm ] = self::name( $firm );
			}
		}
		return $names;
	}

	private static function name( string $firm ): string {
		return ( self::FIRMS[ $firm ][0] )::NAME;
	}

	/** What the panel shows of a connection. */
	private static function firm( string $firm ): array {
		$kept  = self::kept( $firm );
		$found = $kept['found'] ?: null;
		self::wake( $firm );
		return [
			'can'    => StoreAppConnections::allowed(),
			'on'     => self::on( $firm ),
			'seller' => $kept['seller'],
			'broken' => $kept['broken'],
			'at'     => (int) $kept['at'],
			'stock'  => (bool) $kept['stock'],
			'job'    => $kept['job'] ? [ 'done' => (int) $kept['job']['done'], 'mode' => $kept['job']['mode'] ] : null,
			'found'  => $found ? array_intersect_key( $found, array_flip( [ 'matched', 'loose', 'differ', 'plain', 'list', 'changes', 'at' ] ) ) : null,
			'bad'    => $kept['bad'],
			// Trendyol's own words when it takes no stock at all, or '' while it only does not answer.
			'snag'   => $kept['stock'] ? $kept['snag'] : null,
		];
	}

	/** For the page Bağlantılar. */
	public static function link(): array {
		return array_map( [ self::class, 'firm' ], array_combine( array_keys( self::FIRMS ), array_keys( self::FIRMS ) ) );
	}

	/** The rounds go on, also after the module has been off for a while. */
	private static function wake( string $firm ): void {
		if ( self::on( $firm ) && ! wp_next_scheduled( self::EVERY, [ $firm ] ) ) {
			wp_schedule_event( time(), 'codela_five_minutes', self::EVERY, [ $firm ] );
		}
	}

	private static function answer( string $firm ): array {
		return [ 'markets' => [ $firm => self::firm( $firm ) ] ];
	}

	public static function connect( \WP_REST_Request $request ) {
		$firm = (string) $request['firm'];
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		$given = array_map( 'trim', [ 'seller' => (string) $request['seller'], 'key' => (string) $request['key'], 'secret' => (string) $request['secret'] ] );
		$class = self::FIRMS[ $firm ][0];
		$known = $class::enter( $given );
		if ( is_wp_error( $known ) ) {
			return $known;
		}
		$given  = $known + $given;
		$call   = bin2hex( random_bytes( 20 ) );
		$sealed = codela_encrypt_secret( (string) wp_json_encode( [ 'key' => $given['key'], 'secret' => $given['secret'], 'call' => $call ] ) );
		if ( ! codela_secret_is_encrypted( $sealed ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		$old  = self::kept( $firm );
		$same = $old['seller'] === $given['seller'];
		self::unhook( $firm );
		if ( ! $same ) {
			self::forget( $firm );
		}
		// Orders already waiting there are brought in; older ones that have left are not. The same shop goes on where it stopped.
		$start = [ 'seller' => $given['seller'], 'secret' => $sealed, 'hook' => '', 'broken' => '', 'job' => self::job( $same && $old['stock'] ? 'give' : 'look' ) ];
		update_option( self::OPTION . $firm, $start + ( $same && $old['since'] ? $old : [ 'joined' => time(), 'since' => ( time() - 13 * DAY_IN_SECONDS ) * 1000 ] ), false );
		$url = rest_url( StoreAppApi::NS . '/market/' . self::FIRMS[ $firm ][1] );
		if ( str_starts_with( $url, 'https://' ) ) {
			$hook = $class::hook( $url, $call );
			self::keep( $firm, [ 'hook' => is_wp_error( $hook ) ? '' : $hook ] );
		}
		StoreAppConnections::open( 'marketplaces' );
		return self::answer( $firm );
	}

	private static function unhook( string $firm ): void {
		$hook = self::kept( $firm )['hook'];
		if ( '' !== $hook && self::on( $firm ) ) {
			( self::FIRMS[ $firm ][0] )::unhook( $hook );
		}
	}

	/** Orders that have come stay; what was written on the products goes. */
	public static function disconnect( \WP_REST_Request $request ): array {
		$firm = (string) $request['firm'];
		self::unhook( $firm );
		self::forget( $firm );
		$kept = self::kept( $firm );
		// The same shop coming back goes on where it stopped.
		update_option( self::OPTION . $firm, [ 'seller' => $kept['seller'], 'joined' => $kept['joined'], 'since' => $kept['since'] ], false );
		foreach ( [ self::EVERY, self::NOW ] as $event ) {
			wp_clear_scheduled_hook( $event, [ $firm ] );
		}
		if ( ! self::linked() ) {
			StoreAppConnections::close( 'marketplaces' );
		}
		return self::answer( $firm );
	}

	private static function forget( string $firm ): void {
		delete_post_meta_by_key( self::GOODS . $firm );
		delete_post_meta_by_key( self::SEND . $firm );
	}

	/** The page is open and waits: one more round. */
	public static function push( \WP_REST_Request $request ): array {
		self::work( (string) $request['firm'], 10, true );
		return self::answer( (string) $request['firm'] );
	}

	public static function match_again( \WP_REST_Request $request ) {
		$firm = (string) $request['firm'];
		if ( ! self::on( $firm ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		self::keep( $firm, [ 'job' => self::job( 'look' ) ] );
		return self::answer( $firm );
	}

	/** Whose numbers are right? From then on both sides follow every sale. */
	public static function settle( \WP_REST_Request $request ) {
		$firm = (string) $request['firm'];
		if ( ! self::on( $firm ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		if ( 'off' === $request['right'] ) {
			delete_post_meta_by_key( self::SEND . $firm );
			self::keep( $firm, [ 'stock' => false, 'job' => null, 'batches' => [], 'bad' => [], 'snag' => null ] );
			return self::answer( $firm );
		}
		$take = 'market' === $request['right'];
		// The shop's numbers know nothing of what was sold there after the last look; the marketplace's own do.
		self::keep( $firm, [ 'stock' => true, 'stock_at' => $take ? time() : ( self::kept( $firm )['at'] ?: time() ), 'bad' => [], 'job' => self::job( $take ? 'take' : 'give' ) ] );
		return self::answer( $firm );
	}

	/** A walk through the goods there: `look` compares, `give` sends the shop's stock, `take` writes theirs here. */
	private static function job( string $mode ): array {
		return [ 'mode' => $mode, 'round' => substr( md5( wp_generate_uuid4() ), 0, 10 ), 'next' => '', 'done' => 0, 'found' => [ 'matched' => 0, 'loose' => 0, 'differ' => 0, 'plain' => 0, 'list' => [], 'changes' => [] ] ];
	}

	/* ------------------------------------------------------------ The rounds */

	/** An invoice that was handed to a marketplace as a link stays readable there, whatever becomes of the connection. */
	public static function papers(): void {
		register_rest_route( StoreAppApi::NS, '/market/bill/(?P<id>\d+)-(?P<key>[a-f0-9]{48})/fatura\.pdf', [ 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => [ self::class, 'show_bill' ] ] );
	}

	/** The marketplace calls when something has happened. */
	public static function hear(): void {
		register_rest_route( StoreAppApi::NS, '/market/(?P<firm>[a-z]{2})', [
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => static function ( \WP_REST_Request $request ) {
				$firm = array_search( $request['firm'], array_column( self::FIRMS, 1 ), true );
				$firm = false === $firm ? '' : array_keys( self::FIRMS )[ $firm ];
				$call = '' === $firm || ! self::on( $firm ) ? '' : (string) ( self::secret( $firm )['call'] ?? '' );
				if ( '' === $call || ! hash_equals( $call, (string) $request->get_header( 'x_api_key' ) ) ) {
					return new \WP_REST_Response( null, 401 );
				}
				// Many at once are one question; the rest waits for the next round.
				if ( self::kept( $firm )['at'] > time() - 15 || ! self::work( $firm, 8 ) ) {
					self::soon( $firm, 20 );
				}
				return new \WP_REST_Response( null, 200 );
			},
		] );
	}

	private static function soon( string $firm, int $wait ): void {
		if ( ! wp_next_scheduled( self::NOW, [ $firm ] ) ) {
			wp_schedule_single_event( time() + $wait, self::NOW, [ $firm ] );
		}
	}

	/**
	 * One round: the orders, then the goods, then the stock. One at a time for each marketplace.
	 *
	 * @return bool Whether it was our turn.
	 */
	private static function work( string $firm, int $seconds, bool $watched = false ): bool {
		global $wpdb;
		if ( ! self::on( $firm ) ) {
			isset( self::FIRMS[ $firm ] ) && wp_clear_scheduled_hook( self::EVERY, [ $firm ] );
			return false;
		}
		$lock = 'codela_market_' . substr( md5( DB_NAME . $wpdb->prefix . $firm ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			return false;
		}
		ignore_user_abort( true );
		$end = microtime( true ) + $seconds;
		try {
			wp_cache_delete( self::OPTION . $firm, 'options' );
			$steps = [ [ self::class, 'orders' ], [ self::class, 'goods' ], [ self::class, 'results' ], [ self::class, 'send' ] ];
			// Somebody who watches the goods being matched sees them first.
			if ( $watched && self::kept( $firm )['at'] > time() - MINUTE_IN_SECONDS ) {
				array_shift( $steps );
			}
			foreach ( $steps as $step ) {
				$done = $step( $firm, $end );
				if ( is_wp_error( $done ) ) {
					if ( 'market_key' === $done->get_error_message() ) {
						self::keep( $firm, [ 'broken' => 'market_key' ] );
					}
					break;
				}
				'' !== self::kept( $firm )['broken'] && self::keep( $firm, [ 'broken' => '' ] );
			}
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		}
		return true;
	}

	/** Every parcel that has changed since the last look, a little overlapping: a parcel seen twice changes nothing. */
	private static function orders( string $firm, float $end ) {
		$kept = self::kept( $firm );
		if ( '' === $kept['cursor'] ) {
			$from = max( (int) $kept['since'] - 10 * MINUTE_IN_SECONDS * 1000, ( time() - 85 * DAY_IN_SECONDS ) * 1000 );
			$kept = [ 'from' => $from, 'end' => min( (int) ( microtime( true ) * 1000 ), $from + 13 * DAY_IN_SECONDS * 1000 ) ] + $kept;
			self::keep( $firm, [ 'from' => $kept['from'], 'end' => $kept['end'] ] );
		}
		do {
			$page = ( self::FIRMS[ $firm ][0] )::orders( (int) $kept['from'], (int) $kept['end'], (string) $kept['cursor'] );
			if ( is_wp_error( $page ) ) {
				// A place in a list that no longer exists: from the start of this stretch.
				'market_no' === $page->get_error_message() && self::keep( $firm, [ 'cursor' => '' ] );
				return $page;
			}
			foreach ( $page['list'] as $parcel ) {
				try {
					self::take( $firm, $parcel );
				} catch ( \Throwable $problem ) {
					// One parcel that WooCommerce cannot hold does not keep the others waiting.
					wc_get_logger()->error( sprintf( '%s paketi alınamadı: %s (%s)', self::name( $firm ), $parcel['package'], $problem->getMessage() ), [ 'source' => 'codela-pazaryeri' ] );
				}
			}
			$kept['cursor'] = $page['next'];
			self::keep( $firm, [ 'cursor' => $page['next'], 'at' => time() ] );
			if ( '' === $page['next'] ) {
				self::keep( $firm, [ 'since' => (int) $kept['end'] ] );
				$kept['end'] < ( time() - HOUR_IN_SECONDS ) * 1000 && self::soon( $firm, 10 );
				return true;
			}
			$pause = ( self::FIRMS[ $firm ][0] )::PAUSE;
			if ( microtime( true ) + $pause + 2 > $end ) {
				self::soon( $firm, 10 );
				return true;
			}
			sleep( $pause );
		} while ( true );
	}

	/** One parcel: a new order, or the order it already is. */
	private static function take( string $firm, array $parcel ): void {
		$order = self::find( $firm, $parcel['package'] );
		if ( ! $order ) {
			$kept = self::kept( $firm );
			$open = in_array( $parcel['state'], [ 'wait', 'new', 'picking' ], true );
			if ( in_array( $parcel['state'], [ 'gone', 'split', 'back', '' ], true ) || ! $open && $parcel['at'] < $kept['joined'] || ! $parcel['lines'] ) {
				return;
			}
			$order = self::create( $firm, $parcel, $kept['stock'] && $parcel['at'] >= $kept['stock_at'] );
			do_action( 'codela_shop_did', 'market:' . $firm );
		}
		self::move( $firm, $order, $parcel );
	}

	private static function find( string $firm, string $package ): ?\WC_Order {
		$found = wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'status' => [ ...array_keys( wc_get_order_statuses() ), 'trash' ], 'meta_key' => self::PACKAGE, 'meta_value' => $firm . '-' . $package ] ); // phpcs:ignore WordPress.DB.SlowDBQuery -- One parcel, in the background.
		return ( $found[0] ?? null ) instanceof \WC_Order ? $found[0] : null;
	}

	/** `$counts`: the stock was made equal before this was sold, so it comes off here too. */
	private static function create( string $firm, array $parcel, bool $counts ): \WC_Order {
		$order = new \WC_Order();
		$order->set_created_via( $firm );
		$order->set_currency( $parcel['currency'] );
		$order->set_date_created( $parcel['at'] );
		$order->set_payment_method_title( self::name( $firm ) );
		foreach ( [ 'billing' => $parcel['bill'], 'shipping' => $parcel['ship'] ] as $side => $address ) {
			$order->set_address( array_diff_key( $address, [ 'neighborhood' => 1 ] ), $side );
			'' !== $address['neighborhood'] && $order->update_meta_data( "_codela_{$side}_neighborhood", $address['neighborhood'] );
		}
		$ids = self::ours( array_merge( ...array_map( static fn( $line ) => [ $line['code'], $line['sku'] ], $parcel['lines'] ) ) );
		foreach ( $parcel['lines'] as $line ) {
			$product = wc_get_product( $ids[ $line['code'] ] ?? $ids[ $line['sku'] ] ?? 0 ) ?: null;
			$item    = new \WC_Order_Item_Product();
			$product && $item->set_product( $product );
			$item->set_props( [ 'quantity' => $line['qty'], 'subtotal' => (string) ( $line['total'] / 100 ), 'total' => (string) ( $line['total'] / 100 ) ] );
			$product || $item->set_name( $line['name'] );
			$item->update_meta_data( self::LINE, $line['id'] );
			$item->update_meta_data( self::CODE, $line['code'] );
			null !== $line['vat'] && $item->update_meta_data( self::VAT, $line['vat'] );
			$order->add_item( $item );
		}
		$order->set_total( (string) ( $parcel['total'] / 100 ) );
		$order->update_meta_data( self::PACKAGE, $firm . '-' . $parcel['package'] );
		$tax = $parcel['tax'];
		if ( $tax ) {
			$tax = [ 'company' => $tax['company'], 'office' => $tax['office'], 'field' => '' === $tax['number'] ? '' : ( '' === $tax['company'] ? 'personal_id' : 'business_id' ), 'masked' => codela_mask_identifier( $tax['number'] ) ];
		}
		$order->update_meta_data( self::META, [ 'firm' => $firm, 'number' => $parcel['number'], 'package' => $parcel['package'], 'state' => '', 'changed' => 0, 'tax' => $tax ] );
		$order->update_meta_data( '_wc_order_attribution_source_type', 'utm' );
		$order->update_meta_data( '_wc_order_attribution_utm_source', self::name( $firm ) );
		// Stock that is counted by hand is not touched: WooCommerce believes that this has been done.
		$counts || $order->set_order_stock_reduced( true );
		$order->save();
		return wc_get_order( $order->get_id() );
	}

	/** The order follows the parcel, only forwards. */
	private static function move( string $firm, \WC_Order $order, array $parcel ): void {
		$was    = self::data( $order );
		$status = $order->get_status();
		$target = self::TARGET[ $parcel['state'] ] ?? '';
		$ahead  = '' !== $target && ( self::RANK[ $target ] ?? 9 ) > ( self::RANK[ self::TARGET[ $was['state'] ] ?? '' ] ?? -1 );
		if ( 'trash' === $status || $parcel['changed'] < $was['changed'] && ! $ahead ) {
			return;
		}
		$now = array_replace( $was, array_intersect_key( $parcel, array_flip( [ 'state', 'changed', 'carrier', 'code', 'link', 'due', 'own' ] ) ) );
		// Known here before the marketplace's list says it; or a word that we do not know.
		if ( '' === $parcel['state'] || 'picking' === $was['state'] && 'new' === $parcel['state'] ) {
			$now['state'] = $was['state'];
		}
		if ( $now !== $was ) {
			$order->update_meta_data( self::META, $now );
			if ( 'wait' !== $parcel['state'] && ! $order->get_date_paid() && ! in_array( $target, [ '', 'cancelled' ], true ) ) {
				$order->set_date_paid( $parcel['at'] );
			}
			$order->save();
		}
		$moves = 'cancelled' === $target ? ! in_array( $status, [ 'completed', 'refunded', 'cancelled', 'failed' ], true ) : isset( self::RANK[ $status ], self::RANK[ $target ] ) && self::RANK[ $target ] > self::RANK[ $status ];
		if ( $moves ) {
			if ( 'pending' === $status && 'shipped' === $target ) {
				// First seen when it had left already: WooCommerce counts the stock on this step.
				$order->update_status( 'processing' );
			}
			$order->update_status( $target, isset( self::WHY[ $parcel['state'] ] ) ? sprintf( self::WHY[ $parcel['state'] ], self::name( $firm ) ) : '' );
		}
	}

	/* ------------------------------------------------------------ Goods and stock */

	/** Codes from there => the shop's product or variation with that stock code or barcode. */
	private static function ours( array $codes ): array {
		global $wpdb;
		$codes = array_values( array_unique( array_filter( array_map( 'strval', $codes ), static fn( $code ) => '' !== $code ) ) );
		$found = [];
		foreach ( array_chunk( $codes, 200 ) as $some ) {
			$marks = implode( ',', array_fill( 0, count( $some ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Many codes in one question; $marks holds placeholders only.
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT m.post_id AS id, m.meta_key AS name, m.meta_value AS code FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ( 'product', 'product_variation' ) AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				WHERE m.meta_key IN ( '_sku', '_global_unique_id' ) AND m.meta_value IN ( {$marks} ) ORDER BY m.meta_key ASC, m.post_id DESC",
				...$some
			) );
			// phpcs:enable
			foreach ( $rows as $row ) {
				// The stock code comes last and wins. A product that only holds its variations is not what was sold.
				if ( ! in_array( \WC_Product_Factory::get_product_type( (int) $row->id ), [ 'variable', 'grouped', 'external' ], true ) ) {
					$found[ mb_strtolower( $row->code ) ] = (int) $row->id;
				}
			}
		}
		$ids = [];
		foreach ( $codes as $code ) {
			if ( isset( $found[ mb_strtolower( $code ) ] ) ) {
				$ids[ $code ] = $found[ mb_strtolower( $code ) ];
			}
		}
		return $ids;
	}

	/** What can be sold of it, or null when the shop does not count it. */
	private static function count_of( \WC_Product $product ): ?int {
		if ( $product->managing_stock() ) {
			return min( self::MOST, max( 0, (int) floor( (float) $product->get_stock_quantity() ) ) );
		}
		return $product->is_in_stock() ? null : 0;
	}

	/** The goods there, page after page, beside the shop's own. */
	private static function goods( string $firm, float $end ) {
		$job = self::kept( $firm )['job'];
		if ( ! $job && self::kept( $firm )['stock'] && ( self::kept( $firm )['found']['at'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
			// Once a day everything is compared again: a change that was missed comes right by itself.
			$job = self::job( 'give' );
			self::keep( $firm, [ 'job' => $job ] );
		}
		while ( $job && microtime( true ) < $end ) {
			$page = ( self::FIRMS[ $firm ][0] )::goods( $job['next'] );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			$ids   = self::ours( array_merge( [], ...array_map( static fn( $one ) => [ $one['code'], $one['sku'] ], $page['list'] ) ) );
			$codes = [];
			foreach ( $page['list'] as $one ) {
				++$job['done'];
				$id = $ids[ $one['code'] ] ?? $ids[ $one['sku'] ] ?? 0;
				if ( $id ) {
					$codes[ $id ][ $one['code'] ] = (int) $one['stock'];
				} else {
					++$job['found']['loose'];
					count( $job['found']['list'] ) < self::LIST && $job['found']['list'][] = array_intersect_key( $one, array_flip( [ 'name', 'code', 'stock' ] ) );
				}
			}
			foreach ( $codes as $id => $list ) {
				$product = wc_get_product( $id );
				$product && $job['found'] = self::beside( $firm, $product, $list, $job );
			}
			$job['next'] = $page['next'];
			// Turned off or started over by the owner meanwhile: then this walk is worth nothing.
			wp_cache_delete( self::OPTION . $firm, 'options' );
			if ( ( self::kept( $firm )['job']['round'] ?? '' ) !== $job['round'] ) {
				self::soon( $firm, 5 );
				return true;
			}
			if ( '' === $page['next'] ) {
				self::clear( $firm, $job['round'] );
				self::keep( $firm, [ 'job' => null, 'found' => [ 'at' => time() ] + $job['found'] ] );
				return true;
			}
			self::keep( $firm, [ 'job' => $job ] );
		}
		$job && self::soon( $firm, 5 );
		return true;
	}

	private static function beside( string $firm, \WC_Product $product, array $list, array $job ): array {
		$found = $job['found'];
		$meta  = get_post_meta( $product->get_id(), self::GOODS . $firm, true );
		$codes = $list + ( is_array( $meta ) && $meta['round'] === $job['round'] ? $meta['codes'] : [] );
		update_post_meta( $product->get_id(), self::GOODS . $firm, [ 'round' => $job['round'], 'codes' => $codes ] );
		$found['matched'] += count( $list );
		$ours              = self::count_of( $product );
		if ( 'take' === $job['mode'] ) {
			$theirs = max( $codes );
			if ( $ours !== $theirs ) {
				self::$quiet = $firm;
				// Stock that the variations share belongs to the product above them: each keeps its own from now on.
				$product->set_manage_stock( true );
				$product->set_stock_quantity( $theirs );
				$product->save();
				self::$quiet = '';
			}
			return $found;
		}
		if ( null === $ours ) {
			$found['plain'] += count( $list );
			return $found;
		}
		foreach ( $list as $theirs ) {
			if ( $theirs === $ours ) {
				continue;
			}
			++$found['differ'];
			count( $found['changes'] ) < self::LIST && $found['changes'][] = [ 'name' => StoreAppApi::text( $product->get_name() ), 'ours' => $ours, 'theirs' => $theirs ];
			'give' === $job['mode'] && self::flag( $firm, $product->get_id() );
		}
		return $found;
	}

	/** Products that are no longer sold there. */
	private static function clear( string $firm, string $round ): void {
		global $wpdb;
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id AS id, meta_value AS mark FROM {$wpdb->postmeta} WHERE meta_key = %s", self::GOODS . $firm ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Every product that carries this mark.
			if ( ! str_contains( $row->mark, '"' . $round . '"' ) ) {
				delete_post_meta( (int) $row->id, self::GOODS . $firm );
				delete_post_meta( (int) $row->id, self::SEND . $firm );
			}
		}
	}

	private static function flag( string $firm, int $id ): void {
		update_post_meta( $id, self::SEND . $firm, (string) microtime( true ) );
	}

	/** WooCommerce has changed a product's stock, whoever did it. */
	public static function stocked( $product ): void {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		foreach ( array_keys( self::FIRMS ) as $firm ) {
			if ( $firm === self::$quiet || ! self::on( $firm ) || ! self::kept( $firm )['stock'] ) {
				continue;
			}
			// Variations may share the stock of the product above them.
			foreach ( [ $product->get_id(), ...( $product->is_type( 'variable' ) ? $product->get_children() : [] ) ] as $id ) {
				if ( get_post_meta( $id, self::GOODS . $firm, true ) ) {
					self::flag( $firm, $id );
					self::soon( $firm, 20 );
				}
			}
		}
	}

	/** The stock that has changed here goes there. A mark that was renewed meanwhile stays for the next round. */
	private static function send( string $firm, float $end ) {
		global $wpdb;
		$kept = self::kept( $firm );
		if ( ! $kept['stock'] || $kept['again'] > time() || $kept['job'] && 'take' === $kept['job']['mode'] ) {
			return true;
		}
		while ( microtime( true ) < $end ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id AS id, meta_value AS mark FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY meta_id ASC LIMIT 500", self::SEND . $firm ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The queue itself.
			if ( ! $rows ) {
				return true;
			}
			$items = [];
			foreach ( $rows as $row ) {
				wp_cache_delete( (int) $row->id, 'post_meta' );
				$product = wc_get_product( (int) $row->id );
				$count   = $product ? self::count_of( $product ) : null;
				$goods   = get_post_meta( (int) $row->id, self::GOODS . $firm, true );
				foreach ( null === $count || ! is_array( $goods ) ? [] : array_keys( $goods['codes'] ) as $code ) {
					$items[ (string) $code ] = $count;
				}
			}
			$batches = $items ? ( self::FIRMS[ $firm ][0] )::send( $items ) : [];
			if ( is_wp_error( $batches ) ) {
				// Nothing is taken off the list. The very same numbers are refused for a quarter of an hour, so that alone is no trouble yet.
				$since = $kept['snag']['since'] ?? time();
				self::keep( $firm, [ 'again' => time() + 3 * MINUTE_IN_SECONDS, 'snag' => [ 'since' => $since, 'note' => $since < time() - 20 * MINUTE_IN_SECONDS ? (string) ( $batches->get_error_data()['note'] ?? '' ) : '' ] ] );
				return $batches;
			}
			foreach ( $rows as $row ) {
				delete_post_meta( (int) $row->id, self::SEND . $firm, $row->mark );
			}
			if ( $batches ) {
				self::keep( $firm, [ 'snag' => null, 'batches' => array_slice( [ ...self::kept( $firm )['batches'], ...array_map( static fn( $batch ) => [ $batch, time() ], $batches ) ], -20 ), 'bad' => array_values( array_filter( self::kept( $firm )['bad'], static fn( $one ) => ! isset( $items[ $one['code'] ] ) ) ) ] );
				self::soon( $firm, 60 );
			}
		}
		self::soon( $firm, 5 );
		return true;
	}

	/** The marketplace says later which of them it did not take. */
	private static function results( string $firm, float $end ) {
		$wait = [];
		foreach ( self::kept( $firm )['batches'] as [ $batch, $at ] ) {
			if ( $at > time() - 30 || microtime( true ) > $end ) {
				$wait[] = [ $batch, $at ];
				continue;
			}
			$said = ( self::FIRMS[ $firm ][0] )::result( $batch );
			if ( is_wp_error( $said ) && 'market_no' !== $said->get_error_message() ) {
				return $said;
			}
			if ( is_wp_error( $said ) || ! $said['done'] ) {
				$at > time() - 3 * HOUR_IN_SECONDS && $wait[] = [ $batch, $at ];
				continue;
			}
			if ( $said['bad'] ) {
				$ids = self::ours( array_column( $said['bad'], 'code' ) );
				$bad = array_map( static fn( $one ) => $one + [ 'name' => isset( $ids[ $one['code'] ] ) ? StoreAppApi::text( get_the_title( $ids[ $one['code'] ] ) ) : '' ], array_slice( $said['bad'], 0, self::LIST ) );
				self::keep( $firm, [ 'bad' => array_slice( [ ...$bad, ...self::kept( $firm )['bad'] ], 0, self::LIST ) ] );
			}
		}
		self::keep( $firm, [ 'batches' => $wait ] );
		return true;
	}

	/* ------------------------------------------------------------ An order's own page */

	private static function data( \WC_Order $order ): array {
		$data = $order->get_meta( self::META );
		return ( is_array( $data ) ? $data : [] ) + [ 'firm' => '', 'number' => '', 'package' => '', 'state' => '', 'changed' => 0, 'carrier' => '', 'code' => '', 'link' => '', 'due' => 0, 'own' => false, 'tax' => null, 'bill' => '', 'billnote' => '', 'billat' => 0 ];
	}

	/** Does this order belong to a marketplace? */
	public static function is( \WC_Order $order ): bool {
		return isset( self::FIRMS[ $order->get_created_via() ] ) && '' !== (string) $order->get_meta( self::PACKAGE );
	}

	/** The marketplace's name in a list, or ''. */
	public static function label( \WC_Order $order ): string {
		return self::is( $order ) ? self::name( $order->get_created_via() ) : '';
	}

	/** Being packed: the marketplace has been told. */
	public static function packing( \WC_Order $order ): bool {
		return self::is( $order ) && 'picking' === self::data( $order )['state'] && 'processing' === $order->get_status();
	}

	/** For the order's page, or null. */
	public static function of( \WC_Order $order ): ?array {
		if ( ! self::is( $order ) ) {
			return null;
		}
		$data  = self::data( $order );
		$loose = 0;
		foreach ( $order->get_items() as $item ) {
			$loose += $item instanceof \WC_Order_Item_Product && ! $item->get_product_id() ? 1 : 0;
		}
		return array_intersect_key( $data, array_flip( [ 'firm', 'number', 'state', 'carrier', 'code', 'link', 'due', 'own', 'bill', 'billnote' ] ) ) + [ 'name' => self::name( $data['firm'] ), 'loose' => $loose, 'pick' => 'new' === $data['state'] && 'processing' === $order->get_status() && self::on( $data['firm'] ) ];
	}

	/** Where it was sold, for the invoice; null for the shop's own orders. */
	public static function sold( \WC_Order $order ): ?array {
		if ( ! self::is( $order ) ) {
			return null;
		}
		$data = self::data( $order );
		return [ 'firm' => $data['firm'], 'name' => self::name( $data['firm'] ), 'url' => ( self::FIRMS[ $data['firm'] ][0] )::SITE, 'carrier' => $data['carrier'] ];
	}

	/** The buyer's side of an invoice, the number masked; null for the shop's own orders. */
	public static function tax( \WC_Order $order ): ?array {
		return self::is( $order ) ? ( self::data( $order )['tax'] ?: [ 'company' => '', 'office' => '', 'field' => '', 'masked' => '' ] ) + [ 'key' => '' ] : null;
	}

	/** The whole number, asked for there: '' when there is none, or when nobody answers. */
	public static function number( \WC_Order $order ): string {
		$data = self::data( $order );
		if ( '' === self::tax( $order )['field'] || ! self::on( $data['firm'] ) ) {
			return '';
		}
		if ( ! isset( self::$numbers[ $order->get_id() ] ) ) {
			$now = ( self::FIRMS[ $data['firm'] ][0] )::one( $data['package'], $data['number'] );
			self::$numbers[ $order->get_id() ] = is_array( $now ) ? (string) ( $now['tax']['number'] ?? '' ) : '';
		}
		return self::$numbers[ $order->get_id() ];
	}

	/** "Hazırlıyorum": the buyer cannot cancel by a tap any more, and the marketplace knows that it is on its way. */
	public static function pick( \WP_REST_Request $request ) {
		return StoreAppApi::alone( (int) $request['id'], static function () use ( $request ) {
			$order = StoreAppApi::load_order( (int) $request['id'] );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$page = self::of( $order );
			if ( ! $page || ! $page['pick'] ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$data  = self::data( $order );
			$class = self::FIRMS[ $data['firm'] ][0];
			$lines = [];
			foreach ( $order->get_items() as $item ) {
				$lines[] = [ 'id' => (string) $item->get_meta( self::LINE ), 'qty' => (int) $item->get_quantity() ];
			}
			$done = $class::pick( $data['package'], $lines );
			if ( is_wp_error( $done ) ) {
				// Lost on the way, done before or cancelled meanwhile: the parcel itself says it.
				$now = 'market_key' === $done->get_error_message() ? null : $class::one( $data['package'], $data['number'] );
				if ( ! is_array( $now ) || 'new' === $now['state'] ) {
					return $done;
				}
				self::move( $data['firm'], $order, $now );
				return StoreAppApi::order_detail( wc_get_order( $order->get_id() ) );
			}
			$order->update_meta_data( self::META, [ 'state' => 'picking' ] + self::data( $order ) );
			$order->save();
			$order->add_order_note( sprintf( '%s siparişin hazırlandığını biliyor.', $page['name'] ), 0, true );
			return StoreAppApi::order_detail( wc_get_order( $order->get_id() ) );
		} );
	}

	/* ------------------------------------------------------------ The invoice goes to the marketplace */

	/** For the page Fatura; null when there is nobody to send it to. */
	public static function bill_of( \WC_Order $order ): ?array {
		$data = self::data( $order );
		return self::is( $order ) ? [ 'firm' => $data['firm'], 'name' => self::name( $data['firm'] ), 'on' => self::on( $data['firm'] ), 'state' => $data['bill'], 'note' => $data['billnote'] ] : null;
	}

	/** The order has a new invoice file: the marketplace hands it to the buyer. */
	public static function billed( $id ): void {
		$order = wc_get_order( (int) $id );
		if ( $order instanceof \WC_Order && self::is( $order ) && self::on( self::data( $order )['firm'] ) ) {
			self::note_bill( $order, 'wait' );
			wp_schedule_single_event( time(), self::BILL, [ $order->get_id() ] );
		}
	}

	/** A marketplace that is away is waited for, for a day. */
	public static function later_bill( $id ): void {
		$done  = self::send_bill( (int) $id );
		$order = wc_get_order( (int) $id );
		if ( $order instanceof \WC_Order && is_wp_error( $done ) && in_array( $done->get_error_message(), [ 'market_down', 'changed' ], true ) ) {
			if ( self::data( $order )['billat'] > time() - DAY_IN_SECONDS ) {
				wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::BILL, [ (int) $id ] );
			} else {
				self::note_bill( $order, 'bad' );
			}
		}
	}

	private static function note_bill( \WC_Order $order, string $state, string $note = '' ): void {
		$order->update_meta_data( self::META, [ 'bill' => $state, 'billnote' => $note ] + ( 'wait' === $state ? [ 'billat' => time() ] : [] ) + self::data( $order ) );
		$order->save();
	}

	/** @return true|\WP_Error */
	private static function send_bill( int $id ) {
		return StoreAppApi::alone( $id, static function () use ( $id ) {
			$order = wc_get_order( $id );
			$class = '\\Codela\\Modules\\InvoicePdf\\Module';
			// A practice invoice is nobody's invoice.
			if ( ! $order instanceof \WC_Order || ! self::is( $order ) || ! class_exists( $class ) || 'sent' === self::data( $order )['bill'] || Invoices::practice( $order ) ) {
				return true;
			}
			$data = self::data( $order );
			$file = ( new $class( null ) )->app_bytes( $order );
			if ( ! self::on( $data['firm'] ) || ! is_string( $file ) ) {
				self::note_bill( $order, is_string( $file ) ? 'bad' : '' );
				return StoreAppApi::fail( is_string( $file ) ? 'market_key' : 'missing', 409 );
			}
			$made = Invoices::made( $order );
			$done = ( self::FIRMS[ $data['firm'] ][0] )::bill( [ 'package' => $data['package'], 'number' => $data['number'], 'file' => $file, 'link' => static fn() => self::bill_link( $order ), 'no' => $made['no'], 'at' => $made['at'] ] );
			if ( is_wp_error( $done ) ) {
				'market_down' === $done->get_error_message() || self::note_bill( $order, 'bad', (string) ( $done->get_error_data()['note'] ?? '' ) );
				return $done;
			}
			self::note_bill( $order, 'sent' );
			$order->add_order_note( sprintf( 'Fatura %s üzerinden alıcıya gitti.', self::name( $data['firm'] ) ), 0, true );
			return true;
		} );
	}

	/** A marketplace that wants a link gets one that nobody can guess; it opens this one invoice and nothing else. */
	private static function bill_link( \WC_Order $order ): string {
		$key = (string) $order->get_meta( self::DOOR );
		if ( '' === $key ) {
			$key = bin2hex( random_bytes( 24 ) );
			$order->update_meta_data( self::DOOR, $key );
			$order->save();
		}
		return rest_url( StoreAppApi::NS . '/market/bill/' . $order->get_id() . '-' . $key . '/fatura.pdf' );
	}

	/** The door behind that link. Without the file, or once the order has left the shop, there is nothing behind it. */
	public static function show_bill( \WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );
		$key   = $order instanceof \WC_Order && self::is( $order ) ? (string) $order->get_meta( self::DOOR ) : '';
		$class = '\\Codela\\Modules\\InvoicePdf\\Module';
		$file  = '' !== $key && hash_equals( $key, (string) $request['key'] ) && 'trash' !== $order->get_status() && class_exists( $class ) ? ( new $class( null ) )->app_bytes( $order ) : '';
		if ( ! is_string( $file ) || '' === $file ) {
			return new \WP_REST_Response( null, 404 );
		}
		add_filter( 'rest_pre_serve_request', static function ( $served, $result ) use ( $file ) {
			if ( $served || 200 !== $result->get_status() ) {
				return $served;
			}
			echo $file; // phpcs:ignore WordPress.Security.EscapeOutput -- A PDF, checked by the invoice module.
			return true;
		}, 10, 2 );
		return new \WP_REST_Response( null, 200, [ 'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="fatura.pdf"', 'Content-Length' => (string) strlen( $file ), 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'X-Content-Type-Options' => 'nosniff' ] );
	}

	/** "Gönder" on the page Fatura; the page itself says how it went. */
	public static function bill( \WP_REST_Request $request ) {
		$order = StoreAppApi::load_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( ! self::is( $order ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$done = self::send_bill( $order->get_id() );
		return is_wp_error( $done ) && 'market_no' !== $done->get_error_message() ? $done : StoreAppBill::show( $order->get_id() );
	}

	/* ------------------------------------------------------------ For the marketplaces */

	/** The marketplace's own words, for the person who asked. */
	public static function refuse( string $note ): \WP_Error {
		return new \WP_Error( 'panel_market_no', 'market_no', [ 'status' => 409, 'note' => mb_substr( trim( sanitize_text_field( html_entity_decode( $note, ENT_QUOTES | ENT_HTML5 ) ) ), 0, 240 ) ] );
	}

	/** An address as WooCommerce keeps it. */
	public static function address( array $given ): array {
		$clean = array_map( static fn( $value ) => mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, 200 ), $given );
		$code  = (int) ( $given['plate'] ?? 0 );
		$state = $code >= 1 && $code <= 81 ? sprintf( 'TR%02d', $code ) : '';
		if ( '' === $state && 'TR' === $clean['country'] ) {
			$fold  = static fn( string $name ): string => strtr( mb_strtolower( strtr( $name, [ 'İ' => 'i', 'I' => 'ı' ] ) ), [ 'ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c' ] );
			$state = (string) array_search( $fold( $clean['city'] ), array_map( static fn( $name ) => $fold( StoreAppApi::text( (string) $name ) ), (array) WC()->countries->get_states( 'TR' ) ), true );
		}
		$hood = $clean['neighborhood'];
		return [
			'first_name'   => $clean['first'],
			'last_name'    => $clean['last'],
			'company'      => $clean['company'],
			'address_1'    => $clean['line'],
			'address_2'    => $clean['more'],
			'city'         => $clean['district'],
			'state'        => $state ?: $clean['city'],
			'postcode'     => $clean['postcode'],
			'country'      => $clean['country'],
			'phone'        => $clean['phone'],
			// Often it stands in the address already.
			'neighborhood' => '' !== $hood && false === mb_stripos( $clean['line'], mb_substr( $hood, 0, 6 ) ) ? $hood : '',
		];
	}
}
