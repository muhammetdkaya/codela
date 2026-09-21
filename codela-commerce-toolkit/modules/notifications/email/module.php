<?php
defined( 'ABSPATH' ) || exit;
/**
 * Email Notifications Module
 */
return [
    'name'        => 'Email Notifications',
    'desc'        => 'Send email notifications to administrators.',
    'icon'        => 'mail',
    'type' => 'starter',
    'category'    => 'bildirim',
    'parent'      => 'notifications',
    'woocommerce' => true,
    'version'     => '1.0.0',
    'page'        => 'codela-email',
    'slug'        => 'email',
    'class'       => 'Codela\Modules\Email\Module',
];
