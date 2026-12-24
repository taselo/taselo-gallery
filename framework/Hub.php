<?php
/**
 * Taselo Hub: the page behind "Taselo" in the menu of the admin. It comes with every Taselo
 * plugin; when several are active, the newest copy shows it.
 *
 * - The Taselo plugins that are here, each with what it tells about itself ("hub" in its config).
 * - A technical summary to copy. Nothing is sent anywhere, and no server is asked.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

final class Hub {

	/** The colours of the site, chosen once in the Hub (Hub::site_colours). */
	public const COLOURS = 'taselo_colours';

	/**
	 * The Taselo plugins on WordPress.org, each with its colours: a card under the others for each one that is not active
	 * here, to install or activate it with the screens of WordPress. Add one only once WordPress.org has approved it:
	 * a plugin that is not there yet would open an empty page.
	 */
	private const OUT_THERE = array(
		'taselo-gallery' => array( 'short' => 'gallery', 'color' => '#D946EF', 'color_text' => '#A21CAF' ),
		'taselo-tables'  => array( 'short' => 'tables', 'color' => '#10B981', 'color_text' => '#047857' ),
	);

	/** The pieces whose logo moves: see tsl-hub.css. */
	private const MOVING = array( 'gallery', 'tables' );

	/** The mark of tables whose tiles become a table that is written (the numbers of tools/icon_animated.py; it moves in tsl-hub.css). */
	private const TABLES_LOGO = '<svg class="tsl-logo" viewBox="0 0 100 100" aria-hidden="true" fill="currentColor">'
		. '<rect class="tsl-q-card" x="8" y="13" width="81" height="73" rx="7"/><rect class="tsl-q-t2" x="64" y="10" width="23" height="23" rx="6"/>'
		. '<rect class="tsl-q-body" x="8" y="30" width="81" height="9" rx="0"/><rect class="tsl-q-h2" x="8" y="66.8333" width="81" height="1" rx="0"/>'
		. '<rect class="tsl-q-h0" x="8" y="29.5" width="81" height="1" rx="0"/><rect class="tsl-q-v0" x="34.5" y="13" width="1" height="73" rx="0"/>'
		. '<rect class="tsl-q-v1" x="61.5" y="13" width="1" height="73" rx="0"/><rect class="tsl-q-h1" x="8" y="48.1667" width="81" height="1" rx="0"/>'
		. '<rect class="tsl-q-t0" x="10" y="12" width="23" height="23" rx="6"/><rect class="tsl-q-t1" x="37" y="12" width="23" height="23" rx="6"/>'
		. '<rect class="tsl-q-t3" x="10" y="39" width="23" height="23" rx="6"/><rect class="tsl-q-t4" x="37" y="39" width="23" height="23" rx="6"/>'
		. '<rect class="tsl-q-t5" x="64" y="39" width="23" height="23" rx="6"/><rect class="tsl-q-t6" x="10" y="66" width="23" height="23" rx="6"/>'
		. '<rect class="tsl-q-t7" x="37" y="66" width="23" height="23" rx="6"/><rect class="tsl-q-t8" x="64" y="66" width="23" height="23" rx="6"/>'
		. '<rect class="tsl-q-d0" x="13" y="74.1667" width="0.01" height="5" rx="0.005"/>'
		. '<rect class="tsl-q-d2" x="67" y="74.1667" width="0.01" height="5" rx="0.005"/><rect class="tsl-q-w2" x="67" y="19" width="12" height="5" rx="2.5"/>'
		. '<rect class="tsl-q-d1" x="40" y="74.1667" width="0.01" height="5" rx="0.005"/>'
		. '<rect class="tsl-q-cell" x="9.7" y="69.0333" width="23.6" height="15.2667" rx="2" fill="none" stroke-width="2.4"/></svg>';

	/** The mark of gallery whose tiles turn into photos (made by the same numbers as tools/icon_animated.py). */
	private const GALLERY_LOGO = '<svg class="tsl-logo" viewBox="0 0 100 100" aria-hidden="true" fill="currentColor"><defs>'
		. '<linearGradient id="tsl-hg-s0" x2="0" y2="1"><stop offset="0" stop-color="#60A5FA"/><stop offset="1" stop-color="#FDE68A"/></linearGradient>'
		. '<pattern id="tsl-hg-p0" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s0)"/><circle cx="0.70" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="-0.23,1.00 0.38,0.42 0.99,1.00" fill="#1E3A8A"/>'
		. '<polygon points="0.27,1.00 0.74,0.58 1.21,1.00" fill="#1E3A8A"/></pattern>'
		. '<linearGradient id="tsl-hg-s1" x2="0" y2="1"><stop offset="0" stop-color="#F472B6"/><stop offset="1" stop-color="#FDBA74"/></linearGradient>'
		. '<pattern id="tsl-hg-p1" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s1)"/><circle cx="0.30" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="1.23,1.00 0.62,0.42 0.01,1.00" fill="#7C2D12"/>'
		. '<polygon points="0.73,1.00 0.26,0.58 -0.21,1.00" fill="#7C2D12"/></pattern>'
		. '<linearGradient id="tsl-hg-s2" x2="0" y2="1"><stop offset="0" stop-color="#38BDF8"/><stop offset="1" stop-color="#E0F2FE"/></linearGradient>'
		. '<pattern id="tsl-hg-p2" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s2)"/><circle cx="0.70" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="-0.23,1.00 0.38,0.42 0.99,1.00" fill="#166534"/>'
		. '<polygon points="0.27,1.00 0.74,0.58 1.21,1.00" fill="#166534"/></pattern>'
		. '<linearGradient id="tsl-hg-s3" x2="0" y2="1"><stop offset="0" stop-color="#A78BFA"/><stop offset="1" stop-color="#FBCFE8"/></linearGradient>'
		. '<pattern id="tsl-hg-p3" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s3)"/><circle cx="0.30" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="1.23,1.00 0.62,0.42 0.01,1.00" fill="#4C1D95"/>'
		. '<polygon points="0.73,1.00 0.26,0.58 -0.21,1.00" fill="#4C1D95"/></pattern>'
		. '<linearGradient id="tsl-hg-s4" x2="0" y2="1"><stop offset="0" stop-color="#34D399"/><stop offset="1" stop-color="#FEF9C3"/></linearGradient>'
		. '<pattern id="tsl-hg-p4" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s4)"/><circle cx="0.70" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="-0.23,1.00 0.38,0.42 0.99,1.00" fill="#065F46"/>'
		. '<polygon points="0.27,1.00 0.74,0.58 1.21,1.00" fill="#065F46"/></pattern>'
		. '<linearGradient id="tsl-hg-s5" x2="0" y2="1"><stop offset="0" stop-color="#FB923C"/><stop offset="1" stop-color="#FEF3C7"/></linearGradient>'
		. '<pattern id="tsl-hg-p5" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s5)"/><circle cx="0.30" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="1.23,1.00 0.62,0.42 0.01,1.00" fill="#9A3412"/>'
		. '<polygon points="0.73,1.00 0.26,0.58 -0.21,1.00" fill="#9A3412"/></pattern>'
		. '<linearGradient id="tsl-hg-s6" x2="0" y2="1"><stop offset="0" stop-color="#22D3EE"/><stop offset="1" stop-color="#CFFAFE"/></linearGradient>'
		. '<pattern id="tsl-hg-p6" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s6)"/><circle cx="0.70" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="-0.23,1.00 0.38,0.42 0.99,1.00" fill="#155E75"/>'
		. '<polygon points="0.27,1.00 0.74,0.58 1.21,1.00" fill="#155E75"/></pattern>'
		. '<linearGradient id="tsl-hg-s7" x2="0" y2="1"><stop offset="0" stop-color="#F9A8D4"/><stop offset="1" stop-color="#FDF2F8"/></linearGradient>'
		. '<pattern id="tsl-hg-p7" width="1" height="1" patternContentUnits="objectBoundingBox">'
		. '<rect width="1" height="1" fill="url(#tsl-hg-s7)"/><circle cx="0.30" cy="0.3" r="0.1" fill="#FFFBEB"/>'
		. '<polygon points="1.23,1.00 0.62,0.42 0.01,1.00" fill="#9D174D"/>'
		. '<polygon points="0.73,1.00 0.26,0.58 -0.21,1.00" fill="#9D174D"/></pattern>'
		. '</defs>'
		. '<g class="tsl-f2"><rect class="tsl-t0" x="10" y="12" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t0" x="10" y="12" width="23" height="23" rx="6" fill="url(#tsl-hg-p0)"/></g>'
		. '<g class="tsl-f1"><rect class="tsl-t1" x="37" y="12" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t1" x="37" y="12" width="23" height="23" rx="6" fill="url(#tsl-hg-p1)"/></g>'
		. '<g class="tsl-f3"><rect class="tsl-t3" x="10" y="39" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t3" x="10" y="39" width="23" height="23" rx="6" fill="url(#tsl-hg-p2)"/></g>'
		. '<g class="tsl-f2"><rect class="tsl-t4" x="37" y="39" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t4" x="37" y="39" width="23" height="23" rx="6" fill="url(#tsl-hg-p3)"/></g>'
		. '<g class="tsl-f1"><rect class="tsl-t5" x="64" y="39" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t5" x="64" y="39" width="23" height="23" rx="6" fill="url(#tsl-hg-p4)"/></g>'
		. '<g class="tsl-f4"><rect class="tsl-t6" x="10" y="66" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t6" x="10" y="66" width="23" height="23" rx="6" fill="url(#tsl-hg-p5)"/></g>'
		. '<g class="tsl-f3"><rect class="tsl-t7" x="37" y="66" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t7" x="37" y="66" width="23" height="23" rx="6" fill="url(#tsl-hg-p6)"/></g>'
		. '<g class="tsl-f2"><rect class="tsl-t8" x="64" y="66" width="23" height="23" rx="6"/><rect class="tsl-p tsl-t8" x="64" y="66" width="23" height="23" rx="6" fill="url(#tsl-hg-p7)"/></g>'
		. '<rect class="tsl-t2" x="64" y="12" width="23" height="23" rx="6" transform="translate(0 -2) rotate(14)"/></svg>';

	/** The newest copy among the active Taselo plugins does it. */
	public static function call( string $what ): void {
		$copies = (array) ( $GLOBALS['taselo_hubs'] ?? array() );
		krsort( $copies );
		$class = reset( $copies );
		if ( is_string( $class ) && is_callable( array( $class, $what ) ) ) {
			$class::$what();
		}
	}

	public static function assets(): void {
		[ $build, $base ] = Assets::newest();
		wp_enqueue_style( 'taselo-hub', $base . 'css/tsl-hub.css', array( 'taselo-admin' ), (string) $build );
		wp_enqueue_script( 'taselo-hub', $base . 'engine/tsl-hub.js', array( 'taselo-admin' ), (string) $build, true );
		if ( self::missing() ) {
			// The window of WordPress with the page of a plugin and its Install Now button.
			add_thickbox();
			wp_enqueue_script( 'plugin-install' );
		}
		wp_localize_script(
			'taselo-hub',
			'taseloHub',
			array(
				'copied'     => __( 'Copied', 'taselo-gallery' ),
				'start'      => __( 'Start the animation', 'taselo-gallery' ),
				'stop'       => __( 'Stop the animation', 'taselo-gallery' ),
				'again'      => __( 'Play the animation again', 'taselo-gallery' ),
				'colours'    => self::may_colour() ? array(
					'now'   => self::colours_now(),
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'taselo_colours' ),
					'words' => array(
						'Colours of your site' => __( 'Colours of your site', 'taselo-gallery' ),
						'Choose them once: every Taselo plugin has them among its quick styles, as Your colours.' => __( 'Choose them once: every Taselo plugin has them among its quick styles, as Your colours.', 'taselo-gallery' ),
						'Main colour'          => __( 'Main colour', 'taselo-gallery' ),
						'Text'                 => __( 'Text', 'taselo-gallery' ),
						'Background'           => __( 'Background', 'taselo-gallery' ),
						'Now they are your theme’s colours.' => __( 'Now they are your theme’s colours.', 'taselo-gallery' ),
						'Use the colours of the theme' => __( 'Use the colours of the theme', 'taselo-gallery' ),
						'Save the colours'     => __( 'Save the colours', 'taselo-gallery' ),
						'Saved'                => __( 'Saved', 'taselo-gallery' ),
						'It did not work. Try again.' => __( 'It did not work. Try again.', 'taselo-gallery' ),
					),
				) : null,
			)
		);
	}

	private static function colours( array $one ): string {
		$c = sanitize_hex_color( (string) ( $one['color'] ?? '' ) ) ?: '#3B82F6';
		return '--tsl-c:' . $c . ';--tsl-ct:' . ( sanitize_hex_color( (string) ( $one['color_text'] ?? '' ) ) ?: $c );
	}

	public static function page(): void {
		$here = array();
		foreach ( (array) ( $GLOBALS['taselo_products'] ?? array() ) as $slug => $product ) {
			if ( current_user_can( (string) ( $product['capability'] ?? 'manage_options' ) ) ) {
				$here[ $slug ] = $product;
			}
		}
		// The ones with something to show come first.
		uasort( $here, static fn( $a, $b ) => (int) ! empty( $b['hub'] ) <=> (int) ! empty( $a['hub'] ) );
		?>
		<div class="tsl-hub">
			<?php do_action( 'taselo_hub_notes' ); ?>
			<h2 class="screen-reader-text"><?php esc_html_e( 'Your Taselo plugins', 'taselo-gallery' ); ?></h2>
			<ul class="tsl-hub__list<?php echo 1 === count( $here ) ? ' is-one' : ''; ?>">
				<?php
				foreach ( $here as $slug => $product ) {
					self::piece( (string) $slug, $product, isset( $product['hub'] ) && is_callable( $product['hub'] ) ? (array) $product['hub']() : array() );
				}
				?>
			</ul>
			<?php
			self::more();
			if ( $here && self::may_colour() ) {
				echo '<section class="tsl-hub__colours" id="tsl-colours"></section>'; // drawn by tsl-hub.js
			}
			self::news();
			do_action( 'taselo_hub_foot' );
			self::help( $here );
			?>
		</div>
		<?php
	}

	/**
	 * The sign an add-on shows beside its name (brand/BRAND.md): three tiles, as many coloured as its step
	 * (1 Starter, 2 Plus, 3 Business). Nothing when the add-on gives no step.
	 */
	private static function tiles( int $step ): string {
		if ( $step < 1 || $step > 3 ) {
			return '';
		}
		return '<span class="tsl-tiles" data-step="' . $step . '" aria-hidden="true"><i></i><i></i><i></i></span>';
	}

	/** A plugin that is here. Every one has the same card: its name, what was changed last, what can be done. */
	private static function piece( string $slug, array $product, array $tell ): void {
		$url    = admin_url( 'admin.php?page=' . $slug );
		$levels = array_filter( (array) ( $tell['levels'] ?? array() ) );
		$open   = (string) ( $tell['open'] ?? __( 'Open', 'taselo-gallery' ) );
		$box    = 'tsl-hub-' . sanitize_html_class( $slug );
		// A plugin older than this page gives pictures alone.
		$recent = array_slice( array_filter( (array) ( $tell['recent'] ?? $tell['pictures'] ?? array() ), 'is_array' ), 0, 4 );
		?>
		<li class="tsl-hub__piece" style="<?php echo esc_attr( self::colours( $product ) ); ?>">
			<header class="tsl-hub__head">
				<?php
				// A plugin may bring its own moving logo, with the rules that move it in its own style sheet.
				$own = (string) apply_filters( 'taselo_' . $product['short'] . '_hub_logo', '' );
				?>
				<?php if ( '' !== $own ) : ?>
					<button type="button" class="tsl-hub__logo tsl-hub__logo--<?php echo esc_attr( $product['short'] ); ?>" data-logo="again" aria-label="<?php esc_attr_e( 'Stop the animation', 'taselo-gallery' ); ?>"><?php echo wp_kses( $own, Admin_Page::svg_tags() ); ?></button>
				<?php elseif ( in_array( $product['short'], self::MOVING, true ) ) : // Plays once: a click plays it again. ?>
					<button type="button" class="tsl-hub__logo tsl-hub__logo--<?php echo esc_attr( $product['short'] ); ?>" data-logo="again" aria-label="<?php esc_attr_e( 'Stop the animation', 'taselo-gallery' ); ?>"><?php echo wp_kses( 'tables' === $product['short'] ? self::TABLES_LOGO : self::GALLERY_LOGO, Admin_Page::svg_tags() ); ?></button>
				<?php else : ?>
					<span class="tsl-hub__logo"><?php echo wp_kses( Admin_Page::logo(), Admin_Page::svg_tags() ); ?></span>
				<?php endif; ?>
				<div>
					<h3 class="tsl-hub__name">
						<span>taselo<b>.<?php echo esc_html( $product['short'] ); ?></b><?php echo wp_kses( Admin_Page::pro( (string) $product['short'] ), array( 'span' => array( 'class' => true ) ) ); ?></span>
						<?php if ( ! empty( $tell['level'] ) ) : ?>
							<span class="tsl-badge tsl-hub__now<?php echo empty( $tell['bright'] ) ? '' : ' is-bright'; ?>"><?php echo wp_kses( self::tiles( (int) ( $tell['step'] ?? 0 ) ), array( 'span' => array( 'class' => true, 'data-step' => true, 'aria-hidden' => true ), 'i' => array() ) ) . esc_html( (string) $tell['level'] ); ?></span>
						<?php endif; ?>
					</h3>
					<p class="tsl-hub__facts">
						<?php
						if ( empty( $tell['facts'] ) ) {
							echo esc_html( is_callable( $product['description'] ) ? (string) $product['description']() : (string) $product['description'] );
						}
						foreach ( (array) ( $tell['facts'] ?? array() ) as [ $number, $label ] ) {
							echo '<span>' . esc_html( $number . ' ' . $label ) . '</span> ';
						}
						?>
					</p>
				</div>
			</header>

			<?php if ( $recent ) : ?>
				<ul class="tsl-hub__recent" aria-label="<?php esc_attr_e( 'Changed last', 'taselo-gallery' ); ?>">
					<?php foreach ( $recent as $one ) : ?>
						<li><a class="tsl-hub__one" href="<?php echo esc_url( (string) ( $one['url'] ?? $url ) ); ?>">
							<?php if ( ! empty( $one['src'] ) ) : ?>
								<img src="<?php echo esc_url( $one['src'] ); ?>" alt="" loading="lazy" decoding="async">
							<?php elseif ( self::peek( $one['peek'] ?? null ) ) : ?>
								<?php $peek = self::peek( $one['peek'] ); ?>
								<span class="tsl-hub__peek" aria-hidden="true" style="--n:<?php echo esc_attr( (string) count( $peek[0] ) ); ?>">
									<?php foreach ( $peek as $r => $row ) : ?>
										<?php foreach ( $row as $cell ) : ?>
											<span class="<?php echo esc_attr( $r ? 'is-cell' : 'is-head' ); ?>"><?php echo esc_html( $cell ); ?></span>
										<?php endforeach; ?>
									<?php endforeach; ?>
								</span>
							<?php else : ?>
								<span class="tsl-hub__sheet" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
							<?php endif; ?>
							<span class="tsl-hub__title"><?php echo esc_html( (string) ( $one['title'] ?? $one['name'] ?? '' ) ); ?></span>
						</a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( ! empty( $tell['todo'] ) ) : ?>
				<?php [ $what, $button, $where ] = $tell['todo']; ?>
				<p class="tsl-hub__todo"><span><?php echo esc_html( (string) $what ); ?></span> <a href="<?php echo esc_url( (string) $where ); ?>"><?php echo esc_html( (string) $button ); ?></a></p>
			<?php endif; ?>

			<div class="tsl-hub__acts">
				<?php if ( ! empty( $tell['new'] ) ) : ?>
					<a class="tsl-hub__btn tsl-hub__btn--main" href="<?php echo esc_url( (string) $tell['new'][1] ); ?>"><?php echo esc_html( (string) $tell['new'][0] ); ?></a>
				<?php endif; ?>
				<a class="tsl-hub__btn<?php echo empty( $tell['new'] ) ? ' tsl-hub__btn--main' : ''; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $open ); ?></a>
			</div>

			<footer class="tsl-hub__end">
				<span>
					<?php
					/* translators: %s: a version number. */
					echo esc_html( sprintf( __( 'Version %s', 'taselo-gallery' ), $product['version'] ) );
					?>
				</span>
				<div>
					<?php
					// The reviews of this plugin, on its own card. A plain address, with nothing that counts who comes from here (WordPress.org, guidelines 7 and 11).
					if ( ! empty( $product['review'] ) ) {
						self::out( (string) $product['review'], __( 'Leave a review', 'taselo-gallery' ), (string) $product['name'] );
					}
					?>
					<?php if ( ! empty( $tell['settings'] ) ) : ?>
						<a class="tsl-hub__text" href="<?php echo esc_url( (string) $tell['settings'] ); ?>"><?php esc_html_e( 'Settings', 'taselo-gallery' ); ?><span class="screen-reader-text"> <?php echo esc_html( (string) $product['name'] ); ?></span></a>
					<?php endif; ?>
					<?php if ( $levels ) : ?>
						<button type="button" class="tsl-hub__text" data-hub-open="<?php echo esc_attr( $box ); ?>" aria-haspopup="dialog"><?php esc_html_e( 'What it includes', 'taselo-gallery' ); ?><span class="screen-reader-text"> <?php echo esc_html( (string) $product['name'] ); ?></span></button>
					<?php endif; ?>
				</div>
			</footer>
			<?php
			if ( $levels ) {
				self::box( $box, (string) $product['name'], static fn() => self::levels( $levels ) );
			}
			?>
		</li>
		<?php
	}

	/**
	 * The Taselo plugins of WordPress.org that are not active here, for who may install or activate them.
	 *
	 * @return array<string, array{short: string, color: string, color_text: string, file: string}> File: the plugin's file when it is installed.
	 */
	private static function missing(): array {
		$can_add = current_user_can( 'install_plugins' );
		$can_use = current_user_can( 'activate_plugins' );
		if ( ! $can_add && ! $can_use ) {
			return array();
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = get_plugins();
		$out       = array();
		foreach ( self::OUT_THERE as $slug => $one ) {
			if ( isset( $GLOBALS['taselo_products'][ $slug ] ) ) {
				continue;
			}
			$file = $slug . '/' . $slug . '.php';
			$file = isset( $installed[ $file ] ) ? $file : '';
			if ( '' !== $file ? $can_use : $can_add ) {
				$out[ $slug ] = $one + array( 'file' => $file );
			}
		}
		return $out;
	}

	/** What each one is, in a line. */
	private static function line( string $short ): string {
		switch ( $short ) {
			case 'gallery':
				return __( 'Galleries with no gaps for your photos, videos and PDFs, with a lightbox. Free.', 'taselo-gallery' );
			case 'tables':
				return __( 'Tables that read well on a phone: price lists, size charts and menus. Free.', 'taselo-gallery' );
		}
		return '';
	}

	/**
	 * One Taselo plugin of WordPress.org that is not active here, for the card of a plugin (Asks.php): what it is for, in the words of
	 * who has the other one, and the hub, where it is installed or activated by the person. Null when there is none.
	 *
	 * @param string $from The plugin that asks.
	 * @return array{name: string, text: string, url: string}|null
	 */
	public static function suggest( string $from ): ?array {
		foreach ( self::missing() as $slug => $one ) {
			if ( $slug === $from ) {
				continue;
			}
			switch ( $one['short'] ) {
				case 'gallery':
					$text = __( 'Photos of your products or your shop? Taselo Gallery shows them with no gaps, with a lightbox. Free.', 'taselo-gallery' );
					break;
				case 'tables':
					$text = __( 'Prices, opening hours or a menu? Taselo Tables shows them in tables that read well on a phone. Free.', 'taselo-gallery' );
					break;
				default:
					continue 2;
			}
			return array( 'name' => 'Taselo ' . ucfirst( $one['short'] ), 'text' => $text, 'url' => admin_url( 'admin.php?page=taselo' ) );
		}
		return null;
	}

	/** A card for each Taselo plugin that is not here: nothing is asked of any server, the list is written above. */
	private static function more(): void {
		$missing = self::missing();
		if ( ! $missing ) {
			return;
		}
		?>
		<h2 class="tsl-hub__more"><?php esc_html_e( 'More Taselo plugins', 'taselo-gallery' ); ?></h2>
		<ul class="tsl-hub__list<?php echo 1 === count( $missing ) ? ' is-one' : ''; ?>">
			<?php foreach ( $missing as $slug => $one ) : ?>
				<?php $name = 'Taselo ' . ucfirst( $one['short'] ); ?>
				<li class="tsl-hub__piece is-more" style="<?php echo esc_attr( self::colours( $one ) ); ?>">
					<header class="tsl-hub__head">
						<span class="tsl-hub__logo"><?php echo wp_kses( Admin_Page::logo(), Admin_Page::svg_tags() ); ?></span>
						<div>
							<h3 class="tsl-hub__name"><span>taselo<b>.<?php echo esc_html( $one['short'] ); ?></b></span></h3>
							<p class="tsl-hub__facts"><?php echo esc_html( self::line( $one['short'] ) ); ?></p>
						</div>
					</header>
					<div class="tsl-hub__acts">
						<?php if ( '' !== $one['file'] ) : ?>
							<a class="tsl-hub__btn tsl-hub__btn--main" href="<?php echo esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $one['file'] ) ), 'activate-plugin_' . $one['file'] ) ); ?>"><?php esc_html_e( 'Activate', 'taselo-gallery' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></a>
						<?php else : ?>
							<a class="tsl-hub__btn tsl-hub__btn--main thickbox open-plugin-details-modal" href="<?php echo esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&TB_iframe=true&width=772&height=640' ) ); ?>"><?php esc_html_e( 'Install', 'taselo-gallery' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></a>
						<?php endif; ?>
					</div>
					<footer class="tsl-hub__end">
						<span><?php echo esc_html( '' !== $one['file'] ? __( 'Installed, not active', 'taselo-gallery' ) : __( 'Not installed', 'taselo-gallery' ) ); ?></span>
						<div><?php self::out( 'https://wordpress.org/plugins/' . $slug . '/', __( 'On WordPress.org', 'taselo-gallery' ), $name ); ?></div>
					</footer>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/** Our news by email: a plain link to the form on taselo.com, as in the card of each panel (Asks.php). Nothing is sent from here. */
	private static function news(): void {
		?>
		<div class="tsl-hub__news">
			<p><?php esc_html_e( 'New layouts and new Taselo plugins: our news by email, only when there is some.', 'taselo-gallery' ); ?></p>
			<a class="tsl-hub__btn" href="https://taselo.com/news" target="_blank" rel="noopener"><?php esc_html_e( 'Get our news by email', 'taselo-gallery' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'taselo-gallery' ); ?></span></a>
		</div>
		<?php
	}

	/** A window over the page. */
	private static function box( string $id, string $title, callable $inside ): void {
		?>
		<dialog class="tsl-hub__box" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>-title">
			<div class="tsl-hub__bar">
				<h3 id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $title ); ?></h3>
				<button type="button" class="tsl-hub__x" data-hub-close aria-label="<?php esc_attr_e( 'Close', 'taselo-gallery' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
			</div>
			<div class="tsl-hub__in" tabindex="0"><?php $inside(); ?></div>
		</dialog>
		<?php
	}

	/**
	 * The levels of a piece, one under the other: what is on, what is not, what is not ready.
	 *
	 * @param array<int, array{name: string, state: string, label?: string, note?: string, items: array<int, string|array{0: string, 1: string}>}> $levels State: on, off or soon. An item with a second word is not there yet.
	 */
	private static function levels( array $levels ): void {
		foreach ( $levels as $level ) {
			printf(
				'<section class="tsl-hub__level is-%1$s"><h4>%2$s%3$s</h4>%4$s<ul>',
				esc_attr( $level['state'] ),
				esc_html( $level['name'] ),
				empty( $level['label'] ) ? '' : ' <span class="tsl-badge">' . esc_html( $level['label'] ) . '</span>',
				empty( $level['note'] ) ? '' : '<p>' . esc_html( (string) $level['note'] ) . '</p>'
			);
			foreach ( (array) $level['items'] as $item ) {
				[ $text, $later ] = (array) $item + array( 1 => '' );
				echo '<li' . ( '' !== $later ? ' class="is-later"' : '' ) . '>' . esc_html( $text ) . ( '' !== $later ? ' <small>' . esc_html( $later ) . '</small>' : '' ) . '</li>';
			}
			echo '</ul></section>';
		}
	}

	/** A link that leaves the site, in a new tab. */
	private static function out( string $url, string $text, string $about = '' ): void {
		printf(
			'<a class="tsl-hub__text" href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a> ',
			esc_url( $url ),
			esc_html( $text ),
			esc_html( trim( $about . ' ' . __( '(opens in a new tab)', 'taselo-gallery' ) ) )
		);
	}

	/**
	 * The first cells of a table, to draw it small: at most five rows of four, every row as wide as the first.
	 *
	 * @param mixed $peek Rows of words, as a product gives them.
	 * @return array<int, array<int, string>> Nothing when there is no cell to show.
	 */
	private static function peek( $peek ): array {
		$rows = array_values( array_filter( is_array( $peek ) ? $peek : array(), 'is_array' ) );
		$wide = min( 4, count( $rows[0] ?? array() ) );
		if ( ! $wide || '' === trim( implode( '', array_map( static fn( array $row ): string => implode( '', array_map( 'strval', array_filter( $row, 'is_scalar' ) ) ), $rows ) ) ) ) {
			return array();
		}
		return array_map(
			static fn( array $row ): array => array_map( static fn( $cell ): string => is_scalar( $cell ) ? (string) $cell : '', array_pad( array_slice( array_values( $row ), 0, $wide ), $wide, '' ) ),
			array_slice( $rows, 0, 5 )
		);
	}

	/**
	 * The colours of the site, for every Taselo plugin: the main colour and the text, and a background when one was
	 * chosen. Those chosen in the Hub; else the main colour and the text of the theme, when its palette names them.
	 * Each plugin offers them as a quick style, Your colours.
	 *
	 * @return array{main: string, ink: string, bg: string, from: string} from: mine, theme, or '' when there is none.
	 */
	public static function site_colours(): array {
		$saved = get_option( self::COLOURS );
		if ( is_array( $saved ) && sanitize_hex_color( (string) ( $saved['main'] ?? '' ) ) ) {
			return array(
				'main' => (string) sanitize_hex_color( (string) $saved['main'] ),
				'ink'  => (string) sanitize_hex_color( (string) ( $saved['ink'] ?? '' ) ),
				'bg'   => (string) sanitize_hex_color( (string) ( $saved['bg'] ?? '' ) ),
				'from' => 'mine',
			);
		}
		$theme = self::theme_colours();
		return $theme + array( 'bg' => '', 'from' => '' !== $theme['main'] ? 'theme' : '' );
	}

	/** The colours of the site and those of the theme, for the Hub and the Settings of a plugin. */
	public static function colours_now(): array {
		return self::site_colours() + array( 'theme' => self::theme_colours() );
	}

	private static function may_colour(): bool {
		return current_user_can( 'manage_options' );
	}

	/** The colours chosen in the Hub (wp_ajax_taselo_colours). */
	public static function save_colours(): void {
		check_ajax_referer( 'taselo_colours', 'nonce' );
		if ( ! self::may_colour() ) {
			wp_send_json_error( null, 403 );
		}
		$sent = isset( $_POST['colours'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['colours'] ) ), true ) : null;
		if ( ! is_array( $sent ) ) {
			wp_send_json_error( null, 400 );
		}
		self::set_colours( $sent ); // Each colour is cleaned there.
		wp_send_json_success( self::colours_now() );
	}

	/**
	 * Once, on the first page seen after a plugin is activated: where to start. Only for a plugin with nothing made yet, on the
	 * pages where one lands after installing, and never again. With several at once, one line for all of them.
	 */
	public static function hello(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugin-install', 'dashboard' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$met  = (array) get_option( 'taselo_met', array() );
		$new  = array_diff_key( (array) ( $GLOBALS['taselo_products'] ?? array() ), array_flip( $met ) );
		if ( ! $new ) {
			return;
		}
		update_option( 'taselo_met', array_values( array_unique( array_merge( $met, array_map( 'strval', array_keys( $new ) ) ) ) ), false );
		$start = array();
		foreach ( $new as $slug => $product ) {
			$tell = isset( $product['hub'] ) && is_callable( $product['hub'] ) ? (array) $product['hub']() : array();
			if ( empty( $tell['facts'] ) && current_user_can( (string) ( $product['capability'] ?? 'manage_options' ) ) ) {
				$start[ $slug ] = array( (string) $product['name'], (string) ( $tell['open'] ?? __( 'Open', 'taselo-gallery' ) ) );
			}
		}
		if ( ! $start ) {
			return;
		}
		if ( 1 === count( $start ) ) {
			[ $name, $label ] = reset( $start );
			/* translators: %s: the name of a plugin. */
			$text = sprintf( __( '%s is ready.', 'taselo-gallery' ), $name );
			$url  = admin_url( 'admin.php?page=' . key( $start ) );
		} else {
			$text  = __( 'Your Taselo plugins are ready.', 'taselo-gallery' );
			$label = __( 'See where to start', 'taselo-gallery' );
			$url   = admin_url( 'admin.php?page=taselo' );
		}
		printf(
			'<div class="notice notice-success is-dismissible"><p><strong>%1$s</strong> &nbsp;<a class="button button-primary" href="%2$s">%3$s</a></p></div>',
			esc_html( $text ),
			esc_url( $url ),
			esc_html( $label )
		);
	}

	/** The main colour and the text of the theme, from the names most themes give them in their palette. */
	private static function theme_colours(): array {
		$by = array();
		$palette = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings( array( 'color', 'palette', 'theme' ) ) : array();
		foreach ( is_array( $palette ) ? $palette : array() as $one ) {
			if ( is_array( $one ) && isset( $one['slug'], $one['color'] ) && sanitize_hex_color( (string) $one['color'] ) ) {
				$by[ (string) $one['slug'] ] = (string) sanitize_hex_color( (string) $one['color'] );
			}
		}
		$pick = static function ( array $slugs ) use ( $by ): string {
			foreach ( $slugs as $slug ) {
				if ( isset( $by[ $slug ] ) ) {
					return $by[ $slug ];
				}
			}
			return '';
		};
		return array(
			'main' => $pick( array( 'primary', 'accent', 'accent-1', 'secondary', 'vivid-purple' ) ),
			'ink'  => $pick( array( 'contrast', 'foreground', 'text', 'dark', 'black' ) ),
		);
	}

	/** Black or white, whichever reads on a colour. */
	public static function ink_on( string $hex ): string {
		$hex = ltrim( (string) sanitize_hex_color( $hex ), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		[ $r, $g, $b ] = array_map( static fn( string $c ): float => hexdec( $c ) / 255, str_split( $hex, 2 ) );
		$lin = static fn( float $c ): float => $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		return 0.2126 * $lin( $r ) + 0.7152 * $lin( $g ) + 0.0722 * $lin( $b ) > 0.179 ? '#0a0a0a' : '#ffffff';
	}

	/**
	 * Saves the colours of the site, from the Settings of any Taselo plugin; with theme, or no main colour, goes back to
	 * those of the theme. The caller checks who may.
	 *
	 * @param array{main?: string, ink?: string, bg?: string, theme?: bool} $c
	 */
	public static function set_colours( array $c ): void {
		$hex  = static fn( string $key ): string => (string) sanitize_hex_color( is_string( $c[ $key ] ?? null ) ? $c[ $key ] : '' );
		if ( ! empty( $c['theme'] ) || '' === $hex( 'main' ) ) {
			delete_option( self::COLOURS );
			return;
		}
		update_option( self::COLOURS, array( 'main' => $hex( 'main' ), 'ink' => $hex( 'ink' ), 'bg' => $hex( 'bg' ) ), false );
	}

	private static function help( array $here ): void {
		$lines = array( 'WordPress ' . get_bloginfo( 'version' ), 'PHP ' . PHP_VERSION, 'Theme ' . wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ), 'Language ' . get_user_locale(), is_multisite() ? 'Multisite' : 'Single site' );
		foreach ( $here as $product ) {
			$lines[] = $product['name'] . ' ' . $product['version'];
		}
		?>
		<p class="tsl-hub__foot">
			<button type="button" class="tsl-hub__text" data-hub-open="tsl-hub-tech" aria-haspopup="dialog"><?php esc_html_e( 'Technical summary', 'taselo-gallery' ); ?></button>
		</p>
		<?php
		self::box(
			'tsl-hub-tech',
			__( 'Technical summary', 'taselo-gallery' ),
			static function () use ( $lines ): void {
				?>
				<p><?php esc_html_e( 'For a support request: versions only, nothing about you. It is sent only if you paste it.', 'taselo-gallery' ); ?></p>
				<pre class="tsl-hub__lines"><?php echo esc_html( implode( "\n", $lines ) ); ?></pre>
				<p class="tsl-hub__acts"><button type="button" class="tsl-hub__btn tsl-hub__btn--main" data-copy><?php esc_html_e( 'Copy', 'taselo-gallery' ); ?></button> <span class="tsl-hub__say" role="status"></span></p>
				<?php
			}
		);
	}
}
