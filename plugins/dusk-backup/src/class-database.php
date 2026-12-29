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
			$routes   = array();
			$portable = '/' === $network->path && is_main_site() && 1 === (int) get_main_site_id() && 1 === (int) $network->id;
			foreach ( get_sites( array( 'number' => 0 ) ) as $site ) {
				$label = trim( $site->path, '/' );
				if ( $domain !== $site->domain ) {
					$portable = $portable && is_subdomain_install() && '/' === $site->path && str_ends_with( $site->domain, '.' . $domain );
					$label    = substr( $site->domain, 0, -strlen( '.' . $domain ) );
				}
				$portable                 = $portable && ! $site->deleted && ! $site->archived && ( 1 === (int) $site->blog_id ? '' === $label : preg_match( '/^[a-z0-9-]+$/D', $label ) );
				$paths[ $site->blog_id ]  = '' === $label ? '/' : '/' . $label . '/';
				$routes[ $site->blog_id ] = array( $site->domain, $site->path );
			}
			ksort( $paths );
			$origin['domain']   = $domain;
			$origin['routes']   = $routes;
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
		$session = $this->session();
		Vault::check( false !== $db->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ), 'database' );
		Vault::check( false !== $db->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' ), 'database' );
		try {
			$work();
			Vault::check( $session === $db->get_var( 'SELECT @dusk_backup_session' ), 'database' );
			Vault::check( false !== $db->query( 'COMMIT' ), 'database' );
		} catch ( \Throwable $error ) {
			$db->query( 'ROLLBACK' );
			throw $error;
		}
	}

	/**
	 * Detect automatic reconnects even when the database reuses connection IDs.
	 *
	 * @return string
	 */
	private function session(): string {
		$token = bin2hex( random_bytes( 16 ) );
		Vault::check( false !== $this->db->query( $this->db->prepare( 'SET @dusk_backup_session = %s', $token ) ), 'database' );
		return $token;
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
	 * @param string        $name Entry name.
	 * @param string        $path Destination file.
	 * @param callable|null $cache Private page store for queued exports.
	 * @return void
	 */
	public function dump( string $name, string $path, ?callable $cache = null ): void {
		$file = new \SplFileObject( $path, 'xb' );
		Vault::check( (bool) $file, 'write' );
		$write = static function ( $value ) use ( $file ) {
			$line = wp_json_encode( $value, JSON_THROW_ON_ERROR ) . "\n";
			Vault::check( $file->fwrite( $line ) === strlen( $line ), 'write' );
		};
		try {
			$header = $this->schema( $name );
			$order  = '';
			$proof  = '';
			$quote  = static fn( $field ) => '`' . str_replace( '`', '``', $field ) . '`';
			if ( ! defined( 'SQLITE_DB_DROPIN_VERSION' ) ) {
				$keys = $this->db->get_results( "SHOW INDEX FROM `{$name}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
				Vault::check( is_array( $keys ) && ! $this->db->last_error, 'schema' );
				if ( $keys ) {
					$order = ' ORDER BY ' . implode( ',', array_map( $quote, array_column( $keys, 'Column_name' ) ) );
					$parts = array_map( static fn( $field ) => 'COALESCE(SHA2(CAST(' . $quote( $field ) . " AS BINARY),256),'-')", array_keys( $header ) );
					$proof = 'SHA2(CONCAT(' . implode( ',', $parts ) . '),256)';
				}
				$definition = $this->db->get_var( "SHOW CREATE TABLE `{$name}`", 1 );
				Vault::check( is_string( $definition ), 'schema' );
				$header = array(
					'columns'    => $header,
					'definition' => $definition,
				);
			}
			$write( $header );
			for ( $offset = 0; ; $offset += 250 ) {
				$source = " FROM `{$name}`{$order} LIMIT 250 OFFSET {$offset}";
				$slot   = $cache && $proof ? hash( 'sha256', wp_json_encode( array( $header, $source ), JSON_THROW_ON_ERROR ) ) : '';
				$page   = $slot ? $cache( $slot ) : null;
				if ( $page ) {
					// Never splice data from an older transaction into a changed snapshot.
					$actual = $this->db->get_col( 'SELECT ' . $proof . $source );
					Vault::check( ! $this->db->last_error, 'database' );
					if ( $actual === $page['proof'] ) {
						Vault::check( $file->fwrite( $page['data'] ) === strlen( $page['data'] ), 'write' );
						if ( count( $actual ) < 250 ) {
							break;
						}
						continue;
					}
				}
				$rows = $this->db->get_results( 'SELECT *' . $source, ARRAY_A );
				Vault::check( is_array( $rows ) && ! $this->db->last_error, 'database' );
				$block  = '';
				$hashes = array();
				foreach ( $rows as $row ) {
					$encoded = array_map( static fn( $v ) => null === $v ? null : sodium_bin2base64( $v, SODIUM_BASE64_VARIANT_ORIGINAL ), $row );
					$write( $encoded );
					if ( $slot ) {
						$block .= wp_json_encode( $encoded, JSON_THROW_ON_ERROR ) . "\n";
						if ( strlen( $block ) > 4194304 ) {
							$slot  = '';
							$block = '';
							continue;
						}
						$hashes[] = hash( 'sha256', implode( '', array_map( static fn( $v ) => null === $v ? '-' : hash( 'sha256', $v ), $row ) ) );
					}
				}
				if ( $slot && $rows ) {
					$cache(
						$slot,
						array(
							'data'  => $block,
							'proof' => $hashes,
						)
					);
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
		$create  = array();
		$headers = array();
		foreach ( $streams as $name => $handle ) {
			Vault::check( is_resource( $handle ) && str_starts_with( $name, $db->prefix ), 'schema' );
			$header = Schema::read( $handle );
			if ( ! in_array( $name, $allowed, true ) ) {
				Vault::check( ! defined( 'SQLITE_DB_DROPIN_VERSION' ) && isset( $header['definition'] ), 'schema' );
				$create[ $name ] = $header['definition'];
			}
			$headers[ $name ] = $header['columns'];
		}
		foreach ( Schema::creation( $create, array_keys( $streams ) ) as $statement ) {
			Vault::check( false !== $db->query( $statement ), 'schema' );
		}
		foreach ( $headers as $name => $columns ) {
			$schemas[ $name ] = $this->schema( $name );
			Vault::check( $columns === $schemas[ $name ], 'schema' );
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
		$generated = array();
		if ( ! defined( 'SQLITE_DB_DROPIN_VERSION' ) ) {
			list( $streams, $generated ) = Schema::plan(
				$streams,
				static function ( $sql ) use ( $db ) {
					$rows = $db->get_results( $sql, ARRAY_A );
					Vault::check( is_array( $rows ) && ! $db->last_error, 'schema' );
					return $rows;
				}
			);
		}
		$session = defined( 'SQLITE_DB_DROPIN_VERSION' ) ? '' : $this->session();
		$guard   = $session ? $db->prepare( ' WHERE @dusk_backup_session = %s', $session ) : '';
		Vault::check( false !== $db->query( 'START TRANSACTION' ), 'database' );
		try {
			foreach ( array_reverse( array_keys( $streams ) ) as $name ) {
				Vault::check( false !== $db->query( "DELETE FROM `{$name}`" . $guard ), 'database' );
			}
			foreach ( $streams as $name => $handle ) {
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
					$values = array_diff_key( $values, $generated[ $name ] ?? array() );
					if ( ! $session ) {
						Vault::check( false !== $db->insert( $name, $values ), 'database' );
						continue;
					}
					$fields = implode( ',', array_map( static fn( $field ) => '`' . str_replace( '`', '``', $field ) . '`', array_keys( $values ) ) );
					$cells  = array_map( static fn( $value ) => null === $value ? 'NULL' : $db->prepare( '%s', $value ), $values );
					$sql    = "INSERT INTO `{$name}` ($fields) SELECT " . implode( ',', $cells ) . ' FROM DUAL' . $guard;
					Vault::check( 1 === $db->query( $sql ), 'database' );
				}
				Vault::check( feof( $handle ), 'database' );
				unset( $streams[ $name ] );
			}
			Vault::check( false !== $db->query( 'COMMIT' ), 'database' );
			Vault::check( ! $session || $session === $db->get_var( 'SELECT @dusk_backup_session' ), 'database' );
			wp_cache_flush();
		} catch ( \Throwable $error ) {
			$db->query( 'ROLLBACK' );
			throw $error;
		}
	}

	/**
	 * Lock an existing post and restrict deployment to reviewed editorial fields.
	 *
	 * @param object $db Database adapter.
	 * @param int    $id Post ID.
	 * @param array  $value Baseline row.
	 * @param array  $next Staged row.
	 * @param bool   $preview Read only.
	 * @param string $token Connection marker.
	 */
	private static function check_post( object $db, int $id, array $value, array $next, bool $preview, string $token ): void {
		$table = $db->posts;
		Vault::check( 'InnoDB' === $db->get_var( $db->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ), 'schema' );
		$current = $db->get_row( $db->prepare( "SELECT post_type, post_status, post_name, post_author, post_parent, post_title, post_content, post_excerpt FROM `{$table}` WHERE ID = %d AND post_password = '' FOR UPDATE", $id ), ARRAY_A );
		Vault::check( $current === $value && $next !== $value && array_slice( $value, 0, 5 ) === array_slice( $next, 0, 5 ), 'conflict' );
		Vault::check( current_user_can( 'unfiltered_html' ) && current_user_can( 'edit_post', $id ), 'stage' );
		if ( ! $preview ) {
			$sql = "UPDATE `{$table}` SET post_title = %s, post_content = %s, post_excerpt = %s, post_modified = %s, post_modified_gmt = %s WHERE ID = %d AND @dusk_backup_session = %s";
			Vault::check( 1 === $db->query( $db->prepare( $sql, $next['post_title'], $next['post_content'], $next['post_excerpt'], current_time( 'mysql' ), current_time( 'mysql', true ), $id, $token ) ), 'conflict' );
		}
	}

	/**
	 * Compare each row with the pinned baseline inside the same transaction.
	 *
	 * @param array $before Source.
	 * @param array $after Reviewed replacement.
	 * @param bool  $preview Read only.
	 * @return void
	 * @throws \Throwable When an intervening change is detected.
	 */
	public function promote( array $before, array $after, bool $preview ): void {
		$db    = $this->db;
		$table = $db->options;
		Vault::check( ! defined( 'SQLITE_DB_DROPIN_VERSION' ) && 'InnoDB' === $db->get_var( $db->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ), 'schema' );
		$token = $this->session();
		Vault::check( false !== $db->query( 'START TRANSACTION' ), 'database' );
		try {
			foreach ( $before as $key => $value ) {
				if ( str_starts_with( $key, 'post:' ) ) {
					$id   = (int) substr( $key, 5 );
					$next = $after[ $key ];
					self::check_post( $db, $id, $value, $next, $preview, $token );
					continue;
				}
				$current = $db->get_row( $db->prepare( "SELECT option_value FROM `{$table}` WHERE option_name = %s FOR UPDATE", $key ), ARRAY_A );
				Vault::check( $current && $value === $current['option_value'] && $value !== $after[ $key ], 'conflict' );
				if ( ! $preview ) {
					Vault::check( 1 === $db->query( $db->prepare( "UPDATE `{$table}` SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s AND @dusk_backup_session = %s", $after[ $key ], $key, $value, $token ) ), 'conflict' );
				}
			}
			Vault::check( false !== $db->query( 'COMMIT' ) && $token === $db->get_var( 'SELECT @dusk_backup_session' ), 'database' );
			wp_cache_flush();
		} catch ( \Throwable $error ) {
			$db->query( 'ROLLBACK' );
			throw $error;
		}
	}
}
