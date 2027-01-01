<?php
/**
 * Page repository and private REST API.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Page-level access.
 *
 * @param int $id Page ID.
 */
function editable( int $id ): bool {
	return allowed( 'edit' ) && $id > 0 && 'page' === get_post_type( $id ) && ! in_array( get_post_status( $id ), array( 'trash', 'auto-draft' ), true ) && current_user_can( 'edit_pages' ) && current_user_can( 'edit_post', $id );
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'dusk-builder/v1',
			'/pages/(?P<id>[1-9][0-9]*)',
			array(
				'methods'             => 'GET, POST',
				'permission_callback' => static function ( $request ) {
					return editable( (int) $request->get_url_params()['id'] );
				},
				'callback'            => __NAMESPACE__ . '\handle',
			)
		);
	}
);

/**
 * Return typed errors to the editor.
 *
 * @param int $status HTTP error status.
 */
function problem( int $status ): \WP_Error {
	return new \WP_Error( 'dusk_builder_' . $status, __( 'The layout could not be processed.', 'dusk-builder' ), array( 'status' => $status ) );
}

/**
 * Store one bounded aggregate. A stale base cannot overwrite a newer draft or publication.
 *
 * @param \WP_REST_Request $request Page operation.
 */
function handle( \WP_REST_Request $request ) {
	global $wpdb;
	$op       = '';
	$id       = (int) $request->get_url_params()['id'];
	$key      = 'dusk_builder_' . $id;
	$previous = get_option( $key, null );
	$state    = $previous ?? array(
		'rev'     => 0,
		'draft'   => null,
		'live'    => null,
		'history' => array(),
	);
	if ( 'POST' === $request->get_method() ) {
		if ( strlen( $request->get_body() ) > 1048576 ) {
			return problem( 413 );
		}
		$input = $request->get_json_params();
		$op    = $input['op'] ?? '';
		if ( ! in_array( $op, array( 'draft', 'preview', 'publish', 'detach' ), true ) || ! valid( $input['doc'] ?? null ) ) {
			return problem( 400 );
		}
		$doc = $input['doc'];
		if ( 'preview' === $op ) {
			return new \WP_REST_Response( array( 'html' => render_layout( $doc, $id ) ), 200, array( 'Cache-Control' => 'private, no-store' ) );
		}
		if ( ! allowed( 'save' ) ) {
			return problem( 403 );
		}
		if ( 'detach' === $op && ! allowed( 'detach' ) ) {
			return problem( 403 );
		}
		if ( 'draft' !== $op && ( ! current_user_can( 'publish_pages' ) || ! allowed( 'publish' ) ) ) {
			return problem( 403 );
		}
		if ( ( $input['rev'] ?? null ) !== $state['rev'] ) {
			return problem( 409 );
		}
		if ( 'publish' === $op && ! compatible_store_page( $doc, $id ) ) {
			return problem( 422 );
		}
		$state['draft'] = $doc;
		++$state['rev'];
		if ( 'draft' !== $op ) {
			if ( $state['live'] ) {
				array_unshift(
					$state['history'],
					array(
						'time' => time(),
						'doc'  => $state['live'],
					)
				);
				$state['history'] = array_slice( $state['history'], 0, 3 );
			}
			$state['live'] = 'publish' === $op ? $doc : null;
		}
		if ( null === $previous ) {
			// A simultaneous first save can win the unique key. Check the stored record below.
			$suppressed = $wpdb->suppress_errors();
			try {
		 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Unique insert only. add_option can overwrite a concurrent winner.
				$changed = $wpdb->insert(
					$wpdb->options,
					array(
						'option_name'  => $key,
						'option_value' => maybe_serialize( $state ),
						'autoload'     => 'off',
					)
				);
			} finally {
				$wpdb->suppress_errors( $suppressed );
			}
			wp_cache_delete( 'notoptions', 'options' );
		} else {
	 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic comparison unavailable in update_option. Evict below.
			$changed = $wpdb->update(
				$wpdb->options,
				array( 'option_value' => maybe_serialize( $state ) ),
				array(
					'option_name'  => $key,
					'option_value' => maybe_serialize( $previous ),
				)
			);
		}
		wp_cache_delete( $key, 'options' );
		if ( 1 !== $changed ) {
			if ( null === $previous && null !== get_option( $key, null ) ) {
				return problem( 409 );
			}
			return problem( false === $changed ? 500 : 409 );
		}
		if ( 'draft' !== $op ) {
			clean_post_cache( $id );
			do_action( 'dusk_builder_published', $id, $state['rev'], $op );
		}
	}
	$state['attached'] = null !== $state['live'];
	unset( $state['live'] );
	if ( 'POST' === $request->get_method() ) {
		unset( $state['draft'] );
		if ( 'draft' === $op ) {
			unset( $state['history'] );
		}
	}
	return new \WP_REST_Response( $state, 200, array( 'Cache-Control' => 'private, no-store' ) );
}
