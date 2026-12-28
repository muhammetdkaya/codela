<?php
/**
 * Bağlantılar: the modules that work through an outside firm, and what the store app and wp-admin need to know of
 * them (2.1 P1-52).
 *
 * A module of this kind keeps everything of its own in its folder: `connection.php` (what it is), its class (the
 * doors and the work), `firms/` (one file for each firm it speaks to), `panel/` (its pages in the store app) and
 * `views/settings.php` (the same connection in wp-admin). To add one, make the folder and name it in HOMES.
 *
 * - Connecting a firm opens the module, leaving the last firm closes it: the owner never looks for a switch.
 * - A module that is off does nothing and is not loaded on the shop's pages. What it wrote on an order stays, and
 *   its class can still be asked about that: an order from a marketplace is one whether the module is on or not.
 */

namespace Codela\Includes;

use Codela\Core\ModuleRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppConnections {

	/** The part of the namespace that is a module's own => its folder under modules/. The order is the panel's. */
	private const HOMES = [
		'CardPayment'  => 'checkout/card-payment',
		'CargoLabel'   => 'shipping/cargo-label',
		'Marketplaces' => 'marketplaces',
		'EInvoice'     => 'finance/e-invoice',
		'Measurement'  => 'measurement',
		'Sms'          => 'notifications/sms',
		'ProductImport' => 'product-import',
	];
	private const MOVED = 'codela_connections_schema';

	/** @var array<string,true> Modules whose hooks are in place. */
	private static array $started = [];
	/** @var array<string,?array> */
	private static array $parts = [];

	public static function boot(): void {
		spl_autoload_register( [ self::class, 'load' ] );
		add_action( 'admin_post_codela_connection', [ self::class, 'save' ] );
		add_action( 'rest_api_init', [ self::class, 'answers' ] );
	}

	/** The one door that is open while its module is off: an invoice handed to a marketplace. */
	public static function answers(): void {
		$asked = (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' );
		if ( '' === $asked || str_contains( $asked, '/market/bill/' ) ) {
			\Codela\Modules\Marketplaces\Markets::papers();
		}
	}

	/** Codela\Modules\EInvoice\Invoices is class-invoices.php in its module's folder, …\Firms\Parasut is firms/parasut.php. */
	public static function load( string $class ): void {
		if ( ! str_starts_with( $class, 'Codela\\Modules\\' ) ) {
			return;
		}
		$path = explode( '\\', substr( $class, 15 ) );
		$home = self::HOMES[ array_shift( $path ) ] ?? '';
		// A module's own Module class belongs to the plugin's loader.
		if ( '' === $home || [ 'Module' ] === $path || ! $path ) {
			return;
		}
		$file = CODELA_PLUGIN_DIR . 'modules/' . $home . '/' . strtolower( 2 === count( $path ) ? $path[0] . '/' . $path[1] : 'class-' . $path[0] ) . '.php';
		if ( is_file( $file ) ) {
			require_once $file;
		}
	}

	/** One module's connection.php, with the folder it is in; null for a module of another kind. */
	public static function part( string $slug ): ?array {
		if ( ! array_key_exists( $slug, self::$parts ) ) {
			$home                 = array_values( array_filter( self::HOMES, static fn( $one ) => basename( $one ) === $slug ) )[0] ?? '';
			self::$parts[ $slug ] = $home ? [ 'home' => $home ] + ( require CODELA_PLUGIN_DIR . 'modules/' . $home . '/connection.php' ) + [ 'opens' => [], 'scripts' => [], 'later' => [], 'duties' => [] ] : null;
		}
		return self::$parts[ $slug ];
	}

	/** @return array<string,array> Module slug => its part. */
	public static function parts(): array {
		$slugs = array_map( 'basename', array_values( self::HOMES ) );
		return array_combine( $slugs, array_map( [ self::class, 'part' ], $slugs ) );
	}

	/* ------------------------------------------------------------ On and off */

	/** A shop that is only being tried works with nobody outside. */
	public static function allowed(): bool {
		return (bool) apply_filters( 'codela_store_app_links', true );
	}

	/** Whether this module may work now. A firm's class asks this together with its own key. */
	public static function runs( string $slug ): bool {
		return self::allowed() && codela_is_module_active( $slug );
	}

	/** The module's hooks. The plugin's loader comes here through the module; a firm that has just been connected, through open(). */
	public static function start( string $slug ): void {
		if ( ! isset( self::$started[ $slug ] ) && self::part( $slug ) ) {
			self::$started[ $slug ] = true;
			( self::part( $slug )['class'] )::boot();
		}
	}

	/** A firm has been connected: the module opens, with those it needs. */
	public static function open( string $slug ): void {
		$registry = ModuleRegistry::instance();
		foreach ( self::part( $slug )['opens'] as $one ) {
			if ( ! $registry->is_active( $one ) ) {
				codela_enable_module( $one );
				$registry->activate( $one );
			}
		}
		if ( $registry->is_active( $slug ) ) {
			self::start( $slug );
		}
	}

	/** Nobody is connected any more. */
	public static function close( string $slug ): void {
		ModuleRegistry::instance()->deactivate( $slug );
	}

	/** null: not a module of this kind, or one with another way to work. Otherwise whether a firm is connected, working or not. */
	public static function linked( string $slug ): ?bool {
		$part = self::part( $slug );
		$firm = $part ? ( $part['class'] )::linked() : null;
		return $firm || empty( $part['alone'] ) ? $firm : null;
	}

	/** Before P1-52 these worked without being modules: whoever had connected a firm goes on as before. */
	public static function migrate(): void {
		if ( get_option( self::MOVED ) ) {
			return;
		}
		foreach ( array_keys( self::parts() ) as $slug ) {
			if ( self::linked( $slug ) ) {
				self::open( $slug );
			}
		}
		update_option( self::MOVED, 1, true );
	}

	/* ------------------------------------------------------------ The store app */

	public static function register(): void {
		StoreAppApi::route( 'links', 'GET', 'links', StorePanel::CAP, [], self::class );
		foreach ( self::parts() as $part ) {
			( $part['class'] )::register();
		}
	}

	/** The page Bağlantılar: every module's own answer, and those with a firm that somebody has switched off. */
	public static function links(): array {
		$out = [ 'paused' => [] ];
		foreach ( self::parts() as $slug => $part ) {
			$out[ $part['link'] ] = ( $part['class'] )::link();
			if ( self::allowed() && self::linked( $slug ) && ! self::runs( $slug ) ) {
				$out['paused'][] = $slug;
			}
		}
		return $out;
	}

	/** What the app must know before its first question. */
	public static function flags( bool $narrow ): array {
		$out = [ 'parts' => array_merge( ...array_column( self::parts(), 'scripts' ) ) ];
		foreach ( self::parts() as $part ) {
			if ( isset( $part['flag'] ) && ( ! $narrow || $part['duties'] ) ) {
				$out[ $part['link'] ] = ( $part['class'] )::on();
			}
		}
		return $out;
	}

	/** @return array<string,string> Script name => its file, seen from the plugin's folder: those that come with the app, and those a page asks for itself. */
	public static function scripts(): array {
		$out = [];
		foreach ( self::parts() as $part ) {
			foreach ( array_merge( $part['scripts'], $part['later'] ) as $name ) {
				$out[ $name ] = 'modules/' . $part['home'] . '/panel/' . $name . '.js';
			}
		}
		return $out;
	}

	/** Doors that a duty may open besides the core's own (StoreAppTeam::DOORS). */
	public static function doors( string $duty ): array {
		$out = [];
		foreach ( self::parts() as $part ) {
			$out += array_fill_keys( $part['duties'][ $duty ] ?? [], true );
		}
		return $out;
	}

	/* ------------------------------------------------------------ wp-admin */

	/** The module's settings page: the same connection through the same methods, for whoever does not use the store app. */
	public static function screen( string $slug ): void {
		$part = self::part( $slug );
		$list = $part['firms']();
		$link = ( $part['class'] )::link();
		$said = isset( $_GET['codela_link'] ) ? sanitize_key( wp_unslash( $_GET['codela_link'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a sentence.
		$back = StoreApp::active() ? StoreApp::url( 'ayarlar/baglantilar' ) : '';
		require CODELA_PLUGIN_DIR . 'includes/views/connection.php';
	}

	/** What went wrong, in a sentence; the words of the store app are in its own scripts. */
	public static function words( string $code ): string {
		return match ( true ) {
			'ok' === $code                                                       => __( 'Saved.', 'codela-commerce-toolkit' ),
			str_ends_with( $code, '_down' )                                      => __( 'The firm did not answer. Try again in a moment.', 'codela-commerce-toolkit' ),
			'forbidden' === $code                                                => __( 'This cannot be connected here.', 'codela-commerce-toolkit' ),
			'sms_header' === $code                                               => __( 'Your Netgsm account has no approved sender name yet.', 'codela-commerce-toolkit' ),
			str_ends_with( $code, '_key' ), str_starts_with( $code, 'visit_' ) => __( 'The firm did not accept these details. Check them and try again.', 'codela-commerce-toolkit' ),
			default                                                              => __( 'This could not be saved. Try again.', 'codela-commerce-toolkit' ),
		};
	}

	/** A form of that page. It says which module, firm and step; what may be called is written in connection.php. */
	public static function save(): void {
		check_admin_referer( 'codela_connection' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
		}
		$slug = sanitize_key( wp_unslash( $_POST['module'] ?? '' ) );
		$firm = sanitize_key( wp_unslash( $_POST['firm'] ?? '' ) );
		$step = sanitize_key( wp_unslash( $_POST['step'] ?? '' ) );
		$part = self::part( $slug );
		$one  = $part ? $part['firms']()[ $firm ] ?? null : null;
		if ( ! $one ) {
			wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
		}
		$given = [];
		if ( 'connect' === $step ) {
			$call = $one['connect'];
			foreach ( array_keys( $one['fields'] ) as $name ) {
				// Keys may hold any sign; each firm's class checks what it takes.
				$given[ $name ] = trim( (string) wp_unslash( $_POST[ $name ] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		} elseif ( 'remove' === $step ) {
			$call = $one['remove'];
		} else {
			$more = $one['settings'][ $step ] ?? null;
			if ( ! $more ) {
				wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
			}
			$value = sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) );
			$call  = $more['call'];
			$given = [ $more['name'] => isset( $more['choices'] ) ? $value : (bool) $value ];
			if ( isset( $more['choices'] ) && ! array_key_exists( $value, self::choices( $more, ( $part['class'] )::link() ) ) ) {
				$call = '';
			}
		}
		$request = new \WP_REST_Request( 'POST' );
		foreach ( $given + ( $one['with'] ?? [] ) as $name => $value ) {
			$request->set_param( $name, $value );
		}
		$answer = '' === $call ? StoreAppApi::fail( 'changed' ) : ( $part['class'] )::$call( $request );
		wp_safe_redirect( add_query_arg( 'codela_link', is_wp_error( $answer ) ? $answer->get_error_message() : 'ok', self::settings( $slug ) ) );
		exit;
	}

	/** The module's picture on the page Modules: the firms on one side, what passes between them and the shop on the other. */
	public static function picture( string $slug ): string {
		$part = self::part( $slug );
		$node = static fn( string $text, string $more = '' ): string => '<div class="pv-node' . $more . '"><strong>' . esc_html( $text ) . '</strong></div>';
		return '<div class="pv-flow">' . $node( implode( ', ', array_column( $part['firms'](), 'name' ) ), ' pv-node--trigger' ) . '<div class="pv-branch">' . implode( '', array_map( $node, $part['gives']() ) ) . '</div></div>';
	}

	/** Where a module's settings are in wp-admin. */
	public static function settings( string $slug ): string {
		return admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $slug );
	}

	/** @return array<string,string> */
	public static function choices( array $setting, array $link ): array {
		return is_callable( $setting['choices'] ) ? $setting['choices']( $link ) : $setting['choices'];
	}
}
