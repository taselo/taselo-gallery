<?php
/**
 * Brings galleries here from other gallery plugins: one way for all, and one Source for each plugin.
 *
 * Nothing of the other plugin is changed or deleted (the galleries of WordPress itself are in the pages: see Native). The photos come a few at a time, so a server that stops can go
 * on from there. When the other plugin is off, its shortcodes and blocks in the pages show the galleries brought here.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Import {

	/** @var array<string, Source> */
	private static array $sources = array();

	public function __construct( private Plugin $plugin ) {}

	/** @return array<string, Source> */
	public static function sources( Plugin $plugin ): array {
		if ( ! self::$sources ) {
			foreach ( array( new NextGEN( $plugin ), new FooGallery( $plugin ), new Modula( $plugin ), new Envira( $plugin ), new TenWeb( $plugin ), new Simply( $plugin ), new VisualPortfolio( $plugin ), new Robo( $plugin ), new Native( $plugin ) ) as $source ) {
				self::$sources[ $source->key() ] = $source;
			}
		}
		return self::$sources;
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'init', array( $this, 'pages' ), 99 );
	}

	public function routes(): void {
		register_rest_route(
			'taselo/v1',
			'/gallery/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'answer' ),
				'permission_callback' => fn() => $this->allowed(),
			)
		);
	}

	private function allowed(): bool {
		return current_user_can( $this->plugin->capability() ) && current_user_can( 'upload_files' );
	}

	/**
	 * The plugins with something that is not here yet.
	 *
	 * @return array<int, array{key: string, name: string}>
	 */
	public function waiting(): array {
		$out = array();
		foreach ( $this->allowed() ? self::sources( $this->plugin ) : array() as $key => $source ) {
			if ( $source->found() && array_diff( $source->full(), $source->whole() ) ) {
				$out[] = array(
					'key'  => $key,
					'name' => $source->name(),
				);
			}
		}
		return $out;
	}

	public function answer( WP_REST_Request $request ): WP_REST_Response {
		$source = self::sources( $this->plugin )[ (string) $request->get_param( 'from' ) ] ?? null;
		if ( ! $source ) {
			return new WP_REST_Response( array( 'sources' => array_values( array_map( array( $this, 'all' ), array_filter( self::sources( $this->plugin ), static fn( $s ) => $s->found() ) ) ) ) );
		}
		if ( ! $source->found() ) {
			/* translators: %s: name of a plugin. */
			return new WP_REST_Response( array( 'message' => sprintf( __( '%s has nothing on this site.', 'taselo-gallery' ), $source->name() ) ), 404 );
		}
		$id    = absint( $request->get_param( 'id' ) );
		$after = absint( $request->get_param( 'after' ) );
		return match ( (string) $request->get_param( 'action' ) ) {
			'photos'  => new WP_REST_Response( $source->photos( $id, $after ) ),
			'gallery' => new WP_REST_Response( $this->gallery( $source, $id, $after, (bool) $request->get_param( 'whole' ) ) ),
			'album'   => new WP_REST_Response( $this->album( $source, $id ) ),
			default   => new WP_REST_Response( $this->all( $source ) ),
		};
	}

	/** @return array<string, mixed> */
	private function all( Source $source ): array {
		return array(
			'key'       => $source->key(),
			'name'      => $source->name(),
			'words'     => $source->words(),
			'galleries' => $source->galleries(),
			'albums'    => $source->albums(),
			'active'    => $source->is_on(),
		);
	}

	/** Makes the gallery with its photos; one that is here already gets the photos it has not. */
	private function gallery( Source $source, int $from, int $upto, bool $whole ): array {
		$pack = $source->pack( $from, $upto );
		if ( ! $pack || ! array_filter( $pack['items'], static fn( $item ) => 'text' !== $item['kind'] ) ) {
			return array( 'id' => '', 'photos' => 0, 'left' => array() );
		}
		$editor = new Editor( $this->plugin );
		$id     = $source->map( 'g' )[ $from ] ?? '';
		$new    = '' === $id;
		$id     = $new ? $editor->begin( $pack['name'] ) : $id;
		$done   = in_array( $from, $source->whole(), true );
		$data   = $this->plugin->store()->data( $id );
		$before = Items::photos( $data );
		$added  = array_values( array_diff( Items::photos( $pack ), $before ) );
		// Files (or texts) that are not here yet.
		$more   = static fn( array $data, bool $texts ) => array_values( array_filter( $pack['items'], static fn( $item ) => 'photo' !== $item['kind'] && ( 'text' === $item['kind'] ) === $texts && ! in_array( Items::key( $item ), Items::keys( $data ), true ) ) );
		$videos = count( $more( $data, false ) );
		if ( $new || $added || $videos || ( ! $done && $more( $data, true ) ) ) {
			// The tags of the photos that have come since.
			$tags  = isset( $pack['tags'] ) && ( $new || ! $done ) ? ( $pack['tags'] )( $added ) : array();
			$first = $new ? array_replace( array( 'kind' => 'photos' ), $pack['first'] ) : array();
			// The draft gets them too: publishing it must not take them away.
			$editor->amend(
				$id,
				static function ( array $data ) use ( $pack, $before, $added, $done, $tags, $first, $more ): array {
					$old           = Items::photos( $data );
					$photos        = array_values( array_diff( $added, $old ) );
					$clips         = $more( $data, false );
					$texts         = $done ? array() : $more( $data, true );
					$data['links'] = (array) ( $data['links'] ?? array() ) + array_intersect_key( $pack['links'], array_flip( $photos ) );
					// Everything has one order: the new items go at the end of it, in the order they had there.
					$keys          = array_map( array( Items::class, 'key' ), array_merge( Items::of_photos( $photos ), $clips, $texts ) );
					$there         = $pack['items'];
					$data['items'] = array_merge( $data['items'], array_values( array_filter( $there, static fn( $item ) => in_array( Items::key( $item ), $keys, true ) ) ) );
					if ( $keys && ! $done && array_values( array_intersect( $old, $before ) ) === array_values( array_intersect( $before, $old ) ) ) {
						// The rest of a stopped import: the order it had there again, and then what was added here. Not over an order made in the draft.
						$data = Items::in_order( $data, array_map( array( Items::class, 'key' ), $there ) );
					}
					// Photos hidden there are hidden here too, once they are in.
					$data['hidden'] = array_values( array_unique( array_merge( (array) ( $data['hidden'] ?? array() ), array_intersect( (array) ( $pack['hidden'] ?? array() ), $keys ) ) ) );
					return array_replace( self::with_tags( $data, $tags ), $first );
				}
			);
		}
		$source->put( 'g', $from, $id );
		foreach ( $pack['names'] as $name ) {
			$source->put( 'gn', (string) $name, $from );
		}
		if ( $whole ) {
			$source->put( 'd', $from, '1' );
			$source->brought( $from, $id );
		}
		return array(
			'id'     => $id,
			'photos' => count( $added ),
			'videos' => $videos,
			'left'   => $whole ? $pack['left'] : array(),
		);
	}

	/** Adds the categories that are not there yet. One with the same name is the same category. */
	private static function with_tags( array $data, array $tags ): array {
		$kept   = array_column( (array) ( $data['categories'] ?? array() ), null, 'id' );
		$names  = array();
		$as     = array();
		$tagged = (array) ( $data['tagged'] ?? array() );
		foreach ( $kept as $key => $category ) {
			$names[ mb_strtolower( (string) $category['name'] ) ] = (string) $key;
		}
		foreach ( $tags['categories'] ?? array() as $category ) {
			$key                   = isset( $kept[ $category['id'] ] ) ? $category['id'] : ( $names[ mb_strtolower( $category['name'] ) ] ?? $category['id'] );
			$as[ $category['id'] ] = $key;
			$kept                 += array( $key => $category );
		}
		foreach ( $tags['tagged'] ?? array() as $photo => $keys ) {
			$tagged[ $photo ] = array_values( array_unique( array_merge( (array) ( $tagged[ $photo ] ?? array() ), array_map( static fn( $key ) => $as[ $key ], $keys ) ) ) );
		}
		return $as ? array_replace( $data, array( 'categories' => array_values( $kept ), 'tagged' => $tagged ) ) : $data;
	}

	/** Makes the album with the galleries of it that are here. */
	private function album( Source $source, int $from ): array {
		$album = $source->album( $from );
		$here  = $source->map( 'g' );
		$items = $album ? array_values( array_filter( array_map( static fn( $id ) => $here[ $id ] ?? '', $album['items'] ) ) ) : array();
		if ( ! $items ) {
			return array( 'id' => '' );
		}
		$editor = new Editor( $this->plugin );
		$id     = $source->map( 'a' )[ $from ] ?? '';
		$new    = '' === $id;
		$id     = $new ? $editor->fresh( $album['name'] ) : $id;
		$items  = array_diff( $items, (array) ( $this->plugin->store()->data( $id )['albums'] ?? array() ) );
		if ( $new || $items ) {
			$editor->amend(
				$id,
				static fn( array $data ) => array_replace(
					$data,
					array(
						'kind'   => 'album',
						'albums' => array_values( array_unique( array_merge( (array) ( $data['albums'] ?? array() ), $items ) ) ),
					),
					$new ? array( 'cover' => $album['cover'] ) : array()
				)
			);
		}
		$source->put( 'a', $from, $id );
		foreach ( $album['names'] as $name ) {
			$source->put( 'an', (string) $name, $from );
		}
		return array( 'id' => $new ? $id : '' );
	}

	/* The pages that already show those galleries ------------------------------------------ */

	/** With the other plugin off, its shortcodes and blocks show the galleries brought here. */
	public function pages(): void {
		foreach ( self::sources( $this->plugin ) as $source ) {
			if ( ! get_option( $source->option() ) || $source->is_on() ) {
				continue;
			}
			foreach ( array_merge( $source->tags(), $source->shared_tags() ) as $tag ) {
				if ( ! shortcode_exists( $tag ) ) {
					add_shortcode( $tag, array( $this, 'shortcode' ) );
				}
			}
			foreach ( $source->blocks() as $name ) {
				add_filter( 'render_block_' . $name, array( $this, 'block' ), 10, 2 );
			}
		}
	}

	/** @param array<string, string>|string $atts */
	public function shortcode( $atts, ?string $content, string $tag ): string {
		foreach ( self::sources( $this->plugin ) as $source ) {
			if ( in_array( $tag, $source->tags(), true ) || in_array( $tag, $source->shared_tags(), true ) ) {
				return $this->show( $source, $tag, is_array( $atts ) ? array_change_key_case( $atts ) : array(), (string) $content );
			}
		}
		return '';
	}

	/** @param array<string, mixed> $block */
	public function block( string $html, array $block ): string {
		$name = (string) ( $block['blockName'] ?? '' );
		foreach ( ! \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ? self::sources( $this->plugin ) : array() as $source ) {
			if ( in_array( $name, $source->blocks(), true ) && ( '' === trim( $html ) || $source->leaves() ) ) {
				return $this->show( $source, $name, array_change_key_case( (array) ( $block['attrs'] ?? array() ) ), '', (string) ( $block['attrs']['align'] ?? '' ) ) ?: $html;
			}
		}
		return $html;
	}

	private function show( Source $source, string $tag, array $atts, string $content, string $align = '' ): string {
		$special = $source->special( $tag, $atts, $content );
		if ( null !== $special ) {
			return $special;
		}
		$asked = $source->asks( $tag, $atts );
		if ( 'p' === $asked['kind'] ) {
			return do_shortcode( '[gallery ids="' . implode( ',', array_map( 'absint', $asked['ids'] ) ) . '" link="file" size="medium_large"]' );
		}
		$out = '';
		foreach ( $source->ours( $asked ) as $id ) {
			$out .= do_shortcode( sprintf( '[taselo_gallery collection="%s"%s]', esc_attr( $id ), '' !== $asked['layout'] ? ' layout="' . esc_attr( $asked['layout'] ) . '"' : '' ) );
		}
		return '' !== $out && in_array( $align, array( 'wide', 'full' ), true ) ? '<div class="align' . $align . '">' . $out . '</div>' : $out;
	}
}
