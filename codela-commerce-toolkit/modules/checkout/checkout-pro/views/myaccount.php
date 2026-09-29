<?php
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).
/**
 * My Account → My Billing Addresses
 * Overlay HTML burada PHP ile render edilir — JS body.append() kullanmaz.
 * Variables: $uid, $s, $list (caller: render_myaccount_page)
 */
$invoice_fields_on  = true; // hep aktif
$max_addr    = (int) ( $s['max_saved_addresses'] ?? 5 );
$can_add     = count( $list ) < $max_addr;
$schema = isset( $schema ) && is_array( $schema )
    ? $schema
    : ( function_exists( 'codela_get_checkout_schema' ) ? codela_get_checkout_schema() : [] );
$invoice_schema_settings = [
    'personal_id'  => [ 'show_personal_id', 'require_personal_id', 'billing_show_personal_id', 'billing_required_personal_id', 'individual', 'supports_personal_id' ],
    'business_id'  => [ 'show_business_id', 'require_business_id', 'billing_show_business_id', 'billing_required_business_id', 'company', 'supports_business_id' ],
    'tax_office'   => [ 'show_tax_office', 'require_tax_office', 'billing_show_tax_office', 'billing_required_tax_office', 'company', 'supports_tax_office' ],
    'company_name' => [ 'show_company_name', 'require_company_name', 'billing_show_company_name', 'billing_required_company_name', 'company', 'supports_company_name' ],
];
foreach ( $invoice_schema_settings as $field_name => $field_settings ) {
    [ $show_schema_key, $require_schema_key, $show_setting_key, $require_setting_key, $field_group, $supports_key ] = $field_settings;

    // Capability gate (supports_*) is decoupled from the default-show value so a
    // field that is OFF by default (personal_id) can still be enabled by the
    // merchant setting. Falls back to the default-show key for older schemas.
    $supported = array_key_exists( $supports_key, $schema )
        ? ! empty( $schema[ $supports_key ] )
        : ! empty( $schema[ $show_schema_key ] );

    $effective_show = $supported && (
        array_key_exists( $show_setting_key, $s )
            ? ! empty( $s[ $show_setting_key ] )
            : ! empty( $schema[ $show_schema_key ] )
    );
    $schema[ $show_schema_key ] = $effective_show;

    $effective_required = $effective_show && (
        array_key_exists( $require_setting_key, $s )
            ? ! empty( $s[ $require_setting_key ] )
            : ! empty( $schema[ $require_schema_key ] )
    );
    $schema[ $require_schema_key ] = $effective_required;

    if ( isset( $schema['fields'][ $field_group ][ $field_name ] ) ) {
        $schema['fields'][ $field_group ][ $field_name ]['visible']  = $effective_show;
        $schema['fields'][ $field_group ][ $field_name ]['required'] = $effective_required;
    }
}
// $codela_force_checkout_view: set by the admin module preview, which renders
// the checkout cards outside a checkout request.
$is_checkout_view = ! empty( $codela_force_checkout_view ) || (
    function_exists( 'is_checkout' )
    && is_checkout()
    && ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url() )
);
$initial_billing_validation  = is_array( $initial_billing_validation ?? null ) ? $initial_billing_validation : [];
$initial_shipping_validation = is_array( $initial_shipping_validation ?? null ) ? $initial_shipping_validation : [];
$codela_initial_validation_status = static function ( array $validation ): array {
    $invalid = ! empty( $validation['applicable'] ) && empty( $validation['valid'] );
    $labels  = [];
    foreach ( is_array( $validation['errors'] ?? null ) ? $validation['errors'] : [] as $error ) {
        if ( is_array( $error ) && ! empty( $error['label'] ) ) {
            $labels[] = (string) $error['label'];
        }
    }
    return [
        'invalid' => $invalid,
        'text'    => $invalid
            ? sprintf(
                /* translators: %s: comma-separated missing or invalid address fields. */
                __( 'Missing or invalid: %s', 'codela-commerce-toolkit' ),
                implode( ', ', array_values( array_unique( $labels ) ) )
            )
            : '',
    ];
};
$initial_billing_status  = $codela_initial_validation_status( $initial_billing_validation );
$initial_shipping_status = $codela_initial_validation_status( $initial_shipping_validation );
?>
<div class="codela-myaccount-addresses">

    <?php if ( $is_checkout_view ) : ?>
    <div id="codela-checkout-address-overview" class="codela-checkout-address-overview" aria-live="polite">
        <section id="codela-checkout-delivery-summary" class="codela-checkout-address-summary<?php echo ! empty( $initial_shipping_status['invalid'] ) ? ' is-incomplete' : ''; ?>" data-context="shipping"<?php echo empty( $show_delivery_summary ) ? ' style="display:none;"' : ''; ?><?php echo ! empty( $initial_shipping_status['invalid'] ) ? ' aria-invalid="true"' : ''; ?>>
            <span class="codela-checkout-address-summary__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h11v10H3z"/><path d="M14 9h4l3 3v4h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/></svg>
            </span>
            <span class="codela-checkout-address-summary__body">
                <strong><?php esc_html_e( 'Delivery address', 'codela-commerce-toolkit' ); ?></strong>
                <span id="codela-checkout-delivery-content"><?php echo esc_html( (string) ( $initial_shipping_summary ?? __( 'No address selected', 'codela-commerce-toolkit' ) ) ); ?></span>
                <span id="codela-checkout-delivery-status" class="codela-checkout-address-summary__status"<?php echo empty( $initial_shipping_status['invalid'] ) ? ' hidden' : ''; ?>><?php echo esc_html( (string) $initial_shipping_status['text'] ); ?></span>
            </span>
            <button type="button" class="codela-checkout-address-summary__change" data-codela-address-context="shipping"><?php echo esc_html( ! empty( $initial_shipping_status['invalid'] ) ? __( 'Fix', 'codela-commerce-toolkit' ) : __( 'Change', 'codela-commerce-toolkit' ) ); ?></button>
        </section>

        <section id="codela-checkout-billing-summary" class="codela-checkout-address-summary<?php echo ! empty( $initial_billing_status['invalid'] ) ? ' is-incomplete' : ''; ?>" data-context="billing"<?php echo ! empty( $initial_billing_status['invalid'] ) ? ' aria-invalid="true"' : ''; ?>>
            <span class="codela-checkout-address-summary__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18l-3-2-3 2-3-2-3 2-2-1.4z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
            </span>
            <span class="codela-checkout-address-summary__body">
                <strong><?php esc_html_e( 'Billing details', 'codela-commerce-toolkit' ); ?></strong>
                <span id="codela-checkout-billing-content"><?php echo esc_html( (string) ( $initial_billing_summary ?? __( 'No address selected', 'codela-commerce-toolkit' ) ) ); ?></span>
                <span id="codela-checkout-billing-status" class="codela-checkout-address-summary__status"<?php echo empty( $initial_billing_status['invalid'] ) ? ' hidden' : ''; ?>><?php echo esc_html( (string) $initial_billing_status['text'] ); ?></span>
            </span>
            <button type="button" class="codela-checkout-address-summary__change" data-codela-address-context="billing"><?php echo esc_html( ! empty( $initial_billing_status['invalid'] ) ? __( 'Fix', 'codela-commerce-toolkit' ) : __( 'Change', 'codela-commerce-toolkit' ) ); ?></button>
        </section>
    </div>
    <?php else : ?>
    <div class="codela-maa-header">
        <h2><?php esc_html_e( 'Saved Addresses', 'codela-commerce-toolkit' ); ?></h2>
        <?php if ( $can_add ) : ?>
        <button type="button" id="codela-maa-add-btn" class="codela-maa-btn codela-maa-btn--primary">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            <?php esc_html_e( 'Add New Address', 'codela-commerce-toolkit' ); ?>
        </button>
        <?php else : ?>
        <span class="codela-maa-limit-note"><?php /* translators: %d: maximum number of saved addresses. */ printf( esc_html__( 'Maximum %d addresses', 'codela-commerce-toolkit' ), (int) $max_addr ); ?></span>
        <?php endif; ?>
    </div>

    <div id="codela-maa-grid" class="codela-maa-grid">
        <!-- JS renderGrid() ile doldurulur -->
    </div>
    <?php endif; ?>

