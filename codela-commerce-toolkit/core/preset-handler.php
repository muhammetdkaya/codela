<?php
/**
 * Codela Preset Handler
 *
 * AJAX: wp_ajax_codela_apply_presets
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'codela_preset_option_module_map' ) ) {
    /**
     * Map preset-managed options to their owning module slugs.
     *
     * @return array<string,string>
     */
    function codela_preset_option_module_map() : array {
        return [
            'codela_cargo_settings'           => 'cargo-tracking',
            'codela_cart_recovery_settings'   => 'cart-recovery',
            'codela_delay_monitor_settings'   => 'delay-monitor',
            'codela_review_request_settings'  => 'review-request',
            'codela_payment_reminder_settings' => 'payment-reminder',
            'codela_stock_alert_settings'     => 'stock-alert',
            'codela_gift_wrap_settings'       => 'gift-wrap',
            'codela_eft_notify_settings'      => 'eft-notify',
            'codela_kvkk_settings'            => 'kvkk',
            'codela_live_visitor_settings'    => 'live-visitor',
            'codela_whatsapp_settings'        => 'whatsapp',
            'codela_quote_pdf_settings'       => 'quote-pdf',
            'codela_sms_settings'             => 'sms',
            'codela_email_settings'           => 'email',
        ];
    }
}

if ( ! function_exists( 'codela_preset_module_is_eligible' ) ) {
    function codela_preset_module_is_eligible( string $module_slug ) : bool {
        $module_slug = sanitize_key( $module_slug );
        if ( '' === $module_slug || ! class_exists( '\\Codela\\Core\\ModuleRegistry' ) ) {
            return false;
        }

        $registry = \Codela\Core\ModuleRegistry::instance();
        return null !== $registry->get( $module_slug ) && $registry->is_active( $module_slug );
    }
}

if ( ! function_exists( 'codela_preset_region_defaults' ) ) {
    function codela_preset_region_defaults( string $module_slug, string $region_key ) : array {
        if ( ! codela_preset_module_is_eligible( $module_slug ) || ! function_exists( 'codela_region_module_defaults' ) ) {
            return [];
        }

        return (array) codela_region_module_defaults( $region_key );
    }
}

if ( ! function_exists( 'codela_preset_override_region' ) ) {
    function codela_preset_override_region( string $requested_region ) : void {
        $region_map = [
            'tr'     => 'TR',
            'eu'     => 'EU',
            'us'     => 'US',
            'global' => 'global',
        ];
        $region = $region_map[ sanitize_key( $requested_region ) ] ?? '';
        if ( '' === $region ) {
            return;
        }

        add_filter( 'option_codela_settings', static function( $value ) use ( $region ) {
            $value = is_array( $value ) ? $value : [];
            $value['region'] = $region;
            return $value;
        } );

        if ( class_exists( '\\Codela\\Core\\RegionData' ) ) {
            \Codela\Core\RegionData::flush();
        }
        if ( class_exists( '\\Codela\\Core\\LocaleData' ) ) {
            \Codela\Core\LocaleData::flush();
        }
    }
}

/**
 * Region-based master template defaults for all modules.
 * Uses codela_region_default() → follows REGION, not WP locale.
 * Region=TR → Turkish | Region=EU/US/global → English
 */
