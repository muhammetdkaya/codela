<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only.

$raw          = codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) );
$raw_settings = is_array( $raw ) ? $raw : [];
$s            = array_merge( [
    'max_saved_addresses'             => 5,
    'billing_required'                => 1,
    'billing_show_personal_id'        => 0,
    'billing_show_business_id'        => 1,
    'billing_show_tax_office'         => 1,
    'billing_show_company_name'       => 1,
    'billing_required_personal_id'    => 0,
    'billing_required_business_id'    => 1,
    'billing_required_tax_office'     => 1,
    'billing_required_company_name'   => 1,
    'personal_id_validation_mode'     => 'strict',
    'personal_id_capture_purpose'     => '',
], $raw_settings );

$schema = function_exists( 'codela_get_checkout_schema' ) ? codela_get_checkout_schema() : [];
$invoice_required_fields = [
    'billing_required_personal_id'  => [ 'require_personal_id', 'billing_show_personal_id', 'show_personal_id' ],
    'billing_required_business_id'  => [ 'require_business_id', 'billing_show_business_id', 'show_business_id' ],
    'billing_required_tax_office'   => [ 'require_tax_office', 'billing_show_tax_office', 'show_tax_office' ],
    'billing_required_company_name' => [ 'require_company_name', 'billing_show_company_name', 'show_company_name' ],
];
foreach ( $invoice_required_fields as $required_key => $field_settings ) {
    [ $schema_key, $visible_key, $visible_schema_key ] = $field_settings;
    if ( ! array_key_exists( $visible_key, $raw_settings ) ) {
        $s[ $visible_key ] = ! empty( $schema[ $visible_schema_key ] ) ? 1 : 0;
    }
    if ( ! array_key_exists( $required_key, $raw_settings ) ) {
        $s[ $required_key ] = ( ! empty( $s['billing_required'] ) && ! empty( $schema[ $schema_key ] ) ) ? 1 : 0;
    }
    if ( empty( $s[ $visible_key ] ) ) {
        $s[ $required_key ] = 0;
    }
}

$cdl_region_code = function_exists( 'codela_get_site_region' )
    ? strtoupper( trim( (string) codela_get_site_region() ) )
    : 'GLOBAL';
if ( '' === $cdl_region_code ) {
    $cdl_region_code = 'GLOBAL';
}
$cdl_individual_label = (string) ( $schema['type_individual_label'] ?? __( 'Individual', 'codela-commerce-toolkit' ) );
$cdl_company_label    = (string) ( $schema['type_company_label'] ?? __( 'Company', 'codela-commerce-toolkit' ) );
$cdl_personal_label   = (string) ( $schema['labels']['personal_id'] ?? __( 'Personal ID', 'codela-commerce-toolkit' ) );
$cdl_business_label   = (string) ( $schema['labels']['business_id'] ?? __( 'Business Tax ID', 'codela-commerce-toolkit' ) );
$cdl_tax_office_label = (string) ( $schema['labels']['tax_office'] ?? __( 'Tax Authority', 'codela-commerce-toolkit' ) );
$cdl_company_name_label = (string) ( $schema['labels']['company_name'] ?? __( 'Company Name', 'codela-commerce-toolkit' ) );

$cdl_capture_purposes = function_exists( 'codela_personal_id_capture_purposes' )
    ? codela_personal_id_capture_purposes()
    : [];
$cdl_current_purpose = sanitize_key( (string) ( $s['personal_id_capture_purpose'] ?? '' ) );
if ( ! array_key_exists( $cdl_current_purpose, $cdl_capture_purposes ) ) {
    $cdl_current_purpose = '';
}

$cdl_identity_active = function_exists( 'codela_identity_production_writes_ready' )
    && codela_identity_production_writes_ready();
$cdl_personal_locked = ! $cdl_identity_active || '' === $cdl_current_purpose;
$cdl_business_locked = ! $cdl_identity_active;

$cdl_show_validation_advanced = 'TR' === $cdl_region_code
    && 'format_only' === (string) $s['personal_id_validation_mode'];

$cdl_state_options = [
    'off'      => [
        'label'    => __( 'Off', 'codela-commerce-toolkit' ),
        'show'     => 0,
        'required' => 0,
    ],
    'optional' => [
        'label'    => __( 'Optional', 'codela-commerce-toolkit' ),
        'show'     => 1,
        'required' => 0,
    ],
    'required' => [
        'label'    => __( 'Required Field', 'codela-commerce-toolkit' ),
        'show'     => 1,
        'required' => 1,
    ],
];

