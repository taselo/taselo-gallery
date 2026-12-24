<?php
/**
 * The Book layout of Taselo Gallery: what it is for the panel and the rest of the plugin. Its pages are photos, or
 * those of a PDF (Pdf.php). Its script and style are book.js and book.css in this folder.
 *
 * @package Taselo\Gallery
 */

defined( 'ABSPATH' ) || exit;

return array(
	'label'  => __( 'Book', 'taselo-gallery' ),
	'family' => 'moving', // its group in the panel
	'order'  => 158, // its place, among the layouts of add-ons too
	'is'     => array( 'buttons', 'sideways', 'arrows', 'shape', 'own_caption', 'no_enter', 'no_gap', 'no_shadow', 'print_caption', 'hand', 'no_shop', 'no_spots' ),
	'devices' => array( 'computer', 'tablet', 'phone' ), // where it can be chosen (on phones it changes its shape: see its css and js)
	'words'  => array( 'ratio' => __( 'Shape of the pages', 'taselo-gallery' ), 'fit' => __( 'Photos in the pages', 'taselo-gallery' ) ), // its own words for some settings
	'sizes'    => '(max-width: 600px) 90vw, 45vw', // how wide its photos are on the page
	// As tall as the screen, or a height in pixels.
	'sheet'    => static function ( array $is, array $opts ): array {
		$whole = 'screen' === ( $opts['book_screen'] ?? 'screen' );
		if ( $whole ) {
			$is['classes'][] = 'tsl-gal--screen';
		}
		// The way its pages are read: as the site, or the other way (a book in Arabic or Hebrew on a site in English).
		if ( in_array( $opts['book_read'] ?? 'site', array( 'rtl', 'ltr' ), true ) ) {
			$is['classes'][] = 'tsl-gal--read-' . $opts['book_read'];
		}
		$is['vars']['--tsl-book'] = $whole ? 'calc(var(--tsl-tall) - 24px)' : (int) $opts['book_height'] . 'px';
		return $is;
	},
	// Its own settings in the panel, each after the one named first.
	'options' => static function ( array $is ): array {
		$size = $is['size'];
		return array(
			array(
				'pause_place',
				array( 'key' => 'book_read', 'type' => 'segmented', 'label' => __( 'Reading', 'taselo-gallery' ), 'help' => __( 'Right to left for Arabic, Hebrew, Persian or a manga: the first page is on the right.', 'taselo-gallery' ), 'panel' => $size, 'choices' => array( 'site' => __( 'As the site', 'taselo-gallery' ), 'ltr' => __( 'Left to right', 'taselo-gallery' ), 'rtl' => __( 'Right to left', 'taselo-gallery' ) ), 'default' => 'site', 'show_if' => array( 'layout', array( 'book' ) ) ),
				array( 'key' => 'book_screen', 'type' => 'segmented', 'label' => __( 'Height', 'taselo-gallery' ), 'panel' => $size, 'choices' => array( 'screen' => __( 'The whole screen', 'taselo-gallery' ), 'set' => __( 'Set it', 'taselo-gallery' ) ), 'default' => 'screen', 'show_if' => array( 'layout', array( 'book' ) ) ),
				array( 'key' => 'book_height', 'type' => 'range', 'label' => __( 'Height in pixels', 'taselo-gallery' ), 'panel' => $size, 'min' => 320, 'max' => 900, 'step' => 20, 'unit' => 'px', 'default' => 560, 'show_if' => array( 'all', array( array( 'layout', array( 'book' ) ), array( 'book_screen', array( 'set' ) ) ) ) ),
			),
		);
	},
	// Its small drawing in the panel: places of a 96 × 60 box, [ x, y, width, height, turn, opacity ], or a shape.
	'looks' => array( 'simple', 'museum', 'dark', 'midnight', 'bw', 'noir', 'vintage', 'terracotta', 'nordic' ), // its quick styles in the panel (Plugin::looks), from the first
	'art'      => array(
		array( 12, 8, 35, 44, -6 ),
		array( 49, 8, 35, 44 ),
	),
	// How it is filled, and its guide in the panel. at: where each step is (tsl-editor.js: guidePlace).
	'fill'  => __( 'A book whose pages turn: photos, or the pages of a PDF.', 'taselo-gallery' ),
	'guide' => array(
		array( 'at' => 'add', 'title' => __( 'Photos or a PDF', 'taselo-gallery' ), 'text' => __( 'Add your photos, one for each page, or a PDF: its pages come in by themselves.', 'taselo-gallery' ) ),
		array( 'at' => 'items', 'title' => __( 'The pages in order', 'taselo-gallery' ), 'text' => __( 'The first one is the cover. Drag a page to move it.', 'taselo-gallery' ) ),
		array( 'at' => 'control:book_read', 'title' => __( 'Which way it opens', 'taselo-gallery' ), 'text' => __( 'From left to right, or from right to left, as in Arabic or in a manga.', 'taselo-gallery' ) ),
		array( 'at' => 'preview', 'title' => __( 'Turn a page', 'taselo-gallery' ), 'text' => __( 'Drag a corner, or use the arrows: this is what visitors do.', 'taselo-gallery' ) ),
	),
	// End of the guide.
);
