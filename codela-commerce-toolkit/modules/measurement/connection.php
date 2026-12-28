<?php
/** What the store app and wp-admin need to know of this module (includes/store-app-connections.php). */

namespace Codela\Modules\Measurement;

defined( 'ABSPATH' ) || exit;

$codela_firm = static fn( string $firm, string $name, string $field, array $more = [] ): array => [
	'name'     => $name,
	'fields'   => [ 'id' => $field ],
	'with'     => [ 'firm' => $firm ],
	'connect'  => 'connect',
	'remove'   => 'remove',
	'state'    => static fn( array $link ): ?string => $link[ $firm ] ? '' : null,
	'settings' => $more,
];

return [
	'class'   => Visits::class,
	'link'    => 'visit',
	'opens'   => [ 'measurement' ],
	'scripts' => [ 'visit' ],
	// Asked for only by wp-admin: words are translated then, not before.
	'gives'   => static fn(): array => [ __( 'Products', 'codela-commerce-toolkit' ), __( 'Add to cart', 'codela-commerce-toolkit' ), __( 'Orders', 'codela-commerce-toolkit' ) ],
	'firms'   => static fn(): array => [
		'google'   => $codela_firm( 'google', 'Google Analytics', __( 'Measurement ID (G-…)', 'codela-commerce-toolkit' ), [
			'ads' => [ 'label' => __( 'I run Google Ads', 'codela-commerce-toolkit' ), 'call' => 'ads', 'name' => 'on', 'now' => static fn( array $link ): bool => $link['ads'] ],
		] ),
		'meta'     => $codela_firm( 'meta', 'Meta', __( 'Pixel ID', 'codela-commerce-toolkit' ) ),
		'tiktok'   => $codela_firm( 'tiktok', 'TikTok', __( 'Pixel ID', 'codela-commerce-toolkit' ) ),
		'merchant' => [
			'name'     => 'Google Merchant',
			'fields'   => [],
			'connect'  => '',
			'remove'   => '',
			'state'    => static fn( array $link ): ?string => $link['goods'] ? '' : null,
			'note'     => static fn( array $link ): string => (string) ( $link['goods']['url'] ?? '' ),
			'settings' => [
				'goods' => [ 'label' => __( 'Product list for Google Merchant', 'codela-commerce-toolkit' ), 'call' => 'goods', 'name' => 'on', 'always' => true, 'now' => static fn( array $link ): bool => (bool) $link['goods'] ],
			],
		],
	],
];
