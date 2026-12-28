<?php
/**
 * Document snapshots, revision checks, and recovery.
 *
 * @package Dusk_AI_Bridge
 */

namespace Dusk\Connect;

defined( 'ABSPATH' ) || exit;

/** Serializes writes to a document and retains its prior state for recovery. */
final class LocalSnapshots {
	private const META = array(
		'_elementor_data',
		'_elementor_edit_mode',
		'_elementor_template_type',
		'_elementor_page_settings',
		'_elementor_version',
		'_wp_page_template',
		'_wpb_vc_js_status',
		'_vc_post_settings',
	);

	public static function state( \WP_Post $post ): array {
		$meta = array();
		foreach ( self::META as $key ) {
			$meta[ $key ] = metadata_exists( 'post', $post->ID, $key ) ? get_post_meta( $post->ID, $key, true ) : null;
		}
		return array(
			'title'   => $post->post_title,
			'content' => $post->post_content,
			'excerpt' => $post->post_excerpt,
			'status'  => $post->post_status,
			'meta'    => $meta,
		);
	}

	public static function digest( \WP_Post $post ): string {
		return hash( 'sha256', (string) wp_json_encode( self::state( $post ) ) );
	}

	public static function write( int $id, string $revision, callable $work ): mixed {
		global $wpdb;
		if ( ! $id ) {
			return $work();
		}
		$key = 'dusk_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix . '|' . $id ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) {
			return LocalPlugin::error( 'write_busy', __( 'Another DUSK AI Bridge operation is editing this item.', 'dusk-ai-bridge' ), 409 );
		}
		try {
			clean_post_cache( $id );
			$post = LocalContent::post( $id, 'edit_post' );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			if ( ! preg_match( '/^[a-f0-9]{64}$/D', $revision ) || ! hash_equals( self::digest( $post ), $revision ) ) {
				return LocalPlugin::error( 'revision_conflict', __( 'Read the current revision before editing this item.', 'dusk-ai-bridge' ), 409 );
			}
			require_once ABSPATH . 'wp-admin/includes/post.php';
			if ( wp_check_post_lock( $id ) ) {
				return LocalPlugin::error( 'editor_active', __( 'The item is locked by another WordPress editor.', 'dusk-ai-bridge' ), 409 );
			}
			$snapshot = self::save( $post );
			if ( is_wp_error( $snapshot ) ) {
				return $snapshot;
			}
			$result = $work();
			if ( is_wp_error( $result ) ) {
				$data = (array) $result->get_error_data();
				$result->add_data( $data + array( 'snapshot_id' => $snapshot ) );
				return $result;
			}
			return $result + array( 'snapshot_id' => $snapshot );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	private static function save( \WP_Post $post ): string|\WP_Error {
		global $wpdb;
		$table   = CredentialStore::table( 'snapshots' );
		$payload = wp_json_encode( self::state( $post ) );
		if ( ! is_string( $payload ) || strlen( $payload ) > 4 * MB_IN_BYTES ) {
			return LocalPlugin::error( 'snapshot_size', __( 'The existing document is too large to back up safely.', 'dusk-ai-bridge' ), 413 );
		}
		$id = wp_generate_uuid4();
		$ok = $wpdb->insert(
			$table,
			array(
				'id'         => $id,
				'post_id'    => $post->ID,
				'payload'    => $payload,
				'digest'     => hash( 'sha256', $payload ),
				'created_at' => time(),
			)
		);
		if ( 1 !== $ok ) {
			return LocalPlugin::error( 'snapshot_unavailable', __( 'The backup could not be saved.', 'dusk-ai-bridge' ), 503 );
		}

		// The derived table bounds the work and preserves the ID returned to this caller.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE post_id = %d AND id <> %s AND id IN (
					SELECT expired.id FROM (SELECT id FROM %i WHERE post_id = %d ORDER BY created_at DESC, id DESC LIMIT 50 OFFSET 20) AS expired
				)',
				$table,
				$post->ID,
				$id,
				$table,
				$post->ID
			)
		);
		return $id;
	}

	public static function list( array $args ): array|\WP_Error {
		global $wpdb;
		$post = LocalContent::post( $args['id'], 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return array(
			'snapshots' => $wpdb->get_results(
				$wpdb->prepare( 'SELECT id, created_at, digest FROM %i WHERE post_id = %d ORDER BY created_at DESC LIMIT 20', CredentialStore::table( 'snapshots' ), $post->ID ),
				ARRAY_A
			),
		);
	}

	public static function restore( array $args ): array|\WP_Error {
		global $wpdb;
		$id      = $args['id'];
		$current = LocalContent::post( $id, 'edit_post' );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$record = $wpdb->get_row(
			$wpdb->prepare( 'SELECT payload, digest FROM %i WHERE id = %s AND post_id = %d', CredentialStore::table( 'snapshots' ), $args['snapshot_id'], $id ),
			ARRAY_A
		);
		if ( ! $record || ! hash_equals( $record['digest'], hash( 'sha256', $record['payload'] ) ) ) {
			return LocalPlugin::error( 'snapshot_missing', __( 'No verified backup matches this document.', 'dusk-ai-bridge' ), 404 );
		}
		$state = json_decode( $record['payload'], true );
		if ( ! is_array( $state )
			|| ! is_string( $state['status'] ?? null )
			|| ! is_string( $state['title'] ?? null )
			|| ! is_string( $state['content'] ?? null )
			|| ! is_string( $state['excerpt'] ?? null )
			|| ! is_array( $state['meta'] ?? null ) ) {
			return LocalPlugin::error( 'snapshot_missing', __( 'No verified backup matches this document.', 'dusk-ai-bridge' ), 404 );
		}
		$check = LocalContent::publication( $current->post_type, $state['status'], $current );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		return self::write(
			$id,
			$args['revision'],
			static function () use ( $id, $state ): array|\WP_Error {
				$result = wp_update_post(
					wp_slash(
						array(
							'ID'            => $id,
							'post_title'    => $state['title'],
							'post_content'  => $state['content'],
							'post_excerpt'  => $state['excerpt'],
							'post_status'   => $state['status'],
							'page_template' => '',
						)
					),
					true
				);
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				if ( $id !== $result ) {
					return LocalPlugin::error( 'restore_failed', __( 'WordPress refused the restore.', 'dusk-ai-bridge' ), 500 );
				}
				foreach ( self::META as $key ) {
					$value = $state['meta'][ $key ] ?? null;
					if ( null === $value ) {
						delete_post_meta( $id, $key );
					} else {
						update_post_meta( $id, $key, wp_slash( $value ) );
					}
				}
				// Elementor regenerates missing post CSS and element caches on its next native rendering.
				delete_post_meta( $id, '_elementor_css' );
				delete_post_meta( $id, '_elementor_element_cache' );
				$restored = get_post( $id );
				if ( ! $restored || wp_json_encode( self::state( $restored ) ) !== wp_json_encode( $state ) ) {
					return LocalPlugin::error( 'restore_incomplete', __( 'WordPress altered some backup data. Check the document before making further changes.', 'dusk-ai-bridge' ), 409 );
				}
				return array(
					'id'       => $id,
					'restored' => true,
					'revision' => self::digest( $restored ),
				);
			}
		);
	}
}
