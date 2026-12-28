<?php
defined( 'ABSPATH' ) || exit;
/**
 * Checkout & Conversion — Virtual group module.
 * Children: checkout-pro, card-payment, address, gift-wrap
 */
return [
    'name'        => 'Smart Checkout',
    'desc'        => 'Multi-step checkout, address management and order extras.',
    'icon'        => 'cart',
    'type'        => 'starter',
    'category'    => 'genel',
    'group'       => true,
    'children'    => [ 'checkout-pro', 'card-payment', 'address', 'gift-wrap' ],
    'woocommerce' => true,
    'version'     => '1.0.0',
    'page'        => 'codela-checkout',
    'slug'        => 'checkout',
];
