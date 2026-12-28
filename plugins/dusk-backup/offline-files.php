<?php
/**
 * Shell-only filesystem driver for hosts without WordPress.
 *
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

/** Recovery kit driver. Distribution is separate from the WordPress ZIP. */
final class Offline_Files {
	public function get_contents( string $path ): string {
		return file_get_contents( $path );
	}

	public function put_contents( string $path, string $value, int $mode ): bool {
		return file_put_contents( $path, $value ) === strlen( $value ) && chmod( $path, $mode );
	}

	public function move( string $from, string $to, bool $overwrite = false ): bool {
		return ( $overwrite || ! file_exists( $to ) ) && rename( $from, $to );
	}

	public function copy( string $from, string $to, bool $overwrite, int $mode ): bool {
		return ( $overwrite || ! file_exists( $to ) ) && copy( $from, $to ) && chmod( $to, $mode );
	}

	public function delete( string $path ): bool {
		return unlink( $path );
	}

	public function is_writable( string $path ): bool {
		return is_writable( $path );
	}

	public function chmod( string $path, int $mode ): bool {
		return chmod( $path, $mode );
	}

	public function mkdir( string $path, int $mode ): bool {
		return mkdir( $path, $mode );
	}
}

function dusk_backup_offline_failure( string $reason ): never {
	throw new \RuntimeException( htmlspecialchars( $reason ) );
}

function dusk_backup_offline_json( array $value ): string {
	return json_encode( $value, JSON_THROW_ON_ERROR );
}
