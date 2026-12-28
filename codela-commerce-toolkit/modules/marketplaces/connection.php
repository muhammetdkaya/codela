<?php
/** What the store app and wp-admin need to know of this module (includes/store-app-connections.php). */

namespace Codela\Modules\Marketplaces;

defined( 'ABSPATH' ) || exit;

$codela_firm = static fn( string $firm, array $fields, string $url ): array => [
	'name'     => ( Markets::FIRMS[ $firm ][0] )::NAME,
	'fields'   => $fields,
	'url'      => $url,
	'with'     => [ 'firm' => $firm ],
	'connect'  => 'connect',
	'remove'   => 'disconnect',
	'state'    => static fn( array $link ): ?string => $link[ $firm ]['on'] ? $link[ $firm ]['broken'] : null,
	'settings' => [
		'stock' => [
			'label'   => __( 'Stock', 'codela-commerce-toolkit' ),
			'call'    => 'settle',
			'name'    => 'right',
			'choices' => [
				'off'    => __( 'Leave it alone', 'codela-commerce-toolkit' ),
				'shop'   => __( 'Keep it the same: this store has the right numbers', 'codela-commerce-toolkit' ),
				'market' => __( 'Keep it the same: the marketplace has the right numbers', 'codela-commerce-toolkit' ),
			],
			'now'     => static fn( array $link ): string => $link[ $firm ]['stock'] ? 'shop' : 'off',
		],
	],
];

return [
	'class'   => Markets::class,
	'link'    => 'markets',
	// "Kargoda" is a status of the cargo tracking module.
	'opens'   => [ 'marketplaces', 'shipping', 'cargo-tracking' ],
	'scripts' => [ 'market' ],
	'duties'  => [ 'cargo' => [ 'POST orders/(?P<id>\d+)/market/pick' ] ],
	// Asked for only by wp-admin: words are translated then, not before.
	'gives'   => static fn(): array => [ __( 'Orders', 'codela-commerce-toolkit' ), __( 'Stock', 'codela-commerce-toolkit' ) ],
	'firms'   => static fn(): array => [
		'trendyol' => $codela_firm( 'trendyol', [ 'seller' => __( 'Seller ID', 'codela-commerce-toolkit' ), 'key' => 'API Key', 'secret' => 'API Secret' ], 'https://partner.trendyol.com/account/info?tab=integrationInformation' ),
		'n11'      => $codela_firm( 'n11', [ 'key' => 'App Key', 'secret' => 'App Secret' ], 'https://so.n11.com/' ),
	],
];
