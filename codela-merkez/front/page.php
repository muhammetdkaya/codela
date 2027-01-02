<?php
/**
 * What stands between the theme's header and the end of the page while the opening is the front page (Front::draw()).
 * Its first screen is printed here, so it is there before any script; assets/front.js adds the rest.
 *
 * @var bool $soon Whether nothing can be opened yet: what is chosen is sent as a request.
 */

namespace Codela\Merkez;

defined( 'ABSPATH' ) || exit;

$codela_arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>';
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Static drawings.
?>
<main id="sf-content" class="cf-stage">
	<div class="cf-mark"><img class="cf-beam" src="<?php echo esc_url( Plugin::asset( 'front/isik.webp' ) ); ?>" alt="" width="720" height="420"><div class="cf-halo"></div><div class="cf-letter"><svg viewBox="170 170 680 680" aria-hidden="true"><defs><linearGradient id="cf-metal" x1="700" y1="300" x2="260" y2="640" gradientUnits="userSpaceOnUse"><stop stop-color="#f8f8fa"/><stop offset=".48" stop-color="#bfbfc6"/><stop offset="1" stop-color="#55555d"/></linearGradient></defs><path d="M705 359 A246 246 0 1 0 705 665" fill="none" stroke="url(#cf-metal)" stroke-width="102" stroke-linecap="round"/><circle cx="756" cy="512" r="58" fill="#f59e0b"/></svg></div></div>
	<section class="cf-scene cf-hello<?php echo isset( $_GET['giris'] ) || isset( $_GET['tasarim'] ) ? '' : ' is-on'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which screen comes first. ?>">
		<div class="cf-words"><h1 class="cf-in">Codela ile siteni kur</h1><p class="cf-in" style="--i:1"><?php echo $soon ? 'Tasarımını seç, birlikte kuralım.' : 'Tasarımını seç, ücretsiz başla.'; ?></p></div>
		<div class="cf-pick">
			<button type="button" class="cf-in" data-side="shops" style="--i:2"><span><b>E-ticaret</b><small>Ürün satmak için</small></span><?php echo $codela_arrow; ?></button>
			<button type="button" class="cf-in" data-side="firms" style="--i:3"><span><b>Kurumsal</b><small>Firmanı tanıtmak için</small></span><?php echo $codela_arrow; ?></button>
		</div>
	</section>
	<div class="cf-bar is-off"><button type="button" class="cf-back" aria-label="Geri"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button><p class="cf-title" aria-live="polite"></p></div>
</main>
