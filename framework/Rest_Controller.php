<?php
/**
 * REST endpoints in the shared Taselo format.
 *
 *   GET  /wp-json/taselo/v1/<short>?collection=<id>   public (it is the content shown on the site)
 *   POST /wp-json/taselo/v1/<short>?collection=<id>   the product's capability (manage_options by default)
 *   GET  /wp-json/taselo/v1/<short>/collections       edit_posts (list of names, for editors and apps)
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Rest_Controller {

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		$base = '/' . $this->plugin->get( 'short' );

		register_rest_route(
			'taselo/v1',
			$base,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'read' ),
					'permission_callback' => '__return_true',
					'args'                => array( 'collection' => array( 'type' => 'string' ) ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => fn() => current_user_can( $this->plugin->capability() ),
				),
			)
		);

		register_rest_route(
			'taselo/v1',
			$base . '/collections',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => new WP_REST_Response( array_filter( $this->plugin->store()->collections(), fn( $id ) => $this->may( (string) $id ), ARRAY_FILTER_USE_KEY ) ),
				'permission_callback' => fn() => current_user_can( 'edit_posts' ),
			)
		);
	}

	public function read( WP_REST_Request $request ): WP_REST_Response {
		$id = $this->plugin->store()->resolve( (string) $request->get_param( 'collection' ) );
		// Anyone can ask: they get what the site shows, not what is kept back (hidden, or not for today).
		// Who looks after it gets it whole.
		$store = $this->plugin->store();
		$data  = current_user_can( $this->plugin->capability() ) ? null : (array) apply_filters( 'taselo_' . $this->plugin->get( 'short' ) . '_public_data', $store->data( $id ), $id );
		return new WP_REST_Response( $store->envelope( $id, $data ) );
	}

	public function update( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		$data = is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		$name = isset( $body['name'] ) && is_string( $body['name'] ) ? $body['name'] : null;
		$id   = $this->plugin->store()->save( $data, (string) $request->get_param( 'collection' ), $name );
		return new WP_REST_Response( $this->plugin->store()->envelope( $id ) );
	}
}
