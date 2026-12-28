<?php
defined( 'ABSPATH' ) || exit;
/**
 * Conversion Tools — group module.
 * Owns the shared design language + product-page placement for its children.
 * Children: live-visitor, delivery-eta, urgency-badge, trust-badges, free-shipping-bar, back-in-stock, visitor-count, basket-rules, whatsapp-button
 */
return [
    'name'        => 'Conversion Tools',
    'desc'        => 'Conversion-boosting widgets like visitor counters, urgency badges and social proof.',
    'icon'        => 'zap',
    'type'        => 'starter',
    'category'    => 'pazarlama',
    'group'       => true,
    'class'       => 'Codela\\Modules\\Growth\\Module',
    'children'    => [ 'live-visitor', 'delivery-eta', 'urgency-badge', 'trust-badges', 'free-shipping-bar', 'back-in-stock', 'visitor-count', 'basket-rules', 'whatsapp-button' ],
    'woocommerce' => true,
    'version'     => '1.0.0',
    'page'        => 'codela-growth',
    'slug'        => 'growth',
];
