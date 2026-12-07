<?php
/**
 * Plugin Name:       Taselo Gallery
 * Plugin URI:        https://taselo.com/gallery
 * Description:       Fast, beautiful galleries from your media library, with no gaps: eight layouts, a design all your own and a lightbox for the photos.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Taselo
 * Author URI:        https://taselo.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       taselo-gallery
 * Domain Path:       /languages
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

const TASELO_GALLERY_VERSION = '1.1.0';
const TASELO_GALLERY_FILE    = __FILE__;

/** What add-ons can rely on: it grows when they would need to change. */
const TASELO_GALLERY_ADDONS  = 1;

spl_autoload_register(
	static function ( string $class ): void {
		$map = array(
			'Taselo\\Gallery\\Framework\\' => __DIR__ . '/framework/',
			'Taselo\\Gallery\\'            => __DIR__ . '/includes/',
		);
		foreach ( $map as $prefix => $dir ) {
			if ( str_starts_with( $class, $prefix ) ) {
				$file = $dir . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
				if ( is_readable( $file ) ) {
					require $file;
				}
				return;
			}
		}
	}
);

add_action( 'plugins_loaded', static fn() => \Taselo\Gallery\Plugin::instance()->boot() );

// Switched off, galleries stay in the pages as normal WordPress galleries; switched on, they come back.
register_deactivation_hook( __FILE__, array( \Taselo\Gallery\Handover::class, 'hand_over' ) );
register_activation_hook( __FILE__, array( \Taselo\Gallery\Handover::class, 'take_back' ) );
