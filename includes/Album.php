<?php
/**
 * An album on a page: one cover for each of its galleries. The galleries are on the same page, hidden until
 * their cover is chosen; each has its own address (#album-…), so it works without JavaScript.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Album {

	/**
	 * @param string[]                                                          $ids     Its galleries, in order.
	 * @param array<string, array{name: string, caption: string, cover: int}> $entries Own names and covers in this album.
	 */
	public static function html( Plugin $plugin, array $ids, array $opts, array $entries = array() ): string {
		$opts   = array_replace( $opts, array( 'limit' => 0, 'captions' => 'always', 'layout' => Plugin::is_placed( array_replace( $opts, array( 'captions' => 'always' ) ) ) ? $opts['layout'] : 'grid' ) );
		$names  = $plugin->store()->collections();
		$covers = array();
		$inside = '';
		$defs   = '';
		foreach ( $ids as $id ) {
			$id = (string) $id;
			if ( ! isset( $names[ $id ] ) ) {
				continue; // In the trash, or private.
			}
			$data = $plugin->store()->data( $id );
			if ( 'album' === ( $data['kind'] ?? '' ) ) {
				continue; // An album holds galleries, not other albums.
			}
			/** A gallery as it is shown on its own page (one that fills itself: the photos of now). */
			$data  = (array) apply_filters( 'taselo_gallery_view_data', $data, $id );
			$data  = (array) apply_filters( 'taselo_gallery_in_language', $data, $id ); // its words in the language of the page
			$own   = Framework\Options::resolve( $plugin->options(), array(), $data );
			$seen  = array_flip( $plugin->shown_keys( $data ) ); // not what is hidden, nor out of its dates
			$shown = Items::only( $data, static fn( string $key ): bool => 't' !== $key[0] && isset( $seen[ $key ] ) ); // A text is not a cover.
			$keys  = $plugin->keys( $shown, 'random' === $own['order'] ? 'manual' : (string) $own['order'], 0 );
			$all   = $plugin->load( $shown, array_slice( $keys, 0, 1 ), $own );
			if ( ! $all ) {
				continue;
			}
			$first   = $all[0];
			$entry   = (array) ( $entries[ $id ] ?? array() );
			$picture = absint( $entry['cover'] ?? 0 );
			$picture = $picture ? $picture : absint( $data['cover'] ?? 0 );
			$size    = $picture ? wp_get_attachment_image_src( $picture, 'full' ) : false;
			if ( $size ) {
				$first = array(
					'ratio' => max( 1, (int) $size[1] ) / max( 1, (int) $size[2] ),
					'image' => array(
						'id'    => $picture,
						'focus' => Plugin::focus( $picture ),
					),
				);
			}
			// A photo with a filter of its own has it on the cover too, with the colours of its gallery.
			$tone = isset( $first['image'] ) ? (string) ( $data['tones'][ 'i' . $first['image']['id'] ] ?? '' ) : '';
			$fx   = '';
			if ( isset( Plugin::svg_filters()[ $tone ] ) ) {
				$fid   = wp_unique_id( 'tsl-fx-' );
				$fx    = '--fx-' . $tone . ':url(#' . $fid . ')';
				$defs .= Plugin::svg_filter( $fid, $tone, $own );
			}
			$title  = (string) ( $entry['name'] ?? '' );
			$title  = '' !== $title ? $title : ( '' !== $own['heading'] ? $own['heading'] : (string) $names[ $id ] );
			$anchor = 'album-' . $id;
			/* translators: %d: number of photos */
			$count    = sprintf( _n( '%d photo', '%d photos', count( $keys ), 'taselo-gallery' ), count( $keys ) );
			$covers[] = array(
				'ratio'  => $first['ratio'],
				'cover'  => $first,
				'title'  => $title,
				'count'  => $count,
				'text'   => (string) ( $entry['caption'] ?? '' ),
				'id'     => $id,
				'anchor' => $anchor,
				'tone'   => $tone,
				'fx'     => $fx,
			);
			$inside  .= sprintf(
				'<section class="tsl-album__gallery" id="%1$s" aria-label="%2$s" tabindex="-1"><a class="tsl-album__back" href="#tsl-album"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>%3$s</a>%4$s</section>',
				esc_attr( $anchor ),
				esc_attr( $title ),
				esc_html__( 'All galleries', 'taselo-gallery' ),
				$plugin->render_html( $data, array_replace( $own, array( 'heading' => $title, 'cover_only' => false ) ) + array( '_collection' => $id, '_anchor' => $anchor ) )
			);
		}
		if ( ! $covers ) {
			return empty( $opts['_panel'] ) && current_user_can( 'edit_posts' ) ? '<p class="tsl-empty">' . esc_html__( 'This album has no galleries yet. Choose them in Taselo → Gallery.', 'taselo-gallery' ) . '</p>' : '';
		}
		$opts['_defs'] = $defs;
		/** A bar above the covers, from an add-on (a search among the photos of the album). */
		$bar = (string) apply_filters( 'taselo_gallery_bar', '', array( 'kind' => 'album' ), $opts );
		return '<div class="tsl-album" data-album><div class="tsl-album__covers" tabindex="-1">' . $plugin->shell( $opts, true, $plugin->tile_list( $covers, $opts, true, 0, count( $covers ) ), 'tsl-gal--covers', $bar ) . '</div>' . $inside . '</div>';
	}

	/** The cover of one gallery: a link to it, with its name, the number of its photos and a line of its own. */
	public static function cover_tile( array $tile, array $opts, string $style, string $sizes, int $index ): string {
		$first = $tile['cover'];
		if ( isset( $first['image'] ) ) {
			$attr = array(
				'loading'  => $index < 3 ? 'eager' : 'lazy',
				'decoding' => 'async',
				'sizes'    => $sizes,
				'class'    => 'tsl-gal__img',
				'alt'      => '',
				'style'    => Plugin::whole( $opts ) ? '' : sprintf( 'object-position:%d%% %d%%', $first['image']['focus'][0], $first['image']['focus'][1] ),
			);
			$img  = wp_get_attachment_image( $first['image']['id'], 'large', false, $attr );
		} else {
			$img = '' !== (string) ( $first['video']['poster'] ?? '' ) ? '<img class="tsl-gal__img" src="' . esc_url( $first['video']['poster'] ) . '" alt="" loading="lazy" decoding="async">' : '<span class="tsl-gal__img tsl-gal__img--blank"></span>';
		}
		return sprintf(
			'<li class="tsl-gal__item"%6$s%8$s style="%1$s"><a class="tsl-gal__fig tsl-gal__cover" href="#%2$s"><span class="tsl-gal__link">%3$s</span><span class="tsl-gal__cap"><b>%4$s</b> %7$s<span>%5$s</span></span></a></li>',
			esc_attr( $style . ( '' !== $tile['fx'] ? ';' . $tile['fx'] : '' ) ),
			esc_attr( $tile['anchor'] ),
			$img,
			esc_html( $tile['title'] ),
			esc_html( $tile['count'] ),
			empty( $opts['_panel'] ) ? '' : ' data-key="a' . esc_attr( $tile['id'] ) . '"',
			'' !== $tile['text'] ? '<span class="tsl-gal__about">' . esc_html( $tile['text'] ) . '</span> ' : '',
			Plugin::tone( $tile['tone'] )
		);
	}
}
