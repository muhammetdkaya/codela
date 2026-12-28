<?php
defined( 'ABSPATH' ) || exit;
/**
 * Shipping & Fulfillment — Virtual group module.
 * Children: cargo-tracking, cargo-label, store-pickup, delay-monitor, stock-alert
 */
return [
    'name'        => 'Shipment Tracking',
    'desc'        => 'Cargo tracking, shipment notifications and delivery delay monitoring.',
    'icon'        => 'truck',
    'type'        => 'starter',
    'category'    => 'kargo',
    'group'       => true,
    'children'    => [ 'cargo-tracking', 'cargo-label', 'store-pickup', 'delay-monitor', 'stock-alert' ],
    'woocommerce' => true,
    'version'     => '1.0.0',
    'page'        => 'codela-shipping',
    'slug'        => 'shipping',
];
