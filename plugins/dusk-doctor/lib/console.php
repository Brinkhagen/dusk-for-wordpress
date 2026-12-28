<?php
/** Administrative endpoints.
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor;

defined( 'ABSPATH' ) || exit;

/**
 * Expose the console to eligible administrators.
 *
 * @return void
 */
function menu() {
	if ( allowed() ) {
		add_menu_page( 'DUSK Doctor', 'DUSK Doctor', 'manage_options', 'dusk-doctor', __NAMESPACE__ . '\\screen', 'dashicons-heart', 81 );
	}
}

/**
 * Prepend settings, project and support links in the plugin list.
 *
 * @param array $links Existing row actions.
 * @return array
 */
function links( $links ) {
	$base = 'https://github.com/Brinkhagen/dusk-for-wordpress';
	return array_merge(
		array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=dusk-doctor#settings' ) ) . '">' . esc_html__( 'Settings', 'dusk-doctor' ) . '</a>',
			'<a href="https://duskcms.org/">DUSK</a>',
			'<a href="' . esc_url( $base ) . '">GitHub</a>',
			'<a href="' . esc_url( $base . '/issues' ) . '">' . esc_html__( 'Support', 'dusk-doctor' ) . '</a>',
		),
		$links
	);
}

/**
 * Load the incident listener and page-specific console resources.
 *
 * @param string $page WordPress admin page hook.
 * @return void
 */
function assets( $page ) {
	if ( ! allowed() ) {
		return;
	}
	wp_enqueue_script( 'dusk-doctor-monitor', plugins_url( 'ui/monitor.js', ENTRY ), array(), VERSION, true );
	wp_localize_script( 'dusk-doctor-monitor', 'duskDoctorNonce', array( 'token' => wp_create_nonce( 'dusk_doctor_fault' ) ) );
	if ( 'toplevel_page_dusk-doctor' === $page ) {
		wp_enqueue_style( 'dusk-doctor', plugins_url( 'ui/doctor.css', ENTRY ), array(), VERSION );
		wp_enqueue_script( 'dusk-doctor', plugins_url( 'ui/doctor.js', ENTRY ), array( 'wp-i18n' ), VERSION, true );
		wp_set_script_translations( 'dusk-doctor', 'dusk-doctor', dirname( ENTRY ) . '/languages' );
		wp_localize_script(
			'dusk-doctor',
			'duskDoctor',
			array(
				'api'    => rest_url( 'dusk-doctor/v1/report' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'ajax'   => wp_create_nonce( 'dusk_doctor_probe' ),
				'labels' => labels(),
				'locale' => str_replace( '_', '-', determine_locale() ),
				'offset' => wp_timezone_string(),
			)
		);
	}
}

/**
 * Record a rate-limited browser event without accepting message text.
 *
 * @return void
 */
function client_fault() {
	check_ajax_referer( 'dusk_doctor_fault' );
	if ( ! allowed() ) {
		wp_send_json_error( null, 403 );
	}
	$key = 'dusk_doctor_js_' . get_current_user_id();
	if ( ! get_transient( $key ) ) {
		set_transient( $key, 1, MINUTE_IN_SECONDS );
		record( 'javascript', 'admin' );
	}
	wp_send_json_success();
}

/**
 * Dispatch a verified administrative form and redirect to the relevant panel.
 *
 * @return void
 */
function handle() {
	if ( ! allowed() || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
		wp_die( esc_html__( 'Access denied.', 'dusk-doctor' ), '', 403 );
	}
	check_admin_referer( 'dusk_doctor' );
	$task = sanitize_key( wp_unslash( $_POST['task'] ?? '' ) );
	if ( 'export' === $task ) {
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="dusk-doctor.json"' );
		wp_send_json( report() );
	}
	switch ( $task ) {
		case 'settings':
			$days  = min( 90, max( 1, absint( wp_unslash( $_POST['days'] ?? 14 ) ) ) );
			$hours = min( 168, max( 1, absint( wp_unslash( $_POST['hours'] ?? 6 ) ) ) );
			$level = min( 2, absint( wp_unslash( $_POST['level'] ?? 0 ) ) );
			update_option( 'dusk_doctor_settings', compact( 'days', 'hours', 'level' ), false );
			break;
		case 'backup':
			if ( ! Ecosystem::queue() ) {
				wp_die( esc_html__( 'Backup request failed. Review permissions and vault status in DUSK Backup.', 'dusk-doctor' ), '', 409 );
			}
			break;
		case 'sample':
			if ( false === sample() ) {
				wp_die( esc_html__( 'Query recording is disabled by server configuration.', 'dusk-doctor' ), '', 409 );
			}
			break;
		case 'baseline':
			baseline();
			break;
		case 'compare':
			compare();
			break;
		case 'clear':
			if ( 'yes' !== sanitize_text_field( wp_unslash( $_POST['confirm_clear'] ?? '' ) ) ) {
				wp_die( esc_html__( 'Access denied.', 'dusk-doctor' ), '', 403 );
			}
			global $wpdb;
			if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'dusk_doctor' ) ) ) {
				wp_die( esc_html__( 'Could not erase the journal.', 'dusk-doctor' ), '', 500 );
			}
			delete_option( 'dusk_doctor_profile' );
			break;
		default:
			wp_die( esc_html__( 'Unknown operation.', 'dusk-doctor' ), '', 400 );
	}
	$target = match ( $task ) {
		'backup', 'baseline', 'compare' => 'updates',
		'sample' => 'database',
		default => 'settings',
	};
	wp_safe_redirect( admin_url( 'admin.php?page=dusk-doctor&saved=1#' . $target ) );
	exit;
}

