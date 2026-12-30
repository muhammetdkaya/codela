<?php
namespace Codela\Modules\CheckoutPro;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- AJAX handlers call require_ajax_auth() for nonce verification; WC hook callbacks rely on upstream WooCommerce nonce checks; $_GET reads in template overrides are display-only params. PHPCS cannot trace through helper methods.

/**
 * Modern Checkout UI — Advanced Checkout
 * Refactored: CSS/JS moved to files, cfg() cached,
 * legacy address system cleaned up, migration separated.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'checkout-pro';
    const ADDRESSES_META_KEY   = 'codela_checkout_pro_addresses';
    const DEFAULT_INDIVIDUAL_KEY = 'codela_default_address_individual';
    const DEFAULT_COMPANY_KEY    = 'codela_default_address_company';
    const DEFAULT_SHIPPING_KEY   = 'codela_default_address_shipping';
    const MIGRATION_FLAG_KEY     = 'codela_addresses_migrated';
    const IDENTITY_PROFILE_REF_KEY = 'identity_profile_id';

    /** @var array|null Config cache */
    private $_cfg = null;

    /** @var array|null Address list cache */
    private $cached_list  = null;
    private $list_fetched = false;

    /* ─────────────────────────────────────────────────────────────
       INIT
    ───────────────────────────────────────────────────────────── */
    public function init() {
                if ( ! class_exists( 'WooCommerce' ) ) { return; }

        add_action( 'wp_enqueue_scripts',                        [ $this, 'enqueue_assets' ] );
        add_action( 'wp_enqueue_scripts',                        [ $this, 'enqueue_myaccount' ], 20 );
        add_action( 'woocommerce_before_checkout_billing_form',  [ $this, 'render_before_billing' ], 5 );
        add_action( 'woocommerce_after_checkout_billing_form',   [ $this, 'render_after_billing'  ], 5 );
        add_filter( 'body_class',                                [ $this, 'add_body_class' ] );
        add_filter( 'gettext_woocommerce',                       [ $this, 'clarify_shipping_address_toggle_label' ], 20, 3 );
        add_filter( 'woocommerce_checkout_posted_data',          [ $this, 'populate_posted_data_from_saved' ], 5, 1 );
        add_action( 'woocommerce_checkout_process',              [ $this, 'populate_from_saved' ], 1 );
        add_action( 'woocommerce_checkout_create_order',         [ $this, 'apply_saved_shipping_to_order' ], 20, 2 );
        add_action( 'woocommerce_checkout_update_user_meta',     [ $this, 'save_new_address' ], 10, 2 );

        add_action( 'wp_ajax_codela_cp_save',         [ $this, 'ajax_save'              ] );
        add_action( 'wp_ajax_codela_cp_delete',       [ $this, 'ajax_delete'            ] );
        add_action( 'wp_ajax_codela_cp_quick_label',  [ $this, 'ajax_quick_update_label'] );
        add_action( 'wp_ajax_codela_cp_list',         [ $this, 'ajax_list'              ] );
        add_action( 'wp_ajax_codela_cp_get_address',  [ $this, 'ajax_get_address'       ] );
        add_action( 'wp_ajax_codela_cp_set_default',  [ $this, 'ajax_set_default'       ] );
        add_action( 'wp_ajax_codela_cui_save_address',[ $this, 'ajax_myaccount_save'    ] );
        add_action( 'wp_ajax_codela_cui_delete_address',[ $this, 'ajax_myaccount_delete'] );
        add_action( 'wp_ajax_codela_cui_remove_identity',[ $this, 'ajax_myaccount_remove_identity'] );
        // P1.5: authorized, audited full-identity reveal for order managers, or
        // a deliberately delegated capability plus exact-order edit access.
        add_action( 'wp_ajax_codela_reveal_identity', [ $this, 'ajax_reveal_identity' ] );
        $this->register_address_ajax_fallback();

        add_filter( 'woocommerce_checkout_fields',            [ $this, 'filter_checkout_fields'        ] );
        // P1.4 (C2): WC core get_value() auto-fills custom fields from the
        // customer's user meta (raw) when rendering the classic checkout. Mask the
        // identity numbers so the raw value never reaches the DOM; the masked
        // value is resolved server-side on submit (resolve-on-mask).
        add_filter( 'woocommerce_checkout_get_value',         [ $this, 'mask_checkout_identity_value'  ], 10, 2 );
        add_filter( 'woocommerce_admin_billing_fields',       [ $this, 'move_invoice_fields_to_admin_billing' ], 100, 3 );
        add_filter( 'woocommerce_admin_shipping_fields',      [ $this, 'remove_identity_fields_from_admin_shipping' ], 999, 3 );
        // P1.5-b: masked identity + capability-gated reveal in the wp-admin order screen.
        add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'render_admin_identity_panel' ], 20 );
        add_action( 'woocommerce_checkout_process',           [ $this, 'validate_checkout_fields'      ], 20 );
        add_action( 'woocommerce_checkout_update_order_meta', [ $this, 'save_checkout_fields_to_order' ], 10, 2 );
        add_action( 'woocommerce_checkout_update_user_meta',  [ $this, 'save_checkout_fields_to_user'  ], 20, 2 );
        add_action( 'woocommerce_blocks_loaded',              [ $this, 'register_additional_checkout_fields' ], 5 );
        add_action( 'woocommerce_init',                       [ $this, 'register_additional_checkout_fields' ], 5 );
        add_action( 'init',                                   [ $this, 'register_additional_checkout_fields' ], 25 );
        if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
            $this->register_additional_checkout_fields();
        }
        add_action( 'woocommerce_store_api_checkout_update_order_meta',
                    [ $this, 'blocks_validate_and_save' ], 10, 2 );
        // The *_meta hook above passes only $order, so $request stays null and the
        // place-order detection in blocks_validate_and_save() never fires — which
        // means required/format validation was silently skipped on block checkout.
        // This hook passes ( $order, $request ), restoring server-side validation.
        $blocks_order_hook = function_exists( 'codela_blocks_checkout_update_order_hook' )
            ? codela_blocks_checkout_update_order_hook()
            : 'woocommerce_store_api_checkout_update_order_from_request';
        add_action( $blocks_order_hook, [ $this, 'blocks_validate_and_save' ], 10, 2 );

        // Order-location Additional Checkout Fields must remain available long
        // enough for blocks_validate_and_save() to seal them on the order. Woo's
        // customer persistence layer must never turn the two raw identifiers into
        // durable user meta, however. Short-circuit every public WP user-meta write
        // path, then verify/purge the exact Codela-owned keys after the deferred
        // draft PATCH path. PHP_INT_MAX keeps a later generic metadata filter from
        // accidentally restoring the write.
        add_filter( 'add_user_metadata',           [ $this, 'block_blocks_identity_customer_meta_write' ], PHP_INT_MAX, 5 );
        add_filter( 'update_user_metadata',        [ $this, 'block_blocks_identity_customer_meta_write' ], PHP_INT_MAX, 5 );
        add_filter( 'update_user_metadata_by_mid', [ $this, 'block_blocks_identity_customer_meta_update_by_mid' ], PHP_INT_MAX, 4 );
        add_filter( 'woocommerce_customer_allowed_session_meta_keys', [ $this, 'exclude_blocks_identity_customer_session_meta' ], PHP_INT_MAX, 2 );
        add_action( 'woocommerce_store_api_checkout_update_draft', [ $this, 'verify_blocks_identity_customer_meta_absent' ], PHP_INT_MAX, 1 );

        // Load checkout-pro-blocks.js (visibility, prefill, saved-address picker)
        // via the WC Blocks integration registry — reliable on block checkout,
        // unlike the wp_enqueue_scripts + is_checkout() path.
        add_action( 'woocommerce_blocks_checkout_block_registration',
                    [ $this, 'register_blocks_integration' ], 10, 1 );

        add_filter( 'woocommerce_default_address_fields', [ $this, 'reorder_address_fields'   ], 9999 );
        add_filter( 'woocommerce_checkout_fields',        [ $this, 'force_checkout_field_order'], 9999 );
        add_filter( 'woocommerce_get_country_locale',     [ $this, 'make_tr_postcode_optional' ], 20 );
        
        // Filter for Customer Type Apple Segment Buttons:
        add_filter( 'woocommerce_form_field_select',      [ $this, 'filter_customer_type_field' ], 10, 4 );

        add_filter( 'woocommerce_locate_template',             [ $this, 'maybe_override_edit_address_template' ], 20, 3 );
        // Our address book replaces WooCommerce's default addresses copy, so
        // drop the core "used on the checkout page by default" intro line.
        add_filter( 'woocommerce_my_account_my_address_description', '__return_empty_string' );
        // Show address book on /my-account/edit-address/ list page natively
        add_action( 'woocommerce_account_edit-address_endpoint', [ $this, 'render_manage_link_on_edit_address' ], 20 );

        // One-time lazy sync: if user has saved addresses but WC billing is empty, sync now
        add_action( 'woocommerce_account_content', [ $this, 'maybe_sync_wc_billing' ], 1 );
        add_action( 'codela_canvas_action_checkout_customer_type', [ $this, 'handle_canvas_checkout_customer_type_action' ], 10, 5 );
        add_action( 'codela_canvas_action_checkout_personal_tax_id', [ $this, 'handle_canvas_checkout_personal_tax_id_action' ], 10, 5 );
        add_action( 'codela_canvas_action_checkout_company_tax_profile', [ $this, 'handle_canvas_checkout_company_tax_profile_action' ], 10, 5 );

        // P0.1: one-time upgrade guard (don't auto-disable existing stores) +
        // persistent "review identity collection" admin notice.
        add_action( 'admin_init',    [ $this, 'maybe_flag_identity_review_on_upgrade' ] );
        add_action( 'admin_notices', [ $this, 'render_identity_review_notice' ] );

        \Codela\Includes\OrderPanel::register_section(
            'billing',
            static fn() => __( 'Invoice Information', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><line x1="8" y1="8" x2="16" y2="8"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="16" x2="12" y2="16"/></svg>',
            15,
            [ $this, 'render_order_billing_section' ],
            false
        );
    }

    /**
     * Keep the native option understandable when the saved-address picker is
     * unavailable (guests or customers without a saved address).
     */
    public function clarify_shipping_address_toggle_label( $translated, $text, $domain ): string {
        if (
            'Ship to a different address?' !== $text
            || ! function_exists( 'is_checkout' )
            || ! is_checkout()
        ) {
            return (string) $translated;
        }

        return __( 'My delivery address is different from my billing address.', 'codela-commerce-toolkit' );
    }

    /**
     * The saved-address selector owns the delivery choice for signed-in
     * customers. In that flow a separate shipping address remains available
     * even when the native WooCommerce checkbox is disabled by the store
     * setting; the selected address is applied through our checkout hooks.
     *
     * Guests and customers without a saved delivery address continue to follow
     * WooCommerce's native shipping-destination setting.
     */
    private function allows_different_shipping_address(): bool {
        if ( is_user_logged_in() ) {
            $uid = $this->get_current_uid();
            foreach ( $this->get_addresses( $uid ) as $entry ) {
                if ( $this->address_supports_usage( $entry, 'shipping' ) ) {
                    return true;
                }
            }
        }

        if ( function_exists( 'wc_ship_to_billing_address_only' ) ) {
            return ! wc_ship_to_billing_address_only();
        }

        return 'billing_only' !== get_option( 'woocommerce_ship_to_destination', 'shipping' );
    }

    /**
     * Keep the enhanced delivery selector out of carts that do not require an
     * address (for example virtual-only orders). WooCommerce remains the source
     * of truth; the client re-checks local-pickup selections after each refresh.
     */
    private function checkout_needs_shipping_address(): bool {
        if ( ! $this->allows_different_shipping_address() ) {
            return false;
        }
        if ( function_exists( 'WC' ) && WC() && WC()->cart ) {
            /*
             * WC_Cart::needs_shipping() also returns false when no shipping
             * method is currently registered. That is too early a decision for
             * the address picker: a physical item still needs a destination so
             * rate providers can discover the available methods.
             */
            if ( method_exists( WC()->cart, 'get_cart_contents' ) ) {
                $contents = WC()->cart->get_cart_contents();
                if ( is_array( $contents ) && ! empty( $contents ) ) {
                    foreach ( $contents as $item ) {
                        $product = is_array( $item ) ? ( $item['data'] ?? null ) : null;
                        if ( is_object( $product ) && method_exists( $product, 'needs_shipping' ) && $product->needs_shipping() ) {
                            return true;
                        }
                    }
                    return false;
                }
            }
            if ( method_exists( WC()->cart, 'needs_shipping' ) ) {
                return (bool) WC()->cart->needs_shipping();
            }
            if ( method_exists( WC()->cart, 'needs_shipping_address' ) ) {
                return (bool) WC()->cart->needs_shipping_address();
            }
        }
        return true;
    }

    private function register_address_ajax_fallback(): void {
        if ( has_action( 'wp_ajax_codela_address_get_districts' ) && has_action( 'wp_ajax_codela_address_get_neighborhoods' ) ) {
            return;
        }

        $address_class = '\\Codela\\Modules\\Address\\Module';
        if ( ! class_exists( $address_class, false ) ) {
            $address_file = dirname( __DIR__ ) . '/address/class-module.php';
            if ( file_exists( $address_file ) ) {
                require_once $address_file;
            }
        }

        if ( ! class_exists( $address_class, false ) ) {
            return;
        }

        $address_module = new $address_class( $this->loader );

        if ( ! has_action( 'wp_ajax_codela_address_get_districts' ) ) {
            add_action( 'wp_ajax_codela_address_get_districts', [ $address_module, 'ajax_get_districts' ] );
            add_action( 'wp_ajax_nopriv_codela_address_get_districts', [ $address_module, 'ajax_get_districts' ] );
        }

        if ( ! has_action( 'wp_ajax_codela_address_get_neighborhoods' ) ) {
            add_action( 'wp_ajax_codela_address_get_neighborhoods', [ $address_module, 'ajax_get_neighborhoods' ] );
            add_action( 'wp_ajax_nopriv_codela_address_get_neighborhoods', [ $address_module, 'ajax_get_neighborhoods' ] );
        }
    }

    /* ─────────────────────────────────────────────────────────────
       CONFIG (cached)
    ───────────────────────────────────────────────────────────── */
    private function cfg() : array {
        if ( $this->_cfg !== null ) { return $this->_cfg; }

        $raw = codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) );
        $raw_settings = is_array( $raw ) ? $raw : [];
        $schema = function_exists( 'codela_get_checkout_schema' ) ? codela_get_checkout_schema() : [];

        $default_labels = [
            'label_individual'     => (string) ( $schema['type_individual_label'] ?? __( 'Individual', 'codela-commerce-toolkit' ) ),
            'label_corporate'      => (string) ( $schema['type_company_label'] ?? __( 'Company', 'codela-commerce-toolkit' ) ),
            'label_customer_type'  => (string) ( $schema['labels']['customer_type'] ?? __( 'Customer Type', 'codela-commerce-toolkit' ) ),
            'label_tckn'           => (string) ( $schema['labels']['personal_id'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ),
            'label_vkn'            => (string) ( $schema['labels']['business_id'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) ),
            'label_tax_office'     => (string) ( $schema['labels']['tax_office'] ?? __( 'Tax Authority', 'codela-commerce-toolkit' ) ),
            'label_company'        => (string) ( $schema['labels']['company_name'] ?? __( 'Company Name', 'codela-commerce-toolkit' ) ),
        ];

        $this->_cfg = array_merge( [
            'enabled'                => 1,
            'card_type_selector'     => 1,
            'animate_sections'       => 1,
            'max_saved_addresses'    => 5,
            'label_saved_address'    => __( 'Saved Billing Addresses', 'codela-commerce-toolkit' ),
            'label_new_address'      => __( 'Add New Address', 'codela-commerce-toolkit' ),
            'billing_fields_enabled' => 1,
            'billing_required'       => 1,
            'billing_show_personal_id'     => 0,
            'billing_show_business_id'     => 1,
            'billing_show_tax_office'      => 1,
            'billing_show_company_name'    => 1,
            'billing_required_personal_id'  => 0,
            'billing_required_business_id'  => 1,
            'billing_required_tax_office'   => 1,
            'billing_required_company_name' => 1,
            'personal_id_validation_mode'    => 'strict',
            'personal_id_capture_purpose'    => '',
        ], $default_labels, $raw_settings );

        // Customer-facing field names come from the active region schema and the
        // translation catalogue. They are not merchant-owned settings: exposing
        // editable inputs for values that are overwritten here was misleading.
        foreach ( $default_labels as $label_key => $label ) {
            $this->_cfg[ $label_key ] = (string) $label;
        }
        $this->_cfg['label_saved_address'] = __( 'Saved Billing Addresses', 'codela-commerce-toolkit' );
        $this->_cfg['label_new_address']   = __( 'Add New Address', 'codela-commerce-toolkit' );
        $this->_cfg['card_type_selector']  = 1;
        $this->_cfg['animate_sections']    = 1;
        $this->_cfg['max_saved_addresses'] = max( 1, min( 10, absint( $this->_cfg['max_saved_addresses'] ?? 5 ) ) );

        // Checkout invoice fields remain active regardless of older stored flags.
        $this->_cfg['billing_fields_enabled'] = 1;

        $legacy_required = ! empty( $this->_cfg['billing_required'] ) ? 1 : 0;
        foreach ( $this->invoice_required_field_map() as $required_field ) {
            $visible_key = $required_field['visible_setting'];
            if ( ! array_key_exists( $visible_key, $raw_settings ) ) {
                $this->_cfg[ $visible_key ] = ! empty( $schema[ $required_field['visible_schema'] ] ) ? 1 : 0;
            }

            $required_key = $required_field['setting'];
            if ( ! array_key_exists( $required_key, $raw_settings ) ) {
                $this->_cfg[ $required_key ] = ( $legacy_required && ! empty( $schema[ $required_field['schema'] ] ) ) ? 1 : 0;
            }
            if ( empty( $this->_cfg[ $visible_key ] ) ) {
                $this->_cfg[ $required_key ] = 0;
            }
        }

        $validation_mode = sanitize_key( (string) ( $this->_cfg['personal_id_validation_mode'] ?? 'strict' ) );
        $this->_cfg['personal_id_validation_mode'] = in_array( $validation_mode, [ 'strict', 'format_only' ], true )
            ? $validation_mode
            : 'strict';

        $capture_purpose = sanitize_key( (string) ( $this->_cfg['personal_id_capture_purpose'] ?? '' ) );
        $this->_cfg['personal_id_capture_purpose'] = array_key_exists( $capture_purpose, $this->personal_id_capture_purposes() )
            ? $capture_purpose
            : '';
        if ( '' === $this->_cfg['personal_id_capture_purpose'] ) {
            // Runtime enforcement, not only a save-time guard: an older or
            // externally modified setting can never keep collecting a personal
            // identifier after its allow-listed purpose becomes empty/invalid.
            $this->_cfg['billing_show_personal_id']     = 0;
            $this->_cfg['billing_required_personal_id'] = 0;
        }
        if ( ! function_exists( 'codela_identity_production_writes_ready' ) || ! codela_identity_production_writes_ready() ) {
            // Never render a collection field that cannot be persisted through
            // the encrypted production-write path. The saved policy remains in
            // the raw option so the admin screen can explain what must be fixed.
            $this->_cfg['billing_show_personal_id']     = 0;
            $this->_cfg['billing_required_personal_id'] = 0;
            $this->_cfg['billing_show_business_id']     = 0;
            $this->_cfg['billing_required_business_id'] = 0;
        }

        $this->_cfg['billing_required'] = $this->invoice_any_field_required( $this->_cfg, $schema ) ? 1 : 0;

        return $this->_cfg;
    }

    /**
     * Allowlist of lawful purposes for collecting a personal identity number.
     *
     * A non-empty purpose is required before the personal-ID field can be
     * enabled (P0.1). The empty string is intentionally NOT a member: it means
     * "no purpose selected" and blocks activation.
     *
     * @return array<string,string> purpose_key => human label
     */
    public function personal_id_capture_purposes() : array {
        return function_exists( 'codela_personal_id_capture_purposes' )
            ? codela_personal_id_capture_purposes()
            : [];
    }

    private function invoice_required_field_map() : array {
        return [
            'personal_id' => [
                'visible_setting' => 'billing_show_personal_id',
                'visible_schema'  => 'show_personal_id',
                'supports_schema' => 'supports_personal_id',
                'setting'         => 'billing_required_personal_id',
                'schema'          => 'require_personal_id',
                'group'           => 'individual',
                'field'           => 'personal_id',
            ],
            'business_id' => [
                'visible_setting' => 'billing_show_business_id',
                'visible_schema'  => 'show_business_id',
                'supports_schema' => 'supports_business_id',
                'setting'         => 'billing_required_business_id',
                'schema'          => 'require_business_id',
                'group'           => 'company',
                'field'           => 'business_id',
            ],
            'tax_office' => [
                'visible_setting' => 'billing_show_tax_office',
                'visible_schema'  => 'show_tax_office',
                'supports_schema' => 'supports_tax_office',
                'setting'         => 'billing_required_tax_office',
                'schema'          => 'require_tax_office',
                'group'           => 'company',
                'field'           => 'tax_office',
            ],
            'company_name' => [
                'visible_setting' => 'billing_show_company_name',
                'visible_schema'  => 'show_company_name',
                'supports_schema' => 'supports_company_name',
                'setting'         => 'billing_required_company_name',
                'schema'          => 'require_company_name',
                'group'           => 'company',
                'field'           => 'company_name',
            ],
        ];
    }

    /**
     * Return the merchant's persisted collection policy without applying the
     * live vault-health gate from cfg(). The distinction matters during an
     * outage: checkout must pause collection, but a transient health failure
     * must not rewrite an approved policy when an unrelated setting is saved.
     *
     * @param array|null $raw_settings Decoded option, or null to load it.
     * @return array<string,array{show:int,required:int}>
     */
    private function raw_identity_collection_policy( ?array $raw_settings = null ) : array {
        if ( null === $raw_settings ) {
            $decoded      = codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) );
            $raw_settings = is_array( $decoded ) ? $decoded : [];
        }

        $schema          = function_exists( 'codela_get_checkout_schema' ) ? codela_get_checkout_schema() : [];
        $legacy_required = array_key_exists( 'billing_required', $raw_settings )
            ? ! empty( $raw_settings['billing_required'] )
            : true;
        $policy          = [];

        foreach ( [ 'personal_id', 'business_id' ] as $field ) {
            $map          = $this->invoice_required_field_map()[ $field ];
            $show_key     = $map['visible_setting'];
            $required_key = $map['setting'];
            $shown        = array_key_exists( $show_key, $raw_settings )
                ? ! empty( $raw_settings[ $show_key ] )
                : ! empty( $schema[ $map['visible_schema'] ] );
            $required     = array_key_exists( $required_key, $raw_settings )
                ? ! empty( $raw_settings[ $required_key ] )
                : ( $legacy_required && ! empty( $schema[ $map['schema'] ] ) );

            $policy[ $field ] = [
                'show'     => $shown ? 1 : 0,
                'required' => ( $shown && $required ) ? 1 : 0,
            ];
        }

        return $policy;
    }

    /**
     * Preserve stored intent while encrypted writes are unavailable. Only an
     * explicit click on Off may change an existing policy during the outage;
     * forged/non-off activation attempts are rejected and reported.
     *
     * @return array{0:array,1:array,2:bool}
     */
    private function preserve_identity_intent_during_storage_outage( array $visible, array $required, array $raw_policy, array $changed ) : array {
        $storage_missing = false;
        $map             = [
            'personal_id' => [ 'billing_show_personal_id', 'billing_required_personal_id' ],
            'business_id' => [ 'billing_show_business_id', 'billing_required_business_id' ],
        ];

        foreach ( $map as $field => [ $show_key, $required_key ] ) {
            $was_changed = ! empty( $changed[ $show_key ] );
            if ( $was_changed && empty( $visible[ $show_key ] ) ) {
                // Off remains available while paused so the merchant can revoke
                // collection immediately even though activation is unavailable.
                $required[ $required_key ] = 0;
                continue;
            }

            if ( $was_changed && ! empty( $visible[ $show_key ] ) ) {
                $storage_missing = true;
            }
            $visible[ $show_key ]       = ! empty( $raw_policy[ $field ]['show'] ) ? 1 : 0;
            $required[ $required_key ]  = ! empty( $raw_policy[ $field ]['required'] ) ? 1 : 0;
        }

        return [ $visible, $required, $storage_missing ];
    }

    /**
     * A configured Required identity field may not silently become optional
     * merely because its encrypted storage is temporarily unavailable.
     */
    private function required_identity_storage_unavailable( string $type ) : bool {
        $field  = 'company' === $type ? 'business_id' : 'personal_id';
        $policy = $this->raw_identity_collection_policy();
        if ( empty( $policy[ $field ]['show'] ) || empty( $policy[ $field ]['required'] ) ) {
            return false;
        }

        if ( 'personal_id' === $field ) {
            $decoded = codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) );
            $purpose = sanitize_key( (string) ( is_array( $decoded ) ? ( $decoded['personal_id_capture_purpose'] ?? '' ) : '' ) );
            if ( ! array_key_exists( $purpose, $this->personal_id_capture_purposes() ) ) {
                return false;
            }
        }

        return ! function_exists( 'codela_identity_production_writes_ready' )
            || ! codela_identity_production_writes_ready();
    }

    private function invoice_field_visible( array $settings, string $field, array $schema ) : bool {
        $map = $this->invoice_required_field_map();
        if ( ! isset( $map[ $field ] ) ) {
            return false;
        }

        // Capability gate: does the region support collecting this field at all?
        // supports_* is decoupled from the default-show value so a field that is
        // OFF by default (e.g. personal_id) can still be enabled by the merchant.
        // Falls back to the legacy default-show key when no supports_* flag is
        // present in the schema (keeps older schema shapes working).
        $supports_key = (string) ( $map[ $field ]['supports_schema'] ?? '' );
        $default_key  = $map[ $field ]['visible_schema'];
        if ( '' !== $supports_key && array_key_exists( $supports_key, $schema ) ) {
            if ( empty( $schema[ $supports_key ] ) ) {
                return false;
            }
        } elseif ( empty( $schema[ $default_key ] ) ) {
            return false;
        }

        $setting_key = $map[ $field ]['visible_setting'];
        if ( array_key_exists( $setting_key, $settings ) ) {
            return ! empty( $settings[ $setting_key ] );
        }

        // No saved merchant setting -> fall back to the region default-show value
        // (0 for personal_id, so a fresh install never collects it silently).
        return ! empty( $schema[ $default_key ] );
    }

    private function invoice_field_required( array $settings, string $field, array $schema ) : bool {
        $map = $this->invoice_required_field_map();
        if ( ! isset( $map[ $field ] ) ) {
            return false;
        }

        if ( ! $this->invoice_field_visible( $settings, $field, $schema ) ) {
            return false;
        }

        $setting_key = $map[ $field ]['setting'];
        if ( array_key_exists( $setting_key, $settings ) ) {
            return ! empty( $settings[ $setting_key ] );
        }

        return ! empty( $schema[ $map[ $field ]['schema'] ] ) && ! empty( $settings['billing_required'] );
    }

    private function invoice_any_field_required( array $settings, array $schema ) : bool {
        foreach ( array_keys( $this->invoice_required_field_map() ) as $field ) {
            if ( $this->invoice_field_required( $settings, $field, $schema ) ) {
                return true;
            }
        }

        return false;
    }

    private function apply_invoice_required_settings_to_schema( array $schema, array $settings ) : array {
        foreach ( $this->invoice_required_field_map() as $field => $required_field ) {
            $visible = $this->invoice_field_visible( $settings, $field, $schema );
            $required = $this->invoice_field_required( $settings, $field, $schema );
            $schema[ $required_field['visible_schema'] ] = $visible;
            $schema[ $required_field['schema'] ] = $required;

            $group = $required_field['group'];
            $schema_field = $required_field['field'];
            if ( isset( $schema['fields'][ $group ][ $schema_field ] ) && is_array( $schema['fields'][ $group ][ $schema_field ] ) ) {
                $schema['fields'][ $group ][ $schema_field ]['visible'] = $visible;
                $schema['fields'][ $group ][ $schema_field ]['required'] = $required;
            }
        }

        $schema['show_tckn']    = ! empty( $schema['show_personal_id'] );
        $schema['require_tckn'] = ! empty( $schema['require_personal_id'] );
        $schema['show_vkn']     = ! empty( $schema['show_business_id'] );
        $schema['require_vkn']  = ! empty( $schema['require_business_id'] );

        return $schema;
    }

    private function checkout_schema( ?array $settings = null ) : array {
        $settings = $settings ?? $this->cfg();
        $schema = function_exists( 'codela_get_checkout_schema' ) ? codela_get_checkout_schema() : [];
        $schema = $this->apply_invoice_required_settings_to_schema( $schema, $settings );
        if ( 'TR' === $this->get_checkout_region() && 'strict' === ( $settings['personal_id_validation_mode'] ?? 'strict' ) ) {
            $schema['messages']['personal_id_invalid'] = __( 'TCKN must be 11 digits and pass the validity check.', 'codela-commerce-toolkit' );
            $schema['messages']['tckn_invalid'] = $schema['messages']['personal_id_invalid'];
        }
        return $schema;
    }

    /* ─────────────────────────────────────────────────────────────
       SETTINGS SAVE
    ───────────────────────────────────────────────────────────── */
    /** Only what is given changes. Returns what could not be kept: 'purpose_required', 'storage_required' or ''. */
    private function take( array $in ): string {
        $decoded_option = codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) );
        $raw_settings   = is_array( $decoded_option ) ? $decoded_option : [];
        $raw_policy     = $this->raw_identity_collection_policy( $raw_settings );
        $current = $this->cfg();
        $invoice_visible_values = [];
        $invoice_required_values = [];
        foreach ( $this->invoice_required_field_map() as $field => $required_field ) {
            $visible_key = $required_field['visible_setting'];
            $current_visible = isset( $raw_policy[ $field ] )
                ? ! empty( $raw_policy[ $field ]['show'] )
                : ! empty( $current[ $visible_key ] );
            $invoice_visible_values[ $visible_key ] = array_key_exists( $visible_key, $in )
                ? ( ! empty( $in[ $visible_key ] ) ? 1 : 0 )
                : ( $current_visible ? 1 : 0 );

            $required_key = $required_field['setting'];
            $current_required = isset( $raw_policy[ $field ] )
                ? ! empty( $raw_policy[ $field ]['required'] )
                : ! empty( $current[ $required_key ] );
            $invoice_required_values[ $required_key ] = array_key_exists( $required_key, $in )
                ? ( ! empty( $in[ $required_key ] ) ? 1 : 0 )
                : ( $current_required ? 1 : 0 );
            if ( empty( $invoice_visible_values[ $visible_key ] ) ) {
                $invoice_required_values[ $required_key ] = 0;
            }
        }
        $personal_id_validation_mode = sanitize_key( (string) ( $in['personal_id_validation_mode'] ?? ( $current['personal_id_validation_mode'] ?? 'strict' ) ) );
        if ( ! in_array( $personal_id_validation_mode, [ 'strict', 'format_only' ], true ) ) {
            $personal_id_validation_mode = 'strict';
        }

        // Personal identity capture purpose (P0.1). The personal-ID field cannot
        // be enabled without a lawful purpose selected. If the merchant tries to
        // show the field with no purpose, activation is refused: the field is
        // forced back off and an admin error is surfaced. "Just turn on the
        // field" is intentionally not sufficient.
        $capture_purposes            = $this->personal_id_capture_purposes();
        $personal_id_capture_purpose = sanitize_key( (string) ( $in['personal_id_capture_purpose'] ?? ( $current['personal_id_capture_purpose'] ?? '' ) ) );
        if ( ! array_key_exists( $personal_id_capture_purpose, $capture_purposes ) ) {
            $personal_id_capture_purpose = '';
        }
        // Enabling collection before encrypted production writes are healthy
        // would defer the failure to a customer's checkout. Reject that state at
        // configuration time as well as at the order-write chokepoint.
        $identity_storage_missing     = false;
        $identity_writes_ready        = function_exists( 'codela_identity_production_writes_ready' )
            && codela_identity_production_writes_ready();
        if ( ! $identity_writes_ready ) {
            $intent_changed = [
                'billing_show_personal_id' => ! empty( $in['billing_show_personal_id_intent_changed'] ),
                'billing_show_business_id' => ! empty( $in['billing_show_business_id_intent_changed'] ),
            ];
            [ $invoice_visible_values, $invoice_required_values, $identity_storage_missing ] =
                $this->preserve_identity_intent_during_storage_outage(
                    $invoice_visible_values,
                    $invoice_required_values,
                    $raw_policy,
                    $intent_changed
                );
        }

        $personal_id_purpose_missing = false;
        if ( ! empty( $invoice_visible_values['billing_show_personal_id'] ) && '' === $personal_id_capture_purpose ) {
            $invoice_visible_values['billing_show_personal_id']      = 0;
            $invoice_required_values['billing_required_personal_id'] = 0;
            $personal_id_purpose_missing                             = true;
        }

        $invoice_any_required = in_array( 1, $invoice_required_values, true ) ? 1 : 0;
        $s = [
            'enabled'                => 1,
            'settings_schema_version'=> 2,
            'max_saved_addresses'    => max( 1, min( 10, absint( $in['max_saved_addresses'] ?? ( $current['max_saved_addresses'] ?? 5 ) ) ) ),
            'billing_fields_enabled' => 1,
            'billing_required'       => $invoice_any_required,
            'billing_show_personal_id'     => $invoice_visible_values['billing_show_personal_id'],
            'billing_show_business_id'     => $invoice_visible_values['billing_show_business_id'],
            'billing_show_tax_office'      => $invoice_visible_values['billing_show_tax_office'],
            'billing_show_company_name'    => $invoice_visible_values['billing_show_company_name'],
            'billing_required_personal_id'  => $invoice_required_values['billing_required_personal_id'],
            'billing_required_business_id'  => $invoice_required_values['billing_required_business_id'],
            'billing_required_tax_office'   => $invoice_required_values['billing_required_tax_office'],
            'billing_required_company_name' => $invoice_required_values['billing_required_company_name'],
            'personal_id_validation_mode'    => $personal_id_validation_mode,
            'personal_id_capture_purpose'    => $personal_id_capture_purpose,
        ];
        update_option( 'codela_checkout_pro_settings', 'b64:' . base64_encode( maybe_serialize( $s + $raw_settings ) ), false );
        $this->_cfg = null; // Reset cache

        return $personal_id_purpose_missing ? 'purpose_required' : ( $identity_storage_missing ? 'storage_required' : '' );
    }

    public function identity_fields(): array {
        $s = $this->cfg();
        return [
            'personal_id_capture_purpose' => $s['personal_id_capture_purpose'],
            'personal_id_validation_mode' => $s['personal_id_validation_mode'],
            'personal_id' => empty( $s['billing_show_personal_id'] ) ? 'no' : ( empty( $s['billing_required_personal_id'] ) ? 'ask' : 'must' ),
        ];
    }

    public function change_identity( array $answers ): bool {
        if ( ! current_user_can( 'manage_options' ) || array_diff_key( $answers, $this->identity_fields() ) ) { return false; }
        $values = $answers + $this->identity_fields();
        if ( ! in_array( $values['personal_id'], [ 'no', 'ask', 'must' ], true )
            || ! in_array( $values['personal_id_validation_mode'], [ 'strict', 'format_only' ], true )
            || ( '' !== $values['personal_id_capture_purpose'] || 'no' !== $values['personal_id'] )
                && ! isset( $this->personal_id_capture_purposes()[ $values['personal_id_capture_purpose'] ] ) ) { return false; }
        $values['billing_show_personal_id'] = (int) ( 'no' !== $values['personal_id'] );
        $values['billing_required_personal_id'] = (int) ( 'must' === $values['personal_id'] );
        $values['billing_show_personal_id_intent_changed'] = 1;
        return '' === $this->take( $values );
    }

    /** The invoice questions of the checkout, each as one answer. */
    private const PANEL_ASKS = [ 'company_name', 'business_id', 'tax_office' ];

    public function panel_values(): array {
        $s = $this->cfg();
        $values = [ 'max_saved_addresses' => (int) $s['max_saved_addresses'] ];
        foreach ( self::PANEL_ASKS as $field ) {
            $values[ $field ] = empty( $s[ 'billing_show_' . $field ] ) ? 'no' : ( empty( $s[ 'billing_required_' . $field ] ) ? 'ask' : 'must' );
        }
        return $values;
    }

    public function panel_change( array $answers ): string {
        $in = array_intersect_key( $answers, [ 'max_saved_addresses' => 0 ] );
        foreach ( array_intersect( self::PANEL_ASKS, array_keys( $answers ) ) as $field ) {
            $in[ 'billing_show_' . $field ]     = 'no' === $answers[ $field ] ? 0 : 1;
            $in[ 'billing_required_' . $field ] = 'must' === $answers[ $field ] ? 1 : 0;
        }
        if ( isset( $answers['business_id'] ) && $answers['business_id'] !== $this->panel_values()['business_id'] ) {
            $in['billing_show_business_id_intent_changed'] = 1;
        }
        return '' === $this->take( $in ) ? '' : 'secure';
    }

    /** On means on here: there is no second switch. */
    public function paused(): bool {
        return false;
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- take() sanitizes every field it uses.
        $notice = $this->take( wp_unslash( $_POST ) );

        // Saving these settings is a deliberate review of identity collection, so
        // the persistent review notice (P0.1) is resolved.
        delete_option( 'codela_identity_review_required' );
        if ( '' !== $notice ) {
            set_transient( 'codela_cp_identity_notice_' . get_current_user_id(), $notice, 60 );
        }

        $this->redirect_back( 'codela-checkout-pro' );
    }

    /**
     * One-time upgrade guard for personal identity collection (P0.1).
     *
     * Older versions defaulted personal-ID collection ON. This release flips the
     * fresh-install default to OFF. To avoid silently disabling a field an
     * existing store actively relies on, we:
     *  - detect an existing store (one that has saved Advanced Checkout settings),
     *  - pin personal-ID visibility ON if it was never explicitly configured,
     *  - and, when identity is collected with no lawful purpose recorded, raise a
     *    persistent review notice instead of changing behaviour.
     * Fresh installs (no saved settings) simply keep the new OFF default.
     */
    public function maybe_flag_identity_review_on_upgrade() : void {
        if ( get_option( 'codela_identity_p0_applied' ) ) {
            return;
        }

        $saved             = codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) );
        $is_existing_store = ! empty( $saved );

        if ( $is_existing_store ) {
            $changed = false;

            // Pin the old default (ON) only when the store never set it explicitly,
            // so this upgrade never auto-disables an active field.
            if ( ! array_key_exists( 'billing_show_personal_id', $saved ) ) {
                $saved['billing_show_personal_id'] = 1;
                $changed = true;
            }
            if ( ! array_key_exists( 'billing_required_personal_id', $saved ) ) {
                $saved['billing_required_personal_id'] = 0;
                $changed = true;
            }
            if ( $changed ) {
                update_option( 'codela_checkout_pro_settings', codela_b64_serialize( $saved ), false );
                $this->_cfg = null;
            }

            $purpose              = sanitize_key( (string) ( $saved['personal_id_capture_purpose'] ?? '' ) );
            $collects_personal_id = ! empty( $saved['billing_show_personal_id'] );
            if ( $collects_personal_id && '' === $purpose ) {
                update_option( 'codela_identity_review_required', 1, false );
            }
        }

        update_option( 'codela_identity_p0_applied', 1, false );
    }

    /**
     * Persistent "review identity collection" admin notice (P0.1) plus the
     * one-time errors surfaced after a refused activation.
     *
     * The review notice is intentionally NOT dismissible: it clears only when the
     * merchant saves the Advanced Checkout settings (see handle_save_settings), i.e.
     * once they have actually reviewed the purpose / field configuration.
     */
    public function render_identity_review_notice() : void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $notice_key    = 'codela_cp_identity_notice_' . get_current_user_id();
        $notice_status = (string) get_transient( $notice_key );
        if ( in_array( $notice_status, [ 'purpose_required', 'storage_required' ], true ) ) {
            delete_transient( $notice_key );
        }

        if ( 'purpose_required' === $notice_status ) {
            echo '<div class="notice notice-error"><p><strong>'
                . esc_html__( 'Codela Advanced Checkout', 'codela-commerce-toolkit' ) . ':</strong> '
                . esc_html__( 'The personal identity field was not enabled because no collection purpose was selected. Choose a purpose first, then enable the field.', 'codela-commerce-toolkit' )
                . '</p></div>';
        } elseif ( 'storage_required' === $notice_status ) {
            $security_url = admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=security#cdl-identity-protection' );
            echo '<div class="notice notice-error"><p><strong>'
                . esc_html__( 'Codela Advanced Checkout', 'codela-commerce-toolkit' ) . ':</strong> '
                . esc_html__( 'Identity-number collection was not enabled because encrypted identity storage is not ready. Complete the one-time setup in Data Security, then enable the field.', 'codela-commerce-toolkit' )
                . ' <a href="' . esc_url( $security_url ) . '">'
                . esc_html__( 'Open Data Security', 'codela-commerce-toolkit' )
                . '</a></p></div>';
        }

        if ( ! get_option( 'codela_identity_review_required' ) ) {
            return;
        }

        $settings_url = admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=checkout-pro' );
        echo '<div class="notice notice-warning"><p><strong>'
            . esc_html__( 'Codela Commerce Toolkit — action needed', 'codela-commerce-toolkit' ) . '</strong><br>'
            . esc_html__( 'This store collects a personal identity number (TCKN / national ID / personal tax ID) at checkout. Data-minimization rules now require you to confirm a lawful purpose for collecting it, or turn the field off if it is not needed.', 'codela-commerce-toolkit' )
            . ' <a href="' . esc_url( $settings_url ) . '">'
            . esc_html__( 'Review Advanced Checkout identity settings', 'codela-commerce-toolkit' )
            . '</a></p></div>';
    }

    /* ─────────────────────────────────────────────────────────────
       ADDRESS READING (cached)
    ───────────────────────────────────────────────────────────── */
    public function get_addresses( int $uid ) : array {
        if ( $this->list_fetched ) return $this->cached_list ?? [];
        $this->list_fetched = true;

        $ab = self::ab_get_addresses( $uid );

        if ( empty( $ab ) ) {
            // Auto-create address from WC billing meta
            $addr = [];
            foreach ( ['first_name','last_name','company','address_1','address_2','city','state','postcode','country','phone','email'] as $f ) {
                $addr[$f] = (string) get_user_meta( $uid, 'billing_' . $f, true );
            }
            $addr['neighborhood'] = (string) get_user_meta( $uid, 'billing_neighborhood', true );
            $addr['district']     = (string) get_user_meta( $uid, 'billing_district', true );

            if ( ! empty( array_filter( $addr ) ) ) {
                $stored_type = sanitize_key( (string) get_user_meta( $uid, 'codela_customer_type', true ) );
                $type  = in_array( $stored_type, [ 'company', 'corporate', 'kurumsal', 'business', 'kurum' ], true )
                    ? 'company'
                    : 'individual';
                $stored_company_name = (string) get_user_meta( $uid, 'codela_company_name', true );
                if ( '' === trim( $stored_company_name ) ) {
                    $stored_company_name = (string) ( $addr['company'] ?? '' );
                }
                $resolved_identity = $this->resolve_identity_profile_value(
                    $uid,
                    $type,
                    (string) ( $addr['country'] ?? '' ),
                    'saved_address_read'
                );
                $out   = [[
                    'id'     => 'wc_billing',
                    'type'   => $type,
                    'label'  => __( 'My Saved Billing Address', 'codela-commerce-toolkit' ),
                    'created_at' => 0,
                    'usage'  => [ 'billing', 'shipping' ],
                    'is_default_shipping' => true,
                    self::IDENTITY_PROFILE_REF_KEY => (string) $resolved_identity['profile_id'],
                    'data'   => $addr,
                    'invoice' => [
                        'customer_type' => $stored_type,
                        'personal_id'  => 'individual' === $type ? (string) $resolved_identity['value'] : '',
                        'business_id'  => 'company' === $type ? (string) $resolved_identity['value'] : '',
                        'tax_office'   => (string) get_user_meta( $uid, 'codela_tax_office', true ),
                        'company_name' => $stored_company_name,
                    ],
                ]];
                $out[0] = $this->add_saved_address_validation( $out[0] );
                $this->cached_list = $out;
                return $out;
            }

            $this->cached_list = [];
            return [];
        }

        $out = [];
        foreach ( $ab as $a ) {
            $fields = is_array( $a['fields'] ?? null ) ? $a['fields'] : [];
            $data   = [];
            foreach ( ['first_name','last_name','company','address_1','address_2','city','state','postcode','country','phone','email','neighborhood','district'] as $k ) {
                $bk = 'billing_' . $k;
                if ( array_key_exists( $bk, $fields ) ) { $data[$k] = (string) $fields[$bk]; }
            }
            if ( empty( $data['city'] ) && ! empty( $data['district'] ) ) {
                $data['city'] = $data['district'];
            }
            if ( empty( $data['district'] ) && ! empty( $data['city'] ) ) {
                $data['district'] = $data['city'];
            }
            $address_type = ( (string) ( $a['type'] ?? 'individual' ) === 'company' ) ? 'company' : 'individual';
            $address_usage = self::normalize_address_usage( $a['usage'] ?? [ 'billing', 'shipping' ] );
            $resolved_identity = in_array( 'billing', $address_usage, true )
                ? $this->resolve_saved_address_identity(
                    $uid,
                    $a,
                    $address_type,
                    (string) ( $data['country'] ?? '' ),
                    'saved_address_read'
                )
                : [ 'value' => '', 'profile_id' => '', 'canonical' => false, 'error' => false ];
            $inv = [
                'customer_type' => (string) ( $fields['codela_customer_type'] ?? '' ),
                'personal_id'   => 'individual' === $address_type ? (string) $resolved_identity['value'] : '',
                'business_id'   => 'company' === $address_type ? (string) $resolved_identity['value'] : '',
                'tax_office'    => (string) ( $fields['codela_tax_office'] ?? '' ),
                'company_name'  => (string) ( $fields['codela_company_name'] ?? '' ),
            ];
            $entry = [
                'id'         => (string) ( $a['id']    ?? '' ),
                'type'       => $address_type,
                'label'      => (string) ( $a['label'] ?? '' ),
                'created_at' => 0,
                'usage'      => $address_usage,
                'is_default_shipping' => ! empty( $a['is_default_shipping'] ),
                self::IDENTITY_PROFILE_REF_KEY => (string) $resolved_identity['profile_id'],
                'data'       => $data,
                'invoice'    => $inv,
            ];
            $out[] = $this->add_saved_address_validation( $entry );
        }

        // Update default address flags
        foreach ( $out as $a ) {
            $atype = $a['type'] ?? 'individual';
            foreach ( $ab as $orig ) {
                if ( ( $orig['id'] ?? '' ) !== $a['id'] ) { continue; }
                if ( $atype === 'individual' && ! empty( $orig['is_default_individual'] ) ) {
                    $this->set_default_address_for_type( $uid, 'individual', $a['id'] );
                }
                if ( $atype === 'company' && ! empty( $orig['is_default_company'] ) ) {
                    $this->set_default_address_for_type( $uid, 'company', $a['id'] );
                }
                break;
            }
        }

        $this->cached_list = $out;
        return $out;
    }

    /* ─────────────────────────────────────────────────────────────
       ALAN SIRALAMALARI
    ───────────────────────────────────────────────────────────── */
    public function reorder_address_fields( $fields ) {
        $map = [
            'country'      => 40, 'state'  => 50, 'city'     => 60,
            'neighborhood' => 70, 'address_1' => 80, 'address_2' => 90, 'postcode' => 100,
        ];
        foreach ( $map as $key => $priority ) {
            if ( isset( $fields[$key] ) ) {
                $fields[$key]['priority'] = $priority;
                $fields[$key]['class']    = ['form-row-wide'];
            }
        }
        return $fields;
    }

    public function force_checkout_field_order( $fields ) {
        $order = [
            'billing_country' => 40, 'billing_state' => 50, 'billing_city' => 60,
            'billing_neighborhood' => 70, 'billing_address_1' => 80,
            'billing_address_2' => 90, 'billing_postcode' => 100,
        ];
        foreach ( ['billing', 'shipping'] as $type ) {
            foreach ( $order as $field_key => $priority ) {
                $actual_key = str_replace( 'billing_', $type . '_', $field_key );
                if ( isset( $fields[$type][$actual_key] ) ) {
                    $fields[$type][$actual_key]['priority'] = $priority;
                    $fields[$type][$actual_key]['class']    = ['form-row-wide'];
                }
            }
        }
        return $fields;
    }

    /* ─────────────────────────────────────────────────────────────
       ASSET LOADING — CSS/JS now loaded from files
    ───────────────────────────────────────────────────────────── */
    public function enqueue_assets() {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) return;
        $s = $this->cfg();
        if ( empty( $s['enabled'] ) ) return;

        // Block checkout is React-rendered: the classic billing-form markup our
        // CSS/JS targets does not exist there. Load only the lightweight blocks
        // helper (conditional visibility of the native invoice fields) and bail.
        if ( $this->is_blocks_checkout() ) {
            $this->enqueue_blocks_assets( $s );
            return;
        }

        $base = plugin_dir_url( __FILE__ );
        $style_ver  = (string) filemtime( __DIR__ . '/assets/checkout-pro.css' );
        $script_ver = (string) filemtime( __DIR__ . '/assets/checkout-pro.js' );

        // CSS: single combined file + dynamic tokens inline
        $style_deps = [];
        foreach ( ['woocommerce-layout', 'woocommerce-general'] as $h ) {
            if ( wp_style_is( $h, 'registered' ) ) { $style_deps[] = $h; }
        }
        wp_enqueue_style( 'codela-checkout-pro', $base . 'assets/checkout-pro.css', $style_deps, $style_ver );
        wp_add_inline_style( 'codela-checkout-pro', wp_strip_all_tags( $this->css_vars( $s ), false ) );

        // JS: single combined file
        $script_deps = ['jquery'];
        if ( wp_script_is( 'wc-checkout', 'registered' ) ) { $script_deps[] = 'wc-checkout'; }
        wp_enqueue_script( 'codela-checkout-pro', $base . 'assets/checkout-pro.js', $script_deps, $script_ver, true );

        $schema      = $this->checkout_schema( $s );
        $uid         = get_current_user_id();
        $currentType = is_user_logged_in()
            ? ( (string) get_user_meta( $uid, 'codela_customer_type', true ) ?: 'individual' )
            : 'individual';

        wp_localize_script( 'codela-checkout-pro', 'codelaCheckoutPro', [
            'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
            'nonce'                => wp_create_nonce( 'codela_cp_nonce' ),
            'cardTypeSelector'     => ! empty( $s['card_type_selector'] ),
            'animateSections'      => ! empty( $s['animate_sections'] ),
            'invoiceFieldsEnabled'       => ! empty( $s['billing_fields_enabled'] ),
            'addressModuleEnabled' => $this->address_on(),
            'isLoggedIn'           => is_user_logged_in(),
            'checkoutSchema'       => $schema,
            'fieldLabels'          => [
                'personal_id' => (string) ( $schema['labels']['personal_id'] ?? $s['label_tckn'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ),
                'business_id' => (string) ( strtoupper( (string) codela_get_site_region() ) === 'EU' ? __( 'VAT Number', 'codela-commerce-toolkit' ) : ( $schema['labels']['business_id'] ?? $s['label_vkn'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) ) ),
                'tax_office'  => (string) ( $schema['labels']['tax_office'] ?? $s['label_tax_office'] ?? __( 'Tax Authority', 'codela-commerce-toolkit' ) ),
                'company'     => (string) ( $schema['labels']['company_name'] ?? $s['label_company'] ?? __( 'Company Name', 'codela-commerce-toolkit' ) ),
            ],
            'fieldLabelAliases'     => [
                'personal_id' => array_values( array_unique( array_filter( [
                    (string) ( $schema['labels']['personal_id'] ?? '' ),
                    (string) ( $schema['labels']['tckn'] ?? '' ),
                    'TCKN', 'Personal ID', 'National ID', 'Turkish ID No.',
                    'Personal ID / National ID', 'Personal Tax ID / SSN', 'Personal ID / Tax ID',
                ] ) ) ),
                'business_id' => array_values( array_unique( array_filter( [
                    (string) ( $schema['labels']['business_id'] ?? '' ),
                    (string) ( $schema['labels']['vkn'] ?? '' ),
                    'VKN', 'Business Tax ID', 'Tax Number', 'Tax Number (VKN)',
                    'VAT Number', 'Tax ID / EIN', 'Business Tax ID / EIN', 'Company Tax ID',
                ] ) ) ),
                'tax_office'  => array_values( array_unique( array_filter( [
                    (string) ( $schema['labels']['tax_office'] ?? '' ),
                    'Tax Office', 'Tax Authority',
                ] ) ) ),
                'company'     => array_values( array_unique( array_filter( [
                    (string) ( $schema['labels']['company_name'] ?? '' ),
                    'Company Name', 'Business Name',
                ] ) ) ),
            ],
            'regionCountry'        => $this->resolve_woocommerce_country(),
            'currentCustomerType'  => $currentType,
            'defaultAddresses'     => [
                'individual' => is_user_logged_in() ? $this->get_default_address_for_type( $uid, 'individual' ) : '',
                'company'    => is_user_logged_in() ? $this->get_default_address_for_type( $uid, 'company' )    : '',
            ],
            'addressbook' => [],
            'updateAddressText'   => __( 'Update this address', 'codela-commerce-toolkit' ),
            'saveAddressText'     => __( 'Save this address', 'codela-commerce-toolkit' ),
            'requiredText'        => __( 'required', 'codela-commerce-toolkit' ),
            'invoiceSummaryTitle' => __( 'Invoice Details', 'codela-commerce-toolkit' ),
            'invoiceSummaryDesc'  => __( 'Your saved details are being used.', 'codela-commerce-toolkit' ),
            'editText'            => __( 'Edit', 'codela-commerce-toolkit' ),
        ] );
    }

    /**
     * Block checkout assets.
     *
     * Layer 1: conditional visibility + prefill of the native additional invoice
     * fields. Layer 3: the saved-address picker (cards) mirroring classic checkout.
     * The classic checkout-pro.css is loaded so the cards look identical.
     */
    private function enqueue_blocks_assets( array $s ) : void {
        if ( empty( $s['billing_fields_enabled'] ) ) return;
        $path = __DIR__ . '/assets/checkout-pro-blocks.js';
        if ( ! file_exists( $path ) ) return;

        // Reuse the classic Advanced Checkout stylesheet so the saved-address cards match.
        $css = __DIR__ . '/assets/checkout-pro.css';
        if ( file_exists( $css ) ) {
            wp_enqueue_style( 'codela-checkout-pro', plugin_dir_url( __FILE__ ) . 'assets/checkout-pro.css', [], (string) filemtime( $css ) );
            wp_add_inline_style( 'codela-checkout-pro', wp_strip_all_tags( $this->css_vars( $s ), false ) );
        }

        $ver = (string) filemtime( $path );
        $script_deps = [ 'wp-data' ];
        if ( wp_script_is( 'wc-blocks-data-store', 'registered' ) ) {
            $script_deps[] = 'wc-blocks-data-store';
        }
        wp_enqueue_script(
            'codela-checkout-pro-blocks',
            plugin_dir_url( __FILE__ ) . 'assets/checkout-pro-blocks.js',
            $script_deps,
            $ver,
            true
        );
        wp_localize_script( 'codela-checkout-pro-blocks', 'codelaCheckoutProBlocks', $this->blocks_localize_data() );
    }

    /** Dynamic CSS tokens for the block checkout (cards reuse the classic stylesheet). */
    public function blocks_inline_css() : string {
        return $this->css_vars( $this->cfg() );
    }

    /**
     * Data passed to checkout-pro-blocks.js. Public so the block IntegrationInterface
     * (the reliable loader on block checkout) can reuse it.
     */
    public function blocks_localize_data() : array {
        $s   = $this->cfg();
        $uid = get_current_user_id();
        $schema = $this->checkout_schema( $s );
        $site_region = strtoupper( (string) ( function_exists( 'codela_get_site_region' ) ? codela_get_site_region() : 'GLOBAL' ) );

        // 'order' location additional fields are never prefilled by WooCommerce,
        // so pass the logged-in user's saved invoice values for JS to prefill.
        $saved = [];
        if ( $uid > 0 ) {
            $type         = (string) get_user_meta( $uid, 'codela_customer_type', true );
            $resolved     = $this->resolve_saved_profile_identity( null );
            $raw_personal = (string) $resolved['personal_id'];
            $raw_business = (string) $resolved['business_id'];
            $tax_office   = (string) get_user_meta( $uid, 'codela_tax_office', true );
            $company_name = (string) get_user_meta( $uid, 'codela_company_name', true );
            $ctype        = in_array( $type, [ 'individual', 'company' ], true ) ? $type : '';
            if ( 'company' === $ctype ) {
                $raw_personal = '';
            } else {
                $raw_business = '';
                $tax_office   = '';
                $company_name = '';
            }
            if ( ! $this->invoice_field_visible( $s, 'personal_id', $schema ) ) { $raw_personal = ''; }
            if ( ! $this->invoice_field_visible( $s, 'business_id', $schema ) ) { $raw_business = ''; }
            if ( ! $this->invoice_field_visible( $s, 'tax_office', $schema ) )  { $tax_office = ''; }
            if ( ! $this->invoice_field_visible( $s, 'company_name', $schema ) ) { $company_name = ''; }

            // P1.4 (C2): send a MASK + has-flag for identity numbers, never the raw
            // value. The real value is attached server-side (resolve-on-mask) on
            // submit, so the browser never receives the saved identity.
            $saved = [
                'customer_type'   => $ctype,
                'personal_id'     => codela_mask_identifier( $raw_personal ),
                'business_id'     => codela_mask_identifier( $raw_business ),
                'tax_office'      => $tax_office,
                'company_name'    => $company_name,
                'has_personal_id' => '' !== $raw_personal,
                'has_business_id' => '' !== $raw_business,
            ];
        }

        $addresses    = $uid > 0 ? $this->blocks_addresses_payload( $uid ) : [];
        $current_type = $uid > 0 ? ( (string) get_user_meta( $uid, 'codela_customer_type', true ) ?: 'individual' ) : 'individual';

        return [
            'invoiceFieldsEnabled' => ! empty( $s['billing_fields_enabled'] ),
            'fieldKeys'            => [
                'customer_type' => 'cp_customer_type',
                'personal_id'   => 'cp_personal_id',
                'business_id'   => 'cp_business_id',
                'tax_office'    => 'cp_tax_office',
                'company_name'  => 'cp_company_name',
                'billing_address_id'  => 'cp_billing_address_id',
                'shipping_address_id' => 'cp_shipping_address_id',
            ],
            'saved'                => $saved,
            'addresses'            => $addresses,
            'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
            'nonce'                => wp_create_nonce( 'codela_cp_nonce' ),
            'addressNonce'         => wp_create_nonce( 'codela_address' ),
            'addressSelects'       => ( $site_region === 'TR' ),
            'checkoutSchema'       => $schema,
            'fieldLabels'          => [
                'personal_id' => (string) ( $schema['labels']['personal_id'] ?? $s['label_tckn'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ),
                'business_id' => (string) ( $site_region === 'EU' ? __( 'VAT Number', 'codela-commerce-toolkit' ) : ( $schema['labels']['business_id'] ?? $s['label_vkn'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) ) ),
                'tax_office'  => (string) ( $schema['labels']['tax_office'] ?? $s['label_tax_office'] ?? __( 'Tax Authority', 'codela-commerce-toolkit' ) ),
                'company'     => (string) ( $schema['labels']['company_name'] ?? $s['label_company'] ?? __( 'Company Name', 'codela-commerce-toolkit' ) ),
            ],
            'regionCountry'        => $this->resolve_woocommerce_country(),
            'maxAddresses'         => (int) ( $s['max_saved_addresses'] ?? 5 ),
            'allowDifferentShipping' => $this->allows_different_shipping_address(),
            'currentCustomerType'  => $current_type,
            'defaultAddresses'     => [
                'individual' => $uid > 0 ? $this->get_default_address_for_type( $uid, 'individual' ) : '',
                'company'    => $uid > 0 ? $this->get_default_address_for_type( $uid, 'company' )    : '',
            ],
            'defaultShippingAddress' => $uid > 0 ? $this->get_default_shipping_address_id( $uid ) : '',
            'needsShipping'         => $this->checkout_needs_shipping_address(),
            'i18n'                 => [
                'savedTitle'        => (string) ( $s['label_saved_address'] ?: __( 'Saved Billing Addresses', 'codela-commerce-toolkit' ) ),
                'newAddress'        => (string) ( $s['label_new_address'] ?: __( 'Add New Address', 'codela-commerce-toolkit' ) ),
                'editAddress'       => __( 'Edit address', 'codela-commerce-toolkit' ),
                'deleteAddress'     => __( 'Delete address', 'codela-commerce-toolkit' ),
                'drawerAdd'         => __( 'Add New Address', 'codela-commerce-toolkit' ),
                'drawerEdit'        => __( 'Edit Address', 'codela-commerce-toolkit' ),
                'save'              => __( 'Save', 'codela-commerce-toolkit' ),
                'saving'            => __( 'Saving...', 'codela-commerce-toolkit' ),
                'saved'             => __( 'Saved', 'codela-commerce-toolkit' ),
                'cancel'            => __( 'Cancel', 'codela-commerce-toolkit' ),
                'deleteConfirm'     => __( 'Are you sure you want to delete this address?', 'codela-commerce-toolkit' ),
                'connectionError'   => __( 'Connection error. Please try again.', 'codela-commerce-toolkit' ),
                /* translators: %d: maximum number of saved addresses allowed. */
                'maxAddresses'      => __( 'Maximum %d addresses', 'codela-commerce-toolkit' ),
                'address'           => __( 'Address', 'codela-commerce-toolkit' ),
                'addressLabel'      => __( 'Address Label', 'codela-commerce-toolkit' ),
                'labelPlaceholder'  => __( 'e.g. Home, Work, Company...', 'codela-commerce-toolkit' ),
                'customerType'      => (string) ( $s['label_customer_type'] ?? __( 'Customer Type', 'codela-commerce-toolkit' ) ),
                'individual'        => (string) ( $s['label_individual'] ?: __( 'Individual', 'codela-commerce-toolkit' ) ),
                'company'           => (string) ( $s['label_corporate'] ?: __( 'Company', 'codela-commerce-toolkit' ) ),
                'firstName'         => __( 'First Name', 'codela-commerce-toolkit' ),
                'lastName'          => __( 'Last Name', 'codela-commerce-toolkit' ),
                'province'          => __( 'Province', 'codela-commerce-toolkit' ),
                'selectProvince'    => __( 'Select province', 'codela-commerce-toolkit' ),
                'district'          => __( 'District', 'codela-commerce-toolkit' ),
                'selectDistrict'    => __( 'Select district', 'codela-commerce-toolkit' ),
                'neighborhood'      => __( 'Neighborhood', 'codela-commerce-toolkit' ),
                'selectNeighborhood'=> __( 'Select neighborhood', 'codela-commerce-toolkit' ),
                'loading'           => __( 'Loading...', 'codela-commerce-toolkit' ),
                'street'            => __( 'Street / Road', 'codela-commerce-toolkit' ),
                'streetPlaceholder' => __( 'Street / Road / No', 'codela-commerce-toolkit' ),
                'address2'          => __( 'Apartment / Unit / Floor', 'codela-commerce-toolkit' ),
                'optional'          => __( 'optional', 'codela-commerce-toolkit' ),
                'postcode'          => __( 'Postal Code', 'codela-commerce-toolkit' ),
                'phone'             => __( 'Phone', 'codela-commerce-toolkit' ),
                'email'             => __( 'Email', 'codela-commerce-toolkit' ),
                'personalDetails'   => __( 'Personal Billing Details', 'codela-commerce-toolkit' ),
                'businessDetails'   => __( 'Business Billing Details', 'codela-commerce-toolkit' ),
                'shippingAddress'   => __( 'Shipping address', 'codela-commerce-toolkit' ),
                'deliveryAddress'   => __( 'Delivery address', 'codela-commerce-toolkit' ),
                'billingDetails'    => __( 'Billing details', 'codela-commerce-toolkit' ),
                'change'            => __( 'Change', 'codela-commerce-toolkit' ),
                'chooseDelivery'    => __( 'Choose a delivery address', 'codela-commerce-toolkit' ),
                'chooseBilling'     => __( 'Choose billing details', 'codela-commerce-toolkit' ),
                'addDelivery'       => __( 'Add delivery address', 'codela-commerce-toolkit' ),
                'addBilling'        => __( 'Add billing details', 'codela-commerce-toolkit' ),
                'noAddress'         => __( 'No address selected', 'codela-commerce-toolkit' ),
                'emptyTitle'        => __( 'No saved addresses yet', 'codela-commerce-toolkit' ),
                'emptySubtitle'     => __( 'Add a new address to continue.', 'codela-commerce-toolkit' ),
                'incomplete'        => __( 'Incomplete information', 'codela-commerce-toolkit' ),
                /* translators: %s: comma-separated list of field names. */
                'missingFields'     => __( 'Missing or invalid: %s', 'codela-commerce-toolkit' ),
                'fix'               => __( 'Fix', 'codela-commerce-toolkit' ),
                'checkFields'       => __( 'Please check the highlighted fields.', 'codela-commerce-toolkit' ),
                'close'             => __( 'Close', 'codela-commerce-toolkit' ),
            ],
        ];
    }

    /**
     * Register the block IntegrationInterface so checkout-pro-blocks.js loads
     * reliably on the block checkout — the wp_enqueue_scripts + is_checkout() path
     * does not fire dependably on every site/theme.
     */
    public function register_blocks_integration( $registry = null ) {
        if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' ) ) return;
        if ( ! interface_exists( '\\Automattic\\WooCommerce\\Blocks\\Integrations\\IntegrationInterface' ) ) return;
        $s = $this->cfg();
        if ( empty( $s['enabled'] ) || empty( $s['billing_fields_enabled'] ) ) return;
        require_once __DIR__ . '/class-blocks-integration.php';
        $registry->register( new BlocksIntegration( $this ) );
    }

    /**
     * Build the saved-address book payload for the block picker (Layer 3).
     * Mirrors the data the classic picker uses: billing fields + invoice details.
     */
    private function blocks_addresses_payload( int $uid ) : array {
        $out = [];
        foreach ( $this->get_addresses( $uid ) as $a ) {
            if ( ! is_array( $a ) ) { continue; }
            $a   = $this->address_for_client( $a );
            $d   = is_array( $a['data'] ?? null )    ? $a['data']    : [];
            $inv = is_array( $a['invoice'] ?? null ) ? $a['invoice'] : [];
            $out[] = [
                'id'      => (string) ( $a['id'] ?? '' ),
                'label'   => (string) ( $a['label'] ?? '' ),
                'type'    => ( ( $a['type'] ?? 'individual' ) === 'company' ) ? 'company' : 'individual',
                'usage'   => self::normalize_address_usage( $a['usage'] ?? [ 'billing', 'shipping' ] ),
                'is_default_shipping' => ! empty( $a['is_default_shipping'] ),
                'validation' => is_array( $a['validation'] ?? null ) ? $a['validation'] : [],
                'data'    => [
                    'first_name'   => (string) ( $d['first_name']   ?? '' ),
                    'last_name'    => (string) ( $d['last_name']    ?? '' ),
                    'company'      => (string) ( $d['company']      ?? '' ),
                    'address_1'    => (string) ( $d['address_1']    ?? '' ),
                    'address_2'    => (string) ( $d['address_2']    ?? '' ),
                    'city'         => (string) ( $d['city']         ?? '' ),
                    'district'     => (string) ( $d['district']     ?? '' ),
                    'neighborhood' => (string) ( $d['neighborhood'] ?? '' ),
                    'state'        => (string) ( $d['state']        ?? '' ),
                    'postcode'     => (string) ( $d['postcode']     ?? '' ),
                    'country'      => (string) ( $d['country']      ?? '' ),
                    'phone'        => (string) ( $d['phone']        ?? '' ),
                    'email'        => (string) ( $d['email']        ?? '' ),
                ],
                'invoice' => [
                    'customer_type'   => ( ( $inv['customer_type'] ?? 'individual' ) === 'company' ) ? 'company' : 'individual',
                    'personal_id'     => (string) ( $inv['personal_id']  ?? '' ), // masked by address_for_client
                    'business_id'     => (string) ( $inv['business_id']  ?? '' ), // masked by address_for_client
                    'tax_office'      => (string) ( $inv['tax_office']    ?? '' ),
                    'company_name'    => (string) ( $inv['company_name'] ?? '' ),
                    'has_personal_id' => ! empty( $inv['has_personal_id'] ),
                    'has_business_id' => ! empty( $inv['has_business_id'] ),
                ],
            ];
        }
        return $out;
    }

    public function enqueue_myaccount() {
        $is_account  = function_exists( 'is_account_page' ) && is_account_page();
        $is_checkout = function_exists( 'is_checkout' ) && is_checkout() && is_user_logged_in();
        // The saved-address book UI (Layer 3) is classic-only; on block checkout
        // there is no billing form to mount it into, so skip it there.
        if ( $is_checkout && ! $is_account && $this->is_blocks_checkout() ) return;
        if ( ! $is_account && ! $is_checkout ) return;

        $s    = $this->cfg();
        $base     = plugin_dir_url( __FILE__ );
        $ver_css  = (string) filemtime( __DIR__ . '/assets/checkout-pro.css' );
        $ver_js   = (string) filemtime( __DIR__ . '/assets/myaccount.js' );
        wp_enqueue_style(  'codela-checkout-pro',    $base . 'assets/checkout-pro.css', [], $ver_css );
        wp_enqueue_script( 'codela-cp-myaccount',    $base . 'assets/myaccount.js', ['jquery'], $ver_js, true );
        wp_add_inline_style( 'codela-checkout-pro', wp_strip_all_tags( $this->css_vars( $s ), false ) );
        $schema = $this->checkout_schema( $s );
        $uid  = get_current_user_id();
        $list = is_user_logged_in() ? $this->get_addresses( $uid ) : [];
        $localized_list = $is_checkout
            ? $this->address_public_summaries( $list )
            : array_map( [ $this, 'address_for_client' ], $list );

        $currentType = is_user_logged_in()
            ? ( (string) get_user_meta( $uid, 'codela_customer_type', true ) ?: 'individual' )
            : 'individual';

        wp_localize_script( 'codela-cp-myaccount', 'codelaMyAccountPro', [
            'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
            'nonce'          => wp_create_nonce( 'codela_cp_nonce' ),
            'addressNonce'   => wp_create_nonce( 'codela_address' ),
            'addressSelects' => ( function_exists( 'codela_get_site_region' ) && strtoupper( (string) codela_get_site_region() ) === 'TR' ),
            'regionCountry'  => $this->resolve_woocommerce_country(),
            'addresses'      => $localized_list,
            'invoiceFieldsEnabled' => ! empty( $s['billing_fields_enabled'] ),
            'checkoutSchema' => $schema,
            'fieldLabels'          => [
                'personal_id' => (string) ( $schema['labels']['personal_id'] ?? $s['label_tckn'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ),
                'business_id' => (string) ( strtoupper( (string) codela_get_site_region() ) === 'EU' ? __( 'VAT Number', 'codela-commerce-toolkit' ) : ( $schema['labels']['business_id'] ?? $s['label_vkn'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) ) ),
                'tax_office'  => (string) ( $schema['labels']['tax_office'] ?? $s['label_tax_office'] ?? __( 'Tax Authority', 'codela-commerce-toolkit' ) ),
                'company'     => (string) ( $schema['labels']['company_name'] ?? $s['label_company'] ?? __( 'Company Name', 'codela-commerce-toolkit' ) ),
            ],
            'maxAddresses'   => (int) ( $s['max_saved_addresses'] ?? 5 ),
            'isCheckout'     => $is_checkout,
            'allowDifferentShipping' => $this->allows_different_shipping_address(),
            'needsShipping'  => $this->checkout_needs_shipping_address(),
            'currentCustomerType' => $currentType,
            'defaultAddresses' => [
                'individual' => is_user_logged_in() ? $this->get_default_address_for_type( $uid, 'individual' ) : '',
                'company'    => is_user_logged_in() ? $this->get_default_address_for_type( $uid, 'company' )    : '',
            ],
            'defaultShippingAddress' => is_user_logged_in() ? $this->get_default_shipping_address_id( $uid ) : '',
            'i18n' => [
                'editAddress'   => __( 'Edit address', 'codela-commerce-toolkit' ),   'deleteAddress' => __( 'Delete address', 'codela-commerce-toolkit' ),
                'saving'        => __( 'Saving…', 'codela-commerce-toolkit' ), 'saved' => __( 'Saved', 'codela-commerce-toolkit' ),
                'deleteConfirm' => __( 'Are you sure you want to delete this address?', 'codela-commerce-toolkit' ),
                'individual'    => __( 'Individual', 'codela-commerce-toolkit' ),  'company'  => __( 'Corporate', 'codela-commerce-toolkit' ),
                'address'       => __( 'Address', 'codela-commerce-toolkit' ),
                'emptyTitle'    => __( 'No saved addresses yet', 'codela-commerce-toolkit' ),
                'emptySubtitle' => __( 'Add a new address to speed up checkout.', 'codela-commerce-toolkit' ),
                /* translators: %d: maximum number of saved addresses. */
                'maxAddresses'  => __( 'Maximum %d addresses', 'codela-commerce-toolkit' ),
                'updateAddress' => __( 'Update this address', 'codela-commerce-toolkit' ),
                'saveAddress'   => __( 'Save this address', 'codela-commerce-toolkit' ),
                'connectionError' => __( 'Connection error. Please try again.', 'codela-commerce-toolkit' ),
                'drawerAdd'     => __( 'Add New Address', 'codela-commerce-toolkit' ), 'drawerEdit' => __( 'Edit Address', 'codela-commerce-toolkit' ),
                'save'          => __( 'Save', 'codela-commerce-toolkit' ),    'cancel' => __( 'Cancel', 'codela-commerce-toolkit' ),
                'selectAddress' => __( 'Select', 'codela-commerce-toolkit' ),
                'shippingAddress' => __( 'Shipping address', 'codela-commerce-toolkit' ),
                'deliveryAddress' => __( 'Delivery address', 'codela-commerce-toolkit' ),
                'billingDetails'  => __( 'Billing details', 'codela-commerce-toolkit' ),
                'change'          => __( 'Change', 'codela-commerce-toolkit' ),
                'removeSavedIdentity' => __( 'Remove saved identity', 'codela-commerce-toolkit' ),
                'removeSavedIdentityConfirm' => __( 'Remove all optional saved identity copies from your profile and address book? Historical order and invoice records will not be changed.', 'codela-commerce-toolkit' ),
                'removeSavedIdentityFailed' => __( 'Saved identity information could not be removed safely. Please try again or contact support.', 'codela-commerce-toolkit' ),
                'chooseDelivery'  => __( 'Choose a delivery address', 'codela-commerce-toolkit' ),
                'chooseBilling'   => __( 'Choose billing details', 'codela-commerce-toolkit' ),
                'addDelivery'     => __( 'Add delivery address', 'codela-commerce-toolkit' ),
                'addBilling'      => __( 'Add billing details', 'codela-commerce-toolkit' ),
                'noAddress'       => __( 'No address selected', 'codela-commerce-toolkit' ),
                'incomplete'      => __( 'Incomplete information', 'codela-commerce-toolkit' ),
                /* translators: %s: comma-separated list of field names. */
                'missingFields'   => __( 'Missing or invalid: %s', 'codela-commerce-toolkit' ),
                'fix'             => __( 'Fix', 'codela-commerce-toolkit' ),
                'checkFields'     => __( 'Please check the highlighted fields.', 'codela-commerce-toolkit' ),
                'reveal'          => __( 'Reveal', 'codela-commerce-toolkit' ),
                'hide'            => __( 'Hide', 'codela-commerce-toolkit' ),
                'revealReasonPrompt'   => __( 'Enter a reason or ticket reference for this access:', 'codela-commerce-toolkit' ),
                'revealReasonRequired' => __( 'A reason or ticket reference is required.', 'codela-commerce-toolkit' ),
                'revealFailed'         => __( 'Identity value could not be revealed.', 'codela-commerce-toolkit' ),
                'loadingAddress'  => __( 'Loading address...', 'codela-commerce-toolkit' ),
            ],
        ] );

        if ( $is_checkout && ! empty( $localized_list ) ) {
            wp_add_inline_script(
                'codela-cp-myaccount',
                'window.setTimeout(function(){var b=document.body,w=document.getElementById("codela-cp-billing-form-wrap"),m=document.getElementById("codela-cp-address-manager");if(w&&m&&!b.classList.contains("codela-cp-script-alive")&&!b.classList.contains("codela-cp-enhanced-ready")){w.style.display="block";}},4000);',
                'after'
            );
        }
    }

    /** Only dynamic CSS variables — all static styles are now in the .css file */
    private function css_vars( array $s ) : string {
        unset( $s );

        $palette = class_exists( '\\Codela\\Includes\\StoreAppearance' )
            ? \Codela\Includes\StoreAppearance::get_accent_palette()
            : [];
        $accent  = sanitize_hex_color( (string) ( $palette['accent'] ?? '' ) ) ?: '#720eec';
        $hover   = sanitize_hex_color( (string) ( $palette['hover'] ?? '' ) ) ?: '#620cc9';
        $soft    = sanitize_hex_color( (string) ( $palette['soft'] ?? '' ) ) ?: '#f4edfd';
        $rgb     = preg_replace( '/[^0-9, ]/', '', (string) ( $palette['rgb'] ?? '114, 14, 236' ) );
        $rgb     = '' !== trim( (string) $rgb ) ? trim( (string) $rgb ) : '114, 14, 236';

        return sprintf(
            ':root{--codela-cp-accent:%s;--codela-cp-accent-hover:%s;--codela-cp-surface:%s;--codela-cp-card-border:%s;--codela-cp-muted-bg:%s;--codela-cp-text:%s;--codela-cp-text-soft:%s;--codela-cp-accent-light:%s;--codela-cp-accent-ring:%s;--codela-cp-radius:%dpx;--codela-cp-font:%s;}',
            esc_attr( $accent ),
            esc_attr( $hover ),
            '#ffffff',
            '#dedede',
            '#f7f7f7',
            '#111111',
            '#686868',
            esc_attr( $soft ),
            esc_attr( 'rgba(' . $rgb . ',.22)' ),
            4,
            'inherit'
        );
    }

    /**
     * Resolve a real WooCommerce country code.
     *
     * Codela's EU/Global region identifiers are product regions, not ISO country
     * codes. Never persist them as billing_country/shipping_country; prefer the
     * submitted Woo country, then a valid region country, then the shop base.
     */
    private function resolve_woocommerce_country( string $country = '' ): string {
        $countries = [];
        $base      = '';
        $wc        = function_exists( 'WC' ) ? WC() : null;

        if ( is_object( $wc ) && isset( $wc->countries ) && is_object( $wc->countries ) ) {
            try {
                $countries = (array) $wc->countries->get_countries();
                $base      = strtoupper( trim( (string) $wc->countries->get_base_country() ) );
            } catch ( \Throwable $e ) {
                $countries = [];
                $base      = '';
            }
        }

        if ( '' === $base ) {
            $default_country = strtoupper( trim( (string) get_option( 'woocommerce_default_country', '' ) ) );
            $base            = (string) strtok( $default_country, ':' );
        }

        $region_country = strtoupper( trim( (string) ( function_exists( 'codela_region' ) ? codela_region( 'country_code', '' ) : '' ) ) );
        $candidates     = [ strtoupper( trim( $country ) ), $region_country, $base ];

        foreach ( $candidates as $candidate ) {
            if ( 'EU' === $candidate || 1 !== preg_match( '/^[A-Z]{2}$/', $candidate ) ) {
                continue;
            }
            if ( empty( $countries ) || isset( $countries[ $candidate ] ) ) {
                return $candidate;
            }
        }

        if ( ! empty( $countries ) ) {
            $first = (string) array_key_first( $countries );
            return 1 === preg_match( '/^[A-Z]{2}$/', $first ) ? $first : '';
        }

        return '';
    }

    private function saved_address_validation( array $data, array $invoice, string $type, array $usage ): array {
        $usage    = self::normalize_address_usage( $usage );
        $settings = $this->cfg();
        $schema   = $this->checkout_schema( $settings );
        $result   = [];

        foreach ( [ 'billing', 'shipping' ] as $context ) {
            $applicable = in_array( $context, $usage, true );
            $errors     = [];

            if ( $applicable ) {
                $country = $this->resolve_woocommerce_country( (string) ( $data['country'] ?? '' ) );

                $district_value = trim( (string) ( $data['district'] ?? '' ) );
                if ( '' === $district_value ) {
                    $district_value = trim( (string) ( $data['city'] ?? '' ) );
                }
                $values = [
                    'first_name'   => trim( (string) ( $data['first_name'] ?? '' ) ),
                    'last_name'    => trim( (string) ( $data['last_name'] ?? '' ) ),
                    'company'      => trim( (string) ( $data['company'] ?? '' ) ),
                    'country'      => $country,
                    'address_1'    => trim( (string) ( $data['address_1'] ?? '' ) ),
                    'address_2'    => trim( (string) ( $data['address_2'] ?? '' ) ),
                    'city'         => $district_value,
                    'district'     => $district_value,
                    'state'        => trim( (string) ( $data['state'] ?? '' ) ),
                    'postcode'     => trim( (string) ( $data['postcode'] ?? '' ) ),
                    'phone'        => trim( (string) ( $data['phone'] ?? '' ) ),
                    'email'        => trim( (string) ( $data['email'] ?? '' ) ),
                    'neighborhood' => trim( (string) ( $data['neighborhood'] ?? '' ) ),
                ];
                $supported = array_fill_keys( array_keys( $values ), true );
                $fields    = [];

                if ( function_exists( 'WC' ) && WC()->countries && method_exists( WC()->countries, 'get_address_fields' ) ) {
                    try {
                        $fields = WC()->countries->get_address_fields( $country, $context . '_' );
                    } catch ( \Throwable $e ) {
                        $fields = [];
                    }
                }

                if ( empty( $fields ) ) {
                    foreach ( [ 'first_name', 'last_name', 'country', 'state', 'city', 'address_1' ] as $field ) {
                        $fields[ $context . '_' . $field ] = [
                            'label'    => ucfirst( str_replace( '_', ' ', $field ) ),
                            'required' => true,
                        ];
                    }
                    if ( 'billing' === $context ) {
                        $fields['billing_email'] = [ 'label' => __( 'Email', 'codela-commerce-toolkit' ), 'required' => true, 'validate' => [ 'email' ] ];
                    }
                }

                if ( 'TR' === $this->get_checkout_region() ) {
                    $fields[ $context . '_state' ] = array_merge(
                        is_array( $fields[ $context . '_state' ] ?? null ) ? $fields[ $context . '_state' ] : [],
                        [ 'label' => __( 'Province', 'codela-commerce-toolkit' ), 'required' => true ]
                    );
                    $fields[ $context . '_city' ] = array_merge(
                        is_array( $fields[ $context . '_city' ] ?? null ) ? $fields[ $context . '_city' ] : [],
                        [ 'label' => __( 'District', 'codela-commerce-toolkit' ), 'required' => true ]
                    );
                    $fields[ $context . '_neighborhood' ] = array_merge(
                        is_array( $fields[ $context . '_neighborhood' ] ?? null ) ? $fields[ $context . '_neighborhood' ] : [],
                        [ 'label' => __( 'Neighborhood', 'codela-commerce-toolkit' ), 'required' => true ]
                    );
                }

                foreach ( $fields as $field_key => $field_args ) {
                    $field_name = 0 === strpos( (string) $field_key, $context . '_' )
                        ? substr( (string) $field_key, strlen( $context ) + 1 )
                        : (string) $field_key;
                    if ( ! isset( $supported[ $field_name ] ) || ! is_array( $field_args ) || ! empty( $field_args['hidden'] ) ) {
                        continue;
                    }

                    $label = wp_strip_all_tags( (string) ( $field_args['label'] ?? ucfirst( str_replace( '_', ' ', $field_name ) ) ) );
                    $value = (string) ( $values[ $field_name ] ?? '' );
                    if ( ! empty( $field_args['required'] ) && '' === $value ) {
                        $errors[] = [
                            'field'   => $field_name,
                            'code'    => 'required',
                            'label'   => $label,
                            'message' => sprintf(
                                /* translators: %s: required address field label. */
                                __( '%s is required.', 'codela-commerce-toolkit' ),
                                $label
                            ),
                        ];
                        continue;
                    }

                    $validate = is_array( $field_args['validate'] ?? null ) ? $field_args['validate'] : [];
                    if ( '' !== $value && in_array( 'email', $validate, true ) && ! is_email( $value ) ) {
                        $errors[] = [
                            'field'   => $field_name,
                            'code'    => 'invalid',
                            'label'   => $label,
                            'message' => __( 'Please enter a valid email address.', 'codela-commerce-toolkit' ),
                        ];
                    }
                    if (
                        '' !== $value
                        && in_array( 'phone', $validate, true )
                        && class_exists( '\WC_Validation' )
                        && method_exists( '\WC_Validation', 'is_phone' )
                        && ! \WC_Validation::is_phone( $value )
                    ) {
                        $errors[] = [
                            'field'   => $field_name,
                            'code'    => 'invalid',
                            'label'   => $label,
                            'message' => __( 'Please enter a valid phone number.', 'codela-commerce-toolkit' ),
                        ];
                    }
                }

                if ( 'billing' === $context ) {
                    $normalized_type = 'company' === $type ? 'company' : 'individual';
                    $personal_id     = $this->sanitize_personal_tax_id( (string) ( $invoice['personal_id'] ?? '' ) );
                    $business_id     = $this->sanitize_company_tax_id( (string) ( $invoice['business_id'] ?? '' ) );
                    $tax_office      = trim( sanitize_text_field( (string) ( $invoice['tax_office'] ?? '' ) ) );
                    $company_name    = trim( sanitize_text_field( (string) ( $invoice['company_name'] ?? '' ) ) );

                    if ( 'company' === $normalized_type ) {
                        foreach ( [
                            'company_name' => [ $company_name, 'company_name_required' ],
                            'business_id'  => [ $business_id, 'business_id_required' ],
                            'tax_office'   => [ $tax_office, 'tax_office_required' ],
                        ] as $field_name => $profile_field ) {
                            if ( $this->invoice_field_required( $settings, $field_name, $schema ) && '' === $profile_field[0] ) {
                                $errors[] = [
                                    'field'   => $field_name,
                                    'code'    => 'required',
                                    'label'   => (string) ( $schema['labels'][ $field_name ] ?? ucfirst( str_replace( '_', ' ', $field_name ) ) ),
                                    'message' => (string) ( $schema['messages'][ $profile_field[1] ] ?? __( 'Required invoice information is missing.', 'codela-commerce-toolkit' ) ),
                                ];
                            }
                        }
                        if (
                            $this->invoice_field_visible( $settings, 'business_id', $schema )
                            && '' !== $business_id
                            && ! $this->is_valid_company_tax_id( $business_id )
                        ) {
                            $errors[] = [
                                'field'   => 'business_id',
                                'code'    => 'invalid',
                                'label'   => (string) ( $schema['labels']['business_id'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) ),
                                'message' => (string) ( $schema['messages']['business_id_invalid'] ?? __( 'Business tax ID looks invalid.', 'codela-commerce-toolkit' ) ),
                            ];
                        }
                    } else {
                        if ( $this->invoice_field_required( $settings, 'personal_id', $schema ) && '' === $personal_id ) {
                            $errors[] = [
                                'field'   => 'personal_id',
                                'code'    => 'required',
                                'label'   => (string) ( $schema['labels']['personal_id'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ),
                                'message' => (string) ( $schema['messages']['personal_id_required'] ?? __( 'Please enter a personal ID.', 'codela-commerce-toolkit' ) ),
                            ];
                        } elseif (
                            $this->invoice_field_visible( $settings, 'personal_id', $schema )
                            && '' !== $personal_id
                            && ! $this->is_valid_personal_tax_id( $personal_id )
                        ) {
                            $errors[] = [
                                'field'   => 'personal_id',
                                'code'    => 'invalid',
                                'label'   => (string) ( $schema['labels']['personal_id'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ),
                                'message' => (string) ( $schema['messages']['personal_id_invalid'] ?? __( 'Personal ID looks invalid.', 'codela-commerce-toolkit' ) ),
                            ];
                        }
                    }
                }
            }

            $result[ $context ] = [
                'applicable' => $applicable,
                'valid'      => ! $applicable || empty( $errors ),
                'errors'     => $errors,
            ];
        }

        return $result;
    }

    private function add_saved_address_validation( array $entry ): array {
        $invoice = is_array( $entry['invoice'] ?? null ) ? $entry['invoice'] : [];
        $type    = $this->saved_address_customer_type( $entry, $invoice );
        $entry['type'] = $type;
        $invoice['customer_type'] = $type;
        $entry['invoice'] = $invoice;
        $entry['validation'] = $this->saved_address_validation(
            is_array( $entry['data'] ?? null ) ? $entry['data'] : [],
            $invoice,
            $type,
            self::normalize_address_usage( $entry['usage'] ?? [ 'billing', 'shipping' ] )
        );
        return $entry;
    }

    /**
     * Resolve legacy address records that stored the customer type in a
     * different field, or omitted it while retaining company invoice data.
     */
    private function saved_address_customer_type( array $entry, array $invoice ): string {
        $invoice_type = sanitize_key( (string) ( $invoice['customer_type'] ?? '' ) );
        $entry_type   = sanitize_key( (string) ( $entry['type'] ?? '' ) );
        $company_aliases = [ 'company', 'corporate', 'kurumsal', 'business', 'kurum' ];

        if ( in_array( $invoice_type, $company_aliases, true ) ) {
            return 'company';
        }
        if ( in_array( $invoice_type, [ 'individual', 'personal', 'bireysel' ], true ) ) {
            return 'individual';
        }
        if (
            '' !== trim( (string) ( $invoice['business_id'] ?? '' ) )
            || '' !== trim( (string) ( $invoice['company_name'] ?? '' ) )
            || '' !== trim( (string) ( $invoice['tax_office'] ?? '' ) )
        ) {
            return 'company';
        }
        return in_array( $entry_type, $company_aliases, true ) ? 'company' : 'individual';
    }

    private function address_for_client( array $entry ): array {
        $settings = $this->cfg();
        $schema   = $this->checkout_schema( $settings );
        $invoice  = is_array( $entry['invoice'] ?? null ) ? $entry['invoice'] : [];
        $data     = is_array( $entry['data'] ?? null ) ? $entry['data'] : [];

        foreach ( [ 'personal_id', 'business_id', 'tax_office', 'company_name' ] as $field ) {
            if ( ! $this->invoice_field_visible( $settings, $field, $schema ) ) {
                $invoice[ $field ] = '';
            }
        }
        // P1.4 (C2): the identity number leaves the server only as a mask + has-flag.
        // Selecting this card sets the opaque address id; the server then attaches
        // the real value by reference (populate_posted_data_from_saved).
        $invoice['has_personal_id'] = '' !== (string) ( $invoice['personal_id'] ?? '' );
        $invoice['has_business_id'] = '' !== (string) ( $invoice['business_id'] ?? '' );
        $invoice['personal_id'] = codela_mask_identifier( (string) ( $invoice['personal_id'] ?? '' ) );
        $invoice['business_id'] = codela_mask_identifier( (string) ( $invoice['business_id'] ?? '' ) );
        $data['country'] = $this->resolve_woocommerce_country( (string) ( $data['country'] ?? '' ) );
        $entry['invoice'] = $invoice;
        $entry['data']    = $data;
        return $entry;
    }

    /**
     * Mask identity numbers inside RAW address-book entries before returning them
     * to the browser (P1.4 C2). Operates on a copy of the ab_get_addresses storage
     * shape; the internal reader is never masked, so server-side resolution
     * (find_saved_address / populate) keeps seeing the real value.
     *
     * @param array $addresses Raw entries from ab_get_addresses().
     * @return array
     */
    private function mask_raw_addresses_for_client( array $addresses, int $uid = 0 ) : array {
        foreach ( $addresses as &$entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }
            $entry['fields'] = is_array( $entry['fields'] ?? null ) ? $entry['fields'] : [];
            $type    = ( (string) ( $entry['type'] ?? 'individual' ) === 'company' ) ? 'company' : 'individual';
            $country = (string) ( $entry['fields']['billing_country'] ?? '' );
            if ( $uid > 0 && ( '' !== (string) ( $entry[ self::IDENTITY_PROFILE_REF_KEY ] ?? '' ) || $this->canonical_identity_profiles_present( $uid ) ) ) {
                $resolved = $this->resolve_saved_address_identity( $uid, $entry, $type, $country, 'address_list_mask' );
                $key = 'company' === $type ? 'codela_business_id' : 'codela_personal_id';
                $entry['fields'][ 'has_' . $key ] = '' !== (string) $resolved['value'];
                $entry['fields'][ $key ] = codela_mask_identifier( (string) $resolved['value'] );
            }
            foreach ( [ 'codela_personal_id', 'codela_business_id' ] as $key ) {
                if ( isset( $entry['fields'][ $key ] ) ) {
                    $raw = (string) $entry['fields'][ $key ];
                    if ( ! array_key_exists( 'has_' . $key, $entry['fields'] ) ) {
                        $entry['fields'][ 'has_' . $key ] = '' !== $raw;
                    }
                    if ( ! $this->identity_input_is_masked_placeholder( $raw ) ) {
                        $entry['fields'][ $key ] = codela_mask_identifier( $raw );
                    }
                }
            }
        }
        unset( $entry );
        return $addresses;
    }

    private function saved_address_validation_message( array $state, string $context ): string {
        $errors      = is_array( $state['errors'] ?? null ) ? $state['errors'] : [];
        $first_error = is_array( $errors[0] ?? null ) ? $errors[0] : [];
        $labels      = array_values( array_unique( array_filter( array_map(
            static function ( $error ) {
                return is_array( $error ) ? (string) ( $error['label'] ?? '' ) : '';
            },
            $errors
        ) ) ) );
        $context_label = 'shipping' === $context
            ? __( 'Delivery address', 'codela-commerce-toolkit' )
            : __( 'Billing details', 'codela-commerce-toolkit' );

        if ( 'required' === ( $first_error['code'] ?? '' ) && ! empty( $labels ) ) {
            return sprintf(
                /* translators: 1: address role, 2: comma-separated missing fields. */
                __( '%1$s is incomplete. Missing: %2$s', 'codela-commerce-toolkit' ),
                $context_label,
                implode( ', ', $labels )
            );
        }
        return (string) ( $first_error['message'] ?? __( 'Please check the address information.', 'codela-commerce-toolkit' ) );
    }

    private function send_saved_address_validation_error( array $validation ): void {
        foreach ( [ 'billing', 'shipping' ] as $context ) {
            $state = is_array( $validation[ $context ] ?? null ) ? $validation[ $context ] : [];
            if ( empty( $state['applicable'] ) || ! empty( $state['valid'] ) || empty( $state['errors'] ) ) {
                continue;
            }

            wp_send_json_error(
                [
                    'message'      => $this->saved_address_validation_message( $state, $context ),
                    'context'      => $context,
                    'field_errors' => $state['errors'],
                    'validation'   => $validation,
                ],
                422
            );
        }
    }

    private function address_public_summaries( array $list ): array {
        $out = [];
        foreach ( $list as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }

            $data = is_array( $entry['data'] ?? null ) ? $entry['data'] : [];
            $out[] = [
                'id'                    => (string) ( $entry['id'] ?? '' ),
                'label'                 => (string) ( $entry['label'] ?? '' ),
                'type'                  => (string) ( $entry['type'] ?? 'individual' ),
                'is_default_individual' => ! empty( $entry['is_default_individual'] ),
                'is_default_company'    => ! empty( $entry['is_default_company'] ),
                'usage'                 => self::normalize_address_usage( $entry['usage'] ?? [ 'billing', 'shipping' ] ),
                'is_default_shipping'   => ! empty( $entry['is_default_shipping'] ),
                'validation'            => is_array( $entry['validation'] ?? null ) ? $entry['validation'] : [],
                'summary'               => [
                    'name'         => trim( (string) ( $data['first_name'] ?? '' ) . ' ' . (string) ( $data['last_name'] ?? '' ) ),
                    'address_1'    => (string) ( $data['address_1'] ?? '' ),
                    'neighborhood' => (string) ( $data['neighborhood'] ?? '' ),
                    'city'         => (string) ( $data['city'] ?? '' ),
                    'district'     => (string) ( $data['district'] ?? '' ),
                    'state'        => (string) ( $data['state'] ?? '' ),
                ],
            ];
        }

        return $out;
    }

    /**
     * Module preview: the checkout address summary cards, drawn by the same
     * template the checkout uses, with one in-memory sample address.
     */
    public function preview_markup(): string {
        $tr    = function_exists( 'codela_get_site_region' ) && 'TR' === codela_get_site_region();
        $entry = [
            'id'   => 'preview',
            'type' => 'individual',
            'data' => [
                'first_name'   => __( 'Jane', 'codela-commerce-toolkit' ),
                'last_name'    => __( 'Doe', 'codela-commerce-toolkit' ),
                'address_1'    => $tr ? 'Bağdat Cad. No:12' : '12 High Street',
                'neighborhood' => $tr ? 'Caferağa Mah.' : '',
                'district'     => $tr ? 'Kadıköy' : 'Camden',
                'state'        => $tr ? 'İstanbul' : 'London',
            ],
        ];
        $s                           = $this->cfg();
        $schema                      = $this->checkout_schema( $s );
        $list                        = [ 'preview' => $entry ];
        $uid                         = 0;
        $codela_force_checkout_view  = true;
        $show_delivery_summary       = true;
        $billing_id                  = 'preview';
        $shipping_id                 = 'preview';
        $initial_billing_summary     = $this->checkout_address_summary_text( $entry, 'billing' );
        $initial_shipping_summary    = $this->checkout_address_summary_text( $entry, 'shipping' );
        $initial_billing_validation  = [];
        $initial_shipping_validation = [];

        ob_start();
        include __DIR__ . '/views/myaccount.php';
        $html = (string) ob_get_clean();

        // Only the summary cards; the edit drawer needs the checkout script.
        return preg_match( '~<div id="codela-checkout-address-overview".*?</section>\s*</section>|<div id="codela-checkout-address-overview".*?</section>\s*</div>~s', $html, $m ) ? $m[0] : '';
    }

    private function checkout_address_summary_text( ?array $entry, string $context ): string {
        if ( ! $entry ) {
            return __( 'No address selected', 'codela-commerce-toolkit' );
        }

        $data = is_array( $entry['data'] ?? null ) ? $entry['data'] : [];
        $name = trim( (string) ( $data['first_name'] ?? '' ) . ' ' . (string) ( $data['last_name'] ?? '' ) );
        $place = implode(
            ', ',
            array_filter(
                [
                    (string) ( $data['address_1'] ?? '' ),
                    (string) ( $data['neighborhood'] ?? '' ),
                    (string) ( $data['district'] ?? $data['city'] ?? '' ),
                    (string) ( $data['state'] ?? '' ),
                ]
            )
        );
        $summary = implode( ' — ', array_filter( [ $name, $place ] ) );
        if ( 'billing' === $context ) {
            $type = 'company' === ( $entry['type'] ?? 'individual' )
                ? __( 'Corporate', 'codela-commerce-toolkit' )
                : __( 'Individual', 'codela-commerce-toolkit' );
            $summary = $type . ' · ' . $summary;
        }
        return '' !== trim( $summary ) ? $summary : __( 'No address selected', 'codela-commerce-toolkit' );
    }

    /* ─────────────────────────────────────────────────────────────
       RENDER — BEFORE / AFTER BILLING
    ───────────────────────────────────────────────────────────── */
    public function render_before_billing( $checkout ) {
        $s = $this->cfg();
        if ( empty( $s['enabled'] ) ) return;
        $schema = $this->checkout_schema( $s );

        $has_saved_addresses = false;
        if ( is_user_logged_in() ) {
            $uid  = $this->get_current_uid();
            $list = $this->get_addresses( $uid );
            if ( ! empty( $list ) ) {
                $customer_type = $this->normalize_customer_type( (string) get_user_meta( $uid, 'codela_customer_type', true ) );
                $billing_id    = $this->get_default_address_for_type( $uid, $customer_type );
                $shipping_id   = $this->get_default_shipping_address_id( $uid );
                $billing_entry = null;
                $shipping_entry = null;
                foreach ( $list as $entry ) {
                    $entry_id = (string) ( $entry['id'] ?? '' );
                    if (
                        ! $billing_entry
                        && $this->address_supports_usage( $entry, 'billing' )
                        && ( '' === $billing_id || $entry_id === $billing_id )
                    ) {
                        $billing_entry = $entry;
                        $billing_id = $entry_id;
                    }
                    if (
                        ! $shipping_entry
                        && $this->address_supports_usage( $entry, 'shipping' )
                        && ( '' === $shipping_id || $entry_id === $shipping_id )
                    ) {
                        $shipping_entry = $entry;
                        $shipping_id = $entry_id;
                    }
                }
                if ( ! $billing_entry ) {
                    foreach ( $list as $entry ) {
                        if ( $this->address_supports_usage( $entry, 'billing' ) ) {
                            $billing_entry = $entry;
                            $billing_id = (string) ( $entry['id'] ?? '' );
                            break;
                        }
                    }
                }
                if ( ! $shipping_entry ) {
                    foreach ( $list as $entry ) {
                        if ( $this->address_supports_usage( $entry, 'shipping' ) ) {
                            $shipping_entry = $entry;
                            $shipping_id = (string) ( $entry['id'] ?? '' );
                            break;
                        }
                    }
                }
                $initial_billing_summary  = $this->checkout_address_summary_text( $billing_entry, 'billing' );
                $initial_shipping_summary = $this->checkout_address_summary_text( $shipping_entry, 'shipping' );
                $initial_billing_validation  = is_array( $billing_entry['validation']['billing'] ?? null ) ? $billing_entry['validation']['billing'] : [];
                $initial_shipping_validation = is_array( $shipping_entry['validation']['shipping'] ?? null ) ? $shipping_entry['validation']['shipping'] : [];
                $show_delivery_summary    = $this->checkout_needs_shipping_address();

                echo '<input type="hidden" name="codela_selected_address_id" id="codela_selected_address_id" value="' . esc_attr( $billing_id ) . '">';
                echo '<input type="hidden" name="codela_shipping_address_id" id="codela_shipping_address_id" value="' . esc_attr( $shipping_id ) . '">';
                echo '<div id="codela-cp-address-manager">';
                include __DIR__ . '/views/myaccount.php';
                echo '</div>';
                $has_saved_addresses = true;
            }
        }

        if ( $has_saved_addresses ) {
            // Critical rule printed inline, right before the form: themes and
            // optimisation plugins often defer stylesheets, which made the
            // native form flash on first paint. Without JavaScript it stays.
            echo '<style id="codela-cp-first-paint">#codela-cp-billing-form-wrap.codela-cp-native-billing-fallback{display:none}</style>';
            echo '<noscript><style>#codela-cp-billing-form-wrap.codela-cp-native-billing-fallback{display:block!important}</style></noscript>';
        }
        echo '<div id="codela-cp-billing-form-wrap"' . ( $has_saved_addresses ? ' class="codela-cp-native-billing-fallback"' : '' ) . '>';
        echo '<div class="woocommerce-billing-fields__field-wrapper codela-modern-fields">';
    }

    public function render_after_billing( $checkout ) {
        $s = $this->cfg();
        if ( empty( $s['enabled'] ) ) return;

        if ( is_user_logged_in() ) {
            echo '<div class="codela-cp-save-options">';
            echo '<label class="codela-cp-save-option">';
            echo '<input type="checkbox" name="codela_save_address" value="1">';
            echo '<span>' . esc_html__( 'Save this billing address for next time.', 'codela-commerce-toolkit' ) . '</span>';
            echo '</label>';
            echo '<label class="codela-cp-save-option">';
            echo '<input type="checkbox" name="codela_save_tax_profile" value="1">';
            echo '<span>' . esc_html__( 'Remember my invoice/tax details for future orders.', 'codela-commerce-toolkit' ) . '</span>';
            echo '</label>';
            echo '<input type="hidden" name="codela_address_label" value="">';
            echo '</div>';
        }

        echo '</div></div>';
    }

    /* ─────────────────────────────────────────────────────────────
       ADDRESS SELECTOR RENDER
    ───────────────────────────────────────────────────────────── */
    private function render_picker( array $list, array $s ) : string {
        $label_s = esc_html( $s['label_saved_address'] ?: __( 'Saved Billing Addresses', 'codela-commerce-toolkit' ) );
        $label_n = esc_html( $s['label_new_address']   ?: __( 'Add New Address', 'codela-commerce-toolkit' ) );

        $uid  = $this->get_current_uid();
        $curT = (string) get_user_meta( $uid, 'codela_customer_type', true ) ?: 'individual';
        $def  = $this->get_default_address_for_type( $uid, $curT );
        $sel  = '';

        if ( $def ) {
            foreach ( $list as $e ) {
                if ( (string) ( $e['id'] ?? '' ) === $def ) { $sel = $def; break; }
            }
        }
        if ( ! $sel ) {
            foreach ( $list as $e ) {
                if ( (string) ( $e['type'] ?? 'individual' ) === $curT ) { $sel = (string) ( $e['id'] ?? '' ); break; }
            }
        }
        if ( ! $sel ) { $sel = (string) ( $list[0]['id'] ?? '' ); }

        $codela_capture_vars = get_defined_vars();
        return codela_capture_output( function() use ( $codela_capture_vars ) {
            extract( $codela_capture_vars, EXTR_SKIP );
            ?><input type="hidden" name="codela_selected_address_id" id="codela_selected_address_id" value="<?php echo esc_attr( $sel ); ?>">
        <div class="codela-cp-section" id="codela-cp-address-picker">
            <div class="codela-cp-section__label"><?php echo esc_html( $label_s ); ?></div>
            <div class="codela-cp-addr-list">
                <?php foreach ( $list as $i => $e ) :
                    $type  = $e['type']    ?? 'individual';
                    $d     = $e['data']    ?? [];
                    $inv   = $e['invoice'] ?? [];
                    $name  = trim( ( $d['first_name'] ?? '' ) . ' ' . ( $d['last_name'] ?? '' ) );
                    $line  = implode( ', ', array_filter( [
                        $d['address_1'] ?? '', $d['neighborhood'] ?? '',
                        $d['district']  ?? '', $d['city']  ?? '', $d['state'] ?? '',
                    ] ) );
                ?>
                <div class="codela-cp-addr-card<?php echo esc_attr( ( (string) ( $e['id'] ?? '' ) === $sel ) ? ' is-selected' : '' ); ?>"
                     data-addr-id="<?php echo esc_attr( $e['id'] ); ?>"
                     data-addr-type="<?php echo esc_attr( $type ); ?>">

                    <div class="codela-radio-indicator">
                        <svg viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    </div>

                    <div class="codela-cp-addr-card__body">
                        <div class="codela-cp-addr-card__info">
                            <div class="codela-cp-addr-card__top">
                                <strong class="codela-cp-addr-card__name"><?php echo esc_html( $e['label'] ?? __( 'Address', 'codela-commerce-toolkit' ) . ' ' . ( $i + 1 ) ); ?></strong>
                                <span class="codela-cp-addr-card__badge codela-cp-badge--<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $type === 'company' ? __( 'Corporate', 'codela-commerce-toolkit' ) : __( 'Individual', 'codela-commerce-toolkit' ) ); ?></span>
                            </div>
                            <?php if ( $line || $name ) : ?>
                                <div class="codela-cp-addr-card__line">
                                    <?php echo esc_html( ( $name ? $name . ' — ' : '' ) . $line ); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="codela-cdl-card-actions">
                            <button type="button" class="codela-cp-addr-edit codela-edit-btn" aria-label="<?php esc_attr_e( 'Edit address', 'codela-commerce-toolkit' ); ?>"><?php esc_html_e( 'Edit', 'codela-commerce-toolkit' ); ?></button>
                            <button type="button" class="codela-cp-addr-delete codela-delete-btn" aria-label="<?php esc_attr_e( 'Delete address', 'codela-commerce-toolkit' ); ?>" title="<?php esc_attr_e( 'Delete Address', 'codela-commerce-toolkit' ); ?>">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                            </button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="codela-cp-addr-card codela-cp-addr-card--new" data-addr-id="new">
                    <div class="codela-cp-addr-card__body" style="justify-content:flex-start;">
                        <span class="codela-cp-addr-card__plus">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        </span>
                        <div style="font-weight:600; color:#0f172a; font-size:14px;"><?php echo esc_html( $label_n ); ?></div>
                    </div>
                </div>
            </div>
        </div><?php
        } );
    }

    /* ─────────────────────────────────────────────────────────────
       CHECKOUT FORM OPERATIONS
    ───────────────────────────────────────────────────────────── */
    private function find_saved_address( int $uid, string $address_id ): ?array {
        if ( $uid <= 0 || '' === $address_id || 'new' === $address_id ) {
            return null;
        }
        foreach ( $this->get_addresses( $uid ) as $entry ) {
            if ( (string) ( $entry['id'] ?? '' ) === $address_id ) {
                return $entry;
            }
        }
        return null;
    }

    private function apply_saved_address_to_checkout_data( array $target, array $entry, string $prefix ): array {
        $data = is_array( $entry['data'] ?? null ) ? $entry['data'] : [];
        $fields = 'shipping' === $prefix
            ? [ 'first_name', 'last_name', 'address_1', 'address_2', 'postcode', 'phone' ]
            : [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'postcode', 'phone', 'email' ];

        foreach ( $fields as $field ) {
            $key = $prefix . '_' . $field;
            if ( 'billing' === $prefix && 'email' === $field && ! empty( $target[ $key ] ) ) {
                continue;
            }
            $target[ $key ] = (string) ( $data[ $field ] ?? '' );
        }

        if ( 'shipping' === $prefix ) {
            // Invoice/company identity belongs to billing only. Clear stale values
            // that WooCommerce or the browser may have kept in the shipping form.
            $target['shipping_company'] = '';
            $target['shipping_email']   = '';
        }

        $district = '' !== trim( (string) ( $data['district'] ?? '' ) )
            ? (string) $data['district']
            : (string) ( $data['city'] ?? '' );
        $target[ $prefix . '_city' ]         = $district;
        $target[ $prefix . '_district' ]     = $district;
        $target[ $prefix . '_neighborhood' ] = (string) ( $data['neighborhood'] ?? '' );
        $target[ $prefix . '_state' ]        = (string) ( $data['state'] ?? '' );
        $target[ $prefix . '_country' ]      = $this->resolve_woocommerce_country( (string) ( $data['country'] ?? '' ) );
        return $target;
    }

    public function populate_posted_data_from_saved( $posted ): array {
        $posted = is_array( $posted ) ? $posted : [];
        if ( ! is_user_logged_in() ) {
            return $posted;
        }

        $uid        = $this->get_current_uid();
        $settings   = $this->cfg();
        $schema     = $this->checkout_schema( $settings );
        $billing_id = sanitize_text_field( wp_unslash( $_POST['codela_selected_address_id'] ?? '' ) );
        $shipping_id = sanitize_text_field( wp_unslash( $_POST['codela_shipping_address_id'] ?? '' ) );
        $billing    = $this->find_saved_address( $uid, $billing_id );

        if ( $billing && $this->address_supports_usage( $billing, 'billing' ) ) {
            $posted = $this->apply_saved_address_to_checkout_data( $posted, $billing, 'billing' );
            $inv = is_array( $billing['invoice'] ?? null ) ? $billing['invoice'] : [];
            if ( ! empty( $inv['customer_type'] ) ) {
                $posted['codela_customer_type'] = (string) $inv['customer_type'];
                $posted['codela_personal_id']   = $this->invoice_field_visible( $settings, 'personal_id', $schema ) ? (string) ( $inv['personal_id'] ?? '' ) : '';
                $posted['codela_business_id']   = $this->invoice_field_visible( $settings, 'business_id', $schema ) ? (string) ( $inv['business_id'] ?? '' ) : '';
                $posted['codela_tax_office']    = $this->invoice_field_visible( $settings, 'tax_office', $schema ) ? (string) ( $inv['tax_office'] ?? '' ) : '';
                $posted['codela_company_name']  = $this->invoice_field_visible( $settings, 'company_name', $schema ) ? (string) ( $inv['company_name'] ?? '' ) : '';
            }
        }

        if ( ! $this->allows_different_shipping_address() ) {
            $posted['ship_to_different_address'] = 0;
            return $posted;
        }

        if ( '' === $shipping_id ) {
            $shipping_id = $billing_id;
        }
        $shipping = $this->find_saved_address( $uid, $shipping_id );
        if ( $shipping && $this->address_supports_usage( $shipping, 'shipping' ) ) {
            $posted = $this->apply_saved_address_to_checkout_data( $posted, $shipping, 'shipping' );
            $posted['ship_to_different_address'] = ( '' !== $shipping_id && $shipping_id !== $billing_id ) ? 1 : 0;
        }

        return $posted;
    }

    public function populate_from_saved() {
        $_POST = $this->populate_posted_data_from_saved( $_POST );
    }

    public function apply_saved_shipping_to_order( $order, $data ): void {
        if (
            ! is_user_logged_in()
            || ! is_a( $order, 'WC_Order' )
            || ! $this->allows_different_shipping_address()
        ) {
            return;
        }

        $shipping_id = sanitize_text_field( wp_unslash( $_POST['codela_shipping_address_id'] ?? '' ) );
        if ( '' === $shipping_id ) {
            $shipping_id = sanitize_text_field( wp_unslash( $_POST['codela_selected_address_id'] ?? '' ) );
        }
        $entry = $this->find_saved_address( $this->get_current_uid(), $shipping_id );
        if ( ! $entry || ! $this->address_supports_usage( $entry, 'shipping' ) ) {
            return;
        }

        $this->apply_saved_shipping_entry_to_order( $order, $entry );
        update_user_meta( $this->get_current_uid(), self::DEFAULT_SHIPPING_KEY, $shipping_id );
    }

    private function apply_saved_shipping_entry_to_order( $order, array $entry ): void {
        $address = $this->apply_saved_address_to_checkout_data( [], $entry, 'shipping' );
        foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ] as $field ) {
            $setter = 'set_shipping_' . $field;
            $key    = 'shipping_' . $field;
            if ( method_exists( $order, $setter ) && array_key_exists( $key, $address ) ) {
                $order->$setter( (string) $address[ $key ] );
            }
        }
        $order->update_meta_data( '_codela_shipping_district', (string) ( $address['shipping_district'] ?? '' ) );
        $order->update_meta_data( '_codela_shipping_neighborhood', (string) ( $address['shipping_neighborhood'] ?? '' ) );
    }

    private function apply_blocks_saved_shipping_to_order( $order ): void {
        if ( ! $this->allows_different_shipping_address() ) {
            return;
        }

        $shipping_id = sanitize_text_field( (string) $this->get_blocks_field( 'codela/cp_shipping_address_id', $order ) );
        if ( '' === $shipping_id ) {
            return;
        }

        $uid = (int) $order->get_customer_id();
        if ( $uid <= 0 ) {
            $uid = $this->get_current_uid();
        }
        $entry = $this->find_saved_address( $uid, $shipping_id );
        if ( $entry && $this->address_supports_usage( $entry, 'shipping' ) ) {
            $this->apply_saved_shipping_entry_to_order( $order, $entry );
            if ( $uid > 0 ) {
                update_user_meta( $uid, self::DEFAULT_SHIPPING_KEY, $shipping_id );
            }
        }
    }

    private function apply_blocks_saved_billing_to_order( $order ): void {
        $billing_id = sanitize_text_field( (string) $this->get_blocks_field( 'codela/cp_billing_address_id', $order ) );
        if ( '' === $billing_id ) {
            return;
        }

        $uid = (int) $order->get_customer_id();
        if ( $uid <= 0 ) {
            $uid = $this->get_current_uid();
        }
        $entry = $this->find_saved_address( $uid, $billing_id );
        if ( ! $entry || ! $this->address_supports_usage( $entry, 'billing' ) ) {
            return;
        }

        $address = $this->apply_saved_address_to_checkout_data( [], $entry, 'billing' );
        foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'email' ] as $field ) {
            $setter = 'set_billing_' . $field;
            $key    = 'billing_' . $field;
            if ( method_exists( $order, $setter ) && array_key_exists( $key, $address ) ) {
                $order->$setter( (string) $address[ $key ] );
            }
        }
        $order->update_meta_data( '_codela_billing_district', (string) ( $address['billing_district'] ?? '' ) );
        $order->update_meta_data( '_codela_billing_neighborhood', (string) ( $address['billing_neighborhood'] ?? '' ) );
    }

    private function blocks_order_uses_local_pickup( $order ): bool {
        if ( ! is_object( $order ) || ! method_exists( $order, 'get_shipping_methods' ) ) {
            return false;
        }
        $pickup_method_ids = [ 'local_pickup', 'pickup_location' ];
        $pickup_utils      = '\Automattic\WooCommerce\StoreApi\Utilities\LocalPickupUtils';
        if ( class_exists( $pickup_utils ) && method_exists( $pickup_utils, 'get_local_pickup_method_ids' ) ) {
            try {
                $pickup_method_ids = array_values( array_unique( array_merge(
                    $pickup_method_ids,
                    array_map( 'strval', (array) $pickup_utils::get_local_pickup_method_ids() )
                ) ) );
            } catch ( \Throwable $e ) {
                // Woo shipping may not be initialized yet; the built-in IDs above
                // still cover classic and Blocks pickup methods.
            }
        }
        foreach ( (array) $order->get_shipping_methods() as $shipping_item ) {
            if ( is_object( $shipping_item ) && method_exists( $shipping_item, 'get_method_id' ) ) {
                $method_id = (string) $shipping_item->get_method_id();
                foreach ( $pickup_method_ids as $pickup_method_id ) {
                    if ( $method_id === $pickup_method_id || 0 === strpos( $method_id, $pickup_method_id . ':' ) ) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private function validate_blocks_selected_addresses( $order ): void {
        $uid = is_object( $order ) && method_exists( $order, 'get_customer_id' )
            ? (int) $order->get_customer_id()
            : 0;
        if ( $uid <= 0 ) {
            $uid = $this->get_current_uid();
        }
        if ( $uid <= 0 ) {
            return;
        }

        $contexts = [
            'billing' => 'codela/cp_billing_address_id',
        ];
        if ( $this->checkout_needs_shipping_address() && ! $this->blocks_order_uses_local_pickup( $order ) ) {
            $contexts['shipping'] = 'codela/cp_shipping_address_id';
        }

        foreach ( $contexts as $context => $field_id ) {
            $address_id = sanitize_text_field( (string) $this->get_blocks_field( $field_id, $order ) );
            // No saved ID means WooCommerce's native address form owns validation.
            if ( '' === $address_id ) {
                continue;
            }

            $entry = $this->find_saved_address( $uid, $address_id );
            if ( ! $entry || ! $this->address_supports_usage( $entry, $context ) ) {
                $this->throw_checkout_error(
                    $this->saved_address_validation_message(
                        [
                            'errors' => [
                                [
                                    'code'  => 'required',
                                    'label' => __( 'Address', 'codela-commerce-toolkit' ),
                                ],
                            ],
                        ],
                        $context
                    ),
                    'codela_saved_address_unavailable'
                );
            }

            $state = is_array( $entry['validation'][ $context ] ?? null )
                ? $entry['validation'][ $context ]
                : [];
            if ( empty( $state['valid'] ) ) {
                $this->throw_checkout_error(
                    $this->saved_address_validation_message( $state, $context ),
                    'codela_saved_address_incomplete'
                );
            }
        }
    }

    private function find_blocks_saved_invoice( $order ): array {
        if ( ! $order instanceof \WC_Order ) {
            return [];
        }
        $billing_id = sanitize_text_field( (string) $this->get_blocks_field( 'codela/cp_billing_address_id', $order ) );
        if ( '' === $billing_id ) {
            return [];
        }

        $uid = (int) $order->get_customer_id();
        if ( $uid <= 0 ) {
            $uid = $this->get_current_uid();
        }
        $entry = $this->find_saved_address( $uid, $billing_id );
        if ( ! $entry || ! $this->address_supports_usage( $entry, 'billing' ) ) {
            return [];
        }

        $invoice = is_array( $entry['invoice'] ?? null ) ? $entry['invoice'] : [];
        $invoice['customer_type'] = $this->saved_address_customer_type( $entry, $invoice );
        return $invoice;
    }

    /** Return the encrypted profile service, or null when the core is unavailable. */
    private function identity_profile_store() {
        if ( ! function_exists( 'codela_identity_profile_store' ) ) {
            return null;
        }
        $store = codela_identity_profile_store();
        return $store instanceof \Codela\Identity\IdentityProfileStore ? $store : null;
    }

    /** A canonical row is authoritative even when it is malformed or has no match. */
    private function canonical_identity_profiles_present( int $uid ) : bool {
        if ( $uid <= 0 || ! class_exists( '\Codela\Identity\IdentityProfileStore' ) ) {
            return false;
        }
        $rows = get_user_meta( $uid, \Codela\Identity\IdentityProfileStore::META_KEY, false );
        return is_array( $rows ) && ! empty( $rows );
    }

    private function identity_legacy_reader_enabled() : bool {
        return ! function_exists( 'codela_identity_legacy_reader_enabled' ) || codela_identity_legacy_reader_enabled();
    }

    /** Resolve the ISO issuing country without ever treating EU/GLOBAL as countries. */
    private function identity_profile_country( int $uid = 0, string $country = '' ) : string {
        if ( '' === trim( $country ) && isset( $_POST['billing_country'] ) ) {
            $country = sanitize_text_field( wp_unslash( (string) $_POST['billing_country'] ) );
        }
        if ( '' === trim( $country ) && $uid > 0 ) {
            $country = (string) get_user_meta( $uid, 'billing_country', true );
        }
        return $this->resolve_woocommerce_country( $country );
    }

    /**
     * Current-region profile tuple and AAD policy. The identifier type changes
     * with the site region, so a region change can never silently reinterpret or
     * auto-fill a profile captured under the old regional policy.
     *
     * @return array|\WP_Error
     */
    private function identity_profile_policy( string $customer_type, string $country, string $source ) {
        $customer_type = 'company' === $customer_type ? 'company' : 'individual';
        $scope         = 'company' === $customer_type ? 'business' : 'individual';
        $region        = $this->get_checkout_region();
        $country       = $this->identity_profile_country( 0, $country );
        if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
            return new \WP_Error( 'identity_profile_country_required', __( 'A valid billing country is required before identity information can be saved securely.', 'codela-commerce-toolkit' ) );
        }

        $types = [
            'TR'     => [ 'individual' => 'tckn',            'business' => 'vkn' ],
            'EU'     => [ 'individual' => 'national_id',     'business' => 'vat' ],
            'US'     => [ 'individual' => 'ssn_like',        'business' => 'ein' ],
            'GLOBAL' => [ 'individual' => 'personal_tax_id', 'business' => 'company_tax_id' ],
        ];
        $region = isset( $types[ $region ] ) ? $region : 'GLOBAL';
        $identifier_type = $types[ $region ][ $scope ];
        $capture_purpose = 'individual' === $scope
            ? sanitize_key( (string) ( $this->cfg()['personal_id_capture_purpose'] ?? '' ) )
            : 'business_invoice_legal_requirement';
        if ( '' === $capture_purpose ) {
            return new \WP_Error( 'identity_profile_capture_purpose_required', __( 'A personal ID collection purpose must be selected before identity information can be saved.', 'codela-commerce-toolkit' ) );
        }

        return [
            'scope'                     => $scope,
            'identifier_type'           => $identifier_type,
            'issuing_country'           => $country,
            'region'                    => $region,
            'capture_purpose'           => $capture_purpose,
            'retention_class'           => 'customer_saved_invoice_profile',
            'validation_profile_version'=> strtolower( $region . '-' . $identifier_type . '-v1' ),
            'source'                    => in_array( $source, [ 'profile', 'address', 'checkout' ], true ) ? $source : 'profile',
        ];
    }

    /**
     * Resolve one canonical opaque reference, enforcing its current tuple and
     * capture region before decrypting it. Any mismatch is a hard, empty result.
     *
     * @return array{value:string,profile_id:string,canonical:bool,error:bool}
     */
    private function resolve_identity_profile_reference( int $uid, string $profile_id, string $customer_type, string $country, string $purpose ) : array {
        $empty = [ 'value' => '', 'profile_id' => $profile_id, 'canonical' => true, 'error' => false ];
        $store = $this->identity_profile_store();
        if ( $uid <= 0 || ! $store ) {
            $empty['error'] = true;
            return $empty;
        }
        $policy = $this->identity_profile_policy( $customer_type, $country, 'profile' );
        if ( is_wp_error( $policy ) ) {
            $empty['error'] = true;
            return $empty;
        }
        $descriptor = $store->get( $uid, $profile_id );
        if ( is_wp_error( $descriptor ) ) {
            $empty['error'] = true;
            return $empty;
        }
        foreach ( [ 'scope', 'identifier_type', 'issuing_country', 'capture_purpose', 'retention_class', 'validation_profile_version' ] as $field ) {
            if ( (string) ( $descriptor[ $field ] ?? '' ) !== (string) $policy[ $field ] ) {
                $empty['error'] = true;
                return $empty;
            }
        }
        if ( (string) ( $descriptor['site_region_at_capture'] ?? '' ) !== (string) $policy['region'] ) {
            // Region changes never auto-fill an older identity profile.
            return $empty;
        }
        $opened = $store->resolve( $uid, $profile_id, $purpose );
        if ( is_wp_error( $opened ) ) {
            $empty['error'] = true;
            return $empty;
        }
        $value = $opened->reveal();
        $empty['value'] = 'company' === $customer_type
            ? $this->sanitize_company_tax_id( $value )
            : $this->sanitize_personal_tax_id( $value );
        return $empty;
    }

    /**
     * Resolve by current tuple. Canonical metadata is authoritative: malformed,
     * missing-match and decrypt failures never fall through to plaintext aliases.
     * Legacy fallback is allowed only when no canonical document exists at all.
     *
     * @return array{value:string,profile_id:string,canonical:bool,error:bool}
     */
    private function resolve_identity_profile_value( int $uid, string $customer_type, string $country, string $purpose ) : array {
        $empty = [ 'value' => '', 'profile_id' => '', 'canonical' => false, 'error' => false ];
        if ( $uid <= 0 ) {
            return $empty;
        }
        $policy = $this->identity_profile_policy( $customer_type, $country, 'profile' );
        $has_canonical = $this->canonical_identity_profiles_present( $uid );
        if ( $has_canonical ) {
            $empty['canonical'] = true;
            $store = $this->identity_profile_store();
            if ( ! $store || is_wp_error( $policy ) ) {
                $empty['error'] = true;
                return $empty;
            }
            $found = $store->find( $uid, $policy['scope'], $policy['identifier_type'], $policy['issuing_country'] );
            if ( is_wp_error( $found ) ) {
                $empty['error'] = true;
                return $empty;
            }
            if ( ! is_array( $found ) ) {
                return $empty;
            }
            return $this->resolve_identity_profile_reference(
                $uid,
                (string) $found['identity_profile_id'],
                $customer_type,
                $policy['issuing_country'],
                $purpose
            );
        }

        if ( ! $this->identity_legacy_reader_enabled() ) {
            return $empty;
        }
        $keys = 'company' === $customer_type
            ? [ 'codela_business_id', 'codela_vkn' ]
            : [ 'codela_personal_id', 'codela_tckn' ];
        foreach ( $keys as $key ) {
            $raw = (string) get_user_meta( $uid, $key, true );
            if ( '' === $raw ) {
                continue;
            }
            $empty['value'] = 'company' === $customer_type
                ? $this->sanitize_company_tax_id( $raw )
                : $this->sanitize_personal_tax_id( $raw );
            break;
        }
        return $empty;
    }

    /**
     * Resolve the identity attached to a saved address. A stored opaque reference
     * wins. Without a reference, a canonical profile may be matched in memory;
     * plaintext address/user aliases are considered only while no canonical
     * profile document exists and the legacy reader remains enabled.
     *
     * @return array{value:string,profile_id:string,canonical:bool,error:bool}
     */
    private function resolve_saved_address_identity( int $uid, array $address, string $customer_type, string $country, string $purpose ) : array {
        $profile_id = sanitize_text_field( (string) ( $address[ self::IDENTITY_PROFILE_REF_KEY ] ?? '' ) );
        if ( '' !== $profile_id ) {
            return $this->resolve_identity_profile_reference( $uid, $profile_id, $customer_type, $country, $purpose );
        }

        if ( $this->canonical_identity_profiles_present( $uid ) ) {
            return $this->resolve_identity_profile_value( $uid, $customer_type, $country, $purpose );
        }

        $empty = [ 'value' => '', 'profile_id' => '', 'canonical' => false, 'error' => false ];
        if ( ! $this->identity_legacy_reader_enabled() ) {
            return $empty;
        }
        $fields = is_array( $address['fields'] ?? null ) ? $address['fields'] : [];
        $key    = 'company' === $customer_type ? 'codela_business_id' : 'codela_personal_id';
        $raw    = (string) ( $fields[ $key ] ?? '' );
        if ( '' !== $raw ) {
            $empty['value'] = 'company' === $customer_type
                ? $this->sanitize_company_tax_id( $raw )
                : $this->sanitize_personal_tax_id( $raw );
            return $empty;
        }
        return $this->resolve_identity_profile_value( $uid, $customer_type, $country, $purpose );
    }

    /**
     * Create/update the one profile allowed for the current tuple. Existing
     * legacy aliases are neither changed nor deleted; canonical presence makes
     * them ineligible as a read fallback.
     *
     * @return array|null|\WP_Error Safe descriptor, null for an empty value.
     */
    private function upsert_identity_profile( int $uid, string $customer_type, string $value, string $country, string $source ) {
        if ( $uid <= 0 || '' === $value ) {
            return null;
        }
        if ( get_user_meta( $uid, 'codela_identity_profile_legal_hold', true ) ) {
            return new \WP_Error( 'identity_profile_legal_hold', __( 'The saved identity profile is under a documented legal hold and cannot be changed.', 'codela-commerce-toolkit' ) );
        }
        $store = $this->identity_profile_store();
        if ( ! $store ) {
            return new \WP_Error( 'identity_profile_store_unavailable', __( 'Encrypted identity profile storage is unavailable.', 'codela-commerce-toolkit' ) );
        }
        $policy = $this->identity_profile_policy( $customer_type, $country, $source );
        if ( is_wp_error( $policy ) ) {
            return $policy;
        }
        $found = $store->find( $uid, $policy['scope'], $policy['identifier_type'], $policy['issuing_country'] );
        if ( is_wp_error( $found ) ) {
            return $found;
        }
        if ( is_array( $found ) ) {
            if ( (string) ( $found['site_region_at_capture'] ?? '' ) !== (string) $policy['region'] ) {
                return new \WP_Error( 'identity_profile_region_conflict', __( 'The saved identity belongs to a different store region and cannot be reused automatically.', 'codela-commerce-toolkit' ) );
            }
            $policy_matches = true;
            foreach ( [ 'capture_purpose', 'retention_class', 'validation_profile_version' ] as $policy_field ) {
                if ( (string) ( $found[ $policy_field ] ?? '' ) !== (string) $policy[ $policy_field ] ) {
                    $policy_matches = false;
                    break;
                }
            }
            $opened = $store->resolve( $uid, (string) $found['identity_profile_id'], 'profile_write_compare' );
            if ( is_wp_error( $opened ) ) {
                return $opened;
            }
            if ( $policy_matches && hash_equals( $opened->reveal(), $value ) ) {
                return $found;
            }
            return $store->update(
                $uid,
                (string) $found['identity_profile_id'],
                (int) $found['revision'],
                $value,
                $policy
            );
        }
        return $store->create( $uid, $value, $policy );
    }

    /** Return an opaque address reference after securely persisting its value. */
    private function identity_profile_reference_for_write( int $uid, string $customer_type, string $value, string $country, string $source = 'address' ) {
        $saved = $this->upsert_identity_profile( $uid, $customer_type, $value, $country, $source );
        if ( is_wp_error( $saved ) || null === $saved ) {
            return $saved;
        }
        $profile_id = (string) ( $saved['identity_profile_id'] ?? '' );
        $store      = $this->identity_profile_store();
        $opened     = $store && '' !== $profile_id
            ? $store->resolve( $uid, $profile_id, 'profile_write_verify' )
            : new \WP_Error( 'identity_profile_write_verify_failed', 'Identity profile verification is unavailable.' );
        if ( is_wp_error( $opened ) || ! hash_equals( $value, $opened->reveal() ) ) {
            return new \WP_Error( 'identity_profile_write_verify_failed', __( 'The encrypted identity profile could not be verified after saving.', 'codela-commerce-toolkit' ) );
        }
        return $profile_id;
    }

    /** The checkout consent is separate from the ordinary "save address" opt-in. */
    private function checkout_tax_profile_opted_in() : bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The checkout nonce is verified by WooCommerce before its save hooks run.
        return ! empty( $_POST['codela_save_tax_profile'] );
    }

    /**
     * Keep an already-consented opaque reference when checkout edits its address,
     * but only while it still belongs to the same current type/country/region.
     * This is a read/validation operation: it never creates or updates a profile.
     */
    private function existing_checkout_address_profile_reference( int $uid, string $address_id, string $customer_type, string $country ) : string {
        if ( $uid <= 0 || '' === $address_id || 'wc_billing' === $address_id ) {
            return '';
        }

        foreach ( self::ab_get_addresses( $uid ) as $address ) {
            if ( (string) ( $address['id'] ?? '' ) !== $address_id ) {
                continue;
            }
            $stored_type = 'company' === (string) ( $address['type'] ?? '' ) ? 'company' : 'individual';
            if ( $stored_type !== $customer_type ) {
                return '';
            }
            $profile_id = sanitize_text_field( (string) ( $address[ self::IDENTITY_PROFILE_REF_KEY ] ?? '' ) );
            if ( '' === $profile_id ) {
                return '';
            }
            $store  = $this->identity_profile_store();
            $policy = $this->identity_profile_policy( $customer_type, $country, 'profile' );
            if ( ! $store || is_wp_error( $policy ) ) {
                return '';
            }
            $descriptor = $store->get( $uid, $profile_id );
            if ( is_wp_error( $descriptor ) ) {
                return '';
            }
            foreach ( [ 'scope', 'identifier_type', 'issuing_country' ] as $field ) {
                if ( (string) ( $descriptor[ $field ] ?? '' ) !== (string) $policy[ $field ] ) {
                    return '';
                }
            }
            return (string) ( $descriptor['site_region_at_capture'] ?? '' ) === (string) $policy['region'] ? $profile_id : '';
        }

        return '';
    }

    private function send_identity_profile_write_error( $error ) : void {
        $code = is_wp_error( $error ) ? sanitize_key( (string) $error->get_error_code() ) : 'identity_profile_write_failed';
        wp_send_json_error( [
            'message' => __( 'Identity information could not be saved securely. Please reload and try again.', 'codela-commerce-toolkit' ),
            'code'    => $code,
        ], 409 );
    }

    /** Remove every known identity plaintext alias from an address payload. */
    private static function strip_address_identity_plaintext( array $fields ) : array {
        $identity_keys = [
            'codela_personal_id',
            'codela_business_id',
            'codela_tckn',
            'codela_vkn',
            'personal_id',
            'business_id',
            'personal_tax_id',
            'company_tax_number',
            'business_tax_id',
            'tckn',
            'vkn',
            '_billing_tckn',
            '_billing_tc_number',
            '_billing_tc_kimlik_no',
            '_billing_tax_number',
            '_billing_vergi_no',
            '_billing_vergi_nosu',
            '_billing_vergi_numara',
            'codela/cp_personal_id',
            'codela/cp_business_id',
            '_wc_other/codela/cp_personal_id',
            '_wc_other/codela/cp_business_id',
        ];
        foreach ( array_keys( $fields ) as $key ) {
            if ( in_array( strtolower( trim( (string) $key ) ), $identity_keys, true ) ) {
                unset( $fields[ $key ] );
            }
        }
        return $fields;
    }

    /**
     * Resolve a customer's saved profile identity, already sanitized. Used by
     * resolve-on-mask so plaintext never travels to the browser. Canonical
     * profiles are authoritative; legacy usermeta is consulted only when the
     * canonical document does not exist and the legacy reader remains enabled.
     *
     * @return array{personal_id:string,business_id:string,customer_type:string,personal_profile_id:string,business_profile_id:string}
     */
    private function resolve_saved_profile_identity( $order ) : array {
        $uid   = ( $order instanceof \WC_Order ) ? (int) $order->get_customer_id() : 0;
        if ( $uid <= 0 ) { $uid = $this->get_current_uid(); }
        $empty = [ 'personal_id' => '', 'business_id' => '', 'customer_type' => '', 'personal_profile_id' => '', 'business_profile_id' => '' ];
        if ( $uid <= 0 ) { return $empty; }

        $country = $order instanceof \WC_Order
            ? (string) $order->get_billing_country()
            : $this->identity_profile_country( $uid );
        $personal = $this->resolve_identity_profile_value( $uid, 'individual', $country, 'checkout_profile_resolve' );
        $business = $this->resolve_identity_profile_value( $uid, 'company', $country, 'checkout_profile_resolve' );
        $type     = (string) get_user_meta( $uid, 'codela_customer_type', true );

        return [
            'personal_id'   => (string) $personal['value'],
            'business_id'   => (string) $business['value'],
            'customer_type' => in_array( $type, [ 'individual', 'company' ], true ) ? $type : '',
            'personal_profile_id' => (string) $personal['profile_id'],
            'business_profile_id' => (string) $business['profile_id'],
        ];
    }

    /**
     * C1 resolve-on-mask for posted identity values. If a posted value is a masked
     * placeholder (an unchanged hardened prefill), substitute the customer's real
     * saved value resolved server-side; otherwise return the input untouched. The
     * caller sanitizes as usual afterwards. This keeps a mask from ever being
     * validated, stored to an order, or written back into the saved profile.
     *
     * @param string $raw  Unslashed posted value.
     * @param string $kind 'personal' | 'business'.
     */
    private function unmask_posted_identity( string $raw, string $kind ) : string {
        if ( ! $this->identity_input_is_masked_placeholder( $raw ) ) {
            return $raw;
        }
        $resolved = $this->resolve_saved_profile_identity( null );
        return 'business' === $kind ? $resolved['business_id'] : $resolved['personal_id'];
    }

    /**
     * P1.4 resolve-on-mask for a per-ADDRESS identity value (address book saves).
     * A masked value means "keep this address's saved identity". Because the
     * address book stores identity per address (not in user meta), resolve from
     * the EXISTING saved address by id; fall back to the user's profile identity
     * for a brand-new address. Never lets a mask be stored.
     *
     * @param string $raw
     * @param string $kind 'personal' | 'business'.
     */
    private function unmask_address_identity( string $raw, string $kind, int $uid, string $address_id ) : string {
        if ( ! $this->identity_input_is_masked_placeholder( $raw ) ) {
            return $raw;
        }
        $entry = ( $uid > 0 && '' !== $address_id ) ? $this->find_saved_address( $uid, $address_id ) : null;
        if ( is_array( $entry ) ) {
            $inv = is_array( $entry['invoice'] ?? null ) ? $entry['invoice'] : [];
            return 'business' === $kind ? (string) ( $inv['business_id'] ?? '' ) : (string) ( $inv['personal_id'] ?? '' );
        }
        $resolved = $this->resolve_saved_profile_identity( null );
        return 'business' === $kind ? $resolved['business_id'] : $resolved['personal_id'];
    }

    /**
     * P1.4 (C2): mask the identity number WC core would otherwise auto-fill from
     * the customer's user meta when rendering the classic checkout field value
     * (WC_Checkout::get_value falls back to customer meta for custom fields).
     * Returning a non-null value short-circuits that raw fallback. A posted value
     * (e.g. a validation re-render) is left to WooCommerce. The masked value is
     * resolved server-side on submit (resolve-on-mask).
     *
     * @param mixed  $value
     * @param string $input
     * @return mixed
     */
    public function mask_checkout_identity_value( $value, $input ) {
        if ( 'codela_personal_id' !== $input && 'codela_business_id' !== $input ) {
            return $value;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only presence check; the value is not used, only whether the field was posted.
        if ( isset( $_POST[ $input ] ) ) {
            return $value;
        }
        $uid = get_current_user_id();
        if ( $uid <= 0 ) {
            return $value;
        }
        $resolved = $this->resolve_saved_profile_identity( null );
        $raw = 'codela_business_id' === $input
            ? (string) $resolved['business_id']
            : (string) $resolved['personal_id'];
        return codela_mask_identifier( $raw );
    }

    public function save_new_address( $uid, $posted ) {
        if ( empty( $_POST['codela_save_address'] ) || empty( $uid ) ) return;
        $sel = sanitize_key( wp_unslash( $_POST['codela_selected_address_id'] ?? '' ) );

        if ( $sel !== 'new' && ! empty( $sel ) ) {
            $this->update_existing_address_from_checkout( (int) $uid, (string) $sel );
            return;
        }

        $label = sanitize_text_field( wp_unslash( $_POST['codela_address_label'] ?? '' ) );
        $ctype = sanitize_key( wp_unslash( $_POST['codela_customer_type'] ?? 'individual' ) );
        if ( $ctype !== 'company' ) { $ctype = 'individual'; }

        $fields = $this->collect_checkout_fields( $ctype );
        if ( ! $this->checkout_tax_fields_valid_for_storage( $fields, $ctype ) ) {
            return;
        }
        $profile_value = 'company' === $ctype
            ? $this->sanitize_company_tax_id( (string) ( $fields['codela_business_id'] ?? '' ) )
            : $this->sanitize_personal_tax_id( (string) ( $fields['codela_personal_id'] ?? '' ) );
        $identity_profile_id = '';
        if ( $this->checkout_tax_profile_opted_in() && '' !== $profile_value ) {
            $identity_profile_id = $this->identity_profile_reference_for_write(
                (int) $uid,
                $ctype,
                $profile_value,
                (string) ( $fields['billing_country'] ?? '' ),
                'address'
            );
            if ( is_wp_error( $identity_profile_id ) ) {
                return;
            }
        }
        // A normal checkout address save never persists the order identifier.
        // With separate consent it stores only the opaque encrypted-profile ref.
        $fields = self::strip_address_identity_plaintext( $fields );
        $new_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : ( 'addr_' . uniqid() );

        $addresses = self::ab_get_addresses( (int) $uid );
        $max = (int) ( $this->cfg()['max_saved_addresses'] ?? 5 );
        if ( $max > 0 && count( $addresses ) >= $max ) {
            return;
        }
        foreach ( $addresses as &$a ) {
            if ( ( $a['type'] ?? 'individual' ) !== $ctype ) continue;
            if ( $ctype === 'individual' ) $a['is_default_individual'] = false;
            if ( $ctype === 'company' )    $a['is_default_company']    = false;
        }
        unset( $a );

        $addresses[] = [
            'id'                    => $new_id,
            'label'                 => $label !== '' ? $label : ( $ctype === 'company' ? __( 'Work', 'codela-commerce-toolkit' ) : __( 'Home', 'codela-commerce-toolkit' ) ),
            'type'                  => $ctype,
            'is_default_individual' => ( $ctype === 'individual' ),
            'is_default_company'    => ( $ctype === 'company' ),
            'usage'                 => [ 'billing', 'shipping' ],
            'is_default_shipping'   => empty( $this->get_default_shipping_address_id( (int) $uid ) ),
            self::IDENTITY_PROFILE_REF_KEY => (string) $identity_profile_id,
            'fields'                => $fields,
        ];
        self::ab_save_addresses( (int) $uid, $addresses );
        $this->set_default_address_for_type( (int) $uid, $ctype, (string) $new_id );
        $this->sync_default_to_wc( (int) $uid, $addresses );

        foreach ( $fields as $k => $v ) {
            if ( strpos( $k, 'billing_' ) === 0 ) update_user_meta( (int) $uid, $k, $v );
        }
        update_user_meta( (int) $uid, 'codela_customer_type', $ctype );
    }

    /** Collects billing + e-invoice fields from POST */
    private function collect_checkout_fields( string $ctype ) : array {
        return [
            'billing_first_name'   => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_first_name']   ?? '' ) ) ),
            'billing_last_name'    => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_last_name']    ?? '' ) ) ),
            'billing_phone'        => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_phone']        ?? '' ) ) ),
            'billing_email'        => sanitize_email( wp_unslash( (string) ( $_POST['billing_email']        ?? '' ) ) ),
            'billing_country'      => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_country']      ?? '' ) ) ),
            'billing_state'        => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_state']        ?? '' ) ) ),
            'billing_city'         => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_city']         ?? '' ) ) ),
            'billing_neighborhood' => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_neighborhood'] ?? '' ) ) ),
            'billing_district'     => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_district']     ?? '' ) ) ),
            'billing_postcode'     => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_postcode']     ?? '' ) ) ),
            'billing_address_1'    => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_address_1']    ?? '' ) ) ),
            'billing_address_2'    => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_address_2']    ?? '' ) ) ),
            'codela_customer_type' => $ctype,
            // P1.4: unmask before storage so a masked prefill is never written back
            // into the saved address / profile as the mask itself.
            'codela_personal_id'   => sanitize_text_field( $this->unmask_posted_identity( sanitize_text_field( wp_unslash( (string) ( $_POST['codela_personal_id']  ?? '' ) ) ), 'personal' ) ),
            'codela_business_id'   => sanitize_text_field( $this->unmask_posted_identity( sanitize_text_field( wp_unslash( (string) ( $_POST['codela_business_id']  ?? '' ) ) ), 'business' ) ),
            'codela_tax_office'    => sanitize_text_field( wp_unslash( (string) ( $_POST['codela_tax_office']    ?? '' ) ) ),
            'codela_company_name'  => sanitize_text_field( wp_unslash( (string) ( $_POST['codela_company_name']  ?? '' ) ) ),
        ];
    }

    private function checkout_tax_fields_valid_for_storage( array $fields, string $ctype ) : bool {
        if ( 'company' === $ctype ) {
            $business_id = $this->sanitize_company_tax_id( (string) ( $fields['codela_business_id'] ?? '' ) );
            return '' === $business_id || $this->is_valid_company_tax_id( $business_id );
        }

        $personal_id = $this->sanitize_personal_tax_id( (string) ( $fields['codela_personal_id'] ?? '' ) );
        return '' === $personal_id || $this->is_valid_personal_tax_id( $personal_id );
    }

    private function update_existing_address_from_checkout( int $uid, string $address_id ) : void {
        if ( $uid <= 0 || $address_id === '' ) return;
        $new_label = sanitize_text_field( wp_unslash( (string) ( $_POST['codela_address_label'] ?? '' ) ) );
        $ctype     = sanitize_key( wp_unslash( $_POST['codela_customer_type'] ?? 'individual' ) );
        if ( $ctype !== 'company' ) { $ctype = 'individual'; }

        $fields  = $this->collect_checkout_fields( $ctype );
        if ( ! $this->checkout_tax_fields_valid_for_storage( $fields, $ctype ) ) {
            return;
        }
        $profile_value = 'company' === $ctype
            ? $this->sanitize_company_tax_id( (string) ( $fields['codela_business_id'] ?? '' ) )
            : $this->sanitize_personal_tax_id( (string) ( $fields['codela_personal_id'] ?? '' ) );
        $country = (string) ( $fields['billing_country'] ?? '' );
        if ( $this->checkout_tax_profile_opted_in() && '' !== $profile_value ) {
            $identity_profile_id = $this->identity_profile_reference_for_write(
                $uid,
                $ctype,
                $profile_value,
                $country,
                'address'
            );
            if ( is_wp_error( $identity_profile_id ) ) {
                return;
            }
        } else {
            // Editing an address without the separate identity opt-in may retain
            // its existing compatible reference, but may not change its value.
            $identity_profile_id = $this->existing_checkout_address_profile_reference(
                $uid,
                $address_id,
                $ctype,
                $country
            );
        }
        $fields = self::strip_address_identity_plaintext( $fields );
        if ( 'wc_billing' === $address_id ) {
            foreach ( $fields as $key => $value ) {
                if ( strpos( $key, 'billing_' ) === 0 ) {
                    update_user_meta( $uid, $key, (string) $value );
                }
            }
            update_user_meta( $uid, 'codela_customer_type', $ctype );
            return;
        }

        $list    = self::ab_get_addresses( $uid );
        $updated = false;
        foreach ( $list as &$a ) {
            if ( (string) ( $a['id'] ?? '' ) !== $address_id ) continue;
            if ( $new_label !== '' ) $a['label'] = $new_label;
            $a['type']   = $ctype;
            $a[ self::IDENTITY_PROFILE_REF_KEY ] = (string) $identity_profile_id;
            // Without the separate tax-profile opt-in, an ordinary checkout edit
            // may not silently purge a legacy identifier. Preserve the existing
            // source bytes; incoming fields are already stripped. An opted-in
            // write has been sealed and read-back verified above, so the optional
            // address copy may then be removed as part of that explicit action.
            $existing_fields = is_array( $a['fields'] ?? null ) ? $a['fields'] : [];
            if ( $this->checkout_tax_profile_opted_in() ) {
                $existing_fields = self::strip_address_identity_plaintext( $existing_fields );
            }
            $a['fields'] = array_merge( $existing_fields, $fields );
            $updated     = true;
            break;
        }
        unset( $a );
        if ( $updated ) self::ab_save_addresses( $uid, $list );
    }

    /* ─────────────────────────────────────────────────────────────
       AJAX
    ───────────────────────────────────────────────────────────── */
    private function require_ajax_auth() : void {
        if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
            wp_send_json_error( [ 'message' => __( 'not_logged_in', 'codela-commerce-toolkit' ) ], 401 );
        }
        if ( ! check_ajax_referer( 'codela_cp_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'bad_nonce', 'codela-commerce-toolkit' ) ], 403 );
        }
    }

    public function ajax_list() {
        $this->require_ajax_auth();
        wp_send_json_success( ['addresses' => $this->address_public_summaries( $this->get_addresses( get_current_user_id() ) )] );
    }

    public function ajax_get_address() {
        $this->require_ajax_auth();
        $id = sanitize_text_field( wp_unslash( $_POST['address_id'] ?? '' ) );
        if ( '' === $id ) {
            wp_send_json_error( [ 'message' => __( 'missing_address_id', 'codela-commerce-toolkit' ) ], 400 );
        }

        foreach ( $this->get_addresses( get_current_user_id() ) as $address ) {
            if ( (string) ( $address['id'] ?? '' ) === $id ) {
                wp_send_json_success( [ 'address' => $this->address_for_client( $address ) ] );
            }
        }

        wp_send_json_error( [ 'message' => __( 'address_not_found', 'codela-commerce-toolkit' ) ], 404 );
    }


    public function ajax_myaccount_save() {
        $this->require_ajax_auth();
        $uid = get_current_user_id();

        $payload = isset( $_POST['address'] ) ? wp_strip_all_tags( wp_unslash( $_POST['address'] ) ) : '';
        $addr    = is_string( $payload ) ? json_decode( $payload, true ) : [];
        if ( ! is_array( $addr ) ) wp_send_json_error( ['message' => __( 'bad_payload', 'codela-commerce-toolkit' )], 400 );

        $id   = sanitize_text_field( (string) ( $addr['id'] ?? '' ) );
        if ( $id === '' ) $id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : (string) time();

        $type = sanitize_key( (string) ( $addr['type'] ?? ( $addr['invoice']['customer_type'] ?? 'individual' ) ) );
        if ( $type !== 'company' ) { $type = 'individual'; }

        $data = is_array( $addr['data'] ?? null ) ? $addr['data'] : [];
        $inv  = is_array( $addr['invoice'] ?? null ) ? $addr['invoice'] : [];
        $usage = self::normalize_address_usage( $addr['usage'] ?? [ 'billing', 'shipping' ] );
        $uses_billing = in_array( 'billing', $usage, true );

        $settings = $this->cfg();
        $schema = $this->checkout_schema( $settings );
        // P1.4: resolve a masked "on file" value back to this address's real
        // identity so saving an unchanged edit never wipes it.
        $tckn = $this->sanitize_personal_tax_id( $this->unmask_address_identity( (string) ( $inv['personal_id'] ?? '' ), 'personal', $uid, $id ) );
        $vkn  = $this->sanitize_company_tax_id( $this->unmask_address_identity( (string) ( $inv['business_id'] ?? '' ), 'business', $uid, $id ) );
        $tax_office = sanitize_text_field( (string) ( $inv['tax_office'] ?? '' ) );
        $company_name = sanitize_text_field( (string) ( $inv['company_name'] ?? '' ) );

        if ( 'company' === $type ) {
            $tckn = '';
            $inv['personal_id'] = '';
            $inv['business_id'] = $this->invoice_field_visible( $settings, 'business_id', $schema ) ? $vkn : '';
            $inv['tax_office']  = $this->invoice_field_visible( $settings, 'tax_office', $schema ) ? $tax_office : '';
            $inv['company_name'] = $this->invoice_field_visible( $settings, 'company_name', $schema ) ? $company_name : '';
        } else {
            $vkn = '';
            $inv['personal_id']  = $this->invoice_field_visible( $settings, 'personal_id', $schema ) ? $tckn : '';
            $inv['business_id']  = '';
            $inv['tax_office']   = '';
            $inv['company_name'] = '';
        }
        $inv['customer_type'] = $type;

        $data['country'] = $this->resolve_woocommerce_country( (string) ( $data['country'] ?? '' ) );

        $district = (string) ( $data['district'] ?? '' );
        if ( '' === $district ) {
            $district = (string) ( $data['city'] ?? '' );
        }
        $data['city']     = $district;
        $data['district'] = $district;

        $validation = $this->saved_address_validation( $data, $inv, $type, $usage );
        $this->send_saved_address_validation_error( $validation );

        $profile_value = $uses_billing
            ? ( 'company' === $type ? (string) ( $inv['business_id'] ?? '' ) : (string) ( $inv['personal_id'] ?? '' ) )
            : '';
        $identity_profile_id = $this->identity_profile_reference_for_write(
            $uid,
            $type,
            $profile_value,
            (string) ( $data['country'] ?? '' ),
            'address'
        );
        if ( is_wp_error( $identity_profile_id ) ) {
            $this->send_identity_profile_write_error( $identity_profile_id );
        }

        $fields = self::sanitize_fields( [
            'billing_first_name'      => (string) ( $data['first_name'] ?? '' ),
            'billing_last_name'       => (string) ( $data['last_name'] ?? '' ),
            'billing_company'         => (string) ( $data['company'] ?? '' ),
            'billing_address_1'       => (string) ( $data['address_1'] ?? '' ),
            'billing_address_2'       => (string) ( $data['address_2'] ?? '' ),
            'billing_city'            => (string) ( $data['city'] ?? '' ),
            'billing_state'           => (string) ( $data['state'] ?? '' ),
            'billing_postcode'        => (string) ( $data['postcode'] ?? '' ),
            'billing_country'         => (string) ( $data['country'] ?? '' ),
            'billing_phone'           => (string) ( $data['phone'] ?? '' ),
            'billing_email'           => (string) ( $data['email'] ?? '' ),
            'billing_neighborhood'    => (string) ( $data['neighborhood'] ?? '' ),
            'billing_district'        => $district,
            'codela_customer_type'    => $type,
            'codela_tax_office'       => (string) ( $inv['tax_office'] ?? '' ),
            'codela_company_name'     => (string) ( $inv['company_name'] ?? '' ),
        ] );

        $label     = self::normalize_label( (string) ( $addr['label'] ?? '' ) );
        $addresses = self::ab_get_addresses( $uid );
        $found     = false;

        foreach ( $addresses as &$a ) {
            if ( (string) ( $a['id'] ?? '' ) !== $id ) continue;
            $a['label']  = $label;
            $a['type']   = $type;
            $a['usage']  = $usage;
            $a[ self::IDENTITY_PROFILE_REF_KEY ] = (string) $identity_profile_id;
            $existing_fields = self::strip_address_identity_plaintext( is_array( $a['fields'] ?? null ) ? $a['fields'] : [] );
            $a['fields'] = array_merge( $existing_fields, $fields );
            $found = true;
            break;
        }
        unset( $a );

        if ( ! $found ) {
            $max = (int) ( $this->cfg()['max_saved_addresses'] ?? 5 );
            if ( $max > 0 && count( $addresses ) >= $max ) {
                wp_send_json_error( ['message' => __( 'max_reached', 'codela-commerce-toolkit' ), 'max' => $max], 400 );
            }
            $addresses[] = [
                'id'                    => $id,
                'label'                 => $label,
                'type'                  => $type,
                'is_default_individual' => false,
                'is_default_company'    => false,
                'usage'                 => $usage,
                'is_default_shipping'   => false,
                self::IDENTITY_PROFILE_REF_KEY => (string) $identity_profile_id,
                'fields'                => $fields,
            ];
        }

        $this->ensure_defaults( $addresses );
        self::ab_save_addresses( $uid, $addresses );
        $this->sync_default_to_wc( $uid, $addresses );
        $this->cached_list = null;
        $this->list_fetched = false;
        wp_send_json_success( ['list' => array_map( [ $this, 'address_for_client' ], $this->get_addresses( $uid ) )] );
    }

    public function ajax_myaccount_delete() {
        $this->require_ajax_auth();
        $uid = get_current_user_id();
        $id  = sanitize_text_field( wp_unslash( $_POST['address_id'] ?? '' ) );
        if ( $id === '' ) wp_send_json_error( ['message' => __( 'missing_id', 'codela-commerce-toolkit' )], 400 );

        if ( count( $this->get_addresses( $uid ) ) <= 1 ) {
            wp_send_json_error( ['message' => __( 'last_address', 'codela-commerce-toolkit' )], 400 );
        }

        $addresses = array_values( array_filter(
            self::ab_get_addresses( $uid ),
            function( $a ) use ( $id ) {
                return (string) ( $a['id'] ?? '' ) !== $id;
            }
        ) );

        $this->ensure_defaults( $addresses );
        self::ab_save_addresses( $uid, $addresses );
        $this->sync_default_to_wc( $uid, $addresses );
        $this->cached_list = null;
        $this->list_fetched = false;
        wp_send_json_success( ['list' => array_map( [ $this, 'address_for_client' ], $this->get_addresses( $uid ) )] );
    }

    /** User-owned revocation of every optional saved identity/profile copy. */
    public function ajax_myaccount_remove_identity() {
        $this->require_ajax_auth();
        $uid  = get_current_user_id();
        $user = $uid > 0 ? get_userdata( $uid ) : false;
        if ( ! $user || ! function_exists( 'codela_privacy_erase_identity_profiles' ) ) {
            wp_send_json_error( [ 'message' => __( 'Saved identity removal is unavailable. Please try again later.', 'codela-commerce-toolkit' ) ], 503 );
        }
        if ( get_user_meta( $uid, 'codela_identity_profile_legal_hold', true ) ) {
            wp_send_json_error( [ 'message' => __( 'The saved identity profile is under a documented legal hold and cannot be removed.', 'codela-commerce-toolkit' ) ], 409 );
        }

        $result = codela_privacy_erase_identity_profiles( (string) $user->user_email, 1 );
        if ( ! empty( $result['codela_partial_failure'] ) ) {
            wp_send_json_error( [
                'message' => __( 'Some saved identity copies could not be removed safely. They were retained for administrator review.', 'codela-commerce-toolkit' ),
            ], 409 );
        }

        $cache = &self::_ab_cache();
        unset( $cache[ $uid ] );
        $this->cached_list  = null;
        $this->list_fetched = false;
        wp_send_json_success( [
            'message' => __( 'Saved identity information was removed. Historical order and invoice records were not changed.', 'codela-commerce-toolkit' ),
            'list'    => array_map( [ $this, 'address_for_client' ], $this->get_addresses( $uid ) ),
        ] );
    }

    public function ajax_save() {
        $this->require_ajax_auth();
        $uid      = get_current_user_id();
        $settings = $this->cfg();

        $payload = isset( $_POST['address'] ) ? wp_strip_all_tags( wp_unslash( $_POST['address'] ) ) : '';
        $addr    = is_string( $payload ) ? json_decode( $payload, true ) : ( is_array( $payload ) ? $payload : [] );
        if ( ! is_array( $addr ) ) wp_send_json_error( ['message' => __( 'bad_payload', 'codela-commerce-toolkit' )], 400 );

        $id    = sanitize_text_field( (string) ( $addr['id'] ?? '' ) );
        if ( $id === '' ) $id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : (string) time();

        $type  = sanitize_key( (string) ( $addr['type'] ?? 'individual' ) );
        if ( $type !== 'company' ) { $type = 'individual'; }

        $label = self::normalize_label( (string) ( $addr['label'] ?? '' ) );
        if ( ! empty( $settings['label_required'] ) && $label === '' ) {
            wp_send_json_error( ['message' => __( 'label_required', 'codela-commerce-toolkit' )], 400 );
        }

        $fields = is_array( $addr['fields'] ?? null ) ? $addr['fields'] : [];
        $usage  = self::normalize_address_usage( $addr['usage'] ?? [ 'billing', 'shipping' ] );
        $uses_billing = in_array( 'billing', $usage, true );
        
        $schema = $this->checkout_schema( $settings );
        $personal_input = (string) ( $fields['personal_id'] ?? $fields['codela_personal_id'] ?? '' );
        $business_input = (string) ( $fields['business_id'] ?? $fields['codela_business_id'] ?? '' );
        $tckn = $this->sanitize_personal_tax_id( $this->unmask_address_identity( $personal_input, 'personal', $uid, $id ) );
        $vkn  = $this->sanitize_company_tax_id( $this->unmask_address_identity( $business_input, 'business', $uid, $id ) );
        $tax_office = sanitize_text_field( (string) ( $fields['tax_office'] ?? '' ) );
        $company_name = sanitize_text_field( (string) ( $fields['company_name'] ?? '' ) );

        $fields['codela_customer_type'] = $type;
        if ( 'company' === $type ) {
            $fields['codela_personal_id'] = '';
            $fields['codela_business_id'] = $this->invoice_field_visible( $settings, 'business_id', $schema ) ? $vkn : '';
            $fields['codela_tax_office']  = $this->invoice_field_visible( $settings, 'tax_office', $schema ) ? $tax_office : '';
            $fields['codela_company_name'] = $this->invoice_field_visible( $settings, 'company_name', $schema ) ? $company_name : '';
        } else {
            $fields['codela_personal_id']  = $this->invoice_field_visible( $settings, 'personal_id', $schema ) ? $tckn : '';
            $fields['codela_business_id']  = '';
            $fields['codela_tax_office']   = '';
            $fields['codela_company_name'] = '';
        }

        $data = [];
        foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'email', 'neighborhood', 'district' ] as $field_name ) {
            $data[ $field_name ] = (string) ( $fields[ 'billing_' . $field_name ] ?? $fields[ $field_name ] ?? '' );
        }
        if ( '' === trim( $data['district'] ) ) {
            $data['district'] = $data['city'];
        }
        if ( '' === trim( $data['city'] ) ) {
            $data['city'] = $data['district'];
        }
        $data['country']              = $this->resolve_woocommerce_country( (string) $data['country'] );
        $fields['billing_country']    = $data['country'];
        $invoice = [
            'customer_type' => $type,
            'personal_id'   => (string) ( $fields['codela_personal_id'] ?? '' ),
            'business_id'   => (string) ( $fields['codela_business_id'] ?? '' ),
            'tax_office'    => (string) ( $fields['codela_tax_office'] ?? '' ),
            'company_name'  => (string) ( $fields['codela_company_name'] ?? '' ),
        ];
        $validation = $this->saved_address_validation( $data, $invoice, $type, $usage );
        $this->send_saved_address_validation_error( $validation );

        $profile_value = $uses_billing
            ? ( 'company' === $type ? (string) $invoice['business_id'] : (string) $invoice['personal_id'] )
            : '';
        $identity_profile_id = $this->identity_profile_reference_for_write(
            $uid,
            $type,
            $profile_value,
            (string) $data['country'],
            'address'
        );
        if ( is_wp_error( $identity_profile_id ) ) {
            $this->send_identity_profile_write_error( $identity_profile_id );
        }
        $fields = self::strip_address_identity_plaintext( $fields );

        $addresses = self::ab_get_addresses( $uid );
        $found     = false;

        foreach ( $addresses as &$a ) {
            if ( $a['id'] === $id ) {
                $a['label']  = $label;
                $a['type']   = $type;
                $a['usage']  = $usage;
                $a[ self::IDENTITY_PROFILE_REF_KEY ] = (string) $identity_profile_id;
                $existing_fields = self::strip_address_identity_plaintext( is_array( $a['fields'] ?? null ) ? $a['fields'] : [] );
                $a['fields'] = array_merge( $existing_fields, self::sanitize_fields( $fields ) );
                $found = true;
                break;
            }
        }
        unset( $a );

        if ( ! $found ) {
            // BUG 2 WAS HERE: max_addresses key fixed to max_saved_addresses.
            $max = (int) ( $settings['max_saved_addresses'] ?? 10 );
            if ( $max > 0 && count( $addresses ) >= $max ) {
                wp_send_json_error( ['message' => __( 'max_reached', 'codela-commerce-toolkit' ), 'max' => $max], 400 );
            }
            $addresses[] = [
                'id'                    => $id,
                'label'                 => $label,
                'type'                  => $type,
                'is_default_individual' => false,
                'is_default_company'    => false,
                'usage'                 => $usage,
                'is_default_shipping'   => false,
                self::IDENTITY_PROFILE_REF_KEY => (string) $identity_profile_id,
                'fields'                => self::sanitize_fields( $fields ),
            ];
        }

        $this->ensure_defaults( $addresses );
        self::ab_save_addresses( $uid, $addresses );
        $this->sync_default_to_wc( $uid, $addresses );
        wp_send_json_success( ['addresses' => $this->mask_raw_addresses_for_client( self::ab_get_addresses( $uid ), $uid )] );
    }
    
    public function ajax_delete() {
        $this->require_ajax_auth();
        $uid = get_current_user_id();
        $id  = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
        if ( $id === '' ) wp_send_json_error( ['message' => __( 'missing_id', 'codela-commerce-toolkit' )], 400 );

        if ( count( $this->get_addresses( $uid ) ) <= 1 ) {
            wp_send_json_error( ['message' => __( 'last_address', 'codela-commerce-toolkit' )], 400 );
        }

        $addresses = array_values( array_filter(
            self::ab_get_addresses( $uid ),
            function( $a ) use ( $id ) {
                return (string) ( $a['id'] ?? '' ) !== $id;
            }
        ) );

        $this->ensure_defaults( $addresses );
        self::ab_save_addresses( $uid, $addresses );
        $this->sync_default_to_wc( $uid, $addresses );
        wp_send_json_success( ['addresses' => $this->mask_raw_addresses_for_client( self::ab_get_addresses( $uid ), $uid )] );
    }

    public function ajax_set_default() {
        $this->require_ajax_auth();
        $uid  = get_current_user_id();
        $id   = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
        $type = sanitize_key( wp_unslash( $_POST['type'] ?? 'individual' ) );
        if ( $type !== 'company' ) { $type = 'individual'; }
        if ( $id === '' ) wp_send_json_error( ['message' => __( 'missing_id', 'codela-commerce-toolkit' )], 400 );

        $addresses = self::ab_get_addresses( $uid );
        $target_found = false;
        foreach ( $addresses as $address ) {
            if (
                (string) ( $address['id'] ?? '' ) === $id
                && ( $address['type'] ?? 'individual' ) === $type
                && $this->address_supports_usage( $address, 'billing' )
            ) {
                $target_found = true;
                break;
            }
        }
        if ( ! $target_found ) {
            wp_send_json_error( [ 'message' => __( 'address_not_found', 'codela-commerce-toolkit' ) ], 404 );
        }

        foreach ( $addresses as &$a ) {
            if ( $a['type'] !== $type || ! $this->address_supports_usage( $a, 'billing' ) ) continue;
            if ( $type === 'individual' ) $a['is_default_individual'] = ( $a['id'] === $id );
            else                          $a['is_default_company']    = ( $a['id'] === $id );
        }
        unset( $a );
        $this->ensure_defaults( $addresses );
        self::ab_save_addresses( $uid, $addresses );
        $this->set_default_address_for_type( $uid, $type, $id );
        $this->sync_default_to_wc( $uid, $addresses );
        update_user_meta( $uid, 'codela_customer_type', $type );
        wp_send_json_success( ['addresses' => $this->mask_raw_addresses_for_client( self::ab_get_addresses( $uid ), $uid )] );
    }

    public function ajax_quick_update_label() {
        $this->require_ajax_auth();

        $uid = $this->get_current_uid();
        $id  = sanitize_text_field( wp_unslash( $_POST['address_id'] ?? '' ) );
        $lbl = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['label'] ?? '' ) ) ) );

        if ( $id === '' || $id === 'new' ) wp_send_json_error( ['message' => __( 'missing_id', 'codela-commerce-toolkit' )],  400 );
        if ( $lbl === '' )                  wp_send_json_error( ['message' => __( 'empty_label', 'codela-commerce-toolkit' )], 400 );

        $addresses = self::ab_get_addresses( $uid );
        $found     = false;
        foreach ( $addresses as &$a ) {
            if ( (string) ( $a['id'] ?? '' ) !== (string) $id ) continue;
            $a['label'] = $lbl;
            $found = true;
            break;
        }
        unset( $a );
        if ( ! $found ) wp_send_json_error( ['message' => __( 'not_found', 'codela-commerce-toolkit' )], 404 );

        self::ab_save_addresses( $uid, $addresses );
        wp_send_json_success( ['address_id' => $id, 'label' => $lbl] );
    }

    /* ─────────────────────────────────────────────────────────────
       eINVOICE FIELD FILTERS
    ───────────────────────────────────────────────────────────── */
    public function filter_checkout_fields( $fields ) {
        $s = $this->cfg();
        if ( empty( $s['billing_fields_enabled'] ) ) return $fields;
        if ( $this->is_blocks_checkout() ) return $fields;

        $schema       = $this->checkout_schema( $s );
        $defaults     = ['tckn' => '', 'vkn' => '', 'tax_office' => '', 'company_name' => ''];
        $default_type = 'individual';

        if ( is_user_logged_in() ) {
            $uid = get_current_user_id();
            $resolved_profile = $this->resolve_saved_profile_identity( null );
            // P1.4 (C2): render the field VALUE as a mask, never the raw identity —
            // otherwise the raw number lands in the classic checkout DOM. On submit
            // the masked value is resolved server-side (resolve-on-mask, C1).
            $defaults['tckn']         = codela_mask_identifier( (string) $resolved_profile['personal_id'] );
            $defaults['vkn']          = codela_mask_identifier( (string) $resolved_profile['business_id'] );
            $defaults['tax_office']   = (string) get_user_meta( $uid, 'codela_tax_office', true );
            $defaults['company_name'] = (string) get_user_meta( $uid, 'codela_company_name', true );
            $default_type = sanitize_key( (string) get_user_meta( $uid, 'codela_customer_type', true ) ) ?: 'individual';
        }

        if ( in_array( $default_type, ['corporate', 'kurumsal', 'business', 'kurum'], true ) ) $default_type = 'company';
        if ( $default_type !== 'company' ) $default_type = 'individual';

        $region_country = $this->resolve_woocommerce_country();
        if ( isset( $fields['billing']['billing_country'] ) && $region_country !== '' ) {
            $posted_country  = isset( $_POST['billing_country'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['billing_country'] ) ) ) : '';
            $current_default = strtoupper( (string) ( $fields['billing']['billing_country']['default'] ?? '' ) );
            $current_value   = strtoupper( (string) ( $fields['billing']['billing_country']['value'] ?? '' ) );
            if ( $posted_country === '' && $current_default === '' && $current_value === '' ) {
                $fields['billing']['billing_country']['default'] = $region_country;
                $fields['billing']['billing_country']['value']   = $region_country;
            }
        }

        $fields['billing']['codela_customer_type'] = [
            'type' => 'select', 'label' => (string) ( $s['label_customer_type'] ?: __( 'Customer Type', 'codela-commerce-toolkit' ) ),
            'required' => false, 'class' => ['form-row-wide', 'codela-invoice-field'],
            'priority' => 5, 'default' => $default_type, 'value' => $default_type,
            'options'  => [
                'individual' => (string) ( $s['label_individual'] ?: 'Individual' ),
                'company'    => (string) ( $s['label_corporate']  ?: 'Company' ),
            ],
        ];
        $personal_label   = (string) ( $schema['labels']['personal_id'] ?? $s['label_tckn'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) );
        $business_label   = (string) ( $schema['labels']['business_id'] ?? $s['label_vkn'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) );
        $tax_office_label = (string) ( $schema['labels']['tax_office'] ?? $s['label_tax_office'] ?? __( 'Tax Authority', 'codela-commerce-toolkit' ) );
        $company_label    = (string) ( $schema['labels']['company_name'] ?? $s['label_company'] ?? __( 'Company Name', 'codela-commerce-toolkit' ) );

        $fields['billing']['codela_personal_id'] = [
            'type' => 'text', 'label' => $personal_label,
            'placeholder' => $personal_label,
            'label_class' => [ 'codela-cp-field-label' ],
            'input_class' => [ 'codela-cp-field-input' ],
            'custom_attributes' => [ 'data-codela-label' => $personal_label ],
            'required' => false, 'class' => array_values( array_filter( ['form-row-wide', 'codela-invoice-field', empty( $schema['show_personal_id'] ) ? 'codela-cp-hidden' : '' ] ) ),
            'priority' => 6, 'maxlength' => (int) ( $schema['fields']['individual']['personal_id']['maxlength'] ?? 64 ), 'default' => $defaults['tckn'], 'value' => $defaults['tckn'],
        ];
        $fields['billing']['codela_business_id'] = [
            'type' => 'text', 'label' => $business_label,
            'placeholder' => $business_label,
            'label_class' => [ 'codela-cp-field-label' ],
            'input_class' => [ 'codela-cp-field-input' ],
            'custom_attributes' => [ 'data-codela-label' => $business_label ],
            'required' => false, 'class' => array_values( array_filter( ['form-row-wide', 'codela-invoice-field', empty( $schema['show_business_id'] ) ? 'codela-cp-hidden' : '' ] ) ),
            'priority' => 7, 'maxlength' => (int) ( $schema['fields']['company']['business_id']['maxlength'] ?? 64 ), 'default' => $defaults['vkn'], 'value' => $defaults['vkn'],
        ];
        $fields['billing']['codela_tax_office'] = [
            'type' => 'text', 'label' => $tax_office_label,
            'placeholder' => $tax_office_label,
            'label_class' => [ 'codela-cp-field-label' ],
            'input_class' => [ 'codela-cp-field-input' ],
            'custom_attributes' => [ 'data-codela-label' => $tax_office_label ],
            'required' => false, 'class' => array_values( array_filter( ['form-row-wide', 'codela-invoice-field', empty( $schema['show_tax_office'] ) ? 'codela-cp-hidden' : '' ] ) ),
            'priority' => 8, 'default' => $defaults['tax_office'], 'value' => $defaults['tax_office'],
        ];
        $fields['billing']['codela_company_name'] = [
            'type' => 'text', 'label' => $company_label,
            'placeholder' => $company_label,
            'label_class' => [ 'codela-cp-field-label' ],
            'input_class' => [ 'codela-cp-field-input' ],
            'custom_attributes' => [ 'data-codela-label' => $company_label ],
            'required' => false, 'class' => array_values( array_filter( ['form-row-wide', 'codela-invoice-field', empty( $schema['show_company_name'] ) ? 'codela-cp-hidden' : '' ] ) ),
            'priority' => 9, 'default' => $defaults['company_name'], 'value' => $defaults['company_name'],
        ];

        return $fields;
    }

    public function filter_customer_type_field( $field, $key, $args, $value ) {
        // Only modify the customer type field
        if ( $key !== 'codela_customer_type' ) return $field;

        $s = $this->cfg();
        $cur = sanitize_key( (string) ( $value ?: ( is_user_logged_in() ? get_user_meta( $this->get_current_uid(), 'codela_customer_type', true ) : '' ) ) ) ?: 'individual';
        if ( in_array( $cur, ['corporate','kurumsal','business','kurum'], true ) ) { $cur = 'company'; }
        if ( $cur !== 'company' && $cur !== 'individual' ) { $cur = 'individual'; }

        $ind  = esc_html( $s['label_individual'] ?: __( 'Individual', 'codela-commerce-toolkit' ) );
        $corp = esc_html( $s['label_corporate'] ?: __( 'Corporate', 'codela-commerce-toolkit' ) );

        // We add a class to hide the original select box and render it
        $args2 = $args;
        $args2['class'] = array_values( array_unique( array_merge( (array) ( $args2['class'] ?? [] ), ['codela-cp-native-hidden'] ) ) );
        
        remove_filter( 'woocommerce_form_field_select', [ $this, 'filter_customer_type_field' ], 10 );
        $native = woocommerce_form_field( $key, $args2, $value );
        add_filter( 'woocommerce_form_field_select', [ $this, 'filter_customer_type_field' ], 10, 4 );

        $lbl = esc_html( (string) ( $s['label_customer_type'] ?: __( 'Customer Type', 'codela-commerce-toolkit' ) ) );

        $codela_capture_vars = get_defined_vars();
        return codela_capture_output( function() use ( $codela_capture_vars ) {
            extract( $codela_capture_vars, EXTR_SKIP );
            ?><div class="codela-cp-section codela-cp-section--type codela-cp-section--inline" style="margin-bottom:15px; width:100%;">
            <div class="codela-cp-section__label" style="display:block; font-size:11px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--wcp-text-2); margin-bottom:6px;"><?php echo esc_html( $lbl ); ?></div>
            <div class="codela-segmented-control" id="codela-cp-type-selector" data-current="<?php echo esc_attr( $cur ); ?>">
                <button type="button" class="codela-segment-btn<?php echo esc_attr( $cur !== 'company' ? ' is-active' : '' ); ?>" data-type="individual">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <?php echo esc_html( $ind ); ?>
                </button>
                <button type="button" class="codela-segment-btn<?php echo esc_attr( $cur === 'company' ? ' is-active' : '' ); ?>" data-type="company">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    <?php echo esc_html( $corp ); ?>
                </button>
            </div>
        </div><?php
        } ) . $native;
    }

    public function validate_checkout_fields() {
        $s = $this->cfg();
        if ( empty( $s['billing_fields_enabled'] ) ) return;

        $schema = $this->checkout_schema( $s );
        $type = $this->normalize_customer_type( sanitize_key( wp_unslash( (string) ( $_POST['codela_customer_type'] ?? '' ) ) ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Digits-only normalization in sanitize_personal_tax_id().
        $tckn = $this->sanitize_personal_tax_id( $this->unmask_posted_identity( wp_unslash( (string) ( $_POST['codela_personal_id'] ?? '' ) ), 'personal' ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Digits-only normalization in sanitize_company_tax_id().
        $vkn_raw = $this->sanitize_company_tax_id( $this->unmask_posted_identity( wp_unslash( (string) ( $_POST['codela_business_id'] ?? '' ) ), 'business' ) );
        $tax_office = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['codela_tax_office'] ?? '' ) ) ) );
        $company_name = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['codela_company_name'] ?? '' ) ) ) );
        if ( $type === '' ) $type = ( $vkn_raw !== '' || $company_name !== '' ) ? 'company' : 'individual';

        if ( $this->required_identity_storage_unavailable( $type ) ) {
            wc_add_notice( __( 'Invoice identity could not be stored securely. Please try again or contact the store.', 'codela-commerce-toolkit' ), 'error' );
            return;
        }

        if ( $type === 'company' ) {
            if ( $this->invoice_field_required( $s, 'company_name', $schema ) && $company_name === '' ) {
                wc_add_notice( (string) ( $schema['messages']['company_name_required'] ?? 'Company name is required.' ), 'error' );
            }
            if ( $this->invoice_field_required( $s, 'business_id', $schema ) && $vkn_raw === '' ) {
                wc_add_notice( (string) ( $schema['messages']['business_id_required'] ?? 'Business tax ID is required.' ), 'error' );
            } elseif ( $this->invoice_field_visible( $s, 'business_id', $schema ) && $vkn_raw !== '' && ! $this->is_valid_company_tax_id( $vkn_raw ) ) {
                wc_add_notice( (string) ( $schema['messages']['business_id_invalid'] ?? 'Business tax ID looks invalid.' ), 'error' );
            }
            if ( $this->invoice_field_required( $s, 'tax_office', $schema ) && $tax_office === '' ) {
                wc_add_notice( (string) ( $schema['messages']['tax_office_required'] ?? 'Tax authority is required.' ), 'error' );
            }
            return;
        }

        if ( $this->invoice_field_required( $s, 'personal_id', $schema ) && $tckn === '' ) {
            wc_add_notice( (string) ( $schema['messages']['personal_id_required'] ?? 'Please enter a personal ID.' ), 'error' );
            return;
        }
        if ( $this->invoice_field_visible( $s, 'personal_id', $schema ) && $tckn !== '' && ! $this->is_valid_personal_tax_id( $tckn ) ) {
            wc_add_notice( (string) ( $schema['messages']['personal_id_invalid'] ?? 'Personal ID looks invalid.' ), 'error' );
        }
    }

    public function save_checkout_fields_to_order( $order_id, $data ) {
        $s = $this->cfg();
        if ( empty( $s['billing_fields_enabled'] ) ) return;

        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        $type = $this->normalize_customer_type( sanitize_key( wp_unslash( (string) ( $_POST['codela_customer_type'] ?? '' ) ) ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Digits-only normalization in sanitize_personal_tax_id().
        $tckn = $this->sanitize_personal_tax_id( $this->unmask_posted_identity( wp_unslash( (string) ( $_POST['codela_personal_id'] ?? '' ) ), 'personal' ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Digits-only normalization in sanitize_company_tax_id().
        $vkn  = $this->sanitize_company_tax_id( $this->unmask_posted_identity( sanitize_text_field( wp_unslash( (string) ( $_POST['codela_business_id']  ?? '' ) ) ), 'business' ) );
        $tax_office = sanitize_text_field( wp_unslash( (string) ( $_POST['codela_tax_office'] ?? '' ) ) );
        $company = sanitize_text_field( wp_unslash( (string) ( $_POST['codela_company_name'] ?? '' ) ) );
        if ( $type === '' ) $type = ( $vkn !== '' ) ? 'company' : 'individual';
        $schema = $this->checkout_schema( $s );

        if ( 'company' === $type ) {
            $tckn = '';
            $vkn = $this->invoice_field_visible( $s, 'business_id', $schema ) ? $vkn : '';
            $tax_office = $this->invoice_field_visible( $s, 'tax_office', $schema ) ? $tax_office : '';
            $company = $this->invoice_field_visible( $s, 'company_name', $schema ) ? $company : '';
        } else {
            $tckn = $this->invoice_field_visible( $s, 'personal_id', $schema ) ? $tckn : '';
            $vkn = '';
            $tax_office = '';
            $company = '';
        }

        // P2.1: route through the single write chokepoint (encrypted snapshot when
        // enabled, legacy plaintext otherwise).
        $this->persist_order_invoice_identity( $order, $type, $tckn, $vkn, $tax_office, $company, true );
        // The classic checkout has already saved the order. save_meta_data() cannot persist a billing property.
        // Wait for the identity write (including the legal hold check) and preserve an existing billing company.
        if ( 'company' === $type && '' !== $company && '' === $order->get_billing_company( 'edit' ) ) {
            $order->set_billing_company( $company );
            $order->save();
        }
    }

    public function save_checkout_fields_to_user( $customer_id, $posted = [] ) {
        $s = $this->cfg();
        if ( empty( $s['billing_fields_enabled'] ) ) return;
        $uid = absint( $customer_id );
        if ( $uid <= 0 ) return;
        if ( empty( $_POST['codela_save_address'] ) && empty( $_POST['codela_save_tax_profile'] ) ) return;
        $use_posted = is_array( $posted ) && ! empty( $posted );
        $type_input = $use_posted
            ? sanitize_text_field( (string) ( $posted['codela_customer_type'] ?? '' ) )
            : sanitize_text_field( wp_unslash( (string) ( $_POST['codela_customer_type'] ?? '' ) ) );
        $tckn_input = $use_posted
            ? sanitize_text_field( (string) ( $posted['codela_personal_id'] ?? '' ) )
            : sanitize_text_field( wp_unslash( (string) ( $_POST['codela_personal_id'] ?? '' ) ) );
        $vkn_input = $use_posted
            ? sanitize_text_field( (string) ( $posted['codela_business_id'] ?? '' ) )
            : sanitize_text_field( wp_unslash( (string) ( $_POST['codela_business_id'] ?? '' ) ) );
        $type = $this->normalize_customer_type( sanitize_key( $type_input ) );
        $tckn = $this->sanitize_personal_tax_id( $this->unmask_posted_identity( $tckn_input, 'personal' ) );
        $vkn  = $this->sanitize_company_tax_id( $this->unmask_posted_identity( $vkn_input, 'business' ) );
        if ( $type === '' ) $type = ( $vkn !== '' ) ? 'company' : 'individual';
        $schema = $this->checkout_schema( $s );
        $tax_office = sanitize_text_field( wp_unslash( (string) ( $use_posted ? ( $posted['codela_tax_office'] ?? '' ) : ( $_POST['codela_tax_office'] ?? '' ) ) ) );
        $company_name = sanitize_text_field( wp_unslash( (string) ( $use_posted ? ( $posted['codela_company_name'] ?? '' ) : ( $_POST['codela_company_name'] ?? '' ) ) ) );
        if ( 'company' === $type ) {
            $tckn = '';
            $vkn = $this->invoice_field_visible( $s, 'business_id', $schema ) ? $vkn : '';
            $tax_office = $this->invoice_field_visible( $s, 'tax_office', $schema ) ? $tax_office : '';
            $company_name = $this->invoice_field_visible( $s, 'company_name', $schema ) ? $company_name : '';
        } else {
            $tckn = $this->invoice_field_visible( $s, 'personal_id', $schema ) ? $tckn : '';
            $vkn = '';
            $tax_office = '';
            $company_name = '';
        }
        $country_input = $use_posted
            ? (string) ( $posted['billing_country'] ?? '' )
            : sanitize_text_field( wp_unslash( (string) ( $_POST['billing_country'] ?? '' ) ) );
        $profile_value = 'company' === $type ? $vkn : $tckn;
        // Saving an ordinary checkout address is not consent to retain a tax or
        // personal identifier. Only the separate, default-off profile checkbox
        // may create/update the encrypted reusable profile.
        if ( $this->checkout_tax_profile_opted_in() && '' !== $profile_value ) {
            $saved_profile = $this->upsert_identity_profile( $uid, $type, $profile_value, $country_input, 'profile' );
            if ( is_wp_error( $saved_profile ) ) {
                // Never fall back to plaintext usermeta when encrypted persistence
                // is unavailable or canonical metadata fails validation.
                return;
            }
        }
        if ( $type !== '' ) update_user_meta( $uid, 'codela_customer_type', $type );
        update_user_meta( $uid, 'codela_tax_office', $tax_office );
        update_user_meta( $uid, 'codela_company_name', $company_name );
    }

    /* ─────────────────────────────────────────────────────────────
       WOO BLOCKS EK ALANLAR
    ───────────────────────────────────────────────────────────── */
    public function register_additional_checkout_fields() {
        static $registered = false;
        if ( $registered ) return;
        if ( ! did_action( 'init' ) ) return;
        $s = $this->cfg();
        if ( empty( $s['billing_fields_enabled'] ) ) return;
        if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) return;
        $registered  = true;
        $schema      = $this->checkout_schema( $s );
        $is_required = $this->invoice_any_field_required( $s, $schema );
        $customer_type_label = trim( wp_strip_all_tags( (string) ( $s['label_customer_type'] ?? '' ) ) );
        if ( '' === $customer_type_label ) {
            $customer_type_label = __( 'Customer Type', 'codela-commerce-toolkit' );
        }
        $company_name_label = trim( wp_strip_all_tags( (string) ( $s['label_company'] ?? '' ) ) );
        if ( '' === $company_name_label ) {
            $company_name_label = __( 'Company Name', 'codela-commerce-toolkit' );
        }

        codela_register_additional_checkout_field( [
            'id' => 'codela/cp_customer_type', 'location' => 'order', 'type' => 'select',
            'label' => $customer_type_label,
            // Must NOT be required at the WC API level: this field (and the other
            // invoice fields) is hidden conditionally by checkout-pro-blocks.js
            // (e.g. when a saved-address book is shown). WC Blocks still validates
            // hidden required fields, producing a *hidden* validation error that
            // silently blocks Place Order. The real requirement is enforced
            // server-side in blocks_validate_and_save(). See $is_required usage.
            'required' => false,
            'options'  => [['value' => 'individual', 'label' => (string) ( $s['label_individual'] ?: __( 'Individual', 'codela-commerce-toolkit' ) )], ['value' => 'company', 'label' => (string) ( $s['label_corporate'] ?: __( 'Company', 'codela-commerce-toolkit' ) )]],
            'sanitize_callback' => function ( $v ) {
                $v = sanitize_key( (string) $v );
                return in_array( $v, ['individual', 'company'], true ) ? $v : 'individual';
            },
        ] );
        codela_register_additional_checkout_field( [
            'id' => 'codela/cp_personal_id', 'location' => 'order', 'type' => 'text', 'required' => false,
            'show_in_order_confirmation' => false,
            'label' => wp_strip_all_tags( (string) ( $schema['labels']['personal_id'] ?? $s['label_tckn'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ) ),
            'sanitize_callback' => function( $v ) {
                return $this->sanitize_personal_tax_id( (string) $v );
            },
        ] );
        codela_register_additional_checkout_field( [
            'id' => 'codela/cp_business_id', 'location' => 'order', 'type' => 'text', 'required' => false,
            'show_in_order_confirmation' => false,
            'label' => wp_strip_all_tags( (string) ( $schema['labels']['business_id'] ?? $s['label_vkn'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) ) ),
            'sanitize_callback' => function( $v ) {
                return $this->sanitize_company_tax_id( (string) $v );
            },
        ] );
        codela_register_additional_checkout_field( [
            'id' => 'codela/cp_tax_office', 'location' => 'order', 'type' => 'text', 'required' => false,
            'label' => wp_strip_all_tags( (string) ( $s['label_tax_office'] ?: __( 'Tax Office', 'codela-commerce-toolkit' ) ) ),
            'sanitize_callback' => function( $v ) {
                return sanitize_text_field( (string) $v );
            },
        ] );
        codela_register_additional_checkout_field( [
            'id' => 'codela/cp_company_name', 'location' => 'order', 'type' => 'text', 'required' => false,
            'label' => $company_name_label,
            'sanitize_callback' => function( $v ) {
                return sanitize_text_field( (string) $v );
            },
        ] );
        codela_register_additional_checkout_field( [
            'id'       => 'codela/cp_billing_address_id',
            'location' => 'order',
            'type'     => 'text',
            'required' => false,
            'label'    => __( 'Billing address reference', 'codela-commerce-toolkit' ),
            'show_in_order_confirmation' => false,
            'sanitize_callback' => static function ( $value ) {
                return sanitize_text_field( (string) $value );
            },
        ] );
        codela_register_additional_checkout_field( [
            'id'       => 'codela/cp_shipping_address_id',
            'location' => 'order',
            'type'     => 'text',
            'required' => false,
            'label'    => __( 'Shipping address reference', 'codela-commerce-toolkit' ),
            'show_in_order_confirmation' => false,
            'sanitize_callback' => static function ( $value ) {
                return sanitize_text_field( (string) $value );
            },
        ] );
    }

    /**
     * User-meta keys created by Woo's `other` Additional Checkout Fields group.
     *
     * These names are owned by Codela. Keep this list deliberately exact: generic
     * aliases such as `personal_id` or `tckn` may belong to another extension.
     *
     * @return string[]
     */
    private static function blocks_identity_customer_meta_keys(): array {
        return [
            '_wc_other/codela/cp_personal_id',
            '_wc_other/codela/cp_business_id',
        ];
    }

    /**
     * Prevent raw Blocks identifiers from ever being committed as user meta.
     *
     * Returning true tells the metadata API that the operation succeeded while
     * short-circuiting the database write. The value remains on Woo's checkout
     * customer/session object so the real order can still receive and seal it.
     *
     * @param null|bool $check      Previous short-circuit result.
     * @param int       $object_id  User ID (unused; hook is user-meta-specific).
     * @param string    $meta_key   User-meta key.
     * @param mixed     $meta_value Proposed value (intentionally never inspected).
     * @param mixed     $last_arg   `$unique` for add or `$prev_value` for update.
     * @return null|bool
     */
    public function block_blocks_identity_customer_meta_write( $check, $object_id, $meta_key, $meta_value, $last_arg = null ) {
        unset( $object_id, $meta_value, $last_arg );
        if ( in_array( (string) $meta_key, self::blocks_identity_customer_meta_keys(), true ) ) {
            return true;
        }
        return $check;
    }

    /**
     * Cover WC_Data's update-by-meta-id path for an already existing legacy row.
     *
     * @param null|bool   $check      Previous short-circuit result.
     * @param int         $meta_id    User-meta row ID.
     * @param mixed       $meta_value Proposed value (intentionally never inspected).
     * @param string|false $meta_key  Key supplied by the caller, when available.
     * @return null|bool
     */
    public function block_blocks_identity_customer_meta_update_by_mid( $check, $meta_id, $meta_value, $meta_key = false ) {
        unset( $meta_value );
        if ( false === $meta_key && function_exists( 'get_metadata_by_mid' ) ) {
            $row      = get_metadata_by_mid( 'user', (int) $meta_id );
            $meta_key = is_object( $row ) && isset( $row->meta_key ) ? (string) $row->meta_key : false;
        }
        if ( false !== $meta_key && in_array( (string) $meta_key, self::blocks_identity_customer_meta_keys(), true ) ) {
            return true;
        }
        return $check;
    }

    /**
     * Keep the raw identifiers out of Woo's durable session-table payload too.
     *
     * Woo adds every registered Additional Checkout Field to this allow-list. The
     * identifiers stay on the in-memory customer for the current Store API request,
     * while the final POST submits them again and the order hook seals them.
     *
     * @param mixed $keys Allowed customer session meta keys.
     * @param mixed $customer Current customer object (unused).
     * @return array
     */
    public function exclude_blocks_identity_customer_session_meta( $keys, $customer = null ): array {
        unset( $customer );
        $keys = is_array( $keys ) ? $keys : [];
        return array_values( array_diff( $keys, self::blocks_identity_customer_meta_keys() ) );
    }

    /**
     * Defense-in-depth for Woo's no-order/deferred-draft PATCH route.
     *
     * The write/session filters above are the no-plaintext boundary. This
     * post-persist check also removes historical copies under the two
     * Codela-owned keys and fails the checkout request if durable user storage
     * cannot be proven empty.
     *
     * @param mixed $request Store API request (unused).
     * @throws \Exception When a durable plaintext copy cannot be removed.
     */
    public function verify_blocks_identity_customer_meta_absent( $request = null ): void {
        unset( $request );
        $uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
        if ( $uid <= 0 ) {
            return;
        }

        foreach ( self::blocks_identity_customer_meta_keys() as $meta_key ) {
            $before = get_user_meta( $uid, $meta_key, false );
            if ( ! empty( $before ) ) {
                delete_user_meta( $uid, $meta_key );
            }
            if ( ! empty( get_user_meta( $uid, $meta_key, false ) ) ) {
                $this->throw_checkout_error(
                    __( 'Identity information could not be saved securely. Please reload and try again.', 'codela-commerce-toolkit' ),
                    'codela_identity_plaintext_persistence'
                );
            }
        }
    }

    /**
     * WooCommerce appends every order-location field to the Shipping admin box.
     * Reuse its formatter/update callback but keep invoice identity under Billing.
     */
    public function move_invoice_fields_to_admin_billing( $fields, $order = null, $context = 'edit' ) {
        if ( ! is_array( $fields ) || ! $order instanceof \WC_Order ) {
            return $fields;
        }

        $shipping_hook = $GLOBALS['wp_filter']['woocommerce_admin_shipping_fields'] ?? null;
        if ( ! $shipping_hook instanceof \WP_Hook ) {
            return $fields;
        }

        $display_order = clone $order;
        $display_order->set_created_via( 'store-api' );

        $type = sanitize_key( $this->get_order_invoice_value( $order, 'codela/cp_customer_type', '_codela_customer_type' ) );
        $personal_id = $this->get_order_invoice_value( $order, 'codela/cp_personal_id', '_codela_personal_id' );
        $business_id = $this->get_order_invoice_value( $order, 'codela/cp_business_id', '_codela_business_id' );
        $tax_office = $this->get_order_invoice_value( $order, 'codela/cp_tax_office', '_codela_tax_office' );
        $company_name = $this->get_order_invoice_value( $order, 'codela/cp_company_name', '_codela_company_name' );
        if ( ! in_array( $type, [ 'individual', 'company' ], true ) ) {
            $type = ( '' !== $business_id || '' !== $company_name ) ? 'company' : 'individual';
        }
        if ( 'company' === $type ) {
            $personal_id = '';
        } else {
            $business_id = '';
            $tax_office = '';
            $company_name = '';
        }

        foreach ( [
            'codela/cp_customer_type' => $type,
            'codela/cp_personal_id'   => $personal_id,
            'codela/cp_business_id'   => $business_id,
            'codela/cp_tax_office'    => $tax_office,
            'codela/cp_company_name'  => $company_name,
        ] as $field_id => $value ) {
            $display_order->update_meta_data( '_wc_other/' . $field_id, $value );
        }

        $with_order_fields = null;
        foreach ( $shipping_hook->callbacks as $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $function = $callback['function'] ?? null;
                if (
                    is_array( $function )
                    && is_object( $function[0] )
                    && 'admin_order_fields' === ( $function[1] ?? '' )
                    && is_a( $function[0], '\\Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFieldsAdmin' )
                ) {
                    $with_order_fields = $function[0]->admin_order_fields( $fields, $display_order, (string) $context );
                    break 2;
                }
            }
        }

        if ( ! is_array( $with_order_fields ) ) {
            return $fields;
        }

        $invoice_field_ids = array_fill_keys( [
            'codela/cp_customer_type',
            'codela/cp_personal_id',
            'codela/cp_business_id',
            'codela/cp_tax_office',
            'codela/cp_company_name',
        ], true );

        foreach ( $with_order_fields as $key => $field ) {
            if ( array_key_exists( $key, $fields ) || isset( $invoice_field_ids[ $key ] ) ) {
                $fields[ $key ] = $field;
            }
        }

        // P1.5-b: never render the sensitive numbers as raw, inline-editable WC
        // admin fields (they'd be visible to every order editor and, once
        // encrypted, edits are ignored / a submitted value can't be re-sealed
        // here). They are shown MASKED with a capability-gated reveal in the
        // dedicated Codela admin panel instead (render_admin_identity_panel).
        unset( $fields['codela/cp_personal_id'], $fields['codela/cp_business_id'] );

        return $fields;
    }

    /**
     * WooCommerce renders order-location Additional Checkout Fields in the
     * Shipping admin box. Legacy Store API orders may still have raw values in
     * `_wc_other/...`; remove both sensitive controls there so every full-value
     * access remains behind Codela's order-manager capability gate and audited
     * reveal endpoint.
     */
    public function remove_identity_fields_from_admin_shipping( $fields, $order = null, $context = 'edit' ) {
        if ( ! is_array( $fields ) ) {
            return $fields;
        }
        foreach ( [
            'codela/cp_personal_id',
            'codela/cp_business_id',
            '_wc_other/codela/cp_personal_id',
            '_wc_other/codela/cp_business_id',
            'codela_cp_personal_id',
            'codela_cp_business_id',
        ] as $key ) {
            unset( $fields[ $key ] );
        }
        return $fields;
    }

    /**
     * Make the postal code optional for Turkey (classic + block checkout).
     *
     * Turkish addresses are identified by province/district/neighbourhood
     * (İl/İlçe/Mahalle); shoppers routinely don't know their 5-digit posta kodu
     * and many saved addresses have none. WooCommerce nonetheless marks postcode
     * as required for TR, so on the block checkout an empty postcode raises a
     * (hidden) validation error that silently blocks Place Order whenever our
     * saved-address picker hides the native billing form. Relaxing it lets both
     * checkouts complete without forcing a postcode the customer doesn't have.
     *
     * Only the TR locale is touched, so non-TR customers are unaffected.
     *
     * @param array $locale WooCommerce per-country locale overrides.
     * @return array
     */
    public function make_tr_postcode_optional( $locale ) {
        if ( is_array( $locale ) && isset( $locale['TR'] ) && is_array( $locale['TR'] ) ) {
            if ( ! isset( $locale['TR']['postcode'] ) || ! is_array( $locale['TR']['postcode'] ) ) {
                $locale['TR']['postcode'] = [];
            }
            $locale['TR']['postcode']['required'] = false;
        }
        return $locale;
    }

    /**
     * Throw a checkout validation error that the WC Store API surfaces as a clean
     * 400 notice. A plain \Exception thrown from the Store API order hooks becomes
     * a 500 "unknown server error" instead, so we prefer RouteException when it is
     * available, and fall back to \Exception on classic checkout / older WC.
     *
     * @param string $message Human-readable message (escaped here before throwing).
     * @param string $code    Machine error code.
     * @throws \Exception
     */
    private function throw_checkout_error( $message, $code = 'codela_invoice_validation' ) {
        if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( esc_html( $code ), esc_html( (string) $message ), 400 );
        }
        throw new \Exception( esc_html( (string) $message ) );
    }

    public function blocks_validate_and_save( $order, $request = null ) {
        $s = $this->cfg();
        if ( empty( $s['billing_fields_enabled'] ) ) return;
        if ( ! $order || ! is_object( $order ) ) return;
        // WooCommerce versions before the Additional Checkout Fields API cannot
        // render or submit these invoice controls. Keep their Blocks checkout
        // usable instead of enforcing values the customer had no way to enter.
        if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) return;

        $this->apply_blocks_saved_billing_to_order( $order );
        $this->apply_blocks_saved_shipping_to_order( $order );

        // This callback also runs during partial Store API updates. Validate only
        // the final POST request; free orders legitimately have no payment method.
        // The request-less *_update_order_meta hook is kept for persistence, while
        // the *_from_request hook below supplies the method for final validation.
        $is_place_order = $request instanceof \WP_REST_Request
            && 'POST' === strtoupper( (string) $request->get_method() );

        $schema     = $this->checkout_schema( $s );
        $type       = sanitize_key( (string) ( $this->get_blocks_field( 'codela/cp_customer_type', $order ) ?: '' ) );
        if ( ! in_array( $type, ['individual', 'company'], true ) ) $type = '';
        $raw_tckn   = (string) $this->get_blocks_field( 'codela/cp_personal_id', $order );
        $raw_vkn    = (string) $this->get_blocks_field( 'codela/cp_business_id',  $order );
        $tckn       = $this->sanitize_personal_tax_id( $raw_tckn );
        $vkn        = $this->sanitize_company_tax_id( $raw_vkn );
        $tax_office = sanitize_text_field( (string) $this->get_blocks_field( 'codela/cp_tax_office',   $order ) );
        $company    = sanitize_text_field( (string) $this->get_blocks_field( 'codela/cp_company_name', $order ) );
        $tckn_was_masked = $this->identity_input_is_masked_placeholder( $raw_tckn );
        $vkn_was_masked  = $this->identity_input_is_masked_placeholder( $raw_vkn );

        $saved_invoice = $this->find_blocks_saved_invoice( $order );
        if ( ! $saved_invoice && '' === $type && '' === $tckn && '' === $vkn && '' === $tax_office && '' === $company ) {
            $saved_invoice = $this->find_saved_invoice_for_order( $order );
        }
        if ( $saved_invoice ) {
            $type = ( $saved_invoice['customer_type'] ?? 'individual' ) === 'company' ? 'company' : 'individual';
            $tckn = $this->sanitize_personal_tax_id( (string) ( $saved_invoice['personal_id'] ?? '' ) );
            $vkn = $this->sanitize_company_tax_id( (string) ( $saved_invoice['business_id'] ?? '' ) );
            $tax_office = sanitize_text_field( (string) ( $saved_invoice['tax_office'] ?? '' ) );
            $company = sanitize_text_field( (string) ( $saved_invoice['company_name'] ?? '' ) );
        } elseif ( $tckn_was_masked || $vkn_was_masked ) {
            // C1 resolve-on-mask (P1.4): a masked DEFAULT prefill (from the user's
            // saved profile, with no address card selected) means "keep my saved
            // value". Resolve it server-side so the raw value never has to travel
            // to the browser. Only refills a field that was masked-and-blanked; a
            // field the user actually cleared or typed is respected.
            $resolved = $this->resolve_saved_profile_identity( $order );
            if ( $tckn_was_masked && '' === $tckn && '' !== $resolved['personal_id'] ) {
                $tckn = $resolved['personal_id'];
                if ( '' === $type ) { $type = 'individual'; }
            }
            if ( $vkn_was_masked && '' === $vkn && '' !== $resolved['business_id'] ) {
                $vkn = $resolved['business_id'];
                if ( '' === $type ) { $type = 'company'; }
            }
        }

        if ( $is_place_order ) {
            $this->validate_blocks_selected_addresses( $order );
            $vt = $type ?: ( ( $vkn !== '' || $company !== '' ) ? 'company' : 'individual' );
            if ( $this->required_identity_storage_unavailable( $vt ) ) {
                $this->throw_checkout_error(
                    __( 'Invoice identity could not be stored securely. Please try again or contact the store.', 'codela-commerce-toolkit' ),
                    'codela_identity_vault_not_ready'
                );
            }
            if ( $vt === 'individual' ) {
                if ( $this->invoice_field_required( $s, 'personal_id', $schema ) && $tckn === '' ) {
                    $this->throw_checkout_error( (string) ( $schema['messages']['personal_id_required'] ?? __( 'Please enter a personal ID.', 'codela-commerce-toolkit' ) ) );
                }
                if ( $this->invoice_field_visible( $s, 'personal_id', $schema ) && $tckn !== '' && ! $this->is_valid_personal_tax_id( $tckn ) ) {
                    $this->throw_checkout_error( (string) ( $schema['messages']['personal_id_invalid'] ?? __( 'Personal ID looks invalid.', 'codela-commerce-toolkit' ) ) );
                }
            } else {
                if ( $this->invoice_field_required( $s, 'business_id', $schema ) && $vkn === '' ) {
                    $this->throw_checkout_error( (string) ( $schema['messages']['business_id_required'] ?? __( 'Business tax ID is required.', 'codela-commerce-toolkit' ) ) );
                }
                if ( $this->invoice_field_visible( $s, 'business_id', $schema ) && $vkn !== '' && ! $this->is_valid_company_tax_id( $vkn ) ) {
                    $this->throw_checkout_error( (string) ( $schema['messages']['business_id_invalid'] ?? __( 'Business tax ID looks invalid.', 'codela-commerce-toolkit' ) ) );
                }
                if ( $this->invoice_field_required( $s, 'company_name', $schema ) && $company === '' ) {
                    $this->throw_checkout_error( (string) ( $schema['messages']['company_name_required'] ?? __( 'Company name is required.', 'codela-commerce-toolkit' ) ) );
                }
                if ( $this->invoice_field_required( $s, 'tax_office', $schema ) && $tax_office === '' ) {
                    $this->throw_checkout_error( (string) ( $schema['messages']['tax_office_required'] ?? __( 'Tax authority is required.', 'codela-commerce-toolkit' ) ) );
                }
            }
        }

        $save_type = $type ?: ( ( $vkn !== '' || $company !== '' ) ? 'company' : 'individual' );
        if ( 'company' === $save_type ) {
            $tckn = '';
            $vkn = $this->invoice_field_visible( $s, 'business_id', $schema ) ? $vkn : '';
            $tax_office = $this->invoice_field_visible( $s, 'tax_office', $schema ) ? $tax_office : '';
            $company = $this->invoice_field_visible( $s, 'company_name', $schema ) ? $company : '';
        } else {
            $tckn = $this->invoice_field_visible( $s, 'personal_id', $schema ) ? $tckn : '';
            $vkn = '';
            $tax_office = '';
            $company = '';
        }

        // P2.1: route through the single write chokepoint (encrypted snapshot when
        // enabled, legacy plaintext otherwise).
        $this->persist_order_invoice_identity( $order, $save_type, $tckn, $vkn, $tax_office, $company, $is_place_order );
    }

    /* ─────────────────────────────────────────────────────────────
       YARDIMCI METODLAR
    ───────────────────────────────────────────────────────────── */
    private function apply_checkout_customer_type_change( int $order_id, string $target_type ) {
        $target_type = $this->normalize_explicit_customer_type( $target_type );
        if ( $order_id <= 0 || '' === $target_type ) {
            return new \WP_Error( 'invalid_checkout_customer_type', __( 'Checkout customer type action requires a valid order and target type.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'checkout_customer_type_order_not_found', __( 'The linked order could not be found for the checkout action.', 'codela-commerce-toolkit' ) );
        }
        if ( ! in_array( $order->get_meta( '_codela_identity_legal_hold', true ), [ '', 0, '0', false, null ], true ) ) {
            return new \WP_Error( 'checkout_identity_legal_hold', __( 'The order identity is under a documented legal hold and cannot be changed.', 'codela-commerce-toolkit' ) );
        }
        $identity_store = '\\Codela\\Identity\\OrderIdentityStore';
        if ( class_exists( $identity_store ) && $identity_store::has_snapshot( $order ) ) {
            // Customer type is authenticated inside the canonical snapshot. A
            // standalone type flip would create contradictory metadata; require
            // the personal/company identity action to reseal the whole profile.
            return new \WP_Error( 'checkout_identity_type_requires_profile', __( 'An encrypted order identity type cannot be changed without supplying and resealing the matching invoice identity profile.', 'codela-commerce-toolkit' ) );
        }

        $order->update_meta_data( '_codela_customer_type', $target_type );
        $order->save_meta_data();

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: target customer type. */
                    __( 'Codela Advanced Checkout: customer type updated to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $target_type
                )
            );
        }

        return true;
    }

    private function apply_checkout_personal_tax_id_change( int $order_id, string $personal_id ) {
        $personal_id = $this->sanitize_personal_tax_id( $personal_id );

        if ( $order_id <= 0 || '' === $personal_id ) {
            return new \WP_Error( 'invalid_checkout_personal_tax_id', __( 'Checkout personal ID action requires a valid order and personal ID.', 'codela-commerce-toolkit' ) );
        }

        if ( ! $this->is_valid_personal_tax_id( $personal_id ) ) {
            return new \WP_Error( 'invalid_checkout_personal_tax_id_value', __( 'The provided personal ID is not valid for the active checkout region.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'checkout_personal_tax_id_order_not_found', __( 'The linked order could not be found for the checkout personal ID action.', 'codela-commerce-toolkit' ) );
        }

        // P2.1: route through the write chokepoint (seals when encrypted-write is on).
        try {
            $this->persist_order_invoice_identity( $order, 'individual', $personal_id, '', '', '' );
        } catch ( \Throwable $throwable ) {
            return new \WP_Error( 'checkout_personal_identity_write_failed', __( 'The personal identity update could not be stored securely.', 'codela-commerce-toolkit' ) );
        }

        if ( method_exists( $order, 'add_order_note' ) ) {
            // P0.2: never write the identity number (or any part of it) into an
            // order note. The note only records that the field changed.
            $order->add_order_note(
                __( 'Codela Advanced Checkout: personal invoice identity updated by canvas automation.', 'codela-commerce-toolkit' )
            );
        }

        return true;
    }

    private function apply_checkout_company_tax_profile_change( int $order_id, string $business_id, string $company_name, string $tax_office = '' ) {
        $business_id  = $this->sanitize_company_tax_id( $business_id );
        $company_name = sanitize_text_field( $company_name );
        $tax_office   = sanitize_text_field( $tax_office );

        if ( $order_id <= 0 || '' === $business_id || '' === $company_name ) {
            return new \WP_Error( 'invalid_checkout_company_tax_profile', __( 'Checkout company tax profile action requires a valid order, business tax ID, and company name.', 'codela-commerce-toolkit' ) );
        }

        if ( ! $this->is_valid_company_tax_id( $business_id ) ) {
            return new \WP_Error( 'invalid_checkout_company_tax_id_value', __( 'The provided business tax ID is not valid for the active checkout region.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'checkout_company_tax_profile_order_not_found', __( 'The linked order could not be found for the checkout company tax profile action.', 'codela-commerce-toolkit' ) );
        }

        // P2.1: route through the write chokepoint (seals when encrypted-write is on).
        try {
            $this->persist_order_invoice_identity( $order, 'company', '', $business_id, $tax_office, $company_name );
        } catch ( \Throwable $throwable ) {
            return new \WP_Error( 'checkout_company_identity_write_failed', __( 'The company identity update could not be stored securely.', 'codela-commerce-toolkit' ) );
        }

        if ( method_exists( $order, 'add_order_note' ) ) {
            // P0.2: never write the business tax ID (or company name) into an
            // order note. The note only records that the field changed.
            $order->add_order_note(
                __( 'Codela Advanced Checkout: company invoice identity updated by canvas automation.', 'codela-commerce-toolkit' )
            );
        }

        return true;
    }

    public function handle_canvas_checkout_customer_type_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $target_type   = sanitize_key( (string) ( $node['target_type'] ?? '' ) );

        if ( $order_id <= 0 || '' === $target_type ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Checkout customer type action requires both an order payload and target type.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_checkout_customer_type_change( $order_id, $target_type );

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
                /* translators: 1: order ID, 2: target customer type. */
                __( 'Checkout customer type for order #%1$d changed to %2$s.', 'codela-commerce-toolkit' ),
                $order_id,
                $this->normalize_explicit_customer_type( $target_type )
            )
        );
    }

    public function handle_canvas_checkout_personal_tax_id_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $personal_id   = (string) ( $node['personal_id'] ?? '' );

        if ( $order_id <= 0 || '' === trim( $personal_id ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Checkout personal ID action requires both an order payload and personal ID.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_checkout_personal_tax_id_change( $order_id, $personal_id );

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
                // P0.2: the bridge log records the change without the identity number.
                /* translators: %d: order ID; the identity number is intentionally excluded. */
                __( 'Checkout personal identity for order #%d updated.', 'codela-commerce-toolkit' ),
                $order_id
            )
        );
    }

    public function handle_canvas_checkout_company_tax_profile_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $business_id   = (string) ( $node['business_id'] ?? '' );
        $company_name  = (string) ( $node['company_name'] ?? '' );
        $tax_office    = (string) ( $node['tax_office'] ?? '' );

        if ( $order_id <= 0 || '' === trim( $business_id ) || '' === trim( $company_name ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Checkout company tax profile action requires an order payload, business tax ID, and company name.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_checkout_company_tax_profile_change( $order_id, $business_id, $company_name, $tax_office );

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
                // P0.2: the bridge log records the change without the tax ID / company name.
                /* translators: %d: order ID; the tax ID and company name are intentionally excluded. */
                __( 'Checkout company identity for order #%d updated.', 'codela-commerce-toolkit' ),
                $order_id
            )
        );
    }

    private function normalize_customer_type( string $type ) : string {
        if ( in_array( $type, ['corporate', 'kurumsal', 'business', 'kurum'], true ) ) return 'company';
        return ( $type === 'company' ) ? 'company' : 'individual';
    }

    /** Strict parser for explicit mutation commands; unknown input is invalid. */
    private function normalize_explicit_customer_type( string $type ) : string {
        $type = sanitize_key( $type );
        if ( in_array( $type, [ 'company', 'corporate', 'kurumsal', 'business', 'kurum' ], true ) ) {
            return 'company';
        }
        if ( in_array( $type, [ 'individual', 'personal', 'bireysel' ], true ) ) {
            return 'individual';
        }
        return '';
    }

    private function default_key_for_type( string $type ) : string {
        return $type === 'company' ? self::DEFAULT_COMPANY_KEY : self::DEFAULT_INDIVIDUAL_KEY;
    }
    private function set_default_address_for_type( int $uid, string $type, string $address_id ) : void {
        $key = $this->default_key_for_type( $type );
        if ( (string) get_user_meta( $uid, $key, true ) === $address_id ) {
            return;
        }
        update_user_meta( $uid, $key, $address_id );
    }
    private function get_default_address_for_type( int $uid, string $type ) : string {
        return (string) get_user_meta( $uid, $this->default_key_for_type( $type ), true );
    }

    private function get_checkout_region() : string {
        return strtoupper( (string) ( function_exists( 'codela_get_site_region' ) ? codela_get_site_region() : 'GLOBAL' ) );
    }

    /**
     * P1.4 mask-submission guard: a legitimate identity/tax number never
     * contains an asterisk. If a masked placeholder (e.g. "*******8901" from a
     * hardened prefill) is submitted, treat it as "no value provided" so a mask
     * can never be sanitized/validated/stored as a real identity. The authentic
     * value is attached server-side by opaque profile reference instead.
     */
    private function identity_input_is_masked_placeholder( string $value ) : bool {
        return false !== strpos( $value, '*' );
    }

    private function sanitize_personal_tax_id( string $value ) : string {
        $region = $this->get_checkout_region();
        $value  = trim( $value );
        if ( $this->identity_input_is_masked_placeholder( $value ) ) {
            return '';
        }
        if ( $region === 'TR' ) {
            return preg_replace( '/\D+/', '', $value );
        }
        return strtoupper( preg_replace( '/[^A-Za-z0-9\- ]+/', '', $value ) );
    }

    private function sanitize_company_tax_id( string $value ) : string {
        $region = $this->get_checkout_region();
        $value  = trim( $value );
        if ( $this->identity_input_is_masked_placeholder( $value ) ) {
            return '';
        }
        if ( $region === 'TR' ) {
            return preg_replace( '/\D+/', '', $value );
        }
        return strtoupper( preg_replace( '/[^A-Za-z0-9]+/', '', $value ) );
    }

    private function is_valid_personal_tax_id( string $value ) : bool {
        $region = $this->get_checkout_region();
        if ( $value === '' ) {
            return false;
        }
        if ( $region === 'TR' ) {
            if ( 'format_only' === ( $this->cfg()['personal_id_validation_mode'] ?? 'strict' ) ) {
                return (bool) preg_match( '/^[1-9][0-9]{10}$/', $value );
            }
            return $this->is_valid_tckn( $value );
        }
        $alnum = preg_replace( '/[^A-Za-z0-9]+/', '', $value );
        if ( $region === 'US' ) {
            $digits = preg_replace( '/\D+/', '', $value );
            return strlen( $digits ) >= 9;
        }
        return strlen( $alnum ) >= 4;
    }

    private function is_valid_company_tax_id( string $value ) : bool {
        $region = $this->get_checkout_region();
        if ( $value === '' ) {
            return false;
        }
        if ( $region === 'TR' ) {
            return $this->is_valid_vkn( $value );
        }
        $alnum = preg_replace( '/[^A-Za-z0-9]+/', '', $value );
        if ( $region === 'US' ) {
            return strlen( $alnum ) >= 9;
        }
        return strlen( $alnum ) >= 4;
    }

    private function get_current_uid() : int { return (int) get_current_user_id(); }
    private function invoice_fields_on() : bool { return ! empty( $this->cfg()['billing_fields_enabled'] ); }
    private function address_on() : bool {
        return codela_is_module_active( 'address' );
    }

    public function add_body_class( array $c ) : array {
        if ( function_exists( 'is_checkout' ) && is_checkout() && ! empty( $this->cfg()['enabled'] ) ) {
            $c[] = 'codela-checkout-pro-active';
        }
        return $c;
    }
    public function render_settings_page() { $s = $this->cfg(); include __DIR__ . '/views/settings.php'; }

    private function is_blocks_checkout() : bool {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! function_exists( 'has_block' ) ) return false;
        $pid  = (int) get_option( 'woocommerce_checkout_page_id' );
        $post = $pid > 0 ? get_post( $pid ) : null;
        if ( ! $post ) return false;
        return has_block( 'woocommerce/checkout', $post ) || has_block( 'woocommerce/checkout-fields-block', $post );
    }

    private function get_blocks_field( string $field_id, $order ) {
        if ( function_exists( 'codela_get_additional_checkout_field_value' ) ) {
            $val = codela_get_additional_checkout_field_value( $field_id, $order, 'other' );
            if ( $val !== null && $val !== '' ) return $val;
        }
        if ( method_exists( $order, 'get_meta' ) ) {
            $val = $order->get_meta( $field_id, true );
            if ( $val !== '' && $val !== null ) return $val;
            $val = $order->get_meta( '_' . str_replace( '/', '_', $field_id ), true );
            if ( $val !== '' && $val !== null ) return $val;
        }
        return '';
    }

    private function normalize_address_match_value( $value ) : string {
        $value = trim( wp_strip_all_tags( (string) $value ) );
        if ( function_exists( 'remove_accents' ) ) {
            $value = remove_accents( $value );
        }
        $value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
        return (string) preg_replace( '/\s+/u', ' ', $value );
    }

    private function find_saved_invoice_for_order( $order ) : array {
        if ( ! $order instanceof \WC_Order ) {
            return [];
        }

        $uid = (int) $order->get_customer_id();
        if ( $uid <= 0 ) {
            $uid = $this->get_current_uid();
        }
        if ( $uid <= 0 ) {
            return [];
        }

        $order_values = [
            'first_name' => $order->get_billing_first_name(),
            'last_name'  => $order->get_billing_last_name(),
            'address_1'  => $order->get_billing_address_1(),
            'city'       => $order->get_billing_city(),
            'state'      => $order->get_billing_state(),
            'postcode'   => $order->get_billing_postcode(),
            'country'    => $order->get_billing_country(),
        ];
        $order_company = $this->normalize_address_match_value( $order->get_billing_company() );
        $best_invoice  = [];
        $best_score    = -1;

        foreach ( $this->get_addresses( $uid ) as $entry ) {
            $data = is_array( $entry['data'] ?? null ) ? $entry['data'] : [];
            $invoice = is_array( $entry['invoice'] ?? null ) ? $entry['invoice'] : [];
            $data['city'] = '' !== trim( (string) ( $data['district'] ?? '' ) )
                ? (string) $data['district']
                : (string) ( $data['city'] ?? '' );

            $score = 0;
            $identity_matches = 0;
            $rejected = false;
            foreach ( [ 'address_1', 'city', 'state' ] as $key ) {
                $order_value = $this->normalize_address_match_value( $order_values[ $key ] ?? '' );
                $saved_value = $this->normalize_address_match_value( $data[ $key ] ?? '' );
                if ( '' === $order_value || '' === $saved_value ) {
                    continue;
                }
                if ( $order_value !== $saved_value ) {
                    $rejected = true;
                    break;
                }
                $score += 3;
                ++$identity_matches;
            }
            if ( $rejected || $identity_matches < 2 ) {
                continue;
            }

            foreach ( [ 'first_name', 'last_name', 'postcode', 'country' ] as $key ) {
                $order_value = $this->normalize_address_match_value( $order_values[ $key ] ?? '' );
                $saved_value = $this->normalize_address_match_value( $data[ $key ] ?? '' );
                if ( '' !== $order_value && $order_value === $saved_value ) {
                    ++$score;
                }
            }

            $type = $this->saved_address_customer_type( $entry, $invoice );
            $candidate_company = $this->normalize_address_match_value( $invoice['company_name'] ?? $data['company'] ?? '' );
            if ( '' !== $order_company ) {
                $score += 'company' === $type ? 4 : -4;
                if ( '' !== $candidate_company && $candidate_company === $order_company ) {
                    $score += 4;
                }
            } else {
                $score += 'individual' === $type ? 2 : -1;
            }

            if ( $score > $best_score ) {
                $invoice['customer_type'] = $type;
                $best_invoice = $invoice;
                $best_score = $score;
            }
        }

        return $best_invoice;
    }

    private function persist_blocks_invoice_fields( $order, array $values ) : void {
        $service = null;
        if (
            class_exists( '\Automattic\WooCommerce\Blocks\Package' )
            && class_exists( '\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields' )
        ) {
            try {
                $service = \Automattic\WooCommerce\Blocks\Package::container()->get(
                    \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class
                );
            } catch ( \Throwable $e ) {
                $service = null;
            }
        }

        foreach ( $values as $field_id => $value ) {
            if ( $service && method_exists( $service, 'persist_field_for_order' ) ) {
                $service->persist_field_for_order( $field_id, $value, $order, 'other', false );
            } else {
                $order->update_meta_data( '_wc_other/' . $field_id, $value );
            }
        }
    }

    private function get_order_invoice_value( $order, string $field_id, string $legacy_meta ) : string {
        // P2.1 dual-read: a canonical encrypted snapshot takes precedence; when no
        // snapshot exists (encrypted-write disabled), fall back to the legacy
        // Blocks field / plaintext meta exactly as before.
        if ( class_exists( '\\Codela\\Identity\\OrderIdentityStore' ) ) {
            $canonical = (string) preg_replace( '#^codela/cp_#', '', $field_id );
            if ( '' !== $canonical ) {
                $has_snapshot  = \Codela\Identity\OrderIdentityStore::has_snapshot( $order );
                $snapshot_value = \Codela\Identity\OrderIdentityStore::read_field( $order, $canonical );
                if ( is_wp_error( $snapshot_value ) ) {
                    // A canonical snapshot is authoritative. A malformed envelope,
                    // invalid AAD or decrypt failure must never be reinterpreted as
                    // permission to expose an older plaintext alias.
                    return '';
                }
                if ( null !== $snapshot_value ) {
                    return (string) $snapshot_value;
                }
                if ( $has_snapshot ) {
                    return '';
                }
                // No snapshot. For sealed fields, honour the legacy-reader switch
                // (P2.5): once migration is complete the plaintext fallback is
                // disabled and a missing snapshot fails closed.
                if ( in_array( $canonical, [ 'personal_id', 'business_id' ], true )
                    && function_exists( 'codela_identity_legacy_reader_enabled' )
                    && ! codela_identity_legacy_reader_enabled() ) {
                    return '';
                }
            }
        }
        $value = (string) $this->get_blocks_field( $field_id, $order );
        if ( '' === $value && method_exists( $order, 'get_meta' ) ) {
            $legacy_keys = [ $legacy_meta ];
            if ( '_codela_personal_id' === $legacy_meta ) {
                $legacy_keys[] = '_codela_tckn';
            } elseif ( '_codela_business_id' === $legacy_meta ) {
                $legacy_keys[] = '_codela_vkn';
            }
            foreach ( array_unique( $legacy_keys ) as $legacy_key ) {
                $value = (string) $order->get_meta( $legacy_key, true );
                if ( '' !== $value ) {
                    break;
                }
            }
        }
        return $value;
    }

    /** Immutable capture policy for sealing an order's invoice identity (P2.1). */
    private function identity_write_policy( $order, string $type ) : array {
        $s      = $this->cfg();
        $region = strtoupper( (string) $this->get_checkout_region() );
        $billing_country = method_exists( $order, 'get_billing_country' )
            ? strtoupper( sanitize_key( (string) $order->get_billing_country() ) )
            : '';
        $issuing_country = preg_match( '/^[A-Z]{2}$/', $billing_country )
            ? $billing_country
            : ( 'TR' === $region ? 'TR' : 'unknown' );
        $capture_purpose = 'company' === $type
            ? 'business_tax_invoice'
            : ( (string) ( $s['personal_id_capture_purpose'] ?? '' ) ?: 'unspecified' );
        return [
            'region'                     => $region,
            'issuing_country'            => $issuing_country,
            'capture_purpose'            => $capture_purpose,
            // D6: order/invoice identity kept 10 years (TTK m.82). Legal holds override.
            'retention_class'            => 'tax_record_ttk_10y',
            'validation_profile_version' => 'TR' === $region ? 'tr-tckn-v1' : 'none',
            'source'                     => 'checkout',
        ];
    }

    /**
     * Single write chokepoint for an order's invoice identity (P2.1). When
     * sensitive number is present, encrypted-new-write must be explicitly enabled
     * and healthy. The value is sealed into the canonical snapshot and is NEVER
     * written to legacy meta / Blocks fields (design rule #9). A disabled or
     * unhealthy vault fails the checkout instead of creating new plaintext.
     * `$enforce_required_policy` is enabled only on final checkout writes; draft
     * Store API updates and audited order-management actions have separate rules.
     */
    private function persist_order_invoice_identity( $order, string $type, string $tckn, string $vkn, string $tax_office, string $company, bool $enforce_required_policy = false ) : void {
        $order_id  = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
        $legal_hold = $order_id > 0 && method_exists( $order, 'get_meta' )
            && ! in_array( $order->get_meta( '_codela_identity_legal_hold', true ), [ '', 0, '0', false, null ], true );
        if ( $legal_hold ) {
            // A legal hold freezes the historical identity snapshot and every
            // plaintext source copy. Mutating either one requires the hold to be
            // explicitly released through the audited operations command.
            $this->throw_identity_storage_error( 'identity_legal_hold' );
        }
        $encrypted_write_requested = function_exists( 'codela_identity_encrypted_writes_enabled' )
            && codela_identity_encrypted_writes_enabled();
        $has_identity = '' !== trim( $tckn ) || '' !== trim( $vkn );
        if ( $enforce_required_policy && $this->required_identity_storage_unavailable( $type ) ) {
            $this->throw_identity_storage_error( 'identity_required_vault_not_ready' );
        }
        if ( '' !== trim( $tckn ) && '' === sanitize_key( (string) ( $this->cfg()['personal_id_capture_purpose'] ?? '' ) ) ) {
            $this->throw_identity_storage_error( 'identity_capture_purpose_required' );
        }
        $use_vault = $order_id > 0
            && class_exists( '\\Codela\\Identity\\OrderIdentityStore' )
            && \Codela\Identity\OrderIdentityStore::is_enabled();

        if ( $has_identity && ( ! $encrypted_write_requested || ! $use_vault ) ) {
            $this->throw_identity_storage_error( 'identity_vault_not_ready' );
        }

        if ( ! $has_identity ) {
            $this->persist_blocks_invoice_fields( $order, [
                'codela/cp_customer_type' => $type,
                'codela/cp_personal_id'   => '',
                'codela/cp_business_id'   => '',
                'codela/cp_tax_office'    => $tax_office,
                'codela/cp_company_name'  => $company,
            ] );
            $order->update_meta_data( '_codela_customer_type', $type );
            $order->update_meta_data( '_codela_tax_office',    $tax_office );
            $order->update_meta_data( '_codela_company_name',  $company );
            // Existing plaintext aliases are historical source records. This
            // normal write path never purges them; only the separately approved,
            // verified migration command may do that.
            $order->save_meta_data();
            return;
        }

        if ( $use_vault ) {
            $sealed = \Codela\Identity\OrderIdentityStore::seal_snapshot( $order_id, [
                'customer_type' => $type,
                'personal_id'   => $tckn,
                'business_id'   => $vkn,
                'tax_office'    => $tax_office,
                'company_name'  => $company,
            ], $this->identity_write_policy( $order, $type ) );

            if ( ! is_wp_error( $sealed ) ) {
                // The encrypted snapshot is authoritative; store only non-sensitive
                // plaintext and never persist the raw identity numbers.
                $this->persist_blocks_invoice_fields( $order, [
                    'codela/cp_customer_type' => $type,
                    'codela/cp_personal_id'   => '',
                    'codela/cp_business_id'   => '',
                    'codela/cp_tax_office'    => $tax_office,
                    'codela/cp_company_name'  => $company,
                ] );
                $order->update_meta_data( '_codela_customer_type', $type );
                $order->update_meta_data( '_codela_tax_office',    $tax_office );
                $order->update_meta_data( '_codela_company_name',  $company );
                // Never fold legacy cleanup into an ordinary checkout/canvas
                // update. Cleanup requires the explicit purge approval, CAS
                // verification and legal-hold checks in OrderIdentityStore.
                $order->save_meta_data();
                return;
            }
            $code = is_wp_error( $sealed ) ? $sealed->get_error_code() : 'identity_seal_failed';
            $this->throw_identity_storage_error( sanitize_key( (string) $code ) ?: 'identity_seal_failed' );
        }

        // The only path reaching this point is a programming error. Keep the
        // invariant explicit so a future refactor cannot re-introduce a silent
        // plaintext compatibility write.
        $this->throw_identity_storage_error( 'identity_secure_write_unreachable' );
    }

    /**
     * Stop the current write without ever placing the identifier in an exception,
     * notice or log context. WooCommerce catches WC_Data_Exception during checkout;
     * other callers receive an equivalent RuntimeException.
     */
    private function throw_identity_storage_error( string $code ) : void {
        $message = __( 'Invoice identity could not be stored securely. Please try again or contact the store.', 'codela-commerce-toolkit' );
        do_action( 'codela_identity_write_failed', sanitize_key( $code ) );
        if ( class_exists( '\\WC_Data_Exception' ) ) {
            throw new \WC_Data_Exception( 'codela_identity_secure_storage_failed', esc_html( $message ) );
        }
        throw new \RuntimeException( esc_html( $message ) );
    }

    private function is_valid_tckn( string $tckn ) : bool {
        if ( ! preg_match( '/^[1-9][0-9]{10}$/', $tckn ) ) return false;
        $d   = array_map( 'intval', str_split( $tckn ) );
        $odd = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $evn = $d[1] + $d[3] + $d[5] + $d[7];
        $c10 = ( ( $odd * 7 ) - $evn ) % 10;
        if ( $c10 < 0 ) $c10 += 10;
        return ( $d[9] === $c10 && $d[10] === ( $odd + $evn + $d[9] ) % 10 );
    }

    private function is_valid_vkn( string $vkn ) : bool {
        if ( ! preg_match( '/^[0-9]{10}$/', $vkn ) ) return false;
        $digits = array_map( 'intval', str_split( $vkn ) );
        $sum    = 0;
        for ( $i = 0; $i < 9; $i++ ) {
            $tmp = ( $digits[$i] + ( 9 - $i ) ) % 10;
            $pow = (int) ( pow( 2, ( 9 - $i ) ) % 9 );
            $val = ( $tmp * $pow ) % 9;
            if ( $tmp !== 0 && $val === 0 ) $val = 9;
            $sum += $val;
        }
        return $digits[9] === ( 10 - ( $sum % 10 ) ) % 10;
    }

    /* ─────────────────────────────────────────────────────────────
       ADDRESS BOOK (AddressBook) STATIC METHODS
    ───────────────────────────────────────────────────────────── */
    public static function ab_get_addresses( int $user_id ) : array {
        $cache = &self::_ab_cache();
        if ( isset( $cache[ $user_id ] ) ) return $cache[ $user_id ];

        $raw = get_user_meta( $user_id, self::ADDRESSES_META_KEY, true );

        // Migrate from old keys only once
        if ( empty( $raw ) && ! get_user_meta( $user_id, self::MIGRATION_FLAG_KEY, true ) ) {
            $raw = self::maybe_migrate_legacy_addresses( $user_id );
            update_user_meta( $user_id, self::MIGRATION_FLAG_KEY, '1' );
        }
        if ( empty( $raw ) ) {
            $raw = self::maybe_migrate_wc_core_addresses( $user_id );
        }

        if ( is_string( $raw ) && $raw !== '' ) {
            $decoded = json_decode( $raw, true );
            if ( is_array( $decoded ) ) $raw = $decoded;
            else { $maybe = maybe_unserialize( $raw ); if ( is_array( $maybe ) ) $raw = $maybe; }
        }

        $list = is_array( $raw ) ? $raw : [];
        $out     = [];
        $changed = false;
        foreach ( $list as $a ) {
            if ( ! is_array( $a ) ) continue;
            $id = sanitize_text_field( (string) ( $a['id'] ?? '' ) );
            if ( $id === '' ) continue;
            $type = sanitize_key( (string) ( $a['type'] ?? 'individual' ) );
            if ( $type !== 'company' ) $type = 'individual';
            $identity_profile_id = sanitize_text_field( (string) ( $a[ self::IDENTITY_PROFILE_REF_KEY ] ?? '' ) );
            $fields     = self::sanitize_fields( is_array( $a['fields'] ?? null ) ? $a['fields'] : [] );
            $normalized = self::normalize_address_fields( $fields );
            if ( $normalized !== $fields ) {
                $changed = true;
            }
            $usage = self::normalize_address_usage( $a['usage'] ?? [ 'billing', 'shipping' ] );
            if ( ! array_key_exists( 'usage', $a ) || $usage !== $a['usage'] ) {
                $changed = true;
            }
            if ( ! array_key_exists( 'is_default_shipping', $a ) ) {
                $changed = true;
            }
            $out[] = [
                'id'                    => $id,
                'label'                 => self::normalize_label( (string) ( $a['label'] ?? '' ) ),
                'type'                  => $type,
                'is_default_individual' => ! empty( $a['is_default_individual'] ),
                'is_default_company'    => ! empty( $a['is_default_company'] ),
                'usage'                 => $usage,
                'is_default_shipping'   => ! empty( $a['is_default_shipping'] ),
                self::IDENTITY_PROFILE_REF_KEY => $identity_profile_id,
                'fields'                => $normalized,
            ];
        }
        $has_shipping_default = false;
        foreach ( $out as $address ) {
            if ( ! empty( $address['is_default_shipping'] ) && in_array( 'shipping', $address['usage'], true ) ) {
                $has_shipping_default = true;
                break;
            }
        }
        if ( ! $has_shipping_default ) {
            foreach ( $out as &$address ) {
                if ( in_array( 'shipping', $address['usage'], true ) ) {
                    $address['is_default_shipping'] = true;
                    $has_shipping_default = true;
                    $changed = true;
                    break;
                }
            }
            unset( $address );
        }
        if ( $changed && ! empty( $out ) ) {
            update_user_meta(
                $user_id,
                self::ADDRESSES_META_KEY,
                wp_json_encode( array_values( $out ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
            );
        }
        $cache[ $user_id ] = array_values( $out );
        return $cache[ $user_id ];
    }

    /**
     * Seed the address book from WooCommerce's standard customer meta.
     *
     * WooCommerce stores one billing and one shipping address. Keeping them as
     * separate role-aware entries avoids losing an existing delivery address
     * when the enhanced checkout is enabled for the first time.
     */
    private static function maybe_migrate_wc_core_addresses( int $user_id ) : array {
        if ( $user_id <= 0 ) {
            return [];
        }

        $billing_fields = [];
        foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'email', 'neighborhood', 'district' ] as $field ) {
            $billing_fields[ 'billing_' . $field ] = (string) get_user_meta( $user_id, 'billing_' . $field, true );
        }

        $shipping_fields = [];
        foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'neighborhood', 'district' ] as $field ) {
            $shipping_fields[ 'billing_' . $field ] = (string) get_user_meta( $user_id, 'shipping_' . $field, true );
        }

        $has_billing  = self::wc_core_address_has_content( $billing_fields );
        $has_shipping = self::wc_core_address_has_content( $shipping_fields );
        if ( ! $has_billing && ! $has_shipping ) {
            return [];
        }

        $stored_type  = sanitize_key( (string) get_user_meta( $user_id, 'codela_customer_type', true ) );
        $personal_id  = (string) ( get_user_meta( $user_id, 'codela_personal_id', true ) ?: get_user_meta( $user_id, 'codela_tckn', true ) );
        $business_id  = (string) ( get_user_meta( $user_id, 'codela_business_id', true ) ?: get_user_meta( $user_id, 'codela_vkn', true ) );
        $tax_office   = (string) get_user_meta( $user_id, 'codela_tax_office', true );
        $stored_company_name = (string) get_user_meta( $user_id, 'codela_company_name', true );
        $company_name = $stored_company_name;
        if ( '' === trim( $company_name ) ) {
            $company_name = (string) ( $billing_fields['billing_company'] ?? '' );
        }
        $type = (
            in_array( $stored_type, [ 'company', 'corporate', 'kurumsal', 'business', 'kurum' ], true )
            || '' !== trim( $business_id )
            || '' !== trim( $tax_office )
            || '' !== trim( $stored_company_name )
            || ( '' === $stored_type && '' !== trim( (string) ( $billing_fields['billing_company'] ?? '' ) ) )
        ) ? 'company' : 'individual';
        $distinct_shipping = $has_shipping && (
            ! $has_billing
            || self::wc_core_address_fingerprint( $billing_fields ) !== self::wc_core_address_fingerprint( $shipping_fields )
        );
        $migrated = [];

        if ( $has_billing ) {
            $billing_fields['codela_customer_type'] = $type;
            $billing_fields['codela_tax_office']    = $tax_office;
            $billing_fields['codela_company_name']  = $company_name;
            $migrated[] = [
                'id'                    => 'wc_billing',
                'label'                 => __( 'My Saved Billing Address', 'codela-commerce-toolkit' ),
                'type'                  => $type,
                'is_default_individual' => 'individual' === $type,
                'is_default_company'    => 'company' === $type,
                'usage'                 => $distinct_shipping ? [ 'billing' ] : [ 'billing', 'shipping' ],
                'is_default_shipping'   => ! $distinct_shipping,
                self::IDENTITY_PROFILE_REF_KEY => '',
                'fields'                => self::sanitize_fields( $billing_fields ),
            ];
        }

        if ( $distinct_shipping ) {
            $migrated[] = [
                'id'                    => 'wc_shipping',
                'label'                 => __( 'My Saved Delivery Address', 'codela-commerce-toolkit' ),
                'type'                  => 'individual',
                'is_default_individual' => false,
                'is_default_company'    => false,
                'usage'                 => [ 'shipping' ],
                'is_default_shipping'   => true,
                self::IDENTITY_PROFILE_REF_KEY => '',
                'fields'                => self::sanitize_fields( $shipping_fields ),
            ];
        }

        if ( $migrated ) {
            update_user_meta(
                $user_id,
                self::ADDRESSES_META_KEY,
                wp_json_encode( $migrated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
            );
        }
        return $migrated;
    }

    private static function wc_core_address_has_content( array $fields ) : bool {
        foreach ( [ 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode' ] as $key ) {
            if ( '' !== trim( (string) ( $fields[ $key ] ?? '' ) ) ) {
                return true;
            }
        }
        return false;
    }

    private static function wc_core_address_fingerprint( array $fields ) : string {
        $parts = [];
        foreach ( [ 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_country', 'billing_neighborhood', 'billing_district' ] as $key ) {
            $parts[] = strtolower( trim( (string) ( $fields[ $key ] ?? '' ) ) );
        }
        return implode( '|', $parts );
    }

    private static function maybe_migrate_legacy_addresses( int $user_id ) : array {
        foreach ( ['codela_addressbook', 'codela_billing_addresses'] as $old_key ) {
            $old = get_user_meta( $user_id, $old_key, true );
            if ( empty( $old ) ) continue;

            if ( is_string( $old ) && $old !== '' ) {
                $d = json_decode( $old, true );
                if ( is_array( $d ) ) $old = $d;
                else { $m = maybe_unserialize( $old ); if ( is_array( $m ) ) $old = $m; }
            }
            if ( ! is_array( $old ) || empty( $old ) ) continue;

            $migrated = [];
            foreach ( $old as $a ) {
                if ( ! is_array( $a ) ) continue;
                $id   = sanitize_text_field( (string) ( $a['id'] ?? '' ) );
                if ( $id === '' ) $id = 'addr_' . md5( serialize( $a ) );
                $type = ( ( $a['type'] ?? 'individual' ) === 'company' ) ? 'company' : 'individual';

                if ( isset( $a['fields'] ) && is_array( $a['fields'] ) ) {
                    $migrated[] = [
                        'id'                    => $id,
                        'label'                 => sanitize_text_field( (string) ( $a['label'] ?? __( 'My Saved Billing Address', 'codela-commerce-toolkit' ) ) ),
                        'type'                  => $type,
                        'is_default_individual' => ! empty( $a['is_default_individual'] ),
                        'is_default_company'    => ! empty( $a['is_default_company'] ),
                        'usage'                 => self::normalize_address_usage( $a['usage'] ?? [ 'billing', 'shipping' ] ),
                        'is_default_shipping'   => ! empty( $a['is_default_shipping'] ),
                        self::IDENTITY_PROFILE_REF_KEY => sanitize_text_field( (string) ( $a[ self::IDENTITY_PROFILE_REF_KEY ] ?? '' ) ),
                        // Do not duplicate a legacy plaintext identity into the
                        // new address meta. The old source remains untouched for
                        // the gated legacy reader / separately approved cleanup.
                        'fields'                => self::strip_address_identity_plaintext(
                            self::sanitize_fields( $a['fields'] )
                        ),
                    ];
                    continue;
                }

                $d   = is_array( $a['data']   ?? null ) ? $a['data']   : [];
                $inv = is_array( $a['invoice'] ?? null ) ? $a['invoice'] : [];
                $migrated[] = [
                    'id'                    => $id,
                    'label'                 => sanitize_text_field( (string) ( $a['label'] ?? __( 'My Saved Billing Address', 'codela-commerce-toolkit' ) ) ),
                    'type'                  => $type,
                    'is_default_individual' => ( $type === 'individual' ),
                    'is_default_company'    => ( $type === 'company' ),
                    'usage'                 => [ 'billing', 'shipping' ],
                    'is_default_shipping'   => empty( $migrated ),
                    self::IDENTITY_PROFILE_REF_KEY => sanitize_text_field( (string) ( $a[ self::IDENTITY_PROFILE_REF_KEY ] ?? '' ) ),
                    'fields' => [
                        'billing_first_name'   => (string) ( $d['first_name']   ?? '' ),
                        'billing_last_name'    => (string) ( $d['last_name']    ?? '' ),
                        'billing_phone'        => (string) ( $d['phone']        ?? '' ),
                        'billing_email'        => (string) ( $d['email']        ?? '' ),
                        'billing_country'      => (string) ( $d['country']      ?? '' ),
                        'billing_state'        => (string) ( $d['state']        ?? '' ),
                        'billing_city'         => (string) ( $d['city']         ?? '' ),
                        'billing_neighborhood' => (string) ( $d['neighborhood'] ?? '' ),
                        'billing_district'     => (string) ( $d['district']     ?? '' ),
                        'billing_postcode'     => (string) ( $d['postcode']     ?? '' ),
                        'billing_address_1'    => (string) ( $d['address_1']    ?? '' ),
                        'billing_address_2'    => (string) ( $d['address_2']    ?? '' ),
                        'codela_customer_type' => (string) ( $inv['customer_type'] ?? $type ),
                        'codela_tax_office'    => (string) ( $inv['tax_office']    ?? '' ),
                        'codela_company_name'  => (string) ( $inv['company_name']  ?? '' ),
                    ],
                ];
            }

            if ( ! empty( $migrated ) ) {
                update_user_meta( $user_id, self::ADDRESSES_META_KEY,
                    wp_json_encode( $migrated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
                );
                return $migrated;
            }
        }
        return [];
    }

    public static function ab_save_addresses( int $user_id, array $addresses ) : void {
        // Invalidate static cache so next ab_get_addresses call reads fresh data
        $ref = &self::_ab_cache();
        unset( $ref[ $user_id ] );

        update_user_meta(
            $user_id,
            self::ADDRESSES_META_KEY,
            wp_json_encode( array_values( $addresses ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
        );
    }

    /** Returns a reference to the static cache used by ab_get_addresses. */
    private static function &_ab_cache() : array {
        static $cache = [];
        return $cache;
    }

    public static function get_default_id_for_type( int $user_id, string $type ) : string {
        $type      = $type === 'company' ? 'company' : 'individual';
        $addresses = self::ab_get_addresses( $user_id );
        foreach ( $addresses as $a ) {
            if ( $a['type'] !== $type || ! in_array( 'billing', self::normalize_address_usage( $a['usage'] ?? [] ), true ) ) continue;
            if ( $type === 'individual' && ! empty( $a['is_default_individual'] ) ) return $a['id'];
            if ( $type === 'company'    && ! empty( $a['is_default_company'] ) )    return $a['id'];
        }
        foreach ( $addresses as $a ) {
            if ( $a['type'] === $type && in_array( 'billing', self::normalize_address_usage( $a['usage'] ?? [] ), true ) ) return $a['id'];
        }
        return '';
    }

    private function get_default_shipping_address_id( int $user_id ): string {
        $stored = sanitize_text_field( (string) get_user_meta( $user_id, self::DEFAULT_SHIPPING_KEY, true ) );
        foreach ( self::ab_get_addresses( $user_id ) as $address ) {
            if (
                $stored !== ''
                && (string) ( $address['id'] ?? '' ) === $stored
                && $this->address_supports_usage( $address, 'shipping' )
            ) {
                return $stored;
            }
        }
        foreach ( self::ab_get_addresses( $user_id ) as $address ) {
            if ( ! empty( $address['is_default_shipping'] ) && $this->address_supports_usage( $address, 'shipping' ) ) {
                return (string) ( $address['id'] ?? '' );
            }
        }
        foreach ( self::ab_get_addresses( $user_id ) as $address ) {
            if ( $this->address_supports_usage( $address, 'shipping' ) ) {
                return (string) ( $address['id'] ?? '' );
            }
        }
        return '';
    }

    private static function normalize_label( string $label ) : string {
        $label = trim( $label );
        if ( $label === '' ) return '';
        $label = str_replace( '\\\\u', '\\u', $label );
        $label = preg_replace_callback( '/\\?u([0-9a-fA-F]{4})/', function ( $m ) {
            $bin = @pack( 'H*', $m[1] );
            if ( $bin === false ) return $m[0];
            $chr = function_exists( 'mb_convert_encoding' ) ? @mb_convert_encoding( $bin, 'UTF-8', 'UCS-2BE' ) : false;
            return $chr !== false ? $chr : $m[0];
        }, $label );
        return sanitize_text_field( $label );
    }

    private static function normalize_address_usage( $usage ) : array {
        if ( is_string( $usage ) ) {
            $usage = preg_split( '/[\s,|]+/', $usage );
        }
        if ( ! is_array( $usage ) ) {
            $usage = [ 'billing', 'shipping' ];
        }

        $clean = [];
        foreach ( $usage as $item ) {
            $item = sanitize_key( (string) $item );
            if ( in_array( $item, [ 'billing', 'shipping' ], true ) && ! in_array( $item, $clean, true ) ) {
                $clean[] = $item;
            }
        }
        return $clean ?: [ 'billing', 'shipping' ];
    }

    private function address_supports_usage( array $entry, string $usage ): bool {
        return in_array( $usage, self::normalize_address_usage( $entry['usage'] ?? [ 'billing', 'shipping' ] ), true );
    }

    private static function sanitize_fields( array $fields ) : array {
        $allow = [
            'billing_first_name','billing_last_name','billing_company','billing_phone','billing_email',
            'billing_country','billing_state','billing_city','billing_district','billing_neighborhood',
            'billing_postcode','billing_address_1','billing_address_2',
            'codela_customer_type','codela_personal_id','codela_business_id','codela_tax_office','codela_company_name',
        ];
        $clean = [];
        foreach ( $allow as $k ) {
            if ( ! array_key_exists( $k, $fields ) ) continue;
            $val = $fields[$k];
            if ( is_array( $val ) ) continue;
            $clean[$k] = 'billing_email' === $k ? sanitize_email( (string) $val ) : sanitize_text_field( (string) $val );
        }
        if ( isset( $clean['codela_customer_type'] ) ) {
            $t = sanitize_key( (string) $clean['codela_customer_type'] );
            $clean['codela_customer_type'] = ( $t === 'company' ) ? 'company' : 'individual';
        }
        return $clean;
    }

    private static function normalize_address_fields( array $fields ) : array {
        $city     = trim( (string) ( $fields['billing_city'] ?? '' ) );
        $district = trim( (string) ( $fields['billing_district'] ?? '' ) );

        if ( $city === '' && $district !== '' ) {
            $fields['billing_city'] = $district;
        }
        if ( $district === '' && $city !== '' ) {
            $fields['billing_district'] = $city;
        }

        return $fields;
    }

    private function ensure_defaults( array &$addresses ) : void {
        $hasInd = $hasCom = $hasShipping = false;
        foreach ( $addresses as &$a ) {
            $usage = self::normalize_address_usage( $a['usage'] ?? [ 'billing', 'shipping' ] );
            $a['usage'] = $usage;

            if ( ! in_array( 'billing', $usage, true ) || 'individual' !== ( $a['type'] ?? 'individual' ) ) {
                $a['is_default_individual'] = false;
            }
            if ( ! in_array( 'billing', $usage, true ) || 'company' !== ( $a['type'] ?? 'individual' ) ) {
                $a['is_default_company'] = false;
            }
            if ( ! in_array( 'shipping', $usage, true ) ) {
                $a['is_default_shipping'] = false;
            }

            if ( ! empty( $a['is_default_individual'] ) ) {
                if ( $hasInd ) {
                    $a['is_default_individual'] = false;
                } else {
                    $hasInd = true;
                }
            }
            if ( ! empty( $a['is_default_company'] ) ) {
                if ( $hasCom ) {
                    $a['is_default_company'] = false;
                } else {
                    $hasCom = true;
                }
            }
            if ( ! empty( $a['is_default_shipping'] ) ) {
                if ( $hasShipping ) {
                    $a['is_default_shipping'] = false;
                } else {
                    $hasShipping = true;
                }
            }
        }
        unset( $a );
        if ( ! $hasInd ) {
            foreach ( $addresses as &$a ) {
                if ( $a['type'] === 'individual' && $this->address_supports_usage( $a, 'billing' ) ) { $a['is_default_individual'] = true; break; }
            }
            unset( $a );
        }
        if ( ! $hasCom ) {
            foreach ( $addresses as &$a ) {
                if ( $a['type'] === 'company' && $this->address_supports_usage( $a, 'billing' ) ) { $a['is_default_company'] = true; break; }
            }
            unset( $a );
        }
        if ( ! $hasShipping ) {
            foreach ( $addresses as &$a ) {
                if ( $this->address_supports_usage( $a, 'shipping' ) ) { $a['is_default_shipping'] = true; break; }
            }
            unset( $a );
        }
    }

    /**
     * Sync the default address to WooCommerce standard billing_* user meta.
     * Called after every address save/delete so WC is always up-to-date.
     * This means the plugin can be deactivated without losing billing data.
     */
    private function sync_default_to_wc( int $uid, array $addresses ) : void {
        if ( $uid <= 0 ) return;

        // Find the default individual address (preferred) or first available
        $default = null;
        foreach ( $addresses as $a ) {
            if ( ! empty( $a['is_default_individual'] ) && $this->address_supports_usage( $a, 'billing' ) ) { $default = $a; break; }
        }
        if ( ! $default ) {
            foreach ( $addresses as $a ) {
                if ( ! empty( $a['is_default_company'] ) && $this->address_supports_usage( $a, 'billing' ) ) { $default = $a; break; }
            }
        }
        if ( ! $default ) {
            foreach ( $addresses as $address ) {
                if ( $this->address_supports_usage( $address, 'billing' ) ) {
                    $default = $address;
                    break;
                }
            }
        }

        if ( ! $default ) {
            delete_user_meta( $uid, self::DEFAULT_INDIVIDUAL_KEY );
            delete_user_meta( $uid, self::DEFAULT_COMPANY_KEY );
        }

        $fields = is_array( $default['fields'] ?? null ) ? $default['fields'] : [];

        // Write every billing_ field to WC standard user meta
        $wc_keys = [
            'billing_first_name', 'billing_last_name', 'billing_company',
            'billing_address_1',  'billing_address_2', 'billing_city',
            'billing_state',      'billing_postcode',  'billing_country',
            'billing_phone',      'billing_email',
        ];
        foreach ( $wc_keys as $key ) {
            if ( array_key_exists( $key, $fields ) ) {
                update_user_meta( $uid, $key, (string) $fields[ $key ] );
            }
        }

        // Also write neighborhood and district (safe to store — WC ignores unknown meta)
        foreach ( [ 'billing_neighborhood', 'billing_district' ] as $key ) {
            if ( array_key_exists( $key, $fields ) ) {
                update_user_meta( $uid, $key, (string) $fields[ $key ] );
            }
        }

        $shipping = null;
        foreach ( $addresses as $address ) {
            if ( ! empty( $address['is_default_shipping'] ) && $this->address_supports_usage( $address, 'shipping' ) ) {
                $shipping = $address;
                break;
            }
        }
        if ( ! $shipping ) {
            foreach ( $addresses as $address ) {
                if ( $this->address_supports_usage( $address, 'shipping' ) ) {
                    $shipping = $address;
                    break;
                }
            }
        }
        if ( ! $shipping ) {
            delete_user_meta( $uid, self::DEFAULT_SHIPPING_KEY );
            return;
        }

        update_user_meta( $uid, self::DEFAULT_SHIPPING_KEY, (string) ( $shipping['id'] ?? '' ) );
        $shipping_fields = is_array( $shipping['fields'] ?? null ) ? $shipping['fields'] : [];
        foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ] as $field ) {
            $source = 'billing_' . $field;
            if ( array_key_exists( $source, $shipping_fields ) ) {
                update_user_meta( $uid, 'shipping_' . $field, (string) $shipping_fields[ $source ] );
            }
        }
        foreach ( [ 'neighborhood', 'district' ] as $field ) {
            $source = 'billing_' . $field;
            if ( array_key_exists( $source, $shipping_fields ) ) {
                update_user_meta( $uid, 'shipping_' . $field, (string) $shipping_fields[ $source ] );
            }
        }
    }

    /* ─────────────────────────────────────────────────────────────
       MY ACCOUNT
    ───────────────────────────────────────────────────────────── */
    public function render_addressbook_ui() {
        if ( ! is_user_logged_in() ) return;
        echo '<div class="codela-ab" id="codela-ab-root"></div>';
    }

    public function maybe_override_edit_address_template( $template, $template_name, $template_path ) {
        if ( $template_name !== 'myaccount/form-edit-address.php' ) return $template;
        if ( isset( $_GET['codela_default'] ) || isset( $_GET['codela_use_wc_form'] ) ) return $template;
        if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) return $template;

        $is_custom_endpoint = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'codela-pro-addresses' )
            && get_query_var( 'codela-pro-addresses' ) === 'billing';
        $is_default_endpoint = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' )
            && get_query_var( 'edit-address' ) === 'billing';

        if ( ! $is_custom_endpoint && ! $is_default_endpoint ) return $template;

        $custom = plugin_dir_path( __FILE__ ) . 'templates/myaccount/form-edit-address.php';
        return file_exists( $custom ) ? $custom : $template;
    }

    /**
     * One-time lazy sync: if user has addresses in our book but WC billing_first_name
     * is empty, populate WC meta from the default address. Runs once per session.
     */
    public function maybe_sync_wc_billing() : void {
        if ( ! is_user_logged_in() ) return;
        $uid = get_current_user_id();
        if ( get_user_meta( $uid, 'codela_cp_wc_synced', true ) ) return;
        $addresses = self::ab_get_addresses( $uid );
        if ( empty( $addresses ) ) return;
        $wc_first = (string) get_user_meta( $uid, 'billing_first_name', true );
        if ( $wc_first === '' ) {
            $this->ensure_defaults( $addresses );
            $this->sync_default_to_wc( $uid, $addresses );
        }
        update_user_meta( $uid, 'codela_cp_wc_synced', '1' );
    }

    public function render_manage_link_on_edit_address( $type = '' ) {
        // Only show on the main edit-address list (when type is empty)
        if ( ! empty( $type ) ) return;

        if ( ! is_user_logged_in() ) return;
        $uid  = get_current_user_id();
        $s    = $this->cfg();
        $schema = $this->checkout_schema( $s );
        $list = $this->get_addresses( $uid );
        echo '<div class="codela-maa-inline-section" style="margin-top:28px;">';
        include __DIR__ . '/views/myaccount.php';
        echo '</div>';
    }

    public function render_manage_link() {
        if ( ! is_user_logged_in() ) return;
        $uid  = get_current_user_id();
        $s    = $this->cfg();
        $schema = $this->checkout_schema( $s );
        $list = $this->get_addresses( $uid );
        echo '<div class="codela-maa-inline-section" style="margin-top:28px;">';
        include __DIR__ . '/views/myaccount.php';
        echo '</div>';
    }

    public function render_myaccount_page() {
        $uid  = get_current_user_id();
        $s    = $this->cfg();
        $schema = $this->checkout_schema( $s );
        $list = $this->get_addresses( $uid );
        include __DIR__ . '/views/myaccount.php';
    }

    // ── Order Panel — Billing / Invoice Info ─────────────────────────────────

    /**
     * P1.5 authorization gate for revealing a full identity value.
     *
     * Administrators and WooCommerce order managers are allowed to reveal for
     * invoice preparation. The dedicated capability supports deliberate
     * delegation to another named role, while the filter lets stricter sites
     * narrow the policy through an external IAM adapter.
     */
    private function can_reveal_identity( int $order_id = 0, string $field = '' ) : bool {
        // Order managers (shop managers + admins) must be able to reveal an
        // identity value to issue the required invoice. A deliberately delegated
        // capability is narrower: it is useful only when WordPress/WooCommerce
        // also grants edit access to this exact order. `edit_post` is the object
        // meta-cap used by both the classic order post type and WooCommerce's HPOS
        // capability translator; checking only the primitive edit_shop_orders cap
        // would lose that object boundary.
        $is_order_manager = current_user_can( 'manage_woocommerce' )
            || current_user_can( 'manage_options' );
        $delegated        = current_user_can( 'codela_reveal_identity' );
        $can_edit_order   = false;

        if ( $delegated && $order_id > 0 && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( $order_id );
            $can_edit_order = $order && method_exists( $order, 'get_id' )
                && $order_id === (int) $order->get_id()
                && current_user_can( 'edit_post', $order_id );
        }

        $can      = $is_order_manager || ( $delegated && $can_edit_order );
        $filtered = (bool) apply_filters( 'codela_can_reveal_identity', $can, $order_id, $field );

        // The policy filter may make access stricter, but must not turn a failed
        // base/object authorization into permission to reveal plaintext.
        return $can && $filtered;
    }

    /**
     * Store a metadata-only reveal audit event. The human justification is
     * reduced to a keyed digest so neither identity data nor free text enters
     * the audit trail.
     */
    private function audit_identity_reveal( int $order_id, string $field, string $result, string $reason = '' ) : bool {
        $audit = '\\Codela\\Identity\\IdentityAudit';
        if ( ! class_exists( $audit ) ) {
            return false;
        }

        $entry = [
            'action'      => 'reveal',
            'purpose'     => 'invoice_support',
            'object_type' => 'order',
            'object_id'   => (string) max( 0, $order_id ),
            'field'       => $field,
            'result'      => $result,
        ];
        $store = '\\Codela\\Identity\\OrderIdentityStore';
        if ( $order_id > 0 && class_exists( $store ) ) {
            $meta = $store::field_metadata( $order_id, $field );
            if ( 'ok' === ( $meta['status'] ?? '' ) ) {
                $entry['key_id'] = (string) ( $meta['key_id'] ?? '' );
            }
        }
        if ( '' !== $reason ) {
            $salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'codela-identity-audit';
            $entry['request_ref'] = hash_hmac( 'sha256', $reason, $salt );
        }
        return true === $audit::record( $entry );
    }

    /**
     * Delete an option only while its serialized bytes still match our lock.
     *
     * WordPress has no public compare-and-delete option API. The exact-value SQL
     * predicate prevents an expired owner from deleting a newer actor lock (the
     * usual check-then-delete ABA race). Failure is deliberately fail-closed.
     */
    private function delete_identity_reveal_lock( string $name, array $expected ) : bool {
        global $wpdb;

        if (
            ! isset( $wpdb )
            || ! is_object( $wpdb )
            || empty( $wpdb->options )
            || ! method_exists( $wpdb, 'prepare' )
            || ! method_exists( $wpdb, 'query' )
            || ! function_exists( 'maybe_serialize' )
        ) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic compare-and-delete is unavailable through the Options API.
        $deleted = $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            $name,
            maybe_serialize( $expected )
        ) );
        if ( 1 !== (int) $deleted ) {
            return false;
        }
        if ( function_exists( 'wp_cache_delete' ) ) {
            wp_cache_delete( $name, 'options' );
        }
        return true;
    }

    /** @return array{name:string,value:array{token:string,expires:int}}|false */
    private function acquire_identity_reveal_lock( int $actor ) {
        if (
            $actor <= 0
            || ! function_exists( 'add_option' )
            || ! function_exists( 'get_option' )
        ) {
            return false;
        }

        try {
            $token = bin2hex( random_bytes( 16 ) );
        } catch ( \Throwable $e ) {
            return false;
        }

        $name  = 'codela_id_reveal_lock_' . $actor;
        $value = [
            'token'   => $token,
            'expires' => time() + 15,
        ];
        if ( add_option( $name, $value, '', 'no' ) ) {
            return [ 'name' => $name, 'value' => $value ];
        }

        // A crashed PHP request must not deny this actor forever. Reclaim only a
        // well-formed expired lock and only through the exact-value CAS above.
        $existing = get_option( $name, null );
        if (
            is_array( $existing )
            && isset( $existing['token'], $existing['expires'] )
            && is_string( $existing['token'] )
            && (int) $existing['expires'] < time()
            && $this->delete_identity_reveal_lock( $name, $existing )
            && add_option( $name, $value, '', 'no' )
        ) {
            return [ 'name' => $name, 'value' => $value ];
        }

        return false;
    }

    /** Small serialized per-actor throttle to contain scripted bulk reveals. */
    private function consume_identity_reveal_budget() : bool {
        $actor = get_current_user_id();
        if (
            $actor <= 0
            || ! function_exists( 'get_transient' )
            || ! function_exists( 'set_transient' )
        ) {
            return false;
        }

        $lock = $this->acquire_identity_reveal_lock( $actor );
        if ( ! is_array( $lock ) ) {
            // Contention and unavailable lock storage are both safe denials.
            return false;
        }

        try {
            $window = 5 * ( defined( 'MINUTE_IN_SECONDS' ) ? MINUTE_IN_SECONDS : 60 );
            $limit  = max( 1, min( 60, (int) apply_filters( 'codela_identity_reveal_limit', 12, $actor, $window ) ) );
            $key    = 'codela_id_reveal_rate_' . $actor;
            $state  = get_transient( $key );
            $now    = time();
            if (
                ! is_array( $state )
                || ! isset( $state['start'], $state['count'] )
                || (int) $state['start'] <= 0
                || (int) $state['count'] < 0
                || $now - (int) $state['start'] >= $window
            ) {
                $state = [ 'start' => $now, 'count' => 0 ];
            }
            if ( (int) $state['count'] >= $limit ) {
                return false;
            }

            $next = [
                'start' => (int) $state['start'],
                'count' => (int) $state['count'] + 1,
            ];
            if ( ! set_transient( $key, $next, $window ) ) {
                return false;
            }

            // A transient backend may acknowledge a write that was not retained.
            // Do not expose plaintext unless the exact counter is immediately
            // readable while the per-actor mutex is still held.
            $stored = get_transient( $key );
            return is_array( $stored )
                && (int) ( $stored['start'] ?? 0 ) === $next['start']
                && (int) ( $stored['count'] ?? -1 ) === $next['count'];
        } finally {
            $this->delete_identity_reveal_lock( (string) $lock['name'], (array) $lock['value'] );
        }
    }

    /**
     * P1.5: the single sanctioned way to obtain a full identity value. POST +
     * nonce + capability + no-store, every attempt (allowed or denied) audited
     * with metadata only. Reads through the dual-read chokepoint so it works
     * whether the value is encrypted (decrypted on the fly) or legacy plaintext.
     */
    public function ajax_reveal_identity() : void {
        if ( ! headers_sent() ) {
            header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
            header( 'Pragma: no-cache' );
        }
        $order_id = absint( $_POST['order_id'] ?? 0 );
        $field    = sanitize_key( (string) ( $_POST['field'] ?? '' ) );
        $reason   = sanitize_text_field( wp_unslash( (string) ( $_POST['reason'] ?? '' ) ) );
        if ( function_exists( 'mb_substr' ) ) {
            $reason = mb_substr( $reason, 0, 160 );
        } else {
            $reason = substr( $reason, 0, 160 );
        }

        if ( false === check_ajax_referer( 'codela_reveal_identity', 'nonce', false ) ) {
            $this->audit_identity_reveal( $order_id, $field, 'invalid_nonce' );
            wp_send_json_error( [ 'message' => __( 'The reveal request expired. Reload the order and try again.', 'codela-commerce-toolkit' ) ], 403 );
        }

        if ( ! $this->can_reveal_identity( $order_id, $field ) ) {
            $this->audit_identity_reveal( $order_id, $field, 'denied', $reason );
            wp_send_json_error( [ 'message' => __( 'You are not allowed to reveal identity values.', 'codela-commerce-toolkit' ) ], 403 );
        }

        if ( $order_id <= 0 || ! in_array( $field, [ 'personal_id', 'business_id' ], true ) ) {
            $this->audit_identity_reveal( $order_id, $field, 'invalid', $reason );
            wp_send_json_error( [ 'message' => __( 'Invalid reveal request.', 'codela-commerce-toolkit' ) ], 400 );
        }
        // A reason is optional: reveal is one-click for order managers. Every
        // reveal is still recorded (who/when/order/field/key) below, so access
        // stays auditable without adding friction to routine invoicing.
        if ( ! $this->consume_identity_reveal_budget() ) {
            $this->audit_identity_reveal( $order_id, $field, 'rate_limited', $reason );
            wp_send_json_error( [ 'message' => __( 'Too many reveal requests. Wait a few minutes and try again.', 'codela-commerce-toolkit' ) ], 429 );
        }
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            $this->audit_identity_reveal( $order_id, $field, 'not_found', $reason );
            wp_send_json_error( [ 'message' => __( 'Order not found.', 'codela-commerce-toolkit' ) ], 404 );
        }

        $store = '\\Codela\\Identity\\OrderIdentityStore';
        if ( class_exists( $store ) && $store::has_snapshot( $order ) ) {
            $read = $store::read_field_result( $order, $field );
            if ( 'error' === ( $read['status'] ?? '' ) ) {
                $this->audit_identity_reveal( $order_id, $field, 'canonical_error', $reason );
                wp_send_json_error( [ 'message' => __( 'The encrypted identity value could not be verified. No legacy value was exposed; ask an authorized administrator to inspect the record.', 'codela-commerce-toolkit' ) ], 409 );
            }
        }

        $value = $this->get_order_invoice_value( $order, 'codela/cp_' . $field, '_codela_' . $field );
        $audit_recorded = $this->audit_identity_reveal( $order_id, $field, '' === $value ? 'empty' : 'ok', $reason );
        if ( '' !== $value && ! $audit_recorded ) {
            wp_send_json_error( [
                'message' => __( 'The identity value was not revealed because the security audit log is unavailable. Ask an authorized administrator to restore audit storage.', 'codela-commerce-toolkit' ),
            ], 503 );
        }

        wp_send_json_success( [
            'value'  => $value,
            'masked' => function_exists( 'codela_mask_identifier' ) ? codela_mask_identifier( $value ) : $value,
        ] );
    }

    /**
     * What the store app shows for making out an invoice. The number is masked here too; the whole of it
     * comes only through ajax_reveal_identity(), which checks, counts and records every look.
     */
    public function app_bill( \WC_Order $order ) : array {
        $business = $this->get_order_invoice_value( $order, 'codela/cp_business_id', '_codela_business_id' );
        $type     = sanitize_key( $this->get_order_invoice_value( $order, 'codela/cp_customer_type', '_codela_customer_type' ) );
        $company  = 'company' === $type || 'individual' !== $type && '' !== $business;
        $number   = $company ? $business : $this->get_order_invoice_value( $order, 'codela/cp_personal_id', '_codela_personal_id' );
        return [
            'company' => $company ? $this->get_order_invoice_value( $order, 'codela/cp_company_name', '_codela_company_name' ) : '',
            'office'  => $company ? $this->get_order_invoice_value( $order, 'codela/cp_tax_office', '_codela_tax_office' ) : '',
            'field'   => '' === $number ? '' : ( $company ? 'business_id' : 'personal_id' ),
            'masked'  => codela_mask_identifier( $number ),
            'key'     => '' !== $number && $this->can_reveal_identity( (int) $order->get_id() ) ? wp_create_nonce( 'codela_reveal_identity' ) : '',
        ];
    }

    /**
     * The whole number for the invoice that the shop's own invoice firm makes (Invoices), or '' when there is
     * none or it is not a real one. It never reaches the panel. `$firm` says that it is about to leave the site:
     * that is recorded like every look, and without the record nothing is handed over.
     */
    public function app_bill_number( \WC_Order $order, string $firm = '' ) : string {
        $field = $this->app_bill( $order )['field'];
        if ( '' === $field ) {
            return '';
        }
        $number = preg_replace( '/\D+/', '', $this->get_order_invoice_value( $order, 'codela/cp_' . $field, '_codela_' . $field ) );
        // A company that is one person carries that person's own number.
        if ( ! $this->is_valid_tckn( $number ) && ! ( 'business_id' === $field && $this->is_valid_vkn( $number ) ) ) {
            return '';
        }
        return '' === $firm || $this->audit_identity_reveal( (int) $order->get_id(), $field, 'ok', 'invoice firm: ' . $firm ) ? $number : '';
    }

    /**
     * P1.5-b: wp-admin order screen — show the invoice identity MASKED with a
     * capability-gated, audited reveal (the raw value is no longer rendered in
     * the WC-native billing fields). Read the value through the dual-read
     * chokepoint so it works for encrypted and legacy orders alike.
     */
    public function render_admin_identity_panel( $order ) : void {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }
        $order_id    = (int) $order->get_id();
        $personal_id = $this->get_order_invoice_value( $order, 'codela/cp_personal_id', '_codela_personal_id' );
        $business_id = $this->get_order_invoice_value( $order, 'codela/cp_business_id', '_codela_business_id' );
        if ( '' === $personal_id && '' === $business_id ) {
            return;
        }
        $can_reveal = $this->can_reveal_identity( $order_id );
        $nonce      = $can_reveal ? wp_create_nonce( 'codela_reveal_identity' ) : '';
        $personal_label = __( 'Personal ID', 'codela-commerce-toolkit' );
        $business_label = __( 'Business Tax ID', 'codela-commerce-toolkit' );
        $store = '\\Codela\\Identity\\OrderIdentityStore';
        if ( class_exists( $store ) && function_exists( 'codela_identity_type_label' ) ) {
            $personal_meta = $store::field_metadata( $order, 'personal_id' );
            $business_meta = $store::field_metadata( $order, 'business_id' );
            if ( 'ok' === ( $personal_meta['status'] ?? '' ) ) {
                $personal_label = codela_identity_type_label( (string) ( $personal_meta['identifier_type'] ?? '' ), 'individual' );
            }
            if ( 'ok' === ( $business_meta['status'] ?? '' ) ) {
                $business_label = codela_identity_type_label( (string) ( $business_meta['identifier_type'] ?? '' ), 'business' );
            }
        }
        ?>
        <div class="cdl-billing-profile" style="margin-top:8px" data-order="<?php echo esc_attr( (string) $order_id ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
            <p style="margin:0 0 4px"><strong><?php esc_html_e( 'Invoice identity', 'codela-commerce-toolkit' ); ?></strong></p>
            <?php if ( '' !== $personal_id ) : ?>
            <p style="margin:2px 0"><b><?php echo esc_html( $personal_label ); ?>:</b>
                <span class="cdl-id-masked" data-field="personal_id"><?php echo esc_html( codela_mask_identifier( (string) $personal_id ) ); ?></span>
                <?php if ( $can_reveal ) : ?><button type="button" class="button button-small cdl-reveal-id" data-field="personal_id"><?php esc_html_e( 'Reveal', 'codela-commerce-toolkit' ); ?></button><?php endif; ?>
            </p>
            <?php endif; ?>
            <?php if ( '' !== $business_id ) : ?>
            <p style="margin:2px 0"><b><?php echo esc_html( $business_label ); ?>:</b>
                <span class="cdl-id-masked" data-field="business_id"><?php echo esc_html( codela_mask_identifier( (string) $business_id ) ); ?></span>
                <?php if ( $can_reveal ) : ?><button type="button" class="button button-small cdl-reveal-id" data-field="business_id"><?php esc_html_e( 'Reveal', 'codela-commerce-toolkit' ); ?></button><?php endif; ?>
            </p>
            <?php endif; ?>
        </div>
        <?php if ( $can_reveal ) : ?>
        <script>
        ( function () {
            if ( window.__codelaAdminRevealBound ) { return; }
            window.__codelaAdminRevealBound = true;
            document.addEventListener( 'click', function ( e ) {
                var btn = e.target && e.target.closest ? e.target.closest( '.cdl-reveal-id' ) : null;
                if ( ! btn ) { return; }
                e.preventDefault();
                var wrap = btn.closest( '.cdl-billing-profile' );
                if ( ! wrap ) { return; }
                var field = btn.getAttribute( 'data-field' );
                var body  = new URLSearchParams();
                body.set( 'action', 'codela_reveal_identity' );
                body.set( 'nonce', wrap.getAttribute( 'data-nonce' ) || '' );
                body.set( 'order_id', wrap.getAttribute( 'data-order' ) || '' );
                if ( '1' === btn.getAttribute( 'data-revealed' ) ) {
                    var shown = wrap.querySelector( '.cdl-id-masked[data-field="' + field + '"]' );
                    if ( shown ) { shown.textContent = shown.getAttribute( 'data-masked' ) || ''; }
                    window.clearTimeout( btn.__codelaRemaskTimer );
                    btn.setAttribute( 'data-revealed', '0' );
                    btn.textContent = <?php echo wp_json_encode( __( 'Reveal', 'codela-commerce-toolkit' ) ); ?>;
                    return;
                }
                body.set( 'field', field );
                btn.disabled = true;
                fetch( ( window.ajaxurl || '/wp-admin/admin-ajax.php' ), {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                } ).then( function ( r ) { return r.json(); } ).then( function ( res ) {
                    if ( res && res.success && res.data ) {
                        var t = wrap.querySelector( '.cdl-id-masked[data-field="' + field + '"]' );
                        if ( t ) {
                            t.setAttribute( 'data-masked', res.data.masked || '' );
                            t.textContent = res.data.value;
                        }
                        btn.disabled = false;
                        btn.setAttribute( 'data-revealed', '1' );
                        btn.textContent = <?php echo wp_json_encode( __( 'Hide', 'codela-commerce-toolkit' ) ); ?>;
                        window.clearTimeout( btn.__codelaRemaskTimer );
                        btn.__codelaRemaskTimer = window.setTimeout( function () {
                            if ( t ) { t.textContent = t.getAttribute( 'data-masked' ) || ''; }
                            btn.setAttribute( 'data-revealed', '0' );
                            btn.textContent = <?php echo wp_json_encode( __( 'Reveal', 'codela-commerce-toolkit' ) ); ?>;
                        }, 15000 );
                    } else {
                        btn.disabled = false;
                        window.alert( ( res && res.data && res.data.message ) || <?php echo wp_json_encode( __( 'Identity value could not be revealed.', 'codela-commerce-toolkit' ) ); ?> );
                    }
                } ).catch( function () { btn.disabled = false; } );
            } );
            document.addEventListener( 'visibilitychange', function () {
                if ( ! document.hidden ) { return; }
                document.querySelectorAll( '.cdl-billing-profile .cdl-reveal-id[data-revealed="1"]' ).forEach( function ( button ) {
                    var panel = button.closest( '.cdl-billing-profile' );
                    var key = button.getAttribute( 'data-field' );
                    var target = panel && panel.querySelector( '.cdl-id-masked[data-field="' + key + '"]' );
                    if ( target ) { target.textContent = target.getAttribute( 'data-masked' ) || ''; }
                    window.clearTimeout( button.__codelaRemaskTimer );
                    button.setAttribute( 'data-revealed', '0' );
                    button.textContent = <?php echo wp_json_encode( __( 'Reveal', 'codela-commerce-toolkit' ) ); ?>;
                } );
            } );
        } )();
        </script>
        <?php endif;
    }

    public function render_order_billing_section( $order ) {
        if ( ! $order instanceof \WC_Order ) return;

        $customer_type = sanitize_key( $this->get_order_invoice_value( $order, 'codela/cp_customer_type', '_codela_customer_type' ) );
        if ( ! in_array( $customer_type, [ 'individual', 'company' ], true ) ) {
            // Dual-read the business id so the type is inferred correctly even when
            // encrypted-write has cleared the legacy plaintext meta (P2.1).
            $customer_type = '' !== (string) $this->get_order_invoice_value( $order, 'codela/cp_business_id', '_codela_business_id' ) ? 'company' : 'individual';
        }
        $is_company    = ( $customer_type === 'company' );

        $company_name = '';
        $business_id  = '';
        $tax_office   = '';
        $personal_id  = '';

        if ( $is_company ) {
            $company_name = $this->get_order_invoice_value( $order, 'codela/cp_company_name', '_codela_company_name' );
            $business_id  = $this->get_order_invoice_value( $order, 'codela/cp_business_id', '_codela_business_id' );
            $tax_office   = $this->get_order_invoice_value( $order, 'codela/cp_tax_office', '_codela_tax_office' );
        } else {
            $personal_id  = $this->get_order_invoice_value( $order, 'codela/cp_personal_id', '_codela_personal_id' );
        }

        $personal_identity_label = __( 'Personal ID', 'codela-commerce-toolkit' );
        $business_identity_label = __( 'Business Tax ID', 'codela-commerce-toolkit' );
        $identity_store = '\\Codela\\Identity\\OrderIdentityStore';
        if ( class_exists( $identity_store ) && function_exists( 'codela_identity_type_label' ) ) {
            $personal_meta = $identity_store::field_metadata( $order, 'personal_id' );
            $business_meta = $identity_store::field_metadata( $order, 'business_id' );
            if ( 'ok' === ( $personal_meta['status'] ?? '' ) ) {
                $personal_identity_label = codela_identity_type_label( (string) ( $personal_meta['identifier_type'] ?? '' ), 'individual' );
            }
            if ( 'ok' === ( $business_meta['status'] ?? '' ) ) {
                $business_identity_label = codela_identity_type_label( (string) ( $business_meta['identifier_type'] ?? '' ), 'business' );
            }
        }

        $countries = [];
        if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) ) {
            $countries = WC()->countries->get_countries();
        }

        $build_address = static function( string $type ) use ( $order, $countries ): array {
            $get = static function( string $field ) use ( $order, $type ): string {
                $method = 'get_' . $type . '_' . $field;
                return method_exists( $order, $method ) ? (string) $order->{$method}() : '';
            };

            $country = $get( 'country' );
            $state   = $get( 'state' );
            $states  = [];
            if ( $country && function_exists( 'WC' ) && WC() && isset( WC()->countries ) ) {
                $states = WC()->countries->get_states( $country );
            }

            $district     = (string) $order->get_meta( '_codela_' . $type . '_district', true );
            $neighborhood = (string) $order->get_meta( '_codela_' . $type . '_neighborhood', true );
            $state_name   = is_array( $states ) && ! empty( $states[ $state ] ) ? (string) $states[ $state ] : $state;
            $country_name = ! empty( $countries[ $country ] ) ? (string) $countries[ $country ] : $country;

            $address_line = implode( ', ', array_filter( [ $neighborhood, $get( 'address_1' ), $get( 'address_2' ) ] ) );
            $location     = implode( ' / ', array_filter( [ $district ?: $get( 'city' ), $state_name ] ) );
            $postcode     = $get( 'postcode' );
            if ( $postcode ) {
                $location = trim( $location . ' ' . $postcode );
            }

            return [
                'name'         => trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ),
                'company'      => $get( 'company' ),
                'address_line' => $address_line,
                'location'     => $location,
                'country'      => $country_name,
                'phone'        => $get( 'phone' ),
                'email'        => $get( 'email' ),
            ];
        };

        $billing_address  = $build_address( 'billing' );
        $shipping_address = $build_address( 'shipping' );
        $shipping_recorded = (bool) array_filter(
            [
                $shipping_address['name'],
                $shipping_address['company'],
                $shipping_address['address_line'],
                $shipping_address['location'],
            ]
        );
        if ( ! $shipping_recorded ) {
            $shipping_address = $billing_address;
        } elseif ( '' === $shipping_address['phone'] ) {
            $shipping_address['phone'] = $billing_address['phone'];
        }

        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-billing-info', codela_capture_output( static function() { ?>.cdl-billing-info { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .cdl-billing-addresses { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .cdl-billing-address-card { min-width: 0; padding: 14px; border: 1px solid var(--cdl-account-line,#dedede); border-radius: var(--cdl-sf-radius-surface,4px); background: var(--cdl-account-surface,#fff); }
        .cdl-billing-address-title { display: flex; align-items: center; gap: 8px; margin: 0 0 10px; color: var(--cdl-account-ink,#111); font-size: 13px; font-weight: 700; }
        .cdl-billing-address-title svg { width: 17px; height: 17px; flex: 0 0 auto; stroke: var(--cdl-account-muted,#686868); }
        .cdl-billing-address-name { margin: 0 0 4px; color: var(--cdl-account-ink,#111); font-size: 14px; font-weight: 650; line-height: 1.4; }
        .cdl-billing-address-company { margin: -1px 0 5px; color: var(--cdl-account-muted,#686868); font-size: 12px; font-weight: 600; }
        .cdl-billing-address-line { margin: 0; color: var(--cdl-account-muted,#686868); font-size: 13px; line-height: 1.55; word-break: break-word; }
        .cdl-billing-address-contact { display: flex; flex-wrap: wrap; gap: 4px 12px; margin-top: 9px; padding-top: 9px; border-top: 1px solid var(--cdl-account-line,#dedede); color: var(--cdl-account-text,#303030); font-size: 12px; line-height: 1.4; }
        .cdl-billing-profile { display: flex; align-items: flex-start; flex-wrap: wrap; gap: 5px 16px; margin-top: 12px; padding: 11px 14px; border: 1px solid var(--cdl-account-line,#dedede); border-radius: var(--cdl-sf-radius-surface,4px); background: var(--cdl-account-soft,#f7f7f7); color: var(--cdl-account-text,#303030); font-size: 12px; line-height: 1.5; }
        .cdl-billing-profile strong { color: var(--cdl-account-ink,#111); font-size: 13px; }
        .cdl-billing-profile span b { color: var(--cdl-account-muted,#686868); font-weight: 600; }
        .woocommerce-customer-details { display: none !important; }
        @media (max-width: 640px) { .cdl-billing-addresses { grid-template-columns: 1fr; } }<?php } )  ); ?>

        <div class="cdl-billing-info">
            <div class="cdl-billing-addresses">
                <?php foreach ( [ 'billing' => $billing_address, 'shipping' => $shipping_address ] as $address_type => $address ) : ?>
                <section class="cdl-billing-address-card">
                    <h4 class="cdl-billing-address-title">
                        <?php if ( 'shipping' === $address_type ) : ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h11v10H3z"/><path d="M14 9h4l3 3v4h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/></svg>
                        <span><?php esc_html_e( 'Delivery address', 'codela-commerce-toolkit' ); ?></span>
                        <?php else : ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h14v18l-3-2-3 2-3-2-3 2-2-1.4z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
                        <span><?php esc_html_e( 'Billing details', 'codela-commerce-toolkit' ); ?></span>
                        <?php endif; ?>
                    </h4>
                    <?php if ( $address['name'] ) : ?>
                    <p class="cdl-billing-address-name"><?php echo esc_html( $address['name'] ); ?></p>
                    <?php endif; ?>
                    <?php if ( $address['company'] ) : ?>
                    <p class="cdl-billing-address-company"><?php echo esc_html( $address['company'] ); ?></p>
                    <?php endif; ?>
                    <?php foreach ( [ $address['address_line'], $address['location'], $address['country'] ] as $line ) : ?>
                        <?php if ( $line ) : ?>
                        <p class="cdl-billing-address-line"><?php echo esc_html( $line ); ?></p>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ( $address['phone'] || $address['email'] ) : ?>
                    <div class="cdl-billing-address-contact">
                        <?php if ( $address['phone'] ) : ?><span><?php echo esc_html( $address['phone'] ); ?></span><?php endif; ?>
                        <?php if ( $address['email'] ) : ?><span><?php echo esc_html( $address['email'] ); ?></span><?php endif; ?>
                    </div>
                    <?php endif; ?>
                </section>
                <?php endforeach; ?>
            </div>

            <?php
            $reveal_order_id = (int) $order->get_id();
            $can_reveal      = $this->can_reveal_identity( $reveal_order_id );
            $reveal_nonce    = $can_reveal ? wp_create_nonce( 'codela_reveal_identity' ) : '';
            ?>
            <div class="cdl-billing-profile" data-order="<?php echo esc_attr( (string) $reveal_order_id ); ?>" data-nonce="<?php echo esc_attr( $reveal_nonce ); ?>">
                <strong><?php echo esc_html( $is_company ? __( 'Corporate Invoice', 'codela-commerce-toolkit' ) : __( 'Individual Invoice', 'codela-commerce-toolkit' ) ); ?></strong>
                <?php if ( $is_company && $company_name ) : ?>
                <span><b><?php esc_html_e( 'Company Name', 'codela-commerce-toolkit' ); ?>:</b> <?php echo esc_html( $company_name ); ?></span>
                <?php endif; ?>
                <?php if ( $is_company && $business_id ) : ?>
                <span><b><?php echo esc_html( $business_identity_label ); ?>:</b> <span class="cdl-id-masked" data-field="business_id"><?php echo esc_html( codela_mask_identifier( (string) $business_id ) ); ?></span><?php if ( $can_reveal ) : ?> <button type="button" class="button-link cdl-reveal-id" data-field="business_id"><?php esc_html_e( 'Reveal', 'codela-commerce-toolkit' ); ?></button><?php endif; ?></span>
                <?php endif; ?>
                <?php if ( $is_company && $tax_office ) : ?>
                <span><b><?php esc_html_e( 'Tax Office', 'codela-commerce-toolkit' ); ?>:</b> <?php echo esc_html( $tax_office ); ?></span>
                <?php endif; ?>
                <?php if ( ! $is_company && $personal_id ) : ?>
                <span><b><?php echo esc_html( $personal_identity_label ); ?>:</b> <span class="cdl-id-masked" data-field="personal_id"><?php echo esc_html( codela_mask_identifier( (string) $personal_id ) ); ?></span><?php if ( $can_reveal ) : ?> <button type="button" class="button-link cdl-reveal-id" data-field="personal_id"><?php esc_html_e( 'Reveal', 'codela-commerce-toolkit' ); ?></button><?php endif; ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
