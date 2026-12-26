<?php
/**
 * Base class shared by every Taselo plugin.
 *
 * The build copies this folder into each plugin as `framework/` and rewrites the
 * namespace `Taselo\Framework` to `Taselo\<Product>\Framework`, so two Taselo
 * plugins with different framework versions can be active at the same time.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

abstract class Plugin {

	/** @var array<string, static> */
	private static array $instances = array();

	private ?Store $store = null;

	public static function instance(): static {
		return self::$instances[ static::class ] ??= new static();
	}

	/**
	 * Product configuration.
	 *
	 * Keys:
	 * - slug, name, short, short_name, description, version, file, color, color_text, schema, defaults
	 * - rest        false = no public REST endpoint (admin-only settings)
	 * - block       false = no block, shortcode or web component
	 * - collections array{singular: string, plural: string, new: string, name: string} = the user can create several
	 *               (several galleries, menus…), each chosen per block. Omit for one only.
	 * - strict      true = a block whose collection no longer exists shows nothing, instead of the first one
	 * - capability  who may use the panel (default manage_options)
	 * - attributes  extra block attributes, name => type
	 * - editor      true = the product has an editor of its own, on the whole window, see editor_data()
	 * - block_texts the words of the block's sidebar that are its own (English => words), see Block::block_data()
	 * - options     the settings of the product (block sidebar, panel, shortcode), see Options::normalize()
	 *
	 * @return array<string, mixed>
	 */
	abstract public function config(): array;

	/**
	 * Clean the data posted from the admin page or the REST API.
	 *
	 * @param array<string, mixed> $data Raw data.
	 * @return array<string, mixed>
	 */
	/** @param array<string, mixed> $before What was saved until now, if anything. */
	abstract public function sanitize( array $data, array $before = array() ): array;

	/**
	 * Texts used by the front-end scripts (English => translated), added to the page
	 * only when the site is not in English.
	 *
	 * @return array<string, string>
	 */
	public function visitor_strings(): array {
		return array();
	}

	/** Product-specific hooks. */
	protected function register(): void {}

	/**
	 * Public version of the data, used by the REST API and the front end.
	 *
	 * @param array<string, mixed> $data Saved data.
	 * @return array<string, mixed>
	 */
	public function export( array $data ): array {
		return $data;
	}

	/**
	 * Products with a panel of their own, on the whole window ('editor' => true in config) send it
	 * everything it needs here. The panel is assets/js/tsl-editor.js + assets/css/tsl-editor.css.
	 *
	 * @param string $collection Collection being edited.
	 * @return array<string, mixed>
	 */
	public function editor_data( string $collection ): array {
		return array();
	}

	/**
	 * The data render_html() gets on the site. By default the exported collection; a product
	 * with a lot of content can give less and export only what it shows.
	 *
	 * @return array<string, mixed> Envelope, see Store::envelope().
	 */
	public function view_envelope( string $id ): array {
		return $this->store()->envelope( $id );
	}

	/**
	 * The part of it written in the page for the web component.
	 *
	 * @param array<string, mixed> $envelope
	 * @return array<string, mixed>
	 */
	public function inline_envelope( array $envelope ): array {
		return $envelope;
	}

	/** A collection is about to be deleted. */
	public function removing( string $id ): void {}

	/**
	 * What the product's own editor script needs (assets/js/tsl-<short>-editor.js).
	 *
	 * @return array<string, mixed>
	 */
	public function block_data(): array {
		return array();
	}

	/**
	 * The saved data a block starts from. A product may choose it by what the block sets.
	 *
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $attributes
	 * @return array<string, mixed>
	 */
	public function base( array $data, array $attributes ): array {
		return $data;
	}

	/**
	 * Inner HTML shown on the site. Must be escaped.
	 *
	 * @param array<string, mixed> $data Exported data of the chosen collection.
	 * @param array<string, mixed> $opts Display options: block settings over collection defaults.
	 */
	public function render_html( array $data, array $opts = array() ): string {
		return '';
	}

	final public function boot(): void {
		add_action( 'init', array( $this, 'load_translations' ), 0 );
		( new Admin_Page( $this ) )->register();
		Asks::register(); // The review and the news, asked in the panel once it is used.
		if ( false !== $this->get( 'rest' ) ) {
			( new Rest_Controller( $this ) )->register();
		}
		( new Assets( $this ) )->register();
		add_filter( 'style_loader_src', array( $this, 'fresh_src' ) );
		add_filter( 'script_loader_src', array( $this, 'fresh_src' ) );
		if ( false !== $this->get( 'block' ) ) {
			$this->block()->register();
		}
		$this->register();
	}

	/**
	 * The address of each of our files changes when the file changes, so a browser or a
	 * cache in front of the site (Cloudflare, a cache plugin) never keeps an old one.
	 */
	final public function fresh_src( $src ) {
		$base = $this->url() . '/';
		if ( ! is_string( $src ) || ! str_starts_with( $src, $base ) ) {
			return $src;
		}
		$file = $this->path( (string) wp_parse_url( substr( $src, strlen( $base ) ), PHP_URL_PATH ) );
		$time = is_readable( $file ) ? filemtime( $file ) : false;
		return $time ? add_query_arg( 'ver', $this->get( 'version' ) . '.' . $time, $src ) : $src;
	}

	/**
	 * Translations shipped in languages/. From WordPress 6.8 the Domain Path header is
	 * enough; older versions only look for language packs from WordPress.org.
	 */
	final public function load_translations(): void {
		if ( version_compare( get_bloginfo( 'version' ), '6.8', '>=' ) ) {
			return;
		}
		$slug = (string) $this->get( 'slug' );
		$file = $slug . '-' . determine_locale() . '.mo';
		if ( ! is_readable( WP_LANG_DIR . '/plugins/' . $file ) && is_readable( $this->path( 'languages/' . $file ) ) ) {
			load_textdomain( $slug, $this->path( 'languages/' . $file ) );
		}
	}

	public function block(): Block {
		return new Block( $this );
	}

	/**
	 * Front-end HTML (block, shortcode, templates).
	 *
	 * @param array<string, mixed> $attributes Block attributes (collection + display options).
	 */
	public function view( array $attributes = array(), string $wrapper = '' ): string {
		return $this->block()->view( $attributes, $wrapper );
	}

	/**
	 * The same, printed and escaped as it goes out: for the widgets of page builders, which echo it.
	 *
	 * @param array<string, mixed> $attributes Block attributes (collection + display options).
	 */
	public function show( array $attributes = array(), string $wrapper = '' ): void {
		$this->block()->show( $attributes, $wrapper );
	}

	/*
	 * HTML of another plugin inside a view (a form, from its shortcode): it is as that plugin wrote and escaped it, and
	 * wp_kses() would break it. A product that has some keeps it apart from hold_raw() on, with a mark in its place, and
	 * puts it back once the view is filtered. The others have none.
	 */
	public function hold_raw(): void {}

	/** The filtered view, with what was kept apart back in its place. */
	public function fill_raw( string $html ): string {
		return $html;
	}

	/** Prints the view filtered with those tags, with what was kept apart. @return bool False: nothing printed, there was none. */
	public function print_raw( string $html, array $allowed ): bool {
		return false;
	}

	/** @var array<string, bool>|null Style sheets the view being printed needs (handle => print it again next time). */
	private ?array $late = null;

	/**
	 * While show() prints the view, a style sheet it needs after the head of the page is not put in its HTML:
	 * it is kept here, and WordPress prints it before the view (print_late_styles()).
	 *
	 * @return bool Whether it was kept: if not, the caller puts it in the HTML as before.
	 */
	public function late_style( string $handle, bool $again = false ): bool {
		if ( null === $this->late ) {
			return false;
		}
		$this->late[ $handle ] = $again;
		return true;
	}

	/** From here, the style sheets of the view are kept for print_late_styles(). */
	public function keep_late_styles(): void {
		$this->late = array();
	}

	/** Whether the style sheets of a view are being kept (a view inside another one leaves them to it). */
	public function keeping_late_styles(): bool {
		return null !== $this->late;
	}

	/**
	 * The style sheets kept, left to WordPress: a view returned as a string (shortcode, block) goes through wp_kses(),
	 * which takes a <link> away, so its sheets are enqueued instead. WordPress prints them in the footer, or in the head
	 * where it moves the late ones (classic themes, from WordPress 6.9).
	 */
	public function enqueue_late_styles(): void {
		$late       = (array) $this->late;
		$this->late = null;
		foreach ( array_keys( $late ) as $handle ) {
			wp_enqueue_style( $handle );
		}
	}

	/** Prints the style sheets kept, as WordPress prints its own, and stops keeping them. */
	public function print_late_styles(): void {
		$late       = (array) $this->late;
		$this->late = null;
		if ( ! $late ) {
			return;
		}
		$sheets = wp_styles();
		$sheets->do_items( array_keys( $late ) );
		// Those asked for again (the panel draws them each time) are not marked as printed.
		$sheets->done = array_values( array_diff( $sheets->done, array_keys( array_filter( $late ) ) ) );
	}

	/**
	 * Is another Taselo plugin active? Plugins register themselves at plugins_loaded,
	 * so call this from init or later (rendering, admin screens).
	 */
	public static function partner( string $short ): bool {
		foreach ( (array) ( $GLOBALS['taselo_products'] ?? array() ) as $product ) {
			if ( ( $product['short'] ?? '' ) === $short ) {
				return true;
			}
		}
		return false;
	}

	public function has_collections(): bool {
		return isset( $this->config()['collections'] );
	}

	/** @return array<int, array<string, mixed>> */
	public function options(): array {
		return Options::normalize( (array) $this->get( 'options' ) );
	}

	/**
	 * A config value. Values given as closures (labels, descriptions, options) are
	 * resolved only when read, so translations load at the right time (init or later).
	 */
	public function get( string $key ): mixed {
		$value = $this->config()[ $key ] ?? null;
		return $value instanceof \Closure ? $value() : $value;
	}

	/** Who may use the product's panel and change its content. */
	public function capability(): string {
		return (string) ( $this->get( 'capability' ) ?: 'manage_options' );
	}

	/** `taselo-gallery` → `taselo_gallery`, used for options and hooks. */
	public function prefix(): string {
		return str_replace( '-', '_', (string) $this->get( 'slug' ) );
	}

	public function store(): Store {
		return $this->store ??= new Store( $this );
	}

	public function url( string $path = '' ): string {
		return plugins_url( $path, (string) $this->get( 'file' ) );
	}

	public function path( string $path = '' ): string {
		return plugin_dir_path( (string) $this->get( 'file' ) ) . ltrim( $path, '/' );
	}
}
