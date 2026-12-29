<?php
/**
 * Run with wp eval-file on a local fixture.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
$pressure = 'yes' === getenv( 'DUSK_RENDER_PRESSURE' );
$results  = array();
foreach ( ( $pressure ? array( 3000 ) : array( 30, 250, 1000, 3000 ) ) as $n ) {
	$doc = array(
		'version' => 1,
		'accent'  => '#654321',
		'rows'    => array(),
	);
	for ( $i = 0;$i < $n;$i++ ) {
		$doc['rows'][] = array(
			'id'     => 'row' . $i,
			'type'   => $i % 10 ? 'text' : 'stack',
			'text'   => 'Row ' . $i,
			'extra'  => '',
			'depth'  => $i % 10 ? 1 : 0,
			'size'   => 18,
			'tablet' => 16,
			'phone'  => 15,
			'space'  => 8,
			'show'   => 'all',
			'tone'   => 'plain',
			'align'  => 'start',
		);
	}
	$cycles = $pressure ? 103 : 23;
	for ( $i = 0;$i < $cycles;$i++ ) {
		$time = hrtime( true );
		if ( ! DuskBuilder\valid( $doc ) ) {
			WP_CLI::error( 'Invalid fixture' );
		}
		$html    = DuskBuilder\render_layout( $doc, 1 );
		$elapsed = ( hrtime( true ) - $time ) / 1000000;
		if ( substr_count( $html, 'class="db-item ' ) !== $n ) {
			WP_CLI::error( 'Missing element' );
		}
		if ( $i >= 3 ) {
			$results[ $n ][] = $pressure ? array( $elapsed, strlen( $html ), memory_get_usage(), hash( 'sha256', $html ) ) : array( $elapsed, strlen( $html ) );
		}
	}
}
WP_CLI::log( wp_json_encode( $results ) );
