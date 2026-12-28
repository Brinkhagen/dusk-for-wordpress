<?php
/** Optional must-use helper. Never changes the stored active list or theme.
 *
 * @package DuskDoctor
 */

defined( 'ABSPATH' ) || exit;

if ( wp_doing_ajax() && ! is_multisite() && 'production' !== wp_get_environment_type() ) {
	add_filter( 'option_active_plugins', 'dusk_doctor_filter_probe', PHP_INT_MAX );
}

/**
 * Redeem a login-bound test grant before ordinary plugins are included.
 *
 * @param array $plugins Original active plugin list.
 * @return array
 */
function dusk_doctor_filter_probe( $plugins ) {
	if ( ! defined( 'LOGGED_IN_COOKIE' ) || ! defined( 'WP_ADMIN' ) || ! WP_ADMIN || did_action( 'plugins_loaded' ) || ! in_array( 'dusk-doctor/dusk-doctor.php', $plugins, true ) ) {
		return $plugins;
	}
	// Core authentication is not yet available. Accept only the exact grant redemption request.
	$fields = (array) filter_input_array( INPUT_POST, FILTER_UNSAFE_RAW );
	if ( 3 !== count( $fields ) || 'dusk_doctor_probe' !== ( $fields['action'] ?? '' ) || filter_input_array( INPUT_GET ) || 'admin-ajax.php' !== basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ?? '' ) ) ) ) {
		return $plugins;
	}
	$ticket = filter_input( INPUT_POST, 'ticket', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-f0-9]{64}$/D' ) ) );
	$nonce  = filter_input( INPUT_POST, '_ajax_nonce', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-zA-Z0-9]{10}$/D' ) ) );
	$cookie = filter_input( INPUT_COOKIE, LOGGED_IN_COOKIE );
	if ( ! $ticket || ! $nonce || ! $cookie ) {
		return $plugins;
	}
	$key   = 'dusk_doctor_' . hash( 'sha256', $ticket );
	$grant = get_transient( $key );
	if ( ! is_array( $grant ) || ( $grant['active'] ?? null ) !== $plugins || empty( $grant['proof'] ) || time() > $grant['until'] || ! hash_equals( $grant['proof'], hash( 'sha256', $cookie . '|' . $nonce ) ) || ! delete_transient( $key ) ) {
		return $plugins;
	}
	remove_filter( 'option_active_plugins', 'dusk_doctor_filter_probe', PHP_INT_MAX );
	if ( $grant['theme'] ) {
		add_filter( 'stylesheet', static fn() => $grant['theme'], PHP_INT_MAX );
		add_filter( 'template', static fn() => $grant['parent'], PHP_INT_MAX );
	}
	$loaded = array_values( array_diff( $plugins, $grant['skip'] ) );
	define( 'DUSK_DOCTOR_PROBE', $loaded );
	define( 'DUSK_DOCTOR_TEST_THEME', $grant['theme'] );
	define( 'DUSK_DOCTOR_TEST_PARENT', $grant['parent'] );
	return $loaded;
}
