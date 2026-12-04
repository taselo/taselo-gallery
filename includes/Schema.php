<?php
/**
 * What the galleries of a page hold, told to search engines (schema.org, JSON-LD): only the
 * photos that are in the page, and only what WordPress knows about them.
 *
 * Plugin::load() passes here the tiles it has made; the page prints them once, at its end.
 * To switch it off: add_filter( 'taselo_gallery_schema', '__return_false' );
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Schema {

	/** Photos told for each page, so it stays light. */
	private const MOST = 100;

	/** @var array<string, array{name: string, photos: array<int, array<string, mixed>>}> */
	private static array $galleries = array();

	private static bool $hooked = false;

	/**
	 * Takes note of the photos of a gallery that goes in the page, and gives its tiles back.
	 *
	 * @param array<int, array<string, mixed>> $tiles
	 * @param array<string, mixed>             $opts
	 * @return array<int, array<string, mixed>>
	 */
	public static function seen( array $tiles, array $opts ): array {
		$id = (string) ( $opts['_collection'] ?? '' );
		if ( '' === $id || ! empty( $opts['_panel'] ) || ! self::is_page() ) {
			return $tiles;
		}
		/** Whether a gallery is told to search engines. */
		if ( ! apply_filters( 'taselo_gallery_schema', true, $id ) ) {
			return $tiles;
		}
		self::$galleries[ $id ] ??= array(
			'name'   => '',
			'photos' => array(),
		);
		if ( '' === self::$galleries[ $id ]['name'] ) {
			// The name in the panel is for who works there: only a title that visitors read counts.
			self::$galleries[ $id ]['name'] = Plugin::words( (string) ( $opts['heading'] ?? '' ) );
		}
		foreach ( $tiles as $tile ) {
			if ( isset( $tile['image']['id'], $tile['image']['full'] ) ) {
				self::$galleries[ $id ]['photos'][ (int) $tile['image']['id'] ] ??= $tile['image'];
			}
		}
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'wp_footer', array( self::class, 'show' ), 30 );
		}
		return $tiles;
	}

	/** A page that visitors read: not the admin, an editor, a preview, a feed or a request of the REST API. */
	private static function is_page(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only to know what is being shown.
		$editing = isset( $_GET['elementor-preview'] ) || isset( $_GET['taselo_gallery_preview'] );
		// phpcs:enable
		return ! $editing && ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& did_action( 'wp' ) && ! is_feed() && ! is_embed() && ! is_preview() && ! is_customize_preview()
			&& ! doing_filter( 'get_the_excerpt' );
	}

	public static function show(): void {
		$page  = self::page_url();
		$left  = max( 0, (int) apply_filters( 'taselo_gallery_schema_limit', self::MOST ) );
		$told  = array();
		$graph = array();
		foreach ( self::$galleries as $id => $gallery ) {
			$photos = array();
			foreach ( $gallery['photos'] as $photo => $image ) {
				$name = $page . '#tsl-photo-' . $photo;
				if ( isset( $told[ $photo ] ) ) {
					$photos[] = array( '@id' => $name ); // Already told by another gallery of the page.
				} elseif ( $left > 0 ) {
					--$left;
					$told[ $photo ] = true;
					$photos[]       = array( '@type' => 'ImageObject', '@id' => $name ) + self::photo( $photo, $image );
				}
			}
			if ( $photos ) {
				$graph[] = array_filter(
					array(
						'@type'           => 'ImageGallery',
						'@id'             => $page . '#tsl-gallery-' . $id,
						'url'             => $page,
						'name'            => $gallery['name'],
						'associatedMedia' => $photos,
					)
				);
			}
		}
		if ( ! $graph ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
		);
		if ( is_string( $json ) ) {
			wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json', 'class' => 'taselo-gallery-schema' ) );
		}
	}

	/**
	 * @param array<string, mixed> $image As Plugin::export() gives it, with the caption shown in the page.
	 * @return array<string, mixed>
	 */
	private static function photo( int $id, array $image ): array {
		$caption = trim( (string) ( $image['caption'] ?? '' ) );
		$alt     = Plugin::words( (string) ( $image['alt'] ?? '' ) );
		$meta    = wp_get_attachment_metadata( $id );
		$camera  = is_array( $meta ) && is_array( $meta['image_meta'] ?? null ) ? $meta['image_meta'] : array();
		$known   = static fn( string $key ): string => isset( $camera[ $key ] ) && is_scalar( $camera[ $key ] ) ? Plugin::words( (string) $camera[ $key ] ) : '';
		$one     = array_filter(
			array(
				'contentUrl'      => esc_url_raw( (string) $image['full'] ),
				'thumbnailUrl'    => esc_url_raw( (string) ( $image['src'] ?? '' ) ),
				'width'           => (int) ( $image['width'] ?? 0 ),
				'height'          => (int) ( $image['height'] ?? 0 ),
				'caption'         => $caption,
				'description'     => $alt !== $caption ? $alt : '',
				// Written in the file by the camera or by who worked on it, and read by WordPress.
				'creditText'      => $known( 'credit' ),
				'copyrightNotice' => $known( 'copyright' ),
			)
		);
		/** To add what a site knows about its photos, like "license" or "creator". */
		$more = apply_filters( 'taselo_gallery_schema_image', $one, $id );
		return is_array( $more ) ? $more : $one;
	}

	private static function page_url(): string {
		$url = is_singular() ? (string) wp_get_canonical_url() : '';
		if ( '' === $url ) {
			$url = home_url( user_trailingslashit( '/' . ltrim( (string) ( $GLOBALS['wp']->request ?? '' ), '/' ) ) );
		}
		return esc_url_raw( $url );
	}
}
