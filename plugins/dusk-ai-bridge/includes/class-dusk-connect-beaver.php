<?php
/**
 * Discover native Beaver Builder modules and their settings.
 *
 * @package Dusk_AI_Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dusk_Connect_Beaver {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Routes are exposed only through the scoped local operation catalog.
	}

	public function register_routes( callable $register ) {
		$ns = 'dusk-ai-bridge/v1';

		// Its own route, so a plugin that predates it answers 404 instead of saving a partial tree as the whole layout.

		$register(
			$ns,
			'/beaver/modules',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_modules' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(),
			)
		);

		$register(
			$ns,
			'/beaver/schema',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_schema' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(
					'slug' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	public function can_edit_posts() {
		return current_user_can( 'edit_posts' ) ? true : new WP_Error(
			'dusk_connect_missing_capability',
			__( 'This action requires the WordPress capability "edit_posts", which the connected account does not have. Administrators have it by default; reconnect with an account that has this capability for full access.', 'dusk-ai-bridge' ),
			Dusk_Connect_Error_Contract::data(
				'capability_role',
				false,
				array(
					'status'     => rest_authorization_required_code(),
					'capability' => 'edit_posts',
				)
			)
		);
	}

	// ------------------------------------------------------------------
	// Discovery
	// ------------------------------------------------------------------

	public function list_modules() {
		$check = $this->fl_builder_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		FLBuilderModel::load_modules();
		$out = array();
		foreach ( FLBuilderModel::$modules as $slug => $module ) {
			$out[] = array(
				'slug' => $slug,
				'name' => $module->name ?? $slug,
			);
		}
		return rest_ensure_response( array( 'modules' => $out ) );
	}

	public function get_schema( WP_REST_Request $request ) {
		$check = $this->fl_builder_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$slug = (string) $request->get_param( 'slug' );
		if ( '' === $slug ) {
			return $this->list_modules();
		}
		if ( in_array( $slug, array( 'row', 'column-group', 'column' ), true ) ) {
			return rest_ensure_response(
				array(
					'slug'        => $slug,
					'layout_node' => true,
					'note'        => __( 'Settings are optional for this layout node. A column sets its width with settings.size (a percentage). Use beaver.modules to list available modules.', 'dusk-ai-bridge' ),
				)
			);
		}
		FLBuilderModel::load_modules();
		if ( ! isset( FLBuilderModel::$modules[ $slug ] ) ) {
			return new WP_Error(
				'unknown_module',
				sprintf(
				/* translators: %s: module slug */
					__( 'Unknown Beaver Builder module: %s', 'dusk-ai-bridge' ),
					$slug
				),
				Dusk_Connect_Error_Contract::data( 'invalid_input', false, array( 'status' => 404 ) )
			);
		}
		return rest_ensure_response(
			array(
				'slug'     => $slug,
				'defaults' => FLBuilderModel::get_module_defaults( $slug ),
			)
		);
	}

	private function fl_builder_check() {
		if ( ! class_exists( 'FLBuilderModel' ) ) {
			return new WP_Error( 'fl_builder_inactive', __( 'Beaver Builder is not active on this site.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'not_supported', false, array( 'status' => 404 ) ) );
		}
		return true;
	}
}
