<?php
namespace Codela\Modules\Taksit;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'taksit';
    const MAX_INSTALLMENTS = 24;
    const ASSET_HANDLE = 'codela-taksit';

    public function init() {
        add_shortcode( 'codela_taksit', [ $this, 'shortcode_table' ] );
        add_action( 'codela_canvas_action_taksit_checkout_visibility', [ $this, 'handle_canvas_checkout_visibility_action' ], 10, 5 );
        add_action( 'codela_canvas_action_taksit_product_visibility', [ $this, 'handle_canvas_product_visibility_action' ], 10, 5 );

        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
            add_filter( 'woocommerce_product_tabs', [ $this, 'add_product_tab' ], 25 );
            add_action( 'woocommerce_review_order_after_order_total', [ $this, 'render_on_checkout' ], 10 );
            add_action( 'woocommerce_blocks_checkout_order_summary_after', [ $this, 'render_on_checkout_block' ], 10 );
            add_action( 'woocommerce_blocks_checkout_after_order_summary', [ $this, 'render_on_checkout_block' ], 10 );
        }
    }

    private function apply_canvas_checkout_visibility( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_taksit_checkout_visibility_state',
                __( 'Installment checkout visibility action requires an "active" or "paused" state.', 'codela-commerce-toolkit' )
            );
        }

        $settings                  = $this->get_settings();
        $settings['show_checkout'] = ( 'active' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );

        return true;
    }

    private function apply_canvas_product_visibility( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_taksit_product_visibility_state',
                __( 'Installment product visibility action requires an "active" or "paused" state.', 'codela-commerce-toolkit' )
            );
        }

        $settings                 = $this->get_settings();
        $settings['show_product'] = ( 'active' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );

        return true;
    }

    public function handle_canvas_checkout_visibility_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Installment checkout visibility action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_checkout_visibility( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: target state. */
                __( 'Installment checkout visibility set to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    public function handle_canvas_product_visibility_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Installment product visibility action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_product_visibility( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: target state. */
                __( 'Installment product visibility set to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    protected function defaults(): array {
        $rd = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'taksit' ) : [];
        return [
            'enabled'      => 1,
            'show_product' => 1,
            'show_cart'    => 1,
            'show_checkout'=> 0,
            'title'        => (string) ( $rd['title'] ?? '' ),
            'banks'        => is_array( $rd['banks'] ?? null ) ? $rd['banks'] : [],
        ];
    }

    public function get_settings() : array {
        $raw = codela_b64_unserialize( get_option( $this->option_key(), null ) );
        $defaults = $this->defaults();
        $s = is_array( $raw ) ? $raw : [];
        // Banks: DB wins if set, otherwise region defaults
        $banks = isset( $s['banks'] ) && is_array( $s['banks'] ) ? $s['banks'] : $defaults['banks'];
        foreach ( $banks as $bank_slug => $bank_data ) {
            if ( is_array( $bank_data ) && isset( $bank_data['label'] ) ) {
                $banks[ $bank_slug ]['label'] = $this->normalize_legacy_text( (string) $bank_data['label'] );
            }
        }
        $settings = codela_sanitize_settings( array_merge( $defaults, $s, [ 'banks' => $banks ] ) );
        $settings['enabled'] = 1;
        return $settings;
    }

    protected function save_settings( array $s ) : bool {
        return (bool) update_option( $this->option_key(), $s, false );
    }

    private function normalize_legacy_text( string $text ): string {
        $legacy = [
            'Maximum (Ä°ÅŸ BankasÄ±)'     => 'Maximum (İş Bankası)',
            'World (YapÄ± Kredi, VakÄ±f)' => 'World (Yapı Kredi, Vakıf)',
        ];

        return $legacy[ $text ] ?? $text;
    }

    private function get_display_title( array $settings ): string {
        $title = trim( (string) ( $settings['title'] ?? '' ) );

        if ( '' === $title || in_array( $title, [ 'Payment Plans', 'Payment Options' ], true ) ) {
            return __( 'Payment Plans', 'codela-commerce-toolkit' );
        }

        return $title;
    }

    protected function panel_keys(): array {
        return [ 'show_product', 'show_checkout', 'title', 'banks' ];
    }

    public function panel_change( array $answers ): string {
        $current = $this->get_settings();
        $values = array_intersect_key( $answers, array_flip( $this->panel_keys() ) ) + $current;
        $new = $this->rates( wp_slash( $values ) );
        $new['banks'] += $current['banks'];
        $new['show_cart'] = $current['show_cart'] ?? 0;
        $this->save_settings( $new + $current );
        return '';
    }

    private function rates( array $posted ): array {
        $current = $this->get_settings();
        $banks = [];

        if ( isset( $posted['banks'] ) && is_array( $posted['banks'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Each field is unslashed + sanitized individually in the loop body.
            foreach ( $posted['banks'] as $slug => $data ) {
                if ( ! is_array( $data ) ) {
                    continue;
                }
                $slug  = sanitize_key( wp_unslash( (string) $slug ) );
                $label = $this->normalize_legacy_text( sanitize_text_field( wp_unslash( $data['label'] ?? '' ) ) );
                if ( empty( $label ) ) continue;

                $enabled = ! empty( $data['enabled'] ) ? 1 : 0;
                $rates   = [];
                if ( isset( $data['rates'] ) && is_array( $data['rates'] ) ) {
                    foreach ( $data['rates'] as $m => $r ) {
                        $m = absint( wp_unslash( (string) $m ) );
                        if ( $m < 2 || $m > self::MAX_INSTALLMENTS ) continue;
                        $rate = trim( sanitize_text_field( wp_unslash( (string) $r ) ) );
                        if ( $rate === '' || $rate === '-' ) continue;
                        $rates[ $m ] = max( 0, min( 100, (float) str_replace( ',', '.', $rate ) ) );
                    }
                }
                ksort( $rates );
                $banks[ $slug ] = [
                    'label'   => $label,
                    'enabled' => $enabled,
                    'rates'   => $rates,
                ];
            }
        }

        $new = [
            'enabled'       => 1,
            'show_product'  => ! empty( $posted['show_product'] ) ? 1 : 0,
            'show_cart'     => 0,
            'show_checkout' => ! empty( $posted['show_checkout'] ) ? 1 : 0,
            'title'         => sanitize_text_field( wp_unslash( $posted['title'] ?? ( $current['title'] ?? __( 'Payment Plans', 'codela-commerce-toolkit' ) ) ) ),
            'banks'         => $banks,
        ];

        return $new;
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $new = $this->rates( $_POST );
        $this->save_settings( $new );
        $this->redirect_back( 'codela-taksit', [ 'updated' => '1' ] );
    }

    public function enqueue_assets() : void {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) {
            return;
        }

        $base_dir    = $this->get_module_base_dir();
        $base_url    = $this->get_module_base_url();
        $style_file  = $base_dir . '/assets/frontend.css';
        $script_file = $base_dir . '/assets/frontend.js';

        wp_enqueue_style( self::ASSET_HANDLE, $base_url . 'assets/frontend.css', [], filemtime( $style_file ) );
        wp_enqueue_script( self::ASSET_HANDLE, $base_url . 'assets/frontend.js', [ 'jquery' ], filemtime( $script_file ), true );
        wp_localize_script(
            self::ASSET_HANDLE,
            'CodelaInstallments',
            [
                'approx' => __( 'Approx.', 'codela-commerce-toolkit' ),
                'month'  => __( 'mo', 'codela-commerce-toolkit' ),
            ]
        );
    }

    public function add_product_tab( $tabs ) {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) || empty( $s['show_product'] ) ) return $tabs;
        if ( ! function_exists( 'wc_get_product' ) ) return $tabs;

        global $product;
        if ( ! $product instanceof \WC_Product ) return $tabs;
        if ( $this->is_quote_request_active_for_product( $product ) ) return $tabs;

        $amount = $this->get_product_installment_amount( $product );
        if ( $amount <= 0 ) return $tabs;

        $title = esc_html( $this->get_display_title( $s ) );
        $tabs['codela_taksit'] = [
            'title'    => $title,
            'priority' => 25,
            'callback' => function() use ( $product, $s ) {
                $amount = $this->get_product_installment_amount( $product );
                if ( $amount <= 0 ) return;
                echo wp_kses( $this->render_table_html( $amount, $s, 'product', $product ), codela_get_panel_kses_allowed() );
            },
        ];

        return $tabs;
    }

    private function is_quote_request_active_for_product( $product ): bool {
        if ( ! $product instanceof \WC_Product ) {
            return false;
        }

        if ( function_exists( 'codela_is_module_active' ) && ! codela_is_module_active( 'quote-pdf' ) ) {
            return false;
        }

        $settings = codela_b64_unserialize( get_option( 'codela_quote_pdf_settings', null ) );
        $settings = is_array( $settings ) ? codela_sanitize_settings( $settings ) : [];

        if ( empty( $settings['catalog_mode'] ) ) {
            return false;
        }

        $catalog_type = sanitize_key( (string) ( $settings['catalog_type'] ?? 'all' ) );
        if ( 'all' === $catalog_type ) {
            return true;
        }

        $ids = array_filter( array_map( 'trim', explode( ',', (string) ( $settings['catalog_ids'] ?? '' ) ) ) );
        return in_array( (string) $product->get_id(), $ids, true );
    }

    public function render_on_cart() { }

    public function render_on_checkout() {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) || empty( $s['show_checkout'] ) ) return;
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) return;

        $amount = $this->get_cart_installment_amount();
        if ( $amount <= 0 ) return;

        echo wp_kses( '<tr class="codela-taksit-review-row"><td colspan="99" style="padding:0; border:0; text-align:left;">' . $this->render_table_html( $amount, $s, 'checkout' ) . '</td></tr>', codela_get_panel_kses_allowed() );
    }

    public function render_on_checkout_block() {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) || empty( $s['show_checkout'] ) ) return;
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) return;

        $amount = $this->get_cart_installment_amount();
        if ( $amount <= 0 ) return;

        echo wp_kses( '<div class="codela-taksit-block-summary">' . $this->render_table_html( $amount, $s, 'checkout-block' ) . '</div>', codela_get_panel_kses_allowed() );
    }

    public function shortcode_table( $atts ) {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return '';

        $atts = shortcode_atts(['amount' => '', 'title' => ''], $atts, 'codela_taksit' );

        $amount = (float) str_replace( ',', '.', (string) $atts['amount'] );
        if ( $amount <= 0 && function_exists('WC') && WC()->cart ) {
            $amount = $this->get_cart_installment_amount();
        }
        if ( $amount <= 0 ) return '';
        if ( $atts['title'] !== '' ) $s['title'] = sanitize_text_field( $atts['title'] );

        return $this->render_table_html( $amount, $s, 'shortcode' );
    }

    private function get_product_installment_amount( $product ) : float {
        if ( ! $product instanceof \WC_Product ) {
            return 0.0;
        }

        if ( $product->is_type( 'variable' ) ) {
            $amounts = $this->get_variation_amounts( $product );
            if ( ! empty( $amounts ) ) {
                return min( array_map( 'floatval', array_values( $amounts ) ) );
            }
        }

        return function_exists( 'wc_get_price_including_tax' ) ? (float) wc_get_price_including_tax( $product ) : (float) $product->get_price();
    }

    private function get_cart_installment_amount() : float {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            return 0.0;
        }

        $cart = WC()->cart;
        $totals = $cart->get_totals();
        if ( isset( $totals['total'] ) ) {
            return (float) $totals['total'];
        }

        return isset( $cart->total ) ? (float) $cart->total : 0.0;
    }

    private function get_variation_amounts( $product ) : array {
        if ( ! $product instanceof \WC_Product || ! $product->is_type( 'variable' ) || ! method_exists( $product, 'get_children' ) ) {
            return [];
        }

        $amounts = [];
        foreach ( $product->get_children() as $variation_id ) {
            $variation = wc_get_product( $variation_id );
            if ( ! $variation instanceof \WC_Product || ! $variation->is_purchasable() ) {
                continue;
            }
            $amount = function_exists( 'wc_get_price_including_tax' ) ? (float) wc_get_price_including_tax( $variation ) : (float) $variation->get_price();
            if ( $amount > 0 ) {
                $amounts[ (int) $variation_id ] = $amount;
            }
        }

        return $amounts;
    }

    private function amount_to_minor_units( float $amount ) : int {
        $decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
        return (int) round( $amount * ( 10 ** $decimals ) );
    }

    private function minor_units_to_amount( int $minor ) : float {
        $decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
        return $minor / ( 10 ** $decimals );
    }

    private function calculate_installment( int $amount_minor, float $rate, int $months ) : array {
        $months = max( 1, $months );
        $rate_basis_points = max( 0, (int) round( $rate * 100 ) );
        $total_minor = (int) round( $amount_minor * ( 10000 + $rate_basis_points ) / 10000 );
        $monthly_minor = (int) floor( $total_minor / $months );
        $remainder_minor = $total_minor - ( $monthly_minor * $months );

        return [
            'total_minor'     => $total_minor,
            'monthly_minor'   => $monthly_minor,
            'remainder_minor' => $remainder_minor,
        ];
    }

    private function render_price( int $minor, string $currency ) : string {
        $amount = $this->minor_units_to_amount( $minor );
        return function_exists( 'wc_price' ) ? wc_price( $amount, [ 'currency' => $currency ] ) : esc_html( number_format( $amount, 2 ) );
    }

    private function render_table_html( float $amount, array $s, string $context, $product = null ) : string {
        $banks = $s['banks'] ?? [];
        $active_banks = array_filter($banks, function($b) { return !empty($b['enabled']) && !empty($b['rates']); });
        if ( empty($active_banks) ) return '';

        $title = $this->get_display_title( $s );
        $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '';
        $currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol( $currency ) : $currency;
        $uid = uniqid('tks_', false);
        $amount_minor = $this->amount_to_minor_units( $amount );
        $variation_amounts = ( 'product' === $context && $product instanceof \WC_Product ) ? $this->get_variation_amounts( $product ) : [];
        $variation_amounts_minor = [];
        foreach ( $variation_amounts as $variation_id => $variation_amount ) {
            $variation_amounts_minor[ (int) $variation_id ] = $this->amount_to_minor_units( (float) $variation_amount );
        }

        $codela_capture_vars = get_defined_vars();
        return codela_capture_output( function() use ( $codela_capture_vars ) {
            extract( $codela_capture_vars, EXTR_SKIP );
            ?><div class="cdl-taksit-container"
             id="<?php echo esc_attr($uid); ?>"
             data-base-minor="<?php echo esc_attr( $amount_minor ); ?>"
             data-original-base-minor="<?php echo esc_attr( $amount_minor ); ?>"
             data-currency-symbol="<?php echo esc_attr( $currency_symbol ); ?>"
             data-price-decimals="<?php echo esc_attr( function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2 ); ?>"
             data-decimal-separator="<?php echo esc_attr( function_exists( 'wc_get_price_decimal_separator' ) ? wc_get_price_decimal_separator() : '.' ); ?>"
             data-thousand-separator="<?php echo esc_attr( function_exists( 'wc_get_price_thousand_separator' ) ? wc_get_price_thousand_separator() : ',' ); ?>"
             data-currency-position="<?php echo esc_attr( get_option( 'woocommerce_currency_pos', 'left' ) ); ?>"
             data-variation-amounts="<?php echo esc_attr( wp_json_encode( $variation_amounts_minor ) ?: '{}' ); ?>">
            <div class="cdl-taksit-header">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2" ry="2"></rect><line x1="2" y1="10" x2="22" y2="10"></line></svg>
                <span><?php echo esc_html( $title ); ?></span>
            </div>

            <div class="cdl-taksit-tabs">
                <?php 
                $first = true;
                foreach($active_banks as $slug => $data) :
                    $tab_id = 'tab-' . $uid . '-' . sanitize_key( (string) $slug );
                    ?>
                    <button type="button" class="cdl-tab-btn <?php echo esc_attr( $first ? 'is-active' : '' ); ?>" data-target="<?php echo esc_attr( $tab_id ); ?>">
                        <?php echo esc_html( ( is_array($data) && !empty($data['label']) ) ? $data['label'] : ucfirst($slug) ); ?>
                    </button>
                <?php $first = false; endforeach; ?>
            </div>

            <div class="cdl-taksit-contents">
                <?php 
                $first = true;
                foreach($active_banks as $slug => $data) :
                    $tab_id = 'tab-' . $uid . '-' . sanitize_key( (string) $slug );
                    ?>
                    <div id="<?php echo esc_attr( $tab_id ); ?>" class="cdl-tab-content <?php echo esc_attr( $first ? 'is-active' : '' ); ?>">
                        <div class="cdl-taksit-box">
                            <div class="cdl-taksit-row" data-installment-row="full">
                                <div class="cdl-taksit-month"><?php esc_html_e( 'Full Payment', 'codela-commerce-toolkit' ); ?></div>
                                <div class="cdl-taksit-monthly"></div>
                                <div class="cdl-taksit-total" data-price-role="total">
                                    <?php echo wp_kses_post( $this->render_price( $amount_minor, $currency ) ); ?>
                                </div>
                            </div>
                            <?php foreach ( $data['rates'] as $m => $r ) :
                                $m = (int) $m;
                                $r = (float) $r;
                                $calc = $this->calculate_installment( $amount_minor, $r, $m );
                            ?>
                            <div class="cdl-taksit-row" data-installment-row="rate" data-months="<?php echo esc_attr( $m ); ?>" data-rate="<?php echo esc_attr( $r ); ?>">
                                <div class="cdl-taksit-month">
                                    <?php echo esc_html( $m ); ?> <?php esc_html_e( 'Instalments', 'codela-commerce-toolkit' ); ?>
                                    <?php if ( $r > 0 ) : ?><span class="cdl-taksit-badge">+%<?php echo esc_html( rtrim(rtrim(number_format($r,2,'.',''), '0'), '.') ); ?></span><?php endif; ?>
                                </div>
                                <div class="cdl-taksit-monthly" data-price-role="monthly">
                                    <?php esc_html_e( 'Approx.', 'codela-commerce-toolkit' ); ?>
                                    <?php echo wp_kses_post( $this->render_price( $calc['monthly_minor'], $currency ) ); ?> / <?php esc_html_e( 'mo', 'codela-commerce-toolkit' ); ?>
                                </div>
                                <div class="cdl-taksit-total" data-price-role="total">
                                    <?php echo wp_kses_post( $this->render_price( $calc['total_minor'], $currency ) ); ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php $first = false; endforeach; ?>
            </div>

            <div class="cdl-taksit-note">
                <?php esc_html_e( 'Installment totals include tax and are estimates; your bank may apply final rounding and campaign rules at payment.', 'codela-commerce-toolkit' ); ?>
                <?php if ( 'product' === $context && $product instanceof \WC_Product && $product->is_type( 'variable' ) ) : ?>
                    <?php esc_html_e( 'For variable products, select a variation to update the table.', 'codela-commerce-toolkit' ); ?>
                <?php endif; ?>
            </div>
        </div><?php
        } );
    }

    private function get_inline_css() : string {
        $codela_capture_vars = get_defined_vars();
        return codela_capture_output( function() use ( $codela_capture_vars ) {
            extract( $codela_capture_vars, EXTR_SKIP );
            ?>.cdl-taksit-container { margin: 20px 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1d1d1f; }
.cdl-taksit-header { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 600; margin-bottom: 12px; }
.cdl-taksit-header svg { color: #007aff; }
.cdl-taksit-tabs { display: flex; overflow-x: auto; gap: 10px; padding: 10px 5px 20px 5px; margin-bottom: 5px; scrollbar-width: none; }
.cdl-taksit-tabs::-webkit-scrollbar { display: none; }
.cdl-tab-btn { flex-shrink: 0; background: #f1f5f9; border: 1px solid transparent; padding: 10px 20px; border-radius: 24px; font-size: 14px; font-weight: 600; color: #475569; cursor: pointer; white-space: nowrap; transition: 0.2s; margin: 0; }
.cdl-tab-btn:hover { background: #e2e8f0; }
.cdl-tab-btn.is-active { background: #007aff; color: #fff; box-shadow: 0 4px 12px rgba(0,122,255,0.35); }
.cdl-tab-content { display: none; animation: cdlTaksitFadeIn 0.3s ease; }
.cdl-tab-content.is-active { display: block; }
@keyframes cdlTaksitFadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }
.cdl-taksit-box { background: #fbfbfd; border: 1px solid #d2d2d7; border-radius: 12px; overflow: hidden; }
.cdl-taksit-row { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #d2d2d7; transition: background 0.2s; }
.cdl-taksit-row:last-child { border-bottom: none; }
.cdl-taksit-row:hover { background: #f5f5f7; }
.cdl-taksit-month { font-size: 14px; font-weight: 600; flex: 1; }
.cdl-taksit-badge { font-size: 10px; font-weight: 700; background: #e8e8ed; color: #86868b; padding: 2px 6px; border-radius: 6px; margin-left: 6px; vertical-align: middle; }
.cdl-taksit-monthly { font-size: 14px; color: #86868b; text-align: right; margin-right: 20px; flex: 1; }
.cdl-taksit-total { font-size: 14px; font-weight: 600; text-align: right; flex: 1; }
.cdl-taksit-note { font-size: 11px; color: #6b7280; margin-top: 8px; text-align: center; line-height: 1.5; }
.codela-taksit-review-row .cdl-taksit-container { margin: 14px 0 4px; }
@media (max-width: 480px) {
    .cdl-taksit-row { flex-direction: column; align-items: flex-start; gap: 4px; position: relative; }
    .cdl-taksit-monthly { text-align: left; font-size: 12px; margin-right: 0; }
    .cdl-taksit-total { text-align: left; font-size: 13px; position: absolute; right: 16px; top: 50%; transform: translateY(-50%); }
}<?php
        } );
    }

    private function get_inline_js() : string {
        $approx = esc_js( __( 'Approx.', 'codela-commerce-toolkit' ) );
        $mo = esc_js( __( 'mo', 'codela-commerce-toolkit' ) );
        $codela_capture_vars = get_defined_vars();
        return codela_capture_output( function() use ( $codela_capture_vars ) {
            extract( $codela_capture_vars, EXTR_SKIP );
            ?>(function(){
    function formatMinor(container, minor) {
        var decimals = parseInt(container.dataset.priceDecimals || '2', 10);
        var decimalSeparator = container.dataset.decimalSeparator || '.';
        var thousandSeparator = container.dataset.thousandSeparator || ',';
        var symbol = container.dataset.currencySymbol || '';
        var position = container.dataset.currencyPosition || 'left';
        var factor = Math.pow(10, decimals);
        var value = Math.abs(minor || 0) / factor;
        var fixed = value.toFixed(decimals).split('.');
        fixed[0] = fixed[0].replace(/\\B(?=(\\d{3})+(?!\\d))/g, thousandSeparator);
        var amount = fixed[0] + (decimals > 0 ? decimalSeparator + fixed[1] : '');
        if ((minor || 0) < 0) amount = '-' + amount;
        if (position === 'right') return amount + symbol;
        if (position === 'right_space') return amount + ' ' + symbol;
        if (position === 'left_space') return symbol + ' ' + amount;
        return symbol + amount;
    }

    function calculate(amountMinor, months, rate) {
        var rateBasisPoints = Math.max(0, Math.round((parseFloat(rate) || 0) * 100));
        var totalMinor = Math.round(amountMinor * (10000 + rateBasisPoints) / 10000);
        var monthlyMinor = Math.floor(totalMinor / Math.max(1, months));
        return { totalMinor: totalMinor, monthlyMinor: monthlyMinor };
    }

    function updateTable(container, amountMinor) {
        container.dataset.currentMinor = String(amountMinor);
        container.querySelectorAll('[data-installment-row]').forEach(function(row){
            if (row.dataset.installmentRow === 'full') {
                var total = row.querySelector('[data-price-role="total"]');
                if (total) total.textContent = formatMinor(container, amountMinor);
                return;
            }
            var months = parseInt(row.dataset.months || '1', 10);
            var rate = parseFloat(row.dataset.rate || '0');
            var calc = calculate(amountMinor, months, rate);
            var monthly = row.querySelector('[data-price-role="monthly"]');
            var total = row.querySelector('[data-price-role="total"]');
            if (monthly) monthly.textContent = '<?php echo esc_js( $approx ); ?> ' + formatMinor(container, calc.monthlyMinor) + ' / <?php echo esc_js( $mo ); ?>';
            if (total) total.textContent = formatMinor(container, calc.totalMinor);
        });
    }

    document.addEventListener('click', function(e) {
        var button = e.target.closest('.cdl-tab-btn');
        if (!button) return;
        var container = button.closest('.cdl-taksit-container');
        if (!container) return;
        var target = document.getElementById(button.dataset.target || '');
        if (!target || !container.contains(target)) return;
        container.querySelectorAll('.cdl-tab-btn').forEach(function(b){ b.classList.remove('is-active'); });
        container.querySelectorAll('.cdl-tab-content').forEach(function(c){ c.classList.remove('is-active'); });
        button.classList.add('is-active');
        target.classList.add('is-active');
    });

    if (window.jQuery) {
        window.jQuery(document.body).on('found_variation', 'form.variations_form', function(event, variation){
            if (!variation || !variation.variation_id) return;
            var form = event.currentTarget;
            var container = form.closest('.product') ? form.closest('.product').querySelector('.cdl-taksit-container[data-variation-amounts]') : document.querySelector('.cdl-taksit-container[data-variation-amounts]');
            if (!container) return;
            var map = {};
            try { map = JSON.parse(container.dataset.variationAmounts || '{}'); } catch (e) { map = {}; }
            var amountMinor = parseInt(map[variation.variation_id] || '0', 10);
            if (amountMinor > 0) updateTable(container, amountMinor);
        });
        window.jQuery(document.body).on('reset_data', 'form.variations_form', function(event){
            var form = event.currentTarget;
            var container = form.closest('.product') ? form.closest('.product').querySelector('.cdl-taksit-container[data-base-minor]') : document.querySelector('.cdl-taksit-container[data-base-minor]');
            if (!container) return;
            var amountMinor = parseInt(container.dataset.originalBaseMinor || container.dataset.baseMinor || '0', 10);
            if (amountMinor > 0) updateTable(container, amountMinor);
        });
    }
})();<?php
        } );
    }

    /** Render the real installment calculator for an unsaved sample product. */
    public function preview_markup( $product ): string {
        return $this->render_table_html( (float) $product->get_price(), $this->get_settings(), 'product', $product );
    }

}
