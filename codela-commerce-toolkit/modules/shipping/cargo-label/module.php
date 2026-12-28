<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'Cargo Labels',
	'desc'        => 'Compare cargo prices, make labels and follow parcels through your own Geliver account.',
	'icon'        => 'tag',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\CargoLabel\Module',
	'page'        => 'codela-cargo-label',
	'category'    => 'kargo',
	'parent'      => 'shipping',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
