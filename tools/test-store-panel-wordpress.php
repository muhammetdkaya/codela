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
	foreach ( [ [ '1.250,50 TL', '1250.50' ], [ '₺ 0,05', '0.05' ], [ '0', '0.00' ], [ '', '' ], [ '12.50', null ], [ '1.2.3', null ], [ '1,234', null ], [ '1TL2', null ], [ '1 2', null ], [ '-1', null ], [ '9999999999999999,99', null ] ] as [ $raw, $expected ] ) {
		$expect( StorePanel::parse_price( $raw ) === $expected, 'Fiyat ayrıştırma: ' . $raw );
	}
	$account = wc_get_page_permalink( 'myaccount' );
	$expect( StorePanel::home_url() === StorePanel::woocommerce_login_redirect( $account, $owner ), 'Hesap girişi paneli açmıyor.' );
	$expect( StorePanel::home_url() === StorePanel::woocommerce_login_redirect( add_query_arg( 'sf_quick_auth', 'probe', $account ), $owner ), 'Hızlı giriş paneli açmıyor.' );
	foreach ( [ wc_get_checkout_url(), admin_url( 'edit.php?post_type=product' ), wc_get_account_endpoint_url( 'orders' ) ] as $target ) {
		$expect( $target === StorePanel::woocommerce_login_redirect( $target, $owner ), 'WooCommerce giriş hedefi değişti.' );
		$expect( $target === StorePanel::login_redirect( $target, $target, $owner ), 'WordPress giriş hedefi değişti.' );
	}
	// P1-96: every role through the real filters, theme included, with the panel off and on.
	$settings = get_option( 'codela_settings', null );
	$made     = [];
	$plain    = static fn( $url ) => remove_query_arg( 'sf_quick_auth', (string) $url );
	$login    = static fn( $user, $from ) => $plain( apply_filters( 'woocommerce_login_redirect', $from, $user ) );
	$native   = static fn( $user ) => $plain( apply_filters( 'login_redirect', admin_url(), '', $user ) );
	$person   = static function ( string $role ) use ( &$made ) {
		$id = wp_insert_user( [ 'user_login' => 'p196-' . $role . '-' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password( 20 ), 'user_email' => $role . wp_generate_password( 6, false ) . '@example.test', 'role' => $role ] );
		return get_userdata( $made[] = $id );
	};
	$denied = $person( StorePanel::ROLE );
	update_user_option( $denied->ID, 'codela_panel_access', [ 'panel' => false, 'technical' => false ] );
	$staff = [ $person( 'shop_manager' ) ];
	$buyer = array_map( $person, [ 'customer', 'subscriber', 'editor', 'author' ] );
	// codela.dev has Merkez: the team starts there. Every other site has only the panel.
	$merkez = class_exists( 'Codela\\Merkez\\Plugin' );
	$cleanup = static function () use ( &$made, $settings ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		array_map( 'wp_delete_user', $made );
		$made = [];
		null === $settings ? delete_option( 'codela_settings' ) : update_option( 'codela_settings', $settings );
	};
	register_shutdown_function( $cleanup );
	foreach ( [ 0, 1 ] as $on ) {
		update_option( 'codela_settings', [ Codela\Includes\StoreApp::SETTING => $on ] + (array) $settings );
		$open = Codela\Includes\StoreApp::active();
		$home = $open ? Codela\Includes\StoreApp::url() : StorePanel::url();
		$at   = $open ? ' (panel açık)' : ' (panel kapalı)';
		$expect( $home === $login( $owner, $account ) && $home === $native( $owner ), 'Mağaza sahibi panele gitmiyor.' . $at );
		$first = $merkez ? Codela\Merkez\Plugin::url() : ( $open ? $home : $account );
		$expect( $first === $login( $admins[0], $account ), 'Yönetici yanlış yere gitti.' . $at );
		$expect( ( $open ? $home : $account ) === $plain( StorePanel::woocommerce_login_redirect( $account, $admins[0] ) ), 'Merkez olmayan sitede yönetici yanlış yere gitti.' . $at );
		$expect( StorePanel::home_url() !== $native( $admins[0] ), 'wp-login.php yöneticiyi panele götürdü.' . $at );
		$expect( admin_url() === StorePanel::woocommerce_login_redirect( admin_url(), $admins[0] ), 'Yönetici istediği wp-admin yerine panele gitti.' . $at );
		$expect( ( $open ? $account : $home ) === $login( $denied, $account ) && ( $open ? $account : $home ) === $native( $denied ), 'Panel izni kapalı kişi yanlış yere gitti.' . $at );
		foreach ( $staff as $user ) { $expect( ( $open ? $home : $account ) === $login( $user, $account ), 'Mağaza yöneticisi yanlış yere gitti: ' . $user->roles[0] . $at ); }
		foreach ( $buyer as $user ) { $expect( $account === $login( $user, $account ), 'Hesabım açılmıyor: ' . $user->roles[0] . $at ); }
		foreach ( array_merge( [ $owner, $admins[0], $denied ], $staff, $buyer ) as $user ) {
			foreach ( [ wc_get_checkout_url(), wc_get_endpoint_url( 'order-pay', '12', wc_get_checkout_url() ) ] as $paying ) {
				$expect( $paying === $login( $user, $paying ), 'Ödemeden giriş yapan ödemeye dönmüyor: ' . $user->roles[0] . $at );
			}
			$expect( ! str_contains( $login( $user, 'https://example.com/' . trim( (string) wp_parse_url( wc_get_checkout_url(), PHP_URL_PATH ), '/' ) . '/' ), 'example.com' ), 'Başka siteye yönlendirdi.' );
		}
		// The theme's passkey sign-in: an answer with an address.
		wp_set_current_user( $admins[0]->ID );
		$answer = StorePanel::passkey_redirect( new WP_REST_Response( [ 'ok' => true, 'account_url' => $account ] ), [], new WP_REST_Request( 'POST', '/codela-storefront/v1/passkey/assert' ) );
		$expect( $first === $plain( $answer->get_data()['account_url'] ), 'Parmak iziyle giren yönetici panele gitmiyor.' . $at );
		wp_set_current_user( 0 );
	}
	$cleanup();
	// Give a real owner the product permissions but temporarily mask panel access.
	$previous = get_current_user_id();
	$method = $_SERVER['REQUEST_METHOD'] ?? null;
	$request = $_REQUEST;
	wp_set_current_user( $owner->ID );
	$mask = static function ( $caps ) { unset( $caps[ StorePanel::CAP ] ); return $caps; };
	$die = static function () {
		return static function ( $message, $title, $args ) { throw new RuntimeException( 'panel-denied', (int) ( $args['response'] ?? 0 ) ); };
	};
	add_filter( 'user_has_cap', $mask, PHP_INT_MAX );
	add_filter( 'wp_die_handler', $die, PHP_INT_MAX );
	try {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		foreach ( [ 'product' => 'edit_products', 'remove_demo' => 'delete_products' ] as $action => $cap ) {
			$expect( current_user_can( $cap ) && ! current_user_can( StorePanel::CAP ), 'Yetki testi önkoşulu sağlanamadı.' );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'codela_store_' . $action );
			$denied = false;
			try {
				$verify = new ReflectionMethod( StorePanel::class, 'verify' );
				if ( PHP_VERSION_ID < 80100 ) { $verify->setAccessible( true ); }
				$verify->invoke( null, $action, $cap );
			} catch ( RuntimeException $error ) {
				$denied = 'panel-denied' === $error->getMessage() && 403 === $error->getCode();
			}
			$expect( $denied, 'Panel yetkisi olmadan işlem kabul edildi: ' . $action );
		}
	} finally {
		remove_filter( 'user_has_cap', $mask, PHP_INT_MAX );
		remove_filter( 'wp_die_handler', $die, PHP_INT_MAX );
		wp_set_current_user( $previous );
		$_REQUEST = $request;
		$_SERVER['REQUEST_METHOD'] = $method;
	}
	WP_CLI::success( 'Rol yetkileri doğru; yönetici etkilenmedi.' );
	return;
}

