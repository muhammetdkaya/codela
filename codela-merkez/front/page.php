<?php
/**
 * The document of the opening. Its first screen is printed here, so it is there before any script;
 * assets/front.js adds the rest and moves between the screens.
 *
 * @var array $codela_front What the script works with (Front::data()).
 * @var bool  $codela_index Whether it is open to everyone, and so to search engines.
 * @var bool  $codela_soon  Whether nothing can be opened yet: the designs are shown, and the contact page.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreApp;

defined( 'ABSPATH' ) || exit;

$codela_title = 'Codela · E-ticaret ve kurumsal site';
$codela_text  = $codela_soon ? 'Markana uygun e-ticaret ve kurumsal site tasarımları. Beğendiğini seç, birlikte kuralım.' : 'Tasarımını seç, sitene adını ver. E-ticaret siteni 14 gün ücretsiz dene, kurumsal siten için teklif iste.';
$codela_arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>';
// phpcs:disable WordPress.WP.EnqueuedResources -- A document of its own without wp_head(): the theme and other plugins stay out of it.
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="<?php echo $codela_index ? 'index,follow,max-image-preview:large' : 'noindex,nofollow'; ?>">
<meta name="theme-color" content="#0b0a09">
<title><?php echo esc_html( $codela_title ); ?></title>
<meta name="description" content="<?php echo esc_attr( $codela_text ); ?>">
<link rel="canonical" href="<?php echo esc_url( home_url( '/' ) ); ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?php echo esc_attr( $codela_title ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $codela_text ); ?>">
<meta property="og:url" content="<?php echo esc_url( home_url( '/' ) ); ?>">
<?php wp_site_icon(); ?>
<link rel="preload" href="<?php echo esc_url( CODELA_PLUGIN_URL . 'store-app/assets/fonts/inter-latin-wght-normal.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<style>
@font-face{font-family:Inter;font-weight:100 900;font-display:swap;src:url(<?php echo esc_url( CODELA_PLUGIN_URL . 'store-app/assets/fonts/inter-latin-wght-normal.woff2' ); ?>) format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:Inter;font-weight:100 900;font-display:swap;src:url(<?php echo esc_url( CODELA_PLUGIN_URL . 'store-app/assets/fonts/inter-latin-ext-wght-normal.woff2' ); ?>) format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF}
</style>
<link rel="stylesheet" href="<?php echo esc_url( Plugin::asset( 'front.css' ) ); ?>">
<link rel="modulepreload" href="<?php echo esc_url( Plugin::asset( 'front.js' ) ); ?>">
</head>
<body>
<main id="stage">
	<div id="mark"><img class="beam" src="<?php echo esc_url( Plugin::asset( 'front/isik.webp' ) ); ?>" alt=""><div class="halo"></div><div class="letter"><svg viewBox="170 170 680 680" role="img" aria-label="Codela"><defs><linearGradient id="metal" x1="700" y1="300" x2="260" y2="640" gradientUnits="userSpaceOnUse"><stop stop-color="#f7f3eb"/><stop offset=".48" stop-color="#c6bfb3"/><stop offset="1" stop-color="#595249"/></linearGradient></defs><path d="M705 359 A246 246 0 1 0 705 665" fill="none" stroke="url(#metal)" stroke-width="102" stroke-linecap="round"/><circle cx="756" cy="512" r="58" fill="#f59e0b"/></svg></div></div>
	<div class="col">
		<section class="scene hello<?php echo isset( $_GET['giris'] ) && ! is_user_logged_in() ? '' : ' on'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which screen comes first. ?>">
			<div class="words"><h1 class="in">Codela ile siteni kur</h1><p class="in" style="--i:1"><?php echo $codela_soon ? 'Tasarımını seç, birlikte kuralım.' : 'Tasarımını seç, ücretsiz başla.'; ?></p></div>
			<div class="foot">
				<div class="pick">
					<button type="button" class="in" data-side="shops" style="--i:2"><span><b>E-ticaret</b><small>Ürün satmak için</small></span><?php echo $codela_arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static drawing. ?></button>
					<button type="button" class="in" data-side="firms" style="--i:3"><span><b>Kurumsal</b><small>Firmanı tanıtmak için</small></span><?php echo $codela_arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static drawing. ?></button>
				</div>
			</div>
		</section>
	</div>
	<button type="button" class="round off" id="back" aria-label="Geri"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
	<nav id="tools" aria-label="Codela">
		<?php if ( '' !== Front::phone() ) : ?><a class="round" href="<?php echo esc_url( 'tel:' . Front::phone() ); ?>" aria-label="Telefonla ara"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.500 3.500h3.200l1.800 4.600-2.300 1.700a12.500 12.500 0 0 0 6 6l1.700-2.300 4.600 1.800v3.200a2 2 0 0 1-2.200 2A17 17 0 0 1 3.500 5.700a2 2 0 0 1 2-2.200z"/></svg></a><?php endif; ?>
		<a class="round" id="me" href="<?php echo esc_url( Plugin::url() ); ?>" aria-label="<?php echo is_user_logged_in() ? 'Hesabım' : 'Giriş yap'; ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.500 20.500c.8-4 3.700-6 7.500-6s6.700 2 7.500 6"/></svg></a>
		<button type="button" class="round" id="more" aria-label="Menü" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h16M4 15h16"/></svg></button>
	</nav>
</main>
<dialog id="menu" aria-label="Menü">
	<button type="button" class="round" id="shut" aria-label="Menüyü kapat"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
	<nav><?php foreach ( Front::menu() as $codela_name => $codela_url ) : ?><a href="<?php echo esc_url( $codela_url ); ?>"><?php echo esc_html( $codela_name ); ?></a><?php endforeach; ?></nav>
</dialog>
<?php
wp_print_inline_script_tag( (string) wp_json_encode( $codela_front, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ), [ 'type' => 'application/json', 'id' => 'codela-front-data' ] );
wp_print_script_tag( [ 'type' => 'module', 'src' => Plugin::asset( 'front.js' ) ] );
// phpcs:enable
?>
</body>
</html>
