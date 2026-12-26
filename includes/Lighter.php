<?php
/**
 * Lighter photos: the smaller files WordPress makes of a photo (its sizes) without what nobody sees in them (the
 * camera's notes, the editor's notes, a preview) and at a usual quality, the same to the eye and often three times
 * lighter. Their colour profile stays. The photo first sent is never touched.
 *
 * For the photos sent from the panel, as they arrive; for those chosen in the media library, when they enter a gallery.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Lighter {

	private const DONE    = '_taselo_light';
	private const QUALITY = 82;
	private const BATCH   = 8;
	private const TYPES   = array( 'image/jpeg', 'image/png', 'image/webp' );

	public static function register(): void {
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'arrived' ), 20, 3 );
		add_filter( 'image_editor_output_format', array( self::class, 'webp_sizes' ), 10, 3 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Whether the panel sent this photo: it asks so in the address of the upload. */
	private static function from_panel(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only a flag; the upload itself is checked by WordPress.
		return isset( $_GET['taselo_light'] ) && current_user_can( 'upload_files' );
	}

	/**
	 * A PNG sent from the panel gets its sizes as WebP: often five times lighter, its transparency kept, shown by
	 * every browser of today. The PNG that was sent stays as it is.
	 */
	public static function webp_sizes( $formats, $filename = '', $mime = '' ) {
		if ( 'image/png' === $mime && self::from_panel() && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			$formats              = (array) $formats;
			$formats['image/png'] = 'image/webp';
		}
		return $formats;
	}

	/** A photo sent from the panel: its sizes made lighter as soon as WordPress has made them. */
	public static function arrived( $meta, $id, $context = 'create' ) {
		// Create: as it arrives; update: the sizes WordPress makes again when it could not make them all at once.
		if ( ! is_array( $meta ) || ! in_array( $context, array( 'create', 'update' ), true ) || ! self::from_panel() ) {
			return $meta;
		}
		return self::lighten( (int) $id, $meta );
	}

	/** Whether a photo has its light sizes (or nothing to make lighter). */
	public static function done( int $id ): bool {
		return ! in_array( get_post_mime_type( $id ), self::TYPES, true ) || (bool) get_post_meta( $id, self::DONE, true );
	}

	/**
	 * Its sizes, and the copy WordPress made of a very large photo (the "-scaled" one), made lighter where that saves
	 * something. Returns the metadata with the new weights.
	 */
	private static function lighten( int $id, array $meta ): array {
		$file = get_attached_file( $id );
		$type = (string) get_post_mime_type( $id );
		if ( ! $file || ! in_array( $type, self::TYPES, true ) ) {
			return $meta;
		}
		$dir = dirname( $file );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
			$mime = (string) ( $size['mime-type'] ?? $type );
			if ( in_array( $mime, self::TYPES, true ) && ! empty( $size['file'] ) ) {
				$path = $dir . '/' . $size['file'];
				if ( self::one( $path, $mime ) ) {
					$meta['sizes'][ $name ]['filesize'] = (int) filesize( $path );
				}
			}
		}
		// The big copy WordPress made, never the photo that was sent (kept as original_image).
		// Its type is read from the file: the copy of a PNG can be a WebP, while the photo is still listed as a PNG.
		if ( ! empty( $meta['original_image'] ) && self::one( $file, (string) wp_get_image_mime( $file ) ) ) {
			$meta['filesize'] = (int) filesize( $file );
		}
		update_post_meta( $id, self::DONE, 1 );
		return $meta;
	}

	/**
	 * One file again, without its hidden parts, kept only if it is lighter. A JPEG or a WebP at the usual quality;
	 * a PNG packed as tightly as it goes, every pixel as it was (its transparency too).
	 */
	private static function one( string $path, string $mime ): bool {
		if ( ! is_file( $path ) || ! wp_is_writable( $path ) ) {
			return false;
		}
		$was    = (int) filesize( $path );
		$tmp    = $path . '.taselo-light';
		$ok     = false;
		$format = array( 'image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/webp' => 'webp' )[ $mime ] ?? '';
		if ( '' === $format ) {
			return false;
		}
		if ( class_exists( 'Imagick' ) && in_array( strtoupper( $format ), \Imagick::queryFormats( strtoupper( $format ) ), true ) ) {
			try {
				$im  = new \Imagick( $path );
				$icc = $im->getImageProfiles( 'icc', true )['icc'] ?? null;
				$im->stripImage();
				if ( $icc ) {
					$im->setImageProfile( 'icc', $icc ); // attached as it was: profileImage() converts, and without LCMS leaves it out
				}
				if ( 'png' === $format ) {
					$im->setOption( 'png:compression-level', '9' );
					$im->setOption( 'png:compression-filter', '5' );
					$im->setOption( 'png:exclude-chunk', 'date,time' );
				} else {
					$im->setImageCompressionQuality( self::QUALITY );
				}
				if ( 'jpeg' === $format ) {
					$im->setInterlaceScheme( \Imagick::INTERLACE_PLANE ); // it appears whole at once, then sharpens
				}
				$ok = $im->writeImage( $format . ':' . $tmp );
				$im->clear();
			} catch ( \Throwable $e ) {
				$ok = false;
			}
		} elseif ( function_exists( 'imagecreatefrom' . $format ) && ! self::has_profile( $path, $format ) ) {
			// GD keeps no colour profile: only for pictures that have none (their colours are those of the screen).
			$im = ( 'imagecreatefrom' . $format )( $path );
			if ( $im ) {
				if ( 'jpeg' === $format ) {
					imageinterlace( $im, true );
					$ok = imagejpeg( $im, $tmp, self::QUALITY );
				} elseif ( 'png' === $format ) {
					imagealphablending( $im, false );
					imagesavealpha( $im, true );
					$ok = imagepng( $im, $tmp, 9 );
				} elseif ( function_exists( 'imagewebp' ) ) {
					imagealphablending( $im, false );
					imagesavealpha( $im, true );
					$ok = imagewebp( $im, $tmp, self::QUALITY );
				}
			}
		}
		if ( ! $ok || ! is_file( $tmp ) || filesize( $tmp ) >= $was * 0.95 ) {
			wp_delete_file( $tmp );
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- the new file in place of the old, in one step.
		return rename( $tmp, $path );
	}

	/** Whether a picture carries a colour profile (for GD, which would lose it). */
	private static function has_profile( string $path, string $format ): bool {
		if ( 'jpeg' === $format ) {
			$info = array();
			getimagesize( $path, $info );
			return ! empty( $info['APP2'] );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the first bytes of a local file.
		$head = (string) file_get_contents( $path, false, null, 0, 65536 );
		return str_contains( $head, 'png' === $format ? 'iCCP' : 'ICCP' );
	}

	public static function routes(): void {
		register_rest_route(
			'taselo/v1',
			'/gallery/lighten',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'some' ),
				'permission_callback' => static fn() => current_user_can( 'upload_files' ),
			)
		);
	}

	/** Some photos already on the site made lighter, a few at a time (the panel sends the rest after). */
	public static function some( \WP_REST_Request $request ): \WP_REST_Response {
		$done  = array();
		$saved = 0;
		foreach ( array_slice( array_map( 'absint', (array) $request->get_param( 'ids' ) ), 0, self::BATCH ) as $id ) {
			if ( ! $id || self::done( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				$done[] = $id;
				continue;
			}
			$meta = wp_get_attachment_metadata( $id );
			if ( ! is_array( $meta ) ) {
				$done[] = $id;
				continue;
			}
			$before = self::weight( $id, $meta );
			$meta   = self::lighten( $id, $meta );
			wp_update_attachment_metadata( $id, $meta );
			$saved += max( 0, $before - self::weight( $id, $meta ) );
			$done[] = $id;
		}
		return new \WP_REST_Response( array( 'done' => $done, 'saved' => $saved ) );
	}

	/** What its sizes weigh, from the files. */
	private static function weight( int $id, array $meta ): int {
		$file = get_attached_file( $id );
		$dir  = $file ? dirname( $file ) : '';
		$n    = 0;
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			$path = $dir . '/' . ( $size['file'] ?? '' );
			$n   += is_file( $path ) ? (int) filesize( $path ) : 0;
		}
		return $n + ( ! empty( $meta['original_image'] ) && $file && is_file( $file ) ? (int) filesize( $file ) : 0 );
	}
}
