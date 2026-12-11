<?php
/**
 * The Book layout of Taselo Gallery: what it is for the panel and the rest of the plugin. Its pages are photos, or
 * those of a PDF (Pdf.php). Its script and style are book.js and book.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label'  => __( 'Book', 'taselo-gallery' ),
	'family' => 'moving', // its group in the panel
	'order'  => 158, // its place, among the layouts of add-ons too
	'is'     => array( 'buttons', 'sideways', 'arrows', 'shape', 'own_caption', 'no_enter', 'no_gap', 'no_shadow', 'print_caption', 'hand', 'no_shop', 'no_spots' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen (on phones it changes its shape: see its css and js)
	'words'  => array( 'ratio' => __( 'Shape of the pages', 'taselo-gallery' ), 'fit' => __( 'Photos in the pages', 'taselo-gallery' ) ), // its own words for some settings
	'sizes'    => '(max-width: 600px) 90vw, 45vw', // how wide its photos are on the page
	// As tall as the screen, or a height in pixels.
	'sheet'    => static function ( array $is, array $opts ): array {
		$whole = 'screen' === ( $opts['book_screen'] ?? 'screen' );
		if ( $whole ) {
			$is['classes'][] = 'tsl-gal--screen';
		}
		$is['vars']['--tsl-book'] = $whole ? 'calc(var(--tsl-tall) - 24px)' : (int) $opts['book_height'] . 'px';
		return $is;
	},
	// Its own settings in the panel, each after the one named first.
	'options' => static function ( array $is ): array {
		$size = $is['size'];
		return array(
			array(
				'rest',
				array( 'key' => 'book_screen', 'type' => 'segmented', 'label' => __( 'Height', 'taselo-gallery' ), 'panel' => $size, 'choices' => array( 'screen' => __( 'The whole screen', 'taselo-gallery' ), 'set' => __( 'Set it', 'taselo-gallery' ) ), 'default' => 'screen', 'show_if' => array( 'layout', array( 'book' ) ) ),
				array( 'key' => 'book_height', 'type' => 'range', 'label' => __( 'Height in pixels', 'taselo-gallery' ), 'panel' => $size, 'min' => 320, 'max' => 900, 'step' => 20, 'unit' => 'px', 'default' => 560, 'show_if' => array( 'all', array( array( 'layout', array( 'book' ) ), array( 'book_screen', array( 'set' ) ) ) ) ),
			),
		);
	},
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'art'      => array(
		array( 12, 8, 35, 44, -6 ),
		array( 49, 8, 35, 44 ),
	),
);
