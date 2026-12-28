<?php
/**
 * WordPress post and page operations with native capability checks.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class LocalContent {
	public const TYPES = array( 'page', 'post' );

	public static function post( int $id, string $capability ): \WP_Post|\WP_Error {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || ! in_array( $post->post_type, self::TYPES, true ) || 'trash' === $post->post_status ) {
			return LocalPlugin::error( 'document_missing', __( 'This document is unavailable.', 'dusk-ai-bridge' ), 404 );
		}
		if ( ! current_user_can( $capability, $id ) || ( 'read_post' === $capability && '' !== $post->post_password && ! current_user_can( 'edit_post', $id ) ) ) {
			return LocalPlugin::error( 'document_forbidden', __( 'You do not have access to this document.', 'dusk-ai-bridge' ), 403 );
		}
		return $post;
	}

	public static function publication( string $type, string $status, ?\WP_Post $prior = null ): true|\WP_Error {
		$object = get_post_type_object( $type );
		if ( ! $object || ! in_array( $status, array( 'draft', 'pending', 'publish', 'private' ), true ) ) {
			return LocalPlugin::error( 'invalid_document_status', __( 'This document type or status is unavailable.', 'dusk-ai-bridge' ), 400 );
		}
		if ( ! $prior && ! current_user_can( $object->cap->create_posts ) ) {
			return LocalPlugin::error( 'create_forbidden', __( 'You cannot create this type of document.', 'dusk-ai-bridge' ), 403 );
		}
		$published = array( 'publish', 'private', 'future' );
		if ( ( in_array( $status, $published, true ) || ( $prior && in_array( $prior->post_status, $published, true ) ) )
			&& ( ! LocalAuth::has( 'publish' ) || ! current_user_can( $object->cap->publish_posts ) )
		) {
			return LocalPlugin::error( 'publish_forbidden', __( 'This operation requires permission to publish.', 'dusk-ai-bridge' ), 403 );
		}
		return true;
	}

	public static function list( array $args ): array {
		$query   = new \WP_Query(
			array(
				'post_type'           => $args['type'] ?? self::TYPES,
				'post_status'         => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'      => $args['limit'] ?? 20,
				'paged'               => $args['page'] ?? 1,
				's'                   => $args['search'] ?? '',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		$entries = array();
		foreach ( $query->posts as $post ) {
			if ( ! is_wp_error( self::post( $post->ID, 'read_post' ) ) ) {
				$entries[] = self::summary( $post );
			}
		}
		return array(
			'documents' => $entries,
			'page'      => $args['page'] ?? 1,
		);
	}

	public static function read( array $args ): array|\WP_Error {
		$post = self::post( $args['id'], 'read_post' );
		return is_wp_error( $post ) ? $post : self::summary( $post ) + array( 'content' => $post->post_content );
	}

	public static function summary( \WP_Post $post ): array {
		return array(
			'id'       => $post->ID,
			'title'    => $post->post_title,
			'type'     => $post->post_type,
			'status'   => $post->post_status,
			'url'      => get_permalink( $post ),
			'revision' => LocalSnapshots::digest( $post ),
		);
	}

	public static function save( array $args ): array|\WP_Error {
		$id   = $args['id'] ?? 0;
		$post = $id ? self::post( $id, 'edit_post' ) : null;
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( $post && ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true )
			|| 'true' === get_post_meta( $id, '_wpb_vc_js_status', true )
			|| self::other_builder( $id, $post->post_content ) )
		) {
			return LocalPlugin::error( 'builder_document', __( 'Use this document’s native builder operation.', 'dusk-ai-bridge' ), 409 );
		}
		$type   = $post ? $post->post_type : ( $args['type'] ?? 'page' );
		$status = $args['status'] ?? ( $post ? $post->post_status : 'draft' );
		$check  = self::publication( $type, $status, $post );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$content = self::safe_markup( $args['content'] );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		return LocalSnapshots::write(
			$id,
			$args['revision'] ?? '',
			static function () use ( $id, $args, $type, $status, $content ): array|\WP_Error {
				$fields = wp_slash(
					array(
						'ID'            => $id,
						'post_title'    => sanitize_text_field( $args['title'] ),
						'post_type'     => $type,
						'post_content'  => $content,
						'post_status'   => $status,
						'page_template' => '',
					)
				);
				$result = $id ? wp_update_post( $fields, true ) : wp_insert_post( $fields, true );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$saved = self::post( $result, 'edit_post' );
				return is_wp_error( $saved ) ? LocalPlugin::error( 'save_failed', __( 'WordPress refused to save this document.', 'dusk-ai-bridge' ), 500 ) : self::summary( $saved );
			}
		);
	}

	public static function safe_markup( string $markup ): string|\WP_Error {
		if ( preg_match( '/\[(?:\[)?\/?[a-z][a-z0-9_:.-]*(?=[\]\s\/])/i', $markup ) ) {
			return LocalPlugin::error( 'shortcode_refused', __( 'Only builder-specific operations may introduce shortcodes.', 'dusk-ai-bridge' ), 422 );
		}
		$allowed = array( 'core/paragraph', 'core/heading', 'core/image', 'core/gallery', 'core/group', 'core/columns', 'core/column', 'core/list', 'core/list-item', 'core/quote', 'core/separator', 'core/spacer', 'core/buttons', 'core/button' );
		foreach ( parse_blocks( $markup ) as $block ) {
			if ( ! self::safe_block( $block, $allowed, 0 ) ) {
				return LocalPlugin::error( 'block_refused', __( 'The block is outside the supported block types.', 'dusk-ai-bridge' ), 422 );
			}
		}
		return wp_kses_post( $markup );
	}

	private static function safe_block( array $block, array $allowed, int $depth ): bool {
		if ( $depth > 24 || ( null !== $block['blockName'] && ! in_array( $block['blockName'], $allowed, true ) ) ) {
			return false;
		}
		foreach ( $block['innerBlocks'] as $child ) {
			if ( ! self::safe_block( $child, $allowed, $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}

	public static function other_builder( int $id, string $markup ): bool {
		foreach ( array( '_fl_builder_enabled', '_bricks_page_content_2', '_breakdance_data', '_et_pb_use_builder', 'panels_data', 'ct_builder_shortcodes', '_seedprod_page' ) as $key ) {
			if ( get_post_meta( $id, $key, true ) ) {
				return true;
			}
		}
		return (bool) preg_match( '/\[(?:vc_|et_pb_|fusion_|av_|ux_|cs_|fl_)/i', $markup );
	}
}
