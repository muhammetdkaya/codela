<?php
/**
 * "Ön izle": a design as a shop anyone may walk through: <site>/deneme/rules/show.php, loaded by WordPress beside
 * trial.php. Nokta writes this copy (class-trials.php).
 *
 * It is the ready store every new one is copied from, drawn with the design that was asked for. Nobody signs in and
 * nothing is ever written: every query that would change something is dropped before it reaches the database, so the
 * ready store stays as it was made however many people look. Only pages are read; a cart, an order and the panel
 * belong to the store the visitor opens.
 */

if ( ! defined( 'CODELA_TRIAL' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( 'show' !== CODELA_TRIAL_STORE['state'] ) {
	return;
}

add_filter( 'query', static fn( $query ) => preg_match( '/^[\s(]*(SELECT|SHOW|DESCRIBE|EXPLAIN|SET)\b/i', (string) $query ) ? $query : '', PHP_INT_MAX );
// WooCommerce would begin its update again on every page, and never end it.
add_filter( 'pre_option_woocommerce_version', static fn( $value ) => defined( 'WC_VERSION' ) ? WC_VERSION : $value );
add_filter( 'pre_option_woocommerce_logs_logging_enabled', static fn() => 'no' );

/** What may be asked for: the pages of the shop, and the three things they read themselves. */
function codela_trial_show_door( string $path ): void {
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Compared or refused, nothing is read.
	if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) || wp_doing_ajax() || isset( $_GET['wc-ajax'] ) || isset( $_GET['wc-api'] ) || str_starts_with( $path, 'wc-api' ) || 'wp-cron.php' === $path ) {
		codela_trial_refuse( 403, 'panel_trial_guest', 'Ön izlemede alışveriş kapalı.' );
	}
	if ( isset( $_GET['add-to-cart'] ) || str_starts_with( $path . '/', 'panel/' ) ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
	// phpcs:enable
	if ( ! headers_sent() ) {
		header( 'Cache-Control: private, max-age=600', true );
	}
}
add_filter( 'rest_pre_dispatch', static function ( $result, $server, $request ) {
	return null !== $result || preg_match( '#^GET /(codela/v1/theme/search|wc/store/v1/(cart|products(/.*)?))$#', $request->get_method() . ' ' . $request->get_route() )
		? $result : new WP_Error( 'rest_forbidden', 'Ön izlemede bu kapalı.', [ 'status' => 403 ] );
}, 0, 3 );
add_filter( 'comments_open', '__return_false', PHP_INT_MAX );

/* ------------------------------------------------------------ The design */

add_filter( 'pre_option_blogname', static fn() => CODELA_TRIAL_STORE['look']['name'] );
// A ready store has chosen nothing yet, so there may be no setting at all.
foreach ( [ 'option_codela_theme_settings', 'default_option_codela_theme_settings' ] as $codela_trial_hook ) {
	add_filter( $codela_trial_hook, static fn( $value ) => [ 'shop_style' => CODELA_TRIAL_STORE['look']['style'] ] + ( is_array( $value ) ? $value : [] ) );
}
add_filter( 'get_post_metadata', static function ( $value, $id, $key, $single ) {
	$look = CODELA_TRIAL_STORE['look'];
	return defined( 'CODELA_LAYOUT_META' ) && CODELA_LAYOUT_META === $key && $look['page'] && (int) $id === $look['page'] ? ( $single ? $look['front'] : [ $look['front'] ] ) : $value;
}, PHP_INT_MAX, 4 );

add_action( 'template_redirect', static function (): void {
	if ( is_cart() || is_checkout() || is_account_page() || is_author() || is_feed() ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
	// What was written into the ready store names the address it was made at; its pictures really are there.
	$from = '/' . basename( dirname( __DIR__ ) ) . '/' . CODELA_TRIAL_STORE['from'] . '/';
	$here = '/' . basename( dirname( __DIR__ ) ) . '/' . CODELA_TRIAL . '/';
	$json = static fn( string $path ): string => str_replace( '/', '\/', $path );
	ob_start( static fn( string $html ): string => preg_replace( [ '#' . preg_quote( $from, '#' ) . '(?!files/)#', '#' . preg_quote( $json( $from ), '#' ) . '(?!files\\\\/)#' ], [ $here, str_replace( '\\', '\\\\', $json( $here ) ) ], $html ) ?? $html );
}, -9999 );

/* ------------------------------------------------------------ What a visitor is told */

add_action( 'wp_enqueue_scripts', static function (): void {
	wp_dequeue_script( 'codela-storefront-auth-loader' ); // Nobody signs in here.
}, PHP_INT_MAX );
add_action( 'wp_footer', static function (): void {
	?>
<style>
.codela-show{display:grid;justify-items:center;gap:14px;margin:0;padding:34px 20px calc(120px + env(safe-area-inset-bottom));text-align:center;font-size:15px;line-height:1.45}
.codela-show p{margin:0;opacity:.72}
.codela-show a{display:inline-grid;place-items:center;min-height:52px;padding:0 28px;border-radius:99px;background:#222224;color:#f8f8fa;font-weight:600;text-decoration:none}
.codela-told{position:fixed;z-index:100000;left:50%;top:calc(74px + env(safe-area-inset-top));width:max-content;max-width:calc(100vw - 40px);padding:13px 20px;border-radius:99px;background:#222224;color:#f8f8fa;font-size:15px;line-height:1.35;text-align:center;transform:translate(-50%,-10px);opacity:0;pointer-events:none;transition:opacity .2s,transform .3s}
.codela-told.on{opacity:1;transform:translate(-50%,0)}
</style>
<div class="codela-show"><p>Bu bir ön izleme. Ürünler örnektir.</p><a href="<?php echo esc_url( CODELA_TRIAL_STORE['look']['take'] ); ?>">Bu tasarımı seç</a></div>
<div class="codela-told" role="status"></div>
	<?php
	// The buttons are the shop's own; here they say what they would do.
	wp_print_inline_script_tag( '(()=>{const box=document.querySelector(".codela-told");let t=0;const tell=e=>{e.preventDefault();e.stopImmediatePropagation();box.textContent="Ön izlemede alışveriş kapalı";box.classList.add("on");clearTimeout(t);t=setTimeout(()=>box.classList.remove("on"),2200)};'
		. 'const shut=".single_add_to_cart_button,.add_to_cart_button,[name=add-to-cart],[data-panel=account],[data-dock-view=account],a[href*=\"add-to-cart=\"],.sf-cart-checkout-command";'
		. 'addEventListener("click",e=>{if(e.target.closest?.(shut))tell(e)},true);addEventListener("submit",e=>{if(e.target.matches?.("form.cart,form.woocommerce-form"))tell(e)},true)})();' );
}, 5 );
