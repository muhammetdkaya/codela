<?php
/**
 * Optional Codela appearance for the WooCommerce My Account area.
 *
 * @package CodelaCommerceToolkit
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MyAccountLayout {

	/**
	 * Admin module preview context: a sample customer and order instead of the
	 * logged-in user. Null outside previews.
	 *
	 * @var array{name:string,email:string,order:\WC_Order|null}|null
	 */
	private static $preview = null;

	/**
	 * Module preview: the account home (navigation + dashboard) rendered by the
	 * same methods as the storefront, for a sample customer and order. Third-
	 * party account hooks are not fired here.
	 */
	public static function preview_markup( $order, string $name, string $email ): string {
		self::$preview = [ 'name' => $name, 'email' => $email, 'order' => $order ];
		ob_start();
		try {
			echo '<div class="woocommerce">';
			self::render_account_navigation();
			echo '<div class="woocommerce-MyAccount-content">';
			self::render_dashboard();
			echo '</div></div>';
		} finally {
			self::$preview = null;
		}
		return (string) ob_get_clean();
	}

	/**
	 * Account menu for the preview: WooCommerce's list and filter, without the
	 * payment-methods check. That check asks every payment gateway whether it is
	 * available, which on a fresh store writes WooCommerce's shipping cache
	 * version (a database write); a preview must not write anything.
	 */
	private static function preview_menu_items(): array {
		$endpoints = [
			'orders'          => get_option( 'woocommerce_myaccount_orders_endpoint', 'orders' ),
			'downloads'       => get_option( 'woocommerce_myaccount_downloads_endpoint', 'downloads' ),
			'edit-address'    => get_option( 'woocommerce_myaccount_edit_address_endpoint', 'edit-address' ),
			'edit-account'    => get_option( 'woocommerce_myaccount_edit_account_endpoint', 'edit-account' ),
			'customer-logout' => get_option( 'woocommerce_logout_endpoint', 'customer-logout' ),
		];
		// phpcs:disable WordPress.WP.I18n.TextDomainMismatch -- Same strings as WooCommerce's own account menu.
		$items = [
			'dashboard'       => __( 'Dashboard', 'woocommerce' ),
			'orders'          => __( 'Orders', 'woocommerce' ),
			'downloads'       => __( 'Downloads', 'woocommerce' ),
			'edit-address'    => _n( 'Address', 'Addresses', ( 1 + (int) wc_shipping_enabled() ), 'woocommerce' ),
			'edit-account'    => __( 'Account details', 'woocommerce' ),
			'customer-logout' => __( 'Log out', 'woocommerce' ),
		];
		// phpcs:enable WordPress.WP.I18n.TextDomainMismatch
		foreach ( $endpoints as $endpoint_id => $endpoint ) {
			if ( empty( $endpoint ) ) {
				unset( $items[ $endpoint_id ] );
			}
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce-owned filter.
		return (array) apply_filters( 'woocommerce_account_menu_items', $items, $endpoints );
	}

	/** Accent tokens for the account layout (storefront and preview). */
	public static function accent_css(): string {
		$palette = StoreAppearance::get_accent_palette();
		return sprintf(
			'body.codela-my-account-layout{--cdl-sf-accent:%1$s;--cdl-sf-accent-hover:%2$s;--cdl-sf-accent-ink:%3$s;--cdl-sf-accent-soft:%4$s;--cdl-sf-accent-rgb:%5$s;--cdl-sf-on-accent:%6$s;--cdl-sf-on-accent-hover:%7$s;}',
			$palette['accent'],
			$palette['hover'],
			$palette['ink'],
			$palette['soft'],
			$palette['rgb'],
			$palette['on_accent'],
			$palette['on_hover']
		);
	}

	/**
	 * Prevent duplicate hook registration.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register frontend hooks.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		if ( self::$registered || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		self::$registered = true;

		add_action( 'wp', [ __CLASS__, 'maybe_replace_account_navigation' ], 19 );
		add_action( 'wp', [ __CLASS__, 'maybe_replace_dashboard_content' ], 20 );
		add_action( 'wp_head', [ __CLASS__, 'print_mobile_fullscreen_bootstrap' ], 1 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_styles' ], 99 );
		add_filter( 'body_class', [ __CLASS__, 'add_body_class' ] );
		add_filter( 'woocommerce_add_notice', [ __CLASS__, 'replace_orders_empty_notice' ], 20 );
		add_filter( 'woocommerce_my_account_my_orders_actions', [ __CLASS__, 'remove_view_order_actions' ], 999, 2 );
		add_filter( 'woocommerce_order_item_name', [ __CLASS__, 'decorate_order_item_name' ], 20, 3 );
		add_action( 'woocommerce_order_details_before_order_table', [ __CLASS__, 'render_order_detail_header_and_cargo' ], 1 );
		add_action( 'woocommerce_order_details_before_order_table', [ __CLASS__, 'render_order_products_heading' ], 999 );
		add_action( 'woocommerce_order_details_after_order_table', [ __CLASS__, 'render_order_actions_and_summary' ], 5 );
		add_filter( 'woocommerce_locate_template', [ __CLASS__, 'maybe_override_orders_template' ], 20, 3 );
	}

	/**
	 * Add the real product thumbnail to line items in the Codela order detail.
	 * WooCommerce's own item template, visibility filter, quantity calculation,
	 * metadata hooks and purchase-note behavior remain the source of truth.
	 *
	 * @param string         $name       Filtered product-name markup.
	 * @param \WC_Order_Item $item       Order line item.
	 * @param bool           $is_visible Whether the product is publicly visible.
	 * @return string
	 */
	public static function decorate_order_item_name( $name, $item, $is_visible ): string {
		unset( $is_visible );

		if ( ! self::is_account_context() || ! self::is_view_order_endpoint() || ! is_object( $item ) || ! is_callable( [ $item, 'get_product' ] ) ) {
			return (string) $name;
		}

		$product = $item->get_product();
		$image   = '';
		$size    = [ 64, 80 ];
		if ( is_object( $product ) && is_callable( [ $product, 'get_image' ] ) ) {
			$image = (string) $product->get_image(
				$size,
				[
					'class'   => 'cdl-order-product__image',
					'loading' => 'lazy',
				]
			);
		} elseif ( function_exists( 'wc_placeholder_img' ) ) {
			$image = (string) wc_placeholder_img(
				$size,
				[
					'class'   => 'cdl-order-product__image',
					'loading' => 'lazy',
				]
			);
		}

		/**
		 * Filter the thumbnail shown beside a customer order line item.
		 *
		 * @param string         $image Product thumbnail HTML.
		 * @param \WC_Order_Item $item  Order line item.
		 */
		$image = (string) apply_filters( 'codela_order_details_product_thumbnail', $image, $item );

		$output = '' !== trim( $image )
			? '<span class="cdl-order-product__visual" aria-hidden="true">' . wp_kses_post( $image ) . '</span>'
			: '<span class="cdl-order-product__visual cdl-order-product__visual--empty" aria-hidden="true"></span>';
		$output .= '<span class="cdl-order-product__name">' . wp_kses_post( (string) $name ) . '</span>';

		return $output;
	}

	/**
	 * Point WooCommerce to our card-based orders template.
	 *
	 * @param string $template      Resolved template path.
	 * @param string $template_name Template name (e.g. myaccount/orders.php).
	 * @param string $template_path Template path prefix.
	 * @return string
	 */
	public static function maybe_override_orders_template( $template, $template_name, $template_path ): string {
		unset( $template_path );

		if ( 'myaccount/orders.php' !== $template_name ) {
			return (string) $template;
		}
		if ( ! self::is_account_context() ) {
			return (string) $template;
		}

		$custom = CODELA_PLUGIN_DIR . 'templates/myaccount/orders.php';

		return file_exists( $custom ) ? $custom : (string) $template;
	}

	/**
	 * Get the product thumbnail for an order line item.
	 *
	 * Falls back to the WooCommerce placeholder when the product is deleted
	 * or has no image.
	 *
	 * @param \WC_Order_Item $item Order line item.
	 * @param int[]          $size Image dimensions [width, height].
	 * @return string HTML img tag.
	 */
	public static function get_order_item_thumbnail( $item, array $size = [ 80, 100 ] ): string {
		$product = null;
		if ( is_object( $item ) && is_callable( [ $item, 'get_product' ] ) ) {
			$product = $item->get_product();
		}

		if ( is_object( $product ) && is_callable( [ $product, 'get_image' ] ) ) {
			return (string) $product->get_image(
				$size,
				[
					'class'   => 'cdl-orders-card__product-img',
					'loading' => 'lazy',
				]
			);
		}

		if ( function_exists( 'wc_placeholder_img' ) ) {
			return (string) wc_placeholder_img(
				$size,
				[
					'class'   => 'cdl-orders-card__product-img',
					'loading' => 'lazy',
				]
			);
		}

		return '';
	}

	/**
	 * Render the approved order header and persistent cargo area before
	 * WooCommerce's native product table. The core table remains untouched.
	 *
	 * @param \WC_Order $order Current customer order.
	 */
	public static function render_order_detail_header_and_cargo( $order ): void {
		if ( ! self::is_account_context() || ! self::is_view_order_endpoint() || ! $order instanceof \WC_Order ) {
			return;
		}

		$date_created   = $order->get_date_created();
		$date_text      = $date_created ? $date_created->date_i18n( 'd.m.Y' ) : '';
		$date_attribute = $date_created ? gmdate( 'c', $date_created->getTimestamp() ) : '';
		$status         = sanitize_key( (string) $order->get_status() );
		$status_label   = wc_get_order_status_name( $status );

		/**
		 * Primary action for the order detail header.
		 *
		 * A module may claim this slot — the cargo module puts its track
		 * button here — in which case it replaces the status chip, because
		 * the shipment progress bar below already shows the stage. When no
		 * module fills it, the chip stays so the status is never lost.
		 *
		 * @param string    $markup Markup contributed so far.
		 * @param \WC_Order $order  Current order.
		 */
		$header_action = apply_filters( 'codela_order_detail_header_action', '', $order );
		$header_action = is_string( $header_action ) ? trim( $header_action ) : '';
		?>
		<header class="cdl-order-detail__header">
			<div class="cdl-order-detail__heading">
				<?php if ( '' !== $date_text ) : ?>
					<time class="cdl-order-detail__date" datetime="<?php echo esc_attr( $date_attribute ); ?>"><?php echo esc_html( $date_text ); ?></time>
				<?php endif; ?>
				<h2 id="cdl-order-detail-title">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: order number. */
							__( 'Order #%s', 'codela-commerce-toolkit' ),
							$order->get_order_number()
						)
					);
					?>
				</h2>
			</div>
			<?php if ( '' !== $header_action ) : ?>
				<?php echo wp_kses( $header_action, self::order_header_action_allowed_html() ); ?>
			<?php else : ?>
				<span class="cdl-account-status cdl-account-status--<?php echo esc_attr( sanitize_html_class( $status ) ); ?>">
					<?php echo esc_html( $status_label ); ?>
				</span>
			<?php endif; ?>
		</header>
		<?php
		OrderPanel::render_primary( $order );
	}

	/**
	 * Elements a module may use in the order detail header action slot.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function order_header_action_allowed_html(): array {
		return [
			'a'        => [ 'href' => true, 'class' => true, 'target' => true, 'rel' => true ],
			'button'   => [
				'type'                       => true,
				'class'                      => true,
				'data-cdl-track-unavailable' => true,
				'aria-describedby'           => true,
				'aria-expanded'              => true,
			],
			'span'     => [ 'class' => true ],
			'svg'      => [
				'viewbox'         => true,
				'fill'            => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
			],
			'path'     => [ 'd' => true ],
			'polyline' => [ 'points' => true ],
			'line'     => [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
		];
	}

	/** Open the combined order summary card before WooCommerce's product table. */
	public static function render_order_products_heading( $order ): void {
		if ( ! self::is_account_context() || ! self::is_view_order_endpoint() || ! $order instanceof \WC_Order ) {
			return;
		}

		echo '<section class="cdl-order-combined" aria-labelledby="cdl-order-combined-title">';
		echo '<h2 class="cdl-order-combined__title" id="cdl-order-combined-title">' . esc_html__( 'Order Summary', 'codela-commerce-toolkit' ) . '</h2>';
	}

	/**
	 * Place registry-backed order services after the native product table and
	 * render the fully filtered WooCommerce totals in the independent summary.
	 * Native totals remain visible automatically if no summary can be built.
	 *
	 * @param \WC_Order $order Current customer order.
	 */
	public static function render_order_actions_and_summary( $order ): void {
		if ( ! self::is_account_context() || ! self::is_view_order_endpoint() || ! $order instanceof \WC_Order ) {
			return;
		}

		$totals = $order->get_order_item_totals();
		$totals = is_array( $totals ) ? $totals : [];
		if ( empty( $totals ) ) {
			echo '</section>';
			OrderPanel::render_actions( $order );
			return;
		}
		?>
		<dl class="cdl-order-summary__totals">
			<?php foreach ( $totals as $key => $total ) :
				$summary_key = sanitize_key( (string) $key );
				$label       = (string) ( $total['label'] ?? '' );
				$value       = (string) ( $total['value'] ?? '' );
				if ( '' === trim( wp_strip_all_tags( $label ) ) && '' === trim( wp_strip_all_tags( $value ) ) ) {
					continue;
				}
				if ( 'cart_subtotal' === $summary_key ) {
					continue;
				}
				?>
				<div class="cdl-order-summary__line<?php echo esc_attr( 'order_total' === $summary_key ? ' cdl-order-summary__line--total' : '' ); ?>">
					<dt><?php echo wp_kses_post( $label ); ?></dt>
					<dd><?php echo wp_kses_post( $value ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>

		<?php if ( $order->get_customer_note() ) : ?>
			<div class="cdl-order-summary__note">
				<strong><?php esc_html_e( 'Order note', 'codela-commerce-toolkit' ); ?></strong>
				<p><?php echo wp_kses( nl2br( wc_wptexturize_order_note( $order->get_customer_note() ) ), [ 'br' => [] ] ); ?></p>
			</div>
		<?php endif; ?>
		</section>
		<?php
		OrderPanel::render_actions( $order );
	}

	/**
	 * Replace only the navigation markup while keeping WooCommerce's menu
	 * filters, endpoint URLs and compatibility hooks intact.
	 *
	 * Rendering the navigation on the server prevents the two-column layout
	 * from being constructed after the first browser paint.
	 *
	 * @return void
	 */
	public static function maybe_replace_account_navigation(): void {
		if ( ! self::is_account_context() || ! function_exists( 'wc_get_account_menu_items' ) ) {
			return;
		}

		remove_action( 'woocommerce_account_navigation', 'woocommerce_account_navigation', 10 );
		add_action( 'woocommerce_account_navigation', [ __CLASS__, 'render_account_navigation' ], 10 );
	}

	/**
	 * Replace only WooCommerce's default dashboard output.
	 *
	 * Endpoint dispatching stays owned by WooCommerce so custom account tabs
	 * from Codela, themes and third-party plugins remain available.
	 *
	 * @return void
	 */
	public static function maybe_replace_dashboard_content(): void {
		if ( ! self::is_account_context() || ! self::is_dashboard_request() ) {
			return;
		}

		remove_action( 'woocommerce_account_content', 'woocommerce_account_content', 10 );
		add_action( 'woocommerce_account_content', [ __CLASS__, 'render_dashboard' ], 10 );
	}

	/**
	 * Load the stylesheet only for signed-in customer account pages.
	 *
	 * @return void
	 */
	public static function enqueue_styles(): void {
		if ( ! self::is_account_context() ) {
			return;
		}

		$shared_path   = CODELA_PLUGIN_DIR . 'assets/css/codela-storefront.css';
		$style_path    = CODELA_PLUGIN_DIR . 'assets/css/codela-my-account.css';
		$script_path   = CODELA_PLUGIN_DIR . 'assets/js/codela-my-account.js';
		$shared_version = CODELA_VERSION . ( file_exists( $shared_path ) ? '.' . (string) filemtime( $shared_path ) : '' );
		$style_version = CODELA_VERSION . ( file_exists( $style_path ) ? '.' . (string) filemtime( $style_path ) : '' );
		$script_version = CODELA_VERSION . ( file_exists( $script_path ) ? '.' . (string) filemtime( $script_path ) : '' );

		wp_enqueue_style(
			'codela-storefront',
			CODELA_PLUGIN_URL . 'assets/css/codela-storefront.css',
			[],
			$shared_version
		);

		wp_enqueue_style(
			'codela-my-account',
			CODELA_PLUGIN_URL . 'assets/css/codela-my-account.css',
			[ 'codela-storefront' ],
			$style_version
		);

		wp_add_inline_style( 'codela-storefront', self::accent_css() );

		wp_enqueue_script(
			'codela-my-account',
			CODELA_PLUGIN_URL . 'assets/js/codela-my-account.js',
			[],
			$script_version,
			true
		);

		$account_url = function_exists( 'wc_get_page_permalink' )
			? wc_get_page_permalink( 'myaccount' )
			: '';

		/**
		 * Filter account endpoints that may use fragment navigation.
		 *
		 * Endpoints with page-specific scripts must opt in only after those scripts
		 * support the `codela:account:load` hydration lifecycle.
		 *
		 * @param string[] $endpoints Safe WooCommerce endpoint keys.
		 */
		$ajax_safe_endpoints = apply_filters(
			'codela_my_account_ajax_safe_endpoints',
			[
				'dashboard',
				'orders',
				'downloads',
				'quotes',
				'communication-preferences',
			]
		);
		$ajax_safe_endpoints = is_array( $ajax_safe_endpoints )
			? array_values( array_unique( array_filter( array_map( 'sanitize_key', $ajax_safe_endpoints ) ) ) )
			: [];

		/**
		 * Filter whether progressive account fragment navigation is enabled.
		 *
		 * @param bool $enabled Whether safe GET routes may be swapped in place.
		 */
		$ajax_navigation_enabled = (bool) apply_filters( 'codela_my_account_ajax_navigation_enabled', true );

		wp_localize_script(
			'codela-my-account',
			'codelaMyAccount',
			[
				'actionsLabel'      => __( 'Actions', 'codela-commerce-toolkit' ),
				'closeLabel'        => __( 'Close', 'codela-commerce-toolkit' ),
				'loadingLabel'      => __( 'Loading…', 'codela-commerce-toolkit' ),
				'homeUrl'           => home_url( '/' ),
				'accountUrl'        => $account_url,
				'ajaxEnabled'       => $ajax_navigation_enabled,
				'ajaxSafeEndpoints' => $ajax_safe_endpoints,
			]
		);

	}

	/**
	 * Hide the theme chrome before the first mobile account paint.
	 *
	 * The account shell is moved to the viewport by the footer script. Without
	 * this early marker, a theme header can be painted for one frame while that
	 * script is still waiting to run. The runtime removes the marker only after
	 * it verifies that the fixed shell can own scrolling. The timeout guarantees
	 * that a blocked or failed script can never leave the page hidden forever.
	 *
	 * @return void
	 */
	public static function print_mobile_fullscreen_bootstrap(): void {
		if ( ! self::is_account_context() ) {
			return;
		}

		wp_print_inline_script_tag(
			"(function(d,w){if(!w.matchMedia||!w.matchMedia('(max-width: 767px)').matches){return;}var r=d.documentElement;r.classList.add('cdl-account-fs-pending');w.codelaAccountFsPendingTimer=w.setTimeout(function(){r.classList.remove('cdl-account-fs-pending');w.codelaAccountFsPendingTimer=0;},4000);}(document,window));",
			[ 'id' => 'codela-account-fs-bootstrap' ]
		);
	}

	/**
	 * Add a fixed scope class for all account styles.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public static function add_body_class( array $classes ): array {
		if ( self::is_account_context() ) {
			$classes[] = 'codela-my-account-layout';

			if ( self::is_dashboard_request() ) {
				$classes[] = 'codela-account-dashboard-home';
			}

			if ( self::is_orders_endpoint() ) {
				$classes[] = 'codela-account-orders-list';
			}

			if ( self::is_view_order_endpoint() ) {
				$classes[] = 'codela-account-view-order';
			}

			if ( self::is_quotes_endpoint() ) {
				$classes[] = 'codela-account-quotes-list';
			}
		}

		return array_values( array_unique( $classes ) );
	}

	/**
	 * Replace WooCommerce's generic orders notice with a compact empty state.
	 *
	 * @param string $message Existing WooCommerce notice.
	 * @return string
	 */
	public static function replace_orders_empty_notice( $message ): string {
		if (
			! self::is_account_context()
			|| ! self::is_orders_endpoint()
		) {
			return (string) $message;
		}

		/*
		 * WooCommerce does not expose a dedicated filter for this empty-state
		 * copy. Identify its orders-template notice by the stable action class
		 * instead of loading a translation from another plugin's text domain.
		 */
		if ( false === strpos( (string) $message, 'woocommerce-Button wc-forward' ) ) {
			return (string) $message;
		}

		$title        = __( 'No orders yet', 'codela-commerce-toolkit' );
		$description  = __( 'When you place an order, its current status will appear here.', 'codela-commerce-toolkit' );
		$action_url   = function_exists( 'wc_get_page_permalink' )
			? wc_get_page_permalink( 'shop' )
			: home_url( '/' );
		$action_label = __( 'Start shopping', 'codela-commerce-toolkit' );

		$output  = '<span class="cdl-account-list-empty__icon" aria-hidden="true"></span>';
		$output .= '<span class="cdl-account-list-empty__copy">';
		$output .= '<strong>' . esc_html( $title ) . '</strong>';
		if ( '' !== $description ) {
			$output .= '<span>' . esc_html( $description ) . '</span>';
		}
		$output .= '</span>';
		$output .= '<a class="cdl-account-list-empty__action button" href="' . esc_url( $action_url ) . '">';
		$output .= esc_html( $action_label );
		$output .= '</a>';

		return $output;
	}

	/**
	 * Keep payment and cancellation actions in the orders list, but do not
	 * repeat them inside WooCommerce's single-order details table.
	 *
	 * WooCommerce 10.9+ builds that table row from the same action collection
	 * used by the orders list, so the endpoint check is required to keep the
	 * list behavior unchanged.
	 *
	 * @param array<string, array<string, string>> $actions Existing order actions.
	 * @param \WC_Order                             $order   Current order.
	 * @return array<string, array<string, string>>
	 */
	public static function remove_view_order_actions( $actions, $order ): array {
		/* Theme mode must remain a true no-op. The Codela detail surface renders
		 * these actions in its own order hub, so only remove the duplicate there. */
		if ( self::is_account_context() && self::is_view_order_endpoint() ) {
			return [];
		}

		return is_array( $actions ) ? $actions : [];
	}

	/**
	 * Render an icon-ready account menu using WooCommerce's filtered items.
	 *
	 * Mobile dashboard requests receive a permanent application-style menu;
	 * child endpoints receive a server-rendered parent link. On larger screens
	 * the same filtered menu remains the permanent left column.
	 *
	 * @return void
	 */
	public static function render_account_navigation(): void {
		if (
			! self::is_account_context()
			|| ! function_exists( 'wc_get_account_menu_items' )
			|| ! function_exists( 'wc_get_account_endpoint_url' )
		) {
			return;
		}

		$raw_items = null !== self::$preview ? self::preview_menu_items() : wc_get_account_menu_items();
		if ( ! is_array( $raw_items ) || ! $raw_items ) {
			return;
		}

		$items            = [];
		$current_endpoint = '';
		$current_label    = '';

		foreach ( $raw_items as $endpoint => $label ) {
			$endpoint = sanitize_key( (string) $endpoint );
			if ( '' === $endpoint ) {
				continue;
			}

			$classes = function_exists( 'wc_get_account_menu_item_classes' )
				? (string) wc_get_account_menu_item_classes( $endpoint )
				: 'woocommerce-MyAccount-navigation-link woocommerce-MyAccount-navigation-link--' . sanitize_html_class( $endpoint );
			$active  = self::menu_item_is_active( $endpoint, $classes );

			$items[] = [
				'endpoint' => $endpoint,
				'label'    => (string) $label,
				'classes'  => $classes,
				'active'   => $active,
			];

			if ( $active ) {
				$current_endpoint = $endpoint;
				$current_label    = (string) $label;
			}
		}

		if ( ! $items ) {
			return;
		}

		if ( '' === $current_endpoint ) {
			$current_endpoint = (string) $items[0]['endpoint'];
			$current_label    = (string) $items[0]['label'];
		}

		$menu_label = __( 'Account menu', 'codela-commerce-toolkit' );

		if ( null === self::$preview ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce-owned compatibility hook.
			do_action( 'woocommerce_before_account_navigation' );
		}

		echo '<div class="cdl-account-navigation">';
		self::render_account_profile( 'desktop' );
		self::render_account_navigation_list(
			$items,
			'codela-my-account-navigation-desktop',
			'cdl-account-navigation__desktop'
		);

		if ( self::is_dashboard_request() ) {
			/*
			 * The mobile account home is an application-style index. Keep every
			 * filtered child route as a real link, but omit the dashboard's self-link
			 * instead of presenting the current screen as another destination.
			 */
			echo '<div class="cdl-account-navigation__mobile cdl-account-navigation__mobile--dashboard">';
			self::render_shell_close_header();
			self::render_account_profile( 'mobile' );

			$dashboard_user = null !== self::$preview ? null : wp_get_current_user();
			if ( null !== self::$preview || ( $dashboard_user && $dashboard_user->exists() ) ) {
				$dashboard_order = null !== self::$preview ? self::$preview['order'] : self::get_relevant_order( (int) $dashboard_user->ID );
				if ( $dashboard_order ) {
					self::render_compact_order_row( $dashboard_order, self::get_order_action( $dashboard_order ) );
				}
			}

			$mobile_items = [];
			foreach ( $items as $item ) {
				if ( 'dashboard' === (string) ( $item['endpoint'] ?? '' ) ) {
					continue;
				}

				$mobile_items[] = $item;
			}

			self::render_account_navigation_list(
				$mobile_items,
				'codela-my-account-navigation-mobile',
				'cdl-account-navigation__mobile-list'
			);
			echo '</div>';
		} else {
			$mobile_context = self::get_mobile_navigation_context( $items, $current_label );

			echo '<nav class="cdl-account-mobile-header" aria-label="' . esc_attr( $menu_label ) . '">';
			echo '<a class="cdl-account-mobile-header__back" href="' . esc_url( $mobile_context['back_url'] ) . '">';
			echo '<span class="cdl-account-mobile-header__arrow" aria-hidden="true"></span>';
			echo '<span class="cdl-account-mobile-header__copy">';
			echo '<span class="cdl-account-mobile-header__parent">';
			echo '<span class="screen-reader-text">' . esc_html__( 'Back to', 'codela-commerce-toolkit' ) . ' </span>';
			echo esc_html( $mobile_context['back_label'] );
			echo '</span>';
			echo '<strong class="cdl-account-mobile-header__title">' . esc_html( $mobile_context['title'] ) . '</strong>';
			echo '</span>';
			echo '</a>';
			echo '<a class="cdl-account-mobile-header__close" href="' . esc_url( home_url( '/' ) ) . '" data-cdl-close-account aria-label="' . esc_attr__( 'Close', 'codela-commerce-toolkit' ) . '">';
			echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
			echo '</a>';
			echo '</nav>';
		}
		echo '</div>';

		if ( null === self::$preview ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce-owned compatibility hook.
			do_action( 'woocommerce_after_account_navigation' );
		}
	}

	/**
	 * Render the Codela dashboard home.
	 *
	 * @return void
	 */
	public static function render_dashboard(): void {
		$current_user = null !== self::$preview ? null : wp_get_current_user();
		if ( null === self::$preview && ( ! $current_user || ! $current_user->exists() ) ) {
			return;
		}

		$display_name = null !== self::$preview
			? (string) self::$preview['name']
			: ( '' !== trim( (string) $current_user->display_name ) ? (string) $current_user->display_name : (string) $current_user->user_login );
		$order        = null !== self::$preview ? self::$preview['order'] : self::get_relevant_order( (int) $current_user->ID );
		$action       = $order ? self::get_order_action( $order ) : null;

		echo '<section class="cdl-account-dashboard" aria-labelledby="cdl-account-dashboard-title">';
		echo '<header class="cdl-account-dashboard__welcome">';
		echo '<h1 id="cdl-account-dashboard-title">'
			. esc_html(
				sprintf(
					/* translators: %s: customer display name. */
					__( 'Hello, %s', 'codela-commerce-toolkit' ),
					$display_name
				)
			)
			. '</h1>';
		echo '<p>' . esc_html__( 'Manage your orders and account details from one place.', 'codela-commerce-toolkit' ) . '</p>';
		echo '</header>';

		if ( $order ) {
			self::render_order_card( $order, $action );
		} else {
			self::render_empty_order_card();
		}

		echo '</section>';

		if ( null !== self::$preview ) {
			return;
		}

		/**
		 * Preserve integrations that append content to WooCommerce's dashboard.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce-owned compatibility hook.
		do_action( 'woocommerce_account_dashboard' );

		/**
		 * Preserve WooCommerce's deprecated compatibility hooks in their
		 * original dashboard-template order.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce-owned compatibility hook.
		do_action( 'woocommerce_before_my_account' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce-owned compatibility hook.
		do_action( 'woocommerce_after_my_account' );
	}

	/**
	 * Determine whether a filtered account menu item represents this request.
	 *
	 * WooCommerce versions before 9.3 do not expose
	 * wc_is_current_account_menu_item(), but their menu class helper still adds
	 * the is-active class. The query-var fallback protects custom templates
	 * that return a reduced class list.
	 *
	 * @param string $endpoint Account endpoint.
	 * @param string $classes  Menu item class list.
	 * @return bool
	 */
	private static function menu_item_is_active( string $endpoint, string $classes ): bool {
		if ( null !== self::$preview ) {
			return 'dashboard' === $endpoint;
		}
		$class_list = preg_split( '/\s+/', trim( $classes ) );
		if ( is_array( $class_list ) && in_array( 'is-active', $class_list, true ) ) {
			return true;
		}

		if ( function_exists( 'wc_is_current_account_menu_item' ) ) {
			return wc_is_current_account_menu_item( $endpoint );
		}

		global $wp;

		$query_vars = ( isset( $wp ) && is_array( $wp->query_vars ?? null ) )
			? $wp->query_vars
			: [];
		$current    = array_key_exists( $endpoint, $query_vars );

		if ( 'dashboard' === $endpoint && ( isset( $query_vars['page'] ) || ! $query_vars ) ) {
			$current = true;
		} elseif ( 'orders' === $endpoint && isset( $query_vars['view-order'] ) ) {
			$current = true;
		} elseif ( 'payment-methods' === $endpoint && isset( $query_vars['add-payment-method'] ) ) {
			$current = true;
		}

		return $current;
	}

	/**
	 * Render one responsive copy of the filtered WooCommerce menu.
	 *
	 * @param array<int, array<string, mixed>> $items       Validated items.
	 * @param string                           $id          Navigation ID.
	 * @param string                           $extra_class Responsive modifier.
	 * @return void
	 */
	private static function render_account_navigation_list( array $items, string $id, string $extra_class ): void {
		$menu_label = __( 'Account menu', 'codela-commerce-toolkit' );

		echo '<nav id="' . esc_attr( sanitize_html_class( $id ) ) . '" class="woocommerce-MyAccount-navigation ' . esc_attr( sanitize_html_class( $extra_class ) ) . '" aria-label="' . esc_attr( $menu_label ) . '">';
		echo '<ul>';
		foreach ( $items as $item ) {
			$endpoint = (string) ( $item['endpoint'] ?? '' );
			$classes  = trim( (string) ( $item['classes'] ?? '' ) );

			if ( '' === $endpoint ) {
				continue;
			}

			echo '<li class="' . esc_attr( $classes ) . '">';
			echo '<a href="' . esc_url( wc_get_account_endpoint_url( $endpoint ) ) . '"';
			if ( ! empty( $item['active'] ) ) {
				echo ' aria-current="page"';
			}
			echo '>' . esc_html( (string) ( $item['label'] ?? '' ) ) . '</a>';
			echo '</li>';
		}
		echo '</ul>';
		echo '</nav>';
	}

	/**
	 * Build the server-rendered mobile parent link for an account endpoint.
	 *
	 * Known nested WooCommerce routes return to their owning menu endpoint.
	 * Unknown and third-party endpoints safely return to the account dashboard;
	 * integrations may extend the child-to-parent map without replacing markup.
	 *
	 * @param array<int, array<string, mixed>> $items         Filtered menu items.
	 * @param string                           $current_label Active menu label.
	 * @return array{back_url:string,back_label:string,title:string}
	 */
	private static function get_mobile_navigation_context( array $items, string $current_label ): array {
		$labels = [];
		foreach ( $items as $item ) {
			$endpoint = sanitize_key( (string) ( $item['endpoint'] ?? '' ) );
			if ( '' !== $endpoint ) {
				$labels[ $endpoint ] = (string) ( $item['label'] ?? '' );
			}
		}

		$account_url = function_exists( 'wc_get_page_permalink' )
			? wc_get_page_permalink( 'myaccount' )
			: home_url( '/' );
		$context     = [
			'back_url'   => $account_url,
			'back_label' => $labels['dashboard'] ?? __( 'My account', 'codela-commerce-toolkit' ),
			'title'      => '' !== trim( $current_label ) ? $current_label : __( 'My account', 'codela-commerce-toolkit' ),
		];

		$parent_map = [
			'view-order'                 => 'orders',
			'add-payment-method'         => 'payment-methods',
			'view-subscription'          => 'subscriptions',
			'subscription-payment-method' => 'subscriptions',
			'change-payment-method'      => 'subscriptions',
		];

		/**
		 * Filter nested account routes and the menu endpoint that owns each one.
		 *
		 * @param array<string, string> $parent_map Child endpoint => parent endpoint.
		 */
		$parent_map = apply_filters( 'codela_my_account_mobile_parent_endpoint_map', $parent_map );
		$parent_map = is_array( $parent_map ) ? $parent_map : [];

		foreach ( $parent_map as $child_endpoint => $parent_endpoint ) {
			$child_endpoint  = sanitize_key( (string) $child_endpoint );
			$parent_endpoint = sanitize_key( (string) $parent_endpoint );
			if (
				'' === $child_endpoint
				|| '' === $parent_endpoint
				|| ! function_exists( 'is_wc_endpoint_url' )
				|| ! is_wc_endpoint_url( $child_endpoint )
			) {
				continue;
			}

			$context['back_url']   = function_exists( 'wc_get_account_endpoint_url' )
				? wc_get_account_endpoint_url( $parent_endpoint )
				: $account_url;
			$context['back_label'] = $labels[ $parent_endpoint ] ?? $context['back_label'];

			if ( 'view-order' === $child_endpoint ) {
				$order_id     = function_exists( 'get_query_var' ) ? absint( get_query_var( 'view-order' ) ) : 0;
				$order        = $order_id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
				$order_number = $order instanceof \WC_Order
					&& function_exists( 'get_current_user_id' )
					&& (int) $order->get_user_id() === (int) get_current_user_id()
					? (string) $order->get_order_number()
					: '';
				$context['title'] = '' !== $order_number
					? sprintf(
						/* translators: %s: order number. */
						__( 'Order #%s', 'codela-commerce-toolkit' ),
						$order_number
					)
					: __( 'Order details', 'codela-commerce-toolkit' );
			} elseif ( 'add-payment-method' === $child_endpoint ) {
				$context['title'] = __( 'Add payment method', 'codela-commerce-toolkit' );
			}

			break;
		}

		/* WooCommerce uses the same endpoint for the address index and editor. */
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' ) ) {
			global $wp;

			$address_type = isset( $wp ) && is_array( $wp->query_vars ?? null )
				? sanitize_key( (string) ( $wp->query_vars['edit-address'] ?? '' ) )
				: '';
			if ( '' !== $address_type ) {
				$context['back_url'] = function_exists( 'wc_get_account_endpoint_url' )
					? wc_get_account_endpoint_url( 'edit-address' )
					: $account_url;
				$context['back_label'] = $labels['edit-address'] ?? __( 'Addresses', 'codela-commerce-toolkit' );
				$context['title']      = __( 'Edit address', 'codela-commerce-toolkit' );
			}
		}

		/**
		 * Filter the final mobile endpoint navigation context.
		 *
		 * @param array<string, string>            $context Mobile parent/title values.
		 * @param array<int, array<string, mixed>> $items   Filtered account items.
		 */
		$filtered_context = apply_filters( 'codela_my_account_mobile_navigation_context', $context, $items );
		if ( is_array( $filtered_context ) ) {
			$context = $filtered_context;
		}

		return [
			'back_url'   => isset( $context['back_url'] ) ? (string) $context['back_url'] : $account_url,
			'back_label' => isset( $context['back_label'] ) ? (string) $context['back_label'] : __( 'My account', 'codela-commerce-toolkit' ),
			'title'      => isset( $context['title'] ) ? (string) $context['title'] : $current_label,
		];
	}

	/**
	 * Render the mobile fullscreen shell header with title and close button.
	 *
	 * Hidden on desktop by CSS. On mobile the account area fills the viewport,
	 * so this header gives the user a clear exit back to the storefront.
	 *
	 * @return void
	 */
	private static function render_shell_close_header(): void {
		$close_url = home_url( '/' );
		?>
		<header class="cdl-account-shell-header">
			<span class="cdl-account-shell-header__title"><?php esc_html_e( 'My account', 'codela-commerce-toolkit' ); ?></span>
			<a class="cdl-account-shell-header__close" href="<?php echo esc_url( $close_url ); ?>" data-cdl-close-account aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<line x1="18" y1="6" x2="6" y2="18"/>
					<line x1="6" y1="6" x2="18" y2="18"/>
				</svg>
			</a>
		</header>
		<?php
	}

	/**
	 * Render the signed-in customer identity without owning avatar uploads.
	 *
	 * get_avatar() preserves Gravatar and avatar-plugin filters. If avatars are
	 * disabled, a local initial keeps the layout balanced without a dependency.
	 *
	 * @param string $modifier Responsive profile copy.
	 * @return void
	 */
	private static function render_account_profile( string $modifier ): void {
		$modifier = in_array( $modifier, [ 'desktop', 'mobile' ], true ) ? $modifier : 'desktop';
		$user     = null !== self::$preview ? null : wp_get_current_user();
		if ( null === self::$preview && ( ! $user || ! $user->exists() ) ) {
			return;
		}

		$display_name = null !== self::$preview
			? (string) self::$preview['name']
			: ( '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : (string) $user->user_login );
		$email        = sanitize_email( null !== self::$preview ? (string) self::$preview['email'] : (string) $user->user_email );
		$avatar_size  = 'mobile' === $modifier ? 100 : 48;
		$avatar       = null !== self::$preview ? '' : get_avatar(
			$user->ID,
			$avatar_size,
			'',
			$display_name,
			[
				'class'   => 'cdl-account-profile__avatar-image',
				'loading' => 'mobile' === $modifier ? 'eager' : 'lazy',
			]
		);
		$initial      = function_exists( 'mb_substr' )
			? mb_substr( $display_name, 0, 1 )
			: substr( $display_name, 0, 1 );
		$initial      = function_exists( 'mb_strtoupper' )
			? mb_strtoupper( $initial )
			: strtoupper( $initial );

		echo '<div class="cdl-account-profile cdl-account-profile--' . esc_attr( $modifier ) . '">';
		echo '<span class="cdl-account-profile__avatar" aria-hidden="true">';
		if ( is_string( $avatar ) && '' !== $avatar ) {
			echo wp_kses_post( $avatar );
		} else {
			echo '<span class="cdl-account-profile__initial">' . esc_html( $initial ) . '</span>';
		}
		echo '</span>';
		echo '<span class="cdl-account-profile__copy">';
		if ( 'mobile' === $modifier ) {
			$greeting_label = sprintf(
				/* translators: %s: customer display name. Kept empty here so the translated salutation can be styled separately. */
				__( 'Hello, %s', 'codela-commerce-toolkit' ),
				''
			);
			$greeting_label = trim( $greeting_label, " \t\n\r\0\x0B,.:;!?" );

			echo '<span class="cdl-account-profile__eyebrow">' . esc_html( $greeting_label ) . '</span>';
			echo '<strong>' . esc_html( $display_name ) . '</strong>';
		} else {
			echo '<strong>' . esc_html( $display_name ) . '</strong>';
		}
		if ( '' !== $email ) {
			echo '<span class="cdl-account-profile__email">' . esc_html( $email ) . '</span>';
		}
		echo '</span>';
		echo '</div>';
	}

	/**
	 * Determine whether WooCommerce is rendering the account orders endpoint.
	 *
	 * @return bool
	 */
	private static function is_orders_endpoint(): bool {
		return function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'orders' );
	}

	/**
	 * Determine whether WooCommerce is rendering a single order.
	 *
	 * @return bool
	 */
	private static function is_view_order_endpoint(): bool {
		return function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'view-order' );
	}

	/**
	 * Determine whether WooCommerce is rendering Codela's Quotes endpoint.
	 *
	 * @return bool
	 */
	private static function is_quotes_endpoint(): bool {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'quotes' ) ) {
			return true;
		}

		global $wp;

		return isset( $wp )
			&& is_array( $wp->query_vars ?? null )
			&& array_key_exists( 'quotes', $wp->query_vars );
	}

	/**
	 * Determine whether the optional layout should run.
	 *
	 * @return bool
	 */
	private static function is_account_context(): bool {
		if ( null !== self::$preview ) {
			return true;
		}
		if ( is_admin() || ! is_user_logged_in() || ! function_exists( 'is_account_page' ) ) {
			return false;
		}

		return self::is_enabled() && is_account_page();
	}

	/**
	 * Read and validate the stored appearance value.
	 *
	 * @return bool
	 */
	private static function is_enabled(): bool {
		return function_exists( 'codela_store_appearance_is_enabled' )
			&& codela_store_appearance_is_enabled( 'account' );
	}

	/**
	 * Detect the real dashboard without swallowing custom endpoint callbacks.
	 *
	 * @return bool
	 */
	private static function is_dashboard_request(): bool {
		if ( null !== self::$preview ) {
			return true;
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
			return false;
		}

		global $wp;

		$query_vars = ( isset( $wp ) && is_array( $wp->query_vars ?? null ) )
			? $wp->query_vars
			: [];

		foreach ( array_keys( $query_vars ) as $query_var ) {
			$query_var = sanitize_key( (string) $query_var );
			if ( '' === $query_var || 'pagename' === $query_var ) {
				continue;
			}

			if ( false !== has_action( 'woocommerce_account_' . $query_var . '_endpoint' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get the newest active order, falling back to the newest order overall.
	 *
	 * @param int $customer_id Current customer ID.
	 * @return \WC_Order|null
	 */
	private static function get_relevant_order( int $customer_id ) {
		if ( $customer_id < 1 || ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}

		static $order_cache = [];
		if ( array_key_exists( $customer_id, $order_cache ) ) {
			return $order_cache[ $customer_id ];
		}

		$active_statuses = [];
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( array_keys( wc_get_order_statuses() ) as $status_key ) {
				$status = preg_replace( '/^wc-/', '', (string) $status_key );
				if ( ! in_array( $status, [ 'completed', 'cancelled', 'refunded' ], true ) ) {
					$active_statuses[] = sanitize_key( $status );
				}
			}
		}

		$common_args = [
			'customer' => $customer_id,
			'limit'    => 1,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'return'   => 'objects',
		];

		$orders = [];
		if ( $active_statuses ) {
			$orders = wc_get_orders(
				array_merge(
					$common_args,
					[ 'status' => array_values( array_unique( $active_statuses ) ) ]
				)
			);
		}

		if ( ! $orders ) {
			$orders = wc_get_orders( $common_args );
		}

		$order = is_array( $orders ) ? reset( $orders ) : null;

		$order_cache[ $customer_id ] = $order instanceof \WC_Order ? $order : null;

		return $order_cache[ $customer_id ];
	}

	/**
	 * Build one meaningful action for the selected order.
	 *
	 * @param \WC_Order $order Customer order.
	 * @return array<string, mixed>|null
	 */
	private static function get_order_action( \WC_Order $order ): ?array {
		$status     = sanitize_key( $order->get_status() );
		$order_url  = $order->get_view_order_url();
		$eft_module = null;
		if (
			function_exists( 'codela_is_module_active' )
			&& codela_is_module_active( 'eft-notify' )
			&& function_exists( 'codela_suite' )
		) {
			$suite = codela_suite();
			if ( is_object( $suite ) && method_exists( $suite, 'get_module' ) ) {
				$eft_module = $suite->get_module( 'eft-notify' );
			}
		}

		if (
			is_object( $eft_module )
			&& is_callable( [ $eft_module, 'has_existing_notification_for_order' ] )
			&& in_array( $status, [ 'pending', 'on-hold' ], true )
			&& 'bacs' === sanitize_key( $order->get_payment_method() )
			&& ! $eft_module->has_existing_notification_for_order( $order )
		) {
			return [
				'type'        => 'payment',
				'title'       => __( 'Payment notification is waiting', 'codela-commerce-toolkit' ),
				'description' => __( 'If you completed a bank transfer, send its details for this order.', 'codela-commerce-toolkit' ),
				'label'       => __( 'Send payment notification', 'codela-commerce-toolkit' ),
				'url'         => add_query_arg( 'codela_open', 'eft', $order_url ),
				'external'    => false,
			];
		}

		if ( in_array( $status, [ 'pending', 'failed' ], true ) && $order->needs_payment() ) {
			return [
				'type'        => 'payment',
				'title'       => __( 'Payment is required', 'codela-commerce-toolkit' ),
				'description' => __( 'Complete the payment to continue processing this order.', 'codela-commerce-toolkit' ),
				'label'       => __( 'Complete payment', 'codela-commerce-toolkit' ),
				'url'         => $order->get_checkout_payment_url(),
				'external'    => false,
			];
		}

		if ( \Codela\Modules\StorePickup\Pickup::STATUS === $status ) {
			$where = \Codela\Modules\StorePickup\Pickup::where( $order );
			return [
				'type'        => 'shipping',
				'title'       => __( 'Your order is ready', 'codela-commerce-toolkit' ),
				'description' => implode( ' · ', array_filter( $where ) ),
				'label'       => __( 'View order', 'codela-commerce-toolkit' ),
				'url'         => $order_url,
				'external'    => false,
			];
		}

		if ( 'shipped' === $status ) {
			$tracking_url = '';
			$carrier      = sanitize_key( (string) $order->get_meta( '_codela_cargo_carrier', true ) );
			$tracking     = sanitize_text_field( (string) $order->get_meta( '_codela_cargo_tracking_no', true ) );
			$cargo_class  = 'Codela\\Modules\\CargoTracking\\Module';

			if (
				'' !== $carrier
				&& '' !== $tracking
				&& class_exists( $cargo_class )
				&& is_callable( [ $cargo_class, 'get_track_url' ] )
			) {
				$tracking_url = (string) $cargo_class::get_track_url( $carrier, $tracking );
			}

			return [
				'type'        => 'shipping',
				'title'       => __( 'Your order is on its way', 'codela-commerce-toolkit' ),
				'description' => __( 'Follow the latest shipment details for this order.', 'codela-commerce-toolkit' ),
				'label'       => '' !== $tracking_url
					? __( 'Track shipment', 'codela-commerce-toolkit' )
					: __( 'View order', 'codela-commerce-toolkit' ),
				'url'         => '' !== $tracking_url ? $tracking_url : $order_url,
				'external'    => '' !== $tracking_url,
			];
		}

		return null;
	}

	/**
	 * Render the dashboard's compact mobile order summary.
	 *
	 * The summary always links to the order detail. A contextual payment or
	 * shipment action is rendered as a separate sibling link so interactive
	 * elements are never nested and the order route remains predictable.
	 *
	 * @param \WC_Order                 $order  Customer order.
	 * @param array<string, mixed>|null $action Optional contextual action.
	 * @return void
	 */
	private static function render_compact_order_row( \WC_Order $order, ?array $action = null ): void {
		$status       = sanitize_key( $order->get_status() );
		$status_label = wc_get_order_status_name( $status );
		$order_url    = $order->get_view_order_url();
		$date         = $order->get_date_created();
		$date_text    = $date ? wc_format_datetime( $date ) : '';
		$date_value   = $date ? gmdate( 'c', $date->getTimestamp() ) : '';
		$has_action   = is_array( $action )
			&& ! empty( $action['url'] )
			&& ! empty( $action['label'] );
		$action_url   = $has_action ? (string) $action['url'] : '';
		$show_action  = $has_action && $action_url !== $order_url;
		$external     = $has_action && ! empty( $action['external'] );
		$order_title  = sprintf(
			/* translators: %s: order number. */
			__( 'Order #%s', 'codela-commerce-toolkit' ),
			$order->get_order_number()
		);
		$title_id     = 'cdl-account-order-compact-title-' . absint( $order->get_id() );
		$card_class   = $show_action
			? 'cdl-account-order-compact cdl-account-order-compact--has-action'
			: 'cdl-account-order-compact';

		echo '<section class="' . esc_attr( $card_class ) . '" aria-labelledby="' . esc_attr( $title_id ) . '">';
		echo '<a class="cdl-account-order-compact__link" href="' . esc_url( $order_url ) . '" aria-label="' . esc_attr( $order_title . ': ' . $status_label ) . '">';
		echo '<span class="cdl-account-order-compact__main">';
		echo '<span class="cdl-account-order-compact__eyebrow">' . esc_html__( 'Latest order', 'codela-commerce-toolkit' ) . '</span>';
		echo '<strong id="' . esc_attr( $title_id ) . '">' . esc_html( $order_title ) . '</strong>';
		if ( '' !== $date_text ) {
			echo '<time class="cdl-account-order-compact__date" datetime="' . esc_attr( $date_value ) . '">' . esc_html( $date_text ) . '</time>';
		}
		echo '</span>';
		echo '<span class="cdl-account-order-compact__aside">';
		echo '<span class="cdl-account-status cdl-account-status--' . esc_attr( sanitize_html_class( $status ) ) . '">';
		echo esc_html( $status_label );
		echo '</span>';
		echo '<span class="cdl-account-order-compact__total">' . wp_kses_post( $order->get_formatted_order_total() ) . '</span>';
		echo '</span>';
		echo '<span class="cdl-account-order-compact__chevron" aria-hidden="true"></span>';
		echo '</a>';

		if ( $show_action ) {
			echo '<a class="cdl-account-order-compact__action" href="' . esc_url( $action_url ) . '"';
			if ( $external ) {
				echo ' target="_blank" rel="noopener noreferrer"';
			}
			echo ' aria-label="' . esc_attr( (string) $action['label'] . ': ' . $order_title ) . '">';
			echo esc_html( (string) $action['label'] );
			echo '<span aria-hidden="true">&rarr;</span></a>';
		}

		echo '</section>';
	}

	/**
	 * Render the latest/active order summary.
	 *
	 * The contextual payment/shipping action is part of this same component so
	 * the dashboard never repeats the selected order in a separate notice.
	 *
	 * @param \WC_Order                 $order  Customer order.
	 * @param array<string, mixed>|null $action Optional contextual action.
	 * @return void
	 */
	private static function render_order_card( \WC_Order $order, ?array $action = null ): void {
		$date         = $order->get_date_created();
		$date_text    = $date ? wc_format_datetime( $date ) : '';
		$status       = sanitize_key( $order->get_status() );
		$status_label = wc_get_order_status_name( $status );
		$order_label  = in_array( $status, [ 'completed', 'cancelled', 'refunded' ], true )
			? __( 'Latest order', 'codela-commerce-toolkit' )
			: __( 'Latest active order', 'codela-commerce-toolkit' );
		$has_action   = is_array( $action );
		$action_type  = $has_action && in_array( $action['type'] ?? '', [ 'payment', 'shipping' ], true )
			? (string) $action['type']
			: 'payment';
		$action_url   = $has_action && ! empty( $action['url'] )
			? (string) $action['url']
			: $order->get_view_order_url();
		$action_label = $has_action && ! empty( $action['label'] )
			? (string) $action['label']
			: __( 'View order details', 'codela-commerce-toolkit' );
		$external     = $has_action && ! empty( $action['external'] );
		$order_class  = $has_action
			? 'cdl-account-order cdl-account-order--has-action'
			: 'cdl-account-order';
		$footer_class = $has_action
			? 'cdl-account-order__footer'
			: 'cdl-account-order__footer cdl-account-order__footer--simple';
		$button_class = $has_action
			? 'cdl-account-button cdl-account-button--primary'
			: 'cdl-account-button cdl-account-button--secondary';
		$order_title  = sprintf(
			/* translators: %s: order number. */
			__( 'Order #%s', 'codela-commerce-toolkit' ),
			$order->get_order_number()
		);

		echo '<section class="' . esc_attr( $order_class ) . '" aria-labelledby="cdl-account-order-title">';
		echo '<header class="cdl-account-order__header">';
		echo '<div class="cdl-account-order__heading"><span class="cdl-account-section-label">' . esc_html( $order_label ) . '</span>';
		echo '<h2 id="cdl-account-order-title">';
		echo esc_html( $order_title );
		echo '</h2></div>';
		echo '<span class="cdl-account-status cdl-account-status--' . esc_attr( sanitize_html_class( $status ) ) . '">';
		echo esc_html( $status_label );
		echo '</span>';
		echo '</header>';

		echo '<dl class="cdl-account-order__meta">';
		echo '<div><dt>' . esc_html__( 'Order date', 'codela-commerce-toolkit' ) . '</dt><dd>' . esc_html( $date_text ) . '</dd></div>';
		echo '<div><dt>' . esc_html__( 'Total', 'codela-commerce-toolkit' ) . '</dt><dd>' . wp_kses_post( $order->get_formatted_order_total() ) . '</dd></div>';
		echo '</dl>';

		echo '<footer class="' . esc_attr( $footer_class ) . '">';
		if ( $has_action ) {
			echo '<div class="cdl-account-order__action cdl-account-order__action--' . esc_attr( sanitize_html_class( $action_type ) ) . '">';
			echo '<span class="cdl-account-order__action-icon" aria-hidden="true"></span>';
			echo '<div class="cdl-account-order__action-copy">';
			echo '<strong>' . esc_html( (string) ( $action['title'] ?? '' ) ) . '</strong>';
			echo '<p>' . esc_html( (string) ( $action['description'] ?? '' ) ) . '</p>';
			echo '</div>';
			echo '</div>';
		}

		echo '<a class="' . esc_attr( $button_class ) . '" href="' . esc_url( $action_url ) . '"';
		if ( $external ) {
			echo ' target="_blank" rel="noopener noreferrer"';
		}
		echo '>';
		echo esc_html( $action_label );
		echo '<span aria-hidden="true">&rarr;</span></a>';
		echo '</footer>';
		echo '</section>';
	}

	/**
	 * Render the first-order empty state.
	 *
	 * @return void
	 */
	private static function render_empty_order_card(): void {
		$shop_url = function_exists( 'wc_get_page_permalink' )
			? wc_get_page_permalink( 'shop' )
			: home_url( '/' );

		echo '<section class="cdl-account-empty" aria-labelledby="cdl-account-empty-title">';
		echo '<div><span class="cdl-account-section-label">' . esc_html__( 'Orders', 'codela-commerce-toolkit' ) . '</span>';
		echo '<h2 id="cdl-account-empty-title">' . esc_html__( 'No orders yet', 'codela-commerce-toolkit' ) . '</h2>';
		echo '<p>' . esc_html__( 'When you place an order, its current status will appear here.', 'codela-commerce-toolkit' ) . '</p></div>';
		echo '<a class="cdl-account-button cdl-account-button--primary" href="' . esc_url( $shop_url ) . '">';
		echo esc_html__( 'Start shopping', 'codela-commerce-toolkit' );
		echo '<span aria-hidden="true">&rarr;</span></a>';
		echo '</section>';
	}

}

MyAccountLayout::register_hooks();
