<?php
/**
 * Local editor refresh when an authorized operation updates a document.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class LiveRefresh {
	// Editor-query detection adapted from the upstream live-reload module.
	private const EDITORS = array( 'et_fb', 'fl_builder', 'elementor-preview', 'bricks', 'breakdance', 'breakdance_iframe', 'oxygen', 'ct_builder', 'vc_editable', 'brizy-edit', 'brizy-edit-iframe', 'fb-edit', 'preview' );

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_ajax_dusk_connect_live_refresh', array( self::class, 'check' ) );
	}

	public static function changed( int $id ): void {
		if ( in_array( get_post_type( $id ), LocalContent::TYPES, true ) ) {
			update_post_meta( $id, '_dusk_connect_live_revision', wp_generate_uuid4() );
		}
	}

	public static function enqueue(): void {
		$id = get_queried_object_id();
		if ( ! is_singular( LocalContent::TYPES ) || ! is_user_logged_in() || ! current_user_can( 'edit_post', $id )
			|| '1' !== get_user_meta( get_current_user_id(), 'dusk_connect_live_reload', true )
			|| array_intersect( self::EDITORS, array_keys( $_GET ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only editor context detection.
			return;
		}
		wp_enqueue_script( 'dusk-ai-bridge-live-refresh', DUSK_CONNECT_PLUGIN_URL . 'assets/live-refresh.js', array(), DUSK_CONNECT_FORK_VERSION, true );
		wp_localize_script(
			'dusk-ai-bridge-live-refresh',
			'duskConnectLive',
			array(
				'endpoint' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'dusk_connect_live_refresh' ),
				'id'       => $id,
				'revision' => (string) get_post_meta( $id, '_dusk_connect_live_revision', true ),
			)
		);
	}

	public static function check(): void {
		check_ajax_referer( 'dusk_connect_live_refresh' );
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( array( 'revision' => (string) get_post_meta( $id, '_dusk_connect_live_revision', true ) ) );
	}
}
