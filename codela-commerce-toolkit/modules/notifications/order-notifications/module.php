<?php
defined( 'ABSPATH' ) || exit;

return [
    'name'          => 'Order Notifications',
    'desc'          => 'Manage WooCommerce order SMS and WhatsApp notification templates.',
    'icon'          => 'shopping-bag',
    'type'          => 'starter',
    'category'      => 'bildirim',
    'parent'        => 'notifications',
    'woocommerce'   => true,
    'version'       => '1.0.0',
    'page'          => 'codela-order-notifications',
    'slug'          => 'order-notifications',
    'class'         => 'Codela\Modules\OrderNotifications\Module',
    'settings_only' => true,
];
