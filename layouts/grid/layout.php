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
);
