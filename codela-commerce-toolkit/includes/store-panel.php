<?php
/**
 * Mağazam: the store owner's simplified panel inside wp-admin (2.1 P1-5b).
 *
 * Design: docs/2.1/magazam-paneli.md. The owner role's capabilities are the
 * security boundary; trimming menus only keeps the panel simple. Products and
 * orders always stay WooCommerce records; native WooCommerce screens do the
 * heavy lifting and Codela renders only the overview, quick product form,
 * storefront and settings screens, all server-side.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StorePanel {

	public const ROLE            = 'codela_store_owner';
	public const CAP             = 'codela_manage_store';
	public const ROLE_OPTION     = 'codela_store_owner_role_hash';
	public const PAGE            = 'codela-magazam';
	public const PAGE_PRODUCT    = 'codela-magazam-urun';
	public const PAGE_STOREFRONT = 'codela-magazam-vitrin';
	public const PAGE_SETTINGS   = 'codela-magazam-ayarlar';
	public const SUMMARY_CACHE   = 'codela_store_panel_summary';

	/** Taken away from WooCommerce's shop_manager (see the design note for why). */
	public const REMOVED_CAPS = [ 'unfiltered_html', 'edit_users', 'edit_theme_options', 'import', 'export' ];

	/** Never granted, whatever shop_manager holds on this site. */
	public const FORBIDDEN_CAPS = [
		'manage_options', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'delete_plugins',
		'install_themes', 'switch_themes', 'edit_themes', 'update_themes', 'delete_themes', 'edit_files', 'update_core',
		'create_users', 'promote_users', 'delete_users', 'remove_users', 'customize', 'install_languages', 'update_languages',
		'resume_plugins', 'resume_themes', 'view_site_health_checks', 'manage_privacy_options',
		'manage_network', 'manage_sites', 'manage_network_users', 'manage_network_plugins', 'manage_network_themes',
		'manage_network_options', 'upgrade_network', 'setup_network',
	];

	/** WooCommerce screens the owner does not use: redirected or refused. */
	private const REDIRECTED_PAGES      = [ 'wc-admin', 'wc-reports' ];
	private const REFUSED_PAGES         = [ 'wc-status', 'wc-addons', 'codela-commerce-toolkit' ];
	private const BLOCKED_SETTINGS_TABS = [ 'advanced', 'integration' ];

	private static bool $booted = false;
	/** The checkout page this sign-in came from, before the theme sends every sign-in to My Account. */
	private static string $checkout = '';

	/** The class has no parent, so PHP declares it before this file runs; a class_exists() guard would skip boot(). */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_filter( 'user_has_cap', [ self::class, 'grant_admin_cap' ] );
		add_action( 'init', [ self::class, 'load_translations' ], 1 );
		add_action( 'init', [ self::class, 'maybe_sync_role' ], 20 );
		add_filter( 'login_redirect', [ self::class, 'login_redirect' ], 30, 3 );
		add_filter( 'woocommerce_login_redirect', [ self::class, 'remember_checkout' ], 1 );
		add_filter( 'woocommerce_login_redirect', [ self::class, 'back_to_checkout' ], 22 );
		add_filter( 'woocommerce_login_redirect', [ self::class, 'woocommerce_login_redirect' ], 30, 2 );
		add_filter( 'rest_request_after_callbacks', [ self::class, 'passkey_redirect' ], 10, 3 );
		add_action( 'template_redirect', [ self::class, 'friendly_url' ], 1 );
		foreach ( [ 'woocommerce_new_order', 'woocommerce_order_status_changed', 'woocommerce_delete_order', 'woocommerce_trash_order' ] as $hook ) {
			add_action( $hook, [ self::class, 'flush_summary' ] );
		}
		if ( ! is_admin() ) {
			add_action( 'admin_bar_menu', [ self::class, 'trim_admin_bar' ], 999 );
			return;
		}
		add_action( 'admin_menu', [ self::class, 'register_pages' ], 20 );
		add_action( 'admin_menu', [ self::class, 'trim_owner_menu' ], PHP_INT_MAX - 1 );
		// Refuse before WooCommerce resolves a hidden settings tab as a missing page.
		add_action( 'init', [ self::class, 'guard_owner_admin' ], 0 );
		add_action( 'admin_bar_menu', [ self::class, 'trim_admin_bar' ], 999 );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
		add_action( 'in_admin_header', [ self::class, 'quiet_notices' ], 1 );
		add_filter( 'parent_file', [ self::class, 'parent_file' ] );
		add_filter( 'woocommerce_settings_tabs_array', [ self::class, 'settings_tabs' ], PHP_INT_MAX );
		foreach ( [ 'product', 'storefront', 'settings', 'visibility', 'remove_demo' ] as $action ) {
			add_action( 'admin_post_codela_store_' . $action, [ self::class, 'handle_' . $action ] );
		}
	}

	/* ---------------------------------------------------------------- Role */

	public static function owner_caps(): array {
		$base = get_role( 'shop_manager' );
		if ( ! $base ) {
			return [];
		}
		$caps = array_filter( (array) $base->capabilities );
		foreach ( array_merge( self::REMOVED_CAPS, self::FORBIDDEN_CAPS ) as $cap ) {
			unset( $caps[ $cap ] );
		}
		$caps[ self::CAP ] = true;
		ksort( $caps );
		return $caps;
	}

	/** The role follows shop_manager: rebuilt only when the computed list changes. */
	public static function maybe_sync_role(): void {
		if ( ! is_admin() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! wp_doing_cron() ) {
			return;
		}
		$caps = self::owner_caps();
		if ( ! $caps ) {
			return;
		}
		$hash = md5( (string) wp_json_encode( $caps ) );
		$role = get_role( self::ROLE );
		if ( $role && $role->capabilities === $caps && get_option( self::ROLE_OPTION ) === $hash ) {
			return;
		}
		remove_role( self::ROLE );
		add_role( self::ROLE, __( 'Store owner', 'codela-commerce-toolkit' ), $caps );
		update_option( self::ROLE_OPTION, $hash, false );
	}

	public static function remove_role(): void {
		remove_role( self::ROLE );
		delete_option( self::ROLE_OPTION );
	}

	/** Administrators may open Mağazam without a stored change to their role. */
	public static function grant_admin_cap( $allcaps ) {
		if ( is_array( $allcaps ) && ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAP ] = true;
		}
		return $allcaps;
	}

	public static function is_owner( $user = null ): bool {
		$user = $user instanceof \WP_User ? $user : wp_get_current_user();
		return $user instanceof \WP_User && $user->exists()
			&& in_array( self::ROLE, (array) $user->roles, true )
			&& ! user_can( $user, 'manage_options' );
	}

	/* ------------------------------------------------------------ Routing */

	public static function url( string $page = self::PAGE, array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => $page ], $args ), admin_url( 'admin.php' ) );
	}

	/** Where the owner's day starts: the app when it is on, otherwise the wp-admin overview. */
	public static function home_url(): string {
		return class_exists( __NAMESPACE__ . '\\StoreApp' ) && StoreApp::active() ? StoreApp::url() : self::url();
	}

	public static function orders_url( string $status = '' ): string {
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			return admin_url( 'admin.php?page=wc-orders' . ( $status ? '&status=wc-' . rawurlencode( $status ) : '' ) );
		}
		return admin_url( 'edit.php?post_type=shop_order' . ( $status ? '&post_status=wc-' . rawurlencode( $status ) : '' ) );
	}

	public static function load_translations(): void {
		if ( 'tr_TR' === determine_locale() ) {
			load_textdomain( 'codela-commerce-toolkit', CODELA_PLUGIN_DIR . 'languages/codela-store-panel-tr_TR.mo' );
		}
	}

	/**
	 * Where a day starts after signing in, by role (docs/2.1/magaza-uygulamasi.md, P1-96).
	 * Runs after the theme's own redirects; a specific requested page is kept.
	 * On wp-login.php administrators keep WordPress's own destination.
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		return $user instanceof \WP_User && self::belongs( $user ) && self::is_default_destination( (string) ( $requested ?: $redirect_to ) )
			? self::start_url( $user ) : $redirect_to;
	}

	/** The storefront's My Account form, where the Storefront theme sends public logins. */
	public static function woocommerce_login_redirect( $redirect, $user ) {
		if ( ! $user instanceof \WP_User || ! self::is_default_destination( (string) $redirect ) ) {
			return $redirect;
		}
		if ( self::belongs( $user ) ) {
			$start = self::start_url( $user );
			// Already on the way to My Account: keep the theme's address, which passes a cached signed-out page.
			return untrailingslashit( $start ) === untrailingslashit( remove_query_arg( 'sf_quick_auth', (string) $redirect ) ) ? $redirect : $start;
		}
		// Somebody who asked for wp-admin itself gets it; only the account page is replaced.
		if ( self::is_admin_home( (string) $redirect ) ) {
			return $redirect;
		}
		// Nobody is sent to wp-admin from here: with the panel off an administrator stays on My Account.
		return StoreApp::active() && user_can( $user, 'manage_options' ) ? StoreApp::url() : $redirect;
	}

	/** Runs before the theme's redirect (5). */
	public static function remember_checkout( $redirect ) {
		self::$checkout = self::is_checkout_url( (string) $redirect ) ? (string) wp_validate_redirect( (string) $redirect, '' ) : '';
		return $redirect;
	}

	/** Whoever signs in while paying goes on paying, whatever their role. Runs after the theme's redirects (5, 20). */
	public static function back_to_checkout( $redirect ) {
		return '' !== self::$checkout && self::is_default_destination( (string) $redirect ) ? self::$checkout : $redirect;
	}

	/** The checkout and the pages under it (paying for an order). */
	private static function is_checkout_url( string $url ): bool {
		$path     = static fn( string $of ) => untrailingslashit( (string) wp_parse_url( $of, PHP_URL_PATH ) );
		$checkout = wc_get_page_id( 'checkout' ) > 0 ? $path( wc_get_checkout_url() ) : '';
		// With plain permalinks, or the checkout on the front page, its path says nothing.
		return '' !== $checkout && $checkout !== $path( home_url( '/' ) ) && str_starts_with( $path( $url ) . '/', $checkout . '/' );
	}

	/** The theme's passkey sign-in answers with an address instead of redirecting: the same rule decides it. */
	public static function passkey_redirect( $response, $handler, $request ) {
		if ( ! $response instanceof \WP_REST_Response || '/codela-storefront/v1/passkey/assert' !== $request->get_route() || ! is_user_logged_in() ) {
			return $response;
		}
		$data = $response->get_data();
		if ( is_array( $data ) && ! empty( $data['ok'] ) && is_string( $data['account_url'] ?? null ) ) {
			$from = (string) wp_get_raw_referer();
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce-owned filter.
			$data['account_url'] = (string) apply_filters( 'woocommerce_login_redirect', self::is_checkout_url( $from ) ? $from : $data['account_url'], wp_get_current_user() );
			$response->set_data( $data );
		}
		return $response;
	}

	/** The owner, or somebody with a duty in the open panel. */
	private static function belongs( \WP_User $user ): bool {
		return self::is_owner( $user ) || StoreApp::active() && '' !== StoreAppTeam::duty( $user );
	}

	/** Somebody whose way into the panel is switched off starts on My Account, not on a refusal. */
	private static function start_url( \WP_User $user ): string {
		return StoreApp::active() && ! StoreAppTeam::access( $user )['panel']
			? ( codela_account_url() ?: home_url( '/' ) ) : self::home_url();
	}

	private static function is_admin_home( string $url ): bool {
		return in_array( untrailingslashit( $url ), [ untrailingslashit( admin_url() ), admin_url( 'index.php' ) ], true );
	}

	private static function is_default_destination( string $url ): bool {
		// Storefront decorates the default account URL with a one-time login flag.
		$url = remove_query_arg( 'sf_quick_auth', $url );
		if ( '' === $url ) {
			return true;
		}
		$defaults = [ admin_url(), admin_url( 'index.php' ), home_url( '/' ) ];
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$defaults[] = wc_get_page_permalink( 'myaccount' );
		}
		// Compare the full target, including page_id on plain permalinks.
		foreach ( $defaults as $default ) {
			if ( $default && untrailingslashit( $url ) === untrailingslashit( $default ) ) {
				return true;
			}
		}
		return false;
	}

	/** /magazam/ opens the panel unless a real page owns that address. */
	public static function friendly_url(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( ( '' === $home ? 'magazam' : $home . '/magazam' ) === $path ) {
			wp_safe_redirect( self::home_url() );
			exit;
		}
	}

	public static function guard_owner_admin(): void {
		if ( ! self::is_owner() || wp_doing_ajax() ) {
			return;
		}
		global $pagenow;
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'index.php' === $pagenow || in_array( $page, self::REDIRECTED_PAGES, true ) ) {
			wp_safe_redirect( self::home_url() );
			exit;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$blocked = [ 'plugins.php', 'themes.php', 'site-editor.php', 'options-general.php', 'user-new.php', 'import.php', 'export.php', 'customize.php' ];
		if ( in_array( $pagenow, $blocked, true ) || in_array( $page, self::REFUSED_PAGES, true ) || ( 'wc-settings' === $page && in_array( $tab, self::BLOCKED_SETTINGS_TABS, true ) ) ) {
			wp_die( esc_html__( 'This screen is managed by your Codela administrator.', 'codela-commerce-toolkit' ), '', [ 'response' => 403, 'back_link' => true ] );
		}
	}

	public static function settings_tabs( $tabs ) {
		if ( is_array( $tabs ) && self::is_owner() ) {
			foreach ( self::BLOCKED_SETTINGS_TABS as $tab ) {
				unset( $tabs[ $tab ] );
			}
		}
		return $tabs;
	}

	/* --------------------------------------------------------------- Menu */

	public static function register_pages(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$title = __( 'My store', 'codela-commerce-toolkit' );
		add_menu_page( $title, $title, self::CAP, self::PAGE, [ self::class, 'render_home' ], 'dashicons-store', 3 );
		add_submenu_page( self::PAGE, $title, __( 'Overview', 'codela-commerce-toolkit' ), self::CAP, self::PAGE, [ self::class, 'render_home' ] );
		$storefront = __( 'Storefront', 'codela-commerce-toolkit' );
		$settings   = __( 'Store settings', 'codela-commerce-toolkit' );
		if ( self::is_owner() ) {
			add_menu_page( $storefront, $storefront, self::CAP, self::PAGE_STOREFRONT, [ self::class, 'render_storefront' ], 'dashicons-admin-appearance', 57 );
			add_menu_page( $settings, __( 'Settings', 'codela-commerce-toolkit' ), self::CAP, self::PAGE_SETTINGS, [ self::class, 'render_settings' ], 'dashicons-admin-generic', 58 );
		} else {
			add_submenu_page( self::PAGE, $storefront, $storefront, self::CAP, self::PAGE_STOREFRONT, [ self::class, 'render_storefront' ] );
			add_submenu_page( self::PAGE, $settings, $settings, self::CAP, self::PAGE_SETTINGS, [ self::class, 'render_settings' ] );
		}
		$quick = __( 'Quick add product', 'codela-commerce-toolkit' );
		if ( current_user_can( self::CAP ) ) {
			add_submenu_page( 'edit.php?post_type=product', $quick, __( 'Quick add', 'codela-commerce-toolkit' ), 'edit_products', self::PAGE_PRODUCT, [ self::class, 'render_product' ], 2 );
		}
	}

	/** Five headings for the owner: My store, Orders, Products, Storefront, Settings. */
	public static function trim_owner_menu(): void {
		if ( ! self::is_owner() ) {
			return;
		}
		global $menu, $submenu;
		$products = 'edit.php?post_type=product';
		$rename   = [
			'woocommerce' => [ __( 'Orders', 'codela-commerce-toolkit' ), 'dashicons-cart' ],
			$products     => [ __( 'Products', 'codela-commerce-toolkit' ), 'dashicons-products' ],
		];
		$keep = [ self::PAGE, 'woocommerce', $products, self::PAGE_STOREFRONT, self::PAGE_SETTINGS ];

		$orders = array_values( array_filter( (array) ( $submenu['woocommerce'] ?? [] ), static function ( $item ) {
			return in_array( $item[2] ?? '', [ 'wc-orders', 'edit.php?post_type=shop_order' ], true );
		} ) );
		if ( $orders ) {
			$submenu['woocommerce'] = $orders; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		} else {
			unset( $submenu['woocommerce'] );
			$keep = array_diff( $keep, [ 'woocommerce' ] );
		}

		$allowed_products = [ $products, self::PAGE_PRODUCT, 'edit-tags.php?taxonomy=product_cat&post_type=product' ];
		$product_items    = array_values( array_filter( (array) ( $submenu[ $products ] ?? [] ), static function ( $item ) use ( $allowed_products ) {
			return in_array( html_entity_decode( (string) ( $item[2] ?? '' ) ), $allowed_products, true );
		} ) );
		if ( current_user_can( 'edit_shop_coupons' ) ) {
			$product_items[] = [ __( 'Coupons', 'codela-commerce-toolkit' ), 'edit_shop_coupons', 'edit.php?post_type=shop_coupon' ];
		}
		$submenu[ $products ] = $product_items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride

		foreach ( (array) $menu as $position => $item ) {
			$slug = (string) ( $item[2] ?? '' );
			if ( ! in_array( $slug, $keep, true ) ) {
				unset( $menu[ $position ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				continue;
			}
			if ( isset( $rename[ $slug ] ) ) {
				$menu[ $position ][0] = $rename[ $slug ][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				$menu[ $position ][6] = $rename[ $slug ][1]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			}
		}
	}

	/** Coupons live under Products in the owner's menu. */
	public static function parent_file( $parent_file ) {
		global $submenu_file;
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( self::is_owner() && $screen && 'shop_coupon' === $screen->post_type ) {
			$submenu_file = 'edit.php?post_type=shop_coupon'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			return 'edit.php?post_type=product';
		}
		return $parent_file;
	}

	public static function trim_admin_bar( $bar ): void {
		if ( ! $bar instanceof \WP_Admin_Bar || ! self::is_owner() ) {
			return;
		}
		foreach ( [ 'wp-logo', 'updates', 'comments', 'new-content', 'customize', 'search', 'site-editor', 'edit-site' ] as $node ) {
			$bar->remove_node( $node );
		}
		if ( class_exists( 'WooCommerce' ) ) {
			$bar->add_node( [ 'id' => 'codela-magazam', 'title' => StoreApp::active() ? 'Codela' : esc_html__( 'My store', 'codela-commerce-toolkit' ), 'href' => self::home_url() ] );
		}
	}

	private static function is_panel_screen(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $page, [ self::PAGE, self::PAGE_PRODUCT, self::PAGE_STOREFRONT, self::PAGE_SETTINGS ], true );
	}

	/** Other plugins' notices stay off the owner's panel screens. */
	public static function quiet_notices(): void {
		if ( self::is_owner() && self::is_panel_screen() ) {
			foreach ( [ 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ] as $hook ) {
				remove_all_actions( $hook );
			}
		}
	}

	public static function enqueue(): void {
		if ( ! self::is_panel_screen() ) {
			return;
		}
		$version = defined( 'CODELA_VERSION' ) ? CODELA_VERSION : '1';
		wp_enqueue_style( 'codela-store-panel', CODELA_PLUGIN_URL . 'admin/assets/css/store-panel.css', [], $version );
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $page, [ self::PAGE_PRODUCT, self::PAGE_STOREFRONT ], true ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'codela-store-panel', CODELA_PLUGIN_URL . 'admin/assets/js/store-panel.js', [], $version, true );
		}
	}

	/* --------------------------------------------------------------- Data */

	private static function woo(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	public static function coming_soon_supported(): bool {
		return class_exists( '\Automattic\WooCommerce\Internal\ComingSoon\ComingSoonHelper' );
	}

	public static function is_launched(): bool {
		return ! self::coming_soon_supported() || 'yes' !== get_option( 'woocommerce_coming_soon', 'no' );
	}

	public static function enabled_gateways(): array {
		$names = [];
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( 'yes' === $gateway->enabled ) {
				$names[] = wp_strip_all_tags( (string) $gateway->get_title() );
			}
		}
		return $names;
	}

	/** Methods that would serve an Istanbul delivery, including the rest-of-world zone. */
	public static function turkey_shipping_methods(): array {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return [];
		}
		$zone = \WC_Shipping_Zones::get_zone_matching_package( [ 'destination' => [ 'country' => 'TR', 'state' => 'TR34', 'postcode' => '34000', 'city' => '' ] ] );
		$names = [];
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			$names[] = wp_strip_all_tags( (string) $method->get_title() );
		}
		return $names;
	}

	public static function store_info_complete(): bool {
		$country = (string) get_option( 'woocommerce_default_country', '' );
		return '' !== trim( (string) get_option( 'woocommerce_store_address', '' ) )
			&& false !== strpos( $country, ':' )
			&& is_email( (string) get_option( 'woocommerce_email_from_address', '' ) );
	}

	public static function has_own_product(): bool {
		return (bool) get_posts( [
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => [ [ 'key' => '_codela_demo_key', 'compare' => 'NOT EXISTS' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery
		] );
	}

	/**
	 * Template products split into those whose name, short description and price
	 * still match what the template wrote (removable) and those the owner changed
	 * (kept). Sales and stock changes do not count as edits. Errors lean towards keeping.
	 *
	 * @return array{removable: int[], kept: int[]}
	 */
	public static function demo_products(): array {
		$ids = get_posts( [
			'post_type'      => 'product',
			'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => '_codela_demo_key', // phpcs:ignore WordPress.DB.SlowDBQuery
		] );
		$items = [];
		if ( function_exists( 'codela_theme_demo_manifest' ) ) {
			try {
				foreach ( (array) ( codela_theme_demo_manifest()['products'] ?? [] ) as $item ) {
					$items[ (string) ( $item['key'] ?? '' ) ] = $item;
				}
			} catch ( \Throwable $error ) {
				$items = [];
			}
		}
		$result = [ 'removable' => [], 'kept' => [] ];
		foreach ( $ids as $id ) {
			$marker = (string) get_post_meta( $id, '_codela_demo_key', true );
			$pos    = strpos( $marker, ':product:' );
			if ( false === $pos ) {
				continue;
			}
			$item      = $items[ substr( $marker, $pos + 9 ) ] ?? null;
			$product   = wc_get_product( $id );
			$untouched = $product && is_array( $item )
				&& $marker === codela_theme_demo_key( 'product', (string) $item['key'] )
				&& get_post_meta( $id, '_codela_demo_ready', true )
				&& $product->get_name() === (string) ( $item['name'] ?? '' )
				&& trim( (string) $product->get_short_description() ) === trim( (string) ( $item['short_description'] ?? '' ) )
				&& ( ! $product->is_type( 'simple' ) || ! isset( $item['price'] ) || (float) $product->get_regular_price() === (float) $item['price'] );
			$result[ $untouched ? 'removable' : 'kept' ][] = (int) $id;
		}
		return $result;
	}

	/** Steps derive from real data; nothing else records progress. */
	public static function steps(): array {
		$demo  = self::demo_products();
		$steps = [
			'info'     => [ __( 'Business details', 'codela-commerce-toolkit' ), self::store_info_complete(), __( 'Add details', 'codela-commerce-toolkit' ), self::url( self::PAGE_SETTINGS ) ],
			'product'  => [ __( 'Your first product', 'codela-commerce-toolkit' ), self::has_own_product(), __( 'Add product', 'codela-commerce-toolkit' ), self::url( self::PAGE_PRODUCT ) ],
			'demo'     => [ __( 'Sample products', 'codela-commerce-toolkit' ), ! $demo['removable'] && ! $demo['kept'], '', '' ],
			'payment'  => [ __( 'Payment method', 'codela-commerce-toolkit' ), (bool) self::enabled_gateways(), __( 'Set up payments', 'codela-commerce-toolkit' ), admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ],
			'shipping' => [ __( 'Shipping', 'codela-commerce-toolkit' ), (bool) self::turkey_shipping_methods(), __( 'Set up shipping', 'codela-commerce-toolkit' ), admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ],
		];
		if ( self::coming_soon_supported() ) {
			$steps['launch'] = [ __( 'Launch your store', 'codela-commerce-toolkit' ), self::is_launched(), '', '' ];
		}
		return [ 'steps' => $steps, 'demo' => $demo ];
	}

	/** @return array{out: int, low: int} */
	public static function stock_counts(): array {
		global $wpdb;
		$table = isset( $wpdb->wc_product_meta_lookup ) ? $wpdb->wc_product_meta_lookup : $wpdb->prefix . 'wc_product_meta_lookup';
		$low   = max( 0, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) );
		$row   = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT SUM( l.stock_status = 'outofstock' AND p.post_type = 'product' ) AS out_count,
			        SUM( l.stock_status = 'instock' AND l.stock_quantity IS NOT NULL AND l.stock_quantity <= %d ) AS low_count
			   FROM {$table} l INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
			  WHERE p.post_status = 'publish' AND p.post_type IN ( 'product', 'product_variation' )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$low
		), ARRAY_A );
		return [ 'out' => (int) ( $row['out_count'] ?? 0 ), 'low' => (int) ( $row['low_count'] ?? 0 ) ];
	}

	/** At most three, never the same rule twice; they disappear once resolved (R01). Setup steps have their own card. */
	public static function priorities(): array {
		$cards      = [];
		$processing = (int) wc_orders_count( 'processing' );
		if ( $processing > 0 ) {
			/* translators: %d: order count */
			$cards[] = [ sprintf( _n( '%d order is waiting to be prepared', '%d orders are waiting to be prepared', $processing, 'codela-commerce-toolkit' ), $processing ), __( 'Prepare', 'codela-commerce-toolkit' ), self::orders_url( 'processing' ) ];
		}
		$on_hold = (int) wc_orders_count( 'on-hold' );
		if ( $on_hold > 0 ) {
			/* translators: %d: order count */
			$cards[] = [ sprintf( _n( '%d order is awaiting payment', '%d orders are awaiting payment', $on_hold, 'codela-commerce-toolkit' ), $on_hold ), __( 'Check', 'codela-commerce-toolkit' ), self::orders_url( 'on-hold' ) ];
		}
		$stock = self::stock_counts();
		if ( $stock['out'] > 0 ) {
			/* translators: %d: product count */
			$cards[] = [ sprintf( _n( '%d product is out of stock', '%d products are out of stock', $stock['out'], 'codela-commerce-toolkit' ), $stock['out'] ), __( 'View', 'codela-commerce-toolkit' ), admin_url( 'edit.php?post_type=product&stock_status=outofstock' ) ];
		} elseif ( $stock['low'] > 0 ) {
			/* translators: %d: product count */
			$cards[] = [ sprintf( _n( '%d product is running low', '%d products are running low', $stock['low'], 'codela-commerce-toolkit' ), $stock['low'] ), __( 'View', 'codela-commerce-toolkit' ), admin_url( 'edit.php?post_type=product' ) ];
		}
		return array_slice( $cards, 0, 3 );
	}

	public static function summary(): array {
		$cached = get_transient( self::SUMMARY_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$ids   = wc_get_orders( [
			'type'         => 'shop_order',
			'status'       => [ 'wc-processing', 'wc-completed', 'wc-on-hold' ],
			'date_created' => '>' . ( time() - 7 * DAY_IN_SECONDS ),
			'limit'        => 500,
			'return'       => 'ids',
		] );
		$total = 0.0;
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			$total += $order ? (float) $order->get_total() : 0.0;
		}
		$statuses = array_diff( array_keys( wc_get_order_statuses() ), [ 'wc-checkout-draft' ] );
		$data     = [
			'count'  => count( $ids ),
			'total'  => $total,
			'capped' => count( $ids ) >= 500,
			'recent' => array_map( 'intval', wc_get_orders( [ 'type' => 'shop_order', 'status' => $statuses, 'limit' => 5, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids' ] ) ),
		];
		set_transient( self::SUMMARY_CACHE, $data, 5 * MINUTE_IN_SECONDS );
		return $data;
	}

	public static function flush_summary(): void {
		delete_transient( self::SUMMARY_CACHE );
	}

	/** Template pages by the demo installer's record, with the front page as fallback. */
	public static function storefront_pages(): array {
		$state = defined( 'CODELA_DEMO_STATE' ) ? get_option( CODELA_DEMO_STATE, [] ) : [];
		$ids   = is_array( $state['page'] ?? null ) ? $state['page'] : [];
		if ( empty( $ids['home'] ) && 'page' === get_option( 'show_on_front' ) ) {
			$ids['home'] = (int) get_option( 'page_on_front' );
		}
		$labels = [
			'home'    => __( 'Home page', 'codela-commerce-toolkit' ),
			'about'   => __( 'About us', 'codela-commerce-toolkit' ),
			'contact' => __( 'Contact', 'codela-commerce-toolkit' ),
		];
		$pages = [];
		foreach ( $labels as $key => $label ) {
			$id = (int) ( $ids[ $key ] ?? 0 );
			if ( $id > 0 && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
				$pages[ $key ] = [ $label, $id ];
			}
		}
		return $pages;
	}

	/* ------------------------------------------------------------ Screens */

	private static function open( string $title, string $page ): void {
		echo '<div class="wrap cdl-store"><div class="cdl-store__head"><h1>' . esc_html( $title ) . '</h1>';
		echo '<a class="button" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View store', 'codela-commerce-toolkit' ) . '</a></div>';
		self::render_notice( $page );
	}

	private static function close(): void {
		echo '</div>';
	}

	private static function require_cap( string $cap ): void {
		if ( ! current_user_can( self::CAP ) || ! current_user_can( $cap ) || ! self::woo() ) {
			wp_die( esc_html__( 'You are not allowed to open this screen.', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
		}
	}

	private static function render_notice( string $page ): void {
		$code = isset( $_GET['codela_notice'] ) ? sanitize_key( wp_unslash( $_GET['codela_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $code ) {
			return;
		}
		$messages = [
			'saved'          => [ 'success', __( 'Saved.', 'codela-commerce-toolkit' ) ],
			'launched'       => [ 'success', __( 'Your store is now open to visitors.', 'codela-commerce-toolkit' ) ],
			'soon'           => [ 'success', __( 'Your store is in coming soon mode.', 'codela-commerce-toolkit' ) ],
			'product'        => [ 'success', __( 'Product saved.', 'codela-commerce-toolkit' ) ],
			'demo_removed'   => [ 'success', __( 'Untouched sample products were moved to the trash.', 'codela-commerce-toolkit' ) ],
			'invalid'        => [ 'error', __( 'Some fields are missing or invalid. Please check and try again.', 'codela-commerce-toolkit' ) ],
			'invalid_price'  => [ 'error', __( 'Enter a valid price. The sale price must be lower than the price.', 'codela-commerce-toolkit' ) ],
			'invalid_email'  => [ 'error', __( 'Enter a valid email address.', 'codela-commerce-toolkit' ) ],
			'invalid_logo'   => [ 'error', __( 'The logo must be an image.', 'codela-commerce-toolkit' ) ],
			'failed'         => [ 'error', __( 'The change could not be saved. Please try again.', 'codela-commerce-toolkit' ) ],
		];
		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		echo '<div class="notice notice-' . esc_attr( $messages[ $code ][0] ) . ' cdl-store__notice"><p>' . esc_html( $messages[ $code ][1] );
		$product_id = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'product' === $code && $product_id && 'product' === get_post_type( $product_id ) ) {
			echo ' <a href="' . esc_url( (string) get_permalink( $product_id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View product', 'codela-commerce-toolkit' ) . '</a>';
			echo ' · <a href="' . esc_url( (string) get_edit_post_link( $product_id ) ) . '">' . esc_html__( 'Advanced edit', 'codela-commerce-toolkit' ) . '</a>';
		}
		echo '</p></div>';
	}

	private static function post_form( string $action, string $fields, string $button, string $class = 'button' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cdl-store__inline">'
			. '<input type="hidden" name="action" value="codela_store_' . esc_attr( $action ) . '">'
			. wp_nonce_field( 'codela_store_' . $action, '_wpnonce', true, false ) . $fields
			. '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $button ) . '</button></form>';
	}

	public static function render_home(): void {
		self::require_cap( self::CAP );
		$data  = self::steps();
		$steps = $data['steps'];
		self::open( __( 'My store', 'codela-commerce-toolkit' ), self::PAGE );

		if ( ! self::is_launched() ) {
			echo '<section class="cdl-store__card" aria-labelledby="cdl-store-setup"><h2 id="cdl-store-setup">' . esc_html__( 'Get your store ready', 'codela-commerce-toolkit' ) . '</h2><ul class="cdl-store__list">';
			foreach ( $steps as $key => $step ) {
				echo '<li class="cdl-store__row"><span>' . esc_html( $step[0] ) . ' <span class="cdl-store__state' . ( $step[1] ? ' cdl-store__state--done' : '' ) . '">'
					. esc_html( $step[1] ? __( 'Done', 'codela-commerce-toolkit' ) : __( 'To do', 'codela-commerce-toolkit' ) ) . '</span></span>';
				if ( 'demo' === $key && $data['demo']['removable'] && EMPTY_TRASH_DAYS && current_user_can( 'delete_products' ) ) {
					/* translators: %d: product count */
					echo self::post_form( 'remove_demo', '', sprintf( _n( 'Remove %d sample product', 'Remove %d sample products', count( $data['demo']['removable'] ), 'codela-commerce-toolkit' ), count( $data['demo']['removable'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				} elseif ( 'demo' === $key && $data['demo']['kept'] ) {
					echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">' . esc_html__( 'Review edited samples', 'codela-commerce-toolkit' ) . '</a>';
				} elseif ( 'launch' === $key ) {
					echo self::post_form( 'visibility', '<input type="hidden" name="visibility" value="launch">', __( 'Launch store', 'codela-commerce-toolkit' ), 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput
				} elseif ( ! $step[1] && $step[3] ) {
					echo '<a class="button" href="' . esc_url( $step[3] ) . '">' . esc_html( $step[2] ) . '</a>';
				}
				echo '</li>';
			}
			echo '</ul>';
			if ( isset( $steps['launch'] ) && ( ! $steps['product'][1] || ! $steps['payment'][1] ) ) {
				echo '<p class="cdl-store__hint">' . esc_html__( 'You can launch at any time, but visitors cannot buy until you have your own product and a payment method.', 'codela-commerce-toolkit' ) . '</p>';
			}
			if ( $data['demo']['kept'] ) {
				echo '<p class="cdl-store__hint">' . esc_html__( 'Sample products you have edited are kept. Delete them from the product list if you do not need them.', 'codela-commerce-toolkit' ) . '</p>';
			}
			echo '</section>';
		}

		$cards = self::priorities();
		echo '<section class="cdl-store__card" aria-labelledby="cdl-store-today"><h2 id="cdl-store-today">' . esc_html__( 'Today', 'codela-commerce-toolkit' ) . '</h2>';
		if ( $cards ) {
			echo '<ul class="cdl-store__list">';
			foreach ( $cards as $card ) {
				echo '<li class="cdl-store__row"><span>' . esc_html( $card[0] ) . '</span><a class="button" href="' . esc_url( $card[2] ) . '">' . esc_html( $card[1] ) . '</a></li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'Nothing needs your attention right now.', 'codela-commerce-toolkit' ) . '</p>';
		}
		echo '</section>';

		$summary = self::summary();
		echo '<section class="cdl-store__card" aria-labelledby="cdl-store-summary"><h2 id="cdl-store-summary">' . esc_html__( 'Last 7 days', 'codela-commerce-toolkit' ) . '</h2><div class="cdl-store__grid">';
		echo '<div class="cdl-store__stat"><strong>' . esc_html( number_format_i18n( $summary['count'] ) . ( $summary['capped'] ? '+' : '' ) ) . '</strong>' . esc_html__( 'Orders', 'codela-commerce-toolkit' ) . '</div>';
		echo '<div class="cdl-store__stat"><strong>' . wp_kses_post( wc_price( $summary['total'] ) ) . '</strong>' . esc_html__( 'Sales', 'codela-commerce-toolkit' ) . '</div></div>';
		if ( $summary['recent'] ) {
			echo '<h3>' . esc_html__( 'Latest orders', 'codela-commerce-toolkit' ) . '</h3><ul class="cdl-store__list">';
			foreach ( $summary['recent'] as $id ) {
				$order = wc_get_order( $id );
				if ( ! $order ) {
					continue;
				}
				$date = $order->get_date_created();
				$name = trim( $order->get_formatted_billing_full_name() );
				echo '<li class="cdl-store__row"><a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . ( '' !== $name ? ' · ' . esc_html( $name ) : '' ) . '</a>'
					. '<span class="cdl-store__state">' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . ( $date ? ' · ' . esc_html( wc_format_datetime( $date ) ) : '' ) . ' · ' . wp_kses_post( $order->get_formatted_order_total() ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '<p><a href="' . esc_url( self::orders_url() ) . '">' . esc_html__( 'All orders', 'codela-commerce-toolkit' ) . '</a></p></section>';
		self::close();
	}

	private static function media_field( string $name, string $value, string $label, bool $multiple ): string {
		$thumbs = '';
		foreach ( array_filter( array_map( 'absint', explode( ',', $value ) ) ) as $id ) {
			$thumbs .= wp_get_attachment_image( $id, 'thumbnail' );
		}
		return '<div class="cdl-store__field" data-cdl-media="' . ( $multiple ? 'multiple' : 'single' ) . '" data-title="' . esc_attr( $label ) . '" data-button="' . esc_attr__( 'Use', 'codela-commerce-toolkit' ) . '">'
			. '<span class="cdl-store__label">' . esc_html( $label ) . '</span><div class="cdl-store__thumbs">' . $thumbs . '</div>'
			. '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">'
			. '<button type="button" class="button" data-cdl-media-pick>' . esc_html__( 'Choose image', 'codela-commerce-toolkit' ) . '</button> '
			. '<button type="button" class="button-link" data-cdl-media-clear>' . esc_html__( 'Remove', 'codela-commerce-toolkit' ) . '</button></div>';
	}

	public static function render_product(): void {
		self::require_cap( 'edit_products' );
		self::open( __( 'Quick add product', 'codela-commerce-toolkit' ), self::PAGE_PRODUCT );
		$terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cdl-store__card cdl-store__form">';
		echo '<input type="hidden" name="action" value="codela_store_product">';
		wp_nonce_field( 'codela_store_product' );
		echo '<p class="cdl-store__field"><label for="cdl-name">' . esc_html__( 'Product name', 'codela-commerce-toolkit' ) . '</label><input type="text" id="cdl-name" name="name" required maxlength="200"></p>';
		echo '<div class="cdl-store__pair"><p class="cdl-store__field"><label for="cdl-price">' . esc_html__( 'Price (TL)', 'codela-commerce-toolkit' ) . '</label><input type="text" id="cdl-price" name="price" inputmode="decimal" required placeholder="' . esc_attr( number_format( 1250, wc_get_price_decimals(), wc_get_price_decimal_separator(), wc_get_price_thousand_separator() ) ) . '"></p>';
		echo '<p class="cdl-store__field"><label for="cdl-sale">' . esc_html__( 'Sale price (optional)', 'codela-commerce-toolkit' ) . '</label><input type="text" id="cdl-sale" name="sale_price" inputmode="decimal"></p></div>';
		echo '<p class="cdl-store__field"><label for="cdl-stock">' . esc_html__( 'Stock quantity (leave empty to not track stock)', 'codela-commerce-toolkit' ) . '</label><input type="number" id="cdl-stock" name="stock" min="0" step="1"></p>';
		echo '<div class="cdl-store__pair"><p class="cdl-store__field"><label for="cdl-cat">' . esc_html__( 'Category', 'codela-commerce-toolkit' ) . '</label><select id="cdl-cat" name="category"><option value="0">' . esc_html__( 'No category', 'codela-commerce-toolkit' ) . '</option>';
		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			echo '<option value="' . esc_attr( (string) $term->term_id ) . '">' . esc_html( $term->name ) . '</option>';
		}
		echo '</select></p><p class="cdl-store__field"><label for="cdl-newcat">' . esc_html__( 'Or new category', 'codela-commerce-toolkit' ) . '</label><input type="text" id="cdl-newcat" name="new_category" maxlength="100"></p></div>';
		echo self::media_field( 'images', '', __( 'Product images (the first is the main image)', 'codela-commerce-toolkit' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="cdl-store__field"><label for="cdl-desc">' . esc_html__( 'Short description', 'codela-commerce-toolkit' ) . '</label><textarea id="cdl-desc" name="description" rows="4"></textarea></p>';
		echo '<p class="cdl-store__field"><label><input type="checkbox" name="draft" value="1"> ' . esc_html__( 'Save as draft (not visible in the store)', 'codela-commerce-toolkit' ) . '</label></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save product', 'codela-commerce-toolkit' ) . '</button> ';
		echo '<a href="' . esc_url( admin_url( 'post-new.php?post_type=product' ) ) . '">' . esc_html__( 'Variable or other product types', 'codela-commerce-toolkit' ) . '</a></p></form>';
		self::close();
	}

	public static function render_storefront(): void {
		self::require_cap( self::CAP );
		self::open( __( 'Storefront', 'codela-commerce-toolkit' ), self::PAGE_STOREFRONT );
		$logo   = (int) get_theme_mod( 'custom_logo', 0 );
		$accent = class_exists( __NAMESPACE__ . '\\StoreAppearance' ) ? StoreAppearance::get_accent_color() : '#d6a676';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cdl-store__card cdl-store__form">';
		echo '<h2>' . esc_html__( 'Logo and colour', 'codela-commerce-toolkit' ) . '</h2><input type="hidden" name="action" value="codela_store_storefront">';
		wp_nonce_field( 'codela_store_storefront' );
		echo self::media_field( 'logo_id', $logo ? (string) $logo : '', __( 'Logo', 'codela-commerce-toolkit' ), false ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="cdl-store__field"><label for="cdl-accent">' . esc_html__( 'Accent colour', 'codela-commerce-toolkit' ) . '</label><input type="color" id="cdl-accent" name="accent" value="' . esc_attr( $accent ) . '"></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'codela-commerce-toolkit' ) . '</button></p></form>';

		echo '<section class="cdl-store__card"><h2>' . esc_html__( 'Pages', 'codela-commerce-toolkit' ) . '</h2><ul class="cdl-store__list">';
		$pages = self::storefront_pages();
		foreach ( $pages as $page ) {
			echo '<li class="cdl-store__row"><span>' . esc_html( $page[0] ) . '</span><span>';
			if ( current_user_can( 'edit_post', $page[1] ) ) {
				echo '<a class="button" href="' . esc_url( (string) get_edit_post_link( $page[1] ) ) . '">' . esc_html__( 'Edit content', 'codela-commerce-toolkit' ) . '</a> ';
			}
			echo '<a href="' . esc_url( (string) get_permalink( $page[1] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'codela-commerce-toolkit' ) . '</a></span></li>';
		}
		if ( ! $pages ) {
			echo '<li class="cdl-store__row">' . esc_html__( 'The template pages were not found.', 'codela-commerce-toolkit' ) . '</li>';
		}
		echo '</ul></section>';
		self::close();
	}

	public static function render_settings(): void {
		self::require_cap( self::CAP );
		self::open( __( 'Store settings', 'codela-commerce-toolkit' ), self::PAGE_SETTINGS );
		$country = (string) get_option( 'woocommerce_default_country', 'TR' );
		$state   = false !== strpos( $country, ':' ) ? substr( $country, strpos( $country, ':' ) + 1 ) : '';
		$states  = (array) WC()->countries->get_states( 'TR' );
		$text    = static function ( string $id, string $name, string $label, string $value, string $type = 'text', bool $required = false ): string {
			return '<p class="cdl-store__field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $required ? ' required' : '' ) . '></p>';
		};
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cdl-store__card cdl-store__form">';
		echo '<h2>' . esc_html__( 'Business details', 'codela-commerce-toolkit' ) . '</h2><input type="hidden" name="action" value="codela_store_settings">';
		wp_nonce_field( 'codela_store_settings' );
		// phpcs:disable WordPress.Security.EscapeOutput -- built from escaped parts above.
		echo $text( 'cdl-blogname', 'blogname', __( 'Store name', 'codela-commerce-toolkit' ), (string) get_option( 'blogname' ), 'text', true );
		echo $text( 'cdl-address', 'address', __( 'Address', 'codela-commerce-toolkit' ), (string) get_option( 'woocommerce_store_address', '' ), 'text', true );
		echo '<div class="cdl-store__pair">' . $text( 'cdl-city', 'city', __( 'District', 'codela-commerce-toolkit' ), (string) get_option( 'woocommerce_store_city', '' ) );
		echo $text( 'cdl-postcode', 'postcode', __( 'Postcode', 'codela-commerce-toolkit' ), (string) get_option( 'woocommerce_store_postcode', '' ) ) . '</div>';
		// phpcs:enable
		echo '<p class="cdl-store__field"><label for="cdl-state">' . esc_html__( 'Province', 'codela-commerce-toolkit' ) . '</label><select id="cdl-state" name="state" required><option value="">' . esc_html__( 'Choose', 'codela-commerce-toolkit' ) . '</option>';
		foreach ( $states as $code => $name ) {
			echo '<option value="' . esc_attr( (string) $code ) . '"' . selected( $state, (string) $code, false ) . '>' . esc_html( (string) $name ) . '</option>';
		}
		echo '</select></p>';
		echo $text( 'cdl-email', 'email', __( 'Store email (order emails are sent from this address)', 'codela-commerce-toolkit' ), (string) get_option( 'woocommerce_email_from_address', '' ), 'email', true ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'codela-commerce-toolkit' ) . '</button></p></form>';

		$gateways = self::enabled_gateways();
		$methods  = self::turkey_shipping_methods();
		echo '<section class="cdl-store__card"><h2>' . esc_html__( 'Payments and shipping', 'codela-commerce-toolkit' ) . '</h2><ul class="cdl-store__list">';
		echo '<li class="cdl-store__row"><span>' . esc_html__( 'Payment methods', 'codela-commerce-toolkit' ) . ' <span class="cdl-store__state">' . esc_html( $gateways ? implode( ', ', $gateways ) : __( 'None enabled', 'codela-commerce-toolkit' ) ) . '</span></span>';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ) . '">' . esc_html__( 'Manage', 'codela-commerce-toolkit' ) . '</a></li>';
		echo '<li class="cdl-store__row"><span>' . esc_html__( 'Shipping in Turkey', 'codela-commerce-toolkit' ) . ' <span class="cdl-store__state">' . esc_html( $methods ? implode( ', ', $methods ) : __( 'No method', 'codela-commerce-toolkit' ) ) . '</span></span>';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'Manage', 'codela-commerce-toolkit' ) . '</a></li></ul></section>';

		if ( self::coming_soon_supported() ) {
			$launched = self::is_launched();
			echo '<section class="cdl-store__card"><h2>' . esc_html__( 'Store visibility', 'codela-commerce-toolkit' ) . '</h2><div class="cdl-store__row"><span>'
				. esc_html( $launched ? __( 'Your store is open to visitors.', 'codela-commerce-toolkit' ) : __( 'Visitors see a coming soon page.', 'codela-commerce-toolkit' ) ) . '</span>';
			echo self::post_form( 'visibility', '<input type="hidden" name="visibility" value="' . ( $launched ? 'soon' : 'launch' ) . '">', $launched ? __( 'Switch to coming soon', 'codela-commerce-toolkit' ) : __( 'Launch store', 'codela-commerce-toolkit' ), $launched ? 'button' : 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</div></section>';
		}
		self::close();
	}

	/* ----------------------------------------------------------- Handlers */

	private static function verify( string $action, string $cap ): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::woo() ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_die( esc_html__( 'You are not allowed to do this.', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'codela_store_' . $action );
		if ( ! current_user_can( self::CAP ) || ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
		}
	}

	private static function back( string $page, string $notice, array $args = [] ): void {
		wp_safe_redirect( self::url( $page, array_merge( [ 'codela_notice' => $notice ], $args ) ) );
		exit;
	}

	private static function field( string $name ): string {
		return isset( $_POST[ $name ] ) ? trim( (string) wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Prices as Turkish merchants type them ("1.250,50"), following the store's separators.
	 * Returns '' for empty input and null for invalid input.
	 */
	public static function parse_price( string $raw ): ?string {
		$raw = trim( str_replace( "\u{00A0}", ' ', $raw ) );
		if ( '' === $raw ) {
			return '';
		}
		$decimal   = wc_get_price_decimal_separator();
		$thousands = str_replace( "\u{00A0}", ' ', wc_get_price_thousand_separator() );
		$precision = wc_get_price_decimals();
		$integer   = '[0-9]+';
		if ( '' !== $thousands && $thousands !== $decimal ) {
			$integer .= '|[1-9][0-9]{0,2}(?:' . preg_quote( $thousands, '/' ) . '[0-9]{3})+';
		}
		$fraction = $precision ? '(?:' . preg_quote( $decimal, '/' ) . '([0-9]{1,' . $precision . '}))?' : '';
		// Validate grouping before stripping separators. Never turn 12.50 into 1250.
		if ( ! preg_match( '/^(?:₺ *)?(' . $integer . ')' . $fraction . '(?: *(?:TL|₺))?$/iD', $raw, $parts ) ) {
			return null;
		}
		$whole = str_replace( $thousands, '', $parts[1] );
		// Leave room for cents in WooCommerce's decimal formatting.
		if ( strlen( ltrim( $whole, '0' ) ) + $precision > 15 ) {
			return null;
		}
		return wc_format_decimal( $whole . '.' . ( $parts[2] ?? '0' ), $precision );
	}

	public static function handle_product(): void {
		self::verify( 'product', 'edit_products' );
		$name  = sanitize_text_field( self::field( 'name' ) );
		$price = self::parse_price( self::field( 'price' ) );
		$sale  = self::parse_price( self::field( 'sale_price' ) );
		if ( '' === $name || null === $price || '' === $price || null === $sale || ( '' !== $sale && (float) $sale >= (float) $price ) ) {
			self::back( self::PAGE_PRODUCT, '' === $name ? 'invalid' : 'invalid_price' );
		}
		$stock_raw = self::field( 'stock' );
		if ( '' !== $stock_raw && ! ctype_digit( $stock_raw ) ) {
			self::back( self::PAGE_PRODUCT, 'invalid' );
		}
		$category = absint( self::field( 'category' ) );
		$new_cat  = sanitize_text_field( self::field( 'new_category' ) );
		if ( '' !== $new_cat && current_user_can( 'manage_product_terms' ) ) {
			$existing = term_exists( $new_cat, 'product_cat' );
			$created  = $existing ? $existing : wp_insert_term( $new_cat, 'product_cat' );
			$category = is_array( $created ) ? (int) $created['term_id'] : $category;
		}
		if ( $category && ! term_exists( $category, 'product_cat' ) ) {
			$category = 0;
		}
		$images = array_values( array_filter( array_map( 'absint', explode( ',', self::field( 'images' ) ) ), 'wp_attachment_is_image' ) );
		$draft  = '1' === self::field( 'draft' ) || ! current_user_can( 'publish_products' );

		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$product->set_sale_price( $sale );
		$product->set_manage_stock( '' !== $stock_raw );
		if ( '' !== $stock_raw ) {
			$product->set_stock_quantity( (int) $stock_raw );
		}
		$product->set_category_ids( $category ? [ $category ] : [] );
		if ( $images ) {
			$product->set_image_id( $images[0] );
			$product->set_gallery_image_ids( array_slice( $images, 1 ) );
		}
		$product->set_short_description( wp_kses_post( self::field( 'description' ) ) );
		$product->set_status( $draft ? 'draft' : 'publish' );
		$id = $product->save();
		if ( ! $id ) {
			self::back( self::PAGE_PRODUCT, 'failed' );
		}
		self::back( self::PAGE_PRODUCT, 'product', [ 'product_id' => $id ] );
	}

	/* ------------------------------------- Saving, shared with the store app */

	/** Name, address and sender of the shop. Returns '' when saved, otherwise what is wrong. */
	public static function save_store_info( array $input ): string {
		$text     = static fn( string $key ): string => sanitize_text_field( trim( (string) ( $input[ $key ] ?? '' ) ) );
		$blogname = $text( 'blogname' );
		$address  = $text( 'address' );
		$state    = strtoupper( $text( 'state' ) );
		$email    = sanitize_email( (string) ( $input['email'] ?? '' ) );
		if ( '' === $blogname || '' === $address || ! array_key_exists( $state, (array) WC()->countries->get_states( 'TR' ) ) ) {
			return 'invalid';
		}
		if ( ! is_email( $email ) ) {
			return 'invalid_email';
		}
		update_option( 'blogname', $blogname );
		update_option( 'woocommerce_store_address', $address );
		update_option( 'woocommerce_store_city', $text( 'city' ) );
		update_option( 'woocommerce_store_postcode', $text( 'postcode' ) );
		update_option( 'woocommerce_default_country', 'TR:' . $state );
		update_option( 'woocommerce_email_from_address', $email );
		return '';
	}

	public static function save_accent( string $accent ): bool {
		if ( ! class_exists( __NAMESPACE__ . '\\StoreAppearance' ) || strtolower( $accent ) === strtolower( StoreAppearance::get_accent_color() ) ) {
			return true;
		}
		$settings                 = StoreAppearance::get_settings();
		$settings['accent_color'] = $accent;
		return StoreAppearance::save_settings( $settings );
	}

	/** Zero removes the logo. */
	public static function save_logo( int $id ): void {
		if ( $id ) {
			set_theme_mod( 'custom_logo', $id );
		} else {
			remove_theme_mod( 'custom_logo' );
		}
	}

	public static function set_launched( bool $open ): void {
		update_option( 'woocommerce_coming_soon', $open ? 'no' : 'yes' );
	}

	public static function handle_storefront(): void {
		self::verify( 'storefront', self::CAP );
		// A deliberate empty value removes the logo. A missing field must not.
		if ( ! isset( $_POST['logo_id'], $_POST['accent'] ) || ! is_string( $_POST['logo_id'] ) || ! is_string( $_POST['accent'] ) ) {
			self::back( self::PAGE_STOREFRONT, 'invalid' );
		}
		$raw    = self::field( 'logo_id' );
		$logo   = absint( $raw );
		$accent = sanitize_hex_color( self::field( 'accent' ) );
		if ( ! $accent ) {
			self::back( self::PAGE_STOREFRONT, 'invalid' );
		}
		if ( '' !== $raw && ( (string) $logo !== $raw || ! wp_attachment_is_image( $logo ) ) ) {
			self::back( self::PAGE_STOREFRONT, 'invalid_logo' );
		}
		if ( ! self::save_accent( $accent ) ) {
			self::back( self::PAGE_STOREFRONT, 'failed' );
		}
		self::save_logo( $logo );
		self::back( self::PAGE_STOREFRONT, 'saved' );
	}

	public static function handle_settings(): void {
		self::verify( 'settings', self::CAP );
		$fields  = [ 'blogname', 'address', 'city', 'postcode', 'state', 'email' ];
		$problem = self::save_store_info( array_combine( $fields, array_map( [ self::class, 'field' ], $fields ) ) );
		if ( '' !== $problem ) {
			self::back( self::PAGE_SETTINGS, $problem );
		}
		self::back( self::PAGE_SETTINGS, 'saved' );
	}

	public static function handle_visibility(): void {
		self::verify( 'visibility', self::CAP );
		if ( ! self::coming_soon_supported() ) {
			self::back( self::PAGE, 'failed' );
		}
		$visibility = isset( $_POST['visibility'] ) && is_string( $_POST['visibility'] ) ? self::field( 'visibility' ) : '';
		if ( ! in_array( $visibility, [ 'launch', 'soon' ], true ) ) {
			self::back( self::PAGE, 'invalid' );
		}
		$launch = 'launch' === $visibility;
		self::set_launched( $launch );
		$referer = wp_get_referer();
		$page    = $referer && false !== strpos( $referer, self::PAGE_SETTINGS ) ? self::PAGE_SETTINGS : self::PAGE;
		self::back( $page, $launch ? 'launched' : 'soon' );
	}

	public static function handle_remove_demo(): void {
		self::verify( 'remove_demo', 'delete_products' );
		// With trash disabled WordPress permanently deletes instead. Never do that here.
		if ( ! EMPTY_TRASH_DAYS ) {
			self::back( self::PAGE, 'failed' );
		}
		foreach ( self::demo_products()['removable'] as $id ) {
			if ( ! current_user_can( 'delete_post', $id ) || ! wp_trash_post( $id ) ) {
				self::back( self::PAGE, 'failed' );
			}
		}
		self::back( self::PAGE, 'demo_removed' );
	}
}

StorePanel::boot();
