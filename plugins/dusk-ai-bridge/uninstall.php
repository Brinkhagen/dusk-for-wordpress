<?php
/**
 * Remove DUSK AI Bridge's private storage when WordPress deletes the plugin.
 *
 * @package Dusk_AI_Bridge
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// The previous slug may still share these tables and settings during a migration.
if ( is_file( WP_PLUGIN_DIR . '/dusk-connect/dusk-connect.php' ) ) {
	return;
}

$dusk_ai_bridge_remove_site_data = static function (): void {
	global $wpdb;

	foreach ( array( 'credentials', 'code_grants', 'snapshots', 'audit_log' ) as $suffix ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dusk_connect_' . $suffix ) );
	}

	foreach ( array(
		'dusk_connect_schema_version',
		'dusk_connect_audit_log_schema',
		'dusk_connect_oauth_clients',
		'dusk_connect_application_passwords',
		'dusk_connect_remote_disabled',
		'dusk_connect_agency_name',
	) as $option ) {
		delete_option( $option );
	}

	delete_transient( 'dusk_connect_audit_log_schema_retry' );
	delete_post_meta_by_key( '_dusk_connect_live_revision' );
};

if ( is_multisite() ) {
	$dusk_ai_bridge_offset = 0;
	do {
		$dusk_ai_bridge_sites = get_sites(
			array(
				'fields'  => 'ids',
				'number'  => 100,
				'offset'  => $dusk_ai_bridge_offset,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);
		foreach ( $dusk_ai_bridge_sites as $dusk_ai_bridge_site_id ) {
			switch_to_blog( (int) $dusk_ai_bridge_site_id );
			try {
				$dusk_ai_bridge_remove_site_data();
			} finally {
				restore_current_blog();
			}
		}
		$dusk_ai_bridge_batch   = count( $dusk_ai_bridge_sites );
		$dusk_ai_bridge_offset += $dusk_ai_bridge_batch;
	} while ( 100 === $dusk_ai_bridge_batch );
} else {
	$dusk_ai_bridge_remove_site_data();
}

delete_metadata( 'user', 0, 'dusk_connect_live_reload', '', true );
