<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

if ( ! function_exists( 'codela_kvkk_is_tr_region' ) ) {
    function codela_kvkk_is_tr_region(): bool {
        return function_exists( 'codela_get_site_region' ) && strtoupper( (string) codela_get_site_region() ) === 'TR';
    }
}

if ( ! function_exists( 'codela_kvkk_default_distance_sales_text' ) ) {
    function codela_kvkk_default_distance_sales_text(): string {
        if ( codela_kvkk_is_tr_region() ) {
            return "MESAFELİ SATIŞ SÖZLEŞMESİ\n\nMadde 1 - Taraflar\n\nSatıcı Bilgileri:\n{{seller_information}}\n\nAlıcı Bilgileri:\n{{buyer_information}}\n\nMadde 2 - Konu\nİşbu sözleşme, aşağıda belirtilen ürün/hizmetin satışına ilişkin olarak 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği kapsamında tarafların hak ve yükümlülüklerini düzenler.\n\nMadde 3 - Ürünler\n{{products}}\n\nMadde 4 - Toplam Tutar\n{{order_total}}\n\nMadde 5 - Cayma Hakkı\nAlıcı, sözleşmenin kurulduğu tarihten itibaren 14 gün içinde herhangi bir gerekçe göstermeksizin cayma hakkını kullanabilir.\n\nTarih: {{date}}";
        }
        return "DISTANCE SALES AGREEMENT\n\nArticle 1 - Parties\n\nSeller Information:\n{{seller_information}}\n\nBuyer Information:\n{{buyer_information}}\n\nArticle 2 - Subject\nThis agreement regulates the rights and obligations of the parties regarding the sale of the product/service specified below, within the scope of the Consumer Protection Law and the Distance Contracts Regulation.\n\nArticle 3 - Products\n{{products}}\n\nArticle 4 - Total Amount\n{{order_total}}\n\nArticle 5 - Right of Withdrawal\nThe buyer may exercise the right of withdrawal within 14 days from the date the contract is established, without giving any reason.\n\nDate: {{date}}";
    }
}

if ( ! function_exists( 'codela_kvkk_default_pre_information_text' ) ) {
    function codela_kvkk_default_pre_information_text(): string {
        if ( codela_kvkk_is_tr_region() ) {
            return "ÖN BİLGİLENDİRME FORMU\n\nSatıcı Bilgileri:\n{{seller_information}}\n\nAlıcı Bilgileri:\n{{buyer_information}}\n\nSipariş Özeti:\n{{products}}\n\nGenel Toplam: {{order_total}}\n\nTarih: {{date}}\n\nBu form, mesafeli satış sözleşmesinin ayrılmaz bir parçasıdır.";
        }
        return "PRE-INFORMATION FORM\n\nSeller Information:\n{{seller_information}}\n\nBuyer Information:\n{{buyer_information}}\n\nOrder Summary:\n{{products}}\n\nGrand Total: {{order_total}}\n\nDate: {{date}}\n\nThis form is an integral part of the distance sales agreement.";
    }
}

if ( ! function_exists( 'codela_kvkk_upgrade_legacy_seller_information_template' ) ) {
    function codela_kvkk_upgrade_legacy_seller_information_template( string $text ): string {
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
}

if ( ! function_exists( 'codela_kvkk_looks_like_mojibake_default_text' ) ) {
    function codela_kvkk_looks_like_mojibake_default_text( string $text ): bool {
        return false !== strpos( $text, "\xC3\x83" )
            && (
                false !== stripos( $text, 'MESAFEL' )
                || false !== stripos( $text, 'LG' )
                || false !== stripos( $text, '{{products}}' )
            );
    }
}

if ( ! function_exists( 'codela_kvkk_render_template_variables' ) ) {
    /**
     * Render the concise list of supported agreement variables.
     *
     * Customer and seller field-level tokens are intentionally omitted because
     * the two composite variables keep party information complete and uniform.
     */
    function codela_kvkk_render_template_variables( string $template, string $field_name, array $tokens = [] ): string {
        if ( empty( $tokens ) ) {
            $tokens = [
                '{{seller_information}}',
                '{{buyer_information}}',
                '{{products}}',
                '{{order_total}}',
                '{{date}}',
                '{{order_number}}',
                '{{payment_method}}',
                '{{shipping_method}}',
                '{{products_table}}',
                '{{order_totals_table}}',
            ];
        }

        $html  = '<div class="cdl-template-vars cdl-kvkk-template-vars" data-template-field="' . esc_attr( $field_name ) . '">';
        $html .= '<span class="cdl-template-vars__label">' . esc_html__( 'Variables:', 'codela-commerce-toolkit' ) . '</span>';
        $html .= '<span class="cdl-template-vars__codes">';

        foreach ( $tokens as $token ) {
            $is_used = false !== strpos( $template, $token );
            $html .= '<code class="cdl-template-vars__token' . ( $is_used ? ' is-used' : '' ) . '" data-template-token="' . esc_attr( $token ) . '">'
                . esc_html( $token )
                . '</code>';
        }

        $html .= '</span></div>';

        return $html;
    }
}

$default_comm_consent_template = str_replace(
    [ '%1$s', '%2$s', '%3$s' ],
    [ '{{shop_name}}', '{{purpose}}', '{{channels}}' ],
    /* translators: 1: shop name, 2: communication purpose, 3: communication channels. */
    __( 'I agree that %1$s may use my contact details to send me %2$s through %3$s.', 'codela-commerce-toolkit' )
);
$kvkk_region_defaults = function_exists( 'codela_region_module_defaults' )
    ? codela_region_module_defaults( 'kvkk' )
    : [];
if ( ! empty( $kvkk_region_defaults['comm_consent_template'] ) ) {
    $default_comm_consent_template = (string) $kvkk_region_defaults['comm_consent_template'];
}

$raw = codela_b64_unserialize( get_option( 'codela_kvkk_settings', null ) );
$raw = is_array( $raw ) ? $raw : [];
$focused_buyer_mappings = get_option( 'codela_kvkk_buyer_field_mappings', null );
if ( null !== $focused_buyer_mappings ) {
    $raw['buyer_field_mappings'] = $focused_buyer_mappings;
}
$s = array_merge( [
    'enabled'          => 1,
    'required'         => 1,
    'ms_required'      => 1,
    'ob_required'      => 1,
    'checkbox_label'   => __( 'I have read and approve the agreements.', 'codela-commerce-toolkit' ),
    'ms_enabled'       => 1,
    'ob_enabled'       => 1,
    'ms_accept_label' => __( 'I have read and accept the Distance Sales Agreement.', 'codela-commerce-toolkit' ),
    'ob_accept_label' => __( 'I have read and accept the Pre-Information Form.', 'codela-commerce-toolkit' ),
    'privacy_page_url' => '',
    'mesafeli_satis'   => codela_kvkk_default_distance_sales_text(),
    'on_bilgilendirme' => codela_kvkk_default_pre_information_text(),
    'text_version'     => 1,
    'comm_enabled'     => 0,
    'comm_label_title' => __( 'Communication Permissions (optional)', 'codela-commerce-toolkit' ),
    'comm_sms'         => 1,
    'comm_email'       => 1,
    'comm_whatsapp'    => 0,
    'comm_sms_label'   => __( 'I want to receive campaigns, offers and shopping reminders by SMS.', 'codela-commerce-toolkit' ),
    'comm_email_label' => __( 'I want to receive campaigns, offers and shopping reminders by email.', 'codela-commerce-toolkit' ),
    'comm_wa_label'    => __( 'I want to receive campaigns, offers and shopping reminders via WhatsApp.', 'codela-commerce-toolkit' ),
    'comm_consent_template' => $default_comm_consent_template,
    'seller_legal_name' => '',
    'seller_address' => '',
    'seller_phone' => '',
    'seller_email' => '',
    'seller_tax_office' => '',
    'seller_tax_number' => '',
    'seller_mersis_number' => '',
    'buyer_field_mappings' => [],
    'pdf_email_enabled' => 0,
    'pdf_email_ids' => [],
    'consent_sync_enabled'      => 0,
    'consent_sync_auto_sync'    => 1,
    'consent_sync_strict_gate'  => 0,
    'consent_sync_endpoint'     => '',
    'consent_sync_api_key'      => '',
    'consent_sync_brand_code'   => '',
], is_array( $raw ) ? $raw : [] );

$legacy_required = ! is_array( $raw ) || ! array_key_exists( 'required', $raw )
    ? 1
    : ( ! empty( $raw['required'] ) ? 1 : 0 );
if ( ! is_array( $raw ) || ! array_key_exists( 'ms_required', $raw ) ) {
    $s['ms_required'] = $legacy_required;
}
if ( ! is_array( $raw ) || ! array_key_exists( 'ob_required', $raw ) ) {
    $s['ob_required'] = $legacy_required;
}

if ( ! empty( $s['consent_sync_api_key'] ) && function_exists( 'codela_decrypt_secret' ) ) {
    $s['consent_sync_api_key'] = codela_decrypt_secret( (string) $s['consent_sync_api_key'] );
}

if ( function_exists( 'codela_sanitize_settings' ) ) { $s = codela_sanitize_settings( $s ); }
if ( '' === trim( (string) ( $s['comm_consent_template'] ?? '' ) ) ) {
    $s['comm_consent_template'] = $default_comm_consent_template;
}

$is_tr_locale = 0 === strncmp( get_locale(), 'tr', 2 );
if ( $is_tr_locale && 'I have read and accept the Distance Sales Agreement.' === trim( (string) $s['ms_accept_label'] ) ) {
    $s['ms_accept_label'] = "Mesafeli Satış Sözleşmesi'ni okudum ve kabul ediyorum.";
}
if ( $is_tr_locale && 'I have read and accept the Pre-Information Form.' === trim( (string) $s['ob_accept_label'] ) ) {
    $s['ob_accept_label'] = "Ön Bilgilendirme Formu'nu okudum ve kabul ediyorum.";
}

// Bos veya onceki bozuk varsayilan sozlesme alanlarina temiz sablon metinleri uygula.
if ( empty( trim( $s['mesafeli_satis'] ) ) || codela_kvkk_looks_like_mojibake_default_text( (string) $s['mesafeli_satis'] ) ) {
    $s['mesafeli_satis'] = codela_kvkk_default_distance_sales_text();
}
if ( empty( trim( $s['on_bilgilendirme'] ) ) || codela_kvkk_looks_like_mojibake_default_text( (string) $s['on_bilgilendirme'] ) ) {
    $s['on_bilgilendirme'] = codela_kvkk_default_pre_information_text();
}
$s['mesafeli_satis'] = codela_kvkk_upgrade_legacy_seller_information_template( (string) $s['mesafeli_satis'] );
$s['on_bilgilendirme'] = codela_kvkk_upgrade_legacy_seller_information_template( (string) $s['on_bilgilendirme'] );
$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'kvkk' ) : false;
$codela_kvkk_suite  = function_exists( 'codela_suite' ) ? codela_suite() : null;
$codela_kvkk_module = is_object( $codela_kvkk_suite ) && method_exists( $codela_kvkk_suite, 'get_module' )
    ? $codela_kvkk_suite->get_module( 'kvkk' )
    : null;
$buyer_mapping_field_labels = [
    'customer_type'       => __( 'Customer type', 'codela-commerce-toolkit' ),
    'personal_tax_id'     => __( 'Personal tax ID', 'codela-commerce-toolkit' ),
    'company_name'        => __( 'Company name', 'codela-commerce-toolkit' ),
    'company_tax_number'  => __( 'Tax number', 'codela-commerce-toolkit' ),
    'company_tax_office'  => __( 'Tax office', 'codela-commerce-toolkit' ),
];
$buyer_field_mappings_raw = is_array( $s['buyer_field_mappings'] ?? null )
    ? $s['buyer_field_mappings']
    : [];
