<?php
/**
 * The galleries of WordPress itself, in the pages: the Gallery block and the [gallery] shortcode. Each becomes a
 * Taselo gallery with the same photos, which stay in the media library, and the page shows it in its place. The page
 * as it was is kept in its revisions.
 *
 * A gallery here is one gallery in one page: its number is that of the page and a sum of its photos, so it stays the
 * same while the page changes around it.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the pages with galleries are looked for while importing, and one is changed after its gallery has come.

final class Native extends Library_Source {

	private const STATUSES = array( 'publish', 'private', 'draft', 'pending', 'future' );

	/** Pages where a gallery is not ours to change: what WordPress makes from other data, or a builder from its own. */
	private const NOT = array( 'revision', 'attachment', 'nav_menu_item', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'wp_font_family', 'wp_font_face', 'customize_changeset', 'oembed_cache', 'user_request', 'custom_css' );

	/** Makes a number of a page and of a gallery in it. */
	private const MANY = 1000000;

	/** @var array<int, array{post: \WP_Post, at: int, raw: string, block: bool, gallery: array<string, mixed>}> */
	private array $found = array();

	private bool $looked = false;

	public function key(): string {
		return 'wordpress';
	}

	public function name(): string {
		return 'WordPress';
	}

	public function file(): string {
		return '~^$~'; // Not a plugin.
	}

	public function is_on(): bool {
		return true; // Its galleries always show: the pages are changed instead.
	}

	public function tags(): array {
		return array();
	}

	public function words(): array {
		return array(
			'intro' => __( 'These are the galleries of WordPress in your pages: the Gallery block and the [gallery] shortcode. Each one becomes a Taselo gallery and the page shows it in its place. The photos stay in your media library, where they are: nothing is copied. Their order, captions, links and columns come too. The page as it was is kept in its revisions.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: the galleries of page builders (Elementor, Divi and the like), those of the templates of the theme, and the caption under a whole gallery, which becomes its title.', 'taselo-gallery' ),
			'off'   => __( 'your pages', 'taselo-gallery' ),
			'done'  => __( 'Your pages show these galleries now. If one should go back as it was, open the page and choose an earlier version in its revisions.', 'taselo-gallery' ),
		);
	}

	public function found(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('auto-draft','trash','inherit') AND ( post_content LIKE '%<!-- wp:gallery%' OR post_content LIKE '%[gallery%' ) LIMIT 1" );
	}

	protected function names( \WP_Post $post ): array {
		return array();
	}

	/* The galleries in the pages ------------------------------------------------------------- */

	/** @return \WP_Post[] One for each gallery, as if it were a post: the page's title, state and author. */
	protected function posts( string $type ): array {
		$this->look();
		return array_values( array_map( static fn( array $one ) => self::as_post( $one ), $this->found ) );
	}

	protected function post( int $id, string $type ): ?\WP_Post {
		$this->look( intdiv( $id, self::MANY ) );
		return isset( $this->found[ $id ] ) ? self::as_post( $this->found[ $id ] ) : null;
	}

	/** Whether visitors saw the page. One deleted since was there when the gallery came. */
	public function open( int $id ): bool {
		$page = get_post( intdiv( $id, self::MANY ) );
		return ! $page || 'trash' === $page->post_status || ( 'publish' === $page->post_status && '' === $page->post_password );
	}

	private static function as_post( array $one ): \WP_Post {
		$page = $one['post'];
		return new \WP_Post(
			(object) array(
				'ID'            => $one['at'],
				'post_title'    => $one['gallery']['name'],
				'post_status'   => $page->post_status,
				'post_password' => $page->post_password,
				'post_author'   => $page->post_author,
				'post_type'     => 'taselo_wordpress',
				'post_name'     => '',
			)
		);
	}

	protected function read( \WP_Post $post ): array {
		return $this->found[ $post->ID ]['gallery'] ?? array( 'items' => array() );
	}

	/** Finds the galleries of the pages that the one who imports may change: all, or those of one page. */
	private function look( int $only = 0 ): void {
		global $wpdb;
		if ( $this->looked || ( $only && array_filter( $this->found, static fn( $one ) => $one['post']->ID === $only ) ) ) {
			return;
		}
		$marks = implode( ',', array_fill( 0, count( self::STATUSES ), '%s' ) );
		$not   = implode( ',', array_fill( 0, count( self::NOT ), '%s' ) );
		$ids   = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- one mark for each status and type.
					"SELECT ID FROM {$wpdb->posts} WHERE post_status IN ($marks) AND post_type NOT IN ($not) AND ( post_content LIKE %s OR post_content LIKE %s ) AND ( %d = 0 OR ID = %d ) ORDER BY ID", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only marks.
					...array_merge( self::STATUSES, self::NOT, array( '%' . $wpdb->esc_like( '<!-- wp:gallery' ) . '%', '%' . $wpdb->esc_like( '[gallery' ) . '%', $only, $only ) )
				)
			)
		);
		if ( ! $only ) {
			$this->found  = array(); // Each page once: its galleries are numbered in their order.
			$this->looked = true;
		}
		_prime_post_caches( $ids, false, true );
		foreach ( $ids as $id ) {
			$page = get_post( $id );
			// Elementor makes the content of its pages again from its own data.
			if ( ! $page || ! current_user_can( 'edit_post', $id ) || 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
				continue;
			}
			$all = self::galleries_in( (string) $page->post_content, $id );
			foreach ( $all as $one ) {
				$one['gallery']['name'] = self::plain( $page->post_title ) ?: sprintf( /* translators: %d: number of a page that has no title. */ __( 'Page %d', 'taselo-gallery' ), $id );
				if ( $one['of'] > 1 ) {
					/* translators: 1: title of a page, 2: number of a gallery in that page. */
					$one['gallery']['name'] = sprintf( __( '%1$s, gallery %2$d', 'taselo-gallery' ), $one['gallery']['name'], $one['n'] );
				}
				$at = $id * self::MANY + $one['sum'];
				while ( isset( $this->found[ $at ] ) ) {
					++$at; // The same photos twice in one page.
				}
				$this->found[ $at ] = array(
					'post'    => $page,
					'at'      => $at,
					'raw'     => $one['raw'],
					'block'   => $one['block'],
					'gallery' => $one['gallery'],
				);
			}
		}
	}

	/**
	 * The galleries in a content, in their order: a block or a shortcode each, as it is written there. Those that this
	 * plugin left when it was switched off are not WordPress galleries: they become ours again by themselves.
	 *
	 * Each has its number among all the galleries of the page, ours too, so that it keeps it once the others are ours.
	 *
	 * @return array<int, array{raw: string, block: bool, sum: int, n: int, of: int, gallery: array<string, mixed>}>
	 */
	private static function galleries_in( string $content, int $page ): array {
		$seen = (string) preg_replace_callback(
			'~<!-- wp:group \{"metadata":\{"name":"Taselo Gallery","taseloGallery":.*?<!-- /wp:group -->|<!--taselo(?:-el)?:.*?<!--/taselo(?:-el)?-->~s',
			static fn( array $m ) => str_repeat( ' ', strlen( $m[0] ) ),
			$content
		);
		$out  = array();
		preg_match_all( '~<!-- wp:gallery(?:\s+\{.*?\})?\s+-->.*?<!-- /wp:gallery -->~s', $seen, $blocks, PREG_OFFSET_CAPTURE );
		foreach ( $blocks[0] as [ $raw, $at ] ) {
			$parsed = parse_blocks( $raw )[0] ?? null;
			if ( is_array( $parsed ) && 'core/gallery' === $parsed['blockName'] ) {
				$out[ $at ] = array( substr( $content, $at, strlen( $raw ) ), self::block( $parsed ), true );
			}
		}
		// Shortcodes, in what is not a comment: a block keeps its options in one.
		$plain = (string) preg_replace_callback( '~<!--.*?-->~s', static fn( array $m ) => str_repeat( ' ', strlen( $m[0] ) ), $seen );
		preg_match_all( '/' . get_shortcode_regex( array( 'gallery' ) ) . '/s', $plain, $codes, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		foreach ( $codes as $m ) {
			if ( '[' === $m[1][0] && ']' === ( $m[6][0] ?? '' ) ) {
				continue; // [[gallery]]: written to be read.
			}
			$atts            = shortcode_parse_atts( $m[3][0] );
			$out[ $m[0][1] ] = array( substr( $content, $m[0][1], strlen( $m[0][0] ) ), self::shortcode( array_change_key_case( is_array( $atts ) ? $atts : array() ), $page ), false );
		}
		$out = array_filter( $out, static fn( $one ) => (bool) $one[1]['items'] );
		// Ours: blocks are comments, shortcodes are not.
		preg_match_all( '~<!-- wp:taselo/gallery[\s/]~', $seen, $blocks, PREG_OFFSET_CAPTURE );
		preg_match_all( '~\[taselo_gallery[\s\]]~', $plain, $codes, PREG_OFFSET_CAPTURE );
		$all = array_merge( array_keys( $out ), array_column( $blocks[0], 1 ), array_column( $codes[0], 1 ) );
		sort( $all );
		ksort( $out );
		$list = array();
		foreach ( $out as $at => [ $raw, $gallery, $block ] ) {
			$list[] = array(
				'raw'     => $raw,
				'block'   => $block,
				'sum'     => (int) ( crc32( implode( ',', array_column( $gallery['items'], 'id' ) ) ) % self::MANY ),
				'n'       => (int) array_search( $at, $all, true ) + 1,
				'of'      => count( $all ),
				'gallery' => $gallery,
			);
		}
		return $list;
	}

	/** A Gallery block: its images are blocks of their own (since WordPress 5.9), or numbers in it (before). */
	private static function block( array $block ): array {
		$attrs = (array) $block['attrs'];
		$items = array();
		foreach ( (array) $block['innerBlocks'] as $inner ) {
			$a  = (array) ( $inner['attrs'] ?? array() );
			$id = absint( $a['id'] ?? 0 );
			if ( 'core/image' !== ( $inner['blockName'] ?? '' ) || ! $id ) {
				continue;
			}
			$html    = (string) ( $inner['innerHTML'] ?? '' );
			$link    = 'custom' === ( $a['linkDestination'] ?? '' ) ? (string) ( $a['href'] ?? '' ) : '';
			$items[] = self::item( $id, preg_match( '~<figcaption[^>]*>(.*?)</figcaption>~s', $html, $c ) ? $c[1] : '', preg_match( '~<img[^>]*\salt="([^"]*)"~', $html, $t ) ? html_entity_decode( $t[1], ENT_QUOTES ) : '', $link, '_blank' === ( $a['linkTarget'] ?? '' ) );
		}
		if ( ! $items ) {
			foreach ( self::numbers( $attrs['ids'] ?? array() ) as $id ) {
				$items[] = self::item( $id );
			}
		}
		$crop    = (bool) ( $attrs['imageCrop'] ?? true );
		$columns = (int) ( $attrs['columns'] ?? min( 3, max( 1, count( $items ) ) ) );
		$heading = preg_match( '~<figcaption class="blocks-gallery-caption[^"]*">(.*?)</figcaption>\s*</figure>\s*$~s', (string) ( $block['innerHTML'] ?? '' ), $c ) ? self::plain( $c[1] ) : '';
		return array(
			'items' => $items,
			'first' => self::options(
				array(
					'layout'  => $crop ? 'grid' : 'masonry',
					'columns' => $columns,
					'order'   => empty( $attrs['randomOrder'] ) ? null : 'random',
					'heading' => $heading,
				)
			),
		);
	}

	/** The [gallery] shortcode: the photos it names, or those attached to its page. */
	private static function shortcode( array $atts, int $page ): array {
		$ids = self::numbers( $atts['ids'] ?? $atts['include'] ?? '' );
		if ( ! $ids ) {
			$page = absint( $atts['id'] ?? 0 ) ?: $page;
			$ids  = $page ? array_map(
				'intval',
				get_children(
					array(
						'post_parent'    => $page,
						'post_type'      => 'attachment',
						'post_mime_type' => 'image',
						'orderby'        => 'menu_order ID',
						'order'          => 'ASC',
						'fields'         => 'ids',
						'exclude'        => self::numbers( $atts['exclude'] ?? '' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- as the shortcode does.
					)
				)
			) : array();
		}
		$size = (string) ( $atts['size'] ?? 'thumbnail' );
		return array(
			'items' => array_map( static fn( $id ) => self::item( $id ), $ids ),
			'first' => self::options(
				array(
					'layout'  => 'grid',
					'columns' => (int) ( $atts['columns'] ?? 3 ),
					'ratio'   => 'thumbnail' === $size ? '1' : null,
					'order'   => 'rand' === strtolower( (string) ( $atts['orderby'] ?? '' ) ) ? 'random' : null,
				)
			),
		);
	}

	private static function item( int $id, string $caption = '', string $alt = '', string $link = '', bool $new = false ): array {
		return array(
			'kind'    => 'photo',
			'id'      => $id,
			'caption' => $caption,
			'title'   => '',
			'alt'     => $alt,
			'link'    => $link,
			'new'     => $new,
		);
	}

	/* The page, once its gallery has come ----------------------------------------------------- */

	/** The page shows our gallery where the WordPress one was. Before, it keeps what it was in its revisions. */
	public function brought( int $from, string $id ): void {
		global $wpdb;
		$this->look( intdiv( $from, self::MANY ) );
		$one  = $this->found[ $from ] ?? null;
		$page = $one ? get_post( $one['post']->ID ) : null;
		if ( ! $page || ! current_user_can( 'edit_post', $page->ID ) || ! str_contains( (string) $page->post_content, $one['raw'] ) ) {
			return;
		}
		if ( $one['block'] ) {
			$attrs = (array) ( parse_blocks( $one['raw'] )[0]['attrs'] ?? array() );
			$align = in_array( $attrs['align'] ?? '', array( 'wide', 'full' ), true ) ? array( 'align' => $attrs['align'] ) : array();
			$ours  = '<!-- wp:taselo/gallery ' . serialize_block_attributes( array( 'collection' => $id ) + $align ) . ' /-->';
		} else {
			$ours = '[taselo_gallery collection="' . esc_attr( $id ) . '"]';
		}
		$at      = strpos( (string) $page->post_content, $one['raw'] );
		$content = substr_replace( (string) $page->post_content, $ours, (int) $at, strlen( $one['raw'] ) );
		if ( wp_revisions_enabled( $page ) ) {
			_wp_put_post_revision( $page );
		}
		// Straight in: the filters of a save would take away what this user may not write, in a page somebody else wrote.
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $page->ID ) );
		clean_post_cache( $page->ID );
		Uses::forget( $page->ID ); // with no save_post, the list of the pages is told here
		unset( $this->found[ $from ] );
	}

	public function asks( string $tag, array $atts ): array {
		return array( 'kind' => 'g', 'ids' => array(), 'layout' => '' );
	}
}
