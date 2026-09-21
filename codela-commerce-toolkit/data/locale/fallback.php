<?php
/**
 * Codela Locale Data Pack — fallback (Global)
 *
 * Used when no locale-specific file exists.
 * Provides empty/generic structures so modules always receive
 * a consistent data shape — they render manual-entry fields
 * when arrays are empty.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

return [

    // ── Identity ──────────────────────────────────────────────────────────
    'locale'        => 'global',
    'country_code'  => '',
    'currency'      => '',
    'phone_prefix'  => '',

    // ── Cargo Carriers ────────────────────────────────────────────────────
    // Empty → cargo-tracking module renders manual name + URL fields
    'cargo_carriers' => [],

    // ── Tax / Invoice ─────────────────────────────────────────────────────
    'tax' => [
        'individual_id_label'  => 'Personal Tax ID',
        'individual_id_format' => '',
        'corporate_id_label'   => 'Company Tax ID',
        'corporate_id_format'  => '',
        'invoice_series'       => 'INV',
        'vat_rates'            => [ 0, 5, 10, 20, 25 ],
    ],

    // ── Privacy / Consent ─────────────────────────────────────────────────
    'privacy' => [
        'law_name'             => 'Privacy Policy',
        'law_full_name'        => 'Privacy Policy',
        'law_number'           => '',
        'default_consent_text' => 'I have read and accepted the {link:Privacy Policy}.',
        'default_marketing_text' => 'I would like to receive news and promotions.',
    ],

    // ── Address ───────────────────────────────────────────────────────────
    'address' => [
        'levels'           => [ 'state', 'city', 'district' ],
        'postal_code_name' => 'Postal Code',
        'postal_code_mask' => '',
    ],

    // ── Installment ───────────────────────────────────────────────────────
    'installment' => [
        'label'        => 'Payment Plans',
        'label_single' => 'Pay in full',
        'banks'        => [],
    ],

    // ── Marketplaces ──────────────────────────────────────────────────────
    // Empty → marketplace-sync module shows manual channel configuration
    'marketplaces' => [],

    // ── Bank Transfer ─────────────────────────────────────────────────────
    'bank_transfer' => [
        'label' => 'Bank Transfer',
        'banks' => [],
    ],

    // ── WhatsApp ──────────────────────────────────────────────────────────
    'whatsapp' => [
        'default_country_prefix' => '',
    ],

];
