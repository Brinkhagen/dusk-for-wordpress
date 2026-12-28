<?php
/**
 * Plugin Name: DUSK AI Bridge
 * Description: Connect an AI assistant directly to WordPress for scoped content and layout operations.
 * Version: 0.9.5
 * Author: BRINKHAGEN
 * Author URI: https://brinkhagen.de
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: dusk-ai-bridge
 * Requires at least: 6.7
 * Requires PHP: 8.2
 */

defined( 'ABSPATH' ) || exit;

define( 'DUSK_CONNECT_FORK_VERSION', '0.9.5' );
define( 'DUSK_CONNECT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DUSK_CONNECT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Dusk\\Connect\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$name = substr( $class_name, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Z][a-zA-Z]*$/D', $name ) ) {
			return;
		}
		$file = DUSK_CONNECT_PLUGIN_DIR . 'src/class-' . strtolower( $name ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
register_activation_hook( __FILE__, array( \Dusk\Connect\CredentialStore::class, 'install' ) );
\Dusk\Connect\LocalPlugin::register();
