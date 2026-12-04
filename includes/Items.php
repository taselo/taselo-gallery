<?php
/**
 * The items of a gallery: everything in it, in one list and in its order.
 *
 *     'items' => array(
 *         array( 'kind' => 'photo', 'id' => 7 ),                              // key i7
 *         array( 'kind' => 'video', 'id' => 'mabc', 'url' => '…', … ),         // key vmabc (audio too)
 *         array( 'kind' => 'text',  'id' => 'xdef', 'title' => '…', … ),       // key txdef
 *     )
 *
 * A key names an item everywhere else in the data (sizes, tones, tagged, hidden…): i + the id of a photo,
 * t + the id of a text, v + the id of a file (a video or audio; an add-on may know other kinds of file).
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Items {

	/** What items are: photos are of the media library, texts are made in the panel, everything else is a file that is played. */

	/** The key that names an item in the rest of the data. */
	public static function key( array $item ): string {
		$id = (string) ( $item['id'] ?? '' );
		return match ( true ) {
			'photo' === ( $item['kind'] ?? '' ) => 'i' . $id,
			'text' === ( $item['kind'] ?? '' ) => 't' . $id,
			default => 'v' . $id,
		};
	}

	/** What a file is, by its address: audio or video here; an add-on may know other kinds. */
	public static function file_kind( string $url ): string {
		return (string) apply_filters( 'taselo_gallery_file_kind', Plugin::media( $url )['kind'], $url );
	}

	public static function is_file( array $item ): bool {
		return ! in_array( $item['kind'] ?? '', array( 'photo', 'text', '' ), true );
	}

	/** @return array<int, array<string, mixed>> */
	public static function of( array $data ): array {
		return array_values( array_filter( (array) ( $data['items'] ?? array() ), 'is_array' ) );
	}

	/** @return string[] The keys of the items, in order. */
	public static function keys( array $data ): array {
		return array_map( array( self::class, 'key' ), self::of( $data ) );
	}

	/** @return int[] The ids of the photos, in order. */
	public static function photos( array $data ): array {
		return array_values( array_map( static fn( $item ) => absint( $item['id'] ?? 0 ), array_filter( self::of( $data ), static fn( $item ) => 'photo' === ( $item['kind'] ?? '' ) ) ) );
	}

	/** @return array<int, array<string, mixed>> The files (videos and audio), in order. */
	public static function files( array $data ): array {
		return array_values( array_filter( self::of( $data ), array( self::class, 'is_file' ) ) );
	}

	/** @return array<int, array<string, mixed>> The texts, in order. */
	public static function texts( array $data ): array {
		return array_values( array_filter( self::of( $data ), static fn( $item ) => 'text' === ( $item['kind'] ?? '' ) ) );
	}

	/** The same data with only the items whose key passes. */
	public static function only( array $data, callable $keep ): array {
		$data['items'] = array_values( array_filter( self::of( $data ), static fn( $item ) => (bool) $keep( self::key( $item ) ) ) );
		return $data;
	}

	/** The same data with its items in the order of these keys; the others keep their order after them. */
	public static function in_order( array $data, array $keys ): array {
		$by    = array();
		foreach ( self::of( $data ) as $item ) {
			$by[ self::key( $item ) ] = $item;
		}
		$first = array();
		foreach ( $keys as $key ) {
			if ( is_scalar( $key ) && isset( $by[ (string) $key ] ) ) {
				$first[] = $by[ (string) $key ];
				unset( $by[ (string) $key ] );
			}
		}
		$data['items'] = array_merge( $first, array_values( $by ) );
		return $data;
	}

	/** Items of photos, for lists of ids. */
	public static function of_photos( array $ids ): array {
		return array_values( array_map( static fn( $id ) => array( 'kind' => 'photo', 'id' => absint( $id ) ), array_filter( array_map( 'absint', $ids ) ) ) );
	}
}
