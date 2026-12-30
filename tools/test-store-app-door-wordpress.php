<?php
/** P1-93. Exercise menu visibility without deleting registered screens. */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppDoor;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-door.php';
$check = static function ( $ok, $message ) { if ( ! $ok ) { WP_CLI::error( $message ); } };
$settings = (array) get_option( 'codela_settings' );
$before = get_option( 'codela_active_modules' );
global $menu, $submenu, $admin_page_hooks, $_registered_pages, $_parent_pages;
$initial = [ [ 'Mağazam', StorePanel::CAP, StorePanel::PAGE ], [ 'Codela', 'manage_options', 'codela-commerce-toolkit' ], [ 'Ürünler', 'edit_products', 'edit.php?post_type=product' ] ];
foreach ( [ [ 'tr_TR', false ], [ 'en_US', true ], [ 'tr_TR', true ] ] as [ $language, $on ] ) {
	$locale = static fn() => $language;
	$option = static fn() => [ StoreApp::SETTING => (int) $on ] + $settings;
	add_filter( 'locale', $locale );
	add_filter( 'pre_option_codela_settings', $option );
	foreach ( [ get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0], get_user_by( 'login', $args[0] ) ] as $person ) {
		wp_set_current_user( $person->ID );
		$menu = $initial;
		$submenu = [];
		StoreAppDoor::menu();
		ksort( $menu, SORT_NATURAL );
		$links = StoreAppDoor::links( [] );
		$active = 'tr_TR' === $language && $on;
		$check( StoreApp::active() === $active, 'Dil veya panel anahtarı dikkate alınmadı.' );
		$check( $active ? [ StoreApp::url(), 'edit.php?post_type=product' ] === array_column( $menu, 2 ) : $initial === $menu, 'Menü yanlış: ' . wp_json_encode( $menu ) );
		$check( (bool) $links === ( $active && current_user_can( 'manage_options' ) ), 'Yedek sayfa erişimi hatalı.' );
	}
	remove_filter( 'locale', $locale );
	remove_filter( 'pre_option_codela_settings', $option );
}
$check( get_option( 'codela_active_modules' ) === $before && get_option( 'codela_settings' ) === $settings, 'Menü ayarları değiştirdi.' );
WP_CLI::success( 'Türkçe, İngilizce, kapalı panel ve iki rol için WordPress menüleri doğru.' );
