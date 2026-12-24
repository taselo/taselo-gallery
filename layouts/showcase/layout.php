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
	'style'  => 'showcase_first', // the option that chooses the style: this one, or layouts/wide
	'options' => static fn( array $is ): array => array(
		array(
			'layout', // the first of its options
			array( 'key' => 'showcase_first', 'type' => 'select', 'ui' => 'styles', 'label' => __( 'The first photo', 'taselo-gallery' ), 'panel' => $is['size'], 'choices' => array( 'showcase' => __( 'Two beside it', 'taselo-gallery' ), 'wide' => __( 'Full width', 'taselo-gallery' ) ), 'default' => 'showcase', 'show_if' => array( 'layout', array( 'showcase', 'wide' ) ) ),
		),
	),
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
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'One large photo first, then the others.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'items', 'title' => __( 'Choose the first one', 'taselo-gallery' ), 'text' => __( 'The first photo is the large one. Drag your best photo to the first place.', 'taselo-gallery' ) ),
		array( 'at' => 'control:showcase_first', 'title' => __( 'How it shows', 'taselo-gallery' ), 'text' => __( 'With two photos beside it, or as wide as the gallery.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'See it', 'taselo-gallery' ), 'text' => __( 'This is how visitors see it. The buttons at the top show it on a tablet and on a phone.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
