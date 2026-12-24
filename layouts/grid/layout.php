<?php
/**
 * The Grid layout of Taselo Gallery: what it is for the panel and the rest of the plugin. It is always on.
 * Its script and style, if it has them, are grid.js and grid.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Grid', 'taselo-gallery' ),
	'family' => 'classic', // its group in the panel
	'order' => 1, // its place, among the layouts of add-ons too
	'is'    => array( 'placed', 'columns', 'shape', 'sized' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'recipe' => array( 'place' => 'grid' ), // how the engine (Layout.php, tsl-layout.js) places its photos: in cells,
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'framed', 'museum', 'editorial', 'rounded', 'seamless', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 6, 26, 22 ),
		array( 35, 6, 26, 22 ),
		array( 64, 6, 26, 22 ),
		array( 6, 32, 26, 22 ),
		array( 35, 32, 26, 22 ),
		array( 64, 32, 26, 22 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'Your photos in rows and columns, all of the same shape.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'Your photos', 'taselo-gallery' ), 'text' => __( 'Add brings them in. Drag one to change its place: they show in this order.', 'taselo-gallery' ) ),
		array( 'at' => 'control:columns', 'title' => __( 'How many side by side', 'taselo-gallery' ), 'text' => __( 'On a computer. With Tablet or Phone at the top, you choose them for that screen.', 'taselo-gallery' ) ),
		array( 'at' => 'control:ratio', 'title' => __( 'Their shape', 'taselo-gallery' ), 'text' => __( 'Every photo is cut to this shape: square, upright or wide.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'One larger than the others', 'taselo-gallery' ), 'text' => __( 'Drag a corner of a photo here to make it larger: the others make room.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
