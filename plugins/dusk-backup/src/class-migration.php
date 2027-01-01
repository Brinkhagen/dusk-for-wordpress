<?php
/**
 * Data-only migration of WordPress row values.
 *
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

/** Rewrites string lengths without instantiating archived objects. */
final class Migration {
	/**
	 * Plain and JSON-escaped replacements.
	 *
	 * @var array
	 */
	private array $map = array();

	/**
	 * Distinct source lengths, longest first.
	 *
	 * @var int[]
	 */
	private array $lengths = array();

	/**
	 * Candidate URL schemes and filesystem roots.
	 *
	 * @var string
	 */
	private string $starts;

	/**
	 * Construct an origin-to-target mapping.
	 *
	 * @param array $source Source metadata.
	 * @param array $target Target metadata.
	 */
	public function __construct( private array $source, private array $target ) {
		if ( isset( $source['domain'] ) || isset( $target['domain'] ) ) {
			Vault::check( ! empty( $source['topology'] ) && ( $target['topology'] ?? '' ) === $source['topology'], 'network' );
			foreach ( array( $source, $target ) as $location ) {
				Vault::check( ! empty( $location['domain'] ) && in_array( $location['home'], array( 'https://' . $location['domain'], 'http://' . $location['domain'] ), true ) && $location['home'] === $location['site'], 'network' );
			}
		}
		foreach ( $source['routes'] ?? array() as $id => $route ) {
			$next = $target['routes'][ $id ] ?? null;
			Vault::check( $next && isset( $route[0], $route[1] ), 'network' );
			$from = strstr( $source['home'], '://', true ) . '://' . $route[0] . $route[1];
			$to   = strstr( $target['home'], '://', true ) . '://' . $next[0] . $next[1];
			$from = rtrim( $from, '/' );
			$to   = rtrim( $to, '/' );
			Vault::check( ! isset( $this->map[ $from ] ) || $this->map[ $from ] === $to, 'network' );
			$this->map[ $from ]                           = $to;
			$this->map[ str_replace( '/', '\/', $from ) ] = str_replace( '/', '\/', $to );
		}
		foreach ( array( 'home', 'site', 'root' ) as $key ) {
			$from = $source[ $key ] ?? '';
			$to   = $target[ $key ] ?? '';
			Vault::check( is_string( $from ) && strlen( $from ) > 1 && is_string( $to ) && strlen( $to ) > 1, 'origin' );
			if ( $from !== $to ) {
				Vault::check( ! isset( $this->map[ $from ] ) || $this->map[ $from ] === $to, 'origin' );
				$this->map[ $from ]                           = $to;
				$this->map[ str_replace( '/', '\/', $from ) ] = str_replace( '/', '\/', $to );
				$this->map[ str_replace( '\\', '/', $from ) ] = str_replace( '\\', '/', $to );
			}
		}
		$this->lengths = array_unique( array_map( 'strlen', array_keys( $this->map ) ) );
		rsort( $this->lengths, SORT_NUMERIC );
		$roots        = array( $source['root'], str_replace( '\\', '/', $source['root'] ), str_replace( '/', '\/', $source['root'] ) );
		$this->starts = '~https?:|' . implode( '|', array_map( fn( $path ) => preg_quote( $path, '~' ), $roots ) ) . '~';
		foreach ( array( $source, $target ) as $origin ) {
			Vault::check( ! empty( $origin['prefix'] ) && preg_match( '/^[a-zA-Z0-9_]+$/D', $origin['prefix'] ), 'origin' );
		}
	}

	/**
	 * Translate only table names from the declared installation.
	 *
	 * @param string $name Original name.
	 * @return string
	 */
	public function table( string $name ): string {
		Vault::check( str_starts_with( $name, $this->source['prefix'] ), 'schema' );
		return $this->target['prefix'] . substr( $name, strlen( $this->source['prefix'] ) );
	}

