<?php
/**
 * The "Taselo Gallery" module of Divi, with the options of the block. An option left as it is follows the gallery.
 * The visual builder shows the gallery drawn by the server, as the page shows it. Divi 5 shows it too: it keeps the
 * modules made for Divi 4.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Divi_Module extends \ET_Builder_Module {

	public $slug       = 'taselo_gallery';
	public $vb_support = 'partial';

	public $module_credits = array(
		'module_uri' => 'https://taselo.com/gallery',
		'author'     => 'Taselo',
		'author_uri' => 'https://taselo.com',
	);

	/** @var array<string, string> Group of the panel => slug of its toggle in Divi. */
	private array $toggles = array();

	public function init(): void {
		$this->name             = 'Taselo Gallery';
		$this->plural           = 'Taselo Galleries';
		$this->main_css_element = '%%order_class%%';
		$content                = array( 'tsl_gallery' => __( 'Gallery', 'taselo-gallery' ) );
		$design                 = array();
		foreach ( Builders::groups() as $group => $options ) {
			foreach ( $options as $c ) {
				$tab                                   = Builders::looks( (string) $c['key'] ) ? 'design' : 'content';
				$slug                                  = 'tsl_' . $tab . '_' . substr( md5( $group ), 0, 6 );
				$this->toggles[ $tab . ':' . $group ] = $slug;
				if ( 'design' === $tab ) {
					$design[ $slug ] = $group;
				} else {
					$content[ $slug ] = $group;
				}
			}
		}
		$this->settings_modal_toggles = array(
			'general'  => array( 'toggles' => $content ),
			'advanced' => array( 'toggles' => $design ),
		);
		// The gallery has its own fonts, colours and frames: Divi keeps its spacing, size and animation.
		$this->advanced_fields = array(
			'fonts'        => false,
			'text'         => false,
			'button'       => false,
			'borders'      => false,
			'box_shadow'   => false,
			'filters'      => false,
			'background'   => false,
			'link_options' => false,
		);
	}

	/** @return array<string, array<string, mixed>> */
	public function get_fields(): array {
		$from   = __( 'As in the gallery', 'taselo-gallery' );
		$fields = array(
			'collection' => array(
				'label'           => __( 'Gallery', 'taselo-gallery' ),
				'type'            => 'select',
				'option_category' => 'basic_option',
				'options'         => Builders::galleries(),
				'default'         => '',
				'toggle_slug'     => 'tsl_gallery',
				'description'     => sprintf(
					/* translators: %s: link to the panel of the galleries. */
					__( 'Its photos and texts are changed in %s. What you change below is for this page only.', 'taselo-gallery' ),
					'<a href="' . esc_url( Builders::panel() ) . '" target="_blank">Taselo → ' . esc_html__( 'Gallery', 'taselo-gallery' ) . '</a>'
				),
			),
		);
		foreach ( Builders::groups() as $group => $options ) {
			foreach ( $options as $c ) {
				$design = Builders::looks( (string) $c['key'] );
				$field  = array(
					'label'           => $c['label'],
					'option_category' => $design ? 'layout' : 'configuration',
					'tab_slug'        => $design ? 'advanced' : 'general',
					'toggle_slug'     => $this->toggles[ ( $design ? 'design' : 'content' ) . ':' . $group ] ?? 'tsl_gallery',
					'default'         => '',
					'show_if_not'     => array( 'collection' => '' ),
				);
				if ( '' !== (string) $c['help'] ) {
					$field['description'] = $c['help'];
				}
				switch ( $c['type'] ) {
					case 'toggle':
						$field += array(
							'type'    => 'select',
							'options' => array(
								''    => $from,
								'yes' => __( 'On', 'taselo-gallery' ),
								'no'  => __( 'Off', 'taselo-gallery' ),
							),
						);
						break;
					case 'color':
						$field += array(
							'type'         => 'color-alpha',
							'custom_color' => true,
						);
						break;
					case 'range':
						// A box that stays empty, and so follows the gallery, until a number is written.
						$field['type']        = 'text';
						$field['description'] = trim( ( $field['description'] ?? '' ) . ' ' . sprintf( '%s – %s.', $c['min'], $c['max'] ) . ' ' . $from . '.' );
						break;
					case 'text':
						$field['type'] = 'text';
						if ( '' !== (string) $c['placeholder'] ) {
							$field['description'] = trim( ( $field['description'] ?? '' ) . ' ' . $c['placeholder'] );
						}
						break;
					default:
						$field += array(
							'type'    => 'select',
							'options' => array( '' => $from ) + (array) $c['choices'],
						);
				}
				$fields[ Builders::PREFIX . $c['key'] ] = $field;
			}
		}
		return $fields;
	}

	/**
	 * @param array<string, mixed> $attrs
	 * @param string|null          $content
	 * @param string               $render_slug
	 */
	public function render( $attrs, $content, $render_slug ): string {
		return Builders::html( (array) $this->props );
	}
}
