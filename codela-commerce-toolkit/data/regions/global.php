<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

return [
    'region_code' => 'global',
    'label'       => 'Global',
    'country_code'=> '',
    'default_locale' => 'en_US',
    'presets' => [
        'supports_autofill' => true,
        'source'            => 'en_US',
    ],
    'address' => [
        'levels'          => [ 'state', 'city', 'district' ],
        'labels'          => [
            'state'    => 'State / Province',
            'city'     => 'City',
            'district' => 'District / Area',
        ],
        'postal_code_name' => 'Postal Code',
    ],
    'tax' => [
        'system'             => 'generic',
        'individual_id_type' => 'personal_tax_id',
        'corporate_id_type'  => 'company_tax_id',
    ],
    'module_defaults' => [
        'cargo_tracking' => [
            'wa_default_code' => '1',
            'email_subject'   => 'Your shipment is on the way — #{order_id}',
            'email_body'      => "Hello {billing_first_name},\n\nYour order #{order_id} has been shipped.\n\nCarrier: {carrier_name}\nTracking number: {tracking_no}\nTracking link: {tracking_url}\n\nBest regards,\n{shop_name}",
            'whatsapp_msg'    => "Hello {billing_first_name}\n\nYour order #{order_id} has been shipped.\n\n{carrier_name}\nTracking no: {tracking_no}\n{tracking_url}\n\n{shop_name}",
            'sms_msg'         => "Your order #{order_id} has been shipped. Track: {tracking_url}",
            'carriers'        => [
                'dhl'   => [ 'label' => 'DHL', 'track_url' => 'https://www.dhl.com/global-en/home/tracking.html?tracking-id={tracking_no}', 'logo_color' => '#eab308' ],
                'ups'   => [ 'label' => 'UPS', 'track_url' => 'https://www.ups.com/track?tracknum={tracking_no}', 'logo_color' => '#6b4f2c' ],
                'fedex' => [ 'label' => 'FedEx', 'track_url' => 'https://www.fedex.com/fedextrack/?trknbr={tracking_no}', 'logo_color' => '#7c3aed' ],
            ],
        ],
        'kvkk' => [
            'ms_accept_label'  => 'I have read and accept the Distance Sales Agreement.',
            'ob_accept_label'  => 'I have read and accept the Pre-Information Form.',
            'checkbox_label'   => 'I have read and accept the Distance Sales Agreement and Pre-Information Form. My personal data is processed under the {link:Privacy Notice}.',
            'comm_label_title' => 'Communication preference (optional)',
            'comm_email_label' => 'I would like to receive campaigns, offers and shopping reminders by email.',
            'comm_sms_label'   => 'I would like to receive campaigns, offers and shopping reminders by SMS.',
            'comm_wa_label'    => 'I would like to receive campaigns, offers and shopping reminders via WhatsApp.',
            'comm_consent_template' => 'I agree that {{shop_name}} may use my contact details to send me {{purpose}} through {{channels}}.',
            'mesafeli_satis'   => "DISTANCE SALES AGREEMENT\n\nArticle 1 - Parties\nSeller: {{shop_name}}\nBuyer: {{full_name}} ({{email}})\n\nArticle 2 - Subject\nThis agreement regulates the rights and obligations of the parties regarding the sale of the product/service specified below, within the scope of the Consumer Protection Law and the Distance Contracts Regulation.\n\nArticle 3 - Products\n{{products}}\n\nArticle 4 - Total Amount\n{{order_total}}\n\nArticle 5 - Right of Withdrawal\nThe buyer may exercise the right of withdrawal within 14 days from the date the contract is established, without giving any reason.\n\nDate: {{date}}",
            'on_bilgilendirme' => "PRE-INFORMATION FORM\n\nSeller Information: {{shop_name}}\nBuyer: {{full_name}}\nAddress: {{billing_address}}\nPhone: {{phone}}\nEmail: {{email}}\n\nOrder Summary:\n{{products}}\n\nGrand Total: {{order_total}}\n\nDate: {{date}}\n\nThis form is an integral part of the distance sales agreement.",
        ],
        'taksit' => [ 'title' => 'Payment Options', 'banks' => [] ],
        'eft_notify' => [
            'title'           => 'Payment Notification',
            'success_message' => 'Your payment notification has been received successfully.',
        ],
        'live_visitor' => [
            'counter_text' => 'Currently {n} visitors are viewing this product',
            'fake_min'     => 2,
            'fake_max'     => 8,
            'design_style' => 'modern',
        ],
        'delivery_eta' => [
            'design_style'   => 'card',
            'cutoff_hour'    => 17,
            'cutoff_minute'  => 0,
            'prep_days'      => 0,
            'transit_min'    => 2,
            'transit_max'    => 5,
            'working_days'   => [ 1, 2, 3, 4, 5 ],
            'holidays'       => '',
            'msg_before'     => 'Order within {cutoff} to ship {ship}!',
            'msg_after'      => 'Your order ships {ship}.',
            'msg_eta'        => 'Estimated delivery: {eta}',
        ],
        'urgency_badge' => [
            'design_style'    => 'badge',
            'stock_enable'    => 1,
            'stock_threshold' => 5,
            'stock_msg'       => 'Only {qty} left in stock!',
            'hide_exact'      => 0,
            'timer_enable'    => 0,
            'timer_mode'      => 'evergreen',
            'timer_hours'     => 24,
            'timer_msg'       => 'Offer ends in {timer}',
        ],
        'trust_badges' => [
            'badges' => [
                [ 'type' => 'icon', 'icon' => 'lock',   'image_id' => 0, 'image_url' => '', 'label' => 'Secure Payment' ],
                [ 'type' => 'icon', 'icon' => 'wallet', 'image_id' => 0, 'image_url' => '', 'label' => 'Cash on Delivery' ],
                [ 'type' => 'icon', 'icon' => 'return', 'image_id' => 0, 'image_url' => '', 'label' => 'Free Returns' ],
                [ 'type' => 'icon', 'icon' => 'truck',  'image_id' => 0, 'image_url' => '', 'label' => 'Fast Shipping' ],
            ],
        ],
    ],
];
