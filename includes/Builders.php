<?php
/**
 * Taselo Gallery in Divi and in Bricks: a module of Divi (Divi_Module) and an element of Bricks (Bricks_Element),
 * with the same options as the block. Nothing here runs unless that builder is there.
 *
 * In both, a gallery is chosen from a list and every option says "As in the gallery" until it is changed: then
 * it changes only in that page. What they keep is turned into the attributes of the block (attributes()), so the
 * gallery is drawn by the same code as everywhere else.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Builders {

	public const PREFIX = 'g_'; // The builders have options of their own: ours never clash.

	public static function register(): void {
		// Divi 4, and Divi 5, which shows the modules made for Divi 4.
		add_action( 'et_builder_ready', array( self::class, 'divi' ) );
		// Bricks: its elements are registered after it has started.
		add_action( 'init', array( self::class, 'bricks' ), 11 );
		// The page being built: any gallery can be dropped in it, so everything is ready.
		add_action( 'wp_enqueue_scripts', array( self::class, 'building' ), 20 );
	}

	public static function divi(): void {
		if ( class_exists( '\ET_Builder_Module' ) ) {
			new Divi_Module();
		}
	}

	public static function bricks(): void {
		if ( class_exists( '\Bricks\Elements' ) && class_exists( '\Bricks\Element' ) ) {
			\Bricks\Elements::register_element( __DIR__ . '/Bricks_Element.php', 'taselo-gallery', '\Taselo\Gallery\Bricks_Element' );
		}
	}

	/** Whether the page is open in the builder of Divi or of Bricks. */
	public static function is_building(): bool {
		return ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() )
			|| ( function_exists( 'bricks_is_builder' ) && bricks_is_builder() )
			|| ( function_exists( 'bricks_is_builder_iframe' ) && bricks_is_builder_iframe() );
	}

	public static function building(): void {
		if ( ! self::is_building() ) {
			return;
		}
		$plugin = Plugin::instance();
		$plugin->view();
		foreach ( array( 'layout', 'player' ) as $name ) {
			wp_enqueue_script( 'taselo-gallery-' . $name );
		}
		wp_enqueue_style( 'taselo-gallery-player' );
		do_action( 'taselo_gallery_editing' );
	}

	/** The galleries to choose from: id => name. */
	public static function galleries(): array {
		return array( '' => __( 'Choose a gallery', 'taselo-gallery' ) ) + Plugin::instance()->store()->collections();
	}

	/** Where a gallery is changed: the panel. */
	public static function panel(): string {
		return admin_url( 'admin.php?page=taselo-gallery' );
	}

	/**
	 * Our options, in groups as the panel has them; those that only the panel can show are left out.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Group => options.
	 */
	public static function groups(): array {
		$out = array();
		foreach ( Plugin::instance()->options() as $c ) {
			if ( in_array( $c['type'], array( 'range', 'toggle', 'color', 'text', 'select', 'segmented' ), true ) ) {
				$out[ (string) $c['panel'] ][] = $c;
			}
		}
		return $out;
	}

	/** Whether an option is about how the gallery looks, not what it shows: for the Design tab of the builder. */
	public static function looks( string $key ): bool {
		if ( str_starts_with( $key, 'lightbox_' ) ) {
			$looks = in_array( $key, array( 'lightbox_ambient', 'lightbox_open', 'lightbox_change' ), true );
		} else {
			$looks = (bool) preg_match( '/^(columns|row_height|ratio|fit|gap|strips|blind_(height|screen)|bg|ink|radius|border|shadow|inset|btn_|heading_(tag|font|size|align)|caption_(size|align)|photo_filter|filter_(hover|lightbox)|hover|enter|.*_(height|size|gap|place|radius|width))/', $key );
		}
		return (bool) apply_filters( 'taselo_gallery_option_looks', $looks, $key );
	}

	/**
	 * What a module or an element keeps, as the attributes of the block. An option left empty follows the gallery.
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	public static function attributes( array $settings ): array {
		$out = array( 'collection' => sanitize_key( (string) ( $settings['collection'] ?? '' ) ) );
		foreach ( Plugin::instance()->options() as $c ) {
			$value = $settings[ self::PREFIX . $c['key'] ] ?? '';
			if ( is_array( $value ) ) {
				// A colour of Bricks: { hex, rgb, … }.
				$value = (string) ( $value['hex'] ?? $value['rgb'] ?? $value['raw'] ?? '' );
			}
			if ( ! is_scalar( $value ) || '' === (string) $value ) {
				continue;
			}
			if ( 'toggle' === $c['type'] ) {
				$value = in_array( (string) $value, array( 'yes', 'on', '1', 'true' ), true ) ? true : ( in_array( (string) $value, array( 'no', 'off', '0', 'false' ), true ) ? false : null );
				if ( null === $value ) {
					continue;
				}
			}
			$out[ $c['key'] ] = $value;
		}
		return $out;
	}

	/** The gallery as the page shows it; in the builder, a word when none is chosen. */
	public static function html( array $settings ): string {
		$attrs = self::attributes( $settings );
		if ( '' === $attrs['collection'] ) {
			return self::is_building() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
				? '<p class="tsl-empty">' . esc_html__( 'Choose a gallery in the options, or make one in Taselo → Gallery.', 'taselo-gallery' ) . '</p>'
				: '';
		}
		return Plugin::instance()->view( $attrs );
	}

	/** The same, printed and escaped as it goes out. */
	public static function show( array $settings ): void {
		$attrs = self::attributes( $settings );
		if ( '' === $attrs['collection'] ) {
			echo wp_kses_post( self::html( $settings ) );
			return;
		}
		Plugin::instance()->show( $attrs );
	}
}
