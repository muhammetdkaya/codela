<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Shipping Progress',
  'desc' => 'Shows how much is left for free shipping on the product page, cart and checkout, with a progress bar.',
  'icon' => 'truck',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\\Modules\\FreeShippingBar\\Module',
  'page' => 'codela-free-shipping-bar',
  'category' => 'pazarlama',
  'parent' => 'growth',
  'woocommerce' => true,
  'version' => '0.1.0',
);
