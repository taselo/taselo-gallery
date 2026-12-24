<?php
/**
 * What happens to the galleries when the plugin is deleted: nothing, unless an administrator has
 * asked for it in the Settings of the galleries.
 *
 * There is no uninstall.php on purpose: WordPress says "and its data" before deleting a plugin that
 * cleans up after itself. The clean-up is registered the first time a site asks for it, and does
 * nothing in a site that does not ask.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Leave {

	private const OPTION = 'taselo_gallery_leave';

	public static function asked(): bool {
		return '1' === get_option( self::OPTION );
	}

	/** From the Settings of the panel: whether deleting the plugin deletes the galleries too. */
	public static function set( bool $leave ): void {
		$leave ? update_option( self::OPTION, '1', false ) : delete_option( self::OPTION );
		self::tell_wordpress();
	}

	/** WordPress runs the clean-up only while a site asks for it. In a network it looks in the main site. */
	private static function tell_wordpress(): void {
		$any  = array_filter( self::sites(), static fn( int $site ): bool => self::in( $site, array( self::class, 'asked' ) ) );
		$main = is_multisite() ? get_main_site_id() : 0;
		self::in(
			$main,
			static function () use ( $any ): void {
				// Once registered it stays: clean() does nothing in a site that no longer asks.
				if ( $any ) {
					register_uninstall_hook( TASELO_GALLERY_FILE, array( self::class, 'clean' ) );
				}
			}
		);
	}

	/** @return int[] 0: the only site. */
	private static function sites(): array {
		return is_multisite() ? array_map( 'intval', get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) ) : array( 0 );
	}

	private static function in( int $site, callable $do ): mixed {
		if ( ! $site ) {
			return $do();
		}
		switch_to_blog( $site );
		$out = $do();
		restore_current_blog();
		return $out;
	}

	/** Called by WordPress when the plugin is deleted, if it has been told to. */
	public static function clean(): void {
		foreach ( self::sites() as $site ) {
			self::in(
				$site,
				static function (): void {
					if ( self::asked() ) {
						self::clean_here();
					}
				}
			);
		}
	}

	/** The photos themselves stay in the media library. */
	private static function clean_here(): void {
		global $wpdb;
		foreach ( array( 'data', 'styles', 'trash', 'home', 'nextgen', 'foogallery', 'modula', 'envira', 'tenweb', 'simply', 'visualportfolio', 'robo', 'wordpress', 'leave', 'everywhere', 'everywhere_lightbox', 'who', 'side', 'words_told', 'watermark', 'watermark_ids' ) as $name ) {
			delete_option( 'taselo_gallery_' . $name );
		}
		delete_transient( 'taselo_gallery_uses' );
		delete_transient( 'taselo_gallery_uses_2' );
		wp_clear_scheduled_hook( 'taselo_gallery_watermark_run' );
		// One option for each gallery: its draft; and for each user, an import from another site not finished.
		foreach ( array( 'taselo_gallery_draft_', 'taselo_gallery_transfer_' ) as $begins ) {
			$found = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $begins ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- once, when the plugin is deleted.
			array_map( 'delete_option', $found );
		}
		foreach ( array( 'focus', 'cover_of', 'lens', 'nextgen', 'crc', 'from', 'page_text' ) as $name ) {
			delete_post_meta_by_key( '_taselo_' . $name );
		}
		/** For what an add-on keeps. */
		do_action( 'taselo_gallery_cleaned' );
	}
}
