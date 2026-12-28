<?php
/**
 * Vitrin › Sayfa ve yazılar in the store app: ordinary pages and blog posts, written as plain text (P1-69).
 *
 * The text is kept as WordPress blocks: paragraphs, headings and lists. A page that holds anything else, a table or
 * a bold word, is not opened here: saving it back would lose what this page cannot show.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppContents {

	private const MOST = 100;
	private const TYPE = [ 'page' => 'page', 'post' => 'post' ];

	public static function register(): void {
		$id     = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$fields = [
			'title'   => [ 'type' => 'string', 'maxLength' => 200 ],
			'text'    => [ 'type' => 'string', 'maxLength' => 60000 ],
			'visible' => [ 'type' => 'boolean' ],
			'menu'    => [ 'type' => 'boolean' ],
			'address' => [ 'type' => 'string', 'maxLength' => 200 ],
			'photo'   => [ 'type' => 'integer', 'minimum' => 0 ],
		];
		StoreAppApi::route( 'contents', 'GET', 'listing', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'contents', 'POST', 'create', StorePanel::CAP, $fields + [ 'kind' => [ 'type' => 'string', 'enum' => array_keys( self::TYPE ), 'required' => true ] ], self::class );
		StoreAppApi::route( 'contents/(?P<id>\d+)', 'GET', 'one', StorePanel::CAP, $id, self::class );
		StoreAppApi::route( 'contents/(?P<id>\d+)', 'POST', 'update', StorePanel::CAP, $id + $fields, self::class );
		StoreAppApi::route( 'contents/(?P<id>\d+)/remove', 'POST', 'remove', StorePanel::CAP, $id, self::class );
	}

	/* ------------------------------------------------------------ Text and blocks */

	/** Plain text as blocks: "# " opens a heading, "- " a list line, an empty line a new paragraph. */
	public static function blocks( string $text ): string {
		$out  = [];
		$text = trim( str_replace( [ "\r\n", "\r" ], "\n", $text ) );
		// A heading or a list stands on its own even where nobody left an empty line around it.
		$text = preg_replace( [ '/^(#\s+.+)$/mu', '/(?<!\n)\n(?=[-•]\s)(?<![-•]\s)/u' ], [ "\n$1\n", "\n" ], $text );
		foreach ( preg_split( '/\n{2,}/', trim( (string) $text ) ) as $part ) {
			$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $part ) ), 'strlen' ) );
			// Lines of a list that follow a sentence without a gap become a list of their own.
			$run = [];
			foreach ( [ ...$lines, null ] as $line ) {
				$list = null !== $line && 1 === preg_match( '/^[-•]\s+/u', $line );
				if ( $run && ( null === $line || $list !== $run['list'] ) ) {
					$out[] = $run['list'] ? self::listed( $run['lines'] ) : self::paragraph( $run['lines'] );
					$run   = [];
				}
				if ( null !== $line ) {
					$run = [ 'list' => $list, 'lines' => [ ...( $run['lines'] ?? [] ), $line ] ];
				}
			}
		}
		return implode( "\n\n", $out );
	}

	private static function safe( string $line ): string {
		return str_replace( ' rel="nofollow"', '', make_clickable( esc_html( $line ) ) );
	}

	private static function paragraph( array $lines ): string {
		if ( 1 === count( $lines ) && preg_match( '/^#\s+(.+)$/u', $lines[0], $found ) ) {
			return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $found[1] ) . "</h2>\n<!-- /wp:heading -->";
		}
		return "<!-- wp:paragraph -->\n<p>" . implode( '<br>', array_map( [ self::class, 'safe' ], $lines ) ) . "</p>\n<!-- /wp:paragraph -->";
	}

	private static function listed( array $lines ): string {
		$items = array_map( static fn( $line ) => "<!-- wp:list-item -->\n<li>" . self::safe( (string) preg_replace( '/^[-•]\s+/u', '', $line ) ) . "</li>\n<!-- /wp:list-item -->", $lines );
		return "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . implode( "\n\n", $items ) . "</ul>\n<!-- /wp:list -->";
	}

	/** One line of a block as it was typed; null when there is more in it than words, line breaks and plain addresses. */
	private static function words( string $html, string $tag ): ?string {
		if ( ! preg_match( '/^<' . $tag . '(?: class="wp-block-(?:heading|list|paragraph)")?>(.*)<\/' . $tag . '>$/su', trim( $html ), $found ) ) {
			return null;
		}
		$inside = preg_replace_callback( '/<a href="([^"]+)"[^>]*>([^<]+)<\/a>/u', static function ( $link ) {
			$shown = html_entity_decode( $link[2], ENT_QUOTES, 'UTF-8' );
			$goes  = html_entity_decode( $link[1], ENT_QUOTES, 'UTF-8' );
			return in_array( $goes, [ $shown, 'http://' . $shown, 'https://' . $shown, 'mailto:' . $shown ], true ) ? $link[2] : $link[0];
		}, $found[1] );
		$inside = preg_replace( '/<br\s*\/?>\n?/', "\n", (string) $inside );
		return str_contains( $inside, '<' ) ? null : html_entity_decode( $inside, ENT_QUOTES, 'UTF-8' );
	}

	/** The text of a page as this app writes it, or null when it holds something else. */
	public static function text( string $content ): ?string {
		$out = [];
		foreach ( parse_blocks( $content ) as $block ) {
			$name = $block['blockName'];
			$html = trim( (string) $block['innerHTML'] );
			if ( null === $name ) {
				if ( '' === $html ) {
					continue;
				}
				if ( str_contains( $html, '<' ) || str_contains( $html, '[' ) ) {
					return null;
				}
				$out[] = html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
				continue;
			}
			if ( array_diff_key( $block['attrs'], [ 'level' => 0 ] ) || 2 !== (int) ( $block['attrs']['level'] ?? 2 ) ) {
				return null;
			}
			if ( 'core/list' === $name ) {
				$lines = array_map( static fn( $item ) => 'core/list-item' === $item['blockName'] && ! $item['innerBlocks'] && ! $item['attrs'] ? self::words( (string) $item['innerHTML'], 'li' ) : null, $block['innerBlocks'] );
				if ( ! $lines || in_array( null, $lines, true ) ) {
					return null;
				}
				$out[] = '- ' . implode( "\n- ", $lines );
				continue;
			}
			$line = [ 'core/paragraph' => 'p', 'core/heading' => 'h2' ][ $name ] ?? '';
			$line = $line ? self::words( $html, $line ) : null;
			if ( null === $line ) {
				return null;
			}
			$out[] = ( 'core/heading' === $name ? '# ' : '' ) . $line;
		}
		return implode( "\n\n", $out );
	}

	/* ------------------------------------------------------------ Reading */

	/** Pages the shop itself stands on, and those drawn from sections: they have places of their own. */
	private static function taken(): array {
		$ids = [ (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ];
		foreach ( [ 'shop', 'cart', 'checkout', 'myaccount' ] as $name ) {
			$ids[] = (int) wc_get_page_id( $name );
		}
		return array_values( array_filter( array_unique( [ ...$ids, ...array_column( StoreAppSettings::storefront()['pages'], 'id' ) ] ), static fn( $id ) => $id > 0 ) );
	}

	public static function count(): int {
		return count( self::posts() );
	}

	/** @return \WP_Post[] */
	private static function posts(): array {
		return get_posts( [ 'post_type' => array_values( self::TYPE ), 'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future' ], 'posts_per_page' => self::MOST, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true, 'post__not_in' => self::taken() ] ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- A handful of system pages.
	}

	private static function row( \WP_Post $post ): array {
		return [ 'id' => $post->ID, 'kind' => $post->post_type, 'title' => StoreAppApi::text( $post->post_title ), 'visible' => 'publish' === $post->post_status, 'at' => (int) get_post_time( 'U', true, $post ) ];
	}

	public static function listing(): array {
		return [ 'rows' => array_map( [ self::class, 'row' ], self::posts() ) ];
	}

	/** @return \WP_Post|\WP_Error */
	private static function open( int $id ) {
		$post = get_post( $id );
		return $post && in_array( $post->post_type, self::TYPE, true ) && 'trash' !== $post->post_status && ! in_array( $id, self::taken(), true ) && current_user_can( 'edit_post', $id ) ? $post : StoreAppApi::fail( 'missing', 404 );
	}

	private static function detail( int $id ): array {
		$post  = get_post( $id );
		$text  = self::text( (string) $post->post_content );
		$photo = (int) get_post_thumbnail_id( $id );
		return self::row( $post ) + [
			'editable' => null !== $text,
			'text'     => (string) $text,
			'address'  => urldecode( $post->post_name ?: sanitize_title( $post->post_title ) ),
			'photo'    => $photo ? (string) wp_get_attachment_image_url( $photo, 'medium_large' ) : '',
			'menu'     => self::in_menu( $post ),
			'url'      => 'publish' === $post->post_status ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post ),
			'edit'     => html_entity_decode( (string) get_edit_post_link( $id, 'raw' ) ),
		];
	}

	public static function one( \WP_REST_Request $request ) {
		$post = self::open( (int) $request['id'] );
		return is_wp_error( $post ) ? $post : self::detail( $post->ID );
	}

	/* ------------------------------------------------------------ The menu */

	private static function main_menu(): int {
		$menu = wp_get_nav_menu_object( get_nav_menu_locations()['primary'] ?? 0 );
		return $menu ? (int) $menu->term_id : 0;
	}

	/** What stands in the menu for it: a page itself, for posts the page that lists them. */
	private static function place( \WP_Post $post ): int {
		return 'page' === $post->post_type ? $post->ID : (int) get_option( 'page_for_posts' );
	}

	/** null where the shop has no menu of its own to change. */
	private static function in_menu( \WP_Post $post ): ?bool {
		$menu  = self::main_menu();
		$place = self::place( $post );
		return $menu && ( $place || 'page' === get_option( 'show_on_front' ) ) ? (bool) self::line( $menu, $place ) : null;
	}

	private static function line( int $menu, int $page ): int {
		foreach ( $page ? (array) wp_get_nav_menu_items( $menu, [ 'post_status' => 'any' ] ) : [] as $item ) {
			if ( 'post_type' === $item->type && (int) $item->object_id === $page ) {
				return (int) $item->ID;
			}
		}
		return 0;
	}

	private static function set_menu( \WP_Post $post, bool $on ): void {
		$menu = self::main_menu();
		$page = $menu ? self::place( $post ) : 0;
		if ( ! $page ) {
			return;
		}
		$line = self::line( $menu, $page );
		if ( $on && ! $line ) {
			wp_update_nav_menu_item( $menu, 0, [ 'menu-item-object-id' => $page, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ] );
		} elseif ( ! $on && $line ) {
			wp_delete_post( $line, true );
		}
	}

	/** Posts need a page that lists them; the first one brings it along. */
	private static function blog(): void {
		if ( 'page' !== get_option( 'show_on_front' ) || get_post( (int) get_option( 'page_for_posts' ) ) ) {
			return;
		}
		$page = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Blog', 'post_name' => 'blog', 'comment_status' => 'closed' ] );
		if ( $page && ! is_wp_error( $page ) ) {
			update_option( 'page_for_posts', $page );
		}
	}

	/* ------------------------------------------------------------ Writing */

	private static function save( ?\WP_Post $post, \WP_REST_Request $request ) {
		$sent = static fn( string $name ): bool => null !== $request[ $name ];
		$data = $post ? [ 'ID' => $post->ID ] : [ 'post_type' => self::TYPE[ (string) $request['kind'] ], 'post_status' => 'publish', 'comment_status' => 'closed' ];
		if ( $sent( 'title' ) || ! $post ) {
			$data['post_title'] = trim( sanitize_text_field( (string) $request['title'] ) );
			if ( '' === $data['post_title'] ) {
				return StoreAppApi::fail( 'title' );
			}
		}
		if ( $sent( 'text' ) || ! $post ) {
			if ( $post && null === self::text( (string) $post->post_content ) ) {
				return StoreAppApi::fail( 'type', 409 );
			}
			$data['post_content'] = self::blocks( sanitize_textarea_field( (string) $request['text'] ) );
		}
		if ( $sent( 'visible' ) ) {
			$data['post_status'] = $request['visible'] ? 'publish' : 'draft';
		}
		if ( $post && $sent( 'address' ) && '' !== sanitize_title( (string) $request['address'] ) ) {
			$data['post_name'] = sanitize_title( (string) $request['address'] );
		}
		if ( $sent( 'photo' ) && $request['photo'] && ! wp_attachment_is_image( (int) $request['photo'] ) ) {
			return StoreAppApi::fail( 'photo' );
		}
		$id = $post ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		if ( $sent( 'photo' ) ) {
			$request['photo'] ? set_post_thumbnail( $id, (int) $request['photo'] ) : delete_post_thumbnail( $id );
		}
		$post = get_post( $id );
		if ( 'post' === $post->post_type && 'publish' === $post->post_status ) {
			self::blog();
		}
		if ( $sent( 'menu' ) ) {
			self::set_menu( $post, (bool) $request['menu'] );
		}
		return self::detail( $id );
	}

	public static function create( \WP_REST_Request $request ) {
		$made = self::save( null, $request );
		return is_wp_error( $made ) ? $made : new \WP_REST_Response( $made, 201 );
	}

	public static function update( \WP_REST_Request $request ) {
		$post = self::open( (int) $request['id'] );
		return is_wp_error( $post ) ? $post : self::save( $post, $request );
	}

	/** Into WordPress's own bin, where it stays for a month. */
	public static function remove( \WP_REST_Request $request ) {
		$post = self::open( (int) $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'page' === $post->post_type ) {
			self::set_menu( $post, false );
		}
		return [ 'removed' => (bool) wp_trash_post( $post->ID ) ];
	}
}
