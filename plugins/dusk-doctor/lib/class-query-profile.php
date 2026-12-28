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
	/**
	 * Exact statement digests.
	 *
	 * @var array
	 */
	private array $seen = array();
	/**
	 * Distinct statements grouped by component and shape.
	 *
	 * @var array
	 */
	private array $patterns = array();
	/**
	 * Counts by duration band.
	 *
	 * @var array
	 */
	private array $bands = array(
		'fast'      => 0,
		'normal'    => 0,
		'slow'      => 0,
		'very_slow' => 0,
		'critical'  => 0,
	);
	/**
	 * Time spent on repeats in seconds.
	 *
	 * @var float
	 */
	private float $repeated = 0.0;
	/**
	 * Cumulative seconds.
	 *
	 * @var float
	 */
	private float $total = 0.0;
	/**
	 * Exact repeat count.
	 *
	 * @var int
	 */
	private int $duplicates = 0;
	/**
	 * Patterns reaching the alert threshold.
	 *
	 * @var int
	 */
	private int $suspects = 0;

	/**
	 * Classify a measured duration using half-open latency intervals.
	 *
	 * @param float $seconds Elapsed database seconds.
	 * @return string
	 */
	public static function band( float $seconds ): string {
		return match ( true ) {
			$seconds < 0.01 => 'fast',
			$seconds < 0.05 => 'normal',
			$seconds < 0.1 => 'slow',
			$seconds < 0.5 => 'very_slow',
			default => 'critical',
		};
	}

	/**
	 * Fingerprint normalized SQL for in-memory grouping.
	 *
	 * @param string $sql Transient statement text.
	 * @return string
	 */
	private static function shape( string $sql ): string {
		$normalized = preg_replace( '/\s+/', ' ', trim( $sql ) );
		$normalized = preg_replace( "/'(?:''|\\\\.|[^'\\\\])*'/", '?', $normalized );
		$normalized = preg_replace( '/"(?:""|\\\\.|[^"\\\\])*"/', '?', $normalized ?? '' );
		$normalized = preg_replace( '/\b\d+(?:\.\d+)?\b/', '?', $normalized ?? '' );
		return hash( 'sha256', $normalized ? $normalized : $sql );
	}

	/**
	 * Accumulate timings and identify new duplicate or pattern findings.
	 *
	 * @param string $sql Transient statement text.
	 * @param float  $seconds Query duration.
	 * @param string $source Component identifier.
	 * @return array
	 */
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

	/**
	 * Return aggregate metrics that are safe to store without query text.
	 *
	 * @return array
	 */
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
