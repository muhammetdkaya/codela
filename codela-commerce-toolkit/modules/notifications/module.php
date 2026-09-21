<?php
defined( 'ABSPATH' ) || exit;
/**
 * Notifications — Virtual group module.
 * Children: whatsapp, sms, email, order-notifications
 */
return [
    'name'        => 'Notification Center',
    'desc'        => 'Manage WhatsApp, SMS and Email notifications to be sent to your customers and administrators.',
    'icon'        => 'bell',
    'type'        => 'starter',
    'category'    => 'bildirim',
    'group'       => true,
    'class'            => 'Codela\Modules\Notifications\Module',
    'settings_landing' => 'order-notifications',
    'children'         => [ 'whatsapp', 'sms', 'email', 'order-notifications' ],
    'woocommerce'      => true,
    'version'          => '1.0.0',
    'page'             => 'codela-notifications',
    'slug'             => 'notifications',
];
