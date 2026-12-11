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

	/** The pieces whose logo moves: see tsl-hub.css. */
	private const MOVING = array( 'gallery' );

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
		wp_enqueue_script( 'taselo-hub', $base . 'engine/tsl-hub.js', array(), (string) $build, true );
		wp_localize_script(
			'taselo-hub',
			'taseloHub',
			array(
				'copied'     => __( 'Copied', 'taselo-gallery' ),
				'start'      => __( 'Start the animation', 'taselo-gallery' ),
				'stop'       => __( 'Stop the animation', 'taselo-gallery' ),
				'again'      => __( 'Play the animation again', 'taselo-gallery' ),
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
			do_action( 'taselo_hub_foot' );
			self::help( $here );
			?>
		</div>
		<?php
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
				<?php if ( in_array( $product['short'], self::MOVING, true ) ) : // Plays once: a click plays it again. ?>
					<button type="button" class="tsl-hub__logo tsl-hub__logo--<?php echo esc_attr( $product['short'] ); ?>" data-logo="again" aria-label="<?php esc_attr_e( 'Stop the animation', 'taselo-gallery' ); ?>"><?php echo wp_kses( self::GALLERY_LOGO, Admin_Page::svg_tags() ); ?></button>
				<?php else : ?>
					<span class="tsl-hub__logo"><?php echo wp_kses( Admin_Page::logo(), Admin_Page::svg_tags() ); ?></span>
				<?php endif; ?>
				<div>
					<h3 class="tsl-hub__name">
						<span>taselo<b>.<?php echo esc_html( $product['short'] ); ?></b></span>
						<?php if ( ! empty( $tell['level'] ) ) : ?>
							<span class="tsl-badge tsl-hub__now<?php echo empty( $tell['bright'] ) ? '' : ' is-bright'; ?>"><?php echo esc_html( (string) $tell['level'] ); ?></span>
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

	private static function help( array $here ): void {
		$lines = array( 'WordPress ' . get_bloginfo( 'version' ), 'PHP ' . PHP_VERSION, 'Theme ' . wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ), 'Language ' . get_user_locale(), is_multisite() ? 'Multisite' : 'Single site' );
		foreach ( $here as $product ) {
			$lines[] = $product['name'] . ' ' . $product['version'];
		}
		?>
		<p class="tsl-hub__foot">
			<?php
			// A plain address, with nothing that counts who comes from here (WordPress.org, guidelines 7 and 11).
			foreach ( array_filter( array_column( $here, 'review', 'name' ) ) as $name => $url ) {
				self::out( $url, __( 'Leave a review', 'taselo-gallery' ), (string) $name );
			}
			?>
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