</div>

<?php if ( $is_checkout_view ) : ?>
<div id="codela-maa-picker-overlay" class="codela-maa-overlay codela-maa-picker-overlay" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="codela-maa-picker-title">
    <div class="codela-maa-drawer codela-maa-picker-drawer">
        <div class="codela-maa-drawer__handle"></div>
        <div class="codela-maa-drawer__head">
            <h3 id="codela-maa-picker-title" class="codela-maa-drawer__title"><?php esc_html_e( 'Choose an address', 'codela-commerce-toolkit' ); ?></h3>
            <button type="button" id="codela-maa-picker-close" class="codela-maa-close-btn" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div id="codela-maa-picker-list" class="codela-maa-picker-list"></div>
        <?php if ( $can_add ) : ?>
        <div class="codela-maa-drawer__footer">
            <button type="button" id="codela-maa-picker-add" class="codela-maa-btn codela-maa-btn--primary">
                <?php esc_html_e( 'Add New Address', 'codela-commerce-toolkit' ); ?>
            </button>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════════
     OVERLAY + DRAWER — PHP'den render (JS flash yok, buton sorunu yok)
     ═══════════════════════════════════════════════════════════════ -->
<div id="codela-maa-overlay" class="codela-maa-overlay" style="display:none;" role="dialog" aria-modal="true">
    <div class="codela-maa-drawer">
        <div class="codela-maa-drawer__handle"></div>

        <div class="codela-maa-drawer__head">
            <h3 id="codela-maa-drawer-title" class="codela-maa-drawer__title"><?php esc_html_e( 'Add New Address', 'codela-commerce-toolkit' ); ?></h3>
            <button type="button" id="codela-maa-close-btn" class="codela-maa-close-btn" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>" style="width:32px;height:32px;border-radius:50%;background:rgba(0,0,0,0.06);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>

        <div id="codela-maa-form-error" class="codela-maa-form-error" role="alert" hidden></div>

        <!-- Adres Etiketi -->
        <div class="codela-maa-form-group">
            <label for="codela-maa-form-label"><?php esc_html_e( 'Address Label', 'codela-commerce-toolkit' ); ?></label>
            <input type="text" id="codela-maa-form-label" placeholder="<?php esc_attr_e( 'e.g. Home, Work, Company…', 'codela-commerce-toolkit' ); ?>" autocomplete="off">
        </div>

        <!-- Customer Type Toggle — always show -->
        <div class="codela-maa-form-group codela-maa-billing-only">
            <label><?php echo esc_html( (string) ( $s['label_customer_type'] ?? __( 'Customer Type', 'codela-commerce-toolkit' ) ) ); ?></label>
            <div class="codela-maa-type-toggle">
                <button type="button" class="codela-maa-type-btn is-active" data-type="individual">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <?php echo esc_html( $schema['type_individual_label'] ?? __( 'Individual', 'codela-commerce-toolkit' ) ); ?>
                </button>
                <button type="button" class="codela-maa-type-btn" data-type="company">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    <?php echo esc_html( $schema['type_company_label'] ?? __( 'Corporate', 'codela-commerce-toolkit' ) ); ?>
                </button>
            </div>
        </div>

        <!-- Ad Soyad -->
        <div class="codela-maa-form-grid">
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-fname"><?php esc_html_e( 'First Name', 'codela-commerce-toolkit' ); ?> <span class="codela-maa-required">*</span></label>
                <input type="text" id="codela-maa-form-fname" autocomplete="given-name">
            </div>
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-lname"><?php esc_html_e( 'Last Name', 'codela-commerce-toolkit' ); ?> <span class="codela-maa-required">*</span></label>
                <input type="text" id="codela-maa-form-lname" autocomplete="family-name">
            </div>
        </div>

        <!-- Address (Province / District / Neighborhood / Street order) -->
        <?php $use_addr_selects = function_exists( 'codela_get_site_region' ) && strtoupper( (string) codela_get_site_region() ) === 'TR'; ?>
        <div class="codela-maa-form-grid">
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-state"><?php esc_html_e( 'Province', 'codela-commerce-toolkit' ); ?> <span class="codela-maa-required">*</span></label>
                <?php if ( $use_addr_selects && function_exists( 'WC' ) ) :
                    $tr_states = WC()->countries->get_states( 'TR' );
                    if ( ! empty( $tr_states ) && is_array( $tr_states ) ) : ?>
                <select id="codela-maa-form-state" autocomplete="address-level1">
                    <option value=""><?php esc_html_e( 'Select province', 'codela-commerce-toolkit' ); ?></option>
                    <?php foreach ( $tr_states as $code => $name ) : ?>
                    <option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
                    <?php endforeach; ?>
                </select>
                    <?php else : ?>
                <input type="text" id="codela-maa-form-state" autocomplete="address-level1" placeholder="<?php esc_attr_e( 'e.g. Istanbul', 'codela-commerce-toolkit' ); ?>">
                    <?php endif; ?>
                <?php else : ?>
                <input type="text" id="codela-maa-form-state" autocomplete="address-level1" placeholder="<?php esc_attr_e( 'e.g. Istanbul', 'codela-commerce-toolkit' ); ?>">
                <?php endif; ?>
            </div>
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-city"><?php esc_html_e( 'District', 'codela-commerce-toolkit' ); ?> <span class="codela-maa-required">*</span></label>
                <?php if ( $use_addr_selects ) : ?>
                <select id="codela-maa-form-city">
                    <option value=""><?php esc_html_e( 'Select district', 'codela-commerce-toolkit' ); ?></option>
                </select>
                <?php else : ?>
                <input type="text" id="codela-maa-form-city" autocomplete="address-level2" placeholder="<?php esc_attr_e( 'e.g. Fatih', 'codela-commerce-toolkit' ); ?>">
                <?php endif; ?>
            </div>
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-neighborhood"><?php esc_html_e( 'Neighborhood', 'codela-commerce-toolkit' ); ?><?php if ( $use_addr_selects ) : ?> <span class="codela-maa-required">*</span><?php endif; ?></label>
                <?php if ( $use_addr_selects ) : ?>
                <select id="codela-maa-form-neighborhood">
                    <option value=""><?php esc_html_e( 'Select neighborhood', 'codela-commerce-toolkit' ); ?></option>
                </select>
                <?php else : ?>
                <input type="text" id="codela-maa-form-neighborhood" placeholder="<?php esc_attr_e( 'e.g. Zeyrek', 'codela-commerce-toolkit' ); ?>" autocomplete="off">
                <?php endif; ?>
            </div>
        </div>

        <div class="codela-maa-form-group">
            <label for="codela-maa-form-addr1"><?php esc_html_e( 'Street / Road', 'codela-commerce-toolkit' ); ?> <span class="codela-maa-required">*</span></label>
            <input type="text" id="codela-maa-form-addr1" placeholder="<?php esc_attr_e( 'Street / Road / No', 'codela-commerce-toolkit' ); ?>" autocomplete="address-line1">
        </div>
        <div class="codela-maa-form-group">
            <label for="codela-maa-form-addr2"><?php esc_html_e( 'Apartment / Unit / Floor', 'codela-commerce-toolkit' ); ?> <span style="font-weight:400;color:#94a3b8;">(<?php esc_html_e( 'opsiyonel', 'codela-commerce-toolkit' ); ?>)</span></label>
            <input type="text" id="codela-maa-form-addr2" autocomplete="address-line2">
        </div>

        <div class="codela-maa-form-grid">
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-postcode"><?php esc_html_e( 'Postal Code', 'codela-commerce-toolkit' ); ?></label>
                <input type="text" id="codela-maa-form-postcode" autocomplete="postal-code" inputmode="numeric">
            </div>
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-phone"><?php esc_html_e( 'Phone', 'codela-commerce-toolkit' ); ?></label>
                <input type="tel" id="codela-maa-form-phone" autocomplete="tel">
            </div>
        </div>

        <div class="codela-maa-form-group codela-maa-billing-only">
            <label for="codela-maa-form-email"><?php esc_html_e( 'Email', 'codela-commerce-toolkit' ); ?> <span class="codela-maa-required">*</span></label>
            <input type="email" id="codela-maa-form-email" autocomplete="email">
        </div>

        <!-- Invoice Details — individual -->
        <?php if ( ! empty( $schema['show_personal_id'] ) ) : ?>
        <div id="codela-maa-inv-individual" class="codela-maa-inv-section">
            <div class="codela-maa-inv-divider"><?php esc_html_e( 'Personal Billing Details', 'codela-commerce-toolkit' ); ?></div>
            <div class="codela-maa-form-group">
                <label for="codela-maa-form-personal-id"><?php echo esc_html( $schema['labels']['personal_id'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) ); ?><?php if ( ! empty( $schema['require_personal_id'] ) ) : ?> <span class="codela-maa-required">*</span><?php endif; ?></label>
                <input type="text" id="codela-maa-form-personal-id" maxlength="<?php echo esc_attr( (string) ( $schema['fields']['individual']['personal_id']['maxlength'] ?? 64 ) ); ?>" autocomplete="off"<?php echo ! empty( $schema['require_personal_id'] ) ? ' aria-required="true"' : ''; ?>>
            </div>
        </div>
        <?php endif; ?>

        <!-- Invoice Details — corporate -->
        <div id="codela-maa-inv-company" class="codela-maa-inv-section" style="display:none;">
            <div class="codela-maa-inv-divider"><?php esc_html_e( 'Business Billing Details', 'codela-commerce-toolkit' ); ?></div>
            <div class="codela-maa-form-grid">
                <?php if ( ! empty( $schema['show_company_name'] ) ) : ?>
                <div class="codela-maa-form-group" style="grid-column:1/-1;">
                    <label for="codela-maa-form-company-name"><?php echo esc_html( $schema['labels']['company_name'] ?? __( 'Company Name', 'codela-commerce-toolkit' ) ); ?><?php if ( ! empty( $schema['require_company_name'] ) ) : ?> <span class="codela-maa-required">*</span><?php endif; ?></label>
                    <input type="text" id="codela-maa-form-company-name" autocomplete="organization"<?php echo ! empty( $schema['require_company_name'] ) ? ' aria-required="true"' : ''; ?>>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $schema['show_tax_office'] ) ) : ?>
                <div class="codela-maa-form-group">
                    <label for="codela-maa-form-tax-office"><?php echo esc_html( $schema['labels']['tax_office'] ?? __( 'Tax Office', 'codela-commerce-toolkit' ) ); ?><?php if ( ! empty( $schema['require_tax_office'] ) ) : ?> <span class="codela-maa-required">*</span><?php endif; ?></label>
                    <input type="text" id="codela-maa-form-tax-office" autocomplete="off"<?php echo ! empty( $schema['require_tax_office'] ) ? ' aria-required="true"' : ''; ?>>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $schema['show_business_id'] ) ) : ?>
                <div class="codela-maa-form-group">
                    <label for="codela-maa-form-business-id"><?php echo esc_html( $schema['labels']['business_id'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) ); ?><?php if ( ! empty( $schema['require_business_id'] ) ) : ?> <span class="codela-maa-required">*</span><?php endif; ?></label>
                    <input type="text" id="codela-maa-form-business-id" maxlength="<?php echo esc_attr( (string) ( $schema['fields']['company']['business_id']['maxlength'] ?? 64 ) ); ?>" autocomplete="off"<?php echo ! empty( $schema['require_business_id'] ) ? ' aria-required="true"' : ''; ?>>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer -->
        <div class="codela-maa-drawer__footer">
            <button type="button" id="codela-maa-save-btn" class="codela-maa-btn codela-maa-btn--primary">
                <?php esc_html_e( 'Save', 'codela-commerce-toolkit' ); ?>
            </button>
            <button type="button" id="codela-maa-cancel-btn" class="codela-maa-btn codela-maa-btn--ghost">
                <?php esc_html_e( 'Cancel', 'codela-commerce-toolkit' ); ?>
            </button>
        </div>
    </div>
</div>
