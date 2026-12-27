<?php
/**
 * The site's mode: live, maintenance or coming soon, when it was switched on, and the change hook (SPEC F1, F2, §9).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use WP_Error;

/**
 * Reads and changes the mode. The state lives in the settings option, written through Settings.
 */
final class Mode {

	public const LIVE        = 'live';
	public const MAINTENANCE = 'maintenance';
	public const COMING_SOON = 'coming-soon';

	public const MODES = array( self::LIVE, self::MAINTENANCE, self::COMING_SOON );

	/**
	 * Past this many seconds in maintenance, the screen warns: search engines want a 503 for a day or two at most (SPEC F2).
	 */
	private const OVERDUE_SECONDS = 48 * HOUR_IN_SECONDS;

	/**
	 * The current mode.
	 *
	 * @return string One of MODES.
	 */
	public static function current(): string {
		return Settings::get()['mode'];
	}

	/**
	 * The mode visitors get now: the chosen mode, unless Schedule says the window is waiting or ended.
	 * Live is answered without asking Schedule (SPEC §6.8).
	 *
	 * @return string One of MODES.
	 */
	public static function effective(): string {
		$settings = Settings::get();
		if ( self::LIVE === $settings['mode'] ) {
			return self::LIVE;
		}
		$state = Schedule::state( $settings, time() );
		return ( Schedule::WAITING === $state || Schedule::ENDED === $state ) ? self::LIVE : $settings['mode'];
	}

	/**
	 * Change the mode. Fires perfmaint_mode_changed( $new, $old ) only when the mode really changes.
	 *
	 * @param string $mode One of MODES.
	 * @return string|WP_Error The mode now set, or a 400 error for an unknown mode.
	 */
	public static function set( string $mode ) {
		if ( ! in_array( $mode, self::MODES, true ) ) {
			return new WP_Error(
				'perfmaint_invalid',
				__( 'The mode must be live, maintenance or coming-soon.', 'performant-maintenance-mode' ),
				array(
					'status' => 400,
					'field'  => 'mode',
				)
			);
		}

		$old = self::current();
		if ( $mode === $old ) {
			return $mode;
		}

		// The clock starts when leaving live and keeps running between the two closed modes: visitors have been kept out since then.
		Settings::write_reserved(
			array(
				'mode'           => $mode,
				'switched_on_at' => self::switched_on_at_for( $mode, $old ),
			)
		);

		do_action( 'perfmaint_mode_changed', $mode, $old );

		return $mode;
	}

	/**
	 * When the site was last switched out of live, as a Unix time; 0 while live.
	 *
	 * @return int
	 */
	public static function switched_on_at(): int {
		return (int) Settings::get()['switched_on_at'];
	}

	/**
	 * True when maintenance has been on for 48 hours or more.
	 *
	 * @return bool
	 */
	public static function maintenance_overdue(): bool {
		return self::MAINTENANCE === self::current()
			&& time() - self::switched_on_at() >= self::OVERDUE_SECONDS;
	}

	/**
	 * The switched-on time after changing from $old to $new.
	 *
	 * @param string $to   The mode being set.
	 * @param string $old  The mode being left.
	 * @return int
	 */
	private static function switched_on_at_for( string $to, string $old ): int {
		if ( self::LIVE === $to ) {
			return 0;
		}
		if ( self::LIVE === $old ) {
			return time();
		}
		return self::switched_on_at();
	}
}
