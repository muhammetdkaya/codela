<?php
/**
 * What holds in every trial store, whatever its plugins do: <site>/deneme/rules/trial.php,
 * loaded by WordPress before any plugin. Nokta writes this copy (class-trials.php).
 *
 * Only the owner comes in, and only through their Codela account; someone with the owner's link
 * may look around (visitor.php). Nothing leaves the store but e-mail to the owner and the requests
 * that bring the owner's own products in. When the trial ends the store can be looked at, not changed.
 */

if ( ! defined( 'CODELA_TRIAL' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}

const CODELA_TRIAL_OWNER = 1;       // The owner is the first and only account of the store.
const CODELA_TRIAL_ROOM  = 300;     // Megabytes of pictures.
const CODELA_TRIAL_MAILS = 60;      // Letters a day.

function codela_trial_building(): bool {
	return 'building' === CODELA_TRIAL_STORE['state'];
}

function codela_trial_over(): bool {
	return ! codela_trial_building() && time() >= (int) CODELA_TRIAL_STORE['ends'];
}

/** The person's Codela account; with $enter it brings them straight back into this store. */
function codela_trial_account( bool $enter = false ): string {
	return CODELA_TRIAL_STORE['site'] . '/nokta/' . ( $enter ? 'gir/' . (int) CODELA_TRIAL_STORE['id'] . '/' : '' );
}

/* ------------------------------------------------------------ The site around it stays untouched */

add_filter( 'flush_rewrite_rules_hard', '__return_false' ); // Never writes the site's .htaccess.
add_filter( 'got_rewrite', '__return_false' );
add_filter( 'got_url_rewrite', '__return_true' );
add_filter( 'automatic_updater_disabled', '__return_true' );
// There is no wp-admin here, so nothing on the shop's pages may point at it.
add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
add_filter( 'recovery_mode_email', static fn( $mail ) => [ 'to' => '' ] + (array) $mail );

add_filter( 'site_url', static fn( $url, $path ) => is_string( $path ) && preg_match( '#^/?(wp-login|wp-cron|wp-comments-post|xmlrpc)\.php#', $path ) ? home_url( '/' . ltrim( $path, '/' ) ) : $url, 1, 2 );
add_filter( 'admin_url', static fn( $url, $path ) => '' === (string) $path || str_contains( (string) $path, '.php' ) ? home_url( '/wp-admin/' . ltrim( (string) $path, '/' ) ) : $url, 1, 2 );
add_filter( 'login_url', static fn() => codela_trial_account( true ), PHP_INT_MAX );
add_filter( 'logout_url', static fn() => add_query_arg( 'cik', wp_create_nonce( 'codela-trial-out' ), home_url( '/' ) ), PHP_INT_MAX );

// The parts of codela.dev itself are not the store's.
add_filter( 'codela_hidden_modules', static fn( $slugs ) => array_merge( (array) $slugs, [ 'merkez', 'customer-acquisition' ] ) );

// A sample of another kind is filled with its own products; the home and decoration ones are Codela's.
add_filter( 'codela_theme_demo_manifest', static function ( $ready ) {
	$file = codela_trial_building() ? CODELA_PLUGIN_DIR . 'data/presets/samples/' . basename( CODELA_TRIAL_STORE['kind'] ) . '.json' : '';
	return $file && is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true, 32, JSON_THROW_ON_ERROR ) : $ready;
} );

/* ------------------------------------------------------------ Who comes in */

