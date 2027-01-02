<?php
/**
 * What Nokta does for a store's owner without being asked: looks whether the store is open,
 * writes before a renewal, keeps the list of news; and what only the owner decides: letting the
 * team in, closing the store, taking their data with them.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreAppApi;

defined( 'ABSPATH' ) || exit;

final class Care {

	private const HOURLY = 'codela_merkez_hourly';
	/** Day => [ times it opened, times it was tried ]. */
	private const DAYS   = '_cdl_shop_days';
	private const TOLD   = '_cdl_shop_told';
	/** Until when the team may come in, and when it last did. */
	private const ACCESS = '_cdl_shop_access';
	private const CAME   = '_cdl_shop_came';
	private const SEEN   = '_cdl_merkez_seen';
	private const QUIET  = '_cdl_merkez_no_letters';
	private const OPEN_FOR = 7 * DAY_IN_SECONDS;
	private const WHAT   = [ 'hosting' => 'Hosting', 'domain' => 'Alan adı' ];

	public static function register(): void {
		add_action( 'init', static function (): void {
			if ( ! wp_next_scheduled( self::HOURLY ) ) {
				wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::HOURLY );
			}
		} );
		add_action( self::HOURLY, [ self::class, 'watch' ] );
		add_action( self::HOURLY, [ self::class, 'letters' ] );
		add_filter( 'wp_privacy_personal_data_exporters', static fn( $list ) => [ 'codela-merkez' => [ 'exporter_friendly_name' => Plugin::NAME, 'callback' => [ self::class, 'export' ] ] ] + (array) $list );
		add_filter( 'wp_privacy_personal_data_erasers', static fn( $list ) => [ 'codela-merkez' => [ 'eraser_friendly_name' => Plugin::NAME, 'callback' => [ self::class, 'forget' ] ] ] + (array) $list );
	}

	private static function every_shop(): array {
		return get_posts( [ 'post_type' => Shops::TYPE, 'post_status' => 'publish', 'numberposts' => 500 ] );
	}

	/* ------------------------------------------------------------ Is it open? */

	/** Every hour, the store that waited longest first; a slow one never holds up the site's other work for long. */
	public static function watch(): void {
		$shops = array_filter( self::every_shop(), static function ( $shop ): bool {
			$data = Shops::data( $shop->ID );
			return 'open' === $data['stage'] && '' !== $data['address'];
		} );
		usort( $shops, static fn( $a, $b ) => ( Shops::row( $a )['check']['at'] ?? 0 ) <=> ( Shops::row( $b )['check']['at'] ?? 0 ) );
		$until = time() + 45;
		foreach ( $shops as $shop ) {
			if ( time() > $until ) {
				return;
			}
			$check = Shops::check( $shop->ID, true );
			if ( ! $check['ok'] ) {
				// One lost answer is not a closed store.
				sleep( 2 );
				$check = Shops::check( $shop->ID, true );
			}
			$days  = array_filter( (array) get_post_meta( $shop->ID, self::DAYS, true ), 'is_array' );
			$today = wp_date( 'Y-m-d' );
			$count = $days[ $today ] ?? [ 0, 0 ];
			$days[ $today ] = [ $count[0] + ( $check['ok'] ? 1 : 0 ), $count[1] + 1 ];
			ksort( $days );
			update_post_meta( $shop->ID, self::DAYS, array_slice( $days, -30, null, true ) );
		}
	}

	/** Share of the tries that opened, and over how many days; null until a whole day was watched. */
	private static function uptime( int $id ): ?array {
		$days = array_filter( (array) get_post_meta( $id, self::DAYS, true ), 'is_array' );
		$all  = array_sum( array_column( $days, 1 ) );
		return $all < 24 ? null : [ 'share' => floor( array_sum( array_column( $days, 0 ) ) / $all * 10000 ) / 100, 'days' => count( $days ) ];
	}

	/* ------------------------------------------------------------ Before a renewal */

	private static function days_to( string $date ): int {
		return (int) round( ( strtotime( $date . ' UTC' ) - strtotime( wp_date( 'Y-m-d' ) . ' UTC' ) ) / DAY_IN_SECONDS );
	}

	public static function quiet( int $user, ?bool $quiet = null ): bool {
		if ( null !== $quiet ) {
			$quiet ? update_user_meta( $user, self::QUIET, 1 ) : delete_user_meta( $user, self::QUIET );
		}
		return (bool) get_user_meta( $user, self::QUIET, true );
	}

	/** Thirty and seven days before; by day, once for each date, and not to someone who said no. */
	public static function letters(): void {
		if ( (int) wp_date( 'G' ) < 9 || (int) wp_date( 'G' ) > 19 ) {
			return;
		}
		foreach ( self::every_shop() as $shop ) {
			$data  = Shops::data( $shop->ID );
			$owner = get_userdata( Shops::owner( $shop->ID ) );
			if ( ! $owner || 'resting' === $data['stage'] || self::quiet( $owner->ID ) ) {
				continue;
			}
			$told = array_filter( (array) get_post_meta( $shop->ID, self::TOLD, true ) );
			foreach ( self::WHAT as $part => $name ) {
				$date = $data[ $part ]['renew'];
				$days = '' === $date ? -1 : self::days_to( $date );
				$mark = $days < 0 || $days > 30 ? 0 : ( $days <= 7 ? 7 : 30 );
				if ( ! $mark || ( $told[ $part ] ?? '' ) === "$date/$mark" ) {
					continue;
				}
				$told[ $part ] = "$date/$mark";
				update_post_meta( $shop->ID, self::TOLD, $told );
				self::write( $owner, $shop, $name, $data[ $part ], $data['address'], $days );
			}
		}
	}

	private static function lira( string $price ): string {
		return html_entity_decode( wp_strip_all_tags( wc_price( $price ) ) );
	}

	private static function write( \WP_User $owner, \WP_Post $shop, string $what, array $service, string $address, int $days ): void {
		$title = StoreAppApi::text( $shop->post_title );
		$when  = 0 === $days ? 'bugün' : ( 1 === $days ? 'yarın' : $days . ' gün sonra' );
		$date  = date_i18n( 'j F Y', strtotime( $service['renew'] ) );
		$lines = [
			"Merhaba {$owner->display_name},",
			'',
			"$title mağazanın " . ( 'Hosting' === $what ? 'hosting hizmeti' : trim( "$address alan adı" ) ) . " $when, $date tarihinde yenilenecek.",
			'' === $service['cost'] ? '' : 'Yıllık ücreti yaklaşık ' . self::lira( $service['cost'] ) . '.',
			'Ödeme ' . ( $service['firm'] ? $service['firm'] . ' hesabında' : 'firmanın kendi sayfasında' ) . ' yapılır; Codela senden bunun için para almaz.',
			'',
			Plugin::url( 'magaza/' . $shop->ID . '/' . ( 'Hosting' === $what ? 'hosting' : 'alanadi' ) ),
			'',
			'Bu hatırlatmaları Codela hesabında Ayarlar sayfasından kapatabilirsin.',
			'',
			'Codela',
		];
		wp_mail( $owner->user_email, "$title: " . mb_strtolower( $what ) . " $when yenilenecek", implode( "\n", array_filter( $lines, static fn( $line, $n ) => '' !== $line || '' !== ( $lines[ $n - 1 ] ?? 'x' ), ARRAY_FILTER_USE_BOTH ) ) );
	}

	/* ------------------------------------------------------------ News */

	/** Read from where it already stands; the moment is when it became news, so seven days left is news again after thirty. */
	private static function news(): array {
		$rows = [];
		foreach ( Shops::all() as $shop ) {
			$id   = $shop->ID;
			$row  = Shops::row( $shop );
			$data = Shops::data( $id );
			$base = [ 'shop' => $id, 'name' => $row['name'] ];
			foreach ( 'resting' === $data['stage'] ? [] : array_keys( self::WHAT ) as $part ) {
				$date = $data[ $part ]['renew'];
				$days = '' === $date ? 99 : self::days_to( $date );
				if ( $days <= 30 ) {
					$mark   = $days <= 0 ? 0 : ( $days <= 7 ? 7 : 30 );
					$rows[] = $base + [ 'kind' => 'renew', 'at' => strtotime( $date . ' 09:00 ' . wp_timezone_string() ) - $mark * DAY_IN_SECONDS, 'what' => $part, 'days' => $days, 'date' => $date, 'firm' => $data[ $part ]['firm'] ];
				}
			}
			$check = 'open' === $data['stage'] ? $row['check'] : null;
			if ( $check && ! $check['ok'] ) {
				$rows[] = $base + [ 'kind' => 'down', 'at' => (int) ( $check['since'] ?? $check['at'] ) ];
			} elseif ( $check && $check['until'] && $check['until'] < time() + 14 * DAY_IN_SECONDS ) {
				$rows[] = $base + [ 'kind' => 'lock', 'at' => $check['until'] - 14 * DAY_IN_SECONDS, 'until' => $check['until'] ];
			}
			$trial = $row['trial'] && $row['trial']['mine'] ? Trials::of( $id ) : null;
			if ( $trial && ! $row['trial']['closed'] && $trial['ends'] - time() < 7 * DAY_IN_SECONDS ) {
				$left   = $row['trial']['left'];
				$rows[] = $base + [ 'kind' => 'trial', 'at' => $trial['ends'] - ( $left > 1 ? 7 : ( $left ? 1 : 0 ) ) * DAY_IN_SECONDS, 'left' => $left, 'kept' => $row['trial']['kept'] ];
			}
			$came = Plugin::team() ? 0 : (int) get_post_meta( $id, self::CAME, true );
			if ( $came > time() - 14 * DAY_IN_SECONDS ) {
				$rows[] = $base + [ 'kind' => 'came', 'at' => $came ];
			}
		}
		foreach ( Talks::rows( [ 'closed' => false, 'fresh' => true ] ) as $talk ) {
			$rows[] = [ 'kind' => 'talk', 'at' => $talk['at'], 'talk' => $talk['id'], 'name' => $talk['shop']['name'] ?? $talk['name'], 'text' => $talk['text'], 'photo' => $talk['photo'] ];
		}
		usort( $rows, static fn( $a, $b ) => $b['at'] <=> $a['at'] );
		return array_slice( $rows, 0, 60 );
	}

	public static function notices(): array {
		return [ 'rows' => self::news(), 'seen' => (int) get_user_meta( get_current_user_id(), self::SEEN, true ) ];
	}

	public static function fresh(): int {
		$seen = (int) get_user_meta( get_current_user_id(), self::SEEN, true );
		return count( array_filter( self::news(), static fn( $row ) => $row['at'] > $seen ) );
	}

	public static function looked( int $at ): int {
		update_user_meta( get_current_user_id(), self::SEEN, max( min( $at, time() ), (int) get_user_meta( get_current_user_id(), self::SEEN, true ) ) );
		return self::fresh();
	}

	/* ------------------------------------------------------------ What the owner decides */

	public static function mine( int $id ): bool {
		return get_current_user_id() && Shops::owner( $id ) === get_current_user_id();
	}

	/** The team may come in until this moment; 0 when it may not. */
	public static function access( int $id ): int {
		$until = (int) get_post_meta( $id, self::ACCESS, true );
		return $until > time() ? $until : 0;
	}

	/** Seven days, or not at all. A trial store hears it at once, so a visit that is going on ends too. */
	public static function allow( int $id, bool $on ): void {
		$until = $on ? time() + self::OPEN_FOR : 0;
		$on ? update_post_meta( $id, self::ACCESS, $until ) : delete_post_meta( $id, self::ACCESS );
		Trials::let_in( $id, $until );
	}

	public static function came( int $id ): void {
		update_post_meta( $id, self::CAME, time() );
	}

	/** What a store's own page knows beside its record. */
	public static function row( int $id ): array {
		return [ 'access' => self::access( $id ), 'came' => (int) get_post_meta( $id, self::CAME, true ), 'uptime' => self::uptime( $id ) ];
	}

	/* ------------------------------------------------------------ Their data */

	/** Everything Nokta keeps about a person, in sections of [ name, value ] lines. */
	private static function about( \WP_User $user ): array {
		$stages = [ 'building' => 'Hazırlanıyor', 'open' => 'Açık', 'resting' => 'Kapalı' ];
		$out    = [ [ 'id' => 'hesap-' . $user->ID, 'head' => 'Hesabın', 'lines' => [ [ 'Ad', $user->display_name ], [ 'E-posta', $user->user_email ], [ 'Üyelik', wp_date( 'j F Y', strtotime( $user->user_registered . ' UTC' ) ) ], [ 'Üyelik sözleşmesini kabul', Terms::accepted( $user->ID ) ], [ 'E-posta hatırlatmaları', self::quiet( $user->ID ) ? 'Kapalı' : 'Açık' ] ] ] ];
		foreach ( self::shops_of( $user->ID ) as $shop ) {
			$data  = Shops::data( $shop->ID );
			$trial = Trials::of( $shop->ID );
			$lines = [ [ 'Mağaza', StoreAppApi::text( $shop->post_title ) ], [ 'Adres', $trial ? Trials::DIR . '/' . $trial['slug'] : $data['address'] ], [ 'Durum', $trial ? 'Deneme, ' . wp_date( 'j F Y', $trial['ends'] ) . ' tarihine kadar' : $stages[ $data['stage'] ] ] ];
			foreach ( [ 'hosting' => 'plan', 'domain' => 'holder' ] as $part => $own ) {
				foreach ( [ 'firm' => 'firması', $own => 'plan' === $own ? 'paketi' : 'sahibi', 'renew' => 'yenileme', 'cost' => 'yıllık ücreti', 'account' => 'hesap linki' ] as $key => $name ) {
					$value   = $data[ $part ][ $key ];
					$lines[] = [ self::WHAT[ $part ] . ' ' . $name, '' === $value ? '' : ( 'renew' === $key ? date_i18n( 'j F Y', strtotime( $value ) ) : ( 'cost' === $key ? self::lira( $value ) : $value ) ) ];
				}
			}
			$out[] = [ 'id' => 'magaza-' . $shop->ID, 'head' => 'Mağazan', 'lines' => $lines ];
		}
		foreach ( Talks::everything( $user->ID ) as $id => $messages ) {
			$out[] = [ 'id' => 'konusma-' . $id, 'head' => 'Destek konuşması', 'lines' => array_map( static fn( $m ) => [ ( 'team' === $m['side'] ? 'Codela' : 'Sen' ) . ', ' . wp_date( 'j F Y H:i', $m['at'] ), $m['text'] ?: 'Fotoğraf', $m['photo'] ?? '' ], $messages ) ];
		}
		return array_map( static fn( $part ) => [ 'lines' => array_values( array_filter( $part['lines'], static fn( $line ) => '' !== (string) $line[1] ) ) ] + $part, $out );
	}

	private static function shops_of( int $user ): array {
		return array_filter( self::every_shop(), static fn( $shop ) => Shops::owner( $shop->ID ) === $user );
	}

	/** Carried inside the page, so the file is whole by itself. */
	private static function picture( string $name ): string {
		$photo = Photos::read( $name );
		return '' === $photo ? 'Fotoğraf' : '<img alt="Fotoğraf" src="data:image/jpeg;base64,' . base64_encode( $photo ) . '">';
	}

	/** One page that opens anywhere: no script, nothing from another address. */
	public static function send_file(): void {
		$user = wp_get_current_user();
		$body = '';
		foreach ( self::about( $user ) as $part ) {
			$body .= '<h2>' . esc_html( $part['head'] ) . '</h2><dl>' . implode( '', array_map( static fn( $line ) => '<dt>' . esc_html( $line[0] ) . '</dt><dd>' . ( empty( $line[2] ) ? nl2br( esc_html( $line[1] ) ) : self::picture( $line[2] ) ) . '</dd>', $part['lines'] ) ) . '</dl>';
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="codela-bilgilerim.html"' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:" );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped line by line above.
		echo '<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Codela bilgilerim</title><style>body{max-width:640px;margin:40px auto;padding:0 20px;font:16px/1.5 system-ui,sans-serif;color:#1b1b1f}h2{margin:36px 0 10px;font-size:20px}dl{margin:0}dt{color:#6b6b72;font-size:14px}dd{margin:0 0 12px}img{max-width:100%;border-radius:12px}</style><h1>Codela bilgilerim</h1><p>' . esc_html( wp_date( 'j F Y H:i' ) ) . '</p>' . $body . '</html>';
	}

	/** The same for WordPress's own "export personal data". */
	public static function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$data = array_map( static fn( $part ) => [ 'group_id' => 'codela-merkez', 'group_label' => Plugin::NAME, 'item_id' => $part['id'], 'data' => array_map( static fn( $line ) => [ 'name' => $line[0], 'value' => $line[1] ], $part['lines'] ) ], $user ? self::about( $user ) : [] );
		return [ 'data' => $data, 'done' => true ];
	}

	/** Talks, trial stores and the records of linked sites go. A store on a hosting of its own stays on record: somebody still has to close it. */
	public static function forget( string $email ): array {
		$user = get_user_by( 'email', $email );
		$gone = 0;
		$kept = [];
		if ( $user ) {
			foreach ( array_keys( Talks::everything( $user->ID ) ) as $id ) {
				$gone += wp_delete_post( $id, true ) ? 1 : 0;
			}
			foreach ( self::shops_of( $user->ID ) as $shop ) {
				if ( Shops::data( $shop->ID )['linked'] || Trials::of( $shop->ID ) && Trials::remove( $shop->ID ) ) {
					$gone += wp_delete_post( $shop->ID, true ) ? 1 : 0;
				} else {
					$kept[] = StoreAppApi::text( $shop->post_title ) . ' mağazasının kaydı duruyor. Mağaza kapanınca ' . Plugin::NAME . ' sayfasından silin.';
				}
			}
			delete_user_meta( $user->ID, self::SEEN );
			delete_user_meta( $user->ID, self::QUIET );
			Links::forget( $user->ID );
			Mail::forget( $user->ID );
		}
		return [ 'items_removed' => $gone > 0, 'items_retained' => (bool) $kept, 'messages' => $kept, 'done' => true ];
	}
}
