<?php
/** Health checks and update observations.
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor;

defined( 'ABSPATH' ) || exit;

/**
 * Measure effective runtime settings and supply a remediation message for each check.
 *
 * @return array
 */
function checks() {
	global $wpdb, $wp_version;
	$limit  = Core\Runtime::memory_bytes( ini_get( 'memory_limit' ) );
	$peak   = memory_get_peak_usage( true );
	$cron   = wp_get_ready_cron_jobs();
	$oldest = $cron ? min( array_keys( $cron ) ) : time();
	$upload = wp_get_upload_dir();
	$db     = '1' === (string) $wpdb->get_var( 'SELECT 1' );
	$config = ABSPATH . 'wp-config.php';
	if ( ! is_file( $config ) && ! is_file( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
		$config = dirname( ABSPATH ) . '/wp-config.php';
	}
	$mode    = Core\Runtime::config_mode( $config );
	$display = ! in_array( strtolower( (string) ini_get( 'display_errors' ) ), array( '', 'off', '0', 'stderr' ), true );
	$health  = array(
		'display'   => array( Core\Runtime::display_safe( $display, wp_get_environment_type() ), wp_get_environment_type(), __( 'Disable PHP error display on public sites.', 'dusk-doctor' ) ),
		'logging'   => array( (bool) ini_get( 'log_errors' ), '', __( 'Configure private server error logging.', 'dusk-doctor' ) ),
		'config'    => array( null !== $mode && ! ( octdec( $mode ) & 0027 ), $mode ?? '—', __( 'Verify configuration file access on the host. A dash means permissions could not be measured.', 'dusk-doctor' ) ),
		'wordpress' => array( version_compare( $wp_version, '6.6', '>=' ), $wp_version, __( 'Keep WordPress on a supported release.', 'dusk-doctor' ) ),
		'php'       => array( PHP_VERSION_ID >= 80200, PHP_VERSION, __( 'Use PHP 8.2 or newer.', 'dusk-doctor' ) ),
		'server'    => array( extension_loaded( 'openssl' ), PHP_SAPI, __( 'Enable the OpenSSL extension.', 'dusk-doctor' ) ),
		'database'  => array( $db, $wpdb->db_version(), __( 'Check database connectivity and query permissions.', 'dusk-doctor' ) ),
		'memory'    => array( 0 === $limit || $peak < 0.8 * $limit, size_format( $peak ) . ' / ' . ini_get( 'memory_limit' ), __( 'Review high memory use before raising limits.', 'dusk-doctor' ) ),
		'uploads'   => array( wp_is_writable( $upload['basedir'] ), '', __( 'Check upload directory ownership and write access.', 'dusk-doctor' ) ),
		'cron'      => array( time() - $oldest < 900, number_format_i18n( count( $cron ) ), __( 'Check overdue tasks and the server scheduler.', 'dusk-doctor' ) ),
		'https'     => array( 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ), '', __( 'Configure a trusted certificate and HTTPS site address.', 'dusk-doctor' ) ),
		'debug'     => array( ! WP_DEBUG || ! WP_DEBUG_DISPLAY, '', __( 'Disable public debug output.', 'dusk-doctor' ) ),
		'rest'      => array( isset( rest_get_server()->get_routes()['/wp/v2/types'] ), '', __( 'Check registration of the REST content types route.', 'dusk-doctor' ) ),
	);
	return $health;
}

/**
 * Collect the bounded operator report without sending it off site.
 *
 * @return array
 */
function report() {
	return array(
		'version'  => VERSION,
		'checks'   => checks(),
		'events'   => events(),
		'profile'  => get_option( 'dusk_doctor_profile', array() ),
		'baseline' => get_option( 'dusk_doctor_before', array() ),
		'result'   => get_option( 'dusk_doctor_after', array() ),
	);
}

/**
 * Request the local homepage and REST schema and retain structural evidence only.
 *
 * @return array
 */
function snapshot() {
	global $wp_version;
	$result = array(
		'time'      => time(),
		'wordpress' => $wp_version,
		'theme'     => wp_get_theme()->get( 'Version' ),
		'plugins'   => count( get_option( 'active_plugins', array() ) ),
	);
	foreach ( array(
		'home' => home_url( '/' ),
		'rest' => rest_url( 'wp/v2/types' ),
	) as $key => $url ) {
		$response                  = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 4,
				'redirection'         => 0,
				'limit_response_size' => 65536,
			)
		);
		$result[ $key ]            = (int) wp_remote_retrieve_response_code( $response );
		$result[ $key . '_valid' ] = 'rest' === $key ? isset( json_decode( wp_remote_retrieve_body( $response ), true )['post'] ) : str_contains( strtolower( wp_remote_retrieve_body( $response ) ), '<html' );
	}
	return $result;
}

/**
 * Replace the last comparison with a new pre-update snapshot.
 *
 * @return void
 */
function baseline() {
	$state = snapshot();
	update_option( 'dusk_doctor_before', $state, false );
	delete_option( 'dusk_doctor_after' );
	record( 'baseline', 'WordPress', $state['home'] );
	do_action( 'dusk_doctor_baseline', $state );
}

/**
 * Count attempts that might exit before the installer result hook.
 *
 * @param array $meta Core upgrade context.
 * @param bool  $begin True when starting an attempt.
 * @return void
 */
