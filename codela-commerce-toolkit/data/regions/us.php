<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

return [
    'region_code' => 'US',
    'label'       => 'United States',
    'country_code'=> 'US',
    'default_locale' => 'en_US',
    'presets' => [
        'supports_autofill' => true,
        'source'            => 'en_US',
    ],
    'address' => [
        'levels'          => [ 'state', 'city', 'county' ],
        'labels'          => [
            'state'  => 'State',
            'city'   => 'City',
            'county' => 'County',
        ],
        'postal_code_name' => 'ZIP Code',
    ],
    'tax' => [
        'system'             => 'sales_tax',
        'individual_id_type' => 'ssn_like',
        'corporate_id_type'  => 'ein',
    ],
    'module_defaults' => [
        'cargo_tracking' => [
            'wa_default_code' => '1',
            'email_subject'   => 'Your order has shipped — #{order_id}',
            'email_body'      => "Hello {billing_first_name},\n\nYour order #{order_id} is on the way.\n\nCarrier: {carrier_name}\nTracking number: {tracking_no}\nTracking link: {tracking_url}\n\nBest regards,\n{shop_name}",
            'whatsapp_msg'    => "Hello {billing_first_name}\n\nYour order #{order_id} is on the way.\n\n{carrier_name}\nTracking no: {tracking_no}\n{tracking_url}\n\n{shop_name}",
            'sms_msg'         => "Your order #{order_id} has shipped. Track: {tracking_url}",
            'carriers'        => [
                'ups'   => [ 'label' => 'UPS', 'track_url' => 'https://www.ups.com/track?tracknum={tracking_no}', 'logo_color' => '#6b4f2c' ],
                'fedex' => [ 'label' => 'FedEx', 'track_url' => 'https://www.fedex.com/fedextrack/?trknbr={tracking_no}', 'logo_color' => '#7c3aed' ],
                'usps'  => [ 'label' => 'USPS', 'track_url' => 'https://tools.usps.com/go/TrackConfirmAction?qtc_tLabels1={tracking_no}', 'logo_color' => '#1d4ed8' ],
                'dhl'   => [ 'label' => 'DHL Express', 'track_url' => 'https://www.dhl.com/us-en/home/tracking.html?tracking-id={tracking_no}', 'logo_color' => '#eab308' ],
            ],
        ],
        'kvkk' => [
            'ms_accept_label'  => 'I have read and accept the Distance Sales Agreement.',
            'ob_accept_label'  => 'I have read and accept the Pre-Information Form.',
            'checkbox_label'   => 'I have read and accept the Distance Sales Agreement and Pre-Information Form. My personal data is processed under the {link:Privacy Notice}.',
            'comm_label_title' => 'Marketing preference (optional)',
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
            'counter_text' => 'Currently {n} shoppers are viewing this item',
            'fake_min'     => 2,
            'fake_max'     => 10,
            'design_style' => 'modern',
        ],
    ],
];
