<?php
/**
 * The "Taselo Gallery" widget of Elementor. An option left alone follows the gallery.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

defined( 'ABSPATH' ) || exit;

final class Elementor_Widget extends Widget_Base {

	public function get_name(): string {
		return 'taselo-gallery';
	}

	public function get_title(): string {
		return 'Taselo Gallery';
	}

	public function get_icon(): string {
		return 'taselo-gallery-icon';
	}

	/** @return string[] */
	public function get_categories(): array {
		return array( 'taselo' );
	}

	/** @return string[] */
	public function get_keywords(): array {
		return array( 'taselo', 'gallery', 'photos', 'images', 'masonry', 'carousel', 'slider', 'lightbox', 'video', 'galleria', 'foto', 'galería' );
	}

	public function get_custom_help_url(): string {
		return 'https://taselo.com/docs/gallery';
	}

	/** @return string[] */
	public function get_script_depends(): array {
		return array( 'taselo-gallery-view' );
	}

	/** @return string[] */
	public function get_style_depends(): array {
		return array( 'taselo-gallery-base', 'taselo-gallery-style' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	/** Galleries change in their own panel: the page must never keep an old copy. */
	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$plugin  = Plugin::instance();
		$rules   = new Elementor( $plugin );
		$editing = is_admin() || wp_doing_ajax() || \Elementor\Plugin::$instance->editor->is_edit_mode();
		$manage  = current_user_can( $plugin->capability() );
		$from    = __( 'As in the gallery', 'taselo-gallery' );
		$chosen  = array( 'collection!' => '' );

		$this->start_controls_section( 'section_gallery', array( 'label' => __( 'Gallery', 'taselo-gallery' ) ) );
		$this->add_control(
			'collection',
			array(
				'label'       => __( 'Gallery', 'taselo-gallery' ),
				'type'        => Controls_Manager::SELECT2,
				'label_block' => true,
				'options'     => array( '' => __( 'Choose a gallery', 'taselo-gallery' ) ) + $plugin->store()->collections(),
				'default'     => '',
			)
		);
		if ( $manage ) {
			$button = static fn( string $name, string $text, string $type = 'default' ) => array(
				'type'        => Controls_Manager::BUTTON,
				'label'       => $text,
				'show_label'  => false,
				'text'        => $text,
				'button_type' => $type,
				'event'       => 'taselo:gallery:' . $name,
			);
			$this->add_control( 'edit_photos', $button( 'photos', __( 'Choose photos', 'taselo-gallery' ) ) + array( 'conditions' => array( 'terms' => array_values( array_filter( array( array( 'name' => 'collection', 'operator' => '!=', 'value' => '' ), $editing ? ( $rules->conditions( array( '_kind', array( 'photos' ) ) ) ) : null ) ) ) ) ) );
			$this->add_control( 'open_panel', $button( 'panel', __( 'Edit the gallery', 'taselo-gallery' ) ) + array( 'condition' => $chosen ) );
			$this->add_control( 'new_gallery', $button( 'new', __( 'New gallery', 'taselo-gallery' ) ) );
		}
		$this->add_control(
			'only_here',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'What you change below is for this page only.', 'taselo-gallery' ),
				'content_classes' => 'elementor-descriptor',
				'condition'       => $chosen,
			)
		);
		$this->end_controls_section();

		// The groups of the gallery's own panel, whole and in their order: colours, buttons, photo colour and
		// effects in Style, the others in Content. An option is never away from the ones it is used with.
		$style  = array_column( array_filter( $plugin->options(), static fn( $c ) => in_array( $c['key'], array( 'bg', 'btn_ink', 'photo_filter', 'hover' ), true ) ), 'panel' );
		$panels = array( Controls_Manager::TAB_CONTENT => array(), Controls_Manager::TAB_STYLE => array() );
		foreach ( $plugin->options() as $c ) {
			$panels[ in_array( $c['panel'], $style, true ) ? Controls_Manager::TAB_STYLE : Controls_Manager::TAB_CONTENT ][ $c['panel'] ][] = $c;
		}
		$n = 0;
		foreach ( $panels as $tab => $groups ) {
			foreach ( $groups as $panel => $options ) {
				// A section is there when at least one of its options is.
				$any = $editing ? $rules->conditions( array( 'any', array_column( $options, 'show_if' ) ) ) : null;
				$this->start_controls_section(
					'section_' . ( ++$n ),
					array(
						'label'      => $panel,
						'tab'        => $tab,
						'conditions' => array( 'terms' => array_values( array_filter( array( array( 'name' => 'collection', 'operator' => '!=', 'value' => '' ), $any ) ) ) ),
					)
				);
				$first = true;
				foreach ( $options as $c ) {
					$conditions = $editing ? $rules->conditions( $c['show_if'] ) : null;
					$conditions = $conditions ? array( 'conditions' => $conditions ) : array();
					if ( 'panel' === $c['builder'] && ! $manage ) {
						continue; // only made in the gallery's own panel, which this person cannot open
					}
					if ( '' !== $c['part'] ) {
						// The name of the group this option opens, as in the gallery's own panel.
						$this->add_control( Elementor::PREFIX . 'part_' . $c['key'], array( 'type' => Controls_Manager::HEADING, 'label' => $c['part'], 'separator' => $first ? 'none' : 'before' ) + $conditions );
					}
					$first = false;
					$this->add_control( Elementor::PREFIX . $c['key'], self::control( $c, $from ) + $conditions );
				}
				$this->end_controls_section();
			}
		}
	}

	/** @param array<string, mixed> $c One of our options, as an Elementor control. */
	private static function control( array $c, string $from ): array {
		$out = array( 'label' => $c['label'] );
		if ( '' !== $c['help'] ) {
			$out['description'] = $c['help'];
		}
		switch ( $c['builder'] ) {
			case 'panel':
				// Made with the photos in front of one: a button that opens the gallery's own panel.
				return array(
					'label'       => $c['label'],
					'type'        => Controls_Manager::BUTTON,
					'text'        => __( 'Edit the gallery', 'taselo-gallery' ),
					'button_type' => 'default',
					'event'       => 'taselo:gallery:panel',
				);
			case 'ticks':
				return $out + array(
					'type'        => Controls_Manager::SELECT2,
					'multiple'    => true,
					'label_block' => true,
					'options'     => (array) $c['choices'],
					'placeholder' => $from,
					'default'     => array(),
				);
			case 'lines':
				return $out + array(
					'type'        => Controls_Manager::TEXTAREA,
					'rows'        => 4,
					'ai'          => array( 'active' => false ),
					'placeholder' => $c['placeholder'],
					'default'     => '',
				);
		}
		if ( 'layout' === $c['key'] ) {
			// The layouts in their families, as in the gallery's own panel.
			$groups = array( '' => $from );
			foreach ( Plugin::families( true ) as $i => [ $name, $keys ] ) {
				$groups[ 'family' . $i ] = array( 'label' => $name, 'options' => array_intersect_key( (array) $c['choices'], array_flip( $keys ) ) );
			}
			return $out + array(
				'type'    => Controls_Manager::SELECT,
				'groups'  => $groups,
				'default' => '',
			);
		}
		switch ( $c['type'] ) {
			case 'range':
				// A number box that says where its value comes from while it is empty; a slider would show 0.
				return $out + array(
					'type'        => Controls_Manager::TEXT,
					'input_type'  => 'number',
					'ai'          => array( 'active' => false ), // Elementor offers to write a number with AI: not here.
					'min'         => $c['min'],
					'max'         => $c['max'],
					'step'        => $c['step'],
					'placeholder' => $from,
					'label_block' => true,
					'default'     => '',
				);
			case 'toggle':
				return $out + array(
					'type'    => Controls_Manager::SELECT,
					'options' => array(
						''    => $from,
						'yes' => __( 'On', 'taselo-gallery' ),
						'no'  => __( 'Off', 'taselo-gallery' ),
					),
					'default' => '',
				);
			case 'color':
				return $out + array(
					'type'    => Controls_Manager::COLOR,
					'alpha'   => false,
					'default' => '',
				);
			case 'text':
				return $out + array(
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'placeholder' => '' !== $c['placeholder'] ? $c['placeholder'] : $from,
					'default'     => '',
					'dynamic'     => array( 'active' => true ),
				);
			default:
				return $out + array(
					'type'    => Controls_Manager::SELECT,
					'options' => array( '' => $from ) + (array) $c['choices'],
					'default' => '',
				);
		}
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		if ( '' === (string) ( $settings['collection'] ?? '' ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tsl-empty">' . esc_html__( 'Choose a gallery in the options of the widget, or create a new one there.', 'taselo-gallery' ) . '</p>';
			}
			return;
		}
		Plugin::instance()->show( Elementor::attributes( $settings ) ); // Printed escaped: wp_kses() and an inline script of WordPress.
	}

	/** What stays in the page without Elementor: a shortcode, so the gallery is still there. */
	public function render_plain_content(): void {
		$out = '';
		foreach ( Elementor::attributes( $this->get_settings_for_display() ) as $key => $value ) {
			$value = is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : str_replace( array( '[', ']', '"' ), '', (string) $value );
			$out  .= ' ' . $key . '="' . esc_attr( $value ) . '"';
		}
		echo '' !== (string) $this->get_settings_for_display( 'collection' ) ? wp_kses_post( '[taselo_gallery' . $out . ']' ) : '';
	}
}
