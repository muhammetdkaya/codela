<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Stock & Price Sync',
  'desc' => 'CSV-based stock and price synchronization with external feeds.',
  'icon' => 'refresh-cw',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\MarketplaceSync\Module',
  'page' => 'codela-marketplace-sync',
  'category' => 'genel',
  'woocommerce' => true,
  'version' => '0.1.0',
);
