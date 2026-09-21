<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Stock Alert',
  'desc' => 'Notify store administrators when products reach low-stock or out-of-stock conditions.',
  'icon' => 'bell',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\StockAlert\Module',
  'page' => 'codela-stock-alert',
  'category' => 'kargo',
  'parent' => 'shipping',
  'woocommerce' => true,
  'version' => '0.2.0',
);