function codela_get_master_template_defaults() : array {
    $R = 'codela_region_default';
    $defaults = [
        'codela_cargo_settings' => [
            'b64' => true,
            'fields' => [
                'email_subject' => $R([ 'TR' => 'Siparişiniz Kargoya Verildi — #{order_id}', 'en' => 'Your Order Has Been Shipped — #{order_id}' ]),
                'email_body'    => $R([ 'TR' => "Merhaba {customer_name},\n\n#{order_id} numaralı siparişiniz kargoya verildi.\n\nKargo: {carrier}\nTakip No: {tracking_no}\n\nTakip: {tracking_url}\n\nSaygılarımızla,\n{shop_name}", 'en' => "Hello {customer_name},\n\nYour order #{order_id} has been shipped.\n\nCarrier: {carrier}\nTracking: {tracking_no}\n\nTrack: {tracking_url}\n\nBest regards,\n{shop_name}" ]),
                'whatsapp_msg'  => $R([ 'TR' => "📦 #{order_id} numaralı siparişiniz kargoya verildi!\n\nKargo: {carrier}\nTakip No: {tracking_no}\nTakip: {tracking_url}\n\n_{shop_name}_", 'en' => "📦 Your order #{order_id} has been shipped!\n\nCarrier: {carrier}\nTracking: {tracking_no}\nTrack: {tracking_url}\n\n_{shop_name}_" ]),
                'sms_msg'       => $R([ 'TR' => 'Siparişiniz kargoya verildi. Sipariş: #{order_id} Kargo: {carrier_name} Takip: {tracking_no} - {shop_name}', 'en' => 'Your order #{order_id} has been shipped via {carrier_name}. Tracking: {tracking_no} - {shop_name}' ]),
            ],
        ],
        'codela_cart_recovery_settings' => [
            'b64' => true,
            'fields' => [
                'email_subject' => $R([ 'TR' => 'Sepetiniz sizi bekliyor! 🛒', 'en' => 'Your cart is waiting for you! 🛒' ]),
                'email_body'    => $R([ 'TR' => "Merhaba {first_name},\n\nSepetinizi tamamlamadan ayrıldığınızı fark ettik. Aşağıdaki linkten kaldığınız yerden devam edebilirsiniz:\n\n{recovery_link}\n\nTeşekkürler,\n{shop_name}", 'en' => "Hello {first_name},\n\nWe noticed that you left before completing your cart. You can safely continue where you left off using the link below:\n\n{recovery_link}\n\nThank you,\n{shop_name}" ]),
                'whatsapp_msg'  => $R([ 'TR' => "Merhaba {first_name} 👋\n\nSepetinizde ürünler unutmuşsunuz! Hemen siparişinizi tamamlayın: 🛒\n{recovery_link}\n\n_{shop_name}_", 'en' => "Hello {first_name} 👋\n\nYou left items in your cart! Click now to complete your order: 🛒\n{recovery_link}\n\n_{shop_name}_" ]),
                'sms_msg'       => $R([ 'TR' => 'Merhaba {first_name}, sepetinizde ürünler var. Tamamlayın: {recovery_link} - {shop_name}', 'en' => 'Hello {first_name}, you left items in your cart. Complete your order: {recovery_link} - {shop_name}' ]),
            ],
        ],
        'codela_delay_monitor_settings' => [
            'b64' => true,
            'fields' => [
                'email_subject'       => $R([ 'TR' => '📦 Siparişiniz henüz teslim edilmedi — #{order_id}', 'en' => '📦 Your order still has not been delivered — #{order_id}' ]),
                'email_body'          => $R([ 'TR' => "Merhaba {customer_name},\n\n#{order_id} numaralı siparişinizin kargoya verilmesinin üzerinden {delay_days} gün geçti ancak henüz teslim edildiği görünmüyor.\n\nKargonuzla ilgili bir sorun yaşıyorsanız lütfen bize ulaşın.\n\nKargo Takip: {tracking_url}\n\nSaygılarımızla,\n{shop_name}", 'en' => "Hello {customer_name},\n\nIt has been {delay_days} days since your order #{order_id} was shipped, but our systems show it has not been delivered yet.\n\nIf you are experiencing an issue with your shipment, please contact us.\n\nShipment Tracking: {tracking_url}\n\nBest regards,\n{shop_name}" ]),
                'whatsapp_msg'        => $R([ 'TR' => "Merhaba {customer_name} 👋\n\n#{order_id} numaralı siparişinizin kargoya verilmesinin üzerinden {delay_days} gün geçti. Kargonuz ulaşmadıysa lütfen bizimle iletişime geçin. 📦\n\nTakip: {tracking_url}\n\n_{shop_name}_", 'en' => "Hello {customer_name} 👋\n\nIt has been {delay_days} days since your order #{order_id} was shipped. If your shipment has not arrived, please contact us. 📦\n\nTracking: {tracking_url}\n\n_{shop_name}_" ]),
                'sms_msg'             => $R([ 'TR' => 'Merhaba {customer_name}, #{order_id} siparişiniz {delay_days} gün önce kargoya verildi. Ulaşmadıysa iletişime geçin. Takip: {tracking_url} - {shop_name}', 'en' => 'Hello {customer_name}, order #{order_id} was shipped {delay_days} days ago. If not delivered, contact us. Tracking: {tracking_url} - {shop_name}' ]),
                'admin_email_subject' => $R([ 'TR' => '[{shop_name}] Gecikmiş Kargo: #{order_id}', 'en' => '[{shop_name}] Delayed Shipment: #{order_id}' ]),
            ],
        ],
        'codela_review_request_settings' => [
            'b64' => true,
            'fields' => [
                'email_subject' => $R([ 'TR' => '⭐ Siparişiniz hakkında ne düşünüyorsunuz?', 'en' => '⭐ What did you think of your order?' ]),
                'email_body'    => $R([ 'TR' => "Merhaba {billing_first_name},\n\n#{order_id} numaralı siparişinizin üzerinden {days_since_order} gün geçti.\n\nDeneyiminizi paylaşır mısınız?\n{review_url}\n\nTeşekkürler,\n{shop_name}", 'en' => "Hello {billing_first_name},\n\nIt has been {days_since_order} days since order #{order_id}.\n\nWould you share your experience?\n{review_url}\n\nThank you,\n{shop_name}" ]),
                'whatsapp_msg'  => $R([ 'TR' => "Merhaba {billing_first_name} 🙏\n\nSiparişiniz nasıldı? ⭐ Yorum bırakın:\n{review_url}\n\n_{shop_name}_", 'en' => "Hello {billing_first_name} 🙏\n\nHow was your order? ⭐ Leave a review:\n{review_url}\n\n_{shop_name}_" ]),
                'sms_msg'       => $R([ 'TR' => 'Merhaba {billing_first_name}, #{order_id} siparişiniz nasıldı? Yorum bırakın: {review_url} - {shop_name}', 'en' => 'Hello {billing_first_name}, how was your order #{order_id}? Leave a review: {review_url} - {shop_name}' ]),
            ],
        ],

        'codela_payment_reminder_settings' => [
            'b64' => true,
            'fields' => [
                'email_subject' => $R([ 'TR' => 'Siparişinizi tamamlamayı unutmayın — #{order_id}', 'en' => 'Do not forget to complete your order — #{order_id}' ]),
                'email_body'    => $R([ 'TR' => "Merhaba {billing_first_name},\n\n#{order_id} numaralı siparişinizin ödemesi henüz alınmadı.\n\nÖdeme linki: {payment_url}\n\nSaygılarımızla,\n{shop_name}", 'en' => "Hello {billing_first_name},\n\nWe have not received payment for order #{order_id} yet.\n\nPayment link: {payment_url}\n\nBest regards,\n{shop_name}" ]),
                'whatsapp_msg'  => $R([ 'TR' => "Merhaba {billing_first_name}\n\n#{order_id} numaralı siparişinizin ödemesi bekleniyor.\n\n{shop_name}", 'en' => "Hello {billing_first_name}\n\nPayment for order #{order_id} is still pending.\n\n{shop_name}" ]),
                'sms_msg'       => $R([ 'TR' => 'Merhaba {billing_first_name}, #{order_id} ödemesi bekleniyor. Ödeme: {payment_url} - {shop_name}', 'en' => 'Hello {billing_first_name}, payment for order #{order_id} is pending. Pay here: {payment_url} - {shop_name}' ]),
            ],
        ],
        'codela_stock_alert_settings' => [
            'b64' => true,
            'fields' => [
                'email_subject_nostock'  => $R([ 'TR' => '[{shop_name}] Stok Bitti: {product_name}', 'en' => '[{shop_name}] Out of Stock: {product_name}' ]),
                'email_subject_low'      => $R([ 'TR' => '[{shop_name}] Düşük Stok: {product_name} ({stock_qty} adet)', 'en' => '[{shop_name}] Low Stock: {product_name} ({stock_qty} pcs)' ]),
                'email_body_nostock'     => $R([ 'TR' => "Merhaba,\n\n{product_name} ürününün stoğu tükendi.\n\nÜrüne git: {product_url}\n\nSaygılarımızla,\n{shop_name}", 'en' => "Hello,\n\n{product_name} is now out of stock.\n\nView product: {product_url}\n\nBest regards,\n{shop_name}" ]),
                'email_body_low'         => $R([ 'TR' => "Merhaba,\n\n{product_name} ürününde sadece {stock_qty} adet kaldı.\n\nÜrüne git: {product_url}\n\nSaygılarımızla,\n{shop_name}", 'en' => "Hello,\n\nOnly {stock_qty} units remain for {product_name}.\n\nView product: {product_url}\n\nBest regards,\n{shop_name}" ]),
                'whatsapp_msg_nostock'   => $R([ 'TR' => "🔴 *Stok Bitti!*\nÜrün: {product_name}\nSKU: {product_sku}\n\nAdmin: {product_url}", 'en' => "🔴 *Out of Stock!*\nProduct: {product_name}\nSKU: {product_sku}\n\nAdmin: {product_url}" ]),
                'whatsapp_msg_low'       => $R([ 'TR' => "🟡 *Düşük Stok Uyarısı*\nÜrün: {product_name}\nKalan: {stock_qty} adet\nSKU: {product_sku}\n\nAdmin: {product_url}", 'en' => "🟡 *Low Stock Alert*\nProduct: {product_name}\nRemaining: {stock_qty} pcs\nSKU: {product_sku}\n\nAdmin: {product_url}" ]),
                'sms_msg_nostock'        => $R([ 'TR' => 'Stok Bitti: {product_name}. SKU: {product_sku}. Admin: {product_url}', 'en' => 'Out of Stock: {product_name}. SKU: {product_sku}. Admin: {product_url}' ]),
                'sms_msg_low'            => $R([ 'TR' => 'Düşük Stok: {product_name}. Kalan: {stock_qty} adet. SKU: {product_sku}. Admin: {product_url}', 'en' => 'Low Stock Alert: {product_name}. Remaining: {stock_qty} pcs. SKU: {product_sku}. Admin: {product_url}' ]),
            ],
        ],
        'codela_gift_wrap_settings' => [
            'b64' => true,
            'fields' => [
                'label'            => $R([ 'TR' => 'Hediye paketi istiyorum', 'en' => 'I want gift wrapping' ]),
                'fee_label'        => $R([ 'TR' => 'Hediye Paketi', 'en' => 'Gift Wrap' ]),
                'note_label'       => $R([ 'TR' => 'Hediye Notu', 'en' => 'Gift Note' ]),
                'note_placeholder' => $R([ 'TR' => 'Notunuzu buraya yazın...', 'en' => 'Write your note here...' ]),
            ],
        ],
        'codela_eft_notify_settings' => [
            'b64' => true,
            'fields' => [
                'title'           => $R([ 'TR' => 'Havale/EFT Ödeme Bildirimi', 'en' => 'Bank Transfer / EFT Payment Notification' ]),
                'success_message' => $R([ 'TR' => 'Ödeme bildiriminiz başarıyla alındı, teşekkür ederiz.', 'en' => 'Your payment notification has been received successfully, thank you.' ]),
            ],
        ],
        'codela_kvkk_settings' => [
            'b64' => true,
            'fields' => [
                'checkbox_label'   => $R([ 'TR' => 'Sözleşmeleri okudum ve onaylıyorum.', 'en' => 'I have read and agree to the agreements.' ]),
                'ms_accept_label' => $R([ 'TR' => 'Mesafeli Satış Sözleşmesi\'ni okudum ve kabul ediyorum.', 'en' => 'I have read and accept the Distance Sales Agreement.' ]),
                'ob_accept_label' => $R([ 'TR' => 'Ön Bilgilendirme Formu\'nu okudum ve kabul ediyorum.', 'en' => 'I have read and accept the Pre-Information Form.' ]),
                'comm_label_title' => $R([ 'TR' => 'İletişim İzinleri', 'en' => 'Communication Permissions' ]),
                'comm_email_label' => $R([ 'TR' => 'E-posta almayı kabul ediyorum', 'en' => 'I consent to receiving emails' ]),
                'comm_sms_label'   => $R([ 'TR' => 'SMS almayı kabul ediyorum', 'en' => 'I consent to receiving SMS' ]),
                'comm_wa_label'    => $R([ 'TR' => 'WhatsApp mesajı almayı kabul ediyorum', 'en' => 'I consent to receiving WhatsApp messages' ]),
            ],
        ],
        'codela_live_visitor_settings' => [
            'b64' => false,
            'fields' => [
                'counter_text' => $R([ 'TR' => 'Şu an {n} kişi bakıyor', 'en' => '{n} people are viewing right now' ]),
            ],
        ],
        'codela_whatsapp_settings' => [
            'b64' => true,
            'fields' => [
                'templates.new_order'         => $R([ 'TR' => "🛒 *Yeni Sipariş!*\nSipariş No: #{order_id}\nMüşteri: {customer_name}\nTutar: {order_total}\nÜrünler: {order_items}",          'en' => "🛒 *New Order Received!*\nOrder No: #{order_id}\nCustomer: {customer_name}\nTotal: {order_total}\nItems: {order_items}" ]),
                'templates.status_processing' => $R([ 'TR' => "⚙️ *Siparişiniz Hazırlanıyor*\nSipariş No: #{order_id}\nSaygılarımızla, {site_name}",                                             'en' => "⚙️ *Your Order Is Being Processed*\nOrder No: #{order_id}\nBest regards, {site_name}" ]),
                'templates.status_completed'  => $R([ 'TR' => "✅ *Siparişiniz Tamamlandı!*\nSipariş No: #{order_id}\nTeşekkürler, {customer_name}! 🎉",                                         'en' => "✅ *Your Order Is Complete!*\nOrder No: #{order_id}\nThank you, {customer_name}! 🎉" ]),
                'templates.status_cancelled'  => $R([ 'TR' => "❌ *Sipariş İptal Edildi*\nSipariş No: #{order_id}\nDetaylar için bizimle iletişime geçebilirsiniz.",                              'en' => "❌ *Order Cancelled*\nOrder No: #{order_id}\nYou can contact us for details." ]),
                'templates.status_refunded'   => $R([ 'TR' => "💰 *İade Süreci Başlatıldı*\nSipariş No: #{order_id}\nİade süreciniz başlatılmıştır.",                                             'en' => "💰 *Refund Process Started*\nOrder No: #{order_id}\nYour refund process has been started." ]),
                'templates.status_on-hold'    => $R([ 'TR' => "⏸️ *Siparişiniz Beklemede*\nSipariş No: #{order_id}\nÖdeme onayı bekleniyor.",                                                    'en' => "⏸️ *Your Order Is On Hold*\nOrder No: #{order_id}\nWaiting for payment confirmation." ]),
                'templates.low_stock'         => $R([ 'TR' => "⚠️ *Düşük Stok Uyarısı*\nÜrün: {product_name}\nKalan: {stock_qty}",                                                              'en' => "⚠️ *Low Stock Alert*\nProduct: {product_name}\nRemaining: {stock_qty}" ]),
            ],
        ],
        'codela_quote_pdf_settings' => [
            'b64' => true,
            'fields' => [
                'catalog_btn_txt' => $R([ 'TR' => 'Özel Teklif İste', 'en' => 'Request Custom Quote' ]),
                'note'            => $R([ 'TR' => 'Bu teklif bilgilendirme amaçlıdır.', 'en' => 'This quote is for informational purposes.' ]),
            ],
        ],
        'codela_sms_settings' => [
            'b64' => false,
            'fields' => [
                'templates.new_order'         => $R([ 'TR' => 'Yeni siparişiniz alındı. Sipariş No: #{order_id} Tutar: {order_total}',              'en' => 'New order received. Order No: #{order_id} Total: {order_total}' ]),
                'templates.status_processing' => $R([ 'TR' => 'Siparişiniz işleme alındı. Sipariş No: #{order_id}',                                  'en' => 'Your order is being processed. Order No: #{order_id}' ]),
                'templates.status_completed'  => $R([ 'TR' => 'Siparişiniz tamamlandı. Sipariş No: #{order_id}. Teşekkürler!',                       'en' => 'Your order is complete. Order No: #{order_id}. Thank you!' ]),
                'templates.status_cancelled'  => $R([ 'TR' => 'Siparişiniz iptal edildi. Sipariş No: #{order_id}. Detaylar için iletişime geçiniz.', 'en' => 'Your order was cancelled. Order No: #{order_id}. Contact us for details.' ]),
                'templates.status_refunded'   => $R([ 'TR' => 'İade süreciniz başlatıldı. Sipariş No: #{order_id}',                                  'en' => 'Your refund has been initiated. Order No: #{order_id}' ]),
                'templates.status_on-hold'    => $R([ 'TR' => 'Siparişiniz beklemede (ödeme onayı bekleniyor). Sipariş No: #{order_id}',             'en' => 'Your order is on hold (awaiting payment). Order No: #{order_id}' ]),
            ],
        ],
        'codela_email_settings' => [
            'b64' => true,
            'fields' => [
                'templates.new_order' => $R([ 'TR' => "Yeni Sipariş Alındı\n\nSipariş No: #{order_id}\nMüşteri: {customer_name}\nTutar: {order_total}\nÜrünler: {order_items}", 'en' => "New Order Received\n\nOrder No: #{order_id}\nCustomer: {customer_name}\nTotal: {order_total}\nItems: {order_items}" ]),
            ],
        ],
    ];

    $option_modules = codela_preset_option_module_map();
    foreach ( array_keys( $defaults ) as $option_key ) {
        $module_slug = $option_modules[ $option_key ] ?? '';
        if ( ! codela_preset_module_is_eligible( $module_slug ) ) {
            unset( $defaults[ $option_key ] );
        }
    }

    return $defaults;
}

