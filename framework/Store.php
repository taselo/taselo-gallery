<?php
/**
 * Saves a product's data as collections (one or many) in a single option:
 *
 *     {
 *       "schema": "taselo/gallery@1",
 *       "order": [ "main", "salon" ],
 *       "collections": {
 *         "main":  { "name": "Main",  "updated": "2026-11-20T10:00:00+00:00", "data": { … } },
 *         "salon": { "name": "Salon", "updated": "…", "data": { … } }
 *       }
 *     }
 *
 * Products without collections simply have one, "main". Data saved by 0.x versions
 * ({ schema, updated, data }) is converted on read.
 *
 * The public envelope (REST API, web component) is
 * { schema, collection, name, updated, data }.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

class Store {

	public const MAIN = 'main';

	/** @var array<string, mixed>|null */
	private ?array $cache = null;

	public function __construct( protected Plugin $plugin ) {
		// In a network, every site has its own data.
		add_action( 'switch_blog', fn() => $this->cache = null );
	}

	private function option(): string {
		return $this->plugin->prefix() . '_data';
	}

	/** @return array{schema: string, order: string[], collections: array<string, array{name: string, updated: ?string, data: array<string, mixed>}>} */
	private function raw(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}
		$saved = get_option( $this->option(), array() );
		$saved = is_array( $saved ) ? $saved : array();

		if ( isset( $saved['data'] ) && ! isset( $saved['collections'] ) ) {
			// 0.x format: one data set.
			$saved = array(
				'order'       => array( self::MAIN ),
				'collections' => array(
					self::MAIN => array(
						'name'    => __( 'Main', 'taselo-gallery' ),
						'updated' => $saved['updated'] ?? null,
						'data'    => is_array( $saved['data'] ) ? $saved['data'] : array(),
					),
				),
			);
		}

		$collections = isset( $saved['collections'] ) && is_array( $saved['collections'] ) ? $saved['collections'] : array();
		if ( ! $collections ) {
			$collections = array(
				self::MAIN => array(
					'name'    => __( 'Main', 'taselo-gallery' ),
					'updated' => null,
					'data'    => array(),
				),
			);
		}
		$order = array_values( array_filter( (array) ( $saved['order'] ?? array() ), fn( $id ) => isset( $collections[ $id ] ) ) );
		foreach ( array_keys( $collections ) as $id ) {
			if ( ! in_array( $id, $order, true ) ) {
				$order[] = $id;
			}
		}

		return $this->cache = array(
			'schema'      => (string) $this->plugin->get( 'schema' ),
			'order'       => $order,
			'collections' => $collections,
		);
	}

	private function write( array $raw ): void {
		$this->cache = $raw;
		update_option( $this->option(), $raw, false );
	}

	/** @return array<string, string> id => name, in order */
	public function collections(): array {
		$raw = $this->raw();
		$out = array();
		foreach ( $raw['order'] as $id ) {
			$out[ $id ] = (string) ( $raw['collections'][ $id ]['name'] ?? '' );
		}
		return $out;
	}

	public function default_id(): string {
		return (string) ( $this->raw()['order'][0] ?? self::MAIN );
	}

	/** The id if it exists, else the first collection. */
	public function resolve( ?string $id ): string {
		return null !== $id && '' !== $id && isset( $this->raw()['collections'][ $id ] ) ? $id : $this->default_id();
	}

	public function name( ?string $id = null ): string {
		return (string) ( $this->raw()['collections'][ $this->resolve( $id ) ]['name'] ?? '' );
	}

	/** @return array<string, mixed> Saved data with defaults filled in. */
	public function data( ?string $id = null ): array {
		$entry = $this->raw()['collections'][ $this->resolve( $id ) ] ?? array();
		$data  = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
		return array_replace( (array) $this->plugin->get( 'defaults' ), $data );
	}

	/**
	 * What the block editor needs of a collection: the values of its options. A product with a lot of
	 * content in each collection answers without reading it.
	 *
	 * @return array<string, mixed>
	 */
	public function looks( string $id ): array {
		return $this->data( $id );
	}

	/** @return array{schema: string, collection: string, name: string, updated: string|null, data: array<string, mixed>} */
	/** @param array<string, mixed>|null $data Other data than what is stored: what visitors may see of it. */
	public function envelope( ?string $id = null, ?array $data = null ): array {
		$id = $this->resolve( $id );
		return array(
			'schema'     => (string) $this->plugin->get( 'schema' ),
			'collection' => $id,
			'name'       => $this->name( $id ),
			'updated'    => $this->raw()['collections'][ $id ]['updated'] ?? null,
			'data'       => $this->plugin->export( $data ?? $this->data( $id ) ),
		);
	}

	/** @param array<string, mixed> $data Raw data, sanitised by the product. */
	public function save( array $data, ?string $id = null, ?string $name = null ): string {
		$raw = $this->raw();
		$id  = $this->resolve( $id );

		$before = $raw['collections'][ $id ]['data'] ?? array();
		$raw['collections'][ $id ]['data']    = $this->plugin->sanitize( $data, is_array( $before ) ? $before : array() );
		$raw['collections'][ $id ]['updated'] = gmdate( 'c' );
		if ( null !== $name && '' !== trim( $name ) ) {
			$raw['collections'][ $id ]['name'] = mb_substr( sanitize_text_field( $name ), 0, 60 );
		}
		$this->write( $raw );
		return $id;
	}

	/**
	 * The id asked, or one like it that nobody has.
	 *
	 * @param string[] $taken Ids that must not be used, besides those of the collections.
	 */
	private function free_id( string $base, array $taken = array() ): string {
		$id = $base;
		for ( $i = 2; isset( $this->raw()['collections'][ $id ] ) || in_array( $id, $taken, true ); $i++ ) {
			$id = $base . '-' . $i;
		}
		return $id;
	}

	/**
	 * Creates a collection (empty with defaults, or a copy) and returns its id.
	 *
	 * @param string[] $taken Ids it must not have.
	 */
	public function create( string $name, ?string $copy_from = null, array $taken = array() ): string {
		$raw  = $this->raw();
		$name = mb_substr( sanitize_text_field( $name ), 0, 60 );
		if ( '' === $name ) {
			$name = __( 'Untitled', 'taselo-gallery' );
		}
		$name = $this->free_name( $name );
		$base = sanitize_key( str_replace( ' ', '-', remove_accents( mb_strtolower( $name ) ) ) ) ?: 'item';
		$id   = $this->free_id( $base, $taken );
		$data = null !== $copy_from && isset( $raw['collections'][ $copy_from ] )
			? $raw['collections'][ $copy_from ]['data']
			: (array) $this->plugin->get( 'defaults' );

		$raw['collections'][ $id ] = array(
			'name'    => $name,
			'updated' => gmdate( 'c' ),
			'data'    => $data,
		);
		$raw['order'][]            = $id;
		$this->write( $raw );
		return $id;
	}

	/**
	 * A name nobody else has: "Main", then "Main 2", "Main 3"… A copy of "Main 2" is "Main 3",
	 * and the "(copy)" of earlier versions never piles up.
	 */
	public function free_name( string $name ): string {
		$taken = array_map( 'mb_strtolower', array_values( $this->collections() ) );
		$free  = static fn( string $n ): bool => ! in_array( mb_strtolower( $n ), $taken, true );
		if ( $free( $name ) ) {
			return $name;
		}
		$base = (string) preg_replace( '/(?:\s*\((?:copy|copia)\))+(?:\s*\(\w*)?$/iu', '', $name );
		$base = '' !== $base ? $base : $name;
		// "Main 2" belongs to "Main", if there is one. "Room 12" is a name of its own.
		if ( preg_match( '/^(.+) ([2-9]|[1-9]\d)$/u', $base, $m ) && ! $free( $m[1] ) ) {
			$base = $m[1];
		}
		for ( $i = 2; ; $i++ ) {
			$next = rtrim( mb_substr( $base, 0, 59 - strlen( (string) $i ) ) ) . ' ' . $i;
			if ( $free( $next ) ) {
				return $next;
			}
		}
	}

	/**
	 * Puts back a deleted collection with its old id, or a free one like it, where it was.
	 *
	 * @param bool $replace Whether it may take the place of a blank one that has its id.
	 */
	public function bring_back( string &$id, string $name, array $data, ?int $at = null, bool $replace = true ): void {
		$raw = $this->raw();
		if ( $replace && $this->is_blank( $id ) ) {
			// The empty one that had taken its place.
			unset( $raw['collections'][ $id ] );
			$raw['order'] = array_values( array_diff( $raw['order'], array( $id ) ) );
			$this->write( $raw );
		}
		$id = $this->free_id( $id );
		$raw['collections'][ $id ] = array(
			'name'    => $this->free_name( '' !== $name ? $name : __( 'Untitled', 'taselo-gallery' ) ),
			'updated' => gmdate( 'c' ),
			'data'    => $data,
		);
		array_splice( $raw['order'], $at ?? count( $raw['order'] ), 0, array( $id ) );
		$this->write( $raw );
	}

	/** A collection nobody has ever saved. */
	public function is_blank( string $id ): bool {
		$one = $this->raw()['collections'][ $id ] ?? null;
		return null !== $one && null === ( $one['updated'] ?? null ) && empty( $one['data'] ) && in_array( $one['name'], array( 'Main', __( 'Main', 'taselo-gallery' ) ), true );
	}

	/** Changes only the name. */
	public function rename( string $id, string $name ): void {
		$raw  = $this->raw();
		$name = mb_substr( sanitize_text_field( $name ), 0, 60 );
		if ( '' !== $name && isset( $raw['collections'][ $id ] ) && $raw['collections'][ $id ]['name'] !== $name ) {
			$raw['collections'][ $id ]['name']    = $name;
			$raw['collections'][ $id ]['updated'] = gmdate( 'c' );
			$this->write( $raw );
		}
	}

	/**
	 * Deletes a collection. The last one only when asked: an empty one takes its place.
	 *
	 * @param string[] $taken Ids the empty one must not have.
	 */
	public function remove( string $id, bool $last = false, array $taken = array() ): bool {
		$raw = $this->raw();
		if ( ( ! $last && count( $raw['collections'] ) < 2 ) || ! isset( $raw['collections'][ $id ] ) ) {
			return false;
		}
		unset( $raw['collections'][ $id ] );
		$raw['order'] = array_values( array_diff( $raw['order'], array( $id ) ) );
		$this->write( $raw );
		$this->cache = null;
		if ( ! $raw['collections'] && in_array( self::MAIN, $taken, true ) ) {
			$next               = $this->free_id( self::MAIN, $taken );
			$raw                = $this->raw();
			$raw['collections'] = array( $next => $raw['collections'][ self::MAIN ] );
			$raw['order']       = array( $next );
			$this->write( $raw );
		}
		return true;
	}

	public function delete(): void {
		$this->cache = null;
		delete_option( $this->option() );
	}
}
