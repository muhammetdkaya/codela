<?php
/**
 * Codela Address Book — Billing address selector for My Account.
 * Single UI: Drawer-based address book.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$uid = get_current_user_id();
$raw_settings = function_exists( 'codela_b64_unserialize' )
    ? codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', [] ) )
    : get_option( 'codela_checkout_pro_settings', [] );
$s = is_array( $raw_settings ) ? $raw_settings : [];
$s = array_merge([
    'max_saved_addresses' => 5,
    'label_customer_type' => __( 'Customer Type', 'codela-commerce-toolkit' ),
], $s);

$list = [];
if ( class_exists( '\\Codela\\Modules\\CheckoutPro\\Module' ) ) {
    $ab = \Codela\Modules\CheckoutPro\Module::ab_get_addresses( (int) $uid );
    foreach ( $ab as $a ) {
        $fields = is_array( $a['fields'] ?? null ) ? $a['fields'] : [];
        $data   = [];
        foreach ( ['first_name','last_name','company','address_1','address_2','city','state','postcode','country','phone','email','neighborhood','district'] as $k ) {
            $bk = 'billing_' . $k;
            if ( array_key_exists( $bk, $fields ) ) {
                $data[$k] = (string) $fields[$bk];
            }
        }
        if ( empty( $data['city'] ) && ! empty( $data['district'] ) ) {
            $data['city'] = $data['district'];
        }
        if ( empty( $data['district'] ) && ! empty( $data['city'] ) ) {
            $data['district'] = $data['city'];
        }
        $list[] = [
            'id'         => (string) ( $a['id'] ?? '' ),
            'type'       => (string) ( $a['type'] ?? 'individual' ),
            'label'      => (string) ( $a['label'] ?? '' ),
            'created_at' => 0,
            'usage'      => is_array( $a['usage'] ?? null ) ? array_values( $a['usage'] ) : [ 'billing', 'shipping' ],
            'is_default_individual' => ! empty( $a['is_default_individual'] ),
            'is_default_company'    => ! empty( $a['is_default_company'] ),
            'is_default_shipping'   => ! empty( $a['is_default_shipping'] ),
            'data'       => $data,
            'invoice'    => [
                'customer_type' => (string) ( $fields['codela_customer_type'] ?? $a['type'] ?? 'individual' ),
                'personal_id'   => (string) ( $fields['codela_personal_id'] ?? ( $fields['codela_tckn'] ?? '' ) ),
                'business_id'   => (string) ( $fields['codela_business_id'] ?? ( $fields['codela_vkn'] ?? '' ) ),
                'tax_office'    => (string) ( $fields['codela_tax_office'] ?? '' ),
                'company_name'  => (string) ( $fields['codela_company_name'] ?? '' ),
            ],
        ];
    }
}

$addresses_url = wc_get_account_endpoint_url( 'edit-address' );
?>

<a href="<?php echo esc_url( $addresses_url ); ?>"
   class="codela-maa-back-link"
   style="display:inline-flex;align-items:center;gap:6px;margin-bottom:20px;font-size:13px;font-weight:500;color:inherit;text-decoration:none;opacity:.7;transition:opacity .15s;">
    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
    <?php esc_html_e( 'Back to Addresses', 'codela-commerce-toolkit' ); ?>
</a>

<?php include dirname( __DIR__, 2 ) . '/views/myaccount.php'; ?>
