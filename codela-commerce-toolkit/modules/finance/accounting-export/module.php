<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Accounting Export',
  'desc' => 'Excel-compatible order CSV export for accounting workflows.',
  'icon' => 'receipt',
  'type' => 'pro',
  'price_url' => NULL,
  'class' => 'Codela\Modules\AccountingExport\Module',
  'page' => 'codela-accounting-export',
  'category' => 'muhasebe',
  'parent' => 'finance',
  'woocommerce' => true,
  'version' => '0.1.0',
);
