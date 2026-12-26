<?php
/**
 * The panel of taselo.gallery: live preview, autosave, undo, draft and publish.
 *
 * Every change is kept in a draft. The site shows the published version until the draft is
 * published, or at once for galleries set to publish by themselves. Each save carries the
 * number of the last one it knows, so two people cannot overwrite each other unnoticed.
 *
 * - data()      everything the panel needs, sent with the page;
 * - preview     POST /taselo/v1/gallery/preview renders unsaved data, and saves nothing;
 * - page        part of a large gallery, for visitors (GET /taselo/v1/gallery/page);
 * - copy, rename   a gallery of the list; create and trash make a new one and delete it;
 * - trash       deleted galleries, to bring back;
 * - frame       an empty page of the site (?taselo_gallery_preview=…) with the theme's fonts
 *               and colours, shown in a frame at the width of a computer, tablet or phone.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Editor {

	private const PAGE   = 'taselo_gallery_preview';
	private const TRASH  = 'taselo_gallery_trash';
	// Followed by the id: one option for each gallery, so none of them grows too large to be saved.
	private const DRAFT  = 'taselo_gallery_draft_';
	private const HOME   = 'taselo_gallery_home'; // The order of the cards, which changes nothing on the site.
	private const FIRST  = 200; // Photos described when the panel opens; the others follow.

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'keep_css_there' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'page' ), 0 );
		add_action( 'admin_enqueue_scripts', array( $this, 'expanded' ) );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'media_item' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'media_button' ) );
		add_filter( 'bulk_actions-upload', array( $this, 'media_bulk' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'media_bulk_go' ), 10, 3 );
		add_action( 'rest_insert_attachment', array( $this, 'mark_reduced' ), 10, 2 );
		add_action( 'rest_api_init', array( $this, 'reduced_field' ) );
	}

	/** The panel opens expanded for who left it so: decided before the page is drawn. */
	public function expanded(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! str_ends_with( $screen->id, '_page_taselo-gallery' ) || ! current_user_can( $this->plugin->capability() ) ) {
			return;
		}
		wp_register_script( 'taselo-gallery-expanded', false, array(), (string) $this->plugin->get( 'version' ), false );
		wp_enqueue_script( 'taselo-gallery-expanded' );
		wp_add_inline_script(
			'taselo-gallery-expanded',
			'try{if(localStorage.getItem("taseloGalleryExpanded-' . get_current_user_id() . '")){document.documentElement.classList.add("tsl-expanded");'
			// If the panel could not start, WordPress must not stay hidden.
			. 'addEventListener("load",function(){document.querySelector(".tsl-s-bar")||document.documentElement.classList.remove("tsl-expanded")})}}catch(e){}'
		);
	}

	/** The settings of the whole site, for administrators: what is now. */
	/** The longest side of a photo too big for the server, as the panel makes it: 2560 as WordPress, or 3840. */
	private const SIDE = 'taselo_gallery_side';
	public static function side(): int {
		return 3840 === (int) get_option( self::SIDE ) ? 3840 : 2560;
	}

	private function site_settings(): ?array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return null;
		}
		$store = $this->plugin->store();
		/** An add-on adds its own settings of the site. */
		return (array) apply_filters( 'taselo_gallery_site_settings', array(
			'everywhere' => Everywhere::on(),
			'lightbox'     => Everywhere::values( $this->plugin ),
			'side'       => self::side(),
			'who'        => Plugin::who(),
			'leave'      => Leave::asked(),
			'watermark'  => Watermark::settings() + array( 'image_url' => (string) wp_get_attachment_image_url( Watermark::settings()['image'], 'full' ) ),
			'galleries'  => count( array_filter( array_keys( $store->collections() ), static fn( $id ): bool => ! $store->is_blank( (string) $id ) ) ),
			'colours'    => Framework\Hub::colours_now(), // the colours of the site, for every Taselo plugin
			'yours'      => self::yours(),
		) );
	}

	public function settings( WP_REST_Request $request ): WP_REST_Response {
		$body = (array) $request->get_json_params();
		if ( isset( $body['everywhere'] ) ) {
			Everywhere::set( ! empty( $body['everywhere'] ) );
		}
		if ( isset( $body['lightbox'] ) && is_array( $body['lightbox'] ) ) {
			Everywhere::set_values( $this->plugin, $body['lightbox'] );
		}
		if ( isset( $body['watermark'] ) && is_array( $body['watermark'] ) ) {
			Watermark::save( $body['watermark'] );
		}
		if ( isset( $body['who'] ) && in_array( $body['who'], Plugin::WHO_CAN, true ) ) {
			'edit_pages' === $body['who'] ? delete_option( Plugin::WHO ) : update_option( Plugin::WHO, $body['who'], false );
		}
		if ( isset( $body['leave'] ) ) {
			Leave::set( ! empty( $body['leave'] ) );
		}
		if ( isset( $body['colours'] ) && is_array( $body['colours'] ) ) {
			Framework\Hub::set_colours( $body['colours'] );
		}
		if ( isset( $body['side'] ) ) {
			3840 === absint( $body['side'] ) ? update_option( self::SIDE, 3840, false ) : delete_option( self::SIDE );
		}
		do_action( 'taselo_gallery_save_settings', $body );
		return new WP_REST_Response( $this->site_settings() );
	}

	public function routes(): void {
		$allowed = fn() => current_user_can( $this->plugin->capability() );
		register_rest_route(
			'taselo/v1',
			'/gallery/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'settings' ),
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
			)
		);
		foreach ( array( 'draft', 'discard', 'auto', 'photos', 'cover', 'create', 'copy', 'rename', 'info', 'trash', 'organise' ) as $name ) {
			register_rest_route(
				'taselo/v1',
				'/gallery/' . $name,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, $name ),
					'permission_callback' => $allowed,
				)
			);
		}
		register_rest_route(
			'taselo/v1',
			'/gallery/page',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'part' ),
				'permission_callback' => '__return_true', // Published photos, as on the page.
			)
		);
		register_rest_route(
			'taselo/v1',
			'/gallery/styles',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_styles' ),
				'permission_callback' => $allowed,
			)
		);
		register_rest_route(
			'taselo/v1',
			'/gallery/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $allowed,
			)
		);
	}

	/* The user's own styles: a design saved with a name, to use it in other galleries ---------------- */

	private const STYLES = 'taselo_gallery_styles';

	/** @return array<int, array{id: string, name: string, values: array<string, mixed>}> */
	public function styles(): array {
		$saved = get_option( self::STYLES, array() );
		if ( ! is_array( $saved ) ) {
			return array();
		}
		return array_values( array_map( fn( $s ) => is_array( $s ) ? array_replace( $s, array( 'values' => $this->plugin->become( (array) ( $s['values'] ?? array() ) ) ) ) : $s, $saved ) );
	}

	public function save_styles( WP_REST_Request $request ): WP_REST_Response {
		$body = (array) $request->get_json_params();
		$keys = array_flip( $this->plugin->style_keys() );
		$out  = array();
		foreach ( (array) ( $body['styles'] ?? array() ) as $style ) {
			$name = is_array( $style ) ? mb_substr( sanitize_text_field( (string) ( $style['name'] ?? '' ) ), 0, 40 ) : '';
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				'id'     => sanitize_key( (string) ( $style['id'] ?? '' ) ) ?: uniqid(),
				'name'   => $name,
				'values' => array_intersect_key( Framework\Options::resolve( $this->plugin->options(), (array) ( $style['values'] ?? array() ), array() ), $keys ),
			);
		}
		update_option( self::STYLES, $out, false );
		return new WP_REST_Response( $out );
	}

	/** Unsaved data in, HTML out: the whole gallery, or one part of it. */
	public function preview( WP_REST_Request $request ): WP_REST_Response {
		$body  = (array) $request->get_json_params();
		$asked = sanitize_key( (string) ( $body['collection'] ?? '' ) );
		$clean = $this->plugin->clean( $this->keep_css( $asked, (array) ( $body['data'] ?? array() ) ) );
		foreach ( (array) ( $body['meta'] ?? array() ) as $id => $draft ) {
			if ( is_array( $draft ) ) {
				$this->plugin->drafts[ absint( $id ) ] = Plugin::clean_meta( $draft );
			}
		}
		$record = $this->record( $asked );
		foreach ( $record['meta'] as $id => $draft ) {
			$this->plugin->drafts[ $id ] = ( $this->plugin->drafts[ $id ] ?? array() ) + Plugin::clean_meta( (array) $draft );
		}
		$opts = Framework\Options::resolve( $this->plugin->options(), array(), $clean );
		if ( is_array( $body['part'] ?? null ) ) {
			$part = $body['part'];
			$tags = array_values( array_filter( array_map( 'sanitize_key', (array) ( $part['tags'] ?? array() ) ) ) );
			return new WP_REST_Response( $this->plugin->part_of( $clean, $opts, absint( $part['from'] ?? 0 ), $tags, absint( $part['seed'] ?? 0 ) ) );
		}
		return new WP_REST_Response( array( 'html' => $this->plugin->render_html( $clean, $opts + array( '_collection' => $asked, '_panel' => true ) ) ) );
	}

	/** One part of a large gallery. */
	public function part( WP_REST_Request $request ): WP_REST_Response {
		$id = sanitize_key( (string) $request->get_param( 'collection' ) );
		if ( ! isset( $this->plugin->store()->collections()[ $id ] ) ) {
			return new WP_REST_Response( array(), 404 );
		}
		$attributes = json_decode( (string) $request->get_param( 'attributes' ), true );
		$tags       = array_values( array_filter( array_map( 'sanitize_key', explode( ',', (string) $request->get_param( 'tags' ) ) ) ) );
		$response   = new WP_REST_Response( $this->plugin->part( $id, is_array( $attributes ) ? $attributes : array(), absint( $request->get_param( 'from' ) ), $tags, absint( $request->get_param( 'seed' ) ) ) );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	/** Details of photos the panel does not know yet. */
	public function info( WP_REST_Request $request ): WP_REST_Response {
		$ids  = array_slice( array_filter( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ), 0, 500 );
		$meta = $this->record( sanitize_key( (string) $request->get_param( 'collection' ) ) )['meta'];
		return new WP_REST_Response( (object) $this->photos_of( $ids, $meta ) );
	}

	/** @return array<int, array<string, mixed>> */
	private function photos_of( array $ids, array $meta ): array {
		_prime_post_caches( $ids, false, true );
		$out = array();
		foreach ( $ids as $id ) {
			if ( $id && wp_attachment_is_image( $id ) ) {
				$out[ $id ] = array_replace( $this->photo( $id ), (array) ( $meta[ $id ] ?? array() ) );
			}
		}
		return $out;
	}

	/* Trash ------------------------------------------------------------------------------- */

	/** Whether it has been saved: WordPress also says no when nothing changes. */
	private static function write( string $option, array $value ): bool {
		return update_option( $option, $value, false ) || get_option( $option ) === $value;
	}

	/** A new gallery with the same id must not find the draft of this one, nor what an add-on kept of it. */
	private function forget( string $id ): void {
		delete_option( self::DRAFT . $id );
		do_action( 'taselo_gallery_forgotten', $id );
	}

	/** Called before a gallery is deleted. Says whether the trash has it. */
	public function to_trash( string $id ): bool {
		$store = $this->plugin->store();
		$all   = get_option( self::TRASH, array() );
		$all   = is_array( $all ) ? $all : array();
		// Another gallery with the same id may be in the trash already: both stay.
		$key = $id;
		for ( $i = 2; isset( $all[ $key ] ); $i++ ) {
			$key = $id . '__' . $i;
		}
		$all[ $key ] = array(
			'id'       => $id,
			'name'     => $store->name( $id ),
			'time'     => time(),
			'at'       => (int) array_search( $id, array_map( 'strval', array_keys( $store->collections() ) ), true ),
			'data'     => $store->data( $id ),
			'record'   => $this->record( $id ),
		);
		if ( ! self::write( self::TRASH, $all ) ) {
			return false;
		}
		/** In the trash under $key: an add-on moves there what it kept of the gallery, before it is forgotten. */
		do_action( 'taselo_gallery_trashed', $id, $key );
		$this->forget( $id );
		return true;
	}

	/** @return string[] The ids of the galleries in the trash. */
	private function buried(): array {
		$out = array();
		foreach ( (array) get_option( self::TRASH, array() ) as $key => $t ) {
			$out[] = (string) ( $t['id'] ?? $key );
		}
		return $out;
	}

	/** @return array<int, array{id: string, name: string, label: string, count: int}> */
	/** The gallery the address asks for, when it is not there any more: its key in the trash, or its id if it is gone for good. */
	private function lost( string $open ): string {
		$asked = isset( $_GET['collection'] ) ? sanitize_key( wp_unslash( $_GET['collection'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		if ( '' === $asked || $asked === $open ) {
			return '';
		}
		$key = $asked;
		foreach ( (array) get_option( self::TRASH, array() ) as $k => $t ) {
			$key = (string) ( $t['id'] ?? $k ) === $asked ? (string) $k : $key; // the last one deleted
		}
		return $key;
	}

	private function trashed(): array {
		$out = array();
		foreach ( (array) get_option( self::TRASH, array() ) as $id => $t ) {
			$out[] = array(
				'id'    => (string) $id,
				'name'  => (string) $t['name'],
				'label' => wp_date( get_option( 'date_format' ), (int) $t['time'] ),
				'kind'  => 'album' === ( $t['data']['kind'] ?? '' ) ? 'album' : 'photos',
				'count' => 'album' === ( $t['data']['kind'] ?? '' ) ? count( (array) ( $t['data']['albums'] ?? array() ) ) : array_sum( self::parts( (array) $t['data'] ) ),
				'parts' => self::parts( (array) $t['data'] ),
			);
		}
		return array_reverse( $out ); // The last deleted first.
	}

	/** Moves to the trash, brings back or deletes for good: one, or several together. */
	public function trash( WP_REST_Request $request ): WP_REST_Response {
		$ids = $request->get_param( 'ids' );
		if ( ! is_array( $ids ) ) {
			return $this->trash_one( $request );
		}
		$keys = array();
		foreach ( array_filter( $ids, 'is_string' ) as $id ) {
			$one = new WP_REST_Request( 'POST' );
			$one->set_body_params( array( 'id' => $id, 'action' => (string) $request->get_param( 'action' ) ) );
			$done = $this->trash_one( $one );
			if ( $done->get_status() < 400 ) {
				$keys[] = (string) ( $done->get_data()['key'] ?? $id );
			}
		}
		return new WP_REST_Response(
			array(
				'keys'      => $keys,
				'trash'     => $this->trashed(),
				'galleries' => $this->galleries(),
			)
		);
	}

	private function trash_one( WP_REST_Request $request ): WP_REST_Response {
		$id = sanitize_key( (string) $request->get_param( 'id' ) );
		if ( 'move' === $request->get_param( 'action' ) ) {
			$store = $this->plugin->store();
			if ( ! isset( $store->collections()[ $id ] ) ) {
				return new WP_REST_Response( array(), 400 );
			}
			$before = $store->collections();
			if ( ! $this->to_trash( $id ) ) {
				return new WP_REST_Response( array(), 500 );
			}
			$store->remove( $id, true, $this->buried() );
			if ( ! isset( $before[ $store->default_id() ] ) ) {
				$this->born( $store->default_id() ); // The empty one that has taken its place.
			}
			return new WP_REST_Response(
				array(
					'key'       => (string) array_key_last( (array) get_option( self::TRASH, array() ) ),
					'trash'     => $this->trashed(),
					'galleries' => $this->galleries(),
				)
			);
		}
		$all = get_option( self::TRASH, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $id ] ) ) {
			return new WP_REST_Response( array(), 404 );
		}
		$t   = $all[ $id ];
		$key = $id;
		unset( $all[ $key ] );
		if ( 'delete' === $request->get_param( 'action' ) ) {
			update_option( self::TRASH, $all, false );
			do_action( 'taselo_gallery_trash_emptied', $key );
			$gone = (string) ( $t['id'] ?? $key );
			if ( ! isset( $this->plugin->store()->collections()[ $gone ] ) && ! in_array( $gone, $this->buried(), true ) ) {
				do_action( 'taselo_gallery_deleted', $gone );
			}
			return new WP_REST_Response( array( 'trash' => $this->trashed() ) );
		}
		$store = $this->plugin->store();
		$id    = (string) ( $t['id'] ?? $id );
		$empty = $this->only_empty();
		$store->bring_back( $id, (string) $t['name'], (array) $t['data'], isset( $t['at'] ) ? (int) $t['at'] : null, $this->untouched( $id ) );
		if ( '' !== $empty && $empty !== $id ) {
			// The empty one that had taken its place.
			$store->remove( $empty );
			$this->forget( $empty );
			$store->rename( $id, (string) $t['name'] ); // The empty one may have had this name.
		}
		$this->forget( $id );
		$this->keep( $id, (array) ( $t['record'] ?? array() ) + $this->record( $id ), (int) ( $t['record']['changed'] ?? 0 ) );
		update_option( self::TRASH, $all, false );
		/** Back from the trash, where it was under $key. */
		do_action( 'taselo_gallery_restored', $id, $key );
		return new WP_REST_Response(
			array(
				'id'        => $id,
				'trash'     => $this->trashed(),
				'galleries' => $this->galleries(),
			)
		);
	}

	/* Draft and publish ------------------------------------------------------------ */

	/**
	 * Born is the first number of a gallery: a panel with a smaller one was opened on another
	 * gallery, deleted since, that had the same id.
	 *
	 * Changed is when it was last changed (0 when it is not known).
	 *
	 * @return array{rev: int, born: int, changed: int, auto: bool, data: ?array<string, mixed>, meta: array<int, mixed>}
	 */
	public function record( string $id ): array {
		$one = get_option( self::DRAFT . $id, array() );
		return array_replace( array( 'rev' => 0, 'born' => 0, 'changed' => 0, 'auto' => false, 'data' => null, 'meta' => array() ), is_array( $one ) ? $one : array() );
	}

	/** Changed: when it was changed, if not now. */
	public function keep( string $id, array $record, ?int $changed = null ): void {
		$record['changed'] = $changed ?? time();
		self::write( self::DRAFT . $id, $record );
	}

	/** The gallery a request is about, or null when it has been deleted. Nothing asked means the first. */
	public function asked( mixed $id, mixed $rev = null ): ?string {
		$store = $this->plugin->store();
		$id    = sanitize_key( is_scalar( $id ) ? (string) $id : '' );
		if ( '' === $id ) {
			return $store->default_id();
		}
		if ( ! isset( $store->collections()[ $id ] ) ) {
			return null;
		}
		return is_numeric( $rev ) && (int) $rev < $this->record( $id )['born'] ? null : $id;
	}

	public function gone(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'code'    => 'taselo_gone',
				'message' => __( 'This gallery has been deleted.', 'taselo-gallery' ),
			),
			404
		);
	}

	/** Who may write CSS for the site, as WordPress says. */
	private static function may_css(): bool {
		return current_user_can( 'edit_css' );
	}

	/** The gallery's own CSS stays what it is, in what is saved by those who may not write it. */
	public function keep_css( string $id, array $data ): array {
		if ( ! self::may_css() ) {
			$store           = $this->plugin->store();
			$now             = isset( $store->collections()[ $id ] ) ? $this->record( $id )['data'] ?? $store->data( $id ) : array();
			$data['own_css'] = (string) ( $now['own_css'] ?? '' );
		}
		return $data;
	}

	/** The same for the address that saves the data of any Taselo plugin. */
	public function keep_css_there( mixed $response, array $handler, WP_REST_Request $request ): mixed {
		if ( 'POST' === $request->get_method() && '/taselo/v1/gallery' === untrailingslashit( $request->get_route() ) && ! self::may_css() ) {
			$body = $request->get_json_params();
			if ( is_array( $body ) ) {
				$store           = $this->plugin->store();
				$body['data']    = (array) ( $body['data'] ?? array() );
				$body['data']['own_css'] = (string) ( $store->data( (string) $request->get_param( 'collection' ) )['own_css'] ?? '' );
				$request->set_body( (string) wp_json_encode( $body ) );
			}
		}
		return $response;
	}

	/** Saves a draft, and publishes it when asked. */
	public function draft( WP_REST_Request $request ): WP_REST_Response {
		$body   = (array) $request->get_json_params();
		$store  = $this->plugin->store();
		$id     = $this->asked( $body['collection'] ?? '', $body['rev'] ?? null );
		if ( null === $id ) {
			return $this->gone();
		}
		$record = $this->record( $id );
		if ( (int) ( $body['rev'] ?? 0 ) !== $record['rev'] && empty( $body['force'] ) ) {
			return new WP_REST_Response(
				array(
					'code'    => 'taselo_changed',
					'message' => __( 'Someone else has changed this gallery.', 'taselo-gallery' ),
				),
				409
			);
		}
		if ( isset( $body['name'] ) ) {
			$store->rename( $id, (string) $body['name'] );
		}
		$sent   = $this->keep_css( $id, (array) ( $body['data'] ?? array() ) );
		$live   = $store->data( $id );
		$before = $record['data'] ?? $live;
		$clean  = $this->plugin->kept( $this->plugin->clean( $sent ), $sent, $before );
		$meta   = $record['meta'];
		foreach ( (array) ( $body['meta'] ?? array() ) as $photo => $values ) {
			if ( is_array( $values ) ) {
				$meta[ absint( $photo ) ] = array_replace( (array) ( $meta[ absint( $photo ) ] ?? array() ), self::draft_meta( $values ) );
			}
		}
		++$record['rev'];
		if ( ! empty( $body['publish'] ) || $record['auto'] ) {
			do_action( 'taselo_gallery_replacing', $id, $this );
			$this->plugin->before = $before;
			$store->save( $clean + array( 'meta' => $meta ), $id );
			$this->plugin->before = null;
			$record['data']       = null;
			$record['meta']       = array();
		} else {
			// Back to what the site shows: nothing left to publish.
			$same           = ! $meta && self::print_of( $clean ) === self::print_of( $this->plugin->kept( $this->plugin->clean( $live ), $live, $live ) );
			$record['data'] = $same ? null : $clean;
			$record['meta'] = $meta;
		}
		$this->keep( $id, $record );
		return new WP_REST_Response(
			array(
				'rev'   => $record['rev'],
				'draft' => null !== $record['data'] || (bool) $record['meta'],
			)
		);
	}

	/** @return array<string, string|int> */
	private static function draft_meta( array $values ): array {
		$clean = Plugin::clean_meta( $values );
		$out   = array_intersect_key( $clean, array_flip( array( 'alt', 'caption', 'text' ) ) );
		if ( isset( $clean['focus'] ) ) {
			[ $out['fx'], $out['fy'] ] = $clean['focus'];
		}
		return $out;
	}

	/** The same values give the same text, whatever the order of the keys. */
	public static function print_of( array $data ): string {
		ksort( $data );
		return (string) wp_json_encode( $data );
	}

	/** Back to the published version. */
	public function discard( WP_REST_Request $request ): WP_REST_Response {
		$id = $this->asked( $request->get_param( 'collection' ), $request->get_param( 'rev' ) );
		if ( null === $id ) {
			return $this->gone();
		}
		$record         = $this->record( $id );
		$record['data'] = null;
		$record['meta'] = array();
		++$record['rev'];
		$this->keep( $id, $record );
		return new WP_REST_Response( array_intersect_key( $this->data( $id ), array_flip( array( 'data', 'photos', 'rev' ) ) ) );
	}

	/** Publish every change by itself, or wait for the button. */
	public function auto( WP_REST_Request $request ): WP_REST_Response {
		$id = $this->asked( $request->get_param( 'collection' ), $request->get_param( 'rev' ) );
		if ( null === $id ) {
			return $this->gone();
		}
		$record         = $this->record( $id );
		$record['auto'] = (bool) $request->get_param( 'auto' );
		$this->keep( $id, $record, $record['changed'] );
		return new WP_REST_Response( array( 'auto' => $record['auto'] ) );
	}

	/* From the block editor ---------------------------------------------------------- */

	/** The photos of a gallery, chosen in the block editor: published at once, and kept in the draft too. */
	public function photos( WP_REST_Request $request ): WP_REST_Response {
		$store  = $this->plugin->store();
		$id     = $this->asked( $request->get_param( 'collection' ) );
		if ( null === $id ) {
			return $this->gone();
		}
		$photos = array_map( 'absint', (array) $request->get_param( 'photos' ) );
		do_action( 'taselo_gallery_replacing', $id, $this );
		$store->save( $this->with_photos( $store->data( $id ), $photos ), $id );
		$record = $this->record( $id );
		if ( null !== $record['data'] ) {
			$record['data'] = $this->plugin->clean( $this->with_photos( $record['data'], $photos ) );
		}
		++$record['rev'];
		$this->keep( $id, $record );
		return new WP_REST_Response( array( 'photos' => Items::photos( $store->data( $id ) ) ) );
	}

	/** New photos take the place of the old ones; videos and texts stay where they are. */
	private function with_photos( array $data, array $photos ): array {
		$queue = Items::of_photos( $photos );
		$next  = array();
		foreach ( Items::of( $data ) as $item ) {
			$next[] = 'photo' === $item['kind'] ? array_shift( $queue ) : $item;
		}
		return array_replace( $data, array( 'items' => array_values( array_filter( array_merge( $next, $queue ) ) ) ) );
	}

	/** Whether nobody has put anything in a gallery yet, not even in its draft. */
	private function untouched( string $id ): bool {
		$record = $this->record( $id );
		return $this->plugin->store()->is_blank( $id ) && null === $record['data'] && ! $record['meta'];
	}

	/** The empty gallery, when there is no other. */
	private function only_empty(): string {
		$store = $this->plugin->store();
		$first = $store->default_id();
		return 1 === count( $store->collections() ) && $this->untouched( $first ) ? $first : '';
	}

	/** A gallery that begins now. */
	private function born( string $id ): void {
		$this->forget( $id );
		$now = time();
		$this->keep( $id, array( 'rev' => $now, 'born' => $now ) + $this->record( $id ) );
	}

	/** A new gallery, or a copy of another. Never with the id of one in the trash: blocks still name that one. */
	public function fresh( string $name, ?string $from = null ): string {
		$id = $this->plugin->store()->create( $name, $from, $this->buried() );
		$this->born( $id );
		return $id;
	}

	/** A new gallery: the empty one that is there from the beginning becomes the first. */
	public function begin( string $name ): string {
		$store = $this->plugin->store();
		$empty = $this->only_empty();
		if ( '' !== $empty && ! in_array( $empty, $this->buried(), true ) ) {
			$store->rename( $empty, $name );
			return $empty;
		}
		$id = $this->fresh( $name );
		if ( '' !== $empty ) {
			$store->remove( $empty );
			$this->forget( $empty );
			$store->rename( $id, $name ); // The empty one may have had this name.
		}
		return $id;
	}

	/** A new gallery with these photos. */
	public function create( WP_REST_Request $request ): WP_REST_Response {
		$store = $this->plugin->store();
		$name  = sanitize_text_field( (string) $request->get_param( 'name' ) );
		$album = 'album' === $request->get_param( 'kind' );
		$from  = $request->get_param( 'data' );
		$name  = '' !== $name ? $name : ( $album ? __( 'New album', 'taselo-gallery' ) : __( 'New gallery', 'taselo-gallery' ) );
		$id    = $album ? $this->fresh( $name ) : $this->begin( $name );
		if ( $album ) {
			$data = array_replace( $store->data( $id ), array( 'kind' => 'album', 'albums' => (array) $request->get_param( 'albums' ) ) );
		} elseif ( is_array( $from ) ) {
			// The photos an album was holding, with their own style.
			$data = array_replace( $this->plugin->clean( $this->keep_css( '', $from ) ), array( 'kind' => 'photos', 'albums' => array(), 'entries' => array(), 'cover' => 0 ) );
		} else {
			$data = $this->with_photos( $store->data( $id ), array_map( 'absint', (array) $request->get_param( 'photos' ) ) );
		}
		$store->save( $data, $id );
		return new WP_REST_Response(
			array(
				'id'     => $id,
				'name'   => $store->name( $id ),
				'photos' => Items::photos( $store->data( $id ) ),
				'galleries' => $this->galleries(),
			)
		);
	}

	/** A copy of a gallery, with its draft. */
	public function copy( WP_REST_Request $request ): WP_REST_Response {
		$store = $this->plugin->store();
		$from  = sanitize_key( (string) $request->get_param( 'id' ) );
		if ( ! isset( $store->collections()[ $from ] ) ) {
			return new WP_REST_Response( array(), 404 );
		}
		$id    = $this->fresh( $store->name( $from ), $from );
		do_action( 'taselo_gallery_copied', $id, $from );
		$draft = $this->record( $from )['data'];
		if ( null !== $draft ) {
			$this->keep( $id, array( 'data' => $draft ) + $this->record( $id ) );
		}
		return new WP_REST_Response(
			array(
				'id'   => $id,
				'name' => $store->name( $id ),
			)
		);
	}

	/** Changes what the site shows and the draft together: for what is arranged on the page of the galleries. */
	public function amend( string $id, callable $change ): void {
		$store = $this->plugin->store();
		do_action( 'taselo_gallery_replacing', $id, $this );
		$store->save( $change( $store->data( $id ) ), $id );
		$record = $this->record( $id );
		if ( null !== $record['data'] ) {
			$record['data'] = $this->plugin->clean( $change( $record['data'] ) );
		}
		++$record['rev'];
		$this->keep( $id, $record );
	}

	/**
	 * The page of the galleries: the order of the cards, what is in each album, and covers.
	 * Saved at once, on the site too.
	 */
	public function organise( WP_REST_Request $request ): WP_REST_Response {
		$names = $this->plugin->store()->collections();
		if ( is_array( $request->get_param( 'order' ) ) ) {
			update_option( self::HOME, array_values( array_intersect( array_map( 'sanitize_key', array_filter( $request->get_param( 'order' ), 'is_string' ) ), array_map( 'strval', array_keys( $names ) ) ) ), false );
		}
		// Album => its galleries in order; album => what a gallery is called there.
		$entries = (array) $request->get_param( 'entries' );
		foreach ( (array) $request->get_param( 'items' ) + array_fill_keys( array_keys( $entries ), null ) as $album => $ids ) {
			$album = sanitize_key( (string) $album );
			if ( ! isset( $names[ $album ] ) ) {
				continue;
			}
			$this->amend(
				$album,
				static function ( array $data ) use ( $ids, $entries, $album ): array {
					if ( is_array( $ids ) ) {
						$data['albums'] = array_values( $ids );
					}
					$data['entries'] = array_replace( (array) ( $data['entries'] ?? array() ), array_filter( (array) ( $entries[ $album ] ?? array() ), 'is_array' ) );
					return $data;
				}
			);
		}
		foreach ( (array) $request->get_param( 'covers' ) as $id => $image ) {
			$id = sanitize_key( (string) $id );
			if ( isset( $names[ $id ] ) ) {
				$this->amend( $id, static fn( array $data ) => array_replace( $data, array( 'cover' => absint( $image ) ) ) );
			}
		}
		return new WP_REST_Response( array( 'galleries' => $this->galleries() ) );
	}

	public function rename( WP_REST_Request $request ): WP_REST_Response {
		$store = $this->plugin->store();
		$id    = sanitize_key( (string) $request->get_param( 'id' ) );
		if ( ! isset( $store->collections()[ $id ] ) ) {
			return new WP_REST_Response( array(), 404 );
		}
		$store->rename( $id, (string) $request->get_param( 'name' ) );
		$this->keep( $id, $this->record( $id ) );
		return new WP_REST_Response( array( 'galleries' => $this->galleries() ) );
	}

	/** What Taselo Hub shows: how many galleries and photos, and the galleries changed last. */
	public function summary(): array {
		$store  = $this->plugin->store();
		$photos = array();
		$count  = 0;
		$of     = array(); // photo => the first gallery it is in
		foreach ( array_keys( $store->collections() ) as $id ) {
			if ( $this->untouched( (string) $id ) ) {
				continue;
			}
			$count++;
			$data   = $this->record( (string) $id )['data'] ?? $store->data( (string) $id );
			$these  = Items::photos( $data );
			$photos = array_merge( $photos, $these );
			$of    += array_fill_keys( $these, (string) $id );
		}
		$photos = array_values( array_unique( $photos ) );
		// Photos with no description (alt text): said once, with the way to the first gallery that has some, showing only them.
		update_meta_cache( 'post', $photos );
		$bare = array_values( array_filter( $photos, static fn( int $p ): bool => '' === trim( (string) get_post_meta( $p, '_wp_attachment_image_alt', true ) ) ) );
		// The galleries changed last, each one opening in the panel. Private ones stay out of sight.
		$recent = array_filter( $this->galleries(), static fn( array $g ): bool => ! $g['blank'] && '' !== $g['picture'] );
		usort( $recent, static fn( array $a, array $b ): int => (int) $b['changed'] <=> (int) $a['changed'] );
		$slug     = (string) $this->plugin->get( 'slug' );
		$pictures = array_map(
			static fn( array $g ): array => array(
				'src'   => $g['picture'],
				'title' => $g['name'],
				/* translators: %s: name of a gallery. */
				'name' => sprintf( __( 'Open %s', 'taselo-gallery' ), $g['name'] ),
				'url'  => admin_url( 'admin.php?page=' . $slug . '&collection=' . rawurlencode( $g['id'] ) ),
			),
			array_slice( $recent, 0, 8 )
		);
		$tell = array(
			'facts'    => $count ? array(
				array( number_format_i18n( $count ), _nx( 'gallery', 'galleries', $count, 'how many, after the number', 'taselo-gallery' ) ),
				array( number_format_i18n( count( $photos ) ), _nx( 'photo', 'photos', count( $photos ), 'how many, after the number', 'taselo-gallery' ) ),
			) : array(),
			'pictures' => array_values( $pictures ),
			'open'     => $count ? __( 'Open the galleries', 'taselo-gallery' ) : __( 'Create your first gallery', 'taselo-gallery' ),
			'new'      => $count ? array( __( 'New gallery', 'taselo-gallery' ), admin_url( 'admin.php?page=' . $slug . '&new=1' ) ) : array(),
			'todo'     => $bare ? array(
				/* translators: %d: how many photos have no description */
				sprintf( _n( '%d photo has no description.', '%d photos have no description.', count( $bare ), 'taselo-gallery' ), count( $bare ) ),
				__( 'Add descriptions', 'taselo-gallery' ),
				admin_url( 'admin.php?page=' . $slug . '&collection=' . rawurlencode( $of[ $bare[0] ] ?? '' ) . '&show=missing' ),
			) : array(),
			'settings' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=taselo-gallery&settings=1' ) : '',
			// What it does, in one list (an add-on puts its own beside it).
			'levels'   => array(
				array(
					'name'  => __( 'What it does', 'taselo-gallery' ),
					'state' => 'on',
					'items' => array(
						__( 'Galleries and photos without limits', 'taselo-gallery' ),
						__( 'Nine layouts, with no gaps', 'taselo-gallery' ),
						__( 'Heights that fit the screen and the words over the photos', 'taselo-gallery' ),
						__( 'All your photos in one large space: add, search, order', 'taselo-gallery' ),
						__( 'Upload folders, .zip and .tar files; add photos from the media library', 'taselo-gallery' ),
						__( 'Lightbox, also for every image of the site', 'taselo-gallery' ),
						__( 'My styles: save a design and use it again', 'taselo-gallery' ),
						__( 'See where each gallery is shown, and edit it from the page', 'taselo-gallery' ),
						__( 'Make one photo larger by dragging it', 'taselo-gallery' ),
						__( 'Six photo colours and five effects', 'taselo-gallery' ),
						__( 'Your video and audio files, and YouTube, Vimeo, Dailymotion and TikTok videos', 'taselo-gallery' ),
						__( 'Categories, “Show more” and page numbers', 'taselo-gallery' ),
						__( 'Hidden photos: in the gallery, not on the site', 'taselo-gallery' ),
						__( 'Albums: a cover for each gallery, on the page', 'taselo-gallery' ),
						__( 'Galleries with a password', 'taselo-gallery' ),
						__( 'Export galleries to a file, and import them on another site', 'taselo-gallery' ),
						__( 'Drafts, undo and trash', 'taselo-gallery' ),
						__( 'WordPress galleries, and those of other gallery plugins, become Taselo galleries', 'taselo-gallery' ),
						__( 'Elementor galleries become Taselo galleries with one click', 'taselo-gallery' ),
						__( 'Sites in more than one language, with WPML or Polylang', 'taselo-gallery' ),
						__( 'AI assistants such as Claude can make and change your galleries', 'taselo-gallery' ),
					),
				),
			),
		);
		/** An add-on adds what it brings. */
		return (array) apply_filters( 'taselo_gallery_hub', $tell );
	}

	/**
	 * What a gallery holds, by kind: photos, videos (files, YouTube, Vimeo), audio and texts.
	 *
	 * @return array{photos: int, videos: int, audio: int, texts: int}
	 */
	private static function parts( array $data ): array {
		$kinds = array_count_values( array_column( Items::of( $data ), 'kind' ) );
		return array(
			'photos' => $kinds['photo'] ?? 0,
			'videos' => array_sum( array_diff_key( $kinds, array_flip( array( 'photo', 'audio', 'text' ) ) ) ),
			'audio'  => $kinds['audio'] ?? 0,
			'texts'  => $kinds['text'] ?? 0,
		);
	}

	/**
	 * The galleries of the list, as their editors see them (draft included).
	 *
	 * @return array<int, array{id: string, name: string, kind: string, count: int, thumb: string}>
	 */
	public function galleries(): array {
		$store = $this->plugin->store();
		$all   = array();
		$cover = array();
		$names = $store->collections();
		$uses  = Uses::map( $this->plugin );
		wp_prime_option_caches( array_map( static fn( $id ) => self::DRAFT . $id, array_keys( $names ) ) );
		$order = array_intersect( (array) get_option( self::HOME, array() ), array_map( 'strval', array_keys( $names ) ) );
		foreach ( array_replace( array_intersect_key( array_fill_keys( $order, '' ), $names ), $names ) as $id => $name ) {
			$record      = $this->record( (string) $id );
			$data        = $record['data'] ?? $store->data( (string) $id );
			$cover[ $id ] = 'album' === ( $data['kind'] ?? '' ) ? 0 : ( absint( $data['cover'] ?? 0 ) ?: $this->first_image( $data ) );
			$live         = $store->data( (string) $id );
			$all[]       = array(
				'id'    => (string) $id,
				'name'  => $name,
				'kind'  => 'album' === ( $data['kind'] ?? '' ) ? 'album' : 'photos',
				'count' => 'album' === ( $data['kind'] ?? '' ) ? count( array_intersect( (array) ( $data['albums'] ?? array() ), array_map( 'strval', array_keys( $store->collections() ) ) ) ) : array_sum( self::parts( $data ) ),
				'parts' => self::parts( $data ),
				'live'  => (bool) Items::of( $live ),
				'blank' => $this->untouched( (string) $id ),
				'auto'  => Plugin::fills_itself( $data ), // photos are not added to it by hand
				// Without it, the number of a gallery began from when it was created.
				'changed' => $record['changed'] ?: ( $record['rev'] > 1000000000 ? $record['rev'] : 0 ),
				'own'   => absint( $data['cover'] ?? 0 ),
				'pages' => $uses[ (string) $id ] ?? array(),
				'items' => 'album' === ( $data['kind'] ?? '' ) ? array_values( (array) ( $data['albums'] ?? array() ) ) : array(),
				'entries' => 'album' === ( $data['kind'] ?? '' ) ? array_map( static fn( $e ) => $e + array( 'thumb' => $e['cover'] ? (string) wp_get_attachment_image_url( $e['cover'], 'medium' ) : '' ), (array) ( $data['entries'] ?? array() ) ) : array(),
			);
		}
		// An album shows its own cover, or that of its first gallery.
		foreach ( $all as $i => $g ) {
			if ( 'album' === $g['kind'] ) {
				$data               = $this->record( $g['id'] )['data'] ?? $store->data( $g['id'] );
				$first             = (string) ( array_values( array_intersect( (array) ( $data['albums'] ?? array() ), array_map( 'strval', array_keys( $cover ) ) ) )[0] ?? '' );
				$cover[ $g['id'] ] = absint( $data['cover'] ?? 0 ) ?: ( absint( $data['entries'][ $first ]['cover'] ?? 0 ) ?: ( $cover[ $first ] ?? 0 ) );
			}
		}
		_prime_post_caches( array_values( array_filter( $cover ) ), false, true );
		foreach ( $all as $i => $g ) {
			$all[ $i ]['thumb']   = $cover[ $g['id'] ] ? (string) wp_get_attachment_image_url( $cover[ $g['id'] ], 'thumbnail' ) : '';
			$all[ $i ]['picture'] = $cover[ $g['id'] ] ? (string) wp_get_attachment_image_url( $cover[ $g['id'] ], 'medium' ) : '';
			$all[ $i ]['entries'] = (object) $g['entries'];
		}
		return $all;
	}

	/** The first photo of a gallery, or the cover of its first video. */
	private function first_image( array $data ): int {
		foreach ( Items::of( $data ) as $item ) {
			$image = absint( 'photo' === $item['kind'] ? $item['id'] : ( $item['poster'] ?? 0 ) );
			if ( $image ) {
				return $image;
			}
		}
		return 0;
	}

	/**
	 * The cover of a YouTube or Vimeo video, saved once in the media library. Asked by the
	 * server when an editor adds the video: visitors' browsers never contact those sites
	 * until they press play.
	 */
	public function cover( WP_REST_Request $request ): WP_REST_Response {
		$url   = esc_url_raw( (string) $request->get_param( 'url' ) );
		$media = Plugin::media( $url );
		if ( '' === $url || ! current_user_can( 'upload_files' ) ) {
			return new WP_REST_Response( array(), 400 );
		}
		if ( 'file' === $media['provider'] ) {
			$response = apply_filters( 'taselo_gallery_file_cover', null, $url, $request, $this );
			return $response instanceof WP_REST_Response ? $response : new WP_REST_Response( array(), 400 );
		}
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_taselo_cover_of', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only when a video is added.
				'meta_value'     => $media['provider'] . ':' . $media['id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see above.
			)
		);
		$info  = _wp_oembed_get_object()->get_data( $url );
		$title = is_object( $info ) ? mb_substr( sanitize_text_field( (string) ( $info->title ?? '' ) ), 0, 200 ) : '';
		$id    = $found ? (int) $found[0] : 0;
		$thumb = is_object( $info ) ? esc_url_raw( (string) ( $info->thumbnail_url ?? '' ) ) : '';
		if ( '' === $thumb && 'youtube' === $media['provider'] ) {
			$thumb = 'https://i.ytimg.com/vi/' . $media['id'] . '/hqdefault.jpg'; // YouTube did not answer in time
		}
		if ( ! $id && preg_match( '~^https://(i\.ytimg\.com|i\.vimeocdn\.com|[a-z0-9-]+\.dmcdn\.net|[a-z0-9-]+\.tiktokcdn(?:-[a-z]+)?\.com)/~', $thumb ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			// YouTube's largest cover, when there is one: sharp, and without black bands.
			$temp = 'youtube' === $media['provider'] ? download_url( 'https://i.ytimg.com/vi/' . $media['id'] . '/maxresdefault.jpg', 15 ) : new \WP_Error();
			if ( is_wp_error( $temp ) ) {
				$temp = download_url( $thumb, 15 );
			}
			if ( ! is_wp_error( $temp ) ) {
				$type = wp_get_image_mime( $temp );
				$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/avif' => 'avif' )[ $type ] ?? '';
				$made = '' !== $ext ? media_handle_sideload( array( 'name' => $media['provider'] . '-' . $media['id'] . '.' . $ext, 'tmp_name' => $temp ), 0, '' !== $title ? $title : null ) : 0;
				if ( is_wp_error( $made ) || ! $made ) {
					wp_delete_file( $temp );
				} else {
					$id = (int) $made;
					update_post_meta( $id, '_taselo_cover_of', $media['provider'] . ':' . $media['id'] );
				}
			}
		}
		return new WP_REST_Response(
			array(
				'photo' => $id ? $this->photo( $id ) : null,
				'title' => $title,
				'w'     => is_object( $info ) ? absint( $info->width ?? 0 ) : 0,
				'h'     => is_object( $info ) ? absint( $info->height ?? 0 ) : 0,
			)
		);
	}

	/** A lighter copy made by the panel (the original was too big for the server) says so, with the original's name. */
	private const REDUCED = '_taselo_reduced';
	public function mark_reduced( \WP_Post $post, WP_REST_Request $request ): void {
		$from = (string) $request->get_param( 'taselo_reduced' );
		if ( '' !== $from && current_user_can( 'edit_post', $post->ID ) ) {
			update_post_meta( $post->ID, self::REDUCED, sanitize_file_name( $from ) );
		}
	}

	public function reduced_field(): void {
		register_rest_field(
			'attachment',
			'taselo_reduced',
			array(
				'get_callback' => static fn( array $item ): string => (string) get_post_meta( (int) $item['id'], self::REDUCED, true ),
				'schema'       => array( 'type' => 'string', 'context' => array( 'edit' ) ),
			)
		);
	}


	/** Add to Taselo Gallery, in Media of WordPress: the files chosen there go in a gallery, or make a new one. */
	public function media_button( string $hook ): void {
		if ( 'upload.php' !== $hook || ! current_user_can( $this->plugin->capability() ) ) {
			return;
		}
		wp_enqueue_script( 'taselo-gallery-media', $this->plugin->url( 'assets/js/tsl-media.js' ), array( 'media-views' ), (string) $this->plugin->get( 'version' ), true );
		wp_add_inline_script(
			'taselo-gallery-media',
			'window.taseloGalleryMedia=' . wp_json_encode(
				array(
					'to'    => admin_url( 'admin.php?page=taselo-gallery' ),
					'label' => __( 'Add to Taselo Gallery', 'taselo-gallery' ),
					'all'   => __( 'All files', 'taselo-gallery' ),
					'only'  => __( 'Only Taselo Gallery files', 'taselo-gallery' ),
				)
			) . ';',
			'before'
		);
	}

	/** The same in the list of Media, among its bulk actions. */
	public function media_bulk( array $actions ): array {
		if ( current_user_can( $this->plugin->capability() ) ) {
			$actions['taselo_gallery'] = __( 'Add to Taselo Gallery', 'taselo-gallery' );
		}
		return $actions;
	}

	/** The bulk action goes to the galleries, where the gallery is chosen. WordPress has checked its nonce already. */
	public function media_bulk_go( string $to, string $action, array $ids ): string {
		if ( 'taselo_gallery' !== $action || ! current_user_can( $this->plugin->capability() ) ) {
			return $to;
		}
		$ids = array_slice( array_filter( array_map( 'absint', $ids ) ), 0, 500 );
		return $ids ? add_query_arg( 'add', implode( ',', $ids ), admin_url( 'admin.php?page=taselo-gallery' ) ) : $to;
	}
	/** The media window also tells the panel the important point of each photo. */
	public function media_item( array $response, \WP_Post $post ): array {
		if ( 'image' === ( $response['type'] ?? '' ) ) {
			$response['taseloReduced'] = (string) get_post_meta( $post->ID, self::REDUCED, true );
			$response['taseloFocus'] = Plugin::focus( $post->ID );
			$response['taseloLight'] = Lighter::done( $post->ID );
		}
		return (array) apply_filters( 'taselo_gallery_media_item', $response, $post );
	}

	/** @return array<string, mixed> */
	public function photo( int $id ): array {
		$medium = wp_get_attachment_image_src( $id, 'medium_large' );
		$meta   = wp_get_attachment_metadata( $id );
		$meta   = is_array( $meta ) ? $meta : array();
		$photo  = array(
			'id'      => $id,
			'thumb'   => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			'medium'  => $medium ? $medium[0] : '',
			'title'   => Plugin::words( (string) get_the_title( $id ) ),
			'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'caption' => Plugin::words( (string) wp_get_attachment_caption( $id ) ),
			'text'    => Plugin::words( (string) get_post_field( 'post_content', $id ) ),
			'fx'      => Plugin::focus( $id )[0],
			'fy'      => Plugin::focus( $id )[1],
			'w'       => (int) ( $meta['width'] ?? 0 ),
			'h'       => (int) ( $meta['height'] ?? 0 ),
			'bytes'   => (int) ( $meta['filesize'] ?? 0 ),
			'reduced' => (string) get_post_meta( $id, self::REDUCED, true ),
			'light'   => Lighter::done( $id ),
		);
		return (array) apply_filters( 'taselo_gallery_panel_photo', $photo, $id );
	}

	/** @return array<string, mixed> */
	public function data( string $collection ): array {
		$store  = $this->plugin->store();
		$record = $this->record( $collection );
		$galleries = $this->galleries();
		$saved  = $store->data( $collection );
		$data   = $this->plugin->clean( $record['data'] ?? $saved );
		$layout = $this->plugin->become( $record['data'] ?? $saved )['layout'] ?? 'grid';
		$photos = $this->photos_of( array_values( array_unique( array_merge( array_slice( Items::photos( $data ), 0, self::FIRST ), (array) apply_filters( 'taselo_gallery_panel_images', array(), $data ), array_column( Items::files( $data ), 'poster' ), array_column( $data['entries'], 'cover' ), array( $data['cover'] ) ) ) ), $record['meta'] );
		$import = ( new Import( $this->plugin ) )->waiting();
		$panel  = array(
			'import'     => $import,
			'settings'   => $this->site_settings(),
			'mark'       => Watermark::settings()['on'],
			'hasPhotos'  => (bool) Yours::all(), // Your photos has something to show: else the panel offers the media library
			'collection' => $collection,
			'name'       => $store->name( $collection ),
			'data'       => array_merge(
				$data,
				array(
					'links'  => (object) $data['links'],
					'tagged' => (object) $data['tagged'],
					'sizes'  => (object) $data['sizes'],
					'tones'  => (object) $data['tones'],
					'own_css' => self::may_css() ? $data['own_css'] : '',
					'layouts' => (object) $data['layouts'],
					'entries' => (object) $data['entries'],
				)
			),
			'photos'     => (object) $photos,
			'galleries'  => $galleries,
			// The review, the news and one other Taselo plugin, at the top of the list once a gallery is on the site (Asks.php).
			'ask'        => Framework\Asks::data( $this->plugin, (bool) array_filter( array_column( $galleries, 'live' ) ) ),
			'lost'       => $this->lost( $collection ),
			// The page of the galleries comes first, unless there is nothing to see there yet.
			'home'       => '' !== $this->lost( $collection ) || ( ! isset( $_GET['collection'] ) && ( count( $galleries ) > 1 || ! $galleries[0]['blank'] || $this->trashed() || $import || isset( $_GET['settings'] ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
			'options'    => Framework\Options::for_editor( $this->plugin->options(), array() ),
			'away'       => $layout !== $data['layout'], // its layout is of an add-on that is off: another is shown in its place
			'families'   => Plugin::families(), // the layouts in their groups (layout.php: family, order)
			'yours'      => self::yours(), // the colours of the site, chosen in the Hub, as a quick style
			'kinds'      => (object) Plugin::kinds(), // how each is placed, and what it is
			'guides'     => (object) Plugin::guides(), // how each is filled, step by step (layout.php: fill, guide)
			'styleKeys'  => $this->plugin->style_keys(),
			'layoutKeys' => Plugin::layout_keys(),
			'noHover'    => Plugin::which( 'no_hover' ),
			'off'        => (object) array_map( static fn( $by ) => (object) $by, Plugin::off() ),
			'layoutDefaults' => array_intersect_key( Framework\Options::resolve( $this->plugin->options(), array(), array() ), array_flip( Plugin::layout_keys() ) ),
			'defaults'   => Framework\Options::resolve( $this->plugin->options(), array(), array() ),
			'styles'     => $this->styles(),
			'user'       => get_current_user_id(),
			'rev'        => $record['rev'],
			'auto'       => $record['auto'],
			'draft'      => null !== $record['data'] || (bool) $record['meta'],
			'live'       => array_filter( Items::of( $saved ), static fn( $item ) => 'text' !== $item['kind'] ) || (bool) ( $saved['albums'] ?? array() ),
			'shortcode'  => '[taselo_gallery collection="' . $collection . '"]',
			'block'      => '<!-- wp:taselo/gallery {"collection":"' . $collection . '"} /-->',
			// In a new page the gallery is as wide as the theme lets it be: the columns are those of the preview.
			'pageBlock'  => '<!-- wp:taselo/gallery {"collection":"' . $collection . '"' . ( wp_is_block_theme() || current_theme_supports( 'align-wide' ) ? ',"align":"wide"' : '' ) . '} /-->',
			'firstName'  => __( 'Main', 'taselo-gallery' ),
			'frame'      => add_query_arg( self::PAGE, wp_create_nonce( self::PAGE ), home_url( '/' ) ),
			'path'       => '/taselo/v1/gallery',
			'convertScript' => $this->plugin->url( 'assets/js/tsl-convert.js' ) . '?ver=' . $this->plugin->get( 'version' ),
			'trash'      => $this->trashed(),
			'canUpload'  => current_user_can( 'upload_files' ),
			'canCss'     => self::may_css(),
			'noText'     => Plugin::which( 'no_text' ),
			'shaped'     => Plugin::which( 'shaped' ), // a text sits in the shape: centred, on its optical centre
			'sided'      => Plugin::which( 'sided' ), // and in a diamond, on its left or right side
			'media'      => rest_url( 'wp/v2/media' ),
			'mediaArgs'  => array( 'taselo_light' => 1 ), // photos sent from the panel get lighter sizes (Lighter)
			'maxSize'    => (int) wp_max_upload_size(),
			'side'       => self::side(),
			'editUrl'    => admin_url( 'post.php?action=edit&post=' ),
			'text'       => $this->texts() + $this->plugin->amount_texts(),
			'counts'     => self::counts(),
		);
		/** An add-on tells its own script, and changes words. */
		return (array) apply_filters( 'taselo_gallery_panel', $panel, $collection );
	}

	/**
	 * "6 photos, 1 video" in the language of the site, with all its plural forms. The panel cannot run
	 * _n(), so each count gets the forms it uses and which one goes with 0 to 199; past 199 the rules of
	 * every language repeat every hundred (n % 100), so 100 to 199 stand for them.
	 *
	 * @return array<string, array{forms: string[], pick: string}>
	 */
	private static function counts(): array {
		$kinds = array(
			/* translators: %d: number of photos. */
			'photos' => static fn( int $n ): string => _n( '%d photo', '%d photos', $n, 'taselo-gallery' ),
			/* translators: %d: number of videos. */
			'videos' => static fn( int $n ): string => _n( '%d video', '%d videos', $n, 'taselo-gallery' ),
			/* translators: %d: number of audio files. */
			'audio'  => static fn( int $n ): string => _n( '%d audio file', '%d audio files', $n, 'taselo-gallery' ),
			/* translators: %d: number of texts between the photos. */
			'texts'  => static fn( int $n ): string => _n( '%d text', '%d texts', $n, 'taselo-gallery' ),
		);
		$out = array();
		foreach ( $kinds as $key => $say ) {
			$forms = array();
			$pick  = '';
			for ( $n = 0; $n < 200; $n++ ) {
				$i = array_search( $say( $n ), $forms, true );
				if ( false === $i ) {
					$forms[] = $say( $n );
					$i       = count( $forms ) - 1;
				}
				$pick .= (string) $i;
			}
			$out[ $key ] = array(
				'forms' => $forms,
				'pick'  => $pick,
			);
		}
		return $out;
	}

	/** An empty page in the site's own clothes, for the preview frame. */
	public function page(): void {
		if ( ! isset( $_GET[ self::PAGE ] ) ) {
			return;
		}
		if ( ! current_user_can( $this->plugin->capability() ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET[ self::PAGE ] ) ), self::PAGE ) ) {
			wp_die( esc_html__( 'This preview has expired. Reload the panel.', 'taselo-gallery' ), '', array( 'response' => 403 ) );
		}
		nocache_headers();
		show_admin_bar( false );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		$this->plugin->view(); // Loads the gallery's styles and scripts in the page.
		wp_enqueue_script( 'taselo-gallery-player' );
		do_action( 'taselo_gallery_editing' );
		wp_enqueue_style( 'taselo-gallery-player' );
		wp_enqueue_script( 'taselo-gallery-frame', $this->plugin->url( 'assets/js/tsl-editor-frame.js' ), array(), (string) $this->plugin->get( 'version' ), true );
		// The page is the gallery only: no margins of the theme, and how a photo looks when it is picked or moved.
		wp_register_style( 'taselo-gallery-frame', false, array(), (string) $this->plugin->get( 'version' ) );
		wp_add_inline_style( 'taselo-gallery-frame', 'html{margin:0!important}body{margin:0!important;padding:0!important;min-height:0}body::before,body::after{display:none!important}#tsl-frame{box-sizing:border-box;padding:0;max-width:none;margin:0}#tsl-frame>*{margin-block:0!important}.tsl-frame-edit .tsl-gal__item{cursor:pointer}.tsl-frame-edit .tsl-gal__item[data-key]{cursor:grab}.tsl-frame-edit .tsl-gal__item.is-picked{z-index:3}.tsl-frame-edit .tsl-gal__item.is-picked::after,.tsl-frame-edit .tsl-gal__item.is-over::after{content:"";position:absolute;inset:0;border-radius:var(--tsl-radius);box-shadow:inset 0 0 0 4px #2563eb,inset 0 0 0 6px #fff;pointer-events:none;z-index:4}.tsl-frame-edit .tsl-gal__item.is-over::after{background:#2563eb55}.tsl-frame-edit .tsl-gal__item.is-moving{opacity:.4}:where(.tsl-frame-edit .tsl-gal--flow) .tsl-gal__item{position:relative}' );
		wp_enqueue_style( 'taselo-gallery-frame' );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
		</head>
		<body <?php body_class( 'tsl-frame-edit' ); ?>>
			<main id="tsl-frame" class="entry-content"></main>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/** @return array<string, string> */
	private function texts(): array {
		return array(
			'Close without saving?' => __( 'Close without saving?', 'taselo-gallery' ),
			'Your changes will be lost.' => __( 'Your changes will be lost.', 'taselo-gallery' ),
			'Close without saving' => __( 'Close without saving', 'taselo-gallery' ),
			'Keep editing' => __( 'Keep editing', 'taselo-gallery' ),
			'The same for all your Taselo plugins.' => __( 'The same for all your Taselo plugins.', 'taselo-gallery' ),
			'Choose them in the Hub' => __( 'Choose them in the Hub', 'taselo-gallery' ),
			'Only people who manage the site.' => __( 'Only people who manage the site.', 'taselo-gallery' ),
			'Anyone who can edit every page.' => __( 'Anyone who can edit every page.', 'taselo-gallery' ),
			'Authors can see and change every gallery.' => __( 'Authors can see and change every gallery.', 'taselo-gallery' ),
			'Large photos' => __( 'Large photos', 'taselo-gallery' ),
			'Use a watermark' => __( 'Use a watermark', 'taselo-gallery' ),
			'Saved. Now turn the watermark on in a gallery: Lightbox, Protection.' => __( 'Saved. Now turn the watermark on in a gallery: Lightbox, Protection.', 'taselo-gallery' ),
			'The layout of this gallery belongs to an add-on that is off. It is kept, and comes back with the add-on.' => __( 'The layout of this gallery belongs to an add-on that is off. It is kept, and comes back with the add-on.', 'taselo-gallery' ),
			'Keep this look' => __( 'Keep this look', 'taselo-gallery' ),
			'Create the page' => __( 'Create the page', 'taselo-gallery' ),
			'Visitors read it at the top. You can change it later.' => __( 'Visitors read it at the top. You can change it later.', 'taselo-gallery' ),
			'Title of the page' => __( 'Title of the page', 'taselo-gallery' ),
			'Ready, not in a page yet' => __( 'Ready, not in a page yet', 'taselo-gallery' ),
			'We make a draft page with it, for you to check.' => __( 'We make a draft page with it, for you to check.', 'taselo-gallery' ),
			'Done: this gallery is in a page.' => __( 'Done: this gallery is in a page.', 'taselo-gallery' ),
			'Who can make galleries' => __( 'Who can make galleries', 'taselo-gallery' ),
			'Administrators' => __( 'Administrators', 'taselo-gallery' ),
			'Editors and administrators' => __( 'Editors and administrators', 'taselo-gallery' ),
			'Authors too' => __( 'Authors too', 'taselo-gallery' ),
			'Write the link of a YouTube, Vimeo, Dailymotion or TikTok video, or of a video or audio file.' => __( 'Write the link of a YouTube, Vimeo, Dailymotion or TikTok video, or of a video or audio file.', 'taselo-gallery' ),
			'Published'                    => __( 'Published', 'taselo-gallery' ),
			'Draft saved'                  => __( 'Draft saved', 'taselo-gallery' ),
			'Publish'                      => __( 'Publish', 'taselo-gallery' ),
			'Publish every change by itself' => __( 'Publish every change by itself', 'taselo-gallery' ),
			'Password'                     => __( 'Password', 'taselo-gallery' ),
			'Visitors write it to see the photos.' => __( 'Visitors write it to see the photos.', 'taselo-gallery' ),
			'Visitors write it to see this album’s galleries.' => __( 'Visitors write it to see this album’s galleries.', 'taselo-gallery' ),
			'Empty: everyone sees them; you always do. Never in the sitemaps.' => __( 'Empty: everyone sees them; you always do. Never in the sitemaps.', 'taselo-gallery' ),
			'Off: your site changes only when you choose Publish.' => __( 'Off: your site changes only when you choose Publish.', 'taselo-gallery' ),
			'Back to the published version' => __( 'Back to the published version', 'taselo-gallery' ),
			'The changes since the last Publish will be lost.' => __( 'The changes since the last Publish will be lost.', 'taselo-gallery' ),
			'Someone else has changed this gallery.' => __( 'Someone else has changed this gallery.', 'taselo-gallery' ),
			'Load their version'           => __( 'Load their version', 'taselo-gallery' ),
			'Keep mine'                    => __( 'Keep mine', 'taselo-gallery' ),
			'Add a video or audio'         => __( 'Add a video', 'taselo-gallery' ),
			'Add a text'                   => __( 'Add a text', 'taselo-gallery' ),
			'Text'                         => __( 'Text', 'taselo-gallery' ),
			'Title'                        => __( 'Title', 'taselo-gallery' ),
			'Button'                       => __( 'Button', 'taselo-gallery' ),
			'Background'                   => __( 'Background', 'taselo-gallery' ),
			'Colour of the text'           => __( 'Colour of the text', 'taselo-gallery' ),
			'Position of the text'         => __( 'Position of the text', 'taselo-gallery' ),
			'Bold' => __( 'Bold', 'taselo-gallery' ),
			'Italic' => __( 'Italic', 'taselo-gallery' ),
			/* translators: written where a link is added with no words chosen; the visitor replaces it. */
			'words' => __( 'words', 'taselo-gallery' ),
			'Top left' => __( 'Top left', 'taselo-gallery' ),
			'Top centre' => __( 'Top centre', 'taselo-gallery' ),
			'Top right' => __( 'Top right', 'taselo-gallery' ),
			'Middle left' => __( 'Middle left', 'taselo-gallery' ),
			'Middle right' => __( 'Middle right', 'taselo-gallery' ),
			'Bottom left' => __( 'Bottom left', 'taselo-gallery' ),
			'Bottom centre' => __( 'Bottom centre', 'taselo-gallery' ),
			'Bottom right' => __( 'Bottom right', 'taselo-gallery' ),
			'Outline' => __( 'Outline', 'taselo-gallery' ),
			'Style of the button' => __( 'Style of the button', 'taselo-gallery' ),
			'Play' => __( 'Play', 'taselo-gallery' ),
			'Pause' => __( 'Pause', 'taselo-gallery' ),
			/* translators: where a video or audio file is, along its length. */
			'Position' => __( 'Position', 'taselo-gallery' ),
			'Middle' => __( 'Middle', 'taselo-gallery' ),
			'Side of the text' => __( 'Side of the text', 'taselo-gallery' ),
			'Left side' => __( 'Left side', 'taselo-gallery' ),
			'Right side' => __( 'Right side', 'taselo-gallery' ),
			'Words on the tile' => __( 'Words on the tile', 'taselo-gallery' ),
			'Over the cover, such as what the video shows or a message. They make way while it plays.' => __( 'Over the cover, such as what the video shows or a message. They make way while it plays.', 'taselo-gallery' ),
			'Darken the cover' => __( 'Darken the cover', 'taselo-gallery' ),
			'Filled' => __( 'Filled', 'taselo-gallery' ),
			'Colour of the button' => __( 'Colour of the button', 'taselo-gallery' ),
			'Darken the photo' => __( 'Darken the photo', 'taselo-gallery' ),
			'Photo behind the text' => __( 'Photo behind the text', 'taselo-gallery' ),
			'Size of the title' => __( 'Size of the title', 'taselo-gallery' ),
			'Font of the title' => __( 'Font of the title', 'taselo-gallery' ),
			'Of the text' => __( 'Of the text', 'taselo-gallery' ),
			'Of the headings' => __( 'Of the headings', 'taselo-gallery' ),
			'Start'                        => __( 'Start', 'taselo-gallery' ),
			'Centre'                       => __( 'Centre', 'taselo-gallery' ),
			'Text removed. You can undo it.' => __( 'Text removed. You can undo it.', 'taselo-gallery' ),
			'Write a title or a text: until then it is not shown.' => __( 'Write a title or a text: until then it is not shown.', 'taselo-gallery' ),
			'Without a button, the link is on the title.' => __( 'Without a button, the link is on the title.', 'taselo-gallery' ),
			'The tile grows with its text. A long text goes from side to side.' => __( 'The tile grows with its text. A long text goes from side to side.', 'taselo-gallery' ),
			'The layout in use does not show texts.' => __( 'The layout in use does not show texts.', 'taselo-gallery' ),
			'With only one cover, texts are not shown.' => __( 'With only one cover, texts are not shown.', 'taselo-gallery' ),
			'A text stays after the same number of photos. With a filter, it shows only in its own category.' => __( 'A text stays after the same number of photos. With a filter, it shows only in its own category.', 'taselo-gallery' ),
			'Photo colour'                 => __( 'Photo colour', 'taselo-gallery' ),
			'As the gallery'               => __( 'As the gallery', 'taselo-gallery' ),
			'The file does not change.'    => __( 'The file does not change.', 'taselo-gallery' ),
			'Own CSS'                      => __( 'Own CSS', 'taselo-gallery' ),
			'For who knows CSS. It changes this gallery only.' => __( 'For who knows CSS. It changes this gallery only.', 'taselo-gallery' ),
			'Some names: .tsl-gal__fig a photo, .tsl-gal__cap a caption, .tsl-gal__heading the title.' => __( 'Some names: .tsl-gal__fig a photo, .tsl-gal__cap a caption, .tsl-gal__heading the title.', 'taselo-gallery' ),
			'Open and closed curly brackets are not the same number.' => __( 'Open and closed curly brackets are not the same number.', 'taselo-gallery' ),
			'Video link' => __( 'Video link', 'taselo-gallery' ),
			'Add'                          => __( 'Add', 'taselo-gallery' ),
			'Video'                        => __( 'Video', 'taselo-gallery' ),
			'Audio'                        => __( 'Audio', 'taselo-gallery' ),
			'YouTube, Vimeo, Dailymotion or TikTok. The cover comes from there once, and stays on your site.' => __( 'YouTube, Vimeo, Dailymotion or TikTok. The cover comes from there once, and stays on your site.', 'taselo-gallery' ),
			'Categories'                   => __( 'Categories', 'taselo-gallery' ),
			'Visitors use them to see only some photos.' => __( 'Visitors use them to see only some photos.', 'taselo-gallery' ),
			'New category'                 => __( 'New category', 'taselo-gallery' ),
			'Name of the category'         => __( 'Name of the category', 'taselo-gallery' ),
			/* translators: %s: name of a category. */
			'Choose the photos of: %s'     => __( 'Choose the photos of: %s', 'taselo-gallery' ),
			'Done'                         => __( 'Done', 'taselo-gallery' ),
			'Bring back'                   => __( 'Bring back', 'taselo-gallery' ),
			'Trash'                        => __( 'Trash', 'taselo-gallery' ),
			'Delete'                       => __( 'Delete', 'taselo-gallery' ),
			'Duplicate'                    => __( 'Duplicate', 'taselo-gallery' ),
			'What will it show?'           => __( 'What will it show?', 'taselo-gallery' ),
			'Upload them, or choose them from your photos.' => __( 'Upload them, or choose them from your photos.', 'taselo-gallery' ),
			'Continue'                     => __( 'Continue', 'taselo-gallery' ),
			'Move' => __( 'Move', 'taselo-gallery' ),
			'3 wide' => __( '3 wide', 'taselo-gallery' ),
			'3 high' => __( '3 high', 'taselo-gallery' ),
			'3 wide, 2 high' => __( '3 wide, 2 high', 'taselo-gallery' ),
			'2 wide, 3 high' => __( '2 wide, 3 high', 'taselo-gallery' ),
			'3 wide, 3 high' => __( '3 wide, 3 high', 'taselo-gallery' ),
			'This layout sizes every photo itself. To make one larger, choose Grid, Bento or Masonry.' => __( 'This layout sizes every photo itself. To make one larger, choose Grid, Bento or Masonry.', 'taselo-gallery' ),
			'With Captions set to Below, every photo has the same size. Choose another place to make one larger.' => __( 'With Captions set to Below, every photo has the same size. Choose another place to make one larger.', 'taselo-gallery' ),
			'Or drag a side of the photo in the preview. Only the width changes, up to 2 columns.' => __( 'Or drag a side of the photo in the preview. Only the width changes, up to 2 columns.', 'taselo-gallery' ),
			'Show me how' => __( 'Show me how', 'taselo-gallery' ),
			'Next' => __( 'Next', 'taselo-gallery' ),
			'Back' => __( 'Back', 'taselo-gallery' ),
			'Got it' => __( 'Got it', 'taselo-gallery' ),
			'Close the guide' => __( 'Close the guide', 'taselo-gallery' ),
			'Do not start guides by themselves' => __( 'Do not start guides by themselves', 'taselo-gallery' ),
			'Show me how, under the layout, starts them when you want.' => __( 'Show me how, under the layout, starts them when you want.', 'taselo-gallery' ),
			'Guides start by themselves' => __( 'Guides start by themselves', 'taselo-gallery' ),
			'The first time you choose a layout, a few steps show how it is filled.' => __( 'The first time you choose a layout, a few steps show how it is filled.', 'taselo-gallery' ),
			'Or drag a corner or a side of the photo in the preview, up to 3 columns and 3 rows.' => __( 'Or drag a corner or a side of the photo in the preview, up to 3 columns and 3 rows.', 'taselo-gallery' ),
			'Previous item' => __( 'Previous item', 'taselo-gallery' ),
			'Next item' => __( 'Next item', 'taselo-gallery' ),
			'Replace' => __( 'Replace', 'taselo-gallery' ),
			'Replace the photo' => __( 'Replace the photo', 'taselo-gallery' ),
			'Another file in its place, with the same texts and settings.' => __( 'Another file in its place, with the same texts and settings.', 'taselo-gallery' ),
			'This photo is in the gallery already.' => __( 'This photo is in the gallery already.', 'taselo-gallery' ),
			'Photo replaced. You can undo it.' => __( 'Photo replaced. You can undo it.', 'taselo-gallery' ),
			/* translators: 1: number of the photo, 2: all the photos. */
			'Item %1$d of %2$d' => __( 'Item %1$d of %2$d', 'taselo-gallery' ),
			/* translators: %s: name of a setting. */
			'Back to how it was: %s' => __( 'Back to how it was: %s', 'taselo-gallery' ),
			'Back to how it was' => __( 'Back to how it was', 'taselo-gallery' ),
			'Hidden from the site. It stays in the gallery.' => __( 'Hidden from the site. It stays in the gallery.', 'taselo-gallery' ),
			'Shown on the site again.' => __( 'Shown on the site again.', 'taselo-gallery' ),
			'Show on the site' => __( 'Show on the site', 'taselo-gallery' ),
			'Hide from the site' => __( 'Hide from the site', 'taselo-gallery' ),
			'They stay in the gallery: only visitors do not see them.' => __( 'They stay in the gallery: only visitors do not see them.', 'taselo-gallery' ),
			'Hidden from the site' => __( 'Hidden from the site', 'taselo-gallery' ),
			'Shown on the site' => __( 'Shown on the site', 'taselo-gallery' ),
			'Off: visitors do not see it, and it stays here with its texts.' => __( 'Off: visitors do not see it, and it stays here with its texts.', 'taselo-gallery' ),
			'Remove from the gallery (Backspace)' => __( 'Remove from the gallery (Backspace)', 'taselo-gallery' ),
			'Lighter copy' => __( 'Lighter copy', 'taselo-gallery' ),
			/* translators: %s: name of the original file. */
			'Made by your browser: the original, %s, was too big for the server and stays in your media library.' => __( 'Made by your browser: the original, %s, was too big for the server and stays in your media library.', 'taselo-gallery' ),
			'Photos too big for your server' => __( 'Photos too big for your server', 'taselo-gallery' ),
			'When the server cannot open a photo, your browser makes a lighter copy. The original stays.' => __( 'When the server cannot open a photo, your browser makes a lighter copy. The original stays.', 'taselo-gallery' ),
			'Lighter copy: 2560 pixels' => __( 'Lighter copy: 2560 pixels', 'taselo-gallery' ),
			'As WordPress does with large photos. Fast pages.' => __( 'As WordPress does with large photos. Fast pages.', 'taselo-gallery' ),
			'Sharper copy: 3840 pixels' => __( 'Sharper copy: 3840 pixels', 'taselo-gallery' ),
			'For big screens. Pages load more.' => __( 'For big screens. Pages load more.', 'taselo-gallery' ),
			/* translators: 1: number of the photo being prepared, 2: all of them. */
			'Preparing %1$d of %2$d' => __( 'Preparing %1$d of %2$d', 'taselo-gallery' ),
			'Create the gallery'           => __( 'Create the gallery', 'taselo-gallery' ),
			'Rename'                       => __( 'Rename', 'taselo-gallery' ),
			'Close'                        => __( 'Close', 'taselo-gallery' ),
			'New gallery'                  => __( 'New gallery', 'taselo-gallery' ),
			'Search galleries'             => __( 'Search galleries', 'taselo-gallery' ),
			'Search'                       => __( 'Search', 'taselo-gallery' ),
			/* translators: %s: name of a gallery. */
			'Actions for %s'               => __( 'Actions for %s', 'taselo-gallery' ),
			/* translators: %s: name of a gallery. */
			'%s is ready. You can change its name now.' => __( '%s is ready. You can change its name now.', 'taselo-gallery' ),
			/* translators: %s: name of a gallery. */
			'%s is in the trash. Blocks that show it now show nothing.' => __( '%s is in the trash. Blocks that show it now show nothing.', 'taselo-gallery' ),
			/* translators: %s: name of a gallery. */
			'%s is back.'                  => __( '%s is back.', 'taselo-gallery' ),
			'It did not work. Try again.'  => __( 'It did not work. Try again.', 'taselo-gallery' ),
			'Not saved yet. Check the connection and try again.' => __( 'Not saved yet. Check the connection and try again.', 'taselo-gallery' ),
			'Delete for good'              => __( 'Delete for good', 'taselo-gallery' ),
			'Select'                       => __( 'Select', 'taselo-gallery' ),
			'Select all'                   => __( 'Select all', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'%d selected'                  => __( '%d selected', 'taselo-gallery' ),
			'Lightbox for every image of the site' => __( 'Lightbox for every image of the site', 'taselo-gallery' ),
			'A click on a photo of a post or page opens it in the lightbox. Your posts do not change.' => __( 'A click on a photo of a post or page opens it in the lightbox. Your posts do not change.', 'taselo-gallery' ),
			'If Taselo Gallery is deleted' => __( 'If Taselo Gallery is deleted', 'taselo-gallery' ),
			'Keep the galleries' => __( 'Keep the galleries', 'taselo-gallery' ),
			'Delete them too' => __( 'Delete them too', 'taselo-gallery' ),
			'They come back if you install it again.' => __( 'They come back if you install it again.', 'taselo-gallery' ),
			'For good, with their styles, drafts and trash.' => __( 'For good, with their styles, drafts and trash.', 'taselo-gallery' ),
			/* translators: %d: number of galleries. */
			'Deleting the plugin will also delete all the galleries (now %d), with their styles, drafts and trash, for good. The photos of your media library stay.' => __( 'Deleting the plugin will also delete all the galleries (now %d), with their styles, drafts and trash, for good. The photos of your media library stay.', 'taselo-gallery' ),
			'Size in the layout'           => __( 'Size in the layout', 'taselo-gallery' ),
			'As the others'                => __( 'As the others', 'taselo-gallery' ),
			'Wide'                         => __( 'Wide', 'taselo-gallery' ),
			'Tall'                         => __( 'Tall', 'taselo-gallery' ),
			'Large'                        => __( 'Large', 'taselo-gallery' ),
			'Small' => __( 'Small', 'taselo-gallery' ),
			'Medium' => __( 'Medium', 'taselo-gallery' ),
			'The photos around it fill the space. On a phone with one column it has no more than that column.' => __( 'The photos around it fill the space. On a phone with one column it has no more than that column.', 'taselo-gallery' ),
			'Choose one or more photos'    => __( 'Choose one or more photos', 'taselo-gallery' ),
			'Move to the beginning'        => __( 'Move to the beginning', 'taselo-gallery' ),
			'Move to the end'              => __( 'Move to the end', 'taselo-gallery' ),
			'Remove from the gallery'      => __( 'Remove from the gallery', 'taselo-gallery' ),
			'Removed photos stay in your media library.' => __( 'Removed photos stay in your media library.', 'taselo-gallery' ),
			'Show more photos'             => __( 'Show more photos', 'taselo-gallery' ),
			'Add to a category'            => __( 'Add to a category', 'taselo-gallery' ),
			'Address'                      => __( 'Address', 'taselo-gallery' ),
			'Saved'                        => __( 'Saved', 'taselo-gallery' ),
			'Colours of your site'         => __( 'Colours of your site', 'taselo-gallery' ),
			'Main colour'                  => __( 'Main colour', 'taselo-gallery' ),
			'Price'                        => __( 'Price', 'taselo-gallery' ),
			'Saving…'                      => __( 'Saving…', 'taselo-gallery' ),
			'Not saved'                    => __( 'Not saved', 'taselo-gallery' ),
			'Try again'                    => __( 'Try again', 'taselo-gallery' ),
			'Undo'                         => __( 'Undo', 'taselo-gallery' ),
			'Hide the options' => __( 'Hide the options', 'taselo-gallery' ),
			'Show the options' => __( 'Show the options', 'taselo-gallery' ),
			'Loading…' => __( 'Loading…', 'taselo-gallery' ),
			/* translators: %s: name of a layout. */
			'Options: %s' => __( 'Options: %s', 'taselo-gallery' ),
			'Default values' => __( 'Default values', 'taselo-gallery' ),
			'Greyed layouts are for another screen: choose that screen at the top to use them.' => __( 'Greyed layouts are for another screen: choose that screen at the top to use them.', 'taselo-gallery' ),
			'Changed' => __( 'Changed', 'taselo-gallery' ),
			'My styles' => __( 'My styles', 'taselo-gallery' ),
			'My style' => __( 'My style', 'taselo-gallery' ),
			'Search styles' => __( 'Search styles', 'taselo-gallery' ),
			'No style has this name.' => __( 'No style has this name.', 'taselo-gallery' ),
			'Save the design of this gallery as a style, to use it in others.' => __( 'Save the design of this gallery as a style, to use it in others.', 'taselo-gallery' ),
			'Save as a style' => __( 'Save as a style', 'taselo-gallery' ),
			'Update with this design' => __( 'Update with this design', 'taselo-gallery' ),
			/* translators: %s: name of a style. */
			'Update %s' => __( 'Update %s', 'taselo-gallery' ),
			/* translators: %s: name of a style. */
			'%s has been updated.' => __( '%s has been updated.', 'taselo-gallery' ),
			/* translators: %s: name of a style. */
			'%s has been deleted. Your galleries do not change.' => __( '%s has been deleted. Your galleries do not change.', 'taselo-gallery' ),
			'Name of the style' => __( 'Name of the style', 'taselo-gallery' ),
			'Not in this layout' => __( 'Not in this layout', 'taselo-gallery' ),
			'Change layout' => __( 'Change layout', 'taselo-gallery' ),
			'Not on any page' => __( 'Not on any page', 'taselo-gallery' ),
			'How to see them' => __( 'How to see them', 'taselo-gallery' ),
			'List' => __( 'List', 'taselo-gallery' ),
			'Publishing' => __( 'Publishing', 'taselo-gallery' ),
			'Text tile' => __( 'Text tile', 'taselo-gallery' ),
			'Link and button' => __( 'Link and button', 'taselo-gallery' ),
			'Look' => __( 'Look', 'taselo-gallery' ),
			'Sharing' => __( 'Sharing', 'taselo-gallery' ),
			'Download' => __( 'Download', 'taselo-gallery' ),
			'Protection' => __( 'Protection', 'taselo-gallery' ),
			'Other gallery plugins have galleries on this site.' => __( 'Other gallery plugins have galleries on this site.', 'taselo-gallery' ),
			/* translators: %s: name of another gallery plugin */
			'%s has galleries on this site.' => __( '%s has galleries on this site.', 'taselo-gallery' ),
			'This choice does not suit this layout: the page shows the first one. Yours is kept for the others.' => __( 'This choice does not suit this layout: the page shows the first one. Yours is kept for the others.', 'taselo-gallery' ),
			'This effect does not suit this layout, so it shows none here. Your choice is kept for the other layouts.' => __( 'This effect does not suit this layout, so it shows none here. Your choice is kept for the other layouts.', 'taselo-gallery' ),
			'This layout has no tiles, so no effect shows. Your choice is kept for the others.' => __( 'This layout has no tiles, so no effect shows. Your choice is kept for the others.', 'taselo-gallery' ),
			'Every layout remembers its own options.' => __( 'Every layout remembers its own options.', 'taselo-gallery' ),
			/* translators: %s: file name. */
			'Uploading %s' => __( 'Uploading %s', 'taselo-gallery' ),
			/* translators: %s: file name. */
			'Preparing %s…' => __( 'Preparing %s…', 'taselo-gallery' ),
			/* translators: %d: number of files. */
			'Files added: %d' => __( 'Files added: %d', 'taselo-gallery' ),
			'The connection was interrupted.' => __( 'The connection was interrupted.', 'taselo-gallery' ),
			'Only photos, videos and audio can go in a gallery.' => __( 'Only photos, videos and audio can go in a gallery.', 'taselo-gallery' ),
			/* translators: 1: size of the file, 2: largest size allowed. */
			'It is %1$s, and this site takes files up to %2$s.' => __( 'It is %1$s, and this site takes files up to %2$s.', 'taselo-gallery' ),
			'This site could not prepare it: it may have too many pixels.' => __( 'This site could not prepare it: it may have too many pixels.', 'taselo-gallery' ),
			/* translators: %s: file names. */
			'Too large for this site, so a smaller copy was added: %s' => __( 'Too large for this site, so a smaller copy was added: %s', 'taselo-gallery' ),
			'Getting the cover of the video…' => __( 'Getting the cover of the video…', 'taselo-gallery' ),
			'The cover could not be found. You can choose one yourself.' => __( 'The cover could not be found. You can choose one yourself.', 'taselo-gallery' ),
			'Expand the panel'             => __( 'Expand the panel', 'taselo-gallery' ),
			'Reduce the panel'             => __( 'Reduce the panel', 'taselo-gallery' ),
			'Back to WordPress'            => __( 'Back to WordPress', 'taselo-gallery' ),
			'Redo'                         => __( 'Redo', 'taselo-gallery' ),
			'Computer'                     => __( 'Computer', 'taselo-gallery' ),
			'Tablet'                       => __( 'Tablet', 'taselo-gallery' ),
			'Phone'                        => __( 'Phone', 'taselo-gallery' ),
			'Preview size'                 => __( 'Preview size', 'taselo-gallery' ),
			'Preview'                      => __( 'Preview', 'taselo-gallery' ),
			'Galleries'                    => __( 'Galleries', 'taselo-gallery' ),
			'Name of this gallery'         => __( 'Name of this gallery', 'taselo-gallery' ),
			'Design'                       => __( 'Design', 'taselo-gallery' ),
			'Photos'                       => __( 'Photos', 'taselo-gallery' ),
			'Lightbox'                  => __( 'Lightbox', 'taselo-gallery' ),
			'Use it'                       => __( 'Use it', 'taselo-gallery' ),
			'Settings'                     => __( 'Settings', 'taselo-gallery' ),
			'Cancel'                       => __( 'Cancel', 'taselo-gallery' ),
			'Automatic'                    => __( 'Automatic', 'taselo-gallery' ),
			'This text may be hard to read on this background.' => __( 'This text may be hard to read on this background.', 'taselo-gallery' ),
			'Add photos'                   => __( 'Add photos', 'taselo-gallery' ),
			'Choose the photos'            => __( 'Choose the photos', 'taselo-gallery' ),
			'New album' => __( 'New album', 'taselo-gallery' ),
			/* translators: %d: how many */
			'Galleries: %d' => __( 'Galleries: %d', 'taselo-gallery' ),
			'Not published yet' => __( 'Not published yet', 'taselo-gallery' ),
			'Empty'         => __( 'Empty', 'taselo-gallery' ),
			/* translators: 1: gallery, 2: its position, 3: how many there are */
			'%1$s: %2$d of %3$d' => __( '%1$s: %2$d of %3$d', 'taselo-gallery' ),
			/* translators: %s: name of a gallery */
			'%s is no longer in this album.' => __( '%s is no longer in this album.', 'taselo-gallery' ),
			'Add galleries' => __( 'Add galleries', 'taselo-gallery' ),
			'Photos go in a gallery. Open one of this album, or create a new one.' => __( 'Photos go in a gallery. Open one of this album, or create a new one.', 'taselo-gallery' ),
			'Brings galleries together' => __( 'Brings galleries together', 'taselo-gallery' ),
			'Photos, videos and audio' => __( 'Photos, videos and audio', 'taselo-gallery' ),
			'An album brings several galleries together: add them, or create a new one here.' => __( 'An album brings several galleries together: add them, or create a new one here.', 'taselo-gallery' ),
			'Select something first.' => __( 'Select something first.', 'taselo-gallery' ),
			'Select none' => __( 'Select none', 'taselo-gallery' ),
			'Add to an album' => __( 'Add to an album', 'taselo-gallery' ),
			/* translators: %d: how many */
			'Galleries added: %d' => __( 'Galleries added: %d', 'taselo-gallery' ),
			/* translators: %d: how many */
			'Galleries taken out of the album: %d' => __( 'Galleries taken out of the album: %d', 'taselo-gallery' ),
			/* translators: %d: how many */
			'In the trash: %d. Blocks that show them now show nothing.' => __( 'In the trash: %d. Blocks that show them now show nothing.', 'taselo-gallery' ),
			/* translators: %d: how many */
			'Brought back: %d' => __( 'Brought back: %d', 'taselo-gallery' ),
			/* translators: %d: how many */
			'Delete for good? This cannot be undone. Galleries and albums: %d' => __( 'Delete for good? This cannot be undone. Galleries and albums: %d', 'taselo-gallery' ),
			'This HEIC photo could not be turned into JPEG, neither here nor by the site, and most browsers cannot show it. Open this panel in another browser, or export the photo as JPEG.' => __( 'This HEIC photo could not be turned into JPEG, neither here nor by the site, and most browsers cannot show it. Open this panel in another browser, or export the photo as JPEG.', 'taselo-gallery' ),
			'This gallery has been deleted.' => __( 'This gallery has been deleted.', 'taselo-gallery' ),
			'Back to the galleries' => __( 'Back to the galleries', 'taselo-gallery' ),
			'Import' => __( 'Import', 'taselo-gallery' ),
			/* translators: %s: name of a plugin. */
			'Import from %s' => __( 'Import from %s', 'taselo-gallery' ),
			'Import from another plugin' => __( 'Import from another plugin', 'taselo-gallery' ),
			'Import from' => __( 'Import from', 'taselo-gallery' ),
			'Already here' => __( 'Already here', 'taselo-gallery' ),
			'Private' => __( 'Private', 'taselo-gallery' ),
			'To be finished' => __( 'To be finished', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'Hidden photos: %d' => __( 'Hidden photos: %d', 'taselo-gallery' ),
			/* translators: %s: name of a gallery. */
			'Importing %s…' => __( 'Importing %s…', 'taselo-gallery' ),
			/* translators: 1: photos copied so far, 2: how many photos there are. */
			'Photos: %1$d of %2$d' => __( 'Photos: %1$d of %2$d', 'taselo-gallery' ),
			'Import finished' => __( 'Import finished', 'taselo-gallery' ),
			'Import stopped' => __( 'Import stopped', 'taselo-gallery' ),
			'What has arrived stays. Start the import again to go on from there.' => __( 'What has arrived stays. Start the import again to go on from there.', 'taselo-gallery' ),
			/* translators: 1: number of galleries, 2: number of photos, 3: number of albums. */
			'Galleries: %1$d. Photos: %2$d. Albums: %3$d.' => __( 'Galleries: %1$d. Photos: %2$d. Albums: %3$d.', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'Photos not imported: %d' => __( 'Photos not imported: %d', 'taselo-gallery' ),
			'Export'                       => __( 'Export', 'taselo-gallery' ),
			'Galleries from another site'  => __( 'Galleries from another site', 'taselo-gallery' ),
			'Import galleries from a file' => __( 'Import galleries from a file', 'taselo-gallery' ),
			'This is not a file of Taselo Gallery. Export it again from the other site.' => __( 'This is not a file of Taselo Gallery. Export it again from the other site.', 'taselo-gallery' ),
			/* translators: %d: number of galleries and albums. */
			'Exported: %d. On the other site, choose Import galleries from a file on the page of the galleries.' => __( 'Exported: %d. On the other site, choose Import galleries from a file on the page of the galleries.', 'taselo-gallery' ),
			'The photos are copied here: the other site must be online. Photos already here are not copied again.' => __( 'The photos are copied here: the other site must be online. Photos already here are not copied again.', 'taselo-gallery' ),
			'Copying the photos…'          => __( 'Copying the photos…', 'taselo-gallery' ),
			'Making the galleries…'        => __( 'Making the galleries…', 'taselo-gallery' ),
			'The photos that have arrived stay here. Import the file again to go on: none is copied twice.' => __( 'The photos that have arrived stay here. Import the file again to go on: none is copied twice.', 'taselo-gallery' ),
			'The galleries are published. Put them in your pages with the block or the shortcode.' => __( 'The galleries are published. Put them in your pages with the block or the shortcode.', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'Hidden photos, kept hidden: %d' => __( 'Hidden photos, kept hidden: %d', 'taselo-gallery' ),
			/* translators: 1: name of a plugin, 2: "the pages with its shortcodes" or "the pages with its shortcodes and blocks". */
			'Look at the galleries first. Then you can turn %1$s off: %2$s will show these galleries. Do not delete its photos until you have checked your pages.' => __( 'Look at the galleries first. Then you can turn %1$s off: %2$s will show these galleries. Do not delete its photos until you have checked your pages.', 'taselo-gallery' ),
			/* translators: 1: name of a plugin, 2: "the pages with its shortcodes" or "the pages with its shortcodes and blocks". */
			'%1$s is off: %2$s show these galleries now. Do not delete its photos until you have checked your pages.' => __( '%1$s is off: %2$s show these galleries now. Do not delete its photos until you have checked your pages.', 'taselo-gallery' ),
			/* translators: %d: number of captions and descriptions. */
			'Texts that stay out: %d' => __( 'Texts that stay out: %d', 'taselo-gallery' ),
			'A photo has one caption and one description, those of the media library. The ones it already had stay.' => __( 'A photo has one caption and one description, those of the media library. The ones it already had stay.', 'taselo-gallery' ),
			'Not imported' => __( 'Not imported', 'taselo-gallery' ),
			/* translators: %d: number of videos and audio files. */
			'Videos and audio: %d' => __( 'Videos and audio: %d', 'taselo-gallery' ),
			'This album is empty'          => __( 'This album is empty', 'taselo-gallery' ),
			'Drop photos and videos here'  => __( 'Drop photos here', 'taselo-gallery' ),
			/* translators: 1: photos uploaded so far, 2: how many photos there are. */
			'Uploading %1$d of %2$d'       => __( 'Uploading %1$d of %2$d', 'taselo-gallery' ),
			/* translators: %s: file name. */
			'%s could not be uploaded.'    => __( '%s could not be uploaded.', 'taselo-gallery' ),
			'Nothing to show yet'          => __( 'Nothing to show yet', 'taselo-gallery' ),
			'Everything in it is hidden from the site.' => __( 'Everything in it is hidden from the site.', 'taselo-gallery' ),
			'It fills itself, and finds nothing to show yet.' => __( 'It fills itself, and finds nothing to show yet.', 'taselo-gallery' ),
			'This layout does not show texts: add photos, or choose another layout.' => __( 'This layout does not show texts: add photos, or choose another layout.', 'taselo-gallery' ),
			'Add photos, videos or texts in Items to see it here.' => __( 'Add photos, videos or texts in Items to see it here.', 'taselo-gallery' ),
			'Go to Items'                  => __( 'Go to Items', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'%d without a description'     => __( '%d without a description', 'taselo-gallery' ),
			'Descriptions help people who use a screen reader, and search engines.' => __( 'Descriptions help people who use a screen reader, and search engines.', 'taselo-gallery' ),
			'Show the first'               => __( 'Show the first', 'taselo-gallery' ),
			'Web address'                  => __( 'Web address', 'taselo-gallery' ),
			'Back to the published version?' => __( 'Back to the published version?', 'taselo-gallery' ),
			'Write the texts'              => __( 'Write the texts', 'taselo-gallery' ),
			'To the start'                 => __( 'To the start', 'taselo-gallery' ),
			'To the end'                   => __( 'To the end', 'taselo-gallery' ),
			'Write them all'               => __( 'Write them all', 'taselo-gallery' ),
			'One caption for all of them'  => __( 'One caption for all of them', 'taselo-gallery' ),
			'Give it to all'               => __( 'Give it to all', 'taselo-gallery' ),
			'No description'               => __( 'No description', 'taselo-gallery' ),
			/* translators: 1: photo number, 2: description of the photo. */
			'Photo %1$d: %2$s'             => __( 'Photo %1$d: %2$s', 'taselo-gallery' ),
			'Choose an item to edit it. Drag to change the order. Click it twice to see it in the lightbox.' => __( 'Choose an item to edit it. Drag to change the order. Click it twice to see it in the lightbox.', 'taselo-gallery' ),
			'Important point'              => __( 'Important point', 'taselo-gallery' ),
			'Click the face or the dish: that part is never cut off. Hold Alt to place it freely.' => __( 'Click the face or the dish: that part is never cut off. Hold Alt to place it freely.', 'taselo-gallery' ),
			'Left to right'                => __( 'Left to right', 'taselo-gallery' ),
			'Top to bottom'                => __( 'Top to bottom', 'taselo-gallery' ),
			'Description (alt text)'       => __( 'Description (alt text)', 'taselo-gallery' ),
			'What does the image show?'    => __( 'What does the image show?', 'taselo-gallery' ),
			'Caption'                      => __( 'Caption', 'taselo-gallery' ),
			'Optional'                     => __( 'Optional', 'taselo-gallery' ),
			'Link'                         => __( 'Link', 'taselo-gallery' ),
			'Opens this page instead of the photo.' => __( 'Opens this page instead of the photo.', 'taselo-gallery' ),
			'Open in a new tab'            => __( 'Open in a new tab', 'taselo-gallery' ),
			'Choose'                       => __( 'Choose', 'taselo-gallery' ),
			'Remove'                       => __( 'Remove', 'taselo-gallery' ),
			'Move up'                      => __( 'Move up', 'taselo-gallery' ),
			'Move down'                    => __( 'Move down', 'taselo-gallery' ),
			'Move back one place'          => __( 'Move back one place', 'taselo-gallery' ),
			'Move forward one place'       => __( 'Move forward one place', 'taselo-gallery' ),
			'Remove from the gallery'      => __( 'Remove from the gallery', 'taselo-gallery' ),
			'Photo removed. You can undo it.' => __( 'Photo removed. You can undo it.', 'taselo-gallery' ),
			'Cover'                        => __( 'Cover', 'taselo-gallery' ),
			'Album'                        => __( 'Album', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'Photos: %d'                   => __( 'Photos: %d', 'taselo-gallery' ),
			/* translators: %d: number of items (photos, videos, texts…). */
			'Items: %d'                    => __( 'Items: %d', 'taselo-gallery' ),
			'Size of the items' => __( 'Size of the items', 'taselo-gallery' ),
			'In pixels' => __( 'In pixels', 'taselo-gallery' ),
			'Classic' => __( 'Classic', 'taselo-gallery' ),
			'Moving' => __( 'Moving', 'taselo-gallery' ),
			'Your photos'             => __( 'Your photos', 'taselo-gallery' ),
			'All galleries'           => __( 'All galleries', 'taselo-gallery' ),
			'Search title, caption, alt text or category' => __( 'Search title, caption, alt text or category', 'taselo-gallery' ),
			'In this gallery'         => __( 'In this gallery', 'taselo-gallery' ),
			/* translators: %s: names of the galleries a photo is in. */
			'In: %s'                  => __( 'In: %s', 'taselo-gallery' ),
			/* translators: %d: number of photos, more than one. */
			'Add %d photos'           => __( 'Add %d photos', 'taselo-gallery' ),
			'Add 1 photo'             => __( 'Add 1 photo', 'taselo-gallery' ),
			'Show more'               => __( 'Show more', 'taselo-gallery' ),
			'No photos yet. Those you upload here, and those in your galleries, will be here.' => __( 'No photos yet. Those you upload here, and those in your galleries, will be here.', 'taselo-gallery' ),
			'Other media library photos' => __( 'Other media library photos', 'taselo-gallery' ),
			'Making the photos lighter…' => __( 'Making the photos lighter…', 'taselo-gallery' ),
			'Change'  => __( 'Change', 'taselo-gallery' ),
			'More' => __( 'More', 'taselo-gallery' ),
			'Categories and search' => __( 'Categories and search', 'taselo-gallery' ),
			'draft' => __( 'draft', 'taselo-gallery' ),
			/* translators: %s: title of a page. */
			'On: %s' => __( 'On: %s', 'taselo-gallery' ),
			/* translators: %d: number of pages. */
			'+%d more' => __( '+%d more', 'taselo-gallery' ),
			/* translators: %s: name of a gallery. */
			'Move %s to the trash?' => __( 'Move %s to the trash?', 'taselo-gallery' ),
			'These pages show it. After this they show nothing in its place, until you bring it back from the trash.' => __( 'These pages show it. After this they show nothing in its place, until you bring it back from the trash.', 'taselo-gallery' ),
			'Move to the trash' => __( 'Move to the trash', 'taselo-gallery' ),
			'Columns' => __( 'Columns', 'taselo-gallery' ),
			'Row height' => __( 'Row height', 'taselo-gallery' ),
			'Space between the items' => __( 'Space between the items', 'taselo-gallery' ),
			'More for this item' => __( 'More for this item', 'taselo-gallery' ),
			'What it shows' => __( 'What it shows', 'taselo-gallery' ),
			'How it moves' => __( 'How it moves', 'taselo-gallery' ),
			'Videos' => __( 'Videos', 'taselo-gallery' ),
			'Share menu' => __( 'Share menu', 'taselo-gallery' ),
			'Add items first' => __( 'Add items first', 'taselo-gallery' ),
			'Items' => __( 'Items', 'taselo-gallery' ),
			'Add galleries first' => __( 'Add galleries first', 'taselo-gallery' ),
			'From the media library' => __( 'From the media library', 'taselo-gallery' ),
			'It is locked with a password, or packed in a way this cannot open.' => __( 'It is locked with a password, or packed in a way this cannot open.', 'taselo-gallery' ),
			'This file could not be opened.' => __( 'This file could not be opened.', 'taselo-gallery' ),
			'Make it a .zip file first: this kind of archive cannot be opened here.' => __( 'Make it a .zip file first: this kind of archive cannot be opened here.', 'taselo-gallery' ),
			/* translators: %s: file name. */
			'Opening %s…' => __( 'Opening %s…', 'taselo-gallery' ),
			/* translators: 1: names of folders, 2: how many more. */
			'%1$s and %2$d more' => __( '%1$s and %2$d more', 'taselo-gallery' ),
			'Use the folders as categories?' => __( 'Use the folders as categories?', 'taselo-gallery' ),
			/* translators: 1: number of folders, 2: their names. */
			'These photos are in %1$d folders: %2$s.' => __( 'These photos are in %1$d folders: %2$s.', 'taselo-gallery' ),
			'Each folder becomes a category with its photos in it, so visitors can choose what to see.' => __( 'Each folder becomes a category with its photos in it, so visitors can choose what to see.', 'taselo-gallery' ),
			'Use the folders' => __( 'Use the folders', 'taselo-gallery' ),
			'No, just add them' => __( 'No, just add them', 'taselo-gallery' ),
			'Upload a folder' => __( 'Upload a folder', 'taselo-gallery' ),
			'These files are in this gallery already.' => __( 'These files are in this gallery already.', 'taselo-gallery' ),
			'New gallery with these' => __( 'New gallery with these', 'taselo-gallery' ),
			/* translators: %d: number of files. */
			'%d file' => __( '%d file', 'taselo-gallery' ),
			/* translators: %d: number of files. */
			'%d files' => __( '%d files', 'taselo-gallery' ),
			'Add to Taselo Gallery' => __( 'Add to Taselo Gallery', 'taselo-gallery' ),
			'A text' => __( 'A text', 'taselo-gallery' ),
			'Drop them here, or choose where they come from.' => __( 'Drop them here, or choose where they come from.', 'taselo-gallery' ),
			'See the gallery as on the site' => __( 'See the gallery as on the site', 'taselo-gallery' ),
			'Back to the items' => __( 'Back to the items', 'taselo-gallery' ),
			'Choose an item to see its details here.' => __( 'Choose an item to see its details here.', 'taselo-gallery' ),
			'Your photos go in the large space.' => __( 'Your photos go in the large space.', 'taselo-gallery' ),
			'Or a video link (YouTube, Vimeo, Dailymotion or TikTok):' => __( 'Or a video link (YouTube, Vimeo, Dailymotion or TikTok):', 'taselo-gallery' ),
			'Upload' => __( 'Upload', 'taselo-gallery' ),
			'Media library' => __( 'Media library', 'taselo-gallery' ),
			'Add photos, videos and audio' => __( 'Add photos, videos and audio', 'taselo-gallery' ),
			'Drop them here from your computer, or choose them.' => __( 'Drop them here from your computer, or choose them.', 'taselo-gallery' ),
			'Choose them from the media library.' => __( 'Choose them from the media library.', 'taselo-gallery' ),
			'Upload from your computer' => __( 'Upload from your computer', 'taselo-gallery' ),
			'Choose from the media library' => __( 'Choose from the media library', 'taselo-gallery' ),
			'Lightbox of these photos' => __( 'Lightbox of these photos', 'taselo-gallery' ),
			'Only for the photos of posts and pages: each gallery keeps its own Lightbox.' => __( 'Only for the photos of posts and pages: each gallery keeps its own Lightbox.', 'taselo-gallery' ),
			'What the large space shows' => __( 'What the large space shows', 'taselo-gallery' ),
			'See all' => __( 'See all', 'taselo-gallery' ),
			'Search the photos' => __( 'Search the photos', 'taselo-gallery' ),
			'Back to the preview' => __( 'Back to the preview', 'taselo-gallery' ),
			'Show' => __( 'Show', 'taselo-gallery' ),
			'No photo matches.' => __( 'No photo matches.', 'taselo-gallery' ),
			'Moved' => __( 'Moved', 'taselo-gallery' ),
			'Category' => __( 'Category', 'taselo-gallery' ),
			'Without a category' => __( 'Without a category', 'taselo-gallery' ),
			'Drag items here.' => __( 'Drag items here.', 'taselo-gallery' ),
			'Drag items here to start a new one, or click.' => __( 'Drag items here to start a new one, or click.', 'taselo-gallery' ),
			'Drag the items where they go; with Alt held they stay where they were too.' => __( 'Drag the items where they go; with Alt held they stay where they were too.', 'taselo-gallery' ),
			'Its items stay in the gallery.' => __( 'Its items stay in the gallery.', 'taselo-gallery' ),
			'Left' => __( 'Left', 'taselo-gallery' ),
			'Right' => __( 'Right', 'taselo-gallery' ),
			'Top' => __( 'Top', 'taselo-gallery' ),
			'Bottom' => __( 'Bottom', 'taselo-gallery' ),
			'The four sides together' => __( 'The four sides together', 'taselo-gallery' ),
			'As on the larger screen: write a number to change it here.' => __( 'As on the larger screen: write a number to change it here.', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'Hidden: %d' => __( 'Hidden: %d', 'taselo-gallery' ),
			/* translators: %d: number of photos. */
			'Without description: %d' => __( 'Without description: %d', 'taselo-gallery' ),
			/* translators: 1: photos shown, 2: all the photos. */
			'%1$d of %2$d' => __( '%1$d of %2$d', 'taselo-gallery' ),
			'Create a page with this gallery' => __( 'Create a page with this gallery', 'taselo-gallery' ),
			'A draft page opens in the editor. Nothing is published until you say so.' => __( 'A draft page opens in the editor. Nothing is published until you say so.', 'taselo-gallery' ),
			'In a page you already have'   => __( 'In a page you already have', 'taselo-gallery' ),
			'Add the Taselo Gallery block in the editor and choose this gallery.' => __( 'Add the Taselo Gallery block in the editor and choose this gallery.', 'taselo-gallery' ),
			'Shortcode'                    => __( 'Shortcode', 'taselo-gallery' ),
			'Copy'                         => __( 'Copy', 'taselo-gallery' ),
			'Copied'                       => __( 'Copied', 'taselo-gallery' ),
			'The preview could not be loaded.' => __( 'The preview could not be loaded.', 'taselo-gallery' ),
			/* translators: names of a gallery and an album */
			'%1$s is now in %2$s.' => __( '%1$s is now in %2$s.', 'taselo-gallery' ),
			/* translators: %s: name of a gallery */
			'%s is already in this album.' => __( '%s is already in this album.', 'taselo-gallery' ),
			/* translators: %s: name of a gallery */
			'Albums of %s' => __( 'Albums of %s', 'taselo-gallery' ),
			'Albums…' => __( 'Albums…', 'taselo-gallery' ),
			'Automatic cover' => __( 'Automatic cover', 'taselo-gallery' ),
			'Change the cover' => __( 'Change the cover', 'taselo-gallery' ),
			'Create a gallery first.' => __( 'Create a gallery first.', 'taselo-gallery' ),
			'Create your first gallery: photos, videos and audio together.' => __( 'Create your first gallery: photos, videos and audio together.', 'taselo-gallery' ),
			'Drag the cards to reorder them, or onto “Galleries” to take them out. Your site changes at once.' => __( 'Drag the cards to reorder them, or onto “Galleries” to take them out. Your site changes at once.', 'taselo-gallery' ),
			'Drag the cards to reorder them, or onto an album to put a gallery inside. Your site changes at once.' => __( 'Drag the cards to reorder them, or onto an album to put a gallery inside. Your site changes at once.', 'taselo-gallery' ),
			'Hold Alt and press the arrow keys to move it.' => __( 'Hold Alt and press the arrow keys to move it.', 'taselo-gallery' ),
			'Design of the album' => __( 'Design of the album', 'taselo-gallery' ),
			'Name and cover in this album' => __( 'Name and cover in this album', 'taselo-gallery' ),
			'No galleries yet' => __( 'No galleries yet', 'taselo-gallery' ),
			'Open' => __( 'Open', 'taselo-gallery' ),
			'Save' => __( 'Save', 'taselo-gallery' ),
			'Take out of the album' => __( 'Take out of the album', 'taselo-gallery' ),
			/* translators: %s: name of a gallery */
			'The albums of %s have been changed.' => __( 'The albums of %s have been changed.', 'taselo-gallery' ),
			'The first photos, and how many each click adds.' => __( 'The first photos, and how many each click adds.', 'taselo-gallery' ),
			/* translators: %s: name of a gallery */
			'The galleries of %s have been changed.' => __( 'The galleries of %s have been changed.', 'taselo-gallery' ),
			'There are no albums yet.' => __( 'There are no albums yet.', 'taselo-gallery' ),
			'With 0, the photos are loaded 60 at a time.' => __( 'With 0, the photos are loaded 60 at a time.', 'taselo-gallery' ),
			'Photos on each page.' => __( 'Photos on each page.', 'taselo-gallery' ),
			'With 0, each page has 60 photos.' => __( 'With 0, each page has 60 photos.', 'taselo-gallery' ),
			/* translators: %d: how many */
			'%d found' => __( '%d found', 'taselo-gallery' ),
			/* translators: 1: how many are selected, 2: how many of them are not on the screen */
			'%1$d selected, %2$d of them not shown now' => __( '%1$d selected, %2$d of them not shown now', 'taselo-gallery' ),
			'Albums' => __( 'Albums', 'taselo-gallery' ),
			'All' => __( 'All', 'taselo-gallery' ),
			'Clear the search' => __( 'Clear the search', 'taselo-gallery' ),
			/* translators: %s: name of another setting */
			'Depends on: %s' => __( 'Depends on: %s', 'taselo-gallery' ),
			'Find a setting' => __( 'Find a setting', 'taselo-gallery' ),
			'Find a category' => __( 'Find a category', 'taselo-gallery' ),
			'Quick styles' => __( 'Quick styles', 'taselo-gallery' ),
			'Set for the site.' => __( 'Set for the site.', 'taselo-gallery' ),
			'Not set yet.' => __( 'Not set yet.', 'taselo-gallery' ),
			'Not set yet: an administrator sets it in Settings.' => __( 'Not set yet: an administrator sets it in Settings.', 'taselo-gallery' ),
			'Change the watermark' => __( 'Change the watermark', 'taselo-gallery' ),
			'Set the watermark' => __( 'Set the watermark', 'taselo-gallery' ),
			'Adding the watermark' => __( 'Adding the watermark', 'taselo-gallery' ),
			/* translators: %d: how many photos. */
			'The server could not put the watermark on %d photos: they show without it.' => __( 'The server could not put the watermark on %d photos: they show without it.', 'taselo-gallery' ),
			'How the watermark looks on a photo' => __( 'How the watermark looks on a photo', 'taselo-gallery' ),
			'Text' => __( 'Text', 'taselo-gallery' ),
			'Logo' => __( 'Logo', 'taselo-gallery' ),
			'Text of the mark' => __( 'Text of the mark', 'taselo-gallery' ),
			'Colour' => __( 'Colour', 'taselo-gallery' ),
			'No logo yet' => __( 'No logo yet', 'taselo-gallery' ),
			'Choose a logo' => __( 'Choose a logo', 'taselo-gallery' ),
			'A PNG with a transparent background looks best.' => __( 'A PNG with a transparent background looks best.', 'taselo-gallery' ),
			'Where' => __( 'Where', 'taselo-gallery' ),
			'A tile cut to a shape can hide a corner: the middle and All over always show.' => __( 'A tile cut to a shape can hide a corner: the middle and All over always show.', 'taselo-gallery' ),
			'All over the photo' => __( 'All over the photo', 'taselo-gallery' ),
			'Harder to cut away.' => __( 'Harder to cut away.', 'taselo-gallery' ),
			'Size of the mark' => __( 'Size of the mark', 'taselo-gallery' ),
			'Opacity' => __( 'Opacity', 'taselo-gallery' ),
			'Watermark' => __( 'Watermark', 'taselo-gallery' ),
			'Turn it on in each gallery: Lightbox, Protection. The files in your media library do not change.' => __( 'Turn it on in each gallery: Lightbox, Protection. The files in your media library do not change.', 'taselo-gallery' ),
			'Choose a logo for the watermark.' => __( 'Choose a logo for the watermark.', 'taselo-gallery' ),
			'Write the text of the watermark.' => __( 'Write the text of the watermark.', 'taselo-gallery' ),
			'This logo cannot be read here. Upload it to your media library and choose it again.' => __( 'This logo cannot be read here. Upload it to your media library and choose it again.', 'taselo-gallery' ),
			/* translators: 1: photos done, 2: all the photos. */
			'%1$d of %2$d photos' => __( '%1$d of %2$d photos', 'taselo-gallery' ),
			'One click sets the whole look; change anything after.' => __( 'One click sets the whole look; change anything after.', 'taselo-gallery' ),
			'Styles' => __( 'Styles', 'taselo-gallery' ),
			'Fewer styles' => __( 'Fewer styles', 'taselo-gallery' ),
			/* translators: %d: how many quick styles there are. */
			'All %d styles' => __( 'All %d styles', 'taselo-gallery' ),
			/* translators: %s: a quick style, such as Dark. */
			'%s · changed' => __( '%s · changed', 'taselo-gallery' ),
			'Name' => __( 'Name', 'taselo-gallery' ),
			'Newest changed' => __( 'Newest changed', 'taselo-gallery' ),
			'No gallery or album has this name.' => __( 'No gallery or album has this name.', 'taselo-gallery' ),
			'No setting found.' => __( 'No setting found.', 'taselo-gallery' ),
			'Not with the layout in use' => __( 'Not with the layout in use', 'taselo-gallery' ),
			'Only you see this order. To move the cards, choose “Your order”.' => __( 'Only you see this order. To move the cards, choose “Your order”.', 'taselo-gallery' ),
			/* translators: %s: name of an album */
			'Open the album %s' => __( 'Open the album %s', 'taselo-gallery' ),
			'Order' => __( 'Order', 'taselo-gallery' ),
			'Settings found' => __( 'Settings found', 'taselo-gallery' ),
			'Show galleries and albums' => __( 'Show galleries and albums', 'taselo-gallery' ),
			'In this album' => __( 'In this album', 'taselo-gallery' ),
			'Drag to change the order, or use the arrow keys on the handle.' => __( 'Drag to change the order, or use the arrow keys on the handle.', 'taselo-gallery' ),
			/* translators: %s: name of a gallery */
			'Move %s' => __( 'Move %s', 'taselo-gallery' ),
			'Name in this album' => __( 'Name in this album', 'taselo-gallery' ),
			'Only in this album: the gallery does not change.' => __( 'Only in this album: the gallery does not change.', 'taselo-gallery' ),
			/* translators: %d: how many */
			'Photos kept in this album, which visitors cannot see: %d' => __( 'Photos kept in this album, which visitors cannot see: %d', 'taselo-gallery' ),
			'Move them to a new gallery' => __( 'Move them to a new gallery', 'taselo-gallery' ),
			/* translators: %s: name of a gallery */
			'The photos are now in %s.' => __( 'The photos are now in %s.', 'taselo-gallery' ),
			'The galleries of this album are still empty' => __( 'The galleries of this album are still empty', 'taselo-gallery' ),
			'Add photos to them and publish: their covers will appear here.' => __( 'Add photos to them and publish: their covers will appear here.', 'taselo-gallery' ),
			'An album shows a cover for each gallery you choose.' => __( 'An album shows a cover for each gallery you choose.', 'taselo-gallery' ),
			'To move the cards, choose “All”.' => __( 'To move the cards, choose “All”.', 'taselo-gallery' ),
			'To move the cards, clear the search.' => __( 'To move the cards, clear the search.', 'taselo-gallery' ),
			'What to show' => __( 'What to show', 'taselo-gallery' ),
			'When there are categories' => __( 'When there are categories', 'taselo-gallery' ),
			'When there are videos or audio' => __( 'When there are videos', 'taselo-gallery' ),
			'Your order' => __( 'Your order', 'taselo-gallery' ),
			'You are here' => __( 'You are here', 'taselo-gallery' ),
			'Drop photos on the panel, or choose Add.' => __( 'Drop photos on the panel, or choose Add.', 'taselo-gallery' ),
			'Choose how it looks' => __( 'Choose how it looks', 'taselo-gallery' ),
			'In Design, choose a layout and the options you like.' => __( 'In Design, choose a layout and the options you like.', 'taselo-gallery' ),
			'Your site changes when you choose Publish.' => __( 'Your site changes when you choose Publish.', 'taselo-gallery' ),
			'Put it in a page' => __( 'Put it in a page', 'taselo-gallery' ),
			'All the steps' => __( 'All the steps', 'taselo-gallery' ),
			'First steps' => __( 'First steps', 'taselo-gallery' ),
			'Hide the first steps' => __( 'Hide the first steps', 'taselo-gallery' ),
			'The first steps are hidden. Use it shows them again.' => __( 'The first steps are hidden. Use it shows them again.', 'taselo-gallery' ),
			'Go there' => __( 'Go there', 'taselo-gallery' ),
			'Welcome to Taselo Gallery' => __( 'Welcome to Taselo Gallery', 'taselo-gallery' ),
			'Four steps, and your gallery is on your site:' => __( 'Four steps, and your gallery is on your site:', 'taselo-gallery' ),
			'The first steps stay at the top of the options, and tick themselves as you go.' => __( 'The first steps stay at the top of the options, and tick themselves as you go.', 'taselo-gallery' ),
			'Read the guide' => __( 'Read the guide', 'taselo-gallery' ),
			'Start: add photos' => __( 'Start: add photos', 'taselo-gallery' ),
			'Help' => __( 'Help', 'taselo-gallery' ),
			'Show the first steps' => __( 'Show the first steps', 'taselo-gallery' ),
		);
	}

	/**
	 * The colours of the site (Settings, for every Taselo plugin) as a quick style, offered after Simple in every layout; null when there are
	 * none. The text of the captions, the buttons in the main colour, and the background when one was chosen.
	 */
	private static function yours(): ?array {
		$c = Framework\Hub::site_colours();
		if ( '' === $c['main'] ) {
			return null;
		}
		$values = array(
			'btn_bg'  => $c['main'],
			'btn_ink' => Framework\Hub::ink_on( $c['main'] ),
		);
		if ( '' !== $c['ink'] ) {
			$values['ink'] = $c['ink'];
		}
		if ( '' !== $c['bg'] ) {
			$values['bg'] = $c['bg'];
		}
		return array(
			'key'    => 'yours',
			'label'  => __( 'Your colours', 'taselo-gallery' ),
			'title'  => __( 'The colours of your site, chosen in the Hub', 'taselo-gallery' ),
			'values' => (object) $values,
		);
	}
}
