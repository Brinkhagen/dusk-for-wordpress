<?php
/**
 * WordPress plugin entry point.
 *
 * @package Dusk_Backup
 *
 * Plugin Name: DUSK Backup
 * Plugin URI: https://github.com/Brinkhagen/dusk-for-wordpress/tree/plugin/dusk-backup/local-recovery/plugins/dusk-backup
 * Description: Local backup and recovery for WordPress.
 * Version: 1.0.0-dev
 * Requires PHP: 8.2
 * Requires at least: 6.5
 * Author: BRINKHAGEN
 * Author URI: https://brinkhagen.de/
 * Text Domain: dusk-backup
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 */

namespace Dusk\Backup;

defined( 'ABSPATH' ) || exit;
spl_autoload_register(
	static function ( $symbol ) {
		if ( str_starts_with( $symbol, __NAMESPACE__ . '\\' ) ) {
			$file = substr( $symbol, strlen( __NAMESPACE__ ) + 1 );
			if ( in_array( $file, array( 'Schema', 'Schedules', 'Changes', 'Database', 'Vault', 'Plugin', 'Migration' ), true ) ) {
				require_once __DIR__ . '/src/class-' . strtolower( $file ) . '.php';
			}
		}
	}
);
Plugin::boot( __FILE__ );
