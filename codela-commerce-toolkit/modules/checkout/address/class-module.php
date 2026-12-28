<?php
namespace Codela\Modules\Address;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Do not fatal if this file is included a second time in the same request.
if (class_exists(__NAMESPACE__ . '\\Module', false)) {
    return;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- AJAX handlers call ajax_guard() for nonce verification; PHPCS cannot trace through the method; $_REQUEST reads are within nonce-verified AJAX callbacks.

/**
 * Neighborhood Address Selector Module
 *
 * Meta key stratejisi:
 * WC My Account form reads field value via get_user_meta($uid, 'billing_neighborhood').
 * That is why we use plain keys without a prefix: 'billing_neighborhood', 'billing_district'.
 * These are NOT WC internal fields ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â internal fields start with an underscore.
 *
 * Order meta keys (WC_Order::get_meta):
 * _codela_billing_neighborhood, _codela_billing_district (and shipping equivalents)
 * We keep _prefix for orders so we do not clash with WC_Order internal fields.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'address';

    const DATA_VERSION = 'v3';

    const USER_META_NEIGHBORHOOD = '%s_neighborhood'; // sprintf ile billing/shipping
    const USER_META_DISTRICT     = '%s_district';

    // Order meta keys (_codela_ prefix)
    const ORDER_META_NEIGHBORHOOD = '_codela_%s_neighborhood';
    const ORDER_META_DISTRICT     = '_codela_%s_district';

    private function debug_enabled(): bool {
        return (bool) apply_filters( 'codela_address_verbose_debug_enabled', false );
    }

    private function debug_log( string $message ): void {
        if ( ! $this->debug_enabled() || ! function_exists( 'codela_log' ) ) {
            return;
        }

        codela_log(
            'checkout-address',
            'debug',
            null,
            [
                'title'   => 'Checkout address debug',
                'message' => $message,
            ]
        );
    }

    public function is_active(): bool {
        $region = function_exists( 'codela_get_site_region' )
            ? strtoupper( (string) codela_get_site_region() )
            : '';
        $result = $region === 'TR';
        if ( $this->debug_enabled() ) {
            $this->debug_log( '[CodelaAddr] is_active -> region=' . $region . ' result=' . ( $result ? 'TRUE' : 'FALSE' ) );
        }
        return $result;
    }

    public function handle_purge_cache(): void {
        check_admin_referer( 'codela_addr_purge_cache' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only purge for plugin-owned address transients; delete query intentionally bypasses caching and redirects with a nonce-bound notice.
        $deleted = (int) $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                '_transient_codela_addr_%',
                '_transient_timeout_codela_addr_%'
            )
        );
        delete_option( 'codela_addr_cache_purged_' . self::DATA_VERSION );
        wp_safe_redirect( add_query_arg(
            [
                'page'     => 'codela-commerce-toolkit',
                'view'     => 'settings',
                'tab'      => 'checkout/address',
                'purged'   => $deleted,
                '_wpnonce' => wp_create_nonce( 'codela_address_settings_notice' ),
            ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    public function init() {
        add_action( 'admin_post_codela_addr_purge_cache', [ $this, 'handle_purge_cache' ] );

        if ( ! codela_is_woocommerce_active() ) {
            return;
        }
        if ( ! $this->is_active() ) {
            return;
        }

        $this->maybe_purge_stale_cache();

        $this->loader->add_filter( 'woocommerce_checkout_fields',     $this, 'filter_checkout_fields', 20, 1 );
        $this->loader->add_filter( 'woocommerce_billing_fields',      $this, 'filter_billing_fields',  20, 2 );
        $this->loader->add_filter( 'woocommerce_shipping_fields',     $this, 'filter_shipping_fields', 20, 2 );
        $this->loader->add_filter( 'woocommerce_checkout_posted_data', $this, 'canonicalize_checkout_posted_address', 1, 1 );
        $this->loader->add_filter( 'woocommerce_checkout_required_field_notice', $this, 'clarify_required_field_notice', 20, 3 );

        $this->loader->add_filter( 'woocommerce_billing_fields',  $this, 'relax_myaccount_required', 30, 2 );
        $this->loader->add_filter( 'woocommerce_shipping_fields', $this, 'relax_myaccount_required', 30, 2 );

        $this->loader->add_filter( 'woocommerce_localisation_address_formats',     $this, 'filter_address_formats',      10, 1 );
        $this->loader->add_filter( 'woocommerce_formatted_address_replacements',   $this, 'filter_address_replacements',  10, 2 );

        // Order address display (admin + email)
        $this->loader->add_filter( 'woocommerce_order_formatted_billing_address',  $this, 'inject_order_billing_address',  10, 2 );
        $this->loader->add_filter( 'woocommerce_order_formatted_shipping_address', $this, 'inject_order_shipping_address', 10, 2 );
        $this->loader->add_filter( 'woocommerce_order_get_formatted_shipping_address', $this, 'compact_admin_order_list_shipping_address', 99, 3 );
        $this->loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_admin_order_list_styles', 20, 0 );

        // My Account > My Addresses page address display
        $this->loader->add_filter( 'woocommerce_my_account_my_address_formatted_address', $this, 'inject_myaccount_address', 10, 3 );

        // Priority 5 to ensure address module loads before checkout-pro (priority 10)
        $this->loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_assets', 5, 1 );

        $this->loader->add_action( 'wp_ajax_codela_address_get_districts',            $this, 'ajax_get_districts',     10, 1 );
        $this->loader->add_action( 'wp_ajax_nopriv_codela_address_get_districts',     $this, 'ajax_get_districts',     10, 1 );
        $this->loader->add_action( 'wp_ajax_codela_address_get_neighborhoods',        $this, 'ajax_get_neighborhoods',  10, 1 );
        $this->loader->add_action( 'wp_ajax_nopriv_codela_address_get_neighborhoods', $this, 'ajax_get_neighborhoods',  10, 1 );

        // Register directly on the canonical hook. The previous approach nested
        // this inside a woocommerce_blocks_loaded callback, which silently no-ops
        // if the module initialises after blocks_loaded has already fired.
        $this->loader->add_action( 'woocommerce_blocks_checkout_block_registration', $this, 'register_blocks_integration', 10, 1 );

        // The Store API extension (namespace schema + update callback) must be
        // registered on every request — including the /cart/extensions REST call
        // that extensionCartUpdate fires — otherwise WC throws "There is no such
        // namespace registered: codela-address". Hook it here, not in the
        // frontend-only IntegrationInterface::initialize().
        $this->loader->add_action( 'woocommerce_blocks_loaded', $this, 'register_store_api_extension', 10, 0 );
        $this->loader->add_action( 'woocommerce_init',          $this, 'register_store_api_extension', 10, 0 );
        $this->loader->add_action( 'init',                      $this, 'register_store_api_extension', 20, 0 );
        if ( did_action( 'woocommerce_blocks_loaded' ) || did_action( 'woocommerce_init' ) ) {
            // Codela boots on init; Woo may already have fired both canonical
            // registration hooks at the same priority. Register immediately when
            // that happened, while the init:20 fallback covers unusual load order.
            $this->register_store_api_extension();
        }

        $this->loader->add_action( 'woocommerce_checkout_create_order',    $this, 'save_order_meta',        10, 2 );
        $this->loader->add_action( 'woocommerce_customer_save_address',    $this, 'save_user_meta',         10, 2 );
        $this->loader->add_action( 'woocommerce_checkout_update_customer', $this, 'save_checkout_user_meta', 10, 2 );
        $this->loader->add_action( 'woocommerce_created_customer',         $this, 'sync_created_customer_address_meta', 20, 3 );

        // Blocks checkout: district/neighborhood arrive as Store API extension
        // data (live cart updates → WC session) or in the checkout POST body,
        // never as $_POST — so persist them to order + customer meta here.
        // Run after checkout-pro has applied a selected saved address to the
        // draft order, then validate/persist the final address snapshot. Select
        // one version-appropriate hook so modern deprecated aliases do not cause
        // duplicate execution.
        $blocks_order_hook = function_exists( 'codela_blocks_checkout_update_order_hook' )
            ? codela_blocks_checkout_update_order_hook()
            : 'woocommerce_store_api_checkout_update_order_from_request';
        $this->loader->add_action( $blocks_order_hook, $this, 'blocks_save_order_meta', 30, 2 );

        $this->loader->add_action( 'woocommerce_admin_order_data_after_billing_address',  $this, 'admin_show_billing',  10, 1 );
        $this->loader->add_action( 'woocommerce_admin_order_data_after_shipping_address', $this, 'admin_show_shipping', 10, 1 );

        $this->loader->add_action( 'codela_canvas_action_checkout_address_district',     $this, 'handle_canvas_checkout_address_district_action', 10, 5 );
        $this->loader->add_action( 'codela_canvas_action_checkout_address_neighborhood', $this, 'handle_canvas_checkout_address_neighborhood_action', 10, 5 );
        $this->loader->add_action( 'codela_canvas_action_checkout_address_shipping_district', $this, 'handle_canvas_checkout_address_shipping_district_action', 10, 5 );
        $this->loader->add_action( 'codela_canvas_action_checkout_address_shipping_neighborhood', $this, 'handle_canvas_checkout_address_shipping_neighborhood_action', 10, 5 );
    }

    //  FIELD FILTERS

    public function filter_checkout_fields( $fields ) {
        // Only apply TR fields if module is active (site region = TR)
        if ( ! $this->is_active() ) {
            return $fields;
        }
        
        if ( ! empty( $fields['billing'] ) && $this->is_tr_for( 'billing' ) ) {
            $fields['billing'] = $this->apply_tr_fields( $fields['billing'], 'billing' );
        }
        if ( ! empty( $fields['shipping'] ) && $this->is_tr_for( 'shipping' ) ) {
            $fields['shipping'] = $this->apply_tr_fields( $fields['shipping'], 'shipping' );
        }
        return $fields;
    }

    public function filter_billing_fields( $fields, $country ) {
        if ( $this->debug_enabled() ) {
            $this->debug_log( '[CodelaAddr] filter_billing_fields -> country=' . (string) $country . ' is_active=' . ( $this->is_active() ? 'TRUE' : 'FALSE' ) . ' has_city=' . ( isset( $fields['billing_city'] ) ? 'YES' : 'NO' ) . ' keys=' . implode( ',', array_keys( $fields ) ) );
        }
        if ( ! $this->is_active() ) return $fields;
        return $this->apply_tr_fields( $fields, 'billing' );
    }

    public function filter_shipping_fields( $fields, $country ) {
        if ( $this->debug_enabled() ) {
            $this->debug_log( '[CodelaAddr] filter_shipping_fields -> country=' . (string) $country . ' is_active=' . ( $this->is_active() ? 'TRUE' : 'FALSE' ) . ' has_city=' . ( isset( $fields['shipping_city'] ) ? 'YES' : 'NO' ) );
        }
        if ( ! $this->is_active() ) return $fields;
        return $this->apply_tr_fields( $fields, 'shipping' );
    }

    public function relax_myaccount_required( $fields, $country ) {
        if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
            return $fields;
        }
        foreach ( [ 'billing_district', 'shipping_district' ] as $key ) {
            if ( isset( $fields[ $key ] ) ) {
                $fields[ $key ]['required'] = false;
            }
        }
        return $fields;
    }

    /**
     * Prefer the value from Codela's canonical checkout control when another
     * extension rendered a duplicate field with the same WooCommerce name.
     * The browser helper mirrors the visible select into these fallback keys
     * immediately before checkout serialization.
     */
    public function canonicalize_checkout_posted_address( $posted ): array {
        $posted = is_array( $posted ) ? $posted : [];

        foreach ( [ 'billing', 'shipping' ] as $prefix ) {
            foreach ( [ 'city', 'neighborhood' ] as $field ) {
                $key      = $prefix . '_' . $field;
                $fallback = 'codela_address_' . $key;
                if ( ! isset( $_POST[ $fallback ] ) ) {
                    continue;
                }

                $value = sanitize_text_field( wp_unslash( (string) $_POST[ $fallback ] ) );
                $posted[ $key ] = $value;
                $_POST[ $key ]  = $value;
            }
        }

        // Sent to the billing address: WooCommerce has already copied it over, but the mirrored
        // delivery fields of the closed form are empty and must not wipe the district out again.
        if ( empty( $posted['ship_to_different_address'] ) && array_key_exists( 'shipping_address_1', $posted ) ) {
            foreach ( [ 'city', 'neighborhood' ] as $field ) {
                if ( isset( $posted[ 'billing_' . $field ] ) ) {
                    $posted[ 'shipping_' . $field ] = $posted[ 'billing_' . $field ];
                    $_POST[ 'shipping_' . $field ]  = $posted[ 'billing_' . $field ];
                }
            }
        }

        return $posted;
    }

    /**
     * WooCommerce's generic translated label can read like
     * "Neighborhood shipping". Make the failing address role explicit.
     */
    public function clarify_required_field_notice( $notice, $field_label, $key ): string {
        if ( ! in_array( $key, [ 'billing_neighborhood', 'shipping_neighborhood' ], true ) ) {
            return (string) $notice;
        }

        $context = 0 === strpos( (string) $key, 'shipping_' )
            ? __( 'Delivery address', 'codela-commerce-toolkit' )
            : __( 'Billing address', 'codela-commerce-toolkit' );

        return sprintf(
            /* translators: 1: address role, 2: required field label. */
            __( '%1$s: Please select %2$s.', 'codela-commerce-toolkit' ),
            esc_html( $context ),
            '<strong>' . esc_html( (string) $field_label ) . '</strong>'
        );
    }

    private function apply_tr_fields( array $fields, string $prefix ): array {
        $city_key  = $prefix . '_city';
        $neigh_key = $prefix . '_neighborhood';

        $saved_district = '';
        $saved_neigh    = '';
        if ( is_user_logged_in() ) {
            $uid            = get_current_user_id();

            $district_key  = sprintf( self::USER_META_DISTRICT,     $prefix );
            $neigh_key_meta = sprintf( self::USER_META_NEIGHBORHOOD, $prefix );

            $saved_district = (string) get_user_meta( $uid, $district_key, true );
            $saved_neigh    = (string) get_user_meta( $uid, $neigh_key_meta, true );

            if ( $saved_district === '' ) {
                $saved_district = (string) get_user_meta( $uid, $prefix . '_city', true );
            }
        }

        if ( $this->debug_enabled() ) {
            $this->debug_log(
                '[CodelaAddr] apply_tr_fields(' . $prefix . ')'
                . ' uid='            . get_current_user_id()
                . ' saved_district=' . $saved_district
                . ' saved_neigh='    . $saved_neigh
                . ' has_city='       . ( isset( $fields[ $city_key ] )  ? 'YES' : 'NO' )
                . ' has_neigh='      . ( isset( $fields[ $neigh_key ] ) ? 'YES' : 'NO' )
                . ' is_account='     . ( ( function_exists( 'is_account_page' ) && is_account_page() ) ? 'YES' : 'NO' )
                . ' url='            . esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) )
            );
        }

        if ( isset( $fields[ $prefix . '_country' ] ) ) {
            $fields[ $prefix . '_country' ]['priority'] = 35;
            $fields[ $prefix . '_country' ]['class']    = [ 'form-row-wide' ];
        }

        if ( isset( $fields[ $prefix . '_state' ] ) ) {
            $fields[ $prefix . '_state' ]['label']    = __( 'Province', 'codela-commerce-toolkit' );
            $fields[ $prefix . '_state' ]['class']    = [ 'form-row-wide' ];
            $fields[ $prefix . '_state' ]['priority'] = 50;
        }

        $address_labels = function_exists( 'codela_get_address_labels' ) ? codela_get_address_labels() : [];

        if ( isset( $fields[ $city_key ] ) ) {
            $options = [ '' => (string) ( $address_labels['region_placeholder'] ?? __( 'Select district', 'codela-commerce-toolkit' ) ) ];
            if ( $saved_district !== '' ) {
                $options[ $saved_district ] = $saved_district;
            }
            $fields[ $city_key ] = array_merge( $fields[ $city_key ], [
                'type'        => 'select',
                'label'       => (string) ( $address_labels['region_label'] ?? __( 'District', 'codela-commerce-toolkit' ) ),
                'placeholder' => (string) ( $address_labels['region_placeholder'] ?? __( 'Select district', 'codela-commerce-toolkit' ) ),
                'options'     => $options,
                'required'    => true,
                'class'       => [ 'form-row-wide' ],
                'priority'    => 60,
                'value'       => $saved_district,
                'default'     => $saved_district,
                'custom_attributes' => [ 'data-codela-selected' => $saved_district ],
            ] );
        }

        if ( ! isset( $fields[ $neigh_key ] ) ) {
            $n_options = [ '' => (string) ( $address_labels['locality_placeholder'] ?? __( 'Select neighborhood', 'codela-commerce-toolkit' ) ) ];
            if ( $saved_neigh !== '' ) {
                $n_options[ $saved_neigh ] = $saved_neigh;
            }
            $fields[ $neigh_key ] = [
                'type'        => 'select',
                'label'       => (string) ( $address_labels['locality_label'] ?? __( 'Neighborhood', 'codela-commerce-toolkit' ) ),
                'placeholder' => (string) ( $address_labels['locality_placeholder'] ?? __( 'Select neighborhood', 'codela-commerce-toolkit' ) ),
                'options'     => $n_options,
                'required'    => true,
                'class'       => [ 'form-row-wide' ],
                'priority'    => 70,
                'value'       => $saved_neigh,
                'default'     => $saved_neigh,
                'custom_attributes' => [ 'data-codela-selected' => $saved_neigh ],
            ];
        } else {
            $n_options = [ '' => (string) ( $address_labels['locality_placeholder'] ?? __( 'Select neighborhood', 'codela-commerce-toolkit' ) ) ];
            if ( $saved_neigh !== '' ) {
                $n_options[ $saved_neigh ] = $saved_neigh;
            }
            $fields[ $neigh_key ] = array_merge( $fields[ $neigh_key ], [
                'type'              => 'select',
                'label'             => (string) ( $address_labels['locality_label'] ?? __( 'Neighborhood', 'codela-commerce-toolkit' ) ),
                'placeholder'       => (string) ( $address_labels['locality_placeholder'] ?? __( 'Select neighborhood', 'codela-commerce-toolkit' ) ),
                'options'           => $n_options,
                'required'          => true,
                'class'             => [ 'form-row-wide' ],
                'priority'          => 70,
                'value'             => $saved_neigh,
                'default'           => $saved_neigh,
                'custom_attributes' => array_merge(
                    is_array( $fields[ $neigh_key ]['custom_attributes'] ?? null )
                        ? $fields[ $neigh_key ]['custom_attributes']
                        : [],
                    [ 'data-codela-selected' => $saved_neigh ]
                ),
            ] );
        }

        if ( isset( $fields[ $prefix . '_address_1' ] ) ) {
            $fields[ $prefix . '_address_1' ]['label']    = __( 'Open Address', 'codela-commerce-toolkit' );
            $fields[ $prefix . '_address_1' ]['priority'] = 80;
            $fields[ $prefix . '_address_1' ]['class']    = [ 'form-row-wide' ];
            if ( empty( $fields[ $prefix . '_address_1' ]['placeholder'] ) ) {
                $fields[ $prefix . '_address_1' ]['placeholder'] = 'Street / Road / No';
            }
        }
        if ( isset( $fields[ $prefix . '_address_2' ] ) ) {
            $fields[ $prefix . '_address_2' ]['label']       = __( 'Apartman / Daire / Kat', 'codela-commerce-toolkit' );
            $fields[ $prefix . '_address_2' ]['placeholder'] = __( 'Apartman, daire, kat vb.', 'codela-commerce-toolkit' );
            $fields[ $prefix . '_address_2' ]['class']       = [ 'form-row-wide' ];
            $fields[ $prefix . '_address_2' ]['priority']    = 90;
        }

        if ( isset( $fields[ $prefix . '_postcode' ] ) ) {
            $fields[ $prefix . '_postcode' ]['label']    = __( 'Postal Code', 'codela-commerce-toolkit' );
            $fields[ $prefix . '_postcode' ]['class']    = [ 'form-row-wide' ];
            $fields[ $prefix . '_postcode' ]['priority'] = 100;
            $fields[ $prefix . '_postcode' ]['required'] = false;
        }

        if ( isset( $fields[ $prefix . '_phone' ] ) ) {
            $fields[ $prefix . '_phone' ]['class']    = [ 'form-row-wide' ];
            $fields[ $prefix . '_phone' ]['priority'] = 110;
        }
        if ( isset( $fields[ $prefix . '_email' ] ) ) {
            $fields[ $prefix . '_email' ]['class']    = [ 'form-row-wide' ];
            $fields[ $prefix . '_email' ]['priority'] = 120;
        }

        return $this->normalize_checkout_field_strings( $fields );
    }

    private function normalize_checkout_field_strings( array $fields ): array {
        foreach ( $fields as &$field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }

            foreach ( [ 'label', 'placeholder', 'description', 'default', 'value' ] as $key ) {
                if ( array_key_exists( $key, $field ) && $field[ $key ] === null ) {
                    $field[ $key ] = '';
                }
            }

            if ( isset( $field['custom_attributes'] ) && is_array( $field['custom_attributes'] ) ) {
                foreach ( $field['custom_attributes'] as $attr_key => $attr_value ) {
                    if ( $attr_value === null ) {
                        $field['custom_attributes'][ $attr_key ] = '';
                    }
                }
            }
        }
        unset( $field );

        return $fields;
    }

    //  ADRES FORMATI

    public function filter_address_formats( $formats ) {
        // WC Blocks' JS formatter only understands WooCommerce's standard
        // address tokens. A custom {neighborhood} token is printed literally
        // in block checkout address previews, so keep the format block-safe and
        // merge the neighborhood into a standard replacement below.
        $formats['TR'] = "{name}\n{company}\n{address_1}\n{address_2}\n{postcode} {city} {state}\n{country}";
        return $formats;
    }

    public function filter_address_replacements( $replacements, $args ) {
        $neighborhood = ! empty( $args['neighborhood'] ) ? trim( (string) $args['neighborhood'] ) : '';
        $replacements['{neighborhood}'] = $neighborhood;

        if ( $neighborhood !== '' ) {
            $address_1 = isset( $replacements['{address_1}'] ) ? (string) $replacements['{address_1}'] : '';
            if ( trim( $address_1 ) === '' ) {
                $replacements['{address_1}'] = $neighborhood;
            } elseif ( strpos( $address_1, $neighborhood ) === false ) {
                $replacements['{address_1}'] = $neighborhood . "\n" . $address_1;
            }
        }

        return $replacements;
    }

    public function inject_order_billing_address( $address, $order ) {
        return $this->inject_order_address( $address, $order, 'billing' );
    }

    public function inject_order_shipping_address( $address, $order ) {
        return $this->inject_order_address( $address, $order, 'shipping' );
    }

    /**
     * Keep the native WooCommerce "Ship to" column, but make its visible label
     * easier to scan. WooCommerce builds the map URL from the raw order address,
     * so filtering this label does not remove any address detail from the link.
     */
    public function compact_admin_order_list_shipping_address( $formatted, $raw_address, $order ): string {
        if (
            ! $this->is_admin_order_list_screen()
            || ! is_a( $order, 'WC_Order' )
            || ! $order->has_shipping_address()
        ) {
            return (string) $formatted;
        }

        $name = trim( (string) $order->get_formatted_shipping_full_name() );
        if ( '' === $name ) {
            $name = trim( (string) $order->get_shipping_company() );
        }

        $district = trim(
            (string) $order->get_meta( sprintf( self::ORDER_META_DISTRICT, 'shipping' ) )
        );
        if ( '' === $district ) {
            $district = trim( (string) $order->get_shipping_city() );
        }

        $state_code = trim( (string) $order->get_shipping_state() );
        $country    = trim( (string) $order->get_shipping_country() );
        $province   = $state_code;

        if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) ) {
            $states = WC()->countries->get_states( $country );
            if ( is_array( $states ) && isset( $states[ $state_code ] ) ) {
                $province = trim( (string) $states[ $state_code ] );
            }
        }

        $location_parts = [];
        if ( '' !== $district ) {
            $location_parts[] = $district;
        }
        $district_key = function_exists( 'wc_strtolower' ) ? wc_strtolower( $district ) : strtolower( $district );
        $province_key = function_exists( 'wc_strtolower' ) ? wc_strtolower( $province ) : strtolower( $province );
        if ( '' !== $province && $district_key !== $province_key ) {
            $location_parts[] = $province;
        }

        $parts = [];
        if ( '' !== $name ) {
            $parts[] = $name;
        }

        $location = implode( ' / ', $location_parts );
        if ( '' !== $location ) {
            $parts[] = $location;
        }

        // The core list table escapes this value as text. A literal newline,
        // paired with white-space: pre-line below, creates a stable second line.
        return $parts ? implode( "\n", $parts ) : (string) $formatted;
    }

    public function enqueue_admin_order_list_styles(): void {
        if ( ! $this->is_admin_order_list_screen() ) {
            return;
        }

        $handle = 'codela-address-admin-order-list';
        wp_register_style(
            $handle,
            false,
            [],
            defined( 'CODELA_VERSION' ) ? CODELA_VERSION : false
        );
        wp_enqueue_style( $handle );
        wp_add_inline_style(
            $handle,
            '.wp-list-table .column-shipping_address > a{display:inline-block;white-space:pre-line!important;line-height:1.4}'
        );
    }

    private function is_admin_order_list_screen(): bool {
        if (
            ! is_admin()
            || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
            || ! function_exists( 'get_current_screen' )
        ) {
            return false;
        }

        $screen = get_current_screen();
        if ( ! $screen ) {
            return false;
        }

        $screen_id = (string) $screen->id;
        if ( 'edit-shop_order' === $screen_id ) {
            return true;
        }

        if ( ! in_array( $screen_id, [ 'woocommerce_page_wc-orders', 'admin_page_wc-orders' ], true ) ) {
            return false;
        }

        $action   = sanitize_key( (string) wp_unslash( $_GET['action'] ?? '' ) );
        $order_id = absint( wp_unslash( $_GET['id'] ?? 0 ) );

        return ! in_array( $action, [ 'edit', 'new' ], true ) && 0 === $order_id;
    }

    private function inject_order_address( array $address, $order, string $type ): array {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return $address;
        }
        $neigh = $order->get_meta( sprintf( self::ORDER_META_NEIGHBORHOOD, $type ) );
        if ( $neigh ) {
            $address['neighborhood'] = $neigh;
        }
        return $address;
    }

    public function inject_myaccount_address( $address, $customer_id, $address_type ) {
        $neigh = (string) get_user_meta(
            $customer_id,
            sprintf( self::USER_META_NEIGHBORHOOD, $address_type ),
            true
        );
        if ( $neigh !== '' ) {
            $address['neighborhood'] = $neigh;
        }
        return $address;
    }

    //  ASSETS

    public function enqueue_assets() {
        if ( ! codela_is_woocommerce_active() ) {
            return;
        }

        $is_checkout     = function_exists( 'is_checkout' )     && is_checkout();
        $is_account      = function_exists( 'is_account_page' ) && is_account_page();
        $is_edit_address = $is_account && (bool) get_query_var( 'edit-address', false );

        if ( $this->is_blocks_checkout() ) {
            // The checkout integration registry can fire before Codela boots on
            // init. Keep a page-level fallback so the TR cascade is still loaded
            // even when that earlier registration window was missed.
            if (
                ! wp_script_is( 'codela-address-blocks', 'registered' )
                && interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' )
            ) {
                require_once __DIR__ . '/class-blocks-integration.php';
                $integration = new BlocksIntegration();
                $integration->initialize();
            }
            if ( wp_script_is( 'codela-address-blocks', 'registered' ) ) {
                wp_enqueue_script( 'codela-address-blocks' );
            }
            return;
        }

        if ( ! $is_checkout && ! $is_account ) {
            return;
        }

        wp_enqueue_script(
            'codela-address',
            $this->get_module_base_url() . 'assets/address.js',
            [ 'jquery' ],
            CODELA_VERSION,
            true
        );

        $address_labels = function_exists( 'codela_get_address_labels' ) ? codela_get_address_labels() : [];

        wp_localize_script( 'codela-address', 'codelaAddress', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'codela_address' ),
            'i18n'    => [
                'regionLabel'        => (string) ( $address_labels['region_label'] ?? __( 'District', 'codela-commerce-toolkit' ) ),
                'localityLabel'      => (string) ( $address_labels['locality_label'] ?? __( 'Neighborhood', 'codela-commerce-toolkit' ) ),
                'selectDistrict'     => (string) ( $address_labels['region_placeholder'] ?? __( 'Select district', 'codela-commerce-toolkit' ) ),
                'selectNeighborhood' => (string) ( $address_labels['locality_placeholder'] ?? __( 'Select neighborhood', 'codela-commerce-toolkit' ) ),
                'loading'            => __( 'Loading...', 'codela-commerce-toolkit' ),
                'waitForAddress'     => __( 'Address options are still loading. Please try again in a moment.', 'codela-commerce-toolkit' ),
            ],
        ] );
    }

    private function is_blocks_checkout(): bool {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
            return false;
        }
        $post = get_post( wc_get_page_id( 'checkout' ) );
        return $post && has_block( 'woocommerce/checkout', $post );
    }

    //  AJAX

    public function ajax_get_districts() {
        $this->ajax_guard();

        $state   = sanitize_text_field( wp_unslash( $_REQUEST['state'] ?? '' ) );
        $il_code = $this->resolve_il_code_from_state( $state );
        
        // Debug logging
        
        if ( $il_code === '' ) {
            wp_send_json_success( [ 'items' => [] ] );
        }

        $cache_key = 'codela_addr_districts_' . self::DATA_VERSION . '_' . $il_code;
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            wp_send_json_success( [ 'items' => $cached ] );
        }

        $data  = $this->load_il_data( $il_code );
        $items = [];
        if ( is_array( $data ) && ! empty( $data['districts'] ) ) {
            $items = array_keys( (array) $data['districts'] );
            sort( $items, SORT_NATURAL | SORT_FLAG_CASE );
        }
        

        set_transient( $cache_key, $items, DAY_IN_SECONDS * 30 );
        wp_send_json_success( [ 'items' => $items ] );
    }

    public function ajax_get_neighborhoods() {
        $this->ajax_guard();

        $state    = sanitize_text_field( wp_unslash( $_REQUEST['state'] ?? '' ) );
        $district = trim( sanitize_text_field( wp_unslash( $_REQUEST['district'] ?? '' ) ) );

        if ( $district === '' ) {
            wp_send_json_success( [ 'items' => [] ] );
        }

        $il_code = $this->resolve_il_code_from_state( $state );
        if ( $il_code === '' ) {
            wp_send_json_success( [ 'items' => [] ] );
        }

        $hash      = substr( md5( strtoupper( $district ) ), 0, 10 );
        $cache_key = 'codela_addr_neigh_' . self::DATA_VERSION . '_' . $il_code . '_' . $hash;

        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            wp_send_json_success( [ 'items' => $cached ] );
        }

        $data  = $this->load_il_data( $il_code );
        $neigh = [];
        if ( is_array( $data ) && ! empty( $data['districts'] ) ) {
            $neigh = $data['districts'][ $district ] ?? [];
            if ( ! is_array( $neigh ) ) {
                $neigh = [];
            }
        }

        set_transient( $cache_key, $neigh, DAY_IN_SECONDS * 30 );
        wp_send_json_success( [ 'items' => $neigh ] );
    }

    private function ajax_guard() {
        $nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'codela_address' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid request.', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( ! codela_is_woocommerce_active() ) {
            wp_send_json_error( [ 'message' => __( 'WooCommerce is not active.', 'codela-commerce-toolkit' ) ], 400 );
        }
        $this->ajax_rate_limit();
        $site_region = function_exists( 'codela_get_site_region' ) ? strtoupper( (string) codela_get_site_region() ) : '';
        if ( $site_region === 'TR' ) return;

        try {
            $country = '';
            if ( function_exists( 'WC' ) && WC() && WC()->customer
                 && method_exists( WC()->customer, 'get_billing_country' ) ) {
                $country = WC()->customer->get_billing_country();
            }
            if ( $country && $country !== 'TR' ) {
                wp_send_json_success( [ 'items' => [] ] );
            }
        } catch ( \Exception $e ) {
            // fail-open
        }
    }

    private function ajax_rate_limit(): void {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        if ( '' === $ip ) {
            return;
        }

        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'address';
        $key    = 'codela_addr_rl_' . md5( $ip . '|' . $action );
        $count  = (int) get_transient( $key );

        if ( $count >= 120 ) {
            wp_send_json_error( [ 'message' => __( 'Too many address lookup requests. Please try again shortly.', 'codela-commerce-toolkit' ) ], 429 );
        }

        set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
    }

    //  KAYDETME

    public function save_order_meta( $order, $data ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return;
        }
        foreach ( [ 'billing', 'shipping' ] as $type ) {
            $district = '';
            if ( ! empty( $_POST[ $type . '_city' ] ) ) {
                $district = sanitize_text_field( wp_unslash( $_POST[ $type . '_city' ] ) );
            }
            if ( $district !== '' ) {
                $order->update_meta_data( sprintf( self::ORDER_META_DISTRICT, $type ), $district );
            }

            $neigh = '';
            if ( ! empty( $_POST[ $type . '_neighborhood' ] ) ) {
                $neigh = sanitize_text_field( wp_unslash( $_POST[ $type . '_neighborhood' ] ) );
            }
            if ( $neigh !== '' ) {
                $order->update_meta_data( sprintf( self::ORDER_META_NEIGHBORHOOD, $type ), $neigh );
            }
        }
    }

    public function save_user_meta( $user_id, $load_address ) {
        if ( ! in_array( $load_address, [ 'billing', 'shipping' ], true ) ) {
            return;
        }

        $district = '';
        if ( ! empty( $_POST[ $load_address . '_city' ] ) ) {
            $district = sanitize_text_field( wp_unslash( $_POST[ $load_address . '_city' ] ) );
        }
        if ( $district !== '' ) {
            $district_meta_key = sprintf( self::USER_META_DISTRICT, $load_address );
            update_user_meta( $user_id, $district_meta_key, $district );
        }

        $neigh = '';
        if ( ! empty( $_POST[ $load_address . '_neighborhood' ] ) ) {
            $neigh = sanitize_text_field( wp_unslash( $_POST[ $load_address . '_neighborhood' ] ) );
        }
        if ( $neigh !== '' ) {
            $neigh_meta_key = sprintf( self::USER_META_NEIGHBORHOOD, $load_address );
            update_user_meta( $user_id, $neigh_meta_key, $neigh );
        }
    }

    /**
     * Checkout tamamlandÃƒâ€Ã‚Â±Ãƒâ€Ã…Â¸Ãƒâ€Ã‚Â±nda (oturum aÃƒÆ’Ã‚Â§Ãƒâ€Ã‚Â±k kullanÃƒâ€Ã‚Â±cÃƒâ€Ã‚Â±) district & neighborhood'Ãƒâ€Ã‚Â±
     * user meta'ya yazar; bÃƒÆ’Ã‚Â¶ylece edit-address/adreslerim sayfalarÃƒâ€Ã‚Â± bu deÃƒâ€Ã…Â¸erleri okuyabilir.
     *
     * @param \WC_Customer $customer
     * @param array        $data
     */
    public function save_checkout_user_meta( \WC_Customer $customer, array $data ): void {
        $user_id = $customer->get_id();
        if ( ! $user_id ) {
            return;
        }

        foreach ( [ 'billing', 'shipping' ] as $type ) {
            if ( ! empty( $data[ $type . '_city' ] ) ) {
                update_user_meta(
                    $user_id,
                    sprintf( self::USER_META_DISTRICT, $type ),
                    sanitize_text_field( $data[ $type . '_city' ] )
                );
            }
            if ( ! empty( $data[ $type . '_neighborhood' ] ) ) {
                update_user_meta(
                    $user_id,
                    sprintf( self::USER_META_NEIGHBORHOOD, $type ),
                    sanitize_text_field( $data[ $type . '_neighborhood' ] )
                );
            }
        }
    }

    /**
     * Persist district/neighborhood on block checkout.
     *
     * On the block checkout these values are not in $_POST. They reach us either
     * as Store API extension data stored in the WC session (via extensionCartUpdate
     * + the 'codela-address' update callback) or inline in the checkout request
     * body under extensions['codela-address']. Read both, then save to order meta
     * (and the customer) using the same keys the classic path uses.
     *
     * @param \WC_Order        $order
     * @param \WP_REST_Request $request
     */
    public function blocks_save_order_meta( $order, $request ): void {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return;
        }

        $data = [];
        if ( function_exists( 'WC' ) && WC()->session ) {
            $session = WC()->session->get( 'codela_address_blocks' );
            if ( is_array( $session ) ) {
                $data = $session;
            }
        }
        if ( $request instanceof \WP_REST_Request ) {
            $extensions = $request['extensions'] ?? null;
            if ( is_array( $extensions ) && ! empty( $extensions['codela-address'] ) && is_array( $extensions['codela-address'] ) ) {
                $data = array_merge( $data, $extensions['codela-address'] );
            }
        }

        $is_place_order = $request instanceof \WP_REST_Request
            && 'POST' === strtoupper( (string) $request->get_method() );
        if ( ! $is_place_order ) {
            // Live Store API updates use the session callback above. Do not write
            // user/order meta or clear that session until the final checkout POST.
            return;
        }
        $data = $this->validate_blocks_address_data( $order, $data );
        if ( empty( $data ) ) {
            return;
        }

        $uid = (int) $order->get_customer_id();

        $persist_types = [ 'billing' ];
        if ( $this->blocks_order_needs_shipping_address( $order ) ) {
            $persist_types[] = 'shipping';
        }
        foreach ( $persist_types as $type ) {
            $district = isset( $data[ $type . '_district' ] )     ? sanitize_text_field( (string) $data[ $type . '_district' ] )     : '';
            $neigh    = isset( $data[ $type . '_neighborhood' ] ) ? sanitize_text_field( (string) $data[ $type . '_neighborhood' ] ) : '';

            if ( $district !== '' ) {
                $order->update_meta_data( sprintf( self::ORDER_META_DISTRICT, $type ), $district );
                if ( $uid > 0 ) {
                    update_user_meta( $uid, sprintf( self::USER_META_DISTRICT, $type ), $district );
                }
            }
            if ( $neigh !== '' ) {
                $order->update_meta_data( sprintf( self::ORDER_META_NEIGHBORHOOD, $type ), $neigh );
                if ( $uid > 0 ) {
                    update_user_meta( $uid, sprintf( self::USER_META_NEIGHBORHOOD, $type ), $neigh );
                }
            }
        }

        $order->save_meta_data();

        if ( function_exists( 'WC' ) && WC()->session ) {
            if ( 0 === $uid && $this->blocks_request_creates_account( $request ) ) {
                WC()->session->set(
                    'codela_address_blocks_pending_customer',
                    [
                        'created_at' => time(),
                        'email'      => sanitize_email( (string) $order->get_billing_email() ),
                        'types'      => $persist_types,
                        'data'       => $data,
                    ]
                );
            }
            WC()->session->set( 'codela_address_blocks', null );
        }
    }

    private function blocks_request_creates_account( $request ): bool {
        if (
            $request instanceof \WP_REST_Request
            && true === filter_var( $request['create_account'], FILTER_VALIDATE_BOOLEAN )
        ) {
            return true;
        }
        return function_exists( 'WC' )
            && WC()->checkout()
            && method_exists( WC()->checkout(), 'is_registration_required' )
            && WC()->checkout()->is_registration_required();
    }

    /**
     * Store API creates a requested customer after the order-address hook has
     * run. Carry the already validated custom fields into that new account.
     */
    public function sync_created_customer_address_meta( $customer_id, $new_customer_data = [], $password_generated = false ): void {
        unset( $password_generated );
        if (
            $customer_id <= 0
            || ! defined( 'REST_REQUEST' )
            || ! REST_REQUEST
            || ! function_exists( 'WC' )
            || ! WC()->session
        ) {
            return;
        }

        $pending = WC()->session->get( 'codela_address_blocks_pending_customer' );
        if (
            ! is_array( $pending )
            || ! is_array( $pending['data'] ?? null )
            || time() - (int) ( $pending['created_at'] ?? 0 ) > 300
        ) {
            WC()->session->set( 'codela_address_blocks_pending_customer', null );
            return;
        }

        $pending_email = sanitize_email( (string) ( $pending['email'] ?? '' ) );
        $created_email = sanitize_email( (string) ( $new_customer_data['user_email'] ?? '' ) );
        if (
            'store-api' !== (string) ( $new_customer_data['source'] ?? '' )
            || ( '' !== $pending_email && $pending_email !== $created_email )
        ) {
            return;
        }

        $types = array_intersect( [ 'billing', 'shipping' ], (array) ( $pending['types'] ?? [] ) );
        foreach ( $types as $type ) {
            $district = sanitize_text_field( (string) ( $pending['data'][ $type . '_district' ] ?? '' ) );
            $neigh    = sanitize_text_field( (string) ( $pending['data'][ $type . '_neighborhood' ] ?? '' ) );
            if ( '' !== $district ) {
                update_user_meta( (int) $customer_id, sprintf( self::USER_META_DISTRICT, $type ), $district );
            }
            if ( '' !== $neigh ) {
                update_user_meta( (int) $customer_id, sprintf( self::USER_META_NEIGHBORHOOD, $type ), $neigh );
            }
        }
        WC()->session->set( 'codela_address_blocks_pending_customer', null );
    }

    /**
     * Validate the TR-only district/neighborhood fields on final Store API
     * checkout. Woo validates its native city field, but neighborhood exists
     * only in our extension and therefore needs an explicit server guard.
     *
     * @return array Normalized extension data, including safe same-address copies.
     */
    private function validate_blocks_address_data( $order, array $data ): array {
        $values = [];
        foreach ( [ 'billing', 'shipping' ] as $type ) {
            $district_meta = (string) $order->get_meta( sprintf( self::ORDER_META_DISTRICT, $type ) );
            $neigh_meta    = (string) $order->get_meta( sprintf( self::ORDER_META_NEIGHBORHOOD, $type ) );
            $city_getter   = 'get_' . $type . '_city';
            $state_getter  = 'get_' . $type . '_state';
            $native_city   = method_exists( $order, $city_getter ) ? trim( (string) $order->$city_getter() ) : '';
            $native_state  = method_exists( $order, $state_getter ) ? trim( (string) $order->$state_getter() ) : '';
            $data_district = trim( (string) ( $data[ $type . '_district' ] ?? '' ) );
            $data_state    = trim( (string) ( $data[ $type . '_state' ] ?? '' ) );
            $saved_address_id = $this->blocks_order_saved_address_id( $order, $type );

            $meta_matches_native = '' !== $district_meta
                && '' !== $native_city
                && $this->normalize_tr_key( $district_meta ) === $this->normalize_tr_key( $native_city );
            $data_matches_native = '' !== $data_district
                && '' !== $native_city
                && $this->normalize_tr_key( $data_district ) === $this->normalize_tr_key( $native_city )
                && (
                    '' === $data_state
                    || '' === $native_state
                    || $this->normalize_tr_key( $data_state ) === $this->normalize_tr_key( $native_state )
                );

            $district = '' !== $native_city
                ? $native_city
                : ( $meta_matches_native ? $district_meta : ( $data_matches_native ? $data_district : '' ) );
            $neighborhood = '' !== $saved_address_id && $meta_matches_native && '' !== $neigh_meta
                ? $neigh_meta
                : ( $data_matches_native ? (string) ( $data[ $type . '_neighborhood' ] ?? '' ) : '' );

            $values[ $type ] = [
                'district'     => sanitize_text_field( $district ),
                'neighborhood' => sanitize_text_field( $neighborhood ),
            ];
        }

        // Blocks can render only one address form when billing and delivery are
        // the same. Copy the extension-only values only after the full native
        // address signatures agree; never bridge genuinely different addresses.
        if ( $this->blocks_order_addresses_match( $order ) ) {
            $same_source = sanitize_key( (string) ( $data['same_address_source'] ?? '' ) );
            if ( in_array( $same_source, [ 'billing', 'shipping' ], true ) ) {
                $target = 'billing' === $same_source ? 'shipping' : 'billing';
                foreach ( [ 'district', 'neighborhood' ] as $field ) {
                    $values[ $target ][ $field ] = $values[ $same_source ][ $field ];
                }
            } else {
                foreach ( [ [ 'billing', 'shipping' ], [ 'shipping', 'billing' ] ] as $pair ) {
                    [ $target, $source ] = $pair;
                    foreach ( [ 'district', 'neighborhood' ] as $field ) {
                        if ( '' === $values[ $target ][ $field ] && '' !== $values[ $source ][ $field ] ) {
                            $values[ $target ][ $field ] = $values[ $source ][ $field ];
                        }
                    }
                }
            }
        }

        $contexts = [ 'billing' ];
        if ( $this->blocks_order_needs_shipping_address( $order ) ) {
            $contexts[] = 'shipping';
        }

        foreach ( $contexts as $type ) {
            // Let WooCommerce report its own missing-address error when the
            // entire native address is blank. Our notice should point only to a
            // genuinely missing Codela cascade field.
            if ( ! $this->blocks_order_has_address( $order, $type ) ) {
                continue;
            }
            foreach ( [ 'district', 'neighborhood' ] as $field ) {
                if ( '' !== trim( $values[ $type ][ $field ] ) ) {
                    continue;
                }
                $this->throw_blocks_address_error( $type, $field );
            }
        }

        foreach ( [ 'billing', 'shipping' ] as $type ) {
            $data[ $type . '_district' ]     = $values[ $type ]['district'];
            $data[ $type . '_neighborhood' ] = $values[ $type ]['neighborhood'];
        }
        return $data;
    }

    private function blocks_order_saved_address_id( $order, string $type ): string {
        $field_id = 'codela/cp_' . $type . '_address_id';
        if ( function_exists( 'codela_get_additional_checkout_field_value' ) ) {
            $value = codela_get_additional_checkout_field_value( $field_id, $order, 'other' );
            if ( null !== $value && '' !== $value ) {
                return sanitize_text_field( (string) $value );
            }
        }
        foreach ( [ $field_id, '_wc_other/' . $field_id, '_' . str_replace( '/', '_', $field_id ) ] as $meta_key ) {
            $value = $order->get_meta( $meta_key, true );
            if ( null !== $value && '' !== $value ) {
                return sanitize_text_field( (string) $value );
            }
        }
        return '';
    }

    private function blocks_order_needs_shipping_address( $order ): bool {
        if ( method_exists( $order, 'needs_shipping_address' ) ) {
            try {
                return (bool) $order->needs_shipping_address();
            } catch ( \Throwable $e ) {
                // Fall through to cart/order capability checks.
            }
        }

        $needs_shipping = true;
        if ( method_exists( $order, 'needs_shipping' ) ) {
            $needs_shipping = (bool) $order->needs_shipping();
        } elseif ( function_exists( 'WC' ) && WC()->cart && method_exists( WC()->cart, 'needs_shipping' ) ) {
            $needs_shipping = (bool) WC()->cart->needs_shipping();
        }
        return $needs_shipping && ! $this->blocks_order_uses_local_pickup( $order );
    }

    private function blocks_order_uses_local_pickup( $order ): bool {
        $pickup_ids  = [ 'local_pickup', 'pickup_location' ];
        $pickup_util = '\Automattic\WooCommerce\StoreApi\Utilities\LocalPickupUtils';

        if ( class_exists( $pickup_util ) && method_exists( $pickup_util, 'get_local_pickup_method_ids' ) ) {
            try {
                $pickup_ids = array_values( array_unique( array_merge(
                    $pickup_ids,
                    array_map( 'strval', (array) $pickup_util::get_local_pickup_method_ids() )
                ) ) );
            } catch ( \Throwable $e ) {
                // Keep the built-in IDs when the shipping service is unavailable.
            }
        }

        foreach ( (array) $order->get_shipping_methods() as $method ) {
            if ( ! is_object( $method ) || ! method_exists( $method, 'get_method_id' ) ) {
                continue;
            }
            $method_id = (string) $method->get_method_id();
            foreach ( $pickup_ids as $pickup_id ) {
                if ( $method_id === $pickup_id || 0 === strpos( $method_id, $pickup_id . ':' ) ) {
                    return true;
                }
            }
        }
        return false;
    }

    private function blocks_order_has_address( $order, string $type ): bool {
        foreach ( [ 'first_name', 'last_name', 'address_1', 'city', 'state', 'country' ] as $field ) {
            $getter = 'get_' . $type . '_' . $field;
            if ( method_exists( $order, $getter ) && '' !== trim( (string) $order->$getter() ) ) {
                return true;
            }
        }
        return false;
    }

    private function blocks_order_addresses_match( $order ): bool {
        $addresses = [];
        foreach ( [ 'billing', 'shipping' ] as $type ) {
            $parts = [];
            foreach ( [ 'address_1', 'address_2', 'state', 'city', 'postcode', 'country' ] as $field ) {
                $getter = 'get_' . $type . '_' . $field;
                $value  = method_exists( $order, $getter ) ? trim( (string) $order->$getter() ) : '';
                $value  = (string) preg_replace( '/\s+/u', ' ', $value );
                $value  = function_exists( 'remove_accents' ) ? remove_accents( $value ) : $value;
                $parts[ $field ] = function_exists( 'wc_strtolower' ) ? wc_strtolower( $value ) : strtolower( $value );
            }
            $addresses[ $type ] = $parts;
        }

        foreach ( [ 'country', 'state', 'city', 'address_1' ] as $field ) {
            if (
                '' === $addresses['billing'][ $field ]
                || '' === $addresses['shipping'][ $field ]
                || $addresses['billing'][ $field ] !== $addresses['shipping'][ $field ]
            ) {
                return false;
            }
        }
        foreach ( [ 'address_2', 'postcode' ] as $field ) {
            if (
                '' !== $addresses['billing'][ $field ]
                && '' !== $addresses['shipping'][ $field ]
                && $addresses['billing'][ $field ] !== $addresses['shipping'][ $field ]
            ) {
                return false;
            }
        }
        return true;
    }

    private function throw_blocks_address_error( string $type, string $field ): void {
        $labels        = function_exists( 'codela_get_address_labels' ) ? codela_get_address_labels() : [];
        $context_label = 'shipping' === $type
            ? __( 'Delivery address', 'codela-commerce-toolkit' )
            : __( 'Billing address', 'codela-commerce-toolkit' );
        $field_label   = 'neighborhood' === $field
            ? (string) ( $labels['locality_label'] ?? __( 'Neighborhood', 'codela-commerce-toolkit' ) )
            : (string) ( $labels['region_label'] ?? __( 'District', 'codela-commerce-toolkit' ) );

        $message = sprintf(
            /* translators: 1: address role, 2: required field label. */
            __( '%1$s: Please select %2$s.', 'codela-commerce-toolkit' ),
            $context_label,
            $field_label
        );

        if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                sanitize_key( 'codela_address_' . $type . '_' . $field . '_required' ),
                esc_html( $message ),
                400
            );
        }
        throw new \Exception( esc_html( $message ) );
    }

    //  WC BLOCKS INTEGRATION

    public function register_blocks_integration( $integration_registry = null ) {
        if ( ! is_object( $integration_registry ) || ! method_exists( $integration_registry, 'register' ) ) {
            return;
        }
        if ( ! interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
            return;
        }
        require_once __DIR__ . '/class-blocks-integration.php';
        $integration_registry->register( new BlocksIntegration() );
    }

    /**
     * Register the 'codela-address' Store API extension.
     *
     * Runs on every request (frontend + REST) so the namespace is known both when
     * the checkout block renders and when extensionCartUpdate fires its separate
     * /cart/extensions REST request. The update callback stashes the posted
     * district/neighborhood values in the WC session; blocks_save_order_meta()
     * then persists them when the order is created.
     */
    public function register_store_api_extension(): void {
        static $done = false;
        if ( $done ) {
            return;
        }
        if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' )
            || ! function_exists( 'woocommerce_store_api_register_update_callback' )
            || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema' ) ) {
            return;
        }
        $done = true;

        woocommerce_store_api_register_endpoint_data( [
            'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
            'namespace'       => 'codela-address',
            'schema_callback' => function () {
                return [
                    'same_address_source'    => [ 'description' => __( 'Address used for both billing and delivery', 'codela-commerce-toolkit' ), 'type' => 'string', 'enum' => [ '', 'billing', 'shipping' ], 'context' => [ 'view', 'edit' ], 'readonly' => false ],
                    'billing_state'         => [ 'description' => __( 'Billing province', 'codela-commerce-toolkit' ),      'type' => 'string', 'context' => [ 'view', 'edit' ], 'readonly' => false ],
                    'billing_district'      => [ 'description' => __( 'Billing district', 'codela-commerce-toolkit' ),      'type' => 'string', 'context' => [ 'view', 'edit' ], 'readonly' => false ],
                    'billing_neighborhood'  => [ 'description' => __( 'Billing neighborhood', 'codela-commerce-toolkit' ),  'type' => 'string', 'context' => [ 'view', 'edit' ], 'readonly' => false ],
                    'shipping_state'        => [ 'description' => __( 'Delivery province', 'codela-commerce-toolkit' ),     'type' => 'string', 'context' => [ 'view', 'edit' ], 'readonly' => false ],
                    'shipping_district'     => [ 'description' => __( 'Delivery district', 'codela-commerce-toolkit' ),     'type' => 'string', 'context' => [ 'view', 'edit' ], 'readonly' => false ],
                    'shipping_neighborhood' => [ 'description' => __( 'Delivery neighborhood', 'codela-commerce-toolkit' ), 'type' => 'string', 'context' => [ 'view', 'edit' ], 'readonly' => false ],
                ];
            },
            'schema_type'     => ARRAY_A,
        ] );

        woocommerce_store_api_register_update_callback( [
            'namespace' => 'codela-address',
            'callback'  => function ( $data ) {
                if ( ! function_exists( 'WC' ) || ! WC()->session ) {
                    return;
                }
                $allowed = [
                    'same_address_source',
                    'billing_state',
                    'billing_district',
                    'billing_neighborhood',
                    'shipping_state',
                    'shipping_district',
                    'shipping_neighborhood',
                ];
                $clean   = [];
                if ( is_array( $data ) ) {
                    foreach ( $allowed as $key ) {
                        if ( isset( $data[ $key ] ) ) {
                            $clean[ $key ] = sanitize_text_field( (string) $data[ $key ] );
                        }
                    }
                }
                $existing = WC()->session->get( 'codela_address_blocks' );
                $existing = is_array( $existing ) ? $existing : [];
                WC()->session->set( 'codela_address_blocks', array_merge( $existing, $clean ) );
            },
        ] );
    }

    // MISSING FUNCTION THAT CAUSED FATAL ERROR HAS BEEN ADDED
    public function admin_show_billing( $order ) {
        $this->admin_show_address_meta( $order, 'billing' );
    }

    public function admin_show_shipping( $order ) {
        $this->admin_show_address_meta( $order, 'shipping' );
    }

    private function admin_show_address_meta( $order, string $type ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return;
        }

        $district = $order->get_meta( sprintf( self::ORDER_META_DISTRICT, $type ) );

        if ( ! $district ) {
            $getter   = 'get_' . $type . '_city';
            $district = method_exists( $order, $getter ) ? $order->$getter() : '';
        }

        $neigh = $order->get_meta( sprintf( self::ORDER_META_NEIGHBORHOOD, $type ) );

        $formatted_getter = 'get_formatted_' . $type . '_address';
        $formatted = method_exists( $order, $formatted_getter )
            ? html_entity_decode( wp_strip_all_tags( (string) $order->$formatted_getter() ), ENT_QUOTES, get_bloginfo( 'charset' ) )
            : '';
        $already_shown = static function ( $value ) use ( $formatted ): bool {
            $value = trim( (string) $value );
            if ( '' === $value || '' === $formatted ) {
                return false;
            }
            return function_exists( 'mb_stripos' )
                ? false !== mb_stripos( $formatted, $value, 0, 'UTF-8' )
                : false !== stripos( $formatted, $value );
        };

        if ( $district && ! $already_shown( $district ) ) {
            echo '<p><strong>' . esc_html__( 'District', 'codela-commerce-toolkit' ) . ':</strong> ' . esc_html( $district ) . '</p>';
        }
        if ( $neigh && ! $already_shown( $neigh ) ) {
            echo '<p><strong>' . esc_html__( 'Neighborhood', 'codela-commerce-toolkit' ) . ':</strong> ' . esc_html( $neigh ) . '</p>';
        }
    }

    //  YARDIMCI

    private function is_tr_for( string $type ): bool {
        // First check site region setting - if region is TR, always show TR fields
        $site_region = function_exists( 'codela_get_site_region' ) ? strtoupper( (string) codela_get_site_region() ) : '';
        if ( $site_region === 'TR' ) {
            return true;
        }
        
        // Otherwise check customer's country code
        if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->customer ) {
            return false;
        }
        $method  = 'get_' . $type . '_country';
        $country = method_exists( WC()->customer, $method ) ? WC()->customer->$method() : '';
        if ( empty( $country ) && $type === 'shipping' ) {
            $country = WC()->customer->get_billing_country();
        }
        return $country === 'TR';
    }

    //  CACHE

    private function maybe_purge_stale_cache() {
        $flag = 'codela_addr_cache_purged_' . self::DATA_VERSION;
        if ( get_option( $flag ) ) {
            return;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct DELETE on options table to purge stale address transients; no caching relevant for a destructive purge.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_codela_addr_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_codela_addr_' ) . '%'
        ) );
        update_option( $flag, 1, false );
    }

    //  DATA LAYER

    /**
     * Module preview: the province → district → neighbourhood selects the
     * checkout gets, filled from the bundled data. Reads the JSON directly
     * (load_il_data() caches in a transient, i.e. writes to the database).
     */
    public function preview_markup(): string {
        $map  = $this->load_il_map();
        $file = $this->get_module_base_dir() . '/data/il/34.json';
        $il   = file_exists( $file ) ? wp_json_file_decode( $file, [ 'associative' => true ] ) : null;
        if ( ! $map || ! is_array( $il ) || empty( $il['districts'] ) ) {
            return '';
        }
        $districts = (array) $il['districts'];
        $labels    = function_exists( 'codela_get_address_labels' ) ? (array) codela_get_address_labels() : [];
        $district_label = (string) ( $labels['region_label'] ?? __( 'District', 'codela-commerce-toolkit' ) );
        $hood_label     = (string) ( $labels['locality_label'] ?? __( 'Neighborhood', 'codela-commerce-toolkit' ) );
        $first          = (string) array_key_first( $districts );

        $opt = static function ( array $items, string $selected ): string {
            $out = '';
            foreach ( $items as $value => $label ) {
                $out .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $selected, false ) . '>' . esc_html( (string) $label ) . '</option>';
            }
            return $out;
        };
        $names = array_keys( $districts );

        $html  = '<div class="cdl-addr-preview">';
        $html .= '<label><span>' . esc_html__( 'Province', 'codela-commerce-toolkit' ) . '</span><select disabled>' . $opt( $map, '34' ) . '</select></label>';
        $html .= '<label><span>' . esc_html( $district_label ) . '</span><select data-cdl-district>' . $opt( array_combine( $names, $names ), $first ) . '</select></label>';
        $html .= '<label><span>' . esc_html( $hood_label ) . '</span><select data-cdl-hood>' . $opt( array_combine( (array) $districts[ $first ], (array) $districts[ $first ] ), '' ) . '</select></label>';
        $html .= '</div>';
        $html .= '<script>(function(){var data=' . wp_json_encode( $districts ) . ';var d=document.querySelector("[data-cdl-district]"),h=document.querySelector("[data-cdl-hood]");if(!d||!h)return;d.addEventListener("change",function(){h.innerHTML="";(data[d.value]||[]).forEach(function(n){var o=document.createElement("option");o.value=o.textContent=n;h.appendChild(o);});});})();</script>';
        return $html;
    }

    public static function preview_styles(): string {
        return '.cdl-addr-preview{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.cdl-addr-preview label{display:flex;flex-direction:column;gap:5px;min-width:0}.cdl-addr-preview span{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6e6e73}.cdl-addr-preview select{width:100%;min-height:40px;padding:8px 10px;border:1px solid #d2d2d7;border-radius:8px;background:#fff;color:#1d1d1f;font:inherit;font-size:13px}.cdl-addr-preview select:disabled{background:#f5f5f7;color:#1d1d1f;opacity:1}@media(max-width:520px){.cdl-addr-preview{grid-template-columns:1fr}}';
    }

    private function load_il_data( string $il_code ) {
        $il_code = str_pad(
            substr( preg_replace( '/\D+/', '', $il_code ), -2 ),
            2, '0', STR_PAD_LEFT
        );
        if ( $il_code === '' || $il_code === '00' ) {
            return null;
        }

        static $req = [];
        if ( isset( $req[ $il_code ] ) ) {
            return $req[ $il_code ];
        }

        $key    = 'codela_addr_il_' . self::DATA_VERSION . '_' . $il_code;
        $cached = get_transient( $key );
        if ( is_array( $cached ) ) {
            $req[ $il_code ] = $cached;
            return $cached;
        }

        $file    = $this->get_module_base_dir() . '/data/il/' . $il_code . '.json';
        $decoded = file_exists( $file ) ? wp_json_file_decode( $file, [ 'associative' => true ] ) : null;

        if ( ! is_array( $decoded ) ) {
            return null;
        }

        set_transient( $key, $decoded, DAY_IN_SECONDS );
        $req[ $il_code ] = $decoded;
        return $decoded;
    }

    private function load_il_map(): array {
        static $map = null;
        if ( is_array( $map ) ) {
            return $map;
        }
        $file    = $this->get_module_base_dir() . '/data/il-map.json';
        $decoded = file_exists( $file ) ? wp_json_file_decode( $file, [ 'associative' => true ] ) : null;
        $map     = is_array( $decoded ) ? $decoded : [];
        return $map;
    }

    private function normalize_tr_key( string $s ): string {
        $s = trim( $s );
        if ( $s === '' ) return '';
        $map = [
            'ç'=>'c','Ç'=>'c','ğ'=>'g','Ğ'=>'g','ı'=>'i','I'=>'i','İ'=>'i',
            'ö'=>'o','Ö'=>'o','ş'=>'s','Ş'=>'s','ü'=>'u','Ü'=>'u',
        ];
        return preg_replace( '/[^A-Z0-9]+/', '', strtoupper( strtr( $s, $map ) ) ) ?: '';
    }

    private function resolve_il_code_from_state( string $state ): string {
        $digits = preg_replace( '/\D+/', '', $state );
        if ( $digits !== '' ) {
            return str_pad( substr( $digits, -2 ), 2, '0', STR_PAD_LEFT );
        }
        $name = $this->normalize_tr_key( $state );
        if ( $name === '' ) return '';

        static $inv = null;
        if ( $inv === null ) {
            $inv = [];
            foreach ( $this->load_il_map() as $code => $il_name ) {
                $k = $this->normalize_tr_key( $il_name );
                if ( $k !== '' ) $inv[ $k ] = (string) $code;
            }
        }
        return $inv[ $name ] ?? '';
    }

    private function apply_billing_district_change( int $order_id, string $district ) {
        $district = sanitize_text_field( $district );
        if ( $order_id <= 0 || '' === $district ) {
            return new \WP_Error( 'invalid_checkout_address_district', __( 'Checkout address district action requires a valid order and district value.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'checkout_address_order_not_found', __( 'The linked order could not be found for the checkout address action.', 'codela-commerce-toolkit' ) );
        }

        $order->set_billing_city( $district );
        $order->update_meta_data( sprintf( self::ORDER_META_DISTRICT, 'billing' ), $district );
        $order->save();

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'checkout-address', 'checkout_address_district_updated', $order_id, [
                'district' => $district,
            ] );
        }

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: dynamic value. */
                    __( 'Codela Address: billing district updated to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $district
                )
            );
        }

        return true;
    }

    private function apply_shipping_district_change( int $order_id, string $district ) {
        $district = sanitize_text_field( $district );
        if ( $order_id <= 0 ) {
            return new \WP_Error( 'invalid_checkout_address_shipping_district', __( 'Checkout shipping district action requires a valid order.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'checkout_address_shipping_order_not_found', __( 'The linked order could not be found for the checkout shipping district action.', 'codela-commerce-toolkit' ) );
        }

        $order->update_meta_data( sprintf( self::ORDER_META_DISTRICT, 'shipping' ), $district );
        $order->save_meta_data();

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'checkout-address', 'checkout_address_shipping_district_updated', $order_id, [
                'district' => $district,
            ] );
        }

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: dynamic value. */
                    __( 'Codela Address: shipping district updated to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $district !== '' ? $district : __( '(empty)', 'codela-commerce-toolkit' )
                )
            );
        }

        return true;
    }

    private function apply_billing_neighborhood_change( int $order_id, string $neighborhood ) {
        $neighborhood = sanitize_text_field( $neighborhood );
        if ( $order_id <= 0 ) {
            return new \WP_Error( 'invalid_checkout_address_neighborhood', __( 'Checkout address neighborhood action requires a valid order.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'checkout_address_order_not_found', __( 'The linked order could not be found for the checkout address action.', 'codela-commerce-toolkit' ) );
        }

        $order->update_meta_data( sprintf( self::ORDER_META_NEIGHBORHOOD, 'billing' ), $neighborhood );
        $order->save_meta_data();

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'checkout-address', 'checkout_address_neighborhood_updated', $order_id, [
                'neighborhood' => $neighborhood,
            ] );
        }

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: dynamic value. */
                    __( 'Codela Address: billing neighborhood updated to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $neighborhood !== '' ? $neighborhood : __( '(empty)', 'codela-commerce-toolkit' )
                )
            );
        }

        return true;
    }

    private function apply_shipping_neighborhood_change( int $order_id, string $neighborhood ) {
        $neighborhood = sanitize_text_field( $neighborhood );
        if ( $order_id <= 0 ) {
            return new \WP_Error( 'invalid_checkout_address_shipping_neighborhood', __( 'Checkout shipping neighborhood action requires a valid order.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'checkout_address_shipping_neighborhood_order_not_found', __( 'The linked order could not be found for the checkout shipping neighborhood action.', 'codela-commerce-toolkit' ) );
        }

        $order->update_meta_data( sprintf( self::ORDER_META_NEIGHBORHOOD, 'shipping' ), $neighborhood );
        $order->save_meta_data();

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'checkout-address', 'checkout_address_shipping_neighborhood_updated', $order_id, [
                'neighborhood' => $neighborhood,
            ] );
        }

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: dynamic value. */
                    __( 'Codela Address: shipping neighborhood updated to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $neighborhood !== '' ? $neighborhood : __( '(empty)', 'codela-commerce-toolkit' )
                )
            );
        }

        return true;
    }

    public function handle_canvas_checkout_address_district_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $district      = sanitize_text_field( (string) ( $node['district'] ?? '' ) );

        if ( $order_id <= 0 || '' === $district ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Checkout address district action requires both an order payload and district value.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_billing_district_change( $order_id, $district );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            /* translators: %s: dynamic value. */
            sprintf( __( 'Billing district for order #%1$d changed to %2$s.', 'codela-commerce-toolkit' ), $order_id, $district )
        );
    }

    public function handle_canvas_checkout_address_neighborhood_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $neighborhood  = sanitize_text_field( (string) ( $node['neighborhood'] ?? '' ) );

        if ( $order_id <= 0 || '' === $neighborhood ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Checkout address neighborhood action requires both an order payload and neighborhood value.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_billing_neighborhood_change( $order_id, $neighborhood );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            /* translators: %s: dynamic value. */
            sprintf( __( 'Billing neighborhood for order #%1$d changed to %2$s.', 'codela-commerce-toolkit' ), $order_id, $neighborhood )
        );
    }

    public function handle_canvas_checkout_address_shipping_district_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $district      = sanitize_text_field( (string) ( $node['district'] ?? '' ) );

        if ( $order_id <= 0 || '' === $district ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Checkout shipping district action requires both an order payload and district value.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_shipping_district_change( $order_id, $district );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            /* translators: %s: dynamic value. */
            sprintf( __( 'Shipping district for order #%1$d changed to %2$s.', 'codela-commerce-toolkit' ), $order_id, $district )
        );
    }

    public function handle_canvas_checkout_address_shipping_neighborhood_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $neighborhood  = sanitize_text_field( (string) ( $node['neighborhood'] ?? '' ) );

        if ( $order_id <= 0 || '' === $neighborhood ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Checkout shipping neighborhood action requires both an order payload and neighborhood value.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_shipping_neighborhood_change( $order_id, $neighborhood );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            /* translators: %s: dynamic value. */
            sprintf( __( 'Shipping neighborhood for order #%1$d changed to %2$s.', 'codela-commerce-toolkit' ), $order_id, $neighborhood )
        );
    }
}
