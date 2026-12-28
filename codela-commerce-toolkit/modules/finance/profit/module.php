<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'Profit',
	'desc'        => 'Takes the cost of the goods, cargo, card fees and ads off your sales and shows what is left.',
	'icon'        => 'trending-up',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\Profit\Module',
	'page'        => 'codela-profit',
	'category'    => 'muhasebe',
	'parent'      => 'finance',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
