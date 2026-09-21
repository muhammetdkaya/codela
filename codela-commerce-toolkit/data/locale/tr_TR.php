<?php
/**
 * Codela Locale Data Pack — tr_TR (Turkey)
 *
 * This file provides Turkey-specific default data for Codela modules.
 * Modules read from codela_locale_data() and fall back to manual entry
 * when no locale file exists.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

return [

    // ── Identity ──────────────────────────────────────────────────────────
    'locale'        => 'tr_TR',
    'country_code'  => 'TR',
    'currency'      => 'TRY',
    'phone_prefix'  => '90',

    // ── Cargo Carriers (cargo-tracking module) ────────────────────────────
    'cargo_carriers' => [
        'yurtici' => [
            'label'       => 'Yurtiçi Kargo',
            'track_url'   => 'https://www.yurticikargo.com/tr/online-islemler/gonderi-sorgula?code={tracking_no}',
            'logo_color'  => '#e63946',
        ],
        'aras' => [
            'label'       => 'Aras Kargo',
            'track_url'   => 'https://kargotakip.araskargo.com.tr/mainpage.aspx?code={tracking_no}',
            'logo_color'  => '#f4a261',
        ],
        'mng' => [
            'label'       => 'MNG Kargo',
            'track_url'   => 'https://www.mngkargo.com.tr/gonderi-sorgula?kargo_takip_no={tracking_no}',
            'logo_color'  => '#2a9d8f',
        ],
        'ptt' => [
            'label'       => 'PTT Kargo',
            'track_url'   => 'https://gonderitakip.ptt.gov.tr/Takip/UyGonderiTakipDetay?barkod={tracking_no}',
            'logo_color'  => '#e9c46a',
        ],
        'surat' => [
            'label'       => 'Sürat Kargo',
            'track_url'   => 'https://suratkargo.com.tr/KargoTakip/?kargotakipno={tracking_no}',
            'logo_color'  => '#e76f51',
        ],
        'hepsijet' => [
            'label'       => 'Hepsijet',
            'track_url'   => 'https://www.hepsijet.com/gonderi-takibi/{tracking_no}',
            'logo_color'  => '#e07a5f',
        ],
        'ups' => [
            'label'       => 'UPS',
            'track_url'   => 'https://www.ups.com.tr/gonderi_takip_goster.aspx?WaybillNumber={tracking_no}',
            'logo_color'  => '#8b5a2b',
        ],
    ],

    // Tax / Invoice fields (invoice-pdf, checkout-pro, accounting-export modules).
    'tax' => [
        'individual_id_label'  => 'T.C. Kimlik Numarası (TCKN)',
        'individual_id_format' => '11 hane',
        'corporate_id_label'   => 'Vergi Numarası (VKN)',
        'corporate_id_format'  => '10 hane',
        'invoice_series'       => 'WPC',
        'vat_rates'            => [ 0, 1, 10, 20 ],  // TR VAT rates
    ],

    // ── Privacy / Consent (kvkk module) ───────────────────────────────────
    'privacy' => [
        'law_name'        => 'KVKK',
        'law_full_name'   => 'Kişisel Verilerin Korunması Kanunu',
        'law_number'      => '6698',
        'default_consent_text' => 'Kişisel verilerimin işlenmesine ilişkin {link:Aydınlatma Metni} metnini okudum ve kabul ediyorum.',
        'default_marketing_text' => 'Kampanya ve duyuruları almak istiyorum.',
    ],

    // ── Address structure (address module) ────────────────────────────────
    'address' => [
        'levels'           => [ 'il', 'ilçe', 'mahalle' ],
        'postal_code_name' => 'Posta Kodu',
        'postal_code_mask' => '#####',
    ],

    // ── Installment display (taksit module) ───────────────────────────────
    'installment' => [
        'label' => 'Taksit Seçenekleri',
        'label_single' => 'Tek çekim',
        'banks' => [
            'Garanti BBVA', 'İş Bankası', 'Yapı Kredi', 'Akbank',
            'Ziraat Bankası', 'Halkbank', 'Vakıfbank', 'Denizbank', 'QNB Finansbank',
        ],
    ],

    // ── Marketplace (marketplace-sync module) ─────────────────────────────
    'marketplaces' => [
        'trendyol'   => [ 'label' => 'Trendyol',   'url' => 'https://www.trendyol.com' ],
        'hepsiburada'=> [ 'label' => 'Hepsiburada', 'url' => 'https://www.hepsiburada.com' ],
        'n11'        => [ 'label' => 'N11',         'url' => 'https://www.n11.com' ],
        'amazon_tr'  => [ 'label' => 'Amazon TR',   'url' => 'https://www.amazon.com.tr' ],
    ],

    // ── EFT / Bank Transfer (eft-notify module) ───────────────────────────
    'bank_transfer' => [
        'label'       => 'Havale / EFT',
        'banks' => [
            'Garanti BBVA', 'İş Bankası', 'Yapı Kredi', 'Akbank',
            'Ziraat Bankası', 'Halkbank', 'Vakıfbank', 'Denizbank',
        ],
    ],

    // ── WhatsApp defaults (whatsapp module) ───────────────────────────────
    'whatsapp' => [
        'default_country_prefix' => '90',
    ],

];
