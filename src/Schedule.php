<?php
/**
 * The page-on window: waiting, active or ended (SPEC F11, §8 flow 9).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use DateTimeImmutable;
use WP_Error;

/**
 * Reads the two window timestamps in the settings. Pure apart from the site's time zone.
 */
final class Schedule {

	/**
	 * The one-time cron event at a window boundary; its single argument is the boundary's timestamp.
	 */
	public const HOOK = 'perfmaint_schedule_boundary';

	public const NONE    = 'none';
	public const WAITING = 'waiting';
	public const ACTIVE  = 'active';
	public const ENDED   = 'ended';

	/**
	 * The format of an HTML datetime-local field.
	 */
	private const LOCAL_FORMAT = 'Y-m-d\TH:i';

	/**
	 * Where the window stands at a moment.
	 *
	 * @param array<string, mixed> $settings From Settings::get().
	 * @param int                  $now      Unix time.
	 * @return string One of none, waiting, active, ended.
	 */
	public static function state( array $settings, int $now ): string {
		$start = (int) ( $settings['window_start'] ?? 0 );
		$end   = (int) ( $settings['window_end'] ?? 0 );

		if ( 0 === $start && 0 === $end ) {
			return self::NONE;
		}
		if ( $start > 0 && $now < $start ) {
			return self::WAITING;
		}
		if ( $end > 0 && $now >= $end ) {
			return self::ENDED;
		}
		return self::ACTIVE;
	}

	/**
	 * Replace the boundary events with one per future boundary of the saved window.
	 * Runs on a save and never on a page load (SPEC §10).
	 */
	public static function reschedule(): void {
		wp_unschedule_hook( self::HOOK );

		$settings = Settings::get();
		$now      = time();
		foreach ( array( 'window_start', 'window_end' ) as $key ) {
			$at = (int) $settings[ $key ];
			if ( $at > $now ) {
				wp_schedule_single_event( $at, self::HOOK, array( $at ) );
			}
		}
	}

	/**
	 * Remove every boundary event of the current site.
	 */
	public static function clear(): void {
		wp_unschedule_hook( self::HOOK );
	}

	/**
	 * A boundary has passed. Fires perfmaint_mode_changed, whose CachePurge listener clears the caches once.
	 * Does nothing while Live is chosen, or when the event no longer matches the saved window.
	 *
	 * @param int $boundary The timestamp the event was scheduled for.
	 */
	public static function on_boundary( int $boundary ): void {
		$settings = Settings::get();
		$chosen   = $settings['mode'];
		if ( Mode::LIVE === $chosen ) {
			return;
		}

		if ( $boundary === (int) $settings['window_start'] ) {
			do_action( 'perfmaint_mode_changed', $chosen, Mode::LIVE );
		} elseif ( $boundary === (int) $settings['window_end'] ) {
			do_action( 'perfmaint_mode_changed', Mode::LIVE, $chosen );
		}
	}

	/**
	 * Seconds until the window ends.
	 *
	 * @param array<string, mixed> $settings From Settings::get().
	 * @param int                  $now      Unix time.
	 * @return int|null Null with no end; 0 once it has ended.
	 */
	public static function seconds_to_end( array $settings, int $now ): ?int {
		$end = (int) ( $settings['window_end'] ?? 0 );
		return $end > 0 ? max( 0, $end - $now ) : null;
	}

	/**
	 * A submitted local date and time as a UTC timestamp.
	 *
	 * @param string $field Window field name, for the error.
	 * @param mixed  $value '' for none, or YYYY-MM-DDTHH:MM in the site's time zone.
	 * @return int|WP_Error 0 for none.
	 */
	public static function parse( string $field, $value ) {
		if ( '' === $value ) {
			return 0;
		}
		$date = is_string( $value ) ? DateTimeImmutable::createFromFormat( '!' . self::LOCAL_FORMAT, $value, wp_timezone() ) : false;
		$errs = DateTimeImmutable::getLastErrors();
		if ( false === $date || ( is_array( $errs ) && ( $errs['warning_count'] || $errs['error_count'] ) ) ) {
			return self::bad( $field, __( 'Use a date and time such as 2026-03-01T22:00, or leave it empty.', 'performant-maintenance-mode' ) );
		}
		return max( 1, $date->getTimestamp() );
	}

	/**
	 * A stored timestamp as the local form a datetime-local field uses.
	 *
	 * @param int $timestamp UTC Unix time; 0 for none.
	 * @return string '' for none.
	 */
	public static function format( int $timestamp ): string {
		return $timestamp > 0 ? (string) wp_date( self::LOCAL_FORMAT, $timestamp, wp_timezone() ) : '';
	}

	/**
	 * The error when an end is not after its start.
	 *
	 * @return WP_Error
	 */
	public static function end_before_start(): WP_Error {
		return self::bad( 'window_end', __( 'The end must be after the start.', 'performant-maintenance-mode' ) );
	}

	/**
	 * The error for a bad window value.
	 *
	 * @param string $field   The field that failed.
	 * @param string $message For the person who submitted it.
	 * @return WP_Error
	 */
	private static function bad( string $field, string $message ): WP_Error {
		return new WP_Error(
			'perfmaint_bad_schedule',
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
