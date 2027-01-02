<?php
/**
 * Whether the address of a membership is really the member's own. Nobody opens a store, asks for an offer or brings a
 * site under somebody else's address: a code goes there once, and the address is known from then on. It is the address
 * that is kept, so a changed one is asked again. Who came with Google, set a password from our letter or followed
 * WooCommerce's own link has proved it already.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreAppApi;

defined( 'ABSPATH' ) || exit;

final class Mail {

	private const KNOWN = '_cdl_mail_known';
	private const CODE  = '_cdl_mail_code';
	private const LIFE  = 10 * MINUTE_IN_SECONDS;
	/** Wrong answers one code takes, seconds between two letters, letters a day. */
	private const TRIES = 5;
	private const PAUSE = 60;
	private const DAILY = 6;

	public static function register(): void {
		add_action( 'password_reset', static fn( $user ) => $user instanceof \WP_User && self::learn( $user->ID ) );
		add_action( 'woocommerce_customer_email_verified', static fn( $user ) => self::learn( (int) $user ) );
		// A membership Google's sign-in makes carries the address Google vouches for; one that is only linked may have another.
		add_action( 'login_form_googlesitekit_auth', static fn() => add_action( 'user_register', static fn( $user ) => self::learn( (int) $user ), 99 ), 1 );
	}

	private static function address( int $user ): string {
		$data = get_userdata( $user );
		return $data ? strtolower( $data->user_email ) : '';
	}

	/** The code is spent; the letters of the day still count, or proving one's own address would buy six more to strangers. */
	private static function learn( int $user ): bool {
		$kept = (array) get_user_meta( $user, self::CODE, true );
		if ( ! empty( $kept['sent'] ) ) {
			update_user_meta( $user, self::CODE, [ 'sent' => $kept['sent'] ] );
		}
		return (bool) update_user_meta( $user, self::KNOWN, self::address( $user ) );
	}

	/** May this person act under their address? The team is known by its work. */
	public static function known(): bool {
		$user = get_current_user_id();
		$mail = self::address( $user );
		return Plugin::team() || '' !== $mail && $mail === (string) get_user_meta( $user, self::KNOWN, true );
	}

	public static function forget( int $user ): void {
		delete_user_meta( $user, self::KNOWN );
		delete_user_meta( $user, self::CODE );
	}

	/** One at a time for a person: taps that come together never count as one try. @return array|\WP_Error */
	private static function alone( callable $work ) {
		global $wpdb;
		$lock = $wpdb->prefix . 'codela_mail_' . get_current_user_id();
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return StoreAppApi::fail( 'mail_wait', 409 );
		}
		try {
			wp_cache_delete( get_current_user_id(), 'user_meta' ); // What the one before us wrote.
			return $work();
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	private static function seal( string $code, int $user ): string {
		return hash_hmac( 'sha256', $code . '|' . $user . '|' . self::address( $user ), wp_salt( 'auth' ) );
	}

	/** Sends a code, or tells how long until another may go. `again`: seconds. @return array|\WP_Error */
	public static function send() {
		if ( self::known() ) {
			return [ 'known' => true, 'again' => 0 ];
		}
		return self::alone( static function () {
			$user = wp_get_current_user();
			$kept = (array) get_user_meta( $user->ID, self::CODE, true );
			$sent = array_values( array_filter( (array) ( $kept['sent'] ?? [] ), static fn( $at ) => $at > time() - DAY_IN_SECONDS ) );
			$rest = $sent ? max( $sent ) + self::PAUSE - time() : 0;
			// The page was opened again, or the address was changed a moment ago: the letter that went is still the one.
			if ( $rest > 0 ) {
				return [ 'known' => false, 'again' => $rest ];
			}
			if ( count( $sent ) >= self::DAILY ) {
				return StoreAppApi::fail( 'mail_most', 429 );
			}
			// The member's own name stays out of it: a letter to a stranger must not carry words the sender chose.
			$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
			if ( ! wp_mail( $user->user_email, $code . ' Codela doğrulama kodun', "Merhaba,\n\nDoğrulama kodun: $code\n\nKodu açık olan Codela sayfasına yaz. 10 dakika geçerlidir.\nBunu sen istemediysen bir şey yapman gerekmez.\n\nCodela" ) ) {
				return StoreAppApi::fail( 'mail_send', 502 );
			}
			update_user_meta( $user->ID, self::CODE, [ 'seal' => self::seal( $code, $user->ID ), 'until' => time() + self::LIFE, 'tries' => 0, 'sent' => [ ...$sent, time() ] ] );
			return [ 'known' => false, 'again' => self::PAUSE ];
		} );
	}

	/** @return array|\WP_Error */
	public static function confirm( string $code ) {
		if ( self::known() ) {
			return [ 'known' => true ];
		}
		return self::alone( static function () use ( $code ) {
			$user = get_current_user_id();
			$kept = (array) get_user_meta( $user, self::CODE, true );
			if ( empty( $kept['seal'] ) || $kept['until'] < time() || $kept['tries'] >= self::TRIES ) {
				return StoreAppApi::fail( 'mail_old', 409 );
			}
			if ( ! hash_equals( $kept['seal'], self::seal( $code, $user ) ) ) {
				update_user_meta( $user, self::CODE, [ 'tries' => $kept['tries'] + 1 ] + $kept );
				return StoreAppApi::fail( $kept['tries'] + 1 >= self::TRIES ? 'mail_old' : 'mail_code' );
			}
			self::learn( $user );
			return [ 'known' => true ];
		} );
	}
}