/**
 * Issue a short-lived grant or verify the isolated bootstrap result.
 *
 * @return void
 */
function probe() {
	check_ajax_referer( 'dusk_doctor_probe' );
	if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
		wp_send_json_error( null, 405 );
	}
	$cookie = filter_input( INPUT_COOKIE, LOGGED_IN_COOKIE );
	$nonce  = filter_input( INPUT_POST, '_ajax_nonce' );
	if ( ! allowed() || ! current_user_can( 'activate_plugins' ) || is_multisite() || ! $cookie || ! $nonce || ! wp_verify_nonce( $nonce, 'dusk_doctor_probe' ) || 'production' === wp_get_environment_type() ) {
		wp_send_json_error( null, 403 );
	}
	if ( isset( $_POST['ticket'] ) ) {
		if ( ! defined( 'DUSK_DOCTOR_PROBE' ) || ! defined( 'DUSK_DOCTOR_TEST_THEME' ) || ( DUSK_DOCTOR_TEST_THEME && ( ! current_user_can( 'switch_themes' ) || DUSK_DOCTOR_TEST_THEME !== get_stylesheet() || ! defined( 'DUSK_DOCTOR_TEST_PARENT' ) || DUSK_DOCTOR_TEST_PARENT !== get_template() ) ) ) {
			wp_send_json_error( null, 409 );
		}
		$loaded = array_map( 'wp_normalize_path', get_included_files() );
		foreach ( array_diff( get_option( 'active_plugins' ), DUSK_DOCTOR_PROBE ) as $excluded ) {
			$real = realpath( WP_PLUGIN_DIR . '/' . $excluded );
			if ( $real && in_array( wp_normalize_path( $real ), $loaded, true ) ) {
				wp_send_json_error( null, 409 );
			}
		}
		foreach ( DUSK_DOCTOR_PROBE as $expected ) {
			$file = realpath( WP_PLUGIN_DIR . '/' . $expected );
			if ( ! $file || ! in_array( wp_normalize_path( $file ), $loaded, true ) ) {
				wp_send_json_error( null, 409 );
			}
		}
		record( 'probe', 'admin', count( DUSK_DOCTOR_PROBE ) );
		wp_send_json_success(
			array(
				'active' => DUSK_DOCTOR_PROBE,
				'theme'  => get_stylesheet(),
				'peak'   => memory_get_peak_usage( true ),
			)
		);
	}
	$selected = filter_input( INPUT_POST, 'skip', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
	$active   = get_option( 'active_plugins' );
	$skip     = array_intersect( $active, array_filter( (array) $selected, 'is_string' ) );
	if ( null !== $selected && ( ! is_array( $selected ) || count( $skip ) !== count( $selected ) || in_array( plugin_basename( ENTRY ), $skip, true ) ) ) {
		wp_send_json_error( null, 400 );
	}
	$theme  = filter_input( INPUT_POST, 'theme' );
	$parent = '';
	if ( $theme ) {
		$themes = wp_get_themes( array( 'errors' => false ) );
		if ( ! current_user_can( 'switch_themes' ) || ! isset( $themes[ $theme ] ) ) {
			wp_send_json_error( null, 403 );
		}
		$parent = $themes[ $theme ]->get_template();
	}
	$ticket = bin2hex( random_bytes( 32 ) );
	$issued = set_transient(
		'dusk_doctor_' . hash( 'sha256', $ticket ),
		array(
			'proof'  => hash( 'sha256', $cookie . '|' . $nonce ),
			'until'  => time() + 30,
			'theme'  => $theme,
			'parent' => $parent,
			'skip'   => $skip,
			'active' => $active,
		),
		30
	);
	if ( ! $issued ) {
		wp_send_json_error( null, 503 );
	}
	wp_send_json_success( $ticket );
}
add_action( 'wp_ajax_dusk_doctor_probe', __NAMESPACE__ . '\\probe' );

require_once __DIR__ . '/view.php';
