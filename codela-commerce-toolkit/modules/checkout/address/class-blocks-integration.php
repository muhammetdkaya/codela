<?php
namespace Codela\Modules\Address;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WooCommerce Blocks Checkout entegrasyonu.
 *
 * This class implements WC IntegrationInterface and does the following:
 *  1. Frontend'e blocks checkout JS'ini ekler
 *  2. AJAX URL ve nonce'u JS'e iletir
 *  3. Registers WC Blocks data namespace (for order saving)
 */
class BlocksIntegration implements IntegrationInterface {

    private function base_url(): string {
        $registry = class_exists( '\Codela\Core\ModuleRegistry' ) ? \Codela\Core\ModuleRegistry::instance() : null;
        $meta     = $registry ? $registry->get( 'address' ) : [];

        if ( ! empty( $meta['base_url'] ) ) {
            return trailingslashit( (string) $meta['base_url'] );
        }

        return trailingslashit( plugin_dir_url( __FILE__ ) );
    }

    public function get_name(): string {
        return 'codela-address';
    }

    public function initialize() {
        $this->register_block_frontend_scripts();
        // NOTE: the Store API extension (endpoint data + update callback) is NOT
        // registered here. initialize() only runs while the checkout block is
        // rendered on the frontend, but extensionCartUpdate fires a separate REST
        // request (/cart/extensions) where the namespace must also be known.
        // Registration therefore lives in Module::register_store_api_extension(),
        // hooked on woocommerce_init/woocommerce_blocks_loaded (runs every request).
    }

    // Ã¢â€â‚¬Ã¢â€â‚¬ Script registration Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬

    private function asset_version(): string {
        $js = __DIR__ . '/assets/address-blocks.js';
        return file_exists( $js ) ? (string) filemtime( $js ) : CODELA_VERSION;
    }

    private function register_block_frontend_scripts() {
        wp_register_script(
            'codela-address-blocks',
            $this->base_url() . 'assets/address-blocks.js',
            [
                'wc-blocks-checkout',
                'wc-blocks-components',
                'wp-element',
                'wp-hooks',
                'wp-i18n',
                'wp-data', // wc/store/cart data store access
                'jquery',  // for AJAX
            ],
            $this->asset_version(),
            true
        );

        $address_labels = function_exists( 'codela_get_address_labels' ) ? codela_get_address_labels() : [];

        // Seed the cascade from the current checkout customer/session first.
        // User meta alone is not authoritative here: after a shopper changes an
        // address and reloads checkout it may still contain the older profile
        // district/neighborhood.
        $uid          = get_current_user_id();
        $saved        = [
            'billing'  => [ 'district' => '', 'neighborhood' => '', 'state' => '' ],
            'shipping' => [ 'district' => '', 'neighborhood' => '', 'state' => '' ],
        ];
        $session_data = [];
        if ( function_exists( 'WC' ) && WC()->session ) {
            $raw_session = WC()->session->get( 'codela_address_blocks' );
            $session_data = is_array( $raw_session ) ? $raw_session : [];
        }

        foreach ( [ 'billing', 'shipping' ] as $t ) {
            $profile_state        = $uid > 0 ? (string) get_user_meta( $uid, $t . '_state', true ) : '';
            $profile_district     = $uid > 0 ? (string) get_user_meta( $uid, $t . '_district', true ) : '';
            $profile_neighborhood = $uid > 0 ? (string) get_user_meta( $uid, $t . '_neighborhood', true ) : '';
            if ( '' === $profile_district && $uid > 0 ) {
                $profile_district = (string) get_user_meta( $uid, $t . '_city', true );
            }

            $state    = $profile_state;
            $district = $profile_district;
            $customer = function_exists( 'WC' ) ? WC()->customer : null;
            if ( is_object( $customer ) ) {
                $state_getter = 'get_' . $t . '_state';
                $city_getter  = 'get_' . $t . '_city';
                if ( method_exists( $customer, $state_getter ) ) {
                    $state = (string) $customer->$state_getter();
                }
                if ( method_exists( $customer, $city_getter ) ) {
                    $district = (string) $customer->$city_getter();
                }
            }

            $session_state    = (string) ( $session_data[ $t . '_state' ] ?? '' );
            $session_district = (string) ( $session_data[ $t . '_district' ] ?? '' );
            $session_neigh    = (string) ( $session_data[ $t . '_neighborhood' ] ?? '' );
            $session_matches  = '' !== $district
                && '' !== $session_district
                && 0 === strcasecmp( remove_accents( $district ), remove_accents( $session_district ) )
                && (
                    '' === $state
                    || '' === $session_state
                    || 0 === strcasecmp( remove_accents( $state ), remove_accents( $session_state ) )
                );
            $profile_matches  = '' !== $district
                && '' !== $profile_district
                && 0 === strcasecmp( remove_accents( $district ), remove_accents( $profile_district ) )
                && (
                    '' === $state
                    || '' === $profile_state
                    || 0 === strcasecmp( remove_accents( $state ), remove_accents( $profile_state ) )
                );

            $saved[ $t ] = [
                'district'     => $district,
                'neighborhood' => $session_matches ? $session_neigh : ( $profile_matches ? $profile_neighborhood : '' ),
                'state'        => $state,
            ];
        }

        wp_localize_script( 'codela-address-blocks', 'codelaAddress', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'codela_address' ),
            'saved'   => $saved,
            'i18n'    => [
                'selectDistrict'     => (string) ( $address_labels['region_placeholder'] ?? __( 'Select district', 'codela-commerce-toolkit' ) ),
                'selectNeighborhood' => (string) ( $address_labels['locality_placeholder'] ?? __( 'Select neighborhood', 'codela-commerce-toolkit' ) ),
                'loading'            => __( 'Loading...', 'codela-commerce-toolkit' ),
                'district'           => (string) ( $address_labels['region_label'] ?? __( 'District', 'codela-commerce-toolkit' ) ),
                'neighborhood'       => (string) ( $address_labels['locality_label'] ?? __( 'Neighborhood', 'codela-commerce-toolkit' ) ),
                'waitForAddress'     => __( 'Address options are still loading. Please try again in a moment.', 'codela-commerce-toolkit' ),
                'syncError'          => __( 'Address could not be saved. Please try again.', 'codela-commerce-toolkit' ),
            ],
        ] );
    }

    public function get_script_handles(): array {
        return [ 'codela-address-blocks' ];
    }

    public function get_editor_script_handles(): array {
        return [];
    }

    public function get_script_data(): array {
        // This data conflicts with codelaAddress, so we pass it via wp_localize_script.
        return [];
    }

    // Ã¢â€â‚¬Ã¢â€â‚¬ Store API extension (data channel for order saving) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬

}
