<?php
/**
 * Local WP-CLI privacy checks against a disposable lab site.
 *
 * @package DuskBuilder
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'DUSK_BUILDER_LAB' ) || ! DUSK_BUILDER_LAB || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
$check   = static function ( $ok, $name ) {
	if ( ! $ok ) {
		WP_CLI::error( $name );
	}
	WP_CLI::log( 'PASS ' . $name );
};
$address = wp_generate_uuid4() . '@example.invalid';
$other   = wp_generate_uuid4() . '@example.invalid';
$check( DuskBuilder\save_message( $address, 'One' ) && DuskBuilder\save_message( $other, 'Two' ), 'two senders' );
$export = apply_filters( 'wp_privacy_personal_data_exporters', array() )['dusk-inbox']['callback'];
$erase  = apply_filters( 'wp_privacy_personal_data_erasers', array() )['dusk-inbox']['callback'];
$data   = $export( $address );
$check( $data['done'] && 1 === count( $data['data'] ) && 'One' === $data['data'][0]['data'][0]['value'], 'sender export isolation' );
$second = DuskBuilder\sender_entries( $other, 1 )[0];
$check( ! is_post_publicly_viewable( $second ) && ! current_user_can( 'read_post', $second ), 'not publicly readable' );
$reader = wp_create_user( wp_generate_uuid4(), wp_generate_password() );
wp_set_current_user( $reader );
$check( ! current_user_can( 'read_post', $second ) && ! current_user_can( 'delete_post', $second ), 'subscriber denied' );
wp_set_current_user( 0 );
$result = $erase( $address );
$check( $result['done'] && $result['items_removed'] && ! $result['items_retained'] && empty( $export( $address )['data'] ) && ! empty( $export( $other )['data'] ), 'selective erasure' );
$past = gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS );
wp_update_post(
	array(
		'ID'            => $second,
		'post_date'     => $past,
		'post_date_gmt' => $past,
	)
);
$check( (bool) wp_next_scheduled( 'dusk_builder_expire_messages' ), 'scheduled cleanup' );
do_action( 'dusk_builder_expire_messages' );
$check( ! get_post( $second ), 'expired message purged' );
