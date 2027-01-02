<?php
/**
 * The designs the opening shows (class-front.php). A shop's design is real: the kind of shop, a style of the theme and
 * the picture its front page opens with. What is chosen there is what stands in the new trial store, and "Ön izle" shows
 * that very shop (trial/show.php). Of the sites of firms the agency's is real, the others are examples to talk about.
 */

namespace Codela\Merkez;

defined( 'ABSPATH' ) || exit;

final class Designs {

	/** Name, kind of shop, style of the theme (plain, classic, modern), and the product and the words the store opens with. */
	private const SHOPS = [
		'mira'  => [ 'Mira', 'giyim', 'classic', 'keten-elbise', 'Yeni sezon burada' ],
		'luna'  => [ 'Luna', 'ev', 'modern', 'luna-abajur', 'Evinize sıcak bir dokunuş' ],
		'saf'   => [ 'Saf', 'kozmetik', 'classic', 'kalip-sabun', 'Günlük bakımın burada' ],
		'nar'   => [ 'Nar', 'giyim', 'modern', 'klasik-blazer', 'Her güne uyan parçalar' ],
		'terra' => [ 'Terra', 'ev', 'classic', 'terra-vazo', 'Doğal dokular, sade yaşam' ],
		'pamuk' => [ 'Pamuk', 'kozmetik', 'modern', 'nemlendirici-krem', 'Az ürün, düzenli bakım' ],
		'paket' => [ 'Paket', 'genel', 'modern', 'kagit-canta', 'Özenle paketlendi' ],
		'kutu'  => [ 'Kutu', 'genel', 'classic', 'uclu-set', 'Birlikte daha güzel' ],
	];
	private const SECTORS = [ 'giyim' => 'Giyim', 'ev' => 'Ev', 'kozmetik' => 'Bakım', 'genel' => 'Hediye' ];

	/** Name, sector, style, picture and words. */
	private const FIRMS = [
		'ajans' => [ 'Ajans', 'Ajans', 'modern', 'ajans', 'Fikirden yayına, tek ekip' ],
		'kemer' => [ 'Kemer', 'Mimarlık', 'modern', 'mimarlik', 'Işığa göre yapılar çiziyoruz' ],
		'koru'  => [ 'Koru', 'Otel', 'classic', 'otel', 'On iki oda, tek sahil' ],
		'denge' => [ 'Denge', 'Hukuk', 'classic', 'hukuk', 'Sözünüzü açık ve net savunuruz' ],
		'nabiz' => [ 'Nabız', 'Klinik', 'modern', 'klinik', 'Önce dinleriz, sonra bakarız' ],
	];

	/** What a page needs to know of a choice that comes with its address: [ kind ] of a shop, [ firm ] of a site. */
	public static function index(): array {
		return array_map( static fn( $one ) => [ 'kind' => $one[1] ], self::SHOPS ) + array_map( static fn( $one ) => [ 'firm' => $one[0] ], self::FIRMS );
	}

	/** A design in the words of the team, for the request it starts: "Luna (Ev)"; '' for anything else. */
	public static function named( string $id ): string {
		$shop = self::SHOPS[ $id ] ?? null;
		return $shop ? $shop[0] . ' (' . self::SECTORS[ $shop[1] ] . ')' : ( isset( self::FIRMS[ $id ] ) ? self::FIRMS[ $id ][0] . ' (' . self::FIRMS[ $id ][1] . ')' : '' );
	}

	/** The designs of this kind of shop, by id. */
	public static function of( string $kind ): array {
		return array_keys( array_filter( self::SHOPS, static fn( $one ) => $kind === $one[1] ) );
	}

	/* ------------------------------------------------------------ What the opening draws */

	/** The address of the agency's site on this one; '' when the front page under the opening is not it. */
	private static function agency(): string {
		return 'agency' === ( codela_theme_settings()['site_experience'] ?? '' ) && 'page' === get_option( 'show_on_front' ) ? add_query_arg( 'acilis', 'ajans', home_url( '/' ) ) : '';
	}

