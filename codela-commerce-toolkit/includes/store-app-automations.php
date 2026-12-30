<?php
/** A projection of Flowboard. No parallel scheduler, delivery code or second settings record. */
namespace Codela\Includes;

use Codela\Core\ModuleRegistry;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class StoreAppAutomations {
	private const OPTION = 'codela_canvas_state';
	// Event, recipient, feature, template, transition. One filter per order status.
	private const EVENTS = [
		'sepet'       => [ 'cart.abandoned', 'customer', 'cart-recovery', 'cart' ],
		'sepet-dondu' => [ 'cart.recovered' ],
		'yeni'        => [ 'order.created', 'admin' ],
		'bekliyor'    => [ 'order.status_changed', 'customer', '', 'on-hold', 'on-hold' ],
		'hazirlaniyor'=> [ 'order.status_changed', 'customer', '', 'processing', 'processing' ],
		'kargoda'     => [ 'order.status_changed', 'customer', '', 'shipped', 'kargoda' ],
		'teslim'      => [ 'order.completed', 'customer', '', 'completed' ],
		'iptal'       => [ 'order.cancelled', 'customer', '', 'cancelled' ],
		'iade'        => [ 'order.refunded', 'customer', '', 'refunded' ],
		'supheli'     => [ 'fraud.flagged', 'admin', 'fraud' ],
		'takip'       => [ 'cargo.tracking_saved', 'customer', 'cargo-tracking', 'cargo' ],
		'gecikme'     => [ 'delay.detected', 'customer', 'delay-monitor', 'delay' ],
		'yorum'       => [ 'review.request_due', 'customer', 'review-request', 'review' ],
		'odeme'       => [ 'payment.overdue', 'customer', 'payment-reminder', 'reminder' ],
		'havale'      => [ 'eft.request_created', 'admin', 'eft-notify' ],
		'onay'        => [ 'eft.request_approved', 'admin', 'eft-notify' ],
		'teklif'      => [ 'quote.created' ],
		'mesaj'       => [ 'support.ticket_created', 'admin', 'helpdesk' ],
		'cevap'       => [ 'support.ticket_replied', 'customer', 'helpdesk' ],
		'azaldi'      => [ 'stock.low', 'admin', 'stock-alert' ],
		'bitti'       => [ 'stock.out', 'admin', 'stock-alert' ],
	];
	public const MESSAGES = [
		'havale' => [ 'admin_email_subject', 'admin_email_body', 'admin_whatsapp_msg', 'admin_sms_msg' ],
		'azaldi' => [ 'email_subject_low', 'email_body_low', 'whatsapp_msg_low', 'sms_msg_low' ],
		'bitti' => [ 'email_subject_nostock', 'email_body_nostock', 'whatsapp_msg_nostock', 'sms_msg_nostock' ],
		'gecikme' => [ 'notify_admin_email', 'admin_email', 'admin_email_subject', 'notify_admin_whatsapp', 'notify_admin_sms' ],
	];
	private const MAIL = [
		'yeni' => 'new_order', 'bekliyor' => 'customer_on_hold_order', 'hazirlaniyor' => 'customer_processing_order',
		'teslim' => 'customer_completed_order', 'iade' => 'customer_refunded_order',
	];
	private const OWN = [ 'sepet', 'yorum', 'odeme', 'gecikme' ];
	private const WAYS = [ 'email', 'sms', 'whatsapp' ];

	public static function register(): void {
		$path = 'settings/automations';
		StoreAppApi::route( $path, 'GET', 'page', StorePanel::CAP, [], self::class );
		StoreAppApi::route( $path, 'POST', 'change', StorePanel::CAP, [
			'key'      => [ 'type' => 'string', 'enum' => array_keys( self::EVENTS ), 'required' => true ],
			'op'       => [ 'type' => 'string', 'enum' => [ 'new', 'add', 'remove', 'delay', 'channel', 'text', 'power', 'messages' ], 'required' => true ],
			'revision' => [ 'type' => 'string', 'required' => true ],
			'fields'   => [ 'type' => 'object' ],
			'way'      => [ 'type' => 'string', 'enum' => self::WAYS ],
			'kind'     => [ 'type' => 'string', 'enum' => [ 'bekle', 'sana', 'musteri', 'not', 'durum', 'servis' ] ],
			'on'       => [ 'type' => 'boolean' ],
			'step'     => [ 'type' => 'string' ],
			'text'     => [ 'type' => 'string', 'maxLength' => 2000 ],
		], self::class );
	}

	/** Reading a closed board must not start it or run its migrations. */
	private static function graph(): array {
		$raw = get_option( self::OPTION, null );
		$state = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! $raw ) {
			$state = StoreAppTune::module( 'webhooks' )?->get_runtime_canvas_seed();
		}
		return is_array( $state['nodes'] ?? null ) && is_array( $state['edges'] ?? null ) ? $state : [];
	}

	private static function flag( string $key, string $way ): string {
		return match ( $key ) {
			'mesaj', 'havale', 'supheli' => 'notify_admin_' . $way,
			'cevap' => 'notify_customer_' . $way,
			'azaldi', 'bitti' => $way . '_enabled',
			default => '',
		};
	}

	/** A native send is one card, even when Flowboard displays three parallel channel nodes. */
	private static function native( string $key, array $items ): array {
		[ , $to, $slug, $template ] = self::EVENTS[ $key ] + [ 1 => '', 2 => '', 3 => '' ];
		if ( ! $to ) { return []; }
		$module = $slug ? StoreAppTune::module( $slug ) : null;
		$set = $module ? $module->get_settings() : [];
		$ways = [];
		foreach ( self::WAYS as $way ) {
			$flag = self::flag( $key, $way );
			if ( isset( $items[ $template ][ $way ] ) ) {
				$ways[ $way ] = $items[ $template ][ $way ]['on'];
			} elseif ( $flag && array_key_exists( $flag, $set ) ) {
				$ways[ $way ] = ! empty( $set[ $flag ] );
			}
		}
		if ( isset( self::MAIL[ $key ] ) ) {
			$mail = (array) get_option( 'woocommerce_' . self::MAIL[ $key ] . '_settings', [] );
			$ways['email'] = 'yes' === ( $mail['enabled'] ?? 'yes' );
		}
		$steps = [];
		$delay = match ( $key ) {
			'sepet' => (int) ( $set['delay_minutes'] ?? 0 ),
			'odeme' => (int) ( $set['reminders'][0]['hours'] ?? 0 ) * 60,
			'gecikme' => (int) ( $set['delay_days'] ?? 0 ) * 1440,
			'yorum' => (int) ( $set['delay_days'] ?? 0 ) * 1440,
			default => 0,
		};
		if ( $delay ) { $steps[] = [ 'kind' => 'bekle', 'minutes' => $delay, 'native' => true ]; }
		$steps[] = [
			'kind' => 'admin' === $to ? 'sana' : 'musteri', 'native' => true, 'ways' => $ways,
			'template' => isset( $items[ $template ] ) ? $template : '',
			'text' => (string) ( $items[ $template ]['email']['text'] ?? $items[ $template ]['sms']['text'] ?? '' ),
		];
		return $steps;
	}

	/** Resolve one trigger or status filter. Leave branching graphs and unrecognised nodes read-only. */
	private static function project( array $state ): array {
		$nodes = array_column( $state['nodes'], null, 'id' );
		$next = $incoming = $triggers = [];
		foreach ( $state['edges'] as $edge ) {
			$next[ $edge['from'] ][] = $edge['to'];
			$incoming[ $edge['to'] ][] = $edge['from'];
		}
		foreach ( $nodes as $node ) {
			if ( 'trigger' === $node['type'] ) { $triggers[ $node['event'] ][] = $node['id']; }
		}
		$items = StoreAppTemplates::page()['items'];
		$flows = [];
		foreach ( self::EVENTS as $key => $spec ) {
			[ $event, , $slug, , $status ] = $spec + [ 2 => '', 4 => '' ];
			$roots = $triggers[ $event ] ?? [];
			$trigger = $roots[0] ?? '';
			$root = $trigger;
			$locked = count( $roots ) > 1;
			if ( $status ) {
				foreach ( $next[ $trigger ] ?? [] as $child ) {
					if ( 'filter' !== ( $nodes[ $child ]['type'] ?? '' ) || ! in_array( $nodes[ $child ]['to_status'] ?? '', [ 'on-hold', 'processing', 'kargoda' ], true ) ) { $locked = true; }
				}
				$filters = array_values( array_filter( $next[ $trigger ] ?? [], static fn( $id ) =>
					'filter' === ( $nodes[ $id ]['type'] ?? '' ) && $status === ( $nodes[ $id ]['to_status'] ?? '' )
				) );
				$root = $filters[0] ?? '';
				$locked = $locked || 1 !== count( $filters ) || ! empty( $nodes[ $root ]['from_status'] );
			}
			$steps = self::native( $key, $items );
			$at = $root;
			$seen = [];
			$tail = $at;
			while ( $at && ! isset( $seen[ $at ] ) ) {
				$seen[ $at ] = true;
				$children = [];
				foreach ( $next[ $at ] ?? [] as $id ) {
					$n = $nodes[ $id ] ?? [];
					if ( 'seed' === ( $n['source'] ?? '' ) && 'action_internal' === $n['type'] ) {
						if ( ! empty( $next[ $id ] ) || count( $incoming[ $id ] ) > 1 ) { $locked = true; }
						continue;
					}
					if ( count( $incoming[ $id ] ) > 1 || isset( $seen[ $id ] ) ) { $locked = true; }
					$children[] = $id;
				}
				if ( ! $children ) { break; }
				$wait = '';
				$cards = [];
				foreach ( $children as $id ) {
					$n = $nodes[ $id ] ?? [];
					$type = $n['type'] ?? '';
					if ( 'action_wait' === $type ) {
						if ( $wait ) { $locked = true; }
						$wait = $id;
						continue;
					}
					if ( ! empty( $next[ $id ] ) ) { $locked = true; }
					if ( 'action_internal' === $type && 'canvas' === ( $n['source'] ?? '' ) && in_array( $n['channel'], self::WAYS, true ) ) {
						$kind = 'admin' === $n['recipient_type'] ? 'sana' : 'musteri';
						$idx = $cards[ $kind ] ?? count( $steps );
						if ( isset( $steps[ $idx ]['ways'][ $n['channel'] ] ) || isset( $steps[ $idx ] ) && $steps[ $idx ]['text'] !== $n['message'] ) { $locked = true; }
						$cards[ $kind ] = $idx;
						$steps[ $idx ] ??= [ 'kind' => $kind, 'id' => $id, 'text' => $n['message'], 'ways' => [], 'ids' => [] ];
						$steps[ $idx ]['ways'][ $n['channel'] ] = ! empty( $n['enabled'] );
						$steps[ $idx ]['ids'][] = $id;
					} else {
						$kind = [ 'action_order_note' => 'not', 'action_order_status' => 'durum', 'action_external' => 'servis' ][ $type ] ?? '';
						if ( ! $kind || 'canvas' !== ( $n['source'] ?? '' ) || 'servis' === $kind && ! current_user_can( 'manage_options' ) ) { $locked = true; }
						$steps[] = [ 'id' => $id, 'kind' => $kind ?: 'other' ];
					}
				}
				if ( $wait ) {
					$steps[] = [ 'id' => $wait, 'kind' => 'bekle', 'minutes' => (int) $nodes[ $wait ]['delay_minutes'] ];
					$tail = $wait;
				}
				if ( count( $children ) > 1 && ( $wait || count( $cards ) !== 1 || count( $children ) !== count( end( $steps )['ids'] ?? [] ) ) ) { $locked = true; }
				$at = $wait;
			}
			$active = ! $slug || codela_is_module_active( $slug ) && ! StoreAppTune::paused( $slug );
			$messages = [];
			if ( $active && ! $locked && isset( self::MESSAGES[ $key ] ) ) {
				$source = StoreAppTune::module( $slug );
				$messages = array_intersect_key( $source ? $source->get_settings() : [], array_flip( self::MESSAGES[ $key ] ) );
			}
			$flows[ $key ] = [
				'messages' => $messages,
				'root' => $root, 'tail' => $tail, 'steps' => $steps, 'locked' => $locked,
				'module' => $slug, 'active' => $active, 'own' => in_array( $key, self::OWN, true ),
				'on' => $active && ( ! $root || ! empty( $nodes[ $root ]['enabled'] ) && ! empty( $nodes[ $trigger ]['enabled'] ) ),
				'exists' => (bool) $steps || 'canvas' === ( $nodes[ $root ]['source'] ?? '' ),
			];
		}
		return $flows;
	}

	public static function page() {
		if ( StoreAppTeam::duty() ) { return StoreAppApi::fail( 'forbidden', 403 ); }
		$state = self::graph();
		if ( ! $state ) { return StoreAppApi::fail( 'failed', 409 ); }
		$flows = self::project( $state );
		$items = StoreAppTemplates::page()['items'];
		$both = false;
		foreach ( $items['cargo'] ?? [] as $way => $row ) {
			$both = $both || $row['on'] && ! empty( $items['shipped'][ $way ]['on'] );
		}
		return [
			'flows' => $flows, 'both' => $both, 'canvas' => codela_is_module_active( 'webhooks' ),
			'connected' => array_values( array_filter( self::WAYS, 'codela_is_module_active' ) ),
			'revision' => self::revision(),
		];
	}

	private static function revision(): string {
		return wp_hash( wp_json_encode( [ get_option( self::OPTION ), get_option( 'codela_active_modules' ) ] ) );
	}

	private static function native_channel( string $key, string $way, bool $on ) {
		$spec = self::EVENTS[ $key ];
		$template = $spec[3] ?? '';
		$entry = StoreAppTemplates::page()['items'][ $template ][ $way ] ?? null;
		if ( $entry ) {
			$request = new \WP_REST_Request();
			$request['item'] = $template;
			$request['channels'] = [ $way => [ 'on' => $on ] + array_intersect_key( $entry, [ 'text' => 1, 'subject' => 1 ] ) ];
			$result = StoreAppTemplates::save( $request );
			return is_wp_error( $result ) ? $result : self::page();
		}
		if ( 'email' === $way && isset( self::MAIL[ $key ] ) ) {
			$option = 'woocommerce_' . self::MAIL[ $key ] . '_settings';
			update_option( $option, [ 'enabled' => $on ? 'yes' : 'no' ] + (array) get_option( $option, [] ) );
			return self::page();
		}
		$flag = self::flag( $key, $way );
		$module = $flag ? StoreAppTune::module( $spec[2] ) : null;
		if ( ! $module || ! $module->panel_channel( $flag, $on ) ) { return StoreAppApi::fail( 'invalid' ); }
		return self::page();
	}

	private static function append( array &$state, string $parent, array $fields ): void {
		$from = array_column( $state['nodes'], null, 'id' )[ $parent ];
		$id = 'n_' . wp_generate_uuid4();
		$state['nodes'][] = $fields + [
			'id' => $id, 'enabled' => 1, 'source' => 'canvas', 'group_key' => $from['group_key'] ?? 'orders',
			'x' => (int) ( $from['x'] ?? 120 ) + 380, 'y' => (int) ( $from['y'] ?? 120 ) + 150,
		];
		$state['edges'][] = [ 'id' => 'e_' . wp_generate_uuid4(), 'from' => $parent, 'to' => $id ];
	}

	public static function change( \WP_REST_Request $request ) {
		if ( StoreAppTeam::duty() ) { return StoreAppApi::fail( 'forbidden', 403 ); }
		$conflict = StoreAppApi::fail( 'changed', 409 );
		$invalid = StoreAppApi::fail( 'invalid' );
		if ( ! hash_equals( self::revision(), $request['revision'] ) ) { return $conflict; }
		$state = self::graph();
		if ( ! $state || count( array_unique( array_column( $state['nodes'], 'id' ) ) ) !== count( $state['nodes'] ) ) { return $conflict; }
		$key = $request['key'];
		$op = $request['op'];
		$way = (string) $request['way'];
		$kind = (string) $request['kind'];
		$flow = self::project( $state )[ $key ];
		$steps = $flow['steps'];
		$root = $flow['root'];
		$index = array_flip( array_column( $state['nodes'], 'id' ) );
		$step = array_column( array_filter( $steps, static fn( $s ) => isset( $s['id'] ) ), null, 'id' )[ (string) $request['step'] ] ?? [];
		$on = $request['on'];
		if ( $flow['locked'] || ( 'new' === $op ) === $flow['exists'] ) { return $conflict; }
		if ( 'messages' === $op ) {
			$fields = (array) $request['fields'];
			if ( ! $fields || array_diff_key( $fields, $flow['messages'] ) || array_filter( $fields, static fn( $v ) => ! is_scalar( $v ) || strlen( (string) $v ) > 32000 ) ) { return $invalid; }
			$module = StoreAppTune::module( $flow['module'] );
			return $module && $module->change_messages( $key, $fields ) ? self::page() : $invalid;
		}
		if ( 'channel' === $op && ! $request['step'] ) {
			if ( ! $flow['active'] || ! $way || ! is_bool( $on ) ) { return $invalid; }
			return self::native_channel( $key, $way, $on );
		}
		if ( 'power' === $op && is_bool( $on ) && ( $flow['own'] || ! $flow['active'] && $on ) ) {
			$r = new \WP_REST_Request();
			$r['slug'] = $flow['module'];
			$r['on'] = $on;
			$result = StoreAppModules::turn( $r );
			return is_wp_error( $result ) ? $result : self::page();
		}
		if ( ! $root || ! $flow['active'] || ! $flow['on'] && ! in_array( $op, [ 'power', 'new' ], true ) ) { return $conflict; }
		if ( 'new' === $op ) {
			$state['nodes'][ $index[ $root ] ]['source'] = 'canvas';
			$state['nodes'][ $index[ $root ] ]['enabled'] = 1;
		} elseif ( 'power' === $op && is_bool( $on ) ) {
			// Native deliveries run independently of the canvas trigger. Switch the real channels too.
			foreach ( $steps as $s ) {
				if ( empty( $s['native'] ) || empty( $s['ways'] ) ) { continue; }
				foreach ( $s['ways'] as $channel => $enabled ) {
					if ( $on && ( array_filter( $s['ways'] ) || $channel !== array_key_first( $s['ways'] ) ) || ! $on && ! $enabled ) { continue; }
					$result = self::native_channel( $key, $channel, $on );
					if ( is_wp_error( $result ) ) { return $result; }
				}
			}
			$state['nodes'][ $index[ $root ] ]['enabled'] = (int) $on;
		} elseif ( 'add' === $op ) {
			if ( ! $kind || in_array( $kind, array_column( $steps, 'kind' ), true ) && 'bekle' !== $kind ) { return $conflict; }
			$parent = $flow['tail'];
			// The dispatcher executes sibling actions concurrently. Never turn a linear edit into a branch.
			foreach ( $state['edges'] as $edge ) {
				if ( $edge['from'] !== $parent ) { continue; }
				$existing = $state['nodes'][ $index[ $edge['to'] ] ] ?? [];
				if ( 'seed' !== ( $existing['source'] ?? '' ) || 'action_internal' !== ( $existing['type'] ?? '' ) ) { return $conflict; }
			}
			if ( in_array( $kind, [ 'sana', 'musteri' ], true ) ) {
				// A draft has no enabled delivery. An existing native recipient cannot be added again.
				foreach ( self::WAYS as $channel ) {
					self::append( $state, $parent, [
						'type' => 'action_internal', 'source' => 'canvas', 'enabled' => 0, 'channel' => $channel,
						'recipient_type' => 'sana' === $kind ? 'admin' : 'customer', 'subject' => '', 'message' => '',
						'label' => 'sana' === $kind ? 'Bana haber ver' : 'Müşteriye yaz',
					] );
				}
			} elseif ( 'bekle' === $kind ) {
				self::append( $state, $parent, [ 'type' => 'action_wait', 'label' => 'Bekle', 'delay_minutes' => 60 ] );
			} elseif ( in_array( $kind, [ 'not', 'durum' ], true ) && str_starts_with( self::EVENTS[ $key ][0], 'order.' ) ) {
				$fields = 'not' === $kind ? [ 'type' => 'action_order_note', 'note' => 'Otomasyon yazdı', 'label' => 'Siparişe not ekle' ]
					: [ 'type' => 'action_order_status', 'target_status' => 'processing', 'enabled' => 0, 'label' => 'Siparişin durumunu değiştir' ];
				self::append( $state, $parent, $fields );
			} elseif ( 'servis' === $kind && current_user_can( 'manage_options' ) ) {
				self::append( $state, $parent, [ 'type' => 'action_external', 'label' => 'Başka programa gönder', 'url' => '', 'enabled' => 0 ] );
			} else { return $invalid; }
		} elseif ( ! $step ) {
			return $invalid;
		} elseif ( 'remove' === $op ) {
			$ids = $step['ids'] ?? [ $step['id'] ];
			// A wait with descendants cannot be removed by dropping its outgoing edges.
			if ( 'bekle' === $step['kind'] && $step['id'] !== $flow['tail'] ) { return $conflict; }
			foreach ( $state['edges'] as $edge ) {
				if ( in_array( $edge['from'], $ids, true ) ) { return $conflict; }
			}
			$state['nodes'] = array_values( array_filter( $state['nodes'], static fn( $n ) => ! in_array( $n['id'], $ids, true ) ) );
			$state['edges'] = array_values( array_filter( $state['edges'], static fn( $e ) => ! in_array( $e['to'], $ids, true ) ) );
		} elseif ( 'delay' === $op && 'bekle' === $step['kind'] ) {
			$minutes = [ 60, 180, 1440, 4320, 10080 ];
			$i = array_search( $step['minutes'], $minutes, true );
			$state['nodes'][ $index[ $step['id'] ] ]['delay_minutes'] = $minutes[ false === $i ? 0 : ( $i + 1 ) % count( $minutes ) ];
		} elseif ( isset( $step['ids'] ) && in_array( $op, [ 'text', 'channel' ], true ) ) {
			$text = sanitize_textarea_field( (string) $request['text'] );
			if ( 'text' === $op && '' === $text ) { return $invalid; }
			if ( 'channel' === $op && ( ! is_bool( $on ) || ! isset( $step['ways'][ $way ] ) || $on && ( ! trim( $step['text'] ) || ! codela_is_module_active( $way ) ) ) ) { return $invalid; }
			foreach ( $step['ids'] as $id ) {
				$i = $index[ $id ];
				if ( 'text' === $op ) { $state['nodes'][ $i ]['message'] = $text; }
				elseif ( $way === $state['nodes'][ $i ]['channel'] ) { $state['nodes'][ $i ]['enabled'] = (int) $on; }
			}
		} else { return $invalid; }

		$activate = ! codela_is_module_active( 'webhooks' ) && in_array( $op, [ 'new', 'add' ], true );
		if ( $activate ) {
			// Never silently restart a previously stopped custom delivery.
			foreach ( self::graph()['nodes'] as $node ) {
				if ( ! empty( $node['enabled'] ) && 'seed' !== ( $node['source'] ?? '' ) && str_starts_with( $node['type'], 'action_' ) ) { return $conflict; }
			}
			if ( ! ModuleRegistry::instance()->can_activate( 'webhooks' ) ) { return $conflict; }
		}
		if ( ! hash_equals( self::revision(), $request['revision'] ) ) { return $conflict; }
		// Change only the validated fields. The canvas form's full sanitiser discards unknown extension nodes.
		$json = wp_json_encode( $state );
		if ( ! $json || ( ! update_option( self::OPTION, $json, false ) && get_option( self::OPTION ) !== $json ) ) { return $conflict; }
		if ( $activate && ( ! ModuleRegistry::instance()->activate( 'webhooks' ) || ! codela_is_module_active( 'webhooks' ) ) ) { return $conflict; }
		return self::page();
	}
}
