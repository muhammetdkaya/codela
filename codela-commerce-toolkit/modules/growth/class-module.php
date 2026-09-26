<?php
namespace Codela\Modules\Growth;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * Conversion Tools — parent (group) module.
 *
 * Owns the shared design language and the per-widget product-page placement for
 * its four children (live-visitor, urgency-badge, delivery-eta, trust-badges).
 * It renders no markup of its own: on product pages it enqueues the shared
 * token stylesheet and tags <body> with the chosen language so every child
 * widget reads the same CSS custom properties and renders as one coherent block.
 *
 * The design + placement decision lives here only; the child settings screens no
 * longer expose a per-module style picker.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'growth';

    public function init() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_shared' ] );
        add_filter( 'body_class', [ $this, 'body_class' ] );
    }

    protected function defaults(): array {
        return codela_conversion_tools_defaults();
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $fit    = sanitize_key( wp_unslash( $_POST['fit'] ?? 'auto' ) );
        $fit    = in_array( $fit, [ 'auto', 'manual' ], true ) ? $fit : 'auto';
        $corner = sanitize_key( wp_unslash( $_POST['corner'] ?? 'round' ) );
        $corner = isset( codela_conversion_tools_corners()[ $corner ] ) ? $corner : 'round';
        $font   = sanitize_key( wp_unslash( $_POST['font'] ?? 'theme' ) );
        $font   = isset( codela_conversion_tools_fonts()[ $font ] ) ? $font : 'theme';

        $anchor_keys = array_keys( codela_conversion_tools_anchors() );
        $defaults    = codela_conversion_tools_defaults();
        $post_pl     = ( isset( $_POST['placement'] ) && is_array( $_POST['placement'] ) )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['placement'] ) )
            : [];

        $placement = [];
        foreach ( codela_conversion_tools_widgets() as $widget ) {
            $val               = (string) ( $post_pl[ $widget ] ?? '' );
            $placement[ $widget ] = in_array( $val, $anchor_keys, true )
                ? $val
                : $defaults['placement'][ $widget ];
        }

        $this->save_settings( [
            'design_language' => 'calm',
            'fit'             => $fit,
            'corner'          => $corner,
            'font'            => $font,
            'placement'       => $placement,
        ] );

        $this->redirect_back( 'codela-growth' );
    }

    // ─── Frontend ────────────────────────────────────────────────

    private function is_product_page(): bool {
        return function_exists( 'is_product' ) && is_product();
    }

    public function enqueue_shared() {
        if ( ! $this->is_product_page() ) {
            return;
        }
        $this->enqueue_tokens();
    }

    public function body_class( $classes ) {
        if ( $this->is_product_page() ) {
            $classes[] = 'cdl-ct';
            $classes[] = 'cdl-ct--calm';
        }
        return $classes;
    }

    private function enqueue_tokens() {
        $base_dir = $this->get_module_base_dir();
        $base_url = $this->get_module_base_url();
        $file     = $base_dir . '/assets/conversion-tools.css';
        if ( file_exists( $file ) ) {
            wp_enqueue_style( 'codela-conversion-tools', $base_url . 'assets/conversion-tools.css', [], filemtime( $file ) );
        }

        $ct = codela_conversion_tools_settings();
        if ( 'manual' === $ct['fit'] ) {
            // Manual: fixed corner and font chosen in the settings.
            $corner = codela_conversion_tools_corners()[ $ct['corner'] ];
            $font   = codela_conversion_tools_fonts()[ $ct['font'] ];
            $css    = '.cdl-ct{--cdl-ct-radius:' . $corner['radius'] . ';--cdl-ct-box-radius:' . $corner['box'] . ';'
                . ( 'inherit' !== $font['family'] ? '--cdl-ct-font:' . $font['family'] . ';' : '' ) . '}';
            wp_add_inline_style( 'codela-conversion-tools', $css );
            return;
        }

        // Automatic: corners follow the theme's add-to-cart button, font is inherited.
        $js = $base_dir . '/assets/conversion-tools.js';
        if ( file_exists( $js ) ) {
            wp_enqueue_script( 'codela-conversion-tools', $base_url . 'assets/conversion-tools.js', [], filemtime( $js ), true );
        }
    }
}
