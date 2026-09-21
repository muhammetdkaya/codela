<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Regional Address Layer',
  'desc' => 'Adds province, district and neighborhood selectors to WooCommerce checkout and address forms.',
  // Settings sidebar icon (modern mask set) – square style
  'icon' => 'template',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\Address\Module',
  'page' => 'codela-address',
  'category' => 'genel',
  'parent' => 'checkout',
  'woocommerce' => true,
  'region_locked' => 'tr',
  'version' => '1.0.0',
  'slug' => 'address',
);
