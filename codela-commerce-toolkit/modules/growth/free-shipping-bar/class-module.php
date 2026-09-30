<?php
namespace Codela\Modules\FreeShippingBar;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * Free Shipping Bar — "Add ₺150 more for free shipping" with a progress bar
 * in the classic cart and checkout.
 *
 * The threshold is read from WooCommerce's own Free shipping method for the
 * customer's shipping zone (or entered manually), and the cart amount is
 * computed exactly as WooCommerce decides free-shipping eligibility, so the
 * bar never claims free shipping that the checkout then does not give.
 * Cart-dependent, so it is not shown on (often cached) product pages.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'free-shipping-bar';

    public function init() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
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
    }

    protected function defaults(): array {
        return [
            'threshold_mode' => 'auto',
            'threshold'      => 0,
            'show_cart'      => 1,
            'show_checkout'  => 1,
            'msg_progress'   => __( 'Add {remaining} more for free shipping.', 'codela-commerce-toolkit' ),
            'msg_done'       => __( 'Your order ships free.', 'codela-commerce-toolkit' ),
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $mode      = sanitize_key( wp_unslash( $_POST['threshold_mode'] ?? 'auto' ) );
        $threshold = function_exists( 'wc_format_decimal' )
            ? (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['threshold'] ?? '0' ) ) )
            : (float) sanitize_text_field( wp_unslash( $_POST['threshold'] ?? '0' ) );

        $this->save_settings( [
            'threshold_mode' => in_array( $mode, [ 'auto', 'manual' ], true ) ? $mode : 'auto',
            'threshold'      => max( 0, $threshold ),
            'show_cart'      => empty( $_POST['show_cart'] ) ? 0 : 1,
            'show_checkout'  => empty( $_POST['show_checkout'] ) ? 0 : 1,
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
        $s = $this->get_settings();
        if ( 'manual' !== $s['threshold_mode'] ) {
            $auto = $this->zone_threshold();
            if ( $auto ) {
                return $auto;
            }
        }
        $manual = (float) $s['threshold'];
        return $manual > 0 ? [ 'amount' => $manual, 'ignore_discounts' => false ] : null;
    }

    private function zone_threshold(): ?array {
        if ( ! function_exists( 'WC' ) || ! WC()->cart || ! class_exists( '\WC_Shipping_Zones' ) ) {
            return null;
        }
        $packages = WC()->cart->get_shipping_packages();
        $package  = $packages ? reset( $packages ) : null;
        if ( ! $package ) {
            return null;
        }
        $zone = \WC_Shipping_Zones::get_zone_matching_package( $package );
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

    /** Bar above the block cart / block checkout, with what the live script needs. */
    public function render_block_bar( $content, $block ) {
        $is_cart = 'woocommerce/cart' === ( $block['blockName'] ?? '' );
        $s       = $this->get_settings();
        if ( empty( $s[ $is_cart ? 'show_cart' : 'show_checkout' ] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
            return $content;
        }
        $threshold = $this->current_threshold();
        if ( ! $threshold ) {
            return $content;
        }
        $context = $is_cart ? 'cart' : 'checkout';
        $bar     = ( ! WC()->cart->is_empty() && WC()->cart->needs_shipping() )
            ? $this->render_markup( $this->cart_amount( $threshold['ignore_discounts'] ), $threshold['amount'], $context )
            : '';
        $config  = [
            'threshold'       => $threshold['amount'],
            'ignoreDiscounts' => $threshold['ignore_discounts'],
            'inclTax'         => WC()->cart->display_prices_including_tax(),
            'context'         => $context,
            'progress'        => (string) $s['msg_progress'],
            'done'            => (string) $s['msg_done'],
        ];
        $this->enqueue_block_script();
        return '<div class="cdl-fsb-block" data-cdl-fsb="' . esc_attr( (string) wp_json_encode( $config ) ) . '">' . $bar . '</div>' . $content;
    }

    private function enqueue_block_script(): void {
        $base_dir = $this->get_module_base_dir();
        $file     = $base_dir . '/assets/blocks.js';
        if ( file_exists( $file ) ) {
            wp_enqueue_script( 'codela-free-shipping-bar-blocks', $this->get_module_base_url() . 'assets/blocks.js', [ 'wp-data' ], (string) filemtime( $file ), true );
        }
    }

    public function enqueue_assets() {
        if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() ) ) {
            return;
        }
        $base_dir = $this->get_module_base_dir();
        wp_enqueue_style( 'codela-free-shipping-bar', $this->get_module_base_url() . 'assets/frontend.css', [], filemtime( $base_dir . '/assets/frontend.css' ) );
        if ( function_exists( 'codela_storefront_design_enqueue' ) ) {
            codela_storefront_design_enqueue( 'codela-free-shipping-bar' );
        }
    }
}
