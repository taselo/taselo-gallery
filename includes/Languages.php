<?php
/**
 * Sites in more than one language, with WPML or Polylang.
 *
 * The words of a gallery (its title and short text, the texts between the photos, the captions of
 * its videos, the names of its categories, the names in an album, the links) are strings of that
 * plugin: they appear in WPML → String Translation and in Polylang → Languages → Translations, in
 * the group "Taselo Gallery". On the site each language shows its own; a word with no translation
 * stays as it was written. The texts of the photos (alt text, caption, title, description) come
 * from the translation of the photo in the media library, when there is one.
 *
 * The panel always shows the words as they were written.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Languages {

	public const GROUP = 'Taselo Gallery';

	/** The language a request for the next part of a gallery is in. */
	private const ASKED = 'tsl_lang';

	/** What has been told to WPML: so it is told again only when something changes. */
	private const TOLD = 'taselo_gallery_words_told';

	public static function register(): void {
		if ( '' === self::which() ) {
			return;
		}
		add_filter( 'taselo_gallery_view_data', array( self::class, 'view' ), 90, 2 );
		/** The same for a gallery shown inside another one (an album). */
		add_filter( 'taselo_gallery_in_language', array( self::class, 'view' ), 10, 2 );
		add_filter( 'taselo_gallery_photo', array( self::class, 'photo' ), 1, 2 );
		add_filter( 'taselo_gallery_part_url', array( self::class, 'part_url' ) );
		add_action( 'admin_init', array( self::class, 'admin' ) );
		add_action( 'update_option_taselo_gallery_data', array( self::class, 'saved' ), 10, 2 );
		add_action( 'add_option_taselo_gallery_data', static fn( $name, $value ) => self::saved( array(), $value ), 10, 2 );
	}

	/** 'polylang', 'wpml' or '' when the site has one language. */
	public static function which(): string {
		if ( function_exists( 'pll_register_string' ) && function_exists( 'pll_translate_string' ) && function_exists( 'pll_current_language' ) ) {
			return 'polylang'; // Polylang first: it can answer to some WPML names too.
		}
		return defined( 'ICL_SITEPRESS_VERSION' ) ? 'wpml' : '';
	}

	/** @return string[] The codes of the languages of the site. */
	private static function languages(): array {
		if ( 'polylang' === self::which() ) {
			return function_exists( 'pll_languages_list' ) ? array_map( 'strval', (array) pll_languages_list( array( 'fields' => 'slug' ) ) ) : array();
		}
		return array_map( 'strval', array_keys( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WPML, which answers it.
	}

	private static function main(): string {
		if ( 'polylang' === self::which() ) {
			return function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'slug' ) : '';
		}
		return (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WPML, which answers it.
	}

	/** The language of the page being shown; for the next part of a gallery, the one of its page. */
	public static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a language among the site's ones.
		$asked = defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_GET[ self::ASKED ] ) ? sanitize_key( wp_unslash( $_GET[ self::ASKED ] ) ) : '';
		if ( '' !== $asked && in_array( $asked, self::languages(), true ) ) {
			return $asked;
		}
		if ( 'polylang' === self::which() ) {
			return (string) pll_current_language( 'slug' );
		}
		$lang = (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WPML, which answers it.
		return 'all' === $lang ? '' : $lang;
	}

	/**
	 * Every word of a gallery that can be translated, given to $fn( $what, $value ), which returns
	 * what to put in its place. $what names it inside the gallery, and does not change when the
	 * gallery is reordered or renamed.
	 *
	 * @param callable(string, string): string $fn
	 */
	public static function walk( array $data, callable $fn ): array {
		$do = static function ( mixed $value, string $what ) use ( $fn ): mixed {
			return is_string( $value ) && '' !== trim( $value ) ? (string) $fn( $what, $value ) : $value;
		};
		foreach ( array( 'heading', 'intro', 'filter_all', 'more_label' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$data[ $key ] = $do( $data[ $key ], $key );
			}
		}
		foreach ( (array) ( $data['items'] ?? array() ) as $i => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$kind = (string) ( $item['kind'] ?? '' );
			if ( 'photo' === $kind ) {
				continue; // Its words are in the media library.
			}
			$key = Items::key( $item );
			if ( 'text' === $kind ) {
				foreach ( array( 'title', 'text', 'button', 'link' ) as $part ) {
					if ( isset( $item[ $part ] ) ) {
						$item[ $part ] = $do( $item[ $part ], $key . ' ' . $part );
					}
				}
			} else {
				if ( isset( $item['caption'] ) ) {
					$item['caption'] = $do( $item['caption'], $key . ' caption' );
				}
				foreach ( array( 'title', 'text' ) as $part ) {
					if ( isset( $item['words'][ $part ] ) ) {
						$item['words'][ $part ] = $do( $item['words'][ $part ], $key . ' ' . $part );
					}
				}
			}
			$data['items'][ $i ] = $item;
		}
		foreach ( (array) ( $data['links'] ?? array() ) as $id => $link ) {
			if ( is_array( $link ) && isset( $link['url'] ) ) {
				$data['links'][ $id ]['url'] = $do( $link['url'], 'i' . $id . ' link' );
			}
		}
		foreach ( (array) ( $data['categories'] ?? array() ) as $i => $category ) {
			if ( is_array( $category ) && isset( $category['name'], $category['id'] ) ) {
				$data['categories'][ $i ]['name'] = $do( $category['name'], 'category ' . $category['id'] );
			}
		}
		foreach ( (array) ( $data['entries'] ?? array() ) as $id => $entry ) {
			foreach ( array( 'name', 'caption' ) as $part ) {
				if ( is_array( $entry ) && isset( $entry[ $part ] ) ) {
					$data['entries'][ $id ][ $part ] = $do( $entry[ $part ], 'album ' . $id . ' ' . $part );
				}
			}
		}
		/** The words an add-on keeps in a gallery: $do( $value, $what ) gives each back translated. */
		return (array) apply_filters( 'taselo_gallery_words', $data, $do );
	}

	/** @return array<string, string> What => words, for one gallery. */
	public static function words( array $data ): array {
		$out = array();
		self::walk(
			$data,
			static function ( string $what, string $value ) use ( &$out ): string {
				$out[ $what ] = $value;
				return $value;
			}
		);
		return $out;
	}

	/** A gallery in the language of the page. */
	public static function view( array $data, string $id = '' ): array {
		$lang = self::current();
		if ( '' === $lang || $lang === self::main() || '' === $id ) {
			return $data;
		}
		$wpml = 'wpml' === self::which();
		$data = self::walk(
			$data,
			static fn( string $what, string $value ): string => $wpml
				? (string) apply_filters( 'wpml_translate_single_string', $value, self::GROUP, self::name( $id, $what ), $lang ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WPML, which answers it.
				: (string) pll_translate_string( $value, $lang )
		);
		$data['_lang'] = $lang;
		return $data;
	}

	/** The texts of a photo from its translation in the media library. */
	public static function photo( array $image, array $data ): array {
		$lang = (string) ( $data['_lang'] ?? '' );
		$id   = (int) ( $image['id'] ?? 0 );
		if ( '' === $lang || ! $id ) {
			return $image;
		}
		$other = 'polylang' === self::which()
			? ( function_exists( 'pll_get_post' ) ? (int) pll_get_post( $id, $lang ) : 0 )
			: (int) apply_filters( 'wpml_object_id', $id, 'attachment', false, $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WPML, which answers it.
		if ( ! $other || $other === $id || 'attachment' !== get_post_type( $other ) ) {
			return $image;
		}
		return array_replace(
			$image,
			array(
				'alt'     => (string) get_post_meta( $other, '_wp_attachment_image_alt', true ),
				'caption' => Plugin::words( (string) wp_get_attachment_caption( $other ) ),
				'title'   => Plugin::words( (string) get_the_title( $other ) ),
				'text'    => Plugin::words( (string) get_post_field( 'post_content', $other ) ),
			)
		);
	}

	/** The next parts of a gallery come in the language of its page. */
	public static function part_url( string $url ): string {
		$lang = self::current();
		return '' !== $lang ? add_query_arg( self::ASKED, $lang, $url ) : $url;
	}

	/** How WPML knows a word: by its gallery and its place there, never by the words themselves. */
	private static function name( string $id, string $what ): string {
		return $id . ' · ' . $what;
	}

	/** WPML: the words of the galleries that changed. */
	public static function saved( mixed $before, mixed $after ): void {
		if ( 'wpml' !== self::which() || ! is_array( $after ) ) {
			return;
		}
		$old = is_array( $before ) ? (array) ( $before['collections'] ?? array() ) : array();
		foreach ( (array) ( $after['collections'] ?? array() ) as $id => $one ) {
			$data = (array) ( $one['data'] ?? array() );
			if ( ( $old[ $id ]['data'] ?? null ) !== $data ) {
				self::tell( (string) $id, $data );
			}
		}
	}

	private static function tell( string $id, array $data ): void {
		foreach ( self::words( $data ) as $what => $value ) {
			do_action( 'wpml_register_single_string', self::GROUP, self::name( $id, $what ), $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WPML, which answers it.
		}
	}

	/**
	 * In the admin: Polylang lists the words that are registered while its page is open; WPML keeps
	 * them, so it is told about every gallery once (and again after an update of Taselo Gallery).
	 */
	public static function admin(): void {
		$plugin = Plugin::instance();
		if ( 'polylang' === self::which() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides when to list the words.
			if ( 'mlang_strings' !== ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) ) {
				return;
			}
			foreach ( $plugin->store()->collections() as $id => $name ) {
				foreach ( self::words( $plugin->store()->data( (string) $id ) ) as $what => $value ) {
					pll_register_string( $name . ' · ' . $what, $value, self::GROUP, str_contains( $value, "\n" ) );
				}
			}
			return;
		}
		$version = (string) $plugin->get( 'version' );
		if ( get_option( self::TOLD ) === $version ) {
			return;
		}
		foreach ( array_keys( $plugin->store()->collections() ) as $id ) {
			self::tell( (string) $id, $plugin->store()->data( (string) $id ) );
		}
		update_option( self::TOLD, $version, false );
	}
}
