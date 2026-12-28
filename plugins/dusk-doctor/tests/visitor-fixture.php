<?php
// Synthetic fixture for local browser tests only.
defined( 'ABSPATH' ) || exit;
if ( 'local' === wp_get_environment_type() && isset( $_GET['doctor_fixture'] ) ) {
	add_action(
		'init',
		static function () {
			echo defined( 'WP_PLUGIN_CHECK_VERSION' ) || in_array( wp_normalize_path( WP_PLUGIN_DIR . '/plugin-check/plugin.php' ), array_map( 'wp_normalize_path', get_included_files() ), true ) ? 'present' : 'absent';
			exit;
		}
	);
}
