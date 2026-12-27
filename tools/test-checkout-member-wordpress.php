<?php
/**
 * tools/test-checkout-member-browser.cjs için klasik kasa sayfası, adresi olmayan bir üye ve kapıda ödeme hazırlar.
 *
 * wp eval-file tools/test-checkout-member-wordpress.php prepare <kullanıcı> <şifre>   (son satır: ürün numarası ve sayfa adı)
 * wp eval-file tools/test-checkout-member-wordpress.php restore <kullanıcı>
 */
use Codela\Core\ModuleRegistry;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
[ $what, $login ] = $args + [ '', '' ];
$keep    = 'codela_test_member_checkout';
$modules = [ 'checkout', 'checkout-pro', 'address', 'kvkk' ];
if ( 'prepare' === $what ) {
	$registry = ModuleRegistry::instance();
	$state    = [ 'page' => get_option( 'woocommerce_checkout_page_id' ), 'cod' => get_option( 'woocommerce_cod_settings' ), 'modules' => $registry->selected_slugs() ];
	foreach ( $modules as $slug ) {
		if ( ! $registry->activate( $slug ) && ! $registry->is_selected( $slug ) ) { WP_CLI::error( 'Modül açılamadı: ' . $slug ); }
	}
	$state['form'] = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Uye kasasi', 'post_content' => '[woocommerce_checkout]' ] );
	update_option( $keep, $state, false );
	update_option( 'woocommerce_checkout_page_id', $state['form'] );
	update_option( 'woocommerce_cod_settings', [ 'enabled' => 'yes', 'title' => 'Kapıda ödeme' ] );
	$user = wp_insert_user( [ 'user_login' => $login, 'user_pass' => $args[2] ?? wp_generate_password(), 'user_email' => $login . '@example.test', 'role' => 'customer' ] );
	if ( is_wp_error( $user ) ) { WP_CLI::error( $user->get_error_message() ); }
	$product = wc_get_products( [ 'limit' => 1, 'status' => 'publish', 'type' => 'simple', 'stock_status' => 'instock' ] )[0] ?? null;
	if ( ! $product ) { WP_CLI::error( 'Satılabilir ürün yok.' ); }
	WP_CLI::line( $product->get_id() . ' ' . get_post_field( 'post_name', $state['form'] ) );
} elseif ( 'restore' === $what ) {
	$state = (array) get_option( $keep );
	foreach ( wc_get_orders( [ 'customer' => $login . '@example.test', 'limit' => -1 ] ) as $order ) { $order->update_status( 'cancelled' ); $order->delete( true ); }
	wp_delete_post( (int) $state['form'], true );
	update_option( 'woocommerce_checkout_page_id', $state['page'] );
	false === $state['cod'] ? delete_option( 'woocommerce_cod_settings' ) : update_option( 'woocommerce_cod_settings', $state['cod'] );
	ModuleRegistry::instance()->set_active( $state['modules'] );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$user = get_user_by( 'login', $login );
	if ( $user ) { wp_delete_user( $user->ID ); }
	delete_option( $keep );
	WP_CLI::success( 'Üye kasası temizlendi.' );
} else {
	WP_CLI::error( 'prepare veya restore yazın.' );
}