add_action( 'wp_ajax_codela_apply_presets', function () {

    if ( ! check_ajax_referer( 'codela_apply_presets', '_wpnonce', false ) ) {
        wp_send_json_error( [ 'message' => __( 'Security check failed.', 'codela-commerce-toolkit' ) ] );
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'codela-commerce-toolkit' ) ] );
    }

    $mode = sanitize_key( wp_unslash( $_POST['mode'] ?? 'fill' ) );
    if ( ! in_array( $mode, [ 'fill', 'overwrite' ], true ) ) {
        $mode = 'fill';
    }

    $region_code      = function_exists( 'codela_get_site_region' ) ? codela_get_site_region() : 'global';
    $supports_presets = (bool) codela_region( 'presets.supports_autofill', false );

    if ( ! $supports_presets ) {
        wp_send_json_error( [
            'message' => sprintf(
                /* translators: %s: selected region code. */
                __( 'Automatic preset loading is not available for the selected region (%s) yet.', 'codela-commerce-toolkit' ),
                esc_html( $region_code )
            )
        ] );
    }

    $applied = [];

    if ( $mode === 'overwrite' ) {
        $reset_specs = [
            [ 'cargo-tracking', 'codela_cargo_settings', true, [ 'custom_track_urls', 'email_subject', 'email_body', 'whatsapp_msg', 'wa_default_code', 'wa_default_country' ] ],
            [ 'kvkk', 'codela_kvkk_settings', true, [ 'checkbox_label', 'ms_accept_label', 'ob_accept_label', 'comm_label_title', 'comm_email_label', 'comm_sms_label', 'comm_wa_label', 'mesafeli_satis', 'on_bilgilendirme' ] ],
            [ 'taksit', 'codela_taksit_settings', false, [ 'banks', 'title' ] ],
            [ 'eft-notify', 'codela_eft_notify_settings', true, [ 'title', 'success_message' ] ],
            [ 'live-visitor', 'codela_live_visitor_settings', false, [ 'counter_text', 'fake_min', 'fake_max', 'design_style' ] ],
        ];
        $cleared_any = false;
        foreach ( $reset_specs as [ $module_slug, $option_key, $is_b64, $fields ] ) {
            if ( ! codela_preset_module_is_eligible( $module_slug ) ) {
                continue;
            }
            $current = codela_preset_get( $option_key );
            foreach ( $fields as $field ) {
                unset( $current[ $field ] );
            }
            codela_preset_save( $option_key, $current, $is_b64 );
            $cleared_any = true;
        }

        if ( $cleared_any ) {
            $applied[] = __( 'Only preset-managed fields cleared', 'codela-commerce-toolkit' );
        }
    }

    // Cargo preset
    $cargo_defaults = codela_preset_region_defaults( 'cargo-tracking', 'cargo_tracking' );
    if ( ! empty( $cargo_defaults ) ) {
        $current = codela_preset_get( 'codela_cargo_settings' );
        $changed = false;

        $simple_map = [
            'email_subject'   => 'email_subject',
            'email_body'      => 'email_body',
            'whatsapp_msg'    => 'whatsapp_msg',
            'wa_default_code' => 'wa_default_code',
        ];
        foreach ( $simple_map as $preset_key => $target_key ) {
            $value = $cargo_defaults[ $preset_key ] ?? null;
            if ( ! is_string( $value ) || $value === '' ) {
                continue;
            }
            if ( $mode === 'overwrite' || empty( $current[ $target_key ] ) ) {
                $current[ $target_key ] = $value;
                if ( $target_key === 'wa_default_code' ) {
                    $current['wa_default_country'] = $value;
                }
                $changed = true;
            }
        }

        if ( ! empty( $cargo_defaults['carriers'] ) && ( $mode === 'overwrite' || empty( $current['custom_track_urls'] ) ) ) {
            $current['custom_track_urls'] = $cargo_defaults['carriers'];
            $changed = true;
        }

        if ( $changed ) {
            codela_preset_save( 'codela_cargo_settings', $current, true );
            $applied[] = __( 'Cargo tracking defaults', 'codela-commerce-toolkit' );
        }
    }

    // KVKK / privacy texts
    $kvkk_defaults = codela_preset_region_defaults( 'kvkk', 'kvkk' );
    if ( ! empty( $kvkk_defaults ) ) {
        $current = codela_preset_get( 'codela_kvkk_settings' );
        $changed = false;
        foreach ( [ 'checkbox_label', 'ms_accept_label', 'ob_accept_label', 'comm_label_title', 'comm_email_label', 'comm_sms_label', 'comm_wa_label', 'mesafeli_satis', 'on_bilgilendirme' ] as $field ) {
            $value = $kvkk_defaults[ $field ] ?? '';
            if ( ! is_string( $value ) || $value === '' ) {
                continue;
            }
            if ( $mode === 'overwrite' || empty( $current[ $field ] ) ) {
                $current[ $field ] = $value;
                $changed = true;
            }
        }
        if ( $changed ) {
            codela_preset_save( 'codela_kvkk_settings', $current, true );
            $applied[] = __( 'Privacy consent texts', 'codela-commerce-toolkit' );
        }
    }

    // Taksit preset
    $taksit_defaults = codela_preset_region_defaults( 'taksit', 'taksit' );
    if ( ! empty( $taksit_defaults ) ) {
        $current = codela_preset_get( 'codela_taksit_settings' );
        $changed = false;
        if ( ! empty( $taksit_defaults['title'] ) && ( $mode === 'overwrite' || empty( $current['title'] ) ) ) {
            $current['title'] = $taksit_defaults['title'];
            $changed = true;
        }
        if ( array_key_exists( 'banks', $taksit_defaults ) && ( $mode === 'overwrite' || empty( $current['banks'] ) ) ) {
            $current['banks'] = is_array( $taksit_defaults['banks'] ) ? $taksit_defaults['banks'] : [];
            $changed = true;
        }
        if ( $changed ) {
            codela_preset_save( 'codela_taksit_settings', $current, false );
            $applied[] = __( 'Payment plan defaults', 'codela-commerce-toolkit' );
        }
    }

    // EFT notify preset
    $eft_defaults = codela_preset_region_defaults( 'eft-notify', 'eft_notify' );
    if ( ! empty( $eft_defaults ) ) {
        $current = codela_preset_get( 'codela_eft_notify_settings' );
        $changed = false;
        foreach ( [ 'title', 'success_message' ] as $field ) {
            $value = $eft_defaults[ $field ] ?? '';
            if ( ! is_string( $value ) || $value === '' ) {
                continue;
            }
            if ( $mode === 'overwrite' || empty( $current[ $field ] ) ) {
                $current[ $field ] = $value;
                $changed = true;
            }
        }
        if ( $changed ) {
            codela_preset_save( 'codela_eft_notify_settings', $current, true );
            $applied[] = __( 'EFT payment defaults', 'codela-commerce-toolkit' );
        }
    }

    // Live visitor preset
    $live_defaults = codela_preset_region_defaults( 'live-visitor', 'live_visitor' );
    if ( ! empty( $live_defaults ) ) {
        $current = codela_preset_get( 'codela_live_visitor_settings' );
        $changed = false;
        foreach ( [ 'counter_text', 'design_style' ] as $field ) {
            $value = $live_defaults[ $field ] ?? '';
            if ( ! is_string( $value ) || $value === '' ) {
                continue;
            }
            if ( $mode === 'overwrite' || empty( $current[ $field ] ) ) {
                $current[ $field ] = $value;
                $changed = true;
            }
        }
        foreach ( [ 'fake_min', 'fake_max' ] as $field ) {
            $value = isset( $live_defaults[ $field ] ) ? (int) $live_defaults[ $field ] : null;
            if ( $value === null || $value <= 0 ) {
                continue;
            }
            if ( $mode === 'overwrite' || empty( $current[ $field ] ) ) {
                $current[ $field ] = $value;
                $changed = true;
            }
        }
        if ( $changed ) {
            codela_preset_save( 'codela_live_visitor_settings', $current, false );
            $applied[] = __( 'Live visitor defaults', 'codela-commerce-toolkit' );
        }
    }

    // Also fill empty template fields from master defaults (region-based)
    $master = codela_get_master_template_defaults();
    foreach ( $master as $option_key => $config ) {
        $current = codela_preset_get( $option_key );
        $changed = false;
        foreach ( $config['fields'] as $field => $default_value ) {
            if ( $mode === 'fill' && ! empty( $current[ $field ] ) ) {
                continue; // fill mode: skip non-empty fields
            }
            if ( ! isset( $current[ $field ] ) || (string) $current[ $field ] !== (string) $default_value ) {
                $current[ $field ] = $default_value;
                $changed = true;
            }
        }
        if ( $changed ) {
            codela_preset_save( $option_key, $current, $config['b64'] );
            $name = str_replace( [ 'codela_', '_settings' ], '', $option_key );
            if ( ! in_array( $name, array_map( function($a){ return strtolower(str_replace(' ', '_', $a)); }, $applied ), true ) ) {
                $applied[] = ucfirst( str_replace( '_', ' ', $name ) );
            }
        }
    }

    if ( empty( $applied ) ) {
        $msg = $mode === 'fill'
            ? __( 'All preset-managed fields already have values for this region.', 'codela-commerce-toolkit' )
            : __( 'Selected preset fields were cleared, but no new regional defaults were available to apply.', 'codela-commerce-toolkit' );
        wp_send_json_success( [ 'message' => $msg ] );
    }

    $msg = sprintf(
        /* translators: %s: comma-separated list of applied preset sections. */
        __( 'Applied: %s', 'codela-commerce-toolkit' ),
        implode( ', ', $applied )
    );
    wp_send_json_success( [ 'message' => $msg, 'applied' => $applied ] );
} );

