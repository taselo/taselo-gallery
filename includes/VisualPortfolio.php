<?php
/**
 * Galleries of Visual Portfolio: its saved layouts, and those made straight in a page with its blocks.
 *
 * Until its version 3 a saved layout keeps all in metas (vp_…) and a gallery in a page is one block with the same
 * names. Since version 4 both can be a "loop": a block around others, the photos in it and the layout in one inside.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class VisualPortfolio extends Page_Source {

	protected const TYPE     = 'vp_lists';
	protected const IN_PAGES = '<!-- wp:visual-portfolio/';
	private const LEGACY     = 'visual-portfolio/block';
	private const LOOP       = 'visual-portfolio/loop';
	protected const LAYOUTS  = array(
		'masonry'   => 'masonry',
		'justified' => 'justified',
		'carousel'  => 'carousel',
		'slider'    => 'carousel',
		'tiles'     => 'showcase',
		'grid'      => 'grid',
	);

	public function key(): string {
		return 'visualportfolio';
	}

	public function name(): string {
		return 'Visual Portfolio';
	}

	public function file(): string {
		return '~visual-portfolio[^/]*/class-visual-portfolio\.php$~';
	}

	public function is_on(): bool {
		return class_exists( 'Visual_Portfolio', false );
	}

	public function tags(): array {
		return array( 'visual_portfolio', 'visual_portfolio_filter', 'visual_portfolio_sort' );
	}

	public function blocks(): array {
		return array( self::LEGACY, self::LOOP, 'visual-portfolio/saved', 'nk/visual-portfolio' );
	}

	/** Its newer block leaves an empty box in the page. */
	public function leaves(): bool {
		return true;
	}

	public function around(): array {
		return array( self::LOOP );
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose what to bring here: the layouts saved in Visual Portfolio and the galleries made straight in your pages. The photos stay in your media library, where they are: nothing is copied. Their order, links, categories, layout, columns and spacing come too, and videos from YouTube, Vimeo, Dailymotion and TikTok. Titles and descriptions written in Visual Portfolio fill the empty captions of the media library. Nothing changes in Visual Portfolio.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: colours, hover effects, sorting, search, pages of results, and galleries made of posts, products or another service. In pages made with Elementor, replace the Visual Portfolio widget with ours by hand.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and blocks', 'taselo-gallery' ),
		);
	}

	/* Its two ways to keep a gallery ------------------------------------------------------------- */

	/**
	 * A gallery, whichever way it is kept.
	 *
	 * @param array $attrs Names with small letters, as Import::block() gives them.
	 * @param array $inner The blocks inside a loop.
	 * @return array<string, mixed>
	 */
	private static function held( bool $loop, array $attrs, array $inner = array() ): array {
		$query  = $loop ? ( is_array( $attrs['imagesquery'] ?? null ) ? $attrs['imagesquery'] : array() ) : array();
		$images = $loop ? ( $query['images'] ?? array() ) : ( $attrs['images'] ?? array() );
		$images = is_string( $images ) ? json_decode( $images, true ) : $images;
		$from   = self::word( $loop ? ( $attrs['querytype'] ?? 'posts' ) : ( $attrs['content_source'] ?? '' ) );
		return array(
			'loop'   => $loop,
			'attrs'  => $attrs,
			'query'  => $loop ? array( 'by' => self::word( $query['orderBy'] ?? '' ), 'down' => 'desc' === ( $query['order'] ?? '' ), 'titles' => self::word( $query['titlesSource'] ?? 'custom' ), 'texts' => self::word( $query['descriptionsSource'] ?? 'custom' ) )
				: array( 'by' => self::word( $attrs['images_order_by'] ?? '' ), 'down' => 'desc' === ( $attrs['images_order_direction'] ?? '' ), 'titles' => self::word( $attrs['images_titles_source'] ?? 'custom' ), 'texts' => self::word( $attrs['images_descriptions_source'] ?? 'custom' ) ),
			'inner'  => $inner,
			'images' => 'images' === $from && is_array( $images ) ? array_values( array_filter( $images, 'is_array' ) ) : array(),
			'live'   => ! in_array( $from, array( '', 'images' ), true ),
		);
	}

	private static function word( mixed $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	private static function yes( mixed $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true' ), true );
	}

	protected static function inside_of( array $blocks ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			$name  = (string) ( $block['blockName'] ?? '' );
			$inner = (array) ( $block['innerBlocks'] ?? array() );
			if ( self::LOOP === $name || self::LEGACY === $name ) {
				$held = self::held( self::LOOP === $name, array_change_key_case( (array) ( $block['attrs'] ?? array() ) ), $inner );
				// Left before choosing how it looks: it shows nothing.
				if ( self::LOOP === $name && ! self::named( $inner, 'item-template' ) && empty( $held['attrs']['savedlayout']['id'] ) ) {
					$held['images'] = array();
				}
				$out[] = $held;
			} else {
				$out = array_merge( $out, self::inside_of( $inner ) );
			}
		}
		return $out;
	}

	/** Only from what is in the block itself: what is inside a loop is not known while the page is shown. */
	protected static function sum( array $block ): int {
		$ids = array_map( static fn( $row ) => self::word( $row['id'] ?? '' ) ?: self::word( $row['imgUrl'] ?? '' ), $block['images'] );
		$how = array_diff_key( $block['attrs'], array( 'images' => 1, 'imagesquery' => 1 ) );
		ksort( $how );
		return self::IN_PAGE + (int) hexdec( substr( md5( (string) wp_json_encode( array( $block['loop'], $ids, $block['query'], $how ) ) ), 0, 12 ) );
	}

	protected static function is_live( array $block ): bool {
		return $block['live'];
	}

	/** @return array<int, array<string, mixed>> */
	private function blocks_of( \WP_Post $post ): array {
		if ( $post->ID >= self::IN_PAGE ) {
			return array( $this->in_page( $post->ID ) );
		}
		if ( str_contains( $post->post_content, '<!-- wp:' . self::LOOP ) ) {
			return self::inside_of( parse_blocks( $post->post_content ) );
		}
		$attrs = array();
		foreach ( (array) get_post_meta( $post->ID ) as $name => $values ) {
			if ( str_starts_with( (string) $name, 'vp_' ) ) {
				$attrs[ strtolower( substr( (string) $name, 3 ) ) ] = maybe_unserialize( $values[0] ?? '' );
			}
		}
		return array( self::held( false, $attrs ) );
	}

	/** The first block with that name, at any depth. */
	private static function find( array $blocks, callable $is ): ?array {
		foreach ( $blocks as $block ) {
			$found = $is( $block ) ? $block : self::find( (array) ( $block['innerBlocks'] ?? array() ), $is );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	private static function named( array $blocks, string $name ): ?array {
		return self::find( $blocks, static fn( $b ) => 'visual-portfolio/' . $name === ( $b['blockName'] ?? '' ) );
	}

	/* What a gallery holds ------------------------------------------------------------------------- */

	protected function read( \WP_Post $post ): array {
		$blocks = $this->blocks_of( $post );
		$full   = array_values( array_filter( $blocks, static fn( $b ) => (bool) $b['images'] ) );
		if ( ! $full ) {
			return array( 'items' => array(), 'other' => array_filter( $blocks, array( self::class, 'is_live' ) ) ? __( 'Its photos come from somewhere else: it cannot be imported.', 'taselo-gallery' ) : '' );
		}
		$items = array();
		$away  = 0;
		$films = 0;
		foreach ( $full as $n => $block ) {
			$look = self::look( $block );
			$rows = self::rows( $block, $look['linked'], $away, $films );
			$items = array_merge( $items, $rows );
			$first ??= $look['first'] + ( 'rand' === $block['query']['by'] ? array( 'order' => 'random' ) : array() );
		}
		$left = array();
		if ( $away ) {
			/* translators: %d: number of photos. */
			$left[] = sprintf( __( 'photos that are not in the media library: %d', 'taselo-gallery' ), $away );
		}
		if ( $films ) {
			/* translators: %d: number of videos. */
			$left[] = sprintf( __( 'videos from a service we do not show (the photo comes): %d', 'taselo-gallery' ), $films );
		}
		return array( 'items' => $items, 'left' => $left, 'first' => self::titled( $items, $first ) );
	}

	/** @return array<int, array<string, mixed>> The photos, in the order they are shown. */
	private static function rows( array $block, bool $linked, int &$away, int &$films ): array {
		$query = $block['query'];
		$ids   = array_filter( array_map( static fn( $row ) => absint( self::word( $row['id'] ?? '' ) ), $block['images'] ) );
		_prime_post_caches( $ids, false, true );
		$rows = array();
		foreach ( $block['images'] as $row ) {
			$id = absint( self::word( $row['id'] ?? '' ) );
			$id = $id ?: attachment_url_to_postid( self::word( $row['imgUrl'] ?? '' ) );
			if ( ! $id ) {
				++$away;
				continue;
			}
			$video = 'video' === ( $row['format'] ?? '' ) ? self::word( $row['video_url'] ?? '' ) : '';
			$plays = '' !== $video && ( 'file' !== Plugin::media( $video )['provider'] || preg_match( '~\.(mp4|m4v|webm|ogv|mov)(\?|#|$)~i', $video ) );
			$films += '' !== $video && ! $plays ? 1 : 0;
			$title = 'custom' === $query['titles'] ? self::plain( $row['title'] ?? '' ) : '';
			$text  = 'custom' === $query['texts'] ? self::plain( $row['description'] ?? '' ) : '';
			// Both were shown: both come.
			if ( '' !== $text && '' !== $title && ! str_contains( $text, $title ) && '' !== self::written( array( 'id' => $id, 'title' => $title ) ) ) {
				$text = $title . "\n" . $text;
			}
			$point  = is_array( $row['focalPoint'] ?? null ) ? $row['focalPoint'] : array();
			$rows[] = array(
				'kind'    => 'photo',
				'id'      => $id,
				'name'    => self::word( $row['imgUrl'] ?? '' ),
				'title'   => $title,
				'caption' => $text,
				'alt'     => self::word( $row['alt'] ?? '' ),
				'link'    => $linked && ! $plays ? self::word( $row['url'] ?? '' ) : '',
				'new'     => '_blank' === self::word( $block['attrs']['items_click_action_url_target'] ?? $block['attrs']['target'] ?? '' ),
				'video'   => $plays ? $video : '',
				'focus'   => is_numeric( $point['x'] ?? null ) && is_numeric( $point['y'] ?? null ) ? array( (int) round( 100 * $point['x'] ), (int) round( 100 * $point['y'] ) ) : null,
				'tags'    => array_values( array_filter( array_map( array( self::class, 'plain' ), is_array( $row['categories'] ?? null ) ? $row['categories'] : array() ) ) ),
			);
		}
		$of = match ( $query['by'] ) {
			'title'             => 'custom' === $query['titles'] ? static fn( $i ) => $i['title'] : static fn( $i ) => get_post_field( 'post_title', $i['id'], 'raw' ),
			'description'       => 'custom' === $query['texts'] ? static fn( $i ) => $i['caption'] : static fn( $i ) => get_post_field( 'post_content', $i['id'], 'raw' ),
			'date'              => static fn( $i ) => get_post_field( 'post_date', $i['id'], 'raw' ),
			'image_title'       => static fn( $i ) => get_post_field( 'post_title', $i['id'], 'raw' ),
			'image_caption'     => static fn( $i ) => get_post_field( 'post_excerpt', $i['id'], 'raw' ),
			'image_description' => static fn( $i ) => get_post_field( 'post_content', $i['id'], 'raw' ),
			'image_alt'         => static fn( $i ) => get_post_meta( $i['id'], '_wp_attachment_image_alt', true ),
			default             => null,
		};
		if ( ! $of ) {
			return $query['down'] && 'rand' !== $query['by'] ? array_reverse( $rows ) : $rows;
		}
		// Those without that text stay at the end.
		$with = array_filter( $rows, static fn( $i ) => '' !== (string) $of( $i ) );
		return array_merge( self::sorted( array_values( $with ), $of, $query['down'] ), array_values( array_diff_key( $rows, $with ) ) );
	}

	/** A width or a space in pixels, or nothing when it is another measure. */
	private static function pixels( mixed $value ): ?int {
		return is_scalar( $value ) && preg_match( '~^\s*(\d+(?:\.\d+)?)\s*(px|rem|em|)\s*$~', (string) $value, $m ) ? (int) round( (float) $m[1] * ( in_array( $m[2], array( 'rem', 'em' ), true ) ? 16 : 1 ) ) : null;
	}

	private static function shape( mixed $ratio ): string {
		return preg_match( '~^\s*(\d+(?:\.\d+)?)\s*[:/]\s*(\d+(?:\.\d+)?)\s*$~', self::word( $ratio ), $m ) ? self::ratio( $m[1], $m[2] ) : '';
	}

	/** @return array{linked: bool, first: array<string, mixed>} */
	private static function look( array $block ): array {
		return $block['loop'] ? self::loop_look( $block ) : self::legacy_look( $block['attrs'] );
	}

	/** The options, from what both ways say. */
	private static function first( string $type, string $tiles, array $more ): array {
		$columns = $more['columns'] ?? null;
		// Its tiles: columns, then the width and the height of each. All alike are a grid.
		if ( 'tiles' === $type ) {
			$parts   = array_values( array_filter( array_map( 'trim', explode( '|', $tiles ) ), 'strlen' ) );
			$columns = is_numeric( $parts[0] ?? '' ) ? (int) $parts[0] : 3;
			$sizes   = array_unique( array_slice( $parts, 1 ) );
			$size    = array_map( 'floatval', explode( ',', (string) reset( $sizes ) ) );
			if ( count( $sizes ) < 2 && ( $size[0] ?? 1.0 ) <= 1.0 ) {
				$type          = 'grid';
				$more['ratio'] = self::ratio( 1, $size[1] ?? 1 );
			}
		}
		$cols = in_array( $type, array( 'grid', 'masonry', 'tiles' ), true ) ? $columns : null;
		return self::options(
			array(
				'layout'         => self::layout( $type ) ?: 'grid',
				'columns'        => $cols,
				// As it does: three at the most on a tablet, and in the text of a page on a computer; one on a phone, when nothing else is asked.
				'columns_tablet' => $cols ? ( ( $more['tablet'] ?? 0 ) ?: min( 3, $cols ) ) : null,
				'columns_mobile' => $cols ? ( ( $more['mobile'] ?? 0 ) ?: 1 ) : null,
				'gap'            => $more['gap'] ?? null,
				'gap_mobile'     => isset( $more['gap'] ) ? min( 48, (int) $more['gap'] ) : null,
				'row_height'     => 'justified' === $type ? $more['height'] ?? null : null,
				'ratio'          => 'grid' === $type ? $more['ratio'] ?? null : null,
				'captions'       => $more['captions'],
				'lightbox'       => $more['lightbox'],
			)
		) + array( 'filters' => $more['filters'] );
	}

	/** @param array<string, mixed> $a */
	private static function legacy_look( array $a ): array {
		$type  = self::word( $a['layout'] ?? '' ) ?: 'tiles';
		$skin  = self::word( $a['items_style'] ?? '' ) ?: 'fade';
		$set   = static fn( string $key, mixed $else ) => $a[ 'items_style_' . $skin . '__' . $key ] ?? $else;
		$words = self::yes( $set( 'show_title', true ) ) || self::yes( $set( 'show_excerpt', false ) );
		$click = $a['items_click_action'] ?? 'url';
		$click = in_array( $click, array( false, '', 'false' ), true ) ? '' : self::word( $click );
		$bars  = (string) wp_json_encode( $a['layout_elements'] ?? '' );
		return array(
			'linked' => '' !== $click,
			'first'  => self::first(
				$type,
				self::word( $a['tiles_type'] ?? '' ) ?: '3|1,1|',
				array(
					'columns'  => absint( self::word( $a[ $type . '_columns' ] ?? '' ) ) ?: 3,
					'gap'      => is_numeric( $a['items_gap'] ?? 15 ) ? (int) ( $a['items_gap'] ?? 15 ) : null,
					'height'   => $a['justified_row_height'] ?? 200,
					'ratio'    => self::shape( $a[ $type . '_images_aspect_ratio' ] ?? '' ),
					'captions' => match ( true ) {
						! $words => 'none',
						'default' === $skin => 'below',
						'always' === $set( 'show_overlay', $set( 'show_caption', 'hover' ) ) => 'always',
						default => 'overlay',
					},
					'lightbox' => '' === $click ? false : null,
					'filters'  => str_contains( $bars, '"filter"' ),
				)
			),
		);
	}

	private static function loop_look( array $block ): array {
		$inner = $block['inner'];
		$saved = absint( self::word( $block['attrs']['savedlayout']['id'] ?? '' ) );
		$post  = $saved ? get_post( $saved ) : null;
		$other = $post && self::TYPE === $post->post_type ? self::named( parse_blocks( $post->post_content ), 'item-template' ) : null;
		$tile  = $other ?? self::named( $inner, 'item-template' ) ?? array();
		$a     = (array) ( $tile['attrs'] ?? array() );
		$in    = (array) ( $tile['innerBlocks'] ?? array() );
		$cover = self::named( $in, 'item-cover' );
		$photo = $cover ?? self::named( $in, 'item-image' ) ?? array();
		$words = static fn( array $blocks ) => self::named( $blocks, 'item-title' ) || self::named( $blocks, 'item-description' );
		$click = self::word( $photo['attrs']['clickAction'] ?? 'none' );
		$count = absint( self::word( $a['layoutColumnCount'] ?? 3 ) );
		// As many columns as there is room for, in a page of common width.
		$fits  = 'manual' === ( $a['layoutColumnsMode'] ?? 'auto' ) ? 0 : max( 160, self::pixels( $a['layoutMinimumColumnWidth'] ?? '16rem' ) ?? 256 );
		$gap   = $a['style']['spacing']['blockGap'] ?? null;
		return array(
			'linked' => 'none' !== $click,
			'first'  => self::first(
				self::word( $a['layoutType'] ?? '' ) ?: 'grid',
				self::word( $a['layoutTiles'] ?? '' ) ?: '3|1,1|',
				array(
					'columns'  => $fits ? min( $count ?: 10, max( 1, intdiv( 1200, $fits ) ) ) : max( 1, $count ),
					'tablet'   => absint( self::word( $a['layoutColumnCountTablet'] ?? '' ) ) ?: ( $fits ? min( $count ?: 10, max( 1, intdiv( 680, $fits ) ) ) : 0 ),
					'mobile'   => absint( self::word( $a['layoutColumnCountMobile'] ?? '' ) ) ?: ( $fits ? min( $count ?: 10, max( 1, intdiv( 350, $fits ) ) ) : 0 ),
					'gap'      => self::pixels( is_array( $gap ) ? ( $gap['left'] ?? $gap['top'] ?? null ) : $gap ) ?? 20, // else the space of the theme
					'height'   => $a['justifiedRowHeight'] ?? 320,
					'ratio'    => self::shape( $photo['attrs']['aspectRatio'] ?? '' ),
					'captions' => match ( true ) {
						$cover && $words( (array) ( $cover['innerBlocks'] ?? array() ) ) => 'always' === ( $cover['attrs']['showContent'] ?? '' ) ? 'always' : 'overlay',
						$words( $in ) => 'below',
						default => 'none',
					},
					'lightbox' => 'none' === $click ? false : null,
					'filters'  => (bool) self::named( $inner, 'loop-filter' ),
				)
			),
		);
	}

	/* The pages that already show its galleries ----------------------------------------------------- */

	public function asks( string $tag, array $atts ): array {
		$ids = array();
		if ( self::LOOP === $tag || self::LEGACY === $tag ) {
			$block = self::held( self::LOOP === $tag, $atts );
			$ids   = $block['images'] ? array( self::sum( $block ) ) : array();
		} elseif ( ! in_array( $tag, array( 'visual_portfolio_filter', 'visual_portfolio_sort' ), true ) ) { // Those two are bars of a gallery that has its own here.
			$ids = array_filter( array( $atts['id'] ?? '' ), 'is_scalar' );
		}
		return array( 'kind' => 'g', 'ids' => $ids, 'layout' => '' );
	}
}