$cdl_render_state_control = static function (
    string $field_key,
    string $field_label,
    string $description,
    string $show_name,
    string $required_name,
    bool $shown,
    bool $required,
    bool $lock_non_off = false
) use ( $cdl_state_options ) : void {
    $current_state = ! $shown ? 'off' : ( $required ? 'required' : 'optional' );
    ?>
    <div class="cdl-cp-setting-row" data-cdl-field-state="<?php echo esc_attr( $field_key ); ?>">
        <div class="cdl-list-info">
            <strong><?php echo esc_html( $field_label ); ?></strong>
            <span><?php echo esc_html( $description ); ?></span>
        </div>
        <input type="hidden" name="<?php echo esc_attr( $show_name ); ?>" value="<?php echo $shown ? '1' : '0'; ?>" data-cdl-show-input>
        <input type="hidden" name="<?php echo esc_attr( $required_name ); ?>" value="<?php echo $required ? '1' : '0'; ?>" data-cdl-required-input>
        <input type="hidden" name="<?php echo esc_attr( $show_name . '_intent_changed' ); ?>" value="0" data-cdl-intent-changed>
        <div class="cdl-cp-state-options" role="group" aria-label="<?php echo esc_attr( $field_label ); ?>">
            <?php foreach ( $cdl_state_options as $state_key => $option ) :
                $option_locked = $lock_non_off && 'off' !== $state_key;
                ?>
                <button
                    type="button"
                    class="cdl-cp-state-option <?php echo esc_attr( $current_state === $state_key ? 'is-active' : '' ); ?>"
                    data-cdl-state-option="<?php echo esc_attr( $state_key ); ?>"
                    data-cdl-show="<?php echo esc_attr( (string) $option['show'] ); ?>"
                    data-cdl-required="<?php echo esc_attr( (string) $option['required'] ); ?>"
                    aria-pressed="<?php echo $current_state === $state_key ? 'true' : 'false'; ?>"
                    <?php disabled( $option_locked ); ?>
                ><?php echo esc_html( $option['label'] ); ?></button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
};

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'checkout-pro' ) : false;
?>

