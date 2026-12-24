<?php
/**
 * Admin screens shared by every Taselo plugin.
 *
 * - One "Taselo" menu: an Overview page listing the Taselo plugins installed,
 *   then one page per product.
 * - Every product page has the same shell: header bar, two columns of cards,
 *   and a sticky save bar.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

final class Admin_Page {

	private const MENU = 'taselo';

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		// Shared list of the active Taselo plugins (read by the Overview page,
		// whichever plugin's framework copy renders it).
		$GLOBALS['taselo_products'][ $this->page() ] = array(
			'name'        => (string) $this->plugin->get( 'name' ),
			'short'       => (string) $this->plugin->get( 'short' ),
			'description' => fn() => (string) $this->plugin->get( 'description' ), // Translated when shown.
			'color'       => (string) $this->plugin->get( 'color' ),
			'color_text'  => (string) $this->plugin->get( 'color_text' ),
			'version'     => (string) $this->plugin->get( 'version' ),
			'capability'  => $this->plugin->capability(),
			'review'      => (string) ( $this->plugin->config()['review'] ?? '' ), // Its reviews on WordPress.org, if it is there.
			'hub'         => isset( $this->plugin->config()['hub'] ) ? fn() => $this->plugin->get( 'hub' ) : null, // What it tells about itself in Taselo Hub, asked only there.
		);
		$GLOBALS['taselo_hubs'][ (int) Assets::BUILD ] = Hub::class;

		add_action( 'admin_menu', array( $this, 'menu' ) );
		if ( empty( $GLOBALS['taselo_theme_hooks'] ) ) {
			$GLOBALS['taselo_theme_hooks'] = true;
			add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
			add_action( 'wp_ajax_taselo_admin_theme', array( self::class, 'save_theme' ) );
		}
		// Apart from the hooks above: an older plugin may have set those first, without these.
		if ( empty( $GLOBALS['taselo_hub_hooks'] ) ) {
			$GLOBALS['taselo_hub_hooks'] = true;
			add_action( 'wp_ajax_taselo_colours', static fn() => Hub::call( 'save_colours' ) );
			add_action( 'admin_notices', static fn() => Hub::call( 'hello' ) );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( (string) $this->plugin->get( 'file' ) ), array( $this, 'links' ) );
	}

	private function page(): string {
		return (string) $this->plugin->get( 'slug' );
	}

	public function menu(): void {
		global $admin_page_hooks;

		if ( empty( $admin_page_hooks[ self::MENU ] ) ) {
			add_menu_page( 'Taselo', 'Taselo', 'manage_options', self::MENU, array( self::class, 'overview' ), self::icon(), 58 );
			// An empty tile keeps "Hub" in line with the product names under it.
			add_submenu_page( self::MENU, 'Taselo', self::menu_label( '', 'Hub' ), 'manage_options', self::MENU, array( self::class, 'overview' ) );
		}
		// A small tile in the product colour, then the plain name in WordPress's own menu colour,
		// so it reads on every admin colour scheme (19 Dec 2026, TAS-87).
		$color = sanitize_hex_color( (string) $this->plugin->get( 'color' ) ) ?: '#3B82F6';
		$title = self::menu_label( $color, ucfirst( (string) $this->plugin->get( 'short' ) ) );
		add_submenu_page( self::MENU, (string) $this->plugin->get( 'name' ), $title, $this->plugin->capability(), $this->page(), array( $this, 'render' ) );
	}

	/**
	 * One submenu label: the tile, then the name. Styled inline, because the menu shows on every admin
	 * screen and tsl-admin.css loads only on Taselo's. An empty colour gives an empty tile (Hub).
	 */
	private static function menu_label( string $color, string $name ): string {
		$tile = 'display:inline-block;flex:none;width:9px;height:9px;border-radius:2px' . ( '' !== $color ? ';background:' . $color : '' );
		return '<span class="tsl-menu-name" style="display:inline-flex;align-items:center;gap:8px;white-space:nowrap"><i class="tsl-menu-tile" style="' . esc_attr( $tile ) . '" aria-hidden="true"></i>' . esc_html( $name ) . '</span>';
	}

	/** @param array<string, string> $links */
	public function links( array $links ): array {
		$url = admin_url( 'admin.php?page=' . $this->page() );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'taselo-gallery' ) . '</a>' );
		return $links;
	}

	public function assets( string $hook ): void {
		if ( ! str_contains( $hook, self::MENU ) ) {
			return;
		}
		if ( $this->plugin->get( 'editor' ) && str_ends_with( $hook, '_page_' . $this->page() ) && current_user_can( $this->plugin->capability() ) ) {
			$handle = $this->page() . '-editor';
			$v      = (string) $this->plugin->get( 'version' );
			// The panel every Taselo plugin shares (shared/), from this plugin's own copy: it goes with its tsl-editor.js.
			wp_enqueue_style( $handle . '-panel', $this->plugin->url( 'assets/css/tsl-panel.css' ), array( 'taselo-admin' ), $v );
			wp_register_script( $handle . '-panel', $this->plugin->url( 'assets/engine/tsl-panel.js' ), array( 'wp-api-fetch', 'wp-a11y' ), $v, true );
			wp_enqueue_style( $handle, $this->plugin->url( 'assets/css/tsl-editor.css' ), array( $handle . '-panel' ), $v );
			wp_enqueue_script( $handle, $this->plugin->url( 'assets/js/tsl-editor.js' ), array( 'taselo-admin', 'wp-api-fetch', 'wp-a11y', $handle . '-panel' ), $v, true );
			wp_add_inline_script( $handle, 'window.taseloEditor=' . wp_json_encode( $this->plugin->editor_data( $this->current() ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		}
		// Shared handles, served by the newest framework copy among the active Taselo plugins.
		[ $build, $base ] = Assets::newest();
		if ( '' === $base ) {
			$build = 0;
			$base  = $this->plugin->url( 'assets/' );
		}
		$version = (string) $build;
		wp_enqueue_style( 'taselo-admin', $base . 'css/tsl-admin.css', array(), $version );
		if ( 'toplevel_page_' . self::MENU === $hook ) {
			if ( ! wp_style_is( 'taselo-hub' ) ) {
				Hub::call( 'assets' );
			}
		} else {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'taselo-admin', $base . 'engine/tsl-admin.js', array(), $version, true );
		wp_localize_script(
			'taselo-admin',
			'taseloAdmin',
			array(
				'unsaved' => __( 'Unsaved changes', 'taselo-gallery' ),
				'saved'   => __( 'All changes saved', 'taselo-gallery' ),
				'copied'  => __( 'Copied', 'taselo-gallery' ),
				'remove'  => __( 'Remove image', 'taselo-gallery' ),
				'reorder' => __( 'Drag to reorder, or use the arrow keys', 'taselo-gallery' ),
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'taselo_admin_theme' ),
				'themes'  => array(
					'auto'  => __( 'Theme: automatic (follows your computer)', 'taselo-gallery' ),
					'dark'  => __( 'Theme: dark', 'taselo-gallery' ),
					'light' => __( 'Theme: light', 'taselo-gallery' ),
				),
			)
		);
	}

	/** The panel theme chosen by the current user: auto, light or dark. */
	public static function theme(): string {
		$mode = (string) get_user_meta( get_current_user_id(), 'taselo_admin_theme', true );
		return in_array( $mode, array( 'auto', 'light', 'dark' ), true ) ? $mode : 'auto';
	}

	/** Whether this screen is one of Taselo. */
	private static function is_ours(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		return self::MENU === $page || str_starts_with( $page, self::MENU . '-' );
	}

	/** Adds tsl-theme-* to <body> on Taselo screens only, so there is no flash. */
	public static function body_class( string $classes ): string {
		return self::is_ours() ? $classes . ' tsl-theme-' . self::theme() : $classes;
	}

	public static function save_theme(): void {
		check_ajax_referer( 'taselo_admin_theme', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( ! in_array( $mode, array( 'auto', 'light', 'dark' ), true ) ) {
			wp_send_json_error( null, 400 );
		}
		update_user_meta( get_current_user_id(), 'taselo_admin_theme', $mode );
		wp_send_json_success( array( 'mode' => $mode ) );
	}

	/**
	 * The PRO pill after the name, as in the Pro logo (brand/BRAND.md), when the plugin's Pro add-on is on and
	 * says so with the filter taselo_<short>_pro. Only a sign: it opens and closes nothing.
	 */
	public static function pro( string $short ): string {
		return apply_filters( 'taselo_' . $short . '_pro', false ) ? ' <span class="tsl-pro">PRO</span>' : '';
	}

	/** Header bar shared by all Taselo screens. */
	private static function header( string $short, string $version, string $color ): void {
		?>
		<header class="tsl-bar" style="--tsl-c: <?php echo esc_attr( $color ); ?>">
			<div class="tsl-bar__brand">
				<?php echo wp_kses( self::logo(), self::svg_tags() ); ?>
				<h1 class="tsl-bar__title">taselo<?php echo '' !== $short ? '<b>.' . esc_html( $short ) . '</b>' . wp_kses( self::pro( $short ), array( 'span' => array( 'class' => true ) ) ) : ''; ?></h1>
				<?php if ( '' !== $version ) : ?>
					<span class="tsl-badge"><?php echo esc_html( 'v' . $version ); ?></span>
				<?php endif; ?>
			</div>
			<nav class="tsl-bar__links" aria-label="<?php esc_attr_e( 'Taselo help', 'taselo-gallery' ); ?>">
				<a href="<?php echo esc_url( 'https://taselo.com/docs/' . $short ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Docs', 'taselo-gallery' ); ?></a>
				<a href="https://taselo.com/support" target="_blank" rel="noopener"><?php esc_html_e( 'Support', 'taselo-gallery' ); ?></a>
				<button type="button" class="tsl-theme" data-tsl-theme data-mode="<?php echo esc_attr( self::theme() ); ?>" aria-label="<?php esc_attr_e( 'Change panel theme', 'taselo-gallery' ); ?>">
					<svg class="i-auto" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor" stroke="none"/></svg>
					<svg class="i-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
					<svg class="i-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
				</button>
			</nav>
		</header>
		<hr class="wp-header-end">
		<?php
	}

	public static function overview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap tsl-admin">
			<?php
			self::header( '', '', '#3B82F6' );
			Hub::call( 'page' );
			?>
		</div>
		<?php
	}

	/** Collection being edited (from ?collection=), validated. */
	private function current(): string {
		$id = isset( $_GET['collection'] ) ? sanitize_key( wp_unslash( $_GET['collection'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return $this->plugin->store()->resolve( $id );
	}

	public function render(): void {
		if ( ! current_user_can( $this->plugin->capability() ) ) {
			return;
		}
		$color = sanitize_hex_color( (string) $this->plugin->get( 'color' ) ) ?: '#3B82F6';
		$text  = sanitize_hex_color( (string) $this->plugin->get( 'color_text' ) ) ?: $color;
		?>
		<div class="wrap tsl-admin" style="--tsl-c: <?php echo esc_attr( $color ); ?>; --tsl-ct: <?php echo esc_attr( $text ); ?>">
			<?php self::header( (string) $this->plugin->get( 'short' ), (string) $this->plugin->get( 'version' ), $color ); ?>
			<div class="tsl-editor" data-tsl-editor><noscript><?php esc_html_e( 'Turn on JavaScript to use this panel.', 'taselo-gallery' ); ?></noscript></div>
		</div>
		<?php
	}

	/** Mosaico logo; the accent tile takes the colour from `--tsl-c`. */
	public static function logo(): string {
		$tiles = '';
		foreach ( array( 0, 1, 2 ) as $r ) {
			foreach ( array( 0, 1, 2 ) as $c ) {
				if ( 0 === $r && 2 === $c ) {
					continue;
				}
				$tiles .= sprintf( '<rect x="%d" y="%d" width="23" height="23" rx="6"/>', 10 + $c * 27, 12 + $r * 27 );
			}
		}
		return '<svg class="tsl-logo" viewBox="0 0 100 100" aria-hidden="true" fill="currentColor">' . $tiles
			. '<rect x="64" y="10" width="23" height="23" rx="6" transform="rotate(14 75.5 21.5)" style="fill:var(--tsl-c)"/></svg>';
	}

	/**
	 * The tags and attributes of our SVG pictures (the logo), for wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_tags(): array {
		$all = array_fill_keys( array( 'class', 'id', 'style', 'viewbox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'rx', 'ry', 'cx', 'cy', 'r', 'd', 'points', 'fill', 'stroke', 'stroke-width', 'transform', 'offset', 'stop-color', 'patterncontentunits', 'aria-hidden', 'focusable', 'xmlns' ), true );
		return array_fill_keys( array( 'svg', 'g', 'defs', 'rect', 'circle', 'path', 'polygon', 'lineargradient', 'stop', 'pattern' ), $all );
	}

	/** Sidebar icon: the same mosaic, as a data URI WordPress can recolour. */
	private static function icon(): string {
		$svg = str_replace(
			array( 'class="tsl-logo" ', ' aria-hidden="true"', 'fill="currentColor"', 'style="fill:var(--tsl-c)"' ),
			array( '', '', 'fill="black"', '' ),
			self::logo()
		);
		return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg"' . substr( $svg, 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
	}
}
