<?php
/**
 * Plugin Name: Codela Nokta
 * Description: codela.dev’in açılışı ve müşterilerin Codela hesabı: mağazaları, hosting ve alan adı bilgileri, destek yazışması ve deneme mağazaları. Yalnız codela.dev içindir.
 * Version: 0.3.1
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Requires Plugins: codela-commerce-toolkit
 * Author: Codela
 * Author URI: https://codela.dev
 *
 * It draws on the page, the parts and the errors of the store app in the Codela
 * plugin (store-app/), so both look alike; everything else is here.
 * Design: docs/2.1/merkez.md.
 */

namespace Codela\Merkez;

defined( 'ABSPATH' ) || exit;

if ( defined( __NAMESPACE__ . '\FILE' ) ) {
	return;
}
const FILE    = __FILE__;
const VERSION = '0.3.1';

function start(): void {
	// A trial store shares the plugins of the site; Nokta belongs to the site only.
	if ( defined( 'CODELA_TRIAL' ) ) {
		return;
	}
	if ( ! class_exists( '\Codela\Includes\StoreApp' ) || ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html( 'Codela Nokta, Codela Commerce Toolkit ve WooCommerce açıkken çalışır.' ) . '</p></div>';
			}
		} );
		return;
	}
	require_once __DIR__ . '/class-plugin.php';
	Plugin::start();
}

did_action( 'plugins_loaded' ) ? start() : add_action( 'plugins_loaded', __NAMESPACE__ . '\start', 20 );
