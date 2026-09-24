<?php
namespace Codela\Modules\CheckoutPro;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( __NAMESPACE__ . '\\BlocksIntegration', false ) ) {
    return;
}

/**
 * WooCommerce Blocks checkout integration for Advanced Checkout.
 *
 * Loads checkout-pro-blocks.js (conditional visibility of invoice fields, saved
 * value prefill, and the saved-address picker) plus the classic stylesheet so the
 * cards look identical. Registering through the IntegrationRegistry is the
 * reliable way to enqueue assets on the block checkout — the wp_enqueue_scripts +
 * is_checkout() path does not fire dependably on every site/theme.
 */
class BlocksIntegration implements IntegrationInterface {

    /** @var \Codela\Modules\CheckoutPro\Module */
    private $module;

    public function __construct( $module ) {
        $this->module = $module;
    }

    public function get_name() : string {
        return 'codela-checkout-pro';
    }

    public function initialize() {
        $base = plugin_dir_url( __FILE__ );
        $js   = __DIR__ . '/assets/checkout-pro-blocks.js';
        $ver  = file_exists( $js ) ? (string) filemtime( $js ) : ( defined( 'CODELA_VERSION' ) ? CODELA_VERSION : '1.0.4' );

        $deps = [ 'wp-data' ];
        if ( wp_script_is( 'wc-blocks-data-store', 'registered' ) ) {
            $deps[] = 'wc-blocks-data-store';
        }
        wp_register_script( 'codela-checkout-pro-blocks', $base . 'assets/checkout-pro-blocks.js', $deps, $ver, true );

        if ( is_object( $this->module ) && method_exists( $this->module, 'blocks_localize_data' ) ) {
            wp_localize_script( 'codela-checkout-pro-blocks', 'codelaCheckoutProBlocks', $this->module->blocks_localize_data() );
        }

        // Reuse the classic stylesheet so the saved-address cards look identical.
        $css = __DIR__ . '/assets/checkout-pro.css';
        if ( file_exists( $css ) ) {
            wp_enqueue_style( 'codela-checkout-pro', $base . 'assets/checkout-pro.css', [], (string) filemtime( $css ) );
            if ( is_object( $this->module ) && method_exists( $this->module, 'blocks_inline_css' ) ) {
                wp_add_inline_style( 'codela-checkout-pro', wp_strip_all_tags( $this->module->blocks_inline_css(), false ) );
            }
        }
    }

    public function get_script_handles() : array {
        return [ 'codela-checkout-pro-blocks' ];
    }

    public function get_editor_script_handles() : array {
        return [];
    }

    public function get_script_data() : array {
        return [];
    }
}
