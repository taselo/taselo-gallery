<?php
/**
 * Collage that goes sideways: a style of it (layouts/collage/layout.php has its options). The photos keep their own shape,
 * larger and smaller, higher and lower, one over the edge of the other, in one strip that goes past.
 * It moves as the Carousel does and wears its files (class tsl-gal--carousel); its own style is along.css.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Collage', 'taselo-gallery' ),
	'of'    => 'collage', // its options are there
	'family' => 'classic',
	'order' => 5, // its place, among the layouts of add-ons too
	'is'    => array( 'sideways', 'moves', 'scroll', 'arrows', 'buttons', 'dots', 'no_enter', 'no_gap', 'no_shadow', 'no_shop', 'no_spots' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen
	'sheet' => static function ( array $is, array $opts ): array {
		$is['classes'][] = 'tsl-gal--carousel';
		$is['classes'][] = ! empty( $opts['collage_shadow'] ) ? 'tsl-gal--laid' : '';
		$is['classes'][] = ! empty( $opts['collage_drift'] ) ? 'tsl-gal--drift' : '';
		$is['classes'][] = 'tsl-gal--over-' . ( in_array( $opts['collage_overlap'] ?? '', array( 'none', 'lot' ), true ) ? $opts['collage_overlap'] : 'little' );
		$is['classes'][] = 'tsl-gal--tall-' . ( in_array( $opts['collage_tall'] ?? '', array( 's', 'l' ), true ) ? $opts['collage_tall'] : 'm' );
		return $is;
	},
	'sizes' => '(max-width: 600px) 86vw, (max-width: 1024px) 60vw, 45vw',
	'looks' => array( 'simple', 'framed', 'museum', 'rounded', 'dark', 'midnight', 'cinema', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'art'      => array(
		array( 0, 12, 20, 30, 0, 0.45 ),
		array( 38, 6, 30, 26, 0, 0.6 ),
		array( 16, 22, 28, 32 ),
		array( 62, 22, 22, 32, 0, 0.85 ),
		array( 80, 10, 16, 24, 0, 0.45 ),
	),
);
