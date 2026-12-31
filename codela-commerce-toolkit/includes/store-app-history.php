<?php
/**
 * Değişiklik geçmişi: who changed what in the panel, and when (P1-71).
 *
 * Every door of the panel that changes something is named in LINES, or in QUIET with the ones that change nothing
 * worth telling. What was sent is never kept: only a short word for the change, the order's number or the product's
 * name, and for a product's price and stock the old and the new value. No customer is named here.
 *
 * The same small table holds what the shop did by itself (no account and a known job code); StoreAppJobs writes and reads that part.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- A table of its own; its name is WordPress's prefix and a constant, every value is prepared.
final class StoreAppHistory {

	private const SCHEMA = 'codela_panel_log_schema';
	public const DAYS    = 90;
	private const MOST   = 5000;
	private const PAGE   = 40;

	/**
	 * Path => [ word, what it is about, the field that finishes the word, the firm ].
	 * order, product: compared before and after. post: written down only when it is different afterwards.
	 * options: only when a setting was really written.
	 */
	private const LINES = [
		'orders/(?P<id>\d+)'                                       => [ 'order.%s', 'order', 'do' ],
		'orders/new'                                               => [ 'order.new', 'made' ],
		'orders/(?P<id>\d+)/edit'                                  => [ 'order.edit', 'order' ],
		'orders/(?P<id>\d+)/refund'                                => [ 'order.refund', 'order' ],
		'orders/(?P<id>\d+)/bill'                                  => [ 'bill.put', 'order' ],
		'orders/(?P<id>\d+)/bill/make'                             => [ 'bill.make', 'order' ],
		'orders/(?P<id>\d+)/bill/send'                             => [ 'bill.send', 'order' ],
		'orders/(?P<id>\d+)/bill/remove'                           => [ 'bill.remove', 'order' ],
		'orders/(?P<id>\d+)/bill/drop'                             => [ 'bill.drop', 'order' ],
		'orders/(?P<id>\d+)/label/buy'                             => [ 'label.buy', 'order' ],
		'orders/(?P<id>\d+)/label/cancel'                          => [ 'label.cancel', 'order' ],
		'orders/(?P<id>\d+)/market/pick'                           => [ 'market.pick', 'order' ],
		'orders/(?P<id>\d+)/market/bill'                           => [ 'market.bill', 'order' ],
		'products'                                                 => [ 'product.new', 'made' ],
		'products/(?P<id>\d+)'                                     => [ 'product', 'product' ],
		'products/(?P<id>\d+)/options'                             => [ 'product.options', 'product' ],
		'products/(?P<id>\d+)/kind'                                => [ 'product.kind', 'product' ],
		'products/(?P<id>\d+)/file'                                => [ 'product.file', 'product' ],
		'products/(?P<id>\d+)/file/drop'                           => [ 'product.file', 'product' ],
		'products/(?P<id>\d+)/google'                              => [ 'product.google', 'product' ],
		'bring/go'                                                 => [ 'bring.go', '' ],
		'bring/undo'                                               => [ 'bring.undo', '' ],
		'reviews/(?P<id>\d+)'                                      => [ 'review.%s', '', 'do' ],
		'messages/(?P<id>\d+)'                                     => [ 'message.%s', 'message', 'to' ],
		'messages/(?P<id>\d+)/cargo'                               => [ 'message.cargo', 'message' ],
		'messages/(?P<ticket>\d+)/cargo/label/buy'                 => [ 'message.label', 'message' ],
		'messages/(?P<ticket>\d+)/cargo/label/cancel'              => [ 'message.unlabel', 'message' ],
		'carts/(?P<id>\d+)/remind'                                 => [ 'cart.remind', '' ],
		'carts/(?P<id>\d+)/remove'                                 => [ 'cart.remove', '' ],
		'coupons'                                                  => [ 'coupon.new', 'made' ],
		'coupons/(?P<id>\d+)'                                      => [ 'coupon.edit', 'post' ],
		'coupons/(?P<id>\d+)/remove'                               => [ 'coupon.remove', 'gone' ],
		'rules'                                                    => [ 'rule.new', '' ],
		'rules/(?P<id>\d+)'                                        => [ 'rule.edit', 'options' ],
		'rules/(?P<id>\d+)/remove'                                 => [ 'rule.remove', '' ],
		'rules/open'                                               => [ 'module.on', '', '', 'basket-rules' ],
		'contents'                                                 => [ 'content.new', 'made' ],
		'contents/(?P<id>\d+)'                                     => [ 'content.edit', 'post' ],
		'contents/(?P<id>\d+)/remove'                              => [ 'content.remove', 'gone' ],
		'requests/(?P<id>\d+)'                                     => [ 'request.%s', 'action', 'to' ],
		'storefront/logo'                                          => [ 'look.logo', 'options' ],
		'storefront/accent'                                        => [ 'look.accent', 'options' ],
		'storefront/look'                                          => [ 'look.look', 'options' ],
		'storefront/pages/(?P<id>\d+)'                             => [ 'look.section', 'post' ],
		'storefront/pages/(?P<id>\d+)/order'                       => [ 'look.order', 'post' ],
		'settings/store'                                           => [ 'set.store', 'options' ],
		'settings/status'                                          => [ 'shop.%s', 'options', 'open' ],
		'settings/contact'                                         => [ 'set.contact', 'options' ],
		'settings/seller'                                          => [ 'set.seller', 'options' ],
		'settings/etbis'                                           => [ 'set.etbis', 'options' ],
		'payment/turn'                                             => [ 'pay.%s', 'options', 'on' ],
		'payment/accounts'                                         => [ 'set.account', 'options' ],
		'shipping'                                                 => [ 'set.shipping', 'options' ],
		'shipping/pickup'                                          => [ 'set.pickup', 'options' ],
		'modules/(?P<slug>[a-z0-9-]+)'                             => [ 'module.%s', 'options', 'on' ],
		'modules/(?P<slug>[a-z0-9-]+)/settings'                    => [ 'module.set', 'options' ],
		'quotes/(?P<id>\d+)'                                       => [ 'quote.answer', 'action' ],
		'outbox/(?P<id>\d+)'                                       => [ 'outbox.retry', 'action' ],
		'settings/presets'                                         => [ 'set.presets', 'options' ],
		'technical'                                                => [ 'set.technical', 'options' ],
		'settings/automations'                                     => [ 'set.automations', 'options' ],
		'settings/templates'                                       => [ 'set.templates', 'options' ],
		'modules/mail'                                             => [ 'set.mail', 'options' ],
		'reports/open'                                             => [ 'module.on', 'options' ],
		'reports/profit/costs'                                     => [ 'set.costs', 'options' ],
		'reports/profit/goods'                                     => [ 'set.goods', '' ],
		'team'                                                     => [ 'team.new', '' ],
		'team/(?P<id>\d+)'                                         => [ 'team.edit', 'member' ],
		'team/(?P<id>\d+)/access'                                  => [ 'team.access', 'member' ],
		'team/(?P<id>\d+)/again'                                   => [ 'team.again', 'member' ],
		'team/(?P<id>\d+)/remove'                                  => [ 'team.remove', 'member' ],
		'links/geliver'                                            => [ 'link.on', '', '', 'geliver' ],
		'links/geliver/remove'                                     => [ 'link.off', '', '', 'geliver' ],
		'links/sms'                                                => [ 'link.on', '', '', 'netgsm' ],
		'links/sms/remove'                                         => [ 'link.off', '', '', 'netgsm' ],
		'links/sms/header'                                         => [ 'link.set', 'options', '', 'netgsm' ],
		'links/sms/night'                                          => [ 'link.set', 'options', '', 'netgsm' ],
		'links/sms/news'                                           => [ 'link.set', 'options', '', 'netgsm' ],
		'links/kolaybi'                                            => [ 'link.on', '', '', 'kolaybi' ],
		'links/bizimhesap'                                         => [ 'link.on', '', '', 'bizimhesap' ],
		'links/parasut/return'                                     => [ 'link.on', '', '', 'parasut' ],
		'links/parasut/company'                                    => [ 'link.set', '', '', 'parasut' ],
		'links/biller/remove'                                      => [ 'link.off', '', '', 'biller' ],
		'links/visit/(?P<firm>[a-z]+)'                             => [ 'link.on', '' ],
		'links/visit/(?P<firm>[a-z]+)/remove'                      => [ 'link.off', '' ],
		'links/ads'                                                => [ 'link.set', 'options', '', 'ads' ],
		'links/goods'                                              => [ 'link.set', 'options', '', 'merchant' ],
		'links/card/(?P<firm>[a-z]+)'                              => [ 'link.on', '' ],
		'links/card/(?P<firm>[a-z]+)/show'                         => [ 'link.set', '' ],
		'links/card/(?P<firm>[a-z]+)/split'                        => [ 'link.set', '' ],
		'links/card/(?P<firm>[a-z]+)/practise'                     => [ 'link.set', '' ],
		'links/card/(?P<firm>[a-z]+)/remove'                       => [ 'link.off', '' ],
		'links/market/(?P<firm>[a-z0-9]+)'                         => [ 'link.on', '' ],
		'links/market/(?P<firm>[a-z0-9]+)/stock'                   => [ 'link.set', '' ],
		'links/market/(?P<firm>[a-z0-9]+)/remove'                  => [ 'link.off', '' ],
		'brain/ways'                                               => [ 'set.brain', 'options' ],
		'brain/done/(?P<id>\d+)/undo'                              => [ 'brain.undo', '' ],
	];

	/** Doors that ask, prepare or look, change only the person's own screen, or pass the work on to a door above. */
	public const QUIET = [
		'brain', 'brain/do', 'notices', 'photos', 'phones', 'phones/test', 'phones/(?P<id>[a-f0-9]{16})/remove', 'settings/notices',
		'orders/(?P<id>\d+)/label', 'messages/(?P<ticket>\d+)/cargo/label', 'orders/(?P<id>\d+)/bill/next',
		'bring/market', 'bring/file', 'bring/items', 'bring/shopier', 'bring/step', 'bring/stop',
		'links/geliver/test', 'links/sms/try', 'links/parasut', 'links/market/(?P<firm>[a-z0-9]+)/work', 'links/market/(?P<firm>[a-z0-9]+)/match',
	];

	/** Written by WordPress for itself, whatever the person did. */
	private const NOISE = '/^(_transient|_site_transient|cron$|rewrite_rules$|action_scheduler|codela_panel_log_schema$)/';

	private static bool $wrote = false;

	public static function register(): void {
		StoreAppApi::route( 'history', 'GET', 'lines', StorePanel::CAP, [ 'page' => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 200 ] ], self::class );
	}

	public static function knows( string $path ): bool {
		return isset( self::LINES[ $path ] );
	}

	/* ------------------------------------------------------------ Its table */

	/** The WordPress tools must also work after the panel is switched off. */
	public static function boot(): void {
		add_filter( 'wp_privacy_personal_data_exporters', static fn( $list ) => (array) $list + [
			'codela-panel-log' => [ 'exporter_friendly_name' => __( 'Store activity', 'codela-commerce-toolkit' ), 'callback' => [ self::class, 'export' ] ],
		] );
		add_filter( 'wp_privacy_personal_data_erasers', static fn( $list ) => (array) $list + [
			'codela-panel-log' => [ 'eraser_friendly_name' => __( 'Store activity', 'codela-commerce-toolkit' ), 'callback' => [ self::class, 'erase' ] ],
		] );
	}

	private static function account( string $email ): int {
		if ( '1' !== (string) get_option( self::SCHEMA ) || ! is_email( $email ) ) {
			return 0;
		}
		return (int) ( get_user_by( 'email', $email )->ID ?? 0 );
	}

	/** No order, product, other person's identity or settings in the export. */
	public static function export( string $email, int $page = 1 ): array {
		$id   = self::account( $email );
		$rows = $id ? self::rows(
			"who = %d OR (thing = %d AND what LIKE 'team.%%')", [ $id, $id ],
			'id, at, who, what', 'ORDER BY id ASC LIMIT 51 OFFSET ' . ( max( 0, $page - 1 ) * 50 )
		) : [];
		$data = [];
		foreach ( array_slice( $rows, 0, 50 ) as $row ) {
			$data[] = [
				'group_id'    => 'codela-panel-log',
				'group_label' => __( 'Store activity', 'codela-commerce-toolkit' ),
				'item_id'     => 'codela-panel-log-' . $row->id,
				'data'        => [
					[ 'name' => __( 'Date', 'codela-commerce-toolkit' ), 'value' => wp_date( 'Y-m-d H:i:s T', (int) $row->at ) ],
					[ 'name' => (int) $row->who === $id ? __( 'Your action', 'codela-commerce-toolkit' ) : __( 'Team action on your account', 'codela-commerce-toolkit' ), 'value' => (string) $row->what ],
				],
			];
		}
		return [ 'data' => $data, 'done' => count( $rows ) <= 50 ];
	}

	/** Unlink just this account in one statement. A product/order can have the same number as a user. */
	public static function erase( string $email, int $page = 1 ): array {
		global $wpdb;
		$id = self::account( $email );
		$n  = $id ? $wpdb->query( $wpdb->prepare(
			'UPDATE ' . self::table() . " SET who = IF(who = %d, 0, who),
				thing = IF(thing = %d AND what LIKE 'team.%%', 0, thing)
				WHERE who = %d OR (thing = %d AND what LIKE 'team.%%')",
			$id, $id, $id, $id
		) ) : 0;
		return [
			'items_removed'  => $n > 0,
			'items_retained' => false === $n,
			'messages'       => false === $n ? [ __( 'Could not unlink the account from store activity.', 'codela-commerce-toolkit' ) ] : [],
			'done'           => true,
		];
	}

	private static function table(): string {
		return $GLOBALS['wpdb']->prefix . 'codela_panel_log';
	}

	/** Made when it is first needed: a shop without the panel has no use for it. */
	private static function there(): bool {
		if ( '1' === (string) get_option( self::SCHEMA ) ) {
			return true;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . ' (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			at int(10) unsigned NOT NULL,
			who bigint(20) unsigned NOT NULL DEFAULT 0,
			what varchar(40) NOT NULL,
			thing bigint(20) unsigned NOT NULL DEFAULT 0,
			info text NOT NULL,
			PRIMARY KEY  (id),
			KEY who_at (who,at)
		) ' . $wpdb->get_charset_collate() . ';' );
		$made = self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) );
		$made && update_option( self::SCHEMA, '1', true );
		return $made;
	}

	/** New rows with no actor belong to the shop. The privacy eraser may later unlink a person's account. */
	public static function write( int $who, string $what, int $thing = 0, array $info = [] ): void {
		if ( ! self::there() ) {
			return;
		}
		global $wpdb;
		$wpdb->insert( self::table(), [ 'at' => time(), 'who' => $who, 'what' => $what, 'thing' => $thing, 'info' => $info ? (string) wp_json_encode( $info, JSON_UNESCAPED_UNICODE ) : '' ], [ '%d', '%d', '%s', '%d', '%s' ] );
		// The old ones go now and then, and a busy shop keeps the newest.
		if ( 0 === $wpdb->insert_id % 50 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE at < %d OR id <= %d', time() - self::DAYS * DAY_IN_SECONDS, $wpdb->insert_id - self::MOST ) );
		}
	}

	/** @return array<int,object> */
	public static function rows( string $where, array $values, string $what = '*', string $rest = 'ORDER BY id DESC' ): array {
		global $wpdb;
		return self::there() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT $what FROM " . self::table() . " WHERE $where $rest", $values ) ) : [];
	}

	public static function forget( array $ids ): void {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		$ids && self::there() && $wpdb->query( 'DELETE FROM ' . self::table() . ' WHERE id IN (' . implode( ',', $ids ) . ')' );
	}

	/* ------------------------------------------------------- What is done */

	/** Do the work of a door and remember it. Whatever goes wrong here never spoils the work. */
	public static function follow( string $path, \WP_REST_Request $request, callable $run ) {
		$line = self::LINES[ $path ] ?? null;
		if ( ! $line ) {
			return $run();
		}
		[ $word, $kind, $end, $firm ] = $line + [ '', '', '', '' ];
		$id     = (int) ( $request['id'] ?? $request['ticket'] ?? 0 );
		$before = self::quietly( static fn() => self::look( $kind, $id ) );
		$marks  = [ 'updated_option', 'added_option', 'deleted_option', 'woocommerce_shipping_zone_method_added', 'woocommerce_shipping_zone_method_deleted', 'woocommerce_shipping_zone_method_status_toggled' ];
		$mark   = static function ( $name = '' ): void {
			self::$wrote = self::$wrote || ! is_string( $name ) || ! preg_match( self::NOISE, $name );
		};
		$was         = self::$wrote;
		self::$wrote = false;
		foreach ( $marks as $hook ) {
			add_action( $hook, $mark );
		}
		$previous = StoreAppChanges::begin();
		try {
			$answer = $run();
		} finally {
			$changes = StoreAppChanges::finish( $previous );
			foreach ( $marks as $hook ) {
				remove_action( $hook, $mark );
			}
			$wrote       = self::$wrote;
			self::$wrote = $was || $wrote;
		}
		if ( ! is_wp_error( $answer ) && ! ( $answer instanceof \WP_REST_Response && $answer->is_error() ) && ( 'options' !== $kind || $wrote ) ) {
			self::quietly( static function () use ( $word, $kind, $end, $firm, $request, $id, $before, $answer, $changes ): void {
				self::note( $word, $kind, $end, $firm, $request, $id, (array) $before, $answer, $changes );
			} );
		}
		return $answer;
	}

	private static function quietly( callable $run ) {
		try {
			return $run();
		} catch ( \Throwable $problem ) {
			return null;
		}
	}

	private static function note( string $word, string $kind, string $end, string $firm, \WP_REST_Request $request, int $id, array $before, $answer, array $changes ): void {
		$info = $changes ? [ 'changes' => $changes ] : [];
		if ( '' !== $end ) {
			$value = $request[ $end ];
			$word  = sprintf( $word, is_bool( $value ) ? ( $value ? 'on' : 'off' ) : ( '' === (string) $value ? 'reply' : sanitize_key( $value ) ) );
		}
		$of = '' !== $firm ? $firm : (string) ( $request['firm'] ?? $request['slug'] ?? $request['method'] ?? '' );
		if ( '' !== $of ) {
			$info['of'] = sanitize_key( $of );
		}
		if ( 'made' === $kind ) {
			$data = $answer instanceof \WP_REST_Response ? $answer->get_data() : $answer;
			$id   = is_array( $data ) ? (int) ( $data['id'] ?? 0 ) : 0;
			$kind = str_starts_with( $word, 'order' ) ? 'order' : ( str_starts_with( $word, 'product' ) ? 'product' : 'post' );
			$now  = self::look( $kind, $id );
		} elseif ( 'gone' === $kind ) {
			$now = $before;
		} else {
			$now = self::look( $kind, $id );
			if ( in_array( $kind, [ 'post', 'product' ], true ) ) {
				if ( $now === $before ) {
					return;
				}
				foreach ( [ 'price', 'sale', 'stock', 'visible' ] as $key ) {
					if ( array_key_exists( $key, $now ) && $now[ $key ] !== ( $before[ $key ] ?? null ) ) {
						$info[ $key ] = [ $before[ $key ] ?? null, $now[ $key ] ];
					}
				}
			}
			if ( 'order.refund' === $word ) {
				$info['sum'] = round( $now['back'] - ( $before['back'] ?? 0 ), 2 );
			} elseif ( 'order.edit' === $word && $now['total'] !== ( $before['total'] ?? null ) ) {
				$info['total'] = [ $before['total'] ?? null, $now['total'] ];
			}
		}
		$name = (string) ( $now['name'] ?? $before['name'] ?? '' );
		if ( '' !== $name ) {
			$info['name'] = mb_substr( $name, 0, 120 );
		}
		self::write( get_current_user_id(), $word, $id, $info );
	}

	/** What can be compared, and by what name it is known. */
	private static function look( string $kind, int $id ): array {
		if ( 'order' === $kind ) {
			$order = wc_get_order( $id );
			return $order instanceof \WC_Order ? [ 'name' => (string) $order->get_order_number(), 'total' => (float) $order->get_total(), 'back' => (float) $order->get_total_refunded() ] : [];
		}
		if ( 'product' === $kind ) {
			$product = wc_get_product( $id );
			return $product ? self::product( $product ) : [];
		}
		if ( in_array( $kind, [ 'post', 'gone' ], true ) ) {
			$post = get_post( $id );
			if ( ! $post ) {
				return [];
			}
			$meta = array_diff_key( (array) get_post_meta( $id ), [ '_edit_lock' => 1, '_edit_last' => 1 ] );
			return [ 'name' => StoreAppApi::text( $post->post_title ), 'same' => md5( (string) wp_json_encode( [ $post->post_title, $post->post_content, $post->post_excerpt, $post->post_status, $post->post_name, $meta ] ) ) ];
		}
		return [];
	}

	private static function product( \WC_Product $product ): array {
		$parts  = $product->is_type( 'variable' ) ? array_values( array_filter( array_map( 'wc_get_product', $product->get_children() ) ) ) : [];
		$sold   = $parts ?: [ $product ];
		$range  = static function ( string $get ) use ( $sold ): ?array {
			$all = array_map( 'floatval', array_filter( array_map( static fn( $one ) => $one->$get( 'edit' ), $sold ), static fn( $price ) => '' !== (string) $price ) );
			return $all ? array_values( array_unique( [ min( $all ), max( $all ) ] ) ) : null;
		};
		$counts = array_filter( array_map( static fn( $one ) => true === $one->get_manage_stock( 'edit' ) ? (int) $one->get_stock_quantity( 'edit' ) : null, $sold ), 'is_int' );
		$told   = [ 'name', 'price', 'regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'status', 'date_modified', 'date_created', 'total_sales', 'rating_counts', 'average_rating', 'review_count' ];
		return [
			'name'    => StoreAppApi::text( $product->get_name( 'edit' ) ),
			'price'   => $range( 'get_regular_price' ),
			'sale'    => $range( 'get_sale_price' ),
			'stock'   => $counts ? array_sum( $counts ) : null,
			'visible' => 'publish' === $product->get_status( 'edit' ),
			'same'    => md5( (string) wp_json_encode( array_map( static fn( $one ) => array_diff_key( $one->get_data(), array_flip( $told ) ), [ $product, ...$parts ] ) ) ),
			'each'    => md5( (string) wp_json_encode( array_map( static fn( $one ) => [ $one->get_id(), $one->get_regular_price( 'edit' ), $one->get_sale_price( 'edit' ), $one->get_stock_quantity( 'edit' ) ], $parts ) ) ),
		];
	}

	/* ------------------------------------------------------------ The page */

	public static function lines( \WP_REST_Request $request ): array {
		$rows = self::rows( 'NOT ' . StoreAppJobs::automatic() . ' AND at > %d', [ time() - self::DAYS * DAY_IN_SECONDS ], '*', 'ORDER BY id DESC LIMIT ' . ( self::PAGE + 1 ) . ' OFFSET ' . ( (int) $request['page'] - 1 ) * self::PAGE );
		return [
			'rows' => array_map( static function ( $row ): array {
				$user = get_userdata( (int) $row->who );
				$info = json_decode( (string) $row->info, true );
				$info = is_array( $info ) ? $info : [];
				if ( str_starts_with( $row->what, 'team.' ) && $row->thing ) {
					$info['name'] = (string) ( get_userdata( (int) $row->thing )->display_name ?? '' );
				}
				return [ 'id' => (int) $row->id, 'at' => (int) $row->at, 'who' => $user ? StoreAppApi::text( $user->display_name ) : '', 'what' => (string) $row->what, 'to' => self::to( (string) $row->what, (int) $row->thing ), 'info' => (object) $info ];
			}, array_slice( $rows, 0, self::PAGE ) ),
			'more' => count( $rows ) > self::PAGE,
			'team' => (int) ( self::rows( 'who > %d', [ 0 ], 'COUNT( DISTINCT who ) AS n', '' )[0]->n ?? 0 ) > 1,
		];
	}

	/** The page of the thing, while there is one. */
	private static function to( string $what, int $id ): string {
		$family = strtok( $what, '.' );
		if ( ! $id || str_ends_with( $what, '.remove' ) && 'bill' !== $family ) {
			return '';
		}
		return match ( true ) {
			in_array( $family, [ 'order', 'bill', 'label', 'market' ], true ) => is_wp_error( StoreAppApi::load_order( $id ) ) ? '' : "siparisler/$id",
			'product' === $family => is_wp_error( StoreAppApi::load_product( $id ) ) ? '' : "urunler/$id",
			'message' === $family => "mesajlar/$id",
			'content' === $family => in_array( get_post_status( $id ), [ 'publish', 'draft', 'private', 'pending', 'future' ], true ) ? "vitrin/icerik/$id" : '',
			'coupon' === $family  => in_array( get_post_status( $id ), [ 'publish', 'draft' ], true ) ? "kampanyalar/$id" : '',
			default               => '',
		};
	}
}
// phpcs:enable
