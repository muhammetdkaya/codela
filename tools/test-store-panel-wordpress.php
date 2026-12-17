<?php
/**
 * P1-5b Mağazam acceptance on a real WordPress. Run with WP-CLI:
 *   wp eval-file tools/test-store-panel-wordpress.php roles <owner-login>
 *   wp eval-file tools/test-store-panel-wordpress.php prepare        # test order + one edited sample product
 *   wp eval-file tools/test-store-panel-wordpress.php product <name> <price>
 *   wp eval-file tools/test-store-panel-wordpress.php demo
 *   wp eval-file tools/test-store-panel-wordpress.php role-lifecycle
 */
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$mode   = $args[0] ?? '';
$expect = static function ( $condition, string $message ) { if ( ! $condition ) { WP_CLI::error( 'Mağazam kabulü: ' . $message ); } };

if ( 'roles' === $mode ) {
	$role = get_role( StorePanel::ROLE );
	$expect( $role instanceof WP_Role, 'Mağaza sahibi rolü yok.' );
	$caps = array_filter( $role->capabilities );
	ksort( $caps );
	$expect( $caps === StorePanel::owner_caps(), 'Rol yetkileri beklenen listeyle aynı değil.' );
	foreach ( array_merge( StorePanel::REMOVED_CAPS, StorePanel::FORBIDDEN_CAPS ) as $cap ) {
		$expect( empty( $caps[ $cap ] ), 'Rolde olmaması gereken yetki var: ' . $cap );
	}
	foreach ( [ 'manage_woocommerce', 'edit_products', 'publish_products', 'edit_shop_orders', 'edit_pages', 'upload_files', StorePanel::CAP ] as $cap ) {
		$expect( ! empty( $caps[ $cap ] ), 'Rolde gereken yetki yok: ' . $cap );
	}
	$admin = get_role( 'administrator' );
	$expect( empty( $admin->capabilities[ StorePanel::CAP ] ), 'Yönetici rolüne kalıcı yetki yazılmış.' );
	$admins = get_users( [ 'role' => 'administrator', 'number' => 1 ] );
	$expect( $admins && user_can( $admins[0], StorePanel::CAP ) && user_can( $admins[0], 'manage_options' ), 'Yönetici Mağazam yetkisini veya kendi yetkisini kaybetmiş.' );
	$owner = get_user_by( 'login', (string) ( $args[1] ?? '' ) );
	$expect( $owner instanceof WP_User, 'Mağaza sahibi hesabı bulunamadı.' );
	$expect( StorePanel::is_owner( $owner ), 'Hesap mağaza sahibi sayılmıyor.' );
	foreach ( [ 'manage_options', 'unfiltered_html', 'edit_users', 'install_plugins', 'activate_plugins', 'switch_themes', 'edit_theme_options', 'customize', 'create_users', 'promote_users', 'edit_files', 'import', 'export' ] as $cap ) {
		$expect( ! user_can( $owner, $cap ), 'Mağaza sahibi şu yetkiye sahip: ' . $cap );
	}
	$expect( ! user_can( $owner, 'edit_user', $admins[0]->ID ), 'Mağaza sahibi yöneticiyi düzenleyebiliyor.' );
	WP_CLI::success( 'Rol yetkileri doğru; yönetici etkilenmedi.' );
	return;
}

if ( 'prepare' === $mode ) {
	$products = wc_get_products( [ 'limit' => 2, 'status' => 'publish', 'orderby' => 'ID', 'order' => 'ASC', 'type' => 'simple' ] );
	$expect( count( $products ) >= 2, 'Şablon ürünleri yok.' );
	$order = wc_create_order( [ 'status' => 'processing' ] );
	$order->add_product( $products[0], 1 );
	$order->set_address( [ 'first_name' => 'Deneme', 'last_name' => 'Müşteri', 'email' => 'deneme@example.test', 'country' => 'TR', 'state' => 'TR34' ], 'billing' );
	$order->calculate_totals();
	$order->save();
	// A sample product the owner has edited later must survive "remove samples".
	$edited = $products[1];
	$edited->set_name( $edited->get_name() . ' (düzenlendi)' );
	$edited->save();
	WP_CLI::line( wp_json_encode( [ 'order' => $order->get_edit_order_url(), 'order_number' => $order->get_order_number(), 'kept' => $edited->get_id() ] ) );
	return;
}

if ( 'product' === $mode ) {
	$name  = (string) ( $args[1] ?? '' );
	$found = wc_get_products( [ 'name' => $name, 'limit' => 2, 'status' => 'publish' ] );
	$expect( 1 === count( $found ), 'Hızlı ürün ekle ile oluşturulan ürün bulunamadı veya kopyalandı.' );
	$expect( (float) $found[0]->get_regular_price() === (float) ( $args[2] ?? -1 ), 'Ürün fiyatı beklenen değil: ' . $found[0]->get_regular_price() );
	$expect( $found[0]->managing_stock() && 5 === $found[0]->get_stock_quantity(), 'Stok adedi kaydedilmedi.' );
	$expect( '' === (string) get_post_meta( $found[0]->get_id(), '_codela_demo_key', true ), 'Satıcı ürünü şablon işareti taşıyor.' );
	WP_CLI::success( 'Hızlı ürün WooCommerce kaydı olarak oluştu.' );
	return;
}

if ( 'demo' === $mode ) {
	$demo = StorePanel::demo_products();
	$expect( [] === $demo['removable'], 'Dokunulmamış şablon ürünü kaldı.' );
	$expect( 1 === count( $demo['kept'] ), 'Düzenlenen şablon ürünü korunmadı.' );
	$expect( 'publish' === get_post_status( $demo['kept'][0] ), 'Düzenlenen şablon ürünü yayında değil.' );
	$trashed = get_posts( [ 'post_type' => 'product', 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_codela_demo_key' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
	$expect( count( $trashed ) >= 1, 'Çöpte şablon ürünü yok.' );
	WP_CLI::success( count( $trashed ) . ' şablon ürünü çöpte, düzenlenen 1 ürün korundu.' );
	return;
}

if ( 'role-lifecycle' === $mode ) {
	StorePanel::remove_role();
	$expect( null === get_role( StorePanel::ROLE ), 'Rol silinmedi.' );
	StorePanel::maybe_sync_role();
	$expect( get_role( StorePanel::ROLE ) instanceof WP_Role, 'Rol yeniden kurulmadı.' );
	WP_CLI::success( 'Rol kaldırılıp yeniden kuruldu.' );
	return;
}

WP_CLI::error( 'Bilinmeyen mod.' );
