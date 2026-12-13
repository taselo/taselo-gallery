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
	'is'    => array( 'sideways', 'columns', 'shape', 'moves', 'scroll', 'arrows', 'buttons', 'no_enter', 'no_shadow' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	// Many columns make it dense: smaller captions.
	'sheet'  => static function ( array $is, array $opts ): array {
		$is['classes'][] = $opts['columns'] > 5 ? 'tsl-gal--dense' : '';
		$is['classes'][] = $opts['columns_mobile'] > 1 ? 'tsl-gal--dense-m' : '';
		return $is;
	},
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
);
