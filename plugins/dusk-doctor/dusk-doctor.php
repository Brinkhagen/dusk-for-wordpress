<?php
/**
 * Plugin Name: DUSK Doctor
 * Plugin URI: https://duskcms.org/
 * Description: Check site health, investigate recurring failures and compare update outcomes locally.
 * Version: 1.0.0
 * Requires PHP: 8.2
 * Requires at least: 6.6
 * Author: BRINKHAGEN
 * Author URI: https://brinkhagen.de/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: dusk-doctor
 * Domain Path: /languages
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';
const ENTRY   = __FILE__;

require_once __DIR__ . '/lib/class-query-profile.php';
require_once __DIR__ . '/lib/class-runtime.php';
require_once __DIR__ . '/lib/journal.php';
require_once __DIR__ . '/lib/class-ecosystem.php';
require_once __DIR__ . '/lib/checks.php';
require_once __DIR__ . '/lib/console.php';

// Observe failures in later plugins, including those before plugins_loaded.
if ( ! did_action( 'plugins_loaded' ) && get_option( 'dusk_doctor_version' ) ) {
	monitor();
}

register_activation_hook( ENTRY, __NAMESPACE__ . '\\install' );
register_deactivation_hook( ENTRY, __NAMESPACE__ . '\\pause' );
add_action( 'plugins_loaded', __NAMESPACE__ . '\\start', 1 );

/**
 * Create or upgrade the current site's journal and register its cleanup task.
 *
 * @param bool $network Whether network activation was requested.
 * @return void
 */
function install( $network = false ) {
	global $wpdb;
	if ( $network ) {
		wp_die( esc_html__( 'Activate Doctor separately on each site.', 'dusk-doctor' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}dusk_doctor (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		stamp bigint(20) NOT NULL,
		kind varchar(32) NOT NULL,
		origin varchar(96) NOT NULL,
		metric bigint(20) NOT NULL,
		PRIMARY KEY  (id),
		KEY stamp (stamp)
	) " . $wpdb->get_charset_collate() . ';'
	);
	update_option( 'dusk_doctor_version', VERSION, false );
	if ( ! wp_next_scheduled( 'dusk_doctor_tick' ) ) {
		wp_schedule_event( time() + 60, 'hourly', 'dusk_doctor_tick' );
	}
}

/**
 * Cancel deferred work without deleting the site's history.
 *
 * @return void
 */
function pause() {
	wp_clear_scheduled_hook( 'dusk_doctor_tick' );
	wp_clear_scheduled_hook( 'dusk_doctor_compare' );
	delete_option( 'dusk_doctor_pending' );
}

/**
 * Check the current site and network privileges for private diagnostics.
 *
 * @return bool
 */
function allowed() {
	return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_super_admin() );
}

/**
 * Register the console, report route and maintenance commands.
 *
 * @return void
 */
function start() {
	Ecosystem::register();
	if ( VERSION !== get_option( 'dusk_doctor_version' ) ) {
		install();
	}
	add_action( 'dusk_doctor_tick', __NAMESPACE__ . '\\maintain' );
	add_action( 'dusk_doctor_compare', __NAMESPACE__ . '\\compare' );
	add_action( 'admin_menu', __NAMESPACE__ . '\\menu' );
	add_action( 'admin_post_dusk_doctor', __NAMESPACE__ . '\\handle' );
	add_action( 'wp_ajax_dusk_doctor_fault', __NAMESPACE__ . '\\client_fault' );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\assets' );
	add_filter( 'plugin_action_links_' . plugin_basename( ENTRY ), __NAMESPACE__ . '\\links' );
	add_action(
		'rest_api_init',
		static function () {
			register_rest_route(
				'dusk-doctor/v1',
				'/report',
				array(
					'methods'             => 'GET',
					'permission_callback' => __NAMESPACE__ . '\\allowed',
					'callback'            => static function () {
						return rest_ensure_response( report() );
					},
				)
			);
		}
	);
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		\WP_CLI::add_command(
			'dusk-doctor report',
			static function () {
				\WP_CLI::line( wp_json_encode( report(), JSON_PRETTY_PRINT ) );
			}
		);
		\WP_CLI::add_command(
			'dusk-doctor sample',
			static function () {
				$summary = sample();
				if ( false === $summary ) {
					\WP_CLI::error( __( 'Query recording is disabled by server configuration.', 'dusk-doctor' ) );
				}
				\WP_CLI::line( wp_json_encode( $summary ) );
			}
		);
		\WP_CLI::add_command( 'dusk-doctor maintain', __NAMESPACE__ . '\\maintain' );
	}
}
