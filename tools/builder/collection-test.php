<?php
/**
 * WP-CLI validation and rendering checks for every registered kind.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
wp_set_current_user( get_user_by( 'login', 'studio' )->ID );
$page_id     = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Tidal atlas',
	)
);
$destination = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Dune trail',
	)
);
$tracks      = array();
foreach ( array( 'skyblue', 'teal' ) as $color ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Two generated local files.
	$upload = wp_upload_bits( $color . '.webm', null, file_get_contents( getcwd() . '/' . $color . '.webm' ) );
	if ( $upload['error'] ) {
		WP_CLI::error( $upload['error'] );
	}
	$media_id = wp_insert_attachment(
		array(
			'post_title'     => $color,
			'post_mime_type' => 'video/webm',
			'post_status'    => 'inherit',
		),
		$upload['file'],
		$page_id
	);
	$tracks[] = $media_id . '|' . ucfirst( $color );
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
foreach ( array(
	'curve'      => 'Tidal atlas',
	'flip'       => 'What shapes a coastline?',
	'markup'     => '<strong onclick="bad()">Salt</strong><script>window.bad=true</script><img src=x onerror=bad()><a href="javascript:bad()">Stone</a>',
	'playlist'   => 'Two waters',
	'sharelinks' => 'Share this atlas',
	'readmore'   => 'Read the atlas',
) as $kind => $fixture_title ) {
	$fixture_row['type']  = $kind;
	$fixture_row['id']    = 'atlas' . $kind;
	$fixture_row['text']  = $fixture_title;
	$fixture_row['extra'] = match ( $kind ) {
		'flip' => 'Waves, wind and time.',
		'readmore' => 'post:' . $destination,
		'playlist' => implode( "\n", $tracks ) . "\n999999|Missing",
		default => '',
	};
	$document['rows'][] = $fixture_row;
}
$request = new WP_REST_Request( 'POST', '/dusk-builder/v1/pages/' . $page_id );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body(
	wp_json_encode(
		array(
			'op'  => 'publish',
			'doc' => $document,
			'rev' => 0,
		)
	)
);
if ( 200 !== rest_do_request( $request )->get_status() ) {
	WP_CLI::error( 'Publishing fixture' );
}
WP_CLI::log( $page_id );
