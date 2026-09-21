<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Cart Recovery',
  'desc' => 'Capture abandoned carts and send automated recovery emails.',
  'icon' => 'cart',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\CartRecovery\Module',
  'page' => 'codela-cart-recovery',
  'category' => 'pazarlama',
  'woocommerce' => true,
  'version' => '0.1.0',
);
