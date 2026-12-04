<?php
/**
 * Galleries and albums of FooGallery. The photos, their captions and their descriptions are in the media library already.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class FooGallery extends Library_Source {

	protected const TYPE    = 'foogallery';
	private const ALBUM     = 'foogallery-album';
	protected const LAYOUTS = array(
		'masonry'   => 'masonry',
		'justified' => 'justified',
		'mosaic'    => 'justified',
		'carousel'  => 'carousel',
		'viewer'    => 'carousel',
		'slider'    => 'carousel',
		'polaroid'  => 'grid',
		'default'   => 'grid',
		'portfolio' => 'grid',
		'thumbnail' => 'grid',
		'grid'      => 'grid',
		'product'   => 'grid',
		'spotlight' => 'grid',
	);

	public function key(): string {
		return 'foogallery';
	}

	public function name(): string {
		return 'FooGallery';
	}

	public function file(): string {
		return '~/foogallery\.php$~';
	}

	public function is_on(): bool {
		return defined( 'FOOGALLERY_VERSION' );
	}

	public function tags(): array {
		return array( 'foogallery', 'foogallery-album' );
	}

	public function blocks(): array {
		return array( 'fooplugins/foogallery' );
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose what to bring here. The photos stay in your media library, where they are: nothing is copied. Their order, links, layout, columns and the albums come too. Nothing changes in FooGallery.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: hover effects, borders, buttons, pages, your CSS, and what only FooGallery Pro has: videos, tags and filters, products and photos that come from a folder or another service. In pages made with Elementor, replace the FooGallery widget with ours by hand.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and blocks', 'taselo-gallery' ),
		);
	}

	protected function read( \WP_Post $post ): array {
		$meta     = static fn( string $key ) => get_post_meta( $post->ID, $key, true );
		$source   = (string) ( is_scalar( $meta( 'foogallery_datasource' ) ) ? $meta( 'foogallery_datasource' ) : '' );
		$template = (string) ( is_scalar( $meta( 'foogallery_template' ) ) ? $meta( 'foogallery_template' ) : '' ) ?: 'default';
		$settings = $meta( '_foogallery_settings' );
		$settings = is_array( $settings ) ? $settings : (array) $meta( 'foogallery_settings' );
		$set      = static fn( string $key ) => $settings[ $template . '_' . $key ] ?? null;
		if ( ! in_array( $source, array( '', 'media_library' ), true ) ) {
			return array( 'items' => array(), 'other' => __( 'Its photos come from somewhere else: it cannot be imported.', 'taselo-gallery' ) );
		}
		$click = (string) ( is_scalar( $set( 'thumbnail_link' ) ) ? $set( 'thumbnail_link' ) : '' );
		$ids   = self::numbers( $meta( 'foogallery_attachments' ) );
		_prime_post_caches( $ids, false, true );
		$items = array();
		foreach ( array_unique( $ids ) as $id ) {
			$own     = (string) get_post_meta( $id, '_foogallery_custom_url', true );
			$page    = wp_get_post_parent_id( $id );
			$point   = array_map( static fn( $side ) => array( 'left' => 0, 'top' => 0, 'right' => 100, 'bottom' => 100 )[ trim( $side ) ] ?? 50, explode( ',', (string) get_post_meta( $id, 'foogallery_crop_pos', true ) ) );
			$items[] = array(
				'kind'  => 'photo',
				'id'    => $id,
				'focus' => 2 === count( $point ) ? $point : null,
				'link'  => match ( $click ) {
					'custom'      => $own,
					'page'        => (string) get_attachment_link( $id ),
					'parent_post' => $page ? (string) get_permalink( $page ) : '',
					default       => '',
				},
				'new'   => '_blank' === get_post_meta( $id, '_foogallery_custom_target', true ),
			);
		}
		$sort  = (string) ( is_scalar( $meta( 'foogallery_sort' ) ) ? $meta( 'foogallery_sort' ) : '' );
		$items = match ( $sort ) {
			'title_desc'    => self::sorted( $items, static fn( $i ) => get_post_field( 'post_title', $i['id'], 'raw' ), true ),
			'modified_asc'  => self::sorted( $items, static fn( $i ) => get_post_field( 'post_modified_gmt', $i['id'], 'raw' ), false ),
			'modified_desc' => self::sorted( $items, static fn( $i ) => get_post_field( 'post_modified_gmt', $i['id'], 'raw' ), true ),
			default         => $items,
		};
		$size  = $set( 'thumbnail_dimensions' );
		$shape = is_array( $size ) && 'thumbnail' !== $template && 'simple_portfolio' !== $template ? self::ratio( $size['width'] ?? 0, $size['height'] ?? 0 ) : '';
		$words = (string) ( is_scalar( $set( 'hover_effect_caption_visibility' ) ) ? $set( 'hover_effect_caption_visibility' ) : '' );
		$left  = array();
		if ( '' !== trim( (string) ( is_scalar( $meta( 'foogallery_custom_css' ) ) ? $meta( 'foogallery_custom_css' ) : '' ) ) ) {
			$left[] = __( 'its own CSS', 'taselo-gallery' );
		}
		return array(
			'items' => $items,
			'left'  => $left,
			'first' => self::options(
				array(
					'layout'     => self::layout( $template ) ?: 'grid',
					'columns'    => preg_match( '~col(\d)$~', (string) ( is_scalar( $set( 'layout' ) ) ? $set( 'layout' ) : '' ), $m ) ? (int) $m[1] : null,
					'columns_mobile' => preg_match( '~col(\d)$~', (string) ( is_scalar( $set( 'mobile_columns' ) ) ? $set( 'mobile_columns' ) : '' ), $n ) ? (int) $n[1] : null,
					'gap'        => match ( $template ) {
						'default'   => $set( 'spacing' ),
						'masonry'   => $set( 'gutter_width' ),
						'justified' => $set( 'margins' ),
						default     => null,
					},
					'row_height' => 'justified' === $template ? ( is_array( $set( 'row_height' ) ) ? null : $set( 'row_height' ) ) : null,
					'ratio'      => 'default' === $template ? $shape : null,
					'captions'   => match ( true ) {
						str_contains( $words, 'always' ) => 'always',
						'simple_portfolio' === $template, str_contains( $words, 'bottom' ) => 'below',
						str_contains( $words, 'hover' ) => 'overlay',
						default => null,
					},
					'lightbox'   => 'none' === $click ? false : null,
					'cover_only' => 'thumbnail' === $template ? true : null,
					'order'      => array( 'date_desc' => 'newest', 'date_asc' => 'oldest', 'title_asc' => 'title', 'rand' => 'random' )[ $sort ] ?? null,
				)
			),
		);
	}

	/* Albums ----------------------------------------------------------------------------------- */

	public function albums(): array {
		return array_map( fn( $post ) => array( 'id' => $post->ID, 'name' => self::title( $post ), 'items' => $this->inside_album( $post ) ), $this->posts( self::ALBUM ) );
	}

	/** @return int[] */
	private function inside_album( \WP_Post $post ): array {
		$ids  = self::numbers( get_post_meta( $post->ID, 'foogallery_album_galleries', true ) );
		$sort = explode( '_', (string) get_post_meta( $post->ID, 'foogallery_album_sort', true ) );
		$by   = array( 'date' => 'post_date', 'modified' => 'post_modified', 'title' => 'post_title' )[ $sort[0] ] ?? '';
		$ids  = array_values( array_unique( $ids ) );
		return '' === $by ? $ids : array_column( self::sorted( array_map( static fn( $id ) => array( 'id' => $id ), $ids ), static fn( $i ) => get_post_field( $by, $i['id'], 'raw' ), 'desc' === ( $sort[1] ?? '' ) ), 'id' );
	}

	public function album( int $id ): ?array {
		$post = $this->post( $id, self::ALBUM );
		return $post ? array( 'name' => self::title( $post ), 'items' => $this->inside_album( $post ), 'cover' => 0, 'names' => array( $post->post_name ) ) : null;
	}

	public function asks( string $tag, array $atts ): array {
		if ( 'foogallery-album' === $tag ) {
			return array( 'kind' => 'a', 'ids' => array_filter( array( $atts['id'] ?? $atts['album'] ?? '' ) ), 'layout' => '' );
		}
		$layout = self::layout( strtolower( (string) ( is_scalar( $atts['template'] ?? $atts['layout'] ?? '' ) ? ( $atts['template'] ?? $atts['layout'] ?? '' ) : '' ) ) );
		$photos = self::numbers( $atts['attachment_ids'] ?? '' );
		return array(
			'kind'   => $photos ? 'p' : 'g',
			'ids'    => $photos ?: array_filter( array( ! empty( $atts['id'] ) ? $atts['id'] : ( $atts['gallery'] ?? '' ) ), 'is_scalar' ),
			'layout' => $layout,
		);
	}
}
