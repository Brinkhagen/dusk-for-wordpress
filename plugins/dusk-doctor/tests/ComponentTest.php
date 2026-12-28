<?php
/** Test path classification without a live installation.
 *
 * @package DuskDoctor
 */

use PHPUnit\Framework\TestCase;

define( 'ABSPATH', '/lab/' );
define( 'WP_PLUGIN_DIR', '/lab/wp-content/plugins' );
define( 'WP_CONTENT_DIR', '/lab/wp-content' );
define( 'WPMU_PLUGIN_DIR', '/lab/wp-content/mu-plugins' );
require_once dirname( __DIR__ ) . '/lib/journal.php';

function wp_normalize_path( $path ) {
	return str_replace( '\\', '/', $path );
}

function sanitize_key( $text ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $text ) );
}

final class ComponentTest extends TestCase {
	public function test_source_categories(): void {
		self::assertSame( 'unknown', Dusk\Doctor\component( '/private/key.php' ) );
		self::assertSame( 'plugin-cart', Dusk\Doctor\component( WP_PLUGIN_DIR . '/cart/payment/private.php' ) );
		self::assertSame( 'theme-night', Dusk\Doctor\component( WP_CONTENT_DIR . '/themes/night/index.php' ) );
		self::assertSame( 'mu-guardphp', Dusk\Doctor\component( WPMU_PLUGIN_DIR . '/guard.php' ) );
	}
}
