<?php
/** Local animation bounds on a disposable site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
$layer = array( 'ty' => 1, 'sc' => '#1100cc', 'sw' => 30, 'sh' => 20, 'ip' => 0, 'op' => 60, 'ks' => array() );
$doc   = array( 'w' => 80, 'h' => 60, 'ip' => 0, 'op' => 60, 'fr' => 30, 'layers' => array( $layer ) );
if ( ! DuskBuilder\solid_animation( wp_json_encode( $doc ) ) ) {
	WP_CLI::error( 'Solid rejected' );
}
foreach ( array(
	array( 'assets' => array( array( 'p' => 'https://example.invalid/a.png' ) ) ),
	array( 'op' => 5000 ),
	array( 'fr' => 0 ),
	array( 'w' => 5000 ),
	array( 'layers' => array_fill( 0, 17, $layer ) ),
	array( 'layers' => array( array( 'ty' => 4 ) + $layer ) ),
	array( 'layers' => array( array( 'sc' => 'not a color' ) + $layer ) ),
	array( 'layers' => array( array( 'ks' => array( 'p' => array( 'x' => 'expression', 'k' => array( 0, 0 ) ) ) ) + $layer ) ),
	array( 'layers' => array( array( 'ks' => array( 'r' => array( 'a' => 1, 'k' => array_fill( 0, 2, array( 't' => 1, 's' => array( 2 ) ) ) ) ) ) + $layer ) ),
) as $invalid ) {
	if ( null !== DuskBuilder\solid_animation( wp_json_encode( $invalid + $doc ) ) ) {
		WP_CLI::error( 'Unsupported animation accepted' );
	}
}
WP_CLI::log( 'PASS static solid and nine invalid animation cases including assets, timing, expressions and layer limits' );
