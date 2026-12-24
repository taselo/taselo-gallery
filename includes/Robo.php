<?php
/**
 * Galleries of Robo Gallery: posts with photos of the media library. A gallery may have others inside: the older types
 * show the photos of all of them with a menu, the newer one shows them as cards. So: categories there, an album here.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Robo extends Library_Source {

	protected const TYPE    = 'robo_gallery_table';
	private const META      = 'rsg_';
	private const SET       = 'robo-gallery-options';
	protected const LAYOUTS = array(
		'masonry'   => 'masonry',
		'columns'   => 'masonry',
		'rows'      => 'justified',
		'wallstyle' => 'masonry',
		'mosaic'    => 'showcase',
		'slider'    => 'carousel',
		'polaroid'  => 'grid',
		'custom'    => 'grid',
		'grid'      => 'grid',
	);

	/** @var array<int, \WP_Post[]>|null Galleries inside another, by its number. */
	private ?array $inside = null;

	public function key(): string {
		return 'robo';
	}

	public function name(): string {
		return 'Robo Gallery';
	}

	public function file(): string {
		return '~robo-gallery[^/]*/robogallery\.php$~';
	}

	public function is_on(): bool {
		return defined( 'ROBO_GALLERY_VERSION' ) || defined( 'ROBO_GALLERY_TYPE_POST' );
	}

	public function tags(): array {
		return array( 'robo-gallery' );
	}

	public function blocks(): array {
		return array( 'robo/block-robo-gallery' );
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose which galleries to bring here. The photos stay in your media library, where they are: nothing is copied. Their order, links, tags, layout, columns and spacing come too, and videos from YouTube, Vimeo, Dailymotion and TikTok. Galleries inside another become its categories or, for the newer Robo galleries, an album. Nothing changes in Robo Gallery.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: colours, hover effects, buttons, its themes, custom CSS, texts before and after the gallery, and galleries made of posts or of a YouTube channel. In pages made with Elementor, replace the Robo widget with ours by hand.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and block', 'taselo-gallery' ),
		);
	}

	private static function meta( int $id, string $name ): mixed {
		return get_post_meta( $id, self::META . $name, true );
	}

	private static function word( mixed $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/** @return array<string, mixed> The settings of the newer types. */
	private static function set( int $id ): array {
		$set = get_post_meta( $id, self::SET, true );
		return is_array( $set ) ? $set : array();
	}

	private static function type( int $id ): string {
		return strtolower( (string) preg_replace( '~[^A-Za-z]~', '', self::word( self::meta( $id, 'gallery_type' ) ) ) ) ?: 'grid';
	}

	/** A gallery may use the settings of another. */
	private static function set_by( int $id ): int {
		$other = absint( self::word( self::meta( $id, 'options' ) ) );
		return $other && $other !== $id && self::TYPE === get_post_type( $other ) ? $other : $id;
	}

	private static function asked_for( int $id, string ...$keys ): bool {
		$set = self::set( $id );
		return (bool) array_filter( $keys, static fn( $key ) => ! in_array( $set[ $key ] ?? false, array( false, '', '0', 'false', 0 ), true ) );
	}

	/** Out of its lists: it shows only where it is put, or by its link. */
	private static function is_apart( int $id ): bool {
		return self::asked_for( $id, 'accessDirectLinkOnly', 'accessModePrivate' );
	}

	/** A gallery apart may also want a code in the link: it was not for all. */
	protected function shown( \WP_Post $post ): bool {
		return ! self::is_apart( $post->ID ) || ! self::asked_for( $post->ID, 'accessRequireToken', 'accessModeToken' );
	}

	/** @return \WP_Post[] Galleries inside that one that visitors could see, in the order of its own list. */
	private function children( int $id ): array {
		if ( null === $this->inside ) {
			$this->inside = array();
			foreach ( $this->posts( self::TYPE ) as $post ) {
				if ( $post->post_parent && $post->post_parent !== $post->ID && 'publish' === $post->post_status && '' === $post->post_password && ! self::is_apart( $post->ID ) ) {
					$this->inside[ $post->post_parent ][] = $post;
				}
			}
			foreach ( $this->inside as &$some ) {
				usort( $some, static fn( $a, $b ) => $a->menu_order <=> $b->menu_order ?: $a->ID <=> $b->ID );
			}
		}
		return $this->inside[ $id ] ?? array();
	}

	/**
	 * All the galleries inside, each before its own, as the older types show them.
	 *
	 * @param array<int, true> $seen
	 * @return \WP_Post[]
	 */
	private function all_inside( int $id, array $seen = array() ): array {
		$seen[ $id ] = true;
		$some        = array_filter( $this->children( $id ), static fn( $post ) => ! isset( $seen[ $post->ID ] ) );
		usort( $some, static fn( $a, $b ) => $b->menu_order <=> $a->menu_order ?: strcasecmp( $b->post_title, $a->post_title ) );
		$out = array();
		foreach ( $some as $post ) {
			$out = array_merge( $out, array( $post ), $this->all_inside( $post->ID, $seen ) );
		}
		return $out;
	}

	/** Whether the galleries inside are cards that open: an album. */
	private static function has_cards( int $id ): bool {
		return 'robogrid' === self::type( $id );
	}

	protected function read( \WP_Post $post ): array {
		$id   = $post->ID;
		$type = self::type( $id );
		if ( str_starts_with( $type, 'youtube' ) || 'posts' === $type ) {
			return array( 'items' => array(), 'other' => __( 'Its photos come from somewhere else: it cannot be imported.', 'taselo-gallery' ) );
		}
		$by     = self::set_by( $id );
		$newer  = 'robogrid' === $type;
		$inside = $newer || 'slider' === $type ? array() : $this->all_inside( $id );
		$own    = metadata_exists( 'post', $by, self::META . 'menuSelfImages' ) ? (bool) self::meta( $by, 'menuSelfImages' ) : true;
		$from   = array_merge( $own || ! $inside ? array( $post ) : array(), $inside );
		$rows   = array();
		foreach ( $from as $one ) {
			foreach ( self::numbers( self::meta( $one->ID, 'galleryImages' ) ) as $photo ) {
				$rows[ $photo ] ??= array();
				if ( $inside ) {
					$rows[ $photo ][] = self::title( $one );
				}
			}
		}
		_prime_post_caches( array_keys( $rows ), false, true );
		$items = array();
		$films = 0;
		foreach ( $rows as $photo => $names ) {
			$video  = self::word( self::meta( $photo, 'gallery_video_link' ) );
			$plays  = '' !== $video && ( 'file' !== Plugin::media( $video )['provider'] || preg_match( '~\.(mp4|m4v|webm|ogv|mov)(\?|#|$)~i', $video ) );
			$films += '' !== $video && ! $plays ? 1 : 0;
			$tags    = array_map( array( self::class, 'plain' ), explode( ',', self::word( self::meta( $photo, 'gallery_tags' ) ) ) );
			$items[] = array(
				'kind'  => 'photo',
				'id'    => $photo,
				'video' => $plays ? $video : '',
				'link'  => $plays ? '' : self::word( self::meta( $photo, 'gallery_link' ) ),
				'new'   => (bool) self::meta( $photo, 'gallery_type_link' ),
				'tags'  => array_values( array_unique( array_filter( array_merge( $names, $tags ) ) ) ),
			);
		}
		$look = $newer || 'slider' === $type ? self::newer_look( $by, $type ) : self::older_look( $by, $type );
		$down = str_ends_with( $look['order'], 'U' );
		$sort = strtolower( rtrim( $look['order'], 'UD' ) );
		// In all of them, the plain way of a date is the newest first.
		$items = match ( $sort ) {
			'title' => $down ? self::sorted( $items, static fn( $i ) => get_post_field( 'post_title', $i['id'], 'raw' ), true ) : $items,
			'order', 'category' => $down ? array_reverse( $items ) : $items,
			default => $items,
		};
		$order = match ( $sort ) {
			'title'  => $down ? null : 'title',
			'date'   => $down ? 'oldest' : 'newest',
			'random' => 'random',
			default  => null,
		};
		$left = array();
		if ( $films ) {
			/* translators: %d: number of videos. */
			$left[] = sprintf( __( 'videos from a service we do not show (the photo comes): %d', 'taselo-gallery' ), $films );
		}
		if ( '' !== self::word( self::meta( $by, 'customCss' ) ) ) {
			$left[] = __( 'its own CSS', 'taselo-gallery' );
		}
		if ( '' !== self::word( self::meta( $by, 'pretext' ) ) || '' !== self::word( self::meta( $by, 'aftertext' ) ) ) {
			$left[] = __( 'the texts before and after the gallery', 'taselo-gallery' );
		}
		return array(
			'items' => $items,
			'left'  => $left,
			'first' => self::options( self::titled( $items, $look['first'] ) + array( 'order' => $order ) ) + array( 'filters' => $look['menu'] ),
		);
	}

	/** @return array{order: string, menu: bool, first: array<string, mixed>} */
	private static function older_look( int $by, string $type ): array {
		$columns = self::meta( $by, 'colums' );
		$columns = is_array( $columns ) ? $columns : array();
		// A number of columns, or as many as there is room for with the width asked.
		$count   = static function ( string $n, int $width, int $else ) use ( $columns ): int {
			if ( ! $columns ) {
				return $else;
			}
			$wide = absint( self::word( $columns[ 'width' . $n ] ?? '' ) );
			return isset( $columns[ 'autowidth' . $n ] ) || ! $wide ? ( absint( self::word( $columns[ 'colums' . $n ] ?? '' ) ) ?: $else ) : max( 1, intdiv( $width, $wide ) );
		};
		$size    = self::meta( $by, 'thumb-size-options' );
		$size    = is_array( $size ) ? $size : array();
		$gap     = metadata_exists( 'post', $by, self::META . 'horizontalSpaceBetweenBoxes' ) ? self::meta( $by, 'horizontalSpaceBetweenBoxes' ) : 15;
		$title   = self::meta( $by, 'showTitle' );
		$hover   = metadata_exists( 'post', $by, self::META . 'hover' ) ? (bool) self::meta( $by, 'hover' ) : true;
		$words   = is_array( $title ) ? ! empty( $title['enabled'] ) : true;
		$desktop = $count( '', 1200, 3 );
		$grid    = ! str_contains( $type, 'masonry' ) && ! str_contains( $type, 'mosaic' ) && ! str_contains( $type, 'wallstyle' );
		$cut     = (bool) self::meta( $by, 'sizeType' );
		return array(
			'order' => self::word( $size['orderby'] ?? '' ) ?: 'categoryD',
			'menu'  => (bool) self::meta( $by, 'menu' ),
			'first' => array(
				'layout'         => $grid && ! $cut ? 'masonry' : ( self::layout( $type ) ?: 'grid' ), // Its grid keeps the shape of the photos, if not told otherwise.
				'columns'        => $desktop,
				'columns_tablet' => $count( '1', 800, min( 3, $desktop ) ),
				'columns_mobile' => min( 2, $count( '3', 380, 1 ) ),
				'gap'            => $gap,
				'gap_mobile'     => is_numeric( $gap ) ? max( 0, min( 48, (int) $gap ) ) : null,
				'ratio'          => $grid && $cut ? self::ratio( $size['width'] ?? 240, $size['height'] ?? 140 ) : null,
				'captions'       => match ( true ) {
					str_contains( $type, 'polaroid' ) => 'below',
					$hover && $words => 'overlay',
					default => 'none',
				},
			),
		);
	}

	/** @return array{order: string, menu: bool, first: array<string, mixed>} */
	private static function newer_look( int $by, string $type ): array {
		$set = self::set( $by );
		if ( 'slider' === $type ) {
			$gap = $set['sliderSpaceBetween'] ?? null;
			return array(
				'order' => self::word( $set['sliderOrderby'] ?? self::meta( $by, 'orderby' ) ) ?: 'categoryD',
				'menu'  => false,
				'first' => array( 'layout' => self::layout( 'slider' ) ?: 'grid', 'gap' => $gap ) + array_fill_keys( array( 'columns', 'columns_tablet', 'columns_mobile' ), 1 ), // one photo at a time
			);
		}
		$layout  = self::word( $set['layout'] ?? '' ) ?: 'grid';
		$columns = absint( self::word( $set[ 'slider' === $layout ? 'slidesPerView' : 'columns' ] ?? '' ) );
		$height  = absint( self::word( $set['targetRowHeight'] ?? '' ) ) ?: 500;
		$none    = 'disable' === ( $set['titleSource'] ?? 'title' ) && 'disable' === ( $set['descriptionSource'] ?? 'description' );
		$gap     = $set['spacing'] ?? 10;
		return array(
			'order' => self::word( $set['orderby'] ?? '' ) ?: 'order',
			'menu'  => true,
			'first' => array(
				'layout'     => self::layout( $layout ) ?: 'grid',
				'columns'    => 'rows' === $layout ? null : ( $columns ?: null ), // 0: it chooses, as ours does.
				'gap'        => $gap,
				'gap_mobile' => is_numeric( $gap ) ? max( 0, min( 48, (int) $gap ) ) : null,
				'row_height' => 'rows' === $layout ? $height : null,
				'captions'   => match ( true ) {
					$none, 'disable' === ( $set['hoverEffect'] ?? '' ) => 'none',
					'static' === ( $set['hoverEffect'] ?? '' ) => 'always',
					default => 'overlay',
				},
			),
		);
	}

	/* Galleries with others inside, as cards ------------------------------------------------------- */

	public function albums(): array {
		$albums = array();
		foreach ( $this->posts( self::TYPE ) as $post ) {
			$some = self::has_cards( $post->ID ) ? $this->children( $post->ID ) : array();
			if ( $some ) {
				$albums[] = array( 'id' => $post->ID, 'name' => self::title( $post ), 'items' => array_column( $some, 'ID' ) );
			}
		}
		return $albums;
	}

	public function album( int $id ): ?array {
		$post = $this->post( $id, self::TYPE );
		return $post && self::has_cards( $id ) ? array( 'name' => self::title( $post ), 'items' => array_column( $this->children( $id ), 'ID' ), 'cover' => 0, 'names' => array() ) : null;
	}

	/** A gallery with cards showed its own photos and the cards. */
	public function ours( array $asked ): array {
		return 'g' === $asked['kind'] ? array_values( array_unique( array_merge( parent::ours( $asked ), parent::ours( array( 'kind' => 'a' ) + $asked ) ) ) ) : parent::ours( $asked );
	}

	public function asks( string $tag, array $atts ): array {
		$id = $atts['galleryid'] ?? $atts['id'] ?? '';
		return array( 'kind' => 'g', 'ids' => array_filter( array( $id ), 'is_scalar' ), 'layout' => '' );
	}
}
