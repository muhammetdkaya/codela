<?php
/**
 * Stok gelince haber (2.1 P1-58): on a sold-out product the customer leaves an e-mail address and hears once when it
 * is back.
 *
 * The address is kept for this one message only: it goes when the message has gone, when half a year has passed, or
 * when the person asks. It is never a customer record and never a list for advertising.
 */

namespace Codela\Modules\BackInStock;

use Codela\Includes\StoreAppApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Waiting {

	private const LATER  = 'codela_waiting_send';
	private const SCHEMA = 'codela_waiting_schema';
	/** The owner may still be typing when the first piece is in. */
	private const PAUSE  = 2 * MINUTE_IN_SECONDS;
	private const KEEP   = 180 * DAY_IN_SECONDS;
	private const BATCH  = 25;
	private const TRIES  = 3;
	private const MOST   = 5000;
	/** Requests of one visitor in an hour. */
	private const HOURLY = 20;

	/** What has to work with the module off: a person's right to their data. */
	public static function boot(): void {
		add_filter( 'wp_privacy_personal_data_exporters', static fn( $list ) => (array) $list + [ 'codela-back-in-stock' => [ 'exporter_friendly_name' => __( 'Back in stock requests', 'codela-commerce-toolkit' ), 'callback' => [ self::class, 'export' ] ] ] );
		add_filter( 'wp_privacy_personal_data_erasers', static fn( $list ) => (array) $list + [ 'codela-back-in-stock' => [ 'eraser_friendly_name' => __( 'Back in stock requests', 'codela-commerce-toolkit' ), 'callback' => [ self::class, 'erase' ] ] ] );
	}

	public static function on(): bool {
		return codela_is_module_active( 'back-in-stock' );
	}

	public static function offer(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'init', [ self::class, 'install' ] );
		add_action( 'rest_api_init', [ self::class, 'register' ] );
		add_action( 'woocommerce_single_product_summary', [ self::class, 'on_product' ], 31 );
		add_action( 'woocommerce_product_set_stock_status', [ self::class, 'moved' ], 20, 2 );
		add_action( 'woocommerce_variation_set_stock_status', [ self::class, 'moved' ], 20, 2 );
		add_action( 'before_delete_post', [ self::class, 'gone' ] );
		add_action( self::LATER, [ self::class, 'send' ] );
		add_filter( 'woocommerce_email_classes', static function ( $list ) {
			require_once __DIR__ . '/class-email-back.php';
			return (array) $list + [ 'Codela_Email_Back' => new Email_Back() ];
		} );
	}

	/* ------------------------------------------------------------ The list */

	private static function table(): string {
		return $GLOBALS['wpdb']->prefix . 'codela_waiting';
	}

	private static function there(): bool {
		return '1' === (string) get_option( self::SCHEMA );
	}

	public static function install(): void {
		if ( self::there() ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . ' (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			email varchar(190) NOT NULL,
			asked_at bigint(20) unsigned NOT NULL,
			tries tinyint(3) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY person (product_id,email),
			KEY email (email)
		) ' . $wpdb->get_charset_collate() . ';' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ) === self::table() ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			update_option( self::SCHEMA, '1' );
		}
	}

	/** How many people wait for a product and its options. */
	public static function count( \WC_Product $product ): int {
		if ( ! self::on() || ! self::there() ) {
			return 0;
		}
		global $wpdb;
		$ids = array_map( 'intval', [ $product->get_id(), ...$product->get_children() ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; the numbers are integers.
		return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT email) FROM ' . self::table() . ' WHERE product_id IN (' . implode( ',', $ids ) . ')' );
	}

	/** For wp-admin: product => people, the most wanted first. */
	public static function most(): array {
		if ( ! self::there() ) {
			return [];
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table, no input.
		return array_map( 'intval', array_column( (array) $wpdb->get_results( 'SELECT product_id, COUNT(*) AS people FROM ' . self::table() . ' GROUP BY product_id ORDER BY people DESC LIMIT 50', ARRAY_A ), 'people', 'product_id' ) );
	}

	/* ------------------------------------------------------------ The product page */

	/** Sold out, still in the shop, and something that comes back. */
	private static function missing( $product ): bool {
		return $product instanceof \WC_Product && $product->is_type( [ 'simple', 'variable', 'variation' ] ) && 'publish' === get_post_status( $product->get_parent_id() ?: $product->get_id() ) && ! $product->is_in_stock();
	}

	public static function on_product(): void {
		global $product;
		if ( ! $product instanceof \WC_Product || ! $product->is_type( [ 'simple', 'variable' ] ) ) {
			return;
		}
		$whole = self::missing( $product );
		// Of a product with options, one may be sold out: the box waits until that one is chosen.
		if ( ! $whole && ! $product->is_type( 'variable' ) ) {
			return;
		}
		wp_enqueue_script( 'codela-back-in-stock', CODELA_PLUGIN_URL . 'modules/growth/back-in-stock/assets/waiting.js', [], CODELA_VERSION . '-' . filemtime( __DIR__ . '/assets/waiting.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_enqueue_style( 'codela-back-in-stock', CODELA_PLUGIN_URL . 'modules/growth/back-in-stock/assets/waiting.css', [], CODELA_VERSION . '-' . filemtime( __DIR__ . '/assets/waiting.css' ) );
		echo self::box( $whole ? $product->get_id() : 0, $whole ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
	}

	public static function box( int $id, bool $shown ): string {
		$mail = is_user_logged_in() ? wp_get_current_user()->user_email : '';
		return '<form class="codela-waiting" data-product="' . $id . '" data-to="' . esc_url( rest_url( StoreAppApi::NS . '/waiting' ) ) . '" data-wrong="' . esc_attr__( 'That did not work. Please try again.', 'codela-commerce-toolkit' ) . '"' . ( $shown ? '' : ' hidden' ) . '>'
			. '<p class="codela-waiting-head">' . esc_html__( 'Tell me when it is back', 'codela-commerce-toolkit' ) . '</p>'
			. '<div class="codela-waiting-line"><input type="email" name="email" required maxlength="190" autocomplete="email" inputmode="email" value="' . esc_attr( $mail ) . '" placeholder="' . esc_attr__( 'Your email', 'codela-commerce-toolkit' ) . '" aria-label="' . esc_attr__( 'Your email', 'codela-commerce-toolkit' ) . '"><button type="submit">' . esc_html__( 'Tell me', 'codela-commerce-toolkit' ) . '</button></div>'
			. '<input type="text" name="site" tabindex="-1" autocomplete="off" aria-hidden="true" class="codela-waiting-trap">'
			. '<p class="codela-waiting-note" role="status">' . esc_html__( 'We use your email only for this message and delete it afterwards.', 'codela-commerce-toolkit' ) . '</p></form>';
	}

	public static function register(): void {
		register_rest_route( StoreAppApi::NS, '/waiting', [
			'methods'             => 'POST',
			'callback'            => [ self::class, 'ask' ],
			'permission_callback' => '__return_true', // Any visitor of a sold-out product; limited below.
			'args'                => [
				'product' => [ 'type' => 'integer', 'required' => true, 'minimum' => 1 ],
				'email'   => [ 'type' => 'string', 'required' => true, 'maxLength' => 190 ],
				'site'    => [ 'type' => 'string', 'default' => '' ],
			],
		] );
	}

	public static function ask( \WP_REST_Request $request ) {
		$say  = static fn( string $text ) => [ 'said' => $text ];
		$no   = static fn( string $code, string $text, int $status ) => new \WP_Error( 'codela_waiting_' . $code, $text, [ 'status' => $status ] );
		$done = __( 'Done. We will write to you when it is back.', 'codela-commerce-toolkit' );
		// Filled in only by something that is not a person.
		if ( '' !== $request['site'] ) {
			return $say( $done );
		}
		$email = strtolower( sanitize_email( $request['email'] ) );
		if ( ! is_email( $email ) ) {
			return $no( 'email', __( 'Please check your email address.', 'codela-commerce-toolkit' ), 400 );
		}
		$product = wc_get_product( (int) $request['product'] );
		if ( ! self::missing( $product ) ) {
			return $product instanceof \WC_Product && $product->is_in_stock() && 'publish' === get_post_status( $product->get_parent_id() ?: $product->get_id() ) ? $say( __( 'It is back already. Refresh the page.', 'codela-commerce-toolkit' ) ) : $no( 'missing', __( 'That did not work. Please try again.', 'codela-commerce-toolkit' ), 404 );
		}
		$who  = 'codela_waiting_' . substr( hash_hmac( 'sha256', \WC_Geolocation::get_ip_address(), wp_salt( 'nonce' ) ), 0, 32 );
		$hits = (int) get_transient( $who );
		if ( $hits >= self::HOURLY ) {
			return $no( 'slow', __( 'That did not work. Please try again later.', 'codela-commerce-toolkit' ), 429 );
		}
		set_transient( $who, $hits + 1, HOUR_IN_SECONDS );
		self::install();
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE asked_at < %d', time() - self::KEEP ) );
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE product_id = %d', $product->get_id() ) ) >= self::MOST ) {
			return $no( 'full', __( 'That did not work. Please try again later.', 'codela-commerce-toolkit' ), 409 );
		}
		// The same answer for someone who has asked before: the form must not tell who waits.
		$kept = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::table() . ' (product_id,email,asked_at) VALUES (%d,%s,%d)', $product->get_id(), $email, time() ) );
		// phpcs:enable
		return false === $kept ? $no( 'failed', __( 'That did not work. Please try again.', 'codela-commerce-toolkit' ), 500 ) : $say( $done );
	}

	/* ------------------------------------------------------------ It is back */

	private static function waits( int $id ): bool {
		global $wpdb;
		return self::there() && (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::table() . ' WHERE product_id = %d LIMIT 1', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
	}

	public static function moved( $id, $status ): void {
		if ( 'outofstock' !== $status && self::waits( (int) $id ) ) {
			self::later( (int) $id, self::PAUSE );
		}
	}

	private static function later( int $id, int $wait ): void {
		if ( ! wp_next_scheduled( self::LATER, [ $id ] ) ) {
			wp_schedule_single_event( time() + $wait, self::LATER, [ $id ] );
		}
	}

	/** A part of the list at a time. Each line is taken off before its message goes, so nobody is written to twice. */
	public static function send( $id ): void {
		$id      = (int) $id;
		$product = wc_get_product( $id );
		if ( ! self::on() || ! self::there() || ! $product instanceof \WC_Product || ! $product->is_in_stock() || 'publish' !== get_post_status( $product->get_parent_id() ?: $id ) ) {
			return;
		}
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, email, asked_at, tries FROM ' . self::table() . ' WHERE product_id = %d ORDER BY id LIMIT %d', $id, self::BATCH ) );
		$mail = WC()->mailer()->get_emails()['Codela_Email_Back'] ?? null;
		if ( ! $rows || ! $mail instanceof Email_Back ) {
			return;
		}
		foreach ( $rows as $row ) {
			if ( ! $wpdb->delete( self::table(), [ 'id' => $row->id ] ) || (int) $row->asked_at < time() - self::KEEP ) {
				continue;
			}
			if ( $mail->is_enabled() && ! $mail->tell( $product, (string) $row->email ) ) {
				// The post is out of order: the rest waits for a better hour.
				if ( (int) $row->tries + 1 < self::TRIES ) {
					$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::table() . ' (product_id,email,asked_at,tries) VALUES (%d,%s,%d,%d)', $id, $row->email, $row->asked_at, (int) $row->tries + 1 ) );
				}
				self::later( $id, HOUR_IN_SECONDS );
				return;
			}
			$mail->is_enabled() && do_action( 'codela_shop_did', 'back' );
		}
		// phpcs:enable
		if ( count( $rows ) === self::BATCH ) {
			self::later( $id, MINUTE_IN_SECONDS );
		}
	}

	public static function gone( $id ): void {
		if ( self::there() && in_array( get_post_type( $id ), [ 'product', 'product_variation' ], true ) ) {
			$GLOBALS['wpdb']->delete( self::table(), [ 'product_id' => (int) $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/* ------------------------------------------------------------ A person's data */

	private static function of( string $email ): array {
		global $wpdb;
		return self::there() ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, product_id, asked_at FROM ' . self::table() . ' WHERE email = %s', strtolower( $email ) ) ) : []; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
	}

	public static function export( $email ): array {
		return [
			'data' => array_map( static fn( $row ) => [
				'group_id'    => 'codela-back-in-stock',
				'group_label' => __( 'Back in stock requests', 'codela-commerce-toolkit' ),
				'item_id'     => 'waiting-' . $row->id,
				'data'        => [
					[ 'name' => __( 'Product', 'codela-commerce-toolkit' ), 'value' => get_the_title( (int) $row->product_id ) ],
					[ 'name' => __( 'Date', 'codela-commerce-toolkit' ), 'value' => wp_date( 'Y-m-d H:i', (int) $row->asked_at ) ],
				],
			], self::of( (string) $email ) ),
			'done' => true,
		];
	}

	public static function erase( $email ): array {
		$gone = 0;
		foreach ( self::of( (string) $email ) as $row ) {
			$gone += (int) $GLOBALS['wpdb']->delete( self::table(), [ 'id' => $row->id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return [ 'items_removed' => $gone > 0, 'items_retained' => false, 'messages' => [], 'done' => true ];
	}
}
