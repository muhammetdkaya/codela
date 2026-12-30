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


        $post_pl     = ( isset( $_POST['placement'] ) && is_array( $_POST['placement'] ) )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['placement'] ) )
            : [];

        $this->save_placement( $post_pl );
        $this->redirect_back( 'codela-growth' );
    }

    public function panel_values(): array {
        return codela_conversion_tools_settings()['placement'];
    }

    public function panel_change( array $answers ): string {
        $allowed = codela_conversion_tools_anchors();
        foreach ( $answers as $widget => $anchor ) {
            if ( ! is_string( $anchor ) || ! isset( $allowed[ $anchor ] ) || ! in_array( $widget, codela_conversion_tools_widgets(), true ) ) {
                return 'invalid';
            }
        }
        $this->save_placement( $answers + $this->panel_values() );
        return '';
    }

    private function save_placement( array $post_pl ): void {
        $anchor_keys = array_keys( codela_conversion_tools_anchors() );
        $defaults    = codela_conversion_tools_defaults();
        $placement = [];
        foreach ( codela_conversion_tools_widgets() as $widget ) {
            $val               = (string) ( $post_pl[ $widget ] ?? '' );
            $placement[ $widget ] = in_array( $val, $anchor_keys, true )
                ? $val
                : $defaults['placement'][ $widget ];
        }

        $this->save_settings( [
            'design_language' => 'calm',
            'placement'       => $placement,
        ] );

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

        // Corners and font: shared storefront design (Settings → General).
        if ( function_exists( 'codela_storefront_design_enqueue' ) ) {
            codela_storefront_design_enqueue( 'codela-conversion-tools' );
        }
    }
}
