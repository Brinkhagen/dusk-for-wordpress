<?php
namespace Dusk\Backup;

final class Database {
	public function __construct( private object $db ) {}

	public function origin(): array {
		return array(
			'home'   => get_option( 'home' ),
			'site'   => get_option( 'siteurl' ),
			'root'   => untrailingslashit( ABSPATH ),
			'prefix' => $this->db->prefix,
		);
	}

	public function snapshot( callable $work ): void {
		$db = $this->db;
		if ( defined( 'SQLITE_DB_DROPIN_VERSION' ) ) {
			$work();
			return;
		}
		Vault::check( false !== $db->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ), 'database' );
		Vault::check( false !== $db->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' ), 'database' );
		try {
			$work();
			Vault::check( false !== $db->query( 'COMMIT' ), 'database' );
		} catch ( \Throwable $error ) {
			$db->query( 'ROLLBACK' );
			throw $error;
		}
	}

	public function tables(): array {
		$names = $this->db->get_col( 'SHOW TABLES' );
		Vault::check( $names && ! $this->db->last_error, 'database' );
		return array_values(
			array_filter(
				$names,
				fn( $name ) =>
					str_starts_with( $name, $this->db->prefix ) && preg_match( '/^[A-Za-z0-9_]+$/D', $name )
			)
		);
	}

	private function schema( string $name ): array {
		$columns = $this->db->get_results( "SHOW COLUMNS FROM `{$name}`", ARRAY_A );
		Vault::check( $columns && ! $this->db->last_error, 'database' );
		return array_column( $columns, 'Type', 'Field' );
	}

	public function dump( string $name, string $path ): void {
		$file = new \SplFileObject( $path, 'xb' );
		Vault::check( (bool) $file, 'write' );
		$write = static function ( $value ) use ( $file ) {
			$line = json_encode( $value, JSON_THROW_ON_ERROR ) . "\n";
			Vault::check( $file->fwrite( $line ) === strlen( $line ), 'write' );
		};
		try {
			$write( $this->schema( $name ) );
			for ( $offset = 0; ; $offset += 250 ) {
				$rows = $this->db->get_results( "SELECT * FROM `{$name}` LIMIT 250 OFFSET {$offset}", ARRAY_A );
				Vault::check( is_array( $rows ) && ! $this->db->last_error, 'database' );
				foreach ( $rows as $row ) {
					$write( array_map( static fn( $v ) => $v === null ? null : base64_encode( $v ), $row ) );
				}
				if ( count( $rows ) < 250 ) {
					break;
				}
			}
		} finally {
			unset( $write, $file );
		}
	}

	public function restore( array $streams, ?Migration $migration = null ): void {
		$db      = $this->db;
		$allowed = $this->tables();
		$schemas = array();
		foreach ( $streams as $name => $handle ) {
			Vault::check( in_array( $name, $allowed, true ) && is_resource( $handle ), 'schema' );
			$schemas[ $name ] = $this->schema( $name );
			Vault::check( json_decode( fgets( $handle ), true ) === $schemas[ $name ], 'schema' );
			if ( ! defined( 'SQLITE_DB_DROPIN_VERSION' ) ) {
				$engine = $db->get_var(
					$db->prepare(
						'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
						$name
					)
				);
				Vault::check( $engine === 'InnoDB', 'schema' );
			}
		}
		Vault::check( false !== $db->query( 'START TRANSACTION' ), 'database' );
		try {
			foreach ( $streams as $name => $handle ) {
				Vault::check( false !== $db->query( "DELETE FROM `{$name}`" ), 'database' );
				while ( false !== ( $line = fgets( $handle ) ) ) {
					$row = json_decode( $line, true, 512, JSON_THROW_ON_ERROR );
					Vault::check( array_keys( $row ) === array_keys( $schemas[ $name ] ), 'schema' );
					$values = array_map( static fn( $v ) => $v === null ? null : base64_decode( $v, true ), $row );
					Vault::check( ! in_array( false, $values, true ), 'database' );
					if ( $migration ) {
						$values = $migration->row( $values, $schemas[ $name ] );
					}
					Vault::check( false !== $db->insert( $name, $values ), 'database' );
				}
				Vault::check( feof( $handle ), 'database' );
				unset( $streams[ $name ] );
			}
			Vault::check( false !== $db->query( 'COMMIT' ), 'database' );
			wp_cache_flush();
		} catch ( \Throwable $error ) {
			$db->query( 'ROLLBACK' );
			throw $error;
		}
	}
}
