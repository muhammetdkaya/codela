<?php
/**
 * Data for the store app's Ayarlar and Vitrin pages.
 *
 * Nothing is stored twice: the shop's details are WooCommerce's options, the
 * contact details and page sections are the ones the theme shows, and saving
 * follows the same rules as the wp-admin forms.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppSettings {

	/** Owner e-mails: name in the app => WooCommerce e-mail id. */
	private const MAILS = [ 'order' => 'new_order', 'cancelled' => 'cancelled_order', 'failed' => 'failed_order' ];
	private const STOCK = [ 'low' => 'woocommerce_notify_low_stock', 'out' => 'woocommerce_notify_no_stock' ];

	/** Theme switches the owner may change: name in the app => the theme's own setting. */
	private const LOOK = [ 'style' => 'shop_style', 'font' => 'site_font', 'glass' => 'glass_v2_enabled', 'menu' => 'menu_design', 'account' => 'account_design', 'downloads' => 'account_downloads_enabled', 'dock' => 'mobile_dock_enabled', 'thumbs' => 'product_gallery_thumbnails', 'nofooter' => 'mobile_footer_hidden', 'footer' => 'footer_text' ];

	/** What may be changed in a section and in its items; everything else is kept as it is. */
	private const SECTION_KEYS = [ 'enabled', 'title', 'description', 'source', 'limit', 'category_id' ];
	private const ITEM_KEYS    = [ 'enabled', 'title', 'subtitle', 'body', 'button_label', 'button_url', 'image_id', 'term_id' ];

	public static function register(): void {
		$route = static fn( string $path, string $method, string $handler, array $args = [] ) => StoreAppApi::route( $path, $method, $handler, StorePanel::CAP, $args, self::class );
		$route( 'settings', 'GET', 'settings' );
		$route( 'settings/store', 'POST', 'save_store', self::texts( [ 'name', 'email', 'address', 'city', 'postcode', 'state' ], 200 ) );
		$route( 'settings/status', 'POST', 'save_status', [ 'open' => [ 'type' => 'boolean', 'required' => true ] ] );
		$route( 'settings/contact', 'POST', 'save_contact', self::texts( [ 'phone', 'whatsapp', 'email', 'district', 'region' ], 254 ) + [
			'address' => [ 'type' => 'string', 'maxLength' => 500 ],
			'hours'   => [ 'type' => 'string', 'maxLength' => 300 ],
		] );
		$route( 'settings/notices', 'POST', 'save_notices', [
			'to' => [ 'type' => 'string', 'maxLength' => 254 ],
		] + array_fill_keys( array_keys( self::MAILS + self::STOCK ), [ 'type' => 'boolean' ] ) );
		$route( 'storefront', 'GET', 'storefront' );
		$route( 'storefront/logo', 'POST', 'save_logo', [ 'id' => [ 'type' => 'integer', 'minimum' => 0, 'required' => true ] ] );
		$route( 'storefront/accent', 'POST', 'save_accent', [ 'color' => [ 'type' => 'string', 'required' => true, 'maxLength' => 7 ] ] );
		$route( 'storefront/look', 'POST', 'save_look', [
			'gallery' => [ 'type' => 'string', 'enum' => [ 'theme', 'swipe' ] ],
			'profile' => [ 'type' => 'string', 'enum' => [ 'theme', 'codela' ] ],
			'font'    => [ 'type' => 'string', 'enum' => [ 'system', 'arial' ] ],
			'menu'    => [ 'type' => 'string', 'enum' => [ 'standard', 'editorial' ] ],
			'account' => [ 'type' => 'string', 'enum' => [ 'standard', 'editorial' ] ],
			'footer'  => [ 'type' => 'string', 'maxLength' => 300 ],
			'hideout' => [ 'type' => 'boolean' ],
			'style'   => [ 'type' => 'string', 'enum' => [ 'plain', 'classic', 'modern' ] ],
			'color'   => [ 'type' => 'string', 'maxLength' => 7 ],
		] + array_fill_keys( [ 'dock', 'thumbs', 'nofooter', 'glass', 'downloads' ], [ 'type' => 'boolean' ] ) );
		$page = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$route( 'storefront/pages/(?P<id>\d+)', 'POST', 'save_section', $page + [
			'section' => [ 'type' => 'string', 'required' => true, 'maxLength' => 64 ],
			'item'    => [ 'type' => 'string', 'default' => '', 'maxLength' => 64 ],
			'set'     => [ 'type' => 'object', 'required' => true ],
		] );
		$route( 'storefront/pages/(?P<id>\d+)/order', 'POST', 'save_order', $page + [
			'sections' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'maxItems' => 10, 'required' => true ],
		] );
	}

	private static function texts( array $names, int $max ): array {
		return array_fill_keys( $names, [ 'type' => 'string', 'default' => '', 'maxLength' => $max ] );
	}

	/* ----------------------------------------------------------- Ayarlar */

	/** Only facts needed to open the matching setting. Never put bank or seller data in the menu. */
	public static function missing(): array {
		if ( StoreAppTeam::duty() || StoreApp::service() ) {
			return [];
		}
		$seller = StoreAppMoney::seller();
		return array_keys( array_filter( [
			'payment'  => ! StorePanel::enabled_gateways(),
			'iban'     => StoreAppMoney::missing_iban(),
			'shipping' => ! StorePanel::turkey_shipping_methods(),
			'seller'   => ! trim( (string) ( $seller['legal_name'] ?? '' ) ) || ! trim( (string) ( $seller['address'] ?? '' ) ),
		] ) );
	}

	public static function settings(): array {
		$country = (string) get_option( 'woocommerce_default_country', 'TR' );
		$user    = wp_get_current_user();
		$admin   = current_user_can( 'manage_options' );
		$states  = [];
		foreach ( (array) WC()->countries->get_states( 'TR' ) as $code => $name ) {
			$states[] = [ 'code' => (string) $code, 'name' => StoreAppApi::text( (string) $name ) ];
		}
		return [
			'store'    => [
				'name'     => StoreAppApi::text( (string) get_option( 'blogname' ) ),
				'email'    => (string) get_option( 'woocommerce_email_from_address', '' ),
				'address'  => (string) get_option( 'woocommerce_store_address', '' ),
				'city'     => (string) get_option( 'woocommerce_store_city', '' ),
				'postcode' => (string) get_option( 'woocommerce_store_postcode', '' ),
				'state'    => str_starts_with( $country, 'TR:' ) ? substr( $country, 3 ) : '',
			],
			'states'   => $states,
			'complete' => StorePanel::store_info_complete(),
			'missing'  => self::missing(),
			'cover'    => self::cover(),
			'preset'   => StoreAppPresets::current(),
			'presets'  => (object) StoreAppPresets::names(),
			'domain'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'open'     => StorePanel::is_launched(),
			'closable' => StorePanel::coming_soon_supported(),
			'contact'  => self::contact(),
			'notices'  => self::notices(),
			'templates' => StoreAppTemplates::available(),
			'payment'  => array_map( [ StoreAppApi::class, 'text' ], StorePanel::enabled_gateways() ),
			'shipping' => array_map( [ StoreAppApi::class, 'text' ], StorePanel::turkey_shipping_methods() ),
			'user'     => [ 'name' => $user->display_name, 'email' => $user->user_email, 'admin' => $admin ],
			'seller'   => StoreAppTeam::duty() ? null : StoreAppMoney::seller(),
			'etbis'    => StoreAppTeam::duty() ? null : \Codela\Modules\Kvkk\Etbis::page(),
			'links'    => array_filter( [
				'codela'   => $admin ? admin_url( 'admin.php?page=codela-commerce-toolkit' ) : '',
				'woo'      => $admin ? admin_url( 'admin.php?page=wc-settings' ) : '',
				'wp'       => $admin ? admin_url() : '',
			] ),
		];
	}

	public static function save_store( \WP_REST_Request $request ) {
		if ( '' === trim( (string) $request['name'] ) ) {
			return StoreAppApi::fail( 'store' );
		}
		$problem = StorePanel::save_store_info( [ 'blogname' => $request['name'] ] + array_intersect_key( $request->get_params(), array_flip( [ 'email', 'address', 'city', 'postcode', 'state' ] ) ) );
		return '' === $problem ? self::settings() : StoreAppApi::fail( 'invalid_email' === $problem ? 'email' : 'address' );
	}

	public static function save_status( \WP_REST_Request $request ) {
		if ( ! StorePanel::coming_soon_supported() ) {
			return StoreAppApi::fail( 'failed', 409 );
		}
		StorePanel::set_launched( (bool) $request['open'] );
		return self::settings();
	}

	/** Contact sections on the shop's pages: they repeat the same details for visitors. */
	private static function contact_sections(): array {
		$found = [];
		foreach ( self::layout_pages() as $id ) {
			foreach ( self::layout( $id )['root']['innerBlocks'] ?? [] as $n => $block ) {
				$data = 'codela/section-contact' === $block['blockName'] ? codela_sections_clean( 'contact', $block['attrs']['data'] ?? [] ) : null;
				if ( is_array( $data ) ) {
					$found[] = [ $id, $n, $data ];
				}
			}
		}
		return $found;
	}

	/** One place for the details customers see; an empty one shows what the contact page still says. */
	public static function contact(): ?array {
		if ( ! function_exists( 'codela_public_contact' ) ) {
			return null;
		}
		$out     = array_intersect_key( codela_public_contact(), array_flip( [ 'phone', 'whatsapp', 'email', 'district', 'region' ] ) );
		$section = self::contact_sections()[0][2] ?? null;
		if ( $section ) {
			$out['phone'] = $out['phone'] ?: $section['phone'];
			$out['email'] = $out['email'] ?: $section['email'];
			$out         += [ 'address' => $section['address'], 'hours' => $section['hours'] ];
		}
		return $out;
	}

	/** "0532 000 00 00" and "532…" are how the number is said here; the theme's links need "+90…". */
	private static function phone( string $raw ): string {
		$raw    = trim( $raw );
		$digits = (string) preg_replace( '/\D+/', '', $raw );
		if ( '' === $digits || str_starts_with( $raw, '+' ) ) {
			return $raw;
		}
		if ( str_starts_with( $digits, '00' ) ) {
			return '+' . substr( $digits, 2 );
		}
		if ( 11 === strlen( $digits ) && '0' === $digits[0] ) {
			return '+9' . $digits;
		}
		return 10 === strlen( $digits ) && '0' !== $digits[0] ? '+90' . $digits : ( 12 === strlen( $digits ) && str_starts_with( $digits, '90' ) ? '+' . $digits : $raw );
	}

	public static function save_contact( \WP_REST_Request $request ) {
		if ( ! function_exists( 'codela_public_contact' ) ) {
			return StoreAppApi::fail( 'failed', 409 );
		}
		$new = codela_public_contact();
		foreach ( [ 'phone', 'whatsapp' ] as $key ) {
			$new[ $key ] = self::phone( (string) $request[ $key ] );
			if ( '' !== $new[ $key ] && '' === codela_public_contact_phone( $new[ $key ] ) ) {
				return StoreAppApi::fail( 'phone' );
			}
		}
		$new['email'] = trim( (string) $request['email'] );
		if ( '' !== $new['email'] && ! is_email( $new['email'] ) ) {
			return StoreAppApi::fail( 'email' );
		}
		// The map pin belongs to the old place: it goes when the district or city does.
		if ( $new['district'] !== trim( (string) $request['district'] ) || $new['region'] !== trim( (string) $request['region'] ) ) {
			$new['area_lat'] = '';
			$new['area_lon'] = '';
		}
		$new['district'] = (string) $request['district'];
		$new['region']   = (string) $request['region'];
		$new['country']  = $new['country'] ?: 'TR';
		update_option( 'codela_public_contact', codela_public_contact_clean( $new ) );
		foreach ( self::contact_sections() as [ $id, $n, $data ] ) {
			$layout = self::layout( $id );
			$data   = array_merge( $data, [ 'phone' => trim( (string) $request['phone'] ), 'email' => $new['email'] ] );
			foreach ( [ 'address', 'hours' ] as $key ) {
				$data[ $key ] = isset( $request[ $key ] ) ? (string) $request[ $key ] : $data[ $key ];
			}
			$data = codela_sections_clean( 'contact', $data );
			if ( is_wp_error( $data ) ) {
				return StoreAppApi::fail( 'section' );
			}
			$layout['root']['innerBlocks'][ $n ]['attrs']['data'] = $data;
			$saved = self::store_layout( $id, $layout );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		return self::settings();
	}

	private static function notices(): array {
		$mails = WC()->mailer()->get_emails();
		$out   = [ 'to' => (string) get_option( 'woocommerce_stock_email_recipient', get_option( 'admin_email' ) ) ];
		foreach ( $mails as $mail ) {
			$name = array_search( $mail->id, self::MAILS, true );
			if ( $name ) {
				$out[ $name ] = 'yes' === $mail->enabled;
				if ( 'order' === $name ) {
					$out['to'] = (string) $mail->get_option( 'recipient', '' ) ?: (string) get_option( 'admin_email' );
				}
			}
		}
		foreach ( self::STOCK as $name => $option ) {
			$out[ $name ] = 'yes' === get_option( $option, 'yes' );
		}
		return $out;
	}

	/** One address for every owner e-mail; WooCommerce accepts several, separated by commas. */
	public static function save_notices( \WP_REST_Request $request ) {
		$to = null;
		if ( isset( $request['to'] ) ) {
			$list = array_filter( array_map( 'trim', explode( ',', (string) $request['to'] ) ) );
			if ( ! $list || array_filter( $list, static fn( $one ) => ! is_email( $one ) ) ) {
				return StoreAppApi::fail( 'email' );
			}
			$to = implode( ', ', array_map( 'sanitize_email', $list ) );
			update_option( 'woocommerce_stock_email_recipient', $to );
		}
		foreach ( WC()->mailer()->get_emails() as $mail ) {
			$name = array_search( $mail->id, self::MAILS, true );
			if ( ! $name ) {
				continue;
			}
			if ( null !== $to ) {
				$mail->update_option( 'recipient', $to );
			}
			if ( isset( $request[ $name ] ) ) {
				$mail->update_option( 'enabled', $request[ $name ] ? 'yes' : 'no' );
				$mail->enabled = $request[ $name ] ? 'yes' : 'no';
			}
		}
		foreach ( self::STOCK as $name => $option ) {
			if ( isset( $request[ $name ] ) ) {
				update_option( $option, $request[ $name ] ? 'yes' : 'no' );
			}
		}
		return self::settings();
	}

	/* ------------------------------------------------------------ Vitrin */

	/** Pages made of Codela sections, the home page first. */
	private static function layout_pages(): array {
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$ids   = $front ? [ $front ] : [];
		foreach ( StorePanel::storefront_pages() as [ , $id ] ) {
			$ids[] = (int) $id;
		}
		if ( defined( 'CODELA_LAYOUT_META' ) ) {
			$ids = array_merge( $ids, get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 20, 'fields' => 'ids', 'orderby' => 'menu_order title', 'order' => 'ASC', 'no_found_rows' => true, 'meta_query' => [ [ 'key' => CODELA_LAYOUT_META, 'value' => '', 'compare' => '!=' ] ] ] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		return array_values( array_filter( array_unique( $ids ), static fn( $id ) => 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) && current_user_can( 'edit_post', $id ) ) );
	}

	/** The page's own section block, from the page panel or from the text itself. */
	private static function layout( int $id ): ?array {
		if ( ! defined( 'CODELA_LAYOUT_META' ) ) {
			return null;
		}
		$inside = has_block( 'codela/page-layout', $id );
		$blocks = parse_blocks( $inside ? (string) get_post_field( 'post_content', $id, 'raw' ) : (string) get_post_meta( $id, CODELA_LAYOUT_META, true ) );
		foreach ( $blocks as $index => $block ) {
			if ( 'codela/page-layout' === $block['blockName'] && ! is_wp_error( codela_sections_validate_root( $block ) ) ) {
				return [ 'inside' => $inside, 'blocks' => $blocks, 'index' => $index, 'root' => $block ];
			}
		}
		return null;
	}

	private static function picture( int $id, string $size = 'medium_large' ): string {
		return $id ? (string) wp_get_attachment_image_url( $id, $size ) : '';
	}

	private static function page( int $id ): array {
		$layout   = self::layout( $id );
		$sections = [];
		foreach ( $layout['root']['innerBlocks'] ?? [] as $block ) {
			$type = substr( (string) $block['blockName'], strlen( 'codela/section-' ) );
			$data = codela_sections_clean( $type, $block['attrs']['data'] ?? [] );
			if ( is_wp_error( $data ) ) {
				continue;
			}
			foreach ( $data['items'] ?? [] as $n => $item ) {
				$data['items'][ $n ]['image'] = self::picture( (int) ( $item['image_id'] ?? 0 ) );
				if ( ! empty( $item['term_id'] ) ) {
					$term                         = get_term( $item['term_id'], 'product_cat' );
					$data['items'][ $n ]['term'] = $term instanceof \WP_Term ? StoreAppApi::text( $term->name ) : '';
				}
			}
			$sections[] = [ 'type' => $type, 'variant_name' => (string) ( codela_sections_variants()[ $type ][ $data['variant'] ] ?? '' ) ] + $data;
		}
		return [
			'id'       => $id,
			'title'    => StoreAppApi::text( get_the_title( $id ) ),
			'home'     => (int) get_option( 'page_on_front' ) === $id && 'page' === get_option( 'show_on_front' ),
			'url'      => (string) get_permalink( $id ),
			'edit'     => (string) get_edit_post_link( $id, 'raw' ),
			'sections' => $sections,
		];
	}

	private static function themed(): bool {
		return 'codela-storefront' === get_template() && function_exists( 'codela_theme_settings_sections' );
	}

	/** What the theme that is there can be asked for: an older one knows fewer. */
	private static function theme_fields(): array {
		return array_merge( ...array_column( array_values( codela_theme_settings_sections() ), 'fields' ) ?: [ [] ] );
	}

	private static function look(): ?array {
		if ( ! self::themed() ) {
			return null;
		}
		$fields = self::theme_fields();
		$saved  = codela_theme_settings();
		$out    = [ 'hideout' => 'yes' === get_option( 'woocommerce_hide_out_of_stock_items', 'no' ) ];
		if ( codela_is_module_active( 'store-appearance' ) && class_exists( StoreAppearance::class ) ) {
			$appearance = StoreAppearance::get_settings();
			$out['gallery'] = $appearance['product_gallery_mode'];
			$out['profile'] = $appearance['account_mode'];
		}
		foreach ( self::LOOK as $name => $key ) {
			if ( isset( $fields[ $key ] ) ) {
				$out[ $name ] = $saved[ $key ] ?? $fields[ $key ]['default'];
			}
		}
		return $out;
	}

	/** The first picture and heading a visitor meets on the home page. */
	public static function cover( ?array $home = null ): array {
		$home ??= array_map( [ self::class, 'page' ], array_slice( self::layout_pages(), 0, 1 ) )[0] ?? [];
		foreach ( $home['sections'] ?? [] as $section ) {
			foreach ( $section['enabled'] ? $section['items'] ?? [] : [] as $item ) {
				if ( $item['enabled'] && ! empty( $item['image'] ) ) {
					return [ 'image' => self::picture( (int) $item['image_id'], 'large' ), 'title' => (string) ( $item['title'] ?? '' ) ];
				}
			}
		}
		return [ 'image' => '', 'title' => '' ];
	}

	/** Three of the shop's own products for the small window on the style page. */
	private static function shots(): array {
		$out = [];
		foreach ( wc_get_products( [ 'status' => 'publish', 'limit' => 12, 'orderby' => 'date', 'order' => 'DESC' ] ) as $product ) {
			$image = self::picture( (int) $product->get_image_id(), 'woocommerce_thumbnail' );
			if ( $image && count( $out ) < 3 ) {
				$out[] = [ 'name' => StoreAppApi::text( $product->get_name() ), 'image' => $image ];
			}
		}
		return $out;
	}

	public static function storefront(): array {
		$logo  = (int) get_theme_mod( 'custom_logo', 0 );
		$pages = array_map( [ self::class, 'page' ], self::layout_pages() );
		$cats = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 200, 'exclude' => [ (int) get_option( 'default_product_cat' ) ] ] );
		return [
			'cover'      => self::cover( $pages[0] ?? [] ),
			'simple'     => StoreAppModules::offered( 'store-appearance' ) ? codela_is_module_active( 'store-appearance' ) : null,
			'logo'       => [ 'id' => $logo, 'url' => self::picture( $logo, 'medium' ) ],
			'accent'     => class_exists( __NAMESPACE__ . '\\StoreAppearance' ) ? StoreAppearance::get_accent_color() : '',
			'look'       => self::look(),
			'shots'      => self::shots(),
			'pages'      => $pages,
			'shop'       => (string) wc_get_page_permalink( 'shop' ),
			'categories' => array_map( static fn( $term ) => [ 'id' => $term->term_id, 'name' => StoreAppApi::text( $term->name ), 'url' => (string) get_term_link( $term ) ], is_array( $cats ) ? $cats : [] ),
		];
	}

	public static function save_logo( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( $id && ! wp_attachment_is_image( $id ) ) {
			return StoreAppApi::fail( 'photo' );
		}
		StorePanel::save_logo( $id );
		return self::storefront();
	}

	public static function save_accent( \WP_REST_Request $request ) {
		$color = sanitize_hex_color( (string) $request['color'] );
		if ( ! $color || ! StorePanel::save_accent( $color ) ) {
			return StoreAppApi::fail( 'color' );
		}
		return self::storefront();
	}

	public static function save_look( \WP_REST_Request $request ) {
		if ( ! self::themed() ) {
			return StoreAppApi::fail( 'failed', 409 );
		}
		if ( isset( $request['hideout'] ) ) {
			update_option( 'woocommerce_hide_out_of_stock_items', $request['hideout'] ? 'yes' : 'no' );
		}
		// The colour belongs to the plugin, the style to the theme; the page saves them together.
		$color = null === $request['color'] ? '' : sanitize_hex_color( (string) $request['color'] );
		if ( null === $color || $color && ! StorePanel::save_accent( $color ) ) {
			return StoreAppApi::fail( 'color' );
		}
		if ( isset( $request['gallery'] ) || isset( $request['profile'] ) ) {
			if ( ! codela_is_module_active( 'store-appearance' ) || ! class_exists( StoreAppearance::class ) ) { return StoreAppApi::fail( 'missing', 404 ); }
			$appearance = StoreAppearance::get_settings();
			$appearance['product_gallery_mode'] = $request['gallery'] ?? $appearance['product_gallery_mode'];
			$appearance['account_mode'] = $request['profile'] ?? $appearance['account_mode'];
			if ( ! StoreAppearance::save_settings( $appearance ) ) { return StoreAppApi::fail( 'failed' ); }
		}
		$changed = array_intersect_key( $request->get_params(), array_filter( self::LOOK, static fn( $key ) => isset( self::theme_fields()[ $key ] ) ) );
		if ( $changed ) {
			// The theme's own save takes the whole group, so what is not shown here goes back as it was.
			$values = codela_theme_settings();
			foreach ( codela_theme_settings_sections() as $section ) {
				foreach ( $section['fields'] as $key => $field ) {
					$values[ $key ] = $values[ $key ] ?? $field['default'];
				}
			}
			foreach ( $changed as $name => $value ) {
				$values[ self::LOOK[ $name ] ] = $value;
			}
			if ( ! codela_theme_save_appearance( wp_slash( $values ), 'appearance' ) ) {
				return StoreAppApi::fail( 'failed' );
			}
		}
		return self::storefront();
	}

	/** Load the page's sections for a change; the page must be one the owner sees in the app. */
	private static function editable( int $id ) {
		$layout = in_array( $id, self::layout_pages(), true ) ? self::layout( $id ) : null;
		return $layout ?? StoreAppApi::fail( 'missing', 404 );
	}

	private static function store_layout( int $id, array $layout ) {
		$root = $layout['root'];
		if ( is_wp_error( codela_sections_validate_root( $root ) ) ) {
			return StoreAppApi::fail( 'section' );
		}
		// Only the checked section data changes. The rest of the page goes back as it was, so an
		// owner's save must not strip what an administrator wrote there.
		kses_remove_filters();
		if ( $layout['inside'] ) {
			$layout['blocks'][ $layout['index'] ] = $root;
			$saved = wp_update_post( wp_slash( [ 'ID' => $id, 'post_content' => serialize_blocks( $layout['blocks'] ) ] ), true );
		} else {
			update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( serialize_block( $root ) ) );
			// The page itself is saved too: WordPress keeps the revision and page caches notice the change.
			$saved = wp_update_post( [ 'ID' => $id ], true );
		}
		kses_init();
		return is_wp_error( $saved ) ? StoreAppApi::fail( 'failed', 500 ) : self::storefront();
	}

	public static function save_section( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$layout = self::editable( $id );
		if ( is_wp_error( $layout ) ) {
			return $layout;
		}
		$item = (string) $request['item'];
		$set  = array_intersect_key( (array) $request['set'], array_flip( '' === $item ? self::SECTION_KEYS : self::ITEM_KEYS ) );
		foreach ( $layout['root']['innerBlocks'] as $n => $block ) {
			$type = substr( (string) $block['blockName'], strlen( 'codela/section-' ) );
			$data = codela_sections_clean( $type, $block['attrs']['data'] ?? [] );
			if ( is_wp_error( $data ) || $data['id'] !== (string) $request['section'] ) {
				continue;
			}
			if ( '' === $item ) {
				$data = array_merge( $data, array_intersect_key( $set, $data ) );
			} else {
				$at = array_search( $item, array_column( $data['items'] ?? [], 'id' ), true );
				if ( false === $at ) {
					return StoreAppApi::fail( 'missing', 404 );
				}
				$before = $data['items'][ $at ];
				$after  = array_merge( $before, array_intersect_key( $set, $before ) );
				// A new picture replaces the phone version too, otherwise phones keep showing the old one.
				if ( isset( $before['mobile_image_id'] ) && $after['image_id'] !== $before['image_id'] ) {
					$after['mobile_image_id'] = 0;
				}
				$data['items'][ $at ] = $after;
			}
			$clean = codela_sections_clean( $type, $data );
			if ( is_wp_error( $clean ) ) {
				return StoreAppApi::fail( 'section' );
			}
			$layout['root']['innerBlocks'][ $n ]['attrs']['data'] = $clean;
			return self::store_layout( $id, $layout );
		}
		return StoreAppApi::fail( 'missing', 404 );
	}

	public static function save_order( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$layout = self::editable( $id );
		if ( is_wp_error( $layout ) ) {
			return $layout;
		}
		$blocks = [];
		foreach ( $layout['root']['innerBlocks'] as $block ) {
			$blocks[ (string) ( $block['attrs']['data']['id'] ?? '' ) ] = $block;
		}
		$wanted = array_values( array_unique( (array) $request['sections'] ) );
		if ( count( $wanted ) !== count( $blocks ) || array_diff( $wanted, array_map( 'strval', array_keys( $blocks ) ) ) ) {
			return StoreAppApi::fail( 'section', 409 );
		}
		$layout['root']['innerBlocks'] = array_map( static fn( $key ) => $blocks[ $key ], $wanted );
		return self::store_layout( $id, $layout );
	}
}