$buyer_mapping_sanitizer = [ '\Codela\Modules\Kvkk\Module', 'sanitize_buyer_field_mappings' ];
if ( is_callable( $buyer_mapping_sanitizer ) ) {
    $buyer_field_mappings = call_user_func( $buyer_mapping_sanitizer, $buyer_field_mappings_raw );
    $buyer_field_mappings = is_array( $buyer_field_mappings ) ? $buyer_field_mappings : [];
} else {
    $buyer_field_mappings = [];
    foreach ( array_keys( $buyer_mapping_field_labels ) as $buyer_mapping_field ) {
        if ( ! isset( $buyer_field_mappings_raw[ $buyer_mapping_field ] ) ) {
            continue;
        }

        $buyer_mapping_sources = is_array( $buyer_field_mappings_raw[ $buyer_mapping_field ] )
            ? $buyer_field_mappings_raw[ $buyer_mapping_field ]
            : [ $buyer_field_mappings_raw[ $buyer_mapping_field ] ];
        $buyer_mapping_source = isset( $buyer_mapping_sources[0] ) && is_scalar( $buyer_mapping_sources[0] )
            ? sanitize_text_field( (string) $buyer_mapping_sources[0] )
            : '';
        if ( '' !== $buyer_mapping_source ) {
            $buyer_field_mappings[ $buyer_mapping_field ] = [ $buyer_mapping_source ];
        }
    }
}
$s['buyer_field_mappings'] = $buyer_field_mappings;
$buyer_has_custom_mappings = ! empty( $buyer_field_mappings );
$buyer_mapping_values = [];
foreach ( array_keys( $buyer_mapping_field_labels ) as $buyer_mapping_field ) {
    $buyer_mapping_sources = is_array( $buyer_field_mappings[ $buyer_mapping_field ] ?? null )
        ? $buyer_field_mappings[ $buyer_mapping_field ]
        : [ $buyer_field_mappings[ $buyer_mapping_field ] ?? '' ];
    $buyer_mapping_values[ $buyer_mapping_field ] = isset( $buyer_mapping_sources[0] ) && is_scalar( $buyer_mapping_sources[0] )
        ? sanitize_text_field( (string) $buyer_mapping_sources[0] )
        : '';
}
$buyer_preview_orders      = [];
if (
    ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) )
    && function_exists( 'wc_get_orders' )
) {
    $buyer_preview_query = [
        'type'    => 'shop_order',
        'limit'   => 20,
        'orderby' => 'date',
        'order'   => 'DESC',
        'return'  => 'objects',
    ];
    if ( function_exists( 'wc_get_order_statuses' ) ) {
        $buyer_preview_query['status'] = array_keys( wc_get_order_statuses() );
    }

    try {
        $buyer_preview_orders = wc_get_orders( $buyer_preview_query );
        $buyer_preview_orders = is_array( $buyer_preview_orders ) ? $buyer_preview_orders : [];
    } catch ( \Throwable $buyer_preview_error ) {
        $buyer_preview_orders = [];
    }
}
$legacy_migration_state = $codela_kvkk_module && method_exists( $codela_kvkk_module, 'get_legacy_migration_state' )
    ? $codela_kvkk_module->get_legacy_migration_state()
    : [];
$legacy_scan_available = (
    $codela_kvkk_module
    && method_exists( $codela_kvkk_module, 'get_legacy_migration_state' )
    && ! empty( $legacy_migration_state['enabled'] )
    && empty( $legacy_migration_state['error'] )
    && is_readable( CODELA_PLUGIN_DIR . 'modules/kvkk/assets/kvkk-admin-scan.js' )
);
$legacy_header_scan_status = sanitize_key(
    (string) ( $legacy_migration_state['scan']['status'] ?? 'idle' )
);
$legacy_header_candidate_orders = absint(
    $legacy_migration_state['scan']['candidate_orders'] ?? 0
);

$privacy_label = function_exists( 'codela_get_site_region' ) && strtoupper( codela_get_site_region() ) === 'TR'
    ? __( 'Privacy Policy Page URL', 'codela-commerce-toolkit' )
    : __( 'Privacy Page URL', 'codela-commerce-toolkit' );
$kvkk_notice_nonce       = sanitize_text_field( wp_unslash( $_GET['codela_notice_nonce'] ?? '' ) );
$kvkk_notice_nonce_valid = false;
if ( '' !== $kvkk_notice_nonce && current_user_can( 'manage_options' ) ) {
    if ( wp_verify_nonce( $kvkk_notice_nonce, 'codela_settings_notice' ) ) {
        $kvkk_notice_nonce_valid = true;
    }
}
?>


    <?php if ( $kvkk_notice_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['error'] ?? '' ) ) ) ) : ?>
    <div class="cdl-toast cdl-toast-error">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#ef4444" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span><?php esc_html_e( 'Settings could not be saved, please try again.', 'codela-commerce-toolkit' ); ?></span>
    </div>
<?php endif; ?>

<?php
$legacy_notice = $kvkk_notice_nonce_valid
    ? sanitize_key( wp_unslash( $_GET['legacy_migration'] ?? '' ) )
    : '';
$legacy_notice_job_status = sanitize_key(
    (string) ( $legacy_migration_state['job']['status'] ?? '' )
);
if ( 'started' === $legacy_notice && in_array( $legacy_notice_job_status, [ 'complete', 'failed' ], true ) ) {
    $legacy_notice = 'complete' === $legacy_notice_job_status ? 'completed' : 'failed';
}
$legacy_notice_messages = [
    'started'          => __( 'Legacy agreement archive import started in the background. Existing Codela archives will not be overwritten.', 'codela-commerce-toolkit' ),
    'completed'        => __( 'Import completed', 'codela-commerce-toolkit' ),
    'failed'           => __( 'One or more legacy documents could not be imported. No existing archive was overwritten.', 'codela-commerce-toolkit' ),
    'already_running'  => __( 'The legacy agreement archive import is already running.', 'codela-commerce-toolkit' ),
    'mapping_invalid' => __( 'Choose a different destination for each legacy contract and confirm the archive import.', 'codela-commerce-toolkit' ),
    'nothing_found'    => __( 'No importable legacy order archive was found.', 'codela-commerce-toolkit' ),
    'adapter_disabled' => __( 'The old agreement archive adapter is disabled by the site configuration.', 'codela-commerce-toolkit' ),
    'adapter_unavailable' => __( 'The old agreement import tool files are unavailable.', 'codela-commerce-toolkit' ),
    'scan_required'    => __( 'Complete the read-only scan before starting an import.', 'codela-commerce-toolkit' ),
];
if ( isset( $legacy_notice_messages[ $legacy_notice ] ) ) :
?>
    <div class="cdl-toast <?php echo esc_attr( in_array( $legacy_notice, [ 'failed', 'mapping_invalid', 'nothing_found', 'adapter_disabled', 'adapter_unavailable' ], true ) ? 'cdl-toast-error' : 'cdl-toast-success' ); ?>">
        <span><?php echo esc_html( $legacy_notice_messages[ $legacy_notice ] ); ?></span>
    </div>
<?php endif; ?>

