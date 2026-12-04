<?php
/**
 * Galleries, photos, tags and albums of NextGEN Gallery, which keeps them in tables and folders of its own: the photos
 * are copied to the media library, a few at a time, so a server that stops can go on from there.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tables of another plugin, read once, while importing.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only marks (%s or %d), one for each id.

final class NextGEN extends Source {

	private const FROM = '_taselo_nextgen';

	/** NextGEN's ways to show photos, and ours. */
	protected const LAYOUTS = array(
		'slideshow'      => 'carousel',
		'imagebrowser'   => 'carousel',
		'mosaic'         => 'justified',
		'tile'           => 'justified',
		'masonry'        => 'masonry',
		'filmstrip'      => 'carousel',
		'film'           => 'carousel',
		'sidescroll'     => 'carousel',
		'blog'           => 'grid',
		'thumbnail'      => 'grid',
	);

	public function key(): string {
		return 'nextgen';
	}

	public function name(): string {
		return 'NextGEN';
	}

	public function file(): string {
		return '~/nggallery\.php$~';
	}

	public function is_on(): bool {
		return defined( 'NGG_PLUGIN_VERSION' );
	}

	public function tags(): array {
		return array( 'imagely', 'ngg', 'ngg_images', 'nggallery', 'nggalbum', 'imagebrowser', 'singlepic' ); // Its blocks leave [imagely] or [ngg] in the page.
	}

	public function shared_tags(): array {
		return array( 'album', 'slideshow' );
	}

	public function words(): array {
		return array(
			'intro' => __( 'Choose what to bring here. Photos are copied to the media library with their titles, descriptions and tags. Nothing changes in NextGEN.', 'taselo-gallery' ),
			'not'   => __( 'Albums become folders of the panel, with their galleries. An album inside another becomes one: its galleries join those of the album that holds it.', 'taselo-gallery' ),
			'off'   => __( 'the pages with its shortcodes and blocks', 'taselo-gallery' ),
		);
	}

	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'ngg_' . $name;
	}

	private static function has( string $name ): bool {
		global $wpdb;
		$table = self::table( $name );
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	public function found(): bool {
		return self::has( 'gallery' ) && self::has( 'pictures' );
	}

	public function full(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT galleryid FROM %i', self::table( 'pictures' ) ) ) );
	}

	/* What there is ------------------------------------------------------------------ */

	public function galleries(): array {
		global $wpdb;
		$here   = $this->whole();
		$begun  = $this->map( 'g' );
		$counts = $wpdb->get_results( $wpdb->prepare( 'SELECT galleryid, SUM(exclude = 0) AS shown, SUM(exclude <> 0) AS hidden FROM %i GROUP BY galleryid', self::table( 'pictures' ) ), OBJECT_K );
		$list   = array();
		foreach ( $this->rows() as $row ) {
			$gid   = (int) $row->gid;
			$shown = (int) ( $counts[ $gid ]->shown ?? 0 );
			if ( $shown ) {
				$list[] = array(
					'id'      => $gid,
					'name'    => self::plain( $row->title ?: $row->name ),
					'count'   => $shown,
					'hidden'  => (int) ( $counts[ $gid ]->hidden ?? 0 ),
					'private' => ! empty( $row->is_private ),
					'other'   => '',
					'here'    => in_array( $gid, $here, true ),
					'begun'   => isset( $begun[ $gid ] ),
				);
			}
		}
		return $list;
	}

	/** An album of NextGEN has no author: it is for who edits the posts of others. */
	public function albums(): array {
		$albums = array();
		foreach ( self::may( 0 ) ? $this->album_rows() : array() as $row ) {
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
		return array_values( array_filter( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY gid', self::table( 'gallery' ) ) ), static fn( $row ) => self::may( (int) ( $row->author ?? 0 ) ) ) );
	}

	private function row( int $gid ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE gid = %d', self::table( 'gallery' ), $gid ) );
	}

	/** @return array<int, object> */
	private function album_rows(): array {
		global $wpdb;
		return self::has( 'album' ) ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', self::table( 'album' ) ) ) : array();
	}

	/**
	 * The galleries of an album. Those of the albums inside it are with them.
	 *
	 * @param array<int, bool> $seen Albums already looked into: one could be inside itself.
	 * @return int[]
	 */
	private function inside( int $album, array $seen = array() ): array {
		foreach ( isset( $seen[ $album ] ) ? array() : $this->album_rows() as $row ) {
			if ( (int) $row->id !== $album ) {
				continue;
			}
			$seen[ $album ] = true;
			$ids            = array();
			foreach ( self::unpack( (string) $row->sortorder ) as $item ) {
				$item = is_scalar( $item ) ? (string) $item : '';
				$ids  = array_merge( $ids, preg_match( '~^a(\d+)$~', $item, $m ) ? $this->inside( (int) $m[1], $seen ) : array_filter( array( (int) $item ) ) );
			}
			return array_values( array_unique( $ids ) );
		}
		return array();
	}

	/**
	 * NextGEN keeps lists as PHP text, or as JSON inside base64.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function unpack( string $value ): array {
		if ( is_serialized( $value ) ) {
			$list = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- NextGEN's format, no objects.
			return is_array( $list ) ? $list : array();
		}
		$list = json_decode( $value, true ) ?? json_decode( (string) base64_decode( $value, true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- NextGEN's format.
		return is_array( $list ) ? $list : array();
	}

	/** Words as a person wrote them: NextGEN keeps slashes and entities. */
	private static function plain( ?string $text ): string {
		return trim( sanitize_textarea_field( html_entity_decode( wp_unslash( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/* Photos --------------------------------------------------------------------------- */

	/** Copies the photos of a gallery for some seconds, and says where it has got to. */
	public function photos( int $gid, int $after ): array {
		global $wpdb;
		$row = $this->row( $gid );
		if ( ! $row || ! self::may( (int) ( $row->author ?? 0 ) ) ) {
			return array( 'after' => $after, 'done' => 0, 'missing' => array(), 'kept' => array(), 'end' => true );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$start   = microtime( true );
		$list    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE galleryid = %d AND pid > %d ORDER BY pid LIMIT 50', self::table( 'pictures' ), $gid, $after ) );
		$here    = self::copies( array_map( static fn( $p ) => (int) $p->pid, $list ) );
		$missing = array();
		$done    = 0;
		foreach ( $list as $p ) {
			if ( $done && microtime( true ) - $start > 6 ) {
				return array( 'after' => $after, 'done' => $done, 'missing' => $missing, 'kept' => array(), 'end' => false );
			}
			$pid = (int) $p->pid;
			if ( ! isset( $here[ $pid ] ) ) {
				$why = $this->copy( $row, $p );
				if ( '' !== $why ) {
					$missing[] = array( (string) $p->filename, $why );
				}
			}
			$after = $pid;
			++$done;
		}
		return array( 'after' => $after, 'done' => $done, 'missing' => $missing, 'kept' => array(), 'end' => count( $list ) < 50 );
	}

	/** Copies a photo to the media library. Returns why it could not, or nothing. */
	private function copy( object $row, object $p ): string {
		$file = self::place( (string) $row->path, (string) $p->filename );
		if ( '' === $file ) {
			return __( 'The file is not there any more.', 'taselo-gallery' );
		}
		$temp = wp_tempnam( $p->filename );
		if ( ! $temp || ! copy( $file, $temp ) ) {
			return __( 'It could not be copied: the disk may be full.', 'taselo-gallery' );
		}
		$name  = self::plain( $p->alttext );
		$plain = pathinfo( (string) $p->filename, PATHINFO_FILENAME );
		$post  = array(
			'post_title'   => wp_slash( '' !== $name ? $name : $plain ),
			'post_excerpt' => wp_slash( self::plain( $p->description ) ),
			'post_content' => '',
		);
		if ( preg_match( '~^(?!0000)\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$~', (string) $p->imagedate ) && strtotime( $p->imagedate ) < time() ) {
			$post['post_date'] = $p->imagedate;
		}
		$id = media_handle_sideload( array( 'name' => (string) $p->filename, 'tmp_name' => $temp ), 0, null, $post );
		if ( is_wp_error( $id ) ) {
			if ( is_file( $temp ) ) {
				wp_delete_file( $temp );
			}
			return $id->get_error_message();
		}
		// NextGEN writes the name of the file when nobody describes the photo: that describes nothing.
		if ( '' !== $name && sanitize_title( $name ) !== sanitize_title( $plain ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $name ) );
		}
		update_post_meta( $id, self::FROM, (int) $p->pid );
		return '';
	}

	/** Where a photo is. Never outside this site's folders. */
	private static function place( string $path, string $name ): string {
		$path = trim( wp_normalize_path( $path ), '/' );
		if ( ! preg_match( '~\.(jpe?g|png|gif|webp|avif)$~i', $name ) || wp_basename( $name ) !== $name ) {
			return '';
		}
		foreach ( array( ABSPATH, WP_CONTENT_DIR, dirname( WP_CONTENT_DIR ) ) as $root ) {
			$root = trailingslashit( wp_normalize_path( (string) realpath( $root ) ) );
			$file = wp_normalize_path( (string) realpath( $root . $path . '/' . $name ) );
			if ( '/' !== $root && str_starts_with( $file, $root ) && is_file( $file ) ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Photos already copied: NextGEN's id => attachment.
	 *
	 * @param int[] $pids
	 * @return array<int, int>
	 */
	private static function copies( array $pids ): array {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( $pids, 500 ) as $some ) {
			$marks = implode( ',', array_fill( 0, count( $some ), '%s' ) );
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS pid, m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment' AND p.post_status <> 'trash' WHERE m.meta_key = %s AND m.meta_value IN ($marks) ORDER BY m.post_id DESC", self::FROM, ...array_map( 'strval', $some ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- one mark for each id.
			foreach ( $found as $f ) {
				$out[ (int) $f->pid ] = (int) $f->post_id;
			}
		}
		return $out;
	}

	/* Galleries and albums --------------------------------------------------------------- */

	public function pack( int $id, int $upto ): ?array {
		global $wpdb;
		$row = $this->row( $id );
		if ( ! $row || ! self::may( (int) ( $row->author ?? 0 ) ) ) {
			return null;
		}
		$opts   = (array) get_option( 'ngg_options', array() );
		$by     = in_array( $opts['galSort'] ?? '', array( 'pid', 'imagedate', 'alttext', 'filename' ), true ) ? $opts['galSort'] : 'sortorder';
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT pid, exclude FROM %i WHERE galleryid = %d ORDER BY %i, pid', self::table( 'pictures' ), $id, $by ) );
		$pids   = array_map( static fn( $r ) => (int) $r->pid, $rows );
		// Hidden in NextGEN ("exclude"): they come in hidden, in the gallery but not on the site.
		$off    = array_map( static fn( $r ) => (int) $r->pid, array_filter( $rows, static fn( $r ) => (int) $r->exclude ) );
		$pids   = 'DESC' === strtoupper( (string) ( $opts['galSortDir'] ?? '' ) ) ? array_reverse( $pids ) : $pids;
		$here   = self::copies( $pids );
		$images = array_values( array_filter( array_map( static fn( $pid ) => $here[ $pid ] ?? 0, $pids ) ) );
		return array(
			'name'     => self::plain( $row->title ?: $row->name ),
			'names'    => array(),
			'items'    => Items::of_photos( $images ),
			'links'    => array(),
			'hidden'   => array_values( array_filter( array_map( static fn( $pid ) => isset( $here[ $pid ] ) ? 'i' . $here[ $pid ] : '', $off ) ) ),
			'tags'     => fn( array $added ) => $this->photo_tags( array_intersect( $here, $added ) ),
			'left'     => array(),
			'first'    => array(
				'layout'  => self::layout( (string) ( $row->display_type ?? '' ) ) ?: 'grid',
				'cover'   => $here[ (int) $row->previewpic ] ?? 0,
				'filters' => false, // The page had no filters.
			),
		);
	}

	/**
	 * NextGEN's tags become categories.
	 *
	 * @param array<int, int> $here NextGEN's id => attachment.
	 * @return array<string, mixed>
	 */
	private function photo_tags( array $here ): array {
		global $wpdb;
		$categories = array();
		$tagged     = array();
		foreach ( array_chunk( array_keys( $here ), 500 ) as $some ) {
			$marks = implode( ',', array_fill( 0, count( $some ), '%d' ) );
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT r.object_id, t.term_id, t.name FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id AND x.taxonomy = 'ngg_tag' JOIN {$wpdb->terms} t ON t.term_id = x.term_id WHERE r.object_id IN ($marks) ORDER BY t.name", ...$some ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- one mark for each id.
			foreach ( $found as $f ) {
				$key                = 't' . (int) $f->term_id;
				$categories[ $key ] = array(
					'id'   => $key,
					'name' => self::plain( $f->name ),
				);
				$tagged[ 'i' . $here[ (int) $f->object_id ] ][] = $key;
			}
		}
		return $categories ? array( 'categories' => array_values( $categories ), 'tagged' => $tagged ) : array();
	}

	public function album( int $id ): ?array {
		foreach ( self::may( 0 ) ? $this->album_rows() : array() as $row ) {
			if ( (int) $row->id === $id ) {
				return array(
					'name'  => self::plain( $row->name ),
					'items' => $this->inside( $id ),
					'cover' => self::copies( array( (int) $row->previewpic ) )[ (int) $row->previewpic ] ?? 0,
					'names' => array(),
				);
			}
		}
		return null;
	}

	/* The pages that already show NextGEN's galleries ------------------------------------- */

	public function asks( string $tag, array $atts ): array {
		$source = strtolower( (string) ( $atts['src'] ?? $atts['source'] ?? '' ) );
		// Since NextGEN 4: [imagely id="1"] for a gallery and [imagely album="1"] for an album.
		$album  = in_array( $tag, array( 'nggalbum', 'album' ), true ) || str_starts_with( $source, 'album' ) || isset( $atts['album_ids'] ) || ( 'imagely' === $tag && isset( $atts['album'] ) );
		return array(
			'kind'   => preg_match( '~^(image|tag)~', $source ) ? '' : ( $album ? 'a' : 'g' ), // Numbers of photos or tags are not numbers of galleries.
			'ids'    => self::numbers( $atts['ids'] ?? $atts['container_ids'] ?? $atts['gallery_ids'] ?? $atts['album_ids'] ?? ( 'imagely' === $tag ? $atts['album'] ?? null : null ) ?? $atts['id'] ?? '' ),
			'layout' => $album ? '' : self::layout( strtolower( (string) ( $atts['display'] ?? $atts['display_type'] ?? ( in_array( $tag, array( 'slideshow', 'imagebrowser' ), true ) ? $tag : '' ) ) ) ),
		);
	}

	/** A private gallery was only for the people with its password: the pages do not show it. */
	public function open( int $id ): bool {
		return ! $this->found() || empty( $this->row( $id )->is_private );
	}

	public function special( string $tag, array $atts, string $content ): ?string {
		return 'singlepic' === $tag ? $this->single( $atts, (int) ( self::numbers( $atts['ids'] ?? $atts['id'] ?? '' )[0] ?? 0 ), $content ) : null;
	}

	/** One photo in a page. @param array<string, string> $atts */
	private function single( array $atts, int $pid, string $content ): string {
		$id = $pid ? ( self::copies( array( $pid ) )[ $pid ] ?? 0 ) : 0;
		if ( ! $id ) {
			return '';
		}
		$side = in_array( $atts['float'] ?? '', array( 'left', 'right', 'center' ), true ) ? $atts['float'] : '';
		$wide = absint( $atts['w'] ?? 0 );
		$img  = wp_get_attachment_image( $id, $wide ? array( $wide, absint( $atts['h'] ?? 0 ) ?: 9999 ) : 'large' );
		$link = esc_url( (string) ( $atts['link'] ?? '' ) );
		$text = '' !== trim( $content ) ? $content : wp_get_attachment_caption( $id );
		return '<figure class="wp-block-image' . ( $side ? ' align' . esc_attr( $side ) : '' ) . '">' . ( $link ? '<a href="' . $link . '">' . $img . '</a>' : $img ) . ( '' !== (string) $text ? '<figcaption>' . wp_kses_post( $text ) . '</figcaption>' : '' ) . '</figure>';
	}
}