/** Ends the request: words for a person, a code for the app. */
function codela_trial_refuse( int $status, string $code, string $text, string $link = '' ): void {
	$uri = (string) wp_parse_url( home_url(), PHP_URL_PATH );
	if ( wp_doing_ajax() || str_starts_with( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), $uri . '/wp-json/' ) || isset( $_GET['rest_route'] ) || isset( $_GET['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Compared only.
		wp_send_json( [ 'code' => $code, 'message' => $text, 'data' => [ 'status' => $status ] ], $status );
	}
	codela_trial_answer( $status, esc_html( $text ) . ( $link ? '<br><a href="' . esc_url( $link ) . '" style="color:inherit">Mağaza senin mi? Giriş yap</a>' : '' ) );
}

/** Whether this is the Codela team, let in by the owner. Its session says so; the store's record says until when. */
function codela_trial_helper(): bool {
	$session = WP_Session_Tokens::get_instance( CODELA_TRIAL_OWNER )->get( wp_get_session_token() );
	return ! empty( $session['codela'] );
}

/** One pass, made by Nokta for the owner or for the team, good for a minute and for one use. */
function codela_trial_enter( string $pass ): void {
	$parts = explode( '.', $pass );
	$right = 3 === count( $parts ) && preg_match( '/^\d{10}$/', $parts[0] ) && preg_match( '/^[a-f0-9]{32}$/', $parts[1] );
	$signs = static fn( string $word ): bool => $right && hash_equals( hash_hmac( 'sha256', $word . '|' . $parts[0] . '|' . $parts[1], CODELA_TRIAL_STORE['key'] ), $parts[2] );
	$team  = $signs( 'ekip' ) && (int) ( CODELA_TRIAL_STORE['help'] ?? 0 ) > time();
	if ( ! $right || ! $team && ! $signs( 'gir' )
		|| (int) $parts[0] < time() || (int) $parts[0] > time() + 120
		|| ! add_option( '_transient_codela_pass_' . $parts[1], 1, '', false ) ) {
		// Used, late or not ours: the account makes a new one, or asks who this is.
		wp_safe_redirect( codela_trial_account() );
		exit;
	}
	add_option( '_transient_timeout_codela_pass_' . $parts[1], time() + HOUR_IN_SECONDS, '', false );
	if ( $team ) {
		add_filter( 'attach_session_information', static fn( $session ) => [ 'codela' => 1 ] + (array) $session );
		add_filter( 'auth_cookie_expiration', static fn() => 2 * HOUR_IN_SECONDS );
	}
	wp_set_auth_cookie( CODELA_TRIAL_OWNER, false, is_ssl() );
	// The answer to "Nasıl başlamak istersin?": one of these pages, or the panel's first.
	$first = [ 'yeni' => 'urunler/yeni/', 'getir' => 'urunler/getir/', 'fikir' => 'urunler/fikir/' ][ is_string( $_GET['ac'] ?? null ) ? $_GET['ac'] : '' ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Compared only.
	wp_safe_redirect( home_url( '/panel/' . $first ) );
	exit;
}

add_action( 'init', static function (): void {
	if ( codela_trial_building() ) {
		return;
	}
	$path = trim( substr( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), strlen( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ) ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared only.
	if ( 'show' === CODELA_TRIAL_STORE['state'] ) {
		codela_trial_show_door( $path );
		return;
	}
	if ( 'wp-cron.php' === $path ) {
		if ( codela_trial_over() ) {
			exit;
		}
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- The pass is signed; the way out carries its own nonce.
	if ( isset( $_GET['gir'] ) && is_string( $_GET['gir'] ) ) {
		codela_trial_enter( $_GET['gir'] );
	}
	if ( CODELA_TRIAL_OWNER !== (int) wp_validate_auth_cookie( '', 'logged_in' ) ) {
		if ( str_starts_with( $path . '/', 'panel/' ) ) {
			wp_safe_redirect( codela_trial_account( true ) );
			exit;
		}
		if ( codela_trial_look( $path ) ) {
			return;
		}
		codela_trial_refuse( 401, 'panel_signed_out', 'Bu mağaza henüz açılmadı.', codela_trial_account( true ) );
	}
	if ( (int) ( CODELA_TRIAL_STORE['help'] ?? 0 ) <= time() && codela_trial_helper() ) {
		wp_logout();
		codela_trial_refuse( 401, 'panel_signed_out', 'Mağaza sahibi giriş iznini kapattı.' );
	}
	if ( isset( $_GET['cik'] ) && is_string( $_GET['cik'] ) && wp_verify_nonce( $_GET['cik'], 'codela-trial-out' ) ) {
		wp_logout();
		wp_safe_redirect( codela_trial_account() );
		exit;
	}
	// phpcs:enable
	if ( codela_trial_over() && ! str_starts_with( $path, 'wp-json/' ) && ( wp_doing_ajax() || isset( $_GET['wc-ajax'] ) || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Refused, nothing is read.
		codela_trial_refuse( 403, 'panel_trial_over', 'Deneme süren doldu. Ürünlerin duruyor; değişiklik için mağazanı aç.' );
	}
	// The site's WordPress was updated since this store was made: its tables follow.
	if ( (int) get_option( 'db_version' ) !== (int) $GLOBALS['wp_db_version'] && add_option( '_transient_codela_upgrading', 1, '', false ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		wp_upgrade();
		delete_option( '_transient_codela_upgrading' );
	}
}, -9999 );

/** The app's own addresses and the shop's cart; everything else WordPress offers stays closed. */
add_filter( 'rest_pre_dispatch', static function ( $result, $server, $request ) {
	if ( null !== $result || codela_trial_building() ) {
		return $result;
	}
	if ( ! preg_match( '#^/(codela/|wc/store(/|$))#', $request->get_route() ) ) {
		return new WP_Error( 'rest_forbidden', 'Bu adres kapalı.', [ 'status' => 403 ] );
	}
	// How the shop will be opened may still be chosen when the trial is over: that is what comes next. Asking Brain changes nothing.
	if ( codela_trial_over() && ! in_array( $request->get_route(), [ '/codela/v1/panel/plan', '/codela/v1/panel/brain' ], true ) && ! in_array( $request->get_method(), [ 'GET', 'HEAD', 'OPTIONS' ], true ) ) {
		return new WP_Error( 'panel_trial_over', 'Deneme süren doldu. Ürünlerin duruyor; değişiklik için mağazanı aç.', [ 'status' => 403 ] );
	}
	return $result;
}, 1, 3 );

/* ------------------------------------------------------------ What goes out */

/**
 * A trial store talks to nobody. The one exception is the owner bringing their own products in (modules/product-import,
 * which marks its requests): Shopier's product list, and pictures from public addresses only.
 */
function codela_trial_out( $done, $asked, $url ) {
	if ( false !== $done || codela_trial_building() ) {
		return $done;
	}
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	// Its own clock runs through the site's address.
	if ( '' !== $host && strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $host ) {
		return $done;
	}
	$bring = 'bring' === ( $asked['codela'] ?? '' ) && 'GET' === ( $asked['method'] ?? '' );
	return $bring && ( ! empty( $asked['reject_unsafe_urls'] ) || str_starts_with( $url, 'https://api.shopier.com/v1/products?' ) )
		? $done
		: new WP_Error( 'http_request_not_executed', 'Deneme mağazasından dışarı istek çıkmaz.' );
}
add_filter( 'pre_http_request', 'codela_trial_out', PHP_INT_MAX, 3 );

/** Only the owner gets letters, so a trial store can never be used to write to strangers. */
add_filter( 'pre_wp_mail', static function ( $done, $mail ) {
	if ( null !== $done ) {
		return $done;
	}
	// The address of their Codela account; a new one typed into the shop's account page is not it.
	$owner = strtolower( (string) get_option( 'codela_trial_mail' ) );
	$to    = is_array( $mail['to'] ) ? $mail['to'] : explode( ',', (string) $mail['to'] );
	$to    = array_map( static fn( $one ) => strtolower( trim( preg_match( '/<([^>]+)>/', (string) $one, $m ) ? $m[1] : (string) $one ) ), $to );
	$heads = is_array( $mail['headers'] ?? '' ) ? implode( "\n", $mail['headers'] ) : (string) ( $mail['headers'] ?? '' );
	if ( codela_trial_building() || '' === $owner || array_unique( $to ) !== [ $owner ] || preg_match( '/^\s*b?cc\s*:/mi', $heads ) ) {
		return true;
	}
	$sent = (array) get_option( 'codela_trial_mails', [] );
	$day  = gmdate( 'Y-m-d' );
	$many = ( $sent['day'] ?? '' ) === $day ? (int) $sent['many'] : 0;
	update_option( 'codela_trial_mails', [ 'day' => $day, 'many' => $many + 1 ], false );
	return $many >= CODELA_TRIAL_MAILS ? true : null;
}, PHP_INT_MAX, 2 );

// Money cannot be taken in a trial: only the ways that move none.
add_filter( 'woocommerce_available_payment_gateways', static fn( $ways ) => array_intersect_key( (array) $ways, [ 'bacs' => 1, 'cod' => 1 ] ), PHP_INT_MAX );
/** Until the owner chooses how to be paid, the shop offers a trial order: the whole road can be walked. The panel shows only what was chosen. */
$codela_trial_order = static function ( $value ) {
	$bank = get_option( 'woocommerce_bacs_settings' );
	if ( codela_trial_building() || str_contains( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '/codela/v1/' ) || 'yes' === ( $value['enabled'] ?? '' ) || 'yes' === ( $bank['enabled'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared only.
		return $value;
	}
	return [ 'enabled' => 'yes', 'title' => 'Deneme siparişi', 'description' => 'Para alınmaz. Siparişi panelinde görürsün.', 'instructions' => '', 'enable_for_methods' => [], 'enable_for_virtual' => 'yes' ] + (array) $value;
};
add_filter( 'option_woocommerce_cod_settings', $codela_trial_order );
add_filter( 'default_option_woocommerce_cod_settings', $codela_trial_order );
add_filter( 'woocommerce_allow_tracking', '__return_false' );
add_filter( 'pre_option_woocommerce_allow_tracking', static fn() => 'no' );
add_filter( 'pre_option_blog_public', static fn() => '0' );

foreach ( [ 'wp_handle_upload_prefilter', 'wp_handle_sideload_prefilter' ] as $codela_trial_hook ) {
	add_filter( $codela_trial_hook, static function ( $file ) {
		if ( get_dirsize( wp_upload_dir( null, false )['basedir'], 15 ) > CODELA_TRIAL_ROOM * MB_IN_BYTES ) {
			$file['error'] = 'Denemede fotoğraflar için ayrılan yer doldu.';
		}
		return $file;
	} );
}

/* ------------------------------------------------------------ What the panel says about it */

function codela_trial_note(): array {
	$left = (int) ceil( ( (int) CODELA_TRIAL_STORE['ends'] - time() ) / DAY_IN_SECONDS );
	return $left > 0
		? [ 'text' => 1 === $left ? 'Denemenin son günü' : 'Deneme · ' . $left . ' gün kaldı', 'sub' => codela_trial_seen(), 'to' => 'deneme' ]
		: [ 'text' => 'Deneme süren doldu', 'sub' => 'Ürünlerin duruyor, değişiklik kapalı', 'warn' => true ] + ( codela_trial_plan_shown() ? [ 'to' => 'magaza-ac' ] : [] );
}
add_filter( 'codela_store_app_opens', '__return_false' ); // Brain does not open or close a trial store.
add_filter( 'codela_store_app_phones', '__return_false' ); // Nobody orders from a trial store, so there is no news to send.
add_filter( 'codela_store_app_team', '__return_false' ); // Only the owner comes in: the page can be looked at, nobody is invited.
add_filter( 'codela_store_app_links', '__return_false' ); // No parcel leaves a trial store, so there is nobody to connect to.
add_filter( 'codela_store_app_boot', static fn( $boot ) => [ 'account' => codela_trial_account(), 'note' => codela_trial_note(), 'links' => false, 'preview' => true ] + (array) $boot );
/** The panel's pages that exist only in a trial store: panel.js and panel.css beside this file. */
add_filter( 'codela_store_app_page', static function ( $page ) {
	$file = static fn( string $name ): string => CODELA_TRIAL_STORE['site'] . '/' . basename( dirname( __DIR__ ) ) . '/rules/' . $name . '?v=' . (int) @filemtime( __DIR__ . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Only a version number.
	$page['modules']['codela-panel/own'] = $file( 'panel.js' );
	$page['styles'][]                    = $file( 'panel.css' );
	return $page;
} );

/* ------------------------------------------------------------ admin-ajax.php, for a store without wp-admin */

/** The same steps as wp-admin/admin-ajax.php, which would load the site instead of the store. */
function codela_trial_ajax(): void {
	header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
	$action = $_REQUEST['action'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Each handler checks its own nonce, as in WordPress.
	if ( ! is_string( $action ) || '' === $action ) {
		wp_die( '0', 400 );
	}
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	send_nosniff_header();
	nocache_headers();
	do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own.
	$hook = 'wp_ajax_' . $action;
	// The shop's own pages ask for what visitors may ask too, and for the customer's address book.
	// Everything else under this address belongs to wp-admin, which a trial store does not have.
	if ( ! has_action( $hook ) || ! has_action( 'wp_ajax_nopriv_' . $action ) && ! preg_match( '/^codela_(cp|cui)_/', $action ) ) {
		wp_die( '0', 400 );
	}
	do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own.
	wp_die( '0' );
}
