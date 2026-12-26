<?php
/**
 * No lock-in. When the plugin is switched off, every gallery in the site's pages becomes a
 * normal WordPress gallery (photos, captions, videos, then the texts), in Elementor too. So do the shortcodes and blocks
 * of the plugins that galleries came from, which this plugin was showing because those are off (see Import). A gallery
 * with a password does not: nobody sees it while the plugin is off. When it is switched on again, the galleries that nobody
 * changed in the meantime become what they were.
 *
 * Updates do not go through here: WordPress does not call these hooks for an update.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Handover {

	private const BLOCK = '~<!-- wp:taselo/gallery\s+(?:(\{.*?\})\s+)?/-->~s';

	/** Plugin switched off. */
	public static function hand_over( bool $network = false ): void {
		if ( ! $network && is_plugin_active_for_network( plugin_basename( TASELO_GALLERY_FILE ) ) ) {
			return; // Still on, for the whole network.
		}
		self::each_site( $network, array( self::class, 'hand_over_here' ) );
	}

	/** Plugin switched on again. */
	public static function take_back( bool $network = false ): void {
		self::each_site( $network, array( self::class, 'take_back_here' ) );
	}

	/** This site or, for a whole network, all those where the plugin is not also switched on by itself. */
	private static function each_site( bool $network, callable $do ): void {
		if ( ! $network || ! is_multisite() ) {
			$do();
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site ) {
			switch_to_blog( (int) $site );
			if ( ! in_array( plugin_basename( TASELO_GALLERY_FILE ), (array) get_option( 'active_plugins', array() ), true ) ) {
				$do();
			}
			restore_current_blog();
		}
	}

	private static function hand_over_here(): void {
		$others  = self::others();
		$tags    = self::other_tags( $others );
		$needles = array_map( static fn( $tag ) => '[' . $tag, array_keys( $tags ) );
		$blocks  = array_merge( array(), ...array_values( array_map( static fn( $source ) => array_fill_keys( $source->blocks(), $source ), $others ) ) );
		self::rewrite(
			array_merge( array( '<!-- wp:taselo/gallery', '[taselo_gallery' ), $needles, array_map( static fn( $name ) => '<!-- wp:' . $name, array_keys( $blocks ) ) ),
			static function ( string $content ) use ( $tags, $blocks ): string {
				$content = self::blocks_out( self::tags_out( $content, $tags ), $blocks );
				$content = (string) preg_replace_callback(
					self::BLOCK,
					static fn( array $m ) => self::native_block( isset( $m[1] ) ? (array) json_decode( $m[1], true ) : array(), $m[0] ),
					$content
				);
				return self::shortcodes_out( $content );
			}
		);
		self::elementor(
			array_merge( array( '"taselo-gallery"', '[taselo_gallery' ), $needles ),
			static function ( array $el ) use ( $tags ): array {
				$settings = (array) ( $el['settings'] ?? array() );
				if ( 'taselo-gallery' === ( $el['widgetType'] ?? '' ) ) {
					$inner = self::native_shortcode( Elementor::attributes( $settings ) );
					if ( '' === ( $settings['collection'] ?? '' ) || '' === $inner ) {
						return $el;
					}
					// Photos and videos in a text widget; its margins and the like stay.
					$el['widgetType'] = 'text-editor';
					$el['settings']   = array( 'editor' => '<!--taselo-el:' . base64_encode( (string) wp_json_encode( $settings ) ) . ':' . md5( $inner ) . '-->' . $inner . '<!--/taselo-el-->' ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- what the widget was, to bring it back.
						+ array_filter( $settings, static fn( $key ) => '_' === ( (string) $key )[0], ARRAY_FILTER_USE_KEY );
					return $el;
				}
				array_walk_recursive( $settings, static fn( &$v ) => $v = is_string( $v ) ? self::shortcodes_out( self::tags_out( $v, $tags ) ) : $v );
				$el['settings'] = $settings;
				return $el;
			}
		);
	}

	private static function shortcodes_out( string $content ): string {
		return (string) preg_replace_callback(
			'~\[taselo_gallery([^\]]*)\]~',
			static function ( array $m ): string {
				$atts = shortcode_parse_atts( $m[1] );
				$atts = is_array( $atts ) ? $atts : array();
				return self::marked( $m[0], self::native_shortcode( array_replace( $atts, array( 'collection' => (string) ( $atts['collection'] ?? $atts['id'] ?? '' ) ) ) ) );
			},
			$content
		);
	}

	/** What takes the place of a shortcode, with the shortcode inside to bring it back. */
	private static function marked( string $shortcode, string $html ): string {
		return '' === $html ? $shortcode : '<!--taselo:' . base64_encode( $shortcode ) . ':' . self::sum( $html ) . '-->' . $html . '<!--/taselo-->'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- keeps the shortcode readable by WordPress only.
	}

	/** The editors write spaces, entities and the end of a tag in their own way: that changes nothing. */
	private static function sum( string $html ): string {
		return md5( (string) preg_replace( '~\s+|/(?=>)~', '', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/* Plugins that galleries came from ---------------------------------------------------- */

	/**
	 * Those that this plugin shows in the pages of this site: not those that are on.
	 *
	 * @return array<string, Source>
	 */
	private static function others(): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$here = ! is_multisite() || ! ms_is_switched();
		return array_filter(
			Import::sources( Plugin::instance() ),
			static fn( Source $source ) => get_option( $source->option() ) && ! preg_grep( $source->file(), array_filter( $active, 'is_string' ) ) && ! ( $here && $source->is_on() )
		);
	}

	/**
	 * Their shortcodes that this plugin shows.
	 *
	 * @param array<string, Source> $others
	 * @return array<string, Source>
	 */
	private static function other_tags( array $others ): array {
		global $shortcode_tags;
		$out = array();
		foreach ( $others as $source ) {
			$tags = array_merge( $source->tags(), $source->shared_tags() );
			$tags = is_multisite() && ms_is_switched()
				? $source->tags() // Who shows the others on that site is not known here.
				: array_filter( $tags, static fn( $tag ) => is_array( $shortcode_tags[ $tag ] ?? null ) && ( $shortcode_tags[ $tag ][0] ?? null ) instanceof Import );
			$out += array_fill_keys( $tags, $source );
		}
		return $out;
	}

	/**
	 * Their blocks, which show nothing by themselves.
	 *
	 * @param array<string, Source> $blocks
	 */
	private static function blocks_out( string $content, array $blocks ): string {
		if ( ! $blocks || ! str_contains( $content, '<!-- wp:' ) ) {
			return $content;
		}
		$name_of = static fn( array $names ) => implode( '|', array_map( static fn( $name ) => preg_quote( $name, '~' ), $names ) );
		$around  = array_filter( array_keys( $blocks ), static fn( $name ) => in_array( $name, $blocks[ $name ]->around(), true ) );
		$native  = static function ( array $m ) use ( $blocks ): string {
			$source = $blocks[ $m[1] ];
			$atts   = (array) json_decode( $m[2], true );
			$asked  = $source->asks( $m[1], array_change_key_case( $atts ) );
			$shown  = array_intersect_key( $atts, array( 'align' => '' ) );
			if ( 'p' === $asked['kind'] ) {
				return self::native_block( $shown + array( 'photos' => $asked['ids'] ), $m[0] );
			}
			$ours = $source->ours( $asked );
			return $ours ? self::native_block( $shown + array( 'collection' => $ours[0], 'more' => array_slice( $ours, 1 ) ), $m[0] ) : $m[0];
		};
		$content = preg_replace_callback( '~<!-- wp:(' . $name_of( array_keys( $blocks ) ) . ')\s+(\{.*?\})\s+/-->~s', $native, $content ) ?? $content;
		// One of these is never inside another.
		return $around ? ( preg_replace_callback( '~<!-- wp:(' . $name_of( $around ) . ')\s+(\{(?:(?!-->).)*\})\s+-->.*?<!-- /wp:\1 -->~s', $native, $content ) ?? $content ) : $content;
	}

	/**
	 * Shortcodes inside comments are left alone: blocks keep their options there.
	 *
	 * @param array<string, Source> $tags
	 */
	private static function tags_out( string $content, array $tags ): string {
		if ( ! $tags || ! str_contains( $content, '[' ) ) {
			return $content;
		}
		return preg_replace_callback(
			'/<!--.*?-->(*SKIP)(*FAIL)|' . get_shortcode_regex( array_keys( $tags ) ) . '/s',
			static function ( array $m ) use ( $tags ): string {
				// Written to be read, or around other blocks.
				if ( ( '[' === $m[1] && ']' === ( $m[6] ?? '' ) ) || str_contains( $m[0], '<!--' ) ) {
					return $m[0];
				}
				$atts = shortcode_parse_atts( $m[3] );
				return $m[1] . self::marked( substr( $m[0], strlen( $m[1] ), strlen( $m[0] ) - strlen( $m[1] ) - strlen( $m[6] ?? '' ) ), self::other( $tags[ $m[2] ], $m[2], array_change_key_case( is_array( $atts ) ? $atts : array() ), $m[5] ?? '' ) ) . ( $m[6] ?? '' );
			},
			$content
		) ?? $content;
	}

	/** One of their shortcodes as WordPress' own: the same galleries that Import::show() shows. */
	private static function other( Source $source, string $tag, array $atts, string $content ): string {
		if ( 'singlepic' === $tag ) {
			return self::nextgen_photo( $atts, (int) preg_replace( '~\D.*~', '', (string) ( $atts['ids'] ?? $atts['id'] ?? '' ) ), $content );
		}
		$asked = $source->asks( $tag, $atts );
		if ( 'p' === $asked['kind'] ) {
			return self::native_shortcode( array( 'photos' => $asked['ids'] ) );
		}
		return implode( '', array_map( static fn( $id ) => self::native_shortcode( array( 'collection' => $id ) ), $source->ours( $asked ) ) );
	}

	/** One photo, as NextGEN::single() shows it and as WordPress writes it in a text. */
	private static function nextgen_photo( array $atts, int $pid, string $content ): string {
		global $wpdb;
		$id = $pid ? (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- once, when the plugin is switched off.
			$wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_taselo_nextgen' AND m.meta_value = %s WHERE p.post_type = 'attachment' AND p.post_status <> 'trash' ORDER BY p.ID LIMIT 1", (string) $pid )
		) : 0;
		$wide = absint( $atts['w'] ?? 0 );
		$file = $id ? wp_get_attachment_image_src( $id, $wide ? array( $wide, absint( $atts['h'] ?? 0 ) ?: 9999 ) : 'large' ) : false;
		if ( ! $file ) {
			return '';
		}
		$side = 'align' . ( in_array( $atts['float'] ?? '', array( 'left', 'right', 'center' ), true ) ? $atts['float'] : 'none' );
		$text = trim( wp_kses_post( '' !== trim( $content ) ? $content : (string) wp_get_attachment_caption( $id ) ) );
		$link = esc_url( (string) ( $atts['link'] ?? '' ) );
		$img  = sprintf(
			'<img class="%s%swp-image-%d" src="%s" alt="%s" width="%d" height="%d" />',
			'' === $text ? $side . ' ' : '',
			$wide ? '' : 'size-large ',
			$id,
			esc_url( $file[0] ),
			esc_attr( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
			$file[1],
			$file[2]
		);
		$img  = $link ? '<a href="' . $link . '">' . $img . '</a>' : $img;
		return '' === $text ? $img : sprintf( '[caption id="attachment_%d" align="%s" width="%d"]%s %s[/caption]', $id, $side, $file[1], $img, str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $text ) );
	}

	/* Back ------------------------------------------------------------------------------ */

	private static function shortcodes_back( string $content ): string {
		return (string) preg_replace_callback(
			'~<!--taselo:([A-Za-z0-9+/=]+)(?::([0-9a-f]{32}))?-->(.*?)<!--/taselo-->~s',
			static function ( array $m ): string {
				$source = (string) base64_decode( $m[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- written by marked().
				// Changed by hand, or with nothing to show in its place: it stays as it is.
				return ( '' !== $m[2] && self::sum( $m[3] ) !== $m[2] ) || ! self::has( $source ) ? $m[0] : $source;
			},
			$content
		);
	}

	/**
	 * Whether the gallery of a block or a shortcode is still here. If it is not (its data were deleted),
	 * the page keeps the WordPress gallery: there would be nothing to show in its place.
	 */
	private static function has( string $source ): bool {
		$store = Plugin::instance()->store();
		$all   = array_filter( array_keys( $store->collections() ), static fn( $id ): bool => ! $store->is_blank( (string) $id ) );
		if ( ! $all ) {
			return false;
		}
		if ( preg_match( '~"collection":"([^"]+)"|\bcollection="([^"]+)"~', $source, $m ) ) {
			return in_array( '' !== $m[1] ? $m[1] : $m[2], array_map( 'strval', $all ), true );
		}
		return true;
	}

	private static function take_back_here(): void {
		self::rewrite(
			array( '"taseloGallery":', '<!--taselo:' ),
			static function ( string $content ): string {
				$content = (string) preg_replace_callback(
					'~<!-- wp:group (\{"metadata":\{"name":"Taselo Gallery","taseloGallery":.*?\}) -->(.*?)<!-- /wp:group -->~s',
					static function ( array $m ): string {
						$attrs = json_decode( $m[1], true );
						$kept  = is_array( $attrs ) ? ( $attrs['metadata']['taseloGallery'] ?? null ) : null;
						if ( ! is_array( $kept ) || ( $kept['sum'] ?? '' ) !== md5( trim( $m[2] ) ) ) {
							return $m[0]; // Changed by hand: it stays as it is.
						}
						$block = (string) base64_decode( (string) $kept['block'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- written by native_block().
						return self::has( $block ) ? $block : $m[0];
					},
					$content
				);
				return self::shortcodes_back( $content );
			}
		);
		self::elementor(
			array( '<!--taselo-el:', '<!--taselo:' ),
			static function ( array $el ): array {
				$settings = (array) ( $el['settings'] ?? array() );
				if ( 'text-editor' === ( $el['widgetType'] ?? '' ) && preg_match( '~^<!--taselo-el:([A-Za-z0-9+/=]+):([0-9a-f]{32})-->(.*)<!--/taselo-el-->$~s', (string) ( $settings['editor'] ?? '' ), $m ) ) {
					$kept = json_decode( (string) base64_decode( $m[1], true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- written by hand_over().
					if ( is_array( $kept ) && md5( $m[3] ) === $m[2] && self::has( '"collection":"' . (string) ( $kept['collection'] ?? '' ) . '"' ) ) {
						unset( $settings['editor'] );
						$el['widgetType'] = 'taselo-gallery';
						$el['settings']   = $settings + $kept;
					}
					return $el; // Changed by hand: it stays as it is.
				}
				array_walk_recursive( $settings, static fn( &$v ) => $v = is_string( $v ) ? self::shortcodes_back( $v ) : $v );
				$el['settings'] = $settings;
				return $el;
			}
		);
	}

	/**
	 * Changes the widgets of the pages made with Elementor.
	 *
	 * @param string[]               $needles
	 * @param callable(array): array $change
	 */
	private static function elementor( array $needles, callable $change ): void {
		global $wpdb;
		$rows = array();
		foreach ( $needles as $needle ) {
			$rows += (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- once, when the plugin is switched on or off.
				$wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND m.meta_value LIKE %s", '%' . $wpdb->esc_like( $needle ) . '%' ),
				OBJECT_K
			);
		}
		$walk = static function ( array $elements ) use ( &$walk, $change ): array {
			foreach ( $elements as $i => $el ) {
				if ( is_array( $el ) ) {
					$el = $change( $el );
					if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
						$el['elements'] = $walk( $el['elements'] );
					}
					$elements[ $i ] = $el;
				}
			}
			return $elements;
		};
		foreach ( $rows as $row ) {
			$data = json_decode( (string) $row->meta_value, true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$new = $walk( $data );
			if ( $new !== $data ) {
				update_post_meta( (int) $row->post_id, '_elementor_data', wp_slash( (string) wp_json_encode( $new ) ) );
				foreach ( array( '_elementor_element_cache', '_elementor_page_assets' ) as $old ) {
					delete_post_meta( (int) $row->post_id, $old );
				}
				Uses::forget();
			}
		}
	}

	/**
	 * Changes the content of posts, pages, patterns, templates and block widgets, quietly:
	 * no revision, and the date of the last change stays the same.
	 *
	 * @param string[]                 $needles
	 * @param callable(string): string $change
	 */
	private static function rewrite( array $needles, callable $change ): void {
		global $wpdb;
		$posts = array();
		foreach ( $needles as $needle ) {
			$posts += (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- once, when the plugin is switched on or off.
				$wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE %s", '%' . $wpdb->esc_like( $needle ) . '%' ),
				OBJECT_K
			);
		}
		foreach ( $posts as $post ) {
			$new = $change( (string) $post->post_content );
			if ( '' !== $new && $new !== $post->post_content ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- see above.
				clean_post_cache( (int) $post->ID );
				Uses::forget(); // with no save_post, the list of the pages is told here
			}
		}
		$widgets = get_option( 'widget_block' );
		if ( is_array( $widgets ) ) {
			$changed = $widgets;
			foreach ( $changed as $i => $widget ) {
				if ( is_array( $widget ) && isset( $widget['content'] ) && is_string( $widget['content'] ) ) {
					$new = $change( $widget['content'] );
					if ( '' !== $new ) {
						$changed[ $i ]['content'] = $new;
					}
				}
			}
			if ( $changed !== $widgets ) {
				update_option( 'widget_block', $changed );
			}
		}
	}

	/**
	 * The galleries a block or shortcode shows: one, or all those of an album. None when it names one
	 * that does not exist any more, as Block::view() does.
	 *
	 * @return array<int, array{heading: string, columns: int, whole: bool, data: array<string, mixed>}>
	 */
	private static function galleries( array $attrs ): array {
		$plugin = Plugin::instance();
		$store  = $plugin->store();
		$names  = $store->collections();
		if ( isset( $attrs['photos'] ) ) { // Not a gallery: photos written in the page.
			return array(
				array(
					'heading' => '',
					'columns' => 3,
					'whole'   => false,
					'data'    => $plugin->export( array( 'items' => Items::of_photos( (array) $attrs['photos'] ) ) ),
				),
			);
		}
		$wanted = (string) ( $attrs['collection'] ?? '' );
		if ( '' !== $wanted && ! isset( $names[ $wanted ] ) ) {
			return array();
		}
		$id     = $store->resolve( $wanted );
		$saved  = $store->data( $id );
		if ( Lock::has( $saved ) ) {
			return array(); // A gallery with a password does not become one that everybody sees.
		}
		$ids    = 'album' === ( $saved['kind'] ?? '' ) ? (array) ( $saved['albums'] ?? array() ) : array( $id );
		$out    = array();
		foreach ( $ids as $one ) {
			if ( ! isset( $names[ $one ] ) ) {
				continue;
			}
			$data  = $store->data( $one );
			if ( Lock::has( $data ) ) {
				continue;
			}
			$seen  = array_flip( $plugin->shown_keys( $data ) );
			$data  = Items::only( $data, static fn( string $key ): bool => isset( $seen[ $key ] ) ); // what is hidden stays out of the page
			$opts  = Framework\Options::resolve( $plugin->options(), $one === $id ? $attrs : array(), $data );
			$out[] = array(
				'heading' => ( $saved['entries'][ $one ]['name'] ?? '' ) ?: ( '' !== $opts['heading'] ? $opts['heading'] : ( $one === $id ? '' : $names[ $one ] ) ),
				'columns' => max( 1, min( 8, (int) $opts['columns'] ) ),
				'whole'   => Plugin::whole( $opts ),
				'data'    => $plugin->export( $data ),
			);
		}
		foreach ( (array) ( $attrs['more'] ?? array() ) as $one ) { // What showed more than one of them.
			$out = array_merge( $out, self::galleries( array( 'collection' => $one ) ) );
		}
		return $out;
	}

	private static function native_block( array $attrs, string $original ): string {
		$inner = '';
		foreach ( self::galleries( $attrs ) as $g ) {
			[ $photos, $files, $texts ] = self::parts( $g['data'] );
			if ( '' !== $g['heading'] ) {
				$inner .= "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $g['heading'] ) . "</h2>\n<!-- /wp:heading -->\n\n";
			}
			if ( $photos ) {
				$inner .= '<!-- wp:gallery ' . self::json( array( 'columns' => $g['columns'] ) + ( $g['whole'] ? array( 'imageCrop' => false ) : array() ) + array( 'linkTo' => 'media' ) ) . " -->\n"
					. '<figure class="wp-block-gallery has-nested-images columns-' . $g['columns'] . ( $g['whole'] ? '' : ' is-cropped' ) . '">';
				foreach ( $photos as $image ) {
					$inner .= self::image( $image );
				}
				$inner .= "</figure>\n<!-- /wp:gallery -->\n\n";
			}
			foreach ( $files as $video ) {
				$inner .= self::video( $video );
			}
			foreach ( $texts as $text ) {
				$inner .= self::text( $text, "<!-- wp:paragraph -->\n<p>", "</p>\n<!-- /wp:paragraph -->\n\n" );
			}
		}
		if ( '' === $inner ) {
			return $original; // An empty gallery has nothing to leave behind.
		}
		$align = in_array( $attrs['align'] ?? '', array( 'wide', 'full' ), true ) ? (string) $attrs['align'] : '';
		$inner = "\n<div class=\"wp-block-group" . ( $align ? ' align' . $align : '' ) . '">' . trim( $inner ) . "</div>\n";
		$group = array(
			'metadata' => array(
				'name'          => 'Taselo Gallery',
				'taseloGallery' => array(
					'block' => base64_encode( $original ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a block comment cannot hold another one.
					'sum'   => md5( trim( $inner ) ),
				),
			),
		);
		if ( $align ) {
			$group['align'] = $align;
		}
		return '<!-- wp:group ' . self::json( $group ) . ' -->' . $inner . '<!-- /wp:group -->';
	}

	private static function image( array $image ): string {
		$large = wp_get_attachment_image_src( $image['id'], 'large' );
		$cap   = '' !== $image['caption'] ? '<figcaption class="wp-element-caption">' . esc_html( $image['caption'] ) . '</figcaption>' : '';
		$attrs = array(
			'id'              => $image['id'],
			'sizeSlug'        => 'large',
			'linkDestination' => $image['link'] ? 'custom' : 'media',
		);
		return '<!-- wp:image ' . self::json( $attrs ) . " -->\n"
			. '<figure class="wp-block-image size-large"><a href="' . esc_url( $image['link'] ? $image['link']['url'] : $image['full'] ) . '"><img src="' . esc_url( $large ? $large[0] : $image['full'] ) . '" alt="' . esc_attr( $image['alt'] ) . '" class="wp-image-' . (int) $image['id'] . '"/></a>' . $cap . "</figure>\n<!-- /wp:image -->\n\n";
	}

	private static function video( array $video ): string {
		$cap = '' !== $video['caption'] ? '<figcaption class="wp-element-caption">' . esc_html( $video['caption'] ) . '</figcaption>' : '';
		$url = esc_url( $video['url'] );
		if ( 'file' !== $video['provider'] ) {
			$p     = $video['provider'];
			$attrs = array(
				'url'              => $video['url'],
				'type'             => 'video',
				'providerNameSlug' => $p,
				'responsive'       => true,
			);
			return '<!-- wp:embed ' . self::json( $attrs ) . " -->\n<figure class=\"wp-block-embed is-type-video is-provider-$p wp-block-embed-$p\"><div class=\"wp-block-embed__wrapper\">\n$url\n</div>$cap</figure>\n<!-- /wp:embed -->\n\n";
		}
		return 'audio' === $video['kind']
			? "<!-- wp:audio -->\n<figure class=\"wp-block-audio\"><audio controls src=\"$url\"></audio>$cap</figure>\n<!-- /wp:audio -->\n\n"
			: "<!-- wp:video -->\n<figure class=\"wp-block-video\"><video controls src=\"$url\"></video>$cap</figure>\n<!-- /wp:video -->\n\n";
	}

	/** A text between the photos: its title, its words and its link, each in a paragraph. */
	private static function text( array $text, string $open, string $close ): string {
		return Plugin::words_html( $text, array( $open . '<strong>', '</strong>' . $close ), array( $open, $close ), array( $open, $close ) );
	}

	/** @return array{0: array, 1: array, 2: array} The photos, the files and the texts of a gallery as it is shown, each in its order. */
	private static function parts( array $shown ): array {
		$of = static fn( array $kinds ): array => array_values( array_filter( (array) ( $shown['items'] ?? array() ), static fn( $item ) => in_array( $item['kind'] ?? '', $kinds, true ) ) );
		return array( $of( array( 'photo' ) ), array_values( array_filter( (array) ( $shown['items'] ?? array() ), array( Items::class, 'is_file' ) ) ), $of( array( 'text' ) ) );
	}

	private static function native_shortcode( array $attrs ): string {
		$out = '';
		foreach ( self::galleries( $attrs ) as $g ) {
			[ $photos, $files, $texts ] = self::parts( $g['data'] );
			$ids                        = implode( ',', array_column( $photos, 'id' ) );
			if ( '' !== $ids ) {
				$out .= '[gallery ids="' . $ids . '" columns="' . $g['columns'] . '" link="file" size="large"]';
			}
			foreach ( $files as $video ) {
				$tag  = 'file' !== $video['provider'] ? '' : ( 'audio' === $video['kind'] ? 'audio' : 'video' );
				$out .= '' === $tag ? '[embed]' . esc_url_raw( $video['url'] ) . '[/embed]' : '[' . $tag . ' src="' . esc_url_raw( $video['url'] ) . '"]';
			}
			foreach ( $texts as $text ) {
				$out .= self::text( $text, '<p>', '</p>' );
			}
		}
		return $out;
	}

	/** Attributes as WordPress writes them in a block comment. */
	private static function json( array $attrs ): string {
		return serialize_block_attributes( $attrs );
	}
}
