<?php
/**
 * Codela Merkez was a module until P1-62; it is a plugin now (codela-merkez/).
 *
 * On codela.dev the plugin's code travels inside Codela's own release
 * (companions/codela-merkez/), because the deployment can write nowhere else.
 * WordPress sees it through one small file in plugins/codela-merkez/, which this
 * module writes and turns on once; then it turns itself off. Until that works,
 * the module keeps Merkez running. It can be deleted once codela.dev has moved.
 */

namespace Codela\Modules\Merkez;

use Codela\Core\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

final class Module extends \Codela\Core\ModuleBase {

	private const PLUGIN = 'codela-merkez/codela-merkez.php';
	private const PART   = 'companions/codela-merkez/codela-merkez.php';
	private const WAIT   = 'codela_merkez_move';

	protected $slug = 'merkez';

	public function init() {
		$code = CODELA_PLUGIN_DIR . self::PART;
		if ( ! is_file( $code ) ) {
			return;
		}
		$moved = defined( 'Codela\Merkez\FILE' );
		require_once $code;
		add_action( 'wp_loaded', static function () use ( $moved, $code ): void {
			if ( $moved ) {
				ModuleRegistry::instance()->deactivate( 'merkez' );
			} elseif ( ! get_transient( self::WAIT ) ) {
				set_transient( self::WAIT, 1, 10 * MINUTE_IN_SECONDS );
				self::move( $code );
			}
		} );
	}

	/** The header WordPress lists, and one line to the code beside Codela's own. */
	public static function entry( string $code ): string {
		preg_match( '~/\*\*.*?\*/~s', (string) file_get_contents( $code ), $header ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this release.
		return "<?php\n" . ( $header[0] ?? '' ) . "\n\ndefined( 'ABSPATH' ) || exit;\n\n// codela.dev: the code comes with Codela's own release, so both are always of one build.\nif ( defined( 'CODELA_PLUGIN_DIR' ) && is_file( CODELA_PLUGIN_DIR . '" . self::PART . "' ) ) {\n\trequire_once CODELA_PLUGIN_DIR . '" . self::PART . "';\n}\n";
	}

	private static function move( string $code ): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$file = WP_PLUGIN_DIR . '/' . self::PLUGIN;
		// phpcs:disable WordPress.WP.AlternativeFunctions -- One small file, written aside and renamed; it runs without anybody at the screen.
		if ( ! is_file( $file ) ) {
			$draft = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
			if ( ! wp_mkdir_p( dirname( $file ) ) || ! file_put_contents( $draft, self::entry( $code ), LOCK_EX ) || ! rename( $draft, $file ) ) {
				codela_log( 'merkez', 'move_failed', null, [ 'what' => 'Codela Merkez eklenti klasörüne yazılamadı, modül olarak çalışıyor' ] );
				return;
			}
		}
		// phpcs:enable
		wp_cache_delete( 'plugins', 'plugins' );
		$done = activate_plugin( self::PLUGIN );
		if ( is_wp_error( $done ) ) {
			codela_log( 'merkez', 'move_failed', null, [ 'what' => 'Codela Merkez eklentisi açılamadı, modül olarak çalışıyor', 'error' => $done->get_error_message() ] );
			return;
		}
		ModuleRegistry::instance()->deactivate( 'merkez' );
	}
}
