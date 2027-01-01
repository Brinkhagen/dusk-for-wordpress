<?php
/**
 * Concurrent policy update in an isolated WP-CLI process.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
wp_set_current_user( get_user_by( 'login', 'studio' )->ID );
$current = DuskBuilder\policy();
if ( ! getenv( 'DUSK_WRITER' ) ) {
	WP_CLI::log( $current['rev'] );
	return;
}
$current['rev'] = (int) getenv( 'DUSK_EXPECTED' );
$current['gap'] = (int) getenv( 'DUSK_WRITER' );
$request        = new WP_REST_Request( 'POST', '/dusk-builder/v1/policy' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( wp_json_encode( $current ) );
WP_CLI::log( rest_do_request( $request )->get_status() );
