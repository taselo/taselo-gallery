<?php
/**
 * Front-end output shared by every Taselo product:
 *
 * - a block (blocks/<short>/block.json in the product) rendered on the server, with
 *   a sidebar generated from the product's options and the native WordPress tools
 *   (colours, typography, spacing, border) declared in block.json "supports";
 * - a shortcode [taselo_<short> collection="…" any-control="…"];
 * - the <tsl-<short>> web component that adds behaviour in the browser
 *   (assets/js/tsl-<short>.js, built on the shared engine).
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

final class Block {

	public function __construct( private Plugin $plugin ) {}

	private function handle( string $name ): string {
		return $this->plugin->get( 'slug' ) . '-' . $name;
	}

	public function register(): void {
		add_action( 'init', array( $this, 'init' ) );
		$slug = (string) $this->plugin->get( 'slug' );
		add_filter( 'block_categories_all', static fn( array $categories ): array => self::category( $categories, $slug ) );
		add_shortcode( 'taselo_' . $this->plugin->get( 'short' ), array( $this, 'shortcode' ) );
	}

	/**
	 * A group of its own in the block inserter for each Taselo plugin ("Taselo Gallery", "Taselo Icons"…), named after
	 * the plugin's slug. The Taselo groups stay together at the top, in the order of their names.
	 *
	 * @param array<int, array<string, mixed>> $categories
	 * @return array<int, array<string, mixed>>
	 */
	public static function category( array $categories, string $slug = 'taselo' ): array {
		foreach ( $categories as $category ) {
			if ( $slug === ( $category['slug'] ?? '' ) ) {
				return $categories;
			}
		}
		$categories[] = array(
			'slug'  => $slug,
			'title' => ucwords( str_replace( '-', ' ', $slug ) ), // a brand name: the same in every language
			'icon'  => null,
		);
		$ours  = array();
		$other = array();
		foreach ( $categories as $category ) {
			if ( str_starts_with( (string) ( $category['slug'] ?? '' ), 'taselo' ) ) {
				$ours[] = $category;
			} else {
				$other[] = $category;
			}
		}
		usort( $ours, static fn( $a, $b ) => strcmp( (string) $a['title'], (string) $b['title'] ) );
		return array_merge( $ours, $other );
	}

	public function init(): void {
		$version = (string) $this->plugin->get( 'version' );
		$short   = (string) $this->plugin->get( 'short' );

		wp_register_script(
			$this->handle( 'view' ),
			$this->plugin->url( 'assets/js/tsl-' . $short . '.js' ),
			array( $this->handle( 'engine' ) ), // the lightbox comes with the first click (window.taseloLightboxSrc)
			$version,
			array( 'strategy' => 'defer' )
		);
		if ( file_exists( $this->plugin->path( 'assets/css/tsl-' . $short . '.css' ) ) ) {
			wp_register_style(
				$this->handle( 'style' ),
				$this->plugin->url( 'assets/css/tsl-' . $short . '.css' ),
				array( $this->handle( 'base' ) ),
				$version
			);
		}
		// Alias of the shared editor script (see Assets: the newest copy serves every plugin).
		$deps = array( 'taselo-block-editor' );
		if ( file_exists( $this->plugin->path( 'assets/js/tsl-' . $short . '-block.js' ) ) ) {
			// The product's own additions to the editor (see TaseloBlockEditor.extend).
			wp_register_script( $this->handle( 'block-extra' ), $this->plugin->url( 'assets/js/tsl-' . $short . '-block.js' ), array( 'taselo-block-editor', 'wp-api-fetch', 'wp-data', 'wp-media-utils' ), $version, true );
			$deps[] = $this->handle( 'block-extra' );
		}
		wp_register_script( $this->handle( 'block-editor' ), false, $deps, $version, true );
		if ( is_admin() ) {
			wp_add_inline_script( $this->handle( 'block-editor' ), 'window.TaseloBlockEditor.register(' . wp_json_encode( 'taselo/' . $short ) . ',' . wp_json_encode( $this->block_data() ) . ');' );
		}

		register_block_type(
			$this->plugin->path( 'blocks/' . $short ),
			array(
				'attributes'      => Options::attributes( $this->plugin->options() ) + array_map( static fn( $type ) => array( 'type' => $type ), (array) $this->plugin->get( 'attributes' ) ),
				'render_callback' => fn( array $attributes ) => $this->view( $attributes, get_block_wrapper_attributes( array( 'class' => 'tsl tsl-block-' . $short ) ) ),
			)
		);
	}

	/** Everything the editor sidebar needs, computed once per editor load. */
	private function block_data(): array {
		$store       = $this->plugin->store();
		$options    = $this->plugin->options();
		$collections = array();
		$inherit     = array();
		foreach ( $store->collections() as $id => $name ) {
			$collections[] = array(
				'value' => $id,
				'label' => $name,
			);
			$inherit[ $id ] = Options::resolve( $options, array(), $store->looks( (string) $id ) );
		}
		$labels = (array) $this->plugin->get( 'collections' );
		return array(
			'color'       => (string) $this->plugin->get( 'color' ),
			'collections' => $this->plugin->has_collections() ? $collections : array(),
			'singular'    => (string) ( $labels['singular'] ?? '' ),
			'default'     => $store->default_id(),
			'inherit'     => $inherit,
			// An add-on may keep some of its own options out of the sidebar of the block.
			'options'     => Options::for_editor( (array) apply_filters( 'taselo_block_editor_options', $options, (string) $this->plugin->get( 'slug' ) ), array() ),
			'manage'      => admin_url( 'admin.php?page=' . $this->plugin->get( 'slug' ) ),
			'fallback'    => Options::resolve( $options, array(), array() ),
			'canEdit'     => current_user_can( $this->plugin->capability() ),
			'extra'       => $this->plugin->block_data(),
			'i18n'        => array_merge( array(
				'Content'                   => __( 'Content', 'taselo-gallery' ),
				'Edit the gallery'          => __( 'Edit the gallery', 'taselo-gallery' ),
				'(opens in a new tab)'      => __( '(opens in a new tab)', 'taselo-gallery' ),
				'What you change below is for this page only.' => __( 'What you change below is for this page only.', 'taselo-gallery' ),
				'Back to the gallery settings' => __( 'Back to the gallery settings', 'taselo-gallery' ),
				'More settings'             => __( 'More settings', 'taselo-gallery' ),
				'Choose from media library' => __( 'Choose from media library', 'taselo-gallery' ),
				'On'                        => __( 'On', 'taselo-gallery' ),
				'Off'                       => __( 'Off', 'taselo-gallery' ),
				'Automatic'                 => __( 'Automatic', 'taselo-gallery' ),
				/* translators: %s: the value the gallery has, used when this setting is not changed here. */
				'As in the gallery: %s'     => __( 'As in the gallery: %s', 'taselo-gallery' ),
			), (array) $this->plugin->get( 'block_texts' ) ), // the words of the product, where they are not those of a gallery
		);
	}

	/** @param array<string, string>|string $atts */
	public function shortcode( $atts ): string {
		$atts  = is_array( $atts ) ? $atts : array();
		$attrs = array( 'collection' => $atts['collection'] ?? ( $atts['id'] ?? '' ) );
		foreach ( $this->plugin->options() as $c ) {
			if ( isset( $atts[ $c['key'] ] ) ) {
				$attrs[ $c['key'] ] = 'toggle' === $c['type'] ? in_array( strtolower( $atts[ $c['key'] ] ), array( '1', 'yes', 'true', 'on' ), true ) : $atts[ $c['key'] ];
			}
		}
		return $this->view( $attrs );
	}

	/** Texts for the front-end scripts, once per page and only on sites that are not in English. */
	public function translate( string $handle = '' ): void {
		static $done = false;
		if ( $done || str_starts_with( determine_locale(), 'en' ) ) {
			return;
		}
		$done    = true;
		$strings = array(
			'Lightbox' => __( 'Lightbox', 'taselo-gallery' ),
			'Close'        => __( 'Close', 'taselo-gallery' ),
			'This photo could not be loaded' => __( 'This photo could not be loaded', 'taselo-gallery' ),
			'The photos could not be loaded. Try again.' => __( 'The photos could not be loaded. Try again.', 'taselo-gallery' ),
			'Previous'     => __( 'Previous', 'taselo-gallery' ),
			'Next'         => __( 'Next', 'taselo-gallery' ),
			'Video'        => __( 'Video', 'taselo-gallery' ),
			'Audio'        => __( 'Audio', 'taselo-gallery' ),
			'Zoom in'      => __( 'Zoom in', 'taselo-gallery' ),
			'Zoom out'     => __( 'Zoom out', 'taselo-gallery' ),
			'Full screen'                 => __( 'Full screen', 'taselo-gallery' ),
			'Exit full screen'            => __( 'Exit full screen', 'taselo-gallery' ),
			'Play slideshow'              => __( 'Play slideshow', 'taselo-gallery' ),
			'Pause slideshow'             => __( 'Pause slideshow', 'taselo-gallery' ),
			'Copy the link to this photo' => __( 'Copy the link to this photo', 'taselo-gallery' ),
			'Link copied'                 => __( 'Link copied', 'taselo-gallery' ),
			'Before'                      => __( 'Before', 'taselo-gallery' ),
			'After'                       => __( 'After', 'taselo-gallery' ),
			/* translators: 1: number of this photo, 2: how many photos there are. */
			'%1$d of %2$d'                => __( '%1$d of %2$d', 'taselo-gallery' ),
			/* translators: %d: photo number. */
			'Go to photo %d'              => __( 'Go to photo %d', 'taselo-gallery' ),
		) + $this->plugin->visitor_strings();
		wp_add_inline_script(
			'' !== $handle ? $handle : $this->handle( 'view' ),
			'window.taseloI18n=Object.assign(window.taseloI18n||{},' . wp_json_encode( $strings, JSON_HEX_TAG | JSON_HEX_AMP ) . ');',
			'before'
		);
	}

	/**
	 * Server-rendered HTML (good for SEO and visitors without JavaScript), plus the
	 * data in the shared format for the web component.
	 *
	 * @param array<string, mixed> $attributes Block attributes or shortcode values.
	 */
	public function view( array $attributes = array(), string $wrapper = '' ): string {
		// Escaped as it is returned (shortcode, block, templates): the HTML through wp_kses() with the tags and attributes
		// it is made of, as show() does; the data as WordPress makes an inline script.
		// The style sheets it needs after the head of the page (a classic theme) are enqueued, not put in its HTML,
		// where wp_kses() would take them away while WordPress counts them as printed.
		$outer = $this->plugin->keeping_late_styles();
		if ( ! $outer ) {
			$this->plugin->keep_late_styles();
		}
		$this->plugin->hold_raw();
		$parts = $this->parts( $attributes, $wrapper );
		if ( ! $outer ) {
			$this->plugin->enqueue_late_styles();
		}
		$allowed = $this->allowed_html();
		if ( ! isset( $parts['data'] ) ) {
			return $this->plugin->fill_raw( wp_kses( $parts['html'], $allowed ) );
		}
		// Data, not a script that runs: the element reads it.
		return wp_kses( $parts['open'], $allowed ) . trim( wp_get_inline_script_tag( $parts['data'], array( 'type' => 'application/json' ) ) ) . $this->plugin->fill_raw( wp_kses( $parts['rest'], $allowed ) );
	}

	/**
	 * The view printed where it is echoed (a widget of a page builder), escaped as it goes out: its HTML through
	 * wp_kses() with the tags and attributes it is made of, its data as WordPress prints an inline script, and the
	 * style sheets it needs as WordPress prints its own.
	 *
	 * @param array<string, mixed> $attributes Block attributes or shortcode values.
	 */
	public function show( array $attributes = array(), string $wrapper = '' ): void {
		// The style sheets it needs here (after the head of the page) are printed by WordPress, not put in its HTML.
		$this->plugin->keep_late_styles();
		$this->plugin->hold_raw();
		$parts   = $this->parts( $attributes, $wrapper );
		$allowed = $this->allowed_html();
		$this->plugin->print_late_styles();
		if ( ! isset( $parts['data'] ) ) {
			if ( ! $this->plugin->print_raw( $parts['html'], $allowed ) ) {
				echo wp_kses( $parts['html'], $allowed );
			}
			return;
		}
		echo wp_kses( $parts['open'], $allowed );
		wp_print_inline_script_tag( $parts['data'], array( 'type' => 'application/json' ) );
		if ( ! $this->plugin->print_raw( $parts['rest'], $allowed ) ) {
			echo wp_kses( $parts['rest'], $allowed );
		}
	}

	/**
	 * The tags and attributes of the view, for wp_kses(): those of a post, with the element of the product, its
	 * icons (SVG), its players and its controls. A product adds its own with the taselo_<short>_allowed_html filter.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public function allowed_html(): array {
		static $known = array(); // once per page for each product
		$short = (string) $this->plugin->get( 'short' );
		if ( isset( $known[ $short ] ) ) {
			return $known[ $short ];
		}
		$common = array_fill_keys(
			array( 'class', 'id', 'style', 'role', 'title', 'hidden', 'tabindex', 'lang', 'dir', 'data-*', 'inert', 'aria-controls', 'aria-current', 'aria-describedby', 'aria-expanded', 'aria-hidden', 'aria-label', 'aria-labelledby', 'aria-live', 'aria-pressed', 'aria-modal', 'aria-selected', 'aria-valuemin', 'aria-valuemax', 'aria-valuenow', 'aria-valuetext', 'aria-orientation', 'aria-roledescription' ),
			true
		);
		$svg    = array_fill_keys( array( 'viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linejoin', 'stroke-linecap', 'stroke-dasharray', 'fill-rule', 'clip-rule', 'opacity', 'transform', 'xmlns', 'focusable', 'preserveaspectratio', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'points', 'pathlength' ), true );
		$tags   = array(
			'tsl-' . (string) $this->plugin->get( 'short' ) => array(),
			'svg'      => $svg,
			'g'        => $svg,
			'path'     => $svg,
			'circle'   => $svg,
			'ellipse'  => $svg,
			'rect'     => $svg,
			'line'     => $svg,
			'polyline' => $svg,
			'polygon'  => $svg,
			'filter'   => array_fill_keys( array( 'color-interpolation-filters', 'x', 'y', 'width', 'height', 'filterunits' ), true ),
			'fecolormatrix'       => array_fill_keys( array( 'type', 'values', 'in', 'result' ), true ),
			'fecomponenttransfer' => array_fill_keys( array( 'in', 'result' ), true ),
			'fefuncr'  => array_fill_keys( array( 'type', 'tablevalues', 'slope', 'intercept' ), true ),
			'fefuncg'  => array_fill_keys( array( 'type', 'tablevalues', 'slope', 'intercept' ), true ),
			'fefuncb'  => array_fill_keys( array( 'type', 'tablevalues', 'slope', 'intercept' ), true ),
			'img'      => array_fill_keys( array( 'src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding', 'fetchpriority', 'crossorigin', 'draggable' ), true ),
			'picture'  => array(),
			'source'   => array_fill_keys( array( 'src', 'srcset', 'sizes', 'type', 'media', 'width', 'height' ), true ),
			'video'    => array_fill_keys( array( 'src', 'poster', 'preload', 'playsinline', 'muted', 'loop', 'autoplay', 'controls', 'controlslist', 'disablepictureinpicture', 'width', 'height', 'crossorigin' ), true ),
			'audio'    => array_fill_keys( array( 'src', 'preload', 'muted', 'loop', 'autoplay', 'controls', 'controlslist', 'crossorigin' ), true ),
			'track'    => array_fill_keys( array( 'src', 'kind', 'srclang', 'label', 'default' ), true ),
			'button'   => array_fill_keys( array( 'type', 'disabled', 'name', 'value' ), true ),
			'a'        => array_fill_keys( array( 'href', 'target', 'rel', 'download', 'hreflang', 'type' ), true ),
			'form'     => array_fill_keys( array( 'action', 'method' ), true ),
			'input'    => array_fill_keys( array( 'type', 'name', 'value', 'placeholder', 'maxlength', 'minlength', 'size', 'required', 'pattern', 'autocomplete', 'inputmode', 'enterkeyhint', 'spellcheck', 'min', 'max', 'step', 'checked', 'disabled', 'readonly' ), true ),
			'label'    => array( 'for' => true ),
			'select'   => array_fill_keys( array( 'name', 'disabled' ), true ),
			'option'   => array_fill_keys( array( 'value', 'selected', 'disabled' ), true ),
			'template' => array(),
			'details'  => array( 'open' => true ),
			'summary'  => array(),
			'nav'      => array(),
			'section'  => array(),
			'figure'   => array(),
			'figcaption' => array(),
			'bdi'      => array(),
			'bdo'      => array(),
			'wbr'      => array(),
			'time'     => array( 'datetime' => true ),
		);
		$out = wp_kses_allowed_html( 'post' );
		foreach ( $tags as $tag => $attributes ) {
			$out[ $tag ] = array_merge( $out[ $tag ] ?? array(), $attributes );
		}
		foreach ( $out as $tag => $attributes ) {
			$out[ $tag ] = array_merge( is_array( $attributes ) ? $attributes : array(), $common );
		}
		$known[ $short ] = (array) apply_filters( 'taselo_' . $short . '_allowed_html', $out );
		return $known[ $short ];
	}

	/**
	 * The view in its parts: the opening of the element, its data (JSON) and the rest; or only html, for a message.
	 *
	 * @param array<string, mixed> $attributes Block attributes or shortcode values.
	 * @return array{html?: string, open?: string, data?: string, rest?: string}
	 */
	private function parts( array $attributes, string $wrapper ): array {
		$short = (string) $this->plugin->get( 'short' );
		wp_enqueue_script( $this->handle( 'view' ) );
		$this->translate();
		wp_enqueue_style( $this->handle( 'base' ) );
		if ( wp_style_is( $this->handle( 'style' ), 'registered' ) ) {
			wp_enqueue_style( $this->handle( 'style' ) );
		}

		$store      = $this->plugin->store();
		$wanted     = isset( $attributes['collection'] ) ? (string) $attributes['collection'] : '';
		if ( '' !== $wanted && $this->plugin->get( 'strict' ) && ! isset( $store->collections()[ $wanted ] ) ) {
			return array( 'html' => current_user_can( 'edit_posts' ) ? '<p class="tsl-empty">' . esc_html__( 'This content has been deleted. Restore it or choose another one. Visitors do not see this message.', 'taselo-gallery' ) . '</p>' : '' );
		}
		$id       = $store->resolve( $wanted );
		$envelope = $this->plugin->view_envelope( $id );
		$opts     = Options::resolve( $this->plugin->options(), $attributes, $this->plugin->base( (array) $envelope['data'], $attributes ) ); // as visitors see it: its words in the language of the page

		$inline = $this->plugin->inline_envelope( $envelope );
		// For the universal widget, which has no HTML of the server. A product that always has it says so.
		if ( false !== $this->plugin->get( 'inline_options' ) ) {
			$inline['options'] = $opts;
		}

		return array(
			'open' => '<tsl-' . esc_attr( $short ) . ' ' . ( $wrapper ?: 'class="tsl tsl-block-' . esc_attr( $short ) . '"' ) . '>',
			'data' => (string) wp_json_encode( $inline, JSON_HEX_TAG | JSON_HEX_AMP ),
			'rest' => '<div class="tsl-body">'
				. $this->plugin->render_html( $envelope['data'], $opts + array( '_collection' => $id, '_attributes' => $attributes, '_name' => (string) ( $envelope['name'] ?? '' ) ) )
				. '</div>'
				. (string) apply_filters( 'taselo_' . $short . '_edit_button', '', $id ) // for who can change it, on the page itself
				. '</tsl-' . esc_attr( $short ) . '>',
		);
	}
}
