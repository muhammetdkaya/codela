<?php
/**
 * Ekip ve yetkiler: people who help the owner, each with a duty.
 *
 * A helper's account can do nothing by itself: its role holds only "read", so wp-admin, WooCommerce's own
 * REST doors and every other plugin stay closed to it. What a duty allows is a list of the panel's own
 * doors (DOORS); everything that is not on the list is refused, also what is added later. While one of
 * those doors answers, and only then, the account is lent the WooCommerce rights that door needs.
 *
 * A duty starts when the invited person has chosen a password through the letter: an account that somebody
 * else had opened with that e-mail address before gets nothing.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppTeam {

	public const ROLE   = 'codela_store_helper';
	private const DUTY  = 'codela_duty';
	private const ASKED = 'codela_duty_asked';
	private const MOST  = 20;

	/** Duty => [ its name in the invitation, the page its day starts on ]. */
	private const DUTIES = [
		'cargo'    => [ 'Kargo sorumlusu', 'siparisler' ],
		'products' => [ 'Ürün sorumlusu', 'urunler' ],
		'support'  => [ 'Müşteri sorumlusu', 'mesajlar' ],
		'manager'  => [ 'Mağaza yöneticisi', '' ],
	];

	private const ID       = '(?P<id>\d+)';
	/** WooCommerce before 10.7 asks for `edit_others_posts` where an order lives in its own tables. */
	private const ORDERS   = [ 'edit_shop_orders', 'edit_others_shop_orders', 'edit_private_shop_orders', 'edit_published_shop_orders', 'read_private_shop_orders', 'edit_others_posts' ];
	private const PRODUCTS = [ 'edit_products', 'edit_others_products', 'edit_private_products', 'edit_published_products', 'publish_products', 'read_private_products', 'upload_files', 'manage_product_terms', 'edit_product_terms', 'assign_product_terms' ];

	/** "GET path" => true, or the parameter that decides and the values it may have. Modules bring their own (StoreAppConnections::doors). */
	private const DOORS = [
		'cargo'    => [
			'GET counts'             => true,
			'GET orders'             => true,
			'GET orders/' . self::ID  => true,
			'POST orders/' . self::ID => [ 'do', [ 'ship', 'part', 'call', 'finish', 'note', 'unnote' ] ],
		],
		'products' => [
			'GET products'                          => true,
			'POST products'                         => true,
			'GET products/' . self::ID               => true,
			'POST products/' . self::ID              => true,
			'POST products/' . self::ID . '/options' => true,
			'GET categories'                        => true,
			'POST photos'                           => true,
		],
		'support'  => [
			'GET counts'                          => true,
			'GET messages'                        => true,
			'GET messages/' . self::ID             => true,
			'POST messages/' . self::ID            => [ 'to', [ '', 'resolved', 'reopen' ] ],
			'POST messages/' . self::ID . '/cargo' => true,
			'GET customers'                       => true,
			'GET customers/' . self::ID            => true,
			'GET reviews'                         => true,
			'GET reviews/' . self::ID              => true,
			'POST reviews/' . self::ID             => true,
			'GET orders'                          => true,
			'GET orders/' . self::ID               => true,
			'POST orders/' . self::ID              => [ 'do', [ 'note', 'unnote' ] ],
		],
	];
	/** A manager runs the shop; how money comes in, whose shop it is, the owner's own mail and the team stay with the owner. */
	private const OWNERS_ONLY = '~^(?:team|history|quotes|outbox|links|payment|phones|settings/seller|settings/etbis|settings/notices|settings/templates|settings/automations|settings/presets|bring/market)(?:/|$)~';

	/** @var array<string,true> Rights on loan while a door answers. */
	private static array $lent = [];

	public static function boot(): void {
		add_action( 'init', [ self::class, 'keep_role' ], 21 );
		add_filter( 'user_has_cap', [ self::class, 'lend' ], 10, 4 );
		add_action( 'password_reset', [ self::class, 'accept' ] );
	}

	/** Made when somebody is first invited; afterwards only kept as bare as it is meant to be. */
	public static function keep_role( bool $make = false ): void {
		$role = get_role( self::ROLE );
		if ( ! $role && $make ) {
			add_role( self::ROLE, 'Mağaza ekibi', [ 'read' => true ] );
		} elseif ( $role && [ 'read' => true ] !== array_filter( (array) $role->capabilities ) ) {
			remove_role( self::ROLE );
			add_role( self::ROLE, 'Mağaza ekibi', [ 'read' => true ] );
		}
	}

	/* ------------------------------------------------------------ Who may do what */

	/** The duty of this person in this shop; '' for the owner, for an administrator, for an open invitation and for everybody else. */
	public static function duty( ?\WP_User $user = null ): string {
		$user ??= wp_get_current_user();
		if ( $user->exists() && get_user_option( self::ASKED, $user->ID ) ) {
			return '';
		}
		return self::given( $user ) ?: ( self::runs_shop( $user ) ? 'manager' : '' );
	}

	/** WooCommerce's own shop manager opens the panel as a manager does; the owner's pages stay with the owner. */
	private static function runs_shop( \WP_User $user ): bool {
		return $user->exists() && in_array( 'shop_manager', (array) $user->roles, true )
			&& empty( $user->allcaps[ StorePanel::CAP ] ) && empty( $user->allcaps['manage_options'] );
	}

	/** The duty this person has or is invited to. */
	private static function given( \WP_User $user ): string {
		if ( ! $user->exists() || ! in_array( self::ROLE, (array) $user->roles, true ) || ! empty( $user->allcaps[ StorePanel::CAP ] ) || ! empty( $user->allcaps['manage_options'] ) ) {
			return '';
		}
		$duty = (string) get_user_option( self::DUTY, $user->ID );
		return isset( self::DUTIES[ $duty ] ) ? $duty : '';
	}

	/** A duty with a list of its own, not the manager's. */
	public static function narrow(): string {
		$duty = self::duty();
		return 'manager' === $duty ? '' : $duty;
	}

	/** Answers customers' messages: sees the photos in them too. */
	public static function talks(): bool {
		return in_array( self::duty(), [ 'support', 'manager' ], true );
	}

	public static function may_enter(): bool {
		return ( current_user_can( StorePanel::CAP ) || '' !== self::duty() ) && self::access( wp_get_current_user() )['panel'];
	}

	public static function access( \WP_User $user ): array {
		$admin = user_can( $user, 'manage_options' );
		$flags = (array) get_user_option( 'codela_panel_access', $user->ID );
		$panel = $admin || ! isset( $flags['panel'] ) || $flags['panel'];
		return [ 'panel' => $panel, 'technical' => $admin || ( $panel && ! empty( $flags['technical'] ) ) ];
	}

	public static function technical(): bool {
		return self::may_enter() && self::access( wp_get_current_user() )['technical'];
	}

	public static function grant( $r ) {
		$user = get_userdata( (int) $r['id'] );
		if ( ! current_user_can( 'manage_options' ) || ! $user || user_can( $user, 'manage_options' ) || ( ! StorePanel::is_owner( $user ) && ! self::given( $user ) ) ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		update_user_option( $user->ID, 'codela_panel_access', [ 'panel' => (bool) $r['panel'], 'technical' => $r['panel'] && $r['technical'] ] );
		return self::listing();
	}

	public static function start( string $duty ): string {
		return 'support' === $duty && ! StoreAppPeople::support_on() ? 'siparisler' : ( self::DUTIES[ $duty ][1] ?? '' );
	}

	/** @return array<string,true> */
	private static function rights( string $duty ): array {
		$list = match ( $duty ) {
			'cargo'    => self::ORDERS,
			'products' => self::PRODUCTS,
			'support'  => [ ...self::ORDERS, 'moderate_comments' ],
			'manager'  => array_keys( StorePanel::owner_caps() ),
			default    => [],
		};
		return array_fill_keys( array_diff( $list, StorePanel::FORBIDDEN_CAPS ), true );
	}

	/** Every door of the panel asks here. For the owner nothing changes: the shop's own right, then the one the records need. */
	public static function may( string $path, string $method, string $cap, \WP_REST_Request $request ): bool {
		if ( ! self::may_enter() || ! StoreApp::has( $path ) ) { return false; }
		if ( 'technical' === $path || str_starts_with( $path, 'technical/' ) ) {
			return self::technical() && ( 'GET' === $method || current_user_can( 'manage_options' ) );
		}
		// The duty first: rights on loan to one door must not open another one behind it.
		$duty = self::duty();
		if ( '' === $duty ) {
			return current_user_can( StorePanel::CAP ) && current_user_can( $cap );
		}
		if ( ! isset( self::rights( $duty )[ $cap ] ) ) {
			return false;
		}
		if ( 'manager' === $duty ) {
			return ! preg_match( self::OWNERS_ONLY, $path );
		}
		$rule = ( self::DOORS[ $duty ] + StoreAppConnections::doors( $duty ) )[ $method . ' ' . $path ] ?? false;
		return is_array( $rule ) ? in_array( (string) $request->get_param( $rule[0] ), $rule[1], true ) : $rule;
	}

	/** Answer with the rights of the duty; they are gone again before anything else runs. */
	public static function with( callable $run ) {
		$duty = self::duty();
		if ( '' === $duty ) {
			return $run();
		}
		$before     = self::$lent;
		self::$lent = self::rights( $duty );
		try {
			return $run();
		} finally {
			self::$lent = $before;
		}
	}

	public static function lend( $allcaps, $caps, $args, $user ) {
		return self::$lent && $user instanceof \WP_User && $user->ID === get_current_user_id() ? array_merge( (array) $allcaps, self::$lent ) : $allcaps;
	}

	/** An order as this person may act on it. */
	public static function trim( array $order ): array {
		$duty = self::duty();
		if ( '' === $duty ) {
			return $order;
		}
		$order['edit'] = '';
		if ( 'manager' === $duty ) {
			return $order;
		}
		$steps = 'cargo' === $duty ? [ 'ship', 'call', 'finish' ] : [];
		if ( 'cargo' !== $duty && $order['parcel'] ) {
			$order['parcel']['url'] = '';
		}
		return [
			'next'      => in_array( $order['next'], $steps, true ) ? $order['next'] : '',
			'canCancel' => false,
			'canRefund' => false,
			'canEdit'   => false,
			'bill'      => 'shut',
			'told'      => null,
			'guard'     => null,
			'payUrl'    => '',
			'left'      => 'cargo' === $duty ? $order['left'] : [],
		] + $order;
	}

	/* ------------------------------------------------------------ The people */

	public static function register(): void {
		$cap  = StorePanel::CAP;
		$id   = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$duty = [ 'duty' => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( self::DUTIES ) ] ];
		$switch = [ 'type' => 'boolean', 'required' => true ];
		StoreAppApi::route( 'team/(?P<id>\d+)/access', 'POST', 'grant', 'manage_options', $id + [ 'panel' => $switch, 'technical' => $switch ], self::class );
		StoreAppApi::route( 'team', 'GET', 'listing', $cap, [], self::class );
		StoreAppApi::route( 'team', 'POST', 'invite', $cap, $duty + [
			'name'  => [ 'type' => 'string', 'required' => true, 'maxLength' => 60 ],
			'email' => [ 'type' => 'string', 'required' => true, 'maxLength' => 100 ],
		], self::class );
		StoreAppApi::route( 'team/(?P<id>\d+)', 'POST', 'change', $cap, $id + $duty, self::class );
		StoreAppApi::route( 'team/(?P<id>\d+)/again', 'POST', 'again', $cap, $id, self::class );
		StoreAppApi::route( 'team/(?P<id>\d+)/remove', 'POST', 'remove', $cap, $id, self::class );
	}

	/** Nobody is invited to a trial store: its people are those of the site it stands in. */
	public static function on(): bool {
		return (bool) apply_filters( 'codela_store_app_team', true );
	}

	private static function person( \WP_User $user ): array {
		return [
			'id'      => $user->ID,
			'name'    => StoreAppApi::text( $user->display_name ),
			'email'   => $user->user_email,
			'duty'    => self::given( $user ),
			'you'     => get_current_user_id() === $user->ID,
			'access' => current_user_can( 'manage_options' ) && ! user_can( $user, 'manage_options' ) ? self::access( $user ) : null,
			'waiting' => (bool) get_user_option( self::ASKED, $user->ID ),
		];
	}

	private static function helpers(): array {
		return array_values( array_filter( get_users( [ 'role' => self::ROLE, 'orderby' => 'registered', 'number' => 100 ] ), static fn( $user ) => '' !== self::given( $user ) ) );
	}

	public static function listing(): array {
		$owners = get_users( [ 'role' => StorePanel::ROLE, 'orderby' => 'registered', 'number' => 20 ] );
		if ( ! in_array( get_current_user_id(), wp_list_pluck( $owners, 'ID' ), true ) ) {
			array_unshift( $owners, wp_get_current_user() );
		}
		$helpers = self::helpers();
		return [ 'rows' => array_map( [ self::class, 'person' ], [ ...$owners, ...$helpers ] ), 'on' => self::on(), 'full' => count( $helpers ) >= self::MOST ];
	}

	/** Only somebody who is a helper here: the owner and administrators cannot be touched from this page. */
	private static function helper( int $id ) {
		$user = get_userdata( $id );
		return $user && '' !== self::given( $user ) ? $user : StoreAppApi::fail( 'missing', 404 );
	}

	/** Orders, products and their customers are not there to look after on a service site. */
	private static function shop_only( string $duty ): bool {
		return StoreApp::service() && 'manager' !== $duty;
	}

	public static function invite( \WP_REST_Request $request ) {
		$name  = trim( sanitize_text_field( $request['name'] ) );
		$email = sanitize_email( $request['email'] );
		if ( ! self::on() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		if ( self::shop_only( $request['duty'] ) ) {
			return StoreAppApi::fail( 'invalid' );
		}
		if ( mb_strlen( $name ) < 2 ) {
			return StoreAppApi::fail( 'team_name' );
		}
		if ( ! is_email( $email ) ) {
			return StoreAppApi::fail( 'email' );
		}
		if ( count( self::helpers() ) >= self::MOST ) {
			return StoreAppApi::fail( 'team_full', 409 );
		}
		$user = get_user_by( 'email', $email );
		if ( $user && '' !== self::given( $user ) ) {
			return StoreAppApi::fail( 'team_there', 409 );
		}
		// Whoever already has more than a customer's rights is not made less, or more, from here.
		if ( $user && array_filter( [ StorePanel::CAP, 'manage_options', 'manage_woocommerce', 'edit_posts', 'edit_shop_orders', 'edit_products' ], static fn( $cap ) => user_can( $user, $cap ) ) ) {
			return StoreAppApi::fail( 'team_more', 409 );
		}
		self::keep_role( true );
		$fresh = ! $user;
		if ( $fresh ) {
			$words = explode( ' ', (string) preg_replace( '/\s+/u', ' ', $name ) );
			$last  = count( $words ) > 1 ? array_pop( $words ) : '';
			$made  = wp_insert_user( [ 'user_login' => self::login( $email ), 'user_email' => $email, 'user_pass' => wp_generate_password( 32 ), 'display_name' => $name, 'first_name' => implode( ' ', $words ), 'last_name' => $last, 'role' => self::ROLE ] );
			if ( is_wp_error( $made ) ) {
				return StoreAppApi::fail( 'failed', 500 );
			}
			$user = get_userdata( $made );
		}
		// The invitation is open before the duty is there.
		self::ask( $user );
		update_user_option( $user->ID, self::DUTY, $request['duty'] );
		$user->add_role( self::ROLE );
		if ( ! self::write( $user ) ) {
			// An invitation nobody received must not leave an account behind.
			self::dismiss( $user );
			if ( $fresh ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $user->ID );
			}
			return StoreAppApi::fail( 'team_mail', 500 );
		}
		return self::listing();
	}

	/** Bound to the address it is sent to: an account whose address is changed meanwhile accepts nothing. */
	private static function ask( \WP_User $user ): void {
		update_user_option( $user->ID, self::ASKED, [ 'at' => time(), 'email' => strtolower( $user->user_email ) ] );
	}

	private static function login( string $email ): string {
		$base = sanitize_user( (string) strstr( $email, '@', true ), true ) ?: 'ekip';
		$name = $base;
		for ( $n = 2; username_exists( $name ); $n++ ) {
			$name = $base . $n;
		}
		return $name;
	}

	/** The shop's own page for choosing a password, with WordPress's one-day key. */
	private static function door( \WP_User $user, string $key ): string {
		$account = wc_get_page_id( 'myaccount' ) > 0 ? wc_get_page_permalink( 'myaccount' ) : '';
		return $account
			? add_query_arg( [ 'key' => $key, 'id' => $user->ID ], wc_get_endpoint_url( 'lost-password', '', $account ) )
			: network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' );
	}

	/** Everybody chooses a password here, also whoever had an account: that is what shows the letter was theirs. */
	private static function write( \WP_User $user ): bool {
		$shop = StoreAppApi::text( get_bloginfo( 'name' ) );
		$site = StoreApp::service();
		$key  = get_password_reset_key( $user );
		return ! is_wp_error( $key ) && wp_mail(
			$user->user_email,
			$shop . ' seni ekibine ekledi',
			sprintf( "Merhaba %1\$s,\n\n%2\$s %6\$s panelinde görevin: %3\$s.\n\nŞifreni koyup panele girmek için bu adresi aç, 1 gün geçerli:\n%4\$s\n\nSonra hep buradan girersin:\n%5\$s\n\nBu daveti beklemiyorsan e-postayı silebilirsin.", StoreAppApi::text( $user->display_name ), $shop, $site && 'manager' === self::given( $user ) ? 'Site yöneticisi' : self::DUTIES[ self::given( $user ) ][0], self::door( $user, $key ), StoreApp::url(), $site ? 'sitesinin' : 'mağazasının' )
		);
	}

	/** The person behind the address has chosen a password: the duty starts, and the panel is next. */
	public static function accept( $user ): void {
		$asked = $user instanceof \WP_User ? get_user_option( self::ASKED, $user->ID ) : null;
		if ( ! is_array( $asked ) || '' === self::given( $user ) || strtolower( $user->user_email ) !== $asked['email'] ) {
			return;
		}
		delete_user_option( $user->ID, self::ASKED );
		if ( StoreApp::active() ) {
			// On the shop's own page the new password is also the sign-in: the next page is the panel.
			$id = $user->ID;
			add_action( 'woocommerce_customer_reset_password', static function ( $done ) use ( $id ): void {
				if ( $done instanceof \WP_User && $done->ID === $id ) {
					wp_set_auth_cookie( $id );
				}
			} );
			add_filter( 'wp_redirect', static fn( $to ) => str_contains( (string) $to, 'password-reset' ) ? StoreApp::url() : $to );
		}
	}

	public static function change( \WP_REST_Request $request ) {
		$user = self::helper( (int) $request['id'] );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		if ( self::shop_only( $request['duty'] ) ) {
			return StoreAppApi::fail( 'invalid' );
		}
		update_user_option( $user->ID, self::DUTY, $request['duty'] );
		return self::listing();
	}

	public static function again( \WP_REST_Request $request ) {
		$user = self::helper( (int) $request['id'] );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		// Only while the invitation is open: this is not a way to reset somebody's password.
		$asked = get_user_option( self::ASKED, $user->ID );
		if ( ! is_array( $asked ) || ! self::on() ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		if ( strtolower( $user->user_email ) !== $asked['email'] ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		if ( $asked['at'] > time() - MINUTE_IN_SECONDS ) {
			return StoreAppApi::fail( 'team_wait', 429 );
		}
		self::ask( $user );
		return self::write( $user ) ? self::listing() : StoreAppApi::fail( 'team_mail', 500 );
	}

	public static function remove( \WP_REST_Request $request ) {
		$user = self::helper( (int) $request['id'] );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		self::dismiss( $user );
		return self::listing();
	}

	/** The account stays, as a customer's; what it has added to the shop stays too. Open sessions end at once. */
	private static function dismiss( \WP_User $user ): void {
		delete_user_option( $user->ID, 'codela_panel_access' );
		delete_user_option( $user->ID, self::DUTY );
		delete_user_option( $user->ID, self::ASKED );
		$user->remove_role( self::ROLE );
		if ( ! $user->roles ) {
			$user->add_role( 'customer' );
		}
		\WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
	}
}
