<?php
/**
 * Covers the mode: live, maintenance or coming soon, the switched-on time and the change hook.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use WP_Error;
use WP_UnitTestCase;

/**
 * Mode::current(), Mode::set(), Mode::switched_on_at() and Mode::maintenance_overdue().
 */
class ModeTest extends WP_UnitTestCase {

	/**
	 * Hook arguments recorded by the perfmaint_mode_changed listener.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private $changes = array();

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->changes = array();
		add_action(
			'perfmaint_mode_changed',
			function ( $to, $from ) {
				$this->changes[] = array( $to, $from );
			},
			10,
			2
		);
	}

	public function test_a_fresh_site_is_live_with_no_switched_on_time() {
		$this->assertSame( 'live', Mode::current() );
		$this->assertSame( 0, Mode::switched_on_at() );
	}

	public function test_leaving_live_for_maintenance_sets_the_time_and_fires_once() {
		$before = time();

		$result = Mode::set( 'maintenance' );

		$this->assertSame( 'maintenance', $result );
		$this->assertSame( 'maintenance', Mode::current() );
		$this->assertGreaterThanOrEqual( $before, Mode::switched_on_at() );
		$this->assertLessThanOrEqual( time(), Mode::switched_on_at() );
		$this->assertSame( array( array( 'maintenance', 'live' ) ), $this->changes );
	}

	public function test_switching_between_maintenance_and_coming_soon_keeps_the_time() {
		Settings::write_reserved(
			array(
				'mode'           => 'maintenance',
				'switched_on_at' => 1000,
			)
		);

		Mode::set( 'coming-soon' );

		$this->assertSame( 'coming-soon', Mode::current() );
		$this->assertSame( 1000, Mode::switched_on_at() );
		$this->assertSame( array( array( 'coming-soon', 'maintenance' ) ), $this->changes );
	}

	public function test_going_live_sets_the_time_to_zero() {
		Mode::set( 'maintenance' );

		Mode::set( 'live' );

		$this->assertSame( 'live', Mode::current() );
		$this->assertSame( 0, Mode::switched_on_at() );
	}

	public function test_setting_the_same_mode_fires_nothing_and_keeps_the_time() {
		Settings::write_reserved(
			array(
				'mode'           => 'maintenance',
				'switched_on_at' => 1000,
			)
		);

		$result = Mode::set( 'maintenance' );

		$this->assertSame( 'maintenance', $result );
		$this->assertSame( 1000, Mode::switched_on_at() );
		$this->assertSame( array(), $this->changes );
	}

	public function test_maintenance_is_not_overdue_at_47_hours() {
		Settings::write_reserved(
			array(
				'mode'           => 'maintenance',
				'switched_on_at' => time() - 47 * HOUR_IN_SECONDS,
			)
		);

		$this->assertFalse( Mode::maintenance_overdue() );
	}

	public function test_maintenance_is_overdue_at_48_hours() {
		Settings::write_reserved(
			array(
				'mode'           => 'maintenance',
				'switched_on_at' => time() - 48 * HOUR_IN_SECONDS,
			)
		);

		$this->assertTrue( Mode::maintenance_overdue() );
	}

	public function test_coming_soon_is_never_overdue() {
		Settings::write_reserved(
			array(
				'mode'           => 'coming-soon',
				'switched_on_at' => time() - 100 * HOUR_IN_SECONDS,
			)
		);

		$this->assertFalse( Mode::maintenance_overdue() );
	}

	public function test_an_unknown_mode_returns_a_400_error_and_changes_nothing() {
		$result = Mode::set( 'off' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfmaint_invalid', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( 'mode', $result->get_error_data()['field'] );
		$this->assertSame( 'live', Mode::current() );
		$this->assertSame( array(), $this->changes );
	}
}
