<?php
/**
 * taselo.gallery in Elementor: a widget of its own, with the same options as the block.
 * Nothing here runs unless Elementor is active.
 *
 * - Elementor_Widget   the widget: options and output;
 * - tsl-elementor.js   in the editor: new gallery, photos and panel from the widget's options;
 * - conditions()       the rules that hide options (see Options), in Elementor's own format.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Elementor {

	public const PREFIX = 'g_'; // Elementor and its add-ons have options of their own: ours never clash.

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'elementor/elements/categories_registered', array( $this, 'category' ) );
		add_action( 'elementor/widgets/register', static fn( $widgets ) => $widgets->register( new Elementor_Widget() ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'editor_style' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'editor_script' ) );
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'preview' ) );
		// The gallery widgets of Elementor (and of Elementor Pro) can become a Taselo Gallery.
		foreach ( array( 'image-gallery/section_gallery', 'image-carousel/section_image_carousel', 'gallery/settings' ) as $where ) {
			add_action( 'elementor/element/' . $where . '/before_section_end', array( $this, 'turn_button' ) );
		}
	}

	/** In a gallery widget of Elementor: one button that turns it into a Taselo Gallery, with the same photos. */
	public function turn_button( object $element ): void {
		if ( ! current_user_can( $this->plugin->capability() ) ) {
			return;
		}
		$element->add_control(
			'taselo_turn',
			array(
				'type'        => \Elementor\Controls_Manager::BUTTON,
				'label'       => __( 'Turn into Taselo Gallery', 'taselo-gallery' ),
				'show_label'  => false,
				'text'        => __( 'Turn into Taselo Gallery', 'taselo-gallery' ),
				'button_type' => 'default',
				'separator'   => 'before',
				'description' => __( 'The same photos in a Taselo gallery, here: no gaps, more layouts and its lightbox.', 'taselo-gallery' ),
				'event'       => 'taselo:gallery:turn',
			)
		);
	}

	public function category( object $elements ): void {
		$elements->add_category( 'taselo', array( 'title' => 'Taselo' ) );
	}

	public function editor_style(): void {
		wp_enqueue_style( 'taselo-gallery-elementor', $this->plugin->url( 'assets/css/tsl-elementor.css' ), array(), (string) $this->plugin->get( 'version' ) );
	}

	public function editor_script(): void {
		if ( ! current_user_can( $this->plugin->capability() ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'taselo-gallery-elementor', $this->plugin->url( 'assets/js/tsl-elementor.js' ), array( 'elementor-editor', 'wp-api-fetch', 'media-views' ), (string) $this->plugin->get( 'version' ), true );
		wp_add_inline_script(
			'taselo-gallery-elementor',
			'window.taseloElementor=' . wp_json_encode(
				array(
					'galleries' => $this->plugin->block_data()['galleries'],
					'panel'     => admin_url( 'admin.php?page=taselo-gallery&collection=' ),
					'becomes'   => (object) array_filter( array_column( $this->plugin->options(), 'becomes', 'key' ) ),
					'text'      => array(
						'Choose the photos'               => __( 'Choose the photos', 'taselo-gallery' ),
						'Create the gallery'              => __( 'Create the gallery', 'taselo-gallery' ),
						'Add photos'                      => __( 'Add photos', 'taselo-gallery' ),
						'New gallery'                     => __( 'New gallery', 'taselo-gallery' ),
						'The gallery could not be saved.' => __( 'The gallery could not be saved.', 'taselo-gallery' ),
						'Turn into Taselo Gallery'        => __( 'Turn into Taselo Gallery', 'taselo-gallery' ),
						'Turn this gallery into a Taselo Gallery?' => __( 'Turn this gallery into a Taselo Gallery?', 'taselo-gallery' ),
						'The same photos, in the same place, in a new Taselo gallery. Ctrl+Z (Cmd+Z on a Mac) brings the old widget back.' => __( 'The same photos, in the same place, in a new Taselo gallery. Ctrl+Z (Cmd+Z on a Mac) brings the old widget back.', 'taselo-gallery' ),
						'This gallery has no photos yet.' => __( 'This gallery has no photos yet.', 'taselo-gallery' ),
						'Cancel'                          => __( 'Cancel', 'taselo-gallery' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/** The page being edited: any gallery can be dropped in it, so everything is ready. */
	public function preview(): void {
		$this->plugin->view();
		foreach ( array( 'layout', 'player' ) as $name ) {
			wp_enqueue_script( 'taselo-gallery-' . $name );
		}
		wp_enqueue_style( 'taselo-gallery-player' );
		do_action( 'taselo_gallery_editing' );
	}

	/**
	 * What a widget changes, as the block and the shortcode write it.
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	public static function attributes( array $settings ): array {
		$out = array( 'collection' => (string) ( $settings['collection'] ?? '' ) );
		foreach ( Plugin::instance()->options() as $c ) {
			$value = $settings[ self::PREFIX . $c['key'] ] ?? '';
			if ( 'range' === $c['type'] ) {
				$value = is_array( $value ) ? ( $value['size'] ?? '' ) : $value;
			}
			if ( 'ticks' === $c['builder'] && is_array( $value ) ) {
				$value = implode( ',', array_intersect( array_keys( (array) $c['choices'] ), $value ) );
			} elseif ( 'lines' === $c['builder'] ) {
				$value = implode( '|', array_map( 'trim', preg_split( '/\r?\n/', str_replace( '|', ' ', (string) $value ) ) ) );
			}
			if ( null !== $value && '' !== $value && ! is_array( $value ) ) {
				$out[ $c['key'] ] = 'toggle' === $c['type'] ? 'yes' === $value : $value;
			}
		}
		return $out;
	}

	/* Rules --------------------------------------------------------------------------- */

	/** @var array<string, array<string, mixed>>|null What each gallery has when the widget changes nothing. */
	private ?array $saved = null;

	/** @return array<string, array<string, mixed>> */
	private function saved(): array {
		if ( null === $this->saved ) {
			$this->saved = array();
			foreach ( array_keys( $this->plugin->store()->collections() ) as $id ) {
				$data                       = $this->plugin->store()->data( (string) $id );
				$many                       = count( Items::photos( $data ) ) + count( Items::files( $data ) );
				$this->saved[ (string) $id ] = Framework\Options::resolve( $this->plugin->options(), array(), $data ) + array(
					'_kind'       => 'album' === ( $data['kind'] ?? '' ) ? 'album' : 'photos',
					'_videos'     => count( Items::files( $data ) ),
					'_categories' => count( (array) ( $data['categories'] ?? array() ) ),
					'_many'       => $many > 200,
				) + Plugin::tone_facts( $data );
			}
		}
		return $this->saved;
	}

	/**
	 * When an option is useful, given what the widget changes and what its gallery has.
	 *
	 * @param array<int, mixed>|null $rule See Options: show_if.
	 * @return array<string, mixed>|null Elementor conditions. Null: always.
	 */
	public function conditions( ?array $rule ): ?array {
		$out = null === $rule ? null : $this->term( $rule );
		if ( null === $out ) {
			return null;
		}
		return isset( $out['terms'] ) ? $out : array( 'terms' => array( $out ) );
	}

	/** @return array<string, mixed>|null */
	private function term( array $rule ): ?array {
		if ( 'all' === $rule[0] || 'any' === $rule[0] ) {
			$terms = array_map( fn( $r ) => null === $r ? null : $this->term( $r ), $rule[1] );
			if ( 'any' === $rule[0] && in_array( null, $terms, true ) ) {
				return null;
			}
			return self::join( 'all' === $rule[0] ? 'and' : 'or', $terms );
		}
		[ $key, $values ] = $rule;
		// Galleries that do not match, so one created a moment ago shows every option.
		$others  = array_keys( array_filter( $this->saved(), static fn( $has ) => ! self::matches( $values, $has[ $key ] ?? null ) ) );
		$gallery = $others ? array( 'name' => 'collection', 'operator' => '!in', 'value' => array_map( 'strval', $others ) ) : null;
		if ( '_' === $key[0] ) {
			return $gallery;
		}

		$options = array_column( $this->plugin->options(), null, 'key' );
		$name     = self::PREFIX . $key;
		$settled  = $gallery;

		$not   = '!' === ( $values[0][0] ?? '' );
		$plain = array_map( static fn( $v ) => ltrim( $v, '!' ), $values );
		switch ( $options[ $key ]['type'] ) {
			case 'range':
				$field = $name; // A number box: the value itself.
				$empty = array( '', null );
				$plain = array_merge( $plain, array_map( 'intval', $plain ) );
				break;
			case 'toggle':
				$field = $name;
				$empty = array( '' );
				$plain = array_map( static fn( $v ) => 'true' === $v ? 'yes' : 'no', $plain );
				break;
			default:
				$field = $name;
				$empty = array( '' );
		}
		return self::join(
			'or',
			array(
				array( 'name' => $field, 'operator' => $not ? '!in' : 'in', 'value' => $not ? array_merge( $plain, $empty ) : $plain ),
				self::join( 'and', array( array( 'name' => $field, 'operator' => 'in', 'value' => $empty ), $settled ) ),
			)
		);
	}

	/** @param array<int, array<string, mixed>|null> $terms */
	private static function join( string $relation, array $terms ): ?array {
		$terms = array_values( array_filter( $terms ) );
		if ( count( $terms ) < 2 ) {
			return $terms[0] ?? null;
		}
		return array(
			'relation' => $relation,
			'terms'    => $terms,
		);
	}

	/** @param string[] $values */
	private static function matches( array $values, mixed $value ): bool {
		$now = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value;
		return '!' === ( $values[0][0] ?? '' ) ? ! in_array( '!' . $now, $values, true ) : in_array( $now, $values, true );
	}
}
