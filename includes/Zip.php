<?php
/**
 * The whole gallery in one file: a button under the photos, for visitors, and the ZIP it leads to.
 *
 * The ZIP is written while it is sent, one file after the other and as it is (photos are already compressed): nothing
 * is kept on the server, no memory is needed for it, however many the photos, and no extension of PHP either.
 * In it is what the page shows: not what is hidden or behind a password, and the copies with the watermark when the
 * gallery has it. Videos and audio of this site too; what is on YouTube or elsewhere stays there.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Zip {

	private const ACTION = 'taselo_gallery_zip';

	/** From here on a place in the file does not fit in the four bytes of a plain ZIP. */
	private const LARGE = 0xFFFFFFFF;

	/** How much is sent at a time. */
	private const PART = 1048576;

	public static function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'send' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'send' ) );
	}

	/** The button, for the galleries that have it on. The address goes in pages kept by a cache: it has no nonce, but a key of its own. */
	public static function button( array $data, array $opts ): string {
		$id = (string) ( $opts['_collection'] ?? '' );
		if ( empty( $opts['download_all'] ) || ! empty( $opts['_all'] ) || '' === $id || 'album' === ( $data['kind'] ?? '' ) || ! self::items( $data ) ) {
			return '';
		}
		$url = add_query_arg( array( 'action' => self::ACTION, 'gallery' => rawurlencode( $id ), 'key' => self::key( $id ) ), admin_url( 'admin-post.php' ) );
		return '<a class="tsl-gal__more-btn tsl-gal__zip" href="' . esc_url( $url ) . '" rel="nofollow" download><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 4v11M7.5 11L12 15.5 16.5 11M5 20h14"/></svg><span>' . esc_html__( 'Download the gallery', 'taselo-gallery' ) . '</span></a>';
	}

	/** Only the galleries that show the button can be downloaded: the key is in its address. */
	private static function key( string $id ): string {
		return substr( wp_hash( self::ACTION . '|' . $id ), 0, 20 );
	}

	/** Of what is shown, the photos (a number) and the files of this site (a path), in their order. */
	private static function items( array $data ): array {
		$shown = array_flip( Plugin::instance()->shown_keys( $data ) );
		$out   = array();
		foreach ( Items::of( $data ) as $item ) {
			if ( ! isset( $shown[ Items::key( $item ) ] ) || 'text' === $item['kind'] ) {
				continue;
			}
			$one = 'photo' === $item['kind'] ? absint( $item['id'] ?? 0 ) : self::path( (string) ( $item['url'] ?? '' ) );
			if ( $one && ! in_array( $one, $out, true ) ) {
				$out[] = $one;
			}
		}
		return $out;
	}

	/** Where a file of the media library is on the server; nothing for any other address. */
	private static function path( string $url ): string {
		$up   = wp_upload_dir( null, false );
		$base = trailingslashit( (string) $up['baseurl'] );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( '' === $url || ( $host && wp_parse_url( $base, PHP_URL_HOST ) !== $host ) ) {
			return '';
		}
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$from = rawurldecode( (string) wp_parse_url( $base, PHP_URL_PATH ) );
		if ( '' === $from || ! str_starts_with( $path, $from ) ) {
			return '';
		}
		$root = realpath( (string) $up['basedir'] );
		$file = realpath( trailingslashit( (string) $up['basedir'] ) . substr( $path, strlen( $from ) ) );
		return $root && $file && str_starts_with( $file, trailingslashit( $root ) ) && is_file( $file ) ? $file : '';
	}

	/** The file of a photo as the lightbox shows it: its largest size, with the watermark when it has one. */
	private static function photo( int $id ): string {
		if ( ! wp_attachment_is_image( $id ) ) {
			return '';
		}
		$marked = Watermark::file( $id );
		$file   = '' !== $marked ? $marked : (string) get_attached_file( $id );
		return '' !== $file && is_file( $file ) ? $file : '';
	}

	/** A name not yet in the ZIP. "-scaled" is WordPress's own word, not of who took the photo. */
	private static function name( string $file, array &$taken ): string {
		$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$name = (string) preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) );
		for ( $n = 1, $try = $name; isset( $taken[ strtolower( $try . '.' . $ext ) ] ); ) {
			$try = $name . '-' . ( ++$n );
		}
		$taken[ strtolower( $try . '.' . $ext ) ] = true;
		return $try . '.' . $ext;
	}

	public static function send(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- anyone who sees the gallery may download it; the key is checked.
		$id  = isset( $_GET['gallery'] ) ? sanitize_text_field( wp_unslash( $_GET['gallery'] ) ) : '';
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable
		$plugin = Plugin::instance();
		$names  = $plugin->store()->collections();
		$data   = '' !== $id && isset( $names[ $id ] ) && hash_equals( self::key( $id ), $key ) ? (array) apply_filters( 'taselo_gallery_view_data', $plugin->store()->data( $id ), $id ) : array();
		$items  = $data && 'album' !== ( $data['kind'] ?? '' ) && Lock::open( $id, $data ) ? self::items( $data ) : array();
		if ( ! $items ) {
			wp_die( esc_html__( 'This gallery cannot be downloaded.', 'taselo-gallery' ), '', array( 'response' => 404, 'back_link' => true ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- many large photos over a slow line take longer than a page.
		}
		$files = array();
		$taken = array();
		foreach ( $items as $one ) {
			$file = is_int( $one ) ? self::photo( $one ) : $one;
			$size = '' !== $file && is_readable( $file ) ? (int) filesize( $file ) : 0;
			if ( $size > 0 && $size < self::LARGE ) {
				$files[] = array( $file, self::name( $file, $taken ), $size );
			}
		}
		if ( ! $files ) {
			wp_die( esc_html__( 'This gallery cannot be downloaded.', 'taselo-gallery' ), '', array( 'response' => 404, 'back_link' => true ) );
		}
		$title = sanitize_file_name( remove_accents( (string) $names[ $id ] ) );
		$title = '' !== trim( $title, '-_. ' ) ? $title : 'gallery';
		// Nothing of what others print, and nothing compressed again on the way: the length would be wrong.
		while ( ob_get_level() && ob_end_clean() ) {
			continue;
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( array( '"', '\\' ), '', $title ) . '.zip"; filename*=UTF-8\'\'' . rawurlencode( $title . '.zip' ) );
		header( 'Content-Length: ' . self::length( $files ) );
		header( 'Content-Encoding: identity' );
		header( 'X-Accel-Buffering: no' );
		header( 'X-Robots-Tag: noindex' );
		if ( 'head' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			self::write( $files );
		}
		exit;
	}

	/** How long the ZIP is, so that the browser says how much is left. As write() does it. */
	private static function length( array $files ): int {
		$at      = 0;
		$central = 0;
		foreach ( $files as [ , $name, $size ] ) {
			$central += 46 + strlen( $name ) + ( $at >= self::LARGE ? 12 : 0 );
			$at      += 30 + strlen( $name ) + $size;
		}
		return $at + $central + 22 + ( self::is_large( $at, $central, count( $files ) ) ? 76 : 0 );
	}

	/** Past 4 GB, or past 65,535 files, a ZIP says where things are in a second, larger way (Zip64). */
	private static function is_large( int $at, int $central, int $many ): bool {
		return $at >= self::LARGE || $central >= self::LARGE || $many >= 0xFFFF;
	}

	/**
	 * The ZIP itself: each file with a few words before it, then the list of all of them.
	 *
	 * @param array<int, array{0: string, 1: string, 2: int}> $files Path, name and size.
	 */
	private static function write( array $files ): void {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions -- bytes of a file, sent a part at a time: WP_Filesystem would read each whole.
		$at      = 0;
		$central = '';
		foreach ( $files as [ $file, $name, $size ] ) {
			$crc  = (int) hexdec( (string) hash_file( 'crc32b', $file ) );
			$when = getdate( (int) filemtime( $file ) );
			$time = ( $when['hours'] << 11 ) | ( $when['minutes'] << 5 ) | ( $when['seconds'] >> 1 );
			$date = ( max( 0, $when['year'] - 1980 ) << 9 ) | ( $when['mon'] << 5 ) | $when['mday'];
			$far  = $at >= self::LARGE;
			// Bit 11: the name is in UTF-8. Method 0: as it is.
			$same = pack( 'vvvvVVVvv', 0x0800, 0, $time, $date, $crc, $size, $size, strlen( $name ), 0 );
			echo pack( 'Vv', 0x04034b50, 20 ) . $same . $name;
			$central .= pack( 'Vvv', 0x02014b50, $far ? 45 : 20, $far ? 45 : 20 ) . substr( $same, 0, -2 )
				. pack( 'vvvvVV', $far ? 12 : 0, 0, 0, 0, 0, $far ? self::LARGE : $at ) . $name
				. ( $far ? pack( 'vvP', 1, 8, $at ) : '' );
			$from = fopen( $file, 'rb' );
			for ( $left = $size; $left > 0; ) {
				$part = $from ? fread( $from, min( self::PART, $left ) ) : false;
				if ( false === $part || '' === $part || connection_aborted() ) {
					exit; // shorter than promised: the browser says that the download failed, instead of keeping a broken file
				}
				$left -= strlen( $part );
				echo $part;
				flush();
			}
			fclose( $from );
			$at += 30 + strlen( $name ) + $size;
		}
		$many = count( $files );
		$long = strlen( $central );
		echo $central;
		if ( self::is_large( $at, $long, $many ) ) {
			echo pack( 'VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $many, $many, $long, $at ) . pack( 'VVPV', 0x07064b50, 0, $at + $long, 1 );
		}
		echo pack( 'VvvvvVVv', 0x06054b50, 0, 0, min( $many, 0xFFFF ), min( $many, 0xFFFF ), min( $long, self::LARGE ), min( $at, self::LARGE ), 0 );
		// phpcs:enable
	}
}