function codela_preset_get( string $key ): array {
    $raw = get_option( $key, null );
    if ( is_array( $raw ) ) {
        return $raw;
    }
    if ( function_exists( 'codela_b64_unserialize' ) ) {
        return codela_b64_unserialize( $raw );
    }
    return [];
}

function codela_preset_save( string $key, array $value, bool $b64 = false ): void {
    $store = $b64 ? 'b64:' . base64_encode( maybe_serialize( $value ) ) : $value;
    update_option( $key, $store, false );
}

function codela_preset_path_get( array $data, string $path, $default = null ) {
    if ( strpos( $path, '.' ) === false ) {
        return array_key_exists( $path, $data ) ? $data[ $path ] : $default;
    }

    $segments = array_values( array_filter( explode( '.', $path ), 'strlen' ) );
    $cursor = $data;
    foreach ( $segments as $segment ) {
        if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
            return $default;
        }
        $cursor = $cursor[ $segment ];
    }

    return $cursor;
}

function codela_preset_path_set( array &$data, string $path, $value ) : void {
    if ( strpos( $path, '.' ) === false ) {
        $data[ $path ] = $value;
        return;
    }

    $segments = array_values( array_filter( explode( '.', $path ), 'strlen' ) );
    if ( empty( $segments ) ) {
        return;
    }

    $cursor =& $data;
    $last_index = count( $segments ) - 1;
    foreach ( $segments as $index => $segment ) {
        if ( $index === $last_index ) {
            $cursor[ $segment ] = $value;
            return;
        }
        if ( ! isset( $cursor[ $segment ] ) || ! is_array( $cursor[ $segment ] ) ) {
            $cursor[ $segment ] = [];
        }
        $cursor =& $cursor[ $segment ];
    }
}

