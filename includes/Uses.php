<?php
/**
 * Where each gallery is: the pages and posts that show it (block, shortcode, Elementor), for the list of the galleries.
 * Found once and kept until a page changes.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Uses {

	private const KEPT = 'taselo_gallery_uses_2'; // _2: each page keeps its id, to show it only to who may open it

	public static function register(): void {
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( self::class, 'forget' ) );
		}
	}

	public static function forget( $number = 0 ): void {
		if ( ! wp_is_post_revision( $number ) ) { // a revision shows nothing
			delete_transient( self::KEPT );
		}
	}

	/** @return array<string, array<int, array{title: string, edit: string, status: string}>> Gallery => its pages. */
	public static function map( Plugin $plugin ): array {
		$kept = get_transient( self::KEPT );
		$kept = is_array( $kept ) ? $kept : self::all( $plugin );
		// The list is the same for everybody: each person sees only the pages they may open.
		$out = array();
		foreach ( $kept as $gallery => $pages ) {
			$pages = array_values( array_filter( (array) $pages, static fn( $page ): bool => is_array( $page ) && ( '' === ( $page['status'] ?? '' ) || current_user_can( 'edit_post', (int) ( $page['id'] ?? 0 ) ) ) ) );
			if ( $pages ) {
				$out[ $gallery ] = array_map( static fn( array $page ): array => array( 'title' => (string) $page['title'], 'edit' => (string) $page['edit'], 'status' => (string) $page['status'] ), $pages );
			}
		}
		return $out;
	}

	/** @return array<string, array<int, array{id: int, title: string, edit: string, status: string}>> Every page, for everybody. */
	private static function all( Plugin $plugin ): array {
		global $wpdb;
		$like  = static fn( string $text ): string => '%' . $wpdb->esc_like( $text ) . '%';
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one question, kept in a transient.
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'nav_menu_item' ) AND post_status IN ( 'publish', 'draft', 'future', 'private', 'pending' ) AND ( post_content LIKE %s OR post_content LIKE %s ) LIMIT 500",
				$like( '<!-- wp:taselo/gallery' ),
				$like( '[taselo_gallery' )
			)
		);
		$more  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the same, for Elementor.
			$wpdb->prepare(
				"SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND p.post_status IN ( 'publish', 'draft', 'future', 'private', 'pending' ) AND m.meta_value LIKE %s LIMIT 500",
				$like( 'taselo' )
			)
		);
		$find  = new Sitemaps( $plugin );
		$out   = array();
		foreach ( array_unique( array_map( 'absint', array_merge( $ids, $more ) ) ) as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$found = $find->galleries( $post );
			if ( in_array( $id, array_map( 'absint', $more ), true ) ) {
				$elements = json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true );
				if ( is_array( $elements ) ) {
					$found = array_merge( $found, self::in_elementor( $elements ) );
				}
			}
			// For who is not logged in WordPress gives no link: the list is kept for everybody, so it has the address itself.
			$edit = (string) get_edit_post_link( $id, 'raw' );
			if ( '' === $edit ) {
				$edit = admin_url( 'post.php?post=' . $id . '&action=edit' );
			}
			foreach ( array_unique( array_filter( $found ) ) as $gallery ) {
				$out[ $gallery ][] = array(
					'id'     => $id,
					'title'  => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'taselo-gallery' ),
					'edit'   => $edit,
					'status' => 'publish' === $post->post_status ? '' : $post->post_status,
				);
			}
		}
		set_transient( self::KEPT, $out, DAY_IN_SECONDS );
		return $out;
	}

	/** The galleries of the widgets of Elementor in a page (without asking Elementor whether it is there). */
	private static function in_elementor( array $elements ): array {
		$found = array();
		foreach ( $elements as $value ) {
			if ( is_array( $value ) ) {
				if ( 'taselo-gallery' === ( $value['widgetType'] ?? '' ) && ! empty( $value['settings']['collection'] ) && is_string( $value['settings']['collection'] ) ) {
					$found[] = $value['settings']['collection'];
				}
				$found = array_merge( $found, self::in_elementor( $value ) );
			}
		}
		return $found;
	}
}
