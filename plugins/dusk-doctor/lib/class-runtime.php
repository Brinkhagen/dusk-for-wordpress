<?php
/**
 * Runtime calculations, adapted 2026-12-28 by BRINKHAGEN from
 * WP Debug Toolkit Pro 1.2.3 by WP Debug Toolkit, GPL-2.0-or-later.
 * See NOTICE for source paths and change record.
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor\Core;

defined( 'ABSPATH' ) || exit;

/** Host-neutral parsing and display policy. */
final class Runtime {
	/**
	 * Convert a PHP allocation limit to bytes, zero for unlimited or minus one for invalid.
	 *
	 * @param string $limit Raw configuration value.
	 * @return int
	 */
	public static function memory_bytes( string $limit ): int {
		$limit = trim( $limit );
		if ( '-1' === $limit || '0' === $limit ) {
			return 0;
		}
		if ( ! preg_match( '/^(\d+)\s*([KMG]?)B?$/iD', $limit, $match ) ) {
			return -1;
		}
		$factor = match ( strtoupper( $match[2] ) ) {
			'G' => 1073741824,
			'M' => 1048576,
			'K' => 1024,
			default => 1,
		};
		$value = (int) $match[1];
		return $value > intdiv( PHP_INT_MAX, $factor ) ? PHP_INT_MAX : $value * $factor;
	}

	/**
	 * Read the permission bits on a measurable POSIX configuration file.
	 *
	 * @param string $file Trusted absolute configuration path.
	 * @return ?string
	 */
	public static function config_mode( string $file ): ?string {
		if ( '\\' === DIRECTORY_SEPARATOR || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		$permissions = fileperms( $file );
		return false === $permissions ? null : sprintf( '%04o', $permissions & 0777 );
	}

	/**
	 * Evaluate display policy for the current host environment.
	 *
	 * @param bool   $enabled Whether PHP displays errors.
	 * @param string $environment Host environment name.
	 * @return bool
	 */
	public static function display_safe( bool $enabled, string $environment ): bool {
		return ! $enabled || in_array( $environment, array( 'development', 'local' ), true );
	}
}
