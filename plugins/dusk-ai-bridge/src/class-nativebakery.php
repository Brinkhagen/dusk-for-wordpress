<?php
/**
 * Native WPBakery document discovery and shortcode layout operations.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class NativeBakery {
	private const STRUCTURE = array(
		'vc_row'          => array( 'vc_column' ),
		'vc_column'       => array( 'vc_row_inner', 'vc_column_text', 'vc_single_image', 'vc_empty_space', 'vc_separator' ),
		'vc_row_inner'    => array( 'vc_column_inner' ),
		'vc_column_inner' => array( 'vc_column_text', 'vc_single_image', 'vc_empty_space', 'vc_separator' ),
		'vc_column_text'  => array(),
		'vc_single_image' => array(),
		'vc_empty_space'  => array(),
		'vc_separator'    => array(),
	);

	private const PARAMS = array(
		'el_class',
		'el_id',
		'width',
		'offset',
		'gap',
		'columns_placement',
		'equal_height',
		'content_placement',
		'image',
		'img_size',
		'alignment',
		'height',
		'color',
		'style',
		'border_width',
	);

	/**
	 * Get the registered elements from an optional, locally installed WPBakery.
	 *
	 * @return array|null Registered element definitions, or null if unavailable.
	 */
	private static function registered_shortcodes(): ?array {
		$loader = array( '\WPBMap', 'getShortCodes' );
		if ( ! defined( 'WPB_VC_VERSION' ) || ! is_callable( $loader ) ) {
			return null;
		}
		$registered = $loader();
		return is_array( $registered ) ? array_filter( $registered, 'is_array' ) : null;
	}

	private static function inactive(): \WP_Error {
		return LocalPlugin::error( 'wpbakery_inactive', __( 'WPBakery is unavailable on this installation.', 'dusk-ai-bridge' ), 404 );
	}

	public static function discover( array $args ): array|\WP_Error {
		$registered = self::registered_shortcodes();
		if ( null === $registered ) {
			return self::inactive();
		}
		$results = array();
		foreach ( $registered as $tag => $definition ) {
			if ( ( $args['tag'] ?? '' ) && $args['tag'] !== $tag ) {
				continue;
			}
			$entry = array(
				'tag'      => $tag,
				'name'     => wp_strip_all_tags( (string) ( $definition['name'] ?? $tag ) ),
				'writable' => array_key_exists( $tag, self::STRUCTURE ),
			);
			if ( ! empty( $args['tag'] ) ) {
				$entry['parameters'] = array();
				foreach ( (array) ( $definition['params'] ?? array() ) as $param ) {
					$key                   = (string) ( $param['param_name'] ?? '' );
					$entry['parameters'][] = array(
						'name'     => $key,
						'type'     => (string) ( $param['type'] ?? '' ),
						'label'    => wp_strip_all_tags( (string) ( $param['heading'] ?? '' ) ),
						'writable' => $entry['writable'] && in_array( $key, self::PARAMS, true ),
					);
				}
			}
			$results[] = $entry;
		}
		return array(
			'version'  => (string) constant( 'WPB_VC_VERSION' ),
			'elements' => $results,
		);
	}

	public static function read( array $args ): array|\WP_Error {
		if ( null === self::registered_shortcodes() ) {
			return self::inactive();
		}
		$post = LocalContent::post( $args['id'], 'edit_post' );
		return is_wp_error( $post ) ? $post : LocalContent::summary( $post ) + array( 'shortcodes' => $post->post_content );
	}

	public static function save( array $args ): array|\WP_Error {
		$registered = self::registered_shortcodes();
		if ( null === $registered ) {
			return self::inactive();
		}
		$count = 0;
		$html  = self::serialize( $args['rows'], array( 'vc_row' ), $registered, $count );
		if ( is_wp_error( $html ) ) {
			return $html;
		}
		$id   = $args['id'] ?? 0;
		$post = $id ? LocalContent::post( $id, 'edit_post' ) : null;
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( $post && ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true )
			|| ( LocalContent::other_builder( $id, $post->post_content ) && ! preg_match( '/^\s*\[vc_row(?:[\s\]])/i', $post->post_content ) ) ) ) {
			return LocalPlugin::error( 'builder_conflict', __( 'This document belongs to another page builder.', 'dusk-ai-bridge' ), 409 );
		}
		$type   = $post ? $post->post_type : 'page';
		$status = $args['status'] ?? ( $post ? $post->post_status : 'draft' );
		$check  = LocalContent::publication( $type, $status, $post );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		return LocalSnapshots::write(
			$id,
			$args['revision'] ?? '',
			static function () use ( $args, $id, $type, $status, $html ): array|\WP_Error {
				$fields  = wp_slash(
					array(
						'ID'            => $id,
						'post_title'    => sanitize_text_field( $args['title'] ),
						'post_content'  => $html,
						'post_type'     => $type,
						'post_status'   => $status,
						'page_template' => '',
					)
				);
				$updated = $id ? wp_update_post( $fields, true ) : wp_insert_post( $fields, true );
				if ( is_wp_error( $updated ) ) {
					return $updated;
				}
				$saved = LocalContent::post( $updated, 'edit_post' );
				if ( is_wp_error( $saved ) ) {
					return LocalPlugin::error( 'save_failed', __( 'The document could not be saved.', 'dusk-ai-bridge' ), 500 );
				}
				update_post_meta( $updated, '_wpb_vc_js_status', 'true' );
				return LocalContent::summary( $saved ) + array( 'editor_url' => admin_url( 'post.php?post=' . $updated . '&action=edit' ) );
			}
		);
	}

	private static function serialize( array $nodes, array $allowed, array $registered, int &$count ): string|\WP_Error {
		$output = '';
		foreach ( $nodes as $node ) {
			$tag = is_array( $node ) ? ( $node['tag'] ?? null ) : null;
			if ( ! is_string( $tag ) || ! in_array( $tag, $allowed, true ) || ! isset( $registered[ $tag ] ) || ++$count > 500 ) {
				return self::invalid();
			}
			$attributes = $node['attributes'] ?? array();
			$children   = $node['children'] ?? array();
			$body       = $node['content'] ?? '';
			if ( ! is_array( $attributes ) || ! is_array( $children ) || ! is_string( $body ) || ( '' !== $body && 'vc_column_text' !== $tag ) ) {
				return self::invalid();
			}
			$metadata = array_column( (array) ( $registered[ $tag ]['params'] ?? array() ), 'param_name' );
			$opening  = '[' . $tag;
			foreach ( $attributes as $name => $value ) {
				if ( ! in_array( $name, self::PARAMS, true ) || ! in_array( $name, $metadata, true ) || ! is_scalar( $value )
					|| ! preg_match( '/^[A-Za-z0-9 _.,%#:\/-]{1,120}$/D', (string) $value ) ) {
					return self::invalid();
				}
				$opening .= ' ' . $name . '="' . (string) $value . '"';
			}
			if ( '' !== $body ) {
				$body = LocalContent::safe_markup( $body );
				if ( is_wp_error( $body ) ) {
					return $body;
				}
			}
			$nested = self::serialize( $children, self::STRUCTURE[ $tag ], $registered, $count );
			if ( is_wp_error( $nested ) ) {
				return $nested;
			}
			$output .= $opening . ']' . $body . $nested . '[/' . $tag . ']';
		}
		return $output;
	}

	private static function invalid(): \WP_Error {
		return LocalPlugin::error( 'wpbakery_structure', __( 'Use registered WPBakery rows, columns and supported elements with native parameters.', 'dusk-ai-bridge' ), 422 );
	}
}
