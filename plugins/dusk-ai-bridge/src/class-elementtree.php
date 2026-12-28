<?php
/**
 * Revision-aware edits to the native Elementor element tree.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

final class ElementTree {
	public static function kit(): array|\WP_Error {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! current_user_can( 'edit_theme_options' ) ) {
			return LocalPlugin::error( 'kit_unavailable', __( 'Elementor kit access requires theme permissions.', 'dusk-ai-bridge' ), 403 );
		}
		$elementor = \Elementor\Plugin::$instance;
		$kit       = $elementor->kits_manager->get_active_kit();
		if ( ! $kit ) {
			return LocalPlugin::error( 'kit_missing', __( 'The current site has no active Elementor kit.', 'dusk-ai-bridge' ), 404 );
		}
		$keys = array_flip( array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography', 'active_breakpoints' ) );
		return array(
			'id'          => $kit->get_id(),
			'globals'     => array_intersect_key( $kit->get_settings(), $keys ),
			'breakpoints' => $elementor->breakpoints->get_breakpoints_config(),
		);
	}

	public static function edit( array $args ): array|\WP_Error {
		$post = LocalContent::post( $args['id'], 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! hash_equals( LocalSnapshots::digest( $post ), $args['revision'] ) ) {
			return LocalPlugin::error( 'revision_conflict', __( 'Read the current revision before editing this item.', 'dusk-ai-bridge' ), 409 );
		}
		$tree = Legacy::read_elementor( array( 'id' => $post->ID ) );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$elements = $tree['elements'];
		if ( ! is_array( $elements ) || 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			return self::invalid();
		}
		$operation  = $args['action'];
		$source     = $args['element_id'] ?? '';
		$parent_id  = $args['parent_id'] ?? '';
		$position   = $args['position'] ?? null;
		$created_id = '';

		if ( 'update_settings' === $operation ) {
			if ( ! isset( $args['settings'] ) || ! self::update( $elements, $source, $args['settings'] ) ) {
				return self::invalid();
			}
		} else {
			$node = 'insert' === $operation ? ( $args['element'] ?? null ) : self::find( $elements, $source, in_array( $operation, array( 'move', 'remove' ), true ) );
			if ( ! is_array( $node ) ) {
				return self::invalid();
			}
			if ( 'duplicate' === $operation ) {
				self::assign_ids( $node );
				$created_id = $node['id'];
			}
			if ( 'remove' !== $operation && ! self::insert( $elements, $parent_id, $node, $position ) ) {
				return self::invalid();
			}
		}

		$result = Legacy::save_tree(
			array(
				'id'       => $post->ID,
				'revision' => $args['revision'],
				'data'     => $elements,
			)
		);
		return is_array( $result ) && $created_id ? $result + array( 'new_element_id' => $created_id ) : $result;
	}

	private static function find( array &$elements, string $id, bool $take ): ?array {
		foreach ( $elements as $index => &$node ) {
			if ( ( $node['id'] ?? null ) === $id ) {
				$found = $node;
				if ( $take ) {
					array_splice( $elements, $index, 1 );
				}
				return $found;
			}
			if ( ! empty( $node['elements'] ) ) {
				$found = self::find( $node['elements'], $id, $take );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	private static function update( array &$elements, string $id, array $settings ): bool {
		foreach ( $elements as &$node ) {
			if ( ( $node['id'] ?? null ) === $id ) {
				$node['settings'] = array_replace( (array) ( $node['settings'] ?? array() ), $settings );
				return true;
			}
			if ( ! empty( $node['elements'] ) && self::update( $node['elements'], $id, $settings ) ) {
				return true;
			}
		}
		return false;
	}

	private static function insert( array &$elements, string $parent_id, array $node, ?int $position ): bool {
		if ( '' === $parent_id ) {
			array_splice( $elements, $position ?? count( $elements ), 0, array( $node ) );
			return true;
		}
		foreach ( $elements as &$candidate ) {
			if ( ( $candidate['id'] ?? null ) === $parent_id ) {
				$candidate['elements'] ??= array();
				return self::insert( $candidate['elements'], '', $node, $position );
			}
			if ( ! empty( $candidate['elements'] ) && self::insert( $candidate['elements'], $parent_id, $node, $position ) ) {
				return true;
			}
		}
		return false;
	}

	private static function assign_ids( array &$node ): void {
		$node['id']         = substr( bin2hex( random_bytes( 5 ) ), 0, 7 );
		$node['elements'] ??= array();
		foreach ( $node['elements'] as &$child ) {
			self::assign_ids( $child );
		}
	}

	private static function invalid(): \WP_Error {
		return LocalPlugin::error( 'element_operation_invalid', __( 'The selected Elementor element, destination or settings are invalid.', 'dusk-ai-bridge' ), 422 );
	}
}
