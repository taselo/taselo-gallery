<?php
/**
 * The Showcase layout of Taselo Gallery: what it is for the panel and the rest of the plugin. It is always on.
 * Its script and style, if it has them, are showcase.js and showcase.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Showcase', 'taselo-gallery' ),
	'family' => 'classic', // its group in the panel
	'order' => 4, // its place, among the layouts of add-ons too
	'is'    => array( 'placed', 'rows', 'lead' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'recipe' => array(
		'place' => 'rows',
		// One large photo with two beside it, or on phones (and alone) one across the full width: its height, by screen.
		'lead'  => array(
			'three' => array( 'm' => 0.5, 'l' => 0.46, 'xl' => 0.4 ),
			'one'   => array( 's' => 0.86, 'm' => 0.56, 'l' => 0.5, 'xl' => 0.42 ),
		),
	),
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'framed', 'museum', 'editorial', 'rounded', 'seamless', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 6, 50, 30 ),
		array( 59, 6, 31, 13.5 ),
		array( 59, 22.5, 31, 13.5 ),
		array( 6, 39, 40, 15 ),
		array( 49, 39, 41, 15 ),
	),
);
