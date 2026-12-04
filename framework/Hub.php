<?php
/**
 * Taselo Hub: the page behind "Taselo" in the menu of the admin. It comes with every Taselo
 * plugin; when several are active, the newest copy shows it.
 *
 * - The Taselo plugins that are here, each with what it tells about itself ("hub" in its config).
 * - Help, and a technical summary to copy. Nothing is sent anywhere, and no server is asked.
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
			<?php if ( count( $here ) > 1 ) : // With one plugin, the plugin itself comes first: a count of one says nothing. ?>
			<div class="tsl-hub__hero">
				<h2><?php esc_html_e( 'Your site, piece by piece.', 'taselo-gallery' ); ?></h2>
				<p>
					<?php
					/* translators: %d: number of Taselo plugins. */
					echo esc_html( sprintf( _n( '%d piece in place.', '%d pieces in place.', count( $here ), 'taselo-gallery' ), count( $here ) ) );
					?>
				</p>
			</div>
			<?php endif; ?>

			<?php // With one plugin there is no title above: this one, for screen readers, is the heading of the page. ?>
			<<?php echo count( $here ) > 1 ? 'h3' : 'h2'; ?> class="screen-reader-text"><?php esc_html_e( 'Your Taselo plugins', 'taselo-gallery' ); ?></<?php echo count( $here ) > 1 ? 'h3' : 'h2'; ?>>
			<?php
			// A piece that has levels takes a whole row, with them beside it; the others are cards.
			$tells = array_map( static fn( $product ) => isset( $product['hub'] ) && is_callable( $product['hub'] ) ? (array) $product['hub']() : array(), $here );
			$wide  = array_filter( $tells, static fn( $tell ) => ! empty( $tell['levels'] ) );
			foreach ( array_filter( array( $wide, array_diff_key( $tells, $wide ) ) ) as $row => $list ) {
				echo '<ul class="tsl-hub__here' . ( $row || ! $wide ? '' : ' is-wide' ) . ( 1 === count( $list ) || ( $wide && ! $row ) ? ' is-one' : '' ) . '">';
				foreach ( $list as $slug => $tell ) {
					self::piece_here( (string) $slug, $here[ $slug ], $tell );
				}
				echo '</ul>';
			}
			?>

			<div class="tsl-hub__foot">
				<?php
				do_action( 'taselo_hub_foot' );
				self::help( $here );
				?>
			</div>
		</div>
		<?php
	}

	/** A plugin that is here: what it tells about itself, its latest pictures, the way in. */
	private static function piece_here( string $slug, array $product, array $tell ): void {
		$text = is_callable( $product['description'] ) ? $product['description']() : (string) $product['description'];
		$pics = array_slice( array_filter( (array) ( $tell['pictures'] ?? array() ) ), 0, 8 );
		$url  = admin_url( 'admin.php?page=' . $slug );
		?>
		<li class="tsl-hub__piece<?php echo $pics ? ' has-pictures' : ''; ?><?php echo empty( $tell['levels'] ) ? '' : ' has-levels'; ?>" style="<?php echo esc_attr( self::colours( $product ) ); ?>">
			<div class="tsl-hub__body">
				<h4 class="tsl-hub__name">
					<?php if ( in_array( $product['short'], self::MOVING, true ) ) : ?>
						<?php $once = 'gallery' === $product['short']; // Plays once: a click plays it again. The others go on: a click stops them. ?>
						<button type="button" class="tsl-hub__logo tsl-hub__logo--<?php echo esc_attr( $product['short'] ); ?>" data-logo="<?php echo esc_attr( $once ? 'again' : 'stop' ); ?>" aria-label="<?php esc_attr_e( 'Stop the animation', 'taselo-gallery' ); ?>"><?php echo wp_kses( $once ? self::GALLERY_LOGO : Admin_Page::logo(), Admin_Page::svg_tags() ); ?></button>
					<?php else : ?>
						<?php echo wp_kses( Admin_Page::logo(), Admin_Page::svg_tags() ); ?>
					<?php endif; ?>
					<span>taselo<b>.<?php echo esc_html( $product['short'] ); ?></b></span>
					<span class="tsl-badge"><?php echo esc_html( 'v' . $product['version'] ); ?></span>
					<?php if ( ! empty( $tell['level'] ) ) : ?>
						<span class="tsl-badge tsl-hub__now<?php echo empty( $tell['bright'] ) ? '' : ' is-bright'; ?>"><?php echo esc_html( (string) $tell['level'] ); ?></span>
					<?php endif; ?>
				</h4>
				<p class="tsl-hub__text"><?php echo esc_html( $text ); ?></p>
				<?php if ( ! empty( $tell['facts'] ) ) : ?>
					<ul class="tsl-hub__facts">
						<?php foreach ( (array) $tell['facts'] as [ $number, $label ] ) : ?>
							<li><b><?php echo esc_html( $number ); ?></b> <?php echo esc_html( $label ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( ! empty( $tell['todo'] ) ) : ?>
					<?php [ $what, $button, $where ] = $tell['todo']; ?>
					<p class="tsl-hub__todo"><span><?php echo esc_html( (string) $what ); ?></span> <a class="tsl-hub__btn" href="<?php echo esc_url( (string) $where ); ?>"><?php echo esc_html( (string) $button ); ?></a></p>
				<?php endif; ?>
				<?php
				if ( ! empty( $tell['levels'] ) ) {
					$pics ? self::pictures( $pics ) : self::blank();
				}
				?>
				<div class="tsl-hub__acts">
					<?php if ( ! empty( $tell['new'] ) ) : ?>
						<a class="tsl-hub__btn tsl-hub__btn--main" href="<?php echo esc_url( (string) $tell['new'][1] ); ?>"><?php echo esc_html( (string) $tell['new'][0] ); ?></a>
					<?php endif; ?>
					<a class="tsl-hub__btn<?php echo empty( $tell['new'] ) ? ' tsl-hub__btn--main' : ''; ?>" href="<?php echo esc_url( $url ); ?>">
						<?php echo esc_html( (string) ( $tell['open'] ?? __( 'Open', 'taselo-gallery' ) ) ); ?>
						<span class="screen-reader-text"><?php echo esc_html( (string) $product['name'] ); ?></span>
					</a>
					<?php if ( ! empty( $tell['settings'] ) ) : ?>
						<a class="tsl-hub__btn" href="<?php echo esc_url( (string) $tell['settings'] ); ?>">
							<?php esc_html_e( 'Settings', 'taselo-gallery' ); ?>
							<span class="screen-reader-text"><?php echo esc_html( (string) $product['name'] ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</div>
			<?php
			if ( empty( $tell['levels'] ) ) {
				self::pictures( array_slice( $pics, 0, 6 ) );
			}
			self::levels( (array) ( $tell['levels'] ?? array() ) );
			?>
		</li>
		<?php
	}

	/** Where the latest pictures will be. */
	private static function blank(): void {
		echo '<div class="tsl-hub__pictures is-blank" data-n="4" aria-hidden="true"><span></span><span></span><span></span><span></span></div>';
	}

	/** @param string[] $pics */
	/** @param array<int, string|array{src: string, url?: string, name?: string}> $pics A picture, or a picture that opens what it shows. */
	private static function pictures( array $pics ): void {
		if ( ! $pics ) {
			return;
		}
		$links = array() !== array_filter( $pics, static fn( $p ): bool => is_array( $p ) && ! empty( $p['url'] ) );
		?>
		<div class="tsl-hub__pictures" data-n="<?php echo esc_attr( (string) count( $pics ) ); ?>"<?php echo $links ? '' : ' aria-hidden="true"'; ?>>
			<?php foreach ( $pics as $pic ) : ?>
				<?php $pic = is_array( $pic ) ? $pic : array( 'src' => $pic ); ?>
				<?php if ( ! empty( $pic['url'] ) ) : ?>
					<a class="tsl-hub__pic" href="<?php echo esc_url( $pic['url'] ); ?>" title="<?php echo esc_attr( (string) ( $pic['name'] ?? '' ) ); ?>">
						<img src="<?php echo esc_url( $pic['src'] ); ?>" alt="" loading="lazy" decoding="async">
						<span class="screen-reader-text"><?php echo esc_html( (string) ( $pic['name'] ?? '' ) ); ?></span>
					</a>
				<?php else : ?>
					<img src="<?php echo esc_url( $pic['src'] ); ?>" alt="" loading="lazy" decoding="async">
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * The levels of a piece side by side: what is on, what is not, what is not ready.
	 *
	 * @param array<int, array{name: string, state: string, label?: string, note?: string, items: array<int, string|array{0: string, 1: string}>}> $levels State: on, off or soon. An item with a second word is not there yet.
	 */
	private static function levels( array $levels ): void {
		if ( ! $levels ) {
			return;
		}
		// One list alone is shown whole, in two columns; several, side by side, each with its first six.
		$alone = 1 === count( $levels );
		echo '<div class="tsl-hub__levels' . ( $alone ? ' is-alone' : '' ) . '">';
		foreach ( $levels as $level ) {
			printf(
				'<section class="tsl-hub__level is-%1$s"><h5>%2$s%3$s</h5>%4$s<ul>',
				esc_attr( $level['state'] ),
				esc_html( $level['name'] ),
				empty( $level['label'] ) ? '' : ' <span class="tsl-badge">' . esc_html( $level['label'] ) . '</span>',
				empty( $level['note'] ) ? '' : '<p>' . esc_html( (string) $level['note'] ) . '</p>'
			);
			// The first six, the most wanted; the rest under one button, so the two columns read at a glance.
			$items = array_values( (array) $level['items'] );
			foreach ( $items as $n => $item ) {
				if ( 6 === $n && ! $alone ) {
					printf(
						'</ul><details class="tsl-hub__rest"><summary>%s</summary><ul>',
						/* translators: %d: number of features. */
						esc_html( sprintf( _n( 'See everything (%d more)', 'See everything (%d more)', count( $items ) - 6, 'taselo-gallery' ), count( $items ) - 6 ) )
					);
				}
				[ $text, $later ] = (array) $item + array( 1 => '' );
				echo '<li' . ( '' !== $later ? ' class="is-later"' : '' ) . '>' . esc_html( $text ) . ( '' !== $later ? ' <small>' . esc_html( $later ) . '</small>' : '' ) . '</li>';
			}
			echo count( $items ) > 6 && ! $alone ? '</ul></details></section>' : '</ul></section>';
		}
		echo '</div>';
	}

	private static function help( array $here ): void {
		$lines = array( 'WordPress ' . get_bloginfo( 'version' ), 'PHP ' . PHP_VERSION, 'Theme ' . wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ), 'Language ' . get_user_locale(), is_multisite() ? 'Multisite' : 'Single site' );
		foreach ( $here as $product ) {
			$lines[] = $product['name'] . ' ' . $product['version'];
		}
		?>
		<section class="tsl-hub__card is-line">
			<h3><?php esc_html_e( 'Help', 'taselo-gallery' ); ?></h3>
			<p><?php esc_html_e( 'Guides for every plugin, and a person who answers.', 'taselo-gallery' ); ?></p>
			<div class="tsl-hub__buttons">
				<a class="tsl-hub__btn" href="https://taselo.com/docs/" target="_blank" rel="noopener"><?php esc_html_e( 'Docs', 'taselo-gallery' ); ?></a>
				<a class="tsl-hub__btn" href="https://taselo.com/support" target="_blank" rel="noopener"><?php esc_html_e( 'Support', 'taselo-gallery' ); ?></a>
			</div>
		</section>
		<section class="tsl-hub__card">
			<details class="tsl-hub__tech">
			<summary><h3><?php esc_html_e( 'Technical summary', 'taselo-gallery' ); ?></h3> <span class="tsl-hub__btn" aria-hidden="true"><?php esc_html_e( 'Show', 'taselo-gallery' ); ?></span></summary>
			<p><?php esc_html_e( 'For a support request: versions only, nothing about you. It is sent only if you paste it.', 'taselo-gallery' ); ?></p>
			<pre class="tsl-hub__lines" tabindex="0"><?php echo esc_html( implode( "\n", $lines ) ); ?></pre>
			<button type="button" class="tsl-hub__btn" data-copy><?php esc_html_e( 'Copy', 'taselo-gallery' ); ?></button>
			<span class="tsl-hub__say" role="status"></span>
			</details>
		</section>
		<?php
	}
}
