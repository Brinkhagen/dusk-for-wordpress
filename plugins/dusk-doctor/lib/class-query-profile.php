<?php
/**
 * Database analytics for Doctor.
 *
 * Adapted 2026-12-28 by BRINKHAGEN from WP Debug Toolkit Pro 1.2.3
 * by WP Debug Toolkit, includes/services/class-query-logger.php.
 * GPL-2.0-or-later. See NOTICE for changes and provenance.
 *
 * @package DuskDoctor
 */

namespace Dusk\Doctor\Core;

defined( 'ABSPATH' ) || exit;

/** No WordPress service dependencies. Never exposes query text or parameters. */
final class Query_Profile {
	private array $seen     = array();
	private array $patterns = array();
	private array $bands    = array(
		'fast'      => 0,
		'normal'    => 0,
		'slow'      => 0,
		'very_slow' => 0,
		'critical'  => 0,
	);
	private float $repeated = 0.0;
	private float $total    = 0.0;
	private int $duplicates = 0;
	private int $suspects   = 0;

	public static function band( float $seconds ): string {
		return match ( true ) {
			$seconds < 0.01 => 'fast',
			$seconds < 0.05 => 'normal',
			$seconds < 0.1 => 'slow',
			$seconds < 0.5 => 'very_slow',
			default => 'critical',
		};
	}

	private static function shape( string $sql ): string {
		$normalized = preg_replace( '/\s+/', ' ', trim( $sql ) );
		$normalized = preg_replace( "/'(?:''|\\\\.|[^'\\\\])*'/", '?', $normalized );
		$normalized = preg_replace( '/"(?:""|\\\\.|[^"\\\\])*"/', '?', $normalized ?? '' );
		$normalized = preg_replace( '/\b\d+(?:\.\d+)?\b/', '?', $normalized ?? '' );
		return hash( 'sha256', $normalized ? $normalized : $sql );
	}

	public function observe( string $sql, float $seconds, string $source ): array {
		++$this->bands[ self::band( $seconds ) ];
		$this->total += $seconds;
		$exact        = hash( 'sha256', $source . "\0" . $sql );
		if ( isset( $this->seen[ $exact ] ) ) {
			++$this->duplicates;
			$this->repeated += $seconds;
			return array( 'duplicate' );
		}
		$this->seen[ $exact ]   = true;
		$key                    = $source . ':' . self::shape( $sql );
		$this->patterns[ $key ] = 1 + ( $this->patterns[ $key ] ?? 0 );
		if ( 5 === $this->patterns[ $key ] ) {
			++$this->suspects;
			return array( 'pattern' );
		}
		return array();
	}

	public function summary(): array {
		return array(
			'bands'      => $this->bands,
			'count'      => array_sum( $this->bands ),
			'duplicates' => $this->duplicates,
			'patterns'   => $this->suspects,
			'repeat_ms'  => round( 1000 * $this->repeated, 2 ),
			'total_ms'   => round( 1000 * $this->total, 2 ),
		);
	}
}
