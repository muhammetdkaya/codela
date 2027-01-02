<?php
/**
 * The one document of a panel. The header, the menus and the ground are printed
 * here, so the first paint already looks like the app; its script fills the page.
 *
 * Printed by StoreApp::page() for the store app and for Codela Nokta.
 *
 * @var array $codela_app {
 *   boot: first data (store, user, base …), modules: name => address for the import map,
 *   entry: the script that starts it, styles: more style sheets, label: name of the side menu,
 *   install: whether it may be put on the home screen,
 *   ground: a colour for a page that opens on a dark scene of its own; the page is that colour from the first paint
 *           and the header and the menus wait. Whoever asked for it takes away style[data-ground] with the scene,
 *   places: when the same person has two panels on this site, both, at the top of the side menu of each:
 *           [ name, text, url, icon, whether this is it ]; it takes the place of the store's name,
 *   shade: the look of a panel nobody has chosen one for: system, light or dark,
 *   tabs and menu: path => [ label, icon, hidden, name of the number beside it ].
 * }
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$codela_boot  = $codela_app['boot'];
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
	'doc'      => 'M6 3h8l5 5v11q0 2-2 2H6q-2 0-2-2V5q0-2 2-2M13 3v6h6M8 13h7M8 17h5',
	'people'   => 'M2 20v-1a7 5 0 0 1 14 0v1M5 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0M17 4a4 4 0 0 1 0 7m1 4q4 1 4 5',
	'tag'      => 'M3 3h9l9 9a1.3 1.3 0 0 1 0 2l-7 7a1.3 1.3 0 0 1-2 0l-9-9ZM7 7a1.2 1.2 0 1 0 2.4 0 1.2 1.2 0 1 0-2.4 0',
	'logout'   => 'M10 3H5q-2 0-2 2v14q0 2 2 2h5M9 12h12m-5-5 5 5-5 5',
	'return'   => 'M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3',
	'chart'    => 'M5 20v-7M12 20V5M19 20v-10M3 20h18',
	'monitor'  => 'M4 3h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V5q0-2 2-2M8 21h8m-4-4v4',
	'brush'    => 'm9 12 8.6-9a2.2 2.2 0 0 1 3.2 3L12 15M9 12c-7-1-3 6-7 8 6 2 11-1 10-5z',
	'star'     => 'm12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z',
	'store'    => 'M3 10v10q0 1 1 1h16q1 0 1-1V10M8 21v-6h5v6M4 3h16l2 5a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0L4 3Z',
	'question' => 'M2 12a10 10 0 1 0 20 0 10 10 0 1 0-20 0M9 9a3 3 0 1 1 5 2c-1 1-2 1-2 3m0 3v.2',
	'settings' => 'M4 5h4m4 0h8M4 12h9m4 0h3M4 19h2m4 0h10M8 5a2 2 0 1 0 4 0 2 2 0 1 0-4 0m5 7a2 2 0 1 0 4 0 2 2 0 1 0-4 0m-7 7a2 2 0 1 0 4 0 2 2 0 1 0-4 0',
];
// A line of the side or the bottom menu; both are links, so they work before the script does.
$codela_link = static function ( string $path, array $item, string $class, bool $dock = false ) use ( $codela_boot, $codela_icon, $codela_paths ): string {
	[ $label, $glyph, $hidden, $count ] = $item + [ 2 => false, 3 => '' ];
	$url   = $codela_boot['base'] . ( '' === $path ? '' : $path . '/' );
	$icon  = $codela_icon( $codela_paths[ $glyph ] );
	$badge = $count ? '<span class="' . ( $dock ? 'sf-badge' : 'count' ) . '" data-' . esc_attr( $count ) . ' hidden></span>' : '';
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '" data-to="' . esc_attr( $path ) . '"' . ( $dock ? ' data-dock-view="' . esc_attr( $path ) . '" draggable="false"' : '' ) . ( $hidden ? ' hidden' : '' ) . '>'
		. ( $dock ? '<span class="sf-ui-icon-badged">' . $icon . $badge . '</span><span>' . esc_html( $label ) . '</span>' : $icon . '<span>' . esc_html( $label ) . '</span>' . $badge ) . '</a>';
};
?><!doctype html>
<html lang="tr" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="theme-color" content="<?php echo esc_attr( $codela_app['ground'] ?: '#f8f8f8' ); ?>">
<meta name="format-detection" content="telephone=no">
<title><?php echo esc_html( $codela_name ); ?></title>
<?php if ( $codela_app['install'] ) : ?>
<link rel="manifest" href="<?php echo esc_url( StoreApp::url( 'manifest' ) ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( StoreAppPhone::icon( 180 ) ); ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( $codela_name ); ?>">
<?php endif; ?>
<?php
// The saved look is applied before the first paint; a dark phone never flashes white.
wp_print_inline_script_tag( "try{var t=localStorage.getItem('codela.panel.theme')||" . wp_json_encode( $codela_app['shade'] ) . ";if(t==='dark'||t==='system'&&matchMedia('(prefers-color-scheme:dark)').matches)document.documentElement.dataset.theme='dark'}catch(e){}" );
wp_print_inline_script_tag( (string) wp_json_encode( [ 'imports' => $codela_app['modules'] ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ), [ 'type' => 'importmap' ] );
// phpcs:disable WordPress.WP.EnqueuedResources -- A document of its own without wp_head(): the theme and other plugins stay out of the owner's panel.
?>
<?php if ( '' !== $codela_app['ground'] ) : ?>
<style data-ground>@view-transition{navigation:auto}html,body,body #page{background:<?php echo esc_attr( $codela_app['ground'] ); ?>!important}body:not(:has(.open)) :is(.sf-header,#drawer,#screen,.sf-mobile-dock){visibility:hidden}</style>
<?php elseif ( $codela_app['places'] ) : ?>
<style>@media(prefers-reduced-motion:no-preference){@view-transition{navigation:auto}}::view-transition-group(*){animation-duration:.2s}</style>
<?php endif; ?>
<link rel="preload" href="<?php echo esc_url( CODELA_PLUGIN_URL . 'store-app/assets/fonts/inter-latin-wght-normal.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo esc_url( StoreApp::asset( 'app.css' ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( StoreApp::asset( 'shell.css' ) ); ?>">
<?php foreach ( $codela_app['styles'] as $codela_style ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( $codela_style ); ?>">
<?php endforeach; ?>
<?php foreach ( $codela_app['modules'] as $codela_module ) : ?>
<link rel="modulepreload" href="<?php echo esc_url( $codela_module ); ?>">
<?php endforeach; ?>
</head>
<body class="sf-shell">
<nav id="drawer"<?php if ( isset( $codela_boot['queues'] ) ) { echo ' data-store-menu'; } ?> aria-label="<?php echo esc_attr( $codela_app['label'] ); ?>">
	<?php if ( $codela_app['places'] ) : ?>
	<div class="places" role="group" aria-label="Panel seç">
		<?php foreach ( $codela_app['places'] as [ $codela_label, $codela_text, $codela_url, $codela_glyph, $codela_here ] ) : ?>
		<a href="<?php echo esc_url( $codela_url ); ?>"<?php echo $codela_here ? ' aria-current="true"' : ''; ?>><?php echo $codela_icon( $codela_paths[ $codela_glyph ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static path. ?><span><b><?php echo esc_html( $codela_label ); ?></b><small><?php echo esc_html( $codela_text ); ?></small></span></a>
		<?php endforeach; ?>
	</div>
	<?php else : ?>
	<div class="menu-head"><i aria-hidden="true"><?php echo esc_html( $codela_first ); ?></i><span><b><?php echo esc_html( $codela_name ); ?></b><small><?php echo esc_html( $codela_boot['user'] ); ?></small></span></div>
	<?php endif; ?>
	<?php if ( $codela_app['tabs'] ) : ?>
	<div class="wide">
		<?php foreach ( $codela_app['tabs'] as $codela_path => $codela_item ) { echo $codela_link( $codela_path, $codela_item, 'menu-line' ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where the link is built. ?>
		<?php echo $codela_app['menu'] ? '<hr>' : ''; ?>
	</div>
	<?php endif; ?>
	<?php foreach ( $codela_app['menu'] as $codela_path => $codela_item ) : ?>
		<?php if ( isset( $codela_boot['queues'] ) && in_array( $codela_path, [ 'kampanyalar', 'ayarlar' ], true ) ) { echo '<hr>'; } ?>
		<?php echo $codela_link( $codela_path, $codela_item, 'menu-line' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where the link is built. ?>
		<?php if ( 'mesajlar' === $codela_path && isset( $codela_boot['queues'] ) ) : ?><div class="isler"></div><?php endif; ?>
	<?php endforeach; ?>
	<?php if ( ! empty( $codela_boot['admin'] ) && isset( $codela_boot['queues'] ) ) : ?>
		<a href="<?php echo esc_url( $codela_boot['admin'] ); ?>" class="menu-line en-alt"><?php echo $codela_icon( $codela_paths['return'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static path. ?><span>WordPress’e dön</span></a>
	<?php endif; ?>
	<?php if ( ! empty( $codela_boot['logout'] ) ) : ?>
		<div class="way-out"><a href="<?php echo esc_url( $codela_boot['logout'] ); ?>" class="menu-line"><?php echo $codela_icon( $codela_paths['logout'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static path. ?><span>Çıkış yap</span></a></div>
	<?php endif; ?>
</nav>
<div id="page">
	<header class="sf-header"><span></span></header>
	<main id="screen"><noscript><p>Panel için tarayıcında JavaScript açık olmalı.</p></noscript></main>
	<?php if ( $codela_app['tabs'] ) : ?>
	<nav class="sf-mobile-dock" aria-label="Alt menü" style="--sf-dock-slots:<?php echo count( $codela_app['tabs'] ); ?>">
		<div class="sf-dock-surface">
			<?php foreach ( $codela_app['tabs'] as $codela_path => $codela_item ) { echo $codela_link( $codela_path, $codela_item, 'sf-dock-item', true ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where the link is built. ?>
		</div>
		<button type="button" class="sf-dock-handle" tabindex="-1" aria-hidden="true" aria-label="Menüyü göster"></button>
	</nav>
	<?php endif; ?>
	<button type="button" id="dim" data-act="menu" aria-label="Menüyü kapat"></button>
</div>
<div id="toast" role="status" aria-live="polite"></div>
<?php
wp_print_inline_script_tag( (string) wp_json_encode( $codela_boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ), [ 'type' => 'application/json', 'id' => 'codela-panel-data' ] );
wp_print_script_tag( [ 'type' => 'module', 'src' => $codela_app['entry'] ] );
// phpcs:enable
?>
</body>
</html>
