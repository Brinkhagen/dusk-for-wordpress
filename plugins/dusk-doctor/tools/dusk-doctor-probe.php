<?php
/** Optional must-use helper for one authenticated AJAX request.
 *
 * @package DuskDoctor
 */

defined( 'ABSPATH' ) || exit;

if ( wp_doing_ajax() && ! is_multisite() && 'production' !== wp_get_environment_type() ) {
	add_filter( 'option_active_plugins', 'dusk_doctor_filter_probe', PHP_INT_MAX );
}

function dusk_doctor_filter_probe( $plugins ) {
	if ( ! defined( 'WP_ADMIN' ) || ! WP_ADMIN || 'admin-ajax.php' !== basename( $_SERVER['SCRIPT_NAME'] ?? '' ) ) {
		return $plugins;
	}
	if ( ! defined( 'LOGGED_IN_COOKIE' ) || empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) || ! is_string( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
		return $plugins;
	}
	// The one-use ticket binds the raw session cookie before WP authentication loads.
	if ( 'dusk_doctor_probe' !== ( $_POST['action'] ?? '' ) || ! empty( $_GET ) || ! isset( $_POST['ticket'] ) || ! is_string( $_POST['ticket'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $_POST['ticket'] ) ) {
		return $plugins;
	}
	if ( ! in_array( 'dusk-doctor/dusk-doctor.php', $plugins, true ) || did_action( 'plugins_loaded' ) ) {
		return $plugins;
	}
	if ( array_diff( array_keys( $_POST ), array( 'action', 'ticket', '_ajax_nonce' ) ) ) {
		return $plugins;
	}
	$key   = 'dusk_doctor_' . hash( 'sha256', $_POST['ticket'] );
	$grant = get_transient( $key );
	if ( ! $grant || ! hash_equals( $grant['session'], hash( 'sha256', $_COOKIE[ LOGGED_IN_COOKIE ] ) ) || ! delete_transient( $key ) ) {
		return $plugins;
	}
	remove_filter( 'option_active_plugins', 'dusk_doctor_filter_probe', PHP_INT_MAX );
	$loaded = array_values( array_diff( $plugins, $grant['skip'] ) );
	define( 'DUSK_DOCTOR_PROBE', $loaded );
	return $loaded;
}
