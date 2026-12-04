<?php
/**
 * Every file sent from the panel (photos, videos and audio) goes in a folder of its own,
 * uploads/taselo/gallery/. Your photos: the photos of that folder and those already in a gallery, in a window of
 * the panel, to use a photo again in another gallery. Media of WordPress can show only the files of Taselo Gallery.
 * Nothing is moved or copied: files already in the media library stay where they are.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Yours {

	private const FOLDER = 'taselo/gallery'; // uploads/taselo/<product>: other Taselo plugins get folders of their own
	private const PAGE   = 60;

	public static function register(): void {
		add_filter( 'upload_dir', array( self::class, 'folder' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'ajax_query_attachments_args', array( self::class, 'grid_only' ) );
		add_action( 'restrict_manage_posts', array( self::class, 'list_choice' ) );
		add_action( 'pre_get_posts', array( self::class, 'list_only' ) );
	}

	/** A photo sent from the panel goes in uploads/taselo/gallery/ (with the year and month under it, if the site uses them). */
	public static function folder( array $dirs ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only where the file goes; the upload itself is checked by WordPress.
		if ( ! isset( $_GET['taselo_light'] ) || ! current_user_can( 'upload_files' ) || str_starts_with( (string) $dirs['subdir'], '/' . self::FOLDER ) ) {
			return $dirs;
		}
		$dirs['subdir'] = '/' . self::FOLDER . $dirs['subdir'];
		$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
		$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
		return $dirs;
	}

	public static function routes(): void {
		register_rest_route(
			'taselo/v1',
			'/gallery/yours',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'list' ),
				'permission_callback' => static fn() => current_user_can( Plugin::instance()->capability() ),
			)
		);
	}

	/** @return int[] The files of the folder (photos, videos and audio), newest first. */
	private static function in_folder( string $type = '' ): array {
		global $wpdb;
		return array_map(
			'absint',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one question, on the path WordPress keeps.
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND m.meta_value LIKE %s ORDER BY p.post_date DESC, p.ID DESC",
					$wpdb->esc_like( $type ) . '%',
					$wpdb->esc_like( self::FOLDER . '/' ) . '%'
				)
			)
		);
	}

	/**
	 * What the galleries know: for each photo, the galleries it is in and the names of its categories.
	 *
	 * @return array{galleries: array<string, string>, in: array<int, string[]>, words: array<int, string[]>, order: array<string, int[]>}
	 */
	private static function galleries(): array {
		$store  = Plugin::instance()->store();
		$editor = new Editor( Plugin::instance() );
		$out    = array( 'galleries' => array(), 'in' => array(), 'words' => array(), 'order' => array() );
		foreach ( $store->collections() as $id => $name ) {
			$live  = $store->data( (string) $id );
			$draft = $editor->record( (string) $id )['data']; // what is being changed, not published yet
			$data  = is_array( $draft ) ? $draft : $live;
			if ( 'album' === ( $data['kind'] ?? '' ) ) {
				continue;
			}
			$ids = array_values( array_unique( array_filter( array_map( 'absint', array_merge( Items::photos( $data ), Items::photos( $live ) ) ) ) ) );
			if ( ! $ids ) {
				continue;
			}
			$out['galleries'][ (string) $id ] = (string) $name;
			$out['order'][ (string) $id ]     = $ids;
			$names                            = array();
			foreach ( (array) ( $data['categories'] ?? array() ) as $c ) {
				if ( is_array( $c ) && isset( $c['id'], $c['name'] ) ) {
					$names[ (string) $c['id'] ] = (string) $c['name'];
				}
			}
			foreach ( $ids as $photo ) {
				$out['in'][ $photo ][] = (string) $name;
				foreach ( (array) ( $data['tagged'][ 'i' . $photo ] ?? array() ) as $c ) {
					if ( isset( $names[ (string) $c ] ) ) {
						$out['words'][ $photo ][] = $names[ (string) $c ];
					}
				}
			}
		}
		return $out;
	}

	/** @return int[] Every Taselo Gallery file: the folder's and the photos in a gallery. */
	public static function all(): array {
		return array_values( array_unique( array_merge( self::in_folder(), array_keys( self::galleries()['in'] ) ) ) );
	}

	/** Your photos, a page at a time: of one gallery or all, those that match the words searched. */
	public static function list( \WP_REST_Request $request ): \WP_REST_Response {
		$known   = self::galleries();
		$gallery = sanitize_key( (string) $request->get_param( 'gallery' ) );
		$words   = mb_strtolower( trim( sanitize_text_field( (string) $request->get_param( 'search' ) ) ) );
		$page    = max( 1, absint( $request->get_param( 'page' ) ) );
		if ( '' !== $gallery && isset( $known['order'][ $gallery ] ) ) {
			$ids = $known['order'][ $gallery ];
		} else {
			$used = array_keys( $known['in'] );
			rsort( $used ); // newest first, as the folder
			$ids = array_values( array_unique( array_merge( self::in_folder( 'image/' ), $used ) ) );
		}
		// Only photos still in the media library.
		$ids = array_values(
			array_filter(
				$ids,
				static fn( int $id ): bool => 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id )
			)
		);
		if ( '' !== $words ) {
			$ids = array_values(
				array_filter(
					$ids,
					static function ( int $id ) use ( $known, $words ): bool {
						$text = implode(
							' ',
							array_merge(
								array( get_the_title( $id ), (string) wp_get_attachment_caption( $id ), (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
								$known['words'][ $id ] ?? array()
							)
						);
						return str_contains( mb_strtolower( $text ), $words );
					}
				)
			);
		}
		$editor = new Editor( Plugin::instance() );
		$photos = array();
		foreach ( array_slice( $ids, ( $page - 1 ) * self::PAGE, self::PAGE ) as $id ) {
			$photos[] = $editor->photo( $id ) + array( 'in' => $known['in'][ $id ] ?? array() );
		}
		return new \WP_REST_Response(
			array(
				'photos'    => $photos,
				'total'     => count( $ids ),
				'more'      => count( $ids ) > $page * self::PAGE,
				'galleries' => array_map( static fn( $id, $name ) => array( 'id' => (string) $id, 'name' => $name ), array_keys( $known['galleries'] ), $known['galleries'] ),
			)
		);
	}

	/** Media of WordPress, as a grid: "Only Taselo Gallery files". */
	public static function grid_only( array $query ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- the media grid checks its own request; this only narrows it.
		if ( '1' !== sanitize_key( wp_unslash( $_REQUEST['query']['taselo'] ?? '' ) ) || ! current_user_can( 'upload_files' ) ) {
			return $query;
		}
		return self::narrow( $query );
	}

	/** Media of WordPress, as a list: the same choice next to the others. */
	public static function list_choice( string $type ): void {
		if ( 'attachment' !== $type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which option shows as chosen.
		$on = ! empty( $_GET['taselo'] );
		echo '<label for="taselo-only" class="screen-reader-text">' . esc_html__( 'Taselo Gallery files', 'taselo-gallery' ) . '</label>';
		echo '<select name="taselo" id="taselo-only"><option value="">' . esc_html__( 'All files', 'taselo-gallery' ) . '</option><option value="1"' . selected( $on, true, false ) . '>' . esc_html__( 'Only Taselo Gallery files', 'taselo-gallery' ) . '</option></select>';
	}

	public static function list_only( \WP_Query $query ): void {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only narrows the list.
		if ( ! is_admin() || 'upload.php' !== $pagenow || ! $query->is_main_query() || empty( $_GET['taselo'] ) ) {
			return;
		}
		$query->query_vars = self::narrow( $query->query_vars );
	}

	/** A question about files made to find only those of Taselo Gallery. */
	private static function narrow( array $query ): array {
		$ids               = self::all();
		$query['post__in'] = ! empty( $query['post__in'] ) ? array_values( array_intersect( (array) $query['post__in'], $ids ) ) : $ids;
		$query['post__in'] = $query['post__in'] ? $query['post__in'] : array( 0 );
		return $query;
	}
}
