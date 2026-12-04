<?php
/**
 * Where each gallery is: the pages, posts and Elementor pages that show it, for the list of the galleries.
 * Found once and kept until a page changes.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Uses {

	private const KEPT = 'taselo_gallery_uses';

	public static function register(): void {
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, static fn() => delete_transient( self::KEPT ) );
		}
	}

	/** @return array<string, array<int, array{title: string, edit: string, status: string}>> Gallery => its pages. */
	public static function map( Plugin $plugin ): array {
		$kept = get_transient( self::KEPT );
		if ( is_array( $kept ) ) {
			return $kept;
		}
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
			foreach ( array_unique( $found ) as $gallery ) {
				$out[ $gallery ][] = array(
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
