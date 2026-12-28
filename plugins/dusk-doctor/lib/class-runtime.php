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

final class Runtime {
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

	public static function config_mode( string $file ): ?string {
		if ( '\\' === DIRECTORY_SEPARATOR || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		$permissions = fileperms( $file );
		return false === $permissions ? null : sprintf( '%04o', $permissions & 0777 );
	}

	public static function display_safe( bool $enabled, string $environment ): bool {
		return ! $enabled || in_array( $environment, array( 'development', 'local' ), true );
	}
}
