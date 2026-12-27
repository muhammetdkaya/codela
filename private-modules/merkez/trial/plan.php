<?php
/**
 * "Mağazamı aç": how a trial store leaves for its own address: <site>/deneme/rules/plan.php,
 * loaded by WordPress beside trial.php. Merkez writes this copy (class-trials.php).
 *
 * The owner chooses a domain and where the shop will live, and sees what it costs. Codela takes no
 * money: the hosting company does, on its own page. The choice and the four things a shop needs
 * before it sells are real; the payment and the move itself are only shown for now, so the pages
 * say so and only the Codela team sees them.
 */

if ( ! defined( 'CODELA_TRIAL' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}

const CODELA_TRIAL_PLAN   = 'codela_trial_plan';
const CODELA_TRIAL_FIRM   = 'WordPress.com';
const CODELA_TRIAL_DOMAIN = 670; // A domain on its own for a year; with a package the first year is included.
/** The company's yearly packages in lira, rounded: the first year, then each next one. */
const CODELA_TRIAL_PACKS  = [
	'start' => [ 'name' => 'Başlangıç', 'text' => 'Yeni açılan mağaza için', 'gets' => '6 GB alan', 'first' => 2470, 'next' => 3090 ],
	'mid'   => [ 'name' => 'Orta', 'text' => 'Ürünü çok olan için', 'gets' => '13 GB, hızlı destek', 'first' => 4940, 'next' => 5560 ],
	'pro'   => [ 'name' => 'Profesyonel', 'text' => 'Her gün satan için', 'gets' => '50 GB, anlık yedek', 'first' => 15440, 'next' => 17290 ],
];

/** Merkez marks the stores of the Codela team when it lets their owner in. */
function codela_trial_plan_shown(): bool {
	return ! empty( CODELA_TRIAL_STORE['team'] );
}

/** What was chosen so far; a store that chose nothing gets its own name as an address and the smallest package. */
function codela_trial_plan(): array {
	$kept = get_option( CODELA_TRIAL_PLAN );
	$name = substr( (string) preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( html_entity_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) ) ) ), 0, 30 );
	return ( is_array( $kept ) ? $kept : [] ) + [ 'link' => 'new', 'domain' => ( $name ?: 'magazam' ) . '.com', 'host' => 'start', 'since' => 0 ];
}

/** What the pages of "Mağazamı aç" are made of. */
function codela_trial_plan_state(): array {
	return codela_trial_plan() + [
		'firm'  => CODELA_TRIAL_FIRM,
		'alone' => CODELA_TRIAL_DOMAIN,
		'packs' => CODELA_TRIAL_PACKS,
		'cover' => Codela\Includes\StoreAppSettings::cover()['image'],
	];
}

/** What the shop still needs before it can sell, read from its real settings. */
function codela_trial_plan_needs(): array {
	// The newest product that is not one of the samples.
	$own    = static fn( string $status ): int => (int) ( ( new WP_Query( [ 'post_type' => 'product', 'post_status' => $status, 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true, 'meta_query' => [ [ 'key' => '_codela_demo_key', 'compare' => 'NOT EXISTS' ] ] ] ) )->posts[0] ?? 0 ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only while the store moves.
	$pay    = Codela\Includes\StoreAppMoney::payment();
	$seller = Codela\Includes\StoreAppMoney::seller();
	return [
		'product'  => $own( 'publish' ) > 0,
		'draft'    => $own( 'draft' ),
		'seller'   => null === $seller || $seller['legal_name'] && $seller['address'],
		'shipping' => 'none' !== Codela\Includes\StoreAppMoney::shipping()['mode'],
		'payment'  => (bool) array_filter( array_merge( [ $pay['wire'] ?? false, $pay['door'] ?? false ], array_column( $pay['others'], 'on' ) ) ),
	];
}

add_filter( 'codela_store_app_home', static function ( $home ) {
	if ( ! codela_trial_plan_shown() ) {
		return $home;
	}
	$plan = codela_trial_plan();
	return $home + [ 'plan' => $plan['since'] ? codela_trial_plan_state() + [ 'needs' => codela_trial_plan_needs() ] : [ 'since' => 0 ] ];
} );

/** An address the owner may write in any way they know it: with https, with www, or only the name of a new one. */
function codela_trial_plan_domain( string $text, bool $new ): string {
	$text = strtolower( trim( $text ) );
	$text = (string) preg_replace( '#^(https?://)?(www\.)?|[/?\#].*$#', '', $text );
	$text = $new && '' !== $text && ! str_contains( $text, '.' ) ? $text . '.com' : $text;
	return strlen( $text ) <= 100 && preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $text ) ? $text : '';
}

/** Only what was sent changes; once the store is on its way the choice stays as it was bought. */
function codela_trial_plan_save( WP_REST_Request $request ) {
	$plan = codela_trial_plan();
	if ( isset( $request['stage'] ) ) {
		$plan['since'] = 'go' === $request['stage'] ? ( $plan['since'] ?: time() ) : 0;
	} elseif ( $plan['since'] ) {
		return new WP_Error( 'panel_plan_moving', 'Mağazan taşınırken bu değişmez.', [ 'status' => 409 ] );
	}
	if ( isset( $request['domain'] ) ) {
		$link   = $request['link'] ?? $plan['link'];
		$domain = codela_trial_plan_domain( $request['domain'], 'new' === $link );
		if ( '' === $domain ) {
			return new WP_Error( 'panel_plan_domain', 'Alan adını magazam.com gibi yaz. Türkçe harf kullanma.', [ 'status' => 400 ] );
		}
		$plan = [ 'link' => $link, 'domain' => $domain ] + $plan;
	}
	if ( isset( $request['host'] ) ) {
		$plan['host'] = $request['host'];
	}
	update_option( CODELA_TRIAL_PLAN, $plan, false );
	return codela_trial_plan_state();
}

add_action( 'rest_api_init', static function (): void {
	$owner = static fn() => CODELA_TRIAL_OWNER === get_current_user_id() && codela_trial_plan_shown();
	register_rest_route( 'codela/v1', '/panel/plan', [
		[ 'methods' => 'GET', 'permission_callback' => $owner, 'callback' => 'codela_trial_plan_state' ],
		[
			'methods'             => 'POST',
			'permission_callback' => $owner,
			'args'                => [
				'link'   => [ 'type' => 'string', 'enum' => [ 'new', 'own' ] ],
				'domain' => [ 'type' => 'string', 'maxLength' => 200 ],
				'host'   => [ 'type' => 'string', 'enum' => [ ...array_keys( CODELA_TRIAL_PACKS ), 'own' ] ],
				'stage'  => [ 'type' => 'string', 'enum' => [ 'go', 'choose' ] ],
			],
			'callback'            => 'codela_trial_plan_save',
		],
	] );
} );
