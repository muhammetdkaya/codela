<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Invoice PDF',
  'desc' => 'Store invoice PDFs privately and deliver them through order-authorized downloads.',
  'icon' => 'inbox',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\InvoicePdf\Module',
  'page' => 'codela-invoice-pdf',
  'category' => 'muhasebe',
  'parent' => 'finance',
  'woocommerce' => true,
  'version' => '0.2.0',
);
