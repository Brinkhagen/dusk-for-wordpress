<?php
/**
 * Local PDO recovery for matching, existing MySQL and MariaDB schemas.
 *
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

use PDO;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

require_once __DIR__ . '/src/class-schema.php';

final class Offline_Database {
	private PDO $pdo;
	private string $prefix;

	public function __construct() {
		$name = (string) getenv( 'DUSK_DB_NAME' );
		$port = (int) ( getenv( 'DUSK_DB_PORT' ) ?: 3306 );
		$this->prefix = (string) getenv( 'DUSK_DB_PREFIX' );
		Vault::check( preg_match( '/^[a-zA-Z0-9_-]+$/D', $name ) && preg_match( '/^[a-zA-Z0-9_]+$/D', $this->prefix ) && $port > 0 && $port < 65536, 'database' );
		$this->pdo = new PDO(
			"mysql:host=127.0.0.1;port={$port};dbname={$name};charset=utf8mb4",
			getenv( 'DUSK_DB_USER' ),
			getenv( 'DUSK_DB_PASSWORD' ),
			[ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false ]
		);
	}

	public function tables(): array {
		$tables = $this->pdo->query( 'SHOW TABLES' )->fetchAll( PDO::FETCH_COLUMN );
		return array_values( array_filter( $tables, fn( $table ) => str_starts_with( $table, $this->prefix ) && preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) ) );
	}

	private function schema( string $table ): array {
		$query = $this->pdo->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?' );
		$query->execute( [ $table ] );
		Vault::check( 'InnoDB' === $query->fetchColumn(), 'schema' );
		return array_column( $this->pdo->query( "SHOW COLUMNS FROM `{$table}`" )->fetchAll( PDO::FETCH_ASSOC ), 'Type', 'Field' );
	}

	public function snapshot( callable $work ): void {
		$this->pdo->exec( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
		$this->pdo->beginTransaction();
		try {
			$work();
			$this->pdo->commit();
		} catch ( \Throwable $error ) {
			$this->pdo->rollBack();
			throw $error;
		}
	}

	public function dump( string $table, string $path ): void {
		Vault::check( in_array( $table, $this->tables(), true ), 'schema' );
		$file = new \SplFileObject( $path, 'xb' );
		$write = static function ( $row ) use ( $file ) {
			$line = json_encode( $row, JSON_THROW_ON_ERROR ) . "\n";
			Vault::check( $file->fwrite( $line ) === strlen( $line ), 'write' );
		};
		$write( [ 'columns' => $this->schema( $table ), 'definition' => $this->pdo->query( "SHOW CREATE TABLE `{$table}`" )->fetchColumn(1) ] );
		$this->pdo->setAttribute( PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false );
		try {
			$rows = $this->pdo->query( "SELECT * FROM `{$table}`" );
			while ( $row = $rows->fetch( PDO::FETCH_ASSOC ) ) {
				$write( array_map( static fn( $v ) => null === $v ? null : base64_encode( $v ), $row ) );
			}
			$rows->closeCursor();
		} finally {
			$this->pdo->setAttribute( PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true );
		}
	}

	public function restore( array $streams, $migration = null ): void {
		Vault::check( null === $migration, 'origin' );
		$allowed = $this->tables();
		$columns = [];
		$create = [];
		$headers = [];
		foreach ( $streams as $table => $handle ) {
			Vault::check( is_resource( $handle ) && str_starts_with( $table, $this->prefix ), 'schema' );
			$header = Schema::read( $handle );
			if ( ! in_array( $table, $allowed, true ) ) {
				$create[$table]=$header['definition'] ?? '';
			}
			$headers[$table]=$header;
		}
		foreach (Schema::creation($create,array_keys($streams)) as $statement) {
			$this->pdo->exec($statement);
		}
		foreach ($headers as $table=>$header) {
			$schema = $this->schema( $table );
			Vault::check( $header['columns'] === $schema, 'schema' );
			$columns[ $table ] = array_keys( $schema );
		}
		[$streams,$generated]=Schema::plan($streams, fn($sql)=>$this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
		$this->snapshot( function () use ( $streams, $columns, $generated ) {
			foreach (array_reverse(array_keys($streams)) as $table) {
				$this->pdo->exec("DELETE FROM `{$table}`");
			}
			foreach ( $streams as $table => $handle ) {
				$writable=array_diff($columns[$table],array_keys($generated[$table]??[]));
				$fields = implode( ',', array_map( static fn( $field ) => '`' . str_replace( '`', '``', $field ) . '`', $writable ) );
				$marks = implode( ',', array_fill( 0, count( $writable ), '?' ) );
				$insert = $this->pdo->prepare( "INSERT INTO `{$table}` ({$fields}) VALUES ({$marks})" );
				while ( false !== ( $line = fgets( $handle ) ) ) {
					$row = json_decode( $line, true, 512, JSON_THROW_ON_ERROR );
					Vault::check( array_keys( $row ) === $columns[ $table ], 'schema' );
					$values = array_map( static fn( $v ) => null === $v ? null : base64_decode( $v, true ), $row );
					Vault::check( ! in_array( false, $values, true ), 'database' );
					$insert->execute( array_values( array_diff_key($values,$generated[$table]??[]) ) );
				}
				Vault::check( feof( $handle ), 'database' );
			}
		} );
	}
}
