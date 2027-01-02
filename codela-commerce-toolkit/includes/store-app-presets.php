<?php
/** A storefront selection uses the existing demo keys, installer lease and reversible activation. */
namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class StoreAppPresets {
	private const FILES = [
		'ev' => 'ev-terra-vazo', 'giyim' => 'giyim-keten-elbise',
		'kozmetik' => 'kozmetik-yuz-serumu', 'genel' => 'genel-hediye-kutusu',
	];
	private const IDS = [ 'ev-dekorasyon' => 'ev', 'giyim-aksesuar' => 'giyim', 'kozmetik-bakim' => 'kozmetik', 'genel-magaza' => 'genel' ];

	public static function register(): void {
		StoreAppApi::route( 'settings/presets', 'GET', 'choices', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'settings/presets', 'POST', 'change', StorePanel::CAP, [
			'slug' => [ 'type' => 'string', 'required' => true ],
			'sample' => [ 'type' => 'boolean', 'default' => false ],
		], self::class );
	}

	private static function agency(): bool {
		return ! defined( 'CODELA_TRIAL' ) && 'codela.dev' === wp_parse_url( home_url(), PHP_URL_HOST ) && current_user_can( 'manage_options' );
	}

	/** Templates another plugin of this site brings (site-templates.php); only for the site's administrator. */
	private static function more(): array {
		return current_user_can( 'manage_options' ) ? codela_site_templates() : [];
	}

	/** Their names, for the row that tells which template is used. */
	public static function names(): array {
		return array_map( static fn( $one ) => (string) $one['name'], self::more() );
	}

	public static function current(): string {
		$over = codela_site_template();
		if ( '' !== $over ) { return isset( self::more()[ $over ] ) ? $over : ''; }
		if ( codela_theme_preset_is_active( 'agency' ) ) { return self::agency() ? 'agency' : ''; }
		$state = get_option( 'codela_storefront_demo', [] );
		return codela_theme_preset_is_active( 'commerce' ) ? ( self::IDS[ $state['id'] ?? '' ] ?? '' ) : '';
	}

	public static function choices(): array {
		$choices = [];
		// A site that gives a service has no store to furnish.
		foreach ( StoreApp::service() ? [] : self::FILES as $key => $name ) {
			$choices[ $key ] = CODELA_PLUGIN_URL . 'data/presets/pictures/codela-' . $name . '.webp';
		}
		if ( self::agency() ) {
			$choices['agency'] = ( StoreAppSettings::cover()['image'] ?? '' ) ?: CODELA_PLUGIN_URL . 'admin/assets/images/starter-agency.svg';
		}
		$more = [];
		foreach ( self::more() as $key => $one ) {
			$choices[ $key ] = (string) $one['image'];
			$more[ $key ]    = array_intersect_key( $one, array_flip( [ 'name', 'text', 'note', 'preview' ] ) );
		}
		return [ 'current' => self::current(), 'choices' => $choices, 'more' => (object) $more ];
	}

	public static function change( $request ) {
		$slug = $request['slug'];
		if ( ! isset( self::choices()['choices'][ $slug ] ) ) { return StoreAppApi::fail( 'forbidden', 403 ); }
		if ( isset( self::more()[ $slug ] ) ) {
			codela_site_template_use( $slug );
			return self::choices();
		}
		if ( 'codela-storefront' !== get_template() ) { return StoreAppApi::fail( 'preset', 409 ); }
		require_once __DIR__ . '/theme-demo.php';
		try {
			if ( 'agency' === $slug ) {
				codela_theme_preset_activate( 'agency' );
			} else {
				$lease = codela_theme_demo_lock();
				try {
					self::install( $slug, (bool) $request['sample'] );
				} finally {
					codela_theme_demo_unlock( $lease );
				}
			}
			return self::choices();
		} catch ( \Throwable $error ) {
			do_action( 'codela_preset_install_error', $error );
			return StoreAppApi::fail( 'preset', 409 );
		}
	}

	public static function picture( $answer, $args, $url ) {
		if ( false !== $answer || ! str_starts_with( $url, CODELA_DEMO_IMAGES ) || empty( $args['filename'] ) ) { return $answer; }
		$file = CODELA_PLUGIN_DIR . 'data/presets/pictures/' . basename( $url );
		return is_file( $file ) && copy( $file, $args['filename'] )
			? [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => $args['filename'] ]
			: new \WP_Error( 'preset' );
	}

	private static function install( string $slug, bool $sample ): void {
		$old = get_option( CODELA_DEMO_STATE, [] );
		if ( $old && empty( $old['done'] ) ) { throw new \RuntimeException( 'Kurulum sürüyor.' ); }
		$previous = codela_theme_preset_is_active( 'agency' ) ? null : codela_preset_owned_pages( 'commerce' );
		$choose = static fn() => $slug;
		add_filter( 'codela_demo_choice', $choose );
		add_filter( 'pre_http_request', [ self::class, 'picture' ], 10, 3 );
		try {
			self::build( $slug, $sample, $previous, $old );
		} finally {
			remove_filter( 'pre_http_request', [ self::class, 'picture' ], 10 );
			remove_filter( 'codela_demo_choice', $choose );
		}
	}

	private static function build( string $slug, bool $sample, ?array $previous, array $old ): void {
		$demo = codela_theme_demo_manifest();
		if ( $slug !== ( self::IDS[ $demo['id'] ] ?? '' ) || codela_theme_demo_requirements() ) { throw new \RuntimeException( 'Şablon uyumsuz.' ); }
		codela_theme_demo_check_storage();
		$state = [
			'id' => $demo['id'], 'slug' => $slug, 'version' => $demo['version'], 'done' => true, 'configure' => true,
			'media' => [], 'category' => [], 'page' => [], 'product' => [], 'woo' => [], 'menu' => [],
			'cursor' => count( codela_theme_demo_jobs() ), 'error' => '', 'message' => 'Şablon değişti.',
			'previous' => $old['previous'] ?? [ 'show_on_front' => get_option( 'show_on_front' ), 'page_on_front' => get_option( 'page_on_front' ), 'menu' => get_theme_mod( 'nav_menu_locations', [] )['primary'] ?? 0 ],
		];
		foreach ( $demo['images'] as $item ) { $state['media'][ $item['key'] ] = codela_theme_demo_media( $item ); }
		foreach ( $demo['categories'] as $item ) { $state['category'][ $item['key'] ] = codela_theme_demo_category( $item, $state ); }
		foreach ( [ 'shop', 'cart', 'checkout', 'myaccount' ] as $key ) { $state['woo'][ $key ] = codela_theme_demo_woo_page( $key ); }
		foreach ( $demo['products'] as $item ) {
			$id = codela_theme_demo_post( 'product', $item['key'], 'product' );
			// Never repair, remove or overwrite an existing product during selection.
			if ( ! $id && $sample ) { $id = codela_theme_demo_product( $item, $state ); }
			if ( $id && 'publish' === get_post_status( $id ) ) { $state['product'][ $item['key'] ] = $id; }
		}
		foreach ( [ 'home', 'about', 'contact' ] as $key ) {
			$id = codela_theme_demo_post( 'page', $key, 'page' );
			$state['page'][ $key ] = $id ?: codela_theme_demo_page( $key, $state );
		}
		$state['menu']['main'] = codela_theme_demo_menu( $state );
		codela_theme_demo_verify( $state );
		codela_preset_apply_install_locked( 'commerce', $state, $previous );
		update_option( CODELA_DEMO_STATE, $state, false );
	}
}
