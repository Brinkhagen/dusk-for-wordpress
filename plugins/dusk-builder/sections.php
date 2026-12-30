<?php
/**
 * Site sections. Changes require a separate site-level grant.
 *
 * @package DuskBuilder
 */

namespace DuskBuilder;

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'dusk-builder/v1',
			'/sections/(?P<slot>header|footer|single|archive|search|error|product)',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return allowed( 'publish' ) && allowed( 'sections' ) && current_user_can( 'edit_theme_options' ) && current_user_can( 'publish_pages' );
				},
				'callback'            => __NAMESPACE__ . '\assign_section',
			)
		);
	}
);

/**
 * Pin a snapshot. Later page edits must not silently change every route.
 *
 * @param \WP_REST_Request $request Location, source page and rule.
 */
function assign_section( \WP_REST_Request $request ) {
	$input   = $request->get_json_params();
	$key     = 'dusk_builder_section_' . $request->get_url_params()['slot'];
	$scope   = $input['scope'] ?? '';
	$filters = $input['filters'] ?? array();
	if ( ! is_array( $filters ) || array_diff( array_keys( $filters ), array( 'include', 'exclude', 'categories', 'tags', 'authors', 'excludeAuthors', 'excludeCategories', 'excludeTags' ) ) ) {
		return problem( 400 );
	}
	foreach ( $filters as $csv ) {
		if ( ! is_string( $csv ) || strlen( $csv ) > 512 || ( '' !== $csv && ! preg_match( '/^[1-9][0-9]{0,9}(?: *, *[1-9][0-9]{0,9}){0,39}$/D', $csv ) ) ) {
			return problem( 400 );
		}
	}
	$slot = $request->get_url_params()['slot'];
	if ( ! in_array( $slot, array( 'header', 'footer' ), true ) && 'off' !== $scope && $scope !== $slot ) {
		return problem( 400 );
	}
	if ( 'off' === $scope ) {
		delete_option( $key );
		return ! get_option( $key ) ? array( 'ok' => true ) : problem( 500 );
	}
	$page = $input['page'] ?? null;
	if ( ! is_int( $page ) || ! editable( $page ) || ! public_source( $page ) || ! in_array( $scope, array( 'all', 'front', 'page', 'single', 'archive', 'search', 'error', 'product' ), true ) ) {
		return problem( 400 );
	}
	$state = get_option( 'dusk_builder_' . $page );
	if ( ! empty( $state['live']['rows'] ) && array_intersect( array_merge( NATIVE_SLOTS, array( 'contact' ) ), array_column( $state['live']['rows'], 'type' ) ) ) {
		return problem( 400 );
	}
	if ( ! isset( $state['live'] ) || ( $input['rev'] ?? null ) !== $state['rev'] || $state['draft'] !== $state['live'] || ! valid( $state['live'] ) ) {
		return problem( 409 );
	}
	$value = array(
		'page'    => $page,
		'scope'   => $scope,
		'filters' => $filters,
		'layout'  => $state['live'],
	);
	update_option( $key, $value, false );
	return get_option( $key ) === $value ? array( 'ok' => true ) : problem( 500 );
}

/**
 * Only visible, unprotected pages may serve as reusable sources.
 *
 * @param int $page Source ID.
 */
function public_source( int $page ): bool {
	return $page > 0 && 'page' === get_post_type( $page ) && 'publish' === get_post_status( $page ) && '' === get_post_field( 'post_password', $page );
}

/**
 * Project only the rule and page ID to the theme editor.
 *
 * @param string $slot Location.
 */
function section_info( string $slot ): array {
	$state = get_option( 'dusk_builder_section_' . $slot );
	return array(
		'page'    => $state['page'] ?? 0,
		'scope'   => $state['scope'] ?? 'off',
		'filters' => $state['filters'] ?? array(),
	);
}

/**
 * Use the theme's hooks without replacing its navigation or footer.
 *
 * @param string $slot Location.
 */
function section( string $slot ): void {
	if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$state = get_option( 'dusk_builder_section_' . $slot );
	if ( ! $state || ! public_source( $state['page'] ) || ! valid( $state['layout'] ) ) {
		return;
	}
	$match = match ( $state['scope'] ) {
		'front' => is_front_page(),
		'page' => is_page(),
		'single' => is_singular( 'post' ), 'product'=>is_singular( 'product' ),
		'archive' => is_archive() || is_home(),
		'search' => is_search(),
		'error' => is_404(),
		'all' => true,
		default => false,
	};
	if ( $match && matches_filters( $state['filters'] ?? array() ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Contextual escaping inside the same validated page renderer.
		echo render_layout( $state['layout'], $state['page'] );
	}
}

add_action(
	'wp_body_open',
	static function () {
		section( 'header' );
	}
);
add_action(
	'wp_footer',
	static function () {
		section( 'footer' );
	},
	5
);

add_shortcode(
	'dusk_layout',
	static function ( $attrs ) {
		$id = absint( $attrs['id'] ?? 0 );
		if ( ! public_source( $id ) ) {
			return '';
		}
		$layout = get_option( 'dusk_builder_' . $id )['live'] ?? null;
		return $layout && valid( $layout ) ? render_layout( $layout, $id ) : '';
	}
);

/** Select a verified snapshot for explicit public routes only. */
function route_layout(): ?array {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_embed() || is_preview() || is_trackback() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return null;
	}
	$slot = match ( true ) {
		is_404()=>'error',
		is_search()=>'search',
		is_singular( 'post' )=>'single',
		is_singular( 'product' ) && function_exists( 'wc_get_product' )=>'product',
		is_home() || is_category() || is_tag() || is_date() || is_author()=>'archive',
		default=>'',
	};
	if ( ! $slot || ( is_singular() && ( ! is_post_publicly_viewable( get_queried_object_id() ) || post_password_required() ) ) ) {
		return null;
	}
	$entry = get_option( 'dusk_builder_section_' . $slot );
	return $entry && matches_filters( $entry['filters'] ?? array() ) && public_source( $entry['page'] ) && valid( $entry['layout'] ) ? $entry : null;
}
add_filter(
	'template_include',
	static function ( $path ) {
		return route_layout() ? __DIR__ . '/route.php' : $path;
	},
	50
);

/**
 * Exclusions take precedence. Require all configured groups, any ID within a group.
 *
 * @param array $filters Stored numeric lists.
 */
function matches_filters( array $filters ): bool {
	if ( ! $filters ) {
		return true;
	}
	$id = is_singular() ? get_queried_object_id() : 0;
	foreach ( $filters as $key => $csv ) {
		if ( '' === $csv ) {
			continue;
		}
		$ids      = array_map( 'intval', explode( ',', $csv ) );
		$negative = in_array( $key, array( 'excludeAuthors', 'excludeCategories', 'excludeTags' ), true );
		$pass     = match ( $key ) {
			'authors', 'excludeAuthors'=>$id ? in_array( (int) get_post_field( 'post_author', $id ), $ids, true ) : is_author( $ids ),
			'include'=>in_array( $id, $ids, true ),
			'exclude'=> ! in_array( $id, $ids, true ),
			'categories', 'excludeCategories'=>$id ? has_category( $ids, $id ) : is_category( $ids ),
			'tags', 'excludeTags'=>$id ? has_tag( $ids, $id ) : is_tag( $ids ),
			default=>false,
		};
		if ( $negative === $pass ) {
			return false;
		}
	}
	return true;
}
