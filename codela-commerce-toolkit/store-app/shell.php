<?php
/**
 * The store app's one document. The header, the menus and the ground are printed
 * here, so the first paint already looks like the app; app.js fills the page.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$codela_boot  = StoreApp::boot_data();
$codela_name  = $codela_boot['store'] ?: __( 'My store', 'codela-commerce-toolkit' );
$codela_first = mb_strtoupper( mb_substr( $codela_name, 0, 1 ) );
$codela_icon  = static function ( string $path ): string {
	return '<span class="icon" style="--i:22px" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $path ) . '"/></svg></span>';
};
$codela_paths = [
	'home'     => 'M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
	'bag'      => 'M4 7.5h16l1 12q0 2-2 2H5q-2 0-2-2zM8 10V6a4 4 0 018 0v4',
	'box'      => 'M3 7 12 2l9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5',
	'inbox'    => 'M2 13 5 5q.5-1 1.5-1h11q1 0 1.5 1l3 8v6q0 2-2 2H4q-2 0-2-2zM2 13h5.5l1.5 3h6l1.5-3H22',
	'people'   => 'M2 20v-1a7 5 0 0 1 14 0v1M5 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0M17 4a4 4 0 0 1 0 7m1 4q4 1 4 5',
	'tag'      => 'M3 3h9l9 9a1.3 1.3 0 0 1 0 2l-7 7a1.3 1.3 0 0 1-2 0l-9-9ZM7 7a1.2 1.2 0 1 0 2.4 0 1.2 1.2 0 1 0-2.4 0',
	'monitor'  => 'M4 3h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V5q0-2 2-2M8 21h8m-4-4v4',
	'brush'    => 'm9 12 8.6-9a2.2 2.2 0 0 1 3.2 3L12 15M9 12c-7-1-3 6-7 8 6 2 11-1 10-5z',
	'settings' => 'M4 5h4m4 0h8M4 12h9m4 0h3M4 19h2m4 0h10M8 5a2 2 0 1 0 4 0 2 2 0 1 0-4 0m5 7a2 2 0 1 0 4 0 2 2 0 1 0-4 0m-7 7a2 2 0 1 0 4 0 2 2 0 1 0-4 0',
];
$codela_tabs  = [ '' => [ 'Panel', 'home' ], 'siparisler' => [ 'Siparişler', 'bag' ], 'urunler' => [ 'Ürünler', 'box' ] ];
?><!doctype html>
<html lang="tr" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="theme-color" content="#f8f8f8">
<meta name="format-detection" content="telephone=no">
<title><?php echo esc_html( $codela_name ); ?></title>
<?php
// The saved look is applied before the first paint; a dark phone never flashes white.
wp_print_inline_script_tag( "try{var t=localStorage.getItem('codela.panel.theme')||'system';if(t==='dark'||t==='system'&&matchMedia('(prefers-color-scheme:dark)').matches)document.documentElement.dataset.theme='dark'}catch(e){}" );
wp_print_inline_script_tag( (string) wp_json_encode( [ 'imports' => StoreApp::modules() ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ), [ 'type' => 'importmap' ] );
// phpcs:disable WordPress.WP.EnqueuedResources -- A document of its own without wp_head(): the theme and other plugins stay out of the owner's panel.
?>
<link rel="preload" href="<?php echo esc_url( CODELA_PLUGIN_URL . 'store-app/assets/fonts/inter-latin-wght-normal.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo esc_url( StoreApp::asset( 'app.css' ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( StoreApp::asset( 'shell.css' ) ); ?>">
<?php foreach ( StoreApp::modules() as $codela_module ) : ?>
<link rel="modulepreload" href="<?php echo esc_url( $codela_module ); ?>">
<?php endforeach; ?>
</head>
<body class="sf-shell">
<nav id="drawer" aria-label="Mağaza menüsü">
	<div class="menu-head"><i aria-hidden="true"><?php echo esc_html( $codela_first ); ?></i><span><b><?php echo esc_html( $codela_name ); ?></b><small><?php echo esc_html( $codela_boot['user'] ); ?></small></span></div>
	<div class="wide">
		<?php foreach ( $codela_tabs as $codela_path => [ $codela_label, $codela_glyph ] ) : ?>
		<a class="menu-line" href="<?php echo esc_url( StoreApp::url( $codela_path ) ); ?>" data-to="<?php echo esc_attr( $codela_path ); ?>"><?php echo $codela_icon( $codela_paths[ $codela_glyph ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $codela_label ); ?></span><?php echo 'siparisler' === $codela_path ? '<span class="count" data-ready hidden></span>' : ''; ?></a>
		<?php endforeach; ?>
		<hr>
	</div>
	<?php foreach ( [ 'mesajlar' => [ 'Mesajlar', 'inbox', ! $codela_boot['support'] ], 'musteriler' => [ 'Müşteriler', 'people', ! $codela_boot['sold'] ], 'raporlar' => [ 'Raporlar', 'monitor', ! $codela_boot['sold'] ], 'kampanyalar' => [ 'Kampanyalar', 'tag', ! $codela_boot['selling'] ], 'vitrin' => [ 'Vitrin', 'brush', false ], 'ayarlar' => [ 'Ayarlar', 'settings', false ] ] as $codela_path => [ $codela_label, $codela_glyph, $codela_hidden ] ) : ?>
	<a class="menu-line" href="<?php echo esc_url( StoreApp::url( $codela_path ) ); ?>" data-to="<?php echo esc_attr( $codela_path ); ?>"<?php echo $codela_hidden ? ' hidden' : ''; ?>><?php echo $codela_icon( $codela_paths[ $codela_glyph ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $codela_label ); ?></span><?php echo 'mesajlar' === $codela_path ? '<span class="count" data-waiting hidden></span>' : ''; ?></a>
	<?php endforeach; ?>
</nav>
<div id="page">
	<header class="sf-header"><span></span></header>
	<main id="screen"><noscript><p>Panel için tarayıcında JavaScript açık olmalı.</p></noscript></main>
	<nav class="sf-mobile-dock" aria-label="Alt menü">
		<div class="sf-dock-surface">
			<?php foreach ( $codela_tabs as $codela_path => [ $codela_label, $codela_glyph ] ) : ?>
			<a class="sf-dock-item" href="<?php echo esc_url( StoreApp::url( $codela_path ) ); ?>" data-dock-view="<?php echo esc_attr( $codela_path ); ?>" data-to="<?php echo esc_attr( $codela_path ); ?>" draggable="false"><span class="sf-ui-icon-badged"><?php echo $codela_icon( $codela_paths[ $codela_glyph ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo 'siparisler' === $codela_path ? '<span class="sf-badge" data-ready hidden></span>' : ''; ?></span><span><?php echo esc_html( $codela_label ); ?></span></a>
			<?php endforeach; ?>
		</div>
		<button type="button" class="sf-dock-handle" tabindex="-1" aria-hidden="true" aria-label="Menüyü göster"></button>
	</nav>
	<button type="button" id="dim" data-act="menu" aria-label="Menüyü kapat"></button>
</div>
<div id="toast" role="status" aria-live="polite"></div>
<?php
wp_print_inline_script_tag( (string) wp_json_encode( $codela_boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ), [ 'type' => 'application/json', 'id' => 'codela-panel-data' ] );
wp_print_script_tag( [ 'type' => 'module', 'src' => StoreApp::asset( 'app.js' ) ] );
// phpcs:enable
?>
</body>
</html>