/**
 * AJAX: Reset all template fields to locale-aware defaults, then apply region presets.
 * Never leaves fields empty — always fills with working defaults.
 * Does NOT touch API keys, toggles, thresholds, or structural settings.
 */
add_action( 'wp_ajax_codela_reset_templates', function () {

    if ( ! check_ajax_referer( 'codela_reset_templates', '_wpnonce', false ) ) {
        wp_send_json_error( [ 'message' => __( 'Security check failed.', 'codela-commerce-toolkit' ) ] );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'codela-commerce-toolkit' ) ] );
    }

    $updated = [];

    $master = codela_get_master_template_defaults();

    // Step 1: Reset template fields to locale defaults
    foreach ( $master as $option_key => $config ) {
        $current = codela_preset_get( $option_key );
        $changed = false;
        foreach ( $config['fields'] as $field => $default_value ) {
            codela_preset_path_set( $current, $field, $default_value );
            $changed = true;
        }
        if ( $changed ) {
            codela_preset_save( $option_key, $current, $config['b64'] );
            $updated[] = str_replace( [ 'codela_', '_settings' ], '', $option_key );
        }
    }

    // Step 2: Apply region presets on top (cargo carriers, KVKK texts, etc.)
    $region_applied = [];
    if ( function_exists( 'codela_region' ) && (bool) codela_region( 'presets.supports_autofill', false ) ) {

        // Cargo preset
        $cargo_defaults = codela_preset_region_defaults( 'cargo-tracking', 'cargo_tracking' );
        if ( ! empty( $cargo_defaults ) ) {
            $current = codela_preset_get( 'codela_cargo_settings' );
            foreach ( [ 'email_subject', 'email_body', 'whatsapp_msg', 'wa_default_code' ] as $k ) {
                if ( ! empty( $cargo_defaults[ $k ] ) ) {
                    $current[ $k ] = $cargo_defaults[ $k ];
                    if ( $k === 'wa_default_code' ) $current['wa_default_country'] = $cargo_defaults[ $k ];
                }
            }
            if ( ! empty( $cargo_defaults['carriers'] ) ) $current['custom_track_urls'] = $cargo_defaults['carriers'];
            codela_preset_save( 'codela_cargo_settings', $current, true );
            $region_applied[] = 'cargo';
        }

        // KVKK / privacy
        $kvkk_defaults = codela_preset_region_defaults( 'kvkk', 'kvkk' );
        if ( ! empty( $kvkk_defaults ) ) {
            $current = codela_preset_get( 'codela_kvkk_settings' );
            foreach ( [ 'checkbox_label', 'ms_accept_label', 'ob_accept_label', 'comm_label_title', 'comm_email_label', 'comm_sms_label', 'comm_wa_label', 'mesafeli_satis', 'on_bilgilendirme' ] as $k ) {
                if ( ! empty( $kvkk_defaults[ $k ] ) ) $current[ $k ] = $kvkk_defaults[ $k ];
            }
            codela_preset_save( 'codela_kvkk_settings', $current, true );
            $region_applied[] = 'kvkk';
        }

        // Taksit
        $taksit_defaults = codela_preset_region_defaults( 'taksit', 'taksit' );
        if ( ! empty( $taksit_defaults ) ) {
            $current = codela_preset_get( 'codela_taksit_settings' );
            if ( ! empty( $taksit_defaults['title'] ) ) $current['title'] = $taksit_defaults['title'];
            if ( array_key_exists( 'banks', $taksit_defaults ) ) $current['banks'] = is_array( $taksit_defaults['banks'] ) ? $taksit_defaults['banks'] : [];
            codela_preset_save( 'codela_taksit_settings', $current, false );
            $region_applied[] = 'taksit';
        }

        // EFT
        $eft_defaults = codela_preset_region_defaults( 'eft-notify', 'eft_notify' );
        if ( ! empty( $eft_defaults ) ) {
            $current = codela_preset_get( 'codela_eft_notify_settings' );
            foreach ( [ 'title', 'success_message' ] as $k ) {
                if ( ! empty( $eft_defaults[ $k ] ) ) $current[ $k ] = $eft_defaults[ $k ];
            }
            codela_preset_save( 'codela_eft_notify_settings', $current, true );
            $region_applied[] = 'eft';
        }

        // Live visitor
        $live_defaults = codela_preset_region_defaults( 'live-visitor', 'live_visitor' );
        if ( ! empty( $live_defaults ) ) {
            $current = codela_preset_get( 'codela_live_visitor_settings' );
            foreach ( [ 'counter_text', 'design_style' ] as $k ) {
                if ( ! empty( $live_defaults[ $k ] ) ) $current[ $k ] = $live_defaults[ $k ];
            }
            foreach ( [ 'fake_min', 'fake_max' ] as $k ) {
                if ( isset( $live_defaults[ $k ] ) && (int) $live_defaults[ $k ] > 0 ) $current[ $k ] = (int) $live_defaults[ $k ];
            }
            codela_preset_save( 'codela_live_visitor_settings', $current, false );
            $region_applied[] = 'live-visitor';
        }
    }

    if ( empty( $updated ) ) {
        wp_send_json_success( [ 'message' => __( 'All template fields already match defaults.', 'codela-commerce-toolkit' ) ] );
    }

    $msg = sprintf(
        /* translators: %s: comma-separated list of updated template sections. */
        __( 'Templates reset to defaults for: %s.', 'codela-commerce-toolkit' ),
        implode( ', ', $updated )
    );
    if ( ! empty( $region_applied ) ) {
        $msg .= ' ' . sprintf(
            /* translators: %s: comma-separated list of region preset sections. */
            __( 'Region presets applied for: %s.', 'codela-commerce-toolkit' ),
            implode( ', ', $region_applied )
        );
    }
    wp_send_json_success( [ 'message' => $msg, 'updated' => $updated, 'region_applied' => $region_applied ] );
} );

