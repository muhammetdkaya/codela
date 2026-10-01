<?php
namespace Codela\Modules\FreeShippingBar;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * Free Shipping Bar — "Add ₺150 more for free shipping" with a progress bar
 * on the product page, cart and checkout (classic and block).
 *
 * Display only by default: it never changes shipping rates, prices or orders.
 * The optional "select free shipping" setting only pre-selects WooCommerce's
 * own Free shipping rate the first time it becomes available. The
 * threshold always comes from WooCommerce's own Free shipping method for the
 * customer's zone, and the cart amount is computed exactly as WooCommerce
 * decides free-shipping eligibility, so the bar never promises free shipping
 * that checkout does not give. On product pages (often cached) the bar is
 * filled in the browser from the visitor's own cart via the Store API.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'free-shipping-bar';

    public function init() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        $priority = function_exists( 'codela_conversion_tools_priority' ) ? codela_conversion_tools_priority( 'free-shipping-bar' ) : 33;
        add_action( 'woocommerce_single_product_summary', [ $this, 'render_product' ], $priority );
        // Inside the cart totals block, which WooCommerce re-renders on every cart update.
        add_action( 'woocommerce_before_cart_totals', [ $this, 'render_cart' ] );
        // Inside #order_review (the summary column), so theme column layouts
        // never squeeze it between floated columns.
        add_action( 'woocommerce_checkout_order_review', [ $this, 'render_checkout' ], 5 );
        add_filter( 'woocommerce_update_order_review_fragments', [ $this, 'checkout_fragment' ] );
        // Block-based cart and checkout: above the block, kept current in the
        // browser from WooCommerce's cart data store (no page reload there).
        add_filter( 'render_block_woocommerce/cart', [ $this, 'render_block_bar' ], 10, 2 );
        add_filter( 'render_block_woocommerce/checkout', [ $this, 'render_block_bar' ], 10, 2 );
        if ( ! empty( $this->get_settings()['auto_select'] ) ) {
            // WooCommerce re-picks the selected rate through this filter whenever
            // the available rates change (e.g. free shipping just appeared).
            add_filter( 'woocommerce_shipping_chosen_method', [ $this, 'preselect_free_shipping' ], 100, 3 );
        }
    }

    protected function defaults(): array {
        return [
            'show_product'   => 1,
            'show_cart'      => 1,
            'show_checkout'  => 1,
            'auto_select'    => 0,
            'msg_progress'   => __( 'Add {remaining} more for free shipping.', 'codela-commerce-toolkit' ),
            'msg_done'       => __( 'Your order ships free.', 'codela-commerce-toolkit' ),
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $this->save_settings( [
            'show_product'   => empty( $_POST['show_product'] ) ? 0 : 1,
            'show_cart'      => empty( $_POST['show_cart'] ) ? 0 : 1,
            'show_checkout'  => empty( $_POST['show_checkout'] ) ? 0 : 1,
            'auto_select'    => empty( $_POST['auto_select'] ) ? 0 : 1,
            'msg_progress'   => sanitize_text_field( wp_unslash( $_POST['msg_progress'] ?? '' ) ),
            'msg_done'       => sanitize_text_field( wp_unslash( $_POST['msg_done'] ?? '' ) ),
        ] );
        $this->redirect_back( 'codela-free-shipping-bar' );
    }

    // ─── Threshold & cart amount ──────────────────────────────────

    /**
     * Free shipping minimum for the current cart's shipping zone.
     *
     * @return array{amount:float,ignore_discounts:bool}|null
     */
    public function current_threshold(): ?array {
        if ( ! function_exists( 'WC' ) || ! WC()->cart || ! class_exists( '\WC_Shipping_Zones' ) ) {
            return null;
        }
        $packages = WC()->cart->get_shipping_packages();
        $package  = $packages ? reset( $packages ) : null;
        if ( ! $package ) {
            return null;
        }
        return self::zone_free_shipping( \WC_Shipping_Zones::get_zone_matching_package( $package ) );
    }

    /**
     * Free shipping minimum of one zone, or null when the zone has no Free
     * shipping method that the cart total alone can unlock.
     */
    public static function zone_free_shipping( $zone ): ?array {
        foreach ( $zone->get_shipping_methods( true ) as $method ) {
            if ( 'free_shipping' !== $method->id ) {
                continue;
            }
            // 'coupon' and 'both' need a coupon: the cart total alone cannot unlock them.
            if ( ! in_array( $method->get_option( 'requires' ), [ 'min_amount', 'either' ], true ) ) {
                continue;
            }
            $min = (float) $method->get_option( 'min_amount' );
            if ( $min > 0 ) {
                return [ 'amount' => $min, 'ignore_discounts' => 'yes' === $method->get_option( 'ignore_discounts' ) ];
            }
        }
        return null;
    }

    /** Cart amount exactly as WC_Shipping_Free_Shipping::is_available() computes it. */
    public function cart_amount( bool $ignore_discounts ): float {
        $cart  = WC()->cart;
        $total = (float) $cart->get_displayed_subtotal();
        if ( ! $ignore_discounts ) {
            $total -= (float) $cart->get_discount_total();
            if ( $cart->display_prices_including_tax() ) {
                $total -= (float) $cart->get_discount_tax();
            }
        }
        return round( $total, wc_get_price_decimals() );
    }

    // ─── Optional: pre-select free shipping ───────────────────────

    /**
     * When WooCommerce's Free shipping rate first becomes available for the
     * cart, make it the selected rate (WooCommerce otherwise keeps the paid
     * rate that was selected before). Runs once per availability: if the
     * customer then picks a paid rate on purpose, that choice is kept until
     * free shipping disappears and appears again. Rates and prices are not
     * changed.
     *
     * @param string $default WooCommerce's choice for the package.
     * @param array  $rates   Available rates.
     */
    public function preselect_free_shipping( $default, $rates, $chosen = '' ) {
        if ( ! is_array( $rates ) || ! function_exists( 'WC' ) || ! WC()->session ) {
            return $default;
        }
        $free = null;
        foreach ( $rates as $rate_id => $rate ) {
            if ( is_object( $rate ) && method_exists( $rate, 'get_method_id' ) && 'free_shipping' === $rate->get_method_id() ) {
                $free = (string) $rate_id;
                break;
            }
        }
        $seen = (bool) WC()->session->get( 'codela_fsb_free_seen' );
        if ( null === $free ) {
            if ( $seen ) {
                WC()->session->set( 'codela_fsb_free_seen', 0 );
            }
            return $default;
        }
        if ( ! $seen ) {
            WC()->session->set( 'codela_fsb_free_seen', 1 );
            return $free;
        }
        return $default;
    }

    // ─── Rendering ────────────────────────────────────────────────

    /**
     * Bar markup for an amount and threshold. Shared by the storefront and
     * the admin module preview.
     */
    public function render_markup( float $amount, float $threshold, string $context ): string {
        if ( $threshold <= 0 ) {
            return '';
        }
        $s         = $this->get_settings();
        $remaining = max( 0, $threshold - $amount );
        $done      = $remaining <= 0;
        $percent   = $done ? 100 : max( 0, min( 100, round( $amount / $threshold * 100, 1 ) ) );

        if ( $done ) {
            $text = esc_html( (string) $s['msg_done'] );
        } else {
            $marker = '@@CDLFSBREMAINING@@';
            $text   = esc_html( str_replace( '{remaining}', $marker, (string) $s['msg_progress'] ) );
            $text   = str_replace( $marker, '<strong>' . wp_strip_all_tags( wc_price( $remaining ) ) . '</strong>', $text );
        }

        $icon = $done
            ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>'
            : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>';

        return '<div class="cdl-fsb cdl-fsb--' . esc_attr( $context ) . ( $done ? ' is-done' : '' ) . '" role="status" aria-live="polite">'
            . '<div class="cdl-fsb-text"><span class="cdl-fsb-ico">' . $icon . '</span><span>' . $text . '</span></div>'
            . '<div class="cdl-fsb-track" aria-hidden="true"><span class="cdl-fsb-fill" style="width:' . esc_attr( (string) $percent ) . '%"></span></div>'
            . '</div>';
    }

    private function cart_markup( string $context ): string {
        if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() || ! WC()->cart->needs_shipping() ) {
            return '';
        }
        $threshold = $this->current_threshold();
        if ( ! $threshold ) {
            return '';
        }
        return $this->render_markup( $this->cart_amount( $threshold['ignore_discounts'] ), $threshold['amount'], $context );
    }

    public function render_cart() {
        if ( ! empty( $this->get_settings()['show_cart'] ) ) {
            echo $this->cart_markup( 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_markup().
        }
    }

    public function render_checkout() {
        if ( ! empty( $this->get_settings()['show_checkout'] ) ) {
            // Wrapper stays even when empty so the order-review refresh can fill it later.
            echo '<div class="cdl-fsb-slot">' . $this->cart_markup( 'checkout' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_markup().
        }
    }

    /** Refresh the checkout bar with every order-review update. */
    public function checkout_fragment( $fragments ) {
        if ( ! empty( $this->get_settings()['show_checkout'] ) && is_array( $fragments ) ) {
            $fragments['.cdl-fsb-slot'] = '<div class="cdl-fsb-slot">' . $this->cart_markup( 'checkout' ) . '</div>';
        }
        return $fragments;
    }

    /** Empty-cart line for the product page: "Free shipping on orders over ₺1,500." */
    public function render_empty( float $threshold ): string {
        $marker = '@@CDLFSBTHRESHOLD@@';
        $text   = esc_html( str_replace( '{threshold}', $marker, self::empty_message() ) );
        $text   = str_replace( $marker, '<strong>' . wp_strip_all_tags( wc_price( $threshold ) ) . '</strong>', $text );
        return '<div class="cdl-fsb cdl-fsb--product is-empty" role="status"><div class="cdl-fsb-text"><span class="cdl-fsb-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg></span><span>' . $text . '</span></div></div>';
    }

    private static function empty_message(): string {
        /* translators: {threshold} is replaced with the free shipping minimum, e.g. ₺1,500. */
        return __( 'Free shipping on orders over {threshold}.', 'codela-commerce-toolkit' );
    }

    /**
     * Host element for pages where the cart changes without a reload or the
     * HTML may be cached: server markup for the first paint, then the browser
     * keeps it current (block data store, or the Store API on product pages).
     */
    /** What the browser needs to draw the bar for a context; null when there is no threshold. */
    private function live_config( string $context ): ?array {
        $threshold = $this->current_threshold();
        if ( ! $threshold || ! function_exists( 'WC' ) || ! WC()->cart ) {
            return null;
        }
        $s = $this->get_settings();
        return [
            'threshold'       => $threshold['amount'],
            'ignoreDiscounts' => $threshold['ignore_discounts'],
            'inclTax'         => WC()->cart->display_prices_including_tax(),
            'context'         => $context,
            'progress'        => (string) $s['msg_progress'],
            'done'            => (string) $s['msg_done'],
            'empty'           => 'product' === $context ? self::empty_message() : '',
            'emptyThreshold'  => wp_strip_all_tags( wc_price( $threshold['amount'] ) ),
            'storeApi'        => 'product' === $context ? esc_url_raw( rest_url( 'wc/store/v1/cart' ) ) : '',
        ];
    }

    /**
     * Host element for product pages (often cached): server markup for the
     * first paint, then the browser fills in the visitor's own cart.
     */
    private function live_host( string $context ): string {
        $config = $this->live_config( $context );
        if ( ! $config ) {
            return '';
        }
        $has = ! WC()->cart->is_empty() && WC()->cart->needs_shipping();
        if ( $has ) {
            $threshold = $this->current_threshold();
            $initial   = $this->render_markup( $this->cart_amount( $threshold['ignore_discounts'] ), $threshold['amount'], $context );
        } else {
            $initial = 'product' === $context ? $this->render_empty( (float) $config['threshold'] ) : '';
        }
        $this->enqueue_live_script();
        return '<div class="cdl-fsb-live cdl-fsb-live--' . esc_attr( $context ) . '" data-cdl-fsb="' . esc_attr( (string) wp_json_encode( $config ) ) . '">' . $initial . '</div>';
    }

    /**
     * Block cart / block checkout: the bar is drawn in WooCommerce's order
     * summary sidebar (right column) through the ExperimentalOrderMeta slot;
     * here we only load the slot script and its settings.
     */
    public function render_block_bar( $content, $block ) {
        $is_cart = 'woocommerce/cart' === ( $block['blockName'] ?? '' );
        if ( empty( $this->get_settings()[ $is_cart ? 'show_cart' : 'show_checkout' ] ) ) {
            return $content;
        }
        $context = $is_cart ? 'cart' : 'checkout';
        $config  = $this->live_config( $context );
        if ( ! $config ) {
            return $content;
        }
        $this->enqueue_live_script();
        $base = $this->get_module_base_dir();
        $file = $base . '/assets/blocks-slot.js';
        if ( file_exists( $file ) ) {
            wp_enqueue_script( 'codela-free-shipping-bar-slot', $this->get_module_base_url() . 'assets/blocks-slot.js', [ 'codela-free-shipping-bar-live', 'wp-plugins', 'wp-element', 'wp-data', 'wc-blocks-checkout' ], (string) filemtime( $file ), true );
            wp_add_inline_script(
                'codela-free-shipping-bar-slot',
                'window.CodelaFreeShippingBarBlocks=Object.assign(window.CodelaFreeShippingBarBlocks||{},' . wp_json_encode( [ $context => $config ] ) . ');',
                'before'
            );
        }
        return $content;
    }

    /** Product page, on the Conversion Tools anchor chosen in the settings. */
    public function render_product() {
        if ( ! empty( $this->get_settings()['show_product'] ) && function_exists( 'is_product' ) && is_product() ) {
            echo $this->live_host( 'product' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_markup()/render_empty() and esc_attr() for the config.
        }
    }

    private function enqueue_live_script(): void {
        $file = $this->get_module_base_dir() . '/assets/live.js';
        if ( file_exists( $file ) ) {
            wp_enqueue_script( 'codela-free-shipping-bar-live', $this->get_module_base_url() . 'assets/live.js', [], (string) filemtime( $file ), true );
        }
    }

    public function enqueue_assets() {
        if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() || ( is_product() && ! empty( $this->get_settings()['show_product'] ) ) ) ) {
            return;
        }
        $base_dir = $this->get_module_base_dir();
        wp_enqueue_style( 'codela-free-shipping-bar', $this->get_module_base_url() . 'assets/frontend.css', [], filemtime( $base_dir . '/assets/frontend.css' ) );
        if ( function_exists( 'codela_storefront_design_enqueue' ) ) {
            codela_storefront_design_enqueue( 'codela-free-shipping-bar' );
        }
    }
}
