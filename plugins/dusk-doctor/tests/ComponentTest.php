<?php
/** Test path classification without a live installation.
 *
 * @package DuskDoctor
 */

use PHPUnit\Framework\TestCase;
use Dusk\Doctor\Core\Query_Profile;
use Dusk\Doctor\Core\Runtime;

define( 'ABSPATH', '/lab/' );
define( 'WP_PLUGIN_DIR', '/lab/wp-content/plugins' );
define( 'WP_CONTENT_DIR', '/lab/wp-content' );
define( 'WPMU_PLUGIN_DIR', '/lab/wp-content/mu-plugins' );
require_once dirname( __DIR__ ) . '/lib/journal.php';
require_once dirname( __DIR__ ) . '/lib/class-query-profile.php';
require_once dirname( __DIR__ ) . '/lib/class-runtime.php';

function wp_normalize_path( $path ) {
	return str_replace( '\\', '/', $path );
}

function sanitize_key( $text ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $text ) );
}

final class ComponentTest extends TestCase {
	public function test_runtime(): void {
		self::assertSame( 0, Runtime::memory_bytes( '-1' ) );
		self::assertSame( -1, Runtime::memory_bytes( 'invalid' ) );
		self::assertSame( 4096, Runtime::memory_bytes( '4k' ) );
		self::assertSame( 134217728, Runtime::memory_bytes( '128 MB' ) );
		self::assertSame( 1073741824, Runtime::memory_bytes( '1G' ) );
		self::assertFalse( Runtime::display_safe( true, 'production' ) );
		self::assertTrue( Runtime::display_safe( true, 'local' ) );
	}

	public function test_query_groups(): void {
		$profile = new Query_Profile();
		foreach ( array( 0.001, 0.01, 0.05, 0.1, 0.5 ) as $id => $time ) {
			$profile->observe( "SELECT * FROM table1 WHERE ident = '$id'", $time, 'sample' );
		}
		self::assertSame( array( 1, 1, 1, 1, 1 ), array_values( $profile->summary()['bands'] ) );
		self::assertSame( 1, $profile->summary()['patterns'] );
		for ( $i = 0; $i < 6; ++$i ) {
			$profile->observe( 'SELECT private_marker', 0.01, 'sample' );
		}
		$profile->observe( 'SELECT private_marker', 0.01, 'other' );
		self::assertSame( 5, $profile->summary()['duplicates'] );
		self::assertSame( 50.0, $profile->summary()['repeat_ms'] );
		self::assertSame( 1, $profile->summary()['patterns'] );
		self::assertStringNotContainsString( 'private_marker', json_encode( $profile->summary() ) );
	}

	public function test_source_categories(): void {
		self::assertSame( 'unknown', Dusk\Doctor\component( '/private/key.php' ) );
		self::assertSame( 'plugin-cart', Dusk\Doctor\component( WP_PLUGIN_DIR . '/cart/payment/private.php' ) );
		self::assertSame( 'theme-night', Dusk\Doctor\component( WP_CONTENT_DIR . '/themes/night/index.php' ) );
		self::assertSame( 'mu-guardphp', Dusk\Doctor\component( WPMU_PLUGIN_DIR . '/guard.php' ) );
	}
}
