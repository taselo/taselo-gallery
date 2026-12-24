<?php
/**
 * The Justified layout of Taselo Gallery: what it is for the panel and the rest of the plugin. It is always on.
 * Its script and style, if it has them, are justified.js and justified.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Justified', 'taselo-gallery' ),
	'family' => 'classic', // its group in the panel
	'order' => 3, // its place, among the layouts of add-ons too
	'is'    => array( 'placed', 'rows' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'recipe' => array( 'place' => 'rows' ), // in rows filled edge to edge,
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'framed', 'museum', 'editorial', 'rounded', 'seamless', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 6, 44, 22 ),
		array( 52, 6, 38, 22 ),
		array( 6, 30, 22, 24 ),
		array( 30, 30, 36, 24 ),
		array( 68, 30, 22, 24 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'Full rows, as in a photo book: every photo whole, all as high.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'Your photos', 'taselo-gallery' ), 'text' => __( 'Add brings them in. Drag one to change its place: they show in this order.', 'taselo-gallery' ) ),
		array( 'at' => 'control:row_height', 'title' => __( 'How high the rows are', 'taselo-gallery' ), 'text' => __( 'Higher rows, larger photos and fewer in each. The rows always fill the width.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'See it', 'taselo-gallery' ), 'text' => __( 'This is how visitors see it. The buttons at the top show it on a tablet and on a phone.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