if ( 'prepare' === $mode ) {
	$products = wc_get_products( [ 'limit' => 2, 'status' => 'publish', 'orderby' => 'ID', 'order' => 'ASC', 'type' => 'simple' ] );
	$expect( count( $products ) >= 2, 'Şablon ürünleri yok.' );
	$probe_id = $products[0]->get_id();
	$original_key = get_post_meta( $probe_id, '_codela_demo_key', true );
	try {
		update_post_meta( $probe_id, '_codela_demo_key', 'old:' . $original_key );
		$expect( in_array( $probe_id, StorePanel::demo_products()['kept'], true ), 'Başka sürümün ürünü korunmadı.' );
	} finally {
		update_post_meta( $probe_id, '_codela_demo_key', $original_key );
	}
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
	get_role( StorePanel::ROLE )->add_cap( 'edit_users' );
	StorePanel::maybe_sync_role();
	$expect( ! get_role( StorePanel::ROLE )->has_cap( 'edit_users' ), 'Rol sapması onarılmadı.' );
	// Exercise the real uninstall callback without enabling the destructive cleanup.
	add_filter( 'pre_option_codela_settings', '__return_empty_array', PHP_INT_MAX );
	try { codela_uninstall_cleanup(); }
	finally { remove_filter( 'pre_option_codela_settings', '__return_empty_array', PHP_INT_MAX ); }
	$expect( false === get_option( StorePanel::ROLE_OPTION ), 'Rol özeti silinmedi.' );
	$expect( null === get_role( StorePanel::ROLE ), 'Rol silinmedi.' );
	StorePanel::maybe_sync_role();
	$expect( get_role( StorePanel::ROLE ) instanceof WP_Role, 'Rol yeniden kurulmadı.' );
	WP_CLI::success( 'Rol kaldırılıp yeniden kuruldu.' );
	return;
}

WP_CLI::error( 'Bilinmeyen mod.' );
