<?php
/**
 * Galleries of SimpLy Gallery: those saved in its own list, and those made straight in a page with its blocks.
 *
 * Both are blocks that hold their photos (numbers of the media library) in their attributes. A gallery in a page has no
 * number of its own: here it is a sum of its photos, so the same block has it also while the page is shown.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- albums of a plugin that may be off, read while importing.

final class Simply extends Page_Source {

	protected const TYPE    = 'pgc_simply_gallery';
	private const ALBUM     = 'pgc_simply_category';
	private const BLOCK     = 'pgcsimplygalleryblock/';
	protected const LAYOUTS = array(
		'masonry'       => 'masonry',
		'justified'     => 'justified',
		'splitcarousel' => 'carousel',
		'slider'        => 'carousel',
		'viewer'        => 'carousel',
		'horizon'       => 'carousel',
		'showcase'      => 'carousel',
		'accordion'     => 'grid',
		'portfolio'     => 'grid',
		'tagsbox'       => 'grid',
		'diamond'       => 'grid',
		'grid'          => 'grid',
		'list'          => 'grid',
	);

	/** Its galleries: a block for each layout, free and paid. */
	private const SKINS = array( 'masonry', 'justified', 'grid', 'slider', 'viewer', 'portfolio', 'portfolio2', 'showcase', 'tagsbox', 'list', 'splitcarousel', 'horizon', 'accordion', 'diamond' );

	protected const IN_PAGES = '<!-- wp:' . self::BLOCK;

	public function key(): string {
		return 'simply';
	}

	public function name(): string {
		return 'SimpLy Gallery';
	}

	public function file(): string {
		return '~simply-gallery-block[^/]*/plugin\.php$~';
	}

	public function is_on(): bool {
		return defined( 'PGC_SGB_VERSION' );
	}

	public function tags(): array {
		return array( 'pgc_simply_gallery', 'pgc_simply_album' );
	}

	public function blocks(): array {
		return array_map( static fn( $name ) => self::BLOCK . $name, array_merge( self::SKINS, array( 'galleries', 'albums', 'albumnavigator' ) ) );
	}

	/** Its blocks leave a bare list of the photos in the page. */
	public function leaves(): bool {
		return true;
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose what to bring here: the galleries saved in SimpLy and those made straight in your pages. The photos stay in your media library, where they are: nothing is copied. Their order, links, tags, layout, columns and the albums come too, and videos from YouTube, Vimeo and TikTok. Captions and descriptions written in SimpLy fill the empty ones of the media library. Nothing changes in SimpLy.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: colours, buttons, its presets, single media cards, and galleries whose photos come from a playlist, a folder, products or another service. In pages made with Elementor, replace the SimpLy widget with ours by hand.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and blocks', 'taselo-gallery' ),
		);
	}

	/** Its albums are not posts: they have no state, and are always open. */
	public function ours( array $asked ): array {
		if ( 'a' !== $asked['kind'] ) {
			return parent::ours( $asked );
		}
		return array_values( array_intersect_key( $this->map( 'a' ), array_flip( array_map( 'absint', $asked['ids'] ) ) ) );
	}

	/* The blocks ------------------------------------------------------------------------------ */

	/** What a block holds. Its names have small letters, as Import::block() gives them. */
	private static function held( array $attrs ): array {
		$attrs = array_change_key_case( $attrs );
		$older = is_string( $attrs['gallerydata'] ?? null ) ? json_decode( $attrs['gallerydata'], true ) : null; // Before 1.7: all of it in one text.
		if ( is_array( $older ) ) {
			$attrs = array_filter( array_change_key_case( $older ), static fn( $v ) => null !== $v ) + $attrs;
		}
		foreach ( array( 'images', 'itemsmetadatacollection' ) as $list ) {
			$attrs[ $list ] = array_values( array_filter( is_array( $attrs[ $list ] ?? null ) ? $attrs[ $list ] : array(), 'is_array' ) );
		}
		return $attrs;
	}

	private static function skin( array $block ): string {
		$name = (string) ( $block['blockName'] ?? '' );
		$name = str_starts_with( $name, self::BLOCK ) ? substr( $name, strlen( self::BLOCK ) ) : '';
		return in_array( $name, self::SKINS, true ) ? $name : '';
	}

	/** @return array<int, array<string, mixed>> The galleries in a content, also inside columns and groups. */
	protected static function inside_of( array $blocks ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			$skin = self::skin( $block );
			if ( '' !== $skin ) {
				$out[] = array( 'skin' => $skin ) + self::held( (array) ( $block['attrs'] ?? array() ) );
			}
			$out = array_merge( $out, self::inside_of( (array) ( $block['innerBlocks'] ?? array() ) ) );
		}
		return $out;
	}

	/** A number for a gallery made in a page: the same photos shown in another way are another gallery. */
	protected static function sum( array $block ): int {
		$ids = array_map( static fn( $i ) => is_scalar( $i['id'] ?? null ) ? (string) $i['id'] : '', $block['images'] );
		$how = array_intersect_key( $block, array_flip( array( 'itemsmetadatacollection', 'collectioncolumns', 'collectionthumbrecomendedwidth', 'collectionthumbrecomendedheight', 'collectionthumbminiscreenscale', 'thumbspacing', 'thumbmobilespacing', 'thumbhieghtration', 'captions', 'orderby', 'tagsfilter' ) ) );
		ksort( $how );
		return self::IN_PAGE + (int) hexdec( substr( md5( $block['skin'] . ':' . implode( ',', $ids ) . ':' . wp_json_encode( $how ) ), 0, 12 ) );
	}

	/** Whether its photos are looked for each time, and not kept in the block. */
	protected static function is_live( array $block ): bool {
		return ! $block['images'] && array_filter( array( 'galleryquery', 'galleryytquery', 'galleryvmquery', 'gallerywooquery', 'gallerysimplyytplaylistquery' ), static fn( $key ) => ! empty( $block[ $key ] ) );
	}

	/** @return array<int, array<string, mixed>> */
	private function blocks_of( \WP_Post $post ): array {
		return $post->ID >= self::IN_PAGE ? array( $this->in_page( $post->ID ) ) : self::inside_of( parse_blocks( (string) $post->post_content ) );
	}

	/** The photos of a block, each with what SimpLy keeps apart: its link and its tags. */
	private static function rows( array $block ): array {
		$more = array();
		foreach ( $block['itemsmetadatacollection'] as $meta ) {
			if ( is_scalar( $meta['id'] ?? null ) ) {
				$more[ (string) $meta['id'] ] = $meta;
			}
		}
		return array_map(
			static function ( array $row ) use ( $more ): array {
				$id   = is_scalar( $row['id'] ?? null ) ? (string) $row['id'] : '';
				$meta = $more[ $id ] ?? array();
				$text = static fn( array $from, string $key ) => is_scalar( $from[ $key ] ?? null ) ? trim( (string) $from[ $key ] ) : '';
				return array(
					// A photo of another service has a number too, or a text: it is not one of the library.
					'id'      => '' === $text( $row, 'videoId' ) && '' === $text( $row, 'ampSubType' ) && ctype_digit( $id ) ? (int) $id : 0,
					'name'    => $text( $row, 'url' ),
					'caption' => $text( $row, 'caption' ),
					'title'   => $text( $row, 'title' ),
					'alt'     => $text( $row, 'alt' ),
					'link'    => $text( $meta, 'link' ),
					'new'     => '_blank' === $text( $meta, 'linkTarget' ),
					'tags'    => array_values( array_filter( array_map( array( self::class, 'plain' ), is_array( $meta['tags'] ?? null ) ? $meta['tags'] : array() ) ) ),
				);
			},
			$block['images']
		);
	}

	protected function read( \WP_Post $post ): array {
		$blocks = $this->blocks_of( $post );
		$full   = array_values( array_filter( $blocks, static fn( $b ) => (bool) $b['images'] ) );
		if ( ! $full ) {
			return array( 'items' => array(), 'other' => array_filter( $blocks, array( self::class, 'is_live' ) ) ? __( 'Its photos come from somewhere else: it cannot be imported.', 'taselo-gallery' ) : '' );
		}
		$items = array();
		$away  = 0;
		foreach ( $full as $block ) {
			$linked = false !== ( $block['externallink'] ?? true );
			foreach ( self::rows( $block ) as $row ) {
				if ( ! $row['id'] ) {
					++$away;
					continue;
				}
				// A photo with the address of a video is that video, and the photo is its cover.
				$film    = '' !== $row['link'] && 'file' !== Plugin::media( $row['link'] )['provider'];
				$items[] = array(
					'kind'  => 'photo',
					'video' => $film ? $row['link'] : '',
					'link'  => $linked && ! $film ? $row['link'] : '',
				) + $row;
			}
		}
		$first  = $full[0];
		$skin   = $first['skin'];
		$tiles  = in_array( $skin, array( 'masonry', 'grid' ), true );
		$number = static fn( string $key, mixed $else ) => is_numeric( $first[ $key ] ?? null ) ? $first[ $key ] : $else;
		$height = 'justified' === $skin ? (int) $number( 'collectionthumbrecomendedheight', 200 ) : 0;
		// As many columns as there is room for, up to those asked: each at least that wide.
		$fits   = static fn( int $width ) => $tiles ? max( 1, min( (int) $number( 'collectioncolumns', 3 ), intdiv( $width, max( 1, (int) $number( 'collectionthumbrecomendedwidth', 200 ) ) ) ) ) : null;
		$left   = array();
		if ( $away ) {
			/* translators: %d: number of photos and videos. */
			$left[] = sprintf( __( 'photos and videos from another service: %d', 'taselo-gallery' ), $away );
		}
		return array(
			'items' => $items,
			'left'  => $left,
			'first' => self::options(
				array(
					'layout'     => self::layout( $skin ) ?: 'grid',
					// What is as SimpLy makes it is not written in the block.
					'columns'    => $tiles ? $number( 'collectioncolumns', 3 ) : null,
					'columns_tablet' => $fits( 680 ),
					'columns_mobile' => $fits( 350 ),
					'gap'        => $tiles || 'justified' === $skin ? $number( 'thumbspacing', 5 ) : null,
					'gap_mobile' => $tiles || 'justified' === $skin ? max( 0, min( 48, (int) $number( 'thumbmobilespacing', 5 ) ) ) : null,
					'row_height' => $height ?: null,
					// The same on a small screen, unless it is made smaller there.
					'row_height_tablet' => $height && empty( $first['collectionthumbminiscreenscale'] ) ? max( 40, min( 480, $height ) ) : null,
					'row_height_mobile' => $height && empty( $first['collectionthumbminiscreenscale'] ) ? max( 40, min( 360, $height ) ) : null,
					'ratio'      => 'grid' === $skin ? self::ratio( 1, $number( 'thumbhieghtration', 1 ) ) : null,
					'captions'   => match ( true ) {
						false === ( $first['captions'] ?? true ) => 'none',
						$tiles || 'justified' === $skin => 'overlay',
						default => null,
					},
					'order'      => 'random' === ( $first['orderby'] ?? '' ) ? 'random' : null,
				)
			) + array( 'filters' => ! empty( $first['tagsfilter'] ) ), // Off there: the page had no filters.
		);
	}

	/* Albums ---------------------------------------------------------------------------------- */

	/** @return array<int, object> Read as rows: with SimpLy off, WordPress does not know its albums. */
	private static function album_rows(): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, x.term_taxonomy_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s ORDER BY t.name", self::ALBUM ) );
	}

	/** @return int[] */
	private function inside_album( object $row ): array {
		global $wpdb;
		$ids  = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d ORDER BY object_id", $row->term_taxonomy_id ) ) );
		$mine = array_column( parent::posts( self::TYPE ), 'ID' );
		return array_values( array_intersect( $ids, $mine ) );
	}

	public function albums(): array {
		$albums = array();
		foreach ( self::album_rows() as $row ) {
			$items = $this->inside_album( $row );
			if ( $items ) {
				$albums[] = array( 'id' => (int) $row->term_id, 'name' => self::plain( $row->name ), 'items' => $items );
			}
		}
		return $albums;
	}

	public function album( int $id ): ?array {
		foreach ( self::album_rows() as $row ) {
			if ( (int) $row->term_id === $id ) {
				return array( 'name' => self::plain( $row->name ), 'items' => $this->inside_album( $row ), 'cover' => 0, 'names' => array() );
			}
		}
		return null;
	}

	/* The pages that already show its galleries ------------------------------------------------ */

	public function asks( string $tag, array $atts ): array {
		$skin = self::skin( array( 'blockName' => $tag ) );
		if ( '' !== $skin ) {
			$block = array( 'skin' => $skin ) + self::held( $atts );
			return array( 'kind' => 'g', 'ids' => $block['images'] ? array( self::sum( $block ) ) : array(), 'layout' => '' );
		}
		if ( in_array( $tag, array( 'pgc_simply_album', self::BLOCK . 'albums', self::BLOCK . 'albumnavigator' ), true ) ) {
			return array( 'kind' => 'a', 'ids' => array_filter( array( $atts['taxonomyid'] ?? $atts['id'] ?? '' ), 'is_scalar' ), 'layout' => '' );
		}
		$id = $atts['galleryid'] ?? ( ! empty( $atts['id'] ) ? $atts['id'] : ( $atts['slug'] ?? '' ) );
		return array( 'kind' => 'g', 'ids' => array_filter( array( $id ), 'is_scalar' ), 'layout' => '' );
	}
}
