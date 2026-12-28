<?php
/** What the store app and wp-admin need to know of this module (includes/store-app-connections.php). */

namespace Codela\Modules\CardPayment;

defined( 'ABSPATH' ) || exit;

$codela_firm = static fn( string $firm, array $fields, string $url, array $more = [] ): array => [
	'name'     => ( Cards::FIRMS[ $firm ] )::NAME,
	'fields'   => $fields,
	'url'      => $url,
	'with'     => [ 'firm' => $firm ],
	'connect'  => 'connect',
	'remove'   => 'disconnect',
	'state'    => static fn( array $link ): ?string => $link[ $firm ]['on'] ? $link[ $firm ]['why'] : null,
	'settings' => [
		'show'  => [ 'label' => __( 'Show on the payment page', 'codela-commerce-toolkit' ), 'call' => 'turn', 'name' => 'on', 'now' => static fn( array $link ): bool => $link[ $firm ]['shown'] ],
		'split' => [ 'label' => __( 'Instalments', 'codela-commerce-toolkit' ), 'call' => 'split', 'name' => 'on', 'now' => static fn( array $link ): bool => $link[ $firm ]['split'] ],
	] + $more,
];

return [
	'class'   => Cards::class,
	'link'    => 'cards',
	'opens'   => [ 'checkout', 'card-payment' ],
	'scripts' => [ 'card' ],
	// Asked for only by wp-admin: words are translated then, not before.
	'gives'   => static fn(): array => [ __( 'Card payment', 'codela-commerce-toolkit' ), __( 'Instalments', 'codela-commerce-toolkit' ), __( 'Refund', 'codela-commerce-toolkit' ) ],
	'firms'   => static fn(): array => [
		'iyzico' => $codela_firm( 'iyzico', [ 'key' => __( 'API key', 'codela-commerce-toolkit' ), 'secret' => __( 'Security key', 'codela-commerce-toolkit' ) ], 'https://merchant.iyzipay.com/' ),
		'paytr'  => $codela_firm( 'paytr', [ 'shop' => __( 'Store number', 'codela-commerce-toolkit' ), 'key' => __( 'Store password', 'codela-commerce-toolkit' ), 'secret' => __( 'Store secret key', 'codela-commerce-toolkit' ) ], 'https://www.paytr.com/magaza/bilgi', [
			'practise' => [ 'label' => __( 'Practice payments (only you see them)', 'codela-commerce-toolkit' ), 'call' => 'practise', 'name' => 'on', 'now' => static fn( array $link ): bool => $link['paytr']['test'] ],
		] ) + [
			'say'  => __( 'Copy this address into PayTR: Ayarlar › Bildirim URL', 'codela-commerce-toolkit' ),
			'note' => static fn( array $link ): string => $link['paytr']['tell'],
		],
	],
];
