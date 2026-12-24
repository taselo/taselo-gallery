<?php
/**
 * The Masonry layout of Taselo Gallery: what it is for the panel and the rest of the plugin. It is always on.
 * Its script and style, if it has them, are masonry.js and masonry.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Masonry', 'taselo-gallery' ),
	'family' => 'classic', // its group in the panel
	'order' => 2, // its place, among the layouts of add-ons too
	'is'    => array( 'placed', 'columns', 'sized' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'recipe' => array( 'place' => 'columns' ), // in columns, each photo as tall as its shape,
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'framed', 'museum', 'editorial', 'rounded', 'seamless', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 6, 26, 30 ),
		array( 6, 39, 26, 15 ),
		array( 35, 6, 26, 18 ),
		array( 35, 27, 26, 27 ),
		array( 64, 6, 26, 25 ),
		array( 64, 34, 26, 20 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'Columns of photos, each in its own shape: none is cut.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'Your photos', 'taselo-gallery' ), 'text' => __( 'Add brings them in. Drag one to change its place: they show in this order. Upright and wide ones mix well.', 'taselo-gallery' ) ),
		array( 'at' => 'control:columns', 'title' => __( 'How many columns', 'taselo-gallery' ), 'text' => __( 'On a computer. With Tablet or Phone at the top, you choose them for that screen.', 'taselo-gallery' ) ),
		array( 'at' => 'control:gap', 'title' => __( 'The space between them', 'taselo-gallery' ), 'text' => __( 'Little for a wall of photos, more for a calm page.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'See it', 'taselo-gallery' ), 'text' => __( 'This is how visitors see it. The buttons at the top show it on a tablet and on a phone.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
