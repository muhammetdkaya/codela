<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Delivery Estimate',
  'desc' => 'Show dispatch-day message and estimated delivery date on product pages.',
  'icon' => 'truck',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\DeliveryEta\Module',
  'page' => 'codela-delivery-eta',
  'category' => 'pazarlama',
  'parent' => 'growth',
  'woocommerce' => true,
  'version' => '0.1.0',
);
