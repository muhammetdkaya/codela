<?php
/**
 * The designs the opening shows (class-front.php). A shop's design is real: the kind of shop, a style of the theme and
 * the picture its front page opens with. What is chosen there is what stands in the new trial store. The sites of firms
 * are examples to talk about: who chooses one asks for an offer.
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

	/** Name, sector, style, ground, picture, words, and what the firm does. */
	private const FIRMS = [
		'kemer' => [ 'Kemer', 'Mimarlık', 'modern', 'night', 'mimarlik', 'Işığa göre yapılar çiziyoruz', [ 'Konut', 'Ofis ve mağaza', 'İç mekân', 'Yenileme' ] ],
		'koru'  => [ 'Koru', 'Otel', 'classic', 'light', 'otel', 'On iki oda, tek sahil', [ 'Odalar', 'Kahvaltı', 'Yürüyüş yolları', 'Nasıl gelinir' ] ],
		'denge' => [ 'Denge', 'Hukuk', 'classic', 'stone', 'hukuk', 'Sözünüzü açık ve net savunuruz', [ 'Ticaret hukuku', 'İş hukuku', 'Aile hukuku', 'Danışmanlık' ] ],
		'nabiz' => [ 'Nabız', 'Klinik', 'modern', 'night', 'klinik', 'Önce dinleriz, sonra bakarız', [ 'Doktorlarımız', 'Branşlar', 'Randevu', 'Ulaşım' ] ],
	];

	/** What a page needs to know of a choice that comes with its address: [ kind ] of a shop, [ firm ] of a site. */
	public static function index(): array {
		return array_map( static fn( $one ) => [ 'kind' => $one[1] ], self::SHOPS ) + array_map( static fn( $one ) => [ 'firm' => $one[0] ], self::FIRMS );
	}

	/** The name of an example site, for the request it starts; '' for anything else. */
	public static function firm( string $id ): string {
		return self::FIRMS[ $id ][0] ?? '';
	}

	/* ------------------------------------------------------------ What the opening draws */

	/** The products and categories of a sample store, from the very files it is built from. */
	private static function sample( string $kind ): array {
		$file = CODELA_PLUGIN_DIR . 'data/' . ( 'ev' === $kind ? 'storefront-demo.json' : 'presets/samples/' . $kind . '.json' );
		$data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $data ) ) {
			return [ 'categories' => [], 'products' => [] ];
		}
		return [
			'categories' => array_map( static fn( $one ) => [ $one['name'], $kind . '-' . $one['image'] ], array_slice( $data['categories'], 0, 4 ) ),
			// The newest first, as in the store.
			'products'   => array_map( static fn( $one ) => [ $one['name'], number_format( (float) $one['price'], 0, ',', '.' ) . ' ₺', $kind . '-' . $one['image'] ], array_slice( array_reverse( $data['products'] ), 0, 6 ) ),
		];
	}

	/** Everything to choose from; of the shops only the kinds that can really be opened. */
	public static function all(): array {
		$kinds = Trials::kinds();
		$shops = array_filter( self::SHOPS, static fn( $one ) => in_array( $one[1], $kinds, true ) );
		$pack  = static fn( array $names, array $list ): array => array_map( static fn( $id, $one ) => [ 'id' => $id ] + array_combine( $names, $one ), array_keys( $list ), $list );
		return [
			'shops'   => array_map( static fn( $one ) => [ 'picture' => $one['kind'] . '-' . $one['picture'], 'sector' => self::SECTORS[ $one['kind'] ] ] + $one, $pack( [ 'name', 'kind', 'style', 'picture', 'words' ], $shops ) ),
			'firms'   => array_map( static fn( $one ) => [ 'picture' => 'firma-' . $one['picture'] ] + $one, $pack( [ 'name', 'sector', 'style', 'ground', 'picture', 'words', 'work' ], self::FIRMS ) ),
			'samples' => array_combine( $kinds, array_map( [ self::class, 'sample' ], $kinds ) ),
		];
	}

	/* ------------------------------------------------------------ What is put in the new store */

	/** Writes the chosen design into the tables of a store that was just copied and that nobody has seen yet. */
	public static function apply( string $id, string $kind, string $prefix ): void {
		[ , $for, $style, $lead, $words ] = self::SHOPS[ $id ] ?? [ '', '', '', '', '' ];
		if ( $for !== $kind ) {
			return; // Another kind was put in the window in the end.
		}
		$settings = self::read( $prefix, 'codela_theme_settings' );
		self::write( $prefix, 'codela_theme_settings', [ 'shop_style' => $style ] + $settings );
		self::open_with( $lead, $words, $prefix );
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
	private static function open_with( string $lead, string $words, string $prefix ): void {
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
			return;
		}
		$slug = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT post_name FROM %i WHERE ID = %d', $prefix . 'posts', (int) ( $demo['product'][ $lead ] ?? 0 ) ) );
		$item = [ 'id' => 'item-' . $lead, 'image_id' => $picture, 'title' => $words, 'button_url' => '' === $slug ? $first['button_url'] : preg_replace( '#[^/]+/?$#', $slug . '/', $first['button_url'] ) ] + $first;

		$blocks[0]['innerBlocks'][0]['attrs']['data']['items'] = [ $item, $first ];
		if ( false === $wpdb->update( $prefix . 'postmeta', [ 'meta_value' => serialize_blocks( $blocks ) ], [ 'post_id' => $page, 'meta_key' => CODELA_LAYOUT_META ] ) ) {
			throw new \RuntimeException( 'Veritabanı: ' . $wpdb->last_error );
		}
		// phpcs:enable
	}
}
