<?php
/**
 * Galleries from one site to another: a file with the galleries chosen (and the galleries of the albums
 * chosen), the address of each of their photos, and what the media library says of them.
 *
 * On the other site the file is read, then the photos come a few at a time from the addresses (so a server
 * that stops can go on from there), and at the end the galleries are made with the numbers of the photos
 * of this site. A photo that is here already is not copied again: on the same site it is the same photo, and
 * a photo brought here before remembers where it came from. Nothing changes on the site the file comes from.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Transfer {

	private const FORMAT = 'taselo-gallery';

	private const VERSION = 1;

	/** Where a photo brought here came from: its address there. */
	private const FROM = '_taselo_from';

	/** The import of the user, while it goes on. */
	private const STATE = 'taselo_gallery_transfer_';

	/** The most galleries, and photos, one file may bring. */
	private const MOST = 500;

	private const MOST_PHOTOS = 20000;

	/** A file comes in parts of this size, where the other site can give them. */
	private const PART = 4 * MB_IN_BYTES;

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			'taselo/v1',
			'/gallery/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => fn() => current_user_can( $this->plugin->capability() ),
				'args'                => array( 'ids' => array( 'type' => 'string' ) ),
			)
		);
		register_rest_route(
			'taselo/v1',
			'/gallery/transfer',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'answer' ),
				'permission_callback' => fn() => current_user_can( $this->plugin->capability() ) && current_user_can( 'upload_files' ),
			)
		);
	}

	/* The file ---------------------------------------------------------------------------- */

	public function export( WP_REST_Request $request ): WP_REST_Response {
		$store = $this->plugin->store();
		$names = $store->collections();
		$asked = array_values( array_intersect( array_map( 'sanitize_key', explode( ',', (string) $request->get_param( 'ids' ) ) ), array_map( 'strval', array_keys( $names ) ) ) );
		$ids   = array();
		foreach ( $asked as $id ) {
			$data = $store->data( $id );
			// An album brings its galleries: without them it would be empty there.
			foreach ( 'album' === ( $data['kind'] ?? '' ) ? (array) ( $data['albums'] ?? array() ) : array() as $inside ) {
				if ( isset( $names[ $inside ] ) && ! in_array( (string) $inside, $ids, true ) ) {
					$ids[] = (string) $inside;
				}
			}
			if ( ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		if ( ! $ids ) {
			return new WP_REST_Response( array( 'message' => __( 'Choose the galleries to export.', 'taselo-gallery' ) ), 400 );
		}
		$base      = (string) wp_get_upload_dir()['baseurl'];
		$galleries = array();
		$photos    = array();
		$files     = array();
		foreach ( $ids as $id ) {
			$data        = $store->data( $id );
			$galleries[] = array(
				'id'   => $id,
				'name' => (string) $names[ $id ],
				'data' => $data,
			);
			foreach ( self::photos_of( $data ) as $photo ) {
				$photos[ $photo ] ??= self::photo( $photo );
			}
			foreach ( Items::files( $data ) as $file ) {
				$url = (string) ( $file['url'] ?? '' );
				// Only the files of this site come with the photos; a link to YouTube is a link anywhere.
				if ( '' !== $url && str_starts_with( set_url_scheme( $url ), set_url_scheme( $base ) ) ) {
					$files[ $url ] = array( 'name' => wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
				}
			}
		}
		return new WP_REST_Response(
			array(
				'format'    => self::FORMAT,
				'version'   => self::VERSION,
				'plugin'    => (string) $this->plugin->get( 'version' ),
				'site'      => home_url( '/' ),
				'made'      => gmdate( 'c' ),
				'galleries' => $galleries,
				'photos'    => (object) array_filter( $photos ),
				'files'     => (object) $files,
			)
		);
	}

	/**
	 * The photos a gallery needs: its own, the covers of its videos, its cover, the covers chosen in an album
	 * and those an add-on keeps (the "before" of a slider).
	 *
	 * @return int[]
	 */
	private static function photos_of( array $data ): array {
		$ids = array_merge(
			Items::photos( $data ),
			array_column( Items::files( $data ), 'poster' ),
			array( absint( $data['cover'] ?? 0 ) ),
			array_column( (array) ( $data['entries'] ?? array() ), 'cover' ),
			(array) apply_filters( 'taselo_gallery_panel_images', array(), $data )
		);
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/** One photo as the file says it: its address (the original, not a smaller copy) and its words. */
	private static function photo( int $id ): ?array {
		$url = function_exists( 'wp_get_original_image_url' ) ? (string) wp_get_original_image_url( $id ) : '';
		$url = '' !== $url ? $url : (string) wp_get_attachment_url( $id );
		if ( '' === $url ) {
			return null;
		}
		$post = get_post( $id );
		return array(
			'url'     => $url,
			'name'    => wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
			'title'   => $post ? (string) $post->post_title : '',
			'caption' => $post ? (string) $post->post_excerpt : '',
			'text'    => $post ? (string) $post->post_content : '',
			'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'focus'   => (string) get_post_meta( $id, '_taselo_focus', true ),
			'date'    => $post ? (string) $post->post_date : '',
		);
	}

	/* Bringing it here -------------------------------------------------------------------- */

	public function answer( WP_REST_Request $request ): WP_REST_Response {
		return match ( (string) $request->get_param( 'action' ) ) {
			'start'     => $this->start( $request->get_param( 'file' ) ),
			'photos'    => new WP_REST_Response( $this->photos() ),
			'galleries' => new WP_REST_Response( $this->galleries() ),
			default     => new WP_REST_Response( array( 'message' => __( 'It did not work. Try again.', 'taselo-gallery' ) ), 400 ),
		};
	}

	private static function key(): string {
		return self::STATE . get_current_user_id();
	}

	/** Reads the file: what it holds, kept until the galleries are made. */
	private function start( mixed $file ): WP_REST_Response {
		$wrong = new WP_REST_Response( array( 'message' => __( 'This is not a file of Taselo Gallery. Export it again from the other site.', 'taselo-gallery' ) ), 400 );
		if ( ! is_array( $file ) || self::FORMAT !== ( $file['format'] ?? '' ) || ! isset( $file['galleries'] ) || ! is_array( $file['galleries'] ) ) {
			return $wrong;
		}
		if ( (int) ( $file['version'] ?? 0 ) > self::VERSION ) {
			return new WP_REST_Response( array( 'message' => __( 'This file comes from a newer Taselo Gallery. Update the plugin here, then try again.', 'taselo-gallery' ) ), 400 );
		}
		$galleries = array();
		foreach ( array_slice( $file['galleries'], 0, self::MOST ) as $one ) {
			if ( is_array( $one ) && isset( $one['data'] ) && is_array( $one['data'] ) ) {
				$galleries[] = array(
					'id'   => sanitize_key( (string) ( $one['id'] ?? '' ) ),
					'name' => mb_substr( sanitize_text_field( (string) ( $one['name'] ?? '' ) ), 0, 60 ),
					'data' => $one['data'], // cleaned as it is saved
				);
			}
		}
		if ( ! $galleries ) {
			return $wrong;
		}
		$photos = array();
		foreach ( array_slice( (array) ( $file['photos'] ?? array() ), 0, self::MOST_PHOTOS, true ) as $id => $photo ) {
			$url = is_array( $photo ) ? esc_url_raw( (string) ( $photo['url'] ?? '' ), array( 'http', 'https' ) ) : '';
			if ( absint( $id ) && '' !== $url ) {
				$photos[ absint( $id ) ] = array(
					'url'     => $url,
					'name'    => sanitize_file_name( (string) ( $photo['name'] ?? '' ) ),
					'title'   => sanitize_text_field( (string) ( $photo['title'] ?? '' ) ),
					'caption' => sanitize_textarea_field( (string) ( $photo['caption'] ?? '' ) ),
					'text'    => sanitize_textarea_field( (string) ( $photo['text'] ?? '' ) ),
					'alt'     => sanitize_text_field( (string) ( $photo['alt'] ?? '' ) ),
					'focus'   => preg_match( '/^\d{1,3},\d{1,3}$/', (string) ( $photo['focus'] ?? '' ) ) ? (string) $photo['focus'] : '',
					'date'    => preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) ( $photo['date'] ?? '' ) ) ? (string) $photo['date'] : '',
				);
			}
		}
		$files = array();
		foreach ( array_slice( (array) ( $file['files'] ?? array() ), 0, self::MOST_PHOTOS, true ) as $url => $one ) {
			$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
			if ( '' !== $url ) {
				$files[ $url ] = sanitize_file_name( (string) ( is_array( $one ) ? ( $one['name'] ?? '' ) : '' ) );
			}
		}
		self::drop();
		$state = array(
			'run'       => wp_generate_password( 12, false ),
			'site'      => esc_url_raw( (string) ( $file['site'] ?? '' ) ),
			'galleries' => $galleries,
			'photos'    => $photos,
			'files'     => $files,
			'todo'      => array_merge( array_map( static fn( $id ) => 'p' . $id, array_keys( $photos ) ), array_map( static fn( $url ) => 'f' . $url, array_keys( $files ) ) ),
			'map'       => array(),
			'urls'      => array(),
			'missing'   => array(),
		);
		update_option( self::key(), $state, false );
		return new WP_REST_Response(
			array(
				'galleries' => array_map(
					fn( $g ) => array(
						'name'   => $g['name'],
						'kind'   => 'album' === ( $g['data']['kind'] ?? '' ) ? 'album' : 'photos',
						'photos' => count( Items::photos( $g['data'] ) ),
					),
					$galleries
				),
				'photos'    => count( $state['todo'] ),
			)
		);
	}

	/** Where the file that is coming in parts is kept, by the import it is of. */
	private static function half( array $state, string $next ): string {
		return get_temp_dir() . 'taselo-' . sanitize_key( $state['run'] ?? '' ) . '-' . md5( $next ) . '.part';
	}

	/** An import that was left half way: what had come of its file goes. */
	private static function drop(): void {
		$state = get_option( self::key() );
		if ( is_array( $state ) && ! empty( $state['todo'] ) ) {
			$half = self::half( $state, (string) reset( $state['todo'] ) );
			if ( is_file( $half ) ) {
				wp_delete_file( $half );
			}
		}
	}

	/** Some of the photos and files, for a few seconds: what is left is for the next call. part: how much of the next one is here, 0 to 1. */
	private function photos(): array {
		$state = get_option( self::key() );
		if ( ! is_array( $state ) ) {
			return array( 'done' => 0, 'left' => 0, 'part' => 0 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$start = microtime( true );
		$done  = 0;
		$part  = 0;
		$same  = untrailingslashit( set_url_scheme( (string) $state['site'] ) ) === untrailingslashit( set_url_scheme( home_url( '/' ) ) );
		while ( $state['todo'] && ( ( ! $done && ! $part ) || microtime( true ) - $start < 6 ) ) {
			$next = (string) reset( $state['todo'] );
			$half = self::half( $state, $next );
			$part = 0;
			if ( 'p' === $next[0] ) {
				$old   = (int) substr( $next, 1 );
				$photo = $state['photos'][ $old ];
				$id    = $same && ( wp_attachment_is_image( $old ) || wp_attachment_is( 'video', $old ) || wp_attachment_is( 'audio', $old ) ) ? $old : $this->copy( $photo['url'], $photo['name'], $photo, $half, $why, $part );
				if ( $part ) {
					continue; // more of it is to come
				}
				if ( $id ) {
					$state['map'][ $old ] = $id;
				} else {
					$state['missing'][] = array( $photo['name'] ?: $photo['url'], $why );
				}
			} else {
				$url = substr( $next, 1 );
				$id  = $same ? 0 : $this->copy( $url, (string) $state['files'][ $url ], array(), $half, $why, $part );
				if ( $part ) {
					continue;
				}
				if ( $same ) {
					$state['urls'][ $url ] = $url;
				} elseif ( $id ) {
					$state['urls'][ $url ] = (string) wp_get_attachment_url( $id );
				} else {
					$state['missing'][] = array( $state['files'][ $url ] ?: $url, $why );
				}
			}
			array_shift( $state['todo'] );
			++$done;
		}
		update_option( self::key(), $state, false );
		return array(
			'done' => $done,
			'left' => count( $state['todo'] ),
			'part' => $part,
		);
	}

	/**
	 * The next part of a file, put after those that are here; the whole of it, from a site that does not give parts.
	 *
	 * @return float|\WP_Error How much of it is here, more than 0; 1 for all.
	 */
	private static function fetch( string $url, string $half ): float|\WP_Error {
		clearstatcache( true, $half );
		$has   = is_file( $half ) ? (int) filesize( $half ) : 0;
		$temp  = wp_tempnam( $url );
		$tries = $has ? 3 : 1; // where parts have come, a line that falls once does not lose them
		do {
			$reply = wp_safe_remote_get(
				$url,
				array(
					'timeout'  => $has ? 60 : 300, // the first answer may be the whole file
					'stream'   => true,
					'filename' => $temp,
					'headers'  => array(
						'Range'           => 'bytes=' . $has . '-' . ( $has + self::PART - 1 ),
						'Accept-Encoding' => 'identity',
					),
				)
			);
		} while ( is_wp_error( $reply ) && --$tries );
		$code  = (int) wp_remote_retrieve_response_code( $reply );
		clearstatcache( true, $temp );
		$came  = (int) filesize( $temp );
		$wrong = is_wp_error( $reply ) ? $reply : null;
		if ( ! $wrong && ( ! in_array( $code, array( 200, 206 ), true ) || ! $came ) ) {
			$wrong = new \WP_Error( 'taselo_file', trim( $code . ' ' . wp_remote_retrieve_response_message( $reply ) ) );
		}
		if ( ! $wrong && 206 === $code && ! preg_match( '#^bytes ' . $has . '-\d+/(\d+)$#', (string) wp_remote_retrieve_header( $reply, 'content-range' ), $said ) ) {
			$wrong = new \WP_Error( 'taselo_file', __( 'The other site did not send it whole.', 'taselo-gallery' ) );
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- parts put one after the other: WP_Filesystem would read all of a large video in memory.
		if ( ! $wrong ) {
			$from = fopen( $temp, 'rb' );
			$to   = fopen( $half, 206 === $code ? 'ab' : 'wb' );
			if ( ! $from || ! $to || stream_copy_to_stream( $from, $to ) !== $came ) {
				$wrong = new \WP_Error( 'taselo_file', __( 'There is no room for it on this site.', 'taselo-gallery' ) );
			}
			$from && fclose( $from );
			$to && fclose( $to );
		}
		// phpcs:enable
		wp_delete_file( $temp );
		if ( $wrong ) {
			return $wrong;
		}
		return 206 === $code ? min( 1, ( $has + $came ) / max( 1, (int) $said[1] ) ) : 1.0;
	}

	/**
	 * A photo or a file in the media library from its address; one that came from there before is used again.
	 *
	 * @param array<string, string> $words Title, caption, text, alt, important point and date of a photo.
	 * @param string                $half  Where what has come of it is kept.
	 * @param float                 $part  How much of it is here, when more is to come; or 0.
	 */
	private function copy( string $url, string $name, array $words, string $half, ?string &$why, float &$part ): int {
		$why  = '';
		$part = 0;
		$here = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::FROM, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once per photo, while importing.
				'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( $here ) {
			return (int) $here[0];
		}
		$came = self::fetch( $url, $half );
		if ( is_wp_error( $came ) ) {
			if ( is_file( $half ) ) {
				wp_delete_file( $half );
			}
			$why = $came->get_error_message();
			return 0;
		}
		if ( $came < 1 ) {
			$part = $came;
			return 0;
		}
		$post = array_filter(
			array(
				'post_title'   => wp_slash( (string) ( $words['title'] ?? '' ) ),
				'post_excerpt' => wp_slash( (string) ( $words['caption'] ?? '' ) ),
				'post_content' => wp_slash( (string) ( $words['text'] ?? '' ) ),
				'post_date'    => (string) ( $words['date'] ?? '' ),
			)
		);
		$id = media_handle_sideload(
			array(
				'name'     => '' !== $name ? $name : wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
				'tmp_name' => $half,
			),
			0,
			null,
			$post
		);
		if ( is_wp_error( $id ) ) {
			if ( is_file( $half ) ) {
				wp_delete_file( $half );
			}
			$why = $id->get_error_message();
			return 0;
		}
		update_post_meta( $id, self::FROM, $url );
		if ( '' !== (string) ( $words['alt'] ?? '' ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( (string) $words['alt'] ) );
		}
		if ( '' !== (string) ( $words['focus'] ?? '' ) ) {
			update_post_meta( $id, '_taselo_focus', (string) $words['focus'] );
		}
		return (int) $id;
	}

	/** The galleries, with the photos of this site, then the albums with the galleries made now. */
	private function galleries(): array {
		$state = get_option( self::key() );
		if ( ! is_array( $state ) ) {
			return array( 'galleries' => 0, 'albums' => 0, 'missing' => array() );
		}
		$editor = new Editor( $this->plugin );
		$css    = current_user_can( 'edit_css' );
		$made   = array();
		$out    = array( 'galleries' => 0, 'albums' => 0, 'missing' => $state['missing'] );
		$albums = array_filter( $state['galleries'], static fn( $g ) => 'album' === ( $g['data']['kind'] ?? '' ) );
		foreach ( array_diff_key( $state['galleries'], $albums ) as $g ) {
			$data = self::moved( (array) $g['data'], (array) $state['map'], (array) $state['urls'] );
			if ( ! $css ) {
				$data['own_css'] = '';
			}
			$id = $editor->begin( '' !== $g['name'] ? $g['name'] : __( 'New gallery', 'taselo-gallery' ) );
			$editor->amend( $id, static fn( array $now ) => array_replace( $now, $data ) );
			$made[ $g['id'] ] = $id;
			++$out['galleries'];
		}
		foreach ( $albums as $g ) {
			$data            = self::moved( (array) $g['data'], (array) $state['map'], (array) $state['urls'] );
			$data['albums']  = array_values( array_filter( array_map( static fn( $old ) => $made[ (string) $old ] ?? '', (array) ( $data['albums'] ?? array() ) ) ) );
			$entries         = array();
			foreach ( (array) ( $data['entries'] ?? array() ) as $old => $entry ) {
				if ( isset( $made[ (string) $old ] ) ) {
					$entries[ $made[ (string) $old ] ] = $entry;
				}
			}
			$data['entries'] = $entries;
			if ( ! $css ) {
				$data['own_css'] = '';
			}
			$id = $editor->fresh( '' !== $g['name'] ? $g['name'] : __( 'New album', 'taselo-gallery' ) );
			$editor->amend( $id, static fn( array $now ) => array_replace( $now, $data ) );
			++$out['albums'];
		}
		delete_option( self::key() );
		return $out;
	}

	/**
	 * A gallery with the numbers of the photos of this site: in its items, in every list by the key of a photo
	 * (i7), in its links, its covers, and in what an add-on keeps (taselo_gallery_moved). A photo that did
	 * not come is left out.
	 *
	 * @param array<int, int>       $map  Photo there => photo here.
	 * @param array<string, string> $urls File there => file here.
	 */
	public static function moved( array $data, array $map, array $urls ): array {
		$id  = static fn( mixed $old ): int => (int) ( $map[ absint( $old ) ] ?? 0 );
		$key = static function ( string $old ) use ( $id ): ?string {
			if ( ! preg_match( '/^i(\d+)$/', $old, $m ) ) {
				return $old;
			}
			return $id( $m[1] ) ? 'i' . $id( $m[1] ) : null;
		};
		$items = array();
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( 'photo' === ( $item['kind'] ?? '' ) ) {
				if ( $id( $item['id'] ?? 0 ) ) {
					$items[] = array_replace( $item, array( 'id' => $id( $item['id'] ) ) );
				}
				continue;
			}
			if ( isset( $item['poster'] ) ) {
				$item['poster'] = $id( $item['poster'] );
			}
			// A file of that site, copied here; a link to YouTube (or a file that did not come) stays as it was.
			if ( isset( $item['url'] ) && isset( $urls[ (string) $item['url'] ] ) ) {
				$item['url'] = $urls[ (string) $item['url'] ];
			}
			$items[] = $item;
		}
		$data['items'] = $items;
		$links         = array();
		foreach ( (array) ( $data['links'] ?? array() ) as $old => $link ) {
			if ( $id( $old ) ) {
				$links[ $id( $old ) ] = $link;
			}
		}
		$data['links'] = $links;
		foreach ( $data as $name => $value ) {
			if ( ! is_array( $value ) || in_array( $name, array( 'items', 'links', 'albums', 'entries', 'categories', 'layouts' ), true ) || ! $value ) {
				continue;
			}
			if ( array_is_list( $value ) ) {
				// A list of keys (hidden photos, round photos).
				if ( array_filter( $value, static fn( $v ) => is_string( $v ) && preg_match( '/^i\d+$/', $v ) ) ) {
					$data[ $name ] = array_values( array_filter( array_map( static fn( $v ) => is_string( $v ) ? $key( $v ) : $v, $value ), static fn( $v ) => null !== $v ) );
				}
				continue;
			}
			// Something for each photo, by its key (categories, sizes, filters).
			if ( array_filter( array_keys( $value ), static fn( $k ) => preg_match( '/^i\d+$/', (string) $k ) ) ) {
				$by = array();
				foreach ( $value as $k => $v ) {
					$new = $key( (string) $k );
					if ( null !== $new ) {
						$by[ $new ] = $v;
					}
				}
				$data[ $name ] = $by;
			}
		}
		$data['cover'] = $id( $data['cover'] ?? 0 );
		foreach ( (array) ( $data['entries'] ?? array() ) as $gallery => $entry ) {
			if ( is_array( $entry ) && isset( $entry['cover'] ) ) {
				$data['entries'][ $gallery ]['cover'] = $id( $entry['cover'] );
			}
		}
		/** What an add-on keeps by the number of a photo: $id gives the number here (0: it did not come). */
		return (array) apply_filters( 'taselo_gallery_moved', $data, $id );
	}
}
