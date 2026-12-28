<?php
/** Optional local adapters on a disposable installation with the fixture loader.
 *
 * @package DuskDoctor
 */

defined( 'WP_CLI' ) && WP_CLI && 'local' === wp_get_environment_type() && 'yes' === getenv( 'DOCTOR_DISPOSABLE' ) && defined( 'DUSK_BACKUP_DIR' ) && getenv( 'DOCTOR_TEST_ROOT' ) && DUSK_BACKUP_DIR === getenv( 'DOCTOR_TEST_ROOT' ) . '/vault' || exit( 1 );
wp_set_current_user( 0 );
if ( Dusk\Doctor\Ecosystem::status() || Dusk\Doctor\Ecosystem::queue() ) {
	WP_CLI::error( 'Anonymous access' );
}
wp_set_current_user( 1 );
$info = Dusk\Doctor\Ecosystem::status();
WP_CLI::line( wp_json_encode( $info ) );
if ( ! isset( $info['bridge'], $info['points'] ) || $info['pending'] || ! Dusk\Doctor\Ecosystem::queue() ) {
	WP_CLI::error( 'Companion status or queue failed' );
}
$info = Dusk\Doctor\Ecosystem::status();
if ( ! $info['pending'] || Dusk\Doctor\Ecosystem::queue() ) {
	WP_CLI::error( 'Pending job not protected' );
}
foreach ( array( 'create', 'verify', 'restore' ) as $action ) {
	do_action( 'dusk_backup_completed', $action, array( 'path' => 'private-test' ) );
	$latest = Dusk\Doctor\events()[0];
	if ( 'backup_' . $action !== $latest['kind'] || str_contains( wp_json_encode( $latest ), 'private-test' ) ) {
		WP_CLI::error( 'Event mismatch' );
	}
}
wp_clear_scheduled_hook( 'dusk_backup_step' );
WP_CLI::success( 'Local Bridge health, denied access, backup queue, duplicate rejection and event privacy' );
