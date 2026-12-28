<?php
/** WP-CLI eval-file entry for a trusted host operator.
 *
 * @package DuskDoctor
 */

defined( 'ABSPATH' ) || exit;
( defined( 'WP_CLI' ) && WP_CLI && 'cli' === PHP_SAPI ) || exit;

( static function ( $arguments ) {
	global $wpdb;
	if ( true !== WP_CLI::get_config( 'skip-plugins' ) || true !== WP_CLI::get_config( 'skip-themes' ) || is_multisite() || ! get_option( 'dusk_doctor_version' ) ) {
		WP_CLI::error( __( 'Use both skip flags on a single site with Doctor installed.', 'dusk-doctor' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( ! WP_Upgrader::create_lock( 'dusk_doctor_recovery', HOUR_IN_SECONDS ) ) {
		WP_CLI::error( __( 'A recovery operation is already in progress.', 'dusk-doctor' ) );
	}
	register_shutdown_function( static fn() => WP_Upgrader::release_lock( 'dusk_doctor_recovery' ) );
	$action = $arguments[0] ?? 'status';
	$active = get_option( 'active_plugins', array() );
	$option = 'dusk_doctor_rescue';
	$saved  = get_option( $option );
	$table  = $wpdb->prefix . 'dusk_doctor';
	if ( 'status' === $action ) {
		WP_CLI::line(
			wp_json_encode(
				array(
					'active' => $active,
					'held'   => $saved['plugin'] ?? null,
					'events' => $wpdb->get_results( $wpdb->prepare( 'SELECT stamp,kind,origin,metric FROM %i ORDER BY id DESC LIMIT 20', $table ), ARRAY_A ),
				),
				JSON_PRETTY_PRINT
			)
		);
		return;
	}
	$plugin = $arguments[1] ?? '';
	if ( ! in_array( $action, array( 'hold', 'resume', 'accept' ), true ) || 'CONFIRM' !== ( $arguments[2] ?? '' ) || ! $plugin || validate_file( $plugin ) || 'dusk-doctor/dusk-doctor.php' === $plugin || 'production' === wp_get_environment_type() ) {
		WP_CLI::error( __( 'Check the action, plugin identifier, environment and confirmation.', 'dusk-doctor' ) );
	}
	if ( 'hold' === $action ) {
		if ( $saved || ! in_array( $plugin, $active, true ) ) {
			WP_CLI::error( __( 'Resolve the current hold first or select an active plugin.', 'dusk-doctor' ) );
		}
		$saved = array(
			'plugin' => $plugin,
			'before' => $active,
			'after'  => array_values( array_diff( $active, array( $plugin ) ) ),
		);
		if ( ! add_option( $option, $saved, '', false ) ) {
			WP_CLI::error( __( 'Could not save the recovery checkpoint.', 'dusk-doctor' ) );
		}
	}
	if ( ! $saved || $plugin !== $saved['plugin'] || ( $active !== $saved['before'] && $active !== $saved['after'] ) ) {
		WP_CLI::error( __( 'Plugin state changed. Review the active list manually.', 'dusk-doctor' ) );
	}
	if ( 'resume' === $action ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( is_wp_error( validate_plugin( $plugin ) ) ) {
			WP_CLI::error( __( 'Restore the missing plugin package first.', 'dusk-doctor' ) );
		}
	}
	$target = match ( $action ) {
		'hold'   => $saved['after'],
		'resume' => $saved['before'],
		'accept' => $active,
	};
	if ( get_option( 'active_plugins' ) !== $active || ( $target !== $active && ! update_option( 'active_plugins', $target ) ) || get_option( 'active_plugins' ) !== $target ) {
		WP_CLI::error( __( 'Could not verify the active list. Check the recovery checkpoint.', 'dusk-doctor' ) );
	}
	if ( 'hold' !== $action ) {
		delete_option( $option );
	}
	$wpdb->insert(
		$table,
		array(
			'stamp'  => time(),
			'kind'   => $action,
			'origin' => sanitize_key( explode( '/', $plugin )[0] ),
			'metric' => count( $target ),
		)
	);
	WP_CLI::success( __( 'Active list verified. Test the site before continuing.', 'dusk-doctor' ) );
} )( $args ?? array() );
