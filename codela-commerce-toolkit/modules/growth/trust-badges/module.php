<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Trust Badges',
  'desc' => 'Payment and trust badges (secure payment, cash on delivery, free returns) near the add-to-cart button.',
  'icon' => 'shield',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\TrustBadges\Module',
  'page' => 'codela-trust-badges',
  'category' => 'pazarlama',
  'parent' => 'growth',
  'woocommerce' => true,
  'version' => '0.1.0',
);
