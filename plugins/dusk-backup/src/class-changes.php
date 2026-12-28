<?php
/**
 * Sorted snapshot comparison and change collection.
 *
 * Adapted from AbstractIndexComparator and FileChangeCollector in Duplicator Pro 5.3.1.
 * Copyright 2011-2026 Snapcreek LLC
 * Modified 2026-12-28 by BRINKHAGEN. See NOTICE.txt for changes and warranty.
 *
 * @license GPL-2.0-or-later
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

use Iterator;
use ZipArchive;

/** Compare two verified archive indexes without extracting the site. */
final class Changes {
	/**
	 * Index members by byte-sorted archive name, loading details on demand.
	 *
	 * @param ZipArchive $zip Verified ZIP handle.
	 * @return Iterator
	 */
	private static function index( ZipArchive $zip ): Iterator {
		$index  = array();
		$length = $zip->count();
		for ( $i = 0; $i < $length; ++$i ) {
			$name = $zip->getNameIndex( $i );
			Vault::check( is_string( $name ) && ! isset( $index[ $name ] ), 'invalid' );
			$index[ $name ] = $i;
		}
		ksort( $index, SORT_STRING );
		foreach ( $index as $name => $position ) {
			yield $name => array(
				'size' => $zip->statIndex( $position )['size'],
				'hash' => $zip->getCommentIndex( $position ),
			);
		}
	}

	/**
	 * Merge the two sorted sequences, advancing each cursor only when consumed.
	 *
	 * @param Iterator $old Previous snapshot.
	 * @param Iterator $current Selected snapshot.
	 * @return \Generator
	 */
	private static function delta( Iterator $old, Iterator $current ): \Generator {
		while ( $current->valid() || $old->valid() ) {
			if ( ! $old->valid() || ( $current->valid() && strcmp( $current->key(), $old->key() ) < 0 ) ) {
				yield array( 'added', $current->key(), 0, $current->current()['size'] );
				$current->next();
				continue;
			}
			if ( ! $current->valid() || strcmp( $old->key(), $current->key() ) < 0 ) {
				yield array( 'removed', $old->key(), $old->current()['size'], 0 );
				$old->next();
				continue;
			}
			$before = $old->current();
			$after  = $current->current();
			if ( $before['size'] !== $after['size'] || $before['hash'] !== $after['hash'] ) {
				yield array( 'modified', $current->key(), $before['size'], $after['size'] );
			}
			$current->next();
			$old->next();
		}
	}

	/**
	 * Count every difference while retaining only the requested page.
	 *
	 * @param ZipArchive $previous Earlier point.
	 * @param ZipArchive $current Selected point.
	 * @param int        $offset Number of changes to skip.
	 * @return array
	 */
	public static function compare( ZipArchive $previous, ZipArchive $current, int $offset = 0 ): array {
		Vault::check( $offset >= 0, 'invalid' );
		$entries = array();
		$counts  = array(
			'added'    => 0,
			'modified' => 0,
			'removed'  => 0,
		);
		$tables  = 0;
		$stored  = 0;
		$bytes   = 0;
		foreach ( self::delta( self::index( $previous ), self::index( $current ) ) as $change ) {
			list( $status, $name, $before, $after ) = $change;
			++$counts[ $status ];
			$bytes += $after - $before;
			$table  = str_starts_with( $name, 'rows/' );
			if ( $table ) {
				++$tables;
			}
			if ( $stored++ < $offset || count( $entries ) >= 50 ) {
				continue;
			}
			$entries[] = array(
				'status' => $status,
				'type'   => $table ? 'database' : 'files',
				'path'   => substr( $name, 5 ),
				'before' => $before,
				'after'  => $after,
			);
		}
		return array(
			'counts'  => $counts,
			'tables'  => $tables,
			'bytes'   => $bytes,
			'total'   => array_sum( $counts ),
			'offset'  => $offset,
			'entries' => $entries,
		);
	}
}
