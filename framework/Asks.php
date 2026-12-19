<?php
/**
 * What every Taselo plugin asks, the same way: a review on WordPress.org, our news by email, and one other
 * Taselo plugin that fits. One card, one ask at a time, at the top of the plugin's own list (of tables,
 * galleries…), and one quiet line at the bottom of it.
 *
 * - Nothing is asked before the plugin has been used: the card comes 3 days after something of it is first
 *   on the site, so the person has seen it work.
 * - The asks come in turn: the review, then the news, then another plugin. After an answer, the next one
 *   comes 3 days later, never on the same visit.
 * - Later puts the card away for 30 days, once for each ask; Close for good puts it away for ever. Per person.
 * - The review comes with Something wrong? Write to us, side by side: whoever has a problem gets help, and
 *   everyone sees both.
 * - Nothing is sent from the site: the email is written on taselo.com, the review on WordPress.org, and
 *   another plugin is installed from the Taselo hub, only by the person. The links are plain addresses, with
 *   nothing that counts who comes from here (WordPress.org, guidelines 7 and 11).
 *
 * In a plugin: 'ask' => Asks::data( $plugin, $used ) in the data of its list, P.askCard( D.ask ) at the top
 * of it and P.askLine( D.ask ) at the bottom; 'review' in its config once it is on WordPress.org.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

final class Asks {

	/** Per person: [ plugin slug => [ since, wait, done[], later[], closed ] ]. */
	private const META = 'taselo_asks';

	/** Where the news is: the form to leave an email, on taselo.com. */
	private const NEWS = 'https://taselo.com/news';

	/** Days from the first use to the first ask, between two asks, and for Later. */
	private const FIRST = 3;
	private const NEXT  = 3;
	private const LATER = 30;

	/** The asks, in their order. */
	private const STEPS = array( 'review', 'news', 'more' );

	/** Once for every Taselo plugin on the site: the answers of the card. */
	public static function register(): void {
		if ( empty( $GLOBALS['taselo_asks_hooks'] ) ) {
			$GLOBALS['taselo_asks_hooks'] = true;
			add_action( 'wp_ajax_taselo_ask', array( self::class, 'save' ) );
		}
	}

	/** What this person has done with the asks of a plugin. */
	private static function state( string $slug ): array {
		$all = get_user_meta( get_current_user_id(), self::META, true );
		$one = is_array( $all ) && isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? $all[ $slug ] : array();
		return $one + array( 'since' => 0, 'wait' => 0, 'done' => array(), 'later' => array(), 'closed' => 0 );
	}

	private static function keep( string $slug, array $state ): void {
		$user         = get_current_user_id();
		$all          = get_user_meta( $user, self::META, true );
		$all          = is_array( $all ) ? $all : array();
		$all[ $slug ] = $state;
		update_user_meta( $user, self::META, $all );
	}

	/**
	 * The card and the line for the list of a plugin, or null: not used yet, or not for this person.
	 *
	 * @param Plugin $plugin The plugin whose list it is.
	 * @param bool   $used   Whether something of it is on the site (published, for example).
	 * @return array<string, mixed>|null card: the ask of now, or null; line: the quiet line, or null.
	 */
	public static function data( Plugin $plugin, bool $used ): ?array {
		$slug = (string) $plugin->get( 'slug' );
		if ( ! $used || ! current_user_can( 'edit_posts' ) || ! str_starts_with( $slug, 'taselo-' ) ) {
			return null;
		}
		$state = self::state( $slug );
		$now   = time();
		if ( ! $state['since'] ) {
			$state['since'] = $now; // The first time it is seen in use: the asks wait from here.
			self::keep( $slug, $state );
		}
		$name   = (string) $plugin->get( 'name' );
		$review = (string) ( $plugin->config()['review'] ?? '' ); // Only once it is on WordPress.org.
		$card   = null;
		$ready  = ! $state['closed'] && $now >= $state['since'] + self::FIRST * DAY_IN_SECONDS && $now >= (int) $state['wait'];
		foreach ( $ready ? self::STEPS : array() as $step ) {
			if ( empty( $state['done'][ $step ] ) ) {
				$card = self::card( $step, $slug, $name, $review );
				if ( $card ) {
					$card['later'] = empty( $state['later'][ $step ] ) ? __( 'Later', 'taselo-gallery' ) : '';
					break;
				}
			}
		}
		return array(
			'slug'  => $slug,
			'card'  => $card,
			'line'  => '' === $review ? null : array(
				/* translators: %s: the name of the plugin, such as Taselo Tables. */
				'text' => sprintf( __( 'Do you like %s?', 'taselo-gallery' ), $name ),
				'link' => __( 'Leave a ★★★★★ review', 'taselo-gallery' ),
				'url'  => $review,
			),
			'close' => __( 'Close for good', 'taselo-gallery' ),
			'new'   => __( '(opens in a new tab)', 'taselo-gallery' ),
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'taselo_ask' ),
		);
	}

	/** One ask: its text and its buttons, or null when it has nothing to ask here. */
	private static function card( string $step, string $slug, string $name, string $review ): ?array {
		switch ( $step ) {
			case 'review':
				if ( '' === $review ) {
					return null;
				}
				return array(
					'step' => 'review',
					/* translators: %s: the name of the plugin, such as Taselo Tables. */
					'text' => sprintf( __( 'Are you getting on well with %s? A review on WordPress.org helps other small businesses find it. It takes a minute.', 'taselo-gallery' ), $name ),
					'acts' => array(
						array( 'url' => $review, 'label' => __( 'Leave a review', 'taselo-gallery' ), 'icon' => 'star', 'main' => true, 'out' => true ),
						array( 'url' => 'https://wordpress.org/support/plugin/' . $slug . '/', 'label' => __( 'Something wrong? Write to us', 'taselo-gallery' ), 'icon' => 'message', 'main' => false, 'out' => true ),
					),
				);
			case 'news':
				return array(
					'step' => 'news',
					'text' => __( 'New layouts and new Taselo plugins: our news by email, only when there is some.', 'taselo-gallery' ),
					'acts' => array(
						array( 'url' => self::NEWS, 'label' => __( 'Get our news by email', 'taselo-gallery' ), 'icon' => 'bell', 'main' => true, 'out' => true ),
					),
				);
			case 'more':
				$other = Hub::suggest( $slug );
				if ( ! $other ) {
					return null;
				}
				return array(
					'step' => 'more',
					'text' => $other['text'],
					'acts' => array(
						/* translators: %s: the name of another Taselo plugin, such as Taselo Gallery. */
						array( 'url' => $other['url'], 'label' => sprintf( __( 'See %s', 'taselo-gallery' ), $other['name'] ), 'icon' => 'plus', 'main' => true, 'out' => false ),
					),
				);
		}
		return null;
	}

	/** An ask answered, put off or closed for good: kept for this person. */
	public static function save(): void {
		check_ajax_referer( 'taselo_ask', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
		if ( ! str_starts_with( $slug, 'taselo-' ) || ! in_array( $step, self::STEPS, true ) || ! in_array( $what, array( 'done', 'later', 'closed' ), true ) ) {
			wp_send_json_error( null, 400 );
		}
		$state = self::state( $slug );
		$now   = time();
		if ( 'closed' === $what ) {
			$state['closed'] = 1;
		} elseif ( 'later' === $what ) {
			$state['later'][ $step ] = 1;
			$state['wait']           = $now + self::LATER * DAY_IN_SECONDS;
		} else {
			$state['done'][ $step ] = 1;
			$state['wait']          = $now + self::NEXT * DAY_IN_SECONDS;
		}
		self::keep( $slug, $state );
		wp_send_json_success();
	}
}
