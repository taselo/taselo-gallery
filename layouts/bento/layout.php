<?php
/**
 * The Bento layout of Taselo Gallery: what it is for the panel and the rest of the plugin. It is always on.
 * Its script and style, if it has them, are bento.js and bento.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Bento', 'taselo-gallery' ),
	'family' => 'classic', // its group in the panel
	'order' => 6, // its place, among the layouts of add-ons too
	'is'    => array( 'placed', 'columns', 'shape', 'sized' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'recipe' => array(
		'place'   => 'grid',
		// The sizes the photos take in turn, when they have none of their own: 14 photos, then again; bands of eight cells.
		'pattern' => array( 'big', '', 'tall', '', 'wide', '', '', '', '', 'wide', 'tall', '', 'big', '' ),
	),
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'framed', 'museum', 'editorial', 'rounded', 'seamless', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 6, 40, 31 ),
		array( 49, 6, 19, 14 ),
		array( 71, 6, 19, 31 ),
		array( 49, 23, 19, 14 ),
		array( 6, 40, 40, 14 ),
		array( 49, 40, 19, 14 ),
		array( 71, 40, 19, 14 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'Large and small tiles that fit together, with no empty places.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'The first photo is large', 'taselo-gallery' ), 'text' => __( 'The sizes take turns by themselves. Put your best photo first: drag it there.', 'taselo-gallery' ) ),
		array( 'at' => 'control:columns', 'title' => __( 'How many side by side', 'taselo-gallery' ), 'text' => __( 'With more columns, the large ones stand out more.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'You choose the sizes too', 'taselo-gallery' ), 'text' => __( 'Drag a corner of a photo here to make it larger or smaller: the others make room.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
