<?php
/**
 * Restricted InnoDB schema reconstruction for previously absent tables.
 *
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

/** Never run an archived SQL statement. Compile supported fragments only. */
final class Schema {
	/**
	 * Compile a validated server definition under the local table name.
	 *
	 * @param string $name Local table.
	 * @param string $definition Original server description.
	 * @return string
	 */
	public static function create( string $name, string $definition ): string {
		$id    = '`[A-Za-z0-9_]{1,64}`';
		$token = '[A-Za-z0-9_]{1,64}';
		Vault::check( preg_match( "/^$token$/D", $name ) && strlen( $definition ) < 1048576, 'schema' );
		$lines = explode( "\n", $definition );
		Vault::check( preg_match( "/^CREATE TABLE $id \\($/D", array_shift( $lines ) ), 'schema' );
		$end = array_pop( $lines );
		Vault::check( $end && preg_match( "/^\\) ENGINE=InnoDB(?: AUTO_INCREMENT=[0-9]+)? DEFAULT CHARSET=$token(?: COLLATE=$token)?(?: ROW_FORMAT=(?:DYNAMIC|COMPACT))?$/iD", $end ), 'schema' );
		$literal = "'(?:[^'\\\\\\r\\n]|'')*+'";
		$type    = '(?:(?:tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|bit|year|char|varchar|binary|varbinary|date|datetime|timestamp|time|(?:tiny|medium|long)?(?:blob|text)|json)(?:\\([0-9]+(?:,[0-9]+)?\\))?|(?:enum|set)\\(' . $literal . '(?:,' . $literal . ')*\\))';
		$column  = "/^$id $type(?: unsigned)?(?: zerofill)?(?: CHARACTER SET $token)?(?: COLLATE $token)?(?: NOT NULL| NULL)?(?: DEFAULT (?:NULL|$literal|-?[0-9]+(?:\\.[0-9]+)?|current_timestamp(?:\\([0-6]?\\))?))?(?: ON UPDATE current_timestamp(?:\\([0-6]?\\))?)?(?: AUTO_INCREMENT)?(?: COMMENT $literal)?$/iD";
		$key     = "$id(?:\\([0-9]+\\))?(?: DESC| ASC)?";
		$index   = "/^(?:PRIMARY KEY|(?:UNIQUE |FULLTEXT )?KEY $id) \\($key(?:,$key)*\\)(?: USING BTREE)?$/iD";
		foreach ( $lines as &$line ) {
			$line = rtrim( trim( $line ), ',' );
			Vault::check( preg_match( $column, $line ) || preg_match( $index, $line ), 'schema' );
		}
		unset( $line );
		Vault::check( ! empty( $lines ), 'schema' );
		return "CREATE TABLE `{$name}` (" . implode( ',', $lines ) . $end;
	}

	/**
	 * Accept original type maps as well as schema-bearing headers.
	 *
	 * @param resource $handle Input.
	 * @return array
	 */
	public static function read( $handle ): array {
		$header = json_decode( fgets( $handle, 2097152 ), true, 16, JSON_THROW_ON_ERROR );
		Vault::check( is_array( $header ), 'schema' );
		return is_array( $header['columns'] ?? null ) ? $header : array( 'columns' => $header );
	}
}
