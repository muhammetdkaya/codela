<?php
namespace Codela\Modules\UrgencyBadge;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * Urgency Badge — low-stock scarcity + campaign countdown on product pages.
 *
 * Scarcity is computed server-side from real WooCommerce stock. The countdown
 * is rendered client-side (fixed end date, or per-visitor evergreen via
 * localStorage — no server storage, KVKK-clean). No REST, no direct DB.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'urgency-badge';

    public function init() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        $priority = function_exists( 'codela_conversion_tools_priority' ) ? codela_conversion_tools_priority( 'urgency-badge' ) : 25;
        add_action( 'woocommerce_single_product_summary', [ $this, 'render' ], $priority );
        add_filter( 'woocommerce_get_stock_html', [ $this, 'maybe_hide_stock_html' ], 10, 2 );
    }

    /**
     * When the scarcity badge is shown on the main product, WooCommerce's own
     * "3 in stock" line says the same thing a second time; drop it there.
     */
    public function maybe_hide_stock_html( $html, $product ) {
        if ( ! function_exists( 'is_product' ) || ! is_product() || ! is_object( $product ) ) {
            return $html;
        }
        if ( (int) $product->get_id() !== (int) get_queried_object_id() ) {
            return $html;
        }
        return '' !== $this->scarcity_text( $this->get_settings(), $product ) ? '' : $html;
    }

    protected function defaults(): array {
        $rd = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'urgency_badge' ) : [];
        return [
            'stock_enable'    => isset( $rd['stock_enable'] ) ? (int) $rd['stock_enable'] : 1,
            'stock_threshold' => isset( $rd['stock_threshold'] ) ? (int) $rd['stock_threshold'] : 5,
            'stock_msg'       => (string) ( $rd['stock_msg'] ?? 'Only {qty} left in stock!' ),
            'hide_exact'      => isset( $rd['hide_exact'] ) ? (int) $rd['hide_exact'] : 0,
            'timer_enable'    => isset( $rd['timer_enable'] ) ? (int) $rd['timer_enable'] : 0,
            'timer_mode'      => (string) ( $rd['timer_mode'] ?? 'evergreen' ),
            'timer_end'       => (string) ( $rd['timer_end'] ?? '' ),
            'timer_hours'     => isset( $rd['timer_hours'] ) ? (int) $rd['timer_hours'] : 24,
            'timer_msg'       => (string) ( $rd['timer_msg'] ?? 'Offer ends in {timer}' ),
            'disable_mobile'  => 0,
        ];
    }

    protected function panel_keys(): array {
        return [ 'stock_enable', 'timer_enable', 'timer_mode', 'timer_end', 'timer_hours', 'timer_msg', 'disable_mobile', 'stock_threshold', 'hide_exact', 'stock_msg' ];
    }

    protected function clean( array $in ): array {
        $mode = sanitize_key( $in['timer_mode'] ?? 'evergreen' );
        if ( ! in_array( $mode, [ 'fixed', 'evergreen' ], true ) ) {
            $mode = 'evergreen';
        }

        return [
            'stock_enable'    => ! empty( $in['stock_enable'] ) ? 1 : 0,
            'stock_threshold' => max( 1, min( 100, absint( $in['stock_threshold'] ?? 5 ) ) ),
            'stock_msg'       => sanitize_text_field( $in['stock_msg'] ?? '' ),
            'hide_exact'      => ! empty( $in['hide_exact'] ) ? 1 : 0,
            'timer_enable'    => ! empty( $in['timer_enable'] ) ? 1 : 0,
            'timer_mode'      => $mode,
            'timer_end'       => sanitize_text_field( $in['timer_end'] ?? '' ),
            'timer_hours'     => max( 1, min( 8760, absint( $in['timer_hours'] ?? 24 ) ) ),
            'timer_msg'       => sanitize_text_field( $in['timer_msg'] ?? '' ),
            'disable_mobile'  => ! empty( $in['disable_mobile'] ) ? 1 : 0,
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-urgency-badge' );
    }

    // ─── Frontend ────────────────────────────────────────────────

    public function render() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }
        $product = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
        if ( ! is_object( $product ) ) {
            return;
        }

        $s = $this->get_settings();
        if ( ! empty( $s['disable_mobile'] ) && function_exists( 'wp_is_mobile' ) && wp_is_mobile() ) {
            return;
        }

        echo $this->render_markup( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- parts are pre-escaped below.
    }

    /**
     * Badge markup for a product ('' when nothing applies). Shared by the
     * storefront and the admin module preview so both show the same output.
     */
    public function render_markup( $product ): string {
        $s     = $this->get_settings();
        $parts = $this->render_scarcity( $s, $product ) . $this->render_timer( $s );
        return '' === $parts ? '' : '<div id="codela-urgency-badge" class="cdl-ub cdl-ct-w">' . $parts . '</div>';
    }

    /** Settings the countdown script needs (also used by the preview). */
    public function script_config(): array {
        return [
            'units' => [
                /* translators: short unit — days. */
                'd' => __( 'd', 'codela-commerce-toolkit' ),
                /* translators: short unit — hours. */
                'h' => __( 'h', 'codela-commerce-toolkit' ),
                /* translators: short unit — minutes. */
                'm' => __( 'm', 'codela-commerce-toolkit' ),
                /* translators: short unit — seconds. */
                's' => __( 's', 'codela-commerce-toolkit' ),
            ],
        ];
    }

    private function render_scarcity( array $s, $product ): string {
        $text = $this->scarcity_text( $s, $product );
        if ( '' === $text ) {
            return '';
        }
        return '<div class="cdl-ub-item cdl-ub-scarcity">' . $this->flame_icon() . '<span class="cdl-ub-text">' . $text . '</span></div>';
    }

    /** Escaped scarcity message with the quantity in <strong>, or '' when not shown. */
    private function scarcity_text( array $s, $product ): string {
        if ( empty( $s['stock_enable'] ) ) {
            return '';
        }
        if ( ! method_exists( $product, 'managing_stock' ) || ! $product->managing_stock() ) {
            return '';
        }
        $qty = $product->get_stock_quantity();
        if ( null === $qty ) {
            return '';
        }
        $qty = (int) $qty;
        $threshold = max( 1, (int) $s['stock_threshold'] );
        if ( $qty <= 0 || $qty > $threshold ) {
            return '';
        }

        $value  = ! empty( $s['hide_exact'] ) ? __( 'a few', 'codela-commerce-toolkit' ) : number_format_i18n( $qty );
        $marker = '@@CDLUBQTY@@';
        $text   = esc_html( str_replace( '{qty}', $marker, (string) $s['stock_msg'] ) );
        return str_replace( $marker, '<strong>' . esc_html( $value ) . '</strong>', $text );
    }

    private function render_timer( array $s ): string {
        if ( empty( $s['timer_enable'] ) ) {
            return '';
        }
        $mode = in_array( $s['timer_mode'], [ 'fixed', 'evergreen' ], true ) ? $s['timer_mode'] : 'evergreen';

        $data = '';
        if ( 'fixed' === $mode ) {
            $deadline = $this->parse_local_datetime( (string) $s['timer_end'] );
            if ( $deadline <= time() ) {
                return ''; // campaign already ended
            }
            $data = ' data-deadline="' . esc_attr( (string) $deadline ) . '"';
        } else {
            $data = ' data-evergreen-hours="' . esc_attr( (string) max( 1, (int) $s['timer_hours'] ) ) . '"';
        }

        $token = '@@CDLUBTIMER@@';
        $line  = str_replace( '{timer}', $token, (string) $s['timer_msg'] );
        $line  = esc_html( $line );
        $span  = '<span class="cdl-ub-countdown"' . $data . '></span>';
        $line  = str_replace( $token, $span, $line );

        return '<div class="cdl-ub-item cdl-ub-timer">' . $this->clock_icon() . '<span class="cdl-ub-text">' . $line . '</span></div>';
    }

    /**
     * Parse a datetime-local string (Y-m-d\TH:i) in the site timezone → epoch.
     * Returns 0 on failure.
     */
    private function parse_local_datetime( string $value ): int {
        $value = trim( $value );
        if ( '' === $value ) {
            return 0;
        }
        $tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
        try {
            $dt = new \DateTimeImmutable( $value, $tz );
            return $dt->getTimestamp();
        } catch ( \Exception $e ) {
            return 0;
        }
    }

    private function flame_icon(): string {
        return '<svg class="cdl-ub-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.5 14.5A2.5 2.5 0 0011 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 11-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 002.5 2.5z"></path></svg>';
    }

    private function clock_icon(): string {
        return '<svg class="cdl-ub-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15 14"></polyline></svg>';
    }

    public function enqueue_assets() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }
        $s = $this->get_settings();
        if ( ! empty( $s['disable_mobile'] ) && function_exists( 'wp_is_mobile' ) && wp_is_mobile() ) {
            return;
        }
        // Only load the ticker when a countdown may be present.
        if ( empty( $s['timer_enable'] ) ) {
            $this->enqueue_style_only();
            return;
        }

        $base_dir = $this->get_module_base_dir();
        $base_url = $this->get_module_base_url();

        wp_enqueue_style( 'codela-urgency-badge', $base_url . 'assets/frontend.css', [], filemtime( $base_dir . '/assets/frontend.css' ) );
        wp_enqueue_script( 'codela-urgency-badge', $base_url . 'assets/frontend.js', [], filemtime( $base_dir . '/assets/frontend.js' ), true );
        wp_localize_script( 'codela-urgency-badge', 'CodelaUrgencyBadge', $this->script_config() );
    }

    private function enqueue_style_only() {
        $base_dir = $this->get_module_base_dir();
        $base_url = $this->get_module_base_url();
        wp_enqueue_style( 'codela-urgency-badge', $base_url . 'assets/frontend.css', [], filemtime( $base_dir . '/assets/frontend.css' ) );
    }
}
