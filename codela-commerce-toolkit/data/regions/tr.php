<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once dirname( __DIR__, 2 ) . '/modules/kvkk/default-texts.php';

return [
    'region_code' => 'TR',
    'label'       => 'Türkiye',
    'country_code'=> 'TR',
    'default_locale' => 'tr_TR',
    'presets' => [
        'supports_autofill' => true,
        'source'            => 'tr_TR',
    ],
    'address' => [
        'levels'          => [ 'il', 'ilce', 'mahalle' ],
        'labels'          => [
            'il'      => 'İl',
            'ilce'    => 'İlçe',
            'mahalle' => 'Mahalle',
        ],
        'postal_code_name' => 'Posta Kodu',
    ],
    'tax' => [
        'system'             => 'vkn_tckn',
        'individual_id_type' => 'tckn',
        'corporate_id_type'  => 'vkn',
    ],
    'module_defaults' => [
        'cargo_tracking' => [
            'wa_default_code' => '90',
            'email_subject' => 'Siparişiniz Kargoya Verildi - #{order_id}',
            'email_body'      => "Merhaba {billing_first_name},\n\n#{order_id} numaralı siparişiniz kargoya verildi.\n\nKargo firması: {carrier_name}\nTakip numarası: {tracking_no}\nTakip bağlantısı: {tracking_url}\n\nSaygılarımızla,\n{shop_name}",
            'whatsapp_msg'    => "Merhaba {billing_first_name},\n\n#{order_id} numaralı siparişiniz kargoya verildi!\n\nKargo firması: {carrier_name}\nTakip numarası: {tracking_no}\n{tracking_url}\n\n{shop_name}",
            'sms_msg'         => 'Siparişiniz kargoya verildi. Sipariş no: #{order_id} Takip: {tracking_url}',
            'carriers'        => [
                'yurtici'  => [ 'label' => 'Yurtiçi Kargo', 'track_url' => 'https://www.yurticikargo.com/tr/online-servisler/gonderi-sorgula?code={tracking_no}', 'logo_color' => '#ef4444' ],
                'aras'     => [ 'label' => 'Aras Kargo', 'track_url' => 'https://kargotakip.araskargo.com.tr/mainpage.aspx?code={tracking_no}', 'logo_color' => '#dc2626' ],
                'mng'      => [ 'label' => 'MNG Kargo', 'track_url' => 'https://www.mngkargo.com.tr/gonderitakip?code={tracking_no}', 'logo_color' => '#f97316' ],
                'surat'    => [ 'label' => 'Sürat Kargo', 'track_url' => 'https://www.suratkargo.com.tr/KargoTakip/?kargotakip={tracking_no}', 'logo_color' => '#ea580c' ],
                'ptt'      => [ 'label' => 'PTT Kargo', 'track_url' => 'https://gonderitakip.ptt.gov.tr/Track/Verify?q={tracking_no}', 'logo_color' => '#1d4ed8' ],
                'hepsijet' => [ 'label' => 'HepsiJET', 'track_url' => 'https://www.hepsijet.com/gonderi-takibi/{tracking_no}', 'logo_color' => '#f59e0b' ],
                'kolay'    => [ 'label' => 'Kolay Gelsin', 'track_url' => 'https://www.kolaygelsin.com/shipments/{tracking_no}', 'logo_color' => '#0ea5e9' ],
            ],
        ],
        'kvkk' => [
            'ms_accept_label'  => json_decode( '"Mesafeli Sat\u0131\u015f S\u00f6zle\u015fmesini okudum ve kabul ediyorum."' ),
            'ob_accept_label'  => json_decode( '"\u00d6n Bilgilendirme Formunu okudum ve kabul ediyorum."' ),
            'checkbox_label'   => json_decode( '"Mesafeli Sat\u0131\u015f S\u00f6zle\u015fmesini ve \u00d6n Bilgilendirme Formunu okudum, kabul ediyorum. Ki\u015fisel verilerim {link:Ayd\u0131nlatma Metni} kapsam\u0131nda i\u015flenir."' ),
            'comm_label_title' => json_decode( '"\u0130leti\u015fim tercihim (opsiyonel)"' ),
            'comm_email_label' => json_decode( '"E-posta ile kampanya, f\u0131rsat ve al\u0131\u015fveri\u015f hat\u0131rlatmalar\u0131 almak istiyorum."' ),
            'comm_sms_label'   => json_decode( '"SMS ile kampanya, f\u0131rsat ve al\u0131\u015fveri\u015f hat\u0131rlatmalar\u0131 almak istiyorum."' ),
            'comm_wa_label'    => json_decode( '"WhatsApp ile kampanya, f\u0131rsat ve al\u0131\u015fveri\u015f hat\u0131rlatmalar\u0131 almak istiyorum."' ),
            'comm_consent_template' => json_decode( '"{{shop_name}} ma\u011fazas\u0131n\u0131n ileti\u015fim bilgilerimi kullanarak bana {{channels}} \u00fczerinden {{purpose}} g\u00f6ndermesini kabul ediyorum."' ),
            'mesafeli_satis'   => codela_kvkk_tr_distance_sales_text(),
            'on_bilgilendirme' => codela_kvkk_tr_pre_information_text(),
        ],
        'taksit' => [
            'title' => 'Ödeme Planları',
            'banks' => [
                'bonus'    => [ 'label' => 'Bonus (Garanti, TEB, Deniz)', 'enabled' => 1, 'rates' => [ 2 => 0, 3 => 0, 6 => 3.5, 9 => 6.9 ] ],
                'maximum'  => [ 'label' => 'Maximum (İş Bankası)', 'enabled' => 1, 'rates' => [ 2 => 0, 3 => 0, 6 => 3.5, 9 => 6.9 ] ],
                'world'    => [ 'label' => 'World (Yapı Kredi, Vakıf)', 'enabled' => 1, 'rates' => [ 2 => 0, 3 => 0, 6 => 3.5, 9 => 6.9 ] ],
                'axess'    => [ 'label' => 'Axess (Akbank)', 'enabled' => 1, 'rates' => [ 2 => 0, 3 => 0, 6 => 3.5, 9 => 6.9 ] ],
                'paraf'    => [ 'label' => 'Paraf (Halkbank)', 'enabled' => 1, 'rates' => [ 2 => 0, 3 => 0, 6 => 3.5, 9 => 6.9 ] ],
                'finans'   => [ 'label' => 'CardFinans (QNB)', 'enabled' => 1, 'rates' => [ 2 => 0, 3 => 0, 6 => 3.5, 9 => 6.9 ] ],
                'bankkart' => [ 'label' => 'Bankkart (Ziraat)', 'enabled' => 1, 'rates' => [ 2 => 0, 3 => 0, 6 => 3.5, 9 => 6.9 ] ],
            ],
        ],
        'eft_notify' => [
            'title'           => 'Havale / EFT Ödeme Bildirimi',
            'success_message' => 'Ödeme bildiriminiz başarıyla alındı, teşekkür ederiz.',
        ],
        'live_visitor' => [
            'counter_text' => 'Şu anda {n} kişi bu ürünü inceliyor',
            'fake_min'     => 5,
            'fake_max'     => 15,
            'design_style' => 'modern',
        ],
        'delivery_eta' => [
            'design_style'  => 'card',
            'cutoff_hour'   => 16,
            'cutoff_minute' => 0,
            'prep_days'     => 0,
            'transit_min'   => 1,
            'transit_max'   => 3,
            'working_days'  => [ 1, 2, 3, 4, 5, 6 ],
            'holidays'      => "2026-01-01\n2026-04-23\n2026-05-01\n2026-05-19\n2026-07-15\n2026-08-30\n2026-10-29\n2027-01-01\n2027-04-23\n2027-05-01\n2027-05-19\n2027-07-15\n2027-08-30\n2027-10-29",
            'msg_before'    => "Bugün saat {cutoff}'a kadar sipariş ver, {ship} kargoda!",
            'msg_after'     => 'Siparişin {ship} kargoya verilecek.',
            'msg_eta'       => 'Tahmini teslimat: {eta}',
        ],
        'urgency_badge' => [
            'design_style'    => 'badge',
            'stock_enable'    => 1,
            'stock_threshold' => 5,
            'stock_msg'       => 'Son {qty} ürün kaldı!',
            'hide_exact'      => 0,
            'timer_enable'    => 0,
            'timer_mode'      => 'evergreen',
            'timer_hours'     => 24,
            'timer_msg'       => 'Kampanya bitişine: {timer}',
        ],
        'trust_badges' => [
            'badges' => [
                [ 'type' => 'icon', 'icon' => 'lock',   'image_id' => 0, 'image_url' => '', 'label' => 'Güvenli Ödeme' ],
                [ 'type' => 'icon', 'icon' => 'wallet', 'image_id' => 0, 'image_url' => '', 'label' => 'Kapıda Ödeme' ],
                [ 'type' => 'icon', 'icon' => 'return', 'image_id' => 0, 'image_url' => '', 'label' => 'Koşulsuz İade' ],
                [ 'type' => 'icon', 'icon' => 'truck',  'image_id' => 0, 'image_url' => '', 'label' => 'Hızlı Kargo' ],
            ],
        ],
    ],
];
