<?php
/**
 * Brain in the store app: what the owner says or types, understood by rules.
 *
 * "Ela'nın siparişi nerede", "keten gömlek fiyatını 950 yap". Nothing leaves the store: the words
 * are matched here against its own orders, customers and products. Brain finds things and prepares
 * small changes; a change is only made after the owner has seen old and new and said yes
 * (`run`), and it can be taken back. Money, cancelling and deleting stay on their own pages.
 *
 * The answer is data; the app words it (store-app/assets/brain.js).
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppBrain {

	private const EACH = 8;
	/** Orders and products looked through for a name. */
	private const NEAR     = 60;
	private const SHELF    = 3000;
	private const MOST_OFF = 90;
	private const CHANGES  = [ 'price', 'stock', 'visible', 'coupon', 'uncoupon', 'open' ];

	/**
	 * Words that say what is wanted, not whose or which. Written the way flat() leaves them, and kept
	 * tight: Günay, Dünya, Yaprak, silgi and azalya are names.
	 */
	private const PLAIN = '/^(\d.*|bu|bugun\w*|dun|dunku|dunun|gun|gunu|gunun|gunku|gunluk|gunde|hafta\w*|ay|ayin|aylik|ayki|son|gecen|simdi'
		. '|sat|sati[ms]\w*|satil\w*|satt\w*|satan\w*|sata\w*|ciro\w*|kazanc\w*|kazand\w*|gelir\w*|para|parasi\w*|parayi|paranin|kac|kaci|kacta|kadar|nasil|ner[ed]\w*|ne|neler|hangi\w*|kim|kimin|kime|kimler\w*'
		. '|siparis\w*|kargo\w*|hazir\w*|havale\w*|dekont\w*|odeme\w*|onay\w*|iade\w*|iptal\w*|degisim\w*|link\w*|gonder\w*|mesaj\w*|soru\w*|yazan\w*|cevap\w*|yorum\w*|musteri\w*'
		. '|fiyat\w*|sto[kg]\w*|adet\w*|tane|tanesi\w*|lira\w*|tl|yuzde\w*|kupon\w*|kampanya\w*|urun\w*|beden|bedeni\w*|renk|rengi\w*|secenek\w*|tuken\w*|biten\w*|bitti|kalan|kaldi|azal|azald\w*|azalt\w*|azalan\w*|eksil\w*'
		. '|yap|yapa\w*|yapi[lns]\w*|ekle\w*|arti|artir\w*|arttir\w*|artsin|yuksel\w*|zam|zamm\w*|zamli|zamla\w*|indir\w*|dusu\w*|cikar\w*|geldi|olsun|olur|oldu|olustur\w*|ac|acik|acar|acayim|acalim|kapat\w*|kapali|yayin\w*|taslak\w*|taslag\w*|gizle\w*|goster\w*|kaldir\w*'
		. '|sil|silsene|silin\w*|silmek|silebil\w*|bekle\w*|getir\w*|bul|bulur|bak|bakar|bakalim|bakayim|var|mi|mu|misin|musun|bana|benim|en|cok|cogu|yeni|icin|ile|ve|bir|acaba|lutfen'
		. '|ayar|ayarlar\w*|ayari\w*|rapor\w*|vitrin\w*|logo\w*|ucret\w*|yontem\w*|tum|tumu\w*|butun\w*|hepsi\w*|magaza\w*|modul|moduller\w*|toplam\w*)$/';
	private const UP     = '/^(arti|artir\w*|arttir\w*|artsin|yukselt\w*|zam|zamm\w*|zamli|zamla\w*|ekle\w*|geldi)$/';
	private const DOWN   = '/^(indir(?!im)\w*|dusur\w*|dusu[kr]|azalt\w*|eksilt\w*)$/';

	/** What a page is asked for by; the app knows its name and icon. The first that fits comes first. */
	private const PAGES = [
		'urunler/yeni'     => '/\b(yeni urun|urun (ekle|olustur))/',
		'kampanyalar/yeni' => '/\byeni kupon/',
		'siparisler/link'  => '/\bodeme link/',
		'ayarlar/kargo'    => '/\bkargo (ucret|ayar)/',
		'ayarlar/odeme'    => '/\bodeme (yontem|ayar|sekl)|\bkapida odeme|\biban/',
		'ayarlar/satici'   => '/\bsatici bilgi|\byasal bilgi/',
		'ayarlar/magaza'   => '/\bmagaza (bilgi|ad)/',
		'ayarlar/iletisim' => '/\biletisim|\bmagaza (telefon|adres)/',
		'ayarlar/profil'   => '/\bkoyu\b|\bgorunum|\bprofil/',
		'ayarlar/moduller' => '/\bmodul/',
		'raporlar'         => '/\brapor/',
		'musteriler'       => '/\bmusteri/',
		'kampanyalar'      => '/\bkampanya|\bkupon/',
		'vitrin/logo'      => '/\blogo/',
		'vitrin'           => '/\bvitrin|\bana sayfa/',
		'bildirimler'      => '/\bbildirim/',
		'ayarlar'          => '/\bayar/',
	];

	public static function register(): void {
		StoreAppApi::route( 'brain', 'GET', 'hints', 'edit_shop_orders', [], self::class );
		StoreAppApi::route( 'brain', 'POST', 'ask', 'edit_shop_orders', [
			'q'    => [ 'type' => 'string', 'default' => '', 'maxLength' => 300 ],
			'pick' => [ 'type' => 'integer', 'default' => 0, 'minimum' => 0 ],
		], self::class );
		StoreAppApi::route( 'brain/do', 'POST', 'run', 'edit_shop_orders', [
			'do'   => [ 'type' => 'string', 'default' => '', 'maxLength' => 20 ],
			'id'   => [ 'type' => 'integer', 'default' => 0, 'minimum' => 0 ],
			'set'  => [ 'type' => 'object', 'default' => [] ],
			'seen' => [ 'type' => 'object', 'default' => [] ],
		], self::class );
	}

	/** Names for the sample sentences: they should be about this shop. */
	public static function hints(): array {
		$found = wc_get_products( [ 'status' => 'publish', 'type' => 'simple', 'stock_status' => 'instock', 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC' ] );
		// A name that is easily said: letters only, not a whole sentence.
		$short   = array_values( array_filter( $found, static fn( $product ) => (bool) preg_match( '/^[\p{L} ]{3,22}$/u', StoreAppApi::text( $product->get_name() ) ) ) );
		$product = $short[0] ?? null;
		$order   = wc_get_orders( [ 'type' => 'shop_order', 'status' => StoreAppApi::paid_statuses(), 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC' ] )[0] ?? null;
		return [
			'product' => $product ? StoreAppApi::text( $product->get_name() ) : '',
			'price'   => $product ? (float) $product->get_price() : 0,
			'person'  => $order ? trim( StoreAppApi::text( $order->get_billing_first_name() ) ) : '',
			'coupons' => current_user_can( 'publish_shop_coupons' ),
		];
	}

	/* ------------------------------------------------------------- Words */

	private static function low( string $text ): string {
		return mb_strtolower( strtr( $text, [ 'I' => 'ı', 'İ' => 'i' ] ) );
	}

	/** Without Turkish letters: "Gömleğin" and "gomlegin" are the same word. */
	private static function flat( string $text ): string {
		return strtolower( remove_accents( strtr( self::low( $text ), [ 'ı' => 'i', "i\u{0307}" => 'i' ] ) ) );
	}

	/** The sentence as Brain reads it: whole, word by word, and the words that name something. */
	private static function hear( string $said ): array {
		$low = self::low( trim( preg_replace( '/\s+/u', ' ', $said ) ) );
		// 1.250 is a thousand, 12,5 has a half; a full stop at the end is neither.
		$low = preg_replace( [ '/(\d)\.(?=\d{3}(?!\d))/', '/(\d),(?=\d)/', '/[?!“”"]/u', '/\.(?!\d)/' ], [ '$1', '$1.', ' ', ' ' ], $low );
		$own = array_values( array_filter( array_map( static fn( $word ) => trim( preg_split( '/[\'’`]/u', $word )[0], ".,;:()#-" ), preg_split( '/\s+/u', $low ) ), 'strlen' ) );
		$out = [ 'text' => self::flat( $low ), 'own' => $own, 'words' => array_map( [ self::class, 'flat' ], $own ), 'names' => [] ];
		foreach ( $out['words'] as $n => $word ) {
			if ( strlen( $word ) > 2 && ! preg_match( self::PLAIN, $word ) ) {
				$out['names'][ $word ] = $own[ $n ];
			}
		}
		return $out;
	}

	private static function says( array $said, string $pattern ): bool {
		return (bool) preg_grep( $pattern, $said['words'] );
	}

	/** A word against a part of a name: begun ("ayş"), whole, or with an ending ("gömleğin" for "gömlek"). */
	private static function near( string $word, string $part ): bool {
		return strlen( $part ) > 2 && strlen( $word ) > 2 && ( str_starts_with( $part, $word ) || str_starts_with( $word, $part ) || strlen( $word ) > 4 && strlen( $part ) > 4 && substr( $word, 0, 4 ) === substr( $part, 0, 4 ) );
	}

	private static function pieces( string $name ): array {
		return array_values( array_filter( preg_split( '/[^a-z0-9]+/', self::flat( StoreAppApi::text( $name ) ) ), static fn( $part ) => strlen( $part ) > 2 ) );
	}

	/* ------------------------------------------------------- Who and which */

	/** Product numbers for the named words: [ all that fit best, those whose whole name was said ]. */
	private static function shelf( array $names ): array {
		global $wpdb;
		if ( ! $names || ! current_user_can( 'edit_products' ) ) {
			return [ [], [] ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Names only; the words are compared in PHP because Turkish endings change letters.
		$all  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ( 'publish', 'draft', 'pending', 'private' ) ORDER BY ID DESC LIMIT %d", self::SHELF ) );
		$best = [];
		$full = [];
		$top  = 0;
		foreach ( $all as $row ) {
			$parts = self::pieces( $row->post_title );
			$hits  = count( array_filter( array_keys( $names ), static fn( $word ) => (bool) array_filter( $parts, static fn( $part ) => self::near( (string) $word, $part ) ) ) );
			if ( ! $hits ) {
				continue;
			}
			if ( ! array_filter( $parts, static fn( $part ) => ! array_filter( array_keys( $names ), static fn( $word ) => self::near( (string) $word, $part ) ) ) ) {
				$full[] = (int) $row->ID;
			}
			if ( $hits > $top ) {
				$best = [];
				$top  = $hits;
			}
			if ( $hits === $top ) {
				$best[] = (int) $row->ID;
			}
		}
		return [ $best, $full ];
	}

	/** Orders of the people named, the latest first; an address or a product with that word is not a person. */
	private static function people( array $names ): array {
		global $wpdb;
		$orders = [];
		foreach ( array_slice( $names, 0, 3, true ) as $word => $own ) {
			// Capital and small ı/i do not match in the database; any letter may stand there.
			$like = str_replace( [ 'ı', 'i' ], '_', $wpdb->esc_like( mb_substr( $own, 0, 4 ) ) ) . '%';
			$ids  = $wpdb->get_col( StoreAppPeople::hpos()
				? $wpdb->prepare( "SELECT DISTINCT a.order_id FROM {$wpdb->prefix}wc_order_addresses a INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = a.order_id AND o.type = 'shop_order' WHERE a.address_type = 'billing' AND ( a.first_name LIKE %s OR a.first_name LIKE %s OR a.last_name LIKE %s ) ORDER BY a.order_id DESC LIMIT %d", $like, '% ' . $like, $like, self::NEAR ) // phpcs:ignore WordPress.DB
				: $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( '_billing_first_name', '_billing_last_name' ) AND ( meta_value LIKE %s OR meta_value LIKE %s ) ORDER BY post_id DESC LIMIT %d", $like, '% ' . $like, self::NEAR ) ); // phpcs:ignore WordPress.DB
			foreach ( array_map( 'intval', $ids ) as $id ) {
				$order = $orders[ $id ] ?? wc_get_order( $id );
				if ( $order instanceof \WC_Order && 'shop_order' === $order->get_type() && ! in_array( $order->get_status(), [ 'checkout-draft', 'auto-draft', 'trash' ], true ) ) {
					$orders[ $id ] = $order;
				}
			}
		}
		// "ayşenin" holds the name; "zeynebin" has changed its last letter, so it is tried only when nobody fits better.
		$tests = [ static fn( $word, $part ) => str_starts_with( $part, $word ) || str_starts_with( $word, $part ), [ self::class, 'near' ] ];
		foreach ( $tests as $fits ) {
			$most  = 0;
			$found = [];
			foreach ( $orders as $id => $order ) {
				$parts = self::pieces( StoreAppApi::buyer( $order ) );
				$hits  = count( array_filter( array_keys( $names ), static fn( $word ) => (bool) array_filter( $parts, static fn( $part ) => $fits( (string) $word, $part ) ) ) );
				if ( $hits > $most ) {
					$found = [];
					$most  = $hits;
				}
				if ( $hits && $hits === $most ) {
					$found[ $id ] = $order;
				}
			}
			if ( $found ) {
				krsort( $found );
				return array_values( $found );
			}
		}
		return [];
	}

	/** Orders by an e-mail address or a phone number, however the number was spaced. */
	private static function reached( array $said ): array {
		global $wpdb;
		$mail  = current( preg_grep( '/^[^@\s]+@[^@\s]*$/', $said['own'] ) ) ?: '';
		$phone = ltrim( preg_replace( '/^(0090|90)(?=5)/', '', preg_replace( '/\D/', '', implode( '', preg_grep( '/^[\d()+-]+$/', $said['own'] ) ) ) ), '0' );
		if ( strlen( $mail ) < 4 && strlen( $phone ) < 7 ) {
			return [];
		}
		$field = strlen( $mail ) > 3 ? 'email' : 'phone';
		$like  = 'email' === $field ? $wpdb->esc_like( $mail ) . '%' : '%' . implode( '%', str_split( $phone ) ) . '%';
		$ids   = $wpdb->get_col( StoreAppPeople::hpos()
			? $wpdb->prepare( "SELECT a.order_id FROM {$wpdb->prefix}wc_order_addresses a WHERE a.address_type = 'billing' AND a.%i LIKE %s ORDER BY a.order_id DESC LIMIT %d", $field, $like, self::NEAR ) // phpcs:ignore WordPress.DB
			: $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s ORDER BY post_id DESC LIMIT %d", '_billing_' . $field, $like, self::NEAR ) ); // phpcs:ignore WordPress.DB
		$found = array_filter( array_map( 'wc_get_order', $ids ), static fn( $order ) => $order instanceof \WC_Order && 'shop_order' === $order->get_type() && ! $order->has_status( [ 'checkout-draft', 'auto-draft', 'trash' ] ) );
		return array_values( 'email' === $field ? $found : array_filter( $found, static fn( $order ) => str_contains( preg_replace( '/\D/', '', $order->get_billing_phone() ), $phone ) ) );
	}

	private static function numbered( array $said ): ?\WC_Order {
		foreach ( $said['words'] as $word ) {
			if ( ! ctype_digit( $word ) || strlen( $word ) < 2 ) {
				continue;
			}
			$order = wc_get_order( (int) $word );
			foreach ( $order instanceof \WC_Order && $order->get_order_number() === $word ? [ $order ] : array_filter( array_map( 'wc_get_order', array_slice( wc_order_search( $word ), 0, 20 ) ) ) as $one ) {
				if ( $one instanceof \WC_Order && 'shop_order' === $one->get_type() && $one->get_order_number() === $word ) {
					return $one;
				}
			}
		}
		return null;
	}

	private static function rows( array $orders, int $most = 5 ): array {
		return array_map( [ StoreAppApi::class, 'order_row' ], array_slice( $orders, 0, $most ) );
	}

	private static function goods( array $ids, int $most = self::EACH ): array {
		return array_values( array_map( [ StoreAppApi::class, 'product_row' ], array_filter( array_map( 'wc_get_product', array_slice( $ids, 0, $most ) ) ) ) );
	}

	private static function waiting( array $statuses ): array {
		$found = wc_get_orders( [ 'type' => 'shop_order', 'status' => $statuses, 'limit' => self::EACH, 'orderby' => 'date', 'order' => 'ASC', 'paginate' => true ] );
		return [ 'orders' => self::rows( $found->orders, self::EACH ), 'count' => (int) $found->total ];
	}

	/* --------------------------------------------------------------- Ask */

	public static function ask( \WP_REST_Request $request ): array {
		$said = self::hear( (string) $request['q'] );
		if ( ! $said['words'] ) {
			return [ 'kind' => 'empty' ];
		}
		return self::wish( $said, (int) $request['pick'] ) ?? self::find( $said, trim( (string) $request['q'] ) ) ?? [ 'kind' => 'none' ];
	}

	/** Something to be done: shown as old and new, never done here. */
	private static function wish( array $said, int $pick ): ?array {
		$text = $said['text'];
		$who  = static function () use ( $said ): array {
			$one = self::numbered( $said );
			return $one ? [ $one ] : self::people( $said['names'] );
		};
		if ( self::says( $said, '/^(sil|silsene|silmek|silebil\w*)$/' ) || preg_match( '/\biade (et|yap)|\biadesini (yap|ode)|\biptal et|\bpara(sini|yi)? (iade|geri|gonder)/', $text ) ) {
			$orders = $who();
			return [ 'kind' => 'hands', 'refund' => str_contains( $text, 'iade' ) || str_contains( $text, 'para' ), 'orders' => self::rows( $orders ), 'open' => 1 === count( $orders ) && StoreAppRefund::open( $orders[0] ) ];
		}
		if ( self::says( $said, '/^(havale|odeme|dekont)/' ) && self::says( $said, '/^onayla/' ) ) {
			$orders = array_filter( $who(), static fn( $order ) => $order->has_status( [ 'on-hold', 'pending' ] ) );
			return [ 'kind' => 'approve' ] + ( $orders ? [ 'orders' => self::rows( $orders ), 'count' => count( $orders ) ] : self::waiting( [ 'on-hold' ] ) );
		}
		if ( self::says( $said, '/^(magaza|site)/' ) && self::says( $said, '/^(kapat|ac$|acar|acayim|acalim)/' ) ) {
			return self::shop( ! self::says( $said, '/^kapat/' ) );
		}
		$percent = preg_match( '/(?:%|\byuzde)\s*(\d+(?:\.\d+)?)/', $text, $found ) ? (float) $found[1] : 0.0;
		$rest    = $percent ? str_replace( $found[0], ' ', $text ) : $text;
		$number  = preg_match( '/(?<![\w.])\d+(?:\.\d+)?/', $rest, $found ) ? (float) $found[0] : null;
		if ( self::says( $said, '/^kupon/' ) && ( $percent || null !== $number ) && current_user_can( 'publish_shop_coupons' ) ) {
			return self::coupon( $percent, (float) $number );
		}
		if ( str_contains( $text, 'link' ) && $said['names'] ) {
			return self::link( $said, $pick );
		}
		return self::product( $said, $pick, $percent, $number, $rest );
	}

	private static function shop( bool $open ): ?array {
		/** Whoever runs the store for its owner may keep opening and closing to itself (a trial store). */
		if ( ! apply_filters( 'codela_store_app_opens', StorePanel::coming_soon_supported() ) ) {
			return [ 'kind' => 'closed' ];
		}
		$now = StorePanel::is_launched();
		return [ 'kind' => 'shop', 'open' => $open, 'same' => $open === $now, 'plan' => [ 'do' => 'open', 'id' => 0, 'set' => [ 'open' => $open ], 'seen' => [ 'open' => $now ] ] ];
	}

	private static function coupon( float $percent, float $number ): array {
		if ( $percent > self::MOST_OFF || ! $percent && $number <= 0 ) {
			return [ 'kind' => 'toomuch', 'most' => self::MOST_OFF ];
		}
		$value = $percent ?: round( $number, wc_get_price_decimals() );
		$base  = 'INDIRIM' . (int) $value . ( $percent ? '' : 'TL' );
		for ( $code = $base, $n = 2; StoreAppCoupons::find( strtolower( $code ) ) || StoreAppCoupons::find( $code ); $n++ ) {
			$code = $base . '-' . $n;
		}
		$set = [ 'code' => $code, 'kind' => $percent ? 'percent' : 'amount', 'value' => $value ];
		return [ 'kind' => 'coupon', 'plan' => [ 'do' => 'coupon', 'id' => 0, 'set' => $set, 'seen' => [] ] ] + $set;
	}

	private static function link( array $said, int $pick ): array {
		$ids   = [];
		$names = $said['names'];
		// "luna ve atlas saksı": the words left over after one product name the next.
		for ( $turn = 0; $names && $turn < 5; $turn++ ) {
			[ $best, $full ] = self::shelf( $names );
			$group           = $full ?: $best;
			if ( ! $group ) {
				break;
			}
			if ( count( $group ) > 1 && ! $full ) {
				$group = array_values( array_intersect( $group, [ $pick ] ) );
				if ( ! $group ) {
					return [ 'kind' => 'which', 'products' => self::goods( $best ), 'more' => count( $best ) > self::EACH ];
				}
			}
			$ids   = array_merge( $ids, $group );
			$parts = array_merge( ...array_map( static fn( $id ) => self::pieces( get_post_field( 'post_title', $id, 'raw' ) ), $group ) );
			$names = array_filter( $names, static fn( $word ) => ! array_filter( $parts, static fn( $part ) => self::near( (string) $word, $part ) ), ARRAY_FILTER_USE_KEY );
		}
		$lines = [];
		$asks  = [];
		foreach ( array_slice( array_unique( $ids ), 0, self::EACH ) as $id ) {
			$line = StoreAppLink::offer( wc_get_product( $id ) );
			if ( $line && $line['options'] ) {
				$chosen = array_values( array_filter( $line['options'], static fn( $option ) => $option['id'] === $pick || array_intersect( self::sizes( $option['name'] ), $said['words'] ) ) );
				$asks   = 1 === count( $chosen ) ? $asks : ( $asks ?: $line );
				$line   = 1 === count( $chosen ) ? [ 'name' => $line['name'] . ', ' . $chosen[0]['name'], 'image' => $line['image'] ] + $chosen[0] : null;
			}
			if ( $line ) {
				$lines[] = $line;
			}
		}
		if ( $asks ) {
			return [ 'kind' => 'which', 'image' => $asks['image'], 'name' => $asks['name'], 'options' => array_map( static fn( $option ) => [ 'id' => $option['id'], 'name' => $option['name'], 'price' => $option['price'] ], $asks['options'] ) ];
		}
		return $lines ? [ 'kind' => 'link', 'lines' => $lines, 'open' => StorePanel::is_launched() ] : [ 'kind' => 'pages', 'pages' => [ 'siparisler/link' ] ];
	}

	/** "Beden: S, Renk: Siyah" => [ s, siyah ]: an option may be named by a word shorter than a name is. */
	private static function sizes( string $name ): array {
		return array_values( array_filter( preg_split( '/[^a-z0-9]+/', self::flat( preg_replace( '/[^,:]+:/u', '', $name ) ) ), 'strlen' ) );
	}

	/** Price, discount, stock and whether it is on sale: one product at a time. */
	private static function product( array $said, int $pick, float $percent, ?float $number, string $rest ): ?array {
		$text   = $said['text'];
		$says   = static fn( string $pattern ): bool => self::says( $said, $pattern );
		// "950 liraya", "12'ye": the number is where it should end, not how much is added.
		$toward = (bool) preg_match( '/\d\s*(?:lira|tl|₺|adet)?\s*[\'’]?y?[ae](?=\s|$)/u', $rest );
		$up     = $says( self::UP );
		$down   = $says( self::DOWN ) || $says( '/^cikar/' ) && ! $toward;
		$money  = $says( '/^(fiyat\w*|zam|zamm\w*|lira\w*|tl)$/' ) || (bool) preg_match( '/₺|\d(tl|lira)/u', $text );
		$sale   = $says( '/^indirim/' ) && ( $percent || $money && null !== $number );
		$stock  = $says( '/^(sto[kg]\w*|adet\w*|tane|tanesi\w*)$/' );
		$show   = (bool) preg_match( '/\byayina|\byayinla|\bsatisa ac/', $text );
		$hide   = (bool) preg_match( '/\byayindan|\btaslag|\bsatistan|\bgizle/', $text );
		$every  = $says( '/^(butun|tum|tumu\w*|hepsi\w*)$/' ) && $says( '/^(fiyat|zam|urun|indirim)/' ) && ( $percent || null !== $number );
		if ( ! current_user_can( 'edit_products' ) ) {
			return null;
		}
		if ( $every ) {
			return [ 'kind' => 'every' ];
		}
		if ( ! ( $sale || $money && ( null !== $number || $percent && ( $up || $down ) ) || $stock && null !== $number || $show || $hide ) ) {
			return null;
		}
		$chosen = $pick ? wc_get_product( $pick ) : null;
		if ( $chosen instanceof \WC_Product_Variation ) {
			$ids = [ $chosen->get_parent_id() ];
		} elseif ( $chosen instanceof \WC_Product ) {
			$ids = [ $pick ];
		} else {
			[ $best, $full ] = self::shelf( $said['names'] );
			$ids             = $full ?: $best;
		}
		if ( ! $ids ) {
			return null;
		}
		if ( count( $ids ) > 1 ) {
			return [ 'kind' => 'which', 'products' => self::goods( $ids ), 'more' => count( $ids ) > self::EACH ];
		}
		$product = StoreAppApi::load_product( $ids[0] );
		if ( is_wp_error( $product ) || ! $product->is_type( [ 'simple', 'variable' ] ) ) {
			return [ 'kind' => 'products', 'products' => self::goods( $ids ) ];
		}
		$base = [ 'product' => StoreAppApi::product_row( $product ) ];
		if ( $show || $hide ) {
			$now = 'publish' === $product->get_status();
			return $base + [ 'kind' => 'visible', 'to' => $show, 'same' => $now === $show, 'plan' => [ 'do' => 'visible', 'id' => $product->get_id(), 'set' => [ 'visible' => $show ], 'seen' => [ 'visible' => $now ] ] ];
		}
		if ( $stock && ! $money && ! $percent ) {
			return $base + self::stock( $product, $chosen, $said, (int) round( $number ), $up, $down );
		}
		return $base + self::price( $product, $sale, $percent, $number, $up, $down, $toward );
	}

	private static function stock( \WC_Product $product, $chosen, array $said, int $number, bool $up, bool $down ): array {
		$item = $product;
		if ( $product->is_type( 'variable' ) ) {
			$options = array_values( array_filter( array_map( 'wc_get_product', $product->get_children() ), static fn( $option ) => $option instanceof \WC_Product_Variation ) );
			$name    = static fn( $option ) => StoreAppApi::text( wp_strip_all_tags( wc_get_formatted_variation( $option, true, false ) ) );
			$named   = $chosen instanceof \WC_Product_Variation ? [ $chosen ] : array_values( array_filter( $options, static fn( $option ) => (bool) array_intersect( self::sizes( $name( $option ) ), $said['words'] ) ) );
			$named   = 1 === count( $options ) ? $options : $named;
			if ( 1 !== count( $named ) ) {
				return [ 'kind' => 'which', 'name' => StoreAppApi::text( $product->get_name() ), 'options' => array_map( static fn( $option ) => [ 'id' => $option->get_id(), 'name' => $name( $option ), 'stock' => true === $option->get_manage_stock() ? (int) $option->get_stock_quantity() : null ], $named ?: $options ) ];
			}
			$item = $named[0];
		}
		$was = true === $item->get_manage_stock() ? (int) $item->get_stock_quantity() : null;
		$now = $up ? (int) $was + $number : ( $down ? (int) $was - $number : $number );
		if ( $now < 0 || $down && null === $was ) {
			return [ 'kind' => 'short', 'was' => $was ];
		}
		return [ 'kind' => 'stock', 'option' => $item === $product ? '' : $name( $item ), 'from' => $was, 'to' => $now, 'same' => $was === $now, 'plan' => [ 'do' => 'stock', 'id' => $item->get_id(), 'set' => [ 'stock' => $now ], 'seen' => [ 'stock' => $was ] ] ];
	}

	/** The two prices as they are stored; for options only when every one of them costs the same. */
	private static function pair( \WC_Product $product ): ?array {
		$plain = static fn( $value ): string => (string) wc_format_decimal( $value, false, true );
		$items = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : [ $product ];
		$pairs = array_unique( array_map( static fn( $item ) => wp_json_encode( [ $plain( $item->get_regular_price( 'edit' ) ), $plain( $item->get_sale_price( 'edit' ) ) ] ), $items ) );
		return 1 === count( $pairs ) ? json_decode( reset( $pairs ), true ) : null;
	}

	/** On a discounted product the owner means the price the customer sees. */
	private static function price( \WC_Product $product, bool $sale, float $percent, ?float $number, bool $up, bool $down, bool $toward ): array {
		$pair = self::pair( $product );
		if ( ! $pair ) {
			return [ 'kind' => 'apart' ];
		}
		[ $regular, $cut ] = $pair;
		$off  = '' !== $cut && (float) $cut < (float) $regular;
		$cash = $off ? (float) $cut : (float) $regular;
		if ( $sale && $percent > self::MOST_OFF ) {
			return [ 'kind' => 'toomuch', 'most' => self::MOST_OFF ];
		}
		if ( '' === $regular && ( $percent || $up || $down || $sale ) ) {
			return [ 'kind' => 'noprice' ];
		}
		// A discount is taken from the real price, everything else from the one the customer sees.
		$start = $sale ? (float) $regular : $cash;
		$to    = $start * ( 1 + ( $up && ! $sale ? 1 : -1 ) * $percent / 100 );
		if ( ! $percent ) {
			$to = $toward || ! $sale && ! $up && ! $down ? (float) $number : $start + ( $up && ! $sale ? 1 : -1 ) * $number;
		}
		// A whole price stays whole.
		$digits = floor( $cash ) === $cash && ( ! $number || floor( $number ) === $number ) ? 0 : wc_get_price_decimals();
		$to     = round( $to, $digits );
		if ( $to <= 0 ) {
			return [ 'kind' => 'toolow' ];
		}
		$plain = static fn( float $value ): string => (string) wc_format_decimal( $value, false, true );
		if ( $sale && $to < (float) $regular || $off && ! $percent && $to < (float) $regular ) {
			$set = [ 'price' => $regular, 'sale' => $plain( $to ) ];
		} elseif ( $off && $percent ) {
			$set = [ 'price' => $plain( round( (float) $regular * ( 1 + ( $up ? 1 : -1 ) * $percent / 100 ), $digits ) ), 'sale' => $plain( $to ) ];
		} else {
			$set = [ 'price' => $plain( $to ), 'sale' => '' ];
		}
		return [
			'kind' => 'price',
			'off'  => '' !== $set['sale'],
			'from' => '' === $regular ? null : $cash,
			'to'   => $to,
			'same' => $cash === $to && '' !== $regular,
			'jump' => $cash > 0 && ! ( $sale && $percent ) ? (int) round( ( $to - $cash ) / $cash * 100 ) : 0,
			'lost' => $off && '' === $set['sale'],
			'plan' => [ 'do' => 'price', 'id' => $product->get_id(), 'set' => $set, 'seen' => [ 'price' => $regular, 'sale' => $cut ] ],
		];
	}

	/* -------------------------------------------------------------- Find */

	private static function find( array $said, string $title ): ?array {
		$text = $said['text'];
		if ( preg_match( '/\bmagazam\w* (gor|goster|bak)|\bsitem\w* (gor|goster|bak)/', $text ) ) {
			return [ 'kind' => 'visit' ];
		}
		// A complete title can include a number or belong to a product older than the fuzzy search window.
		// Leave bare numbers, #order and single stock codes to the usual lookups.
		if ( $said['names'] && current_user_can( 'edit_products' ) && ! str_starts_with( $title, '#' ) && ( count( $said['own'] ) > 1 || ! preg_match( '/[0-9-]/', $title ) ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only IDs of matching products; same visibility as shelf().
			$exact = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ( 'publish', 'draft', 'pending', 'private' ) AND post_title = %s ORDER BY ID DESC",
				$title
			) ) );
			if ( $exact ) {
				return [ 'kind' => 'products', 'products' => self::goods( $exact ), 'count' => count( $exact ) ];
			}
		}
		$one  = self::numbered( $said );
		if ( $one ) {
			return [ 'kind' => 'order', 'orders' => self::rows( [ $one ] ) ];
		}
		$orders = self::reached( $said );
		if ( $orders ) {
			$people = StoreAppPeople::of( $orders, self::EACH );
			return [ 'kind' => 'people', 'customers' => $people, 'orders' => count( $people ) < 2 ? self::rows( $orders ) : [], 'products' => [] ];
		}
		// A stock code has a figure or a dash in it.
		foreach ( current_user_can( 'edit_products' ) ? preg_grep( '/[\d-]/', $said['own'] ) : [] as $word ) {
			$id = strlen( $word ) > 2 ? wc_get_product_id_by_sku( $word ) : 0;
			if ( $id ) {
				$id = wp_get_post_parent_id( $id ) ?: $id;
				return [ 'kind' => 'products', 'products' => self::goods( [ $id ] ), 'count' => 1 ];
			}
		}
		if ( $said['names'] ) {
			$orders          = self::people( $said['names'] );
			$people          = StoreAppPeople::of( $orders, self::EACH );
			[ $best, $full ] = self::shelf( $said['names'] );
			if ( $orders ) {
				return [ 'kind' => 'people', 'customers' => $people, 'orders' => count( $people ) < 2 ? self::rows( $orders ) : [], 'products' => self::goods( $full ) ];
			}
			if ( $best ) {
				return [ 'kind' => 'products', 'products' => self::goods( $full ?: $best ), 'count' => count( $full ?: $best ) ];
			}
		}
		if ( preg_match( '/\bsto[kg]|\bazal|\btuken|\bbiten|\bbitti/', $text ) && current_user_can( 'edit_products' ) ) {
			$low = StoreAppApi::low_ids();
			return [ 'kind' => 'low', 'products' => self::goods( $low ), 'count' => count( $low ) ];
		}
		if ( preg_match( '/\ben cok\b.*\bsat|\bcok satan/', $text ) ) {
			return [ 'kind' => 'best', 'period' => 'month', 'report' => self::report( 'month' ) ];
		}
		$pages = array_keys( array_filter( self::PAGES, static fn( $pattern ) => (bool) preg_match( $pattern, $text ) ) );
		if ( StoreAppTeam::duty() ) {
			$pages = array_values( array_diff( $pages, [ 'ayarlar/odeme', 'ayarlar/satici' ] ) );
		}
		if ( $pages ) {
			return [ 'kind' => 'pages', 'pages' => array_slice( $pages, 0, 4 ) ];
		}
		if ( preg_match( '/\bsati[sl]|\bsatt|\bciro|\bkazan|\bgelir/', $text ) ) {
			if ( preg_match( '/\bdun\b/', $text ) ) {
				$day = StoreAppApi::hours()['yesterday'];
				return [ 'kind' => 'yesterday', 'total' => round( array_sum( array_column( $day, 1 ) ), 2 ), 'count' => count( $day ) ];
			}
			$period = preg_match( '/\bhafta|\b7 gun/', $text ) ? 'week' : ( preg_match( '/\bay(in|lik|ki)?\b|\b30 gun/', $text ) ? 'month' : 'day' );
			return [ 'kind' => 'sales', 'period' => $period, 'report' => self::report( $period ) ];
		}
		if ( preg_match( '/\biade|\bdegisim/', $text ) ) {
			return [ 'kind' => 'refunds', 'tickets' => array_values( array_filter( StoreAppPeople::asking(), static fn( $ticket ) => in_array( $ticket['type'], [ 'return', 'exchange' ], true ) ) ) ] + self::waiting( [ 'refunded' ] );
		}
		if ( preg_match( '/\bkargo|\bhazirla|\bgonderilecek/', $text ) ) {
			return [ 'kind' => 'ready' ] + self::waiting( [ 'processing' ] );
		}
		if ( preg_match( '/\bhavale|\bdekont|\bodeme/', $text ) ) {
			return [ 'kind' => 'unpaid' ] + self::waiting( [ 'on-hold' ] );
		}
		if ( preg_match( '/\bmesaj|\bsoru|\byazan|\bcevap/', $text ) ) {
			return [ 'kind' => 'talks', 'on' => StoreAppPeople::support_on(), 'tickets' => StoreAppPeople::asking(), 'count' => StoreAppPeople::waiting() ];
		}
		if ( preg_match( '/\bsiparis/', $text ) ) {
			$found = wc_get_orders( [ 'type' => 'shop_order', 'status' => StoreAppApi::live_statuses(), 'limit' => 5, 'orderby' => 'date', 'order' => 'DESC' ] );
			return [ 'kind' => 'latest', 'orders' => self::rows( $found ) ];
		}
		return null;
	}

	private static function report( string $period ): array {
		$request           = new \WP_REST_Request( 'GET' );
		$request['period'] = $period;
		return StoreAppReports::report( $request );
	}

	/* ---------------------------------------------------------------- Do */

	/** The page that owns the record saves it, so a price from Brain and one from its form are the same thing. */
	private static function send( string $path, array $body ) {
		$request = new \WP_REST_Request( 'POST', '/' . StoreAppApi::NS . '/panel/' . $path );
		foreach ( $body as $name => $value ) {
			$request->set_param( $name, $value );
		}
		$response = rest_do_request( $request );
		return $response->is_error() ? $response->as_error() : $response->get_data();
	}

	/** Makes the approved change, if the record is still as it was shown, and says how to take it back. */
	public static function run( \WP_REST_Request $request ) {
		$do   = (string) $request['do'];
		$id   = (int) $request['id'];
		$set  = (array) $request['set'];
		$seen = (array) $request['seen'];
		$back = [ 'do' => $do, 'id' => $id, 'set' => $seen, 'seen' => $set ];
		if ( ! in_array( $do, self::CHANGES, true ) ) {
			return StoreAppApi::fail( 'unknown' );
		}
		if ( 'coupon' === $do ) {
			$made = self::send( 'coupons', [ 'code' => (string) ( $set['code'] ?? '' ), 'kind' => (string) ( $set['kind'] ?? '' ), 'value' => wc_format_localized_price( (string) ( $set['value'] ?? '' ) ) ] );
			return is_wp_error( $made ) ? $made : [ 'coupon' => $made['id'], 'back' => [ 'do' => 'uncoupon', 'id' => $made['id'], 'set' => [], 'seen' => [] ] ];
		}
		if ( 'uncoupon' === $do ) {
			$gone = self::send( "coupons/$id/remove", [] );
			return is_wp_error( $gone ) ? $gone : [ 'back' => null ];
		}
		if ( 'open' === $do ) {
			if ( ! isset( $set['open'], $seen['open'] ) || (bool) $seen['open'] !== StorePanel::is_launched() || ! apply_filters( 'codela_store_app_opens', StorePanel::coming_soon_supported() ) ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$done = self::send( 'settings/status', [ 'open' => (bool) $set['open'] ] );
			return is_wp_error( $done ) ? $done : [ 'back' => $back ];
		}
		$item    = wc_get_product( $id );
		$parent  = $item instanceof \WC_Product_Variation ? $item->get_parent_id() : 0;
		$product = $item ? StoreAppApi::load_product( $parent ?: $id ) : StoreAppApi::fail( 'missing', 404 );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$children = $product->is_type( 'variable' ) ? $product->get_children() : [];
		if ( 'visible' === $do ) {
			$now  = [ 'visible' => 'publish' === $product->get_status() ];
			$body = [ 'visible' => (bool) ( $set['visible'] ?? false ) ];
		} elseif ( 'stock' === $do ) {
			$count = $set['stock'] ?? null;
			if ( null !== $count && ( ! is_int( $count ) || $count < 0 ) || $children && ! $parent ) {
				return StoreAppApi::fail( 'stock' );
			}
			$now  = [ 'stock' => true === $item->get_manage_stock() ? (int) $item->get_stock_quantity() : null ];
			$body = $parent ? [ 'variants' => [ $id => [ 'stock' => (string) $count ] ] ] : [ 'stock' => (string) $count ];
		} else {
			$pair = self::pair( $product );
			$now  = $pair ? [ 'price' => $pair[0], 'sale' => $pair[1] ] : [];
			$both = [ 'price' => wc_format_localized_price( (string) ( $set['price'] ?? '' ) ), 'sale' => wc_format_localized_price( (string) ( $set['sale'] ?? '' ) ) ];
			$body = $children ? [ 'variants' => array_fill_keys( $children, $both ) ] : $both;
		}
		// A sale, or somebody else, may have changed it while the question stood on the screen.
		if ( ! $now || $now !== array_intersect_key( $seen, $now ) || count( $now ) !== count( array_intersect_key( $seen, $now ) ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$done = self::send( 'products/' . $product->get_id(), $body );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return [ 'product' => StoreAppApi::product_row( wc_get_product( $product->get_id() ) ), 'back' => $back ];
	}
}
