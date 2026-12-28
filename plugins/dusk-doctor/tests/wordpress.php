<?php
/** Run with wp eval-file on a disposable site only.
 *
 * @package DuskDoctor
 */

defined( 'WP_CLI' ) && WP_CLI && 'local' === wp_get_environment_type() && 'yes' === getenv( 'DOCTOR_DISPOSABLE' ) || exit( 1 );

function dusk_doctor_expect( $condition, $scenario ) {
	if ( ! $condition ) {
		WP_CLI::error( $scenario );
	}
	WP_CLI::log( 'PASS ' . $scenario );
}

global $wpdb;
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'dusk_doctor' ) );
dusk_doctor_expect( wp_next_scheduled( 'dusk_doctor_tick' ), 'Activation schedules maintenance' );
dusk_doctor_expect( 13 === count( Dusk\Doctor\checks() ), 'Health report' );
wp_set_current_user( 0 );
$request = new WP_REST_Request( 'GET', '/dusk-doctor/v1/report' );
dusk_doctor_expect( 401 === rest_do_request( $request )->get_status(), 'Anonymous REST denied' );
$member = username_exists( 'doctor-reader' );
if ( ! $member ) {
	$member = wp_create_user( 'doctor-reader', wp_generate_password( 32 ) );
}
wp_set_current_user( $member );
dusk_doctor_expect( 403 === rest_do_request( $request )->get_status(), 'Subscriber denied' );
wp_set_current_user( 1 );
dusk_doctor_expect( 200 === rest_do_request( $request )->get_status(), 'Admin REST allowed' );
$secret   = 'synthetic-private-value';
$previous = error_reporting( E_ALL );
trigger_error( $secret, E_USER_WARNING );
trigger_error( $secret, E_USER_NOTICE );
error_reporting( $previous );
add_action(
	'dusk_doctor_sample',
	static function () use ( $wpdb ) {
		for ( $i = 1; $i <= 6; $i++ ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT %d', $i ) );
		}
		$wpdb->get_var( 'SELECT 6' );
		$wpdb->get_var( 'SELECT * FROM dusk_doctor_missing_fixture' );
	}
);
$summary = Dusk\Doctor\sample();
dusk_doctor_expect( $summary['patterns'] >= 1 && $summary['duplicates'] >= 1, 'Profile aggregation' );
$events = Dusk\Doctor\events();
foreach ( array( 'warning', 'notice', 'pattern', 'duplicate', 'database', 'queries', 'elapsed' ) as $expected ) {
	dusk_doctor_expect( in_array( $expected, array_column( $events, 'kind' ), true ), $expected );
}
dusk_doctor_expect( ! str_contains( wp_json_encode( $events ), $secret ) && ! str_contains( wp_json_encode( $events ), 'SELECT' ), 'No messages or SQL in event records' );
$code = 200;
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) use ( &$code ) {
		return array(
			'response' => array( 'code' => $code ),
			'body'     => str_contains( $url, 'types' ) ? '{"post":{}}' : '<html></html>',
		);
	},
	10,
	3
);
Dusk\Doctor\baseline();
Dusk\Doctor\compare();
dusk_doctor_expect( 'passed' === Dusk\Doctor\events()[0]['kind'], 'Successful response pair' );
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
$core = new Core_Upgrader( new Automatic_Upgrader_Skin() );
dusk_doctor_expect( false === apply_filters( 'upgrader_pre_download', false, 'local', $core, array() ), 'Core download hook' );
dusk_doctor_expect( (bool) wp_next_scheduled( 'dusk_doctor_compare' ), 'Core comparison scheduled' );
Dusk\Doctor\outstanding(
	array(
		'type'   => 'core',
		'action' => 'update',
	),
	false
);
$code = 503;
Dusk\Doctor\compare();
dusk_doctor_expect( 'failed' === Dusk\Doctor\events()[0]['kind'], 'HTTP regression' );
$error = new WP_Error( 'fixture', $secret );
dusk_doctor_expect( apply_filters( 'upgrader_install_package_result', $error, array( 'type' => 'plugin' ) ) === $error, 'Failed installer preserves WP_Error' );
$sent = 0;
add_filter(
	'pre_wp_mail',
	static function ( $result, $mail ) use ( &$sent, $secret ) {
		++$sent;
		dusk_doctor_expect( ! str_contains( $mail['message'], $secret ), 'Digest privacy' );
		return true;
	},
	10,
	2
);
delete_option( 'dusk_doctor_mail' );
update_option( 'dusk_doctor_settings', array( 'level' => 2 ) );
Dusk\Doctor\maintain();
Dusk\Doctor\maintain();
dusk_doctor_expect( 1 === $sent, 'Email throttle' );
delete_option( 'dusk_doctor_settings' );
$start = microtime( true );
for ( $i = 0; $i < 10000; ++$i ) {
	Dusk\Doctor\record( 'notice', 'load-fixture' );
}
dusk_doctor_expect( count( Dusk\Doctor\events() ) <= count( $events ) + 40, 'Request budget' );
$before_fatal = count( Dusk\Doctor\events() );
for ( $i = 0; $i < 100; ++$i ) {
	Dusk\Doctor\record( 'fatal', 'budget-test' );
}
dusk_doctor_expect( count( Dusk\Doctor\events() ) === $before_fatal + 1, 'Bounded fatal reserve' );
WP_CLI::log( '10000 record attempts in ms: ' . round( 1000 * ( microtime( true ) - $start ) ) );
