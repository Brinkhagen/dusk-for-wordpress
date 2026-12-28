<?php
/** Local event storage and incident handling.
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor;

defined( 'ABSPATH' ) || exit;

/**
 * Merge locally stored preferences with conservative defaults.
 *
 * @return array
 */
function settings() {
	return get_option( 'dusk_doctor_settings', array() ) + array(
		'days'  => 14,
		'level' => 0,
		'hours' => 6,
	);
}

/**
 * Write a bounded, structured event while preventing recursive failures.
 *
 * @param string $kind Event key.
 * @param string $origin Component category.
 * @param int    $metric Numeric observation or line number.
 * @return void
 */
function record( $kind, $origin = 'WordPress', $metric = 0 ) {
	global $wpdb;
	static $busy  = false;
	static $count = 0;
	static $fatal = false;
	if ( $busy || ( is_multisite() && ms_is_switched() ) || ! isset( $wpdb ) || ! $wpdb->ready || ( ++$count > 40 && ( 'fatal' !== $kind || $fatal ) ) ) {
		return;
	}
	$fatal    = $fatal || 'fatal' === $kind;
	$busy     = true;
	$previous = $wpdb->suppress_errors();
	try {
		$wpdb->insert(
			$wpdb->prefix . 'dusk_doctor',
			array(
				'stamp'  => time(),
				'kind'   => sanitize_key( $kind ),
				'origin' => substr( sanitize_key( $origin ), 0, 96 ),
				'metric' => (int) $metric,
			)
		);
	} finally {
		$wpdb->suppress_errors( $previous );
		$busy = false;
	}
}

/**
 * Read up to 300 recent site events, newest first.
 *
 * @param int $after Inclusive Unix timestamp.
 * @return array
 */
function events( $after = 0 ) {
	global $wpdb;
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT id, stamp, kind, origin, metric FROM %i WHERE stamp >= %d ORDER BY id DESC LIMIT 300',
			$wpdb->prefix . 'dusk_doctor',
			$after
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Reduce a file path to its owning component without exposing the full path.
 *
 * @param string $path Runtime source path.
 * @return string
 */
function component( $path ) {
	$file = wp_normalize_path( $path );
	foreach ( array(
		'plugin' => WP_PLUGIN_DIR,
		'mu'     => WPMU_PLUGIN_DIR,
		'theme'  => WP_CONTENT_DIR . '/themes',
	) as $type => $base ) {
		$prefix = wp_normalize_path( $base ) . '/';
		if ( str_starts_with( $file, $prefix ) ) {
			return $type . '-' . sanitize_key( explode( '/', substr( $file, strlen( $prefix ) ) )[0] );
		}
	}
	return str_starts_with( $file, wp_normalize_path( ABSPATH ) ) ? 'WordPress' : 'unknown';
}

/**
 * Attach runtime, account, configuration and update observers.
 *
 * @return void
 */
function monitor() {
	$previous = set_error_handler(
		static function ( $type, $message, $file, $line ) use ( &$previous ) {
			if ( error_reporting() & $type ) {
				$kind = match ( $type ) {
					E_USER_ERROR, E_RECOVERABLE_ERROR => 'fatal',
					E_WARNING, E_USER_WARNING => 'warning',
					default => 'notice',
				};
				record( $kind, component( $file ), $line );
			}
			return $previous ? $previous( $type, $message, $file, $line ) : false;
		}
	);
	$reserve  = str_repeat( ' ', 131072 );
	register_shutdown_function(
		static function () use ( &$reserve ) {
			$reserve = null;
			$last    = error_get_last();
			if ( $last && in_array( $last['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR ), true ) ) {
				record( 'fatal', component( $last['file'] ), $last['line'] );
			}
		}
	);
	foreach ( array( 'activated_plugin', 'deactivated_plugin', 'switch_theme', 'wp_login', 'wp_logout', 'user_register', 'profile_update', 'deleted_user' ) as $hook ) {
		add_action(
			$hook,
			static function ( $value ) use ( $hook ) {
				record( $hook, str_ends_with( $hook, '_plugin' ) ? explode( '/', $value )[0] : 'WordPress' );
			}
		);
	}
	add_action(
		'updated_option',
		static function ( $name ) {
			if ( in_array( $name, array( 'siteurl', 'home', 'permalink_structure', 'users_can_register', 'default_role', 'dusk_doctor_settings' ), true ) ) {
				record( 'configuration', $name );
			}
		}
	);
	add_filter(
		'upgrader_package_options',
		static function ( $options ) {
			outstanding( $options['hook_extra'] ?? array(), true );
			return $options;
		}
	);
	add_filter(
		'upgrader_pre_download',
		static function ( $reply, $package, $engine ) {
			if ( $engine instanceof \Core_Upgrader ) {
				$meta = array(
					'type'   => 'core',
					'action' => 'update',
				);
				outstanding( $meta, true );
				before( $reply, $meta );
			}
			return $reply;
		},
		10,
		3
	);
	add_filter( 'upgrader_pre_install', __NAMESPACE__ . '\\before', 10, 2 );
	add_filter( 'upgrader_install_package_result', __NAMESPACE__ . '\\after', 10, 2 );
	add_action(
		'upgrader_process_complete',
		static function ( $upgrader, $meta ) {
			if ( 'core' === ( $meta['type'] ?? '' ) ) {
				outstanding( $meta, false );
			}
			record( is_wp_error( $upgrader->result ?? null ) ? 'failed' : 'finished', ( $meta['type'] ?? 'unknown' ) . '-' . ( $meta['action'] ?? 'unknown' ) );
		},
		10,
		2
	);
}

/**
 * Apply retention, refresh health and deliver eligible mail summaries.
 *
 * @return void
 */
function maintain() {
	global $wpdb;
	$config = settings();
	$table  = $wpdb->prefix . 'dusk_doctor';
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE stamp < %d', $table, time() - DAY_IN_SECONDS * $config['days'] ) );
	$cut = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET 4999', $table ) );
	if ( $cut ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id < %d', $table, $cut ) );
	}
	update_option( 'dusk_doctor_health', checks(), false );
	if ( ! $config['level'] ) {
		return;
	}
	$cursor = get_option( 'dusk_doctor_mail', array( 0, 0 ) );
	if ( time() - $cursor[0] < HOUR_IN_SECONDS * $config['hours'] ) {
		return;
	}
	$groups = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT kind, COUNT(*) AS hits, MAX(id) AS latest FROM %i WHERE id > %d AND (kind IN ('fatal','failed') OR (%d = 2 AND kind IN ('warning','database','javascript'))) GROUP BY kind",
			$table,
			$cursor[1],
			$config['level']
		),
		ARRAY_A
	);
	if ( ! $groups ) {
		return;
	}
	$content = "DUSK Doctor\n\n" . __( 'Review these incidents in your WordPress dashboard.', 'dusk-doctor' ) . "\n";
	foreach ( $groups as $group ) {
		$content .= labels()[ $group['kind'] ] . ' × ' . number_format_i18n( $group['hits'] ) . "\n";
	}
	$sent = wp_mail( get_option( 'admin_email' ), __( 'DUSK Doctor incident summary', 'dusk-doctor' ), $content . admin_url( 'admin.php?page=dusk-doctor' ) );
	update_option( 'dusk_doctor_mail', array( time(), $sent ? max( array_column( $groups, 'latest' ) ) : $cursor[1] ), false );
	record( $sent ? 'sent' : 'unsent' );
}
