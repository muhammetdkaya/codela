<?php
namespace Codela\Modules\Kvkk;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( __NAMESPACE__ . '\\BlocksIntegration', false ) ) {
    return;
}

class BlocksIntegration implements IntegrationInterface {

    /** @var \Codela\Modules\Kvkk\Module */
    private $module;

    public function __construct( $module ) {
        $this->module = $module;
    }

    public function get_name(): string {
        return 'codela-kvkk';
    }

    public function initialize() {
        $base = plugin_dir_url( __FILE__ );
        $js   = __DIR__ . '/assets/kvkk-blocks.js';
        $css  = __DIR__ . '/assets/kvkk-blocks.css';
        $ver  = file_exists( $js ) ? (string) filemtime( $js ) : ( defined( 'CODELA_VERSION' ) ? CODELA_VERSION : '1.0.4' );

        wp_register_script( 'codela-kvkk-blocks', $base . 'assets/kvkk-blocks.js', [ 'wp-data' ], $ver, true );

        if ( is_object( $this->module ) && method_exists( $this->module, 'blocks_localize_data' ) ) {
            wp_localize_script( 'codela-kvkk-blocks', 'codelaKvkkBlocks', $this->module->blocks_localize_data() );
        }

        if ( file_exists( $css ) ) {
            wp_enqueue_style( 'codela-kvkk-blocks', $base . 'assets/kvkk-blocks.css', [], (string) filemtime( $css ) );
        }
    }

    public function get_script_handles(): array {
        return [ 'codela-kvkk-blocks' ];
    }

    public function get_editor_script_handles(): array {
        return [];
    }

    public function get_script_data(): array {
        return [];
    }
}
