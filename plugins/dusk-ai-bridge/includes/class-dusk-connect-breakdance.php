<?php
/**
 * Discover native Breakdance elements.
 *
 * @package Dusk_AI_Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads the local Breakdance registry and editable document layouts. */
class Dusk_Connect_Breakdance {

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

		$register(
			$ns,
			'/breakdance/elements',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_elements' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(),
			)
		);
		$register(
			$ns,
			'/breakdance/get-page',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_page' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array( 'id' => \Dusk\Connect\Catalog::integer( 1, PHP_INT_MAX, true ) ),
			)
		);
	}

	/**
	 * Read the native layout for a post the connected user can edit in Breakdance.
	 *
	 * @param WP_REST_Request $request Scoped catalog request.
	 * @return array|WP_Error Document identity and native tree, or a request error.
	 */
	public function get_page( WP_REST_Request $request ): array|WP_Error {
		$post = \Dusk\Connect\LocalContent::post( (int) $request->get_param( 'id' ), 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! function_exists( '\Breakdance\Data\get_meta' ) || ! function_exists( '\Breakdance\Permissions\hasMinimumPermission' )
			|| ! function_exists( '\Breakdance\Permissions\isPostTypeAllowed' ) ) {
			return \Dusk\Connect\LocalPlugin::error( 'breakdance_inactive', __( 'Breakdance is not active on this site.', 'dusk-ai-bridge' ), 404 );
		}
		if ( ! \Breakdance\Permissions\hasMinimumPermission( 'edit', get_current_user_id() )
			|| ! \Breakdance\Permissions\isPostTypeAllowed( $post->post_type, get_current_user_id() ) ) {
			return \Dusk\Connect\LocalPlugin::error( 'document_forbidden', __( 'You do not have access to this document.', 'dusk-ai-bridge' ), 403 );
		}
		$json = \Breakdance\Data\get_meta( $post->ID, '_breakdance_data', 'tree_json_string' );
		$tree = is_string( $json ) && strlen( $json ) <= 4 * MB_IN_BYTES ? json_decode( $json, true, 64 ) : null;
		if ( ! is_array( $tree ) || ! is_array( $tree['root'] ?? null ) ) {
			return \Dusk\Connect\LocalPlugin::error( 'breakdance_no_tree', __( 'This document has no readable Breakdance layout.', 'dusk-ai-bridge' ), 404 );
		}
		return array(
			'id'     => $post->ID,
			'title'  => get_the_title( $post ),
			'status' => $post->post_status,
			'tree'   => $tree,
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

	private function is_pro_only( $type ) {
		if ( ! is_callable( array( $type, 'settings' ) ) ) {
			return false;
		}
		$settings = $type::settings();
		return is_array( $settings ) && ! empty( $settings['proOnly'] );
	}

	// ------------------------------------------------------------------
	// Discovery
	// ------------------------------------------------------------------

	public function list_elements() {
		$check = $this->breakdance_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$free_mode = function_exists( '\Breakdance\Subscription\isFreeMode' ) && \Breakdance\Subscription\isFreeMode();
		$out       = array();
		foreach ( get_declared_classes() as $class ) {
			if ( ! is_subclass_of( $class, '\Breakdance\Elements\Element' ) ) {
				continue;
			}
			if ( 'EssentialElements\MissingElement' === $class ) {
				continue;
			}
			$out[] = array(
				'type'     => $class,
				'pro_only' => $this->is_pro_only( $class ),
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $a['type'], $b['type'] );
			}
		);
		return rest_ensure_response(
			array(
				'free_mode' => $free_mode,
				'elements'  => $out,
			)
		);
	}

	protected function breakdance_check() {
		if ( ! class_exists( '\Breakdance\Elements\Element' ) ) {
			return new WP_Error( 'breakdance_inactive', __( 'Breakdance is not active on this site.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'not_supported', false, array( 'status' => 404 ) ) );
		}
		return true;
	}
}
