<?php
/** Renders Codela's in-memory preview inside the real block-theme shell. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$context = $GLOBALS['codela_preset_preview_context'] ?? [ 'preset' => 'agency', 'page' => 'home' ];
$preset = $context['preset'];
$page = $context['page'];
$back = admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=theme' );
$names = [ 'agency' => 'Ajans', 'commerce' => 'E-Ticaret' ];
$labels = [ 'home' => 'Ana Sayfa', 'hizmetler' => 'Hizmetler', 'hakkimizda' => 'Hakkımızda', 'iletisim' => 'İletişim', 'about' => 'Hakkımızda', 'contact' => 'İletişim' ];
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?php echo esc_html( $names[ $preset ] . ' · ' . $labels[ $page ] . ' · Codela Önizleme' ); ?></title>
<?php wp_head(); ?>
<style>
.codela-preset-preview-bar{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:12px max(18px,calc((100vw - 1160px)/2));background:#15181d;color:#fff;position:relative;z-index:10001;font:500 13px/1.5 system-ui,sans-serif}
.codela-preset-preview-bar a{color:#fff;text-decoration:none;white-space:nowrap}
.codela-preset-preview-bar nav{display:flex;gap:14px;flex-wrap:wrap}
.codela-preset-preview-bar a[aria-current="page"]{text-decoration:underline;text-underline-offset:5px}
.codela-preset-preview-placeholder{padding:90px 24px;min-height:400px;text-align:center;margin:auto;max-width:800px}
.codela-preset-preview-placeholder p{margin:20px 0;line-height:1.8;color:#71717a}
</style>
</head>
<body <?php body_class( 'codela-preset-preview-page' ); ?>>
<?php wp_body_open(); ?>
<script>
document.addEventListener('submit', function(event) {
  event.preventDefault();
  event.stopImmediatePropagation();
}, true);
document.addEventListener('click', function(event) {
  const control=event.target.closest('a[href*="add-to-cart="],button[name="add-to-cart"]');
  if (control) { event.preventDefault(); event.stopImmediatePropagation(); }
}, true);
</script>
<div class="codela-preset-preview-bar" role="region" aria-label="Codela salt okunur önizleme">
  <strong>ÖNİZLEME · <?php echo esc_html( $names[ $preset ] ); ?> · Kayıt oluşturulmaz</strong>
  <nav aria-label="Önizleme sayfaları">
  <?php
  $pages = 'agency' === $preset
      ? [ 'home', 'hizmetler', 'hakkimizda', 'iletisim' ]
      : [ 'home', 'about', 'contact' ];
  foreach ( $pages as $p ) :
      $url = codela_preset_preview_url( $preset, $p );
  ?>
    <a href="<?php echo esc_url( $url ); ?>" <?php if ( $page === $p ) { echo 'aria-current="page"'; } ?>><?php echo esc_html( $labels[ $p ] ); ?></a>
  <?php endforeach; ?>
  </nav>
  <a href="<?php echo esc_url( $back ); ?>">Şablonlara dön ×</a>
</div>
<?php echo do_blocks( '<!-- wp:template-part {"slug":"header","area":"header"} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<main class="wp-block-group sf-content codela-preset-preview-content" id="sf-content">
<?php
echo codela_preset_preview_markup( $preset, $page ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
?>
</main>
<?php echo do_blocks( '<!-- wp:template-part {"slug":"footer","area":"footer"} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php wp_footer(); ?>
</body>
</html>
