<?php
/**
 * Registers the shared front-end files: the rendering engine (one web component
 * base used by the block today and by the universal widget later) and the
 * neutral base styles.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

final class Assets {

	/**
	 * Build stamp of this copy of the framework (set by tools/build.py). Every Taselo
	 * plugin ships its own copy; when several are active, the newest copy serves the
	 * shared files to all of them, so an older plugin can never hold back a fix.
	 */
	const BUILD = '1796623418';

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'init', array( $this, 'offer' ), 1 );
		add_action( 'init', array( $this, 'scripts' ), 5 );
	}

	public function handle( string $name ): string {
		return $this->plugin->get( 'slug' ) . '-' . $name;
	}

	/** Puts this copy forward as a candidate for the shared files. */
	public function offer(): void {
		$GLOBALS['taselo_framework_copies'][] = array( (int) self::BUILD, $this->plugin->url( 'assets/' ) );
	}

	/** Base URL of the newest framework copy among the active Taselo plugins. */
	public static function newest(): array {
		$best = array( 0, '' );
		foreach ( (array) ( $GLOBALS['taselo_framework_copies'] ?? array() ) as $copy ) {
			if ( $copy[0] > $best[0] || '' === $best[1] ) {
				$best = $copy;
			}
		}
		return $best;
	}

	public function scripts(): void {
		// Shared files: registered once (the first call wins, and every plugin picks the same copy).
		[ $build, $base ] = self::newest();
		$ver = (string) $build;
		wp_register_script( 'taselo-engine', $base . 'engine/tsl-element.js', array(), $ver, array( 'strategy' => 'defer' ) );
		wp_register_script( 'taselo-lightbox', $base . 'engine/tsl-lightbox.js', array(), $ver, array( 'strategy' => 'defer' ) );
		// Where the lightbox is: a gallery loads it with the first click (see tsl-gallery.js).
		static $said = false;
		if ( ! $said ) {
			$said = true;
			wp_add_inline_script( 'taselo-engine', 'window.taseloLightboxSrc=' . wp_json_encode( add_query_arg( 'ver', $ver, $base . 'engine/tsl-lightbox.js' ) ) . ';', 'before' );
		}
		wp_register_script( 'taselo-block-editor', $base . 'engine/tsl-block-editor.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), $ver, true );
		wp_register_style( 'taselo-base', $base . 'css/tsl-base.css', array(), $ver );

		// Per-plugin names stay as aliases, so the rest of the code is unchanged. Aliases have no
		// file, so WordPress does not allow a loading strategy on them: the shared files are deferred.
		wp_register_script( $this->handle( 'engine' ), false, array( 'taselo-engine' ), $ver, array( 'in_footer' => false ) );
		wp_register_script( $this->handle( 'lightbox' ), false, array( 'taselo-lightbox' ), $ver, array( 'in_footer' => false ) );
		wp_register_style( $this->handle( 'base' ), false, array( 'taselo-base' ), $ver );
	}
}
