<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

return [
    'locale'        => 'en_US',
    'country_code'  => 'US',
    'currency'      => 'USD',
    'phone_prefix'  => '1',
    'tax' => [
        'individual_id_label'  => 'Personal Tax ID',
        'individual_id_format' => 'Numbers only',
        'corporate_id_label'   => 'Company Tax ID',
        'corporate_id_format'  => 'Numbers only',
        'invoice_series'       => 'INV',
        'vat_rates'            => [ 0, 5, 10, 20 ],
    ],
    'privacy' => [
        'law_name'        => 'Privacy Policy',
        'law_full_name'   => 'Privacy Policy',
        'law_number'      => '',
        'default_consent_text' => 'I have read and accepted the {link:Privacy Policy}.',
        'default_marketing_text' => 'I would like to receive product updates and promotions.',
    ],
    'address' => [
        'levels'           => [ 'state', 'city', 'district' ],
        'postal_code_name' => 'ZIP / Postal Code',
        'postal_code_mask' => '',
    ],
    'installment' => [
        'label'        => 'Payment Options',
        'label_single' => 'Pay in full',
        'banks'        => [],
    ],
    'marketplaces' => [],
    'bank_transfer' => [
        'label' => 'Bank Transfer',
        'banks' => [],
    ],
    'whatsapp' => [
        'default_country_prefix' => '1',
    ],
];
