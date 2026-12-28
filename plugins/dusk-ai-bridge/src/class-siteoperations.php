<?php
/**
 * Read-only system and theme inventory, and scoped media operations.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class SiteOperations {
	public static function info(): array {
		return array(
			'name'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'wordpress' => get_bloginfo( 'version' ),
			'php'       => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'plugin'    => DUSK_CONNECT_FORK_VERSION,
			'elementor' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
			'wpbakery'  => defined( 'WPB_VC_VERSION' ) ? (string) constant( 'WPB_VC_VERSION' ) : null,
		);
	}

	public static function themes(): array|\WP_Error {
		if ( ! current_user_can( 'switch_themes' ) && ! current_user_can( 'edit_theme_options' ) ) {
			return LocalPlugin::error( 'theme_forbidden', __( 'You cannot inspect the installed themes.', 'dusk-ai-bridge' ), 403 );
		}
		$themes = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			$themes[] = array(
				'slug'    => $slug,
				'name'    => wp_strip_all_tags( $theme->get( 'Name' ) ),
				'version' => $theme->get( 'Version' ),
				'parent'  => $theme->get( 'Template' ),
				'active'  => get_stylesheet() === $slug,
			);
		}
		return array( 'themes' => $themes );
	}

	public static function svg( array $args ): array|\WP_Error {
		if ( ! current_user_can( 'upload_files' ) ) {
			return LocalPlugin::error( 'media_forbidden', __( 'The account cannot manage media.', 'dusk-ai-bridge' ), 403 );
		}
		Legacy::load( 'svg-sanitizer' );
		return \Dusk_Connect_SVG_Sanitizer::sanitize( $args['markup'] );
	}

	public static function image( array $args ): array|\WP_Error {
		if ( ! current_user_can( 'upload_files' ) ) {
			return LocalPlugin::error( 'media_forbidden', __( 'The account cannot upload media.', 'dusk-ai-bridge' ), 403 );
		}

		$bytes = base64_decode( $args['base64'], true );
		$name  = sanitize_file_name( $args['name'] );
		$mimes = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' );
		if ( ! is_string( $bytes ) || '' === $bytes || strlen( $bytes ) > min( 3 * MB_IN_BYTES, wp_max_upload_size() ) || ! in_array( wp_check_filetype( $name )['type'], $mimes, true ) ) {
			return LocalPlugin::error( 'invalid_image', __( 'Provide a supported image within the upload limit.', 'dusk-ai-bridge' ), 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$temporary = wp_tempnam( $name );
		if ( ! $temporary ) {
			return LocalPlugin::error( 'media_temp_failed', __( 'WordPress could not open temporary storage.', 'dusk-ai-bridge' ), 503 );
		}
		try {
			// WordPress created this local temporary file. No caller path or remote URL is used.
			if ( strlen( $bytes ) !== file_put_contents( $temporary, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return LocalPlugin::error( 'media_temp_failed', __( 'WordPress could not store the image.', 'dusk-ai-bridge' ), 503 );
			}
			$actual = wp_check_filetype_and_ext( $temporary, $name );
			$size   = wp_getimagesize( $temporary );
			if ( ! in_array( $actual['type'], $mimes, true ) || ! $size || (int) $size[0] * (int) $size[1] > 24000000 || wp_get_image_mime( $temporary ) !== $actual['type'] ) {
				return LocalPlugin::error( 'invalid_image', __( 'The image format or dimensions are unsupported.', 'dusk-ai-bridge' ), 422 );
			}

			$id = media_handle_sideload(
				array(
					'name'     => $name,
					'tmp_name' => $temporary,
				),
				0
			);
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			if ( isset( $args['alt'] ) ) {
				update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $args['alt'] ) );
			}
			return array(
				'id'   => $id,
				'url'  => wp_get_attachment_url( $id ),
				'mime' => get_post_mime_type( $id ),
			);
		} finally {
			if ( is_file( $temporary ) ) {
				wp_delete_file( $temporary );
			}
		}
	}
}
