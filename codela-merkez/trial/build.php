<?php
/**
 * Builds the sample store that every trial store is copied from: <site>/deneme/build.php.
 * The door loads it only for the store that is being built, and only with its key.
 * One step a request; the answer names the next one, so any time limit is long enough.
 */

if ( ! defined( 'CODELA_TRIAL' ) || ! codela_trial_building() ) {
	exit;
}

/** WordPress would add a greeting post and a sample page; a store starts without them. */
if ( ! function_exists( 'wp_install_defaults' ) ) {
	function wp_install_defaults( $user_id ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- An empty installation of our own.
		$wpdb->insert( $wpdb->terms, [ 'term_id' => 1, 'name' => 'Genel', 'slug' => 'genel', 'term_group' => 0 ] );
		$wpdb->insert( $wpdb->term_taxonomy, [ 'term_taxonomy_id' => 1, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0 ] );
		// phpcs:enable
		update_option( 'default_category', 1 );
	}
}

/** The ready pictures come with Codela, so nothing is fetched from outside; Codela checks each one as if it had been. */
add_filter( 'pre_http_request', static function ( $answer, $request, $url ) {
	if ( ! defined( 'CODELA_PLUGIN_DIR' ) ) { return $answer; }
	$file = CODELA_PLUGIN_DIR . 'data/presets/pictures/' . basename( (string) $url );
	if ( false !== $answer || ! defined( 'CODELA_DEMO_IMAGES' ) || ! str_starts_with( (string) $url, CODELA_DEMO_IMAGES ) || empty( $request['filename'] ) || ! is_file( $file ) || ! copy( $file, $request['filename'] ) ) {
		return $answer;
	}
	return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => $request['filename'] ];
}, 10, 3 );

function codela_trial_build( string $step ): array {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	$plugins = [ 'codela-commerce-toolkit/codela-commerce-toolkit.php', 'woocommerce/woocommerce.php' ];
	if ( 'install' === $step ) {
		if ( ! is_blog_installed() ) {
			add_filter( 'pre_http_request', static fn() => new WP_Error( 'closed', 'closed' ) );
			wp_install( 'Örnek mağaza', 'codela', 'ornek@codela.dev', false, '', wp_generate_password( 40 ), 'tr_TR' );
		}
		update_option( 'active_plugins', $plugins );
		return [ 'next' => 'shop' ];
	}
	wp_set_current_user( CODELA_TRIAL_OWNER );
	if ( 'shop' === $step ) {
		WC_Install::install();
		do_action( 'activate_' . $plugins[0], false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own.
		require_once CODELA_PLUGIN_DIR . 'includes/store-setup.php';
		codela_setup_apply_defaults();
		codela_setup_activate_theme( true );
		Codela\Includes\StorePanel::maybe_sync_role();
		return [ 'next' => 'content', 'at' => 0, 'of' => count( codela_theme_demo_jobs() ) ];
	}
	if ( 'content' === $step ) {
		$until = time() + 12;
		do {
			$state = codela_theme_demo_step( true );
			if ( '' !== $state['error'] ) {
				throw new RuntimeException( $state['error'] );
			}
		} while ( ! $state['done'] && time() < $until );
		return [ 'next' => $state['done'] ? 'finish' : 'content', 'at' => $state['completed'], 'of' => $state['total'] ];
	}
	if ( 'finish' === $step ) {
		// What a shopper's road needs in Turkey is on from the first day; the rest waits in Modüller.
		foreach ( [ 'store-appearance', 'checkout', 'checkout-pro', 'address', 'kvkk', 'shipping', 'cargo-tracking' ] as $module ) {
			Codela\Core\ModuleRegistry::instance()->activate( $module );
		}
		// Storefront's three-step checkout stands on WooCommerce's own cart and checkout forms.
		foreach ( [ 'cart' => '[woocommerce_cart]', 'checkout' => '[woocommerce_checkout]' ] as $page => $form ) {
			wp_update_post( [ 'ID' => wc_get_page_id( $page ), 'post_content' => $form ] );
		}
		// WooCommerce names its pages before its translation is there on some servers.
		foreach ( [ 'shop' => 'Ürünler', 'cart' => 'Sepet', 'checkout' => 'Ödeme', 'myaccount' => 'Hesabım' ] as $page => $name ) {
			wp_update_post( [ 'ID' => wc_get_page_id( $page ), 'post_title' => $name ] );
		}
		$settings = (array) get_option( 'codela_settings', [] );
		update_option( 'codela_settings', [ Codela\Includes\StoreApp::SETTING => 1 ] + $settings );
		update_option( 'woocommerce_coming_soon', 'no' );
		update_option( 'woocommerce_onboarding_profile', [ 'skipped' => true ] );
		update_option( 'woocommerce_task_list_hidden', 'yes' );
		update_option( 'woocommerce_enable_myaccount_registration', 'no' );
		update_option( 'blogdescription', '' );
		update_option( 'cron', [ 'version' => 2 ] ); // Each copy plans its own days.
		flush_rewrite_rules( false );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- What was worked out here is not true of a copy.
		wp_cache_flush();
		update_option( 'codela_trial_built', time(), false );
		return [ 'next' => '' ];
	}
	throw new RuntimeException( 'Bilinmeyen adım.' );
}

header( 'Content-Type: application/json; charset=utf-8' );
ignore_user_abort( true );
set_time_limit( 120 );
try {
	$codela_trial_said = codela_trial_build( isset( $_GET['step'] ) && is_string( $_GET['step'] ) ? $_GET['step'] : '' ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- The door checked the key; the step is compared only.
} catch ( Throwable $codela_trial_error ) {
	http_response_code( 500 );
	$codela_trial_said = [ 'error' => $codela_trial_error->getMessage() ];
}
echo wp_json_encode( $codela_trial_said );
exit;
