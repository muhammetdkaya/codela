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
	/** What the site does: a shop sells, a `service` site is asked for offers. Only the site's administrator changes it. */
	public const KIND    = 'store_app_kind';
	/** The doors a service site has. Everything of the shop stays recorded, and closed. */
	private const SERVICE = '~^(?:home|counts|notices|requests(?:/.+)?|contents(?:/.+)?|photos|storefront(?:/.+)?|settings(?:/(?:store|status|contact))?|technical|phones(?:/.+)?|team(?:/.+)?|history)$~';
	private const STAGE = 'codela_panel_stage';
	/** Orders after which looking back says something. */
	private const GROWN = 10;

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		if ( is_admin() ) {
			require_once __DIR__ . '/store-app-door.php';
			StoreAppDoor::boot();
		}
		add_action( 'parse_request', [ self::class, 'dispatch' ], 1 );
		add_action( 'rest_api_init', [ StoreAppApi::class, 'register' ] );
		StoreAppCoupons::boot();
		StoreAppLink::boot();
		StoreAppPhone::boot();
		StoreAppTeam::boot();
		StoreAppAccount::boot();
		StoreAppHistory::boot();
		StoreAppJobs::boot();
		foreach ( [ 'woocommerce_new_order', 'woocommerce_order_status_changed', 'woocommerce_order_refunded', 'woocommerce_delete_order', 'woocommerce_trash_order' ] as $hook ) {
			add_action( $hook, [ StoreAppApi::class, 'flush_day' ] );
		}
	}

	public static function enabled(): bool {
		$settings = get_option( 'codela_settings', [] );
		return is_array( $settings ) && ! empty( $settings[ self::SETTING ] ) && class_exists( 'WooCommerce' );
	}

	public static function service(): bool {
		$settings = get_option( 'codela_settings', [] );
		return is_array( $settings ) && 'service' === ( $settings[ self::KIND ] ?? '' );
	}

	/** Whether this kind of site has that door at all, whoever knocks. */
	public static function has( string $path ): bool {
		if ( 'settings/presets' === $path && self::service() ) {
			return current_user_can( 'manage_options' ) && codela_site_templates(); // The furnished shops are not for it; a template of its own may be.
		}
		return self::service() ? (bool) preg_match( self::SERVICE, $path ) : ! str_starts_with( $path, 'requests' );
	}

	/** A real page with this address always wins. */
	public static function path_available(): bool {
		return ! get_page_by_path( self::SLUG, OBJECT, [ 'page', 'post' ] );
	}

	public static function active(): bool {
		return self::enabled() && 'tr_TR' === get_locale() && self::path_available();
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
		if ( StoreAppPhone::serve( $path ) ) {
			exit;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url( $path ) ) );
			exit;
		}
		if ( ! StoreAppTeam::may_enter() ) {
			wp_die(
				esc_html__( 'This page is for the store owner.', 'codela-commerce-toolkit' ),
				esc_html__( 'My store', 'codela-commerce-toolkit' ),
				[ 'response' => 403, 'link_url' => esc_url( home_url( '/' ) ), 'link_text' => esc_html__( 'Back to the store', 'codela-commerce-toolkit' ) ]
			);
		}
		// A helper's day starts on the page of the duty.
		if ( '' === $path && '' !== StoreAppTeam::start( StoreAppTeam::duty() ) ) {
			wp_safe_redirect( self::url( StoreAppTeam::start( StoreAppTeam::duty() ) ) );
			exit;
		}
		/** Whoever runs the store for its owner may add a `note` (text, sub, warn, to) and the owner's `account` address; `to` names a page it brings itself. */
		$boot = (array) StoreAppTeam::with( static fn() => apply_filters( 'codela_store_app_boot', self::boot_data() ) );
		/** They may also bring pages: their own module in place of store-app/assets/own.js, and its styles. */
		self::page( (array) apply_filters( 'codela_store_app_page', [
			'boot'    => $boot,
			'modules' => self::modules(),
			'entry'   => self::asset( 'app.js' ),
			'label'   => self::service() ? 'Site menüsü' : 'Mağaza menüsü',
			'install' => StoreAppPhone::able(),
		] + self::menus( $boot['stage'], (bool) $boot['support'] ) ) );
	}

	/* ------------------------------------------------------------ A menu that grows with the shop */

	/**
	 * 1: being set up, 2: selling, 3: enough orders to look back on. It never goes back: a cancelled
	 * order or a closed shop does not take a page away again.
	 *
	 * @return array{stage:int,from:int,at:int} `from` and `at` say what joined last and when.
	 */
	public static function stage(): array {
		$kept = array_map( 'intval', (array) get_option( self::STAGE, [] ) ) + [ 'stage' => 0, 'from' => 0, 'at' => 0 ];
		if ( $kept['stage'] >= 3 ) {
			return $kept;
		}
		$orders = (int) array_sum( array_map( 'wc_orders_count', StoreAppApi::live_statuses() ) );
		$open   = StorePanel::is_launched() && apply_filters( 'codela_store_app_opens', true );
		$next   = self::grow( $kept, $orders, $open );
		if ( $next !== $kept ) {
			update_option( self::STAGE, $next, false );
		}
		return $next;
	}

	private static function grow( array $kept, int $orders, bool $open ): array {
		$now = $orders >= self::GROWN ? 3 : ( $open || $orders ? 2 : 1 );
		// A shop that comes with its orders has nothing new to be shown.
		return $now > $kept['stage'] ? [ 'stage' => $now, 'from' => $kept['stage'], 'at' => $kept['stage'] ? time() : 0 ] : $kept;
	}

	/** The first order changes the middle tab. The side menu never repeats it. */
	private static function menus( int $stage, bool $support ): array {
		$me = [ 'hesabim' => [ 'Profil ve görünüm', 'people' ] ];
		// A helper has the pages of the duty and nothing beside them.
		switch ( StoreAppTeam::narrow() ) {
			case 'cargo':
				return [ 'tabs' => [ 'siparisler' => [ 'Siparişler', 'bag', false, 'ready' ], 'hesabim' => [ 'Profil', 'people' ] ], 'menu' => [] ];
			case 'products':
				return [ 'tabs' => [ 'urunler' => [ 'Ürünler', 'box' ], 'hesabim' => [ 'Profil', 'people' ] ], 'menu' => [] ];
			case 'support':
				return [ 'tabs' => [ 'mesajlar' => [ 'Mesajlar', 'inbox', ! $support, 'waiting' ], 'siparisler' => [ 'Siparişler', 'bag' ], 'musteriler' => [ 'Müşteriler', 'people' ] ], 'menu' => [ 'urunler/yorumlar' => [ 'Yorumlar', 'star' ] ] + $me ];
		}
		if ( self::service() ) {
			return [
				'tabs' => [ '' => [ 'Panel', 'home' ], 'talepler' => [ 'Talepler', 'inbox', false, 'asked' ], 'vitrin/icerik' => [ 'Sayfalar', 'doc' ] ],
				'menu' => [ 'ayarlar' => [ 'Ayarlar', 'settings' ] ],
			];
		}
		$orders = [ 'siparisler' => [ 'Siparişler', 'bag', false, 'ready' ] ];
		$shop   = [ 'vitrin' => [ 'Vitrin', 'brush' ] ];
		return [
			'tabs' => [ '' => [ 'Panel', 'home' ] ] + ( $stage > 1 ? $orders : $shop ) + [ 'urunler' => [ 'Ürünler', 'box' ] ],
			'menu' => [ 'mesajlar' => [ 'Mesajlar', 'inbox', ! $support, 'waiting' ] ] + ( $stage > 1 ? [] : $orders ) + [
				'kampanyalar' => [ 'Kampanyalar', 'tag' ],
				'raporlar'    => [ 'Raporlar', 'chart' ],
				'musteriler'  => [ 'Müşteriler', 'people' ],
				'ayarlar'     => [ 'Ayarlar', 'settings', false, 'eksik' ],
			],
		];
	}

	/** Print a panel's document and stop. The parts are described in store-app/shell.php. */
	public static function page( array $codela_app ): void {
		$codela_app += [ 'styles' => [], 'tabs' => [], 'menu' => [], 'install' => false, 'ground' => '', 'places' => [], 'shade' => 'system' ];
		$codela_app['boot']['shade'] = $codela_app['shade'];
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
		foreach ( [ 'api', 'icons', 'ui', 'dock', 'machine', 'photo', 'home', 'orders', 'products', 'goods', 'settings', 'storefront', 'modules', 'topics', 'outbox', 'automations', 'tune', 'money', 'people', 'chart', 'reports', 'figures', 'xlsx', 'rules', 'contents', 'requests', 'campaigns', 'refund', 'edit', 'bill', 'new', 'carts', 'soon', 'parts', 'team', 'reviews', 'notices', 'link', 'brain', 'history', 'ideas', 'phone', 'own' ] as $name ) {
			$map[ 'codela-panel/' . $name ] = self::asset( $name . '.js' );
		}
		foreach ( StoreAppConnections::scripts() as $name => $file ) {
			$map[ 'codela-panel/' . $name ] = add_query_arg( 'v', CODELA_VERSION . '-' . (string) filemtime( CODELA_PLUGIN_DIR . $file ), CODELA_PLUGIN_URL . $file );
		}
		return $map;
	}

	/** Whether the store has ever had an order: pages that live on orders wait for the first one. */
	public static function sold(): bool {
		return (bool) wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'return' => 'ids' ] );
	}

	/** What the app needs before its first request. Nothing here is secret beyond the signed-in user's own nonce. */
	public static function boot_data(): array {
		$user   = wp_get_current_user();
		$stage  = self::stage();
		$narrow = StoreAppTeam::narrow();
		return StoreAppApi::counts() + StoreAppConnections::flags( $narrow ) + [
			'root'     => esc_url_raw( rest_url( StoreAppApi::NS . '/panel/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'base'     => (string) wp_parse_url( self::url(), PHP_URL_PATH ),
			'store'    => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'user'     => $user->display_name,
			'home'     => esc_url_raw( home_url( '/' ) ),
			'look'     => esc_url_raw( codela_site_look() ),
			'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ),
			'decimals' => wc_get_price_decimals(),
			'comma'    => wc_get_price_decimal_separator(),
			'timezone' => wp_timezone_string(),
			'support'  => StoreAppPeople::support_on(),
			'links'    => ! $narrow,
			'carts'    => ! $narrow && StoreAppCarts::on(),
			'pickup'   => \Codela\Modules\StorePickup\Pickup::on(),
			// Whose panel this is: '' for the owner, else the duty of a helper. `team` says whether people can be invited.
			'duty'     => StoreAppTeam::duty(),
			'technical' => StoreAppTeam::technical(),
			'team'     => StoreAppTeam::duty() ? '' : ( StoreAppTeam::on() ? 'on' : 'soon' ),
			// Connections that do not work yet: a shop that sells never shows them to its owner.
			'preview'  => current_user_can( 'manage_options' ),
			'phone'    => StoreAppTeam::duty() ? null : StoreAppPhone::boot_data(),
			'service'  => self::service(),
			'stage'    => self::sold() ? max( 2, $stage['stage'] ) : 1,
			'admin'    => current_user_can( 'manage_options' ) ? admin_url() : '',
			'can'      => [
				'orders'   => current_user_can( 'edit_shop_orders' ),
				'products' => current_user_can( 'edit_products' ),
				'publish'  => current_user_can( 'publish_products' ),
				'upload'   => current_user_can( 'upload_files' ),
				'terms'    => current_user_can( 'manage_product_terms' ),
				'reviews'  => StoreAppReviews::on(),
			],
			'logout'   => html_entity_decode( wp_logout_url( home_url( '/' ) ) ),
		];
	}
}
