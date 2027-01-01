<?php
/** Seed an empty disposable local inbox. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || get_posts( array( 'post_type' => DuskBuilder\INBOX_TYPE, 'post_status' => 'private' ) ) ) {
	exit( 1 );
}
for ( $i = 1; $i <= 23; ++$i ) {
	$address = "case$i@example.invalid";
	$file    = $i <= 21 ? array( 'ext' => 'pdf', 'data' => base64_encode( 'fixture' ) ) : array();
	if ( ! DuskBuilder\save_message( $address, "Body $i", $file ) ) {
		WP_CLI::error( 'Fixture insertion failed.' );
	}
	if ( $i >= 22 ) {
		update_post_meta( DuskBuilder\sender_entries( $address, 1 )[0], '_dusk_read', 23 === $i ? '1' : '0' );
	}
}
