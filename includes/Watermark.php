<?php
/**
 * Watermark: one mark for the whole site (a text or a logo), on the photos of the galleries that have it on.
 *
 * The files in the media library are never touched. The site shows copies with the mark, kept in a folder of their
 * own (uploads/taselo-gallery-watermark/<sign>/, with the same paths as the media library): in the gallery, in the
 * lightbox, in the download, in the sitemaps and in the data for search engines. The panel draws the mark in the
 * browser as a PNG, so the server only lays one picture on another, with GD or Imagick.
 *
 * Copies are made when a gallery is published (the panel asks for them, a few at a time, and WordPress's cron makes
 * what is left), and a missing one is made when a page needs it. Another mark makes them again; a photo that leaves
 * every marked gallery loses its copies.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Watermark {

	private const MARK   = 'taselo_gallery_watermark';
	private const IDS    = 'taselo_gallery_watermark_ids';
	private const FOLDER = 'taselo-gallery-watermark';
	private const RUN    = 'taselo_gallery_watermark_run';
	private const TYPES  = array( 'image/jpeg', 'image/png', 'image/webp' );
	public const PLACES  = array( 'tl', 'tc', 'tr', 'ml', 'mc', 'mr', 'bl', 'bc', 'br', 'all' );

	/** @var array<string, bool> Copies seen in this request. */
	private static array $seen = array();
	private static float $until = 0;

	public static function register( Plugin $plugin ): void {
		$store = $plugin->prefix() . '_data';
		add_action( 'update_option_' . $store, static fn() => self::reindex( $plugin ), 10, 0 );
		add_action( 'add_option_' . $store, static fn() => self::reindex( $plugin ), 10, 0 );
		add_action( self::RUN, array( self::class, 'run' ) );
		add_action( 'delete_attachment', array( self::class, 'forget' ) );
		add_action( 'taselo_gallery_cleaned', array( self::class, 'clean_all' ) );
		add_action(
			'rest_api_init',
			static function () use ( $plugin ): void {
				register_rest_route(
					'taselo/v1',
					'/gallery/watermark',
					array(
						'methods'             => 'POST',
						'callback'            => static fn( \WP_REST_Request $r ) => self::some( $plugin, $r ),
						'permission_callback' => static fn() => current_user_can( $plugin->capability() ),
					)
				);
			}
		);
		if ( ! is_admin() ) {
			add_filter( 'wp_get_attachment_image_src', array( self::class, 'src' ), 20, 2 );
			add_filter( 'wp_calculate_image_srcset', array( self::class, 'srcset' ), 20, 5 );
			add_filter( 'wp_get_attachment_url', array( self::class, 'url' ), 20, 2 );
			add_filter( 'wp_get_original_image_url', array( self::class, 'original' ), 20, 2 );
		}
	}

	/* The mark ----------------------------------------------------------------------------------------- */

	/** The mark of the site, as saved: on, what it is, where and how big. The PNG is drawn by the panel. */
	public static function settings(): array {
		$saved = get_option( self::MARK, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'on'      => ! empty( $saved['on'] ) && '' !== (string) ( $saved['sign'] ?? '' ),
			'kind'    => 'image' === ( $saved['kind'] ?? '' ) ? 'image' : 'text',
			'text'    => (string) ( $saved['text'] ?? '© ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ),
			'image'   => absint( $saved['image'] ?? 0 ),
			'color'   => sanitize_hex_color( (string) ( $saved['color'] ?? '' ) ) ?: '#ffffff',
			'place'   => in_array( $saved['place'] ?? '', self::PLACES, true ) ? (string) $saved['place'] : 'br',
			'size'    => min( 60, max( 5, absint( $saved['size'] ?? 40 ) ) ),
			'opacity' => min( 100, max( 10, absint( $saved['opacity'] ?? 85 ) ) ),
			'sign'    => (string) ( $saved['sign'] ?? '' ),
		);
	}

	/** The settings sent by the panel: the choices, and the mark drawn as a PNG when it changed. */
	public static function save( array $in ): void {
		$before = self::settings();
		$next   = array(
			'on'      => ! empty( $in['on'] ),
			'kind'    => 'image' === ( $in['kind'] ?? '' ) ? 'image' : 'text',
			'text'    => mb_substr( sanitize_text_field( (string) ( $in['text'] ?? '' ) ), 0, 80 ),
			'image'   => absint( $in['image'] ?? 0 ),
			'color'   => sanitize_hex_color( (string) ( $in['color'] ?? '' ) ) ?: '#ffffff',
			'place'   => in_array( $in['place'] ?? '', self::PLACES, true ) ? (string) $in['place'] : 'br',
			'size'    => min( 60, max( 5, absint( $in['size'] ?? 40 ) ) ),
			'opacity' => min( 100, max( 10, absint( $in['opacity'] ?? 85 ) ) ),
			'sign'    => $before['sign'],
		);
		$png = self::png( (string) ( $in['png'] ?? '' ) );
		if ( null !== $png ) {
			$sign = substr( md5( $png . '|' . $next['place'] . '|' . $next['size'] ), 0, 12 );
			if ( $sign !== $before['sign'] ) {
				$dir = self::base( 'basedir' );
				if ( wp_mkdir_p( $dir ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a picture checked above, in our own folder.
					file_put_contents( $dir . '/mark-' . $sign . '.png', $png );
					self::drop_folder( $before['sign'] );
					$next['sign'] = $sign;
				}
			}
		}
		update_option( self::MARK, $next, true );
		if ( ! $next['on'] ) {
			self::drop_folder( $next['sign'] );
		} elseif ( $next['sign'] !== $before['sign'] || ! $before['on'] ) {
			self::later();
		}
	}

	/** A PNG from the panel, as data: checked to be a picture of a sensible size, or null. */
	private static function png( string $data ): ?string {
		if ( ! str_starts_with( $data, 'data:image/png;base64,' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the picture drawn by the panel.
		$png  = base64_decode( substr( $data, 22 ), true );
		$info = false !== $png && strlen( $png ) < 4 * MB_IN_BYTES ? getimagesizefromstring( $png ) : false;
		return $info && IMAGETYPE_PNG === $info[2] && $info[0] <= 4000 && $info[1] <= 4000 ? $png : null;
	}

	/* Which photos ------------------------------------------------------------------------------------- */

	/** The photos of the published galleries that have the watermark on. */
	public static function reindex( Plugin $plugin ): void {
		$ids   = array();
		$store = $plugin->store();
		foreach ( array_keys( $store->collections() ) as $id ) {
			$data = $store->data( (string) $id );
			if ( ! empty( $data['watermark'] ) && 'album' !== ( $data['kind'] ?? '' ) ) {
				foreach ( Items::photos( $data ) as $photo ) {
					$ids[ $photo ] = 1;
				}
			}
		}
		unset( $ids[0] );
		$before = get_option( self::IDS, array() );
		$before = is_array( $before ) ? $before : array();
		if ( $ids === $before ) {
			return;
		}
		update_option( self::IDS, $ids, true );
		foreach ( array_diff_key( $before, $ids ) as $gone => $one ) {
			self::forget( (int) $gone );
		}
		if ( array_diff_key( $ids, $before ) ) {
			self::later();
		}
	}

	private static function marked( int $id ): bool {
		static $ids = null;
		if ( null === $ids ) {
			$all = get_option( self::IDS, array() );
			$ids = is_array( $all ) && self::settings()['on'] ? $all : array();
		}
		return isset( $ids[ $id ] );
	}

	/* Where the copies are ----------------------------------------------------------------------------- */

	private static function base( string $which ): string {
		$up = wp_upload_dir( null, false );
		return untrailingslashit( (string) $up[ $which ] ) . '/' . self::FOLDER;
	}

	/** @return array{0: string, 1: string[]} The folder of a photo in the media library (as 2026/12/), and its files. */
	private static function files( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );
		if ( ! is_array( $meta ) || empty( $meta['file'] ) || ! in_array( get_post_mime_type( $id ), self::TYPES, true ) ) {
			return array( '', array() );
		}
		$dir   = dirname( (string) $meta['file'] );
		$dir   = '.' === $dir ? '' : trailingslashit( $dir );
		$files = array( wp_basename( (string) $meta['file'] ) );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$files[] = wp_basename( (string) $size['file'] );
			}
		}
		return array( $dir, array_values( array_unique( $files ) ) );
	}

	private static function copy_path( string $sign, string $rel ): string {
		return self::base( 'basedir' ) . '/' . $sign . '/' . $rel;
	}

	/** Whether every copy of a photo is there. */
	private static function complete( int $id, string $sign ): bool {
		[ $dir, $files ] = self::files( $id );
		foreach ( $files as $file ) {
			if ( ! file_exists( self::copy_path( $sign, $dir . $file ) ) ) {
				return false;
			}
		}
		return true;
	}

	/* Making the copies -------------------------------------------------------------------------------- */

	/** The copies of one photo that are missing. False when the server could not make them. */
	private static function make( int $id ): bool {
		$mark = self::settings();
		$png  = self::base( 'basedir' ) . '/mark-' . $mark['sign'] . '.png';
		if ( ! $mark['on'] || ! file_exists( $png ) ) {
			return false;
		}
		[ $dir, $files ] = self::files( $id );
		$from            = trailingslashit( (string) wp_upload_dir( null, false )['basedir'] ) . $dir;
		$ok              = (bool) $files;
		foreach ( $files as $file ) {
			$to = self::copy_path( $mark['sign'], $dir . $file );
			if ( file_exists( $to ) || ! file_exists( $from . $file ) ) {
				continue;
			}
			if ( ! wp_mkdir_p( dirname( $to ) ) || ! self::stamp( $from . $file, $to, $png, $mark['place'], $mark['size'] ) ) {
				$ok = false;
			}
		}
		return $ok;
	}

	/** One picture with the mark on it, written as a new file. */
	private static function stamp( string $src, string $dst, string $png, string $place, int $size ): bool {
		$info = getimagesize( $src );
		if ( ! $info ) {
			return false;
		}
		[ $w, $h ] = $info;
		$mark      = getimagesize( $png );
		if ( ! $mark ) {
			return false;
		}
		$mw    = max( 16, (int) round( $w * $size / 100 ) );
		$mh    = max( 4, (int) round( $mw * $mark[1] / max( 1, $mark[0] ) ) );
		$spots = self::spots( $w, $h, $mw, $mh, $place );
		if ( extension_loaded( 'imagick' ) && class_exists( '\Imagick' ) ) {
			try {
				$img = new \Imagick( $src );
				$top = new \Imagick( $png );
				$top->resizeImage( $mw, $mh, \Imagick::FILTER_LANCZOS, 1 );
				foreach ( $spots as [ $x, $y ] ) {
					$img->compositeImage( $top, \Imagick::COMPOSITE_OVER, $x, $y );
				}
				$img->setImageCompressionQuality( 86 );
				return $img->writeImage( $dst );
			} catch ( \Exception $e ) {
				// GD below.
			}
		}
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return false;
		}
		$open = array(
			IMAGETYPE_JPEG => 'imagecreatefromjpeg',
			IMAGETYPE_PNG  => 'imagecreatefrompng',
			IMAGETYPE_WEBP => 'imagecreatefromwebp',
		)[ $info[2] ] ?? '';
		if ( '' === $open || ! function_exists( $open ) ) {
			return false;
		}
		$img = @$open( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken file gives false.
		$raw = @imagecreatefrompng( $png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $img || ! $raw ) {
			return false;
		}
		$top = imagecreatetruecolor( $mw, $mh );
		imagealphablending( $top, false );
		imagesavealpha( $top, true );
		imagefill( $top, 0, 0, imagecolorallocatealpha( $top, 0, 0, 0, 127 ) );
		imagecopyresampled( $top, $raw, 0, 0, 0, 0, $mw, $mh, $mark[0], $mark[1] );
		imagealphablending( $img, true );
		imagesavealpha( $img, true );
		foreach ( $spots as [ $x, $y ] ) {
			imagecopy( $img, $top, $x, $y, 0, 0, $mw, $mh );
		}
		$done = match ( $info[2] ) {
			IMAGETYPE_PNG  => imagepng( $img, $dst, 6 ),
			IMAGETYPE_WEBP => imagewebp( $img, $dst, 86 ),
			default        => imagejpeg( $img, $dst, 86 ),
		};
		return (bool) $done;
	}

	/** @return array<int, array{0: int, 1: int}> Where the mark goes: one place, or all over the photo. */
	private static function spots( int $w, int $h, int $mw, int $mh, string $place ): array {
		if ( 'all' === $place ) {
			$out  = array();
			$step = array( (int) round( $mw * 1.5 ), (int) round( $mh * 2.6 ) + 8 );
			for ( $row = 0, $y = (int) round( $step[1] / 3 ); $y < $h; $y += $step[1], $row++ ) {
				for ( $x = $row % 2 ? (int) round( -$step[0] / 2 ) : 0; $x < $w; $x += $step[0] ) {
					$out[] = array( $x, $y );
				}
			}
			return $out;
		}
		$gap = (int) round( min( $w, $h ) * 0.03 );
		$x   = match ( $place[1] ) {
			'l'     => $gap,
			'c'     => (int) round( ( $w - $mw ) / 2 ),
			default => $w - $mw - $gap,
		};
		$y   = match ( $place[0] ) {
			't'     => $gap,
			'm'     => (int) round( ( $h - $mh ) / 2 ),
			default => $h - $mh - $gap,
		};
		return array( array( max( 0, $x ), max( 0, $y ) ) );
	}

	/** WordPress's cron makes what is left, a little at a time. */
	private static function later(): void {
		if ( ! wp_next_scheduled( self::RUN ) ) {
			wp_schedule_single_event( time() + 5, self::RUN );
		}
	}

	public static function run(): void {
		$mark = self::settings();
		if ( ! $mark['on'] ) {
			return;
		}
		$end = microtime( true ) + 20;
		$ids = array_keys( (array) get_option( self::IDS, array() ) );
		foreach ( $ids as $i => $id ) {
			if ( microtime( true ) > $end ) {
				self::later();
				return;
			}
			if ( ! self::complete( (int) $id, $mark['sign'] ) ) {
				self::make( (int) $id );
			}
		}
	}

	/** For the panel, after Publish (one gallery) or a new mark (all): the copies, a few seconds at a time. */
	private static function some( Plugin $plugin, \WP_REST_Request $request ): \WP_REST_Response {
		$mark = self::settings();
		$one = sanitize_key( (string) $request->get_param( 'collection' ) );
		if ( '' === $one ) { // After a new mark: every marked photo of the site, for who sets the mark.
			$ids = $mark['on'] && current_user_can( 'manage_options' ) ? array_map( 'intval', array_keys( (array) get_option( self::IDS, array() ) ) ) : array();
		} else {
			$data = $plugin->store()->data( $one );
			$ids  = ! empty( $data['watermark'] ) && $mark['on'] ? array_values( array_filter( Items::photos( $data ) ) ) : array();
		}
		$end  = microtime( true ) + 8;
		$done = 0;
		$bad  = 0;
		foreach ( $ids as $id ) {
			if ( self::complete( $id, $mark['sign'] ) || ! current_user_can( 'edit_post', $id ) ) {
				++$done; // One this user may not edit: the page and WordPress's cron make it.
			} elseif ( microtime( true ) < $end ) {
				self::make( $id ) && self::complete( $id, $mark['sign'] ) ? ++$done : ++$bad;
			}
		}
		return new \WP_REST_Response( array( 'done' => $done + $bad, 'failed' => $bad, 'total' => count( $ids ) ) );
	}

	/* Showing the copies ------------------------------------------------------------------------------- */

	/** The address of the copy of one file of a photo, made now if it is missing and there is time. */
	private static function swap( int $id, string $url ): string {
		if ( ! $id || '' === $url || ! self::marked( $id ) || self::media_api() ) {
			return $url;
		}
		$sign = self::settings()['sign'];
		$base = trailingslashit( (string) wp_upload_dir( null, false )['baseurl'] );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$from = (string) wp_parse_url( $base, PHP_URL_PATH );
		if ( '' === $from || ! str_starts_with( $path, $from ) ) {
			return $url;
		}
		$rel = substr( $path, strlen( $from ) );
		$key = $sign . '/' . $rel;
		if ( ! isset( self::$seen[ $key ] ) ) {
			$there = file_exists( self::copy_path( $sign, $rel ) );
			// A page makes what is missing for up to 3 seconds; WordPress's cron makes the rest.
			self::$until = self::$until ?: microtime( true ) + 3;
			if ( ! $there && microtime( true ) < self::$until ) {
				$there = self::make( $id ) && file_exists( self::copy_path( $sign, $rel ) );
			}
			if ( ! $there ) {
				self::later();
			}
			self::$seen[ $key ] = $there;
		}
		return self::$seen[ $key ] ? self::base( 'baseurl' ) . '/' . $sign . '/' . $rel : $url;
	}

	/**
	 * Over the REST API only the next photos of a page (Load more) are the copies: the media library, the panel,
	 * the export to another site and the AI assistants read the originals.
	 */
	private static function media_api(): bool {
		if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		return '/taselo/v1/gallery/page' !== untrailingslashit( (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ) );
	}

	public static function src( $image, $id ) {
		if ( is_array( $image ) && ! empty( $image[0] ) ) {
			$image[0] = self::swap( (int) $id, (string) $image[0] );
		}
		return $image;
	}

	public static function srcset( $sources, $size = null, $src = '', $meta = null, $id = 0 ) {
		if ( is_array( $sources ) && self::marked( (int) $id ) ) {
			foreach ( $sources as $w => $one ) {
				$sources[ $w ]['url'] = self::swap( (int) $id, (string) ( $one['url'] ?? '' ) );
			}
		}
		return $sources;
	}

	/** The copy of a photo at its largest size, on the server, made now if it is missing. Nothing for a photo without the mark. */
	public static function file( int $id ): string {
		if ( ! self::marked( $id ) ) {
			return '';
		}
		[ $dir, $files ] = self::files( $id );
		$copy            = $files ? self::copy_path( self::settings()['sign'], $dir . $files[0] ) : '';
		return '' !== $copy && ( file_exists( $copy ) || ( self::make( $id ) && file_exists( $copy ) ) ) ? $copy : '';
	}

	public static function url( $url, $id ) {
		return is_string( $url ) ? self::swap( (int) $id, $url ) : $url;
	}

	/** The file as it was uploaded, before WordPress made it smaller, has no copy: the largest copy stands for it (360° photos). */
	public static function original( $url, $id ) {
		return self::marked( (int) $id ) && ! self::media_api() ? (string) wp_get_attachment_url( (int) $id ) : $url;
	}

	/* Tidying ----------------------------------------------------------------------------------------- */

	/** A photo deleted, or out of every marked gallery: its copies go. */
	public static function forget( $id ): void {
		$sign = self::settings()['sign'];
		if ( '' === $sign ) {
			return;
		}
		[ $dir, $files ] = self::files( (int) $id );
		foreach ( $files as $file ) {
			wp_delete_file( self::copy_path( $sign, $dir . $file ) );
		}
	}

	private static function drop_folder( string $sign ): void {
		if ( '' === $sign || ! preg_match( '/^[a-f0-9]{12}$/', $sign ) ) {
			return;
		}
		wp_delete_file( self::base( 'basedir' ) . '/mark-' . $sign . '.png' );
		self::remove_tree( self::base( 'basedir' ) . '/' . $sign );
	}

	public static function clean_all(): void {
		self::remove_tree( self::base( 'basedir' ) );
	}

	private static function remove_tree( string $dir ): void {
		if ( ! is_dir( $dir ) || ! str_contains( $dir, self::FOLDER ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder of copies.
			$item->isDir() ? rmdir( $item->getPathname() ) : wp_delete_file( $item->getPathname() );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		rmdir( $dir );
	}
}