function outstanding( $meta, $begin ) {
	static $attempts = array();
	static $watching = false;
	$type            = $meta['type'] ?? '';
	if ( ! in_array( $type, array( 'plugin', 'theme', 'core' ), true ) || 'update' !== ( $meta['action'] ?? '' ) ) {
		return;
	}
	if ( ! $watching ) {
		$watching = true;
		register_shutdown_function(
			static function () use ( &$attempts ) {
				foreach ( $attempts as $source => $pending ) {
					if ( $pending > 0 ) {
						record( 'failed', $source . '-incomplete', $pending );
					}
				}
			}
		);
	}
	$attempts[ $type ] = max( 0, ( $attempts[ $type ] ?? 0 ) + ( $begin ? 1 : -1 ) );
}

/**
 * Schedule one delayed comparison per update batch.
 *
 * @param mixed $response Original filter value.
 * @param array $meta Core upgrade context.
 * @return mixed
 */
function before( $response, $meta ) {
	if ( 'install' !== ( $meta['action'] ?? '' ) && ! is_wp_error( $response ) && in_array( $meta['type'] ?? '', array( 'plugin', 'theme', 'core' ), true ) && (int) get_option( 'dusk_doctor_pending' ) < time() - HOUR_IN_SECONDS ) {
		baseline();
		update_option( 'dusk_doctor_pending', time(), false );
		if ( ! wp_next_scheduled( 'dusk_doctor_compare' ) && ! wp_schedule_single_event( time() + 120, 'dusk_doctor_compare' ) ) {
			delete_option( 'dusk_doctor_pending' );
			record( 'failed', 'cron' );
		}
	}
	return $response;
}

/**
 * Log installation results and preserve the original installer outcome.
 *
 * @param mixed $result Installation result or WP_Error.
 * @param array $meta Core upgrade context.
 * @return mixed
 */
function after( $result, $meta ) {
	outstanding( $meta, false );
	record( is_wp_error( $result ) ? 'failed' : 'installed', $meta['type'] ?? 'unknown' );
	return $result;
}

/**
 * Run post-update probes and clear the pending comparison marker.
 *
 * @return void
 */
function compare() {
	$state = snapshot();
	update_option( 'dusk_doctor_after', $state, false );
	delete_option( 'dusk_doctor_pending' );
	wp_clear_scheduled_hook( 'dusk_doctor_compare' );
	$ok = $state['home_valid'] && $state['rest_valid'] && 200 === $state['home'] && 200 === $state['rest'];
	record( $ok ? 'passed' : 'failed', 'http', $state['home'] );
	do_action( 'dusk_doctor_result', $state, get_option( 'dusk_doctor_before' ) );
}

/**
 * Profile a bounded diagnostic workload in this request.
 *
 * @return array|false
 */
function sample() {
	global $wpdb;
	if ( defined( 'SAVEQUERIES' ) && ! SAVEQUERIES ) {
		return false;
	}
	if ( ! defined( 'SAVEQUERIES' ) ) {
		define( 'SAVEQUERIES', true );
	}
	$start   = count( (array) $wpdb->queries );
	$prior   = $wpdb->suppress_errors();
	$errors  = 0;
	$origins = array();
	$collect = static function ( $sql ) use ( &$origins, &$errors, $wpdb ) {
		if ( $wpdb->last_error ) {
			++$errors;
		}
		if ( count( $origins ) < 500 ) {
			$source = 'WordPress';
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 24 ) as $frame ) {
				$name = component( $frame['file'] ?? '' );
				if ( ! in_array( $name, array( 'WordPress', 'unknown', 'plugin-dusk-doctor' ), true ) ) {
					$source = $name;
					break;
				}
			}
			$origins[] = $source;
		}
		return $sql;
	};
	add_filter( 'query', $collect );
	$begin = hrtime( true );
	try {
		get_posts(
			array(
				'numberposts'   => 10,
				'cache_results' => false,
			)
		);
		checks();
		do_action( 'dusk_doctor_sample' );
	} finally {
		remove_filter( 'query', $collect );
		$wpdb->suppress_errors( $prior );
	}
	$elapsed = hrtime( true ) - $begin;
	$errors += (int) (bool) $wpdb->last_error;
	$profile = new Core\Query_Profile();
	$slow    = (float) apply_filters( 'dusk_doctor_slow_seconds', 0.1 );
	$rows    = array_slice( (array) $wpdb->queries, $start, 500 );
	$details = 0;
	foreach ( $rows as $i => $row ) {
		$source   = $origins[ $i ] ?? 'unknown';
		$findings = $profile->observe( $row[0], (float) $row[1], $source );
		if ( $row[1] >= $slow ) {
			$findings[] = 'slow';
		}
		foreach ( $findings as $finding ) {
			if ( ++$details <= 28 ) {
				record( $finding, $source, round( $row[1] * 1000 ) );
			}
		}
	}
	$summary          = $profile->summary();
	$summary['stamp'] = time();
	update_option( 'dusk_doctor_profile', $summary, false );
	if ( $errors ) {
		record( 'database', 'WordPress', $errors );
	}
	record( 'queries', 'WordPress', count( $rows ) );
	record( 'duration', 'WordPress', round( array_sum( array_column( $rows, 1 ) ) * 1000 ) );
	record( 'elapsed', 'WordPress', round( $elapsed / 1000000 ) );
	record( 'peak', 'php', memory_get_peak_usage( true ) );
	return $summary;
}
