<?php
/** A single menu link. WordPress keeps the original registered page hooks. */
namespace Codela\Includes;

use Codela\Core\ModuleRegistry;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class StoreAppDoor {
	private const PAGE = 'codela-yedek';
	private const ACTION = 'codela_pause_feature';

	public static function boot(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ], PHP_INT_MAX );
		add_action( 'admin_post_' . self::ACTION, [ self::class, 'pause' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( CODELA_PLUGIN_FILE ), [ self::class, 'links' ] );
	}

	private static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function links( array $links ): array {
		if ( StoreApp::active() && current_user_can( 'manage_options' ) ) {
			$links[] = '<a href="' . esc_url( self::url() ) . '">Yedek ekran</a>';
		}
		return $links;
	}

	public static function menu(): void {
		if ( ! StoreApp::active() ) { return; }
		if ( current_user_can( 'manage_options' ) ) {
			add_menu_page( 'Codela', 'Codela', 'manage_options', self::PAGE, [ self::class, 'render' ] );
			remove_menu_page( self::PAGE );
		}
		if ( ! StoreAppTeam::may_enter() ) { return; }
		global $menu;
		$targets = [ 'codela-commerce-toolkit', StorePanel::PAGE, StorePanel::PAGE_SETTINGS, StorePanel::PAGE_STOREFRONT ];
		$position = null;
		foreach ( $menu as $i => $item ) {
			if ( in_array( $item[2] ?? '', $targets, true ) ) {
				$position ??= $i;
				remove_menu_page( $item[2] );
			}
		}
		remove_submenu_page( 'edit.php?post_type=product', StorePanel::PAGE_PRODUCT );
		remove_submenu_page( 'tools.php', 'codela-setting-history' );
		remove_submenu_page( 'upload.php', 'codela-sf-media' );
		// An absolute URL is a normal link in wp-admin, without a redirect on old bookmarks.
		if ( null !== $position ) {
			$menu[ $position ] = [ 'Codela', 'read', StoreApp::url(), 'Codela', 'menu-top', 'menu-codela-panel', 'dashicons-store' ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}

	public static function pause(): void {
		if ( ! current_user_can( 'manage_options' ) || ! StoreApp::active() ) { wp_die( 'Yetkin yok.', '', [ 'response' => 403 ] ); }
		$slug = sanitize_key( wp_unslash( $_POST['feature'] ?? '' ) );
		check_admin_referer( self::ACTION . '_' . $slug );
		$registry = ModuleRegistry::instance();
		if ( ! $registry->get( $slug ) || ! $registry->is_selected( $slug ) || ! $registry->deactivate( $slug ) ) {
			wp_die( 'Özellik kapatılamadı.', '', [ 'response' => 409 ] );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Yetkin yok.', '', [ 'response' => 403 ] ); }
		$registry = ModuleRegistry::instance();
		?>
		<div class="wrap" id="codela-fallback">
			<h1>Codela</h1>
			<p><a class="button button-primary" href="<?php echo esc_url( StoreApp::url() ); ?>">Paneli aç</a></p>
			<details><summary>Hata kayıtları</summary>
				<?php
				$found = false;
				foreach ( codela_get_recent_system_logs( 100 ) as $log ) {
					$row = (array) $log;
					if ( 'danger' !== ( codela_decode_log_data( $row['data'] )['severity'] ?? '' ) ) { continue; }
					$found = true;
					echo '<p>' . esc_html( $row['created_at'] . ' · ' . $row['module'] . ' · ' . $row['event'] ) . '</p>';
				}
				if ( ! $found ) { echo '<p>Hata kaydı yok.</p>'; }
				?>
			</details>
			<details><summary>Özellikleri kapat</summary>
				<?php foreach ( $registry->selected_slugs() as $slug ) :
					$meta = $registry->get( $slug );
					if ( ! $meta ) { continue; }
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:12px 0">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
						<input type="hidden" name="feature" value="<?php echo esc_attr( $slug ); ?>">
						<?php wp_nonce_field( self::ACTION . '_' . $slug, '_wpnonce', false ); ?>
						<button class="button" type="submit">Kapat</button>
						<?php echo esc_html( codela_get_translated_module_name( $slug, $meta['name'] ?? $slug ) ); ?>
					</form>
				<?php endforeach; ?>
			</details>
			<details><summary>Eski ekranlar</summary>
				<?php foreach ( [ StorePanel::PAGE => 'Mağazam', 'codela-commerce-toolkit' => 'Brain', 'codela-commerce-toolkit&view=modules' => 'Özellikler', 'codela-commerce-toolkit&view=settings' => 'Ayarlar' ] as $page => $name ) : ?>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page ) ); ?>"><?php echo esc_html( $name ); ?></a></p>
				<?php endforeach; ?>
				<p><a href="<?php echo esc_url( admin_url( 'tools.php?page=codela-setting-history' ) ); ?>">Ayar geçmişi</a></p>
				<?php if ( function_exists( 'codela_sf_optimize_existing_image' ) ) : ?>
					<p><a href="<?php echo esc_url( admin_url( 'upload.php?page=codela-sf-media' ) ); ?>">Görsel iyileştirme</a></p>
				<?php endif; ?>
			</details>
		</div>
		<?php
	}
}
