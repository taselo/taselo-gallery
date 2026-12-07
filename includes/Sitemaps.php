<?php
/**
 * The photos of the galleries in the sitemaps, so search engines find them: those of
 * WordPress, Yoast SEO and Rank Math. They read the text of a page, and a gallery is
 * only a block, a shortcode or a widget there.
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Sitemaps {

	/** Search engines read up to 1,000 images for each page. */
	private const MOST = 1000;

	/** @var array<int, true>|null Pages made with Elementor that have a gallery. */
	private ?array $elementor = null;

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		// WordPress: its own list has no room for images, so they travel with each page to our renderer.
		add_filter( 'wp_sitemaps_posts_entry', array( $this, 'entry' ), 10, 2 );
		add_action(
			'wp_sitemaps_init',
			static function ( object $sitemaps ): void {
				// Another plugin may have put its own there: then the sitemap stays as it is.
				if ( isset( $sitemaps->renderer ) && 'WP_Sitemaps_Renderer' === get_class( $sitemaps->renderer ) ) {
					$sitemaps->renderer = new Sitemap_Renderer();
				}
			}
		);
		foreach ( array( 'wpseo_sitemap_urlimages', 'rank_math/sitemap/urlimages' ) as $hook ) {
			add_filter( $hook, array( $this, 'add' ), 10, 2 );
		}
	}

	/**
	 * @param mixed $entry
	 * @param mixed $post
	 * @return mixed
	 */
	public function entry( $entry, $post ) {
		if ( is_array( $entry ) && $post instanceof \WP_Post ) {
			$images = $this->images( $post );
			if ( $images ) {
				$entry[ Sitemap_Renderer::KEY ] = $images;
			}
		}
		return $entry;
	}

	/**
	 * Yoast SEO and Rank Math: the images they have found, and ours.
	 *
	 * @param mixed $images
	 * @param mixed $id
	 * @return mixed
	 */
	public function add( $images, $id ) {
		$post = is_numeric( $id ) ? get_post( (int) $id ) : null;
		if ( ! is_array( $images ) || ! $post ) {
			return $images;
		}
		$known = array_column( $images, 'src' );
		foreach ( array_diff( $this->images( $post ), $known ) as $src ) {
			$images[] = array( 'src' => $src );
		}
		return $images;
	}

	/** @return string[] Addresses of the photos in the galleries of a page. */
	private function images( \WP_Post $post ): array {
		if ( '' !== $post->post_password ) {
			return array();
		}
		$ids = array();
		foreach ( array_unique( $this->galleries( $post ) ) as $gallery ) {
			$ids = array_merge( $ids, $this->photos( $gallery, true ) );
		}
		$ids = array_slice( array_values( array_unique( $ids ) ), 0, self::MOST );
		_prime_post_caches( $ids, false, true );
		return array_values( array_unique( array_filter( array_map( static fn( int $id ) => (string) wp_get_attachment_url( $id ), $ids ) ) ) );
	}

	/** @return int[] */
	private function photos( string $gallery, bool $albums ): array {
		if ( ! isset( $this->plugin->store()->collections()[ $gallery ] ) ) {
			return array(); // Deleted: the page shows nothing there.
		}
		$data = $this->plugin->store()->data( $gallery );
		if ( Lock::has( $data ) ) {
			return array(); // Behind a password: search engines do not see it either.
		}
		if ( 'album' !== ( $data['kind'] ?? '' ) ) {
			// Hidden photos are not on the page: not in the sitemap either.
			$hidden = array_map( static fn( $k ) => absint( substr( (string) $k, 1 ) ), array_filter( (array) ( $data['hidden'] ?? array() ), static fn( $k ) => 'i' === ( (string) $k )[0] ) );
			return array_values( array_diff( array_filter( Items::photos( $data ) ), $hidden ) );
		}
		$ids = array();
		foreach ( $albums ? (array) ( $data['albums'] ?? array() ) : array() as $inside ) {
			$ids = array_merge( $ids, $this->photos( (string) $inside, false ) );
		}
		return $ids;
	}

	/** @return string[] The galleries in a page. */
	public function galleries( \WP_Post $post ): array {
		$found = $this->in_text( $post->post_content );
		if ( isset( $this->elementor_pages()[ $post->ID ] ) ) {
			$elements = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
			if ( is_array( $elements ) ) {
				$this->in_elements( $elements, $found );
			}
		}
		return $found;
	}

	/** @return string[] */
	private function in_text( string $text ): array {
		$found = array();
		if ( str_contains( $text, '<!-- wp:taselo/gallery' ) ) {
			$this->in_blocks( parse_blocks( $text ), $found );
		}
		if ( str_contains( $text, '[taselo_gallery' ) && preg_match_all( '~(?<!\[)\[taselo_gallery([^\]]*)\]~', $text, $all ) ) {
			foreach ( $all[1] as $words ) {
				$atts    = (array) shortcode_parse_atts( $words );
				$found[] = $this->named( $atts['collection'] ?? $atts['id'] ?? '' );
			}
		}
		return $found;
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 * @param string[]                         $found
	 */
	private function in_blocks( array $blocks, array &$found ): void {
		foreach ( $blocks as $block ) {
			if ( 'taselo/gallery' === $block['blockName'] ) {
				$found[] = $this->named( $block['attrs']['collection'] ?? '' );
			}
			$this->in_blocks( $block['innerBlocks'], $found );
		}
	}

	/**
	 * @param array<mixed> $elements
	 * @param string[]     $found
	 */
	private function in_elements( array $elements, array &$found ): void {
		foreach ( $elements as $value ) {
			if ( is_string( $value ) ) {
				$found = array_merge( $found, $this->in_text( $value ) );
			} elseif ( is_array( $value ) ) {
				if ( 'taselo-gallery' === ( $value['widgetType'] ?? '' ) && ! empty( $value['settings']['collection'] ) ) {
					$found[] = $this->named( $value['settings']['collection'] );
				}
				$this->in_elements( $value, $found );
			}
		}
	}

	/** A block or a shortcode without a name shows the first gallery. */
	private function named( mixed $id ): string {
		return is_string( $id ) && '' !== $id ? $id : $this->plugin->store()->default_id();
	}

	/**
	 * One question for a whole sitemap, instead of one for each page.
	 *
	 * @return array<int, true>
	 */
	private function elementor_pages(): array {
		if ( null === $this->elementor ) {
			$this->elementor = defined( 'ELEMENTOR_VERSION' ) ? array_fill_keys(
				get_posts(
					array(
						'post_type'      => 'any',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only when a sitemap is made.
							array(
								'key'     => '_elementor_data',
								'value'   => 'taselo',
								'compare' => 'LIKE',
							),
						),
					)
				),
				true
			) : array();
		}
		return $this->elementor;
	}
}