	/**
	 * Translate textual cells and prefix-bound role settings.
	 *
	 * @param array  $row Data cells.
	 * @param array  $schema MySQL column types.
	 * @param string $table Destination table.
	 * @return array
	 */
	public function row( array $row, array $schema, string $table = '' ): array {
		$route = null;
		if ( isset( $this->source['routes'] ) && $table === $this->target['prefix'] . 'blogs' ) {
			$id = $row['blog_id'];
			Vault::check( ( $this->source['routes'][ $id ] ?? null ) === array( $row['domain'], $row['path'] ), 'network' );
			$route = $this->target['routes'][ $id ];
		}
		foreach ( $row as $key => $value ) {
			if ( $route && in_array( $key, array( 'domain', 'path' ), true ) ) {
				$row[ $key ] = $route[ 'domain' === $key ? 0 : 1 ];
				continue;
			}
			if ( ! is_string( $value ) || preg_match( '/blob|binary|geometry/i', $schema[ $key ] ) ) {
				continue;
			}
			if ( 'domain' === $key && isset( $this->source['domain'] ) && in_array( $table, array( $this->target['prefix'] . 'site', $this->target['prefix'] . 'blogs' ), true ) ) {
				Vault::check( $value === $this->source['domain'], 'network' );
				$row[ $key ] = $this->target['domain'];
			} elseif ( in_array( $key, array( 'option_name', 'meta_key' ), true ) && str_starts_with( $value, $this->source['prefix'] ) ) {
				$row[ $key ] = $this->table( $value );
			} elseif ( 'guid' !== $key ) {
				$row[ $key ] = $this->rewrite( $value );
			}
		}
		return $row;
	}

	/**
	 * Match complete authorities and route segments without rewriting adjacent sites.
	 *
	 * @param string $value Text containing source URLs or filesystem paths.
	 */
	private function replace_paths( string $value ): string {
		$output = '';
		$offset = 0;
		while ( preg_match( $this->starts, $value, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$pos     = $match[0][1];
			$output .= substr( $value, $offset, $pos - $offset );
			foreach ( $this->lengths as $length ) {
				$key = substr( $value, $pos, $length );
				if ( ! isset( $this->map[ $key ] ) ) {
					continue;
				}
				$end = $pos + strlen( $key );
				if ( isset( $value[ $end ] ) && ! str_contains( "/\\?#\"'<> \t\r\n),;]}", $value[ $end ] ) ) {
					continue;
				}
				$output .= $this->map[ $key ];
				$offset  = $end;
				continue 2;
			}
			$output .= $match[0][0];
			$offset  = $pos + strlen( $match[0][0] );
		}
		return $output . substr( $value, $offset );
	}

	/**
	 * Handle nested serialized values, including double serialization.
	 *
	 * @param string $value Cell or serialized string payload.
	 * @param int    $depth Recursion depth.
	 * @return string
	 */
	public function rewrite( string $value, int $depth = 0 ): string {
		if ( isset( $this->map[ $value . '/' ] ) ) {
			return rtrim( $this->map[ $value . '/' ], '/' );
		}
		if ( strtr( $value, $this->map ) === $value ) {
			return $value;
		}
		if ( ! preg_match( '/^(?:a|O|s|C):[0-9]+:/D', $value ) ) {
			return $this->replace_paths( $value );
		}
		$offset = 0;
		$result = $this->token( $value, $offset, $depth );
		Vault::check( strlen( $value ) === $offset, 'serialized' );
		return $result;
	}

	/**
	 * Read one supported serialized token. Reject unsupported custom encodings.
	 *
	 * @param string $data Serialized byte sequence.
	 * @param int    $pos Byte cursor.
	 * @param int    $depth Recursion depth.
	 * @return string
	 */
	private function token( string $data, int &$pos, int $depth ): string {
		Vault::check( $depth < 128, 'serialized' );
		if ( preg_match( '/\G(?:N;|[bidrR]:[^;]*;)/', $data, $match, 0, $pos ) ) {
			$pos += strlen( $match[0] );
			return $match[0];
		}
		if ( preg_match( '/\Gs:(\d+):"/', $data, $match, 0, $pos ) ) {
			$pos   += strlen( $match[0] );
			$length = (int) $match[1];
			$text   = substr( $data, $pos, $length );
			$pos   += strlen( $text );
			Vault::check( strlen( $text ) === $length && '";' === substr( $data, $pos, 2 ), 'serialized' );
			$pos += 2;
			$text = $this->rewrite( $text, $depth + 1 );
			return 's:' . strlen( $text ) . ':"' . $text . '";';
		}
		Vault::check( (bool) preg_match( '/\G(?:a:|O:\d+:"[^"]+":)(\d+):\{/', $data, $match, 0, $pos ), 'serialized' );
		$output = $match[0];
		$pos   += strlen( $output );
		$count  = (int) $match[1];
		Vault::check( $count <= strlen( $data ), 'serialized' );
		for ( $i = 0; $i < $count; ++$i ) {
			$output .= $this->token( $data, $pos, $depth + 1 );
			$output .= $this->token( $data, $pos, $depth + 1 );
		}
		Vault::check( '}' === ( $data[ $pos ] ?? '' ), 'serialized' );
		++$pos;
		return $output . '}';
	}
}
