<?php
/**
 * The Curtains layout of Taselo Gallery: what it is for the panel and the rest of the plugin. It is always on.
 * Its script and style, if it has them, are curtains.js and curtains.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label' => __( 'Curtains', 'taselo-gallery' ),
	'family' => 'moving', // its group in the panel
	'order' => 155, // its place, among the layouts of add-ons too
	'is'    => array( 'own_caption', 'no_enter', 'no_shadow', 'no_shop', 'no_spots' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen (on phones it changes its shape: see its css and js)
	'off'   => array( 'hover' => array( 'lift', 'tilt' ) ),
	// Its own values and data: photos in a row, and the height of a row.
	'sheet'    => static function ( array $is, array $opts ): array {
		$is['vars']['--tsl-strips'] = (int) $opts['strips'];
		if ( 'screen' === ( $opts['blind_screen'] ?? 'set' ) ) {
			$is['vars']['--tsl-blind']      = 'max(200px, calc(var(--tsl-screen, 100svh) - 2 * var(--tsl-around, 0px)))'; // each row as tall as the screen; on a short one, strips that can still be seen
			$is['vars']['--tsl-blind-most'] = '100'; // no cap: the screen, and never less than 240px
		} else {
			$is['vars']['--tsl-blind'] = (int) $opts['blind_height'] . 'px';
		}
		$is['data']['strips'] = (int) $opts['strips'];
		return $is;
	},
	'sizes'    => '(max-width: 600px) 100vw, 60vw', // how wide its photos are on the page
	// Its own settings in the panel, after the space between the photos.
	'options' => static function ( array $is ): array {
		$size = $is['size'];
		return array(
			array(
				'gap_mobile',
				array( 'key' => 'strips', 'type' => 'range', 'label' => __( 'Photos in a row', 'taselo-gallery' ), 'panel' => $size, 'min' => 3, 'max' => 12, 'default' => 7, 'show_if' => array( 'layout', array( 'curtains' ) ) ),
				array( 'key' => 'blind_screen', 'type' => 'segmented', 'label' => __( 'Height', 'taselo-gallery' ), 'panel' => $size, 'choices' => array( 'screen' => __( 'The whole screen', 'taselo-gallery' ), 'set' => __( 'Set it', 'taselo-gallery' ) ), 'default' => 'set', 'show_if' => array( 'layout', array( 'curtains' ) ) ),
				array( 'key' => 'blind_height', 'type' => 'range', 'label' => __( 'Height in pixels', 'taselo-gallery' ), 'panel' => $size, 'min' => 240, 'max' => 800, 'step' => 10, 'unit' => 'px', 'default' => 460, 'show_if' => array( 'all', array( array( 'layout', array( 'curtains' ) ), array( 'blind_screen', array( 'set' ) ) ) ) ),
			),
		);
	},
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'seamless', 'dark', 'midnight', 'bw', 'noir', 'vintage', 'terracotta', 'nordic', 'pop' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 6, 6, 8, 48, 0, 0.6 ),
		array( 17, 6, 8, 48, 0, 0.6 ),
		array( 28, 6, 40, 48 ),
		array( 71, 6, 8, 48, 0, 0.6 ),
		array( 82, 6, 8, 48, 0, 0.6 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'Narrow strips of photo: the one that is touched opens.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'Your photos', 'taselo-gallery' ), 'text' => __( 'Upright photos, or with the subject in the middle, read best in a strip. Drag them in order.', 'taselo-gallery' ) ),
		array( 'at' => 'control:strips', 'title' => __( 'How many in a row', 'taselo-gallery' ), 'text' => __( 'Fewer strips are wider: easier to understand before they open.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'Try it', 'taselo-gallery' ), 'text' => __( 'Go over a strip with the mouse: it opens, and the others make room.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
