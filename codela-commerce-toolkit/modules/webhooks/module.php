<?php
defined( 'ABSPATH' ) || exit;

return array(
    'name'        => 'Flowboard',
    'desc'        => 'Manage Codela triggers, internal deliveries, and bridge-driven automation actions from a single flow workspace.',
    'icon'        => 'zap',
    'type'        => 'starter',
    'price_url'   => null,
    'class'       => 'Codela\\Modules\\Webhooks\\Module',
    'page'        => 'codela-webhooks',
    'settings'    => true,
    'category'    => 'genel',
    'woocommerce' => true,
    'version'     => '0.1.0',
);
