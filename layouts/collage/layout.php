<?php
/**
 * The Collage layout of Taselo Gallery: photos in their own shape and of different sizes, one over the edge of the other,
 * as laid on a table by hand. It is always on. Its places come from Layout::free(); its style is collage.css.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Collage', 'taselo-gallery' ),
	'family' => 'classic', // its group in the panel
	'order' => 5, // its place, among the layouts of add-ons too
	'is'    => array( 'placed', 'no_gap', 'no_shadow', 'no_shop', 'no_spots' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'recipe' => array(
		'place'   => 'free',
		'overlap' => 'collage_overlap', // the option that says how much the photos cover one another
	),
	'style'  => 'collage_way', // the option that chooses the style: this one, or layouts/along
	'options' => static function ( array $is ): array {
		$here = array( 'layout', array( 'collage', 'along' ) );
		return array(
			array(
				'gap_mobile',
				array( 'key' => 'collage_way', 'type' => 'select', 'ui' => 'styles', 'label' => __( 'How it goes', 'taselo-gallery' ), 'panel' => $is['size'], 'choices' => array( 'collage' => __( 'Down the page', 'taselo-gallery' ), 'along' => __( 'Sideways', 'taselo-gallery' ) ), 'default' => 'collage', 'show_if' => $here ),
				array( 'key' => 'collage_tall', 'type' => 'segmented', 'label' => __( 'Height', 'taselo-gallery' ), 'panel' => $is['size'], 'choices' => array( 's' => __( 'Small', 'taselo-gallery' ), 'm' => __( 'Medium', 'taselo-gallery' ), 'l' => __( 'Large', 'taselo-gallery' ) ), 'default' => 'm', 'show_if' => array( 'layout', array( 'along' ) ) ),
				array( 'key' => 'collage_overlap', 'type' => 'segmented', 'label' => __( 'One over the other', 'taselo-gallery' ), 'panel' => $is['size'], 'choices' => array( 'none' => __( 'No', 'taselo-gallery' ), 'little' => __( 'A little', 'taselo-gallery' ), 'lot' => __( 'A lot', 'taselo-gallery' ) ), 'default' => 'little', 'show_if' => $here ),
				array( 'key' => 'collage_shadow', 'type' => 'toggle', 'label' => __( 'Shadow under the photos', 'taselo-gallery' ), 'panel' => $is['size'], 'default' => true, 'show_if' => $here ),
				array( 'key' => 'collage_drift', 'type' => 'toggle', 'label' => __( 'Drift while scrolling', 'taselo-gallery' ), 'panel' => $is['size'], 'default' => true, 'help' => __( 'Each photo at its own pace. They stay still in some browsers and for visitors who prefer less motion.', 'taselo-gallery' ), 'show_if' => $here ),
			),
		);
	},
	'sheet' => static function ( array $is, array $opts ): array {
		$is['classes'][] = ! empty( $opts['collage_shadow'] ) ? 'tsl-gal--laid' : '';
		$is['classes'][] = ! empty( $opts['collage_drift'] ) ? 'tsl-gal--drift' : '';
		$is['classes'][] = 'none' === ( $opts['collage_overlap'] ?? 'little' ) ? 'tsl-gal--apart' : '';
		return $is;
	},
	'looks' => array( 'simple', 'framed', 'museum', 'rounded', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'art'      => array(
		array( 46, 5, 40, 25, 0, 0.55 ),
		array( 8, 14, 33, 25, 0, 0.8 ),
		array( 60, 26, 28, 29 ),
		array( 26, 35, 31, 20 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'Photos of different sizes, one over the edge of the other, as laid by hand.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'Your photos', 'taselo-gallery' ), 'text' => __( 'Add brings them in. Drag one to change its place: they show in this order.', 'taselo-gallery' ) ),
		array( 'at' => 'control:collage_way', 'title' => __( 'Which way it goes', 'taselo-gallery' ), 'text' => __( 'Down the page, or sideways with the arrows and the finger.', 'taselo-gallery' ) ),
		array( 'at' => 'control:collage_overlap', 'title' => __( 'How much they overlap', 'taselo-gallery' ), 'text' => __( 'From side by side to well over each other.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'See it', 'taselo-gallery' ), 'text' => __( 'This is how visitors see it. The buttons at the top show it on a tablet and on a phone.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