<form id="codela-kvkk-settings-form" method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="kvkk">
    <input type="hidden" name="enabled" value="1">
    <input type="hidden" name="checkbox_label" value="<?php echo esc_attr( $s['checkbox_label'] ); ?>">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="kvkk" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="kvkk"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Kart 1: Sözleşme ve belge ayarları -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Agreement and Document Settings', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Manage agreement, seller, and document settings in one place.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <?php
                    $seller_information_incomplete = false;
                    foreach ( [ 'seller_legal_name', 'seller_address', 'seller_phone', 'seller_email' ] as $seller_required_key ) {
                        if ( '' === trim( (string) ( $s[ $seller_required_key ] ?? '' ) ) ) {
                            $seller_information_incomplete = true;
                            break;
                        }
                    }
                    ?>
                    <button
                        type="button"
                        id="cdl-open-kvkk-seller-information"
                        class="cdl-list-item cdl-settings-popup-trigger"
                        aria-haspopup="dialog"
                        aria-controls="cdl-kvkk-seller-information-modal"
                    >
                        <span class="cdl-list-info">
                            <strong><?php esc_html_e( 'Seller Information', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Manage the seller details included in agreement documents.', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                        <span class="cdl-current-region-display">
                            <span><?php esc_html_e( 'Edit', 'codela-commerce-toolkit' ); ?></span>
                            <span
                                id="cdl-kvkk-seller-information-warning"
                                class="cdl-badge cdl-badge-warning cdl-settings-popup-warning"
                                <?php if ( ! $seller_information_incomplete ) : ?>hidden<?php endif; ?>
                            >
                                <?php esc_html_e( 'Incomplete information', 'codela-commerce-toolkit' ); ?>
                            </span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </span>
                    </button>

                    <button
                        type="button"
                        id="cdl-open-kvkk-buyer-data"
                        class="cdl-list-item cdl-settings-popup-trigger"
                        aria-haspopup="dialog"
                        aria-controls="cdl-kvkk-buyer-data-modal"
                        aria-expanded="false"
                    >
                        <span class="cdl-list-info">
                            <strong><?php esc_html_e( 'Buyer Data', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Review automatic WooCommerce buyer fields and map optional business or tax data.', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                        <span class="cdl-current-region-display">
                            <span
                                id="cdl-kvkk-buyer-data-status"
                                class="cdl-settings-popup-state<?php echo esc_attr( $buyer_has_custom_mappings ? ' is-active' : '' ); ?>"
                            >
                                <?php echo esc_html( $buyer_has_custom_mappings ? __( 'Custom mapping', 'codela-commerce-toolkit' ) : __( 'Automatic', 'codela-commerce-toolkit' ) ); ?>
                            </span>
                            <span
                                id="cdl-kvkk-buyer-data-warning"
                                class="cdl-badge cdl-badge-warning cdl-settings-popup-warning"
                                hidden
                            >
                                <?php esc_html_e( 'Selection required', 'codela-commerce-toolkit' ); ?>
                            </span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </span>
                    </button>

                    <?php
                    $ms_information_incomplete = ! empty( $s['ms_enabled'] )
                        && (
                            '' === trim( (string) $s['ms_accept_label'] )
                            || '' === trim( (string) $s['mesafeli_satis'] )
                        );
                    $ob_information_incomplete = ! empty( $s['ob_enabled'] )
                        && (
                            '' === trim( (string) $s['ob_accept_label'] )
                            || '' === trim( (string) $s['on_bilgilendirme'] )
                        );
                    ?>
                    <button
                        type="button"
                        id="cdl-open-kvkk-distance-sales"
                        class="cdl-list-item cdl-settings-popup-trigger"
                        aria-haspopup="dialog"
                        aria-controls="cdl-kvkk-distance-sales-modal"
                        data-active-label="<?php echo esc_attr__( 'Active', 'codela-commerce-toolkit' ); ?>"
                        data-settings-label="<?php echo esc_attr__( 'Settings', 'codela-commerce-toolkit' ); ?>"
                    >
                        <span class="cdl-list-info">
                            <strong><?php esc_html_e( 'Distance Sales Agreement', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Distance Sales Agreement Acceptance Text', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                        <span class="cdl-current-region-display">
                            <span
                                id="cdl-kvkk-distance-sales-status"
                                class="cdl-settings-popup-state<?php echo esc_attr( ! empty( $s['ms_enabled'] ) ? ' is-active' : '' ); ?>"
                            >
                                <?php
                                if ( ! empty( $s['ms_enabled'] ) ) {
                                    esc_html_e( 'Active', 'codela-commerce-toolkit' );
                                } else {
                                    esc_html_e( 'Settings', 'codela-commerce-toolkit' );
                                }
                                ?>
                            </span>
                            <span
                                id="cdl-kvkk-distance-sales-warning"
                                class="cdl-badge cdl-badge-warning cdl-settings-popup-warning"
                                <?php if ( ! $ms_information_incomplete ) : ?>hidden<?php endif; ?>
                            >
                                <?php esc_html_e( 'Incomplete information', 'codela-commerce-toolkit' ); ?>
                            </span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </span>
                    </button>

                    <button
                        type="button"
                        id="cdl-open-kvkk-pre-information"
                        class="cdl-list-item cdl-settings-popup-trigger"
                        aria-haspopup="dialog"
                        aria-controls="cdl-kvkk-pre-information-modal"
                        data-active-label="<?php echo esc_attr__( 'Active', 'codela-commerce-toolkit' ); ?>"
                        data-settings-label="<?php echo esc_attr__( 'Settings', 'codela-commerce-toolkit' ); ?>"
                    >
                        <span class="cdl-list-info">
                            <strong><?php esc_html_e( 'Pre-Information Form', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Pre-Information Form Acceptance Text', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                        <span class="cdl-current-region-display">
                            <span
                                id="cdl-kvkk-pre-information-status"
                                class="cdl-settings-popup-state<?php echo esc_attr( ! empty( $s['ob_enabled'] ) ? ' is-active' : '' ); ?>"
                            >
                                <?php
                                if ( ! empty( $s['ob_enabled'] ) ) {
                                    esc_html_e( 'Active', 'codela-commerce-toolkit' );
                                } else {
                                    esc_html_e( 'Settings', 'codela-commerce-toolkit' );
                                }
                                ?>
                            </span>
                            <span
                                id="cdl-kvkk-pre-information-warning"
                                class="cdl-badge cdl-badge-warning cdl-settings-popup-warning"
                                <?php if ( ! $ob_information_incomplete ) : ?>hidden<?php endif; ?>
                            >
                                <?php esc_html_e( 'Incomplete information', 'codela-commerce-toolkit' ); ?>
                            </span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </span>
                    </button>

                    <?php
                    $comm_template = (string) ( $s['comm_consent_template'] ?? $default_comm_consent_template );
                    $comm_information_incomplete = ! empty( $s['comm_enabled'] )
                        && (
                            '' === trim( (string) $s['comm_label_title'] )
                            || '' === trim( $comm_template )
                            || false === strpos( $comm_template, '{{shop_name}}' )
                            || false === strpos( $comm_template, '{{purpose}}' )
                            || false === strpos( $comm_template, '{{channels}}' )
                        );
                    $comm_description = __( 'Show one unchecked permission for each active optional purpose at checkout. The purpose label lists every included channel, and customers can later withdraw each purpose and channel separately from My Preferences.', 'codela-commerce-toolkit' );
                    $comm_description_parts = preg_split( '/(?<=[.!?])\s+/u', $comm_description, 2 );
                    $comm_short_description = (string) ( $comm_description_parts[0] ?? $comm_description );
                    ?>
                    <button
                        type="button"
                        id="cdl-open-kvkk-communication"
                        class="cdl-list-item cdl-settings-popup-trigger"
                        aria-haspopup="dialog"
                        aria-controls="cdl-kvkk-communication-modal"
                        data-active-label="<?php echo esc_attr__( 'Active', 'codela-commerce-toolkit' ); ?>"
                        data-settings-label="<?php echo esc_attr__( 'Settings', 'codela-commerce-toolkit' ); ?>"
                    >
                        <span class="cdl-list-info">
                            <strong><?php esc_html_e( 'Optional Communication Permission', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php echo esc_html( $comm_short_description ); ?></span>
                        </span>
                        <span class="cdl-current-region-display">
                            <span
                                id="cdl-kvkk-communication-status"
                                class="cdl-settings-popup-state<?php echo esc_attr( ! empty( $s['comm_enabled'] ) ? ' is-active' : '' ); ?>"
                            >
                                <?php
                                if ( ! empty( $s['comm_enabled'] ) ) {
                                    esc_html_e( 'Active', 'codela-commerce-toolkit' );
                                } else {
                                    esc_html_e( 'Settings', 'codela-commerce-toolkit' );
                                }
                                ?>
                            </span>
                            <span
                                id="cdl-kvkk-communication-warning"
                                class="cdl-badge cdl-badge-warning cdl-settings-popup-warning"
                                <?php if ( ! $comm_information_incomplete ) : ?>hidden<?php endif; ?>
                            >
                                <?php esc_html_e( 'Incomplete information', 'codela-commerce-toolkit' ); ?>
                            </span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </span>
                    </button>

                    <?php
                    $pdf_email_options = [
                        'customer_processing_order' => __( 'Processing order', 'codela-commerce-toolkit' ),
                        'customer_on_hold_order'    => __( 'Order on hold', 'codela-commerce-toolkit' ),
                        'customer_completed_order'  => __( 'Completed order', 'codela-commerce-toolkit' ),
                        'customer_invoice'          => __( 'Customer invoice / order details', 'codela-commerce-toolkit' ),
                    ];
                    $selected_pdf_email_ids = array_values(
                        array_intersect(
                            array_keys( $pdf_email_options ),
                            array_map( 'sanitize_key', (array) $s['pdf_email_ids'] )
                        )
                    );
                    /* translators: 1: selected email types, 2: total available email types. */
                    $pdf_email_summary_template = __( '%1$d/%2$d selected', 'codela-commerce-toolkit' );
                    ?>
                    <button
                        type="button"
                        id="cdl-open-kvkk-email-types"
                        class="cdl-list-item cdl-settings-popup-trigger"
                        aria-haspopup="dialog"
                        aria-controls="cdl-kvkk-email-types-modal"
                        aria-label="<?php echo esc_attr__( 'Customer Email Types', 'codela-commerce-toolkit' ); ?>"
                        data-summary-template="<?php echo esc_attr( $pdf_email_summary_template ); ?>"
                    >
                        <span class="cdl-list-info">
                            <strong><?php esc_html_e( 'Attach archived PDFs to customer emails', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Only accepted documents are attached. A PDF failure never blocks the order or email.', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                        <span class="cdl-current-region-display">
                            <span id="cdl-kvkk-email-types-summary">
                                <?php
                                printf(
                                    esc_html( $pdf_email_summary_template ),
                                    count( $selected_pdf_email_ids ),
                                    count( $pdf_email_options )
                                );
                                ?>
                            </span>
                            <span
                                id="cdl-kvkk-email-types-warning"
                                class="cdl-badge cdl-badge-warning cdl-settings-popup-warning"
                                <?php if ( ! empty( $selected_pdf_email_ids ) ) : ?>hidden<?php endif; ?>
                            >
                                <?php esc_html_e( 'Selection required', 'codela-commerce-toolkit' ); ?>
                            </span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </span>
                    </button>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Old Agreements', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Scan historical orders without changing or importing anything.', 'codela-commerce-toolkit' ); ?></span>
                            <span
                                id="cdl-kvkk-legacy-scan-feedback"
                                class="cdl-legacy-scan-feedback"
                                <?php if ( $legacy_scan_available ) : ?>hidden<?php endif; ?>
                            >
                                <?php if ( ! $legacy_scan_available ) : ?>
                                    <?php esc_html_e( 'Enable the Agreements and Consents module before scanning.', 'codela-commerce-toolkit' ); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <button
                            type="button"
                            id="cdl-kvkk-legacy-scan-start"
                            class="codela-btn codela-btn--primary"
                            <?php disabled( ! $legacy_scan_available ); ?>
                        >
                            <span class="dashicons dashicons-search" aria-hidden="true"></span>
                            <span data-scan-button-label>
                                <?php
                                echo esc_html(
                                    'running' === $legacy_header_scan_status
                                        ? __( 'View Scan', 'codela-commerce-toolkit' )
                                        : ( 'complete' === $legacy_header_scan_status && $legacy_header_candidate_orders > 0
                                            ? __( 'Review Results', 'codela-commerce-toolkit' )
                                            : ( 'idle' === $legacy_header_scan_status
                                                ? __( 'Scan', 'codela-commerce-toolkit' )
                                                : __( 'Scan Again', 'codela-commerce-toolkit' )
                                            )
                                        )
                                );
                                ?>
                            </span>
                        </button>
                    </div>

                </div>
            </div>
        </div>

        <!-- External consent registry sync -->
        <div class="codela-card <?php echo esc_attr( empty( $s['consent_sync_enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'refresh-cw' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'External Consent Registry', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Automatically queues and syncs commercial-message opt-in/opt-out changes to an external consent registry adapter.', 'codela-commerce-toolkit' ); ?></span>
                        <span class="cdl-sub"><?php esc_html_e( 'For Türkiye, connect an adapter that completes the required IYS operations and approval/rejection confirmations. Registry duties vary by country and remain the store owner’s responsibility.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="consent_sync_enabled" value="1" <?php checked( ! empty( $s['consent_sync_enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Automatic Sync', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Send queued consent changes to the adapter immediately and retry pending records hourly.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="consent_sync_auto_sync" value="1" <?php checked( ! empty( $s['consent_sync_auto_sync'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Strict Marketing Gate', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'When enabled, marketing messages are sent only after the latest matching consent record is synced as opt-in.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="consent_sync_strict_gate" value="1" <?php checked( ! empty( $s['consent_sync_strict_gate'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Adapter Endpoint', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Codela posts JSON consent records to this HTTPS endpoint. The adapter can map the payload to a CRM, ESP, or any regional consent registry API.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="codela-field cdl-w-full" style="flex:0 1 520px;max-width:520px;">
                            <input type="url" name="consent_sync_endpoint" value="<?php echo esc_attr( $s['consent_sync_endpoint'] ); ?>" placeholder="https://example.com/codela-consent-sync" aria-label="<?php esc_attr_e( 'Adapter Endpoint', 'codela-commerce-toolkit' ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Registry Account / Brand ID', 'codela-commerce-toolkit' ); ?></strong>
                        </div>
                        <div class="codela-field cdl-w-full" style="flex:0 1 520px;max-width:520px;">
                            <input type="text" name="consent_sync_brand_code" value="<?php echo esc_attr( $s['consent_sync_brand_code'] ); ?>" placeholder="123456" aria-label="<?php esc_attr_e( 'Registry Account / Brand ID', 'codela-commerce-toolkit' ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Adapter API Key', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Stored encrypted. Sent as Authorization: Bearer <key> to the adapter endpoint.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="codela-field cdl-w-full" style="flex:0 1 520px;max-width:520px;">
                            <input type="password" name="consent_sync_api_key" value="" placeholder="<?php echo esc_attr( ! empty( $s['consent_sync_api_key'] ) ? __( 'Saved. Leave blank to keep existing key.', 'codela-commerce-toolkit' ) : '' ); ?>" aria-label="<?php esc_attr_e( 'Adapter API Key', 'codela-commerce-toolkit' ); ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- /#cdl-submodule-settings-wrap -->

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<div
    id="cdl-kvkk-distance-sales-modal"
    class="cdl-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cdl-kvkk-distance-sales-title"
    aria-describedby="cdl-kvkk-distance-sales-description"
    aria-hidden="true"
>
    <div class="cdl-modal-card cdl-kvkk-document-modal__card">
        <div class="cdl-modal-header cdl-modal-form-header">
            <div class="cdl-modal-title-group cdl-modal-form-title">
                <h3 id="cdl-kvkk-distance-sales-title"><?php esc_html_e( 'Distance Sales Agreement', 'codela-commerce-toolkit' ); ?></h3>
                <span id="cdl-kvkk-distance-sales-description"><?php esc_html_e( 'Distance Sales Agreement Acceptance Text', 'codela-commerce-toolkit' ); ?></span>
            </div>
            <button type="button" id="cdl-close-kvkk-distance-sales" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body">
            <input form="codela-kvkk-settings-form" type="hidden" name="ms_enabled" value="0">
            <input form="codela-kvkk-settings-form" type="hidden" name="ms_required" value="0">
            <div class="cdl-kvkk-popup-toggle-group">
                <div class="cdl-kvkk-popup-toggle">
                    <strong><?php esc_html_e( 'Active', 'codela-commerce-toolkit' ); ?></strong>
                    <label class="codela-switch">
                        <input
                            id="codela-ms-enabled"
                            form="codela-kvkk-settings-form"
                            type="checkbox"
                            name="ms_enabled"
                            value="1"
                            <?php checked( ! empty( $s['ms_enabled'] ) ); ?>
                        >
                        <span class="codela-slider"></span>
                    </label>
                </div>
                <div class="cdl-kvkk-popup-toggle">
                    <span class="cdl-kvkk-popup-toggle__copy">
                        <strong><?php esc_html_e( 'Required at checkout', 'codela-commerce-toolkit' ); ?></strong>
                        <small><?php esc_html_e( 'The order cannot be completed until this document is approved.', 'codela-commerce-toolkit' ); ?></small>
                    </span>
                    <label class="codela-switch">
                        <input
                            id="codela-ms-required"
                            form="codela-kvkk-settings-form"
                            type="checkbox"
                            name="ms_required"
                            value="1"
                            <?php checked( ! empty( $s['ms_required'] ) ); ?>
                        >
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>

            <div class="cdl-modal-form-fields cdl-kvkk-document-fields">
                <label class="cdl-modal-form-field" for="codela-ms-accept-label">
                    <span><?php esc_html_e( 'Distance Sales Agreement Acceptance Text', 'codela-commerce-toolkit' ); ?></span>
                    <input
                        id="codela-ms-accept-label"
                        class="cdl-input"
                        form="codela-kvkk-settings-form"
                        type="text"
                        name="ms_accept_label"
                        value="<?php echo esc_attr( $s['ms_accept_label'] ); ?>"
                    >
                </label>

                <label class="cdl-modal-form-field" for="codela-distance-sales-template">
                    <span><?php esc_html_e( 'Distance Sales Agreement', 'codela-commerce-toolkit' ); ?></span>
                    <textarea
                        id="codela-distance-sales-template"
                        class="cdl-textarea cdl-font-mono cdl-kvkk-document-textarea"
                        form="codela-kvkk-settings-form"
                        name="mesafeli_satis"
                        rows="16"
                    ><?php echo esc_textarea( $s['mesafeli_satis'] ); ?></textarea>
                </label>

                <?php
                echo wp_kses(
                    codela_kvkk_render_template_variables( (string) $s['mesafeli_satis'], 'mesafeli_satis' ),
                    [
                        'div'  => [ 'class' => true, 'data-template-field' => true ],
                        'span' => [ 'class' => true ],
                        'code' => [ 'class' => true, 'data-template-token' => true ],
                    ]
                );
                ?>
                <span
                    id="cdl-kvkk-distance-sales-modal-warning"
                    class="cdl-badge cdl-badge-warning cdl-kvkk-document-modal-warning"
                    <?php if ( ! $ms_information_incomplete ) : ?>hidden<?php endif; ?>
                >
                    <?php esc_html_e( 'Incomplete information', 'codela-commerce-toolkit' ); ?>
                </span>
            </div>

            <div class="cdl-modal-form-actions cdl-kvkk-document-actions">
                <button type="button" id="cdl-save-kvkk-distance-sales" class="codela-btn codela-btn--primary">
                    <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<div
    id="cdl-kvkk-pre-information-modal"
    class="cdl-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cdl-kvkk-pre-information-title"
    aria-describedby="cdl-kvkk-pre-information-description"
    aria-hidden="true"
>
    <div class="cdl-modal-card cdl-kvkk-document-modal__card">
        <div class="cdl-modal-header cdl-modal-form-header">
            <div class="cdl-modal-title-group cdl-modal-form-title">
                <h3 id="cdl-kvkk-pre-information-title"><?php esc_html_e( 'Pre-Information Form', 'codela-commerce-toolkit' ); ?></h3>
                <span id="cdl-kvkk-pre-information-description"><?php esc_html_e( 'Pre-Information Form Acceptance Text', 'codela-commerce-toolkit' ); ?></span>
            </div>
            <button type="button" id="cdl-close-kvkk-pre-information" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body">
            <input form="codela-kvkk-settings-form" type="hidden" name="ob_enabled" value="0">
            <input form="codela-kvkk-settings-form" type="hidden" name="ob_required" value="0">
            <div class="cdl-kvkk-popup-toggle-group">
                <div class="cdl-kvkk-popup-toggle">
                    <strong><?php esc_html_e( 'Active', 'codela-commerce-toolkit' ); ?></strong>
                    <label class="codela-switch">
                        <input
                            id="codela-ob-enabled"
                            form="codela-kvkk-settings-form"
                            type="checkbox"
                            name="ob_enabled"
                            value="1"
                            <?php checked( ! empty( $s['ob_enabled'] ) ); ?>
                        >
                        <span class="codela-slider"></span>
                    </label>
                </div>
                <div class="cdl-kvkk-popup-toggle">
                    <span class="cdl-kvkk-popup-toggle__copy">
                        <strong><?php esc_html_e( 'Required at checkout', 'codela-commerce-toolkit' ); ?></strong>
                        <small><?php esc_html_e( 'The order cannot be completed until this document is approved.', 'codela-commerce-toolkit' ); ?></small>
                    </span>
                    <label class="codela-switch">
                        <input
                            id="codela-ob-required"
                            form="codela-kvkk-settings-form"
                            type="checkbox"
                            name="ob_required"
                            value="1"
                            <?php checked( ! empty( $s['ob_required'] ) ); ?>
                        >
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>

            <div class="cdl-modal-form-fields cdl-kvkk-document-fields">
                <label class="cdl-modal-form-field" for="codela-ob-accept-label">
                    <span><?php esc_html_e( 'Pre-Information Form Acceptance Text', 'codela-commerce-toolkit' ); ?></span>
                    <input
                        id="codela-ob-accept-label"
                        class="cdl-input"
                        form="codela-kvkk-settings-form"
                        type="text"
                        name="ob_accept_label"
                        value="<?php echo esc_attr( $s['ob_accept_label'] ); ?>"
                    >
                </label>

                <label class="cdl-modal-form-field" for="codela-pre-information-template">
                    <span><?php esc_html_e( 'Pre-Information Form', 'codela-commerce-toolkit' ); ?></span>
                    <textarea
                        id="codela-pre-information-template"
                        class="cdl-textarea cdl-font-mono cdl-kvkk-document-textarea"
                        form="codela-kvkk-settings-form"
                        name="on_bilgilendirme"
                        rows="16"
                    ><?php echo esc_textarea( $s['on_bilgilendirme'] ); ?></textarea>
                </label>

                <?php
                echo wp_kses(
                    codela_kvkk_render_template_variables( (string) $s['on_bilgilendirme'], 'on_bilgilendirme' ),
                    [
                        'div'  => [ 'class' => true, 'data-template-field' => true ],
                        'span' => [ 'class' => true ],
                        'code' => [ 'class' => true, 'data-template-token' => true ],
                    ]
                );
                ?>
                <span
                    id="cdl-kvkk-pre-information-modal-warning"
                    class="cdl-badge cdl-badge-warning cdl-kvkk-document-modal-warning"
                    <?php if ( ! $ob_information_incomplete ) : ?>hidden<?php endif; ?>
                >
                    <?php esc_html_e( 'Incomplete information', 'codela-commerce-toolkit' ); ?>
                </span>
            </div>

            <div class="cdl-modal-form-actions cdl-kvkk-document-actions">
                <button type="button" id="cdl-save-kvkk-pre-information" class="codela-btn codela-btn--primary">
                    <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<div
    id="cdl-kvkk-communication-modal"
    class="cdl-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cdl-kvkk-communication-title"
    aria-hidden="true"
>
    <div class="cdl-modal-card cdl-kvkk-communication-modal__card">
        <div class="cdl-modal-header cdl-modal-form-header">
            <div class="cdl-modal-title-group cdl-modal-form-title">
                <h3 id="cdl-kvkk-communication-title"><?php esc_html_e( 'Optional Communication Permission', 'codela-commerce-toolkit' ); ?></h3>
                <span><?php echo esc_html( $comm_short_description ); ?></span>
            </div>
            <button type="button" id="cdl-close-kvkk-communication" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body">
            <input form="codela-kvkk-settings-form" type="hidden" name="comm_sms" value="<?php echo esc_attr( ! empty( $s['comm_sms'] ) ? '1' : '0' ); ?>">
            <input form="codela-kvkk-settings-form" type="hidden" name="comm_email" value="<?php echo esc_attr( ! empty( $s['comm_email'] ) ? '1' : '0' ); ?>">
            <input form="codela-kvkk-settings-form" type="hidden" name="comm_whatsapp" value="<?php echo esc_attr( ! empty( $s['comm_whatsapp'] ) ? '1' : '0' ); ?>">
            <input form="codela-kvkk-settings-form" type="hidden" name="comm_enabled" value="0">

            <div class="cdl-kvkk-popup-toggle">
                <strong><?php esc_html_e( 'Active', 'codela-commerce-toolkit' ); ?></strong>
                <label class="codela-switch">
                    <input
                        id="codela-comm-enabled"
                        form="codela-kvkk-settings-form"
                        type="checkbox"
                        name="comm_enabled"
                        value="1"
                        <?php checked( ! empty( $s['comm_enabled'] ) ); ?>
                    >
                    <span class="codela-slider"></span>
                </label>
            </div>

            <div class="cdl-modal-form-fields cdl-kvkk-communication-fields">
                <label class="cdl-modal-form-field" for="codela-comm-label-title">
                    <span><?php esc_html_e( 'Label', 'codela-commerce-toolkit' ); ?></span>
                    <input
                        id="codela-comm-label-title"
                        class="cdl-input"
                        form="codela-kvkk-settings-form"
                        type="text"
                        name="comm_label_title"
                        value="<?php echo esc_attr( $s['comm_label_title'] ); ?>"
                    >
                </label>

                <label class="cdl-modal-form-field" for="codela-comm-consent-template">
                    <span><?php esc_html_e( 'Message', 'codela-commerce-toolkit' ); ?></span>
                    <textarea
                        id="codela-comm-consent-template"
                        class="cdl-textarea"
                        form="codela-kvkk-settings-form"
                        name="comm_consent_template"
                        rows="4"
                    ><?php echo esc_textarea( $comm_template ); ?></textarea>
                </label>

                <?php
                echo wp_kses(
                    codela_kvkk_render_template_variables(
                        $comm_template,
                        'comm_consent_template',
                        [ '{{shop_name}}', '{{purpose}}', '{{channels}}' ]
                    ),
                    [
                        'div'  => [ 'class' => true, 'data-template-field' => true ],
                        'span' => [ 'class' => true ],
                        'code' => [ 'class' => true, 'data-template-token' => true ],
                    ]
                );
                ?>

                <label class="cdl-modal-form-field" for="codela-privacy-page-url">
                    <span><?php echo esc_html( $privacy_label ); ?></span>
                    <input
                        id="codela-privacy-page-url"
                        class="cdl-input"
                        form="codela-kvkk-settings-form"
                        type="url"
                        name="privacy_page_url"
                        value="<?php echo esc_attr( $s['privacy_page_url'] ); ?>"
                        placeholder="https://siteniz.com/kvkk"
                        aria-describedby="codela-privacy-page-url-description"
                    >
                    <small id="codela-privacy-page-url-description" class="cdl-modal-form-help">
                        <?php esc_html_e( 'Shown below optional communication permissions. If left blank, the WordPress Privacy Policy page is used automatically.', 'codela-commerce-toolkit' ); ?>
                    </small>
                </label>

                <span
                    id="cdl-kvkk-communication-modal-warning"
                    class="cdl-badge cdl-badge-warning cdl-kvkk-communication-modal-warning"
                    <?php if ( ! $comm_information_incomplete ) : ?>hidden<?php endif; ?>
                >
                    <?php esc_html_e( 'Incomplete information', 'codela-commerce-toolkit' ); ?>
                </span>
            </div>

            <div class="cdl-modal-form-actions">
                <button type="button" id="cdl-save-kvkk-communication" class="codela-btn codela-btn--primary">
                    <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<div
    id="cdl-kvkk-seller-information-modal"
    class="cdl-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cdl-kvkk-seller-information-title"
    aria-describedby="cdl-kvkk-seller-information-description"
    aria-hidden="true"
>
    <div class="cdl-modal-card cdl-kvkk-seller-information-modal__card">
        <div class="cdl-modal-header cdl-modal-form-header">
            <div class="cdl-modal-title-group cdl-modal-form-title">
                <h3 id="cdl-kvkk-seller-information-title"><?php esc_html_e( 'Seller Information', 'codela-commerce-toolkit' ); ?></h3>
                <span id="cdl-kvkk-seller-information-description">
                    <?php esc_html_e( 'Manage the seller details included in agreement documents.', 'codela-commerce-toolkit' ); ?>
                </span>
            </div>
            <button type="button" id="cdl-close-kvkk-seller-information" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body">
            <div class="cdl-modal-form-fields">
                <label class="cdl-modal-form-field" for="codela-seller-legal-name">
                    <span><?php esc_html_e( 'Legal business name', 'codela-commerce-toolkit' ); ?></span>
                    <input id="codela-seller-legal-name" class="cdl-input" form="codela-kvkk-settings-form" type="text" name="seller_legal_name" value="<?php echo esc_attr( $s['seller_legal_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
                </label>
                <label class="cdl-modal-form-field" for="codela-seller-address">
                    <span><?php esc_html_e( 'Seller address', 'codela-commerce-toolkit' ); ?></span>
                    <textarea id="codela-seller-address" class="cdl-textarea" form="codela-kvkk-settings-form" name="seller_address" rows="3"><?php echo esc_textarea( $s['seller_address'] ); ?></textarea>
                </label>
                <div class="cdl-cols-2">
                    <label class="cdl-modal-form-field" for="codela-seller-phone">
                        <span><?php esc_html_e( 'Seller phone', 'codela-commerce-toolkit' ); ?></span>
                        <input id="codela-seller-phone" class="cdl-input" form="codela-kvkk-settings-form" type="text" name="seller_phone" value="<?php echo esc_attr( $s['seller_phone'] ); ?>">
                    </label>
                    <label class="cdl-modal-form-field" for="codela-seller-email">
                        <span><?php esc_html_e( 'Seller email', 'codela-commerce-toolkit' ); ?></span>
                        <input id="codela-seller-email" class="cdl-input" form="codela-kvkk-settings-form" type="email" name="seller_email" value="<?php echo esc_attr( $s['seller_email'] ); ?>">
                    </label>
                </div>
                <div class="cdl-cols-3">
                    <label class="cdl-modal-form-field" for="codela-seller-tax-office">
                        <span><?php esc_html_e( 'Tax office', 'codela-commerce-toolkit' ); ?></span>
                        <input id="codela-seller-tax-office" class="cdl-input" form="codela-kvkk-settings-form" type="text" name="seller_tax_office" value="<?php echo esc_attr( $s['seller_tax_office'] ); ?>">
                    </label>
                    <label class="cdl-modal-form-field" for="codela-seller-tax-number">
                        <span><?php esc_html_e( 'Tax number', 'codela-commerce-toolkit' ); ?></span>
                        <input id="codela-seller-tax-number" class="cdl-input" form="codela-kvkk-settings-form" type="text" name="seller_tax_number" value="<?php echo esc_attr( $s['seller_tax_number'] ); ?>">
                    </label>
                    <label class="cdl-modal-form-field" for="codela-seller-mersis">
                        <span><?php esc_html_e( 'MERSIS number', 'codela-commerce-toolkit' ); ?></span>
                        <input id="codela-seller-mersis" class="cdl-input" form="codela-kvkk-settings-form" type="text" name="seller_mersis_number" value="<?php echo esc_attr( $s['seller_mersis_number'] ); ?>">
                    </label>
                </div>
            </div>
            <div class="cdl-modal-form-actions">
                <button type="button" id="cdl-save-kvkk-seller-information" class="codela-btn codela-btn--primary">
                    <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<div
    id="cdl-kvkk-buyer-data-modal"
    class="cdl-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cdl-kvkk-buyer-data-title"
    aria-describedby="cdl-kvkk-buyer-data-description"
    aria-hidden="true"
>
    <div class="cdl-modal-card cdl-kvkk-buyer-data-modal__card">
        <div class="cdl-modal-header cdl-modal-form-header">
            <div class="cdl-modal-title-group cdl-modal-form-title">
                <h3 id="cdl-kvkk-buyer-data-title"><?php esc_html_e( 'Buyer Data', 'codela-commerce-toolkit' ); ?></h3>
                <span id="cdl-kvkk-buyer-data-description">
                    <?php esc_html_e( 'Control which order fields are used for buyer information in agreement documents.', 'codela-commerce-toolkit' ); ?>
                </span>
            </div>
            <button type="button" id="cdl-close-kvkk-buyer-data" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body">
            <div class="cdl-kvkk-buyer-summary">
                <strong><?php esc_html_e( 'Standard buyer data is automatic', 'codela-commerce-toolkit' ); ?></strong>
                <span><?php esc_html_e( 'WooCommerce billing name, address, phone and email are used directly.', 'codela-commerce-toolkit' ); ?></span>
            </div>

            <details id="cdl-kvkk-buyer-data-advanced" class="cdl-kvkk-buyer-advanced">
                <summary>
                    <?php esc_html_e( 'Invoice and identity fields', 'codela-commerce-toolkit' ); ?>
                </summary>
                <div class="cdl-kvkk-buyer-map-list">
                    <?php foreach ( $buyer_mapping_field_labels as $buyer_mapping_field => $buyer_mapping_label ) :
                        $buyer_mapping_value = (string) ( $buyer_mapping_values[ $buyer_mapping_field ] ?? '' );
                        $buyer_mapping_display_key = $buyer_mapping_value;
                        if ( false !== strrpos( $buyer_mapping_display_key, ':' ) ) {
                            $buyer_mapping_display_key = (string) substr(
                                $buyer_mapping_display_key,
                                (int) strrpos( $buyer_mapping_display_key, ':' ) + 1
                            );
                        }
                        if ( false !== strrpos( $buyer_mapping_display_key, '/' ) ) {
                            $buyer_mapping_display_key = (string) substr(
                                $buyer_mapping_display_key,
                                (int) strrpos( $buyer_mapping_display_key, '/' ) + 1
                            );
                        }
                        $buyer_mapping_display_key = ltrim( $buyer_mapping_display_key, '_' );
                        $buyer_mapping_display_key = (string) preg_replace(
                            '/^(?:(?:billing|shipping|cp)_)+/i',
                            '',
                            $buyer_mapping_display_key
                        );
                        $buyer_mapping_display_label = ucwords(
                            trim( (string) preg_replace( '/[-_.]+/', ' ', $buyer_mapping_display_key ) )
                        );
                    ?>
                        <div class="cdl-kvkk-buyer-map-row">
                            <label for="codela-buyer-map-<?php echo esc_attr( str_replace( '_', '-', $buyer_mapping_field ) ); ?>">
                                <?php echo esc_html( $buyer_mapping_label ); ?>
                            </label>
                            <div class="cdl-kvkk-buyer-map-row__control">
                                <select
                                    id="codela-buyer-map-<?php echo esc_attr( str_replace( '_', '-', $buyer_mapping_field ) ); ?>"
                                    class="cdl-select"
                                    data-buyer-map-select
                                    data-buyer-field="<?php echo esc_attr( $buyer_mapping_field ); ?>"
                                >
                                    <option value=""><?php esc_html_e( 'Detect automatically (recommended)', 'codela-commerce-toolkit' ); ?></option>
                                    <?php if ( '' !== $buyer_mapping_value ) : ?>
                                        <option value="<?php echo esc_attr( $buyer_mapping_value ); ?>" selected>
                                            <?php
                                            echo esc_html(
                                                $buyer_mapping_display_label ?: __( 'Selected checkout field', 'codela-commerce-toolkit' )
                                            );
                                            ?>
                                        </option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>

            <p
                id="cdl-kvkk-buyer-data-conflict-summary"
                class="cdl-kvkk-buyer-save-state is-error"
                role="alert"
                aria-live="assertive"
                aria-atomic="true"
                hidden
            ></p>

            <p
                id="cdl-kvkk-buyer-data-save-status"
                class="cdl-kvkk-buyer-save-state"
                role="status"
                aria-live="polite"
                aria-atomic="true"
            ></p>

            <div class="cdl-kvkk-buyer-test">
                <strong><?php esc_html_e( 'Test with an order', 'codela-commerce-toolkit' ); ?></strong>
                <span class="cdl-modal-form-help"><?php esc_html_e( 'See the exact buyer data without changing the order or creating a document.', 'codela-commerce-toolkit' ); ?></span>
                <div class="cdl-kvkk-buyer-test__controls">
                    <label class="cdl-modal-form-field" for="cdl-kvkk-buyer-data-order">
                        <span><?php esc_html_e( 'Order ID', 'codela-commerce-toolkit' ); ?></span>
                        <input
                            id="cdl-kvkk-buyer-data-order"
                            class="cdl-input"
                            type="text"
                            inputmode="numeric"
                            list="cdl-kvkk-buyer-data-orders"
                            autocomplete="off"
                            placeholder="<?php esc_attr_e( 'Select a recent order or enter its ID', 'codela-commerce-toolkit' ); ?>"
                        >
                    </label>
                    <button
                        type="button"
                        id="cdl-kvkk-buyer-data-preview"
                        class="cdl-btn-secondary"
                        aria-controls="cdl-kvkk-buyer-data-results"
                    >
                        <?php esc_html_e( 'Test with order', 'codela-commerce-toolkit' ); ?>
                    </button>
                </div>
                <datalist id="cdl-kvkk-buyer-data-orders">
                    <?php foreach ( $buyer_preview_orders as $buyer_preview_order ) :
                        if ( ! is_object( $buyer_preview_order ) || ! method_exists( $buyer_preview_order, 'get_id' ) || ! method_exists( $buyer_preview_order, 'get_order_number' ) ) {
                            continue;
                        }
                        $buyer_preview_order_label = sprintf(
                            /* translators: %s: WooCommerce order number. */
                            __( 'Order #%s', 'codela-commerce-toolkit' ),
                            (string) $buyer_preview_order->get_order_number()
                        );
                    ?>
                        <option value="<?php echo esc_attr( (string) $buyer_preview_order->get_id() ); ?>" label="<?php echo esc_attr( $buyer_preview_order_label ); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <div
                    id="cdl-kvkk-buyer-data-results"
                    class="cdl-kvkk-buyer-test__results"
                    role="status"
                    aria-live="polite"
                    aria-atomic="false"
                    hidden
                ></div>
            </div>
        </div>
    </div>
</div>

<div
    id="cdl-kvkk-email-types-modal"
    class="cdl-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cdl-kvkk-email-types-title"
    aria-describedby="cdl-kvkk-email-types-description"
    aria-hidden="true"
>
    <div class="cdl-modal-card" style="max-width:520px;">
        <div class="cdl-modal-header cdl-modal-form-header">
            <div class="cdl-modal-title-group cdl-modal-form-title">
                <h3 id="cdl-kvkk-email-types-title"><?php esc_html_e( 'Customer Email Types', 'codela-commerce-toolkit' ); ?></h3>
                <span id="cdl-kvkk-email-types-description">
                    <?php esc_html_e( 'Select the WooCommerce customer emails that should receive accepted agreement PDFs.', 'codela-commerce-toolkit' ); ?>
                </span>
            </div>
            <button type="button" id="cdl-close-kvkk-email-types" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body">
            <div class="cdl-list-group">
                <?php foreach ( $pdf_email_options as $email_id => $email_label ) : ?>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php echo esc_html( $email_label ); ?></strong>
                        </div>
                        <label class="codela-switch">
                            <input
                                type="checkbox"
                                form="codela-kvkk-settings-form"
                                name="pdf_email_ids[]"
                                value="<?php echo esc_attr( $email_id ); ?>"
                                <?php checked( in_array( $email_id, $selected_pdf_email_ids, true ) ); ?>
                            >
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="cdl-modal-form-actions">
                <button type="button" id="cdl-save-kvkk-email-types" class="codela-btn codela-btn--primary">
                    <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<?php
codela_enqueue_inline_script(
    'codela-kvkk-email-types-modal',
    codela_capture_output(
        static function() {
            ?>
(function () {
    function initKvkkDocumentModal(options) {
        var modal = document.getElementById(options.modalId);
        var openButton = document.getElementById(options.openId);
        var closeButton = document.getElementById(options.closeId);
        var saveButton = document.getElementById(options.saveId);
        var enabledInput = document.getElementById(options.enabledId);
        var acceptInput = document.getElementById(options.acceptId);
        var templateInput = document.getElementById(options.templateId);
        var warning = document.getElementById(options.warningId);
        var modalWarning = document.getElementById(options.modalWarningId);
        var status = document.getElementById(options.statusId);
        var lastFocus = null;

        if (!modal || !openButton || modal.dataset.codelaReady === '1') return;
        modal.dataset.codelaReady = '1';
        document.body.appendChild(modal);

        function isComplete() {
            if (!enabledInput || !enabledInput.checked) return true;

            return String(acceptInput && acceptInput.value || '').trim() !== ''
                && String(templateInput && templateInput.value || '').trim() !== '';
        }

        function updateState() {
            var complete = isComplete();
            if (warning) warning.hidden = complete;
            if (modalWarning) modalWarning.hidden = complete;
            if (acceptInput) {
                acceptInput.setAttribute(
                    'aria-invalid',
                    !complete && String(acceptInput.value || '').trim() === '' ? 'true' : 'false'
                );
            }
            if (templateInput) {
                templateInput.setAttribute(
                    'aria-invalid',
                    !complete && String(templateInput.value || '').trim() === '' ? 'true' : 'false'
                );
            }
            if (status && enabledInput) {
                status.textContent = enabledInput.checked
                    ? (openButton.getAttribute('data-active-label') || 'Active')
                    : (openButton.getAttribute('data-settings-label') || 'Settings');
                status.classList.toggle('is-active', enabledInput.checked);
            }
            return complete;
        }

        function openModal() {
            lastFocus = document.activeElement;
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            void modal.offsetWidth;
            modal.classList.add('is-open');
            if (enabledInput) enabledInput.focus();
        }

        function closeModal() {
            modal.classList.remove('is-open');
            if (lastFocus) lastFocus.focus();
            window.setTimeout(function () {
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
            }, 250);
        }

        function saveSettings() {
            if (!updateState()) {
                if (acceptInput && String(acceptInput.value || '').trim() === '') {
                    acceptInput.focus();
                } else if (templateInput) {
                    templateInput.focus();
                }
                return;
            }

            var form = document.getElementById('codela-kvkk-settings-form');
            if (!form) return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        openButton.addEventListener('click', openModal);
        if (closeButton) closeButton.addEventListener('click', closeModal);
        if (saveButton) saveButton.addEventListener('click', saveSettings);
        [enabledInput, acceptInput, templateInput].filter(Boolean).forEach(function (input) {
            input.addEventListener('input', updateState);
            input.addEventListener('change', updateState);
        });

        modal.addEventListener('click', function (event) {
            if (event.target === modal) closeModal();
        });
        modal.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal();
            }
        });

        updateState();
    }

    function initKvkkCommunicationModal() {
        var modal = document.getElementById('cdl-kvkk-communication-modal');
        var openButton = document.getElementById('cdl-open-kvkk-communication');
        var closeButton = document.getElementById('cdl-close-kvkk-communication');
        var saveButton = document.getElementById('cdl-save-kvkk-communication');
        var enabledInput = document.getElementById('codela-comm-enabled');
        var titleInput = document.getElementById('codela-comm-label-title');
        var templateInput = document.getElementById('codela-comm-consent-template');
        var warning = document.getElementById('cdl-kvkk-communication-warning');
        var modalWarning = document.getElementById('cdl-kvkk-communication-modal-warning');
        var status = document.getElementById('cdl-kvkk-communication-status');
        var lastFocus = null;

        if (!modal || !openButton || modal.dataset.codelaReady === '1') return;
        modal.dataset.codelaReady = '1';
        document.body.appendChild(modal);

        function isComplete() {
            if (!enabledInput || !enabledInput.checked) return true;

            var title = String(titleInput && titleInput.value || '').trim();
            var template = String(templateInput && templateInput.value || '').trim();

            return title !== ''
                && template !== ''
                && template.indexOf('{{shop_name}}') !== -1
                && template.indexOf('{{purpose}}') !== -1
                && template.indexOf('{{channels}}') !== -1;
        }

        function updateWarning() {
            var complete = isComplete();
            if (warning) warning.hidden = complete;
            if (modalWarning) modalWarning.hidden = complete;
            if (status && enabledInput) {
                status.textContent = enabledInput.checked
                    ? (openButton.getAttribute('data-active-label') || 'Active')
                    : (openButton.getAttribute('data-settings-label') || 'Settings');
                status.classList.toggle('is-active', enabledInput.checked);
            }
            if (titleInput) titleInput.setAttribute('aria-invalid', !complete && String(titleInput.value || '').trim() === '' ? 'true' : 'false');
            if (templateInput) {
                var template = String(templateInput.value || '');
                var templateInvalid = !complete && (
                    template.trim() === ''
                    || template.indexOf('{{shop_name}}') === -1
                    || template.indexOf('{{purpose}}') === -1
                    || template.indexOf('{{channels}}') === -1
                );
                templateInput.setAttribute('aria-invalid', templateInvalid ? 'true' : 'false');
            }
            return complete;
        }

        function openModal() {
            lastFocus = document.activeElement;
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            void modal.offsetWidth;
            modal.classList.add('is-open');
            if (enabledInput) enabledInput.focus();
        }

        function closeModal() {
            modal.classList.remove('is-open');
            if (lastFocus) lastFocus.focus();
            window.setTimeout(function () {
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
            }, 250);
        }

        function saveSettings() {
            if (!updateWarning()) {
                if (titleInput && String(titleInput.value || '').trim() === '') {
                    titleInput.focus();
                } else if (templateInput) {
                    templateInput.focus();
                }
                return;
            }

            var form = document.getElementById('codela-kvkk-settings-form');
            if (!form) return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        openButton.addEventListener('click', openModal);
        if (closeButton) closeButton.addEventListener('click', closeModal);
        if (saveButton) saveButton.addEventListener('click', saveSettings);
        [enabledInput, titleInput, templateInput].filter(Boolean).forEach(function (input) {
            input.addEventListener('input', updateWarning);
            input.addEventListener('change', updateWarning);
        });

        modal.addEventListener('click', function (event) {
            if (event.target === modal) closeModal();
        });
        modal.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal();
            }
        });

        updateWarning();
    }

    function initKvkkSellerInformationModal() {
        var modal = document.getElementById('cdl-kvkk-seller-information-modal');
        var openButton = document.getElementById('cdl-open-kvkk-seller-information');
        var closeButton = document.getElementById('cdl-close-kvkk-seller-information');
        var saveButton = document.getElementById('cdl-save-kvkk-seller-information');
        var warning = document.getElementById('cdl-kvkk-seller-information-warning');
        var lastFocus = null;

        if (!modal || !openButton || modal.dataset.codelaReady === '1') return;
        modal.dataset.codelaReady = '1';
        document.body.appendChild(modal);

        function getRequiredInputs() {
            return [
                document.getElementById('codela-seller-legal-name'),
                document.getElementById('codela-seller-address'),
                document.getElementById('codela-seller-phone'),
                document.getElementById('codela-seller-email')
            ].filter(Boolean);
        }

        function updateWarning() {
            if (!warning) return;
            warning.hidden = getRequiredInputs().every(function (input) {
                return String(input.value || '').trim() !== '';
            });
        }

        function openModal() {
            lastFocus = document.activeElement;
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            void modal.offsetWidth;
            modal.classList.add('is-open');
            var firstInput = modal.querySelector('input, textarea');
            if (firstInput) firstInput.focus();
        }

        function closeModal() {
            modal.classList.remove('is-open');
            if (lastFocus) lastFocus.focus();
            window.setTimeout(function () {
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
            }, 250);
        }

        function saveSettings() {
            var form = document.getElementById('codela-kvkk-settings-form');
            if (!form) return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        openButton.addEventListener('click', openModal);
        if (closeButton) closeButton.addEventListener('click', closeModal);
        if (saveButton) saveButton.addEventListener('click', saveSettings);
        getRequiredInputs().forEach(function (input) {
            input.addEventListener('input', updateWarning);
            input.addEventListener('change', updateWarning);
        });

        modal.addEventListener('click', function (event) {
            if (event.target === modal) closeModal();
        });
        modal.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal();
            }
        });

        updateWarning();
    }

    function initKvkkEmailTypesModal() {
        var modal = document.getElementById('cdl-kvkk-email-types-modal');
        var openButton = document.getElementById('cdl-open-kvkk-email-types');
        var closeButton = document.getElementById('cdl-close-kvkk-email-types');
        var saveButton = document.getElementById('cdl-save-kvkk-email-types');
        var summary = document.getElementById('cdl-kvkk-email-types-summary');
        var warning = document.getElementById('cdl-kvkk-email-types-warning');
        var lastFocus = null;

        if (!modal || !openButton || modal.dataset.codelaReady === '1') return;
        modal.dataset.codelaReady = '1';
        document.body.appendChild(modal);

        function getInputs() {
            return Array.prototype.slice.call(modal.querySelectorAll('input[name="pdf_email_ids[]"]'));
        }

        function updateSummary() {
            var inputs = getInputs();
            var selected = inputs.filter(function (input) { return input.checked; }).length;
            var template = openButton.getAttribute('data-summary-template') || '%1$d / %2$d';
            summary.textContent = template.replace('%1$d', String(selected)).replace('%2$d', String(inputs.length));
            if (warning) warning.hidden = selected > 0;
        }

        function openModal() {
            lastFocus = document.activeElement;
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            void modal.offsetWidth;
            modal.classList.add('is-open');
            var firstInput = modal.querySelector('input');
            if (firstInput) firstInput.focus();
        }

        function closeModal() {
            modal.classList.remove('is-open');
            if (lastFocus) lastFocus.focus();
            window.setTimeout(function () {
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
            }, 250);
        }

        function saveSettings() {
            var form = document.getElementById('codela-kvkk-settings-form');
            if (!form) return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        openButton.addEventListener('click', openModal);
        if (closeButton) closeButton.addEventListener('click', closeModal);
        if (saveButton) saveButton.addEventListener('click', saveSettings);

        getInputs().forEach(function (input) {
            input.addEventListener('change', updateSummary);
        });

        modal.addEventListener('click', function (event) {
            if (event.target === modal) closeModal();
        });
        modal.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal();
            }
        });

        updateSummary();
    }

    function initKvkkTemplateVariables() {
        var groups = document.querySelectorAll('.cdl-kvkk-template-vars[data-template-field]');

        Array.prototype.forEach.call(groups, function (group) {
            var fieldName = group.getAttribute('data-template-field');
            var form = group.closest('form') || document.getElementById('codela-kvkk-settings-form');
            var field = form && form.elements ? form.elements.namedItem(fieldName) : null;

            if (!field || group.dataset.codelaReady === '1') return;
            group.dataset.codelaReady = '1';

            function updateUsedVariables() {
                var template = String(field.value || '');

                Array.prototype.forEach.call(group.querySelectorAll('[data-template-token]'), function (token) {
                    var value = token.getAttribute('data-template-token') || '';
                    token.classList.toggle('is-used', value !== '' && template.indexOf(value) !== -1);
                });
            }

            field.addEventListener('input', updateUsedVariables);
            updateUsedVariables();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initKvkkDocumentModal({
                modalId: 'cdl-kvkk-distance-sales-modal',
                openId: 'cdl-open-kvkk-distance-sales',
                closeId: 'cdl-close-kvkk-distance-sales',
                saveId: 'cdl-save-kvkk-distance-sales',
                enabledId: 'codela-ms-enabled',
                acceptId: 'codela-ms-accept-label',
                templateId: 'codela-distance-sales-template',
                warningId: 'cdl-kvkk-distance-sales-warning',
                modalWarningId: 'cdl-kvkk-distance-sales-modal-warning',
                statusId: 'cdl-kvkk-distance-sales-status'
            });
            initKvkkDocumentModal({
                modalId: 'cdl-kvkk-pre-information-modal',
                openId: 'cdl-open-kvkk-pre-information',
                closeId: 'cdl-close-kvkk-pre-information',
                saveId: 'cdl-save-kvkk-pre-information',
                enabledId: 'codela-ob-enabled',
                acceptId: 'codela-ob-accept-label',
                templateId: 'codela-pre-information-template',
                warningId: 'cdl-kvkk-pre-information-warning',
                modalWarningId: 'cdl-kvkk-pre-information-modal-warning',
                statusId: 'cdl-kvkk-pre-information-status'
            });
            initKvkkCommunicationModal();
            initKvkkSellerInformationModal();
            initKvkkEmailTypesModal();
            initKvkkTemplateVariables();
        });
    } else {
        initKvkkDocumentModal({
            modalId: 'cdl-kvkk-distance-sales-modal',
            openId: 'cdl-open-kvkk-distance-sales',
            closeId: 'cdl-close-kvkk-distance-sales',
            saveId: 'cdl-save-kvkk-distance-sales',
            enabledId: 'codela-ms-enabled',
            acceptId: 'codela-ms-accept-label',
            templateId: 'codela-distance-sales-template',
            warningId: 'cdl-kvkk-distance-sales-warning',
            modalWarningId: 'cdl-kvkk-distance-sales-modal-warning',
            statusId: 'cdl-kvkk-distance-sales-status'
        });
        initKvkkDocumentModal({
            modalId: 'cdl-kvkk-pre-information-modal',
            openId: 'cdl-open-kvkk-pre-information',
            closeId: 'cdl-close-kvkk-pre-information',
            saveId: 'cdl-save-kvkk-pre-information',
            enabledId: 'codela-ob-enabled',
            acceptId: 'codela-ob-accept-label',
            templateId: 'codela-pre-information-template',
            warningId: 'cdl-kvkk-pre-information-warning',
            modalWarningId: 'cdl-kvkk-pre-information-modal-warning',
            statusId: 'cdl-kvkk-pre-information-status'
        });
        initKvkkCommunicationModal();
        initKvkkSellerInformationModal();
        initKvkkEmailTypesModal();
        initKvkkTemplateVariables();
    }
}());
            <?php
        }
    )
);
?>

