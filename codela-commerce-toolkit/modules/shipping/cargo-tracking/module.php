<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Cargo Tracking',
  'desc' => 'Carrier tracking numbers, shipment status updates and customer notifications.',
  'icon' => 'truck',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\CargoTracking\Module',
  'page' => 'codela-cargo-tracking',
  'category' => 'kargo',
  'parent' => 'shipping',
  'woocommerce' => true,
  'version' => '0.2.0',
);
