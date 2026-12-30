<?php
/**
 * Concurrent draft update in an isolated WP-CLI process.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
wp_set_current_user( get_user_by( 'login', 'studio' )->ID );
$fixture_page = (int) getenv( 'PAGE' );
$key          = 'dusk_builder_' . $fixture_page;
if ( ! getenv( 'DUSK_WRITER' ) ) {
	WP_CLI::log( wp_json_encode( get_option( $key, null ) ) );
	return;
}
$writer  = getenv( 'DUSK_WRITER' );
$rev     = (int) getenv( 'DUSK_EXPECTED' );
$barrier = getenv( 'DUSK_BARRIER' );
if ( ! $fixture_page || ! is_dir( $barrier ) || ! in_array( $writer, array( '10', '11', '12', '13' ), true ) ) {
	exit( 1 );
}
$hook = ( $rev ? 'option_' : 'default_option_' ) . $key;
add_filter(
	$hook,
	static function ( $value ) use ( $writer, $barrier ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Local process barrier in a temporary test directory.
		touch( $barrier . '/' . $writer );
		$end = time() + 15;
		while ( true ) {
			if ( 4 === count( glob( $barrier . '/*' ) ) ) {
				break;
			}
			if ( time() >= $end ) {
				WP_CLI::error( 'Barrier timed out.' );
			}
			usleep( 10000 );
		}
		return $value;
	}
);
$payload = array(
	'op'  => 'draft',
	'rev' => $rev,
	'doc' => array(
		'version' => 1,
		'accent'  => '#1122' . $writer,
		'rows'    => array(),
	),
);
$request = new WP_REST_Request( 'POST', '/dusk-builder/v1/pages/' . $fixture_page );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( wp_json_encode( $payload ) );
WP_CLI::log( rest_do_request( $request )->get_status() );
