<?php
/**
 * The link that shows a trial store to someone: <site>/deneme/rules/visitor.php, loaded by
 * WordPress beside trial.php. Merkez writes this copy (class-trials.php).
 *
 * The owner makes the link in the panel and closes it there. Whoever has it looks around the shop
 * and may say "Ben alırım" on a product: no order, no money, no name. They sign in nowhere and
 * nothing about them is kept but a number in their own cookie. A closed link never works again,
 * the next one is different; when the trial ends it ends too.
 */

if ( ! defined( 'CODELA_TRIAL' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}

const CODELA_TRIAL_LINK  = 'codela_trial_link';
const CODELA_TRIAL_WANT  = 'codela_want_';  // One option each: codela_want_<product>_<visitor>. The name itself is the record, so the same tap never counts twice.
const CODELA_TRIAL_WANTS = 2000;            // In one store; a link that got out must not fill the tables.
const CODELA_TRIAL_ASK   = 'codela/v1/trial/want';

/** The key inside the link; '' while there is none. */
function codela_trial_key(): string {
	$key = get_option( CODELA_TRIAL_LINK );
	return ! codela_trial_over() && is_string( $key ) && preg_match( '/^[a-f0-9]{24}$/', $key ) ? $key : '';
}

/** The visitor's own number when this request comes from someone who has the link: with the link itself, or with the mark it left. */
function codela_trial_guest(): string {
	static $who = null;
	if ( null !== $who ) {
		return $who;
	}
	$who = '';
	$key = codela_trial_key();
	if ( '' === $key ) {
		return $who;
	}
	$name = 'codela_gor_' . COOKIEHASH;
	$sign = static fn( string $number ): string => hash_hmac( 'sha256', 'gor|' . $key . '|' . $number, CODELA_TRIAL_STORE['key'] );
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Signed or compared, never printed.
	$mark = isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ? explode( '.', $_COOKIE[ $name ] ) : [];
	if ( 2 === count( $mark ) && preg_match( '/^[a-f0-9]{16}$/', $mark[0] ) && hash_equals( $sign( $mark[0] ), $mark[1] ) ) {
		return $who = $mark[0];
	}
	if ( ! isset( $_GET['gor'] ) || ! is_string( $_GET['gor'] ) || ! hash_equals( $key, $_GET['gor'] ) ) {
		return $who;
	}
	// phpcs:enable
	$who = bin2hex( random_bytes( 8 ) );
	setcookie( $name, $who . '.' . $sign( $who ), [ 'expires' => (int) CODELA_TRIAL_STORE['ends'], 'path' => COOKIEPATH, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ] );
	return $who;
}

/** Asked by the door's rules for everyone but the owner: false sends them away. */
function codela_trial_look( string $path ): bool {
	if ( '' === codela_trial_guest() ) {
		return false;
	}
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Compared or refused, nothing is read.
	$method = $_SERVER['REQUEST_METHOD'] ?? '';
	// "Ben alırım" is the one thing they send: to its own address, with nothing WordPress or the shop would read as a form.
	$want = 'POST' === $method && 'wp-json/' . CODELA_TRIAL_ASK === $path && ! $_GET && ! $_POST && ! $_FILES;
	if ( ! $want && ( ! in_array( $method, [ 'GET', 'HEAD' ], true ) || wp_doing_ajax() || isset( $_GET['wc-ajax'] ) || isset( $_GET['wc-api'] ) || isset( $_GET['add-to-cart'] ) || str_starts_with( $path, 'wc-api' ) ) ) {
		// phpcs:enable
		codela_trial_refuse( 403, 'panel_trial_guest', 'Bu mağaza henüz sipariş almıyor.' );
	}
	codela_trial_shop_window();
	return true;
}

/** The shop without a way to buy, to sign in or to write. */
function codela_trial_shop_window(): void {
	add_filter( 'woocommerce_is_purchasable', '__return_false', PHP_INT_MAX );
	add_filter( 'woocommerce_variation_is_purchasable', '__return_false', PHP_INT_MAX );
	add_filter( 'woocommerce_loop_add_to_cart_link', '__return_empty_string', PHP_INT_MAX );
	add_filter( 'comments_open', '__return_false', PHP_INT_MAX );
	add_action( 'template_redirect', static function (): void {
		if ( is_cart() || is_checkout() || is_account_page() || is_author() || is_feed() ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
	}, -9999 );
	// The theme draws the next page before it comes, with a cart and a buy button that are not here.
	add_action( 'wp_enqueue_scripts', static function (): void {
		wp_dequeue_script( 'codela-storefront-document-continuity' );
		wp_dequeue_script( 'codela-storefront-navigation-feedback' );
	}, PHP_INT_MAX );
	add_action( 'wp', static function (): void {
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
		add_action( 'woocommerce_single_product_summary', 'codela_trial_want_button', 30 );
	}, PHP_INT_MAX );
	add_action( 'wp_head', static function (): void {
		// A link sent to someone arrives with the shop's name and picture.
		if ( is_front_page() ) {
			$cover = Codela\Includes\StoreAppSettings::cover();
			foreach ( [ 'title' => get_bloginfo( 'name' ), 'description' => 'Mağazama bak, beğendiğin ürüne “Ben alırım” de.', 'image' => $cover['image'] ] as $key => $value ) {
				echo $value ? '<meta property="og:' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n" : '';
			}
		}
		?>
<style>
a[data-dock-view=cart],a[data-dock-view=account],a[data-panel=cart],a[data-panel=account],.sf-editorial-menu-account{display:none!important}
.sf-dock-surface{grid-template-columns:repeat(2,minmax(0,1fr))!important}
.sf-dock-surface::before,.sf-dock-surface::after{width:calc((100% - 8px)/2)!important}
form.codela-want .sf-product-purchase{display:flex;flex-wrap:wrap!important}
form.codela-want button.single_add_to_cart_button{flex:1 1 0}
form.codela-want button.single_add_to_cart_button::before{-webkit-mask-image:var(--codela-want)!important;mask-image:var(--codela-want)!important;--codela-want:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='1.9' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 20 4.5 12.6a4.6 4.6 0 0 1 6.5-6.5l1 1 1-1a4.6 4.6 0 0 1 6.5 6.5z'/%3E%3C/svg%3E")}
form.codela-want button.single_add_to_cart_button[aria-disabled=true]{opacity:.6!important}
form.codela-want button.single_add_to_cart_button[aria-disabled=true]::before{--codela-want:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m5 12 4 4 10-10'/%3E%3C/svg%3E")}
.codela-want-note{flex:1 0 100%;grid-column:1/-1;order:9;margin:0;font-size:13px;line-height:1.4;opacity:.72}
.codela-trial-foot{margin:0;padding:18px 20px calc(110px + env(safe-area-inset-bottom));font-size:14px;line-height:1.45;text-align:center;opacity:.72}
</style>
		<?php
	} );
	add_action( 'wp_footer', static function (): void {
		echo '<p class="codela-trial-foot">Bu bir deneme mağazası. Henüz sipariş alınmıyor.</p>';
		// The bottom menu counts its tabs, so the two that lead nowhere are taken out before the theme starts.
		wp_print_inline_script_tag( 'document.querySelectorAll("[data-dock-view=cart],[data-dock-view=account]").forEach(e=>e.remove());'
			. 'document.addEventListener("submit",async e=>{const f=e.target.closest(".codela-want");if(!f)return;e.preventDefault();e.stopImmediatePropagation();const b=f.querySelector("button"),n=f.querySelector(".codela-want-note");if(b.getAttribute("aria-disabled")||b.getAttribute("aria-busy"))return;b.setAttribute("aria-busy","true");'
			. 'try{const r=await fetch(' . wp_json_encode( home_url( '/wp-json/' . CODELA_TRIAL_ASK ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . ',{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({product:+f.dataset.product})});if(!r.ok)throw 0;b.setAttribute("aria-disabled","true");b.textContent="İlettik";n.textContent="Mağaza sahibi bu ürünü isteyenleri görüyor."}catch{n.textContent="Olmadı. Biraz sonra yeniden dene."}b.removeAttribute("aria-busy")},true);' );
	}, 5 );
}

function codela_trial_want_button(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$done = false !== get_option( CODELA_TRIAL_WANT . $product->get_id() . '_' . codela_trial_guest() );
	printf( '<form class="cart codela-want" data-product="%d" method="post">', (int) $product->get_id() );
	do_action( 'woocommerce_before_add_to_cart_button' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's own: the theme's frame around the button.
	printf( '<button type="submit" class="single_add_to_cart_button button alt"%s>%s</button>', $done ? ' aria-disabled="true"' : '', $done ? 'İlettik' : 'Ben alırım' );
	printf( '<p class="codela-want-note" role="status">%s</p>', $done ? 'Mağaza sahibi bu ürünü isteyenleri görüyor.' : 'Para alınmaz. Sahibi kaç kişinin istediğini görür.' );
	do_action( 'woocommerce_after_add_to_cart_button' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- As above.
	echo '</form>';
}

/** Someone with the link would buy this product. */
function codela_trial_want( WP_REST_Request $request ) {
	$product = wc_get_product( (int) $request['product'] );
	if ( ! $product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() ) {
		return new WP_Error( 'panel_missing', 'Bu ürün bulunamadı.', [ 'status' => 404 ] );
	}
	global $wpdb;
	$many = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( CODELA_TRIAL_WANT ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Counted fresh.
	if ( $many < CODELA_TRIAL_WANTS ) {
		add_option( CODELA_TRIAL_WANT . $product->get_id() . '_' . codela_trial_guest(), time(), '', false );
	}
	return [ 'ok' => true ];
}

/** What the shop's own pages ask for while someone looks around. */
add_filter( 'rest_pre_dispatch', static function ( $result, $server, $request ) {
	if ( null !== $result || get_current_user_id() || codela_trial_building() || '' === codela_trial_guest() ) {
		return $result;
	}
	$asked = $request->get_method() . ' ' . $request->get_route();
	return 'POST /' . CODELA_TRIAL_ASK === $asked || preg_match( '#^GET /(codela/v1/theme/search|wc/store/v1/(cart|products(/.*)?))$#', $asked ) ? $result : new WP_Error( 'rest_forbidden', 'Bu adres kapalı.', [ 'status' => 403 ] );
}, 0, 3 );

/* ------------------------------------------------------------ The owner's side */

/** Who wants what, most wanted first. A product that is gone takes its number with it. */
function codela_trial_wants(): array {
	global $wpdb;
	$people = [];
	$wants  = [];
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( CODELA_TRIAL_WANT ) . '%' ) ) as $name ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Counted fresh.
		[ $id, $who ]   = explode( '_', substr( $name, strlen( CODELA_TRIAL_WANT ) ) ) + [ 0, '' ];
		$wants[ $id ][] = $who;
	}
	$rows = [];
	foreach ( $wants as $id => $list ) {
		$product = wc_get_product( $id );
		if ( ! $product || 'trash' === $product->get_status() ) {
			continue;
		}
		$people += array_flip( $list );
		$rows[]  = [ 'id' => (int) $id, 'name' => html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5 ), 'image' => (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ), 'many' => count( $list ) ];
	}
	usort( $rows, static fn( $a, $b ) => $b['many'] <=> $a['many'] );
	return [ 'people' => count( $people ), 'rows' => array_slice( $rows, 0, 50 ) ];
}

/** The line about the link in the panel's note. */
function codela_trial_seen(): string {
	if ( '' === codela_trial_key() ) {
		return 'Mağazayı şimdilik yalnız sen görürsün';
	}
	$people = codela_trial_wants()['people'];
	return $people ? $people . ' kişi “Ben alırım” dedi' : 'Linki olanlar da görüyor';
}

function codela_trial_link_state(): array {
	$key = codela_trial_key();
	return [
		'left'  => max( 0, (int) ceil( ( (int) CODELA_TRIAL_STORE['ends'] - time() ) / DAY_IN_SECONDS ) ),
		'url'   => $key ? home_url( '/?gor=' . $key ) : '',
		'wants' => codela_trial_wants()['rows'],
		'note'  => codela_trial_note(),
	];
}

add_action( 'rest_api_init', static function (): void {
	register_rest_route( 'codela/v1', '/trial/want', [
		'methods'             => 'POST',
		'permission_callback' => static fn() => '' !== codela_trial_guest(),
		'args'                => [ 'product' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ],
		'callback'            => 'codela_trial_want',
	] );
	$owner = static fn() => CODELA_TRIAL_OWNER === get_current_user_id();
	register_rest_route( 'codela/v1', '/panel/link', [
		[ 'methods' => 'GET', 'permission_callback' => $owner, 'callback' => 'codela_trial_link_state' ],
		[
			'methods'             => 'POST',
			'permission_callback' => $owner,
			'args'                => [ 'open' => [ 'type' => 'boolean', 'required' => true ] ],
			'callback'            => static function ( WP_REST_Request $request ): array {
				if ( ! $request['open'] ) {
					delete_option( CODELA_TRIAL_LINK );
				} elseif ( '' === codela_trial_key() ) {
					update_option( CODELA_TRIAL_LINK, bin2hex( random_bytes( 12 ) ), true );
				}
				return codela_trial_link_state();
			},
		],
	] );
} );
