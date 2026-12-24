<?php
/**
 * A gallery plugin that galleries can be brought here from. It is only read, also when it is switched off.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

abstract class Source {

	/** Words in the names of its layouts, and our nearest layout. */
	protected const LAYOUTS = array();

	public function __construct( protected Plugin $plugin ) {}

	abstract public function key(): string;

	abstract public function name(): string;

	/** The main file of the plugin, as a pattern: says whether it is on in a site that is not this one. */
	abstract public function file(): string;

	abstract public function is_on(): bool;

	/** @return string[] Shortcodes with its name. */
	abstract public function tags(): array;

	/** @return string[] Shortcodes that other plugins may have too. */
	public function shared_tags(): array {
		return array();
	}

	/** @return string[] Blocks that show nothing when the plugin is off. */
	public function blocks(): array {
		return array();
	}

	/** Whether its blocks, with the plugin off, leave something bare in the page, that our gallery takes the place of. */
	public function leaves(): bool {
		return false;
	}

	/** @return string[] Its blocks that have others inside, and show nothing when the plugin is off. */
	public function around(): array {
		return array();
	}

	/**
	 * What is brought and what is not, for the owner.
	 *
	 * @return array{intro: string, not: string, off: string, done?: string} Done: what to say once the galleries have come.
	 */
	abstract public function words(): array;

	/** Whether the plugin has ever been on this site. */
	abstract public function found(): bool;

	/** @return int[] Galleries with something to bring. */
	abstract public function full(): array;

	/** @return array<int, array<string, mixed>> */
	abstract public function galleries(): array;

	/** @return array<int, array{id: int, name: string, items: int[]}> */
	public function albums(): array {
		return array();
	}

	/**
	 * Gets some photos ready, for some seconds, and says where it has got to.
	 *
	 * @return array{after: int, done: int, missing: array, kept: array, end: bool}
	 */
	abstract public function photos( int $id, int $after ): array;

	/**
	 * A gallery as ours: name, items (see Items), links, hidden, tags (a function of the
	 * photos that are new here), first (options of a new gallery), left (what does not come, in words) and names
	 * (other names the shortcodes have for it).
	 *
	 * @return array<string, mixed>|null
	 */
	abstract public function pack( int $id, int $upto ): ?array;

	/** @return array{name: string, items: int[], cover: int, names: string[]}|null */
	public function album( int $id ): ?array {
		return null;
	}

	/**
	 * What a shortcode or a block asks for.
	 *
	 * @param string $tag  The shortcode, or the name of the block.
	 * @param array  $atts With small letters.
	 * @return array{kind: string, ids: array<int, int|string>, layout: string} Kind: g galleries, a albums, p photos of the media library.
	 */
	abstract public function asks( string $tag, array $atts ): array;

	/**
	 * Whether the one who imports may take that gallery: they could change it where it is. With the other plugin off,
	 * its galleries are judged as posts: one's own, or those of others for who edits them.
	 */
	protected static function may( int $author, int $post = 0 ): bool {
		if ( $post && get_post_type_object( (string) get_post_type( $post ) ) ) {
			return current_user_can( 'edit_post', $post );
		}
		return $author && get_current_user_id() === $author ? current_user_can( 'edit_posts' ) : current_user_can( 'edit_others_posts' );
	}

	/** Whether visitors could see that gallery where it was. */
	public function open( int $id ): bool {
		return true;
	}

	/** A gallery has come whole as our gallery $id. */
	public function brought( int $from, string $id ): void {}

	/** Something that needs its own way to be shown. Null: the usual one. */
	public function special( string $tag, array $atts, string $content ): ?string {
		return null;
	}

	/* What has come ------------------------------------------------------------------------ */

	public function option(): string {
		return 'taselo_gallery_' . $this->key();
	}

	/**
	 * What is already here. A gallery deleted since is not.
	 *
	 * @param string $kind g for galleries, a for albums.
	 * @return array<int, string> Its number there => our gallery.
	 */
	public function map( string $kind ): array {
		$map = (array) get_option( $this->option(), array() );
		return array_intersect( array_map( 'strval', (array) ( $map[ $kind ] ?? array() ) ), array_map( 'strval', array_keys( $this->plugin->store()->collections() ) ) );
	}

	/**
	 * The galleries that came whole. A stopped import leaves some that have to go on.
	 *
	 * @return int[]
	 */
	public function whole(): array {
		$map = (array) get_option( $this->option(), array() );
		return array_keys( array_intersect_key( $this->map( 'g' ), (array) ( $map['d'] ?? array() ) ) );
	}

	/** @param string $kind g, a, d (came whole), or gn and an for the other names of galleries and albums. */
	public function put( string $kind, int|string $from, int|string $to ): void {
		$map                   = (array) get_option( $this->option(), array() );
		$map[ $kind ][ $from ] = $to;
		update_option( $this->option(), $map, true ); // The shortcodes ask for it on every page.
	}

	/** The number of a gallery or album, from its number or its other name. */
	public function number( string $kind, int|string $name ): int {
		$map = (array) get_option( $this->option(), array() );
		$id  = is_numeric( $name ) ? absint( $name ) : 0;
		return $id && isset( $map[ $kind ][ $id ] ) ? $id : absint( $map[ $kind . 'n' ][ (string) $name ] ?? $id );
	}

	/**
	 * Our galleries for what a shortcode or a block asks.
	 *
	 * @param array{kind: string, ids: array<int, int|string>, layout: string} $asked
	 * @return string[]
	 */
	public function ours( array $asked ): array {
		$here = in_array( $asked['kind'], array( 'g', 'a' ), true ) ? $this->map( $asked['kind'] ) : array();
		$out  = array();
		foreach ( $here ? $asked['ids'] : array() as $name ) {
			$id = $this->number( $asked['kind'], $name );
			if ( isset( $here[ $id ] ) && $this->open( $id ) ) {
				$out[] = $here[ $id ];
			}
		}
		return $out;
	}

	public static function layout( string $display ): string {
		foreach ( static::LAYOUTS as $word => $layout ) {
			if ( '' !== $display && str_contains( $display, (string) $word ) ) {
				return isset( Plugin::kinds()[ $layout ] ) ? $layout : '';
			}
		}
		return '';
	}

	/** @return int[] */
	protected static function numbers( mixed $list ): array {
		return array_values( array_filter( array_map( 'absint', is_array( $list ) ? array_filter( $list, 'is_scalar' ) : (array) preg_split( '~[,\s]+~', (string) $list ) ) ) );
	}
}
