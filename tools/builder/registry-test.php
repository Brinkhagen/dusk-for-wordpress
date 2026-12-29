<?php
/**
 * WP-CLI validation and rendering checks for every registered kind.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
$registry = json_decode( getenv( 'DUSK_KINDS' ), true );
if ( ! is_array( $registry ) || count( $registry ) < 90 || count( array_unique( $registry ) ) !== count( $registry ) ) {
	WP_CLI::error( 'Set DUSK_KINDS to the engine registry JSON.' );
}
$fixture_row = array(
	'id'     => 'fixture',
	'type'   => 'text',
	'text'   => '<script>fixture()</script>',
	'extra'  => '',
	'size'   => 18,
	'tablet' => 16,
	'phone'  => 14,
	'depth'  => 0,
	'align'  => 'start',
	'space'  => 8,
	'tone'   => 'plain',
	'show'   => 'all',
);
$document    = array(
	'version' => 1,
	'accent'  => '#635abc',
	'rows'    => array(),
);
foreach ( $registry as $widget_kind ) {
	$fixture_row['type']  = $widget_kind;
	$fixture_row['extra'] = match ( $widget_kind ) {
		'field'=>'sample', 'button'=>'/', 'countdown'=>'2030-01-01 10:00', 'stars'=>'3', 'counter'=>'520', 'accordion', 'tabs', 'slides', 'pricing', 'table'=>'Safe|<script>fixture()</script>', default=>'',
	};
	$document['rows'] = array( $fixture_row );
	if ( ! DuskBuilder\valid( $document ) ) {
		WP_CLI::error( 'Schema rejected ' . $widget_kind );
	}
	$markup = DuskBuilder\render_layout( $document, 1 );
	if ( ! str_contains( $markup, 'class="db-item db-' . $widget_kind . ' ' ) || str_contains( $markup, '<script>fixture()' ) ) {
		WP_CLI::error( 'Unsafe or missing element ' . $widget_kind );
	}
	WP_CLI::log( 'PASS ' . $widget_kind . ' schema / outer markup / script escaping' );
}
$fixture_row['type'] = 'grid';
$fixture_row['opts'] = array(
	'columns'       => 5,
	'tabletColumns' => 3,
	'phoneColumns'  => 2,
);
$document['rows']    = array( $fixture_row );
if ( ! DuskBuilder\valid( $document ) || ! str_contains( DuskBuilder\render_layout( $document, 1 ), '--db-cols:5;--db-tab-cols:3;--db-mob-cols:2' ) ) {
	WP_CLI::error( 'Grid dimensions' );
}
foreach ( array( array( 'sort' => 'invalid' ), array( 'limit' => 25 ), array( 'columns' => 0 ), array( 'phoneColumns' => 7 ), array( 'tabletColumns' => '2' ), array( 'duration' => false ), array( 'delay' => -1 ), array( 'steps' => 1 ) ) as $bad_options ) {
	$document['rows'][0]['opts'] = $bad_options;
	if ( DuskBuilder\valid( $document ) ) {
		WP_CLI::error( 'Accepted invalid options' );
	}
}
$fixture_row['type'] = 'text';
unset( $fixture_row['opts'] );
$document['rows'] = array();
for ( $i = 0;$i <= 3000;++$i ) {
	$fixture_row['id']  = 'fixture' . $i;
	$document['rows'][] = $fixture_row;
	if ( 2999 === $i && ! DuskBuilder\valid( $document ) ) {
		WP_CLI::error( 'At document limit' );
	}
}
if ( DuskBuilder\valid( $document ) ) {
	WP_CLI::error( 'Over document limit' );
}
WP_CLI::success( 'Grid CSS, eight invalid option sets and document boundary passed.' );
