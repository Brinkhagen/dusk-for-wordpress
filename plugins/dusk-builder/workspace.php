<?php
/**
 * Site design, access policy and private local library.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

/** Site controls may restrict, never extend, core grants. */
function policy(): array {
	return get_option(
		'dusk_builder_policy',
		array(
			'rev'    => 0,
			'color'  => '#6542cf',
			'radius' => 8,
			'gap'    => 16,
			'roles'  => array(),
		)
	);
}

/**
 * Resolve the most restrictive policy of a multi-role account.
 *
 * @param string $operation Operation key.
 */
function allowed( string $operation ): bool {
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	$rules = policy()['roles'];
	foreach ( wp_get_current_user()->roles as $role ) {
		$rule = $rules[ $role ] ?? 'native';
		if ( 'off' === $rule || ( 'draft' === $rule && 'edit' !== $operation ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Compare against the revision visible to the administrator.
 *
 * @param \WP_REST_Request $request Proposed settings.
 */
function configure( \WP_REST_Request $request ) {
	$value = $request->get_json_params();
	$old   = policy();
	if ( ( $value['rev'] ?? null ) !== $old['rev'] ) {
		return problem( 409 );
	}
	if ( ! is_string( $value['color'] ?? null ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $value['color'] ) || ! is_array( $value['roles'] ?? null ) ) {
		return problem( 400 );
	}
	if ( ! in_array( $value['font'] ?? 'inherit', array( 'inherit', 'serif', 'system-ui', 'monospace' ), true ) ) {
		return problem( 400 );
	}
	foreach ( array( 'radius', 'gap' ) as $field ) {
		if ( ! is_int( $value[ $field ] ?? null ) || $value[ $field ] < 0 || $value[ $field ] > 64 ) {
			return problem( 400 );
		}
	}
	foreach ( $value['roles'] as $role => $rule ) {
		if ( ! get_role( $role ) || ! in_array( $rule, array( 'native', 'draft', 'off' ), true ) ) {
			return problem( 400 );
		}
	}
	$next = array(
		'rev'    => $old['rev'] + 1,
		'color'  => $value['color'],
		'font'   => $value['font'] ?? 'inherit',
		'gap'    => $value['gap'],
		'radius' => $value['radius'],
		'roles'  => $value['roles'],
	);
	return update_option( 'dusk_builder_policy', $next, false ) ? $next : problem( 500 );
}

/** Per-blog, per-account snapshots. Never exposed as public shortcodes. */
function library_key(): string {
	return 'dusk_builder_library_' . get_current_user_id();
}

/**
 * Return a bounded index. Load full documents only on demand.
 *
 * @param \WP_REST_Request $request Library command.
 */
function library( \WP_REST_Request $request ) {
	$key   = library_key();
	$items = get_option( $key, array() );
	$input = $request->get_json_params();
	$id    = $input['id'] ?? '';
	if ( 'POST' === $request->get_method() ) {
		if ( ! is_string( $id ) || strlen( $request->get_body() ) > 1048576 ) {
			return problem( 400 );
		}
		switch ( $input['action'] ?? '' ) {
			case 'read':
				if ( ! isset( $items[ $id ] ) || ! valid( $items[ $id ]['doc'] ) ) {
					return problem( 404 );
				}
				return new \WP_REST_Response( $items[ $id ]['doc'], 200, array( 'Cache-Control' => 'private, no-store' ) );
			case 'remove':
				if ( ! isset( $items[ $id ] ) ) {
					return problem( 404 );
				}
				unset( $items[ $id ] );
				break;
			case 'store':
					$name = is_string( $input['name'] ?? null ) ? sanitize_text_field( $input['name'] ) : '';
				if ( '' === $name || strlen( $name ) > 150 || count( $items ) >= 30 || ! valid( $input['doc'] ?? null ) || empty( $input['doc']['rows'] ) ) {
					return problem( 400 );
				}
				$items[ wp_generate_uuid4() ] = array(
					'name' => $name,
					'doc'  => $input['doc'],
				);
				if ( strlen( wp_json_encode( $items ) ) > 2097152 ) {
					return problem( 413 );
				}
				break;
			default:
				return problem( 400 );
		}
		if ( ! update_option( $key, $items, false ) ) {
			return problem( 500 );
		}
	}
	$index = array();
	foreach ( $items as $uuid => $item ) {
		$index[] = array(
			'id'    => $uuid,
			'name'  => $item['name'],
			'count' => count( $item['doc']['rows'] ),
		);
	}
	return new \WP_REST_Response( $index, 200, array( 'Cache-Control' => 'private, no-store' ) );
}
add_action(
	'deleted_user',
	static function ( $id ) {
		delete_option( 'dusk_builder_library_' . $id );
	}
);
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'dusk-builder/v1',
			'/library',
			array(
				'methods'             => 'GET, POST',
				'callback'            => __NAMESPACE__ . '\library',
				'permission_callback' => static function () {
					return current_user_can( 'edit_pages' ) && allowed( 'edit' );
				},
			)
		);
		register_rest_route(
			'dusk-builder/v1',
			'/policy',
			array(
				'methods'             => 'POST',
				'callback'            => __NAMESPACE__ . '\configure',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}
);

/**
 * Return only a reusable public snapshot.
 *
 * @param int    $source Page ID.
 * @param string $revision Frozen version key, or blank for live.
 */
function component_layout( int $source, string $revision = '' ): ?array {
	if ( ! public_source( $source ) ) {
		return null;
	}
	$layout = get_option( 'dusk_builder_' . $source )['live'] ?? null;
	if ( '' !== $revision ) {
		if ( ! $layout || ! preg_match( '/^[a-f0-9]{64}$/D', $revision ) ) {
			return null;
		}
		$layout = get_post_meta( $source, '_dusk_component_' . $revision, true );
	}
	if ( ! $layout || ! valid( $layout ) || empty( $layout['rows'] ) || count( $layout['rows'] ) > 150 || array_intersect( array_column( $layout['rows'], 'type' ), array_merge( NATIVE_SLOTS, array( 'component', 'contact', 'results' ) ) ) ) {
		return null;
	}
	return $layout;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'dusk-builder/v1',
			'/components/(?P<source>[1-9][0-9]*)',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function ( $request ) {
					return editable( (int) $request->get_url_params()['source'] );
				},
				'callback'            => static function ( $request ) {
					$revision = $request->get_param( 'version' ) ?? '';
					if ( ! is_string( $revision ) ) {
						return problem( 400 );
					}
					$layout = component_layout( (int) $request->get_url_params()['source'], $revision );
					return $layout ? new \WP_REST_Response( $layout, 200, array( 'Cache-Control' => 'private, no-store' ) ) : problem( 404 );
				},
			)
		);
	}
);

/** Freeze only the published source. Clients never supply snapshot content. */
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'dusk-builder/v1',
			'/components/(?P<source>[1-9][0-9]*)/versions',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function ( $request ) {
					return current_user_can( 'publish_pages' ) && allowed( 'publish' ) && editable( (int) $request->get_url_params()['source'] );
				},
				'callback'            => static function ( $request ) {
					$source = (int) $request->get_url_params()['source'];
					$layout = component_layout( $source );
					if ( ! $layout ) {
						return problem( 404 );
					}
					$revision = hash( 'sha256', wp_json_encode( $layout ) );
					$key = '_dusk_component_' . $revision;
					if ( ! metadata_exists( 'post', $source, $key ) ) {
						add_post_meta( $source, $key, wp_slash( $layout ), true );
					}
					if ( get_post_meta( $source, $key, true ) !== $layout ) {
						return problem( 500 );
					}
					return new \WP_REST_Response( array( 'version' => $revision ), 200, array( 'Cache-Control' => 'private, no-store' ) );
				},
			)
		);
	}
);
