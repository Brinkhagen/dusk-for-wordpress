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
	 * @param array  $selected Approved table names for references.
	 * @return string
	 */
	public static function create( string $name, string $definition, array $selected = array() ): string {
		$id    = '`[A-Za-z0-9_]{1,64}`';
		$token = '[A-Za-z0-9_]{1,64}';
		Vault::check( preg_match( "/^$token$/D", $name ) && strlen( $definition ) < 1048576, 'schema' );
		$lines = explode( "\n", $definition );
		Vault::check( preg_match( "/^CREATE TABLE $id \\($/D", array_shift( $lines ) ), 'schema' );
		$end = array_pop( $lines );
		Vault::check( $end && preg_match( "/^\\) ENGINE=InnoDB(?: AUTO_INCREMENT=[0-9]+)? DEFAULT CHARSET=$token(?: COLLATE=$token)?(?: ROW_FORMAT=(?:DYNAMIC|COMPACT))?$/iD", $end ), 'schema' );
		$literal  = "'(?:[^'\\\\\\r\\n]|'')*+'";
		$type     = '(?:(?:tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|bit|year|char|varchar|binary|varbinary|date|datetime|timestamp|time|(?:tiny|medium|long)?(?:blob|text)|json)(?:\\([0-9]+(?:,[0-9]+)?\\))?|(?:enum|set)\\(' . $literal . '(?:,' . $literal . ')*\\))';
		$column   = "/^$id $type(?: unsigned)?(?: zerofill)?(?: CHARACTER SET $token)?(?: COLLATE $token)?(?: NOT NULL| NULL)?(?: DEFAULT (?:NULL|$literal|-?[0-9]+(?:\\.[0-9]+)?|current_timestamp(?:\\([0-6]?\\))?))?(?: ON UPDATE current_timestamp(?:\\([0-6]?\\))?)?(?: AUTO_INCREMENT)?(?: COMMENT $literal)?$/iD";
		$key      = "$id(?:\\([0-9]+\\))?(?: DESC| ASC)?";
		$index    = "/^(?:PRIMARY KEY|(?:UNIQUE |FULLTEXT )?KEY $id) \\($key(?:,$key)*\\)(?: USING BTREE)?$/iD";
		$computed = "~^$id $type(?: unsigned)? GENERATED ALWAYS AS \\(\\(?$id [*+/-] [0-9]+\\)?\\) (?:STORED|VIRTUAL)$~iD";
		$rule     = '(?:RESTRICT|CASCADE|SET NULL|NO ACTION)';
		$foreign  = "/^CONSTRAINT $id FOREIGN KEY \\($id(?:, ?$id)*\\) REFERENCES `($token)` \\($id(?:, ?$id)*\\)(?: ON DELETE $rule)?(?: ON UPDATE $rule)?$/iD";
		foreach ( $lines as &$line ) {
			$line = rtrim( trim( $line ), ',' );
			if ( preg_match( $foreign, $line, $match ) ) {
				Vault::check( in_array( $match[1], $selected, true ), 'schema' );
				continue;
			}
			Vault::check( preg_match( $column, $line ) || preg_match( $index, $line ) || preg_match( $computed, $line ), 'schema' );
		}
		unset( $line );
		Vault::check( ! empty( $lines ), 'schema' );
		return "CREATE TABLE `{$name}` (" . implode( ',', $lines ) . $end;
	}

	/**
	 * Order parent tables before children and reject cycles and external dependants.
	 *
	 * @param array $nodes Tables indexed by name.
	 * @param array $edges Child and parent pairs.
	 * @return array
	 */
	public static function ordered( array $nodes, array $edges ): array {
		$parents = array();
		foreach ( $edges as $edge ) {
			list( $child, $parent ) = array_values( $edge );
			if ( isset( $nodes[ $parent ] ) ) {
				Vault::check( isset( $nodes[ $child ] ), 'schema' );
				$parents[ $child ][ $parent ] = true;
			}
		}
		$result = array();
		while ( $nodes ) {
			$prior = count( $nodes );
			foreach ( $nodes as $name => $item ) {
				if ( ! array_intersect_key( $parents[ $name ] ?? array(), $nodes ) ) {
					$result[ $name ] = $item;
					unset( $nodes[ $name ] );
				}
			}
			Vault::check( count( $nodes ) < $prior, 'schema' );
		}
		return $result;
	}

	/**
	 * Compile the entire creation plan before executing any DDL.
	 *
	 * @param array $missing Original definitions by name.
	 * @param array $selected Selected table names.
	 * @return array
	 */
	public static function creation( array $missing, array $selected ): array {
		$edges = array();
		foreach ( $missing as $name => $definition ) {
			$missing[ $name ] = self::create( $name, $definition, $selected );
			preg_match_all( '/ REFERENCES `([a-zA-Z0-9_]+)` /i', $missing[ $name ], $matches );
			foreach ( $matches[1] as $parent ) {
				$edges[] = array( $name, $parent );
			}
		}
		return self::ordered( $missing, $edges );
	}

	/**
	 * Resolve live InnoDB dependencies without disabling foreign key checks.
	 *
	 * @param array    $streams Selected streams.
	 * @param callable $read Query returning associative rows.
	 * @return array
	 */
	public static function plan( array $streams, callable $read ): array {
		$edges    = $read( "SELECT IF(TABLE_SCHEMA=DATABASE(),TABLE_NAME,'') AS child, REFERENCED_TABLE_NAME AS parent_name FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL" );
		$triggers = $read( 'SELECT EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()' );
		foreach ( $triggers as $trigger ) {
			Vault::check( ! isset( $streams[ $trigger['EVENT_OBJECT_TABLE'] ] ), 'schema' );
		}
		$generated = array();
		foreach ( $read( "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND EXTRA LIKE '% GENERATED%'" ) as $column ) {
			$generated[ $column['TABLE_NAME'] ][ $column['COLUMN_NAME'] ] = true;
		}
		return array( self::ordered( $streams, $edges ), $generated );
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
