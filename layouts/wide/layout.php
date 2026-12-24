<?php
/**
 * Showcase with its first photo across the full width: a style of it, once a layout by itself (Wide first). Pages and
 * galleries that still name it, layout="wide", show the same.
 * Its script and style, if it has them, are wide.js and wide.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Showcase', 'taselo-gallery' ),
	'of'    => 'showcase', // its options are there (layouts/showcase/layout.php)
	'family' => 'classic',
	'order' => 5, // its place, among the layouts of add-ons too
	'is'    => array( 'placed', 'rows', 'lead' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'recipe' => array(
		'place' => 'rows',
		'lead'  => array( 'one' => array( 's' => 0.75, 'm' => 0.5, 'l' => 0.42, 'xl' => 0.36 ) ), // the first photo across the full width
	),
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'framed', 'museum', 'editorial', 'rounded', 'seamless', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 6, 84, 27 ),
		array( 6, 36, 26, 18 ),
		array( 35, 36, 26, 18 ),
		array( 64, 36, 26, 18 ),
	),
);
