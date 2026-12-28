<?php
/**
 * How far the visitors of a day got: entered, looked at a product, filled a basket, went to pay, ordered (P1-66).
 *
 * Nothing is kept on the visitor's device and nobody can be recognised from what is kept here. Within a day a
 * person is a hash made with that day's secret; the secret is thrown away when the day ends, the hashes are
 * counted and deleted, and only five numbers a day stay.
 */

namespace Codela\Modules\VisitorCount;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- A table of its own; its name is WordPress's prefix and a constant, every value goes through prepare().
final class Steps {

	public const STEPS   = [ 'visit' => 1, 'product' => 2, 'cart' => 3, 'checkout' => 4, 'order' => 5 ];
	private const SCHEMA = 'codela_visitor_count_schema';
	private const SECRET = 'codela_visitor_count_day';
	private const BOTS   = '/bot|crawl|spider|slurp|preview|fetch|monitor|lighthouse|headless|curl|wget|python|java\/|facebookexternalhit|whatsapp/i';

	public static function on(): bool {
		return codela_is_module_active( 'visitor-count' );
	}

	public static function watch(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'init', [ self::class, 'install' ] );
		add_action( 'rest_api_init', [ self::class, 'register' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'script' ] );
		// The server sees these itself, so a cached page or a blocked script does not hide them.
		add_action( 'woocommerce_add_to_cart', static function (): void { self::seen( 'cart' ); } );
		add_action( 'template_redirect', [ self::class, 'on_checkout' ], 30 );
		add_action( 'woocommerce_checkout_order_processed', static function (): void { self::seen( 'order' ); } );
		add_action( 'woocommerce_store_api_checkout_order_processed', static function (): void { self::seen( 'order' ); } );
	}

	private static function table(): string {
		return $GLOBALS['wpdb']->prefix . 'codela_visit_steps';
	}

	public static function install(): void {
		if ( '1' === (string) get_option( self::SCHEMA ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . ' (
			day date NOT NULL,
			step tinyint(3) unsigned NOT NULL,
			who char(32) NOT NULL DEFAULT \'\',
			people int(10) unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY  (day,step,who)
		) ' . $wpdb->get_charset_collate() . ';' );
		if ( self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ) ) {
			update_option( self::SCHEMA, '1', true );
		}
	}

	public static function register(): void {
		// Called from cached pages by people who are not signed in: a nonce would be old there, and there is nothing to protect but a count.
		register_rest_route( 'codela/v1', '/seen', [
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'args'                => [ 'step' => [ 'type' => 'string', 'enum' => [ 'visit', 'product' ], 'required' => true ] ],
			'callback'            => static function ( \WP_REST_Request $request ) {
				self::seen( (string) $request['step'] );
				return new \WP_REST_Response( null, 204 );
			},
		] );
	}

	/** Whoever works in the shop is not its visitor. */
	private static function staff(): bool {
		return current_user_can( 'edit_posts' ) || current_user_can( 'manage_woocommerce' );
	}

	public static function script(): void {
		if ( is_admin() || is_preview() || is_customize_preview() || self::staff() ) {
			return;
		}
		wp_enqueue_script( 'codela-visitor-count', CODELA_PLUGIN_URL . 'modules/growth/visitor-count/assets/count.js', [], (string) filemtime( __DIR__ . '/assets/count.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_add_inline_script( 'codela-visitor-count', 'window.codelaCount=' . wp_json_encode( [ 'url' => rest_url( 'codela/v1/seen' ) ] ) . ';', 'before' );
	}

	public static function on_checkout(): void {
		if ( is_checkout() && ! is_wc_endpoint_url() && WC()->cart && ! WC()->cart->is_empty() && empty( $_SERVER['HTTP_SEC_PURPOSE'] ) ) {
			self::seen( 'checkout' );
		}
	}

	/** Once a day for each person and step. */
	public static function seen( string $step ): void {
		$agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
		if ( ! isset( self::STEPS[ $step ] ) || '' === $agent || preg_match( self::BOTS, $agent ) || self::staff() || '1' !== (string) get_option( self::SCHEMA ) ) {
			return;
		}
		global $wpdb;
		$day = wp_date( 'Y-m-d' );
		$who = substr( hash_hmac( 'sha256', \WC_Geolocation::get_ip_address() . '|' . $agent, self::secret( $day ) ), 0, 32 );
		// Whoever got further did enter: a count can start in the middle of a visit.
		foreach ( array_unique( [ 'visit', $step ] ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::table() . ' (day, step, who) VALUES (%s, %d, %s)', $day, self::STEPS[ $name ], $who ) );
		}
	}

	private static function secret( string $day ): string {
		$now = get_option( self::SECRET );
		if ( is_array( $now ) && $day === ( $now['day'] ?? '' ) ) {
			return (string) $now['secret'];
		}
		$now = [ 'day' => $day, 'secret' => bin2hex( random_bytes( 32 ) ) ];
		update_option( self::SECRET, $now, true );
		self::close( $day );
		return $now['secret'];
	}

	/** Days that ended keep their numbers and lose their people. */
	public static function close( string $today ): void {
		global $wpdb;
		$table = self::table();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT day, step, COUNT(*) AS people FROM $table WHERE who <> '' AND day < %s GROUP BY day, step", $today ) ) as $row ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO $table (day, step, who, people) VALUES (%s, %d, '', %d) ON DUPLICATE KEY UPDATE people = people + VALUES(people)", $row->day, $row->step, $row->people ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE day = %s AND step = %d AND who <> ''", $row->day, $row->step ) );
		}
	}

	/** The page of the panel with numbers of no real shop, for the module's preview: name, what stands beside it, share. */
	public static function sample(): array {
		$rows = [];
		foreach ( [ __( 'Entered the store', 'codela-commerce-toolkit' ) => 1420, __( 'Looked at a product', 'codela-commerce-toolkit' ) => 866, __( 'Added to cart', 'codela-commerce-toolkit' ) => 185, __( 'Went to checkout', 'codela-commerce-toolkit' ) => 85, __( 'Ordered', 'codela-commerce-toolkit' ) => 41 ] as $name => $people ) {
			$rows[] = [ $name, number_format_i18n( $people ), $people / 14.2 ];
		}
		return $rows;
	}

	/** People at each step since a day, and the first day there is a number for. */
	public static function count( string $from ): array {
		global $wpdb;
		$found = array_fill_keys( array_keys( self::STEPS ), 0 );
		if ( '1' !== (string) get_option( self::SCHEMA ) ) {
			return [ 'since' => '', 'steps' => $found ];
		}
		self::close( wp_date( 'Y-m-d' ) );
		$table = self::table();
		$names = array_flip( self::STEPS );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT step, SUM(people) AS people FROM $table WHERE day >= %s GROUP BY step", $from ) ) as $row ) {
			if ( isset( $names[ (int) $row->step ] ) ) {
				$found[ $names[ (int) $row->step ] ] = (int) $row->people;
			}
		}
		return [ 'since' => (string) $wpdb->get_var( "SELECT MIN(day) FROM $table" ), 'steps' => $found ];
	}
}
// phpcs:enable
