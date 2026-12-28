<?php
/**
 * Discover native Bricks elements.
 *
 * @package Dusk_AI_Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dusk_Connect_Bricks {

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
			'/bricks/elements',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_elements' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(),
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

	public function list_elements() {
		$check = $this->bricks_check();
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$out = array();
		if ( class_exists( '\Bricks\Elements' ) ) {
			foreach ( \Bricks\Elements::$elements as $name => $el ) {
				if ( ! is_string( $name ) || ! is_array( $el ) ) {
					continue;
				}
				// Registry labels are '' for core elements (only filled when
				// registered without a name) — derive a readable one.
				$label = is_string( $el['label'] ?? null ) && '' !== $el['label'] ? $el['label'] : ucwords( str_replace( '-', ' ', $name ) );
				$row   = array(
					'name'  => $name,
					'label' => $label,
				);
				if ( is_string( $el['class'] ?? null ) && class_exists( $el['class'] ) ) {
					$vars            = get_class_vars( $el['class'] );
					$row['nestable'] = ! empty( $vars['nestable'] );
				}
				$out[ $name ] = $row;
			}
		}
		ksort( $out, SORT_STRING );
		return rest_ensure_response( array( 'elements' => array_values( $out ) ) );
	}

	protected function bricks_check() {
		if ( ! class_exists( '\Bricks\Database' ) ) {
			return new WP_Error( 'bricks_inactive', __( 'The Bricks theme is not active on this site.', 'dusk-ai-bridge' ), Dusk_Connect_Error_Contract::data( 'not_supported', false, array( 'status' => 404 ) ) );
		}
		return true;
	}
}
