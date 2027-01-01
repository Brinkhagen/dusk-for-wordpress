<?php
/** Local provider boundaries for synthetic data. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
foreach ( array(
	'googlemap' => 'https://www.google.com/maps/embed?pb=!1m2!2d8.5',
	'fbpage'    => 'https://www.facebook.com/Example',
	'fbpost'    => 'https://www.facebook.com/Example/posts/123',
	'fbvideo'   => 'https://www.facebook.com/Example/videos/456',
) as $kind => $destination ) {
	$row = array( 'type' => $kind, 'text' => '<em>Sample</em>', 'extra' => $destination );
	$html = DuskBuilder\extension_markup( $row, 0 );
	if ( ! str_contains( $html, 'data-db-embed=' ) || str_contains( $html, '<iframe' ) || str_contains( $html, '<em>' ) ) {
		WP_CLI::error( $kind );
	}
	foreach ( array( 'http://example.invalid/', $destination . '&key=private', $destination . '#fragment', str_replace( '.com/', '.com.invalid/', $destination ), $destination . '"', 'javascript:void(0)', '<iframe>', $destination . "\n" ) as $bad ) {
		$row['extra'] = $bad;
		if ( DuskBuilder\extension_valid( $row ) || '' !== DuskBuilder\extension_markup( $row, 0 ) ) {
			WP_CLI::error( 'Unexpected destination accepted' );
		}
	}
}
WP_CLI::log( 'PASS four inert provider controls, escaped title and 32 rejected destinations' );
