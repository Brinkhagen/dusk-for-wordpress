<?php
/**
 * Stream site tables and restore rows under transaction control.
 *
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

/** Stream site tables and restore rows under transaction control. */
final class Database {
	/**
	 * Initialize the storage context.
	 *
	 * @param object $db Database adapter.
	 */
	public function __construct( private object $db ) {
		Vault::check( extension_loaded( 'sodium' ), 'sodium' );
	}

	/**
	 * Read canonical site locations for portable backups.
	 *
	 * @return array
	 */
	public function origin(): array {
		$origin = array(
			'home'   => get_option( 'home' ),
			'site'   => get_option( 'siteurl' ),
			'root'   => untrailingslashit( ABSPATH ),
			'prefix' => $this->db->prefix,
		);
		if ( is_multisite() ) {
			$network  = get_network();
			$domain   = $network->domain;
			$paths    = array();
			$portable = ! is_subdomain_install() && '/' === $network->path && is_main_site() && 1 === (int) get_main_site_id() && 1 === (int) $network->id;
			foreach ( get_sites( array( 'number' => 0 ) ) as $site ) {
				$portable                = $portable && $domain === $site->domain && ! $site->deleted && ! $site->archived;
				$paths[ $site->blog_id ] = $site->path;
			}
			ksort( $paths );
			$origin['domain']   = $domain;
			$origin['topology'] = $portable ? hash( 'sha256', wp_json_encode( $paths ) ) : '';
		}
		return $origin;
	}

	/**
	 * Hold a consistent read view while collecting transactional tables.
	 *
	 * @param callable $work Read operation.
	 * @return void
	 * @throws \Throwable When validation or execution fails.
	 */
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

	/**
	 * List eligible site tables.
	 *
	 * @return array
	 */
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

	/**
	 * Map column names to server types.
	 *
	 * @param string $name Entry name.
	 * @return array
	 */
	private function schema( string $name ): array {
		$columns = $this->db->get_results( "SHOW COLUMNS FROM `{$name}`", ARRAY_A );
		Vault::check( $columns && ! $this->db->last_error, 'database' );
		return array_column( $columns, 'Type', 'Field' );
	}

	/**
	 * Write binary-safe rows in bounded pages.
	 *
	 * @param string $name Entry name.
	 * @param string $path Destination file.
	 * @return void
	 */
	public function dump( string $name, string $path ): void {
		$file = new \SplFileObject( $path, 'xb' );
		Vault::check( (bool) $file, 'write' );
		$write = static function ( $value ) use ( $file ) {
			$line = wp_json_encode( $value, JSON_THROW_ON_ERROR ) . "\n";
			Vault::check( $file->fwrite( $line ) === strlen( $line ), 'write' );
		};
		try {
			$write( $this->schema( $name ) );
			for ( $offset = 0; ; $offset += 250 ) {
				$rows = $this->db->get_results( "SELECT * FROM `{$name}` LIMIT 250 OFFSET {$offset}", ARRAY_A );
				Vault::check( is_array( $rows ) && ! $this->db->last_error, 'database' );
				foreach ( $rows as $row ) {
					$write( array_map( static fn( $v ) => null === $v ? null : sodium_bin2base64( $v, SODIUM_BASE64_VARIANT_ORIGINAL ), $row ) );
				}
				if ( count( $rows ) < 250 ) {
					break;
				}
			}
		} finally {
			unset( $write, $file );
		}
	}

	/**
	 * Validate table compatibility and replace rows transactionally.
	 *
	 * @param array          $streams Open row streams.
	 * @param Migration|null $migration Optional target mapping.
	 * @return void
	 * @throws \Throwable When validation or execution fails.
	 */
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
				Vault::check( 'InnoDB' === $engine, 'schema' );
			}
		}
		Vault::check( false !== $db->query( 'START TRANSACTION' ), 'database' );
		try {
			foreach ( $streams as $name => $handle ) {
				Vault::check( false !== $db->query( "DELETE FROM `{$name}`" ), 'database' );
				while ( ! feof( $handle ) ) {
					$line = fgets( $handle );
					if ( false === $line ) {
						break;
					}
					$row = json_decode( $line, true, 512, JSON_THROW_ON_ERROR );
					Vault::check( array_keys( $row ) === array_keys( $schemas[ $name ] ), 'schema' );
					$values = array_map( static fn( $v ) => null === $v ? null : sodium_base642bin( $v, SODIUM_BASE64_VARIANT_ORIGINAL ), $row );
					// Sodium rejects malformed Base64 by throwing before any row is inserted.
					if ( $migration ) {
						$values = $migration->row( $values, $schemas[ $name ], $name );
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
