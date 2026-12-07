<?php
/**
 * A gallery with a password: visitors see a form in its place, and the photos once they write it.
 *
 * As WordPress does for the pages with a password: the form goes to wp-admin/admin-post.php, which keeps
 * a cookie for ten days. The cookie holds a hash of the gallery and its password, never the password, so a
 * new password asks again. Its name begins with wp-postpass_, which the caches of pages already know: they
 * do not keep a page for who has it. Who looks after the galleries sees them, with a note.
 *
 * What a protected gallery leaves nowhere: the next parts of it, the sitemaps, the photos of an album shown
 * together, what anyone can read at taselo/v1/gallery, and the gallery WordPress keeps in a page when the
 * plugin is switched off.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Lock {

	private const ACTION = 'taselo_gallery_lock';

	/** Days the password is remembered, as WordPress does for pages. */
	private const DAYS = 10;

	public static function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'open_it' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'open_it' ) );
	}

	/** The password of a gallery as saved: plain words, as WordPress keeps the password of a page. */
	public static function clean( mixed $password ): string {
		$password = is_string( $password ) ? trim( (string) preg_replace( '/[\x00-\x1F\x7F]/u', '', $password ) ) : '';
		return mb_substr( $password, 0, 100 );
	}

	public static function has( array $data ): bool {
		return '' !== (string) ( $data['password'] ?? '' );
	}

	/** Whether this visitor sees the photos: no password, the right one written before, or who looks after the galleries. */
	public static function open( string $id, array $data ): bool {
		if ( ! self::has( $data ) || current_user_can( Plugin::instance()->capability() ) ) {
			return true;
		}
		$given = isset( $_COOKIE[ self::cookie( $id ) ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::cookie( $id ) ] ) ) : '';
		return '' !== $given && hash_equals( self::key( $id, (string) $data['password'] ), $given );
	}

	private static function cookie( string $id ): string {
		return 'wp-postpass_tslg_' . substr( md5( $id ), 0, 12 );
	}

	private static function key( string $id, string $password ): string {
		return wp_hash( $id . '|' . $password );
	}

	/** In the place of the photos: the form. */
	public static function form( string $id, array $opts ): string {
		$wrong = isset( $_GET['tslg-wrong'] ) && sanitize_key( wp_unslash( $_GET['tslg-wrong'] ) ) === sanitize_key( $id ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which message to show.
		$field = wp_unique_id( 'tslg-pass-' );
		$back  = remove_query_arg( 'tslg-wrong', wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by wp_validate_redirect() where it is used.
		$tag   = in_array( $opts['heading_tag'] ?? '', array( 'h2', 'h3', 'h4', 'p' ), true ) ? (string) $opts['heading_tag'] : 'h2';
		$title = '' !== (string) ( $opts['heading'] ?? '' ) ? '<' . $tag . ' class="tsl-gal__lock-title">' . esc_html( (string) $opts['heading'] ) . '</' . $tag . '>' : '';
		return '<form class="tsl-gal__lock" id="tslg-lock-' . esc_attr( $id ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. $title
			. '<p class="tsl-gal__lock-text"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>' . esc_html__( 'This gallery has a password. Write it to see the photos.', 'taselo-gallery' ) . '</p>'
			. ( $wrong ? '<p class="tsl-gal__lock-wrong" id="' . esc_attr( $field ) . '-wrong" role="alert">' . esc_html__( 'That is not the password. Try again.', 'taselo-gallery' ) . '</p>' : '' )
			. '<div class="tsl-gal__lock-row">'
			. '<label class="tsl-gal__lock-label" for="' . esc_attr( $field ) . '">' . esc_html__( 'Password', 'taselo-gallery' ) . '</label>'
			. '<input class="tsl-gal__lock-input" type="password" id="' . esc_attr( $field ) . '" name="password" autocomplete="off" required' . ( $wrong ? ' aria-describedby="' . esc_attr( $field ) . '-wrong"' : '' ) . '>'
			. '<button class="tsl-gal__lock-btn" type="submit">' . esc_html__( 'See the photos', 'taselo-gallery' ) . '</button>'
			. '</div>'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="gallery" value="' . esc_attr( $id ) . '">'
			. '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">'
			. ( '' !== (string) ( $opts['_anchor'] ?? '' ) ? '<input type="hidden" name="anchor" value="' . esc_attr( (string) $opts['_anchor'] ) . '">' : '' )
			. '</form>';
	}

	/** Over the photos, for who looks after the galleries: visitors do not see them yet. */
	public static function note(): string {
		return '<p class="tsl-gal__lock-note">' . esc_html__( 'This gallery has a password: visitors write it to see the photos. You see them because you can change the gallery.', 'taselo-gallery' ) . '</p>';
	}

	/**
	 * The form has been sent: the cookie if the password is right, then back to the page. No nonce, as for
	 * the pages of WordPress: a page kept by a cache would have an old one.
	 */
	public static function open_it(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- see above.
		$id    = isset( $_POST['gallery'] ) ? sanitize_text_field( wp_unslash( $_POST['gallery'] ) ) : '';
		$given = isset( $_POST['password'] ) ? self::clean( wp_unslash( $_POST['password'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password: compared, never shown.
		$path  = isset( $_POST['back'] ) ? '/' . ltrim( (string) wp_unslash( $_POST['back'] ), '/' ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() and wp_validate_redirect() below.
		$back  = wp_validate_redirect( esc_url_raw( (string) preg_replace( '~^(https?://[^/]+).*$~', '$1', home_url() ) . $path ), home_url( '/' ) ); // the page it came from, on this site
		$at    = isset( $_POST['anchor'] ) ? sanitize_html_class( wp_unslash( $_POST['anchor'] ) ) : ''; // in an album: the address that opens the gallery
		// phpcs:enable
		$store = Plugin::instance()->store();
		$data  = isset( $store->collections()[ $id ] ) ? $store->data( $id ) : array();
		if ( self::has( $data ) && '' !== $given && hash_equals( (string) $data['password'], $given ) ) {
			setcookie(
				self::cookie( $id ),
				self::key( $id, $given ),
				array(
					'expires'  => time() + self::DAYS * DAY_IN_SECONDS,
					'path'     => COOKIEPATH,
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$to = $back . '#' . ( '' !== $at ? $at : 'tslg-' . rawurlencode( $id ) );
		} else {
			$to = add_query_arg( 'tslg-wrong', rawurlencode( $id ), $back ) . '#' . ( '' !== $at ? $at : 'tslg-lock-' . rawurlencode( $id ) );
		}
		nocache_headers();
		wp_safe_redirect( $to, 303 );
		exit;
	}
}
