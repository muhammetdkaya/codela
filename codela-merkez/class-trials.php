<?php
/**
 * Trial stores: a member writes a name and has a working store a few seconds later.
 *
 * They live inside this site, at /deneme/<store>/. A store has its own tables
 * (cdt<record>_…), its own folder and its own keys; WordPress, WooCommerce, Codela and the
 * theme are the site's own files, so there is nothing to update twice. A sample store is
 * built once for each kind of shop, and every new store is a copy of one of them. The rules a store lives by are in
 * trial/rules.php, the way in is trial/door.php. Design: docs/2.1/merkez.md.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StorePanel;

defined( 'ABSPATH' ) || exit;

final class Trials {

	public const DIR     = 'deneme';
	public const DAYS    = 14;
	public const KEEP    = 30;
	/** What a new store is filled with: its sample's folder and tables. */
	private const SAMPLES = [
		'giyim'    => [ 'ornek-giyim', 'cdt0g_' ],
		'ev'       => [ 'ornek', 'cdt0_' ],
		'kozmetik' => [ 'ornek-kozmetik', 'cdt0k_' ],
		'genel'    => [ 'ornek-genel', 'cdt0d_' ],
	];
	public const KINDS   = [ 'giyim', 'ev', 'kozmetik', 'genel' ];
	/** Before the name of a design in the address where it is looked at; no member's store begins with it. */
	private const SHOW   = 'onizle-';
	private const OPTION = 'codela_merkez_trials';
	private const META   = '_cdl_shop_trial';
	private const DAILY  = 'codela_merkez_daily';
	/** Tables whose rows belong to the sample alone. */
	private const EMPTY  = [ 'woocommerce_sessions', 'actionscheduler_actions', 'actionscheduler_claims', 'actionscheduler_logs' ];

	public static function register(): void {
		add_action( 'init', [ self::class, 'refresh' ] );
		add_action( self::DAILY, [ self::class, 'daily' ] );
	}

	/* ------------------------------------------------------------ Settings */

	public static function settings(): array {
		$saved = get_option( self::OPTION, [] );
		$saved = is_array( $saved ) ? $saved : [];
		// The first sample was the only one, and its state stood alone.
		$samples = (array) ( $saved['samples'] ?? [ 'ev' => $saved['sample'] ?? '' ] );
		return [
			'who'     => 'members' === ( $saved['who'] ?? '' ) ? 'members' : 'team',
			'limit'   => max( 1, min( 200, (int) ( $saved['limit'] ?? 20 ) ) ),
			'samples' => array_map( static fn( $state ) => in_array( $state, [ 'building', 'ready' ], true ) ? $state : '', array_intersect_key( $samples, self::SAMPLES ) + array_fill_keys( array_keys( self::SAMPLES ), '' ) ),
			'files'   => (string) ( $saved['files'] ?? '' ),
		];
	}

	/** The kinds of shop this person may choose from: a member those that are ready, the team all of them. */
	public static function kinds(): array {
		$samples = self::settings()['samples'];
		return array_values( array_filter( self::KINDS, static fn( $kind ) => Plugin::team() || 'ready' === $samples[ $kind ] ) );
	}

	private static function mark( string $kind, string $state ): void {
		self::keep( [ 'samples' => [ $kind => $state ] + self::settings()['samples'] ] );
	}

	private static function keep( array $change ): void {
		update_option( self::OPTION, $change + self::settings(), true );
	}

	/** @return \WP_Error|true */
	public static function choose( \WP_REST_Request $request ) {
		$change = [];
		if ( 'members' === $request['who'] && ! Terms::ready() ) {
			return StoreAppApi::fail( 'texts', 409 );
		}
		if ( null !== $request['who'] ) {
			$change['who'] = (string) $request['who'];
		}
		if ( null !== $request['limit'] ) {
			$change['limit'] = (int) $request['limit'];
		}
		self::keep( $change );
		return true;
	}

	/** What the team sees about them. */
	public static function status(): array {
		return array_intersect_key( self::settings(), array_flip( [ 'who', 'limit', 'samples' ] ) ) + [ 'texts' => Terms::ready(), 'open' => count( self::shops() ), 'wrong' => self::wrong() ];
	}

	/** Members are let in once the team says so and the texts they agree to are there. */
	public static function for_members(): bool {
		return 'members' === self::settings()['who'] && Terms::ready();
	}

	/** May this person open one now? A customer has one store; the team opens as many as fit, and the first of them prepares the sample. */
	public static function may_open(): bool {
		return Plugin::team() || is_user_logged_in() && self::for_members() && self::kinds() && ! Shops::all();
	}

	/** May this person ask the team for a site: whoever may open one, and a member without a site while members cannot. */
	public static function may_ask(): bool {
		return self::may_open() || is_user_logged_in() && ! self::for_members() && ! Shops::all();
	}

	/** Every store that has a trial, as post ids. */
	private static function shops(): array {
		return get_posts( [ 'post_type' => Shops::TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => self::META ] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/* ------------------------------------------------------------ The folder at /deneme/ */

	private static function root( string $file = '' ): string {
		return ABSPATH . self::DIR . ( '' === $file ? '' : '/' . $file );
	}

	public static function url( string $slug, string $path = '' ): string {
		return site_url( '/' . self::DIR . '/' . $slug . '/' . ltrim( $path, '/' ) );
	}

	/** Why trial stores cannot live on this site; '' when they can. */
	private static function wrong(): string {
		if ( is_multisite() || untrailingslashit( home_url() ) !== untrailingslashit( site_url() ) || wp_parse_url( site_url( '/' ), PHP_URL_PATH ) !== '/' ) {
			return 'Site ana adreste çalışmıyor.';
		}
		if ( WP_CONTENT_DIR !== ABSPATH . 'wp-content' || WP_PLUGIN_DIR !== WP_CONTENT_DIR . '/plugins' ) {
			return 'WordPress klasörleri alışılmış yerinde değil.';
		}
		if ( ! wp_get_theme( 'codela-storefront' )->exists() || ! is_file( WP_PLUGIN_DIR . '/codela-commerce-toolkit/codela-commerce-toolkit.php' ) || ! is_file( WP_PLUGIN_DIR . '/woocommerce/woocommerce.php' ) ) {
			return 'Codela Storefront, Codela veya WooCommerce klasörü bulunamadı.';
		}
		if ( get_page_by_path( self::DIR, OBJECT, [ 'page', 'post' ] ) ) {
			return 'Sitede “deneme” adresini kullanan bir sayfa var.';
		}
		require_once __DIR__ . '/trial/database.php';
		$read = codela_trial_database( untrailingslashit( ABSPATH ) );
		foreach ( [ 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ] as $name ) {
			if ( ! isset( $read[ $name ] ) || constant( $name ) !== $read[ $name ] ) {
				return 'Veritabanı bilgisi wp-config.php dosyasından okunamıyor.';
			}
		}
		if ( ! is_dir( self::root() ) ) {
			return wp_is_writable( ABSPATH ) ? '' : 'Site klasörüne yazılamıyor.';
		}
		// Ours from an earlier start, finished or not; anything else in there belongs to somebody.
		$other = array_diff( (array) scandir( self::root() ), [ '.', '..', '.htaccess', 'index.php', 'build.php', 'database.php', 'rules', ...array_column( self::SAMPLES, 0 ), ...array_map( static fn( $id ) => self::SHOW . $id, array_keys( Designs::index() ) ) ] );
		if ( ! wp_is_writable( self::root() ) || ! array_filter( self::settings()['samples'] ) && $other ) {
			return 'Sitedeki “deneme” klasörü başka bir iş için kullanılıyor.';
		}
		return '';
	}

	/**
	 * A folder the web server can enter. WordPress would give it the rights of the folder above, and a
	 * site's own folder is often closed to everyone but a group a new folder does not belong to (cPanel: 0750).
	 */
	private static function folder( string $path ): void {
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Folders of our own; what matters is checked right after.
		if ( ! is_dir( $path ) ) {
			@mkdir( $path, 0755, true );
		}
		if ( is_dir( $path ) && 0755 !== ( fileperms( $path ) & 0777 ) ) {
			@chmod( $path, 0755 );
		}
		// phpcs:enable
		if ( ! is_dir( $path ) ) {
			throw new \RuntimeException( 'Klasör açılamadı: ' . basename( $path ) );
		}
	}

	private static function write( string $file, string $text ): void {
		$full = self::root( $file );
		self::folder( self::root() );
		self::folder( dirname( $full ) );
		if ( is_file( $full ) && file_get_contents( $full ) === $text ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			return;
		}
		$next = $full . '.' . wp_generate_password( 8, false ) . '.tmp';
		// phpcs:disable WordPress.WP.AlternativeFunctions -- Code of our own, put in place in one move.
		if ( false === file_put_contents( $next, $text ) || ! chmod( $next, 0644 ) || ! rename( $next, $full ) ) {
			throw new \RuntimeException( 'Dosya yazılamadı: ' . $file . ' ' . ( error_get_last()['message'] ?? '' ) );
		}
		// phpcs:enable
		if ( function_exists( 'opcache_invalidate' ) ) {
			opcache_invalidate( $full, true );
		}
	}

	private static function files(): array {
		$own = static fn( string $name ): string => (string) file_get_contents( __DIR__ . '/trial/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return [
			// The store's own pictures and styles are files; every other address is the door's.
			'.htaccess'         => implode( "\n", [
				'# Codela Nokta writes this file. No <IfModule>: LiteSpeed carries out both sides of it.',
				'RewriteEngine On',
				'RewriteBase /' . self::DIR . '/',
				'RewriteRule ^(?:index\.php|rules/panel\.(?:js|css))$ - [L]',
				'RewriteCond %{REQUEST_FILENAME} -f',
				'RewriteRule ^[a-z0-9-]+/files/(?!woocommerce_uploads/|wc-logs/)[^.][^/]*(?:/[^./][^/]*)*\.(?:jpe?g|png|gif|webp|avif|ico|css|woff2?|mp4)$ - [L,NC]',
				'RewriteRule ^ index.php [L]',
				'',
			] ),
			'database.php'      => $own( 'database.php' ),
			'rules/visitor.php' => $own( 'visitor.php' ),
			'rules/plan.php'    => $own( 'plan.php' ),
			'rules/show.php'    => $own( 'show.php' ),
			'rules/panel.js'    => $own( 'panel.js' ),
			'rules/panel.css'   => $own( 'panel.css' ),
			'rules/trial.php'   => $own( 'rules.php' ),
			'build.php'         => $own( 'build.php' ),
			'index.php'         => $own( 'door.php' ),
		];
	}

	/** After an update of Codela the copies in the folder follow it. */
	public static function refresh(): void {
		$settings = self::settings();
		if ( ! array_filter( $settings['samples'] ) ) {
			return;
		}
		$now = md5( ( defined( 'CODELA_BUILD' ) ? CODELA_BUILD : CODELA_VERSION ) . implode( '|', array_map( 'filemtime', array_merge( [ __FILE__ ], (array) glob( __DIR__ . '/trial/*.*' ) ) ) ) );
		if ( $now === $settings['files'] ) {
			return;
		}
		try {
			array_map( [ self::class, 'write' ], array_keys( self::files() ), self::files() );
			self::shows();
			self::keep( [ 'files' => $now ] );
		} catch ( \Throwable $error ) {
			codela_log( 'merkez', 'trial_failed', null, [ 'what' => 'deneme dosyaları yenilenemedi', 'error' => $error->getMessage() ] );
		}
	}

	private static function store( string $slug ): ?array {
		require_once __DIR__ . '/trial/database.php';
		return preg_match( '/^[a-z0-9][a-z0-9-]{1,40}$/', $slug ) ? codela_trial_record( self::root( $slug . '/store.php' ) ) : null;
	}

	private static function write_store( string $slug, array $store ): void {
		require_once __DIR__ . '/trial/database.php';
		self::write( $slug . '/store.php', CODELA_TRIAL_GUARD . wp_json_encode( $store, JSON_UNESCAPED_SLASHES ) );
	}

	/* ------------------------------------------------------------ "Ön izle" */

	/** Where the real shop of a design is looked at (trial/show.php); '' while there is none. */
	public static function look( string $design ): string {
		return self::store( self::SHOW . $design ) ? self::url( self::SHOW . $design ) : '';
	}

	/** Every design of a kind that is ready gets its address; it draws the ready store itself, so it has no tables and no pictures of its own. */
	private static function shows(): void {
		foreach ( self::SAMPLES as $kind => [ $from, $prefix ] ) {
			$ready = 'ready' === self::settings()['samples'][ $kind ];
			foreach ( Designs::of( $kind ) as $id ) {
				$slug = self::SHOW . $id;
				$old  = self::store( $slug );
				if ( $ready ) {
					self::write_store( $slug, [
						'id' => 0, 'prefix' => $prefix, 'state' => 'show', 'site' => untrailingslashit( site_url() ), 'ends' => time() + 10 * YEAR_IN_SECONDS,
						'key' => $old['key'] ?? bin2hex( random_bytes( 32 ) ), 'from' => $from, 'look' => Designs::look( $id, $prefix ) + [ 'take' => add_query_arg( 'tasarim', $id, home_url( '/' ) ) ],
					] );
				} elseif ( $old ) {
					self::erase( $slug );
				}
			}
		}
	}

	/* ------------------------------------------------------------ The sample every store is copied from */

	/**
	 * Clears the last sample of this kind and starts a new one. The steps themselves run inside the
	 * sample store: the answer says where to ask and with which key.
	 *
	 * @return array|\WP_Error
	 */
	public static function sample_start( string $kind ) {
		if ( '' !== self::wrong() || ! isset( self::SAMPLES[ $kind ] ) ) {
			return StoreAppApi::fail( 'place', 409 );
		}
		[ $slug, $prefix ] = self::SAMPLES[ $kind ];
		try {
			self::mark( $kind, 'building' );
			self::shows();
			array_map( [ self::class, 'write' ], array_keys( self::files() ), self::files() );
			self::drop( $prefix );
			self::erase( $slug );
			$key = bin2hex( random_bytes( 32 ) );
			self::write_store( $slug, [ 'id' => 0, 'prefix' => $prefix, 'state' => 'building', 'site' => untrailingslashit( site_url() ), 'key' => $key, 'ends' => 0, 'kind' => $kind, 'parts' => __DIR__ . '/trial/' ] );
		} catch ( \Throwable $error ) {
			codela_log( 'merkez', 'trial_failed', null, [ 'what' => 'örnek mağaza başlatılamadı', 'error' => $error->getMessage() ] );
			// Only the team gets here, and they are the ones who can do something about it.
			return new \WP_Error( 'panel_start', $error->getMessage(), [ 'status' => 500 ] );
		}
		return [ 'door' => self::url( $slug ), 'key' => $key, 'step' => 'install' ];
	}

	/** The sample is finished when it says so itself; from then on nobody can open it. */
	public static function sample_done( string $kind ) {
		global $wpdb;
		[ $slug, $prefix ] = self::SAMPLES[ $kind ] ?? [ '', '' ];
		$table = $prefix . 'options';
		$built = $slug && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $table, 'codela_trial_built' ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$store = $built ? self::store( $slug ) : null;
		if ( ! $store || 'building' !== self::settings()['samples'][ $kind ] ) {
			return StoreAppApi::fail( 'failed', 409 );
		}
		self::write_store( $slug, [ 'state' => 'sample', 'key' => bin2hex( random_bytes( 32 ) ) ] + array_diff_key( $store, [ 'parts' => 1 ] ) );
		self::mark( $kind, 'ready' );
		try {
			self::shows();
		} catch ( \Throwable $error ) { // The store itself is ready; only the button to look at it is missing until the next deployment.
			codela_log( 'merkez', 'trial_failed', null, [ 'what' => 'ön izleme hazırlanamadı', 'error' => $error->getMessage() ] );
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
		return self::status();
	}

	/* ------------------------------------------------------------ Opening a store */

	/** "Ela’nın Butiği" => "elanin-butigi"; the folder itself is the claim, so two people never get the same address. */
	private static function claim( string $name ): string {
		$base = trim( substr( (string) preg_replace( '/[^a-z0-9-]+/', '', sanitize_title( str_replace( [ '’', "'" ], '', $name ) ) ), 0, 30 ), '-' );
		$base = strlen( $base ) < 2 || str_starts_with( $base, self::SHOW ) ? 'magaza' : $base;
		for ( $n = 1; $n < 500; $n++ ) {
			$slug = $base . ( 1 === $n ? '' : '-' . $n );
			if ( ! in_array( $slug, [ ...array_column( self::SAMPLES, 0 ), 'rules', 'files', 'merkez', 'panel', 'wp-admin', 'wp-content', 'wp-includes' ], true ) && @mkdir( self::root( $slug ), 0755 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.PHP.NoSilencedErrors.Discouraged -- An existing folder is the answer "taken".
				return $slug;
			}
		}
		throw new \RuntimeException( 'Adres bulunamadı.' );
	}

	/** @return array|\WP_Error The new store's record id and the way into its panel. */
	public static function open( string $name, string $kind = 'ev', string $design = '' ) {
		global $wpdb;
		$name = trim( mb_substr( sanitize_text_field( $name ), 0, 60 ) );
		if ( '' === $name ) {
			return StoreAppApi::fail( 'store' );
		}
		ignore_user_abort( true );
		set_time_limit( 180 );
		// One at a time: the same tap twice, or two people for the last place, never makes two.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 25)', $wpdb->prefix . 'codela_trial' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return StoreAppApi::fail( 'busy', 409 );
		}
		$id   = 0;
		$slug = '';
		try {
			$place = ! self::may_open() ? 'closed' : ( ! Mail::known() ? 'mail' : ( 'ready' !== ( self::settings()['samples'][ $kind ] ?? '' ) ? 'unready' : ( count( self::shops() ) < self::settings()['limit'] ? '' : 'full' ) ) );
			if ( '' !== $place ) {
				return StoreAppApi::fail( $place, 409 );
			}
			Terms::accept();
			$user = wp_get_current_user();
			$slug = self::claim( $name );
			$id   = Shops::add( $name, $user->ID );
			$ends = time() + self::DAYS * DAY_IN_SECONDS;
			self::copy_tables( $kind, $id, $slug );
			self::hand_over( $id, $slug, $name, $user );
			Designs::apply( $design, $kind, self::prefix( $id ) );
			self::copy_files( self::root( self::SAMPLES[ $kind ][0] . '/files' ), self::root( $slug . '/files' ) );
			update_post_meta( $id, self::META, [ 'slug' => $slug, 'ends' => $ends, 'told' => [] ] );
			// The door knows the store only now that everything is in place.
			self::write_store( $slug, [ 'id' => $id, 'prefix' => self::prefix( $id ), 'state' => 'open', 'site' => untrailingslashit( site_url() ), 'key' => bin2hex( random_bytes( 32 ) ), 'ends' => $ends ] );
			return [ 'id' => $id, 'go' => self::pass( $id ) ];
		} catch ( \Throwable $error ) {
			codela_log( 'merkez', 'trial_failed', null, [ 'what' => 'deneme mağazası açılamadı', 'error' => $error->getMessage() ] );
			if ( $id ) {
				self::drop( self::prefix( $id ) );
				wp_delete_post( $id, true );
			}
			if ( '' !== $slug ) {
				self::erase( $slug );
			}
			return StoreAppApi::fail( 'failed', 500 );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wpdb->prefix . 'codela_trial' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	private static function prefix( int $id ): string {
		return 'cdt' . $id . '_';
	}

	/** The tables of one store, by their exact prefix; never anything else of this database. */
	private static function tables( string $prefix ): array {
		global $wpdb;
		if ( ! preg_match( '/^cdt\d+[gkd]?_$/', $prefix ) ) {
			throw new \RuntimeException( 'Bu bir deneme mağazasının tablo adı değil.' );
		}
		if ( str_starts_with( $wpdb->prefix, $prefix ) || str_starts_with( $prefix, $wpdb->prefix ) ) {
			throw new \RuntimeException( 'Tablo adları sitenin kendi tablolarıyla karışıyor.' );
		}
		$all = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_values( array_filter( $all, static fn( $table ) => (bool) preg_match( '/^' . $prefix . '[a-z0-9_]+$/', $table ) ) );
	}

	private static function sql( string $query ): int {
		global $wpdb;
		$done = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared by the caller.
		if ( false === $done ) {
			throw new \RuntimeException( 'Veritabanı: ' . $wpdb->last_error );
		}
		return (int) $done;
	}

	private static function copy_tables( string $kind, int $id, string $slug ): void {
		global $wpdb;
		[ $sample, $from ] = self::SAMPLES[ $kind ];
		$to   = self::prefix( $id );
		$list = self::tables( $from );
		if ( ! in_array( $from . 'options', $list, true ) || self::tables( $to ) ) {
			throw new \RuntimeException( 'Örnek mağaza hazır değil.' );
		}
		foreach ( $list as $table ) {
			$new = $to . substr( $table, strlen( $from ) );
			self::sql( $wpdb->prepare( 'CREATE TABLE %i LIKE %i', $new, $table ) );
			if ( ! in_array( substr( $table, strlen( $from ) ), self::EMPTY, true ) ) {
				self::sql( $wpdb->prepare( 'INSERT INTO %i SELECT * FROM %i', $new, $table ) );
			}
			self::move_addresses( $new, '/' . self::DIR . '/' . $sample . '/', '/' . self::DIR . '/' . $slug . '/' );
		}
		self::sql( $wpdb->prepare( 'UPDATE %i SET option_name = %s WHERE option_name = %s', $to . 'options', $to . 'user_roles', $from . 'user_roles' ) );
		self::sql( $wpdb->prepare( 'UPDATE %i SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s', $to . 'usermeta', $to, strlen( $from ) + 1, $wpdb->esc_like( $from ) . '%' ) );
	}

	/** Wherever a picture or a link was written with the sample's address. Serialized values are opened first. */
	private static function move_addresses( string $table, string $old, string $new ): void {
		global $wpdb;
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$keys    = array_column( array_filter( $columns, static fn( $c ) => 'PRI' === $c['Key'] ), 'Field' );
		$tail    = trim( $old, '/' );
		foreach ( $columns as $column ) {
			if ( ! $keys || in_array( $column['Field'], $keys, true ) || ! preg_match( '/char|text/i', $column['Type'] ) ) {
				continue;
			}
			// JSON writes "\/deneme\/ornek\/"; the store's own name between the slashes finds both forms.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i LIKE %s', $table, $column['Field'], '%' . $wpdb->esc_like( basename( $tail ) ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $row ) {
				$text = (string) $row[ $column['Field'] ];
				$next = self::replaced( $text, [ $old => $new, str_replace( '/', '\/', $old ) => str_replace( '/', '\/', $new ) ] );
				if ( $next !== $text && false === $wpdb->update( $table, [ $column['Field'] => $next ], array_intersect_key( $row, array_flip( $keys ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					throw new \RuntimeException( 'Veritabanı: ' . $wpdb->last_error );
				}
			}
		}
	}

	private static function replaced( string $text, array $pairs ): string {
		if ( ! is_serialized( $text ) ) {
			return strtr( $text, $pairs );
		}
		$value = @unserialize( $text, [ 'allowed_classes' => false ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Rows of the sample store we built.
		$walk  = static function ( $part ) use ( &$walk, $pairs ) {
			if ( is_array( $part ) ) {
				$next = [];
				foreach ( $part as $key => $one ) {
					$next[ is_string( $key ) ? strtr( $key, $pairs ) : $key ] = $walk( $one );
				}
				return $next;
			}
			if ( is_object( $part ) ) {
				throw new \UnexpectedValueException(); // Kept as it is: an object may not be rebuilt without its class.
			}
			return is_string( $part ) ? self::replaced( $part, $pairs ) : $part;
		};
		try {
			return false === $value ? $text : serialize( $walk( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The form WordPress stores.
		} catch ( \UnexpectedValueException $error ) {
			return $text;
		}
	}

	/** The sample's one account becomes the member's: the store owner, never an administrator. */
	private static function hand_over( int $id, string $slug, string $name, \WP_User $user ): void {
		global $wpdb;
		$to = self::prefix( $id );
		// The account of a trial has no password anyone knows; the way in is Nokta.
		$wpdb->update( $to . 'users', [ 'user_login' => 'magaza-' . $id, 'user_nicename' => 'magaza-' . $id, 'user_email' => $user->user_email, 'display_name' => $user->display_name, 'user_pass' => wp_hash_password( wp_generate_password( 48 ) ), 'user_registered' => gmdate( 'Y-m-d H:i:s' ) ], [ 'ID' => 1 ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$meta = [ $to . 'capabilities' => serialize( [ StorePanel::ROLE => true ] ), $to . 'user_level' => '0', 'first_name' => $user->first_name ?: $user->display_name, 'last_name' => $user->last_name, 'nickname' => $user->display_name, 'session_tokens' => '' ]; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The form WordPress stores.
		foreach ( $meta as $key => $value ) {
			$wpdb->delete( $to . 'usermeta', [ 'user_id' => 1, 'meta_key' => $key ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			if ( '' !== $value ) {
				$wpdb->insert( $to . 'usermeta', [ 'user_id' => 1, 'meta_key' => $key, 'meta_value' => $value ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
			}
		}
		$options = [ 'codela_trial_mail' => $user->user_email, 'blogname' => $name, 'admin_email' => $user->user_email, 'new_admin_email' => $user->user_email, 'woocommerce_email_from_name' => $name, 'woocommerce_email_from_address' => (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ), 'woocommerce_stock_email_recipient' => $user->user_email ];
		foreach ( $options as $key => $value ) {
			$wpdb->delete( $to . 'options', [ 'option_name' => $key ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( $to . 'options', [ 'option_name' => $key, 'option_value' => $value, 'autoload' => 'yes' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$caps = $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE user_id = 1 AND meta_key = %s', $to . 'usermeta', $to . 'capabilities' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! is_string( $caps ) || str_contains( $caps, 'administrator' ) || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $to . 'users' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			throw new \RuntimeException( 'Mağazanın hesabı kurulamadı.' );
		}
	}

	private static function copy_files( string $from, string $to ): void {
		self::folder( $to );
		foreach ( is_dir( $from ) ? (array) scandir( $from ) : [] as $name ) {
			if ( in_array( $name, [ '.', '..', 'wc-logs' ], true ) || is_link( $from . '/' . $name ) ) {
				continue;
			}
			if ( is_dir( $from . '/' . $name ) ) {
				self::copy_files( $from . '/' . $name, $to . '/' . $name );
			} elseif ( ! copy( $from . '/' . $name, $to . '/' . $name ) ) {
				throw new \RuntimeException( 'Görseller kopyalanamadı.' );
			}
		}
	}

	/* ------------------------------------------------------------ The owner's way in */

	public static function of( int $id ): ?array {
		$trial = get_post_meta( $id, self::META, true );
		return is_array( $trial ) && isset( $trial['slug'], $trial['ends'] ) ? $trial : null;
	}

	/** Whether the owner has a link out that shows the store (trial/visitor.php). */
	private static function shown( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE option_name = %s', self::prefix( $id ) . 'options', 'codela_trial_link' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** What a list or a page needs to know about a store's trial. */
	public static function row( int $id ): ?array {
		$trial = self::of( $id );
		if ( ! $trial ) {
			return null;
		}
		$left = (int) ceil( ( $trial['ends'] - time() ) / DAY_IN_SECONDS );
		return [
			'address' => wp_parse_url( site_url(), PHP_URL_HOST ) . '/' . self::DIR . '/' . $trial['slug'],
			'left'    => max( 0, $left ),
			'kept'    => max( 0, $left + self::KEEP ),
			'mine'    => Shops::owner( $id ) === get_current_user_id(),
			'closed'  => isset( $trial['was'] ),
			'again'   => ( $trial['was'] ?? 0 ) > time(),
			'shown'   => $left > 0 && self::shown( $id ),
		];
	}

	/** The door reads this on every request: a visit of the team ends the moment the owner says so. */
	public static function let_in( int $id, int $until ): void {
		$trial = self::of( $id );
		$store = $trial ? self::store( $trial['slug'] ) : null;
		if ( $store && (int) $store['id'] === $id ) {
			self::write_store( $trial['slug'], [ 'help' => $until ] + $store );
		}
	}

	/** The owner closes the store: it can be looked at, not changed, and goes when its days are over. Until its first end it can be opened again. */
	public static function rest( int $id, bool $on ): bool {
		$trial = self::of( $id );
		$store = $trial ? self::store( $trial['slug'] ) : null;
		if ( ! $store || 'open' !== $store['state'] || (int) $store['id'] !== $id || $on === isset( $trial['was'] ) || ! $on && $trial['was'] <= time() || $on && $trial['ends'] <= time() ) {
			return false;
		}
		$next = $on ? [ 'was' => $trial['ends'], 'ends' => time() ] + $trial : array_diff_key( [ 'ends' => $trial['was'] ] + $trial, [ 'was' => 1 ] );
		update_post_meta( $id, self::META, $next );
		self::write_store( $trial['slug'], [ 'ends' => $next['ends'] ] + $store );
		return true;
	}

	/** A pass for the owner, or for the team while the owner allows it: good for a minute and one use; '' when this person has no way in. */
	public static function pass( int $id ): string {
		$trial = self::of( $id );
		$store = $trial ? self::store( $trial['slug'] ) : null;
		if ( ! $store || 'open' !== $store['state'] || (int) $store['id'] !== $id || ! get_current_user_id() ) {
			return '';
		}
		$mine = Shops::owner( $id ) === get_current_user_id();
		if ( ! $mine && ! ( Plugin::team() && Care::access( $id ) ) ) {
			return '';
		}
		// "Mağazamı aç" is only for the Codela team until it really moves a store (trial/plan.php).
		$team = user_can( Shops::owner( $id ), 'manage_options' );
		if ( $team !== ! empty( $store['team'] ) ) {
			self::write_store( $trial['slug'], [ 'team' => $team ] + $store );
		}
		if ( ! $mine ) {
			Care::came( $id );
		}
		$until = time() + MINUTE_IN_SECONDS;
		$once  = bin2hex( random_bytes( 16 ) );
		// The door gives a different session for each of the two words.
		return self::url( $trial['slug'], '?gir=' . $until . '.' . $once . '.' . hash_hmac( 'sha256', ( $mine ? 'gir|' : 'ekip|' ) . $until . '|' . $once, $store['key'] ) );
	}

	/* ------------------------------------------------------------ The end of a trial */

	private static function drop( string $prefix ): void {
		global $wpdb;
		foreach ( self::tables( $prefix ) as $table ) {
			self::sql( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}
	}

	/** Removes a store's folder. Only a folder directly under /deneme/, and nothing a link points at. */
	private static function erase( string $slug ): void {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,40}$/', $slug ) || 'rules' === $slug ) {
			return;
		}
		$clear = static function ( string $path ) use ( &$clear ): void {
			// phpcs:disable WordPress.WP.AlternativeFunctions -- Files of the store being removed.
			if ( is_link( $path ) || is_file( $path ) ) {
				unlink( $path );
				return;
			}
			foreach ( is_dir( $path ) ? array_diff( (array) scandir( $path ), [ '.', '..' ] ) : [] as $name ) {
				$clear( $path . '/' . $name );
			}
			if ( is_dir( $path ) ) {
				rmdir( $path );
			}
			// phpcs:enable
		};
		$clear( self::root( $slug ) );
	}

	/** The store, its tables, its files and its record. There is no way back. */
	public static function remove( int $id ): bool {
		$trial = self::of( $id );
		if ( ! $trial || $id < 1 ) {
			return false;
		}
		try {
			$store = self::store( $trial['slug'] );
			if ( $store && (int) $store['id'] !== $id ) {
				return false; // The folder belongs to another store: a record that went wrong removes nothing.
			}
			if ( $store ) {
				self::write_store( $trial['slug'], [ 'state' => 'closing' ] + $store );
			}
			self::drop( self::prefix( $id ) );
			if ( $store ) {
				self::erase( $trial['slug'] );
			}
			delete_post_meta( $id, self::META );
			return true;
		} catch ( \Throwable $error ) {
			codela_log( 'merkez', 'trial_failed', null, [ 'what' => 'deneme mağazası silinemedi', 'error' => $error->getMessage() ] );
			return false;
		}
	}

	/** Once a day: tells the owner 7 days and 1 day before each end, and removes what was kept long enough. */
	public static function daily(): void {
		foreach ( self::shops() as $id ) {
			$trial = self::of( $id );
			if ( ! $trial ) {
				continue;
			}
			$left = ( $trial['ends'] - time() ) / DAY_IN_SECONDS;
			$kept = $left + self::KEEP;
			// Nobody loses a store without having been told a day earlier at least.
			if ( $kept <= 0 && isset( $trial['told']['gone1'] ) && time() - $trial['told']['gone1'] > 20 * HOUR_IN_SECONDS ) {
				if ( self::remove( $id ) ) {
					wp_trash_post( $id );
				}
				continue;
			}
			foreach ( $left > 0 ? [ 'end' => $left ] : [ 'gone' => $kept ] as $what => $days ) {
				foreach ( [ 1, 7 ] as $mark ) {
					if ( $days <= $mark ) {
						if ( ! isset( $trial['told'][ $what . $mark ] ) ) {
							self::tell( $id, $what, $mark );
							$trial['told'][ $what . $mark ] = time();
							$trial['told'] += [ $what . '7' => time() ]; // The later letter makes the earlier one needless.
							update_post_meta( $id, self::META, $trial );
						}
						break;
					}
				}
			}
		}
	}

	private static function tell( int $id, string $what, int $days ): void {
		$owner = get_userdata( Shops::owner( $id ) );
		if ( ! $owner ) {
			return;
		}
		$name = StoreAppApi::text( get_the_title( $id ) );
		$when = 1 === $days ? 'yarın' : '7 gün sonra';
		$shut = isset( self::of( $id )['was'] ) ? 'Mağazanı kapatmıştın.' : 'Deneme süren dolmuştu.';
		[ $subject, $text ] = 'end' === $what
			? [ $name . ': deneme süren ' . $when . ' bitiyor', "Deneme süren $when bitiyor. Bitince ürünlerin durur, yalnız değişiklik kapanır." ]
			: [ $name . ': mağazan ' . $when . ' silinecek', "$shut $name mağazasındaki ürünler ve fotoğraflar $when silinecek. Devam etmek istersen Codela hesabından bize yaz." ];
		wp_mail( $owner->user_email, $subject, "Merhaba {$owner->display_name},\n\n$text\n\n" . Plugin::url() . "\n\nCodela" );
	}
}
