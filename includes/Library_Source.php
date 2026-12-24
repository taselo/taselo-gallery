<?php
/**
 * A gallery plugin whose galleries are posts with photos of the media library: the photos stay where they are,
 * nothing is copied. Captions and descriptions that the plugin keeps for itself fill the empty ones of the library.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- posts of a type that is not there when the other plugin is off, read while importing.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only marks (%s), one for each status.

abstract class Library_Source extends Source {

	protected const TYPE     = '';
	private const STATUSES = array( 'publish', 'private', 'draft', 'pending', 'future' );

	/** @var array<int, array<string, mixed>> */
	private array $read = array();

	/**
	 * What a gallery holds, in its order. Each item has a kind (photo, text or left) and, for photos: id, name,
	 * caption, title, alt, link, new, focus, video (its address: the photo is the cover), tags (names).
	 *
	 * @return array{items: array<int, array<string, mixed>>, hidden: int, first: array<string, mixed>, left: string[], other: string}
	 */
	abstract protected function read( \WP_Post $post ): array;

	/** @return string[] Other names the shortcodes have for a gallery. */
	protected function names( \WP_Post $post ): array {
		return array( $post->post_name );
	}

	/** Whether the gallery was shown to visitors, besides the state of its post. */
	protected function shown( \WP_Post $post ): bool {
		return true;
	}

	/** @return \WP_Post[] */
	protected function posts( string $type ): array {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( self::STATUSES ), '%s' ) );
		$ids   = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ($marks) ORDER BY ID", $type, ...self::STATUSES ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- one mark for each status.
		_prime_post_caches( $ids, false, true );
		return array_values( array_filter( array_map( 'get_post', $ids ), static fn( $post ) => $post && self::may( (int) $post->post_author, $post->ID ) ) );
	}

	protected function post( int $id, string $type ): ?\WP_Post {
		$post = $id ? get_post( $id ) : null;
		return $post && $type === $post->post_type && in_array( $post->post_status, self::STATUSES, true ) && self::may( (int) $post->post_author, $post->ID ) ? $post : null;
	}

	/** @return array<string, mixed> */
	private function inside( \WP_Post $post ): array {
		return $this->read[ $post->ID ] ??= $this->read( $post ) + array( 'hidden' => 0, 'first' => array(), 'left' => array(), 'other' => '' );
	}

	/** @return array<int, array<string, mixed>> */
	private static function photos_in( array $items ): array {
		return array_values( array_filter( $items, static fn( $i ) => 'photo' === $i['kind'] ) );
	}

	public function found(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft' LIMIT 1", static::TYPE ) );
	}

	public function full(): array {
		return array_column( array_filter( $this->galleries(), static fn( $g ) => '' === $g['other'] ), 'id' );
	}

	public function galleries(): array {
		$here  = $this->whole();
		$begun = $this->map( 'g' );
		$list  = array();
		foreach ( $this->posts( static::TYPE ) as $post ) {
			$in    = $this->inside( $post );
			$count = count( self::photos_in( $in['items'] ) );
			if ( $count || '' !== $in['other'] ) {
				$list[] = array(
					'id'      => $post->ID,
					'name'    => self::title( $post ),
					'count'   => $count,
					'hidden'  => $in['hidden'],
					'private' => ! $this->seen( $post ),
					'other'   => $in['other'],
					'here'    => in_array( $post->ID, $here, true ),
					'begun'   => isset( $begun[ $post->ID ] ),
				);
			}
		}
		return $list;
	}

	protected static function title( \WP_Post $post ): string {
		return self::plain( $post->post_title ) ?: sprintf( /* translators: %d: number of a gallery that has no name. */ __( 'Gallery %d', 'taselo-gallery' ), $post->ID );
	}

	private function seen( \WP_Post $post ): bool {
		return 'publish' === $post->post_status && '' === $post->post_password && $this->shown( $post );
	}

	/** A draft stays a draft. One that is gone with its plugin, or in the trash, was there when it was brought here. */
	public function open( int $id ): bool {
		$post = get_post( $id );
		return ! $post || 'trash' === $post->post_status || $this->seen( $post );
	}

	/** Words without tags. A new line stays a new line. */
	public static function plain( mixed $text ): string {
		$text = (string) preg_replace( '~<br\s*/?>|</(p|div|h[1-6]|li)>~i', "\n", is_scalar( $text ) ? (string) $text : '' );
		return trim( sanitize_textarea_field( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/* Photos ------------------------------------------------------------------------------- */

	public function photos( int $id, int $after ): array {
		$out  = array( 'after' => $after, 'done' => 0, 'missing' => array(), 'kept' => array(), 'end' => true );
		$post = $this->post( $id, static::TYPE );
		if ( ! $post ) {
			return $out;
		}
		$start = microtime( true );
		$items = self::photos_in( $this->inside( $post )['items'] );
		$some  = array_slice( $items, $after, 200 );
		_prime_post_caches( array_column( $some, 'id' ), false, true );
		foreach ( $some as $item ) {
			if ( $out['done'] && microtime( true ) - $start > 6 ) {
				break;
			}
			$why = self::trouble( $item['id'] );
			if ( '' !== $why ) {
				$out['missing'][] = array( self::called( $item ), $why );
			} else {
				foreach ( $this->fill( $item ) as $text ) {
					$out['kept'][] = array( self::called( $item ), $text );
				}
			}
			++$out['after'];
			++$out['done'];
		}
		$out['end'] = $out['after'] >= count( $items );
		return $out;
	}

	/** Why something cannot be in our gallery, or nothing. */
	private static function trouble( int $id ): string {
		if ( ! $id || 'attachment' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
			return __( 'It is not in the media library any more.', 'taselo-gallery' );
		}
		if ( ! wp_attachment_is_image( $id ) && ! self::clip( $id ) ) {
			return __( 'It is not a photo, a video or an audio file.', 'taselo-gallery' );
		}
		$file = (string) get_attached_file( $id );
		$base = (string) ( wp_get_upload_dir()['baseurl'] ?? '' );
		// The files of some sites are kept elsewhere: there, the folder says nothing.
		$local = '' !== $base && str_starts_with( set_url_scheme( (string) wp_get_attachment_url( $id ), 'https' ), set_url_scheme( $base, 'https' ) );
		return $local && ! is_file( $file ) ? __( 'The file is not there any more.', 'taselo-gallery' ) : '';
	}

	private static function clip( int $id ): bool {
		return (bool) preg_match( '~^(video|audio)/~', (string) get_post_mime_type( $id ) );
	}

	private static function called( array $item ): string {
		$file = $item['id'] ? wp_basename( (string) get_attached_file( $item['id'] ) ) : '';
		/* translators: %d: number of a photo that is not there any more. */
		return $file ?: ( wp_basename( (string) ( $item['name'] ?? '' ) ) ?: ( self::plain( $item['title'] ?? '' ) ?: sprintf( __( 'Photo %d', 'taselo-gallery' ), $item['id'] ) ) );
	}

	/** A title that somebody wrote: not the name of the file, nor the title of the photo in the media library. */
	protected static function written( array $item ): string {
		$title = self::plain( $item['title'] ?? '' );
		$id    = (int) $item['id'];
		$file  = pathinfo( (string) get_attached_file( $id ), PATHINFO_FILENAME );
		return in_array( sanitize_title( $title ), array( '', sanitize_title( $file ), sanitize_title( self::plain( get_post_field( 'post_title', $id, 'raw' ) ) ) ), true ) ? '' : $title;
	}

	/**
	 * Fills the caption, the description and the important point that the photo has not. Says which texts stay out.
	 *
	 * @return string[]
	 */
	private function fill( array $item ): array {
		$id      = (int) $item['id'];
		$title   = self::written( $item );
		$caption = self::plain( $item['caption'] ?? '' );
		$mine    = $caption ?: $title;
		$kept    = '' !== $caption && '' !== $title && ! str_contains( $caption, $title ) ? array( $title ) : array();
		$may     = current_user_can( 'edit_post', $id );
		$same    = static fn( string $a, string $b ) => preg_replace( '~\s+~u', ' ', $a ) === preg_replace( '~\s+~u', ' ', $b );
		$now     = self::plain( get_post_field( 'post_excerpt', $id, 'raw' ) );
		if ( '' !== $mine && '' === $now && $may ) {
			wp_update_post( wp_slash( array( 'ID' => $id, 'post_excerpt' => $mine ) ) );
		} elseif ( '' !== $mine && ! $same( $mine, $now ) ) {
			$kept[] = $mine;
		}
		$alt = sanitize_text_field( self::plain( $item['alt'] ?? '' ) );
		$now = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		if ( '' !== $alt && '' === $now && $may && wp_attachment_is_image( $id ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		} elseif ( '' !== $alt && ! $same( $alt, self::plain( $now ) ) ) {
			$kept[] = $alt;
		}
		$focus = $item['focus'] ?? null;
		if ( is_array( $focus ) && array( 50, 50 ) !== $focus && $may && ! metadata_exists( 'post', $id, '_taselo_focus' ) ) {
			update_post_meta( $id, '_taselo_focus', implode( ',', array_map( static fn( $n ) => max( 0, min( 100, (int) round( (float) $n ) ) ), $focus ) ) );
		}
		return $kept;
	}

	public function pack( int $id, int $upto ): ?array {
		$post = $this->post( $id, static::TYPE );
		if ( ! $post ) {
			return null;
		}
		$in  = $this->inside( $post );
		$out = array(
			'name'     => self::title( $post ),
			'names'    => array_filter( $this->names( $post ) ),
			'items'    => array(),
			'links'    => array(),
			'hidden'   => array(),
			'first'    => $in['first'],
			'left'     => $in['left'],
		);
		_prime_post_caches( array_column( self::photos_in( $in['items'] ), 'id' ), false, true );
		$seen = 0;
		foreach ( $in['items'] as $item ) {
			if ( 'text' === $item['kind'] ) {
				if ( $upto > $seen ) {
					$out['items'][] = array( 'kind' => 'text' ) + $item['text'];
				}
				continue;
			}
			if ( ++$seen > $upto ) {
				break;
			}
			$one = (int) $item['id'];
			if ( '' !== self::trouble( $one ) || in_array( $one, Items::photos( $out ), true ) ) {
				continue;
			}
			if ( ! empty( $item['video'] ) || self::clip( $one ) ) {
				$url             = (string) ( $item['video'] ?? '' ) ?: (string) wp_get_attachment_url( $one );
				$out['items'][]  = array(
					'kind'    => Items::file_kind( $url ),
					'id'      => 'lib' . $one,
					'url'     => $url,
					'caption' => self::plain( $item['caption'] ?? '' ) ?: self::plain( get_post_field( 'post_excerpt', $one, 'raw' ) ),
					'poster'  => empty( $item['video'] ) ? (int) get_post_thumbnail_id( $one ) : $one,
				);
				if ( ! empty( $item['hidden'] ) ) {
					$out['hidden'][] = 'vlib' . $one;
				}
				continue;
			}
			$out['items'][]    = array( 'kind' => 'photo', 'id' => $one );
			if ( ! empty( $item['hidden'] ) ) {
				$out['hidden'][] = 'i' . $one;
			}
			$link              = esc_url_raw( trim( (string) ( $item['link'] ?? '' ) ) );
			if ( '' !== $link ) {
				$out['links'][ $one ] = array( 'url' => $link, 'new' => ! empty( $item['new'] ) );
			}
		}
		$rows = self::photos_in( $in['items'] );
		if ( array_filter( array_column( $rows, 'tags' ) ) ) {
			$out['tags'] = static fn( array $added ) => self::photo_tags( $added, $out['items'], $rows );
		}
		return $out;
	}

	/**
	 * The tags of the photos become categories.
	 *
	 * @param int[]                            $added Photos that are new here.
	 * @param array<int, array<string, mixed>> $items All that comes: videos have their tags too.
	 * @param array<int, array<string, mixed>> $rows  The photos as they were there, with their tags.
	 * @return array<string, mixed>
	 */
	private static function photo_tags( array $added, array $items, array $rows ): array {
		$keys = array_fill_keys( array_map( static fn( $one ) => 'i' . $one, $added ), true );
		foreach ( array_filter( $items, array( Items::class, 'is_file' ) ) as $item ) {
			$keys[ Items::key( $item ) ] = true;
		}
		$categories = array();
		$tagged     = array();
		foreach ( $rows as $row ) {
			$key = isset( $keys[ 'i' . $row['id'] ] ) ? 'i' . $row['id'] : 'vlib' . $row['id'];
			foreach ( isset( $keys[ $key ] ) ? (array) ( $row['tags'] ?? array() ) : array() as $tag ) {
				$name                = 't' . substr( md5( mb_strtolower( $tag ) ), 0, 8 );
				$categories[ $name ] ??= array( 'id' => $name, 'name' => $tag );
				$tagged[ $key ]      = array_values( array_unique( array_merge( $tagged[ $key ] ?? array(), array( $name ) ) ) );
			}
		}
		return $categories ? array( 'categories' => array_values( $categories ), 'tagged' => $tagged ) : array();
	}

	/** Captions that were the titles of the media library, and not names of files: ours read them there. */
	protected static function titled( array $items, array $first ): array {
		$found = false;
		foreach ( 'none' === ( $first['captions'] ?? 'none' ) ? array() : $items as $item ) {
			$id = (int) ( $item['id'] ?? 0 );
			if ( '' !== self::plain( $item['caption'] ?? '' ) || '' !== self::written( $item ) || '' !== self::plain( get_post_field( 'post_excerpt', $id, 'raw' ) ) ) {
				return $first;
			}
			$title = sanitize_title( self::plain( get_post_field( 'post_title', $id, 'raw' ) ) );
			$found = $found || ! in_array( $title, array( '', sanitize_title( pathinfo( (string) get_attached_file( $id ), PATHINFO_FILENAME ) ) ), true );
		}
		return $found ? $first + array( 'caption_source' => 'title' ) : $first;
	}

	/* For the options ------------------------------------------------------------------------ */

	/** The nearest of our shapes. */
	protected static function ratio( mixed $width, mixed $height ): string {
		$width  = (float) ( is_scalar( $width ) ? $width : 0 );
		$height = (float) ( is_scalar( $height ) ? $height : 0 );
		if ( $width <= 0 || $height <= 0 ) {
			return '';
		}
		$best = '';
		$far  = INF;
		foreach ( array( '1' => 1, '4/3' => 4 / 3, '3/2' => 1.5, '16/9' => 16 / 9, '4/5' => 0.8, '2/3' => 2 / 3, '9/16' => 9 / 16 ) as $name => $value ) {
			$off = abs( log( $width / $height / $value ) );
			if ( $off < $far ) {
				$far  = $off;
				$best = (string) $name;
			}
		}
		return $best;
	}

	/** Options with a value, within our limits. */
	protected static function options( array $options ): array {
		$limits = array( 'columns' => array( 1, 10 ), 'columns_tablet' => array( 1, 8 ), 'columns_mobile' => array( 1, 6 ), 'gap' => array( 0, 48 ), 'row_height' => array( 60, 480 ) );
		foreach ( $limits as $key => $limit ) {
			if ( isset( $options[ $key ] ) ) {
				$options[ $key ] = is_numeric( $options[ $key ] ) && ( 'gap' === $key || (int) $options[ $key ] > 0 ) ? max( $limit[0], min( $limit[1], (int) $options[ $key ] ) ) : null;
			}
		}
		return array_filter( $options, static fn( $v ) => null !== $v && '' !== $v );
	}

	/**
	 * Photos sorted by a text or a date of theirs.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @return array<int, array<string, mixed>>
	 */
	protected static function sorted( array $items, callable $by, bool $down ): array {
		_prime_post_caches( array_filter( array_map( static fn( $i ) => (int) ( $i['id'] ?? 0 ), $items ) ), false, false );
		$keys = array_map( $by, $items );
		uksort( $items, static fn( $a, $b ) => ( strnatcasecmp( (string) $keys[ $a ], (string) $keys[ $b ] ) ?: 0 ) * ( $down ? -1 : 1 ) ?: $a <=> $b );
		return array_values( $items );
	}
}
