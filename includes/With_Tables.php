<?php
/**
 * With Taselo Tables: a gallery in a cell of a table. Tables writes ![name](gallery:id) in the cell and asks here for
 * its photos (taselo_tables_gallery); its panel lists the galleries in Insert (taselo_tables_panel_data).
 * Tables works alone: without this plugin the cell is empty, and comes back when it is here again.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class With_Tables {

	/** At most so many photos in a cell: the others are in the gallery. */
	private const MOST = 40;

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_filter( 'taselo_tables_gallery', array( $this, 'photos' ), 10, 2 );
		add_filter( 'taselo_tables_panel_data', array( $this, 'insert' ) );
	}

	/** The published data of a gallery of photos, if visitors may see it. */
	private function seen( string $id ): ?array {
		$store = $this->plugin->store();
		if ( '' === $id || ! isset( $store->collections()[ $id ] ) ) {
			return null;
		}
		$data = $store->data( $id );
		if ( 'album' === ( $data['kind'] ?? '' ) || Plugin::fills_itself( $data ) || ! Lock::open( $id, $data ) ) {
			return null;
		}
		return $data;
	}

	/** The photos visitors see, in order: without hidden ones, and only images of the media library. */
	private function ids( array $data ): array {
		$hidden = array_map( 'strval', (array) ( $data['hidden'] ?? array() ) );
		$ids    = array_values( array_filter( Items::photos( $data ), static fn( int $id ): bool => ! in_array( 'i' . $id, $hidden, true ) ) );
		_prime_post_caches( $ids, false, true );
		return array_values( array_filter( $ids, 'wp_attachment_is_image' ) );
	}

	/**
	 * The photos of a gallery, for a cell.
	 *
	 * @param mixed $photos What another filter gave.
	 * @return array<int, array{src: string, full: string, alt: string, width: int, height: int}>
	 */
	public function photos( $photos, $id = '' ): array {
		$data = $this->seen( sanitize_key( (string) $id ) );
		if ( null === $data ) {
			return is_array( $photos ) ? $photos : array();
		}
		$out = array();
		foreach ( array_slice( $this->ids( $data ), 0, self::MOST ) as $photo ) {
			$small = wp_get_attachment_image_src( $photo, 'medium_large' ) ?: wp_get_attachment_image_src( $photo, 'full' );
			$full  = wp_get_attachment_image_src( $photo, 'full' );
			if ( ! $small || ! $full ) {
				continue;
			}
			$out[] = array(
				'src'    => (string) $small[0],
				'full'   => (string) $full[0],
				'alt'    => trim( (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) ),
				'width'  => (int) $small[1],
				'height' => (int) $small[2],
			);
		}
		return $out;
	}

	/** In the Insert menu of a table: the galleries of photos, each with its cover and how many photos. */
	public function insert( $data ): array {
		$data = (array) $data;
		if ( ! current_user_can( $this->plugin->capability() ) ) {
			return $data;
		}
		$choices = array();
		foreach ( $this->plugin->store()->collections() as $id => $name ) {
			$gallery = $this->seen( (string) $id );
			$ids     = null === $gallery ? array() : $this->ids( $gallery );
			if ( ! $ids ) {
				continue;
			}
			$cover     = absint( $gallery['cover'] ?? 0 ) ?: $ids[0];
			$name      = str_replace( array( '[', ']', '(', ')', "\n" ), ' ', trim( (string) $name ) );
			$choices[] = array(
				'label' => $name,
				/* translators: %d: how many photos. */
				'note'  => sprintf( _n( '%d photo', '%d photos', count( $ids ), 'taselo-gallery' ), count( $ids ) ),
				'thumb' => (string) wp_get_attachment_image_url( $cover, 'thumbnail' ),
				'text'  => '![' . $name . '](gallery:' . $id . ')',
			);
		}
		$data['inserts'][] = array(
			'name'    => __( 'Gallery', 'taselo-gallery' ),
			'icon'    => 'picture',
			'title'   => __( 'A gallery of Taselo Gallery', 'taselo-gallery' ),
			'choices' => $choices,
			'help'    => __( 'The cell shows its first photo; a click opens them all in the lightbox. Change the gallery and the table follows.', 'taselo-gallery' ),
			'empty'   => __( 'First make a gallery with some photos, in Taselo Gallery.', 'taselo-gallery' ),
		);
		return $data;
	}
}
