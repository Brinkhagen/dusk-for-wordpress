<?php
/** Code-storage protection adapted from the upstream WPCode guard.
 *
 * @package Dusk_AI_Bridge
 */

defined( 'ABSPATH' ) || exit;
class Dusk_Connect_Code_Snippet {
	const CODE_POST_TYPES = array( 'wpcode' );
	public static function is_code_post_type( $post_type ) {
		// wp_insert_post runs post_type through sanitize_key, so 'WPCode' or 'wp code' lands as wpcode.
		return in_array( sanitize_key( (string) $post_type ), self::CODE_POST_TYPES, true );
	}

	/** A code-storage post, or a revision of one: core redirects a revision's meta writes to its parent. */
	public static function is_code_post( $post ) {
		if ( ! is_object( $post ) || ! isset( $post->post_type ) ) {
			return false;
		}
		if ( 'revision' === $post->post_type && ! empty( $post->post_parent ) ) {
			$post = get_post( (int) $post->post_parent );
			return $post instanceof WP_Post && self::is_code_post_type( $post->post_type );
		}
		return self::is_code_post_type( $post->post_type );
	}

	/**
	 * Refusal for a write that targets a code-storage post, by the requested
	 * post type or by the existing post's real type. Null when the write may go on.
	 *
	 * @return WP_Error|null
	 */
	public static function code_post_write_error( $post_type = '', $post_id = 0 ) {
		$hit = self::is_code_post_type( $post_type );
		if ( ! $hit && $post_id ) {
			$hit = self::is_code_post( get_post( (int) $post_id ) );
		}
		if ( ! $hit ) {
			return null;
		}
		return new WP_Error( 'code_post_refused', self::write_refusal_text(), Dusk_Connect_Error_Contract::data( 'security_gate', false, array( 'status' => 403 ) ) );
	}

	public static function write_refusal_text() {
		return __( 'This operation cannot change executable snippets.', 'dusk-ai-bridge' );
	}
}
