<?php
/**
 * The question on the store's own site: may it be in the owner's Codela account?
 *
 * Printed by StoreAppAccount::page(). A document of its own, like shell.php, and it works without a script.
 *
 * @var array $codela_ask { site, host, token, nonce, door, kind, back, wrong, other }
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$codela_wrong = [
	'link'     => [ 'Bu link eksik', 'Codela hesabından yeniden başla.' ],
	'who'      => [ 'Onayı sitenin yöneticisi verir', 'Yönetici hesabınla girip yeniden dene.' ],
	'shop'     => [ 'WooCommerce yok', 'Eklentiler sayfasından ekleyip yeniden dene.' ],
	'shop_off' => [ 'WooCommerce kapalı', 'Eklentiler sayfasından açıp yeniden dene.' ],
	'shop_old' => [ 'WooCommerce eski', 'Güncelleyip yeniden dene.' ],
	'links'    => [ 'Kalıcı bağlantılar kapalı', 'Ayarlar › Kalıcı bağlantılar sayfasında “Yazı adı”nı seçip yeniden dene.' ],
	'page'     => [ 'Sitende “panel” adresinde bir sayfa var', 'O sayfanın adresini değiştirip yeniden dene.' ],
][ $codela_ask['wrong'] ] ?? null;
$codela_line  = static function ( string $path, string $head, string $text ): void {
	echo '<div class="row stack"><span class="icon" style="--i:21px" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $path ) . '"/></svg></span><span class="grow">' . esc_html( $head ) . '<br><small>' . esc_html( $text ) . '</small></span></div>';
};
?><!doctype html>
<html lang="tr" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?php echo esc_html( $codela_ask['site'] ); ?></title>
<?php
wp_print_inline_script_tag( "if(matchMedia('(prefers-color-scheme:dark)').matches)document.documentElement.dataset.theme='dark'" );
// phpcs:disable WordPress.WP.EnqueuedResources -- A document of its own without wp_head(), as in shell.php.
?>
<link rel="stylesheet" href="<?php echo esc_url( StoreApp::asset( 'app.css' ) ); ?>">
</head>
<body class="ask">
<main id="screen">
	<p class="over"><?php echo esc_html( $codela_ask['host'] ); ?></p>
	<?php if ( $codela_wrong ) : ?>
	<div class="title"><h1><?php echo esc_html( $codela_wrong[0] ); ?></h1><p><?php echo esc_html( $codela_wrong[1] ); ?></p></div>
	<div class="cta"><a class="primary" href="<?php echo esc_url( 'who' === $codela_ask['wrong'] ? $codela_ask['other'] : $codela_ask['back'] ); ?>"><?php echo esc_html( 'who' === $codela_ask['wrong'] ? 'Yönetici olarak gir' : 'Codela hesabına dön' ); ?></a></div>
	<?php else : ?>
	<div class="title"><h1><?php echo esc_html( $codela_ask['site'] ); ?> Codela hesabına eklensin mi?</h1></div>
	<div class="group">
		<?php
		$codela_line( 'M3 10v10q0 1 1 1h16q1 0 1-1V10M8 21v-6h5v6M4 3h16l2 5a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0L4 3Z', $codela_ask['kind'] ? 'Panelin açılır' : 'Mağaza panelin açılır', $codela_ask['host'] . '/panel' );
		$codela_line( 'M2 12a10 10 0 1 0 20 0 10 10 0 1 0-20 0M7.5 12.5l3 3 6-7', 'Codela hesabında yalnız adı ve adresi görünür', 'Siparişlerin ve müşterilerin sitende kalır' );
		?>
	</div>
	<p class="hint">Bunu Codela hesabında sen başlatmadıysan Vazgeç’e dokun.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $codela_ask['door'] ); ?>">
		<input type="hidden" name="token" value="<?php echo esc_attr( $codela_ask['token'] ); ?>">
		<?php wp_nonce_field( $codela_ask['nonce'] ); ?>
		<?php if ( $codela_ask['kind'] ) : ?>
		<h2 class="list-label" id="tur">Bu site ne yapıyor?</h2>
		<div class="group" role="radiogroup" aria-labelledby="tur">
			<label class="row option"><input type="radio" name="tur" value="hizmet" checked><span class="grow">Hizmet veriyor<br><small>Panelde teklif istekleri görünür</small></span><span class="pick"></span></label>
			<label class="row option"><input type="radio" name="tur" value="satis"><span class="grow">Ürün satıyor<br><small>Panelde siparişler ve ürünler görünür</small></span><span class="pick"></span></label>
		</div>
		<?php endif; ?>
		<div class="cta"><button class="primary" type="submit">Ekle</button></div>
		<a class="quiet" href="<?php echo esc_url( $codela_ask['back'] ); ?>">Vazgeç</a>
	</form>
	<?php endif; ?>
</main>
</body>
</html>
