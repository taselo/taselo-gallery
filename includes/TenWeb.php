<?php
/**
 * Galleries, photos, tags and albums of Photo Gallery by 10Web, which keeps them in tables of its own and its photos in
 * a folder of its own (uploads/photo-gallery): the photos are copied to the media library, a few at a time, so a
 * server that stops can go on from there. Its YouTube, Vimeo and Dailymotion videos come as videos, with their cover.
 *
 * Its block keeps its shortcode in the page: [Best_Wordpress_Gallery id="3"], where 3 is a line of its table of
 * shortcodes, which says which gallery or album, and how.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tables of another plugin, read once, while importing.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only marks (%s or %d), one for each id.

final class TenWeb extends Source {

	private const FROM = '_taselo_tenweb';

	/** Its ways to show a gallery, and ours. The longer names first: thumbnails_masonry is not thumbnails. */
	protected const LAYOUTS = array(
		'masonry'       => 'masonry',
		'mosaic'        => 'justified',
		'slideshow'     => 'carousel',
		'image_browser' => 'carousel',
		'carousel'      => 'carousel',
		'blog_style'    => 'grid',
		'thumbnails'    => 'grid',
	);

	/** Videos that come as videos: the address of the video is kept as it was given. */
	private const VIDEOS = array( 'EMBED_OEMBED_YOUTUBE_VIDEO', 'EMBED_OEMBED_VIMEO_VIDEO', 'EMBED_OEMBED_DAILYMOTION_VIDEO' );

	/** @var array<int, array<string, string>>|null Its shortcodes: number => what each asks for. */
	private ?array $shortcodes = null;

	public function key(): string {
		return 'tenweb';
	}

	public function name(): string {
		return 'Photo Gallery by 10Web';
	}

	public function file(): string {
		return '~/photo-gallery/photo-gallery\.php$~';
	}

	public function is_on(): bool {
		return function_exists( 'BWG' ) || class_exists( '\BWG', false );
	}

	public function tags(): array {
		return array( 'Best_Wordpress_Gallery' ); // Its block leaves this shortcode in the page.
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose what to bring here. Photos are copied to the media library with their titles, descriptions, links and tags; YouTube, Vimeo and Dailymotion videos come as videos. Nothing changes in Photo Gallery.', 'taselo-gallery' ),
			'not'   => __( 'Not imported: themes, comments, ratings, watermarks, and photos or posts from Instagram, Facebook or Flickr. Albums become folders of the panel, with their galleries; an album inside another becomes one.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and blocks', 'taselo-gallery' ),
		);
	}

	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'bwg_' . $name;
	}

	private static function has( string $name ): bool {
		global $wpdb;
		$table = self::table( $name );
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	public function found(): bool {
		return self::has( 'gallery' ) && self::has( 'image' );
	}

	/** Galleries with photos of their own; not those that show Instagram or Facebook. */
	public function full(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT i.gallery_id FROM %i i JOIN %i g ON g.id = i.gallery_id WHERE g.gallery_type IN ('', 'gallery')", self::table( 'image' ), self::table( 'gallery' ) ) ) );
	}

	/* What there is ------------------------------------------------------------------ */

	public function galleries(): array {
		global $wpdb;
		$here   = $this->whole();
		$begun  = $this->map( 'g' );
		$counts = $wpdb->get_results( $wpdb->prepare( 'SELECT gallery_id, SUM(published = 1) AS shown, SUM(published <> 1) AS hidden FROM %i GROUP BY gallery_id', self::table( 'image' ) ), OBJECT_K );
		$list   = array();
		foreach ( $this->rows() as $row ) {
			$gid   = (int) $row->id;
			$shown = (int) ( $counts[ $gid ]->shown ?? 0 );
			$own   = self::own( $row );
			if ( $shown || ! $own ) {
				$list[] = array(
					'id'      => $gid,
					'name'    => self::plain( $row->name ),
					'count'   => $shown,
					'hidden'  => (int) ( $counts[ $gid ]->hidden ?? 0 ),
					'private' => 1 !== (int) $row->published,
					'other'   => $own ? '' : __( 'Its photos come from somewhere else: it cannot be imported.', 'taselo-gallery' ),
					'here'    => in_array( $gid, $here, true ),
					'begun'   => isset( $begun[ $gid ] ),
				);
			}
		}
		return $list;
	}

	/** A gallery with photos of its own, not one that shows Instagram or Facebook. */
	private static function own( object $row ): bool {
		return in_array( (string) ( $row->gallery_type ?? '' ), array( '', 'gallery' ), true );
	}

	public function albums(): array {
		$albums = array();
		foreach ( $this->album_rows() as $row ) {
			$albums[] = array(
				'id'    => (int) $row->id,
				'name'  => self::plain( $row->name ),
				'items' => $this->inside( (int) $row->id ),
			);
		}
		return $albums;
	}

	/** @return array<int, object> */
	private function rows(): array {
		global $wpdb;
		return array_values( array_filter( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY `order`, id', self::table( 'gallery' ) ) ), static fn( $row ) => self::may( (int) $row->author ) ) );
	}

	private function row( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'gallery' ), $id ) );
	}

	/** @return array<int, object> */
	private function album_rows(): array {
		global $wpdb;
		return self::has( 'album' ) ? array_values( array_filter( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY `order`, id', self::table( 'album' ) ) ), static fn( $row ) => self::may( (int) $row->author ) ) ) : array();
	}

	/**
	 * The galleries of an album, in their order. Those of the albums inside it are with them.
	 *
	 * @param array<int, bool> $seen Albums already looked into: one could be inside itself.
	 * @return int[]
	 */
	private function inside( int $album, array $seen = array() ): array {
		global $wpdb;
		if ( isset( $seen[ $album ] ) || ! self::has( 'album_gallery' ) ) {
			return array();
		}
		$seen[ $album ] = true;
		$ids            = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT is_album, alb_gal_id FROM %i WHERE album_id = %d ORDER BY `order`, id', self::table( 'album_gallery' ), $album ) ) as $one ) {
			$ids = array_merge( $ids, (int) $one->is_album ? $this->inside( (int) $one->alb_gal_id, $seen ) : array( (int) $one->alb_gal_id ) );
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/** Words as a person wrote them: Photo Gallery keeps entities. */
	private static function plain( ?string $text ): string {
		return trim( sanitize_textarea_field( html_entity_decode( wp_unslash( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** An address of its folder, without the ?bwg= it adds to new versions of a file. */
	private static function bare( string $url ): string {
		return (string) preg_replace( '~\?bwg=\d*$~', '', html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) );
	}

	/* Photos --------------------------------------------------------------------------- */

	/** Copies the photos of a gallery for some seconds, and says where it has got to. */
	public function photos( int $gid, int $after ): array {
		global $wpdb;
		$row = $this->row( $gid );
		if ( ! $row || ! self::may( (int) $row->author ) || ! self::own( $row ) ) {
			return array( 'after' => $after, 'done' => 0, 'missing' => array(), 'kept' => array(), 'end' => true );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$start   = microtime( true );
		$list    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE gallery_id = %d AND id > %d ORDER BY id LIMIT 50', self::table( 'image' ), $gid, $after ) );
		$here    = self::copies( array_map( static fn( $p ) => (int) $p->id, $list ) );
		$missing = array();
		$done    = 0;
		foreach ( $list as $p ) {
			if ( $done && microtime( true ) - $start > 6 ) {
				return array( 'after' => $after, 'done' => $done, 'missing' => $missing, 'kept' => array(), 'end' => false );
			}
			$id = (int) $p->id;
			if ( ! isset( $here[ $id ] ) ) {
				$why = self::is_video( $p ) ? self::cover( $p ) : $this->copy( $p );
				if ( '' !== $why ) {
					$missing[] = array( self::called( $p ), $why );
				}
			}
			$after = $id;
			++$done;
		}
		return array( 'after' => $after, 'done' => $done, 'missing' => $missing, 'kept' => array(), 'end' => count( $list ) < 50 );
	}

	private static function is_video( object $p ): bool {
		return in_array( (string) $p->filetype, self::VIDEOS, true ) && '' !== esc_url_raw( (string) $p->image_url );
	}

	/** Not a file of its folder, nor a video: a post or photo of Instagram, Facebook or Flickr. */
	private static function is_elsewhere( object $p ): bool {
		return str_starts_with( (string) $p->filetype, 'EMBED_' ) && ! self::is_video( $p );
	}

	/** How the owner knows a photo in a list. */
	private static function called( object $p ): string {
		$name = self::plain( $p->alt );
		return '' !== $name ? $name : wp_basename( self::bare( (string) ( $p->filename ?: $p->image_url ) ) );
	}

	/** Copies a photo to the media library. Returns why it could not, or nothing. */
	private function copy( object $p ): string {
		if ( self::is_elsewhere( $p ) ) {
			return __( 'It is on Instagram, Facebook or Flickr: only photos and videos of the gallery itself come.', 'taselo-gallery' );
		}
		$file = self::place( self::bare( (string) $p->image_url ) );
		if ( '' === $file ) {
			return preg_match( '~^https?://~i', (string) $p->image_url ) ? __( 'It is on another site: only the photos of this site are copied.', 'taselo-gallery' ) : __( 'The file is not there any more.', 'taselo-gallery' );
		}
		$temp = wp_tempnam( wp_basename( $file ) );
		if ( ! $temp || ! copy( $file, $temp ) ) {
			return __( 'It could not be copied: the disk may be full.', 'taselo-gallery' );
		}
		$name  = self::plain( $p->alt );
		$plain = pathinfo( $file, PATHINFO_FILENAME );
		$post  = array(
			'post_title'   => wp_slash( '' !== $name ? $name : $plain ),
			'post_excerpt' => wp_slash( self::plain( $p->description ) ),
			'post_content' => '',
		);
		if ( preg_match( '~^(?!0000)\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$~', (string) $p->date ) && strtotime( $p->date ) < time() ) {
			$post['post_date'] = $p->date;
		}
		$id = media_handle_sideload( array( 'name' => wp_basename( $file ), 'tmp_name' => $temp ), 0, null, $post );
		if ( is_wp_error( $id ) ) {
			if ( is_file( $temp ) ) {
				wp_delete_file( $temp );
			}
			return $id->get_error_message();
		}
		// Its alt text is the name of the file when nobody wrote one: that describes nothing.
		if ( '' !== $name && sanitize_title( $name ) !== sanitize_title( $plain ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $name ) );
		}
		update_post_meta( $id, self::FROM, (int) $p->id );
		return '';
	}

	/** The cover of a video, from the site of the video. Without it the video still comes. */
	private static function cover( object $p ): string {
		$thumb = esc_url_raw( self::bare( (string) $p->thumb_url ) );
		if ( '' === $thumb || ! preg_match( '~^https?://~i', $thumb ) ) {
			return '';
		}
		$temp = download_url( $thumb, 15 );
		if ( is_wp_error( $temp ) ) {
			return '';
		}
		$ext = strtolower( (string) pathinfo( (string) wp_parse_url( $thumb, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		$id  = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( 'video-' . $p->id ) . '.' . ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ? $ext : 'jpg' ),
				'tmp_name' => $temp,
			),
			0,
			null,
			array( 'post_title' => wp_slash( self::called( $p ) ) )
		);
		if ( is_wp_error( $id ) ) {
			if ( is_file( $temp ) ) {
				wp_delete_file( $temp );
			}
			return '';
		}
		update_post_meta( $id, self::FROM, (int) $p->id );
		return '';
	}

	/** Its folder, as Photo Gallery has it: in uploads, or in another folder chosen in its options. */
	private static function folder(): string {
		$options = json_decode( (string) get_option( 'wd_bwg_options', '' ), true );
		$dir     = is_array( $options ) && is_string( $options['images_directory'] ?? null ) ? trim( $options['images_directory'], '/' ) : 'wp-content/uploads';
		return 'wp-content/uploads' === $dir ? wp_upload_dir( null, false )['basedir'] . '/photo-gallery' : ABSPATH . $dir . '/photo-gallery';
	}

	/** Where a photo is: its original when it kept one. Never outside its folder. */
	private static function place( string $url ): string {
		if ( '' === $url || preg_match( '~^[a-z]+://~i', $url ) || ! preg_match( '~\.(jpe?g|png|gif|webp|avif)$~i', $url ) ) {
			return '';
		}
		$root = trailingslashit( wp_normalize_path( (string) realpath( self::folder() ) ) );
		$path = '/' . ltrim( wp_normalize_path( rawurldecode( $url ) ), '/' );
		foreach ( array( dirname( $path ) . '/.original/' . wp_basename( $path ), $path ) as $one ) {
			$file = wp_normalize_path( (string) realpath( $root . ltrim( $one, '/' ) ) );
			if ( '/' !== $root && str_starts_with( $file, $root ) && is_file( $file ) ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Photos already copied, and covers of videos: its id => attachment.
	 *
	 * @param int[] $ids
	 * @return array<int, int>
	 */
	private static function copies( array $ids ): array {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( $ids, 500 ) as $some ) {
			$marks = implode( ',', array_fill( 0, count( $some ), '%s' ) );
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS id, m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment' AND p.post_status <> 'trash' WHERE m.meta_key = %s AND m.meta_value IN ($marks) ORDER BY m.post_id DESC", self::FROM, ...array_map( 'strval', $some ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- one mark for each id.
			foreach ( $found as $f ) {
				$out[ (int) $f->id ] = (int) $f->post_id;
			}
		}
		return $out;
	}

	/** The photo a gallery or an album shows on its cover, if it has come. */
	private function preview( string $thumb ): int {
		global $wpdb;
		$thumb = self::bare( $thumb );
		if ( '' === $thumb ) {
			return 0;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE thumb_url = %s OR thumb_url LIKE %s ORDER BY id LIMIT 1', self::table( 'image' ), $thumb, $wpdb->esc_like( $thumb ) . '?bwg=%' ) );
		return $id ? ( self::copies( array( $id ) )[ $id ] ?? 0 ) : 0;
	}

	/* Galleries and albums --------------------------------------------------------------- */

	public function pack( int $id, int $upto ): ?array {
		global $wpdb;
		$row = $this->row( $id );
		if ( ! $row || ! self::may( (int) $row->author ) || ! self::own( $row ) ) {
			return null;
		}
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE gallery_id = %d ORDER BY `order`, id', self::table( 'image' ), $id ) );
		$here   = self::copies( array_map( static fn( $r ) => (int) $r->id, $rows ) );
		$items  = array();
		$links  = array();
		$hidden = array();
		$away   = 0;
		foreach ( $rows as $r ) {
			$rid = (int) $r->id;
			if ( self::is_video( $r ) ) {
				$url  = esc_url_raw( (string) $r->image_url );
				$item = array(
					'kind'    => Items::file_kind( $url ),
					'id'      => 'w' . $rid,
					'url'     => $url,
					'poster'  => $here[ $rid ] ?? 0,
					'caption' => mb_substr( self::plain( '' !== trim( (string) $r->alt ) ? $r->alt : $r->description ), 0, 200 ),
				);
			} elseif ( isset( $here[ $rid ] ) ) {
				$item = array(
					'kind' => 'photo',
					'id'   => $here[ $rid ],
				);
				$link = esc_url_raw( trim( (string) $r->redirect_url ) );
				if ( '' !== $link ) {
					$links[ $here[ $rid ] ] = array(
						'url' => $link,
						'new' => false,
					);
				}
			} else {
				$away += self::is_elsewhere( $r ) ? 1 : 0;
				continue;
			}
			$items[] = $item;
			// Not published there: here it is in the gallery, hidden.
			if ( 1 !== (int) $r->published ) {
				$hidden[] = Items::key( $item );
			}
		}
		$left = array();
		if ( $away ) {
			/* translators: %d: number of photos and posts. */
			$left[] = sprintf( __( 'photos and posts from Instagram, Facebook or Flickr: %d', 'taselo-gallery' ), $away );
		}
		return array(
			'name'   => self::plain( $row->name ),
			'names'  => array(),
			'items'  => $items,
			'links'  => $links,
			'hidden' => $hidden,
			'tags'   => fn( array $added ) => $this->photo_tags( $id, array_intersect( $here, $added ) ),
			'left'   => $left,
			'first'  => array(
				'layout'  => $this->shown_as( $id ) ?: 'grid',
				'cover'   => $this->preview( (string) $row->preview_image ),
				'filters' => false, // The page had no filters.
			),
		);
	}

	/**
	 * Its tags become categories.
	 *
	 * @param array<int, int> $here Its id => attachment.
	 * @return array<string, mixed>
	 */
	private function photo_tags( int $gid, array $here ): array {
		global $wpdb;
		if ( ! $here || ! self::has( 'image_tag' ) ) {
			return array();
		}
		$categories = array();
		$tagged     = array();
		foreach ( array_chunk( array_keys( $here ), 500 ) as $some ) {
			$marks = implode( ',', array_fill( 0, count( $some ), '%d' ) );
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT r.image_id, t.term_id, t.name FROM %i r JOIN {$wpdb->terms} t ON t.term_id = r.tag_id WHERE r.gallery_id = %d AND r.image_id IN ($marks) ORDER BY t.name", self::table( 'image_tag' ), $gid, ...$some ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- one mark for each id.
			foreach ( $found as $f ) {
				$key                = 't' . (int) $f->term_id;
				$categories[ $key ] = array(
					'id'   => $key,
					'name' => self::plain( $f->name ),
				);
				$tagged[ 'i' . $here[ (int) $f->image_id ] ][] = $key;
			}
		}
		return $categories ? array( 'categories' => array_values( $categories ), 'tagged' => $tagged ) : array();
	}

	public function album( int $id ): ?array {
		foreach ( $this->album_rows() as $row ) {
			if ( (int) $row->id === $id ) {
				return array(
					'name'  => self::plain( $row->name ),
					'items' => $this->inside( $id ),
					'cover' => $this->preview( (string) $row->preview_image ),
					'names' => array(),
				);
			}
		}
		return null;
	}

	/* The pages that already show its galleries ------------------------------------------ */

	/**
	 * Its shortcodes, as it reads them: gallery_type="thumbnails" gallery_id="2" …
	 *
	 * @return array<string, string>
	 */
	private function shortcode( int $id ): array {
		global $wpdb;
		if ( null === $this->shortcodes ) {
			$this->shortcodes = array();
			foreach ( self::has( 'shortcode' ) ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, tagtext FROM %i', self::table( 'shortcode' ) ) ) : array() as $one ) {
				$atts                                  = shortcode_parse_atts( (string) $one->tagtext );
				$this->shortcodes[ (int) $one->id ] = is_array( $atts ) ? array_change_key_case( array_map( 'strval', array_filter( $atts, 'is_scalar' ) ) ) : array();
			}
		}
		return $this->shortcodes[ $id ] ?? array();
	}

	/** How a page showed this gallery, by its first shortcode that does. */
	private function shown_as( int $gid ): string {
		$this->shortcode( 0 );
		foreach ( (array) $this->shortcodes as $atts ) {
			if ( absint( $atts['gallery_id'] ?? 0 ) === $gid && ! str_starts_with( (string) ( $atts['gallery_type'] ?? '' ), 'album' ) ) {
				return self::layout( (string) ( $atts['gallery_type'] ?? '' ) );
			}
		}
		return '';
	}

	public function asks( string $tag, array $atts ): array {
		// Its block and its button write the number of a line of its table; what is written in the page comes first.
		$atts  = array_replace( isset( $atts['id'] ) ? $this->shortcode( absint( $atts['id'] ) ) : array(), $atts );
		$type  = strtolower( (string) ( $atts['gallery_type'] ?? '' ) );
		$album = str_starts_with( $type, 'album' );
		$id    = absint( $album ? $atts['album_id'] ?? 0 : $atts['gallery_id'] ?? 0 );
		return array(
			// Photos with a tag, from every gallery (gallery_id 0), are not a gallery.
			'kind'   => $id ? ( $album ? 'a' : 'g' ) : '',
			'ids'    => array_filter( array( $id ) ),
			'layout' => $album ? '' : self::layout( $type ),
		);
	}

	/** An album shows what it holds; a gallery that was not published there was not on the site. */
	public function ours( array $asked ): array {
		if ( 'a' !== $asked['kind'] ) {
			return parent::ours( $asked );
		}
		$here = $this->map( 'a' );
		return array_values( array_filter( array_map( static fn( $id ) => $here[ absint( $id ) ] ?? '', $asked['ids'] ) ) );
	}

	/** A gallery that was not published there was not on the site: the pages do not show it. */
	public function open( int $id ): bool {
		return ! $this->found() || 1 === (int) ( $this->row( $id )->published ?? 1 );
	}
}
