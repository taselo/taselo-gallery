<?php
/**
 * The Carousel layout of Taselo Gallery: what it is for the panel and the rest of the plugin. It is always on.
 * Its script and style, if it has them, are carousel.js and carousel.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Carousel', 'taselo-gallery' ),
	'family' => 'moving', // its group in the panel
	'order' => 7, // its place, among the layouts of add-ons too
	'is'    => array( 'sideways', 'columns', 'shape', 'moves', 'scroll', 'arrows', 'buttons', 'dots', 'no_enter', 'no_shadow' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	// Many columns make it dense: smaller captions.
	'sheet'  => static function ( array $is, array $opts ): array {
		$is['classes'][] = $opts['columns'] > 5 ? 'tsl-gal--dense' : '';
		$is['classes'][] = $opts['columns_mobile'] > 1 ? 'tsl-gal--dense-m' : '';
		$is['classes'][] = in_array( $opts['ratio'], array( '2/3', '9/16' ), true ) ? 'tsl-gal--upright' : ''; // never taller than the screen
		return $is;
	},
	// For the layouts that go past as it does, the ones with "dots" among what they are.
	'options' => static fn( array $is ): array => array(
		array(
			'pause_place',
			array( 'key' => 'strip_dots', 'type' => 'toggle', 'label' => __( 'Dots under the photos', 'taselo-gallery' ), 'panel' => $is['size'], 'default' => false, 'help' => __( 'One for each photo, to see where you are. With more than ten photos, a number.', 'taselo-gallery' ), 'show_if' => array( 'layout', array( 'carousel', 'along' ) ) ),
		),
	),
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'slideshow', 'framed', 'museum', 'editorial', 'rounded', 'seamless', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 12, 17, 30, 0, 0.45 ),
		array( 26, 6, 44, 40 ),
		array( 73, 12, 17, 30, 0, 0.45 ),
		array( 39, 50, 4, 4 ),
		array( 46, 50, 4, 4, 0, 0.45 ),
		array( 53, 50, 4, 4, 0, 0.45 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'A row of photos that goes past sideways.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'Your photos', 'taselo-gallery' ), 'text' => __( 'Add brings them in. Drag one to change its place: they show in this order.', 'taselo-gallery' ) ),
		array( 'at' => 'control:columns', 'title' => __( 'How many in sight', 'taselo-gallery' ), 'text' => __( 'On a computer. On a phone, one or two are enough.', 'taselo-gallery' ) ),
		array( 'at' => 'control:autoplay', 'title' => __( 'By itself, or not', 'taselo-gallery' ), 'text' => __( 'On, it moves by itself, and stops under the mouse. Visitors can always use the arrows or a finger.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'See it', 'taselo-gallery' ), 'text' => __( 'This is how visitors see it. The buttons at the top show it on a tablet and on a phone.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
