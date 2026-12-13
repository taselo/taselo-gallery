<?php
/**
 * Lightbox for every image of the site: the photos in posts and pages open in the lightbox of the
 * galleries, with zoom, arrows, swipes and the keyboard. Off until an administrator switches it on
 * in the Settings of the galleries.
 *
 * The page gets one small script; the lightbox itself comes with the first click.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

use Taselo\Gallery\Framework\Assets;

defined( 'ABSPATH' ) || exit;

final class Everywhere {

	private const OPTION = 'taselo_gallery_everywhere';
	private const HANDLE = 'taselo-gallery-everywhere';
	private const LIGHTBOX = 'taselo_gallery_everywhere_lightbox';

	/** The options of the lightbox that the photos of the site can have: not camera data, which needs a gallery. */
	public static function keys( Plugin $plugin ): array {
		return array_values( array_filter( array_column( $plugin->options(), 'key' ), static fn( string $k ): bool => str_starts_with( $k, 'lightbox_' ) && 'lightbox_data' !== $k ) );
	}

	/** Its own lightbox: as a new gallery has it, but without the link to each photo unless chosen. */
	public static function values( Plugin $plugin ): array {
		$keys  = array_flip( self::keys( $plugin ) );
		$saved = get_option( self::LIGHTBOX, array() );
		$all   = \Taselo\Gallery\Framework\Options::resolve( $plugin->options(), array_intersect_key( is_array( $saved ) ? $saved : array(), $keys ) + array( 'lightbox_share' => false ), array() );
		return array_intersect_key( $all, $keys );
	}

	public static function set_values( Plugin $plugin, array $values ): void {
		$keys = array_flip( self::keys( $plugin ) );
		$all  = \Taselo\Gallery\Framework\Options::resolve( $plugin->options(), array_intersect_key( $values, $keys ), array() );
		update_option( self::LIGHTBOX, array_intersect_key( $all, $keys ), true );
	}

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		// With Taselo Tables: the pictures of a table open in this lightbox, all of them together.
		add_filter( 'taselo_tables_tab_attributes', array( $this, 'tables' ), 10, 3 );
		if ( self::on() && ! is_admin() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'files' ), 30 );
		}
	}

	/**
	 * Taselo Tables asks what else its script should know about a table (data-… attributes). Where its pictures
	 * open large, they open in the lightbox of the galleries, as it is set for the photos of the site.
	 *
	 * @param mixed $attrs What others said so far.
	 * @param mixed $cols  The columns of the table (not used).
	 * @param mixed $opts  The options of the table.
	 */
	public function tables( $attrs, $cols = array(), $opts = array() ): array {
		$attrs = (array) $attrs;
		if ( ! is_array( $opts ) || empty( $opts['zoom'] ) ) {
			return $attrs;
		}
		[ $build, $base ]       = Assets::newest();
		$attrs['data-lightbox'] = (string) wp_json_encode(
			array(
				'js'      => $base . 'engine/tsl-lightbox.js?ver=' . rawurlencode( (string) $build ),
				'css'     => $base . 'css/tsl-base.css?ver=' . rawurlencode( (string) $build ),
				'options' => Plugin::lightbox_of( self::values( $this->plugin ) ),
			)
		);
		if ( wp_script_is( 'taselo-tables-view', 'registered' ) ) {
			$this->plugin->block()->translate( 'taselo-tables-view' ); // the words of the lightbox, in the language of the site
		}
		return $attrs;
	}

	public static function on(): bool {
		return '1' === get_option( self::OPTION );
	}

	public function files(): void {
		[ $build, $base ] = Assets::newest();
		wp_enqueue_script( self::HANDLE, $this->plugin->url( 'assets/js/tsl-everywhere.js' ), array(), (string) $this->plugin->get( 'version' ), array( 'strategy' => 'defer' ) );
		wp_add_inline_script(
			self::HANDLE,
			'window.taseloEverywhere=' . wp_json_encode(
				array(
					'js'     => $base . 'engine/tsl-lightbox.js?ver=' . rawurlencode( (string) $build ),
					'css'    => $base . 'css/tsl-base.css?ver=' . rawurlencode( (string) $build ),
					'lightbox' => Plugin::lightbox_of( self::values( $this->plugin ) ),
				)
			) . ';',
			'before'
		);
		$this->plugin->block()->translate( self::HANDLE );
	}

	/** From the Settings of the panel. */
	public static function set( bool $on ): void {
		$on ? update_option( self::OPTION, '1', true ) : delete_option( self::OPTION ); // Read on every page.
	}
}
