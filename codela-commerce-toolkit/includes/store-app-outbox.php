<?php
/** Quotes and delivery attempts on the shop's existing records. */
namespace Codela\Includes;

use Codela\Modules\Notifications\Module as Delivery;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class StoreAppOutbox {
	private const SIZE = 30;

	public static function register( array $listing, array $id ): void {
		StoreAppApi::route( 'quotes', 'GET', 'quotes', 'edit_shop_orders', $listing, self::class );
		StoreAppApi::route( 'quotes/(?P<id>\d+)', 'GET', 'one', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'quotes/(?P<id>\d+)', 'POST', 'answer', 'edit_shop_orders', $id + [
			'price' => [ 'type' => 'string', 'maxLength' => 9 ], 'reject' => [ 'type' => 'boolean' ],
		], self::class );
		StoreAppApi::route( 'outbox', 'GET', 'outbox', StorePanel::CAP, $listing, self::class );
		StoreAppApi::route( 'outbox/(?P<id>\d+)', 'POST', 'retry', StorePanel::CAP, $id, self::class );
	}

	public static function on( string $slug ): bool {
		return codela_is_module_active( $slug ) && ! StoreAppTune::paused( $slug ) && StoreAppTune::module( $slug );
	}

	private static function find( int $page = 0 ): \WP_Query {
		$query = [ 'post_type' => 'codela_quote', 'post_status' => 'publish', 'posts_per_page' => self::SIZE, 'paged' => max( 1, $page ), 'orderby' => 'ID' ];
		if ( ! $page ) {
			$query += [ 'fields' => 'ids', 'meta_key' => '_quote_status', 'meta_value' => 'new' ]; // phpcs:ignore WordPress.DB.SlowDBQuery
			$query['posts_per_page'] = 1;
		}
		return new \WP_Query( $query );
	}

	public static function waiting(): int {
		return (int) self::find()->found_posts;
	}

	public static function quotes( $r ) {
		if ( ! self::on( 'quote-pdf' ) ) { return StoreAppApi::fail( 'missing', 404 ); }
		$query = self::find( (int) $r['page'] );
		return [ 'rows' => array_map( [ self::class, 'row' ], $query->posts ), 'more' => $query->max_num_pages > $r['page'] ];
	}

	private static function row( \WP_Post $post ): array {
		$id = $post->ID;
		$buyer = get_userdata( $post->post_author );
		$items = [];
		foreach ( (array) get_post_meta( $id, '_quote_items', true ) as $item ) {
			if ( is_array( $item ) ) {
				$items[] = [ 'name' => StoreAppApi::text( (string) ( $item['name'] ?? '' ) ), 'qty' => absint( $item['qty'] ?? 1 ), 'product' => absint( $item['product_id'] ?? 0 ) ];
			}
		}
		$image = empty( $items[0]['product'] ) ? '' : get_the_post_thumbnail_url( $items[0]['product'], 'thumbnail' );
		return [
			'id' => $id, 'at' => get_post_timestamp( $post ), 'name' => $buyer->display_name ?? 'Müşteri',
			'items' => $items, 'image' => $image ?: '', 'status' => get_post_meta( $id, '_quote_status', true ),
			'total' => (float) get_post_meta( $id, '_quote_total', true ),
		];
	}

	public static function one( $r ) {
		$post = get_post( (int) $r['id'] );
		if ( ! self::on( 'quote-pdf' ) || ! $post || 'codela_quote' !== $post->post_type || 'publish' !== $post->post_status ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		return self::row( $post ) + [
			'phone' => (string) get_user_meta( $post->post_author, 'billing_phone', true ),
			'note' => (string) get_post_meta( $post->ID, '_quote_note', true ),
		];
	}

	public static function answer( $r ) {
		$id = (int) $r['id'];
		return StoreAppApi::alone( $id, static function () use ( $r, $id ) {
			$quote = self::one( $r );
			if ( is_wp_error( $quote ) ) { return $quote; }
			if ( 'new' !== $quote['status'] ) { return StoreAppApi::fail( 'changed', 409 ); }
			$state = $r['reject'] ? 'rejected' : 'answered';
			$total = StorePanel::parse_price( (string) $r['price'] );
			$key = get_post_meta( $id, '_quote_key', true );
			$user = get_userdata( get_post_field( 'post_author', $id ) );
			if ( ! $r['reject'] && ( (float) $total <= 0 || ! $key || ! is_email( $user->user_email ?? '' ) ) ) {
				return StoreAppApi::fail( 'price' );
			}
			// Compare and set before sending. A second tap cannot start a second letter.
			if ( ! update_post_meta( $id, '_quote_status', $state, 'new' ) ) { return StoreAppApi::fail( 'changed', 409 ); }
			if ( ! $r['reject'] ) {
				$before = get_post_meta( $id, '_quote_total', true );
				update_post_meta( $id, '_quote_total', (float) $total );
				$url = add_query_arg( [ 'action' => 'codela_quote_pdf', 'quote_id' => $id, 'key' => $key ], admin_url( 'admin-post.php' ) );
				$text = sprintf( "Toplam fiyatınız %s ₺\n\nTeklif dosyanızı hesabınıza giriş yaptıktan sonra açabilirsiniz.\n%s", number_format_i18n( (float) $total, 2 ), $url );
				if ( ! wp_mail( $user->user_email, 'Fiyat teklifiniz', $text ) ) {
					update_post_meta( $id, '_quote_total', $before, (float) $total );
					update_post_meta( $id, '_quote_status', 'new', $state );
					return StoreAppApi::fail( 'mail', 502 );
				}
			}
			codela_log( 'quote-pdf', 'quote_updated', $id, [ 'object_type' => 'quote', 'status' => $state, 'needs_action' => false ] );
			return [ 'ok' => true ];
		} );
	}

	/** The log keeps all attempts. Only the last unresolved failure is still work. */
	private static function pending(): string {
		$table = esc_sql( Delivery::log_table_name() );
		return "a.success = 0 AND (a.event_id = '' OR NOT EXISTS (SELECT 1 FROM $table b
			WHERE b.event_id = a.event_id AND b.channel = a.channel AND b.recipient_hash = a.recipient_hash
			AND b.message_hash = a.message_hash AND (b.success = 1 OR b.id > a.id)))";
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table and fixed predicate are private to the delivery log.
	public static function failed(): int {
		global $wpdb;
		Delivery::maybe_install_log_table();
		$table = esc_sql( Delivery::log_table_name() );
		$where = self::pending();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table a WHERE $where" );
	}

	public static function outbox( $r ) {
		global $wpdb;
		if ( ! self::on( 'notifications' ) ) { return StoreAppApi::fail( 'missing', 404 ); }
		Delivery::maybe_install_log_table();
		$table = esc_sql( Delivery::log_table_name() );
		$where = self::pending();
		$only = 'kalan' === $r['filter'] ? "WHERE $where" : '';
		$list = $wpdb->get_results( $wpdb->prepare(
			"SELECT a.id, a.recipient_label, a.channel, a.success, a.subject, a.source, a.error, a.created_at_gmt, ($where) AS pending
			FROM $table a $only ORDER BY a.id DESC LIMIT %d OFFSET %d", self::SIZE + 1, ( $r['page'] - 1 ) * self::SIZE
		) );
		$rows = [];
		foreach ( array_slice( $list, 0, self::SIZE ) as $item ) {
			$rows[] = [
				'id' => (int) $item->id, 'name' => $item->recipient_label && ! is_email( $item->recipient_label ) ? $item->recipient_label : 'Müşteri', 'channel' => $item->channel,
				'ok' => (bool) $item->success, 'at' => strtotime( $item->created_at_gmt . ' UTC' ),
				'text' => $item->success ? ( $item->subject ?: $item->source ) : self::reason( $item->error ), 'retry' => $item->pending && (bool) get_transient( 'codela_retry_' . $item->id ),
			];
		}
		return [ 'filter' => $r['filter'], 'rows' => $rows, 'more' => count( $list ) > self::SIZE ];
	}

	// Provider diagnostics can contain addresses or credentials. Never expose the raw response.
	private static function reason( ?string $error ): string {
		if ( str_contains( (string) $error, 'consent' ) ) { return 'İzin verilmedi.'; }
		if ( str_contains( (string) $error, 'disabled' ) ) { return 'Gönderim yolu kapalı.'; }
		if ( preg_match( '/netgsm.*(timeout|timed out|cevap vermedi)/i', (string) $error ) ) { return 'Netgsm cevap vermedi.'; }
		return 'Mesaj gönderilemedi.';
	}

	public static function retry( $r ) {
		$id = (int) $r['id'];
		if ( ! self::on( 'notifications' ) ) { return StoreAppApi::fail( 'missing', 404 ); }
		return StoreAppApi::alone( $id, static function () use ( $id ) {
			global $wpdb;
			$table = esc_sql( Delivery::log_table_name() );
			$where = self::pending();
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT event_id, message, subject FROM $table a WHERE a.id = %d AND $where", $id ) );
			$key = 'codela_retry_' . $id;
			$sealed = get_transient( $key );
			$args = $sealed ? json_decode( codela_decrypt_secret( $sealed ), true ) : null;
			if ( ! $row || ! codela_secret_is_encrypted( $sealed ) || ! is_array( $args ) || $row->event_id !== $args['event_id'] ) { return StoreAppApi::fail( 'changed', 409 ); }
			if ( ! codela_is_module_active( $args['channel'] ) || ( ! empty( $args['order_id'] ) && ! wc_get_order( $args['order_id'] ) ) ) {
				return StoreAppApi::fail( 'mail', 409 );
			}
			// Consume before contacting the transport, also when a rate limit defers dispatch.
			delete_transient( $key );
			$result = Delivery::notify( $args + [ 'message' => $row->message, 'subject' => $row->subject ] );
			if ( true !== $result && 'queued' !== $result ) {
				set_transient( $key, $sealed, HOUR_IN_SECONDS );
				return StoreAppApi::fail( 'mail', 502 );
			}
			return [ 'queued' => 'queued' === $result ];
		} );
	}
	// phpcs:enable
}
