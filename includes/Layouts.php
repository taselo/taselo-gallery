<?php
/**
 * The layouts of Taselo Gallery, each a module of its own: a folder in layouts/ with layout.php (its name and what it
 * is like: see Plugin::layout_set()) and, if it has them, its script and style. A page loads the files of a layout only
 * where a gallery shows it. These layouts are always on.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Layouts {

	/** @var array<string, array>|null */
	private static ?array $all = null;

	public static function register(): void {
		add_action( 'init', array( self::class, 'files' ), 20 );
		add_action( 'taselo_gallery_editing', array( self::class, 'load_all' ) );
	}

	/** Every layout of the folder, in its order, as Plugin::layout_set() wants it. */
	public static function all(): array {
		if ( null === self::$all ) {
			$found = array();
			foreach ( self::defs() as $key => $def ) {
				if ( preg_match( '/^[a-z][a-z0-9_]*$/', $key ) ) {
					$found[ $key ] = $def + array( 'order' => 1000, 'is' => array() );
				}
			}
			uasort( $found, static fn( $a, $b ) => $a['order'] <=> $b['order'] );
			$set = array();
			foreach ( $found as $key => $def ) {
				$set[ $key ] = array( 'label' => $def['label'], 'family' => $def['family'] ?? 'more', 'order' => $def['order'] ) + array_fill_keys( (array) $def['is'], true ) + array_filter( array( 'off' => $def['off'] ?? array(), 'recipe' => $def['recipe'] ?? array(), 'art' => $def['art'] ?? array(), 'spin' => $def['spin'] ?? 0, 'looks' => $def['looks'] ?? array(), 'fill' => $def['fill'] ?? '', 'guide' => $def['guide'] ?? array(), 'of' => $def['of'] ?? '', 'style' => $def['style'] ?? '' ) );
			}
			self::$all = $set;
		}
		return self::$all;
	}

	/** Each layout's own settings in the panel (layout.php: options), each group after the setting it names first. */
	public static function options( array $list, array $is ): array {
		foreach ( self::defs() as $key => $def ) {
			if ( isset( $def['options'] ) && is_callable( $def['options'] ) ) {
				foreach ( (array) $def['options']( $is ) as $group ) {
					$after = (string) array_shift( $group );
					$at    = array_search( $after, array_column( $list, 'key' ), true );
					array_splice( $list, false === $at ? count( $list ) : $at + 1, 0, $group );
				}
			}
			// Its own words for some settings.
			foreach ( $list as $i => $c ) {
				if ( isset( $def['words'][ $c['key'] ] ) ) {
					$list[ $i ]['label_by'][ $key ] = $def['words'][ $c['key'] ];
				}
			}
		}
		return $list;
	}

	/** What the layout of a gallery adds around its photos (layout.php: sheet): values, classes, data for its script. */
	public static function sheet( array $is, array $opts ): array {
		$own = self::defs()[ (string) $opts['layout'] ]['sheet'] ?? null;
		return is_callable( $own ) ? $own( $is, $opts ) : $is;
	}

	/** How wide the photos of a layout are on the page, when it says so (layout.php: sizes). */
	public static function sizes( string $sizes, array $opts ): string {
		$own = self::defs()[ (string) $opts['layout'] ]['sizes'] ?? null;
		return is_callable( $own ) ? (string) $own( $opts ) : ( is_string( $own ) ? $own : $sizes );
	}

	/** @var array<string, array>|null */
	private static ?array $defs = null;

	/** The layout.php of each layout, as written. */
	private static function defs(): array {
		if ( null === self::$defs ) {
			self::$defs = array();
			foreach ( (array) glob( dirname( __DIR__ ) . '/layouts/*/layout.php' ) as $file ) {
				$def = include $file;
				if ( is_array( $def ) ) {
					self::$defs[ basename( dirname( (string) $file ) ) ] = $def;
				}
			}
		}
		return self::$defs;
	}

	private static function file( string $key, string $ext ): string {
		return is_file( dirname( __DIR__ ) . '/layouts/' . $key . '/' . $key . '.' . $ext ) ? 'layouts/' . $key . '/' . $key . '.' . $ext : '';
	}

	/** Their scripts and styles, known to WordPress: each after the gallery's own. */
	public static function files(): void {
		$plugin = Plugin::instance();
		$v      = (string) $plugin->get( 'version' );
		foreach ( array_keys( self::all() ) as $key ) {
			$js  = self::file( $key, 'js' );
			$css = self::file( $key, 'css' );
			if ( $js ) {
				wp_register_script( 'taselo-gallery-layout-' . $key, $plugin->url( $js ), array( 'taselo-gallery-view' ), $v, array( 'strategy' => 'defer' ) );
			}
			if ( $css ) {
				wp_register_style( 'taselo-gallery-layout-' . $key, $plugin->url( $css ), array( 'taselo-gallery-style' ), $v );
			}
		}
	}

	/** On a page: the files of the layout a gallery shows (those of an add-on's layout too, by the same name). */
	public static function load( string $key ): void {
		$handle = 'taselo-gallery-layout-' . $key;
		if ( wp_script_is( $handle, 'registered' ) ) {
			wp_enqueue_script( $handle );
		}
		if ( wp_style_is( $handle, 'registered' ) ) {
			wp_enqueue_style( $handle );
		}
	}

	/** Where galleries are made, any layout may come. */
	public static function load_all(): void {
		array_map( array( self::class, 'load' ), array_keys( self::all() ) );
	}

	/**
	 * A gallery shown after the head of the page was written: its layout's style goes just before it, once a page, so
	 * it is there before the gallery is drawn. Before the head, WordPress puts it in the head.
	 */
	public static function style( string $key ): string {
		if ( ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}
		return self::link( 'taselo-gallery-layout-' . $key );
	}

	private static function link( string $handle ): string {
		$sheets = wp_styles();
		if ( ! wp_style_is( $handle, 'registered' ) || in_array( $handle, $sheets->done, true ) ) {
			return '';
		}
		if ( Plugin::instance()->late_style( $handle ) ) {
			return ''; // the gallery is being printed (show()): WordPress prints the sheet before it
		}
		ob_start();
		$sheets->do_items( array( $handle ) ); // with the style of a layout it wears; then not again in the footer
		return (string) ob_get_clean();
	}
}
