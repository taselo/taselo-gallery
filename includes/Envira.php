<?php
/**
 * Galleries of Envira Gallery. It keeps a title, a caption, a description and a link of its own for each photo.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Envira extends Library_Source {

	protected const TYPE = 'envira';

	public function key(): string {
		return 'envira';
	}

	public function name(): string {
		return 'Envira Gallery';
	}

	public function file(): string {
		return '~/envira-gallery(-lite)?\.php$~';
	}

	public function is_on(): bool {
		return class_exists( '\Envira_Gallery_Lite', false ) || class_exists( '\Envira_Gallery', false );
	}

	public function tags(): array {
		return array( 'envira-gallery' ); // Its block leaves this shortcode in the page.
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose what to bring here. The photos stay in your media library, where they are: nothing is copied. Their order, links, layout and columns come too. Captions and descriptions written in Envira fill the empty ones of the media library. Nothing changes in Envira.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: themes, the description of the gallery, and what only the paid Envira has: videos, albums, tags, passwords and galleries that fill themselves. Captions come as plain text.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and blocks', 'taselo-gallery' ),
		);
	}

	/** @return array<string, mixed> */
	private static function data( \WP_Post $post ): array {
		$data = get_post_meta( $post->ID, '_eg_gallery_data', true );
		return is_array( $data ) ? $data : array();
	}

	protected function shown( \WP_Post $post ): bool {
		return 'inactive' !== ( self::data( $post )['status'] ?? '' );
	}

	protected function names( \WP_Post $post ): array {
		$slug = self::data( $post )['config']['slug'] ?? '';
		return array( $post->post_name, is_string( $slug ) ? $slug : '' );
	}

	protected function read( \WP_Post $post ): array {
		$data   = self::data( $post );
		$config = is_array( $data['config'] ?? null ) ? $data['config'] : array();
		$set    = static fn( string $key, $else = '' ) => is_scalar( $config[ $key ] ?? null ) ? $config[ $key ] : $else;
		if ( ! in_array( (string) $set( 'type', 'default' ), array( 'default', '' ), true ) ) {
			return array( 'items' => array(), 'other' => __( 'Its photos come from somewhere else: it cannot be imported.', 'taselo-gallery' ) );
		}
		$click  = (bool) $set( 'lightbox_enabled', 1 );
		$links  = $click || (bool) $set( 'gallery_link_enabled', 0 );
		$items  = array();
		$hidden = 0;
		$video  = 0;
		foreach ( (array) ( $data['gallery'] ?? array() ) as $id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			// Hidden in Envira ("draft"): it comes in hidden, in the gallery but not on the site.
			$off     = 'pending' === ( $row['status'] ?? '' );
			$hidden += $off ? 1 : 0;
			$text    = static fn( string $key ) => is_string( $row[ $key ] ?? null ) ? $row[ $key ] : '';
			$link    = trim( $text( 'link' ) );
			// The address of the photo itself is not a link; that of a video becomes one.
			$photo   = (bool) preg_match( '~\.(jpe?g|png|gif|webp|avif|bmp|svg)([?#]|$)~i', $link );
			$clip    = (bool) preg_match( '~youtu\.?be|vimeo\.com|dailymotion\.com|dai\.ly|tiktok\.com|\.(mp4|webm|ogv|m4v|mov)([?#]|$)~i', $link );
			$video  += $clip ? 1 : 0;
			$items[] = array(
				'kind'    => 'photo',
				'id'      => is_numeric( $id ) ? absint( $id ) : 0,
				'name'    => (string) preg_replace( '~[?#].*~', '', $text( 'src' ) ),
				'title'   => $text( 'title' ),
				'caption' => $text( 'caption' ),
				'alt'     => $text( 'alt' ),
				'link'    => $links && ! $photo ? $link : '',
				'new'     => ! empty( $row['link_new_window'] ),
				'src'     => $text( 'src' ),
				'hidden'  => $off,
			);
		}
		$sort  = (string) $set( 'random', '0' );
		$down  = 'ASC' !== strtoupper( (string) $set( 'sorting_direction', 'ASC' ) );
		$items = in_array( $sort, array( 'src', 'title', 'caption', 'alt', 'link' ), true ) ? self::sorted( $items, static fn( $i ) => wp_strip_all_tags( $i[ $sort ] ), $down ) : $items;
		$auto  = (int) $set( 'columns', 0 ) < 1;
		return array(
			'items'  => $items,
			'hidden' => $hidden,
			/* translators: %d: number of videos. */
			'left'   => $video ? array( sprintf( __( 'videos: %d (each photo links to its video)', 'taselo-gallery' ), $video ) ) : array(),
			'first'  => self::options(
				array(
					'layout'     => $auto ? 'justified' : ( (int) $set( 'crop', 0 ) ? 'grid' : 'masonry' ),
					'columns'    => $auto ? null : (int) $set( 'columns' ),
					'row_height' => $auto ? $set( 'justified_row_height', null ) : null,
					'gap'        => $auto ? $set( 'justified_margins', null ) : $set( 'gutter', null ),
					'ratio'      => ! $auto && (int) $set( 'crop', 0 ) ? self::ratio( $set( 'crop_width', 0 ), $set( 'crop_height', 0 ) ) : null,
					'lightbox'   => $click ? null : false,
					'order'      => '1' === $sort ? 'random' : ( 'date' === $sort ? ( $down ? 'newest' : 'oldest' ) : null ),
				)
			),
		);
	}

	public function asks( string $tag, array $atts ): array {
		$id = $atts['id'] ?? $atts['slug'] ?? ( $atts ? '' : (string) get_the_ID() );
		if ( is_numeric( $id ) && ! isset( $this->map( 'g' )[ (int) $id ] ) ) {
			$id = absint( get_post_meta( (int) $id, '_eg_gallery_id', true ) ) ?: $id; // The first versions kept the gallery in the page.
		}
		return array( 'kind' => 'g', 'ids' => array_filter( array( $id ) ), 'layout' => '' );
	}
}