<?php codela_enqueue_inline_style( 'codela-checkout-pro-settings', codela_capture_output( static function() { ?>
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-card .codela-card-body {
    padding: 0;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-card .cdl-list-group {
    border: 0;
    border-radius: 0;
    box-shadow: none;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-address-limit-row,
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-setting-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(290px, auto);
    align-items: center;
    gap: 22px;
    padding: 16px 22px;
    border-bottom: 1px solid var(--surface-line);
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-address-limit-row:hover,
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-setting-row:hover {
    background: transparent;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-address-limit-input {
    width: 92px;
    min-width: 92px;
    margin-left: auto;
    text-align: center;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-card .codela-card-body > .cdl-cp-setting-row:last-child,
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-card .cdl-list-group > .cdl-cp-address-limit-row:last-child {
    border-bottom: 0;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-purpose-field {
    width: min(420px, 100%);
    margin-left: auto;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-purpose-field select {
    width: 100%;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-options {
    display: grid;
    grid-template-columns: repeat(3, minmax(88px, 1fr));
    width: min(340px, 100%);
    padding: 2px;
    border: 1px solid var(--surface-line);
    border-radius: 6px;
    background: color-mix(in srgb, var(--surface-soft) 70%, transparent);
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option {
    min-height: 34px;
    padding: 6px 10px;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--text-2);
    font-size: 12px;
    font-weight: 650;
    line-height: 1.2;
    cursor: pointer;
    transition: background-color 0.16s ease, color 0.16s ease, opacity 0.16s ease;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option:hover:not(:disabled) {
    color: var(--text);
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option.is-active {
    background: var(--text);
    color: #ffffff;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option:focus-visible,
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced > summary:focus-visible {
    outline: 2px solid var(--accent);
    outline-offset: 2px;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced {
    margin: 0 22px 18px;
    border-bottom: 1px solid var(--surface-line);
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced > summary {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 13px 0;
    color: var(--text-2);
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    list-style: none;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced > summary::-webkit-details-marker {
    display: none;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced > summary::after {
    content: '+';
    margin-left: auto;
    color: var(--text-3);
    font-size: 17px;
    font-weight: 400;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced[open] > summary::after {
    content: '\2212';
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced .codela-icon {
    width: 15px !important;
    height: 15px !important;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced__body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(280px, 340px);
    align-items: start;
    gap: 22px;
    padding: 2px 0 16px;
}
#cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced__copy {
    margin: 0;
    color: var(--text-2);
    font-size: 12px;
    line-height: 1.55;
}
html.codela-theme-dark #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option.is-active,
body.codela-theme-dark #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option.is-active {
    background: #f1f5f9;
    color: #111827;
}
@media (max-width: 782px) {
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-address-limit-row,
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-setting-row {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
        padding: 16px 18px;
    }
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-address-limit-input,
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-purpose-field {
        width: 100%;
        margin-left: 0;
    }
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-options {
        width: 100%;
    }
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced {
        margin-right: 18px;
        margin-left: 18px;
    }
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-advanced__body {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
    }
}
@media (max-width: 480px) {
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-options {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    #cdl-submodule-settings-wrap[data-slug="checkout-pro"] .cdl-cp-state-option {
        padding-right: 6px;
        padding-left: 6px;
        font-size: 11px;
    }
}
<?php } ) ); ?>

<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="checkout-pro">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="checkout-pro" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="checkout-pro"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <section class="codela-card cdl-cp-card" aria-labelledby="cdl-checkout-addresses-title">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'map-pin' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3 id="cdl-checkout-addresses-title"><?php esc_html_e( 'Saved Billing Addresses', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Set how many billing addresses each customer can keep for faster checkout.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-cp-address-limit-row">
                        <label class="cdl-list-info" for="cdl-max-saved-addresses">
                            <strong><?php esc_html_e( 'Address limit per customer', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Applies to the saved billing address book in checkout and My Account.', 'codela-commerce-toolkit' ); ?></span>
                        </label>
                        <input class="cdl-cp-address-limit-input" id="cdl-max-saved-addresses" type="number" name="max_saved_addresses" min="1" max="10" value="<?php echo esc_attr( (string) $s['max_saved_addresses'] ); ?>">
                    </div>
                </div>
            </div>
        </section>

        <section
            id="cdl-personal-id-policy"
            class="codela-card cdl-cp-card"
            data-cdl-personal-policy
            data-cdl-vault-ready="<?php echo $cdl_identity_active ? '1' : '0'; ?>"
            aria-labelledby="cdl-personal-invoice-title"
        >
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'users' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3 id="cdl-personal-invoice-title"><?php echo esc_html( $cdl_individual_label ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Collect a personal identity number only for a documented invoicing need.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">
                    <div class="cdl-list-item cdl-cp-setting-row">
                        <div class="cdl-list-info">
                            <strong><label for="personal-id-capture-purpose"><?php esc_html_e( 'Personal ID Collection Purpose', 'codela-commerce-toolkit' ); ?></label></strong>
                            <span><?php esc_html_e( 'Choose the documented reason before enabling this field.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="codela-field cdl-cp-purpose-field">
                            <select id="personal-id-capture-purpose" name="personal_id_capture_purpose" data-cdl-purpose-select>
                                <option value="" <?php selected( '' === $cdl_current_purpose ); ?>><?php esc_html_e( '— Not selected (field stays off) —', 'codela-commerce-toolkit' ); ?></option>
                                <?php foreach ( $cdl_capture_purposes as $cdl_purpose_key => $cdl_purpose_label ) : ?>
                                <option value="<?php echo esc_attr( $cdl_purpose_key ); ?>" <?php selected( $cdl_current_purpose, $cdl_purpose_key ); ?>><?php echo esc_html( $cdl_purpose_label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <?php
                    $cdl_render_state_control(
                        'personal_id',
                        $cdl_personal_label,
                        __( 'Off by default. Optional and required collection need both a purpose and active encryption.', 'codela-commerce-toolkit' ),
                        'billing_show_personal_id',
                        'billing_required_personal_id',
                        ! empty( $s['billing_show_personal_id'] ),
                        ! empty( $s['billing_required_personal_id'] ),
                        $cdl_personal_locked
                    );
                    ?>

                    <?php if ( $cdl_show_validation_advanced ) : ?>
                    <details class="cdl-cp-advanced" <?php echo 'format_only' === (string) $s['personal_id_validation_mode'] ? 'open' : ''; ?>>
                        <summary><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?> <?php esc_html_e( 'Advanced / Test', 'codela-commerce-toolkit' ); ?></summary>
                        <div class="cdl-cp-advanced__body">
                            <p class="cdl-cp-advanced__copy"><?php esc_html_e( 'Production stores should use strict TCKN checksum validation. Format-only mode is intended for staging and test orders.', 'codela-commerce-toolkit' ); ?></p>
                            <div class="codela-field">
                                <label for="personal-id-validation-mode"><?php esc_html_e( 'TCKN Validation', 'codela-commerce-toolkit' ); ?></label>
                                <select id="personal-id-validation-mode" name="personal_id_validation_mode">
                                    <option value="strict" <?php selected( (string) $s['personal_id_validation_mode'], 'strict' ); ?>><?php esc_html_e( 'Strict checksum validation', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="format_only" <?php selected( (string) $s['personal_id_validation_mode'], 'format_only' ); ?>><?php esc_html_e( '11-digit format only (test sites)', 'codela-commerce-toolkit' ); ?></option>
                                </select>
                            </div>
                        </div>
                    </details>
                    <?php endif; ?>
            </div>
        </section>

        <section id="cdl-company-invoice-card" class="codela-card cdl-cp-card" aria-labelledby="cdl-company-invoice-title">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'receipt' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3 id="cdl-company-invoice-title"><?php echo esc_html( $cdl_company_label ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Choose which business invoice details appear for company customers.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">
                    <?php
                    $cdl_render_state_control(
                        'company_name',
                        $cdl_company_name_label,
                        __( 'Legal or registered business name shown on the invoice.', 'codela-commerce-toolkit' ),
                        'billing_show_company_name',
                        'billing_required_company_name',
                        ! empty( $s['billing_show_company_name'] ),
                        ! empty( $s['billing_required_company_name'] )
                    );
                    $cdl_render_state_control(
                        'business_id',
                        $cdl_business_label,
                        __( 'Business tax identifier used by the selected region.', 'codela-commerce-toolkit' ),
                        'billing_show_business_id',
                        'billing_required_business_id',
                        ! empty( $s['billing_show_business_id'] ),
                        ! empty( $s['billing_required_business_id'] ),
                        $cdl_business_locked
                    );
                    if ( ! empty( $schema['supports_tax_office'] ) ) {
                        $cdl_render_state_control(
                            'tax_office',
                            $cdl_tax_office_label,
                            __( 'Tax authority or office associated with the business.', 'codela-commerce-toolkit' ),
                            'billing_show_tax_office',
                            'billing_required_tax_office',
                            ! empty( $s['billing_show_tax_office'] ),
                            ! empty( $s['billing_required_tax_office'] )
                        );
                    }
                    ?>
            </div>
        </section>
    </div>

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_script( 'codela-checkout-pro-settings', codela_capture_output( static function() { ?>(function(){
    var root = document.querySelector('#cdl-submodule-settings-wrap[data-slug="checkout-pro"]');
    if (!root) return;

    function setState(control, option, markChanged) {
        if (!control || !option) return;
        var showInput = control.querySelector('[data-cdl-show-input]');
        var requiredInput = control.querySelector('[data-cdl-required-input]');
        var changedInput = control.querySelector('[data-cdl-intent-changed]');
        if (showInput) showInput.value = option.getAttribute('data-cdl-show') === '1' ? '1' : '0';
        if (requiredInput) requiredInput.value = option.getAttribute('data-cdl-required') === '1' ? '1' : '0';
        if (markChanged && changedInput) changedInput.value = '1';
        control.querySelectorAll('[data-cdl-state-option]').forEach(function(candidate){
            var active = candidate === option;
            candidate.classList.toggle('is-active', active);
            candidate.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    root.querySelectorAll('[data-cdl-field-state]').forEach(function(control){
        control.querySelectorAll('[data-cdl-state-option]').forEach(function(option){
            option.addEventListener('click', function(){
                if (!option.disabled) setState(control, option, true);
            });
        });
    });

    var policy = root.querySelector('[data-cdl-personal-policy]');
    if (!policy) return;
    var purpose = policy.querySelector('[data-cdl-purpose-select]');
    var personalControl = policy.querySelector('[data-cdl-field-state="personal_id"]');
    var businessControl = root.querySelector('[data-cdl-field-state="business_id"]');
    var vaultReady = policy.getAttribute('data-cdl-vault-ready') === '1';

    function syncVaultControl(control) {
        if (!control) return;
        control.querySelectorAll('[data-cdl-state-option]').forEach(function(option){
            if (option.getAttribute('data-cdl-state-option') === 'off') return;
            option.disabled = !vaultReady;
        });
    }

    function syncPersonalAvailability() {
        if (!personalControl) return;
        var available = vaultReady && purpose && purpose.value !== '';
        personalControl.querySelectorAll('[data-cdl-state-option]').forEach(function(option){
            if (option.getAttribute('data-cdl-state-option') === 'off') return;
            option.disabled = !available;
        });
    }

    if (purpose) purpose.addEventListener('change', syncPersonalAvailability);
    syncVaultControl(businessControl);
    syncPersonalAvailability();
})();<?php } ) ); ?>
