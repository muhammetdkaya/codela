<?php
/**
 * Store app: the owner's panel on the site itself, at /panel/ (2.1 P1-9).
 *
 * Opt-in and theme-independent. It adds no second store: products and orders
 * stay WooCommerce records, the role and its capabilities come from StorePanel,
 * and the wp-admin screens keep working whether the app is on or off.
 * Design: docs/2.1/magaza-uygulamasi.md.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreApp {

	public const SLUG    = 'panel';
	public const SETTING = 'store_app_enabled';

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'parse_request', [ self::class, 'dispatch' ], 1 );
		add_action( 'rest_api_init', [ StoreAppApi::class, 'register' ] );
		StoreAppCoupons::boot();
		StoreAppLink::boot();
		foreach ( [ 'woocommerce_new_order', 'woocommerce_order_status_changed', 'woocommerce_order_refunded', 'woocommerce_delete_order', 'woocommerce_trash_order' ] as $hook ) {
			add_action( $hook, [ StoreAppApi::class, 'flush_day' ] );
		}
	}

	public static function enabled(): bool {
		$settings = get_option( 'codela_settings', [] );
		return is_array( $settings ) && ! empty( $settings[ self::SETTING ] ) && class_exists( 'WooCommerce' );
	}

	/** A real page with this address always wins. */
	public static function path_available(): bool {
		return ! get_page_by_path( self::SLUG, OBJECT, [ 'page', 'post' ] );
	}

	public static function active(): bool {
		return self::enabled() && self::path_available();
	}

	public static function url( string $path = '' ): string {
		$path = trim( $path, '/' );
		return home_url( '/' . self::SLUG . '/' . ( '' === $path ? '' : $path . '/' ) );
	}

	/** The part of this request after a panel's address, or null when the request is for something else. */
	public static function requested_path( string $home ): ?string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared only, never printed.
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		$base = wp_parse_url( $home, PHP_URL_PATH );
		if ( ! is_string( $path ) || ! is_string( $base ) || ! str_starts_with( trailingslashit( $path ), $base ) ) {
			return null;
		}
		return trim( substr( trailingslashit( $path ), strlen( $base ) ), '/' );
	}

	public static function dispatch(): void {
		$path = self::requested_path( self::url() );
		if ( null === $path || ! self::active() ) {
			return;
		}
		self::mark_private();
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) {
			status_header( 405 );
			exit;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url( $path ) ) );
			exit;
		}
		if ( ! current_user_can( StorePanel::CAP ) ) {
			wp_die(
				esc_html__( 'This page is for the store owner.', 'codela-commerce-toolkit' ),
				esc_html__( 'My store', 'codela-commerce-toolkit' ),
				[ 'response' => 403, 'link_url' => esc_url( home_url( '/' ) ), 'link_text' => esc_html__( 'Back to the store', 'codela-commerce-toolkit' ) ]
			);
		}
		/** Whoever runs the store for its owner may add a `note` (text, sub, warn, to) and the owner's `account` address; `to` names a page it brings itself. */
		$boot = (array) apply_filters( 'codela_store_app_boot', self::boot_data() );
		/** They may also bring pages: their own module in place of store-app/assets/own.js, and its styles. */
		self::page( (array) apply_filters( 'codela_store_app_page', [
			'boot'    => $boot,
			'modules' => self::modules(),
			'entry'   => self::asset( 'app.js' ),
			'label'   => 'Mağaza menüsü',
			'tabs'    => [ '' => [ 'Panel', 'home' ], 'siparisler' => [ 'Siparişler', 'bag', false, 'ready' ], 'urunler' => [ 'Ürünler', 'box' ] ],
			'menu'    => [
				'mesajlar'    => [ 'Mesajlar', 'inbox', ! $boot['support'], 'waiting' ],
				'musteriler'  => [ 'Müşteriler', 'people', ! $boot['sold'] ],
				'raporlar'    => [ 'Raporlar', 'monitor', ! $boot['sold'] ],
				'kampanyalar' => [ 'Kampanyalar', 'tag', ! $boot['selling'] ],
				'vitrin'      => [ 'Vitrin', 'brush' ],
				'ayarlar'     => [ 'Ayarlar', 'settings' ],
			],
		] ) );
	}

	/** Print a panel's document and stop. The parts are described in store-app/shell.php. */
	public static function page( array $codela_app ): void {
		$codela_app += [ 'styles' => [], 'tabs' => [], 'menu' => [] ];
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			require CODELA_PLUGIN_DIR . 'store-app/shell.php';
		}
		exit;
	}

	/** Never cached, never indexed, never framed by another site. */
	public static function mark_private(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
		header( 'X-Frame-Options: SAMEORIGIN', true );
		header( 'Referrer-Policy: same-origin', true );
		// Brain listens only on this page, and only after the owner allows the microphone.
		header( 'Permissions-Policy: microphone=(self)', true );
	}

	/** Assets carry the file time, so a deployed change is never served from an old cache. */
	public static function asset( string $file ): string {
		$full = CODELA_PLUGIN_DIR . 'store-app/assets/' . $file;
		return add_query_arg( 'v', CODELA_VERSION . '-' . ( is_file( $full ) ? (string) filemtime( $full ) : '0' ), CODELA_PLUGIN_URL . 'store-app/assets/' . $file );
	}

	/** Module name => address, for the import map: every module is versioned on its own. */
	public static function modules(): array {
		$map = [];
		foreach ( [ 'api', 'icons', 'ui', 'dock', 'machine', 'photo', 'home', 'orders', 'products', 'settings', 'storefront', 'modules', 'money', 'people', 'chart', 'reports', 'campaigns', 'refund', 'notices', 'link', 'brain', 'own' ] as $name ) {
			$map[ 'codela-panel/' . $name ] = self::asset( $name . '.js' );
		}
		return $map;
	}

	/** Whether the store has ever had an order: pages that live on orders wait for the first one. */
	public static function sold(): bool {
		return (bool) wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'return' => 'ids' ] );
	}

	/** What the app needs before its first request. Nothing here is secret beyond the signed-in user's own nonce. */
	public static function boot_data(): array {
		$user = wp_get_current_user();
		return [
			'root'     => esc_url_raw( rest_url( StoreAppApi::NS . '/panel/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'base'     => (string) wp_parse_url( self::url(), PHP_URL_PATH ),
			'store'    => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'user'     => $user->display_name,
			'home'     => esc_url_raw( home_url( '/' ) ),
			'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ),
			'decimals' => wc_get_price_decimals(),
			'comma'    => wc_get_price_decimal_separator(),
			'timezone' => wp_timezone_string(),
			'ready'    => (int) wc_orders_count( 'processing' ),
			'waiting'  => StoreAppPeople::waiting(),
			'fresh'    => StoreAppNotices::fresh(),
			'support'  => StoreAppPeople::support_on(),
			'links'    => true,
			'sold'     => self::sold(),
			'selling'  => (bool) ( wp_count_posts( 'product' )->publish ?? 0 ),
			'can'      => [
				'orders'   => current_user_can( 'edit_shop_orders' ),
				'products' => current_user_can( 'edit_products' ),
				'publish'  => current_user_can( 'publish_products' ),
				'upload'   => current_user_can( 'upload_files' ),
				'terms'    => current_user_can( 'manage_product_terms' ),
			],
			'logout'   => html_entity_decode( wp_logout_url( home_url( '/' ) ) ),
		];
	}
}
