<?php
/**
 * Independent profile recurrence and event selection.
 *
 * Earliest-run selection adapted from ScheduleProcessor in Duplicator Pro 5.3.1.
 * Copyright 2011-2026 Snapcreek LLC
 * Modified 2026-12-28 by BRINKHAGEN. See NOTICE.txt for changes and warranty.
 *
 * @license GPL-2.0-or-later
 * @package Dusk_Backup
 */

namespace Dusk\Backup;

/** Each named profile owns one WordPress event and its own retention scope. */
final class Schedules {
	/**
	 * Preserve the original argument-free event for the default profile.
	 *
	 * @param string $id Profile key.
	 * @return array
	 */
	private static function arguments( string $id ): array {
		return '' === $id ? array() : array( $id );
	}

	/**
	 * Read profiles with actual event times, including the legacy default.
	 *
	 * @return array
	 */
	public static function profiles(): array {
		$plans = array( '' => get_option( 'dusk_backup_plan', array() ) ) + get_option( 'dusk_backup_profiles', array() );
		foreach ( $plans as $id => $settings ) {
			$plans[ $id ]['profile'] = (string) $id;
			$plans[ $id ]['next']    = wp_next_scheduled( 'dusk_backup_tick', self::arguments( (string) $id ) );
		}
		return $plans;
	}

	/**
	 * Select the earliest active event without changing the schedule.
	 *
	 * @param array $plans Saved profiles with runtime information.
	 * @return int|false
	 */
	public static function earliest( array $plans ): int|false {
		$next = PHP_INT_MAX;
		foreach ( $plans as $plan ) {
			if ( 'off' !== ( $plan['interval'] ?? 'off' ) && ! empty( $plan['next'] ) && $plan['next'] < $next ) {
				$next = $plan['next'];
			}
		}
		return PHP_INT_MAX === $next ? false : $next;
	}

	/**
	 * Compute one future event in the site timezone.
	 *
	 * @param array              $settings Profile settings.
	 * @param \DateTimeImmutable $now Local clock.
	 * @return int
	 */
	public static function next( array $settings, \DateTimeImmutable $now ): int {
		$interval = $settings['interval'] ?? 'off';
		$at       = $settings['at'] ?? '';
		Vault::check( in_array( $interval, array( 'off', 'hourly', 'daily', 'weekly', 'monthly', 'custom' ), true ), 'mode' );
		Vault::check( '' === $at || preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $at ), 'schedule' );
		if ( 'off' === $interval ) {
			return 0;
		}
		if ( 'custom' === $interval || 'hourly' === $interval ) {
			$hours = 'custom' === $interval ? (int) $settings['hours'] : 1;
			Vault::check( $hours > 0 && $hours <= intdiv( PHP_INT_MAX - $now->getTimestamp(), 3600 ), 'schedule' );
			return $now->getTimestamp() + $hours * 3600;
		}
		if ( '' === $at && 'monthly' !== $interval ) {
			return $now->modify( 'weekly' === $interval ? '+7 days' : '+1 day' )->getTimestamp();
		}
		list( $hour, $minute ) = array_map( 'intval', explode( ':', $at ? $at : '00:00' ) );
		$day                   = $now;
		if ( 'monthly' === $interval ) {
			$day = $now->modify( 'first day of this month' );
		} elseif ( 'weekly' === $interval ) {
			$weekday = (int) ( $settings['weekday'] ?? 1 );
			Vault::check( $weekday >= 1 && $weekday <= 7, 'schedule' );
			$days = ( $weekday + 7 - (int) $now->format( 'N' ) ) % 7;
			$day  = $now->modify( "+{$days} days" );
		}
		$event = $day->setTime( $hour, $minute );
		if ( $event <= $now ) {
			$step = match ( $interval ) {
				'weekly' => '+7 days',
				'monthly' => 'first day of next month',
				default => '+1 day',
			};
			$event = $day->modify( $step )->setTime( $hour, $minute );
		}
		return $event->getTimestamp();
	}

	/**
	 * Replace an event only after validating the recurrence.
	 *
	 * @param array $plan Validated profile.
	 * @return void
	 */
	public static function arm( array $plan ): void {
		$args = self::arguments( $plan['profile'] ?? '' );
		$next = self::next( $plan, current_datetime() );
		$old  = wp_next_scheduled( 'dusk_backup_tick', $args );
		Vault::check( false !== wp_clear_scheduled_hook( 'dusk_backup_tick', $args ), 'schedule' );
		if ( $next && true !== wp_schedule_single_event( $next, 'dusk_backup_tick', $args ) ) {
			if ( $old ) {
				wp_schedule_single_event( $old, 'dusk_backup_tick', $args );
			}
			Vault::check( false, 'schedule' );
		}
	}

	/**
	 * Save a named or default profile. Deletion never removes archives.
	 *
	 * @param array $settings Profile data.
	 * @param bool  $remove Delete an existing named profile.
	 * @return string
	 */
	public static function save( array $settings, bool $remove ): string {
		$plans = get_option( 'dusk_backup_profiles', array() );
		$id    = $settings['profile'];
		if ( 'new' === $id && ! $remove ) {
			$id = 'p' . bin2hex( random_bytes( 8 ) );
		} else {
			Vault::check( ( '' === $id && ! $remove ) || isset( $plans[ $id ] ), 'invalid' );
		}
		$settings['profile'] = $id;
		if ( $remove ) {
			unset( $plans[ $id ] );
			self::arm( array( 'profile' => $id ) );
		} else {
			Vault::check( '' === $id || '' !== $settings['name'], 'schedule' );
			self::arm( $settings );
			$plans[ $id ] = $settings;
		}
		$key   = '' === $id ? 'dusk_backup_plan' : 'dusk_backup_profiles';
		$value = '' === $id ? $settings : $plans;
		if ( get_option( $key ) !== $value && ! update_option( $key, $value, false ) ) {
			self::arm( self::profiles()[ $id ] ?? array( 'profile' => $id ) );
			Vault::check( false, 'schedule' );
		}
		return $remove ? '' : $id;
	}
}
