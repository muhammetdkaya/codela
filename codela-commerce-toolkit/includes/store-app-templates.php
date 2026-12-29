<?php
/** Customer messages use the same settings and delivery rules as their modules. This screen never sends a message. */
namespace Codela\Includes;

use Codela\Modules\Notifications\Module as Notifications;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppTemplates {
	private const EVENTS = [ 'processing', 'on-hold', 'shipped', 'completed', 'cancelled', 'refunded' ];
	private const SOURCES = [ 'reminder' => 'payment-reminder', 'cart' => 'cart-recovery', 'review' => 'review-request', 'cargo' => 'cargo-tracking', 'delay' => 'delay-monitor' ];
	private const NEED = [ 'cart' => 'recovery_link', 'review' => 'review_url', 'reminder' => 'payment_url' ];

	public static function register(): void {
		StoreAppApi::route( 'settings/templates', 'GET', 'page', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'settings/templates', 'POST', 'save', StorePanel::CAP, [
			'item' => [ 'type' => 'string', 'required' => true ],
			'channels' => [ 'type' => 'object', 'required' => true ],
		], self::class );
	}

	public static function available(): bool {
		if ( StoreAppTeam::duty() ) {
			return false;
		}
		$phone = codela_is_module_active( 'sms' ) || codela_is_module_active( 'whatsapp' );
		foreach ( [ 'order-notifications', ...array_values( self::SOURCES ) ] as $slug ) {
			if ( ! $phone && in_array( $slug, [ 'order-notifications', 'cargo-tracking' ], true ) ) {
				continue;
			}
			if ( codela_is_module_active( $slug ) && ! StoreAppTune::paused( $slug ) ) {
				return true;
			}
		}
		return false;
	}

	/** No connection details, admin texts, customer data or other module settings in this response. */
	public static function page(): array {
		$items = [];
		$ways = array_filter( [ 'whatsapp', 'sms' ], 'codela_is_module_active' );
		if ( $ways && codela_is_module_active( 'order-notifications' ) && StoreAppTune::module( 'notifications' ) ) {
			$set = Notifications::get_order_notification_settings();
			foreach ( self::EVENTS as $id ) {
				$event = 'status_' . $id;
				foreach ( $ways as $way ) {
					$items[ $id ][ $way ] = [
						'on' => ! empty( $set['notify_customer'][ $way ] ) && in_array( $event, $set['enabled_events'][ $way ], true ),
						'text' => (string) ( $set['templates'][ $way ][ $event ] ?? '' ),
					];
				}
			}
		}
		foreach ( self::SOURCES as $id => $slug ) {
			if ( ! codela_is_module_active( $slug ) || StoreAppTune::paused( $slug ) ) {
				continue;
			}
			$module = StoreAppTune::module( $slug );
			if ( ! $module ) {
				continue;
			}
			$set = $module->get_settings();
			foreach ( $ways as $way ) {
				$items[ $id ][ $way ] = [ 'on' => ! empty( $set[ self::flag( $id, $way ) ] ), 'text' => (string) ( $set[ $way . '_msg' ] ?? '' ) ];
			}
			if ( 'cargo' !== $id ) {
				$text = (string) ( $set['email_body'] ?? '' );
				$drawn = (bool) preg_match( '/<[a-z][^>]*>/i', $text );
				$items[ $id ]['email'] = [
					'on' => ! empty( $set['email_enabled'] ), 'subject' => (string) ( $set['email_subject'] ?? '' ),
					'text' => $drawn ? '' : $text, 'drawn' => $drawn, 'muted' => ! StoreAppModules::mail_works(),
				];
			}
		}
		return [ 'items' => $items ];
	}

	private static function flag( string $id, string $way ): string {
		return 'cargo' === $id ? 'notify_' . $way : $way . '_enabled';
	}

	public static function save( \WP_REST_Request $request ) {
		$id = $request['item'];
		$list = self::page()['items'][ $id ] ?? null;
		if ( ! $list ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$sent = (array) $request['channels'];
		if ( ! $sent || array_diff_key( $sent, $list ) ) {
			return StoreAppApi::fail( 'invalid' );
		}
		$updates = [];
		foreach ( $sent as $way => $change ) {
			$mail = 'email' === $way;
			$drawn = ! empty( $list[ $way ]['drawn'] );
			if ( ! is_array( $change ) || ! is_bool( $change['on'] ?? null ) || array_diff( array_keys( $change ), $mail ? [ 'on', 'text', 'subject' ] : [ 'on', 'text' ] )
				|| ! is_string( $change['text'] ?? null ) || mb_strlen( $change['text'] ) > 2000
				|| ( $mail && ( ! is_string( $change['subject'] ?? null ) || mb_strlen( $change['subject'] ) > 200 ) ) ) {
				return StoreAppApi::fail( 'invalid' );
			}
			$text = sanitize_textarea_field( $change['text'] );
			$subject = $mail ? sanitize_text_field( $change['subject'] ) : '';
			$no_link = isset( self::NEED[ $id ] ) && ! str_contains( $text, '{' . self::NEED[ $id ] . '}' );
			$incomplete = ( $mail && '' === $subject ) || ( ! $drawn && ( '' === $text || $no_link ) );
			if ( ( $drawn && '' !== $text ) || ( $change['on'] && $incomplete ) ) {
				return StoreAppApi::fail( 'invalid' );
			}
			$updates[ $way ] = [ 'on' => $change['on'], 'text' => $text, 'subject' => $subject ];
		}
		if ( in_array( $id, self::EVENTS, true ) ) {
			$set = Notifications::get_order_notification_settings();
			$event = 'status_' . $id;
			foreach ( $updates as $way => $change ) {
				if ( '' !== $change['text'] ) {
					$set['templates'][ $way ][ $event ] = $change['text'];
				}
				if ( $change['on'] === $list[ $way ]['on'] ) {
					continue;
				}
				// A disabled channel may have several preselected events. Do not start sending those.
				$events = $set['enabled_events'][ $way ];
				if ( empty( $set['notify_customer'][ $way ] ) ) {
					$events = array_intersect( $events, [ 'new_order' ] );
				}
				$set['enabled_events'][ $way ] = array_values( array_unique( $change['on'] ? array_merge( $events, [ $event ] ) : array_diff( $events, [ $event ] ) ) );
				$set['notify_customer'][ $way ] = (int) (bool) array_diff( $set['enabled_events'][ $way ], [ 'new_order' ] );
			}
			Notifications::save_sanitized_order_notification_settings( $set );
		} else {
			$values = [];
			foreach ( $updates as $way => $change ) {
				$values[ self::flag( $id, $way ) ] = (int) $change['on'];
				if ( 'email' === $way ) {
					$values['email_subject'] = $change['subject'];
					if ( ! $list[ $way ]['drawn'] ) {
						$values['email_body'] = $change['text'];
					}
				} else {
					$values[ $way . '_msg' ] = $change['text'];
				}
			}
			$module = StoreAppTune::module( self::SOURCES[ $id ] );
			if ( 'cargo' === $id ) {
				$module->panel_messages( $values );
			} elseif ( '' !== $module->panel_change( $values ) ) {
				return StoreAppApi::fail( 'failed', 500 );
			}
		}
		$fresh = self::page();
		foreach ( $updates as $way => $wanted ) {
			$got = $fresh['items'][ $id ][ $way ] ?? [];
			if ( ( $got['on'] ?? null ) !== $wanted['on'] || ( 'email' === $way && $got['subject'] !== $wanted['subject'] )
				|| ( '' !== $wanted['text'] && str_replace( "\r\n", "\n", $got['text'] ) !== str_replace( "\r\n", "\n", $wanted['text'] ) ) ) {
				return StoreAppApi::fail( 'failed', 500 );
			}
		}
		return $fresh;
	}
}
