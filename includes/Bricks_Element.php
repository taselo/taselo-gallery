<?php
/**
 * The "Taselo Gallery" element of Bricks, with the options of the block. An option left empty follows the gallery.
 * The builder shows the gallery drawn by the server, as the page shows it.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Bricks_Element extends \Bricks\Element {

	public $category = 'media';
	public $name     = 'taselo-gallery';
	public $icon     = 'ti-gallery';

	public function get_label() {
		return 'Taselo Gallery';
	}

	/** @return string[] */
	public function get_keywords() {
		return array( 'taselo', 'gallery', 'photos', 'images', 'masonry', 'carousel', 'lightbox', 'video', 'galleria', 'foto', 'galería' );
	}

	public function set_control_groups() {
		$this->control_groups['tsl_gallery'] = array(
			'title' => __( 'Gallery', 'taselo-gallery' ),
			'tab'   => 'content',
		);
		foreach ( Builders::groups() as $group => $options ) {
			foreach ( $options as $c ) {
				$tab                                     = Builders::looks( (string) $c['key'] ) ? 'style' : 'content';
				$this->control_groups[ self::group( $tab, $group ) ] = array(
					'title'    => $group,
					'tab'      => $tab,
					'required' => array( 'collection', '!=', '' ),
				);
			}
		}
	}

	private static function group( string $tab, string $name ): string {
		return 'tsl_' . $tab . '_' . substr( md5( $name ), 0, 6 );
	}

	public function set_controls() {
		$from                          = __( 'As in the gallery', 'taselo-gallery' );
		$this->controls['collection']  = array(
			'tab'         => 'content',
			'group'       => 'tsl_gallery',
			'label'       => __( 'Gallery', 'taselo-gallery' ),
			'type'        => 'select',
			'options'     => array_slice( Builders::galleries(), 1, null, true ),
			'placeholder' => __( 'Choose a gallery', 'taselo-gallery' ),
			'searchable'  => true,
		);
		$this->controls['tsl_where'] = array(
			'tab'     => 'content',
			'group'   => 'tsl_gallery',
			'type'    => 'info',
			'content' => sprintf(
				/* translators: %s: link to the panel of the galleries. */
				__( 'Its photos and texts are changed in %s. What you change below is for this page only.', 'taselo-gallery' ),
				'<a href="' . esc_url( Builders::panel() ) . '" target="_blank">Taselo → ' . esc_html__( 'Gallery', 'taselo-gallery' ) . '</a>'
			),
		);
		foreach ( Builders::groups() as $group => $options ) {
			foreach ( $options as $c ) {
				$tab     = Builders::looks( (string) $c['key'] ) ? 'style' : 'content';
				$control = array(
					'tab'      => $tab,
					'group'    => self::group( $tab, $group ),
					'label'    => $c['label'],
					'required' => array( 'collection', '!=', '' ),
				);
				if ( '' !== (string) $c['help'] ) {
					$control['description'] = $c['help'];
				}
				switch ( $c['type'] ) {
					case 'toggle':
						$control += array(
							'type'        => 'select',
							'options'     => array(
								'yes' => __( 'On', 'taselo-gallery' ),
								'no'  => __( 'Off', 'taselo-gallery' ),
							),
							'placeholder' => $from,
							'inline'      => true,
						);
						break;
					case 'color':
						$control['type'] = 'color';
						break;
					case 'range':
						$control += array(
							'type'        => 'number',
							'min'         => $c['min'],
							'max'         => $c['max'],
							'step'        => $c['step'],
							'placeholder' => $from,
						);
						break;
					case 'text':
						$control += array(
							'type'           => 'text',
							'placeholder'    => '' !== (string) $c['placeholder'] ? $c['placeholder'] : $from,
							'hasDynamicData' => false,
						);
						break;
					default:
						$control += array(
							'type'        => 'select',
							'options'     => (array) $c['choices'],
							'placeholder' => $from,
						);
				}
				$this->controls[ Builders::PREFIX . $c['key'] ] = $control;
			}
		}
	}

	public function render() {
		echo wp_kses( '<div ' . $this->render_attributes( '_root' ) . '>', array( 'div' => Plugin::instance()->block()->allowed_html()['div'] ) );
		Builders::show( (array) $this->settings );
		echo '</div>';
	}
}