<?php if ( $codela_kvkk_module ) :
    $legacy_enabled   = ! empty( $legacy_migration_state['enabled'] );
    $legacy_detection = (array) ( $legacy_migration_state['detection'] ?? [] );
    $legacy_scan      = (array) ( $legacy_migration_state['scan'] ?? [] );
    $legacy_scan_status = sanitize_key( (string) ( $legacy_scan['status'] ?? 'idle' ) );
    $legacy_scan_stats = array_merge(
        [
            'orders'               => 0,
            'documents'            => 0,
            'importable_documents' => 0,
            'html_snapshots'       => 0,
            'valid_pdfs'           => 0,
            'missing_pdfs'         => 0,
            'unsafe_pdf_paths'     => 0,
        ],
        (array) ( $legacy_scan['stats'] ?? [] )
    );
    $legacy_candidate_orders = absint( $legacy_scan['candidate_orders'] ?? 0 );
    $legacy_orders_scanned   = min( $legacy_candidate_orders, absint( $legacy_scan['orders_scanned'] ?? 0 ) );
    $legacy_scan_progress    = $legacy_candidate_orders > 0
        ? min( 100, (int) floor( ( $legacy_orders_scanned / $legacy_candidate_orders ) * 100 ) )
        : ( 'complete' === $legacy_scan_status ? 100 : 0 );
    $legacy_job       = (array) ( $legacy_migration_state['job'] ?? [] );
    $legacy_totals    = array_merge(
        [
            'orders_scanned'   => 0,
            'documents_seen'   => 0,
            'imported'         => 0,
            'already_imported' => 0,
            'skipped'          => 0,
            'failed'           => 0,
        ],
        (array) ( $legacy_job['totals'] ?? [] )
    );
    $legacy_titles = array_merge(
        [ 'first' => '', 'second' => '' ],
        (array) ( $legacy_detection['legacy_option_titles'] ?? [] )
    );
    $legacy_detected_slots = array_values(
        array_intersect(
            [ 'first', 'second' ],
            array_unique(
                array_map(
                    'sanitize_key',
                    (array) ( $legacy_detection['detected_slots'] ?? [] )
                )
            )
        )
    );
    foreach ( (array) ( $legacy_migration_state['preview']['orders'] ?? [] ) as $legacy_preview_order ) {
        foreach ( (array) ( $legacy_preview_order['documents'] ?? [] ) as $legacy_preview_document ) {
            $legacy_preview_slot = sanitize_key( (string) ( $legacy_preview_document['source_slot'] ?? '' ) );
            if (
                in_array( $legacy_preview_slot, [ 'first', 'second' ], true )
                && ! in_array( $legacy_preview_slot, $legacy_detected_slots, true )
            ) {
                $legacy_detected_slots[] = $legacy_preview_slot;
            }
            if (
                isset( $legacy_titles[ $legacy_preview_slot ] )
                && '' === trim( (string) $legacy_titles[ $legacy_preview_slot ] )
            ) {
                $legacy_titles[ $legacy_preview_slot ] = sanitize_text_field(
                    (string) ( $legacy_preview_document['original_title'] ?? '' )
                );
            }
        }
    }
    $legacy_status = sanitize_key( (string) ( $legacy_job['status'] ?? 'idle' ) );
