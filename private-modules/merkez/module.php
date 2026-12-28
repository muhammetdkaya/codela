<?php
defined( 'ABSPATH' ) || exit;
return [
	'name'        => 'Codela Merkez',
	'desc'        => 'Artık ayrı bir eklenti: ilk açılışta kendini Eklentiler’e taşır, sonra kapanır.',
	'icon'        => 'grid',
	'type'        => 'starter',
	'class'       => 'Codela\\Modules\\Merkez\\Module',
	'page'        => 'codela-merkez',
	'category'    => 'sistem',
	'woocommerce' => true,
	'version'     => '0.1.0',
];
