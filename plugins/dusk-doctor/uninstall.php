<?php
/** Delete local data on uninstall.
 *
 * @package DuskDoctor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove only the current site's Doctor table, schedules and preferences.
 *
 * @return void
 */
function dusk_doctor_erase_site() {
	global $wpdb;
	wp_clear_scheduled_hook( 'dusk_doctor_tick' );
	wp_clear_scheduled_hook( 'dusk_doctor_compare' );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dusk_doctor' ) );
	delete_option( 'dusk_doctor_recovery.lock' );
	foreach ( array( 'version', 'settings', 'before', 'after', 'pending', 'profile', 'health', 'mail', 'rescue' ) as $suffix ) {
		delete_option( 'dusk_doctor_' . $suffix );
	}
}

if ( is_multisite() ) {
	$dusk_doctor_offset = 0;
	do {
		$dusk_doctor_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 50,
				'offset' => $dusk_doctor_offset,
			)
		);
		foreach ( $dusk_doctor_ids as $dusk_doctor_id ) {
			switch_to_blog( $dusk_doctor_id );
			dusk_doctor_erase_site();
			restore_current_blog();
		}
		$dusk_doctor_offset += 50;
		$dusk_doctor_more    = 50 === count( $dusk_doctor_ids );
	} while ( $dusk_doctor_more );
} else {
	dusk_doctor_erase_site();
}