?>
<div class="codela-card" style="margin-top:20px;">
    <div class="codela-card-head">
        <div class="cdl-card-head-row">
            <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'box' ) ); ?></span>
            <div class="cdl-card-head-text">
                <h3><?php esc_html_e( 'Old Agreement Import', 'codela-commerce-toolkit' ); ?></h3>
                <span class="cdl-sub"><?php esc_html_e( 'Find agreement copies left in historical orders and move the selected documents into the Codela archive, even if the former plugin is no longer installed.', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>
    </div>
    <div class="codela-card-body cdl-p-0">
        <div class="cdl-list-group">
            <div class="cdl-list-item cdl-list-item--col">
                <div class="cdl-list-info">
                    <strong><?php esc_html_e( 'How does it work?', 'codela-commerce-toolkit' ); ?></strong>
                    <ol style="margin:8px 0 0 20px;display:grid;gap:6px;">
                        <li><?php esc_html_e( 'Scan: Historical orders are read without changing any order or document.', 'codela-commerce-toolkit' ); ?></li>
                        <li><?php esc_html_e( 'Review: You decide which detected document belongs to each Codela agreement type.', 'codela-commerce-toolkit' ); ?></li>
                        <li><?php esc_html_e( 'Import: Documents are copied only after your separate confirmation and existing Codela archives are never overwritten.', 'codela-commerce-toolkit' ); ?></li>
                    </ol>
                </div>
            </div>
            <?php if ( ! $legacy_enabled ) : ?>
                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Old agreement import is unavailable', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'The old agreement archive adapter is disabled by the site configuration.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            <?php elseif ( ! empty( $legacy_migration_state['error']['message'] ) ) : ?>
                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'The old agreement import tool could not be loaded', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php echo esc_html( $legacy_migration_state['error']['message'] ); ?></span>
                    </div>
                </div>
            <?php else : ?>
                <div
                    id="cdl-kvkk-legacy-scan"
                    class="cdl-legacy-scan"
                    data-status="<?php echo esc_attr( $legacy_scan_status ); ?>"
                >
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong data-scan-title>
                                <?php
                                $legacy_scan_status_labels = [
                                    'idle'     => __( 'Ready to scan', 'codela-commerce-toolkit' ),
                                    'running'  => __( 'Scanning old orders', 'codela-commerce-toolkit' ),
                                    'complete' => $legacy_candidate_orders > 0
                                        ? __( 'Scan completed', 'codela-commerce-toolkit' )
                                        : __( 'No old agreement archive was found', 'codela-commerce-toolkit' ),
                                    'failed'   => __( 'Scan stopped safely', 'codela-commerce-toolkit' ),
                                ];
                                echo esc_html( $legacy_scan_status_labels[ $legacy_scan_status ] ?? $legacy_scan_status_labels['idle'] );
                                ?>
                            </strong>
                            <span data-scan-copy>
                                <?php if ( 'idle' === $legacy_scan_status ) : ?>
                                    <?php esc_html_e( 'Press scan to inspect historical orders. Nothing will be imported or changed.', 'codela-commerce-toolkit' ); ?>
                                <?php elseif ( 'running' === $legacy_scan_status ) : ?>
                                    <?php esc_html_e( 'Orders are being inspected in small batches. You can see the progress below.', 'codela-commerce-toolkit' ); ?>
                                <?php elseif ( 'failed' === $legacy_scan_status ) : ?>
                                    <?php echo esc_html( (string) ( $legacy_scan['last_error']['message'] ?? __( 'The scan could not be completed. No order data was changed.', 'codela-commerce-toolkit' ) ) ); ?>
                                <?php elseif ( $legacy_candidate_orders > 0 ) : ?>
                                    <?php esc_html_e( 'Review the result and document mapping below before importing anything.', 'codela-commerce-toolkit' ); ?>
                                <?php else : ?>
                                    <?php esc_html_e( 'No database changes were made. You can scan again later.', 'codela-commerce-toolkit' ); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <div
                        class="cdl-list-item cdl-list-item--col cdl-legacy-scan__progress"
                        data-scan-progress-wrap
                        <?php if ( 'idle' === $legacy_scan_status ) : ?>hidden<?php endif; ?>
                    >
                        <div class="cdl-legacy-scan__progress-head">
                            <strong><?php esc_html_e( 'Scan progress', 'codela-commerce-toolkit' ); ?></strong>
                            <span data-scan-progress-text>
                                <?php
                                printf(
                                    /* translators: 1: scanned orders, 2: candidate orders. */
                                    esc_html__( '%1$d of %2$d orders inspected', 'codela-commerce-toolkit' ),
                                    esc_html( (string) $legacy_orders_scanned ),
                                    esc_html( (string) $legacy_candidate_orders )
                                );
                                ?>
                            </span>
                        </div>
                        <div
                            class="cdl-legacy-scan__progress-track"
                            role="progressbar"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="<?php echo esc_attr( (string) $legacy_scan_progress ); ?>"
                        >
                            <span data-scan-progress-bar style="width:<?php echo esc_attr( (string) $legacy_scan_progress ); ?>%;"></span>
                        </div>
                        <div class="cdl-legacy-scan__stats" data-scan-results <?php if ( 'complete' !== $legacy_scan_status ) : ?>hidden<?php endif; ?>>
                            <span><strong data-scan-stat="candidate_orders"><?php echo esc_html( (string) $legacy_candidate_orders ); ?></strong><?php esc_html_e( 'Candidate orders', 'codela-commerce-toolkit' ); ?></span>
                            <span><strong data-scan-stat="documents"><?php echo esc_html( (string) $legacy_scan_stats['documents'] ); ?></strong><?php esc_html_e( 'Documents found', 'codela-commerce-toolkit' ); ?></span>
                            <span><strong data-scan-stat="importable_documents"><?php echo esc_html( (string) $legacy_scan_stats['importable_documents'] ); ?></strong><?php esc_html_e( 'Importable', 'codela-commerce-toolkit' ); ?></span>
                            <span><strong data-scan-stat="valid_pdfs"><?php echo esc_html( (string) $legacy_scan_stats['valid_pdfs'] ); ?></strong><?php esc_html_e( 'Valid PDFs', 'codela-commerce-toolkit' ); ?></span>
                            <span><strong data-scan-stat="missing_pdfs"><?php echo esc_html( (string) $legacy_scan_stats['missing_pdfs'] ); ?></strong><?php esc_html_e( 'Missing PDFs', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                    </div>
                </div>

                <?php if ( in_array( $legacy_status, [ 'running', 'paused', 'complete', 'failed' ], true ) ) : ?>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong>
                                <?php
                                $legacy_status_labels = [
                                    'running'  => __( 'Import running in the background', 'codela-commerce-toolkit' ),
                                    'paused'   => __( 'Import paused because old agreement scanning was turned off', 'codela-commerce-toolkit' ),
                                    'complete' => __( 'Import completed', 'codela-commerce-toolkit' ),
                                    'failed'   => __( 'Import stopped safely', 'codela-commerce-toolkit' ),
                                ];
                                echo esc_html( $legacy_status_labels[ $legacy_status ] );
                                ?>
                            </strong>
                            <span>
                                <?php
                                printf(
                                    /* translators: 1: scanned orders, 2: imported documents, 3: already imported documents, 4: skipped documents, 5: failed documents. */
                                    esc_html__( 'Orders scanned: %1$d · Imported: %2$d · Already present: %3$d · Skipped: %4$d · Failed: %5$d', 'codela-commerce-toolkit' ),
                                    (int) $legacy_totals['orders_scanned'],
                                    (int) $legacy_totals['imported'],
                                    (int) $legacy_totals['already_imported'],
                                    (int) $legacy_totals['skipped'],
                                    (int) $legacy_totals['failed']
                                );
                                ?>
                            </span>
                            <?php if ( 'failed' === $legacy_status && ! empty( $legacy_job['last_error']['message'] ) ) : ?>
                                <span><?php echo esc_html( $legacy_job['last_error']['message'] ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

            <?php endif; ?>
        </div>
    </div>
</div>
<?php
if ( $legacy_enabled && empty( $legacy_migration_state['error'] ) ) :
?>
<div
    id="cdl-kvkk-legacy-scan-modal"
    class="cdl-modal-overlay cdl-kvkk-scan-modal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cdl-kvkk-legacy-scan-modal-title"
    aria-describedby="cdl-kvkk-legacy-scan-modal-description"
    aria-hidden="true"
>
    <div class="cdl-modal-card cdl-kvkk-scan-modal__card">
        <div class="cdl-modal-header cdl-modal-form-header">
            <div class="cdl-modal-title-group cdl-modal-form-title">
                <h3 id="cdl-kvkk-legacy-scan-modal-title" data-scan-modal-title>
                    <?php esc_html_e( 'Scanning old agreements', 'codela-commerce-toolkit' ); ?>
                </h3>
                <span id="cdl-kvkk-legacy-scan-modal-description" data-scan-modal-copy>
                    <?php esc_html_e( 'Historical orders are inspected safely in the background.', 'codela-commerce-toolkit' ); ?>
                </span>
            </div>
            <button
                type="button"
                class="cdl-modal-close"
                data-scan-modal-close
                aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>"
            >
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>

        <div class="cdl-modal-body cdl-kvkk-scan-modal__body" aria-live="polite">
            <div class="cdl-kvkk-scan-visual" data-scan-visual-state="<?php echo esc_attr( $legacy_scan_status ); ?>" aria-hidden="true">
                <span class="cdl-kvkk-scan-visual__orbit cdl-kvkk-scan-visual__orbit--one"></span>
                <span class="cdl-kvkk-scan-visual__orbit cdl-kvkk-scan-visual__orbit--two"></span>
                <div class="cdl-kvkk-scan-document">
                    <span class="cdl-kvkk-scan-document__fold"></span>
                    <span class="cdl-kvkk-scan-document__line cdl-kvkk-scan-document__line--wide"></span>
                    <span class="cdl-kvkk-scan-document__line"></span>
                    <span class="cdl-kvkk-scan-document__line cdl-kvkk-scan-document__line--short"></span>
                    <span class="cdl-kvkk-scan-document__beam"></span>
                    <span class="cdl-kvkk-scan-document__check">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="5 12 10 17 19 7"></polyline></svg>
                    </span>
                </div>
                <span class="cdl-kvkk-scan-visual__status">
                    <i></i>
                    <span data-scan-visual-label><?php esc_html_e( 'Preparing scan', 'codela-commerce-toolkit' ); ?></span>
                </span>
            </div>

            <div class="cdl-kvkk-scan-modal__progress">
                <div class="cdl-kvkk-scan-modal__progress-head">
                    <strong data-scan-modal-progress-text>
                        <?php esc_html_e( 'Preparing the secure scan…', 'codela-commerce-toolkit' ); ?>
                    </strong>
                    <span data-scan-modal-percentage><?php echo esc_html( (string) $legacy_scan_progress ); ?>%</span>
                </div>
                <div
                    class="cdl-kvkk-scan-modal__progress-track"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="<?php echo esc_attr( (string) $legacy_scan_progress ); ?>"
                    data-scan-modal-progress
                >
                    <span data-scan-modal-progress-bar style="width:<?php echo esc_attr( (string) $legacy_scan_progress ); ?>%;"></span>
                </div>
            </div>

            <div class="cdl-kvkk-scan-modal__metrics">
                <div>
                    <span><?php esc_html_e( 'Orders inspected', 'codela-commerce-toolkit' ); ?></span>
                    <strong data-scan-modal-stat="orders_scanned"><?php echo esc_html( (string) $legacy_orders_scanned ); ?></strong>
                </div>
                <div>
                    <span><?php esc_html_e( 'Documents found', 'codela-commerce-toolkit' ); ?></span>
                    <strong data-scan-modal-stat="documents"><?php echo esc_html( (string) $legacy_scan_stats['documents'] ); ?></strong>
                </div>
                <div>
                    <span><?php esc_html_e( 'Importable', 'codela-commerce-toolkit' ); ?></span>
                    <strong data-scan-modal-stat="importable_documents"><?php echo esc_html( (string) $legacy_scan_stats['importable_documents'] ); ?></strong>
                </div>
                <div>
                    <span><?php esc_html_e( 'Valid PDFs', 'codela-commerce-toolkit' ); ?></span>
                    <strong data-scan-modal-stat="valid_pdfs"><?php echo esc_html( (string) $legacy_scan_stats['valid_pdfs'] ); ?></strong>
                </div>
            </div>

            <div
                id="cdl-kvkk-legacy-review"
                class="cdl-kvkk-scan-review"
                tabindex="-1"
                <?php if ( 'complete' !== $legacy_scan_status || $legacy_candidate_orders < 1 ) : ?>hidden<?php endif; ?>
            >
                <div
                    id="cdl-kvkk-legacy-scan-summary"
                    class="cdl-legacy-review-summary"
                >
                    <span class="cdl-legacy-review-summary__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 6 9 17l-5-5"></path>
                        </svg>
                    </span>
                    <div class="cdl-list-info">
                        <strong data-scan-summary-count>
                            <?php
                            printf(
                                /* translators: %d: number of candidate orders. */
                                esc_html__( '%d candidate orders detected', 'codela-commerce-toolkit' ),
                                (int) ( $legacy_detection['candidate_order_count'] ?? 0 )
                            );
                            ?>
                        </strong>
                        <span>
                            <?php esc_html_e( 'Historical PDF references are resolved per order inside WordPress uploads. No former plugin needs to be installed or active.', 'codela-commerce-toolkit' ); ?>
                        </span>
                    </div>
                    <span class="cdl-badge cdl-badge-success cdl-legacy-review-summary__badge">
                        <?php esc_html_e( 'Scan complete', 'codela-commerce-toolkit' ); ?>
                    </span>
                </div>

                <?php if ( 'running' !== $legacy_status ) : ?>
                    <form
                        id="cdl-kvkk-legacy-import-form"
                        class="cdl-legacy-review-form"
                        method="post"
                        action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>"
                    >
                        <input type="hidden" name="action" value="codela_kvkk_legacy_import">
                        <?php wp_nonce_field( 'codela_kvkk_legacy_import' ); ?>

                        <div
                            class="cdl-list-item"
                            data-legacy-slot="first"
                            <?php if ( 'complete' === $legacy_scan_status && $legacy_candidate_orders > 0 && ! in_array( 'first', $legacy_detected_slots, true ) ) : ?>hidden<?php endif; ?>
                        >
                            <div class="cdl-list-info">
                                <strong><?php esc_html_e( 'First legacy contract', 'codela-commerce-toolkit' ); ?></strong>
                                <span data-legacy-title="first"><?php echo esc_html( $legacy_titles['first'] ?: __( 'No reliable historical title was found; inspect the old document before mapping.', 'codela-commerce-toolkit' ) ); ?></span>
                            </div>
                            <div class="codela-field">
                                <select name="first_document_type" required>
                                    <option value=""><?php esc_html_e( 'Choose destination…', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="distance_sales"><?php esc_html_e( 'Distance Sales Agreement', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="pre_information"><?php esc_html_e( 'Pre-Information Form', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="skip"><?php esc_html_e( 'Do not import this slot', 'codela-commerce-toolkit' ); ?></option>
                                </select>
                            </div>
                        </div>

                        <div
                            class="cdl-list-item"
                            data-legacy-slot="second"
                            <?php if ( 'complete' === $legacy_scan_status && $legacy_candidate_orders > 0 && ! in_array( 'second', $legacy_detected_slots, true ) ) : ?>hidden<?php endif; ?>
                        >
                            <div class="cdl-list-info">
                                <strong><?php esc_html_e( 'Second legacy contract', 'codela-commerce-toolkit' ); ?></strong>
                                <span data-legacy-title="second"><?php echo esc_html( $legacy_titles['second'] ?: __( 'No reliable historical title was found; inspect the old document before mapping.', 'codela-commerce-toolkit' ) ); ?></span>
                            </div>
                            <div class="codela-field">
                                <select name="second_document_type" required>
                                    <option value=""><?php esc_html_e( 'Choose destination…', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="distance_sales"><?php esc_html_e( 'Distance Sales Agreement', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="pre_information"><?php esc_html_e( 'Pre-Information Form', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="skip"><?php esc_html_e( 'Do not import this slot', 'codela-commerce-toolkit' ); ?></option>
                                </select>
                            </div>
                        </div>

                        <div class="cdl-list-item cdl-kvkk-scan-review__footer">
                            <div class="cdl-kvkk-scan-review__confirmation">
                                <input
                                    id="cdl-kvkk-confirm-archive-import"
                                    type="checkbox"
                                    name="confirm_archive_import"
                                    value="yes"
                                    required
                                >
                                <label for="cdl-kvkk-confirm-archive-import">
                                    <?php esc_html_e( 'I reviewed the displayed mappings. Import the historical copies without overwriting existing Codela archives. Legacy acceptance evidence will be marked “unknown”, not “accepted”.', 'codela-commerce-toolkit' ); ?>
                                </label>
                            </div>
                            <button type="submit" class="codela-btn codela-btn--primary">
                                <?php esc_html_e( 'Start Safe Archive Import', 'codela-commerce-toolkit' ); ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="cdl-kvkk-scan-modal__footer">
            <span class="cdl-kvkk-scan-modal__background-note" data-scan-modal-note>
                <?php esc_html_e( 'You can close this window; the scan will continue in the background.', 'codela-commerce-toolkit' ); ?>
            </span>
            <div class="cdl-kvkk-scan-modal__actions">
                <button type="button" class="cdl-btn-secondary" data-scan-modal-secondary>
                    <?php esc_html_e( 'Continue in Background', 'codela-commerce-toolkit' ); ?>
                </button>
                <button type="button" class="codela-btn codela-btn--primary" data-scan-modal-primary hidden>
                    <?php esc_html_e( 'Review Results', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>
    </div>
</div>
<?php
    /* translators: 1: inspected orders, 2: candidate orders. */
    $legacy_scan_progress_template = __( '%1$d of %2$d orders inspected', 'codela-commerce-toolkit' );
    /* translators: %d: number of candidate orders. */
    $legacy_scan_summary_template = __( '%d candidate orders detected', 'codela-commerce-toolkit' );
    $legacy_scan_js_config = [
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'codela_kvkk_legacy_scan' ),
        'initial' => [
            'status'           => $legacy_scan_status,
            'candidate_orders' => $legacy_candidate_orders,
            'orders_scanned'   => $legacy_orders_scanned,
            'progress'         => $legacy_scan_progress,
            'stats'            => $legacy_scan_stats,
            'titles'           => $legacy_titles,
            'slots'            => $legacy_detected_slots,
            'last_error'       => [
                'message' => sanitize_text_field( (string) ( $legacy_scan['last_error']['message'] ?? '' ) ),
            ],
        ],
        'strings' => [
            'idleTitle'       => __( 'Ready to scan', 'codela-commerce-toolkit' ),
            'runningTitle'    => __( 'Scanning old orders', 'codela-commerce-toolkit' ),
            'completeTitle'   => __( 'Scan completed', 'codela-commerce-toolkit' ),
            'emptyTitle'      => __( 'No old agreement archive was found', 'codela-commerce-toolkit' ),
            'failedTitle'     => __( 'Scan stopped safely', 'codela-commerce-toolkit' ),
            'idleCopy'        => __( 'Press scan to inspect historical orders. Nothing will be imported or changed.', 'codela-commerce-toolkit' ),
            'runningCopy'     => __( 'Orders are being inspected in small batches. You can see the progress below.', 'codela-commerce-toolkit' ),
            'completeCopy'    => __( 'Review the result and document mapping below before importing anything.', 'codela-commerce-toolkit' ),
            'emptyCopy'       => __( 'No database changes were made. You can scan again later.', 'codela-commerce-toolkit' ),
            'failedCopy'      => __( 'The scan could not be completed. No order data was changed.', 'codela-commerce-toolkit' ),
            'scanButton'      => __( 'Scan', 'codela-commerce-toolkit' ),
            'scanAgainButton' => __( 'Scan Again', 'codela-commerce-toolkit' ),
            'viewScanButton'  => __( 'View Scan', 'codela-commerce-toolkit' ),
            'progress'        => $legacy_scan_progress_template,
            'summary'         => $legacy_scan_summary_template,
            'unknownTitle'    => __( 'No reliable historical title was found; inspect the old document before mapping.', 'codela-commerce-toolkit' ),
            'requestFailed'   => __( 'The scan request failed. Check your connection and try again.', 'codela-commerce-toolkit' ),
            'starting'        => __( 'Starting scan…', 'codela-commerce-toolkit' ),
            'invalidResponse' => __( 'The server returned an invalid scan response.', 'codela-commerce-toolkit' ),
            'timeout'         => __( 'The scan request timed out. Try again.', 'codela-commerce-toolkit' ),
            'modalRunningTitle'  => __( 'Scanning old agreements', 'codela-commerce-toolkit' ),
            'modalRunningCopy'   => __( 'Historical orders and document references are being inspected safely in small batches.', 'codela-commerce-toolkit' ),
            'modalCompleteTitle' => __( 'Archive scan completed', 'codela-commerce-toolkit' ),
            'modalCompleteCopy'  => __( 'The archive is ready for your review. Nothing has been imported yet.', 'codela-commerce-toolkit' ),
            'modalEmptyTitle'    => __( 'No old agreement archive was found', 'codela-commerce-toolkit' ),
            'modalEmptyCopy'     => __( 'The scan completed without changing any order data.', 'codela-commerce-toolkit' ),
            'modalFailedTitle'   => __( 'The scan stopped safely', 'codela-commerce-toolkit' ),
            'modalFailedCopy'    => __( 'No order data was changed. You can safely try again.', 'codela-commerce-toolkit' ),
            'preparingProgress'  => __( 'Preparing the secure scan…', 'codela-commerce-toolkit' ),
            'visualPreparing'    => __( 'Preparing scan', 'codela-commerce-toolkit' ),
            'visualRunning'      => __( 'Inspecting archive', 'codela-commerce-toolkit' ),
            'visualComplete'     => __( 'Scan complete', 'codela-commerce-toolkit' ),
            'visualFailed'       => __( 'Scan stopped', 'codela-commerce-toolkit' ),
            'continueBackground' => __( 'Continue in Background', 'codela-commerce-toolkit' ),
            'reviewResults'      => __( 'Review Results', 'codela-commerce-toolkit' ),
            'tryAgain'           => __( 'Try Again', 'codela-commerce-toolkit' ),
            'closeButton'        => __( 'Close', 'codela-commerce-toolkit' ),
            'backgroundNote'     => __( 'You can close this window; the scan will continue in the background.', 'codela-commerce-toolkit' ),
            'completeNote'       => __( 'Review the detected documents before starting the import.', 'codela-commerce-toolkit' ),
            'emptyNote'          => __( 'No import action is required.', 'codela-commerce-toolkit' ),
        ],
    ];

    codela_enqueue_inline_script(
        'codela-kvkk-legacy-scan-config',
        'window.codelaKvkkLegacyScan = ' . wp_json_encode(
            $legacy_scan_js_config,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ) . ';',
        []
    );
endif;
?>
<?php endif; ?>
<?php
$buyer_data_js_config = [
    'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
    'action'          => 'codela_kvkk_buyer_data',
    'nonce'           => wp_create_nonce( 'codela_kvkk_buyer_data' ),
    'initialMappings' => $buyer_field_mappings,
    'revision'        => \Codela\Modules\Kvkk\Module::buyer_field_mapping_revision( $buyer_field_mappings ),
    'strings'         => [
        'automatic'         => __( 'Automatic', 'codela-commerce-toolkit' ),
        'customMapping'     => __( 'Custom mapping', 'codela-commerce-toolkit' ),
        'selectionRequired' => __( 'Selection required', 'codela-commerce-toolkit' ),
        'error'             => __( 'Error', 'codela-commerce-toolkit' ),
        'saving'            => __( 'Saving…', 'codela-commerce-toolkit' ),
        'saved'             => __( 'Saved', 'codela-commerce-toolkit' ),
        'saveError'         => __( 'The mapping could not be saved.', 'codela-commerce-toolkit' ),
        'testing'           => __( 'Testing…', 'codela-commerce-toolkit' ),
        'testError'         => __( 'The order could not be tested.', 'codela-commerce-toolkit' ),
        'enterOrder'        => __( 'Select a recent order or enter a valid order ID.', 'codela-commerce-toolkit' ),
        'invalidResponse'   => __( 'The server returned an invalid response.', 'codela-commerce-toolkit' ),
        'profile'           => __( 'Buyer profile', 'codela-commerce-toolkit' ),
        'found'             => __( 'Found', 'codela-commerce-toolkit' ),
        'missing'           => __( 'Missing', 'codela-commerce-toolkit' ),
        'conflict'          => __( 'Review', 'codela-commerce-toolkit' ),
        'emptyValue'        => __( 'No value found', 'codela-commerce-toolkit' ),
        'noBuyerData'       => __( 'No buyer data was returned for this order.', 'codela-commerce-toolkit' ),
        'candidateAdded'    => __( 'Detected options were added to the relevant mapping lists. Nothing was selected automatically.', 'codela-commerce-toolkit' ),
    ],
];
codela_enqueue_inline_script(
    'codela-kvkk-buyer-data-config',
    'window.codelaKvkkBuyerData = ' . wp_json_encode(
        $buyer_data_js_config,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) . ';',
    []
);
?>
