<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Quote & PDF',
  'desc' => 'Manage custom quote requests and printable PDF output.',
  'icon' => 'activity',
  'type' => 'starter',
  'category' => 'muhasebe',
  'parent' => 'finance',
  'price_url' => NULL,
  'class' => 'Codela\Modules\QuotePdf\Module',
  'page' => 'codela-quote-pdf',
  'woocommerce' => true,
  'version' => '0.1.0',
);
