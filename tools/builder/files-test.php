<?php
/**
 * Run after optional.mjs only on its disposable WordPress site.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
$address = 'tester@example.invalid';
$entries = DuskBuilder\sender_entries( $address, 1 );
$keys    = array_map( static fn( $key ) => 'dusk_private_file_' . $key, $entries );
if ( 3 !== count( $entries ) || 2 !== count( array_filter( array_map( 'get_option', $keys ) ) ) || array_intersect( $keys, array_keys( wp_load_alloptions() ) ) ) {
	WP_CLI::error( 'Unexpected attachment storage' );
}
$erase = apply_filters( 'wp_privacy_personal_data_erasers', array() )['dusk-inbox']['callback'];
$erase( $address );
if ( array_filter( array_map( 'get_option', $keys ) ) || DuskBuilder\sender_entries( $address, 1 ) ) {
	WP_CLI::error( 'Orphaned files' );
}
WP_CLI::log( 'PASS non-autoloaded private storage, privacy erasure removed messages and files' );
