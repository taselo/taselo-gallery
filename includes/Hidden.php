<?php
/**
 * Hidden photos: a photo stays in its gallery, with its texts and its place, but visitors do not see it.
 * The preview of the panel shows it faded, with a "Hidden" tag, so it can be shown again with one click.
 * Photos hidden in NextGEN come in hidden.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Hidden {

	public static function register(): void {
		add_filter( 'taselo_gallery_clean', array( self::class, 'clean' ), 9, 4 );
		add_filter( 'taselo_gallery_keys', array( self::class, 'keys' ), 3, 3 );
		add_filter( 'taselo_gallery_tile_html', array( self::class, 'tile' ), 31, 3 );
	}

	/** The keys of the hidden photos, videos and texts that are still in the gallery. */
	public static function clean( array $out, array $data, array $ids, array $known ): array {
		$out['hidden'] = array_values( array_intersect( array_unique( array_map( 'strval', (array) ( $data['hidden'] ?? array() ) ) ), $known ) );
		return $out;
	}

	/** Not on the site; in the preview of the panel, yes: they are still being worked on. */
	public static function keys( array $keys, array $data, array $opts ): array {
		$hidden = (array) ( $data['hidden'] ?? array() );
		if ( ! $hidden || ! empty( $opts['_panel'] ) ) {
			return $keys;
		}
		return array_values( array_diff( $keys, $hidden ) );
	}

	public static function tile( string $html, array $tile, array $opts ): string {
		if ( empty( $opts['_panel'] ) || empty( $tile['hidden'] ) ) {
			return $html;
		}
		$html = (string) preg_replace( '#<li class="tsl-gal__item#', '<li class="tsl-gal__item is-hidden-photo', $html, 1 );
		return (string) preg_replace( '#<figure class="tsl-gal__fig">#', '$0<span class="tsl-gal__hid">' . esc_html__( 'Hidden', 'taselo-gallery' ) . '</span>', $html, 1 );
	}
}
