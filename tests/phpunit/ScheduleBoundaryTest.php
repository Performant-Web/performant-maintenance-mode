<?php
/**
 * Schedule: one cron event per window boundary (SPEC F11, §8 flow 9).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use WP_UnitTestCase;

/**
 * Scheduling, replacing and running the boundary events.
 */
class ScheduleBoundaryTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		wp_unschedule_hook( Schedule::HOOK );
	}

	public function tear_down() {
		wp_using_ext_object_cache( false );
		parent::tear_down();
	}

	/**
	 * Timestamps of the boundary events, sorted.
	 *
	 * @return int[]
	 */
	private function events(): array {
		$times = array();
		foreach ( _get_cron_array() as $time => $hooks ) {
			if ( isset( $hooks[ Schedule::HOOK ] ) ) {
				foreach ( $hooks[ Schedule::HOOK ] as $event ) {
					$this->assertSame( array( $time ), $event['args'] );
					$times[] = (int) $time;
				}
			}
		}
		sort( $times );
		return $times;
	}

	/**
	 * Save a window given as seconds from now.
	 *
	 * @param int $start Offset in seconds.
	 * @param int $end   Offset in seconds.
	 * @return int[] The two timestamps saved.
	 */
	private function save( int $start, int $end ): array {
		$base   = (int) floor( time() / 60 ) * 60 + 3600;
		$result = Settings::update(
			array(
				'window_start' => Schedule::format( $base + $start ),
				'window_end'   => Schedule::format( $base + $end ),
			)
		);
		$this->assertIsArray( $result );
		return array( $result['window_start'], $result['window_end'] );
	}

	public function test_saving_a_future_window_schedules_exactly_two_events() {
		$saved = $this->save( 0, 7200 );
		$this->assertSame( $saved, $this->events() );
	}

	public function test_saving_a_new_window_replaces_the_events() {
		$this->save( 0, 7200 );
		$saved = $this->save( 3600, 14400 );
		$this->assertSame( $saved, $this->events() );
	}

	public function test_clearing_both_fields_leaves_no_events() {
		$this->save( 0, 7200 );
		Settings::update(
			array(
				'window_start' => '',
				'window_end'   => '',
			)
		);
		$this->assertSame( array(), $this->events() );
	}

	public function test_saving_other_settings_leaves_the_events_alone() {
		$saved = $this->save( 0, 7200 );
		Settings::update( array( 'heading' => 'Back soon' ) );
		$this->assertSame( $saved, $this->events() );
	}

	public function test_the_start_boundary_fires_the_change_once_and_clears_the_caches_once() {
		list( $start ) = $this->save( 0, 7200 );
		Settings::write_reserved( array( 'mode' => 'maintenance' ) );
		\Performant\MaintenanceMode\CachePurge::register();

		$calls = array();
		add_action(
			'perfmaint_mode_changed',
			static function ( $to, $from ) use ( &$calls ) {
				$calls[] = array( $to, $from );
				wp_cache_set( 'perfmaint_sentinel', 1 );
			},
			5,
			2
		);
		wp_using_ext_object_cache( true );
		Schedule::on_boundary( $start );

		$this->assertSame( array( array( 'maintenance', 'live' ) ), $calls );
		$this->assertFalse( wp_cache_get( 'perfmaint_sentinel' ), 'The object cache was not flushed.' );
	}

	public function test_the_end_boundary_fires_live_after_the_chosen_mode() {
		list( , $end ) = $this->save( 0, 7200 );
		Settings::write_reserved( array( 'mode' => 'coming-soon' ) );

		$calls = array();
		add_action(
			'perfmaint_mode_changed',
			static function ( $to, $from ) use ( &$calls ) {
				$calls[] = array( $to, $from );
			},
			10,
			2
		);
		Schedule::on_boundary( $end );

		$this->assertSame( array( array( 'live', 'coming-soon' ) ), $calls );
	}

	public function test_a_boundary_with_live_chosen_fires_nothing() {
		list( $start ) = $this->save( 0, 7200 );
		$fired         = 0;
		add_action(
			'perfmaint_mode_changed',
			static function () use ( &$fired ) {
				++$fired;
			}
		);
		Schedule::on_boundary( $start );
		$this->assertSame( 0, $fired );
	}

	public function test_a_stale_boundary_fires_nothing() {
		$this->save( 0, 7200 );
		Settings::write_reserved( array( 'mode' => 'maintenance' ) );
		$fired = 0;
		add_action(
			'perfmaint_mode_changed',
			static function () use ( &$fired ) {
				++$fired;
			}
		);
		Schedule::on_boundary( 12345 );
		$this->assertSame( 0, $fired );
	}
}
