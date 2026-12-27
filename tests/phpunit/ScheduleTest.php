<?php
/**
 * Schedule: the page-on window and the effective mode (SPEC F11).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\AdminBar;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\Tests\Lab\FrontRequest;
use WP_Admin_Bar;
use WP_UnitTestCase;

require_once __DIR__ . '/Lab/FrontRequest.php';
require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

/**
 * Schedule::state(), Mode::effective() and what Gate and AdminBar do with it.
 */
class ScheduleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		FrontRequest::use( $this );
		$this->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * Store the window as UTC timestamps relative to now.
	 *
	 * @param int $start Seconds from now; 0 for none.
	 * @param int $end   Seconds from now; 0 for none.
	 */
	private function window( int $start, int $end ): void {
		$now = time();
		Settings::write_reserved( array() );
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::get(),
				array(
					'window_start' => $start ? $now + $start : 0,
					'window_end'   => $end ? $now + $end : 0,
				)
			)
		);
	}

	public function test_state_covers_the_four_cases() {
		$this->assertSame( 'none', Schedule::state( array(), 100 ) );
		$this->assertSame( 'waiting', Schedule::state( array( 'window_start' => 200 ), 100 ) );
		$both = array(
			'window_start' => 50,
			'window_end'   => 200,
		);
		$this->assertSame( 'active', Schedule::state( $both, 100 ) );
		$this->assertSame( 'ended', Schedule::state( array( 'window_end' => 100 ), 100 ) );
		$this->assertSame( 'active', Schedule::state( array( 'window_end' => 200 ), 100 ) );
		$this->assertSame( 'active', Schedule::state( array( 'window_start' => 100 ), 100 ) );
	}

	public function test_seconds_to_end() {
		$this->assertNull( Schedule::seconds_to_end( array(), 100 ) );
		$this->assertSame( 50, Schedule::seconds_to_end( array( 'window_end' => 150 ), 100 ) );
		$this->assertSame( 0, Schedule::seconds_to_end( array( 'window_end' => 50 ), 100 ) );
	}

	public function test_before_the_start_visitors_get_the_site() {
		Mode::set( Mode::MAINTENANCE );
		$this->window( 3600, 7200 );
		$res = FrontRequest::get( '/' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_inside_the_window_visitors_get_the_page() {
		Mode::set( Mode::MAINTENANCE );
		$this->window( -3600, 3600 );
		$res = FrontRequest::get( '/' );
		$this->assertSame( 503, $res['status'] );
		$this->assertStringContainsString( '<!DOCTYPE html>', $res['body'] );
	}

	public function test_after_the_end_visitors_get_the_site() {
		Mode::set( Mode::MAINTENANCE );
		$this->window( -7200, -3600 );
		$res = FrontRequest::get( '/' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_only_an_end_is_on_until_the_end() {
		Mode::set( Mode::MAINTENANCE );
		$this->window( 0, 3600 );
		$this->assertSame( 503, FrontRequest::get( '/' )['status'] );
	}

	public function test_only_a_start_is_on_after_the_start() {
		Mode::set( Mode::MAINTENANCE );
		$this->window( -3600, 0 );
		$this->assertSame( 503, FrontRequest::get( '/' )['status'] );
	}

	public function test_live_chosen_stays_live_with_a_window() {
		$this->window( -3600, 3600 );
		$this->assertSame( Mode::LIVE, Mode::effective() );
		$this->assertSame( 200, FrontRequest::get( '/' )['status'] );
	}

	public function test_no_admin_bar_item_after_the_end() {
		Mode::set( Mode::MAINTENANCE );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->window( -3600, 3600 );
		$bar = new WP_Admin_Bar();
		$bar->initialize();
		AdminBar::add_item( $bar );
		$this->assertNotNull( $bar->get_node( AdminBar::NODE_ID ) );

		$this->window( -7200, -3600 );
		$bar = new WP_Admin_Bar();
		$bar->initialize();
		AdminBar::add_item( $bar );
		$this->assertNull( $bar->get_node( AdminBar::NODE_ID ) );
	}
}
