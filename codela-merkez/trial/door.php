<?php
/**
 * The door of the trial stores: <site>/deneme/index.php.
 *
 * Every trial store runs on this site's own WordPress, plugins and theme; only its
 * tables, its files and its keys are its own. So this file does what wp-config.php
 * does for the site: it says which store is asked for, then WordPress loads as usual.
 * Nokta writes this copy (class-trials.php); a change made here is overwritten.
 */

if ( 'index.php' !== basename( __FILE__ ) ) {
	exit; // The original inside the plugin is not a door.
}

/** A plain page or, for the app's requests, a plain answer; WordPress is not loaded for these. */
function codela_trial_answer( int $code, string $text ): void {
	http_response_code( $code );
	header( 'Cache-Control: private, no-store' );
	header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo '<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Codela</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;font:17px/1.5 system-ui,sans-serif;color:#1a1a1a;background:#f8f8f8}</style><p>' . $text . '</p></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed texts of this file.
	exit;
}

header( 'X-Codela-Door: 1' ); // Nokta looks for this: an answer without it did not come from here.
define( 'CODELA_TRIAL_DOOR', true );
require __DIR__ . '/database.php';

$codela_trial_path = parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url, WordPress.Security.ValidatedSanitizedInput -- Before WordPress; matched against a strict pattern.
if ( ! is_string( $codela_trial_path ) || ! preg_match( '#^/' . preg_quote( basename( __DIR__ ), '#' ) . '/([a-z0-9][a-z0-9-]{1,40})(/.*)?$#', $codela_trial_path, $codela_trial_match ) || ! ( $codela_trial_store = codela_trial_record( __DIR__ . '/' . $codela_trial_match[1] . '/store.php' ) ) ) {
	codela_trial_answer( 404, 'Bu adreste bir mağaza yok.' );
}
define( 'CODELA_TRIAL', $codela_trial_match[1] );
$codela_trial_rest  = ltrim( $codela_trial_match[2] ?? '', '/' );
if ( ! isset( $codela_trial_match[2] ) ) {
	header( 'Location: ' . $codela_trial_store['site'] . '/' . basename( __DIR__ ) . '/' . CODELA_TRIAL . '/', true, 301 );
	exit;
}
define( 'CODELA_TRIAL_STORE', $codela_trial_store );
if ( ! in_array( $codela_trial_store['state'], [ 'open', 'building', 'show' ], true ) ) {
	codela_trial_answer( 404, 'Bu adreste bir mağaza yok.' ); // The sample itself, or a store being removed.
}
$codela_trial_building = 'building' === $codela_trial_store['state'];
if ( $codela_trial_building && ! hash_equals( $codela_trial_store['key'], (string) ( $_SERVER['HTTP_X_CODELA_BUILD'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared only.
	codela_trial_answer( 503, 'Mağaza hazırlanıyor.' );
}

/* ------------------------------------------------------------ What wp-config.php would say */

$codela_trial_db = codela_trial_database( dirname( __DIR__ ) );
if ( ! isset( $codela_trial_db['DB_NAME'], $codela_trial_db['DB_USER'], $codela_trial_db['DB_PASSWORD'], $codela_trial_db['DB_HOST'] ) ) {
	codela_trial_answer( 500, 'Mağaza şu anda açılamıyor.' );
}
foreach ( $codela_trial_db + [ 'DB_CHARSET' => 'utf8mb4', 'DB_COLLATE' => '' ] as $codela_trial_name => $codela_trial_value ) {
	define( $codela_trial_name, (string) $codela_trial_value );
}
foreach ( [ 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ] as $codela_trial_name ) {
	define( $codela_trial_name, hash_hmac( 'sha256', $codela_trial_name, $codela_trial_store['key'] ) );
}
$codela_trial_home = '/' . basename( __DIR__ ) . '/' . CODELA_TRIAL;
foreach ( [
	'WP_SITEURL'                 => $codela_trial_store['site'],
	'WP_HOME'                    => $codela_trial_store['site'] . $codela_trial_home,
	'COOKIEHASH'                 => md5( $codela_trial_store['key'] ),
	'COOKIEPATH'                 => $codela_trial_home . '/',
	'SITECOOKIEPATH'             => $codela_trial_home . '/',
	'ADMIN_COOKIE_PATH'          => $codela_trial_home . '/',
	'PLUGINS_COOKIE_PATH'        => $codela_trial_home . '/',
	// A design that is only looked at shows the pictures of the ready store it is drawn from.
	'UPLOADS'                    => basename( __DIR__ ) . '/' . ( $codela_trial_store['from'] ?? CODELA_TRIAL ) . '/files',
	'WPMU_PLUGIN_DIR'            => __DIR__ . '/rules',
	'WP_CACHE'                   => false,
	'DONOTCACHEPAGE'             => true,
	'WP_DEBUG'                   => false,
	'WP_MEMORY_LIMIT'            => '256M',
	'WP_POST_REVISIONS'          => 2,
	// Code belongs to the site; a store never installs, edits or updates any.
	'DISALLOW_FILE_EDIT'         => true,
	'DISALLOW_FILE_MODS'         => true,
	'AUTOMATIC_UPDATER_DISABLED' => true,
	'DISABLE_WP_CRON'            => 'show' === $codela_trial_store['state'],
	// Every trial store shares the site's address, so nobody in it may save a script.
	'DISALLOW_UNFILTERED_HTML'   => true,
] + ( $codela_trial_building ? [
	// The ready pictures are fetched once, while the sample is built. What a finished store may ask for is in rules.php.
	'WP_HTTP_BLOCK_EXTERNAL'     => true,
	'WP_ACCESSIBLE_HOSTS'        => 'raw.githubusercontent.com',
] : [] ) as $codela_trial_name => $codela_trial_value ) {
	define( $codela_trial_name, $codela_trial_value );
}
if ( str_starts_with( $codela_trial_store['site'], 'https://' ) ) {
	$_SERVER['HTTPS'] = 'on';
}
// The site's own sign-in is sent here too, because the address is the same; the store never sees it.
foreach ( array_keys( $_COOKIE ) as $codela_trial_name ) {
	if ( str_starts_with( (string) $codela_trial_name, 'wordpress_' ) && ! str_ends_with( (string) $codela_trial_name, '_' . COOKIEHASH ) ) {
		unset( $_COOKIE[ $codela_trial_name ] );
	}
}
unset( $_SERVER['HTTP_COOKIE'] );
// The site's object cache is shared memory: a store must not read or write there.
$wp_filter = [ 'enable_loading_object_cache_dropin' => [ 10 => [ [ 'accepted_args' => 1, 'function' => static fn() => false ] ] ] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads filters set before it loads from here.
$table_prefix = $codela_trial_store['prefix']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This file stands in for wp-config.php.

header( 'Cache-Control: private, no-store', true );
header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
header( 'X-LiteSpeed-Cache-Control: no-cache', true );
header( 'X-Frame-Options: SAMEORIGIN', true );
header( 'Referrer-Policy: same-origin', true );

if ( 'wp-admin/admin-ajax.php' === $codela_trial_rest ) {
	define( 'DOING_AJAX', true );
	define( 'WP_ADMIN', true );
} elseif ( $codela_trial_building ) {
	// Tables first; WordPress loads no plugin while it is being installed.
	define( 'install' === ( $_GET['step'] ?? '' ) ? 'WP_INSTALLING' : 'WP_ADMIN', true ); // phpcs:ignore WordPress.Security.NonceVerification -- The key was checked above.
} elseif ( '' === $codela_trial_rest || ! str_ends_with( $codela_trial_rest, '.php' ) ) {
	define( 'WP_USE_THEMES', true );
}
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
require_once ABSPATH . 'wp-settings.php';

/* ------------------------------------------------------------ WordPress is here */

if ( $codela_trial_building ) {
	require __DIR__ . '/build.php';
} elseif ( 'wp-admin/admin-ajax.php' === $codela_trial_rest ) {
	codela_trial_ajax(); // Not wp_doing_ajax(): the shop's own ?wc-ajax= requests go through its pages.
} elseif ( 'wp-cron.php' === $codela_trial_rest ) {
	require ABSPATH . 'wp-cron.php';
} elseif ( str_ends_with( $codela_trial_rest, '.php' ) || str_starts_with( $codela_trial_rest, 'wp-admin' ) ) {
	wp_safe_redirect( home_url( '/panel/' ) );
} else {
	wp();
	require_once ABSPATH . WPINC . '/template-loader.php';
}