if ( ! function_exists( 'codela_preset_values_equal' ) ) {
    function codela_preset_values_equal( $left, $right ) : bool {
        return maybe_serialize( $left ) === maybe_serialize( $right );
    }
}

if ( ! function_exists( 'codela_preset_value_is_empty' ) ) {
    function codela_preset_value_is_empty( $value ) : bool {
        if ( is_array( $value ) ) {
            return empty( $value );
        }
        return $value === null || $value === '';
    }
}

if ( ! function_exists( 'codela_preset_task_blueprints' ) ) {
    function codela_preset_task_blueprints() : array {
        $tasks = [];

        $cargo_defaults = codela_preset_region_defaults( 'cargo-tracking', 'cargo_tracking' );
        if ( ! empty( $cargo_defaults ) ) {
            $fields = [];
            foreach ( [ 'email_subject', 'email_body', 'whatsapp_msg', 'wa_default_code' ] as $field ) {
                if ( isset( $cargo_defaults[ $field ] ) && $cargo_defaults[ $field ] !== '' ) {
                    $fields[ $field ] = $cargo_defaults[ $field ];
                    if ( $field === 'wa_default_code' ) {
                        $fields['wa_default_country'] = $cargo_defaults[ $field ];
                    }
                }
            }
            if ( isset( $cargo_defaults['carriers'] ) ) {
                $fields['custom_track_urls'] = is_array( $cargo_defaults['carriers'] ) ? $cargo_defaults['carriers'] : [];
            }
            if ( ! empty( $fields ) ) {
                $tasks[] = [
                    'id' => 'region_cargo',
                    'label' => __( 'Cargo Tracking templates', 'codela-commerce-toolkit' ),
                    'option_key' => 'codela_cargo_settings',
                    'b64' => true,
                    'type' => 'region',
                    'fields' => $fields,
                ];
            }
        }

        $kvkk_defaults = codela_preset_region_defaults( 'kvkk', 'kvkk' );
        if ( ! empty( $kvkk_defaults ) ) {
            $fields = [];
            foreach ( [ 'checkbox_label', 'ms_accept_label', 'ob_accept_label', 'comm_label_title', 'comm_email_label', 'comm_sms_label', 'comm_wa_label', 'mesafeli_satis', 'on_bilgilendirme' ] as $field ) {
                if ( isset( $kvkk_defaults[ $field ] ) && $kvkk_defaults[ $field ] !== '' ) {
                    $fields[ $field ] = $kvkk_defaults[ $field ];
                }
            }
            if ( ! empty( $fields ) ) {
                $tasks[] = [
                    'id' => 'region_kvkk',
                    'label' => __( 'Privacy consent texts', 'codela-commerce-toolkit' ),
                    'option_key' => 'codela_kvkk_settings',
                    'b64' => true,
                    'type' => 'region',
                    'fields' => $fields,
                ];
            }
        }

        $taksit_defaults = codela_preset_region_defaults( 'taksit', 'taksit' );
        if ( ! empty( $taksit_defaults ) ) {
            $fields = [];
            if ( isset( $taksit_defaults['title'] ) && $taksit_defaults['title'] !== '' ) {
                $fields['title'] = $taksit_defaults['title'];
            }
            if ( array_key_exists( 'banks', $taksit_defaults ) ) {
                $fields['banks'] = is_array( $taksit_defaults['banks'] ) ? $taksit_defaults['banks'] : [];
            }
            if ( ! empty( $fields ) ) {
                $tasks[] = [
                    'id' => 'region_taksit',
                    'label' => __( 'Instalment defaults', 'codela-commerce-toolkit' ),
                    'option_key' => 'codela_taksit_settings',
                    'b64' => false,
                    'type' => 'region',
                    'fields' => $fields,
                ];
            }
        }

        $eft_defaults = codela_preset_region_defaults( 'eft-notify', 'eft_notify' );
        if ( ! empty( $eft_defaults ) ) {
            $fields = [];
            foreach ( [ 'title', 'success_message' ] as $field ) {
                if ( isset( $eft_defaults[ $field ] ) && $eft_defaults[ $field ] !== '' ) {
                    $fields[ $field ] = $eft_defaults[ $field ];
                }
            }
            if ( ! empty( $fields ) ) {
                $tasks[] = [
                    'id' => 'region_eft',
                    'label' => __( 'Bank transfer / EFT texts', 'codela-commerce-toolkit' ),
                    'option_key' => 'codela_eft_notify_settings',
                    'b64' => true,
                    'type' => 'region',
                    'fields' => $fields,
                ];
            }
        }

        $live_defaults = codela_preset_region_defaults( 'live-visitor', 'live_visitor' );
        if ( ! empty( $live_defaults ) ) {
            $fields = [];
            foreach ( [ 'counter_text', 'design_style' ] as $field ) {
                if ( isset( $live_defaults[ $field ] ) && $live_defaults[ $field ] !== '' ) {
                    $fields[ $field ] = $live_defaults[ $field ];
                }
            }
            foreach ( [ 'fake_min', 'fake_max' ] as $field ) {
                if ( isset( $live_defaults[ $field ] ) && (int) $live_defaults[ $field ] > 0 ) {
                    $fields[ $field ] = (int) $live_defaults[ $field ];
                }
            }
            if ( ! empty( $fields ) ) {
                $tasks[] = [
                    'id' => 'region_live',
                    'label' => __( 'Live visitor texts', 'codela-commerce-toolkit' ),
                    'option_key' => 'codela_live_visitor_settings',
                    'b64' => false,
                    'type' => 'region',
                    'fields' => $fields,
                ];
            }
        }

        foreach ( codela_get_master_template_defaults() as $option_key => $config ) {
            $tasks[] = [
                'id' => 'master_' . md5( $option_key ),
                'label' => ucfirst( str_replace( '_', ' ', str_replace( [ 'codela_', '_settings' ], '', $option_key ) ) ),
                'option_key' => $option_key,
                'b64' => ! empty( $config['b64'] ),
                'type' => 'master',
                'fields' => (array) ( $config['fields'] ?? [] ),
            ];
        }

        return $tasks;
    }
}

