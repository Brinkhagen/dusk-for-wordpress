<?php
/**
 * Plugin Name: DUSK Backup
 * Plugin URI: https://github.com/Brinkhagen/dusk-for-wordpress/tree/plugin/dusk-backup/local-recovery/plugins/dusk-backup
 * Description: Local backup and recovery for WordPress.
 * Version: 0.1.0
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
	static function ( $class ) {
		if ( str_starts_with( $class, __NAMESPACE__ . '\\' ) ) {
			$file = substr( $class, strlen( __NAMESPACE__ ) + 1 );
			if ( 'Migration' === $file ) {
				require_once __DIR__ . '/src/class-migration.php';
			}
			if ( in_array( $file, array( 'Database', 'Vault', 'Plugin' ), true ) ) {
				require_once __DIR__ . '/src/' . $file . '.php';
			}
		}
	}
);
Plugin::boot( __FILE__ );