	/** Everything to choose from; of the shops only the kinds that can really be opened. `look` is where it is seen for real. */
	public static function all(): array {
		$kinds  = Trials::kinds();
		$agency = self::agency();
		$one    = static fn( string $id, string $name, string $sector, string $style, string $picture, string $words, string $look ): array => compact( 'id', 'name', 'sector', 'style', 'picture', 'words', 'look' );
		$shops  = [];
		$firms  = [];
		foreach ( self::SHOPS as $id => [ $name, $kind, $style, $lead, $words ] ) {
			if ( in_array( $kind, $kinds, true ) ) {
				$shops[] = $one( $id, $name, self::SECTORS[ $kind ], $style, $kind . '-' . $lead, $words, Trials::look( $id ) );
			}
		}
		foreach ( self::FIRMS as $id => [ $name, $sector, $style, $picture, $words ] ) {
			if ( 'ajans' !== $id || '' !== $agency ) {
				$firms[] = $one( $id, $name, $sector, $style, 'firma-' . $picture, $words, 'ajans' === $id ? $agency : '' );
			}
		}
		return [ 'shops' => $shops, 'firms' => $firms ];
	}

	/* ------------------------------------------------------------ What is put in the new store */

	/** Writes the chosen design into the tables of a store that was just copied and that nobody has seen yet. */
	public static function apply( string $id, string $kind, string $prefix ): void {
		global $wpdb;
		$look = self::look( $id, $prefix );
		if ( ! $look || self::SHOPS[ $id ][1] !== $kind ) {
			return; // Another kind was put in the window in the end.
		}
		self::write( $prefix, 'codela_theme_settings', [ 'shop_style' => $look['style'] ] + self::read( $prefix, 'codela_theme_settings' ) );
		if ( $look['page'] && false === $wpdb->update( $prefix . 'postmeta', [ 'meta_value' => $look['front'] ], [ 'post_id' => $look['page'], 'meta_key' => CODELA_LAYOUT_META ] ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
			throw new \RuntimeException( 'Veritabanı: ' . $wpdb->last_error );
		}
	}

	/** What the design changes in a store with these tables: its name, its style, and the sections of its front page (page 0: they stay as they are). */
	public static function look( string $id, string $prefix ): array {
		[ $name, , $style, $lead, $words ] = self::SHOPS[ $id ] ?? [ '', '', '', '', '' ];
		return '' === $name ? [] : [ 'name' => $name, 'style' => $style ] + self::open_with( $lead, $words, $prefix ) + [ 'page' => 0, 'front' => '' ];
	}

	private static function read( string $prefix, string $option ): array {
		global $wpdb;
		$value = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $prefix . 'options', $option ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $value ) ? $value : [];
	}

	private static function write( string $prefix, string $option, array $value ): void {
		global $wpdb;
		$wpdb->delete( $prefix . 'options', [ 'option_name' => $option ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( false === $wpdb->insert( $prefix . 'options', [ 'option_name' => $option, 'option_value' => maybe_serialize( $value ), 'autoload' => 'yes' ] ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			throw new \RuntimeException( 'Veritabanı: ' . $wpdb->last_error );
		}
	}

	/** The front page opens with this product; the one that stood first comes after it. A page that is not as we built it stays as it is. */
	private static function open_with( string $lead, string $words, string $prefix ): array {
		global $wpdb;
		$demo    = self::read( $prefix, 'codela_storefront_demo' );
		$page    = (int) ( $demo['page']['home'] ?? 0 );
		$picture = (int) ( $demo['media'][ $lead ] ?? 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$raw    = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE post_id = %d AND meta_key = %s', $prefix . 'postmeta', $page, CODELA_LAYOUT_META ) );
		$blocks = parse_blocks( $raw );
		$first  = $blocks[0]['innerBlocks'][0]['attrs']['data']['items'][0] ?? null;
		// The pictures are the store's, not this site's, so the sections' own check cannot be asked; only what comes out of the parser as it went in is touched.
		if ( ! $picture || ! is_array( $first ) || 'codela/section-hero' !== $blocks[0]['innerBlocks'][0]['blockName'] || 'item-' . $lead === ( $first['id'] ?? '' ) || serialize_blocks( $blocks ) !== $raw ) {
			return [];
		}
		$slug = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT post_name FROM %i WHERE ID = %d', $prefix . 'posts', (int) ( $demo['product'][ $lead ] ?? 0 ) ) );
		$item = [ 'id' => 'item-' . $lead, 'image_id' => $picture, 'title' => $words, 'button_url' => '' === $slug ? $first['button_url'] : preg_replace( '#[^/]+/?$#', $slug . '/', $first['button_url'] ) ] + $first;

		$blocks[0]['innerBlocks'][0]['attrs']['data']['items'] = [ $item, $first ];
		// phpcs:enable
		return [ 'page' => $page, 'front' => serialize_blocks( $blocks ) ];
	}
}