if ( ! function_exists( 'codela_build_preset_execution_plan' ) ) {
    function codela_build_preset_execution_plan( string $mode ) : array {
        if ( ! in_array( $mode, [ 'fill', 'reset', 'overwrite' ], true ) ) {
            $mode = 'fill';
        }
        $all_tasks = codela_preset_task_blueprints();
        $region_first = [];
        $master_second = [];
        foreach ( $all_tasks as $task ) {
            if ( ( $task['type'] ?? '' ) === 'region' ) {
                $region_first[] = $task;
            } else {
                $master_second[] = $task;
            }
        }
        $ordered = $mode === 'reset' ? array_merge( $master_second, $region_first ) : array_merge( $region_first, $master_second );

        $plan = [
            'mode' => $mode,
            'steps' => [],
            'total_fields' => 0,
        ];

        foreach ( $ordered as $task ) {
            $current = codela_preset_get( $task['option_key'] );
            $changes = [];
            foreach ( (array) $task['fields'] as $field => $target ) {
                $current_value = codela_preset_path_get( $current, $field, null );

                if ( $mode === 'fill' ) {
                    if ( ! codela_preset_value_is_empty( $current_value ) ) {
                        continue;
                    }
                    if ( codela_preset_values_equal( $current_value, $target ) ) {
                        continue;
                    }
                    $changes[ $field ] = $target;
                    continue;
                }

                if ( $mode === 'overwrite' ) {
                    if ( codela_preset_values_equal( $current_value, $target ) ) {
                        continue;
                    }
                    $changes[ $field ] = $target;
                    continue;
                }

                $reset_target = is_array( $target ) ? [] : '';
                if ( codela_preset_values_equal( $current_value, $reset_target ) ) {
                    continue;
                }
                $changes[ $field ] = $reset_target;
            }
            if ( ! empty( $changes ) ) {
                $plan['steps'][] = [
                    'id' => $task['id'],
                    'label' => $task['label'],
                    'option_key' => $task['option_key'],
                    'b64' => ! empty( $task['b64'] ),
                    'changes' => $changes,
                    'field_count' => count( $changes ),
                ];
                $plan['total_fields'] += count( $changes );
            }
        }

        $plan['total_steps'] = count( $plan['steps'] );
        return $plan;
    }
}

