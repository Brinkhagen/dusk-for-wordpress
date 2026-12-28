<?php
/** Feed a corrupt local package to the actual updater on a disposable site.
 *
 * @package DuskDoctor
 */

defined( 'WP_CLI' ) && WP_CLI && 'local' === wp_get_environment_type() && 'yes' === getenv( 'DOCTOR_DISPOSABLE' ) || exit( 1 );
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
wp_set_current_user( 1 );
$package = wp_tempnam( 'doctor-broken.zip' );
if ( ! $package || ! file_put_contents( $package, 'invalid synthetic archive' ) ) {
	WP_CLI::error( 'Fixture unavailable' );
}
$engine = new WP_Upgrader( new Automatic_Upgrader_Skin() );
$engine->init();
$engine->generic_strings();
try {
	$result = $engine->run(
		array(
			'package'     => $package,
			'destination' => WP_PLUGIN_DIR,
			'hook_extra'  => array(
				'type'   => 'plugin',
				'action' => 'update',
				'plugin' => 'fictional/fixture.php',
			),
		)
	);
	if ( ! is_wp_error( $result ) ) {
		WP_CLI::error( 'Expected a failed update' );
	}
	WP_CLI::log( $result->get_error_code() );
} finally {
	wp_delete_file( $package );
}
