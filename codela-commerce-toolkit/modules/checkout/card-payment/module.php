<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'Card Payment',
	'desc'        => 'Take card payments through your own iyzico or PayTR account. The money goes straight to it.',
	'icon'        => 'credit-card',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\CardPayment\Module',
	'page'        => 'codela-card-payment',
	'category'    => 'genel',
	'parent'      => 'checkout',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
