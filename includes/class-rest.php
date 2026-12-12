<?php
/**
 * REST API routes (namespace doruva-ss/v1).
 *
 * @package Doruva_Starter_Sites
 */

namespace Doruva\StarterSites;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller.
 */
class Rest {

	const NS = 'doruva-ss/v1';

	/**
	 * Hooks routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Only administrators who can switch themes and import may use the API.
	 *
	 * @return bool
	 */
	public static function can() {
		return current_user_can( 'manage_options' ) && current_user_can( 'switch_themes' ) && current_user_can( 'import' );
	}

	/**
	 * Registers routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/demos',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'demos' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
		register_rest_route(
			self::NS,
			'/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'import' ),
				'permission_callback' => array( __CLASS__, 'can' ),
				'args'                => array(
					'demo'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'step'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'offset' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'reset'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/reset',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reset' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
		register_rest_route(
			self::NS,
			'/settings',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'settings' ),
				'permission_callback' => array( __CLASS__, 'can' ),
				'args'                => array(
					'purge' => array( 'type' => 'boolean' ),
				),
			)
		);
	}

	/**
	 * GET /demos.
	 *
	 * @return \WP_REST_Response
	 */
	public static function demos() {
		return rest_ensure_response(
			array(
				'demos' => Demos::for_js(),
				'state' => State::summary(),
			)
		);
	}

	/**
	 * POST /import — runs one step.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function import( \WP_REST_Request $request ) {
		$slug = $request->get_param( 'demo' );
		if ( ! Demos::get( $slug ) ) {
			return new \WP_Error( 'doruva_ss_unknown_demo', __( 'Unknown starter site.', 'doruva-starter-sites' ), array( 'status' => 404 ) );
		}
		$result = Importer::run(
			$slug,
			$request->get_param( 'step' ),
			array(
				'offset' => (int) $request->get_param( 'offset' ),
				'reset'  => (bool) $request->get_param( 'reset' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 500 ) );
			return $result;
		}
		if ( $result['done'] ) {
			$result['links'] = array(
				'site'   => home_url( '/' ),
				'editor' => admin_url( 'site-editor.php' ),
			);
		}
		return rest_ensure_response( $result );
	}

	/**
	 * POST /reset.
	 *
	 * @return \WP_REST_Response
	 */
	public static function reset() {
		Assets::cleanup();
		$result          = State::reset();
		$result['state'] = State::summary();
		return rest_ensure_response( $result );
	}

	/**
	 * POST /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function settings( \WP_REST_Request $request ) {
		$values = array();
		foreach ( array( 'purge' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$values[ $key ] = rest_sanitize_boolean( $request->get_param( $key ) );
			}
		}
		State::save_settings( $values );
		return rest_ensure_response(
			array(
				'purge' => State::setting( 'purge' ),
			)
		);
	}
}
