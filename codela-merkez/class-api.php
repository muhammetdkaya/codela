<?php
/** Data for Codela Nokta. Every route needs a member; the team's own ask for the site administrator. */

namespace Codela\Merkez;

use Codela\Includes\StoreAppApi;

defined( 'ABSPATH' ) || exit;

final class Api {

	public const NS = StoreAppApi::NS;

	public static function register(): void {
		$id     = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$text   = [ 'text' => [ 'type' => 'string', 'required' => true, 'maxLength' => 3000 ] ];
		$fields = [
			'name'    => [ 'type' => 'string', 'maxLength' => 120 ],
			'address' => [ 'type' => 'string', 'maxLength' => 300 ],
			'stage'   => [ 'type' => 'string', 'enum' => Shops::STAGES ],
			'email'   => [ 'type' => 'string', 'maxLength' => 200 ],
			'person'  => [ 'type' => 'string', 'maxLength' => 120 ],
			'open'    => [ 'type' => 'boolean', 'default' => false ],
			'service' => [ 'type' => 'boolean' ],
			'hosting' => [ 'type' => 'object' ],
			'domain'  => [ 'type' => 'object' ],
		];
		$kind   = [ 'type' => 'string', 'enum' => Trials::KINDS, 'default' => 'ev' ];
		$design = [ 'type' => 'string', 'enum' => [ '', ...array_keys( Designs::index() ) ], 'default' => '' ];
		self::route( 'home', 'GET', 'home' );
		self::route( 'shops', 'POST', 'shop_create', $fields, true );
		self::route( 'shops/(?P<id>\d+)', 'GET', 'shop', $id );
		self::route( 'shops/(?P<id>\d+)', 'POST', 'shop_update', $id + $fields, true );
		self::route( 'shops/(?P<id>\d+)/check', 'POST', 'shop_check', $id );
		self::route( 'shops/(?P<id>\d+)/remove', 'POST', 'shop_remove', $id, true );
		self::route( 'shops/(?P<id>\d+)/enter', 'POST', 'shop_enter', $id );
		self::route( 'shops/(?P<id>\d+)/access', 'POST', 'shop_access', $id + [ 'on' => [ 'type' => 'boolean', 'required' => true ] ] );
		self::route( 'shops/(?P<id>\d+)/rest', 'POST', 'shop_rest', $id + [ 'on' => [ 'type' => 'boolean', 'required' => true ] ] );
		self::route( 'shops/(?P<id>\d+)/drop', 'POST', 'shop_drop', $id );
		self::route( 'link', 'GET', 'link' );
		self::route( 'link', 'POST', 'link_see', [ 'address' => [ 'type' => 'string', 'required' => true, 'maxLength' => 300 ] ] );
		self::route( 'link/start', 'POST', 'link_start' );
		self::route( 'link/finish', 'POST', 'link_finish' );
		self::route( 'notices', 'GET', 'notices' );
		self::route( 'notices', 'POST', 'notices_seen', [ 'at' => [ 'type' => 'integer', 'minimum' => 0, 'required' => true ] ] );
		self::route( 'me', 'POST', 'me', [ 'letters' => [ 'type' => 'boolean', 'required' => true ] ] );
		self::route( 'mail', 'POST', 'mail' );
		self::route( 'mail/confirm', 'POST', 'mail_confirm', [ 'code' => [ 'type' => 'string', 'required' => true, 'pattern' => '^[0-9]{6}$' ] ] );
		self::route( 'open', 'POST', 'trial_open', [ 'name' => [ 'type' => 'string', 'required' => true, 'maxLength' => 120 ], 'kind' => $kind, 'design' => $design ] );
		self::route( 'ask', 'POST', 'ask', [ 'name' => [ 'type' => 'string', 'required' => true, 'maxLength' => 120 ], 'design' => $design ] );
		self::route( 'trials', 'GET', 'trials', [], true );
		self::route( 'trials', 'POST', 'trials_choose', [ 'who' => [ 'type' => 'string', 'enum' => [ 'team', 'members' ] ], 'limit' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ] ], true );
		self::route( 'front', 'GET', 'front', [], true );
		self::route( 'front', 'POST', 'front_choose', [ 'who' => [ 'type' => 'string', 'enum' => [ 'team', 'all' ], 'required' => true ] ], true );
		self::route( 'terms', 'GET', 'terms', [], true );
		self::route( 'terms', 'POST', 'terms_choose', array_fill_keys( [ 'member', 'notice' ], [ 'type' => 'integer', 'default' => 0, 'minimum' => 0 ] ), true );
		self::route( 'trials/sample', 'POST', 'trials_sample', [ 'done' => [ 'type' => 'boolean', 'default' => false ], 'kind' => $kind ], true );
		self::route( 'talks', 'GET', 'talks', [ 'filter' => [ 'type' => 'string', 'default' => 'all' ] ] );
		self::route( 'talks', 'POST', 'talk_open', $text + [ 'topic' => [ 'type' => 'string', 'default' => 'other' ], 'shop' => [ 'type' => 'integer', 'default' => 0 ] ] );
		self::route( 'talks/(?P<id>\d+)', 'GET', 'talk', $id );
		self::route( 'talks/(?P<id>\d+)', 'POST', 'talk_say', $id + $text );
		self::route( 'talks/(?P<id>\d+)/photo', 'POST', 'talk_photo', $id );
		self::route( 'talks/(?P<id>\d+)/close', 'POST', 'talk_close', $id + [ 'closed' => [ 'type' => 'boolean', 'default' => true ] ] );
	}

	private static function route( string $path, string $method, string $handler, array $args = [], bool $team = false ): void {
		register_rest_route( self::NS, '/merkez/' . $path, [
			'methods'             => $method,
			'callback'            => [ self::class, $handler ],
			'permission_callback' => static fn() => is_user_logged_in() && ( ! $team || Plugin::team() ),
			'args'                => $args,
		] );
	}

	private static function missing(): \WP_Error {
		return StoreAppApi::fail( 'missing', 404 );
	}

	/** The team's list, or the customer's one store with everything on its first page. */
	public static function home(): array {
		$shops = Shops::all();
		$team  = Plugin::team();
		return [
			'talks' => Talks::fresh(),
			'fresh' => Care::fresh(),
			'shops' => array_map( [ Shops::class, 'row' ], $shops ),
			'shop'  => ! $team && 1 === count( $shops ) ? Shops::detail( $shops[0] ) : null,
			'open'  => Trials::may_open(),
			'link'  => Links::may(),
		];
	}

	public static function shop( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		return $shop ? Shops::detail( $shop ) : self::missing();
	}

	public static function shop_create( \WP_REST_Request $request ) {
		$shop = Shops::save( null, $request );
		return is_wp_error( $shop ) ? $shop : new \WP_REST_Response( Shops::detail( $shop ), 201 );
	}

	public static function shop_update( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		$shop = $shop ? Shops::save( $shop, $request ) : self::missing();
		return is_wp_error( $shop ) ? $shop : Shops::detail( $shop );
	}

	public static function shop_check( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		if ( ! $shop ) {
			return self::missing();
		}
		Shops::check( $shop->ID );
		return Shops::detail( $shop );
	}

	public static function shop_remove( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		if ( ! $shop ) {
			return self::missing();
		}
		// A trial store lives here: its tables and files go with its record.
		if ( Trials::of( $shop->ID ) && ! Trials::remove( $shop->ID ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		return [ 'removed' => (bool) wp_trash_post( $shop->ID ) ];
	}

	/* ------------------------------------------------------------ Trial stores */

	/** The code that proves the address, and the answer to it. */
	public static function mail() {
		return Mail::send();
	}

	public static function mail_confirm( \WP_REST_Request $request ) {
		return Mail::confirm( (string) $request['code'] );
	}

	public static function trial_open( \WP_REST_Request $request ) {
		return Trials::open( (string) $request['name'], (string) $request['kind'], (string) $request['design'] );
	}

	/** "Hizmet veriyorum": no trial, an offer. */
	public static function ask( \WP_REST_Request $request ) {
		$shop = Shops::ask( (string) $request['name'], Designs::firm( (string) $request['design'] ) );
		return is_wp_error( $shop ) ? $shop : new \WP_REST_Response( Shops::detail( $shop ), 201 );
	}

	/** The owner's own word, never the team's: whether Codela may come in. */
	public static function shop_access( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		if ( ! $shop || ! Care::mine( $shop->ID ) ) {
			return self::missing();
		}
		Care::allow( $shop->ID, (bool) $request['on'] );
		return Shops::detail( $shop );
	}

	/** Closes a trial store, or opens it again while its days last. A store of its own hosting is closed by talking to us. */
	public static function shop_rest( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		if ( ! $shop || ! Care::mine( $shop->ID ) || ! Trials::of( $shop->ID ) ) {
			return self::missing();
		}
		return Trials::rest( $shop->ID, (bool) $request['on'] ) ? Shops::detail( $shop ) : StoreAppApi::fail( 'late', 409 );
	}

	/* ------------------------------------------------------------ A site the member already has */

	private static function closed(): \WP_Error {
		return StoreAppApi::fail( 'closed', 403 );
	}

	public static function link() {
		return Links::may() ? Links::state() : self::closed();
	}

	public static function link_see( \WP_REST_Request $request ) {
		return Links::may() ? Links::see( (string) $request['address'] ) : self::closed();
	}

	public static function link_start() {
		return Links::may() ? Links::start() : self::closed();
	}

	public static function link_finish() {
		$shop = Links::may() ? Links::finish() : self::closed();
		return is_wp_error( $shop ) ? $shop : new \WP_REST_Response( Shops::detail( $shop ), 201 );
	}

	public static function shop_drop( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		return $shop && Links::drop( $shop->ID ) ? [ 'removed' => true ] : self::missing();
	}

	public static function notices(): array {
		return Care::notices();
	}

	public static function notices_seen( \WP_REST_Request $request ): array {
		return [ 'fresh' => Care::looked( (int) $request['at'] ) ];
	}

	public static function me( \WP_REST_Request $request ): array {
		return [ 'letters' => ! Care::quiet( get_current_user_id(), ! $request['letters'] ) ];
	}

	/** The owner, or the team while the owner lets it in. */
	public static function shop_enter( \WP_REST_Request $request ) {
		$shop = Shops::get( (int) $request['id'] );
		$go   = $shop ? Trials::pass( $shop->ID ) : '';
		return '' === $go ? self::missing() : [ 'go' => $go ];
	}

	public static function trials(): array {
		return Trials::status();
	}

	public static function trials_choose( \WP_REST_Request $request ) {
		$done = Trials::choose( $request );
		return is_wp_error( $done ) ? $done : Trials::status();
	}

	public static function front(): array {
		return Front::status();
	}

	public static function front_choose( \WP_REST_Request $request ) {
		return Front::choose( $request );
	}

	public static function terms(): array {
		return Terms::status();
	}

	public static function terms_choose( \WP_REST_Request $request ) {
		return Terms::choose( $request );
	}

	public static function trials_sample( \WP_REST_Request $request ) {
		return $request['done'] ? Trials::sample_done( (string) $request['kind'] ) : Trials::sample_start( (string) $request['kind'] );
	}

	public static function talks( \WP_REST_Request $request ): array {
		return [ 'rows' => Talks::rows( [ 'closed' => 'closed' === $request['filter'] ] ) ];
	}

	public static function talk( \WP_REST_Request $request ) {
		$talk = Talks::get( (int) $request['id'] );
		return $talk ? Talks::detail( $talk ) : self::missing();
	}

	/** A customer writes about their own store; the team writes to a store's owner. */
	public static function talk_open( \WP_REST_Request $request ) {
		$shop     = (int) $request['shop'] ? Shops::get( (int) $request['shop'] ) : null;
		$customer = Plugin::team() ? ( $shop ? Shops::owner( $shop->ID ) : 0 ) : get_current_user_id();
		if ( (int) $request['shop'] && ! $shop || ! $customer ) {
			return self::missing();
		}
		// One person cannot fill the team's list: a new talk waits a little after the last one.
		$wait = 'codela_merkez_talk_' . get_current_user_id();
		if ( ! Plugin::team() && get_transient( $wait ) ) {
			return StoreAppApi::fail( 'slow', 429 );
		}
		$talk = Talks::open( $shop, $customer, (string) $request['topic'], (string) $request['text'] );
		if ( is_wp_error( $talk ) ) {
			return $talk;
		}
		set_transient( $wait, 1, 30 );
		return new \WP_REST_Response( Talks::detail( $talk ), 201 );
	}

	public static function talk_say( \WP_REST_Request $request ) {
		$talk = Talks::get( (int) $request['id'] );
		$talk = $talk ? Talks::say( $talk, (string) $request['text'] ) : self::missing();
		return is_wp_error( $talk ) ? $talk : Talks::detail( $talk );
	}

	/** A photo is a message of its own; more than a talk needs is not taken. */
	public static function talk_photo( \WP_REST_Request $request ) {
		$talk = Talks::get( (int) $request['id'] );
		if ( ! $talk ) {
			return self::missing();
		}
		if ( count( Talks::photos( $talk->ID ) ) >= Photos::EACH ) {
			return StoreAppApi::fail( 'photos', 409 );
		}
		$file = (array) ( $request->get_file_params()['photo'] ?? [] );
		$from = empty( $file['error'] ) && is_string( $file['tmp_name'] ?? null ) && is_uploaded_file( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$name = Photos::keep( $from );
		$talk = is_wp_error( $name ) ? $name : Talks::say( $talk, '', $name );
		return is_wp_error( $talk ) ? $talk : Talks::detail( $talk );
	}

	public static function talk_close( \WP_REST_Request $request ) {
		$talk = Talks::get( (int) $request['id'] );
		if ( ! $talk ) {
			return self::missing();
		}
		Talks::close( $talk, (bool) $request['closed'] );
		return Talks::detail( $talk );
	}
}
