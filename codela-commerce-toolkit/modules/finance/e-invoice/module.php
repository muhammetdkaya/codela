<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'E-Invoice',
	'desc'        => 'Make official invoices from orders through your own KolayBi, Paraşüt or Bizim Hesap account.',
	'icon'        => 'receipt',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\EInvoice\Module',
	'page'        => 'codela-e-invoice',
	'category'    => 'muhasebe',
	'parent'      => 'finance',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
