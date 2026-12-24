<?php
/**
 * A PDF in a gallery, as a book. The browser of who makes the gallery turns its pages into pictures (assets/pdf,
 * loaded only in the panel), which go in the media library as photos: visitors load no reader of PDFs. What a page
 * says is kept with its picture, and is in the page of the site for search engines and screen readers.
 *
 * The Book (layouts/book) is its layout. Several PDFs in a gallery are read one after the other, as one book.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Pdf {

	/** The most books a gallery may hold. */
	private const BOOKS = 24;

	/** The most pages of one book. */
	public const MOST = 200;

	/** The smaller copies of a page: the browser makes them, as it makes the page. */
	private const SIZES = array( 'thumbnail', 'medium', 'medium_large', '1536x1536', '2048x2048' ); // 2048: a page of small print, larger, has a copy between its own size and 1536

	/** What a page says, on its picture. */
	public const TEXT = '_taselo_page_text';

	public static function register(): void {
		add_filter( 'taselo_gallery_clean', array( self::class, 'clean' ), 18, 3 );
		add_filter( 'taselo_gallery_public_data', static fn( array $data ): array => array_diff_key( $data, array( 'pdf' => 1, 'pdfs' => 1 ) ), 21 );
		add_filter( 'taselo_gallery_moved', array( self::class, 'moved' ), 10, 2 );
		add_filter( 'taselo_gallery_view_opts', array( self::class, 'opts' ), 10, 2 );
		add_filter( 'taselo_gallery_tile_html', array( self::class, 'tile' ), 20, 3 );
		add_filter( 'taselo_gallery_under', array( self::class, 'under' ), 10, 3 );
		add_filter( 'taselo_gallery_visitor_strings', array( self::class, 'strings' ) );
		add_filter( 'intermediate_image_sizes_advanced', array( self::class, 'no_sizes' ), 99 );
		add_filter( 'big_image_size_threshold', array( self::class, 'whole' ), 99 );
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'sizes' ), 5, 2 );
		add_filter( 'taselo_gallery_panel', array( self::class, 'panel' ), 14 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ), 20 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** The PDFs of a gallery, each a book; what was saved when a gallery had one is the first. */
	private static function books( array $data ): array {
		$list = is_array( $data['pdfs'] ?? null ) ? $data['pdfs'] : array( $data['pdf'] ?? null );
		return array_slice( array_values( array_filter( $list, 'is_array' ) ), 0, self::BOOKS );
	}

	/** What a book is called in the links to it (#book-12-5): the first of its pages when it was made. It stays when the PDF is replaced. */
	public static function key( array $pdf ): int {
		$pages = array_filter( array_map( 'absint', array_filter( (array) ( $pdf['pages'] ?? array() ), 'is_scalar' ) ) );
		return absint( $pdf['key'] ?? 0 ) ?: ( $pages ? min( $pages ) : 0 );
	}

	/** Each PDF: its name, its file when visitors may download it, and which photos are its pages. */
	public static function clean( array $out, array $data, array $ids ): array {
		$ids  = array_map( 'absint', $ids );
		$list = array();
		$mine = array(); // a page is of one book
		$keys = array();
		foreach ( self::books( $data ) as $pdf ) {
			$pages = array_map( 'absint', array_filter( (array) ( $pdf['pages'] ?? array() ), 'is_scalar' ) );
			$pages = array_values( array_unique( array_diff( array_intersect( $ids, $pages ), $mine ) ) ); // in the order of the gallery: the first is the cover
			if ( ! $pages ) {
				continue;
			}
			$mine   = array_merge( $mine, $pages );
			$file   = absint( $pdf['file'] ?? 0 );
			$file   = $file && 'application/pdf' === get_post_mime_type( $file ) ? $file : 0;
			$key    = self::key( $pdf );
			$key    = in_array( $key, $keys, true ) ? min( $pages ) : $key;
			$keys[] = $key;
			$list[] = array(
				'key'      => $key,
				'name'     => mb_substr( sanitize_text_field( is_scalar( $pdf['name'] ?? null ) ? (string) $pdf['name'] : '' ), 0, 120 ),
				'file'     => $file,
				'download' => $file && ! empty( $pdf['download'] ),
				'renamed'  => ! empty( $pdf['renamed'] ), // a name given by hand stays when the PDF is replaced
				'pages'    => $pages,
			);
		}
		usort( $list, static fn( array $a, array $b ): int => array_search( $a['pages'][0], $ids, true ) <=> array_search( $b['pages'][0], $ids, true ) ); // as they are on the wall
		// Said to be none, not left out: what is missing would be kept as it was (Plugin::kept()).
		if ( $list || array_key_exists( 'pdf', $data ) || array_key_exists( 'pdfs', $data ) ) {
			$out['pdf']  = null;
			$out['pdfs'] = $list ? $list : null;
		}
		return $out;
	}

	/** A gallery that comes from another site: its pages have other numbers here. The files of its PDFs do not come. */
	public static function moved( array $data, callable $id ): array {
		$list = array();
		foreach ( self::books( $data ) as $pdf ) {
			$list[] = array( 'key' => 0, 'file' => 0, 'download' => false, 'pages' => array_values( array_filter( array_map( $id, (array) ( $pdf['pages'] ?? array() ) ) ) ) ) + $pdf;
		}
		$data['pdf']  = null;
		$data['pdfs'] = $list ? $list : null;
		return $data;
	}

	/** What the page of the site needs of them. The pages of a book keep their order, whatever that of the gallery is. */
	public static function opts( array $opts, array $data ): array {
		$books = self::books( $data );
		if ( $books && 'book' === ( $opts['layout'] ?? '' ) ) {
			$opts['order'] = 'manual';
		} elseif ( $books && self::all_pages( $data, $books ) ) {
			// Pages of a PDF in another layout are shown whole: a tile of another shape would cut their words.
			$opts['ratio'] = 'original';
		}
		return array( '_pdfs' => $books ) + $opts;
	}

	/** Whether every photo of the gallery is a page of one of its PDFs. */
	private static function all_pages( array $data, array $books ): bool {
		$photos = Items::photos( $data );
		$pages  = array();
		foreach ( $books as $pdf ) {
			$pages = array_merge( $pages, array_map( 'absint', (array) ( $pdf['pages'] ?? array() ) ) );
		}
		return $photos && ! array_diff( $photos, $pages );
	}

	/** Which book a photo is a page of; null when it is of none. */
	private static function book_of( array $opts, int $id ): ?int {
		foreach ( (array) ( $opts['_pdfs'] ?? array() ) as $n => $pdf ) {
			if ( in_array( $id, array_map( 'absint', (array) ( $pdf['pages'] ?? array() ) ), true ) ) {
				return (int) $n;
			}
		}
		return null;
	}

	/** A page fills its sheet of paper, with no margin; its words come after its picture. */
	public static function tile( string $html, array $tile, array $opts ): string {
		$id   = absint( $tile['image']['id'] ?? 0 );
		$book = $id ? self::book_of( $opts, $id ) : null;
		if ( null === $book ) {
			return $html;
		}
		$html = (string) preg_replace( '#class="tsl-gal__item\b#', 'data-book="' . $book . '" $0 tsl-gal__item--page', $html, 1 );
		$text = trim( (string) get_post_meta( $id, self::TEXT, true ) );
		// Square brackets are written as codes, so that the words of a page are never read as a shortcode.
		return '' === $text ? $html : (string) preg_replace_callback( '#</figure></li>$#', static fn(): string => '<div class="tsl-gal__page-text">' . str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $text ) ) . '</div></figure></li>', $html, 1 );
	}

	/** Under a book: its buttons, that book.js makes, and the PDF to download. */
	public static function under( string $html, array $tiles, array $opts ): string {
		$books = (array) ( $opts['_pdfs'] ?? array() );
		if ( 'book' !== ( $opts['layout'] ?? '' ) || ! $books ) {
			return $html;
		}
		$links = '';
		foreach ( $books as $n => $pdf ) {
			$url = ! empty( $pdf['download'] ) ? (string) wp_get_attachment_url( absint( $pdf['file'] ?? 0 ) ) : '';
			if ( '' !== $url ) {
				$name = (string) ( $pdf['name'] ?? '' );
				/* translators: %s: the name of a PDF. */
				$label  = count( $books ) > 1 && '' !== $name ? sprintf( __( 'Download %s', 'taselo-gallery' ), $name ) : __( 'Download PDF', 'taselo-gallery' ); // which of them it is
				$links .= '<a class="tsl-gal__pdf-btn" data-book="' . (int) $n . '" href="' . esc_url( $url ) . '" download><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 4v11M7.5 11L12 15.5 16.5 11M5 20h14"/></svg><span>' . esc_html( $label ) . '</span></a>';
			}
		}
		return $html . '<div class="tsl-gal__pdf" data-keys="' . esc_attr( implode( ',', array_map( array( self::class, 'key' ), $books ) ) ) . '">' . $links . '</div>';
	}

	public static function strings( array $strings ): array {
		return $strings + array(
			/* translators: 1 and 2: the numbers of the two open pages of a book, 3: how many pages it has */
			'Pages %1$s and %2$s of %3$s' => __( 'Pages %1$s and %2$s of %3$s', 'taselo-gallery' ),
			/* translators: 1: the number of the open page of a book, 2: how many pages it has */
			'Page %1$s of %2$s' => __( 'Page %1$s of %2$s', 'taselo-gallery' ),
			'Open in the lightbox' => __( 'Open in the lightbox', 'taselo-gallery' ),
			'All the pages' => __( 'All the pages', 'taselo-gallery' ),
			'Full screen'   => __( 'Full screen', 'taselo-gallery' ),
			'Leave full screen' => __( 'Leave full screen', 'taselo-gallery' ),
			'Enlarge the page' => __( 'Enlarge the page', 'taselo-gallery' ),
			'Close'         => __( 'Close', 'taselo-gallery' ),
			'Copy the link to this page' => __( 'Copy the link to this page', 'taselo-gallery' ),
			'Share this page' => __( 'Share this page', 'taselo-gallery' ),
			'Link copied'   => __( 'Link copied', 'taselo-gallery' ),
			'The link is on your site' => __( 'The link is on your site', 'taselo-gallery' ),
		);
	}

	/** Its part of the panel's script comes before the panel. */
	public static function assets(): void {
		$panel = wp_scripts()->registered['taselo-gallery-editor'] ?? null;
		if ( $panel ) {
			$plugin = Plugin::instance();
			wp_register_script( 'taselo-gallery-pdf', $plugin->url( 'assets/js/tsl-pdf.js' ), array( 'wp-api-fetch' ), (string) $plugin->get( 'version' ), true );
			$panel->deps[] = 'taselo-gallery-pdf';
		}
	}

	public static function panel( array $panel ): array {
		if ( ! empty( $panel['canUpload'] ) ) {
			$panel['pdf'] = array(
				'reader' => Plugin::instance()->url( 'assets/pdf/' ),
				'most'   => self::MOST,
				'books'  => self::BOOKS,
				'sizes'  => (object) array_intersect_key( wp_get_registered_image_subsizes(), array_flip( self::SIZES ) ),
				'v'      => (string) Plugin::instance()->get( 'version' ),
			);
		}
		$panel['data']['pdfs'] = $panel['data']['pdfs'] ?? null;
		$panel['text']         = (array) ( $panel['text'] ?? array() ) + self::texts();
		return $panel;
	}

	/** The smaller copies that came with a page, by the name of their size: a file each. */
	private static function sent(): array {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- WordPress checks the upload they come with, and each of them (wp_handle_upload).
		$files = $_FILES['taselo_sizes'] ?? null;
		if ( ! isset( $_GET['taselo_page'] ) || ! is_array( $files ) || ! current_user_can( 'upload_files' ) ) {
			return array();
		}
		$out = array();
		foreach ( self::SIZES as $name ) {
			$one = array();
			foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $part ) {
				$one[ $part ] = is_array( $files[ $part ] ?? null ) ? $files[ $part ][ $name ] ?? null : null;
			}
			if ( is_string( $one['tmp_name'] ) && '' !== $one['tmp_name'] ) {
				$out[ $name ] = $one;
			}
		}
		return $out;
		// phpcs:enable
	}

	/** A page that comes with its smaller copies needs no others: making them is most of the time of an upload. */
	public static function no_sizes( $sizes ) {
		return self::sent() ? array() : $sizes;
	}

	/**
	 * A page of small print comes larger than WordPress keeps a photo (2560 pixels): it stays as it is, to be sharp
	 * in the lightbox, zoomed in. Its smaller copies came with it.
	 *
	 * @param int|false $most The long side WordPress makes a large photo.
	 * @return int|false
	 */
	public static function whole( $most ) {
		return self::sent() ? false : $most;
	}

	/** They go beside their page, as if WordPress had made them. */
	public static function sizes( $meta, $id ) {
		$sent = self::sent();
		$page = $sent ? (string) get_attached_file( $id ) : '';
		$type = (string) get_post_mime_type( $id );
		$ext  = array( 'image/jpeg' => 'jpg', 'image/webp' => 'webp' )[ $type ] ?? '';
		if ( '' === $page || '' === $ext || ! is_array( $meta ) || ! function_exists( 'wp_handle_upload' ) ) {
			return $meta;
		}
		foreach ( $sent as $name => $file ) {
			$is = is_uploaded_file( $file['tmp_name'] ) ? wp_getimagesize( $file['tmp_name'] ) : false;
			if ( ! $is || $is['mime'] !== $type || $is[0] > (int) ( $meta['width'] ?? 0 ) || $is[1] > (int) ( $meta['height'] ?? 0 ) ) {
				continue;
			}
			$to = wp_basename( (string) preg_replace( '/\.[^.]+$/', '', $page ) ) . '-' . $is[0] . 'x' . $is[1] . '.' . $ext;
			if ( file_exists( dirname( $page ) . '/' . $to ) ) {
				continue;
			}
			$file['name'] = $to;
			$here         = static fn( array $dir ): array => array_replace( $dir, array( 'path' => dirname( $page ) ) );
			add_filter( 'upload_dir', $here );
			$done = wp_handle_upload( $file, array( 'test_form' => false, 'mimes' => array( $ext => $type ), 'unique_filename_callback' => static fn(): string => $to ) );
			remove_filter( 'upload_dir', $here );
			if ( empty( $done['file'] ) ) {
				continue;
			}
			$meta['sizes'][ $name ] = array(
				'file'      => wp_basename( $done['file'] ),
				'width'     => $is[0],
				'height'    => $is[1],
				'mime-type' => $type,
				'filesize'  => (int) wp_filesize( $done['file'] ),
			);
		}
		// They are light already: the plugin does not go over them again.
		remove_filter( 'wp_generate_attachment_metadata', array( Lighter::class, 'arrived' ), 20 );
		update_post_meta( $id, '_taselo_light', 1 );
		return $meta;
	}

	public static function routes(): void {
		register_rest_route(
			'taselo/v1',
			'/gallery/pages',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'pages' ),
				'permission_callback' => static fn() => current_user_can( Plugin::instance()->capability() ) && current_user_can( 'upload_files' ),
				'args'                => array( 'pages' => array( 'type' => 'array', 'required' => true ) ),
			)
		);
	}

	/** The pages that have arrived: their names and what they say. */
	public static function pages( \WP_REST_Request $request ): \WP_REST_Response {
		$done = array();
		foreach ( array_slice( (array) $request->get_param( 'pages' ), 0, self::MOST ) as $page ) {
			$id = absint( is_array( $page ) ? $page['id'] ?? 0 : 0 );
			if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$name = mb_substr( sanitize_text_field( (string) ( $page['name'] ?? '' ) ), 0, 160 );
			$text = mb_substr( trim( sanitize_textarea_field( (string) ( $page['text'] ?? '' ) ) ), 0, 8000 );
			wp_update_post( array( 'ID' => $id, 'post_title' => wp_slash( $name ) ) );
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $name ) );
			update_post_meta( $id, self::TEXT, wp_slash( $text ) );
			/** What an add-on keeps of a page: what the panel says of it. */
			do_action( 'taselo_gallery_pdf_page', $id, $page );
			$done[] = $id;
		}
		return new \WP_REST_Response( array( 'done' => $done ) );
	}

	/** @return array<string, string> */
	private static function texts(): array {
		return array(
			'PDF' => __( 'PDF', 'taselo-gallery' ),
			'Add a PDF' => __( 'Add a PDF', 'taselo-gallery' ),
			'A PDF, as a book' => __( 'A PDF, as a book', 'taselo-gallery' ),
			'A catalogue, a brochure or a price list, with pages that turn.' => __( 'A catalogue, a brochure or a price list, with pages that turn.', 'taselo-gallery' ),
			'Add another PDF' => __( 'Add another PDF', 'taselo-gallery' ),
			'With more than one, visitors read them one after the other, as one book.' => __( 'With more than one, visitors read them one after the other, as one book.', 'taselo-gallery' ),
			/* translators: %d: a number of books. */
			'A gallery has up to %d books.' => __( 'A gallery has up to %d books.', 'taselo-gallery' ),
			'Remove the PDF' => __( 'Remove the PDF', 'taselo-gallery' ),
			'Choose a PDF' => __( 'Choose a PDF', 'taselo-gallery' ),
			'Or drop it here. Its pages become pictures.' => __( 'Or drop it here. Its pages become pictures.', 'taselo-gallery' ),
			'Reading the PDF…' => __( 'Reading the PDF…', 'taselo-gallery' ),
			'Click a page to leave it out, or to put it back.' => __( 'Click a page to leave it out, or to put it back.', 'taselo-gallery' ),
			/* translators: 1: how many pages are chosen, 2: how many there are. */
			'Pages chosen: %1$d of %2$d' => __( 'Pages chosen: %1$d of %2$d', 'taselo-gallery' ),
			/* translators: %d: a number of pages. */
			'A book has up to %d pages: leave one out to add another.' => __( 'A book has up to %d pages: leave one out to add another.', 'taselo-gallery' ),
			/* translators: %d: the number of a page. */
			'Page %d' => __( 'Page %d', 'taselo-gallery' ),
			/* translators: 1: the name of a PDF, 2: the number of a page. */
			'%1$s, page %2$d' => __( '%1$s, page %2$d', 'taselo-gallery' ),
			/* translators: %d: a number of pages. */
			'Add %d pages' => __( 'Add %d pages', 'taselo-gallery' ),
			'Visitors can download the PDF' => __( 'Visitors can download the PDF', 'taselo-gallery' ),
			'Cut the pages side by side in two' => __( 'Cut the pages side by side in two', 'taselo-gallery' ),
			'For a magazine saved as spreads: each wide page becomes two pages of the book. Leave it off for slides.' => __( 'For a magazine saved as spreads: each wide page becomes two pages of the book. Leave it off for slides.', 'taselo-gallery' ),
			'Name of the book' => __( 'Name of the book', 'taselo-gallery' ),
			'See the pages' => __( 'See the pages', 'taselo-gallery' ),
			'Drag the pages to put them in order. The first is the cover.' => __( 'Drag the pages to put them in order. The first is the cover.', 'taselo-gallery' ),
			/* translators: %s: the name of a book. */
			'Remove: %s' => __( 'Remove: %s', 'taselo-gallery' ),
			'Book removed. Its pages stay in the media library.' => __( 'Book removed. Its pages stay in the media library.', 'taselo-gallery' ),
			'Adds a button under the book. The file goes in your media library.' => __( 'Adds a button under the book. The file goes in your media library.', 'taselo-gallery' ),
			/* translators: 1: the page being made, 2: how many there are. */
			'Page %1$d of %2$d' => __( 'Page %1$d of %2$d', 'taselo-gallery' ),
			/* translators: %d: a number of pages. */
			'Pages added: %d' => __( 'Pages added: %d', 'taselo-gallery' ),
			/* translators: %d: a number of pages. */
			'Pages: %d' => __( 'Pages: %d', 'taselo-gallery' ),
			'Saving the PDF…' => __( 'Saving the PDF…', 'taselo-gallery' ),
			'The pages are in, but the PDF could not be uploaded, so it cannot be downloaded.' => __( 'The pages are in, but the PDF could not be uploaded, so it cannot be downloaded.', 'taselo-gallery' ),
			'This PDF has a password.' => __( 'This PDF has a password.', 'taselo-gallery' ),
			'That is not its password. Try again.' => __( 'That is not its password. Try again.', 'taselo-gallery' ),
			'Password of the PDF' => __( 'Password of the PDF', 'taselo-gallery' ),
			'Open' => __( 'Open', 'taselo-gallery' ),
			'It stays in this browser and is not saved. The pages of the book can be seen by everyone.' => __( 'It stays in this browser and is not saved. The pages of the book can be seen by everyone.', 'taselo-gallery' ),
			'Choose another PDF' => __( 'Choose another PDF', 'taselo-gallery' ),
			'This PDF has a password: who downloads it needs the password to open it.' => __( 'This PDF has a password: who downloads it needs the password to open it.', 'taselo-gallery' ),
			'This file could not be read as a PDF.' => __( 'This file could not be read as a PDF.', 'taselo-gallery' ),
			'Nothing was added: a page did not arrive. Try again.' => __( 'Nothing was added: a page did not arrive. Try again.', 'taselo-gallery' ),
			'A PDF goes in a gallery. Open one of this album, or create a new one.' => __( 'A PDF goes in a gallery. Open one of this album, or create a new one.', 'taselo-gallery' ),
			'All the pages' => __( 'All the pages', 'taselo-gallery' ),
		);
	}
}
