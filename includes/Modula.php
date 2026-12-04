<?php
/**
 * Galleries of Modula. It keeps a title, a caption, a description and a link of its own for each photo. Since its
 * version 3 the photos are written twice: as before, and in a second list that has the texts between the photos too.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Modula extends Library_Source {

	protected const TYPE    = 'modula-gallery';
	protected const LAYOUTS = array(
		'uniform'   => 'grid',
		'fit-grid'  => 'grid',
		'custom'    => 'showcase',
		'creative'  => 'showcase',
		'showcase'  => 'showcase',
		'bento'     => 'showcase',
		'template'  => 'showcase',
		'freeform'  => 'showcase',
		'bnb'       => 'wide',
		'polaroid'  => 'grid',
		'slider'    => 'carousel',
		'story'     => 'grid',
		'justified' => 'justified',
		'masonry'   => 'masonry',
		'video'     => 'grid',
		'grid'      => 'masonry', // Called "Masonry" there.
	);

	public function key(): string {
		return 'modula';
	}

	public function name(): string {
		return 'Modula';
	}

	public function file(): string {
		return '~/Modula\.php$~i';
	}

	public function is_on(): bool {
		return defined( 'MODULA_LITE_VERSION' );
	}

	public function tags(): array {
		return array( 'modula', 'Modula' );
	}

	public function blocks(): array {
		return array( 'modula/gallery' );
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose what to bring here. The photos stay in your media library, where they are: nothing is copied. Their order, links, layout, columns and the texts between them come too. Captions and descriptions written in Modula fill the empty ones of the media library. Nothing changes in Modula.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: hover effects, borders, the size of each tile, shortcodes inside a gallery, your CSS, and what only the paid Modula has: videos, albums, filters, passwords and watermarks. Captions come as plain text. In pages made with Elementor, replace the Modula widget with ours by hand.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and blocks', 'taselo-gallery' ),
		);
	}

	protected function names( \WP_Post $post ): array {
		return array( (string) get_post_meta( $post->ID, 'modula-id', true ) ); // Its number before the galleries were moved.
	}

	/**
	 * The second list: with the texts. Written in one piece, or in several.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function second( int $id ): array {
		$open  = static function ( mixed $value ): array {
			$value = is_string( $value ) ? json_decode( $value, true ) : $value;
			$value = is_array( $value ) ? ( is_array( $value['items'] ?? null ) ? $value['items'] : $value ) : array();
			return array_values( array_filter( $value, 'is_array' ) );
		};
		$index = get_post_meta( $id, 'modula_images_v2_manifest', true );
		$index = is_string( $index ) ? json_decode( $index, true ) : null;
		$out   = array();
		if ( is_array( $index ) && is_array( $index['keys'] ?? null ) ) {
			foreach ( array_filter( $index['keys'], 'is_string' ) as $key ) {
				$out = str_starts_with( $key, 'modula_images_v2_p' ) ? array_merge( $out, $open( get_post_meta( $id, $key, true ) ) ) : $out;
			}
		} else {
			$out = $open( get_post_meta( $id, 'modula_images_v2', true ) );
		}
		// The texts may be in a list of their own.
		return array_filter( $out, static fn( $row ) => '' !== self::kind( $row ) ) ? $out : array_merge( $out, $open( get_post_meta( $id, 'modula_images_v2_embedded', true ) ) );
	}

	private static function is_video( array $row ): bool {
		return 1 === (int) ( is_scalar( $row['video_template'] ?? 0 ) ? $row['video_template'] ?? 0 : 0 ) || ( is_string( $row['id'] ?? null ) && str_starts_with( $row['id'], 'video_template_' ) );
	}

	/** What a row of the second list is, when it is not a photo. */
	private static function kind( array $row ): string {
		$kind = is_string( $row['itemKind'] ?? null ) ? $row['itemKind'] : '';
		return match ( true ) {
			'shortcode' === $kind, ! empty( $row['shortcodeRaw'] ) => 'shortcode',
			in_array( $kind, array( 'content_block', 'content-block' ), true ), ! empty( $row['embeddedId'] ) => 'text',
			default => '',
		};
	}

	protected function read( \WP_Post $post ): array {
		if ( '' !== (string) get_post_meta( $post->ID, '_modula_bind_target_type', true ) ) {
			return array( 'items' => array(), 'other' => __( 'Its photos come from somewhere else: it cannot be imported.', 'taselo-gallery' ) );
		}
		$settings = get_post_meta( $post->ID, 'modula-settings', true );
		$settings = is_array( $settings ) ? $settings : array();
		$set      = static fn( string $key, $else = '' ) => is_scalar( $settings[ $key ] ?? null ) ? $settings[ $key ] : $else;
		$click    = trim( (string) $set( 'lightbox', 'fancybox' ) );
		$linked   = in_array( $click, array( '', 'no-link', 'external-url', 'attachment-page', 'fancybox', 'lightbox-prefer-url' ), true );
		$rows     = get_post_meta( $post->ID, 'modula-images', true );
		$rows     = array_values( array_filter( is_array( $rows ) ? $rows : array(), 'is_array' ) );
		$second   = self::second( $post->ID );
		$rows     = $rows ?: array_values( array_filter( $second, static fn( $row ) => '' === self::kind( $row ) ) );
		$items    = array();
		$video    = 0;
		$codes    = 0;
		$tagged   = false;
		foreach ( $rows as $row ) {
			if ( self::is_video( $row ) ) {
				++$video;
				continue;
			}
			$text    = static fn( string $key ) => is_scalar( $row[ $key ] ?? null ) ? (string) $row[ $key ] : '';
			$id      = absint( $text( 'id' ) );
			$point   = is_numeric( $row['focal_x'] ?? null ) && is_numeric( $row['focal_y'] ?? null ) ? array( (int) round( 100 * $row['focal_x'] ), (int) round( 100 * $row['focal_y'] ) ) : null;
			$link    = $linked ? trim( $text( 'link' ) ) : '';
			$tagged  = $tagged || ! empty( $row['filters'] );
			$items[] = array(
				'kind'    => 'photo',
				'id'      => $id,
				'title'   => $text( 'title' ),
				'caption' => $text( 'description' ),
				'alt'     => $text( 'alt' ),
				'focus'   => $point,
				'link'    => '' === $link && 'attachment-page' === $click && $id ? (string) get_attachment_link( $id ) : $link,
				'new'     => 1 === (int) $text( 'target' ),
			);
		}
		// Each text goes after the photo it follows in the second list or, without photos there, after the one it names.
		$last  = 0;
		$alone = ! array_filter( $second, static fn( $row ) => '' === self::kind( $row ) );
		$texts = array();
		foreach ( $second as $i => $row ) {
			$kind = self::kind( $row );
			if ( '' === $kind ) {
				$last = absint( is_scalar( $row['id'] ?? 0 ) ? $row['id'] ?? 0 : 0 ) ?: $last;
			} elseif ( 'shortcode' === $kind ) {
				++$codes;
			} else {
				$text = array(
					'id'    => 'mod' . substr( md5( (string) wp_json_encode( $row['embeddedId'] ?? $i ) ), 0, 8 ),
					'title' => self::plain( $row['title'] ?? '' ),
					'text'  => self::plain( $row['blockBodyHtml'] ?? '' ) ?: self::plain( $row['description'] ?? '' ),
					'bg'    => is_string( $row['blockBackgroundColor'] ?? null ) ? $row['blockBackgroundColor'] : '',
					'ink'   => is_string( $row['blockTextColor'] ?? null ) ? $row['blockTextColor'] : '',
				);
				if ( '' !== $text['title'] . $text['text'] ) {
					$texts[ $alone ? absint( is_scalar( $row['afterAttachmentId'] ?? 0 ) ? $row['afterAttachmentId'] ?? 0 : 0 ) : $last ][] = array( 'kind' => 'text', 'text' => $text );
				}
			}
		}
		$mixed = $texts[0] ?? array();
		unset( $texts[0] );
		foreach ( $items as $item ) {
			$mixed = array_merge( $mixed, array( $item ), $texts[ $item['id'] ] ?? array() );
			unset( $texts[ $item['id'] ] );
		}
		$type  = (string) $set( 'type', 'creative-gallery' );
		$kind  = (string) $set( 'grid_type', '3' );
		$rowed = 'justified-grid' === $type || ( 'grid' === $type && 'automatic' === $kind );
		$left  = array();
		if ( $video ) {
			/* translators: %d: number of videos. */
			$left[] = sprintf( __( 'videos: %d', 'taselo-gallery' ), $video );
		}
		if ( $codes ) {
			/* translators: %d: number of shortcodes inside a gallery. */
			$left[] = sprintf( __( 'shortcodes inside the gallery: %d', 'taselo-gallery' ), $codes );
		}
		if ( $tagged ) {
			$left[] = __( 'filters', 'taselo-gallery' );
		}
		if ( '' !== trim( (string) $set( 'style' ) ) ) {
			$left[] = __( 'its own CSS', 'taselo-gallery' );
		}
		$words = ! (int) $set( 'hide_description', 0 ) || ! (int) $set( 'hide_title', 1 );
		return array(
			'items' => array_merge( $mixed, ...array_values( $texts ) ),
			'left'  => $left,
			'first' => self::options(
				array(
					'layout'         => $rowed ? 'justified' : ( self::layout( $type ) ?: 'masonry' ),
					'columns'        => in_array( $type, array( 'grid', 'uniform-grid', 'fit-grid', 'parallax-masonry' ), true ) && is_numeric( $kind ) ? (int) $kind : null,
					'columns_tablet' => ! $rowed && (int) $set( 'enable_responsive', 0 ) ? $set( 'tablet_columns', null ) : null,
					'columns_mobile' => ! $rowed && (int) $set( 'enable_responsive', 0 ) ? $set( 'mobile_columns', null ) : null,
					'row_height'     => $rowed ? $set( 'grid_row_height', null ) : null,
					'gap'            => $set( 'gutter', null ),
					'ratio'          => 'fit-grid' === $type ? 'original' : null,
					'captions'       => $words ? 'overlay' : null,
					'lightbox'       => in_array( $click, array( '', 'no-link' ), true ) ? false : null,
					'order'          => (int) $set( 'shuffle', 0 ) ? 'random' : null,
				)
			),
		);
	}

	public function asks( string $tag, array $atts ): array {
		$other = 'modula/gallery' === $tag && ! in_array( $atts['gallerytype'] ?? 'gallery', array( 'gallery', 'none', '' ), true );
		return array( 'kind' => 'g', 'ids' => $other ? array() : array_filter( array( $atts['id'] ?? 0 ), 'is_scalar' ), 'layout' => '' );
	}
}