if ( ! function_exists( 'codela_store_preset_execution_plan' ) ) {
    function codela_store_preset_execution_plan( array $plan ) : string {
        $token = wp_generate_password( 20, false, false );
        /*
         * Keep transient storage ASCII-safe. Some older WordPress databases still
         * use utf8mb3 for wp_options; writing the raw plan fails there when a
         * template contains a four-byte character such as an emoji.
         */
        $stored = set_transient(
            'codela_preset_plan_' . $token,
            'b64:' . base64_encode( maybe_serialize( $plan ) ),
            15 * MINUTE_IN_SECONDS
        );

        return $stored ? $token : '';
    }
}

if ( ! function_exists( 'codela_get_preset_execution_plan' ) ) {
    function codela_get_preset_execution_plan( string $token ) : array {
        $stored = get_transient( 'codela_preset_plan_' . $token );
        if ( is_array( $stored ) ) {
            return $stored;
        }
        if ( ! is_string( $stored ) || strpos( $stored, 'b64:' ) !== 0 ) {
            return [];
        }

        $decoded = base64_decode( substr( $stored, 4 ), true );
        if ( false === $decoded ) {
            return [];
        }

        $plan = maybe_unserialize( $decoded );
        return is_array( $plan ) ? $plan : [];
    }
}

add_action( 'wp_ajax_codela_preset_preview', function () {
    if ( ! check_ajax_referer( 'codela_preset_preview', '_wpnonce', false ) ) {
        wp_send_json_error( [ 'message' => __( 'Security check failed.', 'codela-commerce-toolkit' ) ] );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'codela-commerce-toolkit' ) ] );
    }

    $selected_region = sanitize_key( wp_unslash( $_POST['selected_region'] ?? '' ) );
    codela_preset_override_region( $selected_region );

    $mode = sanitize_key( wp_unslash( $_POST['mode'] ?? 'fill' ) );
    if ( ! in_array( $mode, [ 'fill', 'reset', 'overwrite' ], true ) ) {
        $mode = 'fill';
    }

    $plan = codela_build_preset_execution_plan( $mode );
    if ( empty( $plan['steps'] ) ) {
        wp_send_json_success( [
            'empty' => true,
            'message' => $mode === 'reset'
                ? __( 'No fields to reset.', 'codela-commerce-toolkit' )
                : __( 'No missing fields to fill.', 'codela-commerce-toolkit' ),
        ] );
    }

    $token = codela_store_preset_execution_plan( $plan );
    if ( '' === $token ) {
        wp_send_json_error( [
            'message' => __( 'The operation plan could not be stored. Please check the database or persistent object cache and try again.', 'codela-commerce-toolkit' ),
        ] );
    }

    $labels = array_map( static function ( $step ) {
        return $step['label'] . ' (' . (int) $step['field_count'] . ')';
    }, $plan['steps'] );

    wp_send_json_success( [
        'token' => $token,
        'mode' => $mode,
        'total_steps' => (int) $plan['total_steps'],
        'total_fields' => (int) $plan['total_fields'],
        'labels' => $labels,
        'message' => sprintf(
            /* translators: 1: module count, 2: field count */
            __( 'A total of %2$d fields in %1$d sections will be processed.', 'codela-commerce-toolkit' ),
            (int) $plan['total_steps'],
            (int) $plan['total_fields']
        ),
    ] );
} );

add_action( 'wp_ajax_codela_preset_execute_step', function () {
    if ( ! check_ajax_referer( 'codela_preset_preview', '_wpnonce', false ) ) {
        wp_send_json_error( [ 'message' => __( 'Security check failed.', 'codela-commerce-toolkit' ) ] );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'codela-commerce-toolkit' ) ] );
    }

    $selected_region = sanitize_key( wp_unslash( $_POST['selected_region'] ?? '' ) );
    codela_preset_override_region( $selected_region );

    $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
    $step_index = isset( $_POST['step'] ) ? max( 0, absint( wp_unslash( $_POST['step'] ) ) ) : 0;
    $plan = codela_get_preset_execution_plan( $token );

    if ( empty( $token ) || empty( $plan['steps'] ) ) {
        wp_send_json_error( [ 'message' => __( 'Operation plan not found or expired.', 'codela-commerce-toolkit' ) ] );
    }
    if ( ! isset( $plan['steps'][ $step_index ] ) ) {
        wp_send_json_error( [ 'message' => __( 'Invalid operation step.', 'codela-commerce-toolkit' ) ] );
    }

    $step = $plan['steps'][ $step_index ];
    $current = codela_preset_get( $step['option_key'] );
    foreach ( (array) $step['changes'] as $field => $target ) {
        codela_preset_path_set( $current, $field, $target );
    }
    codela_preset_save( $step['option_key'], $current, ! empty( $step['b64'] ) );

    $reloaded = codela_preset_get( $step['option_key'] );
    $verified = true;
    foreach ( (array) $step['changes'] as $field => $target ) {
        $reloaded_value = codela_preset_path_get( $reloaded, $field, null );
        if ( ! codela_preset_values_equal( $reloaded_value, $target ) ) {
            $verified = false;
            break;
        }
    }

    if ( $step_index >= ( (int) $plan['total_steps'] - 1 ) ) {
        delete_transient( 'codela_preset_plan_' . $token );
        if ( ( $plan['mode'] ?? '' ) === 'reset' ) {
            delete_option( 'codela_template_loaded_region' );
        } else {
            $loaded_region = function_exists( 'codela_get_site_region' ) ? codela_get_site_region() : 'global';
            if ( in_array( $loaded_region, [ 'TR', 'EU', 'US', 'global' ], true ) ) {
                update_option( 'codela_template_loaded_region', $loaded_region, false );
            }
        }
    }

    wp_send_json_success( [
        'label' => $step['label'],
        'field_count' => (int) $step['field_count'],
        'verified' => $verified,
        'fields' => array_keys( (array) $step['changes'] ),
        'message' => sprintf(
            /* translators: %s: settings section label. */
            $verified ? __( '%s updated and verified.', 'codela-commerce-toolkit' ) : __( '%s updated but verification failed.', 'codela-commerce-toolkit' ),
            $step['label']
        ),
    ] );
} );
