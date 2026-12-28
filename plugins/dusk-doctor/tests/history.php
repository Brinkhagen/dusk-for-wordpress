<?php
/** Synthetic journal for browser tests.
 *
 * @package DuskDoctor
 */

defined( 'WP_CLI' ) && WP_CLI && 'local' === wp_get_environment_type() && 'yes' === getenv( 'DOCTOR_DISPOSABLE' ) && 'http://127.0.0.1:8894' === home_url() || exit( 1 );

global $wpdb;
$table = $wpdb->prefix . 'dusk_doctor';
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
$events = array(
	array( 'passed', 'HTTP', 200 ),
	array( 'backup_verify', 'dusk-backup', 0 ),
	array( 'installed', 'twentytwentyfour', 0 ),
	array( 'queries', 'wordpress', 38 ),
	array( 'warning', 'sample-plugin', 0 ),
);
foreach ( array( 6, 14, 9, 21, 13, 26, 15 ) as $index => $total ) {
	for ( $i = $total - 1; $i >= 0; --$i ) {
		list( $kind, $origin, $metric ) = $events[ $i % count( $events ) ];
		$stamp                          = current_datetime()->modify( '-' . ( 6 - $index ) . ' days' )->getTimestamp() - $i * 180;
		$wpdb->insert( $table, compact( 'kind', 'origin', 'metric', 'stamp' ) );
	}
}
