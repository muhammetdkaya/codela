<?php
namespace Codela\Modules\Kvkk;

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/default-texts.php';
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'kvkk';

    private const LEGACY_JOB_OPTION  = 'codela_kvkk_legacy_import_job';
    private const LEGACY_LOCK_OPTION = 'codela_kvkk_legacy_import_lock';
    private const LEGACY_SCAN_OPTION = 'codela_kvkk_legacy_scan_job';
    private const LEGACY_SCAN_LOCK_OPTION = 'codela_kvkk_legacy_scan_lock';
    private const LEGACY_SCAN_BATCH_SIZE = 5;
    private const BUYER_FIELD_MAPPINGS_OPTION = 'codela_kvkk_buyer_field_mappings';
    private const BUYER_FIELD_MAPPINGS_LOCK_OPTION = 'codela_kvkk_buyer_field_mappings_lock';

    /** @var ContractPdfService|null */
    private $contract_pdf_service = null;

    /** @var bool */
    private $privacy_log_read_failed = false;

    public function init() {
        if ( defined( 'WP_CLI' ) && \WP_CLI && class_exists( __NAMESPACE__ . '\\ContractPdfService' ) ) {
            ContractPdfService::register_cli();
        }
        add_action( 'admin_post_codela_kvkk_pdf',          [ $this, 'handle_pdf_download' ] );
        add_action( 'admin_post_codela_kvkk_pdf_customer', [ $this, 'handle_pdf_customer_download' ] );
        add_action( 'admin_post_nopriv_codela_kvkk_pdf_customer', [ $this, 'handle_pdf_customer_download' ] );
        add_action( 'admin_post_codela_kvkk_legacy_import', [ $this, 'handle_legacy_import_start' ] );
        add_action( 'wp_ajax_codela_kvkk_legacy_scan_start', [ $this, 'handle_legacy_scan_start' ] );
        add_action( 'wp_ajax_codela_kvkk_legacy_scan_status', [ $this, 'handle_legacy_scan_status' ] );
        add_action( 'wp_ajax_codela_kvkk_legacy_scan_step', [ $this, 'handle_legacy_scan_step' ] );
        add_action( 'wp_ajax_codela_kvkk_buyer_data', [ $this, 'handle_buyer_data_ajax' ] );
        add_action( 'wp_ajax_codela_kvkk_checkout_preview', [ $this, 'handle_checkout_contract_preview' ] );
        add_action( 'wp_ajax_nopriv_codela_kvkk_checkout_preview', [ $this, 'handle_checkout_contract_preview' ] );
        add_action( 'codela_kvkk_legacy_scan_batch', [ $this, 'run_legacy_scan_batch' ] );
        add_action( 'codela_kvkk_legacy_import_batch', [ $this, 'run_legacy_import_batch' ] );
        add_action( 'codela_canvas_action_kvkk_communication_consent_state', [ $this, 'handle_canvas_communication_consent_state_action' ], 10, 5 );
        add_action( 'codela_canvas_action_kvkk_order_consent', [ $this, 'handle_canvas_order_consent_action' ], 10, 5 );
        add_action( 'codela_canvas_action_kvkk_order_communication_preferences', [ $this, 'handle_canvas_order_communication_preferences_action' ], 10, 5 );
        add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'register_privacy_exporter' ] );
        add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'register_privacy_eraser' ] );
        add_action( 'wp_privacy_personal_data_export_file_created', [ $this, 'attach_pdf_only_archives_to_privacy_export' ], 10, 5 );
        add_action( 'admin_init', [ $this, 'add_privacy_policy_content' ] );
        add_shortcode( 'codela_kvkk_text', [ $this, 'shortcode_kvkk_text' ] );
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            add_shortcode( 'codela_kvkk_debug', [ $this, 'shortcode_kvkk_debug' ] );
        }

        if ( class_exists( 'WooCommerce' ) ) {
            $pdf_service = $this->pdf_service();
            if ( $pdf_service ) {
                $pdf_service->register_email_attachments();
            }

            // Classic checkout â€” render before submit button
            add_action( 'woocommerce_review_order_before_submit',  [ $this, 'render_checkout_blocks' ], 20 );
            add_action( 'wp_enqueue_scripts',                      [ $this, 'enqueue_classic_assets' ] );

            add_action( 'woocommerce_checkout_process',           [ $this, 'validate_checkout_checkbox' ] );
            add_action( 'woocommerce_checkout_update_order_meta', [ $this, 'save_order_consent' ], 10, 2 );
            add_action( 'woocommerce_checkout_order_processed',   [ $this, 'finalize_classic_checkout_documents' ], 100, 3 );
            add_action( 'woocommerce_before_delete_order',        [ $this, 'delete_contract_pdf_artifacts' ], 10, 1 );
            add_action( 'add_meta_boxes',                         [ $this, 'add_order_meta_box' ] );
            
            // Register in unified order panel.
            \Codela\Includes\OrderPanel::register_section(
                'kvkk',
                static fn() => __( 'My Agreement Documents', 'codela-commerce-toolkit' ),
                '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
                20,
                [ $this, 'render_customer_pdf_links' ],
                false
            );
            add_action( 'woocommerce_email_after_order_table',    [ $this, 'add_consent_note_to_email' ], 10, 4 );
            add_action( 'woocommerce_thankyou',                    [ $this, 'render_thankyou_pdf_links' ], 30, 1 );

            // Blocks Checkout â€” fields MUST be registered on 'init', NOT 'woocommerce_init'
            add_action( 'init', [ $this, 'register_additional_checkout_fields' ], 25 );
            if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
                $this->register_additional_checkout_fields();
            }
            add_action( 'woocommerce_blocks_checkout_block_registration', [ $this, 'register_blocks_integration' ], 10, 1 );
            // Store API/Blocks checkout: (WC_Order $order, WP_REST_Request $request)
            add_action( 'woocommerce_store_api_checkout_update_order_meta', [ $this, 'blocks_validate_and_save' ], 10, 2 );
            $blocks_order_hook = function_exists( 'codela_blocks_checkout_update_order_hook' )
                ? codela_blocks_checkout_update_order_hook()
                : 'woocommerce_store_api_checkout_update_order_from_request';
            add_action( $blocks_order_hook, [ $this, 'blocks_validate_and_save' ], 10, 2 );
            add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'finalize_store_api_checkout_documents' ], 100, 1 );
        }
    }

    // â”€â”€ Debug â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    private function debug_log( string $event, array $ctx = [] ) {
        if ( ! apply_filters( 'codela_kvkk_verbose_debug_enabled', false ) ) return;
        $line = '[Codela][KVKK] ' . (string)$event;
        if ( ! empty( $ctx ) ) $line .= ' ' . wp_json_encode( $ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( function_exists( 'codela_log' ) ) {
            codela_log(
                'kvkk',
                'debug',
                null,
                [
                    'title'   => 'Privacy consent debug',
                    'message' => $line,
                ]
            );
        }
    }

    // â”€â”€ Ayarlar â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    protected function defaults(): array {
        return [
            'enabled' => 1, 'required' => 1, 'ms_required' => 1, 'ob_required' => 1, 'checkbox_label' => '',
            'privacy_page_url' => '', 'mesafeli_satis' => '', 'on_bilgilendirme' => '',
            'ms_enabled' => 1, 'ob_enabled' => 1,
            'ms_accept_label' => '', 'ob_accept_label' => '',
            'text_version' => 1, 'comm_enabled' => 0, 'comm_label_title' => '',
            'comm_sms' => 0, 'comm_email' => 1, 'comm_whatsapp' => 0,
            'comm_sms_label' => '', 'comm_email_label' => '', 'comm_wa_label' => '',
            'comm_consent_template' => '',
            'seller_legal_name' => '', 'seller_address' => '', 'seller_phone' => '',
            'seller_email' => '', 'seller_tax_office' => '', 'seller_tax_number' => '',
            'seller_mersis_number' => '',
            'buyer_field_mappings' => [],
            'pdf_email_enabled' => 0, 'pdf_email_ids' => [],
            'consent_sync_enabled' => 0, 'consent_sync_auto_sync' => 1, 'consent_sync_strict_gate' => 0,
            'consent_sync_provider' => 'custom_webhook', 'consent_sync_endpoint' => '',
            'consent_sync_api_key' => '', 'consent_sync_brand_code' => '',
        ];
    }

    public static function sanitize_buyer_field_mappings( $raw ): array {
        if ( ! class_exists( __NAMESPACE__ . '\\BuyerDataResolver', false ) ) {
            $resolver_file = __DIR__ . '/class-buyer-data-resolver.php';
            if ( is_readable( $resolver_file ) ) {
                require_once $resolver_file;
            }
        }

        return class_exists( __NAMESPACE__ . '\\BuyerDataResolver', false )
            ? BuyerDataResolver::sanitize_mappings( $raw )
            : [];
    }

    public static function buyer_field_mapping_revision( $raw ): string {
        $mappings = self::sanitize_buyer_field_mappings( $raw );
        ksort( $mappings, SORT_STRING );

        return hash(
            'sha256',
            (string) wp_json_encode( $mappings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
        );
    }

    private function is_tr_region(): bool {
        return function_exists( 'codela_get_site_region' ) && strtoupper( (string) codela_get_site_region() ) === 'TR';
    }

    private function default_distance_sales_text(): string {
        if ( $this->is_tr_region() ) {
            return codela_kvkk_tr_distance_sales_text();
        }
        return "DISTANCE SALES AGREEMENT\n\nArticle 1 - Parties\n\nSeller Information:\n{{seller_information}}\n\nBuyer Information:\n{{buyer_information}}\n\nArticle 2 - Subject\nThis agreement regulates the rights and obligations of the parties regarding the sale of the product/service specified below, within the scope of the Consumer Protection Law and the Distance Contracts Regulation.\n\nArticle 3 - Products\n{{products}}\n\nArticle 4 - Total Amount\n{{order_total}}\n\nArticle 5 - Right of Withdrawal\nThe buyer may exercise the right of withdrawal within 14 days from the date the contract is established, without giving any reason.\n\nDate: {{date}}";
    }

    private function default_pre_information_text(): string {
        if ( $this->is_tr_region() ) {
            return codela_kvkk_tr_pre_information_text();
        }
        return "PRE-INFORMATION FORM\n\nSeller Information:\n{{seller_information}}\n\nBuyer Information:\n{{buyer_information}}\n\nOrder Summary:\n{{products}}\n\nGrand Total: {{order_total}}\n\nDate: {{date}}\n\nThis form is an integral part of the distance sales agreement.";
    }

    private function upgrade_legacy_seller_information_template( string $text ): string {
        $text = str_replace( [ "\r\n", "\r" ], "\n", $text );

        if (
            false === strpos( $text, '{{seller_information}}' )
            && ! preg_match( '/\{\{seller_(?:address|phone|email|tax_office|tax_number|mersis_number|website)\}\}/', $text )
        ) {
            $text = str_replace(
                [
                    'Satıcı: {{shop_name}}',
                    'Satıcı Bilgileri: {{shop_name}}',
                    'Seller: {{shop_name}}',
                    'Seller Information: {{shop_name}}',
                ],
                [
                    "Satıcı:\n{{seller_information}}",
                    "Satıcı Bilgileri:\n{{seller_information}}",
                    "Seller:\n{{seller_information}}",
                    "Seller Information:\n{{seller_information}}",
                ],
                $text
            );
        }

        $text = str_replace(
            [ "Satıcı:\n{{seller_information}}", "Seller:\n{{seller_information}}" ],
            [ "Satıcı Bilgileri:\n{{seller_information}}", "Seller Information:\n{{seller_information}}" ],
            $text
        );

        if ( false === strpos( $text, '{{buyer_information}}' ) ) {
            $text = (string) preg_replace(
                [
                    '/Alıcı:\s*\{\{full_name\}\}\s*\(\s*\{\{email\}\}\s*\)/u',
                    '/Alıcı Bilgileri:\s*\nAd soyad:\s*\{\{full_name\}\}\s*\nAdres:\s*\{\{billing_address\}\}\s*\nTelefon:\s*\{\{phone\}\}\s*\nE-posta:\s*\{\{email\}\}/u',
                    '/Alıcı:\s*\{\{full_name\}\}\s*\nAdres:\s*\{\{billing_address\}\}\s*\nTelefon:\s*\{\{phone\}\}\s*\nE-posta:\s*\{\{email\}\}/u',
                    '/Buyer:\s*\{\{full_name\}\}\s*\(\s*\{\{email\}\}\s*\)/u',
                    '/Buyer Information:\s*\nFull name:\s*\{\{full_name\}\}\s*\nAddress:\s*\{\{billing_address\}\}\s*\nPhone:\s*\{\{phone\}\}\s*\nEmail:\s*\{\{email\}\}/u',
                    '/Buyer:\s*\{\{full_name\}\}\s*\nAddress:\s*\{\{billing_address\}\}\s*\nPhone:\s*\{\{phone\}\}\s*\nEmail:\s*\{\{email\}\}/u',
                ],
                [
                    "Alıcı Bilgileri:\n{{buyer_information}}",
                    "Alıcı Bilgileri:\n{{buyer_information}}",
                    "Alıcı Bilgileri:\n{{buyer_information}}",
                    "Buyer Information:\n{{buyer_information}}",
                    "Buyer Information:\n{{buyer_information}}",
                    "Buyer Information:\n{{buyer_information}}",
                ],
                $text
            );
        }

        return $text;
    }

    private function default_email_consent_label(): string {
        return __( 'I want to receive campaigns, offers and shopping reminders by email.', 'codela-commerce-toolkit' );
    }

    private function default_communication_consent_template(): string {
        return str_replace(
            [ '%1$s', '%2$s', '%3$s' ],
            [ '{{shop_name}}', '{{purpose}}', '{{channels}}' ],
            /* translators: 1: shop name, 2: communication purpose, 3: communication channels. */
            __( 'I agree that %1$s may use my contact details to send me %2$s through %3$s.', 'codela-commerce-toolkit' )
        );
    }

    private function get_checkout_communication_bundle(): array {
        if ( ! function_exists( 'codela_consent_center_checkout_communication_bundle' ) ) {
            return [
                'purposes'         => [],
                'channels'         => [],
                'purpose_channels' => [],
                'pairs'            => [],
            ];
        }

        $bundle = codela_consent_center_checkout_communication_bundle();
        return [
            'purposes'         => (array) ( $bundle['purposes'] ?? [] ),
            'channels'         => (array) ( $bundle['channels'] ?? [] ),
            'purpose_channels' => (array) ( $bundle['purpose_channels'] ?? [] ),
            'pairs'            => (array) ( $bundle['pairs'] ?? [] ),
        ];
    }

    private function checkout_communication_label( array $bundle, string $scope ): string {
        $scope     = sanitize_key( $scope );
        $shop_name = sanitize_text_field( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
        $purpose   = sanitize_text_field( (string) ( $bundle['purposes'][ $scope ] ?? '' ) );
        $channels  = array_values(
            array_filter(
                array_map(
                    'sanitize_text_field',
                    (array) ( $bundle['purpose_channels'][ $scope ] ?? [] )
                )
            )
        );

        if ( '' === $shop_name || '' === $purpose || empty( $channels ) ) {
            return '';
        }

        $settings = $this->get_settings();
        $template = trim( (string) ( $settings['comm_consent_template'] ?? '' ) );
        if ( '' === $template ) {
            $template = $this->default_communication_consent_template();
        }

        return strtr(
            $template,
            [
                '{{shop_name}}' => $shop_name,
                '{{purpose}}'   => $purpose,
                '{{channels}}'  => wp_sprintf_l( '%l', $channels ),
            ]
        );
    }

    private function checkout_communication_note(): string {
        return __( 'This choice is optional, is not required to place an order and can be changed later in My Preferences. Essential order, delivery and support messages are not affected. Privacy details are available in the store\'s Privacy Notice.', 'codela-commerce-toolkit' );
    }

    private function checkout_privacy_url( array $settings ): string {
        $url = esc_url_raw( (string) ( $settings['privacy_page_url'] ?? '' ) );
        if ( '' === $url && function_exists( 'get_privacy_policy_url' ) ) {
            $url = esc_url_raw( (string) get_privacy_policy_url() );
        }
        return $url;
    }

    private function checkout_communication_version( array $bundle ): string {
        $labels = [];
        foreach ( array_keys( (array) ( $bundle['purposes'] ?? [] ) ) as $scope ) {
            $labels[] = $this->checkout_communication_label( $bundle, (string) $scope );
        }
        $evidence = implode(
            "\n",
            [
                implode( "\n", array_filter( $labels ) ),
                $this->checkout_communication_note(),
                (string) wp_json_encode( array_values( (array) ( $bundle['pairs'] ?? [] ) ) ),
            ]
        );
        return 'checkout-' . substr( hash( 'sha256', $evidence ), 0, 16 );
    }

    private function add_checkout_communication_meta( array &$meta, array $bundle, array $choices, string $privacy_url = '' ): void {
        $channels = array_keys( (array) ( $bundle['channels'] ?? [] ) );
        $purposes = array_keys( (array) ( $bundle['purposes'] ?? [] ) );
        $labels   = [];
        $clean    = [];
        $granted  = 0;

        foreach ( $purposes as $scope ) {
            $scope           = sanitize_key( (string) $scope );
            $clean[ $scope ] = 'yes' === strtolower( (string) ( $choices[ $scope ] ?? 'no' ) ) ? 'yes' : 'no';
            $labels[ $scope ] = sanitize_text_field( $this->checkout_communication_label( $bundle, $scope ) );
            if ( 'yes' === $clean[ $scope ] ) {
                $granted++;
            }
        }

        $overall = 0 === $granted ? 'no' : ( count( $clean ) === $granted ? 'yes' : 'partial' );

        $meta['_codela_comm_optional']           = $overall;
        $meta['_codela_comm_choices']            = $clean;
        $meta['_codela_comm_purposes']           = array_values( array_map( 'sanitize_key', $purposes ) );
        $meta['_codela_comm_channels']           = array_values( array_map( 'sanitize_key', $channels ) );
        $meta['_codela_comm_consent_labels']     = $labels;
        $meta['_codela_comm_consent_version']    = $this->checkout_communication_version( $bundle );
        $meta['_codela_comm_privacy_notice_url'] = esc_url_raw( $privacy_url );
        $meta['_codela_comm_choice_recorded_at'] = current_time( 'mysql' );
        $meta['_codela_comm_accepted_at']        = $granted > 0 ? current_time( 'mysql' ) : '';

        foreach ( [ 'email', 'sms', 'whatsapp' ] as $channel ) {
            $channel_granted = false;
            foreach ( (array) ( $bundle['pairs'] ?? [] ) as $pair ) {
                if (
                    $channel === (string) ( $pair['channel'] ?? '' )
                    && 'yes' === (string) ( $clean[ (string) ( $pair['scope'] ?? '' ) ] ?? 'no' )
                ) {
                    $channel_granted = true;
                    break;
                }
            }
            $meta[ '_codela_comm_' . $channel ] = in_array( $channel, $channels, true )
                ? ( $channel_granted ? 'yes' : 'no' )
                : '';
        }
    }

    private function looks_like_mojibake_default_text( string $text ): bool {
        return false !== strpos( $text, "\xC3\x83" )
            && (
                false !== stripos( $text, 'MESAFEL' )
                || false !== stripos( $text, 'LG' )
                || false !== stripos( $text, '{{products}}' )
            );
    }

    public function get_settings() : array {
        $merged = parent::get_settings();
        $stored = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( get_option( $this->option_key(), null ) )
            : get_option( $this->option_key(), null );
        $stored = is_array( $stored ) ? $stored : [];
        $legacy_required = ! array_key_exists( 'required', $stored ) || ! empty( $stored['required'] );
        if ( ! array_key_exists( 'ms_required', $stored ) ) {
            $merged['ms_required'] = $legacy_required ? 1 : 0;
        }
        if ( ! array_key_exists( 'ob_required', $stored ) ) {
            $merged['ob_required'] = $legacy_required ? 1 : 0;
        }
        $rd = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'kvkk' ) : [];
        foreach ( [ 'checkbox_label', 'ms_accept_label', 'ob_accept_label', 'comm_label_title', 'comm_sms_label', 'comm_email_label', 'comm_wa_label', 'comm_consent_template' ] as $f ) {
            if ( empty( $merged[ $f ] ) && ! empty( $rd[ $f ] ) ) {
                $merged[ $f ] = (string) $rd[ $f ];
            }
        }
        $is_tr_locale = 0 === strncmp( get_locale(), 'tr', 2 );
        $agreement_label_defaults = [
            'ms_accept_label' => [
                'source'     => 'I have read and accept the Distance Sales Agreement.',
                'translated' => $is_tr_locale
                    ? "Mesafeli Satış Sözleşmesi'ni okudum ve kabul ediyorum."
                    : __( 'I have read and accept the Distance Sales Agreement.', 'codela-commerce-toolkit' ),
            ],
            'ob_accept_label' => [
                'source'     => 'I have read and accept the Pre-Information Form.',
                'translated' => $is_tr_locale
                    ? "Ön Bilgilendirme Formu'nu okudum ve kabul ediyorum."
                    : __( 'I have read and accept the Pre-Information Form.', 'codela-commerce-toolkit' ),
            ],
        ];
        foreach ( $agreement_label_defaults as $field => $labels ) {
            if ( $labels['source'] === trim( (string) ( $merged[ $field ] ?? '' ) ) ) {
                $merged[ $field ] = $labels['translated'];
            }
        }
        $merged['enabled']    = 1;
        $merged['ms_enabled'] = ! array_key_exists( 'ms_enabled', $merged ) ? 1 : ( ! empty( $merged['ms_enabled'] ) ? 1 : 0 );
        $merged['ob_enabled'] = ! array_key_exists( 'ob_enabled', $merged ) ? 1 : ( ! empty( $merged['ob_enabled'] ) ? 1 : 0 );
        $merged['comm_email_label'] = $this->default_email_consent_label();
        if ( '' === trim( (string) ( $merged['comm_consent_template'] ?? '' ) ) ) {
            $merged['comm_consent_template'] = $this->default_communication_consent_template();
        }
        if ( empty( trim( (string) ( $merged['mesafeli_satis'] ?? '' ) ) ) || $this->looks_like_mojibake_default_text( (string) ( $merged['mesafeli_satis'] ?? '' ) ) ) {
            $merged['mesafeli_satis'] = $this->default_distance_sales_text();
        }
        if ( empty( trim( (string) ( $merged['on_bilgilendirme'] ?? '' ) ) ) || $this->looks_like_mojibake_default_text( (string) ( $merged['on_bilgilendirme'] ?? '' ) ) ) {
            $merged['on_bilgilendirme'] = $this->default_pre_information_text();
        }
        if ( $this->is_tr_region() ) {
            // An earlier default the owner never edited follows the current default.
            $upgrade = function ( string $text ): string { return $this->upgrade_legacy_seller_information_template( $text ); };
            foreach ( [ 'mesafeli_satis', 'on_bilgilendirme' ] as $kind ) {
                $merged[ $kind ] = codela_kvkk_migrate_legacy_default_text( (string) $merged[ $kind ], $kind, $upgrade );
            }
        }
        $merged['mesafeli_satis'] = $this->upgrade_legacy_seller_information_template( (string) $merged['mesafeli_satis'] );
        $merged['on_bilgilendirme'] = $this->upgrade_legacy_seller_information_template( (string) $merged['on_bilgilendirme'] );
        $this->load_buyer_data_resolver_class();
        $focused_mappings = get_option( self::BUYER_FIELD_MAPPINGS_OPTION, null );
        if ( null !== $focused_mappings ) {
            // A focused option prevents popup autosave and the main settings
            // form from overwriting one another during concurrent requests.
            $merged['buyer_field_mappings'] = $focused_mappings;
        }
        $merged['buyer_field_mappings'] = class_exists( __NAMESPACE__ . '\\BuyerDataResolver', false )
            ? BuyerDataResolver::sanitize_mappings( $merged['buyer_field_mappings'] ?? [] )
            : [];
        if ( ! empty( $merged['consent_sync_api_key'] ) && function_exists( 'codela_decrypt_secret' ) ) {
            $merged['consent_sync_api_key'] = codela_decrypt_secret( $merged['consent_sync_api_key'] );
        }
        return $merged;
    }

    private function prepare_consent_sync_secret_for_save( string $posted_secret, array $current ): string {
        $secret = trim( sanitize_text_field( $posted_secret ) );
        if ( '' === $secret ) {
            $secret = sanitize_text_field( (string) ( $current['consent_sync_api_key'] ?? '' ) );
        }
        if ( '' === $secret ) {
            return '';
        }

        $encrypted = function_exists( 'codela_encrypt_secret' ) ? codela_encrypt_secret( $secret ) : '';
        if ( ! function_exists( 'codela_secret_is_encrypted' ) || ! codela_secret_is_encrypted( $encrypted ) ) {
            wp_die( esc_html__( 'The consent registry API key was not saved because secure encryption is unavailable.', 'codela-commerce-toolkit' ) );
        }

        return $encrypted;
    }

    /** Seller details as the contracts print them; the store app reads and saves them here. */
    public function seller_details(): array {
        $settings = $this->get_settings();
        $out      = [];
        foreach ( [ 'legal_name', 'address', 'phone', 'email', 'tax_office', 'tax_number', 'mersis_number' ] as $key ) {
            $out[ $key ] = (string) ( $settings[ 'seller_' . $key ] ?? '' );
        }
        return $out;
    }

    /** Only the seller's own fields change. A change is a new version of the texts, as on the settings page. */
    public function save_seller_details( array $input ): bool {
        $current = $this->get_settings();
        $new     = $current;
        foreach ( array_keys( $this->seller_details() ) as $key ) {
            $value                   = (string) ( $input[ $key ] ?? $current[ 'seller_' . $key ] ?? '' );
            $new[ 'seller_' . $key ] = 'address' === $key ? sanitize_textarea_field( $value ) : ( 'email' === $key ? sanitize_email( $value ) : sanitize_text_field( $value ) );
        }
        if ( $this->settings_version_hash( $current ) === $this->settings_version_hash( $new ) ) {
            return true;
        }
        $new['text_version'] = max( 1, (int) ( $current['text_version'] ?? 1 ) + 1 );
        return $this->save_settings( $new );
    }

    private function settings_version_hash( array $settings ) : string {
        $parts = [];
        foreach ( [ 'mesafeli_satis', 'on_bilgilendirme', 'checkbox_label', 'ms_enabled', 'ob_enabled', 'ms_required', 'ob_required', 'ms_accept_label', 'ob_accept_label', 'comm_enabled', 'comm_sms', 'comm_email', 'comm_whatsapp', 'comm_label_title', 'comm_sms_label', 'comm_email_label', 'comm_wa_label', 'comm_consent_template', 'privacy_page_url', 'seller_legal_name', 'seller_address', 'seller_phone', 'seller_email', 'seller_tax_office', 'seller_tax_number', 'seller_mersis_number' ] as $key ) {
            $parts[] = (string) ( $settings[ $key ] ?? '' );
        }
        $parts[] = wp_json_encode( $settings['buyer_field_mappings'] ?? [] );
        return md5( implode( "\n---codela-kvkk---\n", $parts ) );
    }

    private function get_request_ip() : string {
        if ( class_exists( '\WC_Geolocation' ) && method_exists( '\WC_Geolocation', 'get_ip_address' ) ) {
            return sanitize_text_field( \WC_Geolocation::get_ip_address() );
        }
        return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
    }

    private function get_request_user_agent() : string {
        return sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
    }

    /**
     * Canonical contract slots and their immutable archive metadata.
     *
     * The HTML snapshot is the legal source of truth. A PDF is a derived
     * presentation artifact and must never be used to silently rebuild it.
     */
    private function contract_documents(): array {
        return [
            'mesafeli_satis' => [
                'setting_key'      => 'mesafeli_satis',
                'enabled_key'      => 'ms_enabled',
                'snapshot_meta'    => '_codela_kvkk_ms_snapshot',
                'hash_meta'        => '_codela_kvkk_ms_sha256',
                'captured_at_meta' => '_codela_kvkk_ms_captured_at',
                'source_meta'      => '_codela_kvkk_ms_source',
                'evidence_meta'    => '_codela_ms_evidence_status',
                'accept_meta'      => '_codela_ms_accept',
                'accepted_at_meta' => '_codela_ms_accepted_at',
                'title_meta'       => '_codela_kvkk_ms_original_title',
                'source_slot_meta' => '_codela_kvkk_ms_source_slot',
                'imported_at_meta' => '_codela_kvkk_ms_imported_at',
                'idempotency_meta' => '_codela_kvkk_ms_import_idempotency',
                'fingerprint_meta' => '_codela_kvkk_ms_import_fingerprint',
                'pdf_meta'         => '_codela_kvkk_ms_pdf_record',
                'title'            => __( 'Distance Sales Agreement', 'codela-commerce-toolkit' ),
            ],
            'on_bilgilendirme' => [
                'setting_key'      => 'on_bilgilendirme',
                'enabled_key'      => 'ob_enabled',
                'snapshot_meta'    => '_codela_kvkk_ob_snapshot',
                'hash_meta'        => '_codela_kvkk_ob_sha256',
                'captured_at_meta' => '_codela_kvkk_ob_captured_at',
                'source_meta'      => '_codela_kvkk_ob_source',
                'evidence_meta'    => '_codela_ob_evidence_status',
                'accept_meta'      => '_codela_ob_accept',
                'accepted_at_meta' => '_codela_ob_accepted_at',
                'title_meta'       => '_codela_kvkk_ob_original_title',
                'source_slot_meta' => '_codela_kvkk_ob_source_slot',
                'imported_at_meta' => '_codela_kvkk_ob_imported_at',
                'idempotency_meta' => '_codela_kvkk_ob_import_idempotency',
                'fingerprint_meta' => '_codela_kvkk_ob_import_fingerprint',
                'pdf_meta'         => '_codela_kvkk_ob_pdf_record',
                'title'            => __( 'Pre-Information Form', 'codela-commerce-toolkit' ),
            ],
        ];
    }

    private function contract_document( string $document ): array {
        $documents = $this->contract_documents();
        return $documents[ sanitize_key( $document ) ] ?? [];
    }

    private function normalize_evidence_status( string $status ): string {
        $status = sanitize_key( $status );
        return in_array( $status, [ 'accepted', 'rejected', 'unknown', 'administrative_override' ], true )
            ? $status
            : 'unknown';
    }

    private function get_document_evidence_status( $order, string $document ): string {
        $definition = $this->contract_document( $document );
        if ( empty( $definition ) ) {
            return 'unknown';
        }

        $explicit = $this->get_order_meta_value( $order, $definition['evidence_meta'] );
        if ( '' !== $explicit ) {
            return $this->normalize_evidence_status( $explicit );
        }

        $accepted = strtolower( $this->get_order_meta_value( $order, $definition['accept_meta'] ) );
        if ( 'yes' === $accepted ) {
            return 'accepted';
        }
        if ( 'no' === $accepted ) {
            return 'rejected';
        }

        // Backward compatibility for Codela orders created before per-document
        // evidence metadata existed. A snapshot is mandatory for this inference.
        if (
            'yes' === strtolower( $this->get_order_meta_value( $order, '_codela_kvkk_consent' ) )
            && '' !== trim( $this->get_order_meta_value( $order, $definition['snapshot_meta'] ) )
        ) {
            return 'accepted';
        }

        return 'unknown';
    }

    private function write_document_snapshot_once( $order, string $document, string $html, string $source, string $evidence_status ): bool {
        $definition = $this->contract_document( $document );
        if ( ! $order || empty( $definition ) || ! method_exists( $order, 'update_meta_data' ) ) {
            return false;
        }

        $existing = $this->get_order_meta_value( $order, $definition['snapshot_meta'] );
        $snapshot = '' !== trim( $existing ) ? $existing : wp_kses_post( $html );
        if ( '' === trim( $snapshot ) ) {
            return false;
        }

        $created = '' === trim( $existing );
        if ( $created ) {
            $order->update_meta_data( $definition['snapshot_meta'], $snapshot );
            $order->update_meta_data( $definition['captured_at_meta'], current_time( 'mysql' ) );
        }

        // These fields may be backfilled for historical Codela snapshots, but
        // once present they are immutable just like the snapshot itself.
        if ( '' === $this->get_order_meta_value( $order, $definition['hash_meta'] ) ) {
            $order->update_meta_data( $definition['hash_meta'], hash( 'sha256', $snapshot ) );
        }
        if ( '' === $this->get_order_meta_value( $order, $definition['source_meta'] ) ) {
            $order->update_meta_data( $definition['source_meta'], sanitize_key( $source ) ?: 'codela' );
        }
        if ( '' === $this->get_order_meta_value( $order, $definition['evidence_meta'] ) ) {
            $order->update_meta_data( $definition['evidence_meta'], $this->normalize_evidence_status( $evidence_status ) );
        }

        return $created;
    }

    private function save_order_snapshots( $order, array $settings, string $source = 'codela_checkout', array $evidence = [] ) : void {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) return;

        $ctx = $this->get_order_context( $order );
        $buyer_diagnostics = is_array( $ctx['buyer_diagnostics'] ?? null )
            ? $ctx['buyer_diagnostics']
            : [];
        $buyer_conflicts = is_array( $buyer_diagnostics['conflicts'] ?? null )
            ? $buyer_diagnostics['conflicts']
            : [];
        if ( '' === $this->get_order_meta_value( $order, '_codela_kvkk_buyer_data_status' ) ) {
            $order->update_meta_data(
                '_codela_kvkk_buyer_data_status',
                empty( $buyer_conflicts ) ? 'resolved' : 'needs_review'
            );
            if ( ! empty( $buyer_conflicts ) ) {
                $safe_issues = [];
                foreach ( $buyer_conflicts as $field => $issue ) {
                    $safe_issues[ sanitize_key( (string) $field ) ] = sanitize_key(
                        (string) ( is_array( $issue ) ? ( $issue['reason'] ?? 'conflict' ) : 'conflict' )
                    );
                }
                $order->update_meta_data(
                    '_codela_kvkk_buyer_data_issues',
                    wp_json_encode( $safe_issues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
                );
            }
        }
        if ( '' === $this->get_order_meta_value( $order, '_codela_kvkk_buyer_mapping_hash' ) ) {
            $mapping_material = wp_json_encode(
                self::sanitize_buyer_field_mappings( $settings['buyer_field_mappings'] ?? [] ),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            $order->update_meta_data(
                '_codela_kvkk_buyer_mapping_hash',
                hash( 'sha256', (string) $mapping_material )
            );
        }
        if ( '' === $this->get_order_meta_value( $order, '_codela_kvkk_seller_legal_name_snapshot' ) ) {
            $order->update_meta_data(
                '_codela_kvkk_seller_legal_name_snapshot',
                sanitize_text_field( (string) ( $ctx['seller_legal_name'] ?? '' ) )
            );
        }
        foreach ( $this->contract_documents() as $document => $definition ) {
            if ( empty( $settings[ $definition['enabled_key'] ] ) || empty( $settings[ $definition['setting_key'] ] ) ) {
                continue;
            }

            $status = $evidence[ $document ] ?? $this->get_document_evidence_status( $order, $document );
            $this->write_document_snapshot_once(
                $order,
                $document,
                $this->replace_tokens( (string) $settings[ $definition['setting_key'] ], $ctx ),
                $source,
                $status
            );
        }

        foreach ( [
            '_codela_comm_label_title_snapshot' => 'comm_label_title',
            '_codela_comm_consent_template_snapshot' => 'comm_consent_template',
            '_codela_comm_sms_label_snapshot'   => 'comm_sms_label',
            '_codela_comm_email_label_snapshot' => 'comm_email_label',
            '_codela_comm_wa_label_snapshot'    => 'comm_wa_label',
        ] as $meta_key => $setting_key ) {
            if (
                ! empty( $settings[ $setting_key ] )
                && '' === $this->get_order_meta_value( $order, $meta_key )
            ) {
                $order->update_meta_data( $meta_key, $this->replace_tokens( (string) $settings[ $setting_key ], $ctx ) );
            }
        }
        $order->save();
    }

    private function finalize_checkout_documents( $order ): void {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            return;
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $source = sanitize_key( $this->get_order_meta_value( $order, '_codela_kvkk_consent_source' ) );
        if ( ! in_array( $source, [ 'checkout_classic', 'checkout_blocks' ], true ) ) {
            $source = 'codela_checkout';
        }

        $this->save_order_snapshots(
            $order,
            $settings,
            $source,
            [
                'mesafeli_satis'   => $this->get_document_evidence_status( $order, 'mesafeli_satis' ),
                'on_bilgilendirme' => $this->get_document_evidence_status( $order, 'on_bilgilendirme' ),
            ]
        );
        $this->update_order_meta_once(
            $order,
            (int) $order->get_id(),
            '_codela_kvkk_archive_finalized_at',
            current_time( 'mysql' )
        );
        $order->save();
    }

    public function finalize_classic_checkout_documents( $order_id, $posted_data, $order ): void {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
        }
        $this->finalize_checkout_documents( $order );
    }

    public function finalize_store_api_checkout_documents( $order ): void {
        $this->finalize_checkout_documents( $order );
    }

    private function queue_consent_sync_communication_preferences( $order, array $prefs, string $source, array $scope_choices = [] ): void {
        static $processed = [];

        if ( ! $order || ! function_exists( 'codela_consent_center_checkout_communication_bundle' ) ) {
            return;
        }

        $bundle = $this->get_checkout_communication_bundle();
        if ( empty( $bundle['pairs'] ) ) {
            return;
        }

        $request_key = implode(
            '|',
            [
                method_exists( $order, 'get_id' ) ? (string) $order->get_id() : '0',
                sanitize_key( $source ),
                $this->checkout_communication_version( $bundle ),
                hash( 'sha256', (string) wp_json_encode( [ $prefs, $scope_choices ] ) ),
            ]
        );
        if ( isset( $processed[ $request_key ] ) ) {
            return;
        }

        $context = [
            'ip'         => $this->get_request_ip(),
            'user_agent' => $this->get_request_user_agent(),
            'ui'         => 'purpose_channel_preferences',
            'purposes'   => array_keys( $bundle['purposes'] ),
            'channels'   => array_keys( $bundle['channels'] ),
            'consent_version' => $this->checkout_communication_version( $bundle ),
        ];

        foreach ( $bundle['pairs'] as $pair ) {
            $scope   = sanitize_key( (string) ( $pair['scope'] ?? '' ) );
            $channel = sanitize_key( (string) ( $pair['channel'] ?? '' ) );
            if ( '' === $scope ) {
                continue;
            }
            if ( array_key_exists( $scope, $scope_choices ) ) {
                $status = (string) $scope_choices[ $scope ];
            } elseif ( array_key_exists( $channel, $prefs ) ) {
                $status = (string) $prefs[ $channel ];
            } else {
                continue;
            }

            if ( function_exists( 'codela_consent_center_record' ) ) {
                codela_consent_center_record(
                    $order,
                    $channel,
                    $scope,
                    $status,
                    $source,
                    $context
                );
            } elseif ( function_exists( 'codela_consent_sync_enqueue_consent' ) ) {
                codela_consent_sync_enqueue_consent(
                    $order,
                    $channel,
                    $status,
                    $source,
                    array_merge( $context, [ 'scope' => $scope ] )
                );
            }
        }

        $processed[ $request_key ] = true;
    }

    private function get_order_meta_value( $order, string $meta_key ) : string {
        if ( $order && method_exists( $order, 'get_meta' ) ) {
            return (string) $order->get_meta( $meta_key, true );
        }

        return '';
    }

    private function get_order_meta_raw( $order, string $meta_key ) {
        if ( $order && method_exists( $order, 'get_meta' ) ) {
            return $order->get_meta( $meta_key, true );
        }

        return null;
    }

    private function load_buyer_data_resolver_class(): bool {
        if ( ! class_exists( __NAMESPACE__ . '\\BuyerDataResolver', false ) ) {
            $resolver_file = __DIR__ . '/class-buyer-data-resolver.php';
            if ( is_readable( $resolver_file ) ) {
                require_once $resolver_file;
            }
        }

        return class_exists( __NAMESPACE__ . '\\BuyerDataResolver', false );
    }

    private function buyer_data_resolver( ?array $settings = null ) {
        if ( ! $this->load_buyer_data_resolver_class() ) {
            return null;
        }

        return new BuyerDataResolver( null === $settings ? $this->get_settings() : $settings );
    }

    /**
     * Acquire two adjacent short-lived time-bucket options. This keeps the
     * critical section atomic without a stale-lock delete race: a crashed
     * request naturally stops blocking after the adjacent buckets roll over.
     *
     * @return array{token:string,names:array<int,string>}|\WP_Error
     */
    private function acquire_buyer_mapping_lock() {
        $bucket = (int) floor( time() / 15 );
        $token  = wp_generate_password( 32, false, false );
        $names  = [
            self::BUYER_FIELD_MAPPINGS_LOCK_OPTION . '_' . ( $bucket - 1 ),
            self::BUYER_FIELD_MAPPINGS_LOCK_OPTION . '_' . $bucket,
        ];
        $acquired = [];

        foreach ( $names as $name ) {
            if ( ! add_option( $name, $token, '', false ) ) {
                $this->release_buyer_mapping_lock(
                    [
                        'token' => $token,
                        'names' => $acquired,
                    ]
                );

                return new \WP_Error(
                    'codela_kvkk_buyer_mapping_locked',
                    __( 'Buyer data mappings are being saved in another window. Try again.', 'codela-commerce-toolkit' )
                );
            }
            $acquired[] = $name;
        }

        return [
            'token' => $token,
            'names' => $acquired,
        ];
    }

    /**
     * @param array{token?:string,names?:array<int,string>} $lock
     */
    private function release_buyer_mapping_lock( array $lock ): void {
        $token = (string) ( $lock['token'] ?? '' );
        if ( '' === $token ) {
            return;
        }

        foreach ( (array) ( $lock['names'] ?? [] ) as $name ) {
            $name = sanitize_key( (string) $name );
            if ( '' === $name ) {
                continue;
            }
            $stored = get_option( $name, null );
            if ( is_string( $stored ) && hash_equals( $token, $stored ) ) {
                delete_option( $name );
            }
        }
    }

    /**
     * Save semantic buyer mappings or test them against an existing order.
     *
     * The preview path is intentionally read-only: it never creates a PDF,
     * changes an order, or stores customer values.
     */
    public function handle_buyer_data_ajax(): void {
        check_ajax_referer( 'codela_kvkk_buyer_data', 'nonce' );

        $resolver = $this->buyer_data_resolver();
        if ( ! $resolver ) {
            wp_send_json_error(
                [ 'message' => __( 'Buyer data service is unavailable.', 'codela-commerce-toolkit' ) ],
                500
            );
        }

        $operation = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
        if ( ! in_array( $operation, [ 'save', 'preview' ], true ) ) {
            wp_send_json_error(
                [ 'message' => __( 'Invalid buyer data request.', 'codela-commerce-toolkit' ) ],
                400
            );
        }

        $can_manage_settings = current_user_can( 'manage_options' );
        $can_inspect_orders  = $can_manage_settings || current_user_can( 'manage_woocommerce' );
        if ( 'save' === $operation && ! $can_manage_settings ) {
            wp_send_json_error(
                [ 'message' => __( 'You are not allowed to change these settings.', 'codela-commerce-toolkit' ) ],
                403
            );
        }
        if (
            'preview' === $operation
            && ! $can_inspect_orders
            && ! current_user_can( 'edit_shop_orders' )
        ) {
            wp_send_json_error(
                [ 'message' => __( 'You are not allowed to inspect orders.', 'codela-commerce-toolkit' ) ],
                403
            );
        }

        $posted_mappings = isset( $_POST['mappings'] ) && is_array( $_POST['mappings'] )
            ? map_deep( wp_unslash( $_POST['mappings'] ), 'sanitize_text_field' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Structured mappings are allowlisted again by BuyerDataResolver immediately below.
            : [];
        $mappings = BuyerDataResolver::sanitize_mappings( $posted_mappings );
        $preview_mapping_overrides = [];
        foreach ( array_keys( BuyerDataResolver::field_schema() ) as $mapping_field ) {
            $preview_mapping_overrides[ $mapping_field ] = $mappings[ $mapping_field ] ?? [];
        }

        if ( 'save' === $operation ) {
            $mapping_lock = $this->acquire_buyer_mapping_lock();
            if ( is_wp_error( $mapping_lock ) ) {
                wp_send_json_error(
                    [ 'message' => $mapping_lock->get_error_message() ],
                    409
                );
                return;
            }

            $save_error  = null;
            $save_status = 500;
            $response    = [];
            try {
                $current_raw = get_option( self::BUYER_FIELD_MAPPINGS_OPTION, null );
                if ( null === $current_raw ) {
                    $current_settings = $this->get_settings();
                    $current_raw = $current_settings['buyer_field_mappings'] ?? [];
                }
                $current_mappings = BuyerDataResolver::sanitize_mappings( $current_raw );
                $current_revision = self::buyer_field_mapping_revision( $current_mappings );
                $posted_revision  = sanitize_text_field( wp_unslash( $_POST['revision'] ?? '' ) );

                if ( '' !== $posted_revision && ! hash_equals( $current_revision, $posted_revision ) ) {
                    $save_error = [
                        'message'  => __( 'Buyer data mappings changed in another window. Current settings were reloaded; review your selection and try again.', 'codela-commerce-toolkit' ),
                        'mappings' => $current_mappings,
                        'revision' => $current_revision,
                    ];
                    $save_status = 409;
                } else {
                    $saved = update_option( self::BUYER_FIELD_MAPPINGS_OPTION, $mappings, false );
                    if ( ! $saved ) {
                        $verify = get_option( self::BUYER_FIELD_MAPPINGS_OPTION, null );
                        if ( BuyerDataResolver::sanitize_mappings( $verify ) !== $mappings ) {
                            $save_error = [
                                'message' => __( 'Buyer data mappings could not be saved.', 'codela-commerce-toolkit' ),
                            ];
                        }
                    }

                    if ( null === $save_error ) {
                        $response = [
                            'mappings' => $mappings,
                            'revision' => self::buyer_field_mapping_revision( $mappings ),
                            'mode'     => empty( $mappings ) ? 'automatic' : 'custom',
                            'message'  => __( 'Buyer data mappings saved.', 'codela-commerce-toolkit' ),
                        ];
                    }
                }
            } catch ( \Throwable $exception ) {
                $save_error = [
                    'message' => __( 'Buyer data mappings could not be saved.', 'codela-commerce-toolkit' ),
                ];
            } finally {
                $this->release_buyer_mapping_lock( $mapping_lock );
            }

            if ( null !== $save_error ) {
                wp_send_json_error( $save_error, $save_status );
            }
            wp_send_json_success(
                $response
            );
        }

        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $order = $order_id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
        if ( ! $order ) {
            wp_send_json_error(
                [ 'message' => __( 'Order not found. Enter a valid order ID.', 'codela-commerce-toolkit' ) ],
                404
            );
        }
        $can_inspect_order = $can_inspect_orders
            || current_user_can( 'edit_shop_order', $order_id );
        if ( ! $can_inspect_order ) {
            wp_send_json_error(
                [ 'message' => __( 'You are not allowed to inspect this order.', 'codela-commerce-toolkit' ) ],
                403
            );
        }

        $ctx         = $this->get_order_context( $order, $preview_mapping_overrides );
        $diagnostics = isset( $ctx['buyer_diagnostics'] ) && is_array( $ctx['buyer_diagnostics'] )
            ? $ctx['buyer_diagnostics']
            : [];
        $conflicts   = isset( $diagnostics['conflicts'] ) && is_array( $diagnostics['conflicts'] )
            ? $diagnostics['conflicts']
            : [];
        $schema      = BuyerDataResolver::field_schema();
        $conflict_rows = [];
        foreach ( $conflicts as $field => $sources ) {
            $field = sanitize_key( (string) $field );
            $conflict_rows[] = [
                'field' => $field,
                'label' => sanitize_text_field( (string) ( $schema[ $field ]['label'] ?? $field ) ),
                'count' => is_array( $sources ) && isset( $sources['sources'] ) && is_array( $sources['sources'] )
                    ? count( $sources['sources'] )
                    : ( is_array( $sources ) ? count( $sources ) : 1 ),
            ];
        }

        $profile = in_array( (string) ( $ctx['customer_type'] ?? '' ), [ 'individual', 'company' ], true )
            ? (string) $ctx['customer_type']
            : 'unknown';
        $profile_labels = [
            'individual' => __( 'Individual', 'codela-commerce-toolkit' ),
            'company'    => __( 'Company', 'codela-commerce-toolkit' ),
            'unknown'    => __( 'Needs review', 'codela-commerce-toolkit' ),
        ];
        $line_values = [
            'full_name'          => (string) ( $ctx['billing_full_name'] ?? $ctx['full_name'] ?? '' ),
            'billing_address'    => (string) ( $ctx['billing_address'] ?? '' ),
            'phone'              => (string) ( $ctx['phone'] ?? '' ),
            'email'              => (string) ( $ctx['email'] ?? '' ),
            'personal_tax_id'    => (string) ( $ctx['personal_tax_id'] ?? '' ),
            'company_name'       => (string) ( $ctx['company_name'] ?? '' ),
            'company_tax_number' => (string) ( $ctx['company_tax_number'] ?? '' ),
            'company_tax_office' => (string) ( $ctx['company_tax_office'] ?? '' ),
        ];
        $line_labels = [
            'full_name'          => 'company' === $profile
                ? __( 'Contact person', 'codela-commerce-toolkit' )
                : __( 'Full name', 'codela-commerce-toolkit' ),
            'billing_address'    => __( 'Address', 'codela-commerce-toolkit' ),
            'phone'              => __( 'Phone', 'codela-commerce-toolkit' ),
            'email'              => __( 'Email', 'codela-commerce-toolkit' ),
            'personal_tax_id'    => __( 'Personal tax ID', 'codela-commerce-toolkit' ),
            'company_name'       => __( 'Company name', 'codela-commerce-toolkit' ),
            'company_tax_number' => __( 'Tax number', 'codela-commerce-toolkit' ),
            'company_tax_office' => __( 'Tax office', 'codela-commerce-toolkit' ),
        ];
        $line_field_order = [
            'individual' => [
                'full_name',
                'personal_tax_id',
                'billing_address',
                'phone',
                'email',
            ],
            'company' => [
                'company_name',
                'company_tax_number',
                'company_tax_office',
                'full_name',
                'billing_address',
                'phone',
                'email',
            ],
            'unknown' => array_keys( $line_values ),
        ];
        $buyer_lines = [];
        foreach ( $line_field_order[ $profile ] as $field ) {
            $value         = $line_values[ $field ];
            $has_value     = '' !== trim( $value );
            $is_identifier = in_array( $field, [ 'personal_tax_id', 'company_tax_number' ], true );
            $display_value = $is_identifier
                ? self::mask_buyer_preview_identifier( $value )
                : $value;
            $buyer_lines[] = [
                'key'       => $field,
                'label'     => $line_labels[ $field ],
                // Buyer mapping is a diagnostic surface, not an identity reveal
                // surface. Never serialize a full personal/business identifier
                // to the browser, regardless of the user's general WC role.
                'value'     => sanitize_text_field( $display_value ),
                'has_value' => $has_value,
                'masked'    => $is_identifier && $has_value,
                'status'    => isset( $conflicts[ $field ] ) ? 'conflict' : ( $has_value ? 'found' : 'empty' ),
            ];
        }

        $candidates = $resolver->discover_order_sources( $order );
        $safe_candidates = [];
        foreach ( is_array( $candidates ) ? $candidates : [] as $candidate ) {
            if ( ! is_array( $candidate ) ) {
                continue;
            }
            $candidate_id = sanitize_text_field( (string) ( $candidate['id'] ?? '' ) );
            if ( '' === $candidate_id ) {
                continue;
            }
            $safe_candidates[] = [
                'id'            => $candidate_id,
                'label'         => sanitize_text_field( (string) ( $candidate['label'] ?? $candidate_id ) ),
                'suggested_for' => array_values(
                    array_intersect(
                        array_keys( $schema ),
                        array_map( 'sanitize_key', (array) ( $candidate['suggested_for'] ?? [] ) )
                    )
                ),
            ];
        }

        $order_number = (string) $order->get_order_number();
        wp_send_json_success(
            [
                'profile' => [
                    'key'   => $profile,
                    'label' => $profile_labels[ $profile ],
                ],
                'buyer_lines' => $buyer_lines,
                'conflicts'   => $conflict_rows,
                'candidates'  => $safe_candidates,
                'order'       => [
                    'id'     => $order_id,
                    'number' => $order_number,
                    'label'  => sprintf(
                        /* translators: %s: order number. */
                        __( 'Order #%s', 'codela-commerce-toolkit' ),
                        $order_number
                    ),
                ],
            ]
        );
    }

    /**
     * Build a render-only mask for the buyer mapping preview.
     *
     * This deliberately has a local fail-closed fallback. The KVKK module can
     * be loaded independently by integration tests or recovery tooling, and a
     * missing shared helper must never make the AJAX response fall back to the
     * original identifier.
     */
    private static function mask_buyer_preview_identifier( string $value ): string {
        $value = trim( $value );
        if ( '' === $value ) {
            return '';
        }

        if ( function_exists( 'codela_mask_identifier' ) ) {
            $masked = (string) codela_mask_identifier( $value );
            if ( '' !== $masked && ! hash_equals( $value, $masked ) ) {
                return $masked;
            }
        }

        $digits  = preg_replace( '/\D+/', '', $value );
        $subject = '' !== (string) $digits ? (string) $digits : $value;
        $length  = strlen( $subject );
        if ( $length <= 4 ) {
            return str_repeat( '*', max( 3, $length ) );
        }

        return str_repeat( '*', max( 3, $length - 4 ) ) . substr( $subject, -4 );
    }

    /**
     * Return a live, server-rendered Blocks checkout preview.
     *
     * Browser values are treated as untrusted display input. The order archive
     * is still created later from the canonical WC_Order object.
     */
    public function handle_checkout_contract_preview(): void {
        check_ajax_referer( 'codela_kvkk_checkout_preview', 'nonce' );

        $encoded = isset( $_POST['checkout_data'] ) && is_scalar( $_POST['checkout_data'] )
            // The JSON envelope is decoded below; every accepted key and scalar value is then allowlisted and sanitized.
            ? wp_unslash( (string) $_POST['checkout_data'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            : '';
        if ( strlen( $encoded ) > 65536 ) {
            wp_send_json_error(
                [ 'message' => __( 'Checkout preview data is too large.', 'codela-commerce-toolkit' ) ],
                413
            );
        }

        $decoded = json_decode( $encoded, true );
        $posted  = [];
        foreach ( is_array( $decoded ) ? $decoded : [] as $key => $value ) {
            $key = (string) $key;
            if (
                ! is_scalar( $value )
                || ! preg_match( '/^[A-Za-z0-9_\/.-]{1,191}$/', $key )
            ) {
                continue;
            }
            $posted[ $key ] = sanitize_text_field( (string) $value );
        }

        $settings = $this->get_settings();
        $ctx      = $this->get_checkout_context( $posted );
        $contracts = [];
        foreach (
            [
                'ms_accept' => [
                    'enabled' => ! empty( $settings['ms_enabled'] ),
                    'text'    => (string) ( $settings['mesafeli_satis'] ?? '' ),
                    'title'   => $this->blocks_agreement_label( 'ms' ),
                ],
                'ob_accept' => [
                    'enabled' => ! empty( $settings['ob_enabled'] ),
                    'text'    => (string) ( $settings['on_bilgilendirme'] ?? '' ),
                    'title'   => $this->blocks_agreement_label( 'ob' ),
                ],
            ] as $field_key => $document
        ) {
            if ( empty( $document['enabled'] ) || '' === trim( $document['text'] ) ) {
                continue;
            }
            $contracts[] = [
                'fieldKey' => $field_key,
                'title'    => $document['title'],
                'html'     => wp_kses_post( wpautop( $this->replace_tokens( $document['text'], $ctx ) ) ),
            ];
        }

        $hash_material = wp_json_encode( $contracts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        wp_send_json_success(
            [
                'contracts' => $contracts,
                'hash'      => hash( 'sha256', (string) $hash_material ),
            ]
        );
    }

    private function pdf_service(): ?ContractPdfService {
        if ( ! class_exists( __NAMESPACE__ . '\\ContractPdfService', false ) ) {
            $service_file = __DIR__ . '/class-contract-pdf-service.php';
            if ( is_readable( $service_file ) ) {
                require_once $service_file;
            }
        }
        if ( ! class_exists( __NAMESPACE__ . '\\ContractPdfService', false ) ) {
            return null;
        }

        if ( ! $this->contract_pdf_service instanceof ContractPdfService ) {
            $this->contract_pdf_service = new ContractPdfService( [ $this, 'resolve_contract_pdf_request' ] );
        }

        return $this->contract_pdf_service;
    }

    public function delete_contract_pdf_artifacts( $order_or_id ): void {
        $service = $this->pdf_service();
        if ( ! $service || ! method_exists( $service, 'delete_order_artifacts' ) ) {
            return;
        }

        $service->delete_order_artifacts( $order_or_id );
    }

    /**
     * Policy boundary used by the PDF renderer and WooCommerce e-mail filter.
     *
     * Only immutable order snapshots are returned. Editable live settings are
     * intentionally never used as a fallback for historical documents.
     *
     * @return array|\WP_Error
     */
    public function resolve_contract_pdf_request( $order, string $document, array $context = [], $service = null ) {
        if ( '__email__' === $document ) {
            $settings = $this->get_settings();
            $records  = [];
            $email_ids = array_values(
                array_filter(
                    array_map( 'sanitize_key', (array) ( $settings['pdf_email_ids'] ?? [] ) )
                )
            );

            foreach ( array_keys( $this->contract_documents() ) as $document_key ) {
                $record = $this->resolve_document_record( $order, $document_key );
                if (
                    ! is_wp_error( $record )
                    && 'available' === $record['availability']
                    && in_array( $record['evidence'], [ 'accepted', 'administrative_override' ], true )
                    && '' !== trim( (string) $record['snapshot'] )
                ) {
                    $records[] = $this->pdf_renderer_record( $record );
                }
            }

            return [
                'enabled'   => ! empty( $email_ids ),
                'email_ids' => $email_ids,
                'records'   => $records,
            ];
        }

        $record = $this->resolve_document_record( $order, $document );
        if ( is_wp_error( $record ) ) {
            return $record;
        }
        if ( 'integrity_failed' === $record['availability'] ) {
            return new \WP_Error(
                'contract_snapshot_integrity_failed',
                __( 'The archived agreement failed its integrity check.', 'codela-commerce-toolkit' )
            );
        }
        if ( 'available' !== $record['availability'] || '' === trim( (string) $record['snapshot'] ) ) {
            return new \WP_Error(
                'contract_snapshot_missing',
                __( 'No archived agreement snapshot was found for this order.', 'codela-commerce-toolkit' )
            );
        }

        return $this->pdf_renderer_record( $record );
    }

    private function pdf_renderer_record( array $record ): array {
        return [
            'document'          => (string) $record['document'],
            'title'             => (string) $record['title'],
            'snapshot_meta'     => (string) $record['definition']['snapshot_meta'],
            'snapshot_hash_meta'=> (string) $record['definition']['hash_meta'],
            'pdf_meta'          => (string) $record['definition']['pdf_meta'],
        ];
    }

    private function resolve_document_record( $order, string $document ) {
        $definition = $this->contract_document( $document );
        if ( empty( $definition ) ) {
            return new \WP_Error(
                'invalid_contract_document',
                __( 'Unknown agreement document type.', 'codela-commerce-toolkit' )
            );
        }

        $snapshot      = $this->get_order_meta_value( $order, $definition['snapshot_meta'] );
        $stored_hash   = strtolower( $this->get_order_meta_value( $order, $definition['hash_meta'] ) );
        $computed_hash = '' !== trim( $snapshot ) ? hash( 'sha256', $snapshot ) : '';
        $pdf_record    = $this->get_order_meta_raw( $order, $definition['pdf_meta'] );
        $pdf_record    = is_array( $pdf_record ) ? $pdf_record : [];
        $has_pdf       = ! empty( $pdf_record['relative_path'] )
            && ( ! empty( $pdf_record['pdf_sha256'] ) || ! empty( $pdf_record['sha256'] ) );

        if ( '' !== $stored_hash && '' !== $computed_hash && ! hash_equals( $stored_hash, $computed_hash ) ) {
            $availability = 'integrity_failed';
        } elseif ( '' !== $computed_hash || $has_pdf ) {
            $availability = 'available';
        } else {
            $availability = 'missing';
        }

        $source = sanitize_key( $this->get_order_meta_value( $order, $definition['source_meta'] ) );
        if ( '' === $source && '' !== $snapshot ) {
            $source = 'codela_legacy';
        }

        $title = sanitize_text_field( $this->get_order_meta_value( $order, $definition['title_meta'] ) );
        if ( '' === $title ) {
            $title = (string) $definition['title'];
        }

        return [
            'document'       => sanitize_key( $document ),
            'definition'     => $definition,
            'title'          => $title,
            'snapshot'       => $snapshot,
            'snapshot_hash'  => $stored_hash ?: $computed_hash,
            'integrity'      => '' === $stored_hash && '' !== $computed_hash ? 'unverified_legacy' : ( 'integrity_failed' === $availability ? 'failed' : 'verified' ),
            'availability'   => $availability,
            'evidence'       => $this->get_document_evidence_status( $order, $document ),
            'source'         => $source ?: 'unknown',
            'source_slot'    => sanitize_key( $this->get_order_meta_value( $order, $definition['source_slot_meta'] ) ),
            'captured_at'    => $this->get_order_meta_value( $order, $definition['captured_at_meta'] ),
            'imported_at'    => $this->get_order_meta_value( $order, $definition['imported_at_meta'] ),
            'accepted_at'    => $this->get_order_meta_value( $order, $definition['accepted_at_meta'] ),
            'pdf_record'     => $pdf_record,
            'customer_visible' => 'available' === $availability && 'rejected' !== $this->get_document_evidence_status( $order, $document ),
        ];
    }

    /**
     * Adapter ingestion boundary. Imported archives are always evidence=unknown
     * unless a future adapter can provide a separately verified acceptance log.
     */
    public function import_legacy_contract_document( $order, string $document, array $payload ) {
        $definition = $this->contract_document( $document );
        if ( ! $order || empty( $definition ) || ! method_exists( $order, 'update_meta_data' ) ) {
            return new \WP_Error(
                'invalid_legacy_contract_import',
                __( 'The legacy agreement could not be imported.', 'codela-commerce-toolkit' )
            );
        }

        $html        = wp_kses_post( (string) ( $payload['html_snapshot'] ?? '' ) );
        $fingerprint = sanitize_text_field( (string) ( $payload['fingerprint'] ?? '' ) );
        $existing    = $this->resolve_document_record( $order, $document );
        if ( is_wp_error( $existing ) ) {
            return $existing;
        }

        if ( 'integrity_failed' === ( $existing['availability'] ?? '' ) ) {
            return new \WP_Error(
                'contract_archive_integrity_failed',
                __( 'The existing archived document failed its integrity check and was not changed.', 'codela-commerce-toolkit' )
            );
        }

        if ( 'available' === $existing['availability'] ) {
            $existing_fingerprint = $this->get_order_meta_value( $order, $definition['fingerprint_meta'] );
            if ( '' !== $fingerprint && hash_equals( $existing_fingerprint, $fingerprint ) ) {
                return $existing;
            }
            return new \WP_Error(
                'contract_archive_exists',
                __( 'An archived document already exists in this slot and was not overwritten.', 'codela-commerce-toolkit' )
            );
        }

        $pdf_record = is_array( $payload['pdf_record'] ?? null ) ? $payload['pdf_record'] : [];
        if ( '' === trim( $html ) && empty( $pdf_record['relative_path'] ) ) {
            return new \WP_Error(
                'legacy_contract_content_missing',
                __( 'The legacy record does not contain an importable HTML or PDF archive.', 'codela-commerce-toolkit' )
            );
        }

        $source = sanitize_key( (string) ( $payload['source'] ?? 'legacy_import' ) ) ?: 'legacy_import';
        if ( '' !== trim( $html ) ) {
            $this->write_document_snapshot_once( $order, $document, $html, $source, 'unknown' );
        } else {
            $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['source_meta'], $source );
            $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['evidence_meta'], 'unknown' );
        }

        $this->update_order_meta_once(
            $order,
            (int) $order->get_id(),
            $definition['title_meta'],
            sanitize_text_field( (string) ( $payload['original_title'] ?? $definition['title'] ) )
        );
        $this->update_order_meta_once(
            $order,
            (int) $order->get_id(),
            $definition['source_slot_meta'],
            sanitize_key( (string) ( $payload['source_slot'] ?? '' ) )
        );
        $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['fingerprint_meta'], $fingerprint );

        if ( ! empty( $pdf_record ) && empty( $this->get_order_meta_raw( $order, $definition['pdf_meta'] ) ) ) {
            $order->update_meta_data( $definition['pdf_meta'], $pdf_record );
        }
        $order->save();

        return $this->resolve_document_record( $order, $document );
    }

    private function legacy_adapter_is_enabled(): bool {
        if ( defined( 'CODELA_DISABLE_LEGACY_CONTRACT_ADAPTER' ) && CODELA_DISABLE_LEGACY_CONTRACT_ADAPTER ) {
            return false;
        }

        // This adapter has no passive hooks or automatic scan. It is available
        // on demand and becomes active only for an explicit scan/import action.
        return (bool) apply_filters( 'codela_kvkk_legacy_adapter_enabled', true );
    }

    private function legacy_contract_adapter() {
        $adapter_file = __DIR__ . '/adapters/class-legacy-contract-adapter.php';
        if ( ! is_readable( $adapter_file ) ) {
            return null;
        }
        require_once $adapter_file;
        if ( ! class_exists( '\\Codela\\Modules\\Kvkk\\Adapters\\LegacyContractAdapter', false ) ) {
            return null;
        }

        return new \Codela\Modules\Kvkk\Adapters\LegacyContractAdapter(
            [ $this, 'ingest_legacy_contract_document' ],
            [ $this, 'is_legacy_contract_imported' ]
        );
    }

    /**
     * Previously initiated scan/import state used by the settings screen.
     *
     * Loading the settings screen must never start discovery implicitly. A
     * potentially expensive scan is performed only after an administrator
     * presses the scan button.
     */
    public function get_legacy_migration_state(): array {
        $enabled = $this->legacy_adapter_is_enabled();
        $job     = get_option( self::LEGACY_JOB_OPTION, [] );
        $scan    = get_option( self::LEGACY_SCAN_OPTION, [] );
        if ( ! $enabled ) {
            return [
                'enabled'   => false,
                'detection' => [],
                'preview'   => [],
                'job'       => is_array( $job ) ? $job : [],
                'scan'      => is_array( $scan ) ? $scan : [],
                'error'     => [],
            ];
        }

        $adapter   = $this->legacy_contract_adapter();
        if ( ! $adapter ) {
            return [
                'enabled'   => true,
                'detection' => [],
                'preview'   => [],
                'job'       => is_array( $job ) ? $job : [],
                'scan'      => is_array( $scan ) ? $scan : [],
                'error'     => [
                    'code'    => 'legacy_adapter_unavailable',
                    'message' => __( 'The legacy agreement archive adapter is unavailable.', 'codela-commerce-toolkit' ),
                ],
            ];
        }

        $scan = is_array( $scan ) ? $scan : [];
        $detection = [
            'candidate_order_count' => absint( $scan['candidate_orders'] ?? 0 ),
            'data_detected'         => ! empty( $scan['candidate_orders'] ),
            'detected_slots'        => $this->legacy_scan_detected_slots( $scan ),
            'legacy_option_titles'  => array_merge(
                [ 'first' => '', 'second' => '' ],
                (array) ( $scan['titles'] ?? [] )
            ),
        ];
        $preview = [
            'stats'  => (array) ( $scan['stats'] ?? [] ),
            'orders' => (array) ( $scan['samples'] ?? [] ),
        ];

        return [
            'enabled'   => true,
            'detection' => $detection,
            'preview'   => $preview,
            'job'       => is_array( $job ) ? $job : [],
            'scan'      => $scan,
            'error'     => [],
        ];
    }

    private function legacy_scan_capability_check(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ],
                403
            );
        }
        check_ajax_referer( 'codela_kvkk_legacy_scan', 'nonce' );
    }

    private function empty_legacy_scan_stats(): array {
        return [
            'orders'               => 0,
            'documents'            => 0,
            'importable_documents' => 0,
            'html_snapshots'       => 0,
            'valid_pdfs'           => 0,
            'missing_pdfs'         => 0,
            'unsafe_pdf_paths'     => 0,
        ];
    }

    private function legacy_scan_detected_slots( array $scan ): array {
        $slots = (array) ( $scan['slots'] ?? [] );
        foreach ( (array) ( $scan['samples'] ?? [] ) as $sample ) {
            foreach ( (array) ( $sample['documents'] ?? [] ) as $document ) {
                $slots[] = (string) ( $document['source_slot'] ?? '' );
            }
        }

        return array_values(
            array_intersect(
                [ 'first', 'second' ],
                array_unique( array_map( 'sanitize_key', $slots ) )
            )
        );
    }

    private function legacy_scan_public_state( array $scan ): array {
        $candidate_orders = absint( $scan['candidate_orders'] ?? 0 );
        $orders_scanned   = min( $candidate_orders, absint( $scan['orders_scanned'] ?? 0 ) );
        $progress         = $candidate_orders > 0
            ? min( 100, (int) floor( ( $orders_scanned / $candidate_orders ) * 100 ) )
            : ( 'complete' === ( $scan['status'] ?? '' ) ? 100 : 0 );

        return [
            'status'           => sanitize_key( (string) ( $scan['status'] ?? 'idle' ) ),
            'candidate_orders' => $candidate_orders,
            'orders_scanned'   => $orders_scanned,
            'progress'         => $progress,
            'stats'            => array_merge(
                $this->empty_legacy_scan_stats(),
                array_map( 'absint', (array) ( $scan['stats'] ?? [] ) )
            ),
            'titles'           => [
                'first'  => sanitize_text_field( (string) ( $scan['titles']['first'] ?? '' ) ),
                'second' => sanitize_text_field( (string) ( $scan['titles']['second'] ?? '' ) ),
            ],
            'slots'            => $this->legacy_scan_detected_slots( $scan ),
            'last_error'       => [
                'code'    => sanitize_key( (string) ( $scan['last_error']['code'] ?? '' ) ),
                'message' => sanitize_text_field( (string) ( $scan['last_error']['message'] ?? '' ) ),
            ],
            'started_at'       => sanitize_text_field( (string) ( $scan['started_at'] ?? '' ) ),
            'finished_at'      => sanitize_text_field( (string) ( $scan['finished_at'] ?? '' ) ),
        ];
    }

    public function handle_legacy_scan_start(): void {
        $this->legacy_scan_capability_check();

        if ( ! $this->legacy_adapter_is_enabled() ) {
            wp_send_json_error(
                [ 'message' => __( 'The old agreement archive adapter is disabled by the site configuration.', 'codela-commerce-toolkit' ) ],
                400
            );
        }

        if ( ! $this->legacy_contract_adapter() ) {
            wp_send_json_error(
                [ 'message' => __( 'The legacy agreement archive adapter is unavailable.', 'codela-commerce-toolkit' ) ],
                500
            );
        }

        $scan = get_option( self::LEGACY_SCAN_OPTION, [] );
        if ( is_array( $scan ) && 'running' === ( $scan['status'] ?? '' ) ) {
            $this->schedule_legacy_scan_batch();
            wp_send_json_success( $this->legacy_scan_public_state( $scan ) );
        }

        $timestamp = gmdate( 'c' );
        $scan      = [
            'version'          => 2,
            'status'           => 'running',
            'page'             => 1,
            'batch_size'       => self::LEGACY_SCAN_BATCH_SIZE,
            'candidate_orders' => 0,
            'orders_scanned'   => 0,
            'stats'            => $this->empty_legacy_scan_stats(),
            'titles'           => [ 'first' => '', 'second' => '' ],
            'slots'            => [],
            'samples'          => [],
            'started_at'       => $timestamp,
            'updated_at'       => $timestamp,
            'finished_at'      => '',
            'last_error'       => [],
        ];

        // The request only creates the job. Order and PDF discovery always
        // happens in background batches so large archives cannot time out the
        // administrator's browser request.
        delete_option( self::LEGACY_SCAN_LOCK_OPTION );
        update_option( self::LEGACY_SCAN_OPTION, $scan, false );
        $this->unschedule_legacy_scan_batches();
        $this->schedule_legacy_scan_batch();

        wp_send_json_success( $this->legacy_scan_public_state( $scan ) );
    }

    public function handle_legacy_scan_status(): void {
        $this->legacy_scan_capability_check();

        $scan = get_option( self::LEGACY_SCAN_OPTION, [] );
        if ( is_array( $scan ) && 'running' === ( $scan['status'] ?? '' ) ) {
            // Polling also heals a missed WP-Cron/Action Scheduler dispatch.
            $this->schedule_legacy_scan_batch();
        } elseif ( is_array( $scan ) ) {
            $this->unschedule_legacy_scan_batches();
        }

        wp_send_json_success(
            $this->legacy_scan_public_state( is_array( $scan ) ? $scan : [] )
        );
    }

    public function handle_legacy_scan_step(): void {
        $this->legacy_scan_capability_check();

        if ( ! $this->legacy_adapter_is_enabled() ) {
            wp_send_json_error(
                [ 'message' => __( 'The old agreement archive adapter is disabled.', 'codela-commerce-toolkit' ) ],
                400
            );
        }

        $scan = $this->process_legacy_scan_batch( false );
        if ( 'running' === ( $scan['status'] ?? '' ) ) {
            // Keep a background fallback queued if the administrator closes
            // the modal or leaves this screen.
            $this->schedule_legacy_scan_batch();
        } else {
            $this->unschedule_legacy_scan_batches();
        }

        wp_send_json_success( $this->legacy_scan_public_state( $scan ) );
    }

    public function run_legacy_scan_batch(): void {
        $this->process_legacy_scan_batch( true );
    }

    private function process_legacy_scan_batch( bool $queue_successor ): array {
        $scan = get_option( self::LEGACY_SCAN_OPTION, [] );
        if ( ! is_array( $scan ) || 'running' !== ( $scan['status'] ?? '' ) ) {
            return is_array( $scan ) ? $scan : [];
        }
        if ( ! $this->legacy_adapter_is_enabled() ) {
            $scan['status']      = 'failed';
            $scan['finished_at'] = gmdate( 'c' );
            $scan['updated_at']  = gmdate( 'c' );
            $scan['last_error']  = [
                'code'    => 'legacy_scan_adapter_disabled',
                'message' => __( 'The old agreement archive adapter is disabled.', 'codela-commerce-toolkit' ),
            ];
            update_option( self::LEGACY_SCAN_OPTION, $scan, false );
            return $scan;
        }

        $now      = time();
        $lock_age = $now - (int) get_option( self::LEGACY_SCAN_LOCK_OPTION, 0 );
        if ( $lock_age > 300 ) {
            delete_option( self::LEGACY_SCAN_LOCK_OPTION );
        }
        if ( ! add_option( self::LEGACY_SCAN_LOCK_OPTION, $now, '', false ) ) {
            return $scan;
        }

        try {
            $adapter = $this->legacy_contract_adapter();
            if ( ! $adapter ) {
                throw new \RuntimeException(
                    __( 'The legacy agreement archive adapter is unavailable.', 'codela-commerce-toolkit' )
                );
            }

            $preview = $adapter->preview(
                [
                    'page'  => max( 1, absint( $scan['page'] ?? 1 ) ),
                    'limit' => self::LEGACY_SCAN_BATCH_SIZE,
                ]
            );
            if ( is_wp_error( $preview ) ) {
                throw new \RuntimeException( sanitize_text_field( $preview->get_error_message() ) );
            }

            $scan['candidate_orders'] = absint( $preview['total'] ?? $scan['candidate_orders'] ?? 0 );
            $scan['orders_scanned']   = min(
                (int) $scan['candidate_orders'],
                (int) ( $scan['orders_scanned'] ?? 0 ) + absint( $preview['stats']['orders'] ?? 0 )
            );

            $scan['stats'] = array_merge(
                $this->empty_legacy_scan_stats(),
                (array) ( $scan['stats'] ?? [] )
            );
            foreach ( array_keys( $this->empty_legacy_scan_stats() ) as $stat_key ) {
                $scan['stats'][ $stat_key ] = absint( $scan['stats'][ $stat_key ] ?? 0 )
                    + absint( $preview['stats'][ $stat_key ] ?? 0 );
            }

            foreach ( (array) ( $preview['orders'] ?? [] ) as $order_preview ) {
                if ( count( (array) $scan['samples'] ) < 3 ) {
                    $scan['samples'][] = $order_preview;
                }
                foreach ( (array) ( $order_preview['documents'] ?? [] ) as $document ) {
                    $slot  = sanitize_key( (string) ( $document['source_slot'] ?? '' ) );
                    $title = sanitize_text_field( (string) ( $document['original_title'] ?? '' ) );
                    if (
                        in_array( $slot, [ 'first', 'second' ], true )
                        && ! in_array( $slot, (array) ( $scan['slots'] ?? [] ), true )
                    ) {
                        $scan['slots'][] = $slot;
                    }
                    if (
                        in_array( $slot, [ 'first', 'second' ], true )
                        && '' === trim( (string) ( $scan['titles'][ $slot ] ?? '' ) )
                        && '' !== $title
                    ) {
                        $scan['titles'][ $slot ] = $title;
                    }
                }
            }

            if ( ! empty( $preview['has_more'] ) ) {
                $scan['page'] = max( 1, absint( $scan['page'] ?? 1 ) ) + 1;
            } else {
                $scan['status']         = 'complete';
                $scan['orders_scanned'] = (int) $scan['candidate_orders'];
                $scan['finished_at']    = gmdate( 'c' );
            }
            $scan['updated_at'] = gmdate( 'c' );
            update_option( self::LEGACY_SCAN_OPTION, $scan, false );
        } catch ( \Throwable $throwable ) {
            $scan['status']      = 'failed';
            $scan['finished_at'] = gmdate( 'c' );
            $scan['updated_at']  = gmdate( 'c' );
            $scan['last_error']  = [
                'code'    => 'legacy_scan_failed',
                'message' => sanitize_text_field( $throwable->getMessage() ),
            ];
            update_option( self::LEGACY_SCAN_OPTION, $scan, false );
        } finally {
            delete_option( self::LEGACY_SCAN_LOCK_OPTION );
        }

        if ( $queue_successor && 'running' === ( $scan['status'] ?? '' ) ) {
            // The current Action Scheduler action is still "in progress" at
            // this point, so explicitly queue its successor before returning.
            $this->schedule_legacy_scan_batch( true );
        }

        return $scan;
    }

    public function handle_legacy_import_start(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }
        check_admin_referer( 'codela_kvkk_legacy_import' );
        if ( ! $this->legacy_adapter_is_enabled() ) {
            $this->redirect_legacy_adapter_admin( 'adapter_disabled' );
        }
        $scan = get_option( self::LEGACY_SCAN_OPTION, [] );
        if (
            ! is_array( $scan )
            || 'complete' !== ( $scan['status'] ?? '' )
            || empty( $scan['candidate_orders'] )
        ) {
            $this->redirect_legacy_adapter_admin( 'scan_required' );
        }

        $confirmed = 'yes' === sanitize_key( wp_unslash( $_POST['confirm_archive_import'] ?? '' ) );
        $mapping   = [
            'first'  => sanitize_key( wp_unslash( $_POST['first_document_type'] ?? '' ) ),
            'second' => sanitize_key( wp_unslash( $_POST['second_document_type'] ?? '' ) ),
        ];
        $allowed = [ 'distance_sales', 'pre_information', 'skip' ];

        if (
            ! $confirmed
            || ! in_array( $mapping['first'], $allowed, true )
            || ! in_array( $mapping['second'], $allowed, true )
            || ( 'skip' === $mapping['first'] && 'skip' === $mapping['second'] )
            || (
                'skip' !== $mapping['first']
                && 'skip' !== $mapping['second']
                && $mapping['first'] === $mapping['second']
            )
        ) {
            $this->redirect_legacy_adapter_admin( 'mapping_invalid' );
        }

        $adapter   = $this->legacy_contract_adapter();
        if ( ! $adapter ) {
            $this->redirect_legacy_adapter_admin( 'adapter_unavailable' );
        }
        $detection = $adapter->detect();
        if (
            is_wp_error( $detection )
            || empty( $detection['data_detected'] )
            || empty( $detection['candidate_order_count'] )
        ) {
            $this->redirect_legacy_adapter_admin( 'nothing_found' );
        }

        $current = get_option( self::LEGACY_JOB_OPTION, [] );
        if ( is_array( $current ) && 'running' === ( $current['status'] ?? '' ) ) {
            $this->redirect_legacy_adapter_admin( 'already_running' );
        }

        $job = [
            'version'        => 1,
            'status'         => 'running',
            'mapping'        => $mapping,
            'cursor'         => '',
            'started_at'     => gmdate( 'c' ),
            'updated_at'     => gmdate( 'c' ),
            'finished_at'    => '',
            'candidate_orders'=> (int) $detection['candidate_order_count'],
            'batches'        => 0,
            'totals'         => [
                'orders_scanned'   => 0,
                'documents_seen'   => 0,
                'imported'         => 0,
                'already_imported' => 0,
                'skipped'          => 0,
                'failed'           => 0,
            ],
            'last_error'     => [],
        ];

        update_option( self::LEGACY_JOB_OPTION, $job, false );

        // Process a small first batch while the administrator's confirmed
        // request is still active. This makes imported documents available
        // immediately even on sites where WP-Cron or Action Scheduler is
        // delayed. Larger archives continue safely in the background.
        $this->run_legacy_import_batch( 5 );
        $started_job = get_option( self::LEGACY_JOB_OPTION, [] );
        $started_status = is_array( $started_job )
            ? sanitize_key( (string) ( $started_job['status'] ?? 'running' ) )
            : 'running';
        $notice = 'complete' === $started_status
            ? 'completed'
            : ( 'failed' === $started_status ? 'failed' : 'started' );
        $this->redirect_legacy_adapter_admin( $notice );
    }

    public function run_legacy_import_batch( int $batch_size = 50 ): void {
        $job = get_option( self::LEGACY_JOB_OPTION, [] );
        if ( ! is_array( $job ) || 'running' !== ( $job['status'] ?? '' ) ) {
            return;
        }
        if ( ! $this->legacy_adapter_is_enabled() ) {
            $job['status']     = 'paused';
            $job['updated_at'] = gmdate( 'c' );
            update_option( self::LEGACY_JOB_OPTION, $job, false );
            return;
        }

        $now      = time();
        $lock_age = $now - (int) get_option( self::LEGACY_LOCK_OPTION, 0 );
        if ( $lock_age > 300 ) {
            delete_option( self::LEGACY_LOCK_OPTION );
        }
        if ( ! add_option( self::LEGACY_LOCK_OPTION, $now, '', false ) ) {
            return;
        }

        try {
            $adapter = $this->legacy_contract_adapter();
            if ( ! $adapter ) {
                $job['status']      = 'failed';
                $job['last_error']  = [
                    'code'    => 'legacy_adapter_unavailable',
                    'message' => __( 'The legacy agreement archive adapter is unavailable.', 'codela-commerce-toolkit' ),
                ];
                $job['updated_at']  = gmdate( 'c' );
                $job['finished_at'] = gmdate( 'c' );
                update_option( self::LEGACY_JOB_OPTION, $job, false );
                return;
            }
            $result  = $adapter->import_batch(
                '' !== (string) ( $job['cursor'] ?? '' ) ? (string) $job['cursor'] : null,
                [
                    'enabled'     => true,
                    'confirmed'   => true,
                    'batch_size'  => max( 1, min( 50, $batch_size ) ),
                    'slot_types'  => (array) ( $job['mapping'] ?? [] ),
                ]
            );

            if ( is_wp_error( $result ) ) {
                $job['status']      = 'failed';
                $job['last_error']  = [
                    'code'    => sanitize_key( $result->get_error_code() ),
                    'message' => sanitize_text_field( $result->get_error_message() ),
                ];
                $job['updated_at']  = gmdate( 'c' );
                $job['finished_at'] = gmdate( 'c' );
                update_option( self::LEGACY_JOB_OPTION, $job, false );
                return;
            }

            foreach ( array_keys( $job['totals'] ) as $total_key ) {
                $job['totals'][ $total_key ] += (int) ( $result['totals'][ $total_key ] ?? 0 );
            }
            $job['batches']    = (int) ( $job['batches'] ?? 0 ) + 1;
            $job['cursor']     = (string) ( $result['next_cursor'] ?? '' );
            $job['updated_at'] = gmdate( 'c' );

            if ( ! empty( $result['complete'] ) ) {
                $job['status']      = 'complete';
                $job['finished_at'] = gmdate( 'c' );
            } elseif ( ! empty( $result['retry_required'] ) ) {
                $job['status']      = 'failed';
                $job['finished_at'] = gmdate( 'c' );
                $job['last_error']  = [
                    'code'    => 'batch_contains_failures',
                    'message' => __( 'One or more legacy documents could not be imported. No existing archive was overwritten.', 'codela-commerce-toolkit' ),
                ];
            }

            update_option( self::LEGACY_JOB_OPTION, $job, false );
            if ( 'running' === $job['status'] ) {
                $this->schedule_legacy_import_batch();
            }
        } finally {
            delete_option( self::LEGACY_LOCK_OPTION );
        }
    }

    private function schedule_legacy_import_batch(): void {
        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( 'codela_kvkk_legacy_import_batch', [], 'codela-kvkk', false );
            return;
        }

        if ( ! wp_next_scheduled( 'codela_kvkk_legacy_import_batch' ) ) {
            wp_schedule_single_event( time() + 1, 'codela_kvkk_legacy_import_batch' );
        }
    }

    private function schedule_legacy_scan_batch( bool $force = false ): void {
        if ( function_exists( 'as_enqueue_async_action' ) ) {
            if (
                $force
                || ! function_exists( 'as_has_scheduled_action' )
                || ! as_has_scheduled_action( 'codela_kvkk_legacy_scan_batch', [], 'codela-kvkk' )
            ) {
                as_enqueue_async_action( 'codela_kvkk_legacy_scan_batch', [], 'codela-kvkk', false );
            }
            return;
        }

        if ( ! wp_next_scheduled( 'codela_kvkk_legacy_scan_batch' ) ) {
            wp_schedule_single_event( time() + 1, 'codela_kvkk_legacy_scan_batch' );
        }
    }

    private function unschedule_legacy_scan_batches(): void {
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( 'codela_kvkk_legacy_scan_batch', [], 'codela-kvkk' );
        }
        wp_clear_scheduled_hook( 'codela_kvkk_legacy_scan_batch' );
    }

    private function redirect_legacy_adapter_admin( string $notice ): void {
        wp_safe_redirect(
            add_query_arg(
                [
                    'page'                => 'codela-commerce-toolkit',
                    'view'                => 'settings',
                    'tab'                 => 'kvkk',
                    'legacy_migration'    => sanitize_key( $notice ),
                    'codela_notice_nonce' => wp_create_nonce( 'codela_settings_notice' ),
                ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    public function is_legacy_contract_imported( string $idempotency_key, array $document, $order ): bool {
        $type_map = [
            'distance_sales'  => 'mesafeli_satis',
            'pre_information' => 'on_bilgilendirme',
        ];
        $target_type = $type_map[ sanitize_key( (string) ( $document['document']['type'] ?? '' ) ) ] ?? '';
        if ( '' === $target_type ) {
            return false;
        }

        $fingerprint = sanitize_text_field( (string) ( $document['fingerprint'] ?? '' ) );
        $source_slot = sanitize_key( (string) ( $document['source']['source_slot'] ?? '' ) );
        $idempotency_key = sanitize_text_field( $idempotency_key );

        foreach ( $this->contract_documents() as $document_type => $definition ) {
            $stored_id          = $this->get_order_meta_value( $order, $definition['idempotency_meta'] );
            $stored_fingerprint = $this->get_order_meta_value( $order, $definition['fingerprint_meta'] );
            if (
                (
                    '' !== $idempotency_key
                    && '' !== $stored_id
                    && '' !== $stored_fingerprint
                    && hash_equals( $stored_id, $idempotency_key )
                )
                || ( '' !== $fingerprint && '' !== $stored_fingerprint && hash_equals( $stored_fingerprint, $fingerprint ) )
            ) {
                return true;
            }

            if ( $document_type === $target_type || '' === $source_slot ) {
                continue;
            }

            $stored_source = sanitize_key( $this->get_order_meta_value( $order, $definition['source_meta'] ) );
            $stored_slot   = sanitize_key( $this->get_order_meta_value( $order, $definition['source_slot_meta'] ) );
            if (
                'legacy_contract_adapter' === $stored_source
                && '' !== $stored_slot
                && hash_equals( $stored_slot, $source_slot )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Canonical callback used only by the opt-in legacy archive adapter.
     *
     * @return array|\WP_Error
     */
    public function ingest_legacy_contract_document( array $archive, $order, array $context ) {
        if ( 'legacy-contract-archive' !== ( $archive['adapter_id'] ?? '' ) ) {
            return new \WP_Error(
                'legacy_adapter_mismatch',
                __( 'The legacy document source is not supported.', 'codela-commerce-toolkit' )
            );
        }

        $document = (array) ( $archive['document'] ?? [] );
        $type_map = [
            'distance_sales'  => 'mesafeli_satis',
            'pre_information' => 'on_bilgilendirme',
        ];
        $type       = $type_map[ sanitize_key( (string) ( $document['type'] ?? '' ) ) ] ?? '';
        $definition = $this->contract_document( $type );
        if ( empty( $definition ) ) {
            return [ 'status' => 'skipped', 'reason' => 'document_mapping_skipped' ];
        }

        $fingerprint = sanitize_text_field( (string) ( $archive['fingerprint'] ?? '' ) );
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $fingerprint ) ) {
            return new \WP_Error(
                'legacy_archive_fingerprint_invalid',
                __( 'The legacy agreement archive fingerprint is invalid.', 'codela-commerce-toolkit' )
            );
        }

        $source            = (array) ( $archive['source'] ?? [] );
        $source_slot       = sanitize_key( (string) ( $source['source_slot'] ?? $context['source_slot'] ?? '' ) );
        $idempotency_key   = sanitize_text_field( (string) ( $archive['idempotency_key'] ?? '' ) );
        $html              = (string) ( $document['html_snapshot'] ?? '' );
        $source_html_hash  = strtolower( (string) ( $document['html_sha256'] ?? '' ) );
        $pdf_status        = sanitize_key( (string) ( $document['pdf']['status'] ?? '' ) );
        $expected_pdf_hash = strtolower( (string) ( $document['pdf']['sha256'] ?? '' ) );
        $expected_idempotency_key = sprintf(
            'legacy-contract-archive:%d:%d:%s',
            function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
            (int) $order->get_id(),
            $source_slot
        );
        if (
            '' === $source_slot
            || '' === $idempotency_key
            || ! hash_equals( $expected_idempotency_key, $idempotency_key )
        ) {
            return new \WP_Error(
                'legacy_archive_idempotency_invalid',
                __( 'The legacy agreement import identity is invalid.', 'codela-commerce-toolkit' )
            );
        }

        if (
            '' !== trim( $html )
            && (
                ! preg_match( '/^[a-f0-9]{64}$/', $source_html_hash )
                || ! hash_equals( $source_html_hash, hash( 'sha256', $html ) )
            )
        ) {
            return new \WP_Error(
                'legacy_snapshot_integrity_failed',
                __( 'The legacy agreement snapshot failed its integrity check.', 'codela-commerce-toolkit' )
            );
        }
        if (
            'valid' === $pdf_status
            && ! preg_match( '/^[a-f0-9]{64}$/', $expected_pdf_hash )
        ) {
            return new \WP_Error(
                'legacy_pdf_integrity_missing',
                __( 'The legacy agreement PDF does not have a valid integrity hash.', 'codela-commerce-toolkit' )
            );
        }

        // The source hash above remains part of the adapter fingerprint. The
        // canonical archive stores the exact KSES-normalized bytes used by
        // every retry and by the PDF renderer, with its own immutable hash.
        $html          = wp_kses_post( $html );
        $expected_hash = '' !== trim( $html ) ? hash( 'sha256', $html ) : '';

        if ( strlen( $html ) > 524288 ) {
            if ( 'valid' !== $pdf_status ) {
                return [ 'status' => 'skipped', 'reason' => 'legacy_snapshot_exceeds_safe_render_limit' ];
            }
            // Preserve the validated old PDF as the archive instead of saving
            // an oversized HTML snapshot that the renderer must reject.
            $html = '';
        }
        if ( '' === trim( $html ) && 'valid' !== $pdf_status ) {
            return [ 'status' => 'skipped', 'reason' => 'no_verified_legacy_archive' ];
        }

        foreach ( $this->contract_documents() as $document_type => $candidate_definition ) {
            if ( $document_type === $type ) {
                continue;
            }

            $candidate_id          = $this->get_order_meta_value( $order, $candidate_definition['idempotency_meta'] );
            $candidate_fingerprint = $this->get_order_meta_value( $order, $candidate_definition['fingerprint_meta'] );
            $candidate_source      = sanitize_key( $this->get_order_meta_value( $order, $candidate_definition['source_meta'] ) );
            $candidate_slot        = sanitize_key( $this->get_order_meta_value( $order, $candidate_definition['source_slot_meta'] ) );
            if (
                (
                    '' !== $candidate_id
                    && '' !== $candidate_fingerprint
                    && hash_equals( $candidate_id, $idempotency_key )
                )
                || ( '' !== $candidate_fingerprint && hash_equals( $candidate_fingerprint, $fingerprint ) )
                || (
                    'legacy_contract_adapter' === $candidate_source
                    && '' !== $candidate_slot
                    && hash_equals( $candidate_slot, $source_slot )
                )
            ) {
                return [ 'status' => 'already_imported', 'reason' => 'source_slot_already_archived' ];
            }
        }

        $existing = $this->resolve_document_record( $order, $type );
        if ( is_wp_error( $existing ) ) {
            return $existing;
        }
        if ( 'integrity_failed' === ( $existing['availability'] ?? '' ) ) {
            return new \WP_Error(
                'target_archive_integrity_failed',
                __( 'The existing Codela agreement archive failed its integrity check and must be reviewed before importing legacy data.', 'codela-commerce-toolkit' )
            );
        }

        $resume_partial_import = false;
        if ( 'available' === ( $existing['availability'] ?? '' ) ) {
            $stored = $this->get_order_meta_value( $order, $definition['fingerprint_meta'] );
            if ( '' !== $fingerprint && '' !== $stored && hash_equals( $stored, $fingerprint ) ) {
                return [ 'status' => 'already_imported' ];
            }

            $stored_source = sanitize_key( (string) ( $existing['source'] ?? '' ) );
            $stored_slot   = sanitize_key( (string) ( $existing['source_slot'] ?? '' ) );
            $stored_hash   = strtolower( (string) ( $existing['snapshot_hash'] ?? '' ) );
            $resume_html_import = ''
                === $stored
                && 'legacy_contract_adapter' === $stored_source
                && '' !== trim( $html )
                && preg_match( '/^[a-f0-9]{64}$/', $stored_hash )
                && hash_equals( $stored_hash, $expected_hash )
                && ( '' === $stored_slot || hash_equals( $stored_slot, $source_slot ) );

            $existing_pdf      = is_array( $existing['pdf_record'] ?? null ) ? $existing['pdf_record'] : [];
            $existing_pdf_hash = strtolower( (string) ( $existing_pdf['sha256'] ?? $existing_pdf['pdf_sha256'] ?? '' ) );
            $resume_pdf_import = ''
                === $stored
                && '' === trim( $html )
                && 'valid' === $pdf_status
                && 'legacy-import' === sanitize_key( (string) ( $existing_pdf['renderer'] ?? '' ) )
                && 'legacy-contract-adapter' === sanitize_key( (string) ( $existing_pdf['source'] ?? '' ) )
                && 'legacy_pdf_only' === sanitize_key( (string) ( $existing_pdf['snapshot_state'] ?? '' ) )
                && preg_match( '/^[a-f0-9]{64}$/', $existing_pdf_hash )
                && hash_equals( $existing_pdf_hash, $expected_pdf_hash );

            $resume_partial_import = $resume_html_import || $resume_pdf_import;
            if ( ! $resume_partial_import ) {
                return [ 'status' => 'skipped', 'reason' => 'target_archive_already_exists' ];
            }
        }

        $payload = [
            'html_snapshot' => $html,
            // The fingerprint is committed only after every selected artifact
            // has passed its final read/copy integrity checks.
            'fingerprint'   => '',
            'source'        => 'legacy_contract_adapter',
            'source_slot'   => $source_slot,
            'original_title'=> sanitize_text_field( (string) ( $source['original_title'] ?? $document['title'] ?? $definition['title'] ) ),
        ];
        $imported = $resume_partial_import ? $existing : null;

        if ( '' !== trim( $html ) && ! $resume_partial_import ) {
            $imported = $this->import_legacy_contract_document( $order, $type, $payload );
            if ( is_wp_error( $imported ) ) {
                return $imported;
            }
        }

        $legacy_pdf = null;
        $pdf_service = $this->pdf_service();
        if ( 'valid' === $pdf_status ) {
            if (
                empty( $context['source_pdf_path'] )
                || ! $pdf_service
                || ! method_exists( $pdf_service, 'import_legacy_pdf' )
            ) {
                return new \WP_Error(
                    'legacy_pdf_import_unavailable',
                    __( 'The validated legacy agreement PDF could not be opened for import.', 'codela-commerce-toolkit' )
                );
            }

            $legacy_pdf = $pdf_service->import_legacy_pdf(
                $order,
                array_merge(
                    $this->pdf_renderer_record(
                        is_array( $imported ) ? $imported : [
                            'document'   => $type,
                            'title'      => $payload['original_title'],
                            'definition' => $definition,
                        ]
                    ),
                    [
                        'snapshot_sha256' => $expected_hash,
                        'expected_pdf_sha256' => $expected_pdf_hash,
                    ]
                ),
                (string) $context['source_pdf_path'],
                'legacy-contract-adapter',
                (string) ( $context['source_pdf_directory'] ?? '' )
            );
            if ( is_wp_error( $legacy_pdf ) ) {
                return $legacy_pdf;
            }
        }

        if ( '' === trim( $html ) ) {
            if ( ! is_array( $legacy_pdf ) || empty( $legacy_pdf['manifest'] ) ) {
                return [ 'status' => 'skipped', 'reason' => 'legacy_pdf_copy_unavailable' ];
            }

            $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['source_meta'], 'legacy_contract_adapter' );
            $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['evidence_meta'], 'unknown' );
            $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['title_meta'], $payload['original_title'] );
            $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['source_slot_meta'], $payload['source_slot'] );
        }

        $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['imported_at_meta'], current_time( 'mysql' ) );
        $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['idempotency_meta'], $idempotency_key );
        $this->update_order_meta_once( $order, (int) $order->get_id(), $definition['fingerprint_meta'], $fingerprint );
        $order->save();

        return [
            'status' => 'imported',
            'pdf'    => is_array( $legacy_pdf ) ? 'legacy_pdf_copied' : 'generated_on_demand',
        ];
    }

    private function update_order_meta_once( $order, int $order_id, string $meta_key, $value ): void {
        if ( '' === $value || null === $value ) {
            return;
        }

        if ( ! $order || ! method_exists( $order, 'update_meta_data' ) ) {
            return;
        }

        if ( '' === $this->get_order_meta_value( $order, $meta_key ) ) {
            $order->update_meta_data( $meta_key, $value );
        }
    }

    private function get_order_communication_choice_summary( $order ): string {
        $choices = $order && method_exists( $order, 'get_meta' )
            ? $order->get_meta( '_codela_comm_choices', true )
            : [];
        if ( ! is_array( $choices ) || empty( $choices ) ) {
            return '';
        }

        $registry = function_exists( 'codela_consent_center_scopes' )
            ? codela_consent_center_scopes()
            : [];
        $summary = [];
        foreach ( $choices as $scope => $status ) {
            $scope   = sanitize_key( (string) $scope );
            $label   = sanitize_text_field( (string) ( $registry[ $scope ]['label'] ?? $scope ) );
            $status  = 'yes' === strtolower( (string) $status ) ? 'yes' : 'no';
            $summary[] = $label . ': ' . $status;
        }
        return implode( '; ', $summary );
    }

    protected function panel_keys(): array {
        return [ 'ms_enabled', 'ob_enabled', 'ms_required', 'ob_required', 'checkbox_label', 'privacy_page_url', 'mesafeli_satis', 'on_bilgilendirme', 'ms_accept_label', 'ob_accept_label', 'comm_enabled', 'comm_label_title', 'comm_sms', 'comm_email', 'comm_whatsapp', 'comm_sms_label', 'comm_wa_label', 'comm_consent_template', 'pdf_email_ids' ];
    }

    public function panel_change( array $answers ): string {
        $values = array_intersect_key( $answers, array_flip( $this->panel_keys() ) ) + $this->get_settings();
        return $this->store_terms( wp_slash( $values ), true );
    }

    public function change_sync( array $answers ): bool {
        if ( ! current_user_can( 'manage_options' ) ) { return false; }
        $keys = \Codela\Includes\StoreAppTechnical::FIELDS['kvkk'];
        $keys[] = 'consent_sync_api_key';
        if ( array_diff( array_keys( $answers ), $keys ) ) { return false; }
        return '' === $this->store_terms( wp_slash( $answers + $this->get_settings() ), true, $keys );
    }

    private function store_terms( array $posted, bool $panel, array $sync = [] ): string {
        $current = $this->get_settings();

        $consent_sync_endpoint = esc_url_raw( wp_unslash( $posted['consent_sync_endpoint'] ?? ( $current['consent_sync_endpoint'] ?? '' ) ) );
        if ( '' !== $consent_sync_endpoint && 'https' !== strtolower( (string) wp_parse_url( $consent_sync_endpoint, PHP_URL_SCHEME ) ) ) {
            return 'endpoint';
        }

        $allowed_pdf_email_ids = [
            'customer_processing_order',
            'customer_on_hold_order',
            'customer_completed_order',
            'customer_invoice',
        ];
        $posted_pdf_email_ids = isset( $posted['pdf_email_ids'] ) && is_array( $posted['pdf_email_ids'] )
            ? array_map( 'sanitize_key', wp_unslash( $posted['pdf_email_ids'] ) )
            : [];
        $posted_pdf_email_ids = array_values( array_intersect( $allowed_pdf_email_ids, $posted_pdf_email_ids ) );
        $ms_required = codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['ms_required'] ?? '' ) ) );
        $ob_required = codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['ob_required'] ?? '' ) ) );

        $new = [
            'enabled'          => 1,
            // Kept as a compatibility summary for integrations that still read
            // the former shared switch. Checkout uses the per-document flags.
            'required'         => ( $ms_required || $ob_required ) ? 1 : 0,
            'ms_required'      => $ms_required,
            'ob_required'      => $ob_required,
            'checkbox_label'   => wp_kses_post( wp_unslash( $posted['checkbox_label'] ?? '' ) ),
            'ms_enabled'       => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['ms_enabled'] ?? '' ) ) ),
            'ob_enabled'       => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['ob_enabled'] ?? '' ) ) ),
            'ms_accept_label'  => wp_kses_post( wp_unslash( $posted['ms_accept_label'] ?? ( $current['ms_accept_label'] ?? '' ) ) ),
            'ob_accept_label'  => wp_kses_post( wp_unslash( $posted['ob_accept_label'] ?? ( $current['ob_accept_label'] ?? '' ) ) ),
            'privacy_page_url' => esc_url_raw( wp_unslash( $posted['privacy_page_url'] ?? '' ) ),
            'mesafeli_satis'   => wp_kses_post( wp_unslash( $posted['mesafeli_satis'] ?? '' ) ),
            'on_bilgilendirme' => wp_kses_post( wp_unslash( $posted['on_bilgilendirme'] ?? '' ) ),
            'text_version'     => (int) ( $current['text_version'] ?? 1 ),
            'seller_legal_name' => sanitize_text_field( wp_unslash( $posted['seller_legal_name'] ?? '' ) ),
            'seller_address'    => sanitize_textarea_field( wp_unslash( $posted['seller_address'] ?? '' ) ),
            'seller_phone'      => sanitize_text_field( wp_unslash( $posted['seller_phone'] ?? '' ) ),
            'seller_email'      => sanitize_email( wp_unslash( $posted['seller_email'] ?? '' ) ),
            'seller_tax_office' => sanitize_text_field( wp_unslash( $posted['seller_tax_office'] ?? '' ) ),
            'seller_tax_number' => sanitize_text_field( wp_unslash( $posted['seller_tax_number'] ?? '' ) ),
            'seller_mersis_number' => sanitize_text_field( wp_unslash( $posted['seller_mersis_number'] ?? '' ) ),
            // Buyer mappings save immediately inside their popup. Preserve them
            // when the rest of this page is submitted.
            'buyer_field_mappings' => $this->load_buyer_data_resolver_class()
                ? BuyerDataResolver::sanitize_mappings( $current['buyer_field_mappings'] ?? [] )
                : [],
            'pdf_email_enabled' => ! empty( $posted_pdf_email_ids ) ? 1 : 0,
            'pdf_email_ids'     => $posted_pdf_email_ids,
            'comm_enabled'     => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['comm_enabled'] ?? '' ) ) ),
            'comm_label_title' => sanitize_text_field( wp_unslash( $posted['comm_label_title'] ?? ( $current['comm_label_title'] ?? '' ) ) ),
            'comm_sms'         => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['comm_sms'] ?? '' ) ) ),
            'comm_email'       => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['comm_email'] ?? '' ) ) ),
            'comm_whatsapp'    => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['comm_whatsapp'] ?? '' ) ) ),
            'comm_sms_label'   => wp_kses_post( wp_unslash( $posted['comm_sms_label'] ?? ( $current['comm_sms_label'] ?? '' ) ) ),
            'comm_email_label' => $this->default_email_consent_label(),
            'comm_wa_label'    => wp_kses_post( wp_unslash( $posted['comm_wa_label'] ?? ( $current['comm_wa_label'] ?? '' ) ) ),
            'comm_consent_template' => sanitize_textarea_field( wp_unslash( $posted['comm_consent_template'] ?? ( $current['comm_consent_template'] ?? '' ) ) ),

            'consent_sync_enabled'      => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['consent_sync_enabled'] ?? '' ) ) ),
            'consent_sync_auto_sync'    => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['consent_sync_auto_sync'] ?? '' ) ) ),
            'consent_sync_strict_gate'  => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['consent_sync_strict_gate'] ?? '' ) ) ),
            'consent_sync_provider'     => 'custom_webhook',
            'consent_sync_endpoint'     => $consent_sync_endpoint,
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Secret normalized/validated in prepare_consent_sync_secret_for_save().
            'consent_sync_api_key'      => $panel && ! $sync ? '' : $this->prepare_consent_sync_secret_for_save( wp_unslash( (string) ( $posted['consent_sync_api_key'] ?? '' ) ), $current ),
            'consent_sync_brand_code'   => sanitize_text_field( wp_unslash( $posted['consent_sync_brand_code'] ?? ( $current['consent_sync_brand_code'] ?? '' ) ) ),
        ];

        if ( $panel ) {
            // Keep private provider keys in their original encrypted form, and seller details at their source.
            $stored = codela_b64_unserialize( get_option( 'codela_kvkk_settings', null ) );
            $new = array_intersect_key( $new, array_flip( $sync ?: array_merge( $this->panel_keys(), [ 'required', 'pdf_email_enabled', 'text_version' ] ) ) ) + (array) $stored + $current;
            if ( ! $sync && empty( $stored['consent_sync_api_key'] ) ) { $new['consent_sync_api_key'] = ''; }
        }
        $missing_legal_text = ! empty( $new['ms_enabled'] )
            && ! empty( $new['ob_enabled'] )
            && trim( wp_strip_all_tags( $new['checkbox_label'] ) ) === '';
        if ( ! empty( $new['ms_enabled'] ) ) {
            $missing_legal_text = $missing_legal_text
                || trim( wp_strip_all_tags( $new['ms_accept_label'] ) ) === ''
                || trim( wp_strip_all_tags( $new['mesafeli_satis'] ) ) === '';
        }
        if ( ! empty( $new['ob_enabled'] ) ) {
            $missing_legal_text = $missing_legal_text
                || trim( wp_strip_all_tags( $new['ob_accept_label'] ) ) === ''
                || trim( wp_strip_all_tags( $new['on_bilgilendirme'] ) ) === '';
        }
        if ( $missing_legal_text ) {
            return 'missing_legal_text';
        }

        if ( ! empty( $new['comm_enabled'] ) ) {
            $missing_comm_label = trim( $new['comm_label_title'] ) === ''
                || trim( $new['comm_consent_template'] ) === ''
                || false === strpos( $new['comm_consent_template'], '{{shop_name}}' )
                || false === strpos( $new['comm_consent_template'], '{{purpose}}' )
                || false === strpos( $new['comm_consent_template'], '{{channels}}' );
            if ( $missing_comm_label ) {
                return 'missing_comm_label';
            }
        }

        $old_hash = $this->settings_version_hash( $current );
        $new_hash = $this->settings_version_hash( $new );
        if ( $old_hash !== $new_hash ) $new['text_version'] = max( 1, $new['text_version'] + 1 );

        $ok = $this->save_settings( $new );
        if ( ! $ok ) {
            $verify = get_option( 'codela_kvkk_settings', null );
            $verify = codela_b64_unserialize( $verify );
            if ( ! ( is_array( $verify ) && $verify === $new ) ) {
                return '1';
            }
        }

        return '';
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $error = $this->store_terms( $_POST, false );
        if ( $error ) { $this->redirect_back( 'codela-kvkk', [ 'updated' => '0', 'error' => $error ] ); }
        $this->redirect_back( 'codela-kvkk', [ 'updated' => '1' ] );
    }

    // â”€â”€ Checkout â€” Two separate agreement scroll boxes + consent checkbox â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function render_checkout_blocks() {
        $s = $this->get_settings();

        if ( empty( $s['enabled'] ) ) return;

        $ctx = $this->get_checkout_context();
        $ms  = trim( (string)($s['mesafeli_satis']   ?? '') );
        $ob  = trim( (string)($s['on_bilgilendirme'] ?? '') );
        $ms_enabled = ! empty( $s['ms_enabled'] );
        $ob_enabled = ! empty( $s['ob_enabled'] );

        // Show if at least one text exists
        $has_ms = $ms_enabled && $ms !== '';
        $has_ob = $ob_enabled && $ob !== '';

        if ( ! $has_ms && ! $has_ob ) {
            // If no agreement text is active, still allow the optional communication consent to render.
            $this->render_consent_checkbox( $s, $ctx );
            return;
        }

        $box_style    = 'border:1px solid #d1d5db;border-radius:8px;overflow:hidden;margin-bottom:10px;background:#fff;';
        $label_style  = 'padding:8px 14px;background:#f9fafb;border-bottom:1px solid #e5e7eb;font-size:12px;font-weight:600;color:#374151;cursor:pointer;';
        $scroll_style = 'height:180px;max-height:180px;overflow-y:auto;padding:12px 14px;font-size:12px;line-height:1.65;color:#374151;background:#fff;box-sizing:border-box;';

        echo '<div class="codela-kvkk-wrap" style="margin:16px 0 8px;">';

        // Distance Sales Agreement
        if ( $has_ms ) {
            $ms_label = __( 'Distance Sales Agreement', 'codela-commerce-toolkit' );
            echo '<details class="codela-contract-box" style="' . esc_attr( $box_style ) . '">';
            echo '<summary class="codela-contract-label" style="' . esc_attr( $label_style ) . '">' . esc_html( $ms_label ) . '</summary>';
            echo '<div class="codela-contract-scroll" style="' . esc_attr( $scroll_style ) . '">';
            echo wp_kses_post( wpautop( $this->replace_tokens( $ms, $ctx ) ) );
            echo '</div>';
            echo '</details>';
        }

        // Preliminary Information Form
        if ( $has_ob ) {
            $ob_label = __( 'Pre-Information Form', 'codela-commerce-toolkit' );
            echo '<details class="codela-contract-box" style="' . esc_attr( $box_style ) . '">';
            echo '<summary class="codela-contract-label" style="' . esc_attr( $label_style ) . '">' . esc_html( $ob_label ) . '</summary>';
            echo '<div class="codela-contract-scroll" style="' . esc_attr( $scroll_style ) . '">';
            echo wp_kses_post( wpautop( $this->replace_tokens( $ob, $ctx ) ) );
            echo '</div>';
            echo '</details>';
        }

        echo '</div>'; // .codela-kvkk-wrap

        // Checkbox (outside wrap, let WC render in its own structure)
        $this->render_consent_checkbox( $s, $ctx );
    }

    private function blocks_agreement_label( string $type ): string {
        if ( 'ms' === $type ) {
            return __( 'Distance Sales Agreement', 'codela-commerce-toolkit' );
        }

        return __( 'Pre-Information Form', 'codela-commerce-toolkit' );
    }

    private function checkout_agreement_label( string $label, bool $required ): string {
        $label = trim( $label );
        foreach ( array_unique( [ 'required', 'optional', __( 'required', 'codela-commerce-toolkit' ), __( 'optional', 'codela-commerce-toolkit' ) ] ) as $status ) {
            $label = (string) preg_replace( '/\s*\(' . preg_quote( (string) $status, '/' ) . '\)\s*$/iu', '', $label );
        }

        $status = $required
            ? __( 'required', 'codela-commerce-toolkit' )
            : __( 'optional', 'codela-commerce-toolkit' );

        return rtrim( $label ) . ' (' . $status . ')';
    }

    private function get_blocks_agreement_documents_html( array $s, array $ctx ): string {
        $ms         = trim( (string) ( $s['mesafeli_satis'] ?? '' ) );
        $ob         = trim( (string) ( $s['on_bilgilendirme'] ?? '' ) );
        $has_ms     = ! empty( $s['ms_enabled'] ) && '' !== $ms;
        $has_ob     = ! empty( $s['ob_enabled'] ) && '' !== $ob;

        if ( ! $has_ms && ! $has_ob ) {
            return '';
        }

        $html = '<div id="codela-kvkk-blocks-documents" class="codela-kvkk-wrap codela-kvkk-wrap--blocks">';

        if ( $has_ms ) {
            $html .= '<div class="codela-contract-box">';
            $html .= '<div class="codela-contract-label">' . esc_html( $this->blocks_agreement_label( 'ms' ) ) . '</div>';
            $html .= '<div class="codela-contract-scroll">';
            $html .= wp_kses_post( wpautop( $this->replace_tokens( $ms, $ctx ) ) );
            $html .= '</div></div>';
        }

        if ( $has_ob ) {
            $html .= '<div class="codela-contract-box">';
            $html .= '<div class="codela-contract-label">' . esc_html( $this->blocks_agreement_label( 'ob' ) ) . '</div>';
            $html .= '<div class="codela-contract-scroll">';
            $html .= wp_kses_post( wpautop( $this->replace_tokens( $ob, $ctx ) ) );
            $html .= '</div></div>';
        }

        $html .= '</div>';

        return $html;
    }

    public function blocks_localize_data(): array {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) {
            return [ 'enabled' => false, 'contracts' => [] ];
        }

        $ctx       = $this->get_checkout_context();
        $ms        = trim( (string) ( $s['mesafeli_satis'] ?? '' ) );
        $ob        = trim( (string) ( $s['on_bilgilendirme'] ?? '' ) );
        $contracts = [];

        if ( ! empty( $s['ms_enabled'] ) && '' !== $ms ) {
            $contracts[] = [
                'fieldKey' => 'ms_accept',
                'title'    => $this->blocks_agreement_label( 'ms' ),
                'html'     => wp_kses_post( wpautop( $this->replace_tokens( $ms, $ctx ) ) ),
                'required' => ! empty( $s['ms_required'] ),
            ];
        }
        if ( ! empty( $s['ob_enabled'] ) && '' !== $ob ) {
            $contracts[] = [
                'fieldKey' => 'ob_accept',
                'title'    => $this->blocks_agreement_label( 'ob' ),
                'html'     => wp_kses_post( wpautop( $this->replace_tokens( $ob, $ctx ) ) ),
                'required' => ! empty( $s['ob_required'] ),
            ];
        }
        $buyer_resolver = $this->buyer_data_resolver( $s );
        $preview_rules  = $buyer_resolver && method_exists( $buyer_resolver, 'preview_source_rules' )
            ? $buyer_resolver->preview_source_rules()
            : [ 'tokens' => [], 'semantic_keys' => [] ];

        return [
            'enabled'   => true,
            'contracts' => $contracts,
            'preview'   => [
                'endpoint' => admin_url( 'admin-ajax.php' ),
                'action'   => 'codela_kvkk_checkout_preview',
                'nonce'    => wp_create_nonce( 'codela_kvkk_checkout_preview' ),
                'allowedSourceTokens' => array_values( (array) ( $preview_rules['tokens'] ?? [] ) ),
                'allowedSemanticKeys' => array_values( (array) ( $preview_rules['semantic_keys'] ?? [] ) ),
            ],
            'i18n'      => [
                'show'           => __( 'Show agreement', 'codela-commerce-toolkit' ),
                'hide'           => __( 'Hide', 'codela-commerce-toolkit' ),
                'accept'         => __( 'I have read and accept', 'codela-commerce-toolkit' ),
                'cancel'         => __( 'Cancel', 'codela-commerce-toolkit' ),
                'close'          => __( 'Close', 'codela-commerce-toolkit' ),
                'preparing'      => __( 'Preparing agreement…', 'codela-commerce-toolkit' ),
                'retry'          => __( 'Try again', 'codela-commerce-toolkit' ),
                'previewPending' => __( 'The agreement is being updated.', 'codela-commerce-toolkit' ),
                'previewError'   => __( 'The agreement could not be updated. Try again.', 'codela-commerce-toolkit' ),
            ],
        ];
    }

    public function register_blocks_integration( $registry = null ) {
        if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' ) ) return;
        if ( ! interface_exists( '\\Automattic\\WooCommerce\\Blocks\\Integrations\\IntegrationInterface' ) ) return;

        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;

        // Only register if at least one agreement is enabled and has text. Check
        // the settings directly — do NOT build the HTML here (that calls
        // get_checkout_context() → the cart, which is illegal this early on init).
        $ms_on = ! empty( $s['ms_enabled'] ) && '' !== trim( (string) ( $s['mesafeli_satis'] ?? '' ) );
        $ob_on = ! empty( $s['ob_enabled'] ) && '' !== trim( (string) ( $s['on_bilgilendirme'] ?? '' ) );
        if ( ! $ms_on && ! $ob_on ) return;

        require_once __DIR__ . '/class-blocks-integration.php';
        $registry->register( new BlocksIntegration( $this ) );
    }

    /**
     * Load checkout styles before the first paint.
     *
     * Blocks normally enqueue their integration stylesheet while registering the
     * checkout integration. That can happen after the page head has already been
     * prepared, briefly exposing WooCommerce's native checkbox design. Preloading
     * the same handle here keeps the initial and hydrated designs identical.
     */
    public function enqueue_classic_assets() {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) return;
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;
        if ( empty( $s['ms_enabled'] ) && empty( $s['ob_enabled'] ) ) return;

        $base = plugin_dir_url( __FILE__ );
        if ( $this->is_block_checkout() ) {
            $blocks_css = __DIR__ . '/assets/kvkk-blocks.css';
            if ( file_exists( $blocks_css ) ) {
                wp_enqueue_style( 'codela-kvkk-blocks', $base . 'assets/kvkk-blocks.css', [], (string) filemtime( $blocks_css ) );
            }
            return;
        }

        $css  = __DIR__ . '/assets/kvkk-classic.css';
        $js   = __DIR__ . '/assets/kvkk-classic.js';
        if ( file_exists( $css ) ) {
            wp_enqueue_style( 'codela-kvkk-classic', $base . 'assets/kvkk-classic.css', [], (string) filemtime( $css ) );
        }
        if ( file_exists( $js ) ) {
            wp_enqueue_script( 'codela-kvkk-classic', $base . 'assets/kvkk-classic.js', [ 'jquery' ], (string) filemtime( $js ), true );
        }
    }

    private function is_block_checkout() : bool {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) return false;
        return $this->checkout_page_uses_blocks();
    }

    private function checkout_page_uses_blocks() : bool {
        if ( ! function_exists( 'has_block' ) ) return false;
        $pid  = (int) get_option( 'woocommerce_checkout_page_id' );
        $post = $pid > 0 ? get_post( $pid ) : null;
        return $post && ( has_block( 'woocommerce/checkout', $post ) || has_block( 'woocommerce/checkout-fields-block', $post ) );
    }

    private function render_consent_checkbox( $s, $ctx ) {
        $privacy = $this->checkout_privacy_url( (array) $s );
        $ctx['privacy_url'] = $privacy;

        $ms_checked_val      = '';
        $ob_checked_val      = '';
        $comm_checked_values = [];
        $ms_enabled          = ! empty( $s['ms_enabled'] );
        $ob_enabled          = ! empty( $s['ob_enabled'] );
        $ms_required         = ! empty( $s['ms_required'] );
        $ob_required         = ! empty( $s['ob_required'] );
        $ms_required_attr    = $ms_required ? ' required' : '';
        $ob_required_attr    = $ob_required ? ' required' : '';
        $comm_bundle         = $this->get_checkout_communication_bundle();
        $comm_enabled        = ! empty( $s['comm_enabled'] ) && ! empty( $comm_bundle['pairs'] );
        if ( function_exists('WC') && WC()->checkout && method_exists( WC()->checkout, 'get_value' ) ) {
            $ms_checked_val = WC()->checkout->get_value( 'codela_ms_accept' );
            $ob_checked_val = WC()->checkout->get_value( 'codela_ob_accept' );
            foreach ( array_keys( (array) ( $comm_bundle['purposes'] ?? [] ) ) as $scope ) {
                $scope = sanitize_key( (string) $scope );
                $comm_checked_values[ $scope ] = WC()->checkout->get_value( 'codela_comm_optional_' . $scope );
            }
        }

        $ms_label = trim( (string) ( $s['ms_accept_label'] ?? '' ) );
        if ( $ms_label === '' ) {
            $ms_label = __( 'I have read and accept the Distance Sales Agreement.', 'codela-commerce-toolkit' );
        }
        $ob_label = trim( (string) ( $s['ob_accept_label'] ?? '' ) );
        if ( $ob_label === '' ) {
            $ob_label = __( 'I have read and accept the Pre-Information Form.', 'codela-commerce-toolkit' );
        }
        $ms_label = $this->checkout_agreement_label( $ms_label, $ms_required );
        $ob_label = $this->checkout_agreement_label( $ob_label, $ob_required );

        if ( $ms_enabled || $ob_enabled ) {
            echo '<div class="codela-legal-consents" style="margin:10px 0 0 0;">';

            if ( $ms_enabled ) {
                echo '<div class="form-row codela-ms-accept-row' . ( $ms_required ? ' validate-required' : '' ) . '" id="codela_ms_accept_field">';
                echo '<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">';
                echo '<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" type="checkbox"'
                    . ' name="codela_ms_accept" id="codela_ms_accept" value="1"'
                    . ( $ms_checked_val ? ' checked="checked"' : '' ) . esc_attr( $ms_required_attr ) . '>';
                echo '<span>' . wp_kses_post( $this->replace_tokens( $ms_label, $ctx ) ) . '</span>';
                echo '</label>';
                echo '</div>';
            }

            if ( $ob_enabled ) {
                echo '<div class="form-row codela-ob-accept-row' . ( $ob_required ? ' validate-required' : '' ) . '" id="codela_ob_accept_field">';
                echo '<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">';
                echo '<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" type="checkbox"'
                    . ' name="codela_ob_accept" id="codela_ob_accept" value="1"'
                    . ( $ob_checked_val ? ' checked="checked"' : '' ) . esc_attr( $ob_required_attr ) . '>';
                echo '<span>' . wp_kses_post( $this->replace_tokens( $ob_label, $ctx ) ) . '</span>';
                echo '</label>';
                echo '</div>';
            }

            echo '</div>';
        }

        // Each optional purpose has its own unchecked choice. One purpose-level
        // choice covers only the active channels explicitly named in its label.
        if ( $comm_enabled ) {
            echo '<div class="codela-comm-consents" style="margin:10px 0 0 0; padding:10px 12px; border:1px solid #e5e7eb; border-radius:8px; background:#fafafa;">';
            $title = trim( (string) ( $s['comm_label_title'] ?? '' ) );
            if ( $title ) {
                echo '<div style="font-size:12px;font-weight:600;margin:0 0 8px 0;color:#374151;">' . esc_html( $title ) . '</div>';
            }

            foreach ( array_keys( (array) $comm_bundle['purposes'] ) as $scope ) {
                $scope = sanitize_key( (string) $scope );
                woocommerce_form_field( 'codela_comm_optional_' . $scope, [
                    'type'  => 'checkbox',
                    'label' => esc_html( $this->checkout_communication_label( $comm_bundle, $scope ) ),
                ], $comm_checked_values[ $scope ] ?? '' );
            }

            echo '<p style="margin:6px 0 0;color:#6b7280;font-size:12px;line-height:1.45;">' . esc_html( $this->checkout_communication_note() ) . '</p>';
            if ( '' !== $privacy ) {
                echo '<p style="margin:4px 0 0;color:#6b7280;font-size:12px;line-height:1.45;">'
                    . wp_kses_post(
                        sprintf(
                            /* translators: %s: privacy notice URL. */
                            __( 'For details about how your contact information is processed, see the <a href="%s" target="_blank" rel="noopener noreferrer">Privacy Notice</a>.', 'codela-commerce-toolkit' ),
                            esc_url( $privacy )
                        )
                    )
                    . '</p>';
            }
            echo '</div>';
        }
    }

    public function validate_checkout_checkbox() {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;
        if ( ! empty( $s['ms_enabled'] ) && ! empty( $s['ms_required'] ) && '' === sanitize_text_field( wp_unslash( $_POST['codela_ms_accept'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
            wc_add_notice( __( 'You must approve the Distance Sales Agreement to complete the order.', 'codela-commerce-toolkit' ), 'error' );
        }
        if ( ! empty( $s['ob_enabled'] ) && ! empty( $s['ob_required'] ) && '' === sanitize_text_field( wp_unslash( $_POST['codela_ob_accept'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
            wc_add_notice( __( 'You must approve the Pre-Information Form to complete the order.', 'codela-commerce-toolkit' ), 'error' );
        }
    }

    public function save_order_consent( $order_id, $data ) {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;

        $ms_enabled   = ! empty( $s['ms_enabled'] );
        $ob_enabled   = ! empty( $s['ob_enabled'] );
        $has_legal    = $ms_enabled || $ob_enabled;
        $comm_bundle  = $this->get_checkout_communication_bundle();
        $has_optional = ! empty( $s['comm_enabled'] ) && ! empty( $comm_bundle['pairs'] );
        if ( ! $has_legal && ! $has_optional ) {
            return;
        }
        $ms_checked = $ms_enabled && '' !== sanitize_text_field( wp_unslash( $_POST['codela_ms_accept'] ?? '' ) ) ? 'yes' : ( $ms_enabled ? 'no' : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
        $ob_checked = $ob_enabled && '' !== sanitize_text_field( wp_unslash( $_POST['codela_ob_accept'] ?? '' ) ) ? 'yes' : ( $ob_enabled ? 'no' : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
        $checked    = $has_legal && ( ( ! $ms_enabled || $ms_checked === 'yes' ) && ( ! $ob_enabled || $ob_checked === 'yes' ) ) ? 'yes' : ( $has_legal ? 'no' : '' );
        $version         = (int)($s['text_version'] ?? 1);
        $order           = function_exists('wc_get_order') ? wc_get_order( $order_id ) : null;
        if ( ! $order || ! method_exists( $order, 'update_meta_data' ) ) {
            return;
        }
        $accepted_at     = current_time( 'mysql' );
        $comm_choices    = [];
        $granted_choices = [];

        $legal_meta = [
            '_codela_kvkk_consent'      => $checked,
            '_codela_ms_accept'         => $ms_checked,
            '_codela_ob_accept'         => $ob_checked,
            '_codela_ms_accepted_at'    => $ms_checked === 'yes' ? $accepted_at : '',
            '_codela_ob_accepted_at'    => $ob_checked === 'yes' ? $accepted_at : '',
            '_codela_kvkk_text_version' => $version,
            '_codela_kvkk_accepted_at'  => $checked === 'yes' ? $accepted_at : '',
            '_codela_kvkk_ip'           => $this->get_request_ip(),
            '_codela_kvkk_user_agent'   => $this->get_request_user_agent(),
            '_codela_kvkk_evidence_status' => $has_legal ? ( $checked === 'yes' ? 'accepted' : 'rejected' ) : 'unknown',
            '_codela_ms_evidence_status'   => $ms_enabled ? ( $ms_checked === 'yes' ? 'accepted' : 'rejected' ) : '',
            '_codela_ob_evidence_status'   => $ob_enabled ? ( $ob_checked === 'yes' ? 'accepted' : 'rejected' ) : '',
            '_codela_kvkk_consent_source'  => 'checkout_classic',
        ];
        $meta = $legal_meta;

        if ( $has_optional ) {
            // A checked legacy combined field grants each currently displayed
            // purpose. An absent/unchecked field never revokes an older grant.
            $legacy_raw    = sanitize_text_field( wp_unslash( $_POST['codela_comm_optional'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
            $legacy_status = '' !== $legacy_raw ? 'yes' : 'no';
            $comm_choices  = [];
            foreach ( array_keys( (array) $comm_bundle['purposes'] ) as $scope ) {
                $scope = sanitize_key( (string) $scope );
                $field = 'codela_comm_optional_' . $scope;
                $raw   = isset( $_POST[ $field ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
                    ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
                    : ( 'yes' === $legacy_status ? '1' : '' );
                $comm_choices[ $scope ] = '' !== $raw ? 'yes' : 'no';
            }
            $this->add_checkout_communication_meta( $meta, $comm_bundle, $comm_choices, $this->checkout_privacy_url( $s ) );
        }

        foreach ( $meta as $meta_key => $value ) {
            if ( array_key_exists( $meta_key, $legal_meta ) ) {
                $this->update_order_meta_once( $order, (int) $order_id, $meta_key, $value );
            } else {
                $order->update_meta_data( $meta_key, $value );
            }
        }

        if ( $order ) {
            // The immutable document body is captured later, after every
            // checkout extension has finished writing order and item metadata.
            $order->save();
            if ( $has_optional ) {
                $granted_choices = array_filter(
                    $comm_choices,
                    static function( $status ): bool {
                        return 'yes' === $status;
                    }
                );
            }
            if ( ! empty( $granted_choices ) ) {
                $this->queue_consent_sync_communication_preferences(
                    $order,
                    [],
                    'checkout_classic',
                    $granted_choices
                );
            }
        }

        if ( $has_legal && function_exists( 'codela_log' ) ) {
            codela_log( 'kvkk', $checked === 'yes' ? 'consent_yes' : 'consent_no', $order_id, [
                'consent'    => $checked,
                'distance_sales_agreement' => $ms_checked,
                'pre_information_form' => $ob_checked,
                'version'    => $version,
                'user_id'    => get_current_user_id(),
            ] );
        }

        $this->debug_log( 'consent_saved', [ 'order_id' => $order_id, 'consent' => $checked ] );
    }

    // â”€â”€ Admin Order Meta Box (Modern ArayÃ¼z) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function add_order_meta_box() {
        \Codela\Includes\AdminOrderPanel::register_section(
            'kvkk',
            static fn(): string => __( 'My Agreement Documents', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
            90,
            [ $this, 'render_order_meta_box' ]
        );
    }

    public function render_order_meta_box( $post_or_order ) {
        $order_id = $post_or_order instanceof \WP_Post
            ? $post_or_order->ID
            : ( method_exists( $post_or_order, 'get_id' ) ? $post_or_order->get_id() : (int)($post_or_order->ID ?? 0) );

        $order = $post_or_order instanceof \WC_Order
            ? $post_or_order
            : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null );
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $records = [];
        foreach ( array_keys( $this->contract_documents() ) as $document ) {
            $record = $this->resolve_document_record( $order, $document );
            if ( is_wp_error( $record ) ) {
                continue;
            }
            if ( 'missing' !== $record['availability'] || 'unknown' !== $record['evidence'] ) {
                $records[ $document ] = $record;
            }
        }
        if ( empty( $records ) ) {
            return;
        }

        $docs = array_filter(
            $records,
            static function( array $record ): bool {
                return 'missing' !== $record['availability'];
            }
        );
        $states     = array_values( array_unique( array_column( $records, 'evidence' ) ) );
        $status_key = 1 === count( $states ) ? $states[0] : 'partial';
        if ( ! in_array( $status_key, [ 'accepted', 'rejected', 'unknown', 'partial' ], true ) ) {
            $status_key = 'unknown';
        }
        $is_yes      = 'accepted' === $status_key;
        $is_rejected = 'rejected' === $status_key;
        $has_imported_archive = count(
            array_filter(
                $docs,
                static function( array $record ): bool {
                    return 'legacy_contract_adapter' === sanitize_key( (string) ( $record['source'] ?? '' ) );
                }
            )
        ) > 0;
        $status_labels = [
            'accepted' => __( 'Approved', 'codela-commerce-toolkit' ),
            'rejected' => __( 'Rejected', 'codela-commerce-toolkit' ),
            'unknown'  => $has_imported_archive
                ? __( 'Imported archive — acceptance evidence unavailable', 'codela-commerce-toolkit' )
                : __( 'Acceptance evidence unavailable', 'codela-commerce-toolkit' ),
            'partial'  => __( 'Mixed document status', 'codela-commerce-toolkit' ),
        ];
        $status_colors = [
            'accepted' => [ '#f0fdf4', '#bbf7d0', '#166534' ],
            'rejected' => [ '#fef2f2', '#fecaca', '#991b1b' ],
            'unknown'  => [ '#f0f7ff', '#cfe3ff', '#245b91' ],
            'partial'  => [ '#eff6ff', '#bfdbfe', '#1e40af' ],
        ];
        $status_label = $status_labels[ $status_key ];
        $colors       = $status_colors[ $status_key ];
        $needs_attention = count(
            array_filter(
                $records,
                static function( array $record ): bool {
                    return in_array( $record['availability'], [ 'missing', 'integrity_failed' ], true )
                        || 'rejected' === $record['evidence'];
                }
            )
        ) > 0;
        $buyer_data_needs_review = 'needs_review' === sanitize_key(
            $this->get_order_meta_value( $order, '_codela_kvkk_buyer_data_status' )
        );
        $needs_attention = $needs_attention || $buyer_data_needs_review;
        $summary = sprintf( '%1$s • %2$d PDF', $status_label, count( $docs ) );

        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-4c07810d74', codela_capture_output( function() use ( $colors ) { ?>/* Modern KVKK UI Scoped CSS */
            .cdl-kvkk-widget { display: flex; flex-direction: column; gap: 10px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
            .cdl-kvkk-status { display: flex; align-items: center; padding: 11px 12px; border-radius: 9px; background: <?php echo esc_attr( $colors[0] ); ?>; border: 1px solid <?php echo esc_attr( $colors[1] ); ?>; }
            .cdl-kvkk-status-left { display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 700; color: <?php echo esc_attr( $colors[2] ); ?>; }
            .cdl-kvkk-status-left svg { width: 20px; height: 20px; }
            .cdl-kvkk-docs { display: flex; flex-direction: column; gap: 8px; }
            .cdl-kvkk-doc-btn { display: flex; align-items: center; justify-content: space-between; padding: 10px 12px; background: rgba(255,255,255,0.6); border: 1px solid rgba(0,0,0,0.06); border-radius: 8px; text-decoration: none !important; color: #475569 !important; font-size: 12.5px; font-weight: 600; transition: all 0.2s ease; box-shadow: inset 0 1px 0 rgba(255,255,255,0.8), 0 1px 2px rgba(0,0,0,0.02); }
            .cdl-kvkk-doc-btn:hover { background: rgba(255,255,255,0.9); border-color: rgba(0,0,0,0.1); transform: translateY(-1px); box-shadow: inset 0 1px 0 rgba(255,255,255,0.8), 0 2px 4px rgba(0,0,0,0.04); }
            .cdl-kvkk-doc-btn:active { transform: translateY(0); }
            .cdl-kvkk-doc-btn-left { display: flex; align-items: center; gap: 10px; }
            .cdl-kvkk-doc-btn svg { width: 16px; height: 16px; stroke: #0866fe; }
            .cdl-kvkk-doc-btn-icon { background: rgba(8,102,254,0.1); width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; border-radius: 6px; }
            .cdl-kvkk-doc-name { display: flex; flex-direction: column; gap: 2px; }
            .cdl-kvkk-doc-state { font-size: 10px; font-weight: 600; color: #64748b; }
            .cdl-kvkk-doc-action { display: inline-flex; align-items: center; gap: 5px; color: #0866fe; font-size: 11.5px; font-weight: 700; }
            .cdl-kvkk-doc-action svg { width: 13px; height: 13px; stroke: currentColor; }
            .cdl-kvkk-buyer-warning { margin: 0 !important; }<?php } )  ); ?>

        <div class="cdl-kvkk-widget" data-card-summary="<?php echo esc_attr( $summary ); ?>" data-needs-attention="<?php echo esc_attr( $needs_attention ? '1' : '0' ); ?>">
            <div class="cdl-kvkk-status">
                <div class="cdl-kvkk-status-left">
                    <?php if ( $is_yes ) : ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                        <?php echo esc_html( $status_label ); ?>
                    <?php elseif ( $is_rejected ) : ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                        <?php echo esc_html( $status_label ); ?>
                    <?php else : ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8v13H3V8"></path><path d="M1 3h22v5H1z"></path><path d="M10 12h4"></path></svg>
                        <?php echo esc_html( $status_label ); ?>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ( $buyer_data_needs_review ) : ?>
                <div class="notice notice-warning inline cdl-kvkk-buyer-warning">
                    <p><?php esc_html_e( 'Buyer data needs review. No conflicting value was selected or guessed in the archived document.', 'codela-commerce-toolkit' ); ?></p>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $docs ) ) : ?>
            <div class="cdl-kvkk-docs">
                <?php
                foreach ( $docs as $doc => $record ) :
                    $url = wp_nonce_url( admin_url( 'admin-post.php?action=codela_kvkk_pdf&order_id=' . $order_id . '&doc=' . $doc ), 'codela_kvkk_pdf_' . $order_id );
                    $evidence_labels = [
                        'accepted' => __( 'Accepted at checkout', 'codela-commerce-toolkit' ),
                        'rejected' => __( 'Rejected at checkout', 'codela-commerce-toolkit' ),
                        'unknown'  => 'legacy_contract_adapter' === sanitize_key( (string) ( $record['source'] ?? '' ) )
                            ? __( 'Imported archive — acceptance evidence unavailable', 'codela-commerce-toolkit' )
                            : __( 'Acceptance evidence unavailable', 'codela-commerce-toolkit' ),
                    ];
                ?>
                <a href="<?php echo esc_url( codela_esc_url( $url ) ); ?>" target="_blank" rel="noopener" class="cdl-kvkk-doc-btn">
                    <div class="cdl-kvkk-doc-btn-left">
                        <div class="cdl-kvkk-doc-btn-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                        </div>
                        <span class="cdl-kvkk-doc-name">
                            <span><?php echo esc_html( $record['title'] ); ?></span>
                            <span class="cdl-kvkk-doc-state"><?php echo esc_html( $evidence_labels[ $record['evidence'] ] ?? $record['evidence'] ); ?></span>
                        </span>
                    </div>
                    <span class="cdl-kvkk-doc-action">
                        <span><?php esc_html_e( 'View', 'codela-commerce-toolkit' ); ?></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="19" x2="19" y2="5"/><polyline points="9 5 19 5 19 15"/></svg>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }
    // â”€â”€ Customer Order Page â€” Two PDF Links â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    private function current_request_can_access_order( $order ): bool {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            return false;
        }
        if ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) {
            return true;
        }
        if (
            is_user_logged_in()
            && (int) $order->get_customer_id() > 0
            && get_current_user_id() === (int) $order->get_customer_id()
        ) {
            return true;
        }

        $provided_key = '';
        if ( isset( $_REQUEST['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only ownership credential; the download nonce is verified separately.
            $provided_key = sanitize_text_field( wp_unslash( $_REQUEST['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only ownership credential; the download nonce is verified separately.
        } elseif ( isset( $_REQUEST['order_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only ownership credential; the download nonce is verified separately.
            $provided_key = sanitize_text_field( wp_unslash( $_REQUEST['order_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only ownership credential; the download nonce is verified separately.
        }
        $order_key    = (string) $order->get_order_key();
        return '' !== $provided_key && '' !== $order_key && hash_equals( $order_key, $provided_key );
    }

    public function render_customer_pdf_links( $order ) {
        if ( ! $order || ! method_exists( $order, 'get_id' ) || ! $this->current_request_can_access_order( $order ) ) {
            return;
        }

        $order_id = $order->get_id();
        $docs     = [];
        foreach ( array_keys( $this->contract_documents() ) as $document ) {
            $record = $this->resolve_document_record( $order, $document );
            if ( ! is_wp_error( $record ) && ! empty( $record['customer_visible'] ) ) {
                $docs[ $document ] = $record;
            }
        }
        if ( empty( $docs ) ) return;

        $has_legacy_unknown = count(
            array_filter(
                $docs,
                static function( array $record ): bool {
                    return 'unknown' === $record['evidence']
                        && 'legacy_contract_adapter' === sanitize_key( (string) ( $record['source'] ?? '' ) );
                }
            )
        ) > 0;
        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-4c07810d74', codela_capture_output( static function() { ?>.cdl-kvkk2 { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .cdl-kvkk2-desc { font-size: 12px; color: var(--cdl-account-muted,#686868); margin-bottom: 14px; line-height: 1.5; }
        .cdl-kvkk2-list { display: flex; flex-direction: column; gap: 10px; }
        .cdl-kvkk2-item { display: flex; align-items: center; gap: 14px; padding: 13px 16px; background: var(--cdl-account-soft,#f7f7f7); border: 1px solid var(--cdl-account-line,#dedede); border-radius: var(--cdl-sf-radius-surface,4px); transition: background .15s, border-color .15s; }
        .cdl-kvkk2-item:hover { background: var(--cdl-account-soft,#f7f7f7); border-color: var(--cdl-account-line-strong,#c8c8c8); }
        .cdl-kvkk2-file-icon { width: 36px; height: 36px; border-radius: var(--cdl-sf-radius-control,2px); background: var(--cdl-account-surface,#fff); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .cdl-kvkk2-file-icon svg { width: 18px; height: 18px; stroke: var(--cdl-account-ink,#111); }
        .cdl-kvkk2-file-name { flex: 1; display: flex; flex-direction: column; gap: 2px; font-size: 13px; font-weight: 600; color: var(--cdl-account-ink,#111); }
        .cdl-kvkk2-file-state { font-size: 10.5px; font-weight: 500; color: var(--cdl-account-muted,#686868); }
        .cdl-kvkk2-legacy-note { padding: 10px 12px; margin: 0 0 12px; border: 1px solid var(--cdl-account-line,#dedede); border-radius: var(--cdl-sf-radius-control,2px); background: var(--cdl-sf-info-soft,#ecf4f3); color: var(--cdl-sf-info,#0f766e); font-size: 11.5px; line-height: 1.45; }
        .cdl-kvkk2-dl-btn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; background: var(--cdl-account-surface,#fff); border: 1px solid var(--cdl-account-line-strong,#c8c8c8); border-radius: var(--cdl-sf-radius-control,2px); font-size: 12px; font-weight: 600; color: var(--cdl-account-ink,#111) !important; text-decoration: none !important; white-space: nowrap; transition: background .15s, border-color .15s; }
        .cdl-kvkk2-dl-btn:hover { background: var(--cdl-account-soft,#f7f7f7) !important; border-color: var(--cdl-account-line-strong,#c8c8c8); }
        .cdl-kvkk2-dl-btn svg { width: 13px; height: 13px; stroke: var(--cdl-account-muted,#686868); }
        @media (max-width: 480px) {
            .cdl-kvkk2-file-name { font-size: 12px; }
            .cdl-kvkk2-dl-btn span { display: none; }
        }<?php } )  ); ?>
        <div class="cdl-kvkk2">
            <p class="cdl-kvkk2-desc"><?php esc_html_e( 'Download the archived agreement documents for this order.', 'codela-commerce-toolkit' ); ?></p>
            <?php if ( $has_legacy_unknown ) : ?>
                <p class="cdl-kvkk2-legacy-note"><?php esc_html_e( 'One or more documents were imported from a previous system. The archived copy is available, but acceptance evidence was not found.', 'codela-commerce-toolkit' ); ?></p>
            <?php endif; ?>
            <div class="cdl-kvkk2-list">
                <?php foreach ( $docs as $doc => $record ) :
                    $url = wp_nonce_url(
                        add_query_arg(
                            [
                                'action'    => 'codela_kvkk_pdf_customer',
                                'order_id'  => $order_id,
                                'doc'       => $doc,
                                'key'       => $order->get_order_key(),
                            ],
                            admin_url( 'admin-post.php' )
                        ),
                        'codela_kvkk_pdf_customer_' . $order_id
                    );
                ?>
                <div class="cdl-kvkk2-item">
                    <div class="cdl-kvkk2-file-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                            <line x1="16" y1="13" x2="8" y2="13"/>
                            <line x1="16" y1="17" x2="8" y2="17"/>
                        </svg>
                    </div>
                    <span class="cdl-kvkk2-file-name">
                        <span><?php echo esc_html( $record['title'] ); ?></span>
                        <span class="cdl-kvkk2-file-state">
                            <?php
                            echo esc_html(
                                'unknown' === $record['evidence']
                                    ? (
                                        'legacy_contract_adapter' === sanitize_key( (string) ( $record['source'] ?? '' ) )
                                            ? __( 'Legacy archive — acceptance evidence unavailable', 'codela-commerce-toolkit' )
                                            : __( 'Acceptance evidence unavailable', 'codela-commerce-toolkit' )
                                    )
                                    : (
                                        'rejected' === $record['evidence']
                                            ? __( 'Rejected at checkout', 'codela-commerce-toolkit' )
                                            : __( 'Accepted at checkout', 'codela-commerce-toolkit' )
                                    )
                            );
                            ?>
                        </span>
                    </span>
                    <a href="<?php echo esc_url( codela_esc_url( $url ) ); ?>" target="_blank" rel="noopener" class="cdl-kvkk2-dl-btn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="7 10 12 15 17 10"/>
                            <line x1="12" y1="15" x2="12" y2="3"/>
                        </svg>
                        <span><?php esc_html_e( 'Download', 'codela-commerce-toolkit' ); ?></span>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
    // â”€â”€ E-posta Notu â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function render_thankyou_pdf_links( $order_id ): void {
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
        if ( ! $order || ! $this->current_request_can_access_order( $order ) ) {
            return;
        }

        echo '<section class="woocommerce-order-details codela-contract-archive">';
        echo '<h2 class="woocommerce-order-details__title">' . esc_html__( 'Agreement Documents', 'codela-commerce-toolkit' ) . '</h2>';
        $this->render_customer_pdf_links( $order );
        echo '</section>';
    }

    public function add_consent_note_to_email( $order, $sent_to_admin, $plain_text, $email ) {
        if ( ! in_array( $email->id, [ 'customer_processing_order', 'customer_completed_order' ], true ) ) return;
        $consent = $this->get_order_meta_value( $order, '_codela_kvkk_consent' );
        if ( $consent !== 'yes' ) return;
        $version = $this->get_order_meta_value( $order, '_codela_kvkk_text_version' );
        if ( $plain_text ) {
            echo "\n---\n" . esc_html__( 'Agreement Consent: Given', 'codela-commerce-toolkit' ) . ' (' . esc_html__( 'Text Version', 'codela-commerce-toolkit' ) . ': #' . esc_html( $version ) . ")\n";
        } else {
            echo '<p style="font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb;padding-top:10px;margin-top:20px;">';
            echo esc_html__( 'Contract Approval:', 'codela-commerce-toolkit' ) . ' <strong style="color:#15803d;">' . esc_html__( 'Approved', 'codela-commerce-toolkit' ) . '</strong> &nbsp;|&nbsp; ' . esc_html__( 'Text Version', 'codela-commerce-toolkit' ) . ': #' . esc_html($version);
            echo '</p>';
        }
    }

    // â”€â”€ PDF â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function handle_pdf_download() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }
        $order_id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) );
        if ( ! $order_id ) wp_die( esc_html__( 'Invalid order.', 'codela-commerce-toolkit' ) );
        $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_kvkk_pdf_' . $order_id ) ) wp_die( esc_html__( 'Security verification failed.', 'codela-commerce-toolkit' ) );
        $this->stream_contract_pdf( $order_id, sanitize_key( wp_unslash( $_GET['doc'] ?? 'mesafeli_satis' ) ) );
    }

    public function handle_pdf_customer_download() {
        $order_id  = absint( wp_unslash( $_GET['order_id'] ?? 0 ) );
        if ( ! $order_id ) wp_die( esc_html__( 'Invalid order.', 'codela-commerce-toolkit' ) );

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'codela_kvkk_pdf_customer_' . $order_id ) ) {
            wp_die( esc_html__( 'Security verification failed.', 'codela-commerce-toolkit' ) );
        }

        $order = function_exists('wc_get_order') ? wc_get_order( $order_id ) : null;
        if ( ! $order ) wp_die( esc_html__( 'Order not found.', 'codela-commerce-toolkit' ) );

        if ( ! $this->current_request_can_access_order( $order ) ) {
            wp_die( esc_html__( 'You do not have permission to access this document.', 'codela-commerce-toolkit' ) );
        }

        $this->stream_contract_pdf( $order_id, sanitize_key( wp_unslash( $_GET['doc'] ?? 'mesafeli_satis' ) ), 'customer' );
    }

    private function stream_contract_pdf( $order_id, $doc = 'mesafeli_satis', $actor = 'admin' ): void {
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
        if ( ! $order ) {
            wp_die( esc_html__( 'Order not found.', 'codela-commerce-toolkit' ) );
        }

        $doc    = sanitize_key( (string) $doc );
        $record = $this->resolve_document_record( $order, $doc );
        if ( is_wp_error( $record ) || 'available' !== ( $record['availability'] ?? '' ) ) {
            wp_die( esc_html__( 'No archived agreement is available for this order.', 'codela-commerce-toolkit' ) );
        }
        if ( 'customer' === $actor && empty( $record['customer_visible'] ) ) {
            wp_die( esc_html__( 'You do not have permission to access this document.', 'codela-commerce-toolkit' ) );
        }

        $pdf_service = $this->pdf_service();
        if ( ! $pdf_service ) {
            wp_die( esc_html__( 'The PDF service is temporarily unavailable.', 'codela-commerce-toolkit' ) );
        }

        $bytes = $pdf_service->read_document_bytes( $order, $this->pdf_renderer_record( $record ) );
        if ( is_wp_error( $bytes ) || ! is_string( $bytes ) || strlen( $bytes ) < 5 ) {
            if ( function_exists( 'codela_log' ) ) {
                codela_log(
                    'kvkk',
                    'pdf_unavailable',
                    (int) $order_id,
                    [
                        'document' => $doc,
                        'actor'    => sanitize_key( (string) $actor ),
                        'error'    => is_wp_error( $bytes ) ? sanitize_key( $bytes->get_error_code() ) : 'unreadable_artifact',
                        'severity' => 'warning',
                        'category' => 'privacy',
                    ]
                );
            }
            wp_die( esc_html__( 'The archived agreement PDF could not be prepared. Please try again later.', 'codela-commerce-toolkit' ) );
        }

        $size = strlen( $bytes );

        if ( headers_sent() ) {
            wp_die( esc_html__( 'The archived agreement PDF could not be sent because output had already started.', 'codela-commerce-toolkit' ) );
        }

        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }

        nocache_headers();
        header( 'Content-Type: application/pdf' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Security-Policy: sandbox' );
        header(
            'Content-Disposition: inline; filename="' .
            sanitize_file_name( $doc . '-order-' . (int) $order_id . '.pdf' ) .
            '"'
        );
        header( 'Content-Length: ' . (string) $size );

        if ( function_exists( 'codela_log' ) ) {
            codela_log(
                'kvkk',
                'document_accessed',
                (int) $order_id,
                [
                    'title'    => sprintf(
                        /* translators: 1: agreement title, 2: order ID. */
                        __( '%1$s document accessed for order #%2$d', 'codela-commerce-toolkit' ),
                        (string) $record['title'],
                        (int) $order_id
                    ),
                    'doc'      => $doc,
                    'actor'    => sanitize_key( (string) $actor ),
                    'severity' => 'info',
                    'category' => 'privacy',
                    'status'   => 'read',
                ]
            );
        }

        echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw binary PDF payload; escaping would corrupt the document stream.
        exit;
    }

    /**
     * Kept temporarily for backward code-reference compatibility. No request
     * path calls this legacy HTML renderer; all downloads use a verified PDF.
     *
     * @deprecated
     */
    private function stream_pdf( $order_id, $doc = 'mesafeli_satis', $actor = 'admin' ) {
        $this->stream_contract_pdf( $order_id, $doc, $actor );

        $order = function_exists('wc_get_order') ? wc_get_order( $order_id ) : null;
        if ( ! $order ) wp_die( esc_html__( 'Order not found.', 'codela-commerce-toolkit' ) );

        $s         = $this->get_settings();
        $consent   = $this->get_order_meta_value( $order, '_codela_kvkk_consent' );
        $version   = $this->get_order_meta_value( $order, '_codela_kvkk_text_version' );
        $ms_accept = $this->get_order_meta_value( $order, '_codela_ms_accept' );
        $ob_accept = $this->get_order_meta_value( $order, '_codela_ob_accept' );

        // Explicit refusals block access; legacy orders without KVKK meta can still use the live fallback text.
        if ( $consent === 'no' ) {
            wp_die( esc_html__( 'This document is not available: the required privacy consent was not provided for this order.', 'codela-commerce-toolkit' ) );
        }

        $is_ms           = ( $doc === 'mesafeli_satis' );
        $title           = $is_ms ? __( 'Distance Sales Agreement', 'codela-commerce-toolkit' ) : __( 'Preliminary Information Form', 'codela-commerce-toolkit' );
        $doc_accept      = $is_ms ? $ms_accept : $ob_accept;
        $meta_key        = $is_ms ? '_codela_kvkk_ms_snapshot' : '_codela_kvkk_ob_snapshot';
        $src_field       = $is_ms ? 'mesafeli_satis' : 'on_bilgilendirme';
        $snapshot        = $this->get_order_meta_value( $order, $meta_key );
        $doc_enabled     = $is_ms ? ! empty( $s['ms_enabled'] ) : ! empty( $s['ob_enabled'] );
        $doc_enabled     = $doc_enabled || '' !== $snapshot;
        $legacy_accepted = '' === $doc_accept && $doc_enabled && 'yes' === $consent;
        if ( $doc_accept !== 'yes' && ! $legacy_accepted ) {
            wp_die( esc_html__( 'This document is not available because it was not accepted for this order.', 'codela-commerce-toolkit' ) );
        }

        // Snapshot or live token
        $html_body = $snapshot;
        if ( ! $html_body && ! empty( $s[$src_field] ) ) {
            $html_body = $this->replace_tokens( $s[$src_field], $this->get_order_context( $order ) );
        }
        $formatted_html_body = $html_body;
        $pdf_service = $this->pdf_service();
        if ( $pdf_service ) {
            $formatted_html_body = $pdf_service->format_snapshot_for_display( (string) $html_body, $doc );
        } elseif ( function_exists( 'wpautop' ) ) {
            $formatted_html_body = wpautop( (string) $html_body );
        }

        $shop_name = trim( $this->get_order_meta_value( $order, '_codela_kvkk_seller_legal_name_snapshot' ) );
        if ( '' === $shop_name ) {
            $shop_name = trim( (string) ( $s['seller_legal_name'] ?? '' ) );
        }
        if ( '' === $shop_name ) {
            $shop_name = (string) get_bloginfo( 'name' );
        }
        $site_url  = home_url('/');
        $date      = date_i18n('d.m.Y H:i');
        $full_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
        $email     = $order->get_billing_email();
        $phone     = $order->get_billing_phone();
        $is_yes    = ( $consent === 'yes' );

        nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');
        header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $doc . '-' . $order_id . '.html' ) . '"' );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'kvkk', 'document_accessed', $order_id, [
                /* translators: %s: dynamic value. */
                'title'    => sprintf( __( '%1$s document accessed for order #%2$d', 'codela-commerce-toolkit' ), $title, $order_id ),
                'doc'      => $doc,
                'actor'    => $actor,
                'severity' => 'info',
                'category' => 'privacy',
                'status'   => 'read',
            ] );
        }
        ?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title><?php echo esc_html( $title ); ?> &mdash; <?php esc_html_e( 'Order', 'codela-commerce-toolkit' ); ?> #<?php echo (int) $order_id; ?></title>
<?php codela_enqueue_inline_style( 'codela-inline-style-4c07810d74', codela_capture_output( static function() { ?>@page{margin:20mm;}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#1a1a1a;background:#fff;}
.no-print-bar{position:fixed;top:0;left:0;right:0;background:#1a1a2e;color:#fff;padding:10px 24px;display:flex;align-items:center;justify-content:space-between;z-index:9999;font-size:13px;font-family:inherit;}
.print-btn{background:#2271b1;color:#fff;border:none;padding:7px 18px;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;}
.print-btn:hover{background:#1e5f99;}
.doc{max-width:760px;margin:70px auto 50px;padding:0 20px;}
.doc-header{border-bottom:3px solid #1d4ed8;padding-bottom:16px;margin-bottom:24px;display:flex;justify-content:space-between;align-items:flex-start;}
.doc-title{font-size:20px;font-weight:700;color:#1d4ed8;}
.doc-subtitle{font-size:12px;color:#6b7280;margin-top:4px;}
.doc-meta{text-align:right;font-size:11px;color:#6b7280;line-height:1.8;}
.doc-meta strong{color:#1a1a1a;}
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:24px;}
.info-box{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;}
.info-box .lbl{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#9ca3af;margin-bottom:4px;}
.info-box .val{font-size:13px;font-weight:600;color:#1a1a1a;}
.consent-badge{display:inline-flex;align-items:center;gap:8px;padding:12px 20px;border-radius:10px;font-size:14px;font-weight:700;margin-bottom:24px;}
.consent-badge.yes{background:#f0fdf4;border:2px solid #22c55e;color:#15803d;}
.consent-badge.no{background:#fef2f2;border:2px solid #ef4444;color:#dc2626;}
.doc-body{font-size:12px;line-height:1.75;color:#374151;}
.doc-body p{margin-bottom:10px;}
.doc-body ul,.doc-body ol{padding-left:20px;margin-bottom:10px;}
.doc-body li{margin-bottom:4px;}
.doc-body h1,.doc-body h2,.doc-body h3{margin-bottom:8px;margin-top:16px;}
.doc-body h2{font-size:15px;line-height:1.4;padding-bottom:5px;border-bottom:1px solid #e5e7eb;color:#1f2937;}
.doc-body h3{font-size:14px;line-height:1.4;padding:7px 9px;background:#f3f6fb;border-left:4px solid #2563eb;color:#1e3a5f;}
.doc-footer{border-top:1px solid #e5e7eb;padding-top:14px;margin-top:32px;font-size:11px;color:#9ca3af;display:flex;justify-content:space-between;}
@media print{.no-print-bar{display:none;}body{margin:0;}.doc{margin-top:0;}}<?php } )  ); ?>
</head>
<body>
<div class="no-print-bar">
    <span><?php echo esc_html($title); ?> &mdash; <?php esc_html_e( 'Order', 'codela-commerce-toolkit' ); ?> #<?php echo (int)$order_id; ?></span>
    <button class="print-btn" type="button" data-codela-window-action="print">&#128438; <?php esc_html_e( 'Save as PDF / Print', 'codela-commerce-toolkit' ); ?></button>
</div>
<div class="doc">
    <div class="doc-header">
        <div>
            <div class="doc-title"><?php echo esc_html($title); ?></div>
            <div class="doc-subtitle"><?php echo esc_html($shop_name); ?> &mdash; <?php echo esc_html($site_url); ?></div>
        </div>
        <div class="doc-meta">
            <div><?php esc_html_e( 'Date', 'codela-commerce-toolkit' ); ?>: <strong><?php echo esc_html($date); ?></strong></div>
            <div><?php esc_html_e( 'Order No', 'codela-commerce-toolkit' ); ?>: <strong>#<?php echo (int)$order_id; ?></strong></div>
            <div><?php esc_html_e( 'Text Version', 'codela-commerce-toolkit' ); ?>: <strong>#<?php echo esc_html($version ?: '1'); ?></strong></div>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-box"><div class="lbl"><?php esc_html_e( 'Customer Full Name', 'codela-commerce-toolkit' ); ?></div><div class="val"><?php echo esc_html($full_name ?: '-'); ?></div></div>
        <div class="info-box"><div class="lbl"><?php esc_html_e( 'Email', 'codela-commerce-toolkit' ); ?></div><div class="val"><?php echo esc_html($email ?: '-'); ?></div></div>
        <div class="info-box"><div class="lbl"><?php esc_html_e( 'Phone', 'codela-commerce-toolkit' ); ?></div><div class="val"><?php echo esc_html($phone ?: '-'); ?></div></div>
        <div class="info-box"><div class="lbl"><?php esc_html_e( 'Consent Date', 'codela-commerce-toolkit' ); ?></div><div class="val"><?php echo esc_html($order->get_date_created() ? $order->get_date_created()->date_i18n('d.m.Y H:i') : $date); ?></div></div>
    </div>

    <div class="consent-badge <?php echo esc_attr( $is_yes ? 'yes' : 'no' ); ?>">
        <?php if ( $is_yes ) : ?>
            &#10003; <?php esc_html_e( 'Agreement Approved', 'codela-commerce-toolkit' ); ?>
        <?php else : ?>
            &#10007; <?php esc_html_e( 'Agreement Rejected', 'codela-commerce-toolkit' ); ?>
        <?php endif; ?>
    </div>

    <div class="doc-body">
        <?php if ( $formatted_html_body ) : ?>
            <?php echo wp_kses_post( $formatted_html_body ); ?>
        <?php else : ?>
            <p style="color:#9ca3af;font-style:italic;"><?php esc_html_e( 'No text record was found for this document.', 'codela-commerce-toolkit' ); ?></p>
        <?php endif; ?>
    </div>

    <div class="doc-footer">
        <span><?php echo esc_html($shop_name); ?></span>
                        <span><?php esc_html_e( 'Generated with Codela Commerce Toolkit', 'codela-commerce-toolkit' ); ?></span>
    </div>
</div>
<?php
codela_enqueue_inline_script(
    'codela-kvkk-print-action',
    "document.addEventListener('click',function(e){var button=e.target.closest('[data-codela-window-action=\"print\"]');if(button){window.print();}});",
    []
);
?>
</body>
</html>
<?php
        exit;
    }

    // â”€â”€ Shortcode â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€


    public function shortcode_kvkk_debug( $atts ) {
        if ( ! current_user_can( 'manage_options' ) ) return '';
        $s   = $this->get_settings();
        $raw = get_option( 'codela_kvkk_settings', '(not set)' );
        $region = function_exists( 'codela_get_site_region' ) ? codela_get_site_region() : 'n/a';
        $rd  = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'kvkk' ) : [];
        $wc_blocks = function_exists( 'woocommerce_register_additional_checkout_field' );

        $out  = '<div style="background:#fef3c7;border:2px solid #f59e0b;padding:14px 18px;font-family:monospace;font-size:12px;border-radius:8px;margin:16px 0;">';
        $out .= '<strong style="font-size:13px;">Codela KVKK Debug</strong><hr style="margin:8px 0;">';
        $out .= '<b>enabled:</b> ' . esc_html( $s['enabled'] ? 'true' : 'false' ) . '<br>';
        $out .= '<b>ms_required:</b> ' . esc_html( ! empty( $s['ms_required'] ) ? 'true' : 'false' ) . '<br>';
        $out .= '<b>ob_required:</b> ' . esc_html( ! empty( $s['ob_required'] ) ? 'true' : 'false' ) . '<br>';
        $out .= '<b>checkbox_label:</b> ' . esc_html( $s['checkbox_label'] ?: '(empty)' ) . '<br>';
        $out .= '<b>region:</b> ' . esc_html( $region ) . '<br>';
        $out .= '<b>region default label:</b> ' . esc_html( $rd['checkbox_label'] ?? '(not set)' ) . '<br>';
        $out .= '<b>WC Blocks API available:</b> ' . ( $wc_blocks ? 'YES' : 'NO' ) . '<br>';
        $out .= '<b>DB raw:</b> ' . esc_html( is_string($raw) ? substr($raw,0,80) : (string) wp_json_encode($raw) ) . '<br>';
        $out .= '</div>';
        return $out;
    }

    public function shortcode_kvkk_text( $atts ) {
        $atts = shortcode_atts( [ 'type' => 'mesafeli_satis', 'order_id' => 0 ], $atts, 'codela_kvkk_text' );
        $s    = $this->get_settings();
        $type = sanitize_key( $atts['type'] );

        $allowed = [ 'mesafeli_satis' => 'mesafeli_satis', 'on_bilgilendirme' => 'on_bilgilendirme',
                     'aydinlatma' => 'mesafeli_satis', 'acik_riza' => 'on_bilgilendirme' ];
        $field = $allowed[$type] ?? 'mesafeli_satis';
        $html  = (string)($s[$field] ?? '');
        if ( $html === '' ) return '';

        $ctx = [];
        $oid = absint( $atts['order_id'] );
        if ( $oid && function_exists('wc_get_order') ) {
            $order = wc_get_order( $oid );
            if ( ! $order ) {
                return '';
            }

            $current_user_id = get_current_user_id();
            $can_view_order  = current_user_can( 'manage_woocommerce' )
                || current_user_can( 'manage_options' )
                || current_user_can( 'edit_shop_order', $oid )
                || ( $current_user_id > 0 && absint( $order->get_customer_id() ) === $current_user_id );
            if ( ! $can_view_order ) {
                return '';
            }

            $ctx = $this->get_order_context( $order );
        } else {
            $uid = get_current_user_id();
            if ( $uid ) {
                $u   = get_userdata( $uid );
                $ctx = [
                    'first_name' => (string)get_user_meta($uid,'first_name',true),
                    'last_name'  => (string)get_user_meta($uid,'last_name',true),
                    'email'      => $u ? (string)$u->user_email : '',
                    'phone'      => (string)get_user_meta($uid,'billing_phone',true),
                    'billing_address' => $this->format_address([
                        'address_1' => (string)get_user_meta($uid,'billing_address_1',true),
                        'address_2' => (string)get_user_meta($uid,'billing_address_2',true),
                        'city'      => (string)get_user_meta($uid,'billing_city',true),
                        'state'     => (string)get_user_meta($uid,'billing_state',true),
                        'postcode'  => (string)get_user_meta($uid,'billing_postcode',true),
                        'country'   => (string)get_user_meta($uid,'billing_country',true),
                    ]),
                ];
            }
        }

        return '<div class="codela-kvkk-text">' . wpautop( wp_kses_post( $this->replace_tokens( $html, $ctx ) ) ) . '</div>';
    }

    // â”€â”€ Context & Token â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    private function clean_context_text( $value ): string {
        $value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
    }

    private function money_text( $amount, string $currency ): string {
        if ( ! function_exists( 'wc_price' ) ) {
            return (string) $amount . ' ' . $currency;
        }
        return $this->clean_context_text( wc_price( (float) $amount, [ 'currency' => $currency ] ) );
    }

    private function get_order_additional_value( $order, string $field_id, array $legacy_keys = [] ): string {
        $canonical_fields = [
            'codela/cp_customer_type' => 'customer_type',
            'codela/cp_personal_id'   => 'personal_id',
            'codela/cp_business_id'   => 'business_id',
            'codela/cp_tax_office'    => 'tax_office',
            'codela/cp_company_name'  => 'company_name',
        ];
        $store = '\\Codela\\Identity\\OrderIdentityStore';
        if ( isset( $canonical_fields[ $field_id ] ) && class_exists( $store ) ) {
            try {
                $canonical_value = $store::read_field( $order, $canonical_fields[ $field_id ] );
            } catch ( \Throwable $throwable ) {
                // A canonical reader failure must never expose stale plaintext.
                return '';
            }

            if ( is_wp_error( $canonical_value ) ) {
                return '';
            }
            if ( is_string( $canonical_value ) ) {
                // Empty is authoritative when the snapshot exists. Only null
                // means there is no canonical snapshot and permits dual-read.
                return sanitize_text_field( $canonical_value );
            }
        }

        if ( in_array( $field_id, [ 'codela/cp_personal_id', 'codela/cp_business_id' ], true )
            && function_exists( 'codela_identity_legacy_reader_enabled' )
            && ! codela_identity_legacy_reader_enabled() ) {
            // Once the legacy reader is retired, an order without a canonical
            // snapshot must not regain a plaintext identity through KVKK token
            // rendering or preview generation.
            return '';
        }

        if ( function_exists( 'codela_get_additional_checkout_field_value' ) ) {
            $value = codela_get_additional_checkout_field_value( $field_id, $order, 'other' );
            if ( null !== $value && '' !== trim( (string) $value ) ) {
                return sanitize_text_field( (string) $value );
            }
        }

        $keys = array_merge(
            [
                '_wc_other/' . $field_id,
                $field_id,
                '_' . str_replace( '/', '_', $field_id ),
            ],
            $legacy_keys
        );
        foreach ( array_unique( $keys ) as $meta_key ) {
            $value = $this->get_order_meta_value( $order, (string) $meta_key );
            if ( '' !== trim( $value ) ) {
                return sanitize_text_field( $value );
            }
        }
        return '';
    }

    private function get_order_context( $order, ?array $buyer_mapping_overrides = null ) {
        $settings = $this->get_settings();
        $currency = method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '';

        $billing_address = $this->format_address( [
            'address_1'    => (string) $order->get_billing_address_1(),
            'address_2'    => (string) $order->get_billing_address_2(),
            'neighborhood' => $this->get_order_meta_value( $order, '_codela_billing_neighborhood' ),
            'district'     => $this->get_order_meta_value( $order, '_codela_billing_district' ),
            'city'         => (string) $order->get_billing_city(),
            'state'        => (string) $order->get_billing_state(),
            'postcode'     => (string) $order->get_billing_postcode(),
            'country'      => (string) $order->get_billing_country(),
        ] );
        $shipping_address = $this->format_address( [
            'address_1'    => (string) $order->get_shipping_address_1(),
            'address_2'    => (string) $order->get_shipping_address_2(),
            'neighborhood' => $this->get_order_meta_value( $order, '_codela_shipping_neighborhood' ),
            'district'     => $this->get_order_meta_value( $order, '_codela_shipping_district' ),
            'city'         => (string) $order->get_shipping_city(),
            'state'        => (string) $order->get_shipping_state(),
            'postcode'     => (string) $order->get_shipping_postcode(),
            'country'      => (string) $order->get_shipping_country(),
        ] );
        if ( '' === $shipping_address ) {
            $shipping_address = $billing_address;
        }

        $customer_type = sanitize_key(
            $this->get_order_additional_value(
                $order,
                'codela/cp_customer_type',
                [ '_codela_customer_type' ]
            )
        );
        if ( ! in_array( $customer_type, [ 'individual', 'company' ], true ) ) {
            $customer_type = '';
        }
        $buyer_resolution = [
            'customer_type'       => $customer_type,
            'customer_type_label' => 'company' === $customer_type
                ? __( 'Company', 'codela-commerce-toolkit' )
                : ( 'individual' === $customer_type ? __( 'Individual', 'codela-commerce-toolkit' ) : '' ),
            'personal_tax_id'     => $this->get_order_additional_value( $order, 'codela/cp_personal_id', [ '_codela_personal_id', '_codela_tckn' ] ),
            'company_tax_number'  => $this->get_order_additional_value( $order, 'codela/cp_business_id', [ '_codela_business_id', '_codela_vkn' ] ),
            'company_tax_office'  => $this->get_order_additional_value( $order, 'codela/cp_tax_office', [ '_codela_tax_office' ] ),
            'company_name'        => $this->get_order_additional_value( $order, 'codela/cp_company_name', [ '_codela_company_name' ] )
                ?: (string) $order->get_billing_company(),
            'buyer_diagnostics'   => [],
        ];
        $buyer_resolver = $this->buyer_data_resolver( $settings );
        if ( $buyer_resolver ) {
            $buyer_resolution = array_merge(
                $buyer_resolution,
                $buyer_resolver->resolve_order( $order, $buyer_mapping_overrides )
            );
        }

        $created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
        $created_timestamp = $created && method_exists( $created, 'getTimestamp' ) ? (int) $created->getTimestamp() : 0;
        $order_date     = $created_timestamp > 0 ? wp_date( 'd.m.Y', $created_timestamp, wp_timezone() ) : '';
        $order_datetime = $created_timestamp > 0 ? wp_date( 'd.m.Y H:i', $created_timestamp, wp_timezone() ) : '';

        $products = [];
        foreach ( $order->get_items( 'line_item' ) as $item ) {
            $product = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
            $meta_rows = [];
            if ( method_exists( $item, 'get_all_formatted_meta_data' ) ) {
                $formatted_meta = $item->get_all_formatted_meta_data( '_', true );
            } elseif ( method_exists( $item, 'get_formatted_meta_data' ) ) {
                $formatted_meta = $item->get_formatted_meta_data( '_', true );
            } else {
                $formatted_meta = [];
            }
            foreach ( (array) $formatted_meta as $meta ) {
                $label = $this->clean_context_text( $meta->display_key ?? '' );
                $value = $this->clean_context_text( $meta->display_value ?? '' );
                if ( '' !== $label && '' !== $value ) {
                    $meta_rows[] = [ 'label' => $label, 'value' => $value ];
                }
            }

            $quantity   = max( 1, (int) $item->get_quantity() );
            $line_total = (float) $item->get_total() + (float) $item->get_total_tax();
            $products[] = [
                'name'         => $this->clean_context_text( $item->get_name() ),
                'qty'          => $quantity,
                'sku'          => $product && method_exists( $product, 'get_sku' ) ? $this->clean_context_text( $product->get_sku() ) : '',
                'product_id'   => method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0,
                'variation_id' => method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0,
                'meta'         => $meta_rows,
                'unit_total'   => $this->money_text( $line_total / $quantity, $currency ),
                'line_total'   => $this->money_text( $line_total, $currency ),
            ];
        }

        $order_totals = [];
        if ( method_exists( $order, 'get_order_item_totals' ) ) {
            foreach ( (array) $order->get_order_item_totals() as $total ) {
                $label = $this->clean_context_text( $total['label'] ?? '' );
                $value = $this->clean_context_text( $total['value'] ?? '' );
                if ( '' !== $label && '' !== $value ) {
                    $order_totals[] = [ 'label' => $label, 'value' => $value ];
                }
            }
        }

        $fee_total = 0.0;
        foreach ( $order->get_items( 'fee' ) as $fee ) {
            $fee_total += (float) $fee->get_total() + (float) $fee->get_total_tax();
        }

        $base_location = (string) get_option( 'woocommerce_default_country', '' );
        [ $base_country, $base_state ] = array_pad( explode( ':', $base_location, 2 ), 2, '' );
        $seller_address = trim( (string) ( $settings['seller_address'] ?? '' ) );
        if ( '' === $seller_address ) {
            $seller_address = $this->format_address( [
                'address_1' => (string) get_option( 'woocommerce_store_address', '' ),
                'address_2' => (string) get_option( 'woocommerce_store_address_2', '' ),
                'city'      => (string) get_option( 'woocommerce_store_city', '' ),
                'state'     => $base_state,
                'postcode'  => (string) get_option( 'woocommerce_store_postcode', '' ),
                'country'   => $base_country,
            ] );
        }

        $first_name = (string) $order->get_billing_first_name();
        $last_name  = (string) $order->get_billing_last_name();
        $ctx = [
            'first_name'          => $first_name,
            'last_name'           => $last_name,
            'full_name'           => trim( $first_name . ' ' . $last_name ),
            'billing_full_name'   => trim( $first_name . ' ' . $last_name ),
            'shipping_full_name'  => trim( (string) $order->get_shipping_first_name() . ' ' . (string) $order->get_shipping_last_name() ),
            'email'               => (string) $order->get_billing_email(),
            'phone'               => (string) $order->get_billing_phone(),
            'billing_address'     => $billing_address,
            'shipping_address'    => $shipping_address,
            'billing_company'     => (string) $order->get_billing_company(),
            'shipping_company'    => (string) $order->get_shipping_company(),
            'customer_type'       => (string) ( $buyer_resolution['customer_type'] ?? '' ),
            'customer_type_label' => (string) ( $buyer_resolution['customer_type_label'] ?? '' ),
            'personal_tax_id'     => (string) ( $buyer_resolution['personal_tax_id'] ?? '' ),
            'company_tax_number'  => (string) ( $buyer_resolution['company_tax_number'] ?? '' ),
            'company_tax_office'  => (string) ( $buyer_resolution['company_tax_office'] ?? '' ),
            'company_name'        => (string) ( $buyer_resolution['company_name'] ?? '' ),
            'buyer_diagnostics'   => is_array( $buyer_resolution['buyer_diagnostics'] ?? null )
                ? $buyer_resolution['buyer_diagnostics']
                : [],
            'order_id'            => (string) $order->get_id(),
            'order_number'        => (string) $order->get_order_number(),
            'order_date'          => $order_date,
            'order_datetime'      => $order_datetime,
            'currency'            => $currency,
            'payment_method'      => $this->clean_context_text( $order->get_payment_method_title() ),
            'shipping_method'     => $this->clean_context_text( $order->get_shipping_method() ),
            'coupon_codes'        => implode( ', ', array_map( 'sanitize_text_field', (array) $order->get_coupon_codes() ) ),
            'order_subtotal'      => $this->money_text( $order->get_subtotal(), $currency ),
            'discount_total'      => $this->money_text( $order->get_discount_total(), $currency ),
            'shipping_total'      => $this->money_text( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(), $currency ),
            'fee_total'           => $this->money_text( $fee_total, $currency ),
            'tax_total'           => $this->money_text( $order->get_total_tax(), $currency ),
            'order_total'         => $this->money_text( $order->get_total(), $currency ),
            'products'            => $products,
            'order_totals'        => $order_totals,
            'seller_legal_name'   => trim( (string) ( $settings['seller_legal_name'] ?? '' ) ) ?: (string) get_bloginfo( 'name' ),
            'seller_address'      => $seller_address,
            'seller_phone'        => (string) ( $settings['seller_phone'] ?? '' ),
            'seller_email'        => (string) ( $settings['seller_email'] ?? get_option( 'woocommerce_email_from_address', '' ) ),
            'seller_tax_office'   => (string) ( $settings['seller_tax_office'] ?? '' ),
            'seller_tax_number'   => (string) ( $settings['seller_tax_number'] ?? '' ),
            'seller_mersis_number'=> (string) ( $settings['seller_mersis_number'] ?? '' ),
            'seller_website'      => (string) home_url( '/' ),
            'shop_name'           => trim( (string) ( $settings['seller_legal_name'] ?? '' ) ) ?: (string) get_bloginfo( 'name' ),
            'site_url'            => (string) home_url( '/' ),
            'date'                => $order_date,
        ];

        return $ctx;
    }

    private function classic_checkout_posted_data(): array {
        $posted = [];

        // WooCommerce sends refreshed checkout values inside post_data.
        // WooCommerce verifies update-order-review and process-checkout nonces before this read-only render hook runs.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST['post_data'] ) && is_scalar( $_POST['post_data'] ) ) {
            // Values must be URL-decoded before sanitizing or legitimate UTF-8 checkout data would be damaged.
            wp_parse_str(
                wp_unslash( (string) $_POST['post_data'] ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                $posted
            );
            $posted = map_deep( $posted, 'sanitize_text_field' );
        }

        // Initial checkout submissions expose fields at the top level.
        foreach ( $_POST as $key => $value ) {
            if ( 'post_data' === $key || ! is_scalar( $value ) ) {
                continue;
            }
            $key = (string) $key;
            if ( ! preg_match( '/^[A-Za-z0-9_\/.-]{1,191}$/', $key ) ) {
                continue;
            }
            $posted[ $key ] = sanitize_text_field( wp_unslash( (string) $value ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return is_array( $posted ) ? $posted : [];
    }

    private function classic_checkout_value( $checkout, array $posted, string $key ): string {
        if ( array_key_exists( $key, $posted ) && is_scalar( $posted[ $key ] ) ) {
            return sanitize_text_field( (string) $posted[ $key ] );
        }

        return $checkout && method_exists( $checkout, 'get_value' )
            ? sanitize_text_field( (string) $checkout->get_value( $key ) )
            : '';
    }

    private function get_checkout_context( ?array $posted_override = null ) {
        $c = [];
        // The cart/checkout must not be touched before wp_loaded — WC logs a
        // "get_cart was called incorrectly" notice and it can force an early cart
        // calculation. Block registration runs on init (before wp_loaded), so when
        // called that early we return an empty context (dynamic tokens stay blank;
        // the agreement legal text itself is unaffected).
        if ( ! did_action( 'wp_loaded' ) ) {
            return $c;
        }
        if ( ! function_exists( 'WC' ) || ! WC() ) return $c;
        $co = WC()->checkout;
        if ( ! $co && method_exists( WC(), 'checkout' ) ) {
            $co = WC()->checkout();
        }
        if ( ! $co ) return $c;
        $posted = null === $posted_override ? $this->classic_checkout_posted_data() : $posted_override;
        $value = function( string $key ) use ( $co, $posted ): string {
            return $this->classic_checkout_value( $co, $posted, $key );
        };
        $c['first_name'] = $value( 'billing_first_name' );
        $c['last_name']  = $value( 'billing_last_name' );
        $c['full_name']  = trim( $c['first_name'] . ' ' . $c['last_name'] );
        $c['billing_full_name'] = $c['full_name'];
        $c['shipping_full_name'] = trim( $value( 'shipping_first_name' ) . ' ' . $value( 'shipping_last_name' ) );
        $c['email']      = $value( 'billing_email' );
        $c['phone']      = $value( 'billing_phone' );
        $c['billing_address'] = $this->format_address([
            'address_1' => $value( 'billing_address_1' ),
            'address_2' => $value( 'billing_address_2' ),
            'neighborhood' => $value( 'billing_neighborhood' ),
            'district'  => $value( 'billing_district' ),
            'city'      => $value( 'billing_city' ),
            'state'     => $value( 'billing_state' ),
            'postcode'  => $value( 'billing_postcode' ),
            'country'   => $value( 'billing_country' ),
        ]);
        $c['shipping_address'] = $this->format_address([
            'address_1' => $value( 'shipping_address_1' ),
            'address_2' => $value( 'shipping_address_2' ),
            'neighborhood' => $value( 'shipping_neighborhood' ),
            'district'  => $value( 'shipping_district' ),
            'city'      => $value( 'shipping_city' ),
            'state'     => $value( 'shipping_state' ),
            'postcode'  => $value( 'shipping_postcode' ),
            'country'   => $value( 'shipping_country' ),
        ]);
        if ( '' === $c['shipping_address'] ) {
            $c['shipping_address'] = $c['billing_address'];
        }
        $c['billing_company']  = $value( 'billing_company' );
        $c['shipping_company'] = $value( 'shipping_company' );
        if ( function_exists('WC') && WC()->cart ) {
            $plist = [];
            $currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
            foreach ( WC()->cart->get_cart() as $item ) {
                $prod = $item['data'] ?? null;
                $quantity = max( 1, (int)($item['quantity'] ?? 1) );
                $line_total = (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
                $formatted_options = function_exists( 'wc_get_formatted_cart_item_data' )
                    ? $this->clean_context_text( wc_get_formatted_cart_item_data( $item, true ) )
                    : '';
                $plist[] = [
                    'name' => is_object($prod) ? (string)$prod->get_name() : (string)($item['product_id'] ?? ''),
                    'qty'  => $quantity,
                    'sku'  => (is_object($prod) && method_exists($prod,'get_sku')) ? (string)$prod->get_sku() : '',
                    'meta' => '' !== $formatted_options ? [ [ 'label' => __( 'Options', 'codela-commerce-toolkit' ), 'value' => $formatted_options ] ] : [],
                    'unit_total' => $this->money_text( $line_total / $quantity, $currency ),
                    'line_total' => $this->money_text( $line_total, $currency ),
                ];
            }
            $c['products']    = $plist;
            $c['currency']    = $currency;
            $c['order_subtotal'] = $this->clean_context_text( WC()->cart->get_cart_subtotal() );
            $c['discount_total'] = $this->money_text( WC()->cart->get_discount_total(), $currency );
            $c['shipping_total'] = $this->money_text( (float) WC()->cart->get_shipping_total() + (float) WC()->cart->get_shipping_tax(), $currency );
            $c['tax_total']   = $this->money_text( WC()->cart->get_total_tax(), $currency );
            $c['order_total'] = $this->money_text( WC()->cart->get_total( 'edit' ), $currency );
            $c['order_totals'] = [
                [ 'label' => __( 'Subtotal', 'codela-commerce-toolkit' ), 'value' => $c['order_subtotal'] ],
                [ 'label' => __( 'Discount', 'codela-commerce-toolkit' ), 'value' => $c['discount_total'] ],
                [ 'label' => __( 'Shipping', 'codela-commerce-toolkit' ), 'value' => $c['shipping_total'] ],
                [ 'label' => __( 'Tax', 'codela-commerce-toolkit' ), 'value' => $c['tax_total'] ],
                [ 'label' => __( 'Total', 'codela-commerce-toolkit' ), 'value' => $c['order_total'] ],
            ];
        }
        $settings = $this->get_settings();
        $buyer_resolver = $this->buyer_data_resolver( $settings );
        if ( $buyer_resolver ) {
            $buyer_resolution = $buyer_resolver->resolve_checkout( $co, $posted );
            foreach ( [ 'customer_type', 'customer_type_label', 'personal_tax_id', 'company_tax_number', 'company_tax_office', 'company_name', 'buyer_diagnostics' ] as $buyer_key ) {
                if ( array_key_exists( $buyer_key, $buyer_resolution ) ) {
                    $c[ $buyer_key ] = $buyer_resolution[ $buyer_key ];
                }
            }
        }
        $c['seller_legal_name'] = trim( (string) ( $settings['seller_legal_name'] ?? '' ) ) ?: (string) get_bloginfo( 'name' );
        $c['seller_address']    = (string) ( $settings['seller_address'] ?? '' );
        $c['seller_phone']      = (string) ( $settings['seller_phone'] ?? '' );
        $c['seller_email']      = (string) ( $settings['seller_email'] ?? '' );
        $c['seller_tax_office'] = (string) ( $settings['seller_tax_office'] ?? '' );
        $c['seller_tax_number'] = (string) ( $settings['seller_tax_number'] ?? '' );
        $c['seller_mersis_number'] = (string) ( $settings['seller_mersis_number'] ?? '' );
        $c['seller_website']    = (string) home_url( '/' );
        $c['shop_name']         = $c['seller_legal_name'];
        $c['site_url']          = (string) home_url( '/' );
        $c['date']              = (string) date_i18n( 'd.m.Y' );
        return $c;
    }

    /**
     * Build the seller block while omitting optional fields that are empty.
     */
    private function seller_information_text( array $ctx ): string {
        $fields = [
            __( 'Legal business name', 'codela-commerce-toolkit' ) => (string) ( $ctx['seller_legal_name'] ?? '' ),
            __( 'Seller address', 'codela-commerce-toolkit' )      => (string) ( $ctx['seller_address'] ?? '' ),
            __( 'Seller phone', 'codela-commerce-toolkit' )        => (string) ( $ctx['seller_phone'] ?? '' ),
            __( 'Seller email', 'codela-commerce-toolkit' )        => (string) ( $ctx['seller_email'] ?? '' ),
            __( 'Tax office', 'codela-commerce-toolkit' )          => (string) ( $ctx['seller_tax_office'] ?? '' ),
            __( 'Tax number', 'codela-commerce-toolkit' )          => (string) ( $ctx['seller_tax_number'] ?? '' ),
            __( 'MERSIS number', 'codela-commerce-toolkit' )       => (string) ( $ctx['seller_mersis_number'] ?? '' ),
            __( 'Website', 'codela-commerce-toolkit' )             => (string) ( $ctx['seller_website'] ?? '' ),
        ];
        $lines = [];

        foreach ( $fields as $label => $value ) {
            $value = trim( $value );
            if ( '' !== $value ) {
                $lines[] = sprintf( '%1$s: %2$s', $label, $value );
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * Build a consistent buyer block while omitting optional empty fields.
     */
    private function buyer_information_text( array $ctx ): string {
        $customer_type = in_array( (string) ( $ctx['customer_type'] ?? '' ), [ 'individual', 'company' ], true )
            ? (string) $ctx['customer_type']
            : 'unknown';
        $fields = [];
        $buyer_diagnostics = is_array( $ctx['buyer_diagnostics'] ?? null )
            ? $ctx['buyer_diagnostics']
            : [];
        if ( ! empty( $buyer_diagnostics['conflicts'] ) ) {
            $fields[ __( 'Buyer data status', 'codela-commerce-toolkit' ) ] = __( 'Needs review', 'codela-commerce-toolkit' );
        }

        if ( 'unknown' !== $customer_type ) {
            $fields[ __( 'Customer type', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['customer_type_label'] ?? '' );
        }
        if ( 'company' === $customer_type ) {
            $fields[ __( 'Company name', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['company_name'] ?? $ctx['billing_company'] ?? '' );
            $fields[ __( 'Contact person', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['billing_full_name'] ?? $ctx['full_name'] ?? '' );
        } else {
            $fields[ __( 'Full name', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['billing_full_name'] ?? $ctx['full_name'] ?? '' );
        }
        if ( 'individual' === $customer_type ) {
            $fields[ __( 'Personal tax ID', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['personal_tax_id'] ?? '' );
        }

        $fields[ __( 'Address', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['billing_address'] ?? '' );
        $fields[ __( 'Phone', 'codela-commerce-toolkit' ) ]   = (string) ( $ctx['phone'] ?? '' );
        $fields[ __( 'Email', 'codela-commerce-toolkit' ) ]   = (string) ( $ctx['email'] ?? '' );

        if ( 'company' === $customer_type ) {
            $fields[ __( 'Tax office', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['company_tax_office'] ?? '' );
            $fields[ __( 'Tax number', 'codela-commerce-toolkit' ) ] = (string) ( $ctx['company_tax_number'] ?? '' );
        }
        $lines = [];

        foreach ( $fields as $label => $value ) {
            $value = trim( $value );
            if ( '' !== $value ) {
                $lines[] = sprintf( '%1$s: %2$s', $label, $value );
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * Replace {{token}} placeholders in admin-defined HTML templates.
     *
     * Token values come from customer-controlled fields (billing name, email,
     * address, phone, product names/SKUs). Templates are rendered into HTML
     * documents (Content-Type: text/html), so every value is escaped with
     * esc_html() before substitution to prevent stored XSS via checkout fields.
     *
     * @param string $text Admin-controlled template (HTML allowed).
     * @param array  $ctx  Customer/order context (untrusted values).
     */
    private function replace_tokens( $text, array $ctx ) {
        $text = (string)$text;
        $names = []; $with_qty = []; $skus = [];
        if ( ! empty( $ctx['products'] ) && is_array( $ctx['products'] ) ) {
            foreach ( $ctx['products'] as $p ) {
                $n = (string)($p['name'] ?? ''); $q = (int)($p['qty'] ?? 1); $sk = (string)($p['sku'] ?? '');
                if ($n !== '') { $names[] = $n; $with_qty[] = $n . ' x' . $q; }
                if ($sk !== '') { $skus[] = $sk; }
            }
        }
        $raw = [
            'first_name'        => (string)($ctx['first_name'] ?? ''),
            'last_name'         => (string)($ctx['last_name']  ?? ''),
            'full_name'         => (string) ( $ctx['full_name'] ?? trim( (string)($ctx['first_name'] ?? '') . ' ' . (string)($ctx['last_name'] ?? '') ) ),
            'billing_full_name' => (string) ( $ctx['billing_full_name'] ?? '' ),
            'shipping_full_name'=> (string) ( $ctx['shipping_full_name'] ?? '' ),
            'email'             => (string)($ctx['email']   ?? ''),
            'phone'             => (string)($ctx['phone']   ?? ''),
            'billing_address'   => (string)($ctx['billing_address']  ?? ''),
            'shipping_address'  => (string)($ctx['shipping_address'] ?? ''),
            'billing_company'   => (string) ( $ctx['billing_company'] ?? '' ),
            'shipping_company'  => (string) ( $ctx['shipping_company'] ?? '' ),
            'customer_type'     => (string) ( $ctx['customer_type'] ?? '' ),
            'customer_type_label' => (string) ( $ctx['customer_type_label'] ?? '' ),
            'personal_tax_id'   => (string) ( $ctx['personal_tax_id'] ?? '' ),
            'company_tax_number'=> (string) ( $ctx['company_tax_number'] ?? '' ),
            'company_tax_office'=> (string) ( $ctx['company_tax_office'] ?? '' ),
            'company_name'      => (string) ( $ctx['company_name'] ?? '' ),
            'order_id'          => (string) ( $ctx['order_id'] ?? '' ),
            'order_number'      => (string) ( $ctx['order_number'] ?? '' ),
            'order_date'        => (string) ( $ctx['order_date'] ?? '' ),
            'order_datetime'    => (string) ( $ctx['order_datetime'] ?? '' ),
            'currency'          => (string) ( $ctx['currency'] ?? '' ),
            'payment_method'    => (string) ( $ctx['payment_method'] ?? '' ),
            'shipping_method'   => (string) ( $ctx['shipping_method'] ?? '' ),
            'coupon_codes'      => (string) ( $ctx['coupon_codes'] ?? '' ),
            'order_subtotal'    => (string) ( $ctx['order_subtotal'] ?? '' ),
            'discount_total'    => (string) ( $ctx['discount_total'] ?? '' ),
            'shipping_total'    => (string) ( $ctx['shipping_total'] ?? '' ),
            'fee_total'         => (string) ( $ctx['fee_total'] ?? '' ),
            'tax_total'         => (string) ( $ctx['tax_total'] ?? '' ),
            'site_url'          => (string) ( $ctx['site_url'] ?? home_url('/') ),
            'shop_name'         => (string) ( $ctx['shop_name'] ?? get_bloginfo('name') ),
            'seller_legal_name' => (string) ( $ctx['seller_legal_name'] ?? get_bloginfo('name') ),
            'seller_address'    => (string) ( $ctx['seller_address'] ?? '' ),
            'seller_phone'      => (string) ( $ctx['seller_phone'] ?? '' ),
            'seller_email'      => (string) ( $ctx['seller_email'] ?? '' ),
            'seller_tax_office' => (string) ( $ctx['seller_tax_office'] ?? '' ),
            'seller_tax_number' => (string) ( $ctx['seller_tax_number'] ?? '' ),
            'seller_mersis_number' => (string) ( $ctx['seller_mersis_number'] ?? '' ),
            'seller_website'    => (string) ( $ctx['seller_website'] ?? home_url('/') ),
            'seller_information'=> $this->seller_information_text( $ctx ),
            'buyer_information' => $this->buyer_information_text( $ctx ),
            'date'              => (string) ( $ctx['date'] ?? date_i18n('d.m.Y') ),
            'products'          => implode(', ', array_unique(array_filter($names))),
            'products_with_qty' => implode(', ', array_filter($with_qty)),
            'product_skus'      => implode(', ', array_unique(array_filter($skus))),
            'order_total'       => (string)($ctx['order_total'] ?? ''),
        ];
        $map = [];
        foreach ( $raw as $k => $v ) {
            $map[ $k ] = ( $v === '' ) ? '' : esc_html( $v );
        }

        $privacy_url = trim( (string)($ctx['privacy_url'] ?? '') );
        $text = preg_replace_callback( '/\{link:([^}]+)\}/', function( $m ) use ( $privacy_url ) {
            $label = esc_html( trim( $m[1] ) );
            if ( $privacy_url ) {
                return '<a href="' . esc_url( $privacy_url ) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
            }
            return $label;
        }, $text );

        $html_map = [
            'products_table'     => $this->products_table_html( (array) ( $ctx['products'] ?? [] ) ),
            'order_totals_table' => $this->order_totals_table_html( (array) ( $ctx['order_totals'] ?? [] ) ),
        ];

        return preg_replace_callback( '/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function($m) use ($map, $html_map) {
            $key = strtolower( $m[1] );
            if ( array_key_exists( $key, $html_map ) ) {
                return $html_map[ $key ];
            }
            // Unknown token → leave as-is. Known token → always substitute, even
            // when empty, so an empty field never leaves a literal "{{phone}}" in
            // the customer-facing agreement text.
            return array_key_exists( $key, $map ) ? $map[ $key ] : $m[0];
        }, $text );
    }

    private function products_table_html( array $products ): string {
        if ( empty( $products ) ) {
            return '';
        }

        $rows = '';
        foreach ( $products as $product ) {
            $details = '';
            foreach ( (array) ( $product['meta'] ?? [] ) as $meta ) {
                $label = trim( (string) ( $meta['label'] ?? '' ) );
                $value = trim( (string) ( $meta['value'] ?? '' ) );
                if ( '' !== $label && '' !== $value ) {
                    $details .= '<br><small>' . esc_html( $label ) . ': ' . esc_html( $value ) . '</small>';
                }
            }
            $sku = trim( (string) ( $product['sku'] ?? '' ) );
            if ( '' !== $sku ) {
                $details .= '<br><small>' . esc_html__( 'SKU', 'codela-commerce-toolkit' ) . ': ' . esc_html( $sku ) . '</small>';
            }

            $rows .= '<tr>'
                . '<td>' . esc_html( (string) ( $product['name'] ?? '' ) ) . $details . '</td>'
                . '<td>' . esc_html( (string) ( $product['qty'] ?? 1 ) ) . '</td>'
                . '<td>' . esc_html( (string) ( $product['unit_total'] ?? '' ) ) . '</td>'
                . '<td>' . esc_html( (string) ( $product['line_total'] ?? '' ) ) . '</td>'
                . '</tr>';
        }

        return '<table class="codela-contract-table"><thead><tr>'
            . '<th>' . esc_html__( 'Product', 'codela-commerce-toolkit' ) . '</th>'
            . '<th>' . esc_html__( 'Quantity', 'codela-commerce-toolkit' ) . '</th>'
            . '<th>' . esc_html__( 'Unit price', 'codela-commerce-toolkit' ) . '</th>'
            . '<th>' . esc_html__( 'Line total', 'codela-commerce-toolkit' ) . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    private function order_totals_table_html( array $totals ): string {
        if ( empty( $totals ) ) {
            return '';
        }

        $rows = '';
        foreach ( $totals as $total ) {
            $label = trim( (string) ( $total['label'] ?? '' ) );
            $value = trim( (string) ( $total['value'] ?? '' ) );
            if ( '' === $label || '' === $value ) {
                continue;
            }
            $rows .= '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
        }

        return '' === $rows ? '' : '<table class="codela-contract-totals"><tbody>' . $rows . '</tbody></table>';
    }

    private function format_address( array $parts ) {
        $country_code = strtoupper( trim( (string) ( $parts['country'] ?? '' ) ) );
        $state_code   = trim( (string) ( $parts['state'] ?? '' ) );
        $country_name = $country_code;
        $state_name   = $state_code;
        $countries    = function_exists( 'WC' ) && WC() && WC()->countries
            ? WC()->countries
            : ( class_exists( '\WC_Countries' ) ? new \WC_Countries() : null );
        if ( $countries ) {
            $country_list = method_exists( $countries, 'get_countries' ) ? (array) $countries->get_countries() : [];
            $country_name = (string) ( $country_list[ $country_code ] ?? $country_code );
            $states       = method_exists( $countries, 'get_states' ) ? (array) $countries->get_states( $country_code ) : [];
            $state_name   = (string) ( $states[ $state_code ] ?? $state_code );
        }

        $chunks = array_filter([
            trim( (string)($parts['address_1'] ?? '') . ' ' . (string)($parts['address_2'] ?? '') ),
            trim( (string) ( $parts['neighborhood'] ?? '' ) ),
            trim( (string) ( $parts['district'] ?? '' ) ),
            trim( (string)($parts['postcode'] ?? '') . ' ' . (string)($parts['city'] ?? '') ),
            trim( $state_name ),
            trim( $country_name ),
        ]);
        return implode( ', ', $chunks );
    }

    // â”€â”€ Blocks Checkout (Additional Checkout Fields) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function register_additional_checkout_fields() {
        static $done = false;
        if ( $done ) return;

        if ( ! did_action( 'init' ) ) return;
        if ( ! class_exists( 'WooCommerce' ) ) return;
        if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) return;
        if ( ! function_exists( 'codela_register_additional_checkout_field' ) ) return;
        if ( ! $this->checkout_page_uses_blocks() ) return;

        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;

        $done = true;
        $ms_enabled = ! empty( $s['ms_enabled'] );
        $ob_enabled = ! empty( $s['ob_enabled'] );

        $privacy_ctx = [ 'privacy_url' => trim( (string)($s['privacy_page_url'] ?? '') ) ];

        // One native checkbox per agreement (mirrors classic: MS + OB separately).
        // kvkk-blocks.js adds an expand toggle + the agreement text to each row.
        if ( $ms_enabled ) {
            $ms_label = trim( (string) ( $s['ms_accept_label'] ?? '' ) );
            if ( $ms_label === '' ) {
                $ms_label = __( 'I have read and accept the Distance Sales Agreement.', 'codela-commerce-toolkit' );
            }
            $ms_label = $this->checkout_agreement_label( $ms_label, ! empty( $s['ms_required'] ) );
            codela_register_additional_checkout_field( [
                'id'            => 'codela/ms_accept',
                'label'         => wp_strip_all_tags( $this->replace_tokens( $ms_label, $privacy_ctx ) ),
                'optionalLabel' => wp_strip_all_tags( $this->replace_tokens( $ms_label, $privacy_ctx ) ),
                'location'      => 'order',
                'type'          => 'checkbox',
                // Kept non-native-required so the requirement can be controlled
                // per document without WooCommerce validating during hydration.
                // Server-side place-order validation remains authoritative.
                'required'      => false,
                'sanitize_callback' => function( $value ) { return ! empty( $value ) ? 1 : 0; },
            ] );
        }

        if ( $ob_enabled ) {
            $ob_label = trim( (string) ( $s['ob_accept_label'] ?? '' ) );
            if ( $ob_label === '' ) {
                $ob_label = __( 'I have read and accept the Pre-Information Form.', 'codela-commerce-toolkit' );
            }
            $ob_label = $this->checkout_agreement_label( $ob_label, ! empty( $s['ob_required'] ) );
            codela_register_additional_checkout_field( [
                'id'            => 'codela/ob_accept',
                'label'         => wp_strip_all_tags( $this->replace_tokens( $ob_label, $privacy_ctx ) ),
                'optionalLabel' => wp_strip_all_tags( $this->replace_tokens( $ob_label, $privacy_ctx ) ),
                'location'      => 'order',
                'type'          => 'checkbox',
                'required'      => false,
                'sanitize_callback' => function( $value ) { return ! empty( $value ) ? 1 : 0; },
            ] );
        }

        $comm_bundle = $this->get_checkout_communication_bundle();
        if ( ! empty( $s['comm_enabled'] ) && ! empty( $comm_bundle['pairs'] ) ) {
            foreach ( array_keys( (array) $comm_bundle['purposes'] ) as $scope ) {
                $scope = sanitize_key( (string) $scope );
                $comm_label = trim(
                    $this->checkout_communication_label( $comm_bundle, $scope )
                    . ' '
                    . $this->checkout_communication_note()
                );
                codela_register_additional_checkout_field( [
                    'id'       => 'codela/comm_' . $scope,
                    'label'    => wp_strip_all_tags( $comm_label ),
                    'location' => 'order',
                    'type'     => 'checkbox',
                    'required' => false,
                    'sanitize_callback' => function( $value ) { return ! empty( $value ) ? 1 : 0; },
                ] );
            }
        }
    }

    public function blocks_validate_and_save( $order, $request = null ) {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;
        $ms_enabled   = ! empty( $s['ms_enabled'] );
        $ob_enabled   = ! empty( $s['ob_enabled'] );
        $ms_required  = ! empty( $s['ms_required'] );
        $ob_required  = ! empty( $s['ob_required'] );
        $has_legal    = $ms_enabled || $ob_enabled;
        $comm_bundle  = $this->get_checkout_communication_bundle();
        $has_optional = ! empty( $s['comm_enabled'] ) && ! empty( $comm_bundle['pairs'] );
        if ( ! $has_legal && ! $has_optional ) {
            return;
        }

        $is_place_order = false;
        if ( $request instanceof \WP_REST_Request ) {
            $pm = $request->get_param( 'payment_method' );
            if ( is_string( $pm ) && $pm !== '' ) $is_place_order = true;
        }
        if ( ! $is_place_order && '' !== sanitize_text_field( wp_unslash( $_POST['payment_method'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this checkout hook.
            $is_place_order = true;
        }

        // Read the submitted values from the REQUEST first — at this hook the
        // additional fields are not yet written to the order, so reading from the
        // order returns empty and the validation would wrongly fail even when the
        // shopper ticked the switches. Fall back to order meta (e.g. the *_meta
        // hook, where $request is null but the value is persisted by then).
        $req_fields = ( $request instanceof \WP_REST_Request ) ? $request->get_param( 'additional_fields' ) : null;
        $req_fields = is_array( $req_fields ) ? $req_fields : [];
        $has_value_fn = function_exists( 'codela_get_additional_checkout_field_value' );

        $read_field = function ( $key ) use ( $req_fields, $order, $has_value_fn ) {
            if ( array_key_exists( $key, $req_fields ) ) {
                return $req_fields[ $key ];
            }
            return $has_value_fn ? codela_get_additional_checkout_field_value( $key, $order, 'other' ) : null;
        };

        $ms_val = $ms_enabled ? $read_field( 'codela/ms_accept' ) : null;
        $ob_val = $ob_enabled ? $read_field( 'codela/ob_accept' ) : null;

        $ms_yes = $ms_enabled ? ( ! empty( $ms_val ) ? 'yes' : 'no' ) : '';
        $ob_yes = $ob_enabled ? ( ! empty( $ob_val ) ? 'yes' : 'no' ) : '';

        $all_accepted = ( ! $ms_enabled || $ms_yes === 'yes' ) && ( ! $ob_enabled || $ob_yes === 'yes' );
        $consent_yes  = $has_legal ? ( $all_accepted ? 'yes' : 'no' ) : '';
        $missing_required_ms = $ms_enabled && $ms_required && $ms_yes !== 'yes';
        $missing_required_ob = $ob_enabled && $ob_required && $ob_yes !== 'yes';

        if ( $is_place_order && ( $missing_required_ms || $missing_required_ob ) ) {
            if ( $missing_required_ms ) {
                $message = __( 'Please confirm the Distance Sales Agreement to continue.', 'codela-commerce-toolkit' );
            } else {
                $message = __( 'Please confirm the Pre-Information Form to continue.', 'codela-commerce-toolkit' );
            }
            // On block checkout this hook runs inside the Store API: a plain
            // \Exception becomes a 500 "unknown server error". RouteException is the
            // documented way to surface a clean 400 validation notice to the shopper.
            if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                    'codela_legal_consent_required', esc_html( $message ), 400
                );
            }
            throw new \Exception( esc_html( $message ) );
        }

        // Both Store API hooks can run while the checkout draft is still being
        // edited. Never freeze a legal archive before the final place-order call.
        if ( ! $is_place_order ) {
            return;
        }

        $accepted_at = current_time( 'mysql' );
        $order_id    = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
        $legal_meta  = [
            '_codela_kvkk_consent'         => $consent_yes,
            '_codela_ms_accept'            => $ms_yes,
            '_codela_ob_accept'            => $ob_yes,
            '_codela_ms_accepted_at'       => $ms_yes === 'yes' ? $accepted_at : '',
            '_codela_ob_accepted_at'       => $ob_yes === 'yes' ? $accepted_at : '',
            '_codela_kvkk_text_version'    => (int) ( $s['text_version'] ?? 1 ),
            '_codela_kvkk_accepted_at'     => $consent_yes === 'yes' ? $accepted_at : '',
            '_codela_kvkk_ip'              => $this->get_request_ip(),
            '_codela_kvkk_user_agent'      => $this->get_request_user_agent(),
            '_codela_kvkk_evidence_status' => $has_legal ? ( $consent_yes === 'yes' ? 'accepted' : 'rejected' ) : 'unknown',
            '_codela_ms_evidence_status'   => $ms_enabled ? ( $ms_yes === 'yes' ? 'accepted' : 'rejected' ) : '',
            '_codela_ob_evidence_status'   => $ob_enabled ? ( $ob_yes === 'yes' ? 'accepted' : 'rejected' ) : '',
            '_codela_kvkk_consent_source'  => 'checkout_blocks',
        ];
        foreach ( $legal_meta as $meta_key => $meta_value ) {
            $this->update_order_meta_once( $order, $order_id, $meta_key, $meta_value );
        }

        $comm_choices    = [];
        $granted_choices = [];
        if ( $has_optional ) {
            $has_current_fields = false;
            foreach ( array_keys( (array) $comm_bundle['purposes'] ) as $scope ) {
                $scope = sanitize_key( (string) $scope );
                $value = $read_field( 'codela/comm_' . $scope );
                if ( null !== $value ) {
                    $has_current_fields = true;
                }
                $comm_choices[ $scope ] = ! empty( $value ) ? 'yes' : 'no';
            }

            if ( ! $has_current_fields ) {
                // Backward-compatible read for a Store API request created by a cached checkout.
                $legacy_value = $read_field( 'codela/comm_optional' );
                if ( ! empty( $legacy_value ) ) {
                    foreach ( array_keys( $comm_choices ) as $scope ) {
                        $comm_choices[ $scope ] = 'yes';
                    }
                }
            }

            $comm_meta = [];
            $this->add_checkout_communication_meta( $comm_meta, $comm_bundle, $comm_choices, $this->checkout_privacy_url( $s ) );
            foreach ( $comm_meta as $meta_key => $meta_value ) {
                $order->update_meta_data( $meta_key, $meta_value );
            }
        }

        // The final Store API processed hook captures the immutable body after
        // shipping, totals, item options and third-party checkout fields settle.
        $order->save();
        if ( $has_optional ) {
            $granted_choices = array_filter(
                $comm_choices,
                static function( $status ): bool {
                    return 'yes' === $status;
                }
            );
        }
        if ( ! empty( $granted_choices ) ) {
            $this->queue_consent_sync_communication_preferences(
                $order,
                [],
                'checkout_blocks',
                $granted_choices
            );
        }

        static $logged_evidence = [];
        $log_key = $order_id . '|' . $consent_yes . '|' . $ms_yes . '|' . $ob_yes;
        if ( $has_legal && empty( $logged_evidence[ $log_key ] ) && function_exists( 'codela_log' ) ) {
            codela_log( 'kvkk', $consent_yes === 'yes' ? 'consent_yes' : 'consent_no', $order_id, [
                'consent'                 => $consent_yes,
                'distance_sales_agreement' => $ms_yes,
                'pre_information_form'    => $ob_yes,
                'version'                 => (int) ( $s['text_version'] ?? 1 ),
                'user_id'                 => get_current_user_id(),
                'source'                  => 'checkout_blocks',
            ] );
            $logged_evidence[ $log_key ] = true;
        }
    }

    private function apply_canvas_communication_consent_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_kvkk_communication_consent_state',
                __( 'Communication consent action requires a valid target state.', 'codela-commerce-toolkit' )
            );
        }

        return new \WP_Error(
            'kvkk_global_comm_consent_disabled',
            __( 'Communication consent state cannot be changed globally. Use the order communication preferences action so the consent is recorded per customer/order.', 'codela-commerce-toolkit' )
        );
    }

    public function handle_canvas_communication_consent_state_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Communication consent action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_communication_consent_state( $target_state );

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
                /* translators: %s: target communication consent state. */
                __( 'Communication consent state changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    private function apply_canvas_order_consent( int $order_id, string $target_consent ) {
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( ! $order ) {
            return new \WP_Error( 'kvkk_order_not_found', __( 'The linked order could not be found for the KVKK consent action.', 'codela-commerce-toolkit' ) );
        }

        $target_consent = sanitize_key( $target_consent );
        if ( ! in_array( $target_consent, [ 'yes', 'no' ], true ) ) {
            return new \WP_Error( 'kvkk_invalid_order_consent', __( 'Order consent action requires a yes or no value.', 'codela-commerce-toolkit' ) );
        }

        // A workflow may annotate or react to evidence, but it cannot create,
        // revoke or rewrite a customer's historical checkout declaration.
        return new \WP_Error(
            'kvkk_legal_evidence_immutable',
            __( 'Recorded order agreement evidence is immutable and cannot be changed by canvas automation.', 'codela-commerce-toolkit' )
        );
    }

    public function handle_canvas_order_consent_action( array $node, string $event, array $payload ) : void {
        $event_payload   = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload   = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id        = absint( $order_payload['id'] ?? 0 );
        $target_consent  = sanitize_key( (string) ( $node['target_consent'] ?? '' ) );

        if ( $order_id <= 0 || '' === $target_consent ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', __( 'Order KVKK consent action requires an order payload and target consent.', 'codela-commerce-toolkit' ) );
            return;
        }

        $result = $this->apply_canvas_order_consent( $order_id, $target_consent );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        /* translators: %s: dynamic value. */
        \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'success', sprintf( __( 'Order privacy consent changed to %s.', 'codela-commerce-toolkit' ), $target_consent ) );
    }

    private function apply_canvas_order_communication_preferences( int $order_id, string $sms, string $email, string $whatsapp ) {
        $settings = $this->get_settings();
        if ( empty( $settings['comm_enabled'] ) ) {
            return new \WP_Error( 'kvkk_comm_disabled', __( 'Communication permissions are disabled in the KVKK module settings.', 'codela-commerce-toolkit' ) );
        }

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( ! $order ) {
            return new \WP_Error( 'kvkk_order_not_found', __( 'The linked order could not be found for the communication preferences action.', 'codela-commerce-toolkit' ) );
        }

        foreach ( [ $sms, $email, $whatsapp ] as $value ) {
            if ( ! in_array( $value, [ 'yes', 'no' ], true ) ) {
                return new \WP_Error( 'kvkk_invalid_comm_preference', __( 'Communication preferences action requires yes or no values for SMS, email and WhatsApp.', 'codela-commerce-toolkit' ) );
            }
        }

        $order->update_meta_data( '_codela_comm_sms', $sms );
        $order->update_meta_data( '_codela_comm_email', $email );
        $order->update_meta_data( '_codela_comm_whatsapp', $whatsapp );
        foreach ( [
            '_codela_comm_sms_revoked_at'      => $sms,
            '_codela_comm_email_revoked_at'    => $email,
            '_codela_comm_whatsapp_revoked_at' => $whatsapp,
        ] as $meta_key => $value ) {
            if ( $value === 'no' ) {
                $order->update_meta_data( $meta_key, current_time( 'mysql' ) );
                $order->update_meta_data( str_replace( '_at', '_ip', $meta_key ), $this->get_request_ip() );
                $order->update_meta_data( str_replace( '_at', '_ua', $meta_key ), $this->get_request_user_agent() );
            }
        }
        $order->save();
        $this->queue_consent_sync_communication_preferences(
            $order,
            [
                'sms'      => $sms,
                'email'    => $email,
                'whatsapp' => $whatsapp,
            ],
            'canvas'
        );

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: dynamic value. */
                    __( 'Codela KVKK: communication preferences updated by canvas automation (SMS: %1$s, Email: %2$s, WhatsApp: %3$s).', 'codela-commerce-toolkit' ),
                    $sms,
                    $email,
                    $whatsapp
                )
            );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'kvkk', 'canvas_order_comm_preferences_changed', $order_id, [
                'title'    => __( 'Order communication preferences updated', 'codela-commerce-toolkit' ),
                'severity' => 'success',
                'category' => 'order',
                'status'   => 'updated',
                'consents' => [
                    'sms'      => $sms,
                    'email'    => $email,
                    'whatsapp' => $whatsapp,
                ],
            ] );
        }

        return true;
    }

    public function handle_canvas_order_communication_preferences_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $sms           = sanitize_key( (string) ( $node['sms_consent'] ?? '' ) );
        $email         = sanitize_key( (string) ( $node['email_consent'] ?? '' ) );
        $whatsapp      = sanitize_key( (string) ( $node['whatsapp_consent'] ?? '' ) );

        if ( $order_id <= 0 || '' === $sms || '' === $email || '' === $whatsapp ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', __( 'Communication preferences action requires an order payload and all three consent fields.', 'codela-commerce-toolkit' ) );
            return;
        }

        $result = $this->apply_canvas_order_communication_preferences( $order_id, $sms, $email, $whatsapp );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            /* translators: %s: dynamic value. */
            sprintf( __( 'Order communication preferences updated (SMS: %1$s, Email: %2$s, WhatsApp: %3$s).', 'codela-commerce-toolkit' ), $sms, $email, $whatsapp )
        );
    }

    /**
     * Suggest clear, editable privacy-policy language in WordPress core.
     */
    public function add_privacy_policy_content(): void {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        $paragraphs = [
            __( 'When agreement documents are enabled, the plugin records the customer choices, document versions, order and buyer information used in the documents, timestamps, and technical evidence such as the IP address and browser user agent. Immutable agreement snapshots and derived PDF files may contain the order, seller, buyer, address, contact, TCKN/VKN or other invoice information configured by the store.', 'codela-commerce-toolkit' ),
            __( 'Live checkout previews are processed on the store server and are not stored by the preview request. Agreement records are stored with the related WooCommerce order. Optional communication choices and their later revocation evidence may also be stored with that order.', 'codela-commerce-toolkit' ),
            __( 'The WordPress personal-data exporter includes these order records. The eraser removes direct technical identifiers where possible, but archived agreement documents are retained as part of the order legal record. Store owners should document their lawful basis and retention period and should obtain legal advice appropriate to their business.', 'codela-commerce-toolkit' ),
            __( 'PDF-only legacy agreement files are added to the WordPress personal data export ZIP after their integrity is verified.', 'codela-commerce-toolkit' ),
            __( 'No agreement data is sent to an external service by default. If the store owner enables a separate consent-registry adapter, the configured provider and its privacy terms also apply.', 'codela-commerce-toolkit' ),
        ];
        $content = '';
        foreach ( $paragraphs as $paragraph ) {
            $content .= '<p>' . esc_html( $paragraph ) . '</p>';
        }

        wp_add_privacy_policy_content(
            __( 'Codela agreement documents and optional permissions', 'codela-commerce-toolkit' ),
            wp_kses_post( $content )
        );
    }

    /**
     * Return legacy KVKK activity rows that may still contain direct PII.
     *
     * New activity rows intentionally omit these values; canonical evidence
     * remains on the WooCommerce order where WordPress privacy tools can handle
     * it consistently.
     *
     * @return array<int,array<string,mixed>>
     */
    private function privacy_log_rows( int $order_id ): array {
        global $wpdb;

        $this->privacy_log_read_failed = false;
        if ( $order_id <= 0 || ! isset( $wpdb->prefix ) ) {
            return [];
        }

        $table = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_logs';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads the plugin's own activity table for the WordPress privacy API.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, event, data, created_at FROM {$table} WHERE module = %s AND object_id = %d ORDER BY id ASC",
                'kvkk',
                $order_id
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            $this->privacy_log_read_failed = true;
            return [];
        }

        return $rows;
    }

    /**
     * A log linked to an order does not necessarily describe the customer.
     * For example, historical document-access rows can contain an employee's
     * IP address. Only rows with an explicit customer identity or a checkout
     * consent event are treated as belonging to the privacy-request subject.
     *
     * @param array<string,mixed> $row
     * @param array<string,mixed> $payload
     */
    private function privacy_log_belongs_to_subject(
        array $row,
        array $payload,
        string $email_address,
        int $customer_id
    ): bool {
        $subject_marker = sanitize_key( (string) ( $payload['privacy_subject'] ?? '' ) );
        if ( in_array( $subject_marker, [ 'admin', 'employee', 'staff', 'system' ], true ) ) {
            return false;
        }
        $actor = sanitize_key( (string) ( $payload['actor'] ?? '' ) );
        if ( in_array( $actor, [ 'admin', 'administrator', 'employee', 'staff', 'system' ], true ) ) {
            return false;
        }
        if ( in_array( $subject_marker, [ 'buyer', 'customer', 'guest' ], true ) ) {
            return true;
        }

        $subject_email = strtolower( sanitize_email( $email_address ) );
        $payload_email = strtolower( sanitize_email( (string) ( $payload['email'] ?? '' ) ) );
        if ( '' !== $payload_email && ! hash_equals( $subject_email, $payload_email ) ) {
            return false;
        }
        if ( '' !== $payload_email ) {
            // A matching address remains authoritative when an old order has
            // since been detached from, or moved between, WordPress accounts.
            return true;
        }

        $payload_user_id = absint( $payload['user_id'] ?? 0 );
        if ( $payload_user_id > 0 ) {
            return $customer_id > 0 && $payload_user_id === $customer_id;
        }
        if ( in_array( $actor, [ 'buyer', 'customer', 'guest' ], true ) ) {
            return true;
        }

        return in_array(
            sanitize_key( (string) ( $row['event'] ?? '' ) ),
            [ 'consent_yes', 'consent_no' ],
            true
        );
    }

    /**
     * @param mixed $raw
     * @return array<string,mixed>
     */
    private function privacy_decode_log_payload( $raw, bool &$valid ): array {
        if ( is_array( $raw ) ) {
            $valid = true;
            return $raw;
        }
        if ( '' === $raw || null === $raw ) {
            $valid = true;
            return [];
        }
        if ( ! is_string( $raw ) ) {
            $valid = false;
            return [];
        }

        $decoded = json_decode( $raw, true );
        $valid   = JSON_ERROR_NONE === json_last_error() && is_array( $decoded );

        return $valid ? $decoded : [];
    }

    /**
     * @return array<int,array{name:string,value:string}>
     */
    private function privacy_log_export_items(
        int $order_id,
        string $email_address,
        int $customer_id
    ): array {
        $items      = [];
        $key_labels = [
            'email'      => __( 'Email', 'codela-commerce-toolkit' ),
            'ip'         => __( 'IP address', 'codela-commerce-toolkit' ),
            'user_agent' => __( 'Browser user agent', 'codela-commerce-toolkit' ),
            'user_id'    => __( 'User ID', 'codela-commerce-toolkit' ),
        ];

        $rows        = $this->privacy_log_rows( $order_id );
        $read_failed = $this->privacy_log_read_failed;
        foreach ( $rows as $row ) {
            $payload_valid = false;
            $payload = $this->privacy_decode_log_payload( $row['data'] ?? '', $payload_valid );
            if ( ! $payload_valid ) {
                $read_failed = true;
                continue;
            }
            if ( ! $this->privacy_log_belongs_to_subject( $row, $payload, $email_address, $customer_id ) ) {
                continue;
            }

            foreach ( $key_labels as $key => $label ) {
                $value = sanitize_text_field( (string) ( $payload[ $key ] ?? '' ) );
                if ( '' === $value ) {
                    continue;
                }
                $items[] = [
                    'name'  => sprintf(
                        /* translators: 1: activity event, 2: date, 3: personal-data field. */
                        __( 'Activity %1$s (%2$s) — %3$s', 'codela-commerce-toolkit' ),
                        sanitize_key( (string) ( $row['event'] ?? '' ) ),
                        sanitize_text_field( (string) ( $row['created_at'] ?? '' ) ),
                        $label
                    ),
                    'value' => $value,
                ];
            }
        }
        if ( $read_failed ) {
            $items[] = [
                'name'  => __( 'Legacy activity log', 'codela-commerce-toolkit' ),
                'value' => __( 'Some legacy activity records could not be read. The store administrator should retry the export and inspect the Codela activity log.', 'codela-commerce-toolkit' ),
            ];
        }

        return $items;
    }

    private function privacy_log_has_retained_data(
        int $order_id,
        string $email_address,
        int $customer_id
    ): bool {
        $rows = $this->privacy_log_rows( $order_id );
        if ( $this->privacy_log_read_failed ) {
            return true;
        }

        foreach ( $rows as $row ) {
            $payload_valid = false;
            $payload = $this->privacy_decode_log_payload( $row['data'] ?? '', $payload_valid );
            if ( ! $payload_valid ) {
                return true;
            }
            if (
                $this->privacy_log_belongs_to_subject( $row, $payload, $email_address, $customer_id )
            ) {
                // The event name and timestamp remain legal/audit evidence even
                // after direct identifiers in the payload are redacted.
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{changed:bool,failed:bool}
     */
    private function privacy_redact_log_personal_data(
        int $order_id,
        string $email_address,
        int $customer_id
    ): array {
        global $wpdb;

        $changed = false;
        $table   = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_logs';
        $rows    = $this->privacy_log_rows( $order_id );
        $failed  = $this->privacy_log_read_failed;
        foreach ( $rows as $row ) {
            $payload_valid = false;
            $payload = $this->privacy_decode_log_payload( $row['data'] ?? '', $payload_valid );
            if ( ! $payload_valid ) {
                $failed = true;
                continue;
            }
            if ( ! $this->privacy_log_belongs_to_subject( $row, $payload, $email_address, $customer_id ) ) {
                continue;
            }

            $row_changed = false;
            foreach ( [ 'email', 'ip', 'user_agent', 'user_id' ] as $key ) {
                if ( array_key_exists( $key, $payload ) ) {
                    unset( $payload[ $key ] );
                    $row_changed = true;
                }
            }
            if ( $row_changed && empty( $payload['privacy_subject'] ) ) {
                // Preserve a non-identifying ownership marker so a later
                // erasure pass can still report retained audit evidence.
                $payload['privacy_subject'] = 'customer';
            }
            if ( ! $row_changed ) {
                continue;
            }

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Redacts direct identifiers from the plugin's own activity table for the WordPress privacy API.
            $updated = $wpdb->update(
                $table,
                [ 'data' => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ],
                [ 'id' => absint( $row['id'] ?? 0 ) ],
                [ '%s' ],
                [ '%d' ]
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( false === $updated ) {
                $failed = true;
            } else {
                $changed = true;
            }
        }

        if ( $changed && function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }

        return [
            'changed' => $changed,
            'failed'  => $failed,
        ];
    }

    /**
     * Whether an order still contains agreement or communication-consent
     * evidence that the privacy eraser must report as legally retained.
     *
     * @param mixed $order
     */
    private function privacy_order_has_retained_data( $order ): bool {
        foreach ( [
            '_codela_kvkk_consent',
            '_codela_ms_accept',
            '_codela_ob_accept',
            '_codela_kvkk_text_version',
            '_codela_kvkk_accepted_at',
            '_codela_kvkk_buyer_data_status',
            '_codela_kvkk_buyer_mapping_hash',
            '_codela_comm_sms',
            '_codela_comm_email',
            '_codela_comm_whatsapp',
            '_codela_comm_optional',
            '_codela_comm_choices',
            '_codela_comm_purposes',
            '_codela_comm_channels',
            '_codela_comm_consent_labels',
            '_codela_comm_consent_version',
            '_codela_comm_choice_recorded_at',
            '_codela_comm_accepted_at',
            '_codela_comm_sms_revoked_at',
            '_codela_comm_email_revoked_at',
            '_codela_comm_whatsapp_revoked_at',
        ] as $meta_key ) {
            $value = $this->get_order_meta_raw( $order, $meta_key );
            if (
                ( is_array( $value ) && ! empty( $value ) )
                || ( ! is_array( $value ) && '' !== trim( (string) $value ) )
            ) {
                return true;
            }
        }

        foreach ( array_keys( $this->contract_documents() ) as $document_key ) {
            $record = $this->resolve_document_record( $order, $document_key );
            if (
                ! is_wp_error( $record )
                && (
                    'missing' !== ( $record['availability'] ?? 'missing' )
                    || 'unknown' !== ( $record['evidence'] ?? 'unknown' )
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Add protected PDF-only legacy agreements to WordPress core's personal
     * data ZIP. Exporter callbacks can return name/value pairs only, so this
     * post-generation hook is the safe binary attachment point.
     */
    public function attach_pdf_only_archives_to_privacy_export(
        string $archive_pathname,
        string $_archive_url,
        string $_html_report_pathname,
        int $request_id,
        string $_json_report_pathname
    ): void {
        if (
            ! class_exists( '\ZipArchive' )
            || ! function_exists( 'wp_get_user_request' )
            || ! function_exists( 'wp_privacy_exports_dir' )
            || ! function_exists( 'wc_get_orders' )
            || ! function_exists( 'wc_get_order' )
        ) {
            return;
        }

        $request = wp_get_user_request( $request_id );
        if (
            ! $request
            || 'export_personal_data' !== (string) $request->action_name
            || ! is_email( (string) $request->email )
        ) {
            return;
        }
        $request_email = strtolower( sanitize_email( (string) $request->email ) );

        $exports_directory = realpath( wp_privacy_exports_dir() );
        $archive_path      = realpath( $archive_pathname );
        if (
            false === $exports_directory
            || false === $archive_path
            || wp_normalize_path( dirname( $archive_path ) )
                !== rtrim( wp_normalize_path( $exports_directory ), '/' )
        ) {
            return;
        }

        $pdf_service = $this->pdf_service();
        if ( ! $pdf_service ) {
            return;
        }

        $zip = new \ZipArchive();
        if ( true !== $zip->open( $archive_path ) ) {
            return;
        }

        $added    = [];
        $manifest = [
            'version'      => 1,
            'generated_at' => gmdate( 'c' ),
            'documents'    => [],
        ];
        try {
            $order_ids = wc_get_orders(
                [
                    'billing_email' => $request_email,
                    'limit'         => -1,
                    'return'        => 'ids',
                    'orderby'       => 'ID',
                    'order'         => 'ASC',
                ]
            );
            $order_ids = is_array( $order_ids )
                ? array_values( array_unique( array_map( 'absint', $order_ids ) ) )
                : [];

            foreach ( $order_ids as $order_id ) {
                $order = $order_id > 0 ? wc_get_order( $order_id ) : false;
                if ( ! $order ) {
                    continue;
                }
                $order_email = method_exists( $order, 'get_billing_email' )
                    ? strtolower( sanitize_email( (string) $order->get_billing_email() ) )
                    : '';
                if ( '' === $order_email || ! hash_equals( $request_email, $order_email ) ) {
                    continue;
                }

                foreach ( array_keys( $this->contract_documents() ) as $document_key ) {
                    $record = $this->resolve_document_record( $order, $document_key );
                    if (
                        is_wp_error( $record )
                        || '' !== trim( (string) ( $record['snapshot'] ?? '' ) )
                        || empty( $record['pdf_record'] )
                    ) {
                        continue;
                    }

                    $manifest_row = [
                        'order_id'     => $order_id,
                        'document'     => sanitize_key( (string) $document_key ),
                        'availability' => sanitize_key( (string) ( $record['availability'] ?? 'missing' ) ),
                        'sha256'       => sanitize_text_field(
                            (string) ( $record['pdf_record']['sha256'] ?? $record['pdf_record']['pdf_sha256'] ?? '' )
                        ),
                        'bytes'        => absint(
                            $record['pdf_record']['bytes'] ?? $record['pdf_record']['pdf_size'] ?? 0
                        ),
                        'status'       => 'not_added',
                    ];
                    if ( 'available' !== $manifest_row['availability'] ) {
                        $manifest_row['status'] = 'integrity_check_failed';
                        $manifest['documents'][] = $manifest_row;
                        continue;
                    }

                    $path = $pdf_service->stream_path(
                        $order,
                        $this->pdf_renderer_record( $record )
                    );
                    if ( is_wp_error( $path ) || ! is_string( $path ) || ! is_readable( $path ) ) {
                        $manifest_row['status'] = 'artifact_unavailable';
                        $manifest['documents'][] = $manifest_row;
                        continue;
                    }

                    $verified_path = realpath( $path );
                    $size          = false !== $verified_path ? filesize( $verified_path ) : false;
                    if ( false === $verified_path || false === $size || $size < 256 ) {
                        $manifest_row['status'] = 'artifact_unavailable';
                        $manifest['documents'][] = $manifest_row;
                        continue;
                    }

                    $entry_name = sprintf(
                        'codela-agreements/order-%d/%s.pdf',
                        $order_id,
                        sanitize_file_name( (string) $document_key )
                    );
                    if ( isset( $added[ $entry_name ] ) ) {
                        $manifest_row['status'] = 'duplicate';
                    } elseif ( ! $zip->addFile( $verified_path, $entry_name ) ) {
                        $manifest_row['status'] = 'archive_write_failed';
                    } else {
                        $added[ $entry_name ] = true;
                        $manifest_row['status'] = 'included';
                        $manifest_row['entry'] = $entry_name;
                        if ( method_exists( $zip, 'setCompressionName' ) ) {
                            $zip->setCompressionName( $entry_name, \ZipArchive::CM_STORE );
                        }
                    }
                    $manifest['documents'][] = $manifest_row;
                }
            }
        } catch ( \Throwable $exception ) {
            $manifest['error'] = 'runtime';
            $this->debug_log(
                'privacy_pdf_attachment_failed',
                [ 'error' => sanitize_key( $exception->getCode() ? (string) $exception->getCode() : 'runtime' ) ]
            );
        }

        if ( ! empty( $manifest['documents'] ) || ! empty( $manifest['error'] ) ) {
            $zip->addFromString(
                'codela-agreements/manifest.json',
                (string) wp_json_encode(
                    $manifest,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                )
            );
        }
        if ( ! $zip->close() ) {
            $this->debug_log( 'privacy_pdf_attachment_failed', [ 'error' => 'archive_close' ] );
        }
    }

    public function register_privacy_exporter( array $exporters ) : array {
        $exporters['codela-kvkk'] = [
            'exporter_friendly_name' => __( 'Codela KVKK consent records', 'codela-commerce-toolkit' ),
            'callback'               => [ $this, 'privacy_exporter' ],
        ];
        return $exporters;
    }

    public function register_privacy_eraser( array $erasers ) : array {
        $erasers['codela-kvkk'] = [
            'eraser_friendly_name' => __( 'Codela KVKK consent records', 'codela-commerce-toolkit' ),
            'callback'             => [ $this, 'privacy_eraser' ],
        ];
        return $erasers;
    }

    public function privacy_exporter( string $email_address, int $page = 1 ) : array {
        if ( ! function_exists( 'wc_get_orders' ) || ! is_email( $email_address ) ) {
            return [ 'data' => [], 'done' => true ];
        }

        $limit  = 20;
        $orders = wc_get_orders( [
            'billing_email' => $email_address,
            'limit'         => $limit,
            'page'          => max( 1, $page ),
            'return'        => 'objects',
        ] );

        $data = [];
        foreach ( $orders as $order ) {
            if ( ! $order || ! method_exists( $order, 'get_id' ) ) continue;
            $order_id = (int) $order->get_id();

            $items = [
                [ 'name' => __( 'Order ID', 'codela-commerce-toolkit' ), 'value' => '#' . $order_id ],
                [ 'name' => __( 'Overall legal consent', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_kvkk_consent' ) ],
                [ 'name' => __( 'Distance Sales Agreement acceptance', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_ms_accept' ) ],
                [ 'name' => __( 'Pre-Information Form acceptance', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_ob_accept' ) ],
                [ 'name' => __( 'Text Version', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_kvkk_text_version' ) ],
                [ 'name' => __( 'Consent Date', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_kvkk_accepted_at' ) ],
                [ 'name' => __( 'Consent IP', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_kvkk_ip' ) ],
                [ 'name' => __( 'Consent User Agent', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_kvkk_user_agent' ) ],
                [ 'name' => __( 'Buyer data resolution status', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_kvkk_buyer_data_status' ) ],
                [ 'name' => __( 'Buyer field mapping fingerprint', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_kvkk_buyer_mapping_hash' ) ],
                [ 'name' => __( 'SMS consent', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_comm_sms' ) ],
                [ 'name' => __( 'Email consent', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_comm_email' ) ],
                [ 'name' => __( 'WhatsApp consent', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_comm_whatsapp' ) ],
                [ 'name' => __( 'Optional communication purpose choices', 'codela-commerce-toolkit' ), 'value' => $this->get_order_communication_choice_summary( $order ) ],
                [ 'name' => __( 'Optional communication consent version', 'codela-commerce-toolkit' ), 'value' => $this->get_order_meta_value( $order, '_codela_comm_consent_version' ) ],
            ];
            foreach ( [ 'sms' => 'SMS', 'email' => 'Email', 'whatsapp' => 'WhatsApp' ] as $channel => $channel_label ) {
                $items[] = [
                    /* translators: %s: communication channel. */
                    'name'  => sprintf( __( '%s consent revoked at', 'codela-commerce-toolkit' ), $channel_label ),
                    'value' => $this->get_order_meta_value( $order, '_codela_comm_' . $channel . '_revoked_at' ),
                ];
                $items[] = [
                    /* translators: %s: communication channel. */
                    'name'  => sprintf( __( '%s consent revocation IP', 'codela-commerce-toolkit' ), $channel_label ),
                    'value' => $this->get_order_meta_value( $order, '_codela_comm_' . $channel . '_revoked_ip' ),
                ];
                $items[] = [
                    /* translators: %s: communication channel. */
                    'name'  => sprintf( __( '%s consent revocation user agent', 'codela-commerce-toolkit' ), $channel_label ),
                    'value' => $this->get_order_meta_value( $order, '_codela_comm_' . $channel . '_revoked_ua' ),
                ];
            }
            $customer_id = method_exists( $order, 'get_customer_id' )
                ? absint( $order->get_customer_id() )
                : 0;
            $items = array_merge(
                $items,
                $this->privacy_log_export_items( $order_id, $email_address, $customer_id )
            );

            $availability_labels = [
                'available'        => __( 'Archived document available', 'codela-commerce-toolkit' ),
                'integrity_failed' => __( 'Archive integrity check failed', 'codela-commerce-toolkit' ),
                'missing'          => __( 'Archived document unavailable', 'codela-commerce-toolkit' ),
            ];
            $evidence_labels = [
                'accepted'                => __( 'Accepted', 'codela-commerce-toolkit' ),
                'rejected'                => __( 'Rejected', 'codela-commerce-toolkit' ),
                'unknown'                 => __( 'Acceptance evidence unavailable', 'codela-commerce-toolkit' ),
                'administrative_override' => __( 'Administrative override', 'codela-commerce-toolkit' ),
            ];
            foreach ( array_keys( $this->contract_documents() ) as $document_key ) {
                $record = $this->resolve_document_record( $order, $document_key );
                if (
                    is_wp_error( $record )
                    || (
                        'missing' === ( $record['availability'] ?? 'missing' )
                        && 'unknown' === ( $record['evidence'] ?? 'unknown' )
                    )
                ) {
                    continue;
                }

                $title        = (string) $record['title'];
                $pdf_record   = is_array( $record['pdf_record'] ?? null ) ? $record['pdf_record'] : [];
                $archive_hash = (string) ( $record['snapshot_hash'] ?? '' );
                $snapshot     = (string) ( $record['snapshot'] ?? '' );
                if ( '' === $archive_hash ) {
                    $archive_hash = (string) ( $pdf_record['sha256'] ?? $pdf_record['pdf_sha256'] ?? '' );
                }
                $pdf_relative_path = str_replace(
                    '\\',
                    '/',
                    (string) ( $pdf_record['relative_path'] ?? $pdf_record['path'] ?? '' )
                );
                $pdf_file_name = '' !== $pdf_relative_path
                    ? sanitize_file_name( basename( $pdf_relative_path ) )
                    : '';
                $pdf_size = absint( $pdf_record['bytes'] ?? $pdf_record['pdf_size'] ?? 0 );
                $archive_content = wp_strip_all_tags( $snapshot, true );
                if ( '' === trim( $archive_content ) && ! empty( $pdf_record ) ) {
                    $archive_content = 'available' === ( $record['availability'] ?? 'missing' )
                        ? __(
                            'Protected PDF-only legacy archive. Attachment status is recorded in codela-agreements/manifest.json inside the WordPress personal data export ZIP.',
                            'codela-commerce-toolkit'
                        )
                        : __(
                            'Protected PDF-only legacy archive. The integrity check failed, so the binary PDF could not be added to the export ZIP.',
                            'codela-commerce-toolkit'
                        );
                }

                $items = array_merge(
                    $items,
                    [
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — archive availability', 'codela-commerce-toolkit' ), $title ),
                            'value' => $availability_labels[ $record['availability'] ] ?? (string) $record['availability'],
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — acceptance evidence', 'codela-commerce-toolkit' ), $title ),
                            'value' => $evidence_labels[ $record['evidence'] ] ?? (string) $record['evidence'],
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — archive source', 'codela-commerce-toolkit' ), $title ),
                            'value' => (string) $record['source'],
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — archived at', 'codela-commerce-toolkit' ), $title ),
                            'value' => (string) $record['captured_at'],
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — imported at', 'codela-commerce-toolkit' ), $title ),
                            'value' => (string) $record['imported_at'],
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — archive SHA-256', 'codela-commerce-toolkit' ), $title ),
                            'value' => $archive_hash,
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — archived document content', 'codela-commerce-toolkit' ), $title ),
                            'value' => $archive_content,
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — PDF file name', 'codela-commerce-toolkit' ), $title ),
                            'value' => $pdf_file_name,
                        ],
                        [
                            /* translators: %s: agreement document title. */
                            'name'  => sprintf( __( '%s — PDF size (bytes)', 'codela-commerce-toolkit' ), $title ),
                            'value' => $pdf_size > 0 ? (string) $pdf_size : '',
                        ],
                    ]
                );
            }

            $data[] = [
                'group_id'    => 'codela-kvkk-' . $order_id,
                /* translators: %s: dynamic value. */
                'group_label' => sprintf( __( 'Codela KVKK consent for order #%d', 'codela-commerce-toolkit' ), $order_id ),
                'item_id'     => 'order-' . $order_id,
                'data'        => array_values( array_filter( $items, static fn( $item ) => $item['value'] !== '' ) ),
            ];
        }

        return [
            'data' => $data,
            'done' => count( $orders ) < $limit,
        ];
    }

    public function privacy_eraser( string $email_address, int $page = 1 ) : array {
        if ( ! function_exists( 'wc_get_orders' ) || ! is_email( $email_address ) ) {
            return [ 'items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true ];
        }

        $limit  = 20;
        $orders = wc_get_orders( [
            'billing_email' => $email_address,
            'limit'         => $limit,
            'page'          => max( 1, $page ),
            'return'        => 'objects',
        ] );

        $removed = false;
        $retained = false;
        $redaction_failed = false;
        foreach ( $orders as $order ) {
            if ( ! $order || ! method_exists( $order, 'get_id' ) ) continue;
            $order_id = (int) $order->get_id();
            $customer_id = method_exists( $order, 'get_customer_id' )
                ? absint( $order->get_customer_id() )
                : 0;
            $order_has_retained_data = $this->privacy_order_has_retained_data( $order )
                || $this->privacy_log_has_retained_data( $order_id, $email_address, $customer_id );
            $order_changed = false;

            foreach ( [
                '_codela_kvkk_ip',
                '_codela_kvkk_user_agent',
                '_codela_kvkk_consent_revoked_ip',
                '_codela_kvkk_consent_revoked_ua',
                '_codela_comm_sms_revoked_ip',
                '_codela_comm_sms_revoked_ua',
                '_codela_comm_email_revoked_ip',
                '_codela_comm_email_revoked_ua',
                '_codela_comm_whatsapp_revoked_ip',
                '_codela_comm_whatsapp_revoked_ua',
            ] as $meta_key ) {
                if ( $this->get_order_meta_value( $order, $meta_key ) !== '' ) {
                    $order->delete_meta_data( $meta_key );
                    $removed = true;
                    $order_changed = true;
                }
            }

            $log_redaction = $this->privacy_redact_log_personal_data(
                $order_id,
                $email_address,
                $customer_id
            );
            if ( ! empty( $log_redaction['changed'] ) ) {
                $removed = true;
            }
            if ( ! empty( $log_redaction['failed'] ) ) {
                $redaction_failed = true;
                $retained = true;
            }

            if ( $order_has_retained_data || $order_changed || ! empty( $log_redaction['changed'] ) ) {
                foreach ( [
                    '_codela_kvkk_erased_at' => current_time( 'mysql' ),
                    '_codela_kvkk_erased_by' => 'wordpress_privacy_tools',
                ] as $meta_key => $value ) {
                    $order->update_meta_data( $meta_key, $value );
                }
                $order->save();
            }
            if ( $order_has_retained_data ) {
                $retained = true;
            }
        }

        $messages = [];
        if ( $retained ) {
            $messages[] = __( 'Agreement and consent records were retained because they are part of the order legal record.', 'codela-commerce-toolkit' );
        }
        if ( $redaction_failed ) {
            $messages[] = __( 'Some legacy activity identifiers could not be erased. Retry the request or inspect the Codela activity log.', 'codela-commerce-toolkit' );
        }

        return [
            'items_removed'  => $removed,
            'items_retained' => $retained,
            'messages'       => $messages,
            'done'           => count( $orders ) < $limit,
        ];
    }


    /** Actual Blocks agreement documents, resolved against an unsaved sample order. */
    public function preview_markup( $order ): string {
        return '<div class="wc-block-checkout">' . $this->get_blocks_agreement_documents_html( $this->get_settings(), $this->get_order_context( $order ) ) . '</div>';
    }

}
