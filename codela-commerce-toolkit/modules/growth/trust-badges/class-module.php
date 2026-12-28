<?php
namespace Codela\Modules\TrustBadges;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * Trust Badges — up to 4 badges near the add-to-cart button. Each badge is
 * either a bundled neutral icon or a merchant-uploaded image, plus a label.
 * Shown 4-across on desktop, 2-across on mobile. No third-party brand assets
 * are bundled. Pure render, no personal data, no direct DB.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'trust-badges';

    const MAX_SLOTS = 4;

    public function init() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        $priority = function_exists( 'codela_conversion_tools_priority' ) ? codela_conversion_tools_priority( 'trust-badges' ) : 45;
        add_action( 'woocommerce_single_product_summary', [ $this, 'render' ], $priority );
        if ( is_admin() ) {
            add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue' ] );
        }
    }

    /**
     * Selectable bundled icons: key => [ label (glyph name), svg (inline) ].
     */
    public static function badge_icons(): array {
        return [
            'lock' => [
                'label' => __( 'Lock', 'codela-commerce-toolkit' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>',
            ],
            'wallet' => [
                'label' => __( 'Wallet', 'codela-commerce-toolkit' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12V8H6a2 2 0 0 1 0-4h12v4"></path><path d="M4 6v12a2 2 0 0 0 2 2h14v-4"></path><path d="M18 12a2 2 0 0 0 0 4h4v-4z"></path></svg>',
            ],
            'return' => [
                'label' => __( 'Return', 'codela-commerce-toolkit' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>',
            ],
            'truck' => [
                'label' => __( 'Truck', 'codela-commerce-toolkit' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>',
            ],
            'shield' => [
                'label' => __( 'Shield', 'codela-commerce-toolkit' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="M9 12l2 2 4-4"></path></svg>',
            ],
            'check' => [
                'label' => __( 'Check', 'codela-commerce-toolkit' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>',
            ],
        ];
    }

    private function empty_slot(): array {
        return [ 'type' => 'icon', 'icon' => '', 'image_id' => 0, 'image_url' => '', 'label' => '' ];
    }

    protected function defaults(): array {
        $rd        = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'trust_badges' ) : [];
        $rd_badges = ( isset( $rd['badges'] ) && is_array( $rd['badges'] ) ) ? array_values( $rd['badges'] ) : [];

        $code_default = [
            [ 'type' => 'icon', 'icon' => 'lock',   'image_id' => 0, 'image_url' => '', 'label' => 'Secure Payment' ],
            [ 'type' => 'icon', 'icon' => 'wallet', 'image_id' => 0, 'image_url' => '', 'label' => 'Cash on Delivery' ],
            [ 'type' => 'icon', 'icon' => 'return', 'image_id' => 0, 'image_url' => '', 'label' => 'Free Returns' ],
            [ 'type' => 'icon', 'icon' => 'truck',  'image_id' => 0, 'image_url' => '', 'label' => 'Fast Shipping' ],
        ];

        $badges = [];
        for ( $i = 0; $i < self::MAX_SLOTS; $i++ ) {
            $badges[] = $rd_badges[ $i ] ?? ( $code_default[ $i ] ?? $this->empty_slot() );
        }

        return [ 'badges' => $badges ];
    }

    protected function panel_keys(): array {
        return [ 'badges' ];
    }

    protected function clean( array $in ): array {
        $icons = array_keys( self::badge_icons() );
        $post  = ( isset( $in['badges'] ) && is_array( $in['badges'] ) ) ? array_values( $in['badges'] ) : [];

        $badges = [];
        for ( $i = 0; $i < self::MAX_SLOTS; $i++ ) {
            $slot = ( isset( $post[ $i ] ) && is_array( $post[ $i ] ) ) ? $post[ $i ] : [];

            $type = ( isset( $slot['type'] ) && 'image' === $slot['type'] ) ? 'image' : 'icon';
            $icon = isset( $slot['icon'] ) ? sanitize_key( $slot['icon'] ) : '';
            if ( '' !== $icon && ! in_array( $icon, $icons, true ) ) {
                $icon = '';
            }

            $badges[] = [
                'type'      => $type,
                'icon'      => $icon,
                'image_id'  => isset( $slot['image_id'] ) ? absint( $slot['image_id'] ) : 0,
                'image_url' => isset( $slot['image_url'] ) ? esc_url_raw( trim( (string) $slot['image_url'] ) ) : '',
                'label'     => isset( $slot['label'] ) ? sanitize_text_field( $slot['label'] ) : '',
            ];
        }
        return [ 'badges' => $badges ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-trust-badges' );
    }

    // ─── Frontend ────────────────────────────────────────────────

    public function render() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }
        echo $this->render_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- items built from esc_html/esc_url/esc_attr and controlled inline SVGs.
    }

    /** Badge strip markup ('' when empty); shared by the storefront and the admin preview. */
    public function render_markup(): string {
        $s      = $this->get_settings();
        $badges = ( isset( $s['badges'] ) && is_array( $s['badges'] ) ) ? $s['badges'] : [];
        $icons  = self::badge_icons();

        $items = '';
        foreach ( $badges as $b ) {
            $type  = ( isset( $b['type'] ) && 'image' === $b['type'] ) ? 'image' : 'icon';
            $label = (string) ( $b['label'] ?? '' );

            if ( 'image' === $type ) {
                $url = (string) ( $b['image_url'] ?? '' );
                if ( '' === $url ) {
                    continue;
                }
                $media = '<img class="cdl-tb-img" src="' . esc_url( $url ) . '" alt="' . esc_attr( $label ) . '" loading="lazy">';
            } else {
                $key = (string) ( $b['icon'] ?? '' );
                if ( '' === $key || ! isset( $icons[ $key ] ) ) {
                    continue;
                }
                $media = '<span class="cdl-tb-ico">' . $icons[ $key ]['svg'] . '</span>';
            }

            $inner = $media;
            if ( '' !== $label ) {
                $inner .= '<span class="cdl-tb-label">' . esc_html( $label ) . '</span>';
            }
            $items .= '<div class="cdl-tb-item">' . $inner . '</div>';
        }

        if ( '' === $items ) {
            return '';
        }

        return '<div id="codela-trust-badges" class="cdl-tb cdl-ct-w">' . $items . '</div>';
    }

    public function enqueue_assets() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }
        $base_dir = $this->get_module_base_dir();
        $base_url = $this->get_module_base_url();
        wp_enqueue_style( 'codela-trust-badges', $base_url . 'assets/frontend.css', [], filemtime( $base_dir . '/assets/frontend.css' ) );
    }

    /**
     * Load the WordPress media library only on this module's settings tab.
     */
    public function admin_enqueue() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen detection for conditional asset loading; no state change.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( 'codela-commerce-toolkit' === $page && 'trust-badges' === $tab ) {
            wp_enqueue_media();
        }
    }
}
