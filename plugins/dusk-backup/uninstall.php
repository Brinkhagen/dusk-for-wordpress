<?php
/**
 * Remove schedule settings while preserving local archives.
 *
 * @package Dusk_Backup
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
wp_clear_scheduled_hook( 'dusk_backup_tick' );
delete_option( 'dusk_backup_plan' );
