<?php
/**
 * taselo.gallery: fast, modern image galleries from the media library.
 *
 * Several galleries (collections), each with images and its design. Every block
 * can override it: the layout (grid, masonry, justified, showcase,
 * collage, carousel), columns per device, spacing, shape, corners, hover effect,
 * captions, lightbox, "show more". Positions come from Layout, so there are no gaps.
 *
 * An add-on joins in through the filters and actions called taselo_gallery_…: layouts,
 * effects, photo filters, options, tiles, the sheet around them, and the panel (Editor).
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Plugin extends Framework\Plugin {

	/** Who makes the galleries: what they can do in WordPress, chosen in Settings. Administrators always can. */
	public const WHO     = 'taselo_gallery_who';
	public const WHO_CAN = array( 'manage_options', 'edit_pages', 'publish_posts' );

	public static function who(): string {
		$who = (string) get_option( self::WHO, 'edit_pages' );
		return in_array( $who, self::WHO_CAN, true ) ? $who : 'edit_pages';
	}

	public function capability(): string {
		return self::who();
	}

	/** Galleries with more than this are loaded in parts. */
	private const MANY = 200;

	/** Photos in each part, unless the gallery says otherwise. */
	private const PART = 60;

	/** @var array<int, array<string, mixed>> Texts not saved yet, for the live preview. */
	public array $drafts = array();

	/** The widest the gallery may be so its tallest photo fits the screen: see Layout::widest(). Set by the first part laid out. */
	private string $widest = '';

	/**
	 * Layouts and what they are like. placed: every edge comes from Layout; columns, rows, shape: the
	 * options they have; lead: begins with a large photo; sideways: the photos go past one after the
	 * other; arrows, scroll, moves: how they do it.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function layout_set(): array {
		if ( null !== self::$layout_set ) {
			return self::$layout_set;
		}
		$set = Layouts::all(); // each in its folder: layouts/<key>/layout.php
		$set = (array) apply_filters( 'taselo_gallery_layouts', $set );
		// Asked for each photo: made once, when the add-ons and the words of the site are there.
		if ( did_action( 'init' ) ) {
			self::$layout_set = $set;
		}
		return $set;
	}

	/** @var array<string, array<string, mixed>>|null See layout_set(). */
	private static ?array $layout_set = null;

	/** @var array<int, array<string, mixed>>|null See options(). */
	private ?array $options = null;

	/** @return array<string, string> */
	public static function layouts(): array {
		return array_map( static fn( $l ) => (string) $l['label'], array_filter( self::layout_set(), static fn( $l ) => empty( $l['of'] ) ) );
	}

	/**
	 * A layout may have styles, each laid out in a way of its own: its layout says which option chooses them (style),
	 * and each style, a layout that is not in the list by itself, whose it is (of). A layout with a recipe of its own is
	 * its own first style. Here, those styles by layout.
	 *
	 * @return array<string, array{0: string, 1: string[]}> Layout => the option that chooses, and its styles.
	 */
	private static function styled_layouts(): array {
		$set = self::layout_set();
		$out = array();
		foreach ( $set as $key => $l ) {
			if ( ! empty( $l['style'] ) ) {
				$out[ (string) $key ] = array( (string) $l['style'], array_merge( empty( $l['recipe'] ) ? array() : array( (string) $key ), array_map( 'strval', array_keys( array_filter( $set, static fn( $x ) => ( $x['of'] ?? '' ) === $key ) ) ) ) );
			}
		}
		return $out;
	}

	/** The options as they are laid out: a layout with styles becomes the style chosen in it. */
	public static function styled( array $opts ): array {
		$of = self::styled_layouts()[ (string) ( $opts['layout'] ?? '' ) ] ?? null;
		if ( $of && $of[1] ) {
			$style          = (string) ( $opts[ $of[0] ] ?? '' );
			$opts['layout'] = in_array( $style, $of[1], true ) ? $style : $of[1][0];
		}
		return $opts;
	}

	/**
	 * A rule of an option (Options: show_if) that names styles, written with the layout they are of and the option that
	 * chooses them: the panel, the block and Elementor know only those.
	 */
	private static function rule_by_style( ?array $rule, array $styled ): ?array {
		if ( null === $rule ) {
			return null;
		}
		if ( 'all' === $rule[0] || 'any' === $rule[0] ) {
			return array( $rule[0], array_map( static fn( $r ) => self::rule_by_style( $r, $styled ), $rule[1] ) );
		}
		if ( 'layout' !== $rule[0] || ! $rule[1] ) {
			return $rule;
		}
		$not   = '!' === ( $rule[1][0][0] ?? '' );
		$sign  = $not ? '!' : '';
		$names = array_map( static fn( $v ) => ltrim( (string) $v, '!' ), $rule[1] );
		$parts = array();
		foreach ( $styled as $layout => [ $option, $styles ] ) {
			$some = array_values( array_intersect( $styles, $names ) );
			if ( ! $some ) {
				continue;
			}
			$names = array_values( array_diff( $names, $styles ) );
			if ( count( $some ) === count( $styles ) ) {
				$names[] = $layout; // every style: the layout itself
			} else {
				$parts[] = array( $not ? 'any' : 'all', array( array( 'layout', array( $sign . $layout ) ), array( $option, array_map( static fn( $v ) => $sign . $v, $some ) ) ) );
			}
		}
		if ( $names ) {
			array_unshift( $parts, array( 'layout', array_map( static fn( $v ) => $sign . $v, array_values( array_unique( $names ) ) ) ) );
		}
		return 1 === count( $parts ) ? $parts[0] : array( $not ? 'all' : 'any', $parts );
	}

	/**
	 * The layouts in their families, for the panel: each family in the order of its first layout, each layout in its
	 * order (layout.php: family, order). Families: classic, moving, playful, shapes, spaces; others go under More.
	 *
	 * @return array<int, array{0: string, 1: string[]}>
	 */
	public static function families( bool $named = false ): array {
		$set = self::layout_set();
		uasort( $set, static fn( $a, $b ) => ( $a['order'] ?? 1000 ) <=> ( $b['order'] ?? 1000 ) );
		$out = array();
		foreach ( $set as $key => $l ) {
			if ( ! empty( $l['of'] ) ) {
				continue; // a style, chosen inside its layout
			}
			$out[ ucfirst( (string) ( $l['family'] ?? 'more' ) ) ][] = (string) $key;
		}
		$more = $out['More'] ?? array();
		unset( $out['More'] );
		if ( $named ) { // for the block and Elementor: with the names people read
			$names = (array) apply_filters( 'taselo_gallery_family_names', array(
				'Classic' => __( 'Classic', 'taselo-gallery' ),
				'Moving'  => __( 'Moving', 'taselo-gallery' ),
				'More'    => __( 'More', 'taselo-gallery' ),
			) );
			$out   = array_filter( $out + array( 'More' => $more ) );
			return array_map( static fn( string $name, array $keys ): array => array( (string) ( $names[ $name ] ?? $name ), $keys ), array_keys( $out ), $out );
		}
		return array_merge( array_map( null, array_keys( $out ), array_values( $out ) ), $more ? array( array( 'More', $more ) ) : array() );
	}

	/**
	 * What the panel knows of each layout: how the engine places it (recipe) and what it is (layout.php: is), as
	 * sized (its photos can be made larger), white_texts (texts on white paper).
	 *
	 * @return array<string, array{place: string, is: string[]}>
	 */
	public static function kinds(): array {
		$out = array();
		foreach ( self::layout_set() as $key => $l ) {
			$out[ $key ] = array(
				'place' => (string) ( $l['recipe']['place'] ?? 'rows' ),
				'is'    => array_keys( array_filter( $l, static fn( $v ) => true === $v ) ),
				'art'   => (array) ( $l['art'] ?? array() ), // its small drawing (layout.php: art, spin)
				'spin'  => (float) ( $l['spin'] ?? 0 ),
				'looks' => self::looks_of( $l ), // its quick styles (layout.php: looks)
			) + array_filter( array( 'of' => (string) ( $l['of'] ?? '' ), 'style' => (string) ( $l['style'] ?? '' ) ) ); // see styled_layouts()
		}
		// A layout with styles is what all of them are.
		foreach ( self::styled_layouts() as $key => [ , $styles ] ) {
			$out[ $key ]['is'] = $styles ? array_values( array_intersect( ...array_map( static fn( $x ) => $out[ $x ]['is'], $styles ) ) ) : array();
		}
		return $out;
	}

	/** How each layout is filled, for the panel: a line, and the steps of its guide (its layout.php: fill, guide). */
	public static function guides(): array {
		return array_map(
			static fn( $l ) => array( 'fill' => (string) ( $l['fill'] ?? '' ), 'guide' => array_values( (array) ( $l['guide'] ?? array() ) ) ),
			array_filter( self::layout_set(), static fn( $l ) => ! empty( $l['guide'] ) )
		);
	}

	/** How the engine places the photos of a layout (its layout.php: recipe); rows when it says nothing. */
	public static function recipe( string $layout ): array {
		return (array) ( self::layout_set()[ $layout ]['recipe'] ?? array( 'place' => 'rows' ) );
	}

	/** Whether a layout is like this: see layout_set(). */
	public static function is( string $layout, string $what ): bool {
		return ! empty( self::layout_set()[ $layout ][ $what ] );
	}

	/**
	 * The hover effect that is shown. A layout whose photos are not tiles (a list of names, a drawing)
	 * cannot show one: the gallery keeps its choice, and it works again in another layout.
	 */
	public static function hover_of( array $opts ): string {
		$layout = (string) ( $opts['layout'] ?? '' );
		$hover  = (string) ( $opts['hover'] ?? 'none' );
		return self::is( $layout, 'no_hover' ) || in_array( $hover, self::off()['hover'][ $layout ] ?? array(), true ) ? 'none' : $hover;
	}

	/** The look of a caption on the photo (of an add-on) that is shown: the usual band where a look does not suit the layout. */
	public static function cap_look( array $opts ): string {
		$style = (string) ( $opts['cap_style'] ?? 'band' );
		$on    = in_array( $opts['captions'] ?? '', array( 'overlay', 'always' ), true ) && ! self::is( (string) $opts['layout'], 'own_caption' );
		$off   = in_array( $style, self::off()['cap_style'][ (string) $opts['layout'] ] ?? array(), true );
		return $on && ! $off && preg_match( '/^[a-z]+$/', $style ) ? $style : 'band';
	}

	private static function cap_style( array $opts ): string {
		return 'band' !== self::cap_look( $opts ) ? 'tsl-gal--capstyle-' . self::cap_look( $opts ) : '';
	}

	/** How photos appear: none in a layout that moves by itself or sideways, or with a way that does not suit it. */
	public static function enter_of( array $opts ): string {
		$layout = (string) ( $opts['layout'] ?? '' );
		$enter  = (string) ( $opts['enter'] ?? 'none' );
		return self::is( $layout, 'no_enter' ) || in_array( $enter, self::off()['enter'][ $layout ] ?? array(), true ) ? 'none' : $enter;
	}

	/**
	 * The choices that do not suit a layout, by option and layout: a frame cut by a shape, a lift for
	 * photos that rise by themselves or hang from pegs, a tilt that bends a whole page. The editor shows
	 * them greyed; the page shows the usual one; the gallery keeps the choice for other layouts.
	 *
	 * @return array<string, array<string, string[]>>
	 */
	public static function off(): array {
		$out = array();
		foreach ( self::layout_set() as $layout => $l ) {
			foreach ( (array) ( $l['off'] ?? array() ) as $key => $values ) {
				$out[ (string) $key ][ (string) $layout ] = array_values( (array) $values );
			}
		}
		// In a layout with styles, what suits none of them.
		foreach ( self::styled_layouts() as $layout => [ , $styles ] ) {
			foreach ( $styles ? $out : array() as $key => $by ) {
				$none = array_values( array_intersect( ...array_map( static fn( $x ) => $by[ $x ] ?? array(), $styles ) ) );
				if ( $none ) {
					$out[ $key ][ $layout ] = $none;
				}
			}
		}
		return $out;
	}

	/** @return string[] The layouts that are like this. */
	public static function which( string $what ): array {
		return array_map( 'strval', array_keys( array_filter( self::layout_set(), static fn( $l ) => ! empty( $l[ $what ] ) ) ) );
	}

	private static function ratios(): array {
		return array(
			'1'        => __( 'Square', 'taselo-gallery' ),
			'4/3'      => __( '4:3', 'taselo-gallery' ),
			'3/2'      => __( '3:2', 'taselo-gallery' ),
			'16/9'     => __( '16:9', 'taselo-gallery' ),
			'4/5'      => __( 'Portrait, 4:5', 'taselo-gallery' ),
			'2/3'      => __( 'Portrait, 2:3', 'taselo-gallery' ),
			'9/16'     => __( 'Portrait, 9:16, as on a phone', 'taselo-gallery' ),
			'original' => __( 'Original', 'taselo-gallery' ),
		);
	}

	/** How photos appear as the page scrolls to them. */
	private static function enters(): array {
		return (array) apply_filters(
			'taselo_gallery_enters',
			array(
				'none'   => __( 'No animation', 'taselo-gallery' ),
				'fade'   => __( 'Fade in', 'taselo-gallery' ),
				'rise'   => __( 'Rise', 'taselo-gallery' ),
				'grow'   => __( 'Grow', 'taselo-gallery' ),
				'slide'  => __( 'Slide in', 'taselo-gallery' ),
				'settle' => __( 'Settle', 'taselo-gallery' ),
				'focus'  => __( 'Come into focus', 'taselo-gallery' ),
			)
		);
	}

	private static function hovers(): array {
		$hovers = array(
			'none' => __( 'None', 'taselo-gallery' ),
			'zoom' => __( 'Zoom', 'taselo-gallery' ),
			'lift' => __( 'Lift', 'taselo-gallery' ),
			'dim'  => __( 'Dim others', 'taselo-gallery' ),
			'mono' => __( 'Colour on hover', 'taselo-gallery' ),
			'blur' => __( 'Blur', 'taselo-gallery' ),
		);
		return (array) apply_filters( 'taselo_gallery_hovers', $hovers );
	}

	/** How the photos look. The files themselves never change. */
	/**
	 * Quick styles: a few looks made of settings that exist, the same in every layout that offers them
	 * (layout.php: looks). One meaning, one look: Dark is the same dark in a Grid and in a Carousel.
	 * Colours: those of Taselo (brand/tokens.css): white, stone #f7f7f5, the greys #e5e7eb and #f3f4f6, ink #0a0a0a,
	 * night #0b0f19, the blues of the site and the fuchsia of Gallery for Pop; Vintage and Terracotta keep warm
	 * tones of their own. The three darks apart: Dark the night of the site, Cinema black, Noir slate.
	 *
	 * @return array<string, array{label: string, values: array<string, mixed>, art?: array}>
	 */
	public static function looks(): array {
		return (array) apply_filters(
			'taselo_gallery_looks',
			array(
				'simple'     => array( 'label' => __( 'Simple', 'taselo-gallery' ), 'values' => array() ),
				'framed'     => array( 'label' => __( 'Framed', 'taselo-gallery' ), 'values' => array( 'bg' => '#e5e7eb', 'ink' => '#0a0a0a', 'border' => 10, 'border_color' => '#ffffff', 'shadow' => 'soft', 'gap' => 28, 'gap_mobile' => 14, 'captions' => 'below', 'caption_align' => 'center', 'hover' => 'lift', 'enter' => 'fade' ) ),
				'museum'     => array( 'label' => __( 'Museum', 'taselo-gallery' ), 'values' => array( 'bg' => '#ffffff', 'ink' => '#0a0a0a', 'inset' => 'l', 'gap' => 40, 'gap_mobile' => 18, 'shadow' => 'soft', 'captions' => 'below', 'caption_align' => 'center', 'caption_size' => 's', 'hover' => 'none', 'enter' => 'fade' ) ),
				'editorial'  => array( 'label' => __( 'Editorial', 'taselo-gallery' ), 'values' => array( 'bg' => '#f7f7f5', 'ink' => '#0a0a0a', 'ratio' => '4/5', 'gap' => 32, 'gap_mobile' => 16, 'captions' => 'below', 'caption_size' => 's', 'heading_font' => 'sans', 'hover' => 'none', 'enter' => 'rise' ) ),
				'rounded'    => array( 'label' => __( 'Rounded', 'taselo-gallery' ), 'values' => array( 'radius' => 16, 'shadow' => 'soft', 'gap' => 18, 'captions' => 'below', 'hover' => 'lift', 'enter' => 'rise' ) ),
				'seamless'   => array( 'label' => __( 'No gaps', 'taselo-gallery' ), 'values' => array( 'gap' => 0, 'inset' => 'none', 'captions' => 'overlay', 'hover' => 'dim' ) ),
				'dark'       => array( 'label' => __( 'Dark', 'taselo-gallery' ), 'values' => array( 'bg' => '#0b0f19', 'ink' => '#f9fafb', 'gap' => 8, 'captions' => 'overlay', 'hover' => 'dim', 'enter' => 'fade' ) ),
				'midnight'   => array( 'label' => __( 'Midnight', 'taselo-gallery' ), 'values' => array( 'bg' => '#0f1b3d', 'ink' => '#dbeafe', 'radius' => 10, 'border' => 2, 'border_color' => '#60a5fa', 'gap' => 14, 'captions' => 'overlay', 'hover' => 'lift', 'enter' => 'grow' ) ),
				'cinema'     => array( 'label' => __( 'Cinema', 'taselo-gallery' ), 'values' => array( 'bg' => '#000000', 'ink' => '#d1d5db', 'ratio' => '16/9', 'gap' => 2, 'captions' => 'always', 'hover' => 'none', 'enter' => 'focus' ) ),
				'bw'         => array( 'label' => __( 'Monochrome', 'taselo-gallery' ), 'values' => array( 'bg' => '#f3f4f6', 'ink' => '#0a0a0a', 'photo_filter' => 'bw', 'filter_hover' => true, 'gap' => 4, 'captions' => 'overlay', 'hover' => 'none', 'enter' => 'fade' ) ),
				'noir'       => array( 'label' => __( 'Noir', 'taselo-gallery' ), 'values' => array( 'bg' => '#1f2937', 'ink' => '#f9fafb', 'photo_filter' => 'bw', 'filter_hover' => false, 'gap' => 6, 'captions' => 'always', 'heading_font' => 'mono', 'hover' => 'none', 'enter' => 'focus' ) ),
				'vintage'    => array( 'label' => __( 'Vintage', 'taselo-gallery' ), 'values' => array( 'bg' => '#f5efe6', 'ink' => '#4b3a28', 'photo_filter' => 'sepia', 'border' => 6, 'border_color' => '#fffdf8', 'gap' => 20, 'captions' => 'below', 'caption_align' => 'center', 'heading_font' => 'serif', 'hover' => 'none', 'enter' => 'fade' ) ),
				'terracotta' => array( 'label' => __( 'Terracotta', 'taselo-gallery' ), 'values' => array( 'bg' => '#f8e9e1', 'ink' => '#7c2d12', 'photo_filter' => 'warm', 'radius' => 10, 'gap' => 14, 'captions' => 'below', 'hover' => 'zoom', 'enter' => 'rise' ) ),
				'nordic'     => array( 'label' => __( 'Nordic', 'taselo-gallery' ), 'values' => array( 'bg' => '#eff4fa', 'ink' => '#1e3a5f', 'photo_filter' => 'cool', 'radius' => 10, 'gap' => 16, 'captions' => 'below', 'heading_font' => 'sans', 'hover' => 'lift', 'enter' => 'fade' ) ),
				'pop'        => array( 'label' => __( 'Pop', 'taselo-gallery' ), 'values' => array( 'bg' => '#d946ef', 'ink' => '#0a0a0a', 'photo_filter' => 'vivid', 'border' => 4, 'border_color' => '#0a0a0a', 'gap' => 14, 'captions' => 'overlay', 'heading_font' => 'sans', 'hover' => 'lift', 'enter' => 'grow' ) ),
				// One photo at a time, moving by itself: the slideshow people look for. It sets how many photos and the moving too,
				// which the other styles leave as they are (tsl-editor.js: SHAPE_KEYS). Its own drawing: one photo and dots.
				'slideshow'  => array( 'label' => __( 'Slideshow', 'taselo-gallery' ), 'values' => array( 'columns' => 1, 'columns_tablet' => 1, 'columns_mobile' => 1, 'autoplay' => true, 'ratio' => '3/2', 'gap' => 0, 'captions' => 'overlay', 'hover' => 'none' ), 'art' => array( array( 6, 5, 84, 42 ), array( 41, 52, 4, 4 ), array( 48, 52, 4, 4, 0, 0.45 ), array( 55, 52, 4, 4, 0, 0.45 ) ) ),
			)
		);
	}

	/** The quick styles of a layout, without what it does not have: no shadow, no gap, captions of its own, a hover it turns away. */
	private static function looks_of( array $l ): array {
		$drop = array_merge(
			empty( $l['no_shadow'] ) ? array() : array( 'shadow' ),
			empty( $l['no_gap'] ) ? array() : array( 'gap', 'gap_tablet', 'gap_mobile' ),
			empty( $l['own_caption'] ) ? array() : array( 'captions', 'caption_align' ),
			empty( $l['no_frame'] ) ? array() : array( 'radius', 'border', 'border_color' ),
			empty( $l['no_enter'] ) ? array() : array( 'enter' ),
			empty( $l['no_inset'] ) ? array() : array( 'inset' ),
			empty( $l['no_hover'] ) ? array() : array( 'hover' ),
			empty( $l['no_align'] ) ? array() : array( 'caption_align' ),
			empty( $l['true_photos'] ) ? array() : array( 'filter_hover', 'filter_lightbox' ),
			empty( $l['shape'] ) ? array( 'ratio' ) : array()
		);
		$all = self::looks();
		$out = array();
		foreach ( (array) ( $l['looks'] ?? array() ) as $key ) {
			if ( ! isset( $all[ $key ] ) ) {
				continue;
			}
			$values = array_diff_key( (array) $all[ $key ]['values'], array_flip( $drop ) );
			if ( ! empty( $l['true_photos'] ) && isset( $values['photo_filter'] ) ) {
				$values['photo_filter'] = 'none'; // products, dishes, work: their own colours, whatever the style was before
			}
			if ( isset( $values['hover'] ) && in_array( $values['hover'], (array) ( $l['off']['hover'] ?? array() ), true ) ) {
				unset( $values['hover'] );
			}
			if ( in_array( $values, array_map( static fn( $x ) => (array) $x['values'], $out ), false ) ) {
				continue; // the same as one before, once what this layout has not is taken away
			}
			$out[] = array( 'key' => $key, 'label' => (string) $all[ $key ]['label'], 'values' => (object) $values, 'art' => $all[ $key ]['art'] ?? null );
		}
		return $out;
	}

	private static function photo_filters(): array {
		$filters = array(
			'none'  => __( 'Original', 'taselo-gallery' ),
			'bw'    => __( 'Black and white', 'taselo-gallery' ),
			'sepia' => __( 'Sepia', 'taselo-gallery' ),
			'warm'  => __( 'Warm', 'taselo-gallery' ),
			'cool'  => __( 'Cool', 'taselo-gallery' ),
			'vivid' => __( 'Vivid', 'taselo-gallery' ),
		);
		return (array) apply_filters( 'taselo_gallery_photo_filters', $filters );
	}

	/** Services of the share menu in the lightbox. */
	/** What the lightbox is told, from the options of a gallery or of the photos of the site. */
	public static function lightbox_of( array $opts ): array {
		$lightbox = array(
			'thumbs'    => (bool) ( $opts['lightbox_thumbs'] ?? true ),
			'zoom'      => (bool) ( $opts['lightbox_zoom'] ?? true ),
			'full'      => (bool) ( $opts['lightbox_full'] ?? true ),
			'slideshow' => (bool) ( $opts['lightbox_slideshow'] ?? true ),
			'seconds'   => (int) ( $opts['lightbox_seconds'] ?? 4 ),
			'share'     => (bool) ( $opts['lightbox_share'] ?? false ),
			'download'  => ! empty( $opts['lightbox_download'] ),
			'protect'   => ! empty( $opts['protect'] ),
			'networks'  => array_values( array_filter( array_keys( self::networks() ), static fn( string $n ): bool => ! empty( $opts[ 'lightbox_net_' . $n ] ) ) ),
			'captions'  => (bool) ( $opts['lightbox_captions'] ?? true ),
			'info'      => (bool) ( $opts['lightbox_data'] ?? false ),
			'ambient'   => (bool) ( $opts['lightbox_ambient'] ?? true ),
			'open'      => (string) ( $opts['lightbox_open'] ?? 'grow' ),
			'change'    => (string) ( $opts['lightbox_change'] ?? 'fade' ),
			'bar'       => (bool) ( $opts['video_bar'] ?? false ),
			'filter'    => ! empty( $opts['filter_lightbox'] ) && 'none' !== ( $opts['photo_filter'] ?? 'none' ) ? (string) $opts['photo_filter'] : '',
		);
		return (array) apply_filters( 'taselo_gallery_lightbox', $lightbox, $opts );
	}

	private static function networks(): array {
		return array(
			'whatsapp'  => 'WhatsApp',
			'facebook'  => 'Facebook',
			'x'         => 'X',
			'pinterest' => 'Pinterest',
			'linkedin'  => 'LinkedIn',
			'telegram'  => 'Telegram',
			'email'     => __( 'Email', 'taselo-gallery' ),
		);
	}

	private static function captions(): array {
		return array(
			'none'    => __( 'Hidden', 'taselo-gallery' ),
			'below'   => __( 'Below', 'taselo-gallery' ),
			'overlay' => __( 'On hover', 'taselo-gallery' ),
			'always'  => __( 'On the image', 'taselo-gallery' ),
		);
	}

	/** The part of a photo that must stay visible when it is cropped, in percent. */
	public static function focus( int $id ): array {
		$parts = explode( ',', (string) get_post_meta( $id, '_taselo_focus', true ) );
		return 2 === count( $parts ) && is_numeric( $parts[0] ) && is_numeric( $parts[1] )
			? array( max( 0, min( 100, (int) $parts[0] ) ), max( 0, min( 100, (int) $parts[1] ) ) )
			: array( 50, 50 );
	}

	/** Captions may hold links or code from the camera or the photo site: only the words are shown. */
	public static function words( string $text ): string {
		return trim( wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), true ) );
	}

	public function config(): array {
		return array(
			'slug'        => 'taselo-gallery',
			'name'        => 'Taselo Gallery',
			'short'       => 'gallery',
			'short_name'  => 'Gallery',
			/* translators: %d: how many layouts there are (8, or more with an add-on) */
			'description' => fn() => sprintf( __( 'Fast, beautiful galleries with no gaps: %d layouts, a design all your own and a lightbox for the photos.', 'taselo-gallery' ), count( self::layout_set() ) ),
			'version'     => TASELO_GALLERY_VERSION,
			'file'        => TASELO_GALLERY_FILE,
			'color'       => '#D946EF',
			'color_text'  => '#A21CAF',
			'schema'      => 'taselo/gallery@2',
			'collections' => fn() => array(
				'singular' => __( 'gallery', 'taselo-gallery' ),
				'plural'   => __( 'Galleries', 'taselo-gallery' ),
				'new'      => __( 'New gallery', 'taselo-gallery' ),
				'name'     => __( 'Name of this gallery', 'taselo-gallery' ),
			),
			'hub'         => fn() => ( new Editor( $this ) )->summary(),
			'review'      => 'https://wordpress.org/support/plugin/taselo-gallery/reviews/#new-post',
			'editor'      => true,
			'strict'      => true,
			// The page always has the gallery made by the server: the options are not sent again for the script.
			'inline_options' => false,
			// Photos of a gallery being converted: a block keeps them.
			'attributes'  => array( 'from' => 'string' ),
			'defaults'    => array(
				'kind'   => 'photos',
				'items'  => array(),
				'links'  => array(),
				'albums' => array(),
				'entries' => array(),
				'cover' => 0,
				'categories' => array(),
				'tagged' => array(),
				'sizes' => array(),
				'tones' => array(),
				'own_css' => '',
				'layouts' => array(),
				'password' => '',
			),
			'options'     => fn() => self::all_options(),
		);
	}

	/**
	 * Every option, declared once: block sidebar, panel, shortcode and front end.
	 * Panels are ordered from the choices most people make to the ones few people need.
	 */
	private static function all_options(): array {
		$look    = __( 'Layout', 'taselo-gallery' );
		$size    = __( 'Layout options', 'taselo-gallery' ); // Every layout has its own: see LAYOUT_KEYS.
		$colour  = __( 'Colours and frame', 'taselo-gallery' );
		$buttons = __( 'Buttons', 'taselo-gallery' );
		$text    = __( 'Title and captions', 'taselo-gallery' );
		$motion  = __( 'Effects', 'taselo-gallery' );
		$show    = __( 'Order and amount', 'taselo-gallery' );
		$filter  = __( 'Filters for visitors', 'taselo-gallery' );
		$filters = array( 'filters', array( 'true' ) );
		$lightbox = __( 'Lightbox', 'taselo-gallery' );
		$av      = __( 'Video and audio', 'taselo-gallery' ); // in Design: how videos and audio play in the gallery
		$columns = array( 'layout', self::which( 'columns' ) );
		$rows    = array( 'layout', self::which( 'rows' ) );
		$moves   = array( 'layout', self::which( 'moves' ) );
		$left    = __( 'To the left', 'taselo-gallery' );
		$right   = __( 'To the right', 'taselo-gallery' );
		$photo   = __( 'Photo colour', 'taselo-gallery' );
		$sizes   = array(
			's' => __( 'Small', 'taselo-gallery' ),
			'm' => __( 'Medium', 'taselo-gallery' ),
			'l' => __( 'Large', 'taselo-gallery' ),
		);
		$sides   = array(
			'start'  => __( 'Start', 'taselo-gallery' ),
			'center' => __( 'Centre', 'taselo-gallery' ),
		);
		$open    = array( 'lightbox', array( 'true' ) );
		// Options that do nothing are hidden; their values stay. An album has its own covers and captions.
		$album   = array( '_kind', array( 'album' ) );
		$not     = static fn( string $what ): ?array => self::which( $what ) ? array( 'any', array( $album, array( 'layout', array_map( static fn( $l ) => '!' . $l, self::which( $what ) ) ) ) ) : null;
		$all     = static fn( ?array ...$rules ): array => array( 'all', array_values( array_filter( $rules ) ) );
		// Height narrows only the layouts that place their photos in rows; those that move have a height of their own.
		$shaped  = array( 'layout', self::which( 'placed' ) );
		$buttons_on = array( 'layout', self::which( 'buttons' ) ); // the layouts with arrows, a pause button or buttons of their own
		$own     = self::which( 'own_caption' ); // They show the captions in a way of their own.
		$named   = array( 'any', array_values( array_filter( array( $album, $own ? array( 'layout', $own ) : null, array( 'captions', array( '!none' ) ) ) ) ) );
		$titled  = array( 'heading', array( '!' ) );
		$toned   = array( 'any', array( array( 'photo_filter', array( '!none' ) ), array( '_tones', array( '!0' ) ) ) ); // For the gallery, or for some photos.
		$videos  = array( '_videos', array( '!0' ) );
		$autos   = $all( $moves, array( 'autoplay', array( 'true' ) ) );
		// With one cover on the page there is nothing to filter and no "Show more".
		$every   = array( 'cover_only', array( '!true' ) );
		$sorted  = $all( array( '_categories', array( '!0' ) ), $every );
		$shape   = array( 'layout', self::which( 'shape' ) );
		$some    = $all( array( 'layout', array_map( static fn( $l ) => '!' . $l, self::which( 'sideways' ) ) ), $every );
		$parts   = $all( $some, array( 'any', array( array( 'limit', array( '!0' ) ), array( '_many', array( 'true' ) ) ) ) );

		$list = array(
			array( 'key' => 'layout', 'type' => 'segmented', 'ui' => 'layouts', 'label' => __( 'Layout', 'taselo-gallery' ), 'panel' => $look, 'choices' => self::layouts(), 'default' => 'grid' ),

			array( 'key' => 'columns', 'type' => 'range', 'label' => __( 'Columns (computer)', 'taselo-gallery' ), 'panel' => $size, 'min' => 1, 'max' => 10, 'default' => 3, 'show_if' => $columns ),
			array( 'key' => 'columns_tablet', 'type' => 'range', 'label' => __( 'Columns (tablet)', 'taselo-gallery' ), 'panel' => $size, 'min' => 1, 'max' => 8, 'default' => 2, 'show_if' => $columns ),
			array( 'key' => 'columns_mobile', 'type' => 'range', 'label' => __( 'Columns (phone)', 'taselo-gallery' ), 'panel' => $size, 'min' => 1, 'max' => 6, 'default' => 2, 'show_if' => $columns ),
			array( 'key' => 'row_height', 'type' => 'range', 'label' => __( 'Row height', 'taselo-gallery' ), 'panel' => $size, 'min' => 60, 'max' => 480, 'step' => 10, 'unit' => 'px', 'default' => 240, 'show_if' => $rows ),
			array( 'key' => 'row_height_tablet', 'type' => 'range', 'nullable' => true, 'label' => __( 'Row height (tablet)', 'taselo-gallery' ), 'panel' => $size, 'min' => 40, 'max' => 480, 'step' => 10, 'unit' => 'px', 'default' => null, 'show_if' => $rows ),
			array( 'key' => 'row_height_mobile', 'type' => 'range', 'nullable' => true, 'label' => __( 'Row height (phone)', 'taselo-gallery' ), 'panel' => $size, 'min' => 40, 'max' => 360, 'step' => 10, 'unit' => 'px', 'default' => null, 'show_if' => $rows ),
			array( 'key' => 'ratio', 'type' => 'select', 'label' => __( 'Image shape', 'taselo-gallery' ), 'panel' => $size, 'choices' => self::ratios(), 'default' => '1', 'show_if' => $shape ),
			array( 'key' => 'fit', 'type' => 'segmented', 'label' => __( 'Photos in the tiles', 'taselo-gallery' ), 'panel' => $size, 'choices' => array( 'cover' => __( 'Cut to fill the tile', 'taselo-gallery' ), 'contain' => __( 'Show the whole photo', 'taselo-gallery' ) ), 'default' => 'cover', 'help' => __( 'With the whole photo, the important point does nothing.', 'taselo-gallery' ), 'show_if' => $all( $shape, array( 'ratio', array( '!original' ) ) ) ),
			array( 'key' => 'gap', 'type' => 'range', 'label' => __( 'Space between the items', 'taselo-gallery' ), 'panel' => $size, 'min' => 0, 'max' => 48, 'unit' => 'px', 'default' => 12, 'show_if' => $not( 'no_gap' ) ),
			array( 'key' => 'gap_tablet', 'type' => 'range', 'nullable' => true, 'label' => __( 'Space between the items (tablet)', 'taselo-gallery' ), 'panel' => $size, 'min' => 0, 'max' => 48, 'unit' => 'px', 'default' => null, 'show_if' => $not( 'no_gap' ) ),
			array( 'key' => 'gap_mobile', 'type' => 'range', 'nullable' => true, 'label' => __( 'Space between the items (phone)', 'taselo-gallery' ), 'panel' => $size, 'min' => 0, 'max' => 48, 'unit' => 'px', 'default' => null, 'show_if' => $not( 'no_gap' ) ),
			array( 'key' => 'autoplay', 'type' => 'toggle', 'label' => __( 'Move by itself', 'taselo-gallery' ), 'panel' => $size, 'default' => false, 'show_if' => $moves ),
			array( 'key' => 'autoplay_seconds', 'type' => 'range', 'label' => __( 'Seconds per step', 'taselo-gallery' ), 'panel' => $size, 'min' => 2, 'max' => 12, 'unit' => 's', 'default' => 5, 'show_if' => $autos ),
			array( 'key' => 'direction', 'type' => 'segmented', 'label' => __( 'Direction', 'taselo-gallery' ), 'panel' => $size, 'choices' => is_rtl() ? array( 'next' => $right, 'back' => $left ) : array( 'next' => $left, 'back' => $right ), 'default' => 'next', 'show_if' => $autos ),
			array( 'key' => 'rest', 'type' => 'toggle', 'label' => __( 'Stop under the mouse pointer', 'taselo-gallery' ), 'panel' => $size, 'default' => true, 'show_if' => $autos ),
			array(
				'key'     => 'pause_place',
				'type'    => 'select',
				'label'   => __( 'Pause button', 'taselo-gallery' ),
				'panel'   => $size,
				'choices' => array(
					'mid'    => __( 'Under the photos, in the middle', 'taselo-gallery' ),
					'start'  => __( 'Under the photos, at the start', 'taselo-gallery' ),
					'end'    => __( 'Under the photos, at the end', 'taselo-gallery' ),
					'corner' => __( 'On the photos, in a corner', 'taselo-gallery' ),
				),
				'default' => 'mid',
				'help'    => __( 'Visitors can always stop what moves by itself: the button is never hidden.', 'taselo-gallery' ),
				'show_if' => $autos,
			),

			array( 'key' => 'bg', 'type' => 'color', 'label' => __( 'Background', 'taselo-gallery' ), 'panel' => $colour, 'default' => '' ),
			array( 'key' => 'ink', 'type' => 'color', 'label' => __( 'Text', 'taselo-gallery' ), 'panel' => $colour, 'default' => '' ),
			array( 'key' => 'radius', 'type' => 'range', 'label' => __( 'Rounded corners', 'taselo-gallery' ), 'panel' => $colour, 'min' => 0, 'max' => 40, 'unit' => 'px', 'default' => 0, 'show_if' => $not( 'no_frame' ) ),
			array( 'key' => 'border', 'type' => 'range', 'label' => __( 'Photo border', 'taselo-gallery' ), 'panel' => $colour, 'min' => 0, 'max' => 12, 'unit' => 'px', 'default' => 0, 'show_if' => $not( 'no_frame' ) ),
			array( 'key' => 'border_color', 'type' => 'color', 'label' => __( 'Border colour', 'taselo-gallery' ), 'panel' => $colour, 'default' => '', 'show_if' => $all( $not( 'no_frame' ), array( 'border', array( '!0' ) ) ) ),
			array( 'key' => 'shadow', 'type' => 'segmented', 'label' => __( 'Photo shadow', 'taselo-gallery' ), 'panel' => $colour, 'choices' => array( 'none' => __( 'No shadow', 'taselo-gallery' ), 'soft' => __( 'Soft', 'taselo-gallery' ), 'strong' => __( 'Strong', 'taselo-gallery' ) ), 'default' => 'none', 'show_if' => $not( 'no_shadow' ) ),
			array( 'key' => 'inset', 'type' => 'select', 'label' => __( 'Space around the photos', 'taselo-gallery' ), 'panel' => $colour, 'choices' => array( 'auto' => __( 'Automatic', 'taselo-gallery' ), 'none' => __( 'None', 'taselo-gallery' ) ) + $sizes + array( 'own' => __( 'Custom', 'taselo-gallery' ) ), 'default' => 'auto', 'help' => __( 'Between the photos and the edge of the background.', 'taselo-gallery' ), 'show_if' => $not( 'no_inset' ) ),
			array( 'key' => 'inset_sides', 'type' => 'text', 'ui' => 'sides', 'label' => __( 'Space on each side', 'taselo-gallery' ), 'panel' => $colour, 'default' => '24 24 24 24', 'placeholder' => '24 24 24 24', 'help' => __( 'Top, right, bottom, left, in pixels.', 'taselo-gallery' ), 'show_if' => $all( $not( 'no_inset' ), array( 'inset', array( 'own' ) ) ) ),
			array( 'key' => 'width_fit', 'type' => 'segmented', 'label' => __( 'Width', 'taselo-gallery' ), 'panel' => $colour, 'choices' => array( 'auto' => __( 'Automatic', 'taselo-gallery' ), 'full' => __( 'Whole width', 'taselo-gallery' ), 'own' => __( 'Custom', 'taselo-gallery' ) ), 'default' => 'auto', 'help' => __( 'Whole width never narrows the gallery, even when a photo is taller than the screen.', 'taselo-gallery' ) ),
			// A width chosen before there was Width stays, and is shown, with Automatic.
			array( 'key' => 'max_width', 'type' => 'range', 'label' => __( 'Largest width', 'taselo-gallery' ), 'panel' => $colour, 'min' => 0, 'max' => 2400, 'step' => 20, 'unit' => 'px', 'default' => 0, 'help' => __( 'With 0 the gallery takes all the width its place on the page gives it.', 'taselo-gallery' ), 'show_if' => array( 'any', array( array( 'width_fit', array( 'own' ) ), array( 'all', array( array( 'width_fit', array( 'auto' ) ), array( 'max_width', array( '!0' ) ) ) ) ) ) ),
			array( 'key' => 'page_align', 'type' => 'segmented', 'label' => __( 'Position on the page', 'taselo-gallery' ), 'panel' => $colour, 'choices' => array( 'start' => __( 'Start', 'taselo-gallery' ), 'center' => __( 'Centre', 'taselo-gallery' ), 'end' => __( 'End', 'taselo-gallery' ) ), 'default' => 'center', 'show_if' => array( 'all', array( array( 'width_fit', array( '!full' ) ), array( 'max_width', array( '!0' ) ) ) ) ),
			array( 'key' => 'height_fit', 'type' => 'segmented', 'label' => __( 'Height', 'taselo-gallery' ), 'panel' => $colour, 'choices' => array( 'auto' => __( 'Automatic', 'taselo-gallery' ), 'none' => __( 'No limit', 'taselo-gallery' ), 'own' => __( 'Custom', 'taselo-gallery' ) ), 'default' => 'auto', 'help' => __( 'With a few photos, Automatic keeps the gallery no taller than the screen, narrowing it.', 'taselo-gallery' ), 'show_if' => $all( array( 'width_fit', array( '!full' ) ), $shaped ) ),
			array( 'key' => 'max_height', 'type' => 'range', 'label' => __( 'Largest height', 'taselo-gallery' ), 'panel' => $colour, 'min' => 100, 'max' => 3000, 'step' => 20, 'unit' => 'px', 'default' => 600, 'help' => __( 'With a few photos, the gallery narrows so it is no taller than this.', 'taselo-gallery' ), 'show_if' => $all( array( 'width_fit', array( '!full' ) ), array( 'height_fit', array( 'own' ) ), $shaped ) ),

			array( 'key' => 'btn_ink', 'type' => 'color', 'label' => __( 'Colour', 'taselo-gallery' ), 'panel' => $buttons, 'default' => '', 'help' => __( 'Of the arrows, the pause button and the other buttons on the gallery, where its layout has them.', 'taselo-gallery' ) , 'show_if' => $buttons_on ),
			array( 'key' => 'btn_bg', 'type' => 'color', 'label' => __( 'Background', 'taselo-gallery' ), 'panel' => $buttons, 'default' => '' , 'show_if' => $buttons_on ),
			array( 'key' => 'btn_clear', 'type' => 'range', 'label' => __( 'Transparency of the background', 'taselo-gallery' ), 'panel' => $buttons, 'min' => 0, 'max' => 100, 'step' => 5, 'unit' => '%', 'default' => 5 , 'show_if' => $buttons_on ),
			array( 'key' => 'btn_size', 'type' => 'segmented', 'label' => __( 'Size', 'taselo-gallery' ), 'panel' => $buttons, 'choices' => array( 's' => __( 'Small', 'taselo-gallery' ), 'm' => __( 'Medium', 'taselo-gallery' ), 'l' => __( 'Large', 'taselo-gallery' ) ), 'default' => 'm' , 'show_if' => $buttons_on ),
			array( 'key' => 'btn_shape', 'type' => 'segmented', 'label' => __( 'Shape', 'taselo-gallery' ), 'panel' => $buttons, 'choices' => array( 'round' => __( 'Round', 'taselo-gallery' ), 'square' => __( 'Square', 'taselo-gallery' ) ), 'default' => 'round' , 'show_if' => $buttons_on ),
			array( 'key' => 'btn_show', 'type' => 'segmented', 'label' => __( 'When they show', 'taselo-gallery' ), 'panel' => $buttons, 'choices' => array( 'always' => __( 'Always', 'taselo-gallery' ), 'hover' => __( 'With the mouse on it', 'taselo-gallery' ) ), 'default' => 'always', 'help' => __( 'On phones and tablets they always show.', 'taselo-gallery' ) , 'show_if' => $buttons_on ),

			array( 'key' => 'heading', 'type' => 'text', 'label' => __( 'Title', 'taselo-gallery' ), 'panel' => $text, 'default' => '', 'help' => __( 'Optional, shown above the photos.', 'taselo-gallery' ) ),
			array( 'key' => 'intro', 'type' => 'text', 'label' => __( 'Short text', 'taselo-gallery' ), 'panel' => $text, 'default' => '', 'help' => __( 'Optional, shown under the title.', 'taselo-gallery' ) ),
			array( 'key' => 'heading_tag', 'type' => 'select', 'label' => __( 'Title level', 'taselo-gallery' ), 'help' => __( 'For search engines and screen readers. Title size changes the look.', 'taselo-gallery' ), 'panel' => $text, 'choices' => array( 'h2' => __( 'Heading 2', 'taselo-gallery' ), 'h3' => __( 'Heading 3', 'taselo-gallery' ), 'h4' => __( 'Heading 4', 'taselo-gallery' ), 'p' => __( 'Plain text', 'taselo-gallery' ) ), 'default' => 'h2', 'show_if' => $titled ),
			array( 'key' => 'heading_font', 'type' => 'select', 'label' => __( 'Title font', 'taselo-gallery' ), 'panel' => $text, 'choices' => array( 'theme' => __( 'From your theme', 'taselo-gallery' ), 'serif' => __( 'Classic', 'taselo-gallery' ), 'sans' => __( 'Modern', 'taselo-gallery' ), 'mono' => __( 'Typewriter', 'taselo-gallery' ) ), 'default' => 'theme', 'show_if' => $titled ),
			array( 'key' => 'heading_size', 'type' => 'segmented', 'label' => __( 'Title size', 'taselo-gallery' ), 'panel' => $text, 'choices' => $sizes, 'default' => 'm', 'show_if' => $titled ),
			array( 'key' => 'heading_align', 'type' => 'segmented', 'label' => __( 'Title position', 'taselo-gallery' ), 'panel' => $text, 'choices' => $sides, 'default' => 'start', 'show_if' => array( 'any', array( $titled, array( 'intro', array( '!' ) ) ) ) ),
			array( 'key' => 'captions', 'type' => 'select', 'label' => __( 'Captions', 'taselo-gallery' ), 'panel' => $text, 'choices' => self::captions(), 'default' => 'none', 'help' => __( 'With On hover, phones and tablets show the caption in the lightbox.', 'taselo-gallery' ), 'show_if' => $all( array( '_kind', array( 'photos' ) ), $own ? array( 'layout', array_map( static fn( $l ) => '!' . $l, $own ) ) : null ) ),
			array( 'key' => 'caption_source', 'type' => 'select', 'label' => __( 'Text of the captions', 'taselo-gallery' ), 'panel' => $text, 'choices' => array( 'caption' => __( 'Caption', 'taselo-gallery' ), 'title' => __( 'Image title', 'taselo-gallery' ), 'alt' => __( 'Alt text', 'taselo-gallery' ) ), 'default' => 'caption', 'show_if' => $all( array( '_kind', array( 'photos' ) ), $named ) ),
			array( 'key' => 'caption_size', 'type' => 'segmented', 'label' => __( 'Caption size', 'taselo-gallery' ), 'panel' => $text, 'choices' => $sizes, 'default' => 'm', 'show_if' => $named ),
			array( 'key' => 'caption_align', 'type' => 'segmented', 'label' => __( 'Caption position', 'taselo-gallery' ), 'panel' => $text, 'choices' => $sides, 'default' => 'start', 'show_if' => $all( $named, $not( 'no_align' ) ) ),

			array( 'key' => 'photo_filter', 'type' => 'select', 'ui' => 'photo_filters', 'label' => __( 'Photo colour', 'taselo-gallery' ), 'panel' => $photo, 'choices' => self::photo_filters(), 'default' => 'none' ),
			array( 'key' => 'filter_hover', 'type' => 'toggle', 'label' => __( 'Show the original on hover', 'taselo-gallery' ), 'panel' => $photo, 'default' => true, 'show_if' => $toned ),
			array( 'key' => 'filter_lightbox', 'type' => 'toggle', 'label' => __( 'Keep the colour in the lightbox', 'taselo-gallery' ), 'panel' => $photo, 'default' => false, 'show_if' => $all( $toned, $open ) ),

			array( 'key' => 'hover', 'type' => 'select', 'ui' => 'chips', 'label' => __( 'Hover effect', 'taselo-gallery' ), 'panel' => $motion, 'choices' => self::hovers(), 'default' => 'zoom' ),
			array( 'key' => 'enter', 'type' => 'select', 'ui' => 'chips', 'label' => __( 'When photos appear', 'taselo-gallery' ), 'panel' => $motion, 'choices' => self::enters(), 'default' => 'none', 'help' => __( 'Never shown to visitors who prefer less motion.', 'taselo-gallery' ), 'show_if' => $not( 'no_enter' ) ),
			array( 'key' => 'enter_mode', 'type' => 'segmented', 'label' => __( 'The animation plays', 'taselo-gallery' ), 'panel' => $motion, 'choices' => array( 'time' => __( 'In its time', 'taselo-gallery' ), 'scroll' => __( 'With the scroll', 'taselo-gallery' ) ), 'default' => 'time', 'help' => __( 'In its time: once, as each photo appears. With the scroll: it follows the page, both ways.', 'taselo-gallery' ), 'show_if' => $all( $not( 'no_enter' ), array( 'enter', array( '!none' ) ) ) ),
			array( 'key' => 'enter_time', 'type' => 'range', 'label' => __( 'Length of the animation', 'taselo-gallery' ), 'panel' => $motion, 'min' => 0.3, 'max' => 1.5, 'step' => 0.1, 'unit' => 's', 'default' => 0.6, 'show_if' => $all( $not( 'no_enter' ), array( 'enter', array( '!none' ) ), array( 'enter_mode', array( 'time' ) ) ) ),

			array( 'key' => 'video_bar', 'type' => 'toggle', 'label' => __( 'Our controls under YouTube and Vimeo videos', 'taselo-gallery' ), 'panel' => $av, 'default' => false, 'help' => __( 'The same controls as your own videos. YouTube also keeps its own.', 'taselo-gallery' ), 'show_if' => $videos ),
			array( 'key' => 'lightbox', 'type' => 'toggle', 'label' => __( 'Open photos in the lightbox', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true ),
			array( 'key' => 'lightbox_thumbs', 'type' => 'toggle', 'label' => __( 'Thumbnails', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true, 'show_if' => $open ),
			array( 'key' => 'lightbox_zoom', 'type' => 'toggle', 'label' => __( 'Zoom', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true, 'show_if' => $open ),
			array( 'key' => 'lightbox_full', 'type' => 'toggle', 'label' => __( 'Full screen button', 'taselo-gallery' ), 'help' => __( 'Not shown on an iPhone, which does not allow it.', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true, 'show_if' => $open ),
			array( 'key' => 'lightbox_slideshow', 'type' => 'toggle', 'label' => __( 'Slideshow', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true, 'show_if' => $open ),
			array( 'key' => 'lightbox_seconds', 'type' => 'range', 'label' => __( 'Seconds per photo', 'taselo-gallery' ), 'panel' => $lightbox, 'min' => 2, 'max' => 12, 'unit' => 's', 'default' => 4, 'show_if' => $all( $open, array( 'lightbox_slideshow', array( 'true' ) ) ) ),
			array( 'key' => 'lightbox_share', 'type' => 'toggle', 'label' => __( 'Link to each photo', 'taselo-gallery' ), 'help' => __( 'A button copies the link. On a phone or a tablet it opens the share menu of the device.', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true, 'show_if' => $open ),
			...array_map(
				static fn( string $n, string $name ): array => array(
					'key'     => 'lightbox_net_' . $n,
					'type'    => 'toggle',
					/* translators: %s: a service, such as WhatsApp. */
					'label'   => sprintf( __( 'Share menu: %s', 'taselo-gallery' ), $name ),
					'help'    => 'whatsapp' === $n ? __( 'On computers, the link button opens a menu with the services you choose. Nothing is loaded from them.', 'taselo-gallery' ) : '',
					'panel'   => $lightbox,
					'default' => false,
					'show_if' => $all( $open, array( 'lightbox_share', array( 'true' ) ) ),
				),
				array_keys( self::networks() ),
				self::networks()
			),
			array( 'key' => 'lightbox_download', 'type' => 'toggle', 'label' => __( 'Download button', 'taselo-gallery' ), 'help' => __( 'Visitors save the photo, at its largest size.', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => false, 'show_if' => $open ),
			array( 'key' => 'download_all', 'type' => 'toggle', 'label' => __( 'Download the whole gallery', 'taselo-gallery' ), 'help' => __( 'A button under the photos: visitors save them all in one ZIP file.', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => false, 'style' => false, 'show_if' => array( '_kind', array( 'photos' ) ) ),
			array( 'key' => 'protect', 'type' => 'toggle', 'label' => __( 'Protect the photos', 'taselo-gallery' ), 'help' => __( 'No menu to save the photos and no dragging them away: it stops most visitors, not all.', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => false ),
			array( 'key' => 'watermark', 'type' => 'toggle', 'label' => __( 'Watermark', 'taselo-gallery' ), 'help' => __( 'The mark of your site on these photos, in the gallery and in the lightbox, after Publish.', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => false, 'style' => false, 'show_if' => array( '_kind', array( 'photos' ) ) ),
			array( 'key' => 'lightbox_captions', 'type' => 'toggle', 'label' => __( 'Captions', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true, 'show_if' => $open ),
			array( 'key' => 'lightbox_data', 'type' => 'toggle', 'label' => __( 'Camera data', 'taselo-gallery' ), 'help' => __( 'Camera, lens, focal length, aperture, exposure time and ISO, when the file has them. Never the place.', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => false, 'show_if' => $open ),
			array( 'key' => 'lightbox_ambient', 'type' => 'toggle', 'label' => __( 'Blurred photo in the background', 'taselo-gallery' ), 'panel' => $lightbox, 'default' => true, 'show_if' => $open ),
			array( 'key' => 'lightbox_open', 'type' => 'select', 'label' => __( 'How photos open', 'taselo-gallery' ), 'panel' => $lightbox, 'choices' => array( 'grow' => __( 'Grow from the page', 'taselo-gallery' ), 'fade' => __( 'Fade in', 'taselo-gallery' ), 'rise' => __( 'Rise', 'taselo-gallery' ), 'none' => __( 'No animation', 'taselo-gallery' ) ), 'default' => 'grow', 'show_if' => $open ),
			array( 'key' => 'lightbox_change', 'type' => 'select', 'label' => __( 'From one photo to the next', 'taselo-gallery' ), 'panel' => $lightbox, 'choices' => array( 'fade' => __( 'Fade', 'taselo-gallery' ), 'slide' => __( 'Slide', 'taselo-gallery' ), 'none' => __( 'No animation', 'taselo-gallery' ) ), 'default' => 'fade', 'help' => __( 'Nothing moves for visitors who prefer less motion.', 'taselo-gallery' ), 'show_if' => $open ),

			array( 'key' => 'filters', 'type' => 'toggle', 'label' => __( 'Show the filters', 'taselo-gallery' ), 'panel' => $filter, 'default' => true, 'help' => __( 'They appear when the gallery has categories.', 'taselo-gallery' ), 'show_if' => $sorted ),
			array( 'key' => 'filter_align', 'type' => 'segmented', 'label' => __( 'Position', 'taselo-gallery' ), 'panel' => $filter, 'choices' => $sides, 'default' => 'start', 'show_if' => $all( $sorted, $filters ) ),
			array( 'key' => 'filter_all', 'type' => 'text', 'label' => __( 'Text for all the photos', 'taselo-gallery' ), 'panel' => $filter, 'default' => '', 'placeholder' => __( 'All', 'taselo-gallery' ), 'show_if' => $all( $sorted, $filters ) ),

			array( 'key' => 'order', 'type' => 'select', 'label' => __( 'Order', 'taselo-gallery' ), 'panel' => $show, 'choices' => array( 'manual' => __( 'As arranged', 'taselo-gallery' ), 'reverse' => __( 'Reversed', 'taselo-gallery' ), 'newest' => __( 'Newest first', 'taselo-gallery' ), 'oldest' => __( 'Oldest first', 'taselo-gallery' ), 'title' => __( 'By title', 'taselo-gallery' ), 'filename' => __( 'By file name', 'taselo-gallery' ), 'random' => __( 'Random', 'taselo-gallery' ) ), 'default' => 'manual' ),
			array( 'key' => 'cover_only', 'type' => 'toggle', 'label' => __( 'Show only one cover', 'taselo-gallery' ), 'panel' => $show, 'default' => false, 'help' => __( 'The page shows one photo. With Open photos in the lightbox on, a click on it opens the whole gallery.', 'taselo-gallery' ), 'show_if' => array( '_kind', array( 'photos' ) ) ),
			array( 'key' => 'limit', 'type' => 'range', 'label' => __( 'Show first', 'taselo-gallery' ), 'panel' => $show, 'min' => 0, 'max' => 120, 'default' => 0, 'help' => __( 'With 0 every photo is shown. Galleries with more than 200 are loaded in parts.', 'taselo-gallery' ), 'show_if' => $some ),
			array( 'key' => 'paging', 'style' => false, 'type' => 'select', 'label' => __( 'How to see the others', 'taselo-gallery' ), 'panel' => $show, 'choices' => array( 'button' => __( 'With a button', 'taselo-gallery' ), 'numbers' => __( 'With page numbers', 'taselo-gallery' ) ), 'default' => 'button', 'show_if' => $parts ),
			array( 'key' => 'more_label', 'type' => 'text', 'label' => __( 'Text of the button', 'taselo-gallery' ), 'panel' => $show, 'default' => '', 'placeholder' => __( 'Show more ({n})', 'taselo-gallery' ), 'help' => __( 'Write {n} where you want the number of photos left. For example: More photos: {n}', 'taselo-gallery' ), 'show_if' => $all( $parts, array( 'paging', array( 'button' ) ) ) ),
		);
		/** The panels and the rules, for the options that an add-on puts among these. */
		$list = Layouts::options( $list, compact( 'size', 'not', 'all' ) ); // each layout's own (layouts/<key>/layout.php: options)
		$list   = (array) apply_filters( 'taselo_gallery_options', $list, compact( 'size', 'motion', 'photo', 'lightbox', 'av', 'filter', 'show', 'sizes', 'left', 'right', 'album', 'not', 'all', 'toned', 'videos', 'autos', 'sorted', 'filters', 'some', 'parts', 'open', 'moves' ) );
		$styled = self::styled_layouts();
		foreach ( $styled ? $list : array() as $i => $c ) {
			foreach ( array( 'show_if', 'still_if' ) as $rule ) {
				if ( isset( $c[ $rule ] ) ) {
					$list[ $i ][ $rule ] = self::rule_by_style( $c[ $rule ], $styled );
				}
			}
		}
		// A gallery, a block or a shortcode may still name a style as the layout it was.
		foreach ( $styled as $layout => [ $option, $styles ] ) {
			foreach ( array_diff( $styles, array( $layout ) ) as $style ) {
				$becomes[ $style ] = array( 'layout' => $layout, $option => $style );
			}
		}
		foreach ( isset( $becomes ) ? $list : array() as $i => $c ) {
			if ( 'layout' === $c['key'] ) {
				$list[ $i ]['becomes'] = $becomes;
			}
		}
		return $list;
	}

	/** Saved values, with a style named as the layout it was read as it is now. */
	public function become( array $data ): array {
		foreach ( $this->options() as $c ) {
			$data = $c['becomes'] ? Framework\Options::become( $c, $data ) : $data;
		}
		return $data;
	}

	private const TEXTS = 60; // In one gallery.

	/**
	 * Options each layout keeps for itself: another layout has its own values.
	 *
	 * @return string[]
	 */
	public static function layout_keys(): array {
		return (array) apply_filters( 'taselo_gallery_layout_keys', array( 'columns', 'columns_tablet', 'columns_mobile', 'row_height', 'row_height_tablet', 'row_height_mobile', 'ratio', 'fit', 'gap', 'gap_tablet', 'gap_mobile', 'showcase_first', 'collage_way', 'collage_tall', 'collage_overlap', 'collage_shadow', 'collage_drift', 'strip_dots', 'strips', 'blind_screen', 'blind_height', 'book_screen', 'book_height', 'book_read', 'autoplay', 'autoplay_seconds', 'direction', 'rest', 'pause_place' ) );
	}

	/** The options, made once. */
	public function options(): array {
		if ( null !== $this->options ) {
			return $this->options;
		}
		$list = parent::options();
		// More than a hundred options, asked for several times by each gallery: made once, as for layout_set().
		if ( did_action( 'init' ) ) {
			$this->options = $list;
		}
		return $list;
	}

	/** A block that chooses another layout starts from what the gallery remembers for that one. */
	public function base( array $data, array $attributes ): array {
		$layout = (string) ( $attributes['layout'] ?? '' );
		$own    = $data['layouts'][ $layout ] ?? null;
		return '' !== $layout && ( $data['layout'] ?? 'grid' ) !== $layout && is_array( $own ) ? array_replace( $data, $own ) : $data;
	}

	/** Options that make up a style: everything except the gallery's own words and amounts. */
	public function style_keys(): array {
		return array_values( array_diff( array_column( $this->options(), 'key' ), array( 'heading', 'intro', 'more_label', 'limit', 'order', 'filter_all', 'cover_only' ), array_column( array_filter( $this->options(), static fn( $c ) => false === ( $c['style'] ?? true ) ), 'key' ) ) );
	}

	/** What the layouts not in use remember, cleaned. */
	private function clean_layouts( array $data ): array {
		$out  = array();
		$keys = array_flip( self::layout_keys() );
		$now  = $this->become( $data ) + array( 'layout' => 'grid' );
		$now  = array( $now['layout'], self::styled( $now )['layout'] );
		foreach ( array_keys( self::layout_set() ) as $layout ) { // styles too: a page may still name one as the layout it was
			$own = $data['layouts'][ $layout ] ?? null;
			if ( is_array( $own ) && ! in_array( (string) $layout, $now, true ) ) {
				$out[ $layout ] = array_intersect_key( Framework\Options::resolve( $this->options(), $own, array() ), $keys );
			}
		}
		return $out;
	}

	/** @var array<string, mixed>|null What the panel had before this save (its draft), when it is not what the site shows. */
	public ?array $before = null;

	public function sanitize( array $data, array $before = array() ): array {
		$clean = $this->kept( $this->clean( $data ), $data, $this->before ?? $before );
		$this->save_meta( (array) ( $data['meta'] ?? array() ), Items::photos( $clean ) );
		return $clean;
	}

	/**
	 * What an add-on (Pro) saved in a gallery stays, while the add-on is off: a save here would
	 * otherwise drop what this plugin does not know, and the add-on would find nothing when it is back.
	 * Only what was saved before and was not changed now; while an add-on is on, it keeps its own.
	 */
	public function kept( array $clean, array $sent, array $before ): array {
		if ( ! $before || apply_filters( 'taselo_gallery_addon_on', false ) ) {
			return $clean;
		}
		$known = array_flip( array_merge( array_keys( (array) $this->get( 'defaults' ) ), array_column( $this->options(), 'key' ) ) );
		// Names this plugin does not have: as they were.
		$clean += array_diff_key( $before, $known, $clean );
		// Choices of the add-on in options of this plugin (a layout, an effect), left as they were. The panel does not
		// know them: it was given what is shown in their place (Grid), and sends that back.
		$shown = $this->clean( $before );
		foreach ( $before as $key => $was ) {
			if ( isset( $known[ $key ], $clean[ $key ] ) && is_scalar( $was ) && $clean[ $key ] !== $was && in_array( $sent[ $key ] ?? null, array( $was, $shown[ $key ] ?? $was ), true ) ) {
				$clean[ $key ] = $was;
			}
		}
		// The settings of its layouts, and the filters of its photos.
		$clean['layouts'] = (array) ( $clean['layouts'] ?? array() ) + array_diff_key( (array) ( $before['layouts'] ?? array() ), (array) ( $clean['layouts'] ?? array() ) );
		$items            = array_flip( Items::keys( $clean ) );
		foreach ( (array) ( $before['tones'] ?? array() ) as $key => $tone ) {
			if ( isset( $items[ $key ] ) && ! isset( $clean['tones'][ $key ] ) && ( $sent['tones'][ $key ] ?? null ) === $tone ) {
				$clean['tones'][ $key ] = $tone;
			}
		}
		return $clean;
	}

	/** The data of one gallery, cleaned. Saves nothing: also used for the live preview. */
	public function clean( array $data ): array {
		$is_image = static fn( int $id ) => $id > 0 && wp_attachment_is_image( $id );
		$ids      = Items::photos( $data );
		_prime_post_caches( $ids, false, true );
		$ids = array_flip( array_filter( $ids, $is_image ) );

		// The items in their order: photos of the media library, files that play, texts. A key twice: once.
		$items = array();
		$seen  = array();
		$texts = 0;
		$files = 0;
		foreach ( Items::of( $data ) as $item ) {
			$kind = (string) ( $item['kind'] ?? '' );
			if ( 'photo' === $kind ) {
				$one = isset( $ids[ absint( $item['id'] ?? 0 ) ] ) ? array( 'kind' => 'photo', 'id' => absint( $item['id'] ) ) : null;
			} elseif ( 'text' === $kind ) {
				$one = $texts < self::TEXTS ? self::clean_texts( array( $item ) )[0] ?? null : null;
				$one = $one ? array( 'kind' => 'text' ) + $one : null;
				$texts += $one ? 1 : 0;
			} else {
				$one = self::clean_file( $item, $files++ );
			}
			if ( $one && ! isset( $seen[ Items::key( $one ) ] ) ) {
				$seen[ Items::key( $one ) ] = true;
				$items[]                    = $one;
			}
		}
		$known = array_keys( $seen );
		$ids   = Items::photos( array( 'items' => $items ) );

		// Photo => where a click on it goes, instead of the lightbox.
		$links = array();
		foreach ( (array) ( $data['links'] ?? array() ) as $id => $link ) {
			$url = esc_url_raw( trim( (string) ( $link['url'] ?? '' ) ) );
			if ( '' !== $url && in_array( absint( $id ), $ids, true ) ) {
				$links[ absint( $id ) ] = array(
					'url' => $url,
					'new' => ! empty( $link['new'] ),
				);
			}
		}

		// Categories, and which photos, videos and texts are in each.
		$categories = array();
		foreach ( (array) ( $data['categories'] ?? array() ) as $category ) {
			$id   = is_array( $category ) ? sanitize_key( (string) ( $category['id'] ?? '' ) ) : '';
			$name = is_array( $category ) ? mb_substr( sanitize_text_field( (string) ( $category['name'] ?? '' ) ), 0, 40 ) : '';
			if ( '' !== $id && '' !== $name ) {
				$categories[ $id ] = array(
					'id'   => $id,
					'name' => $name,
				);
			}
		}
		$tagged = array();
		foreach ( (array) ( $data['tagged'] ?? array() ) as $key => $list ) {
			$list = array_values( array_intersect( array_keys( $categories ), array_map( 'strval', array_filter( (array) $list, 'is_scalar' ) ) ) );
			if ( $list && in_array( (string) $key, $known, true ) ) {
				$tagged[ (string) $key ] = $list;
			}
		}

		// The size of each photo in the layout, by its key.
		$sizes = array();
		foreach ( (array) ( $data['sizes'] ?? array() ) as $key => $asked ) {
			if ( ( in_array( $asked, array( 'wide', 'tall', 'big' ), true ) || ( is_string( $asked ) && preg_match( '/^[1-3]x[1-3]$/', $asked ) && '1x1' !== $asked ) ) && in_array( (string) $key, $known, true ) ) {
				$sizes[ (string) $key ] = $asked;
			}
		}

		// Photos with a filter of their own, by their key.
		$tones = array();
		foreach ( (array) ( $data['tones'] ?? array() ) as $key => $tone ) {
			if ( is_string( $tone ) && isset( self::photo_filters()[ $tone ] ) && 'i' === substr( (string) $key, 0, 1 ) && in_array( (string) $key, $known, true ) ) {
				$tones[ (string) $key ] = $tone;
			}
		}

		// An album: its galleries in order, and what each of them is called there.
		$albums  = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( (array) ( $data['albums'] ?? array() ), 'is_string' ) ) ) ) );
		$entries = array();
		foreach ( (array) ( $data['entries'] ?? array() ) as $id => $entry ) {
			if ( is_array( $entry ) && in_array( (string) $id, $albums, true ) ) {
				$entry = array(
					'name'    => mb_substr( sanitize_text_field( (string) ( $entry['name'] ?? '' ) ), 0, 60 ),
					'caption' => mb_substr( sanitize_text_field( (string) ( $entry['caption'] ?? '' ) ), 0, 200 ),
					'cover'   => $is_image( absint( $entry['cover'] ?? 0 ) ) ? absint( $entry['cover'] ) : 0,
				);
				if ( array_filter( $entry ) ) {
					$entries[ (string) $id ] = $entry;
				}
			}
		}

		$out = array_merge(
			Framework\Options::resolve( $this->options(), $data, (array) $this->get( 'defaults' ) ),
			array(
				'kind'   => 'album' === ( $data['kind'] ?? '' ) ? 'album' : 'photos',
				'items'  => $items,
				'categories' => array_values( $categories ),
				'tagged' => $tagged,
				'sizes'  => $sizes,
				'tones'  => $tones,
				'own_css' => self::clean_css( is_string( $data['own_css'] ?? null ) ? $data['own_css'] : '' ),
				'links'  => $links,
				'layouts' => $this->clean_layouts( $data ),
				'albums' => $albums,
				'entries' => $entries,
				'cover' => $is_image( absint( $data['cover'] ?? 0 ) ) ? absint( $data['cover'] ) : 0,
				'password' => Lock::clean( $data['password'] ?? '' ),
			)
		);
		/** What an add-on knows how to clean: known = the keys of the photos (i7), videos (vabc) and texts. */
		return (array) apply_filters( 'taselo_gallery_clean', $out, $data, $ids, $known );
	}

	/**
	 * Texts between the photos: plain words, with no HTML.
	 *
	 * @return array<int, array{id: string, title: string, text: string, button: string, link: string, new: bool, bg: string, ink: string, align: string}>
	 */
	/** Whether an add-on fills this gallery by itself: then its items are not chosen by hand. */
	public static function fills_itself( array $data ): bool {
		return (bool) apply_filters( 'taselo_gallery_fills_itself', false, $data );
	}

	/** A file of a gallery (a video or audio file, or a link to a video), cleaned; null when it has no address. */
	private static function clean_file( array $file, int $i ): ?array {
		$url = esc_url_raw( trim( (string) ( $file['url'] ?? '' ) ) );
		if ( '' === $url ) {
			return null;
		}
		$clean = array(
			'kind'    => Items::file_kind( $url ),
			'id'      => sanitize_key( (string) ( $file['id'] ?? '' ) ) ?: 'm' . substr( md5( $url . $i ), 0, 8 ),
			'url'     => $url,
			'poster'  => absint( $file['poster'] ?? 0 ),
			'caption' => mb_substr( sanitize_text_field( (string) ( $file['caption'] ?? '' ) ), 0, 200 ),
			'w'       => min( 8000, absint( $file['w'] ?? 0 ) ),
			'h'       => min( 8000, absint( $file['h'] ?? 0 ) ),
			'words'   => self::clean_words( (array) ( $file['words'] ?? array() ) ),
		);
		/** What an add-on keeps with a file, cleaned by it: $file is as it came. */
		return (array) apply_filters( 'taselo_gallery_clean_file', $clean, $file );
	}

	/** Words over the cover of a video or audio: a title and a text, with the look of a text between the photos. */
	private static function clean_words( array $one ): array {
		$plain = static fn( mixed $v ): string => is_scalar( $v ) ? (string) $v : '';
		$title = mb_substr( sanitize_text_field( $plain( $one['title'] ?? '' ) ), 0, 80 );
		$text  = str_replace( "\r", '', mb_substr( sanitize_textarea_field( $plain( $one['text'] ?? '' ) ), 0, 300 ) );
		if ( '' === $title && '' === $text ) {
			return array();
		}
		return array(
			'title'  => $title,
			'text'   => $text,
			'align'  => in_array( $one['align'] ?? '', array( 'center', 'end' ), true ) ? $one['align'] : 'start',
			'valign' => in_array( $one['valign'] ?? '', array( 'top', 'middle' ), true ) ? $one['valign'] : 'bottom',
			'side'   => 'right' === ( $one['side'] ?? '' ) ? 'right' : 'left',
			'size'   => in_array( $one['size'] ?? '', array( 's', 'l' ), true ) ? $one['size'] : 'm',
			'font'   => 'head' === ( $one['font'] ?? '' ) ? 'head' : 'text',
			'ink'    => (string) sanitize_hex_color( $plain( $one['ink'] ?? '' ) ),
			'veil'   => max( 0, min( 90, (int) ( is_numeric( $one['veil'] ?? null ) ? $one['veil'] : 35 ) ) ),
		);
	}

	private static function clean_texts( array $list ): array {
		$out   = array();
		$taken = array();
		$plain = static fn( mixed $v ): string => is_scalar( $v ) ? (string) $v : '';
		foreach ( array_slice( array_values( $list ), 0, self::TEXTS ) as $i => $one ) {
			if ( ! is_array( $one ) ) {
				continue;
			}
			$title = mb_substr( sanitize_text_field( $plain( $one['title'] ?? '' ) ), 0, 80 );
			$text  = mb_substr( sanitize_textarea_field( $plain( $one['text'] ?? '' ) ), 0, 600 );
			if ( '' === $title && '' === $text ) {
				continue; // Nothing to read.
			}
			$id = sanitize_key( $plain( $one['id'] ?? '' ) ) ?: 'x' . substr( md5( $title . $text . $i ), 0, 8 );
			if ( isset( $taken[ $id ] ) ) {
				continue;
			}
			$taken[ $id ] = true;
			$link         = esc_url_raw( trim( $plain( $one['link'] ?? '' ) ) );
			$out[]        = array(
				'id'     => $id,
				'title'  => $title,
				'text'   => str_replace( "\r", '', $text ),
				'button' => mb_substr( sanitize_text_field( $plain( $one['button'] ?? '' ) ), 0, 40 ),
				'link'   => $link,
				'new'    => ! empty( $one['new'] ),
				'bg'     => (string) sanitize_hex_color( $plain( $one['bg'] ?? '' ) ),
				'ink'    => (string) sanitize_hex_color( $plain( $one['ink'] ?? '' ) ),
				'align'  => in_array( $one['align'] ?? '', array( 'center', 'end' ), true ) ? $one['align'] : 'start',
				'valign' => in_array( $one['valign'] ?? '', array( 'top', 'bottom' ), true ) ? $one['valign'] : 'middle',
				'size'   => in_array( $one['size'] ?? '', array( 's', 'l' ), true ) ? $one['size'] : 'm',
				'font'   => 'head' === ( $one['font'] ?? '' ) ? 'head' : 'text',
				'side'   => 'right' === ( $one['side'] ?? '' ) ? 'right' : 'left', // in a diamond
				'btn'    => 'solid' === ( $one['btn'] ?? '' ) ? 'solid' : 'outline',
				'btn_bg' => (string) sanitize_hex_color( $plain( $one['btn_bg'] ?? '' ) ),
				'image'  => wp_attachment_is_image( absint( $one['image'] ?? 0 ) ) ? absint( $one['image'] ) : 0,
				'veil'   => max( 0, min( 90, (int) ( is_numeric( $one['veil'] ?? null ) ? $one['veil'] : 40 ) ) ),
			);
		}
		return $out;
	}

	/** The gallery's own CSS: no tags, as WordPress asks of the CSS that people write. */
	public static function clean_css( string $css ): string {
		$css = str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), wp_check_invalid_utf8( $css ) );
		$css = self::safe_css( $css );
		return trim( mb_substr( $css, 0, 20000 ) );
	}

	/**
	 * CSS that cannot leave its style tag: no HTML tags and no "<" at all, which CSS never needs. Done in one step on
	 * the whole text, so no "<" can be left by taking another one away. Used when the CSS is saved, and again when it
	 * is put in the page.
	 */
	public static function safe_css( string $css ): string {
		return str_replace( '<', '', wp_strip_all_tags( $css ) );
	}

	/** The gallery's own CSS, for that gallery only: a bracket too many cannot let it out. */
	private static function own_css( string $css, string $id ): string {
		$css = self::clean_css( $css );
		if ( '' === $css || '' === $id ) {
			return '';
		}
		$out   = '';
		$deep  = 0;
		$quote = '';
		$end   = strlen( $css );
		for ( $i = 0; $i < $end; $i++ ) {
			$c = $css[ $i ];
			if ( '\\' === $c ) {
				$out .= $c . ( $css[ ++$i ] ?? ' ' );
				continue;
			}
			if ( '' !== $quote ) {
				$quote = $c === $quote || "\n" === $c ? '' : $quote;
			} elseif ( '/' === $c && '*' === ( $css[ $i + 1 ] ?? '' ) ) {
				$to = strpos( $css, '*/', $i + 2 );
				$i  = false === $to ? $end : $to + 1; // Comments are for who writes them.
				continue;
			} elseif ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '{' === $c ) {
				++$deep;
			} elseif ( '}' === $c ) {
				if ( ! $deep ) {
					continue;
				}
				--$deep;
			}
			$out .= $c;
		}
		return '.tsl-gal.tsl-own-' . sanitize_html_class( $id ) . "{\n" . trim( $out ) . ( '' !== $quote ? $quote : '' ) . str_repeat( '}', $deep ) . "\n}";
	}

	/**
	 * The gallery's own CSS, once in a page, for a gallery that is there twice too. Before the head of the page it goes
	 * in the head; after it, just before the gallery (so it is there before the gallery is drawn); in the panel, with it.
	 */
	private static function dress( array $opts ): string {
		$id  = (string) ( $opts['_collection'] ?? '' );
		$css = self::own_css( (string) ( $opts['_css'] ?? '' ), $id );
		// A summary of the page shows no gallery.
		if ( '' === $css || doing_filter( 'get_the_excerpt' ) ) {
			return '';
		}
		$handle = 'taselo-gallery-own-' . sanitize_html_class( $id );
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- no file, only its CSS.
			wp_add_inline_style( $handle, self::safe_css( $css ) ); // escaped here, as it goes in the page
		}
		$panel = ! empty( $opts['_panel'] ) || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( ! $panel && ( ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) ) ) {
			wp_enqueue_style( $handle );
			return '';
		}
		$sheets = wp_styles();
		if ( ! $panel && in_array( $handle, $sheets->done, true ) ) {
			return '';
		}
		if ( self::instance()->late_style( $handle, $panel ) ) {
			return ''; // the gallery is being printed (show()): WordPress prints its CSS before it
		}
		ob_start();
		$sheets->do_items( array( $handle ) );
		if ( $panel ) {
			$sheets->done = array_values( array_diff( $sheets->done, array( $handle ) ) ); // the panel draws it again each time
		}
		return (string) ob_get_clean();
	}

	/**
	 * Alt text, captions and important points are saved on the images themselves, so they
	 * stay the same everywhere the image is used.
	 *
	 * @param array<int|string, mixed> $all
	 * @param int[]                    $ids Images of this gallery.
	 */
	private function save_meta( array $all, array $ids ): void {
		foreach ( $all as $id => $meta ) {
			$id = absint( $id );
			if ( ! in_array( $id, $ids, true ) || ! current_user_can( 'edit_post', $id ) || ! is_array( $meta ) ) {
				continue;
			}
			$meta = self::clean_meta( $meta );
			if ( isset( $meta['alt'] ) && get_post_meta( $id, '_wp_attachment_image_alt', true ) !== $meta['alt'] ) {
				update_post_meta( $id, '_wp_attachment_image_alt', $meta['alt'] );
			}
			if ( isset( $meta['focus'] ) ) {
				if ( array( 50, 50 ) === $meta['focus'] ) {
					delete_post_meta( $id, '_taselo_focus' );
				} else {
					update_post_meta( $id, '_taselo_focus', implode( ',', $meta['focus'] ) );
				}
			}
			$post = array();
			if ( isset( $meta['caption'] ) && wp_get_attachment_caption( $id ) !== $meta['caption'] ) {
				$post['post_excerpt'] = $meta['caption'];
			}
			if ( isset( $meta['text'] ) && get_post_field( 'post_content', $id ) !== $meta['text'] ) {
				$post['post_content'] = $meta['text'];
			}
			if ( $post ) {
				wp_update_post( wp_slash( $post + array( 'ID' => $id ) ) );
			}
		}
	}

	/** @return array{alt?: string, caption?: string, focus?: int[]} */
	public static function clean_meta( array $meta ): array {
		$out = array();
		if ( isset( $meta['alt'] ) ) {
			$out['alt'] = mb_substr( sanitize_text_field( (string) $meta['alt'] ), 0, 250 );
		}
		if ( isset( $meta['caption'] ) ) {
			$out['caption'] = mb_substr( sanitize_textarea_field( (string) $meta['caption'] ), 0, 300 );
		}
		if ( isset( $meta['text'] ) ) {
			$out['text'] = mb_substr( sanitize_textarea_field( (string) $meta['text'] ), 0, 2000 );
		}
		if ( isset( $meta['fx'], $meta['fy'] ) ) {
			$out['focus'] = array( min( 100, absint( $meta['fx'] ) ), min( 100, absint( $meta['fy'] ) ) );
		}
		return $out;
	}

	public function export( array $data ): array {
		$images = array();
		_prime_post_caches( Items::photos( $data ), false, true );
		// No id would mean "the current post" to WordPress.
		foreach ( array_filter( Items::photos( $data ) ) as $id ) {
			$thumb = wp_get_attachment_image_src( $id, 'medium_large' );
			$full  = wp_get_attachment_image_src( $id, 'full' );
			if ( ! $thumb || ! $full ) {
				continue;
			}
			$image    = array_replace( array(
				'id'      => $id,
				'src'     => $thumb[0],
				'full'    => $full[0],
				'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'width'   => (int) $full[1],
				'height'  => (int) $full[2],
				'caption' => self::words( (string) wp_get_attachment_caption( $id ) ),
				'title'   => self::words( (string) get_the_title( $id ) ),
				'date'    => (string) get_post_field( 'post_date', $id ),
				'text'    => self::words( (string) get_post_field( 'post_content', $id ) ),
				'focus'   => self::focus( $id ),
				'thumb'   => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
				'link'    => $data['links'][ $id ] ?? null,
				'tone'    => (string) ( $data['tones'][ 'i' . $id ] ?? '' ),
			), $this->drafts[ $id ] ?? array() );
			$images[ 'i' . $id ] = array( 'kind' => 'photo', 'key' => 'i' . $id ) + (array) apply_filters( 'taselo_gallery_photo', $image, $data );
		}
		$videos = array();
		foreach ( Items::files( $data ) as $i => $video ) {
			$video   += array( 'id' => 'm' . $i, 'poster' => 0, 'caption' => '', 'w' => 0, 'h' => 0 );
			$media    = self::media( (string) $video['url'] );
			$ratio    = $video['w'] && $video['h'] ? $video['w'] / $video['h'] : ( 'audio' === $media['kind'] ? 1 : ( str_contains( $video['url'], '/shorts/' ) || 'tiktok' === $media['provider'] ? 9 / 16 : 16 / 9 ) );
			$shown = (array) apply_filters( 'taselo_gallery_video', array(
				'id'        => $video['id'],
				'url'       => $video['url'],
				'kind'      => $media['kind'],
				'provider'  => $media['provider'],
				'poster_id' => absint( $video['poster'] ),
				'poster'    => $video['poster'] ? (string) wp_get_attachment_image_url( $video['poster'], 'large' ) : '',
				'thumb'     => $video['poster'] ? (string) wp_get_attachment_image_url( $video['poster'], 'thumbnail' ) : '',
				'caption'   => $video['caption'],
				'words'     => (array) ( $video['words'] ?? array() ),
				'ratio'     => $ratio,
			), $data, $video );
			// A file that is neither a video nor audio is shown only by an add-on that knows what it is.
			$ext = strtolower( (string) pathinfo( (string) wp_parse_url( (string) $video['url'], PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			if ( 'file' === $media['provider'] && '' !== $ext && in_array( $shown['kind'] ?? '', array( 'video', 'audio' ), true ) && ! in_array( $ext, array_merge( wp_get_video_extensions(), wp_get_audio_extensions(), array( 'm4a', 'aac', 'oga', 'opus', 'mov' ) ), true ) ) {
				continue;
			}
			$videos[ Items::key( $video ) ] = array( 'key' => Items::key( $video ) ) + $shown;
		}
		$albums = array();
		if ( 'album' === ( $data['kind'] ?? '' ) ) {
			$names = $this->store()->collections();
			foreach ( (array) ( $data['albums'] ?? array() ) as $id ) {
				// An album holds galleries, not other albums.
				if ( isset( $names[ $id ] ) && 'album' !== ( $this->store()->data( $id )['kind'] ?? '' ) ) {
					$albums[] = $id;
				}
			}
		}
		return array(
			'kind'   => 'album' === ( $data['kind'] ?? '' ) ? 'album' : 'photos',
			// Everything in the gallery, in its order, with what is needed to show it.
			'items'  => array_values( array_filter( array_map( static fn( array $item ) => 'text' === $item['kind'] ? array( 'key' => Items::key( $item ) ) + $item : ( $images[ Items::key( $item ) ] ?? $videos[ Items::key( $item ) ] ?? null ), Items::of( $data ) ) ) ),
			'albums' => $albums,
			'categories' => array_values( (array) ( $data['categories'] ?? array() ) ),
			'tagged' => (array) ( $data['tagged'] ?? array() ),
			'sizes'  => (array) ( $data['sizes'] ?? array() ),
			'hidden' => array_values( (array) ( $data['hidden'] ?? array() ) ),
		);
	}

	/** What the options of the block and of Elementor need to know about the filters of single photos. */
	public static function tone_facts( array $data ): array {
		$tones = (array) ( $data['tones'] ?? array() );
		return (array) apply_filters( 'taselo_gallery_facts', array( '_tones' => count( $tones ) ), $data );
	}

	public function visitor_strings(): array {
		return (array) apply_filters( 'taselo_gallery_visitor_strings', array(
			'Share this photo'   => __( 'Share this photo', 'taselo-gallery' ),
			'Download'           => __( 'Download', 'taselo-gallery' ),
			'Copy the link'      => __( 'Copy the link', 'taselo-gallery' ),
			'Email'              => __( 'Email', 'taselo-gallery' ),
			'(opens in a new tab)' => __( '(opens in a new tab)', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'Photos: %d'         => __( 'Photos: %d', 'taselo-gallery' ),
			// The controls under YouTube and Vimeo videos.
			'Video player'       => __( 'Video player', 'taselo-gallery' ),
			'Play'               => __( 'Play', 'taselo-gallery' ),
			'Pause'              => __( 'Pause', 'taselo-gallery' ),
			'Seek'               => __( 'Seek', 'taselo-gallery' ),
			'Playback speed'     => __( 'Playback speed', 'taselo-gallery' ),
			'Mute'               => __( 'Mute', 'taselo-gallery' ),
			'Unmute'             => __( 'Unmute', 'taselo-gallery' ),
			'Volume'             => __( 'Volume', 'taselo-gallery' ),
			'Fill the screen' => __( 'Fill the screen', 'taselo-gallery' ),
			'Sound'              => __( 'Sound', 'taselo-gallery' ),
		) );
	}

	/**
	 * On the page, for who can change the gallery: a button to its editor, at its corner. Not in the
	 * previews of the editors (ours, the block editor, Elementor), in feeds or in what other sites embed.
	 */
	public function edit_button( string $html, string $id ): string {
		$preview = isset( $_GET['taselo_gallery_preview'] ) || isset( $_GET['elementor-preview'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides what to show.
		if ( '' === $id || $preview || is_admin() || wp_is_json_request() || is_feed() || is_embed() || ! current_user_can( $this->capability() ) ) {
			return $html;
		}
		$url = add_query_arg( array( 'page' => 'taselo-gallery', 'collection' => $id ), admin_url( 'admin.php' ) );
		return '<a class="tsl-gal-edit" href="' . esc_url( $url ) . '"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>' . esc_html__( 'Edit gallery', 'taselo-gallery' ) . '</a>';
	}

	/** @return string[] The keys of what a visitor sees of a gallery, in its order: not what is hidden, nor what is out of its dates. */
	public function shown_keys( array $data ): array {
		return array_map( 'strval', (array) apply_filters( 'taselo_gallery_keys', $this->keys( $data, 'manual', 0 ), $data, array() ) );
	}

	/**
	 * What a visitor may read of a gallery from outside the page: only what the page itself shows.
	 * Photos, videos and texts that are hidden are not in it, nor the lists that name them.
	 */
	public function public_data( array $data, string $id = '' ): array {
		if ( ! Lock::open( $id, $data ) ) {
			$data = Items::only( $data, static fn(): bool => false ); // behind its password
		}
		unset( $data['password'] );
		$shown = $this->shown_keys( $data );
		$in    = static fn( string $key ): bool => in_array( $key, $shown, true );
		$data  = Items::only( $data, $in );
		foreach ( array( 'tagged', 'sizes', 'tones', 'links' ) as $by_key ) {
			if ( isset( $data[ $by_key ] ) && is_array( $data[ $by_key ] ) ) {
				$data[ $by_key ] = array_filter( $data[ $by_key ], static fn( $key ): bool => $in( ( 'links' === $by_key ? 'i' : '' ) . $key ), ARRAY_FILTER_USE_KEY ); // links: by the id of the photo
			}
		}
		$data['hidden'] = array();
		return $data;
	}

	public function register(): void {
		( new Editor( $this ) )->register();
		( new Abilities( $this ) )->register();
		( new Elementor( $this ) )->register();
		( new Import( $this ) )->register();
		( new Transfer( $this ) )->register();
		( new Sitemaps( $this ) )->register();
		Uses::register();
		( new Everywhere( $this ) )->register();
		( new With_Tables( $this ) )->register(); // a gallery in a cell of Taselo Tables
		Hidden::register();
		Lighter::register();
		Yours::register();
		Layouts::register();
		Pdf::register();
		Languages::register();
		add_filter( 'taselo_gallery_edit_button', array( $this, 'edit_button' ), 10, 2 );
		add_filter( 'taselo_gallery_public_data', array( $this, 'public_data' ), 10, 2 );
		Lock::register();
		Zip::register();
		Watermark::register( $this );
		add_action(
			'init',
			function (): void {
				$v = (string) $this->get( 'version' );
				wp_register_style( 'taselo-gallery-player', $this->url( 'assets/css/tsl-player.css' ), array(), $v );
				wp_register_script( 'taselo-gallery-layout', $this->url( 'assets/js/tsl-layout.js' ), array(), $v, array( 'strategy' => 'defer' ) );
				wp_register_script( 'taselo-gallery-player', $this->url( 'assets/js/tsl-player.js' ), array( 'taselo-engine' ), $v, array( 'strategy' => 'defer' ) );
			},
			20
		);
		/** An add-on registers its own files here. */
		add_action( 'init', fn() => do_action( 'taselo_gallery_files', $this ), 21 );
		// In the block editor too, so a gallery looks there as it does on the site.
		add_action(
			'enqueue_block_assets',
			static function (): void {
				$screen = is_admin() && function_exists( 'get_current_screen' ) ? get_current_screen() : null;
				if ( $screen && $screen->is_block_editor() ) {
					wp_enqueue_script( 'taselo-gallery-view' );
					wp_enqueue_script( 'taselo-gallery-layout' );
					Layouts::load_all();
				}
			}
		);
	}

	/** What the options of "Order and amount" do, for the panel and the block. */
	public function amount_texts(): array {
		return (array) apply_filters( 'taselo_gallery_amount_texts', array(
			'The first photos, and how many each click adds.' => __( 'The first photos, and how many each click adds.', 'taselo-gallery' ),
			'With 0, the photos are loaded 60 at a time.' => __( 'With 0, the photos are loaded 60 at a time.', 'taselo-gallery' ),
			'Photos on each page.' => __( 'Photos on each page.', 'taselo-gallery' ),
			'With 0, each page has 60 photos.' => __( 'With 0, each page has 60 photos.', 'taselo-gallery' ),
		) );
	}

	/** Which photos a gallery holds, for the editor. */
	public function block_data(): array {
		$out = array();
		foreach ( array_keys( $this->store()->collections() ) as $id ) {
			$data       = $this->store()->data( $id );
			$out[ $id ] = array(
				'kind'   => 'album' === ( $data['kind'] ?? '' ) ? 'album' : 'photos',
				'photos' => Items::photos( $data ),
				'videos' => count( Items::files( $data ) ),
				'categories' => count( (array) ( $data['categories'] ?? array() ) ),
				// Its cover, small: the block shows the galleries one has as pictures, not only as names.
				'thumb'  => (string) wp_get_attachment_image_url( absint( $data['cover'] ?? 0 ) ?: ( Items::photos( $data )[0] ?? 0 ), 'thumbnail' ),
			) + self::tone_facts( $data );
		}
		return array(
			'galleries' => (object) $out,
			'canUpload' => current_user_can( 'upload_files' ),
			'families'  => self::families( true ),
			'text'      => $this->amount_texts() + array(
				'Top'              => __( 'Top', 'taselo-gallery' ),
				'Right'            => __( 'Right', 'taselo-gallery' ),
				'Bottom'           => __( 'Bottom', 'taselo-gallery' ),
				'Left'             => __( 'Left', 'taselo-gallery' ),
				'Choose photos'    => __( 'Choose photos', 'taselo-gallery' ),
				'Edit the gallery' => __( 'Edit the gallery', 'taselo-gallery' ),
				'Choose the photos of a new gallery, or use one you already have.' => __( 'Choose the photos of a new gallery, or use one you already have.', 'taselo-gallery' ),
				'Use a gallery you already have' => __( 'Use a gallery you already have', 'taselo-gallery' ),
				'Choose a gallery' => __( 'Choose a gallery', 'taselo-gallery' ),
				'Or show a gallery you already have' => __( 'Or show a gallery you already have', 'taselo-gallery' ),
				'All your galleries' => __( 'All your galleries', 'taselo-gallery' ),
				'New gallery'      => __( 'New gallery', 'taselo-gallery' ),
				'The gallery could not be saved.' => __( 'The gallery could not be saved.', 'taselo-gallery' ),
			),
		);
	}

	/** What an address holds: YouTube, Vimeo, Dailymotion, TikTok, a video file or an audio file. */
	public static function media( string $url ): array {
		if ( preg_match( '~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~', $url, $m ) ) {
			return array( 'kind' => 'video', 'provider' => 'youtube', 'id' => $m[1] );
		}
		if ( preg_match( '~vimeo\.com/(?:[^?#]*/)?(\d{5,})~', $url, $m ) ) {
			return array( 'kind' => 'video', 'provider' => 'vimeo', 'id' => $m[1] );
		}
		if ( preg_match( '~(?:dailymotion\.com/(?:embed/)?video/|dai\.ly/)([a-z0-9]{5,})~i', $url, $m ) ) {
			return array( 'kind' => 'video', 'provider' => 'dailymotion', 'id' => $m[1] );
		}
		if ( preg_match( '~tiktok\.com/(?:@[\w.-]+/video|embed(?:/v2)?|player/v1)/(\d{8,})~', $url, $m ) ) {
			return array( 'kind' => 'video', 'provider' => 'tiktok', 'id' => $m[1] );
		}
		$audio = preg_match( '~\.(mp3|m4a|aac|ogg|oga|wav|flac|opus)(\?|#|$)~i', $url );
		return array( 'kind' => $audio ? 'audio' : 'video', 'provider' => 'file', 'id' => '' );
	}

	public function editor_data( string $collection ): array {
		return ( new Editor( $this ) )->data( $collection );
	}

	/** Only the choices: photos are read from the library as they are shown. */
	public function view_envelope( string $id ): array {
		return array(
			'schema'     => (string) $this->get( 'schema' ),
			'collection' => $id,
			/** Some of the photos of a gallery, for who is looking at them. */
			'data'       => (array) apply_filters( 'taselo_gallery_view_data', $this->store()->data( $id ), $id ),
		);
	}

	public function inline_envelope( array $envelope ): array {
		unset( $envelope['data'] );
		return $envelope;
	}

	/** Where the next parts of a gallery are asked for. */
	private static function part_url( string $collection ): string {
		return (string) apply_filters( 'taselo_gallery_part_url', rest_url( 'taselo/v1/gallery/page' ), $collection );
	}

	public function removing( string $id ): void {
		( new Editor( $this ) )->to_trash( $id );
	}

	/**
	 * Photos (i7), videos (vabc) and texts (tabc) in the order they are shown. Whatever the order
	 * of the photos, a text stays in its place: after as many photos as in the order of the panel.
	 *
	 * @return string[]
	 */
	public function keys( array $data, string $order, int $seed ): array {
		$keys = Items::keys( $data );
		if ( 'manual' === $order ) {
			return $keys;
		}
		$places = array();
		$photos = array();
		foreach ( $keys as $key ) {
			if ( self::is_text( $key ) ) {
				$places[ count( $photos ) ][] = $key;
			} else {
				$photos[] = $key;
			}
		}
		$out = $places[0] ?? array();
		foreach ( $this->sorted( $data, $photos, $order, $seed ) as $n => $key ) {
			$out = array_merge( $out, array( $key ), $places[ $n + 1 ] ?? array() );
		}
		return $out;
	}

	/** A text between the photos, by its key or as a tile. */
	private static function is_text( mixed $one ): bool {
		return is_array( $one ) ? isset( $one['words'] ) : 't' === ( (string) $one )[0];
	}

	/** How many of these are photos or videos: texts are not counted. */
	public static function many( array $list ): int {
		return count( array_filter( $list, static fn( $one ) => ! self::is_text( $one ) ) );
	}

	/** The part of a list that begins at a photo and has this many. A text goes with the photo after it, the last ones with the last photo. */
	public static function cut( array $list, int $from, int $per ): array {
		$last = self::many( $list ) - 1;
		$n    = 0;
		$out  = array();
		foreach ( $list as $one ) {
			$text = self::is_text( $one );
			$at   = $text ? max( 0, min( $n, $last ) ) : $n++;
			if ( $at >= $from && $at < $from + max( 1, $per ) ) {
				$out[] = $one;
			}
		}
		return $out;
	}

	/** Without the texts, in the layouts that have no place for them. */
	private static function held( array $data, array $opts ): array {
		return self::is( $opts['layout'], 'no_text' ) ? Items::only( $data, static fn( string $key ): bool => ! self::is_text( $key ) ) : $data;
	}

	/**
	 * Photos and videos in an order that is not that of the panel.
	 *
	 * @param string[] $keys
	 * @return string[]
	 */
	private function sorted( array $data, array $keys, string $order, int $seed ): array {
		if ( 'reverse' === $order ) {
			return array_reverse( $keys );
		}
		if ( 'random' === $order ) {
			// The same number gives the same order, so the parts of a gallery fit together.
			usort( $keys, static fn( $a, $b ) => strcmp( md5( $seed . $a ), md5( $seed . $b ) ) );
			return $keys;
		}
		if ( in_array( $order, array( 'newest', 'oldest', 'title' ), true ) ) {
			_prime_post_caches( Items::photos( $data ), false, false );
			$captions = array();
			foreach ( Items::files( $data ) as $v ) {
				$captions[ Items::key( $v ) ] = (string) ( $v['caption'] ?? '' );
			}
			$value = array();
			foreach ( $keys as $key ) {
				$id            = 'i' === $key[0] ? (int) substr( $key, 1 ) : 0;
				$value[ $key ] = 'title' === $order ? remove_accents( $id ? (string) get_post_field( 'post_title', $id ) : $captions[ $key ] ) : ( $id ? (string) get_post_field( 'post_date', $id ) : '' );
			}
			usort( $keys, 'title' === $order ? static fn( $a, $b ) => strnatcasecmp( $value[ $a ], $value[ $b ] ) : ( 'newest' === $order ? static fn( $a, $b ) => strcmp( $value[ $b ], $value[ $a ] ) : static fn( $a, $b ) => strcmp( $value[ $a ], $value[ $b ] ) ) );
		}
		if ( 'filename' === $order ) {
			_prime_post_caches( Items::photos( $data ), false, true );
			$names = array();
			foreach ( Items::files( $data ) as $v ) {
				$names[ Items::key( $v ) ] = rawurldecode( (string) wp_parse_url( (string) ( $v['url'] ?? '' ), PHP_URL_PATH ) );
			}
			foreach ( $keys as $key ) {
				$name          = 'i' === $key[0] ? (string) get_post_meta( (int) substr( $key, 1 ), '_wp_attached_file', true ) : (string) ( $names[ $key ] ?? '' );
				// Without what WordPress adds to the name of large, turned and edited photos.
				$names[ $key ] = remove_accents( (string) preg_replace( '~(-scaled|-rotated|-e\d{13})+$~', '', pathinfo( $name, PATHINFO_FILENAME ) ) );
			}
			usort( $keys, static fn( $a, $b ) => strnatcasecmp( $names[ $a ], $names[ $b ] ) );
		}
		return $keys;
	}

	/** Only the photos in the chosen category. */
	private static function filtered( array $keys, array $tagged, array $tags, array $opts ): array {
		if ( ! $tags ) {
			return $keys;
		}
		$in = (array) apply_filters( 'taselo_gallery_filtered', array_keys( array_filter( $tagged, static fn( $of ) => in_array( $tags[0], (array) $of, true ) ) ), $tagged, $tags, $opts );
		return array_values( array_intersect( $keys, array_map( 'strval', $in ) ) );
	}

	/** Everything needed to show these photos and videos. */
	public function load( array $data, array $keys, array $opts ): array {
		$wanted = array_flip( $keys );
		$data   = Items::in_order( Items::only( $data, static fn( string $key ): bool => isset( $wanted[ $key ] ) ), $keys );
		return Schema::seen( $this->tiles( $this->export( $data ), $opts ), $opts );
	}

	/**
	 * One part of a large gallery, for the address taselo/v1/gallery/page.
	 *
	 * @return array{html: string, total: int, next: int, label: string}
	 */
	public function part( string $id, array $attributes, int $from, array $tags, int $seed ): array {
		$data   = (array) apply_filters( 'taselo_gallery_view_data', $this->store()->data( $id ), $id );
		if ( ! Lock::open( $id, $data ) ) {
			return array( 'html' => '', 'total' => 0, 'next' => 0, 'label' => '' );
		}
		return $this->part_of( $data, Framework\Options::resolve( $this->options(), $attributes, $this->base( $data, $attributes ) ), $from, $tags, $seed );
	}

	/**
	 * One part of these photos: the published ones, or the draft in the panel.
	 *
	 * @return array{html: string, total: int, next: int, label: string}
	 */
	public function part_of( array $data, array $opts, int $from, array $tags, int $seed ): array {
		$opts = self::styled( $opts );
		if ( $opts['cover_only'] ) {
			[ $data, $opts ] = self::all_in_lightbox( $data, $opts );
		}
		$data   = self::held( $data, $opts );
		$keys   = self::filtered( $this->keys( $data, (string) $opts['order'], $seed ), (array) ( $data['tagged'] ?? array() ), $tags, $opts );
		$keys   = array_values( (array) apply_filters( 'taselo_gallery_keys', $keys, $data, $opts ) );
		$per    = (int) $opts['limit'] ?: self::PART;
		$placed = self::is_placed( $opts );
		$total  = self::many( $keys );
		$tiles  = $this->load( $data, self::cut( $keys, $from, $per ), $opts );
		$next   = min( $total, $from + $per );
		return array(
			'html'  => $tiles ? $this->tile_list( $tiles, $from ? self::after( $opts ) : $opts, $placed, $from, $total ) : '',
			'total' => $total,
			'next'  => $next,
			'label' => $this->more_label( $opts, $total - $next ),
		);
	}

	/** Whole photos in tiles of one shape. */
	public static function whole( array $opts ): bool {
		return 'contain' === $opts['fit'] && 'original' !== $opts['ratio'] && self::is( $opts['layout'], 'shape' );
	}

	/**
	 * Behind one cover every photo and video is in the lightbox, also those that are links on the page.
	 * Texts are not.
	 *
	 * @return array<int, array<string, mixed>> The data and the options.
	 */
	private static function all_in_lightbox( array $data, array $opts ): array {
		return array(
			Items::only( array_replace( $data, array( 'links' => array() ) ), static fn( string $key ): bool => ! self::is_text( $key ) ),
			array_replace( $opts, array( 'limit' => 0, 'lightbox' => true ) ),
		);
	}

	/**
	 * One tile for the whole gallery. The first photos are in the page, for the lightbox only; the
	 * others come from the same address as the parts of a large gallery. Without JavaScript the
	 * tile leads to this page with all the photos.
	 */
	private function cover_html( array $data, array $opts ): string {
		[ $data, $opts ] = self::all_in_lightbox( $data, $opts );
		$collection = (string) ( $opts['_collection'] ?? '' );
		$seed  = 'random' === $opts['order'] ? wp_rand( 1, 99999 ) : 0;
		$keys  = array_values( (array) apply_filters( 'taselo_gallery_keys', $this->keys( $data, (string) $opts['order'], $seed ), $data, $opts ) );
		$tiles = $this->load( $data, array_slice( $keys, 0, self::PART ), $opts );
		if ( ! $tiles ) {
			return '';
		}
		$total = count( $keys );
		self::files( $data, $opts );

		// The tile: a grid of one, in the shape the gallery has.
		$shown = array_replace( $opts, array( 'layout' => 'grid', 'captions' => 'none' ) );
		if ( 'original' === $opts['ratio'] || ! self::is( $opts['layout'], 'shape' ) ) {
			$shown = array_replace( $shown, array( 'ratio' => '3/2', 'fit' => 'cover' ) );
		}
		$own = absint( $data['cover'] ?? 0 );
		$own = $own && wp_attachment_is_image( $own ) ? $own : 0;
		$key = $own ? 'i' . $own : $keys[0];
		$one = array( 'ratio' => $tiles[0]['ratio'] );
		if ( $own ) {
			$size         = wp_get_attachment_image_src( $own, 'full' );
			$one['ratio'] = $size ? max( 1, (int) $size[1] ) / max( 1, (int) $size[2] ) : 1.5;
		}
		$layout = Layout::build( self::recipe( 'grid' ), array( $one['ratio'] ), $shown );
		$sizes  = Layout::img_sizes( $layout, 0, $one['ratio'], self::whole( $shown ) );
		$photo  = $own ?: ( isset( $tiles[0]['image'] ) ? $tiles[0]['image']['id'] : 0 );
		$alt    = '';
		if ( $photo ) {
			$focus = self::focus( $photo );
			$alt   = trim( (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) );
			if ( ! $own ) {
				$focus = $tiles[0]['image']['focus'];
				$alt   = trim( (string) $tiles[0]['image']['alt'] );
			}
			$attr = array( 'loading' => 'eager', 'decoding' => 'async', 'sizes' => $sizes, 'class' => 'tsl-gal__img', 'alt' => $alt );
			if ( array( 50, 50 ) !== $focus && ! self::whole( $shown ) ) {
				$attr['style'] = sprintf( 'object-position:%d%% %d%%', $focus[0], $focus[1] );
			}
			$img = wp_get_attachment_image( $photo, 'large', false, $attr );
		} else {
			$img = self::poster( $tiles[0]['video'], $sizes );
		}
		$count = Items::photos( $data )
			/* translators: %d: number of photos */
			? sprintf( _n( '%d photo', '%d photos', $total, 'taselo-gallery' ), $total )
			/* translators: %d: number of videos */
			: sprintf( _n( '%d video', '%d videos', $total, 'taselo-gallery' ), $total );
		$first = isset( $tiles[0]['image'] ) ? $tiles[0]['image']['full'] : $tiles[0]['video']['url'];
		$tile  = sprintf(
			'<ul class="tsl-gal__list" data-type="grid" style="%1$s"><li class="tsl-gal__item"%2$s%9$s style="%3$s"><figure class="tsl-gal__fig"><a class="tsl-gal__link tsl-gal__one" href="%4$s" aria-label="%5$s"%6$s>%7$s<span class="tsl-gal__count" aria-hidden="true"><svg viewBox="0 0 24 24" width="17" height="17"><path d="M8 8h12v12H8zM16 8V4H4v12h4"/></svg>%8$s</span></a></figure></li></ul>',
			esc_attr( Layout::list_css( $layout ) ),
			in_array( $key, $keys, true ) ? ' data-key="' . esc_attr( $key ) . '"' : '',
			esc_attr( sprintf( '--r:%s;', rtrim( rtrim( number_format( $one['ratio'], 4, '.', '' ), '0' ), '.' ) ) . Layout::tile_css( $layout, 0 ) ),
			'' !== $collection ? esc_url( add_query_arg( 'tslg-' . $collection, 1 ) ) : esc_url( $first ),
			/* translators: %s: how many photos, after the description of the cover when there is one */
			esc_attr( sprintf( __( 'Open the gallery: %s', 'taselo-gallery' ), ( '' !== $alt ? $alt . ', ' : '' ) . $count ) ),
			' data-elementor-open-lightbox="no"',
			$img,
			esc_html( $count ),
			self::tone( $photo ? (string) ( $data['tones'][ 'i' . $photo ] ?? '' ) : '' )
		);
		$attr  = ' data-all="' . esc_attr(
			(string) wp_json_encode(
				array(
					'url'        => self::part_url( $collection ),
					'collection' => $collection,
					'attributes' => (object) array_intersect_key( (array) ( $opts['_attributes'] ?? array() ), array_flip( array_column( $this->options(), 'key' ) ) ),
					'next'       => count( $tiles ),
					'total'      => $total,
					'seed'       => $seed,
				)
			)
		) . '"';
		$opts['_tags'] = false;
		$shown         = array_replace( $shown, self::extras( $data ) );
		return $this->shell( $shown, true, $tile . '<template class="tsl-gal__all">' . $this->tile_list( $tiles, $opts, false, 0, $total ) . '</template>', 'tsl-gal--one', '', $attr );
	}

	/** The scripts and styles of what is in a gallery, also for what comes later. */
	private static function files( array $data, array $opts ): void {
		if ( Items::files( $data ) && $opts['video_bar'] ) {
			wp_enqueue_style( 'taselo-gallery-player' );
			wp_enqueue_script( 'taselo-gallery-player' );
		}
		Layouts::load( (string) $opts['layout'] );
		do_action( 'taselo_gallery_shown', $data, $opts );
	}

	/** What the sheet around the photos must know, besides the options. */
	public static function extras( array $data ): array {
		return array(
			'_tones' => array_unique( array_values( (array) ( $data['tones'] ?? array() ) ) ),
			'_texts' => (bool) Items::texts( $data ),
			'_css'   => (string) ( $data['own_css'] ?? '' ),
		);
	}

	/** The filter of one photo, as an attribute of its tile. */
	public static function tone( string $tone ): string {
		return '' !== $tone ? ' data-fx="' . esc_attr( $tone ) . '"' : '';
	}

	/** Whether a photo or a video of these has words to show as its caption. */
	private static function has_words( array $tiles ): bool {
		foreach ( $tiles as $tile ) {
			$words = $tile['image']['caption'] ?? $tile['video']['caption'] ?? '';
			if ( '' !== trim( (string) $words ) ) {
				return true;
			}
		}
		return false;
	}

	/** Layouts whose tiles are put in place by Layout. The others flow. */
	public static function is_placed( array $opts ): bool {
		return self::is( $opts['layout'], 'placed' ) && 'below' !== $opts['captions'];
	}

	/** The parts after the first do not begin with a large photo again. */
	public static function after( array $opts ): array {
		return self::is( $opts['layout'], 'lead' ) ? array_replace( $opts, array( 'layout' => 'justified' ) ) : $opts;
	}

	/** The photos of the galleries of an album, one gallery after the other (for a search among them). */
	private function together( array $data ): array {
		$names = $this->store()->collections();
		$out   = array( 'items' => array(), 'own_css' => (string) ( $data['own_css'] ?? '' ), '_lang' => (string) ( $data['_lang'] ?? '' ) );
		$taken = array();
		foreach ( (array) ( $data['albums'] ?? array() ) as $id ) {
			$one = isset( $names[ $id ] ) ? $this->store()->data( (string) $id ) : array();
			if ( ! $one || 'album' === ( $one['kind'] ?? '' ) || ! Lock::open( (string) $id, $one ) ) {
				continue; // a gallery behind its password is not searched either
			}
			/** A gallery inside another one, in the language of the page. */
			$one = (array) apply_filters( 'taselo_gallery_in_language', $one, (string) $id );
			$seen = array_flip( $this->shown_keys( $one ) ); // what is hidden in its gallery is hidden in the folder too
			foreach ( Items::of( $one ) as $item ) {
				if ( 'text' !== $item['kind'] && isset( $seen[ Items::key( $item ) ] ) && ! isset( $taken[ Items::key( $item ) ] ) ) {
					$taken[ Items::key( $item ) ] = true;
					$out['items'][]               = $item;
				}
			}
			$out['tones'] = ( $out['tones'] ?? array() ) + (array) ( $one['tones'] ?? array() );
			$out['links'] = ( $out['links'] ?? array() ) + (array) ( $one['links'] ?? array() );
		}
		return $out;
	}

	/**
	 * The gallery, or the form for its password in its place.
	 *
	 * @param array<string, mixed> $data As saved, not exported.
	 */
	public function render_html( array $data, array $opts = array() ): string {
		$id = (string) ( $opts['_collection'] ?? '' );
		if ( ! empty( $opts['_panel'] ) || ! Lock::has( $data ) ) {
			return $this->drawn( $data, $opts );
		}
		if ( ! Lock::open( $id, $data ) ) {
			return Lock::form( $id, $opts );
		}
		// Where the page comes back to once the password is written; and a word for who sees it without one.
		return ( empty( $opts['_anchor'] ) ? '<span id="tslg-' . esc_attr( $id ) . '"></span>' : '' ) . ( current_user_can( $this->capability() ) ? Lock::note() : '' ) . $this->drawn( $data, $opts );
	}

	/** @param array<string, mixed> $data As saved, not exported. */
	private function drawn( array $data, array $opts ): string {
		$opts         = self::styled( $opts );
		$this->widest = '';
		if ( 'album' === ( $data['kind'] ?? '' ) ) {
			$html = apply_filters( 'taselo_gallery_album', null, $data, $opts, $this );
			if ( is_string( $html ) ) {
				return $html;
			}
			/**
			 * An album shows a cover for each gallery; an add-on may want all their photos together instead
			 * (a search among them).
			 */
			if ( ! apply_filters( 'taselo_gallery_together', false, $data, $opts ) ) {
				return Album::html( $this, (array) ( $data['albums'] ?? array() ), array_replace( $opts, array( '_css' => (string) ( $data['own_css'] ?? '' ) ) ), (array) ( $data['entries'] ?? array() ) );
			}
			$data = $this->together( $data );
			$opts = array_replace( $opts, array( 'cover_only' => false, 'limit' => 0, '_all' => true ) );
		}
		$data = self::held( $data, $opts );
		if ( ! Items::of( $data ) ) {
			return empty( $opts['_panel'] ) && current_user_can( 'edit_posts' ) ? '<p class="tsl-empty">' . esc_html__( 'This gallery has no images yet. Add them in Taselo → Gallery.', 'taselo-gallery' ) . '</p>' : '';
		}

		$opts['_zip'] = Zip::button( $data, $opts );
		if ( $opts['cover_only'] && ! isset( $_GET[ 'tslg-' . ( $opts['_collection'] ?? '' ) ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- one cover or all the photos.
			return $this->cover_html( $data, $opts );
		}
		$opts       = array_replace( $opts, self::extras( $data ) );
		$opts       = (array) apply_filters( 'taselo_gallery_view_opts', $opts, $data ); // an add-on's layout may lay its photos out by options of its own
		$layout     = $opts['layout'];
		$collection = (string) ( $opts['_collection'] ?? '' );
		$seed       = 'random' === $opts['order'] ? wp_rand( 1, 99999 ) : 0;
		/** Which of them are shown, for an add-on that looks for some. */
		$keys       = array_values( (array) apply_filters( 'taselo_gallery_keys', $this->keys( $data, (string) $opts['order'], $seed ), $data, $opts ) );
		$total      = self::many( $keys );
		$per        = (int) $opts['limit'] ?: self::PART;
		// Captions below the photos change the tiles' height, so those galleries flow freely.
		$sideways = self::is( $layout, 'sideways' );
		$placed   = self::is_placed( $opts );
		/** How the rest of a large gallery is reached: a button, page numbers, or what an add-on draws. */
		$mode     = (string) apply_filters( 'taselo_gallery_paging', (string) $opts['paging'], $opts );
		$paged    = ! $sideways && empty( $opts['_all'] ) && $total > $per && ( $total > self::MANY || ( (int) $opts['limit'] && 'button' !== $mode ) );
		self::files( $data, $opts );
		$bar    = $opts['filters'] ? $this->filter_bar( (array) ( $data['categories'] ?? array() ), (array) ( $data['tagged'] ?? array() ), $keys, $opts ) : '';
		$opts['_tags'] = '' !== $bar && ! $paged;
		/** What is above the photos. */
		$bar = (string) apply_filters( 'taselo_gallery_bar', $bar, $data, $opts );
		if ( $opts['_tags'] && $placed ) {
			wp_enqueue_script( 'taselo-gallery-layout' );
		}
		if ( ! $keys ) {
			return $this->shell( array_replace( $opts, array( 'layout' => 'grid', 'autoplay' => false ) ), true, '', '', $bar );
		}

		$attr = '';
		if ( $paged ) {
			$param = 'tslg-' . $collection;
			$page  = isset( $_GET[ $param ] ) ? max( 1, absint( $_GET[ $param ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which part to show.
			$page  = min( $page, (int) ceil( $total / $per ) );
			$from  = ( $page - 1 ) * $per;
			$body  = $this->tile_list( $this->load( $data, self::cut( $keys, $from, $per ), $opts ), $from ? self::after( $opts ) : $opts, $placed, $from, $total )
				. $this->pages( $opts, $total, $per, $page, $param, $mode );
			$attr  = ' data-paged="' . esc_attr(
				(string) wp_json_encode(
					array(
						'url'        => self::part_url( $collection ),
						'collection' => $collection,
						// All the photos of a gallery that shows one cover elsewhere: its parts are the usual ones.
						'attributes' => (object) array_replace( array_intersect_key( (array) ( $opts['_attributes'] ?? array() ), array_flip( array_column( $this->options(), 'key' ) ) ), $opts['cover_only'] || ! empty( $data['cover_only'] ) ? array( 'cover_only' => false ) : array() ),
						'mode'       => $mode,
						'per'        => $per,
						'next'       => min( $total, $from + $per ),
						'total'      => $total,
						'seed'       => $seed,
					)
				)
			) . '"';
		} else {
			$tiles = $this->load( $data, $keys, $opts );
			$total = self::many( $tiles );
			// Captions below, but not one word to put there: the gallery is as without captions, and its photos keep their sizes.
			if ( 'below' === $opts['captions'] && ! self::has_words( $tiles ) ) {
				$opts['captions'] = 'none';
				$placed           = self::is_placed( $opts );
				if ( $opts['_tags'] && $placed ) {
					wp_enqueue_script( 'taselo-gallery-layout' );
				}
			}
			$split = (int) $opts['limit'] && $total > $per && ! $sideways ? $per : $total;
			$body  = $this->tile_list( self::cut( $tiles, 0, $split ), $opts, $placed, 0, $total );
			// Real <details>, one inside the other: each click shows one more group, without JavaScript too.
			$rest = '';
			for ( $from = $split + $per * (int) floor( ( $total - $split - 1 ) / $per ); $split < $total && $from >= $split; $from -= $per ) {
				$rest = '<details class="tsl-gal__rest"><summary class="tsl-gal__more-btn">' . esc_html( $this->more_label( $opts, $total - $from ) ) . '</summary>'
					. $this->tile_list( self::cut( $tiles, $from, $per ), self::after( $opts ), $placed, $from, $total ) . $rest . '</details>';
			}
			$body .= $rest;
		}

		$nav  = '';
		$foot = '';
		if ( $sideways ) {
			$alone = ! self::is( $layout, 'arrows' );
			$moves = $alone || $opts['autoplay'];
			$dots  = self::is( $layout, 'dots' ) && $opts['strip_dots'] && count( $tiles ) > 1;
			$pause = $moves
				? '<button type="button" class="tsl-gal__pause" data-pause data-play="' . esc_attr__( 'Play', 'taselo-gallery' ) . '" aria-label="' . esc_attr__( 'Pause', 'taselo-gallery' ) . '" hidden><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path class="is-pause" d="M7.5 5h2a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1h-2a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm7 0h2a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1h-2a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/><path class="is-play" d="M8 5.8v12.4a1 1 0 0 0 1.5.85l10-6.2a1 1 0 0 0 0-1.7l-10-6.2A1 1 0 0 0 8 5.8z"/></svg></button>'
				: '';
			/* translators: %d: the place of the photo among the others */
			$steps = $dots ? '<div class="tsl-gal__steps" role="group" aria-label="' . esc_attr__( 'Choose a photo', 'taselo-gallery' ) . '" data-photo="' . esc_attr__( 'Photo %d', 'taselo-gallery' ) . '"></div>' : ''; // the script fills it
			$foot  = $moves || $dots ? '<div class="tsl-gal__foot' . ( $dots ? ' has-steps' : '' ) . '">' . $steps . $pause . '</div>' : '';
			$nav   = $alone ? '' : '<div class="tsl-gal__nav"><button type="button" class="tsl-gal__arrow" data-dir="-1" aria-label="' . esc_attr__( 'Previous images', 'taselo-gallery' ) . '">' . self::chevron( 'M15 5l-7 7 7 7' ) . '</button><button type="button" class="tsl-gal__arrow" data-dir="1" aria-label="' . esc_attr__( 'Next images', 'taselo-gallery' ) . '">' . self::chevron( 'M9 5l7 7-7 7' ) . '</button></div>';
			$body .= (string) apply_filters( 'taselo_gallery_under', '', $tiles, $opts );
		}
		return $this->shell( $opts, $placed, $nav . $body, '', $bar, $attr, $foot );
	}

	private static function chevron( string $path ): string {
		return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="' . $path . '"/></svg>';
	}

	/** In the user's own text, {n} stands for the number of photos left. */
	public function more_label( array $opts, int $left ): string {
		return '' !== $opts['more_label']
			? str_replace( '{n}', (string) $left, $opts['more_label'] )
			/* translators: %d: number of photos not shown yet. */
			: sprintf( _n( 'Show more (%d)', 'Show more (%d)', $left, 'taselo-gallery' ), $left );
	}

	/** Real links to the other parts: without JavaScript they open a page of their own. */
	private function pages( array $opts, int $total, int $per, int $page, string $param, string $mode ): string {
		$last = (int) ceil( $total / $per );
		$url  = static fn( int $n ) => esc_url( $n > 1 || $opts['cover_only'] ? add_query_arg( $param, $n ) : remove_query_arg( $param ) );
		$own  = apply_filters( 'taselo_gallery_pages', null, $opts, $page, $last, $url );
		if ( is_string( $own ) ) {
			return $own;
		}
		if ( 'numbers' === $mode && ! self::is( (string) $opts['layout'], 'drawn' ) ) { // the endless ones of an add-on have no pages
			return self::numbers( $page, $last, $url );
		}
		return $page < $last
				? '<p class="tsl-gal__pages"><a class="tsl-gal__more-btn" data-next href="' . $url( $page + 1 ) . '">' . esc_html( $this->more_label( $opts, $total - $page * $per ) ) . '</a></p>'
				: '';
	}

	/** Page numbers: the first, the last, and those around this one. */
	private static function numbers( int $page, int $last, callable $url ): string {
		$out  = '';
		$prev = 0;
		foreach ( array_unique( array_filter( array( 1, $page - 1, $page, $page + 1, $last ), static fn( $n ) => $n >= 1 && $n <= $last ) ) as $n ) {
			$out .= $prev && $n > $prev + 1 ? '<span aria-hidden="true">…</span>' : '';
			$out .= sprintf(
				'<a class="tsl-gal__page" href="%1$s" data-page="%2$d"%3$s><span class="screen-reader-text">%4$s </span>%2$d</a>',
				$url( $n ),
				$n,
				$n === $page ? ' aria-current="page"' : '',
				esc_html__( 'Page', 'taselo-gallery' )
			);
			$prev = $n;
		}
		return '<nav class="tsl-gal__pages" aria-label="' . esc_attr__( 'Pages of the gallery', 'taselo-gallery' ) . '">' . $out . '</nav>';
	}

	/**
	 * Four sides in pixels for each screen, from "24 24 24 24 / 16 16 16 16 / 8 8 8 8"
	 * (computer / tablet / phone; a screen left empty is as the one before it).
	 *
	 * @return array<int, string> CSS lengths, by screen; only the screens that have their own.
	 */
	public static function sides( string $value ): array {
		$out = array();
		foreach ( array_slice( explode( '/', $value ), 0, 3 ) as $i => $part ) {
			$n = array_map( 'intval', preg_split( '/[\s,]+/', trim( $part ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() );
			if ( ! $n ) {
				continue;
			}
			$n         = array_pad( array_slice( $n, 0, 4 ), 4, end( $n ) );
			$out[ $i ] = implode( ' ', array_map( static fn( int $px ): string => max( -200, min( 400, $px ) ) . 'px', $n ) );
		}
		return $out;
	}

	/** Whether a colour (#rgb or #rrggbb) is light: dark words go on it. */
	public static function light( string $hex ): bool {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return true;
		}
		$lin = static function ( int $c ): float {
			$c /= 255;
			return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		};
		$l = 0.2126 * $lin( (int) hexdec( substr( $hex, 0, 2 ) ) ) + 0.7152 * $lin( (int) hexdec( substr( $hex, 2, 2 ) ) ) + 0.0722 * $lin( (int) hexdec( substr( $hex, 4, 2 ) ) );
		return $l > 0.179; // where black and white have the same contrast
	}

	/** The sheet around the photos: colours, title, text. */
	public function shell( array $opts, bool $placed, string $inner, string $class = '', string $bar = '', string $attr = '', string $foot = '' ): string {
		$opts['hover'] = self::hover_of( $opts );
		// A photo colour the layout cannot draw (One colour in a room drawn in 3D): the photos as they are.
		if ( in_array( (string) ( $opts['photo_filter'] ?? 'none' ), self::off()['photo_filter'][ (string) ( $opts['layout'] ?? '' ) ] ?? array(), true ) ) {
			$opts['photo_filter'] = 'none';
		}
		// Text on Automatic over a background of one's own: light on a dark one, dark on a light one,
		// so the words, the numbers and the pause button are seen (not the theme's colour on it).
		if ( '' === (string) $opts['ink'] && '' !== (string) $opts['bg'] ) {
			$opts['ink'] = self::light( (string) $opts['bg'] ) ? '#1a1a1a' : '#ffffff';
		}
		$framed = ! in_array( (string) ( $opts['layout'] ?? '' ), self::which( 'no_frame' ), true ); // rounded corners and a border are offered
		$vars = array(
			'--tsl-cols'     => (int) $opts['columns'],
			'--tsl-cols-t'   => (int) $opts['columns_tablet'],
			'--tsl-cols-m'   => (int) $opts['columns_mobile'],
			'--tsl-gap'      => (int) $opts['gap'] . 'px',
			'--tsl-gap-m'    => (int) Layout::gap_of( $opts, 's' ) . 'px', // the phone's, or the tablet's, or the computer's
			'--tsl-radius'   => ( $framed ? (int) $opts['radius'] : 8 ) . 'px', // a layout without these options keeps the usual ones, never those chosen for another layout
			'--tsl-ratio'    => 'original' === $opts['ratio'] ? 'auto' : (string) $opts['ratio'],
			'--tsl-row'      => (int) $opts['row_height'] . 'px',
			'--tsl-border'   => $framed && $opts['border'] ? (int) $opts['border'] . 'px' : '',
			'--tsl-border-c' => $framed && $opts['border'] ? (string) $opts['border_color'] : '',
			'--tsl-sheet'    => (string) $opts['bg'],
			'--tsl-ink'      => (string) $opts['ink'],
		);
		// How long a photo takes to appear: a tenth of a second at a time, within the range of the option.
		if ( 'none' !== self::enter_of( $opts ) ) {
			$vars['--enter-time'] = round( max( 0.3, min( 1.5, (float) ( $opts['enter_time'] ?? 0.6 ) ) ), 1 ) . 's';
		}
		// The buttons on the gallery (arrows, pause, lightbox): only what was changed is set; the rest as each layout draws it.
		if ( '' !== (string) ( $opts['btn_ink'] ?? '' ) ) {
			$vars['--tsl-btn-ink'] = (string) $opts['btn_ink'];
		}
		$clear = (int) ( $opts['btn_clear'] ?? 5 );
		if ( '' !== (string) ( $opts['btn_bg'] ?? '' ) || 5 !== $clear ) {
			$hex = ltrim( '' !== (string) $opts['btn_bg'] ? (string) $opts['btn_bg'] : '#ffffff', '#' );
			$hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
			if ( preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
				$vars['--tsl-btn-bg'] = sprintf( 'rgb(%d %d %d / %s)', hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), round( 1 - max( 0, min( 100, $clear ) ) / 100, 2 ) );
			}
		}
		if ( in_array( $opts['btn_size'] ?? 'm', array( 's', 'l' ), true ) ) {
			$vars['--tsl-btn'] = 's' === $opts['btn_size'] ? '34px' : '56px';
		}
		if ( 'square' === ( $opts['btn_shape'] ?? 'round' ) ) {
			$vars['--tsl-btn-r'] = '10px';
		}
		// Space around the photos of one's own: computer, then tablet and phone when they differ.
		$inset = self::is( (string) $opts['layout'], 'no_inset' ) ? 'none' : (string) $opts['inset']; // a layout with a space of its own
		if ( 'own' === $inset ) {
			foreach ( self::sides( (string) $opts['inset_sides'] ) as $i => $sides ) {
				$vars[ '--tsl-pad' . array( '', '-t', '-m' )[ $i ] ] = $sides;
			}
		}
		// A space of its own on a tablet.
		if ( isset( $opts['gap_tablet'] ) ) {
			$vars['--tsl-gap-t'] = (int) $opts['gap_tablet'] . 'px';
		}
		// The largest the gallery may be on the page, and where it stays when the page is wider.
		// Whole width: all of it, always, whatever Height says. Custom: no wider than the width chosen.
		$fit    = in_array( $opts['width_fit'] ?? 'auto', array( 'full', 'own' ), true ) ? $opts['width_fit'] : 'auto';
		$widest = 'full' === $fit ? 0 : max( 0, min( 2400, (int) ( $opts['max_width'] ?? 0 ) ) );
		if ( $widest ) {
			$vars['--tsl-max'] = $widest . 'px';
		}
		// One or two photos never grow taller than the screen: the gallery is narrower, in the middle.
		if ( $placed && '' !== $this->widest && 'full' !== $fit ) {
			$vars['--tsl-widest'] = $this->widest;
		}

		$classes = array(
			'tsl-gal',
			'tsl-gal--' . $opts['layout'],
			self::is( (string) $opts['layout'], 'hand' ) ? 'tsl-gal--hand' : '', // the hand moves it: a pile thrown away, a space travelled, pages turned
			'none' !== $opts['photo_filter'] ? 'tsl-gal--fx tsl-gal--fx-' . $opts['photo_filter'] : '',
			in_array( $opts['pause_place'] ?? 'mid', array( 'start', 'end', 'corner' ), true ) ? 'tsl-gal--pause-' . $opts['pause_place'] : '',
			$opts['filter_hover'] && ( 'none' !== $opts['photo_filter'] || ! empty( $opts['_tones'] ) ) ? 'tsl-gal--fx-hover' : '',
			! empty( $opts['_texts'] ) ? 'tsl-gal--words' : '',
			! empty( $opts['_css'] ) && '' !== (string) ( $opts['_collection'] ?? '' ) ? 'tsl-own-' . sanitize_html_class( (string) $opts['_collection'] ) : '',
			'theme' !== $opts['heading_font'] ? 'tsl-gal--font-' . $opts['heading_font'] : '',
			$placed ? 'tsl-gal--placed' : 'tsl-gal--flow',
			'tsl-gal--hover-' . $opts['hover'],
			'tsl-gal--cap-' . ( self::is( $opts['layout'], 'own_caption' ) ? 'own' : ( 'always' === $opts['captions'] ? 'overlay tsl-gal--cap-always' : $opts['captions'] ) ),
			self::cap_style( $opts ),
			'' !== $opts['bg'] ? 'tsl-gal--sheet' : '',
			'auto' !== $inset ? 'tsl-gal--inset-' . $inset : '',
			'hover' === ( $opts['btn_show'] ?? 'always' ) ? 'tsl-gal--btn-hover' : '',
			'' !== $opts['ink'] ? 'tsl-gal--ink' : '',
			'none' !== $opts['shadow'] && ! self::is( (string) $opts['layout'], 'no_shadow' ) ? 'tsl-gal--shadow-' . $opts['shadow'] : '',
			'none' !== self::enter_of( $opts ) ? 'tsl-gal--enter-' . self::enter_of( $opts ) : '',
			'none' !== self::enter_of( $opts ) && 'scroll' === ( $opts['enter_mode'] ?? 'time' ) ? 'tsl-gal--enter-scroll' : '',
			'm' !== $opts['heading_size'] ? 'tsl-gal--title-' . $opts['heading_size'] : '',
			'center' === $opts['heading_align'] ? 'tsl-gal--title-center' : '',
			'm' !== $opts['caption_size'] ? 'tsl-gal--capsize-' . $opts['caption_size'] : '',
			'center' === $opts['caption_align'] ? 'tsl-gal--capcenter' : '',
			'original' === $opts['ratio'] ? 'tsl-gal--natural' : '',
			isset( $opts['gap_tablet'] ) ? 'tsl-gal--gap-t' : '',
			$widest ? 'tsl-gal--max' . ( in_array( $opts['page_align'] ?? 'center', array( 'start', 'end' ), true ) ? ' tsl-gal--max-' . $opts['page_align'] : '' ) : '',
			! empty( $opts['protect'] ) ? 'tsl-gal--protect' : '',
			self::whole( $opts ) ? 'tsl-gal--whole' : '',
			$class,
		);

		$lightbox = self::lightbox_of( $opts );

		$tag  = in_array( $opts['heading_tag'], array( 'h2', 'h3', 'h4', 'p' ), true ) ? $opts['heading_tag'] : 'h2';
		$head = '' !== $opts['heading'] ? sprintf( '<%1$s class="tsl-gal__heading">%2$s</%1$s>', $tag, esc_html( $opts['heading'] ) ) : '';
		$head .= '' !== $opts['intro'] ? '<p class="tsl-gal__intro">' . esc_html( $opts['intro'] ) . '</p>' : '';

		/** Data: options for the script, as data-… attributes of the sheet. */
		$data = array();
		if ( '' !== $foot ) {
			$data['direction'] = (string) $opts['direction'];
			$data['rest']      = $opts['rest'] ? '1' : '0';
		}
		// What the layout adds itself (layouts/<key>/layout.php: sheet).
		[ 'vars' => $vars, 'classes' => $classes, 'lightbox' => $lightbox, 'head' => $head, 'inner' => $inner, 'data' => $data ] = Layouts::sheet( compact( 'vars', 'classes', 'lightbox', 'head', 'inner', 'data' ), $opts );
		[ 'vars' => $vars, 'classes' => $classes, 'lightbox' => $lightbox, 'head' => $head, 'inner' => $inner, 'data' => $data ] = (array) apply_filters( 'taselo_gallery_sheet', compact( 'vars', 'classes', 'lightbox', 'head', 'inner', 'data' ), $opts );
		foreach ( $data as $name => $value ) {
			$attr .= sprintf( ' data-%s="%s"', sanitize_key( $name ), esc_attr( (string) $value ) );
		}
		$style = '';
		foreach ( $vars as $name => $value ) {
			if ( '' !== $value ) {
				$style .= $name . ':' . $value . ';';
			}
		}

		// One for the gallery and for its photos, also for those that come later.
		// A layout that goes sideways as the Carousel does (an add-on's too) wears its files under its own.
		$sideways = 'carousel' !== $opts['layout'] && in_array( 'tsl-gal--carousel', $classes, true );
		if ( $sideways ) {
			Layouts::load( 'carousel' );
		}
		$defs = ( $sideways ? Layouts::style( 'carousel' ) : '' ) . Layouts::style( (string) $opts['layout'] ) . self::dress( $opts ) . ( $opts['_defs'] ?? '' );
		$made = array();
		foreach ( array_intersect( array_keys( self::svg_filters() ), array_merge( array( $opts['photo_filter'] ), (array) ( $opts['_tones'] ?? array() ) ) ) as $name ) {
			$fid           = wp_unique_id( 'tsl-fx-' );
			$made[ $name ] = $fid;
			$style        .= '--fx-' . $name . ':url(#' . $fid . ');' . ( $name === $opts['photo_filter'] ? '--fx:url(#' . $fid . ');' : '' );
			$defs         .= self::svg_filter( $fid, $name, $opts );
		}
		if ( '' !== $lightbox['filter'] ) {
			$lightbox['filter'] = $made[ $opts['photo_filter'] ] ?? $lightbox['filter'];
		}
		if ( $opts['filter_lightbox'] && ! empty( $opts['_tones'] ) ) {
			$lightbox['tones'] = (object) $made;
		}

		return sprintf(
			'<div class="%1$s" style="%2$s" data-autoplay="%3$d" data-lightbox="%4$s" data-layout="%7$s"%8$s>%5$s<div class="tsl-gal__view">%6$s</div>%9$s</div>',
			esc_attr( implode( ' ', array_filter( $classes ) ) ),
			esc_attr( rtrim( $style, ';' ) ),
			$opts['autoplay'] ? (int) $opts['autoplay_seconds'] : 0,
			esc_attr( (string) wp_json_encode( $lightbox ) ),
			$defs . $head . $bar,
			$inner,
			esc_attr( (string) wp_json_encode( array_intersect_key( $opts, array_flip( array( 'columns', 'columns_tablet', 'columns_mobile', 'gap', 'gap_tablet', 'gap_mobile', 'row_height', 'row_height_tablet', 'row_height_mobile', 'ratio', (string) ( self::recipe( (string) $opts['layout'] )['overlap'] ?? '' ) ) ) ) + (array) apply_filters( 'taselo_gallery_layout_data', array(), $opts ) + array( 'recipe' => self::recipe( (string) $opts['layout'] ) ) ) ), // the recipe: for placing the photos again when visitors filter
			$attr,
			$foot . ( $opts['_zip'] ?? '' ) // the button to download it all (Zip)
		);
	}

	/**
	 * Filters that CSS alone cannot make: a matrix, and what comes after it (a function of the options).
	 *
	 * @return array<string, array{matrix: string, steps?: callable}>
	 */
	public static function svg_filters(): array {
		return (array) apply_filters( 'taselo_gallery_svg_filters', array(
			'warm' => array( 'matrix' => '1.1 .04 0 0 .015  0 1.01 0 0 .005  0 0 .84 0 -.01  0 0 0 1 0' ),
			'cool' => array( 'matrix' => '.88 0 0 0 -.01  0 .99 .03 0 0  .02 .05 1.12 0 .02  0 0 0 1 0' ),
		) );
	}

	/** Works on every browser, and does not touch the files. */
	public static function svg_filter( string $id, string $name, array $opts ): string {
		$one = self::svg_filters()[ $name ];
		return '<svg class="tsl-gal__defs" aria-hidden="true" focusable="false"><filter id="' . esc_attr( $id ) . '" color-interpolation-filters="sRGB"><feColorMatrix type="matrix" values="' . $one['matrix'] . '"/>' . ( isset( $one['steps'] ) ? $one['steps']( $opts ) : '' ) . '</filter></svg>';
	}

	/**
	 * Buttons that show only some categories. Hidden until the script is ready:
	 * without JavaScript every photo is simply there.
	 *
	 * @param string[] $keys Every photo and video of the gallery.
	 */
	private function filter_bar( array $categories, array $tagged, array $keys, array $opts ): string {
		$count = array();
		$keys  = array_filter( $keys, static fn( $key ) => ! self::is_text( $key ) ); // A filter is for photos.
		foreach ( $keys as $key ) {
			foreach ( (array) ( $tagged[ $key ] ?? array() ) as $tag ) {
				$count[ $tag ] = ( $count[ $tag ] ?? 0 ) + 1;
			}
		}
		$used = array_filter( $categories, static fn( $c ) => ! empty( $count[ $c['id'] ] ) );
		if ( ! $used ) {
			return '';
		}
		$all    = array( 'id' => '', 'name' => '' !== $opts['filter_all'] ? $opts['filter_all'] : __( 'All', 'taselo-gallery' ) );
		$number = static fn( array $c ) => '' === $c['id'] ? count( $keys ) : $count[ $c['id'] ];
		$items  = array();
		foreach ( array_merge( array( $all ), $used ) as $c ) {
			$items[] = array( 'id' => (string) $c['id'], 'name' => (string) $c['name'], 'count' => (int) $number( $c ) );
		}
		$html = '';
		foreach ( $items as $c ) {
			$html .= sprintf( '<button type="button" class="tsl-gal__filter" data-filter="%s" aria-pressed="%s">%s</button>', esc_attr( $c['id'] ), '' === $c['id'] ? 'true' : 'false', esc_html( $c['name'] ) );
		}
		[ $look, $html ] = (array) apply_filters( 'taselo_gallery_filter_bar', array( 'pills', $html ), $items, $opts );
		return sprintf(
			'<div class="tsl-gal__filters tsl-gal__filters--%1$s%2$s" role="group" aria-label="%3$s" hidden>%4$s</div><p class="tsl-gal__status" role="status"></p>',
			esc_attr( $look ),
			'center' === $opts['filter_align'] ? ' tsl-gal__filters--center' : '',
			esc_attr__( 'Show only', 'taselo-gallery' ),
			$html
		);
	}

	/**
	 * The items as tiles, in their order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function tiles( array $data, array $opts ): array {
		$tiles  = array();
		$source = (string) ( $opts['caption_source'] ?? 'caption' );
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			$key = (string) $item['key'];
			if ( 'photo' === $item['kind'] ) {
				$image            = array_diff_key( $item, array( 'kind' => 1, 'key' => 1 ) );
				$image['caption'] = (string) ( $image[ $source ] ?? '' );
				$tiles[ $key ]    = array(
					'ratio' => max( 1, $image['width'] ) / max( 1, $image['height'] ),
					'image' => $image,
				);
			} elseif ( 'text' === $item['kind'] ) {
				$text          = array_diff_key( $item, array( 'kind' => 1, 'key' => 1 ) );
				$tiles[ $key ] = array(
					'ratio' => 1.2,
					'text'  => $text,
					'words' => Layout::words( $text['title'], $text['text'], '' !== $text['link'] ? $text['button'] : '' ),
				);
			} else {
				$tiles[ $key ] = array(
					'ratio' => $item['ratio'],
					'video' => array_diff_key( $item, array( 'key' => 1 ) ),
				);
			}
		}
		foreach ( $tiles as $key => $tile ) {
			$tiles[ $key ]['tags'] = (array) ( $data['tagged'][ $key ] ?? array() );
			$tiles[ $key ]['size'] = (string) ( $data['sizes'][ $key ] ?? '' );
			$tiles[ $key ]['hidden'] = in_array( (string) $key, (array) ( $data['hidden'] ?? array() ), true );
		}
		return array_values( $tiles );
	}

	/**
	 * One list of tiles. Each list fills its own space completely.
	 *
	 * @param array<int, array<string, mixed>> $tiles
	 * @param int                              $first Position of the first tile in the whole gallery.
	 */
	public function tile_list( array $tiles, array $opts, bool $placed, int $first, int $total ): string {
		$layout = $placed ? Layout::build( self::recipe( (string) $opts['layout'] ), array_column( $tiles, 'ratio' ), $opts, array_column( $tiles, 'size' ), array_map( static fn( $tile ) => $tile['words'] ?? null, $tiles ) ) : array();
		if ( 0 === $first ) {
			// Only a gallery of a few photos, one row on a computer: a long one has small photos anyway.
			// Height: Automatic, the screen; Custom, the height chosen; No limit, as tall as the photos are.
			$high         = (string) ( $opts['height_fit'] ?? 'auto' );
			// More than four in one row are small on a computer: their many rows on a tablet must not narrow it.
			$seen         = 'own' !== $high && count( $tiles ) > 4 ? array_diff_key( $layout, array( 'm' => 0 ) ) : $layout;
			$this->widest = $placed && 'none' !== $high && count( $tiles ) <= max( 1, (int) $opts['columns'] ) ? Layout::widest( $seen, 'own' === $high ? max( 100, min( 3000, (int) ( $opts['max_height'] ?? 600 ) ) ) . 'px' : '' ) : '';
		}
		$cols   = max( 1, (int) $opts['columns'] );
		$flow   = sprintf( '(max-width: 600px) %dvw, (max-width: 1024px) %dvw, %dvw', (int) ( 100 / max( 1, $opts['columns_mobile'] ) ), (int) ( 100 / max( 1, $opts['columns_tablet'] ) ), (int) ( 100 / $cols ) );
		$flow   = Layouts::sizes( $flow, $opts ); // a layout's own (layouts/<key>/layout.php: sizes)
		/** How wide the photos are on the screen, for a layout of an add-on. */
		$flow = (string) apply_filters( 'taselo_gallery_sizes', $flow, $opts );
		$html   = '';
		$at     = $first; // Texts have no number.

		foreach ( $tiles as $i => $tile ) {
			$style = sprintf( '--r:%s', rtrim( rtrim( number_format( $tile['ratio'], 4, '.', '' ), '0' ), '.' ) );
			if ( $placed ) {
				$style .= ';' . Layout::tile_css( $layout, $i );
			}
			$sizes = $placed ? Layout::img_sizes( $layout, $i, $tile['ratio'], self::whole( $opts ) ) : $flow;
			$own   = isset( $tile['cover'] ) ? Album::cover_tile( $tile, $opts, $style, $sizes, $first + $i ) : apply_filters( 'taselo_gallery_tile', null, $tile, $opts, $style, $sizes, $first + $i );
			if ( is_string( $own ) ) {
				$html .= $own;
				continue;
			}
			if ( self::is_text( $tile ) ) {
				$long = false;
				if ( ! $placed ) {
					foreach ( Layout::spans( $tile['words'], $opts ) as $screen => $n ) {
						$style .= $n > 1 ? ";--w-$screen:$n" : '';
						$long   = $long || ( 's' === $screen && $n > 1 );
					}
				}
				$item = self::text_tile( $tile['text'], $style, $long );
			} else {
				$item = isset( $tile['video'] )
					? $this->video_tile( $tile['video'], $opts, $style, $sizes )
					: $this->image_tile( $tile['image'], $opts, $style, $sizes, $at, $total );
				++$at;
			}
			if ( ! empty( $opts['_tags'] ) ) {
				$size = ( '' !== ( $tile['size'] ?? '' ) ? ' data-size="' . esc_attr( $tile['size'] ) . '"' : '' ) . ( isset( $tile['words'] ) ? ' data-words="' . esc_attr( implode( ',', $tile['words'] ) ) . '"' : '' );
				$item = preg_replace( '~^<li ~', '<li data-tags="' . esc_attr( implode( ' ', (array) ( $tile['tags'] ?? array() ) ) ) . '"' . $size . ' ', $item, 1 );
			}
			/** One tile, as it is: an add-on may put something before it. */
			$html .= (string) apply_filters( 'taselo_gallery_tile_html', $item, $tile, $opts, $first + $i );
		}

		return sprintf(
			'<ul class="tsl-gal__list"%s%s%s>%s</ul>',
			$placed ? ' style="' . esc_attr( Layout::list_css( $layout ) ) . '"' : '',
			' data-type="' . esc_attr( (string) $opts['layout'] ) . '"',
			self::is( (string) $opts['layout'], 'scroll' ) ? ' tabindex="0" aria-label="' . esc_attr__( 'Gallery, scroll sideways', 'taselo-gallery' ) . '"' : '',
			$html
		);
	}

	/** A text between the photos. Its title is not a heading, so the outline of the page stays the same. */
	private static function text_tile( array $text, string $style, bool $long ): string {
		$text += array( 'valign' => 'middle', 'size' => 'm', 'font' => 'text', 'btn' => 'outline', 'btn_bg' => '', 'image' => 0, 'veil' => 40 );
		$image = $text['image'] ? wp_get_attachment_image( $text['image'], 'large', false, array( 'class' => 'tsl-gal__note-bg', 'alt' => '', 'decoding' => 'async' ) ) : '';
		$ink   = $text['ink'];
		if ( '' === $ink && '' !== $image ) {
			$ink = '#ffffff'; // on a photo under a veil
		} elseif ( '' === $ink && '' !== $text['bg'] ) {
			$ink = self::is_dark( $text['bg'] ) ? '#ffffff' : '#111111';
		}
		$style .= ( '' !== $text['bg'] ? ';--note-bg:' . $text['bg'] : '' ) . ( '' !== $ink ? ';--note-ink:' . $ink : '' ) . ( '' !== $image ? ';--note-veil:' . ( $text['veil'] / 100 ) : '' );
		$class  = 'button' === self::link_on( $text ) && 'solid' === $text['btn'] ? ' class="tsl-gal__note-btn is-solid"' : ' class="tsl-gal__note-btn"';
		if ( 'solid' === $text['btn'] ) {
			$fill   = '' !== $text['btn_bg'] ? $text['btn_bg'] : ( '' !== $ink ? $ink : '#111111' );
			$style .= ';--note-btn:' . $fill . ';--note-btn-ink:' . ( self::is_dark( $fill ) ? '#ffffff' : '#111111' );
		}
		$is = array_filter(
			array(
				'center' === $text['align'] ? 'tsl-gal__note--center' : '',
				'end' === $text['align'] ? 'tsl-gal__note--end' : '',
				'middle' !== $text['valign'] ? 'tsl-gal__note--' . $text['valign'] : '',
				'm' !== $text['size'] ? 'tsl-gal__note--' . $text['size'] : '',
				'head' === $text['font'] ? 'tsl-gal__note--head' : '',
				'right' === ( $text['side'] ?? 'left' ) ? 'tsl-gal__note--right' : '',
				'' !== $image ? 'tsl-gal__note--image' : '',
			)
		);
		return sprintf(
			'<li class="tsl-gal__item tsl-gal__item--text%5$s" data-key="t%1$s" style="%2$s"><div class="tsl-gal__fig tsl-gal__note%3$s">%6$s<div class="tsl-gal__note-in">%4$s</div></div></li>',
			esc_attr( $text['id'] ),
			esc_attr( $style ),
			$is ? ' ' . implode( ' ', $is ) : '',
			self::words_html( $text, array( '<p class="tsl-gal__note-title">', '</p>' ), array( '<p class="tsl-gal__note-text">', '</p>' ), array( '<p class="tsl-gal__note-more">', '</p>' ), $class ),
			$long ? ' tsl-gal__item--long' : '',
			$image
		);
	}

	/** Words over a cover, under a veil. They leave room for what plays (tsl-gallery.css). */
	private static function words_layer( array $w ): string {
		if ( empty( $w['title'] ) && empty( $w['text'] ) ) {
			return '';
		}
		$safe = static fn( string $words ): string => str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $words ) );
		$is   = array_filter(
			array(
				'center' === $w['align'] ? 'tsl-gal__note--center' : '',
				'end' === $w['align'] ? 'tsl-gal__note--end' : '',
				'middle' !== $w['valign'] ? 'tsl-gal__note--' . $w['valign'] : '',
				'm' !== $w['size'] ? 'tsl-gal__note--' . $w['size'] : '',
				'head' === $w['font'] ? 'tsl-gal__note--head' : '',
				'right' === ( $w['side'] ?? 'left' ) ? 'tsl-gal__note--right' : '',
			)
		);
		return sprintf(
			'<div class="tsl-gal__note tsl-gal__cover-words %s" style="%s"><div class="tsl-gal__note-in">%s%s</div></div>',
			esc_attr( implode( ' ', $is ) ),
			esc_attr( '--note-veil:' . ( $w['veil'] / 100 ) . ( '' !== $w['ink'] ? ';--note-ink:' . $w['ink'] : '' ) ),
			'' !== $w['title'] ? '<p class="tsl-gal__note-title">' . $safe( $w['title'] ) . '</p>' : '',
			'' !== $w['text'] ? '<p class="tsl-gal__note-text">' . self::marks( str_replace( "\n", '<br>', $safe( $w['text'] ) ) ) . '</p>' : ''
		);
	}

	/** Where the link of a text goes: on its button, its title or its text (or nowhere). */
	private static function link_on( array $text ): string {
		return '' === $text['link'] ? '' : ( '' !== $text['button'] ? 'button' : ( '' !== $text['title'] ? 'title' : 'text' ) );
	}

	/**
	 * A few marks in the words of a text, already escaped: **bold**, *italic* and [words](address).
	 * Inside a text that is itself a link, an address stays words.
	 */
	public static function marks( string $html, bool $links = true ): string {
		$html = preg_replace_callback(
			'~&#91;((?:(?!&#93;).){1,200})&#93;\(([^)\s<]{1,500})\)~', // [ and ] are already &#91; and &#93; (see words_html)
			static function ( array $m ) use ( $links ): string {
				$url = esc_url( html_entity_decode( $m[2], ENT_QUOTES ), array( 'http', 'https', 'mailto', 'tel' ) );
				return $links && '' !== $url ? '<a href="' . $url . '"' . ( preg_match( '~^https?://~', $url ) && ! str_starts_with( $url, home_url() ) ? ' target="_blank" rel="noopener"' : '' ) . '>' . $m[1] . '</a>' : $m[1];
			},
			$html
		);
		$html = preg_replace( '~\*\*(?=\S)(.+?)(?<=\S)\*\*~s', '<strong>$1</strong>', $html );
		return preg_replace( '~(?<![*\w])\*(?=\S)([^*\n]+?)(?<=\S)\*(?![*\w])~', '<em>$1</em>', $html );
	}

	/**
	 * The words of a text. Without a button, the link is on the title, or on the text.
	 *
	 * @param string[] $title What goes around the title; the same for the text and the button.
	 * @param string[] $body
	 * @param string[] $button
	 */
	public static function words_html( array $text, array $title, array $body, array $button, string $class = '' ): string {
		$safe = static fn( string $words ): string => str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $words ) ); // Not a shortcode.
		$link = static fn( string $inner, string $class = '' ): string => '<a' . $class . ' href="' . esc_url( $text['link'] ) . '"' . ( $text['new'] ? ' target="_blank" rel="noopener"' : '' ) . '>' . $inner . '</a>';
		$on   = self::link_on( $text );
		$head = $safe( $text['title'] );
		$main = self::marks( str_replace( "\n", '<br>', $safe( $text['text'] ) ), 'text' !== $on );
		return ( '' !== $head ? $title[0] . ( 'title' === $on ? $link( $head ) : $head ) . $title[1] : '' )
			. ( '' !== $main ? $body[0] . ( 'text' === $on ? $link( $main ) : $main ) . $body[1] : '' )
			. ( 'button' === $on ? $button[0] . $link( $safe( $text['button'] ), $class ) . $button[1] : '' );
	}

	/** Whether white reads better than black on this colour. */
	private static function is_dark( string $hex ): bool {
		$hex = strlen( $hex ) > 4 ? substr( $hex, 1 ) : (string) preg_replace( '/(.)/', '$1$1', substr( $hex, 1 ) );
		$lum = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $part ) {
			$v    = hexdec( substr( $hex, 2 * $i, 2 ) ) / 255;
			$lum += $part * ( $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4 );
		}
		return $lum < 0.185;
	}

	public static function caption( string $caption, string $text, array $opts ): string {
		$own = apply_filters( 'taselo_gallery_caption', null, $caption, $text, $opts );
		if ( is_string( $own ) ) {
			return $own;
		}
		return '' !== $caption && ( 'none' !== $opts['captions'] || self::is( (string) $opts['layout'], 'own_caption' ) ) ? '<figcaption class="tsl-gal__cap"><span class="tsl-gal__words">' . esc_html( $caption ) . '</span></figcaption>' : '';
	}

	private function image_tile( array $image, array $opts, string $style, string $sizes, int $index, int $total ): string {
		$attr = array(
			'loading'  => $index < max( 3, (int) $opts['columns'] ) ? 'eager' : 'lazy',
			'decoding' => 'async',
			'sizes'    => $sizes,
			'class'    => 'tsl-gal__img',
			'alt'      => (string) $image['alt'], // as the gallery has it: in the language of the page, or a draft in the panel
		);
		if ( array( 50, 50 ) !== $image['focus'] && ! self::whole( $opts ) ) {
			$attr['style'] = sprintf( 'object-position:%d%% %d%%', $image['focus'][0], $image['focus'][1] );
		}
		$img   = wp_get_attachment_image( $image['id'], 'large', false, $attr );
		$cap   = self::caption( $image['caption'], $image['text'] ?? '', $opts );
		// A link needs a name: the image's alt text, or "Open image 3 of 12" when it has none.
		$label = '' === trim( $image['alt'] )
			/* translators: 1: image number, 2: number of images */
			? ' aria-label="' . esc_attr( sprintf( __( 'Open image %1$d of %2$d', 'taselo-gallery' ), $index + 1, $total ) ) . '"'
			: '';
		$link = sprintf(
			' href="%s" data-id="%d" data-w="%d" data-h="%d" data-thumb="%s" data-caption="%s"',
			esc_url( $image['full'] ),
			absint( $image['id'] ),
			absint( $image['width'] ),
			absint( $image['height'] ),
			esc_url( $image['thumb'] ),
			esc_attr( $image['caption'] )
		);
		$info = $opts['lightbox_data'] && $opts['lightbox'] ? self::camera( absint( $image['id'] ) ) : '';
		if ( '' !== $info ) {
			$link .= ' data-info="' . esc_attr( $info ) . '"';
		}
		[ $link, $badge ] = (array) apply_filters( 'taselo_gallery_photo_link', array( $link, '' ), $image, $opts );
		$link .= ' data-elementor-open-lightbox="no"'; // One lightbox is enough: ours, not Elementor's, nor that of a theme that reads it too (OceanWP).
		$own = apply_filters( 'taselo_gallery_photo_tile', null, $image, $opts, compact( 'style', 'img', 'attr', 'link', 'cap' ) );
		if ( is_string( $own ) ) {
			return $own;
		}
		if ( ! empty( $image['link'] ) ) {
			$name = trim( $image['alt'] ) ?: trim( $image['caption'] );
			$body = sprintf(
				'<a class="tsl-gal__link tsl-gal__link--out" href="%s"%s%s data-elementor-open-lightbox="no">%s</a>',
				esc_url( $image['link']['url'] ),
				$image['link']['new'] ? ' target="_blank" rel="noopener"' : '',
				'' === trim( $image['alt'] ) ? ' aria-label="' . esc_attr( '' !== $name ? $name : $image['link']['url'] ) . '"' : '',
				$img
			);
		} else {
			$body = $opts['lightbox']
				? '<a class="tsl-gal__link"' . $link . $label . '>' . $img . $badge . '</a>'
				: '<span class="tsl-gal__link">' . $img . '</span>';
		}

		return sprintf( '<li class="tsl-gal__item" data-key="i%d"%s style="%s"><figure class="tsl-gal__fig">%s%s</figure></li>', absint( $image['id'] ), self::tone( $image['tone'] ), esc_attr( $style ), $body, $cap );
	}


	/** How the photo was taken, in one line. The place is never read. */
	public static function camera( int $id ): string {
		$meta  = wp_get_attachment_metadata( $id );
		$taken = is_array( $meta ) && is_array( $meta['image_meta'] ?? null ) ? $meta['image_meta'] : array();
		$words = static fn( $text ): string => is_scalar( $text ) ? mb_substr( sanitize_text_field( (string) $text ), 0, 60 ) : '';
		$parts = array( $words( $taken['camera'] ?? '' ), self::lens( $id ) );
		$number = static fn( string $name ): float => is_numeric( $taken[ $name ] ?? null ) ? (float) $taken[ $name ] : 0.0;
		$short  = static fn( float $n ): string => number_format_i18n( $n, abs( $n - round( $n ) ) < 0.05 ? 0 : 1 );
		if ( $number( 'focal_length' ) > 0 ) {
			$parts[] = $short( $number( 'focal_length' ) ) . ' mm';
		}
		if ( $number( 'aperture' ) > 0 ) {
			$parts[] = 'f/' . $short( $number( 'aperture' ) );
		}
		$time = $number( 'shutter_speed' );
		if ( $time > 0 ) {
			$parts[] = ( $time < 0.3 ? '1/' . number_format_i18n( round( 1 / $time ) ) : $short( $time ) ) . ' s';
		}
		if ( $number( 'iso' ) > 0 ) {
			$parts[] = 'ISO ' . (int) $number( 'iso' );
		}
		return implode( ' · ', array_filter( $parts, static fn( string $part ) => '' !== $part ) );
	}

	/** WordPress does not keep the lens. Read once from the file, then remembered. */
	private static function lens( int $id ): string {
		$known = get_post_meta( $id, '_taselo_lens', true );
		if ( is_string( $known ) && '' !== $known ) {
			return '-' === $known ? '' : $known;
		}
		$path = 'image/jpeg' === get_post_mime_type( $id ) ? wp_get_original_image_path( $id ) : '';
		if ( ! $path || ! is_file( $path ) || ! function_exists( 'exif_read_data' ) ) {
			return '';
		}
		$data = @exif_read_data( $path, 'EXIF' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns about every unusual file.
		$lens = is_array( $data ) ? ( $data['UndefinedTag:0xA434'] ?? $data['LensModel'] ?? '' ) : '';
		$lens = is_string( $lens ) ? trim( mb_substr( sanitize_text_field( wp_check_invalid_utf8( $lens, true ) ), 0, 60 ) ) : '';
		update_post_meta( $id, '_taselo_lens', wp_slash( '' === $lens ? '-' : $lens ) );
		return $lens;
	}

	/** The picture of a video. */
	public static function poster( array $video, string $sizes ): string {
		if ( $video['poster_id'] ) {
			return wp_get_attachment_image( $video['poster_id'], 'large', false, array( 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => $sizes, 'class' => 'tsl-gal__img', 'alt' => '' ) );
		}
		if ( 'audio' === $video['kind'] ) {
			$html = '<span class="tsl-gal__img tsl-gal__img--blank"><svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true"><path d="M9 18V6l10-2v12M9 18a3 3 0 1 1-3-3 3 3 0 0 1 3 3zm10-2a3 3 0 1 1-3-3 3 3 0 0 1 3 3z"/></svg></span>';
		} elseif ( 'file' === $video['provider'] ) {
			// No cover: a file shows its own first picture.
			$html = '<video class="tsl-gal__img" src="' . esc_url( $video['url'] ) . '#t=0.1" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true"></video>';
		} else {
			$html = '<span class="tsl-gal__img tsl-gal__img--blank"><svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true"><path d="M4 6h16v12H4zM10 9.5v5l4.5-2.5z"/></svg></span>';
		}
		return (string) apply_filters( 'taselo_gallery_poster', $html, $video );
	}

	/** A video: cover, badge, and a link that works without JavaScript. */
	private function video_tile( array $video, array $opts, string $style, string $sizes ): string {
		$thumb = self::poster( $video, $sizes );
		$name  = $video['caption'];
		$cap   = self::caption( $name, '', $opts ) . self::words_layer( (array) ( $video['words'] ?? array() ) );
		$audio = 'audio' === $video['kind'];
		/** What it is, for the script and for who reads: more = other attributes of the link. */
		$is = (array) apply_filters(
			'taselo_gallery_video_tile',
			array(
				'type'  => $audio ? 'audio' : 'video',
				'mode'  => 'lightbox',
				'more'  => '',
				'label' => $audio
					/* translators: %s: caption of the audio */
					? ( '' !== $name ? sprintf( __( 'Play audio: %s', 'taselo-gallery' ), $name ) : __( 'Play audio', 'taselo-gallery' ) )
					/* translators: %s: video caption */
					: ( '' !== $name ? sprintf( __( 'Play video: %s', 'taselo-gallery' ), $name ) : __( 'Play video', 'taselo-gallery' ) ),
				'badge' => $audio ? __( 'Audio', 'taselo-gallery' ) : __( 'Video', 'taselo-gallery' ),
				'after' => '', // what an add-on puts in the tile, over the link
			),
			$video,
			$opts
		);
		return sprintf(
			'<li class="tsl-gal__item tsl-gal__item--video" data-key="v%1$s" style="%2$s"><figure class="tsl-gal__fig"><a class="tsl-gal__link" href="%3$s" data-type="%4$s" data-video="%3$s" data-mode="%5$s"%6$s data-caption="%7$s" data-thumb="%8$s" data-poster="%9$s" data-ratio="%10$s" aria-label="%11$s">%12$s<span class="tsl-gal__play" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16"><path d="M7 4v16l13-8z" fill="currentColor"/></svg>%13$s</span></a>%14$s</figure></li>',
			esc_attr( $video['id'] ),
			esc_attr( $style ),
			esc_url( $video['url'] ),
			esc_attr( $is['type'] ),
			esc_attr( $is['mode'] ),
			$is['more'],
			esc_attr( $name ),
			esc_url( $video['thumb'] ),
			esc_url( $video['poster'] ),
			esc_attr( (string) round( $video['ratio'], 4 ) ),
			esc_attr( $is['label'] ),
			$thumb,
			esc_html( $is['badge'] ),
			(string) ( $is['after'] ?? '' ) . $cap
		);
	}
}
