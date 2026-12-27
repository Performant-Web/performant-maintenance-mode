<?php
/**
 * Covers the WP-CLI command bodies.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Cli;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\VisitorCheck;
use WP_Error;
use WP_UnitTestCase;

/**
 * The loopback is answered through pre_http_request.
 */
class CliTest extends WP_UnitTestCase {

	/**
	 * Loopback requests made.
	 *
	 * @var int
	 */
	private int $requests = 0;

	/**
	 * Times the mode-changed hook fired.
	 *
	 * @var int
	 */
	private int $changed = 0;

	public function set_up() {
		parent::set_up();
		$this->requests = 0;
		$this->changed  = 0;
		add_action(
			'perfmaint_mode_changed',
			function () {
				++$this->changed;
			}
		);
	}

	public function tear_down() {
		delete_option( VisitorCheck::OPTION );
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Answer the loopback.
	 *
	 * @param int|WP_Error $status Status or error.
	 * @param string       $body   Body.
	 */
	private function answer( $status, string $body = '' ): void {
		add_filter(
			'pre_http_request',
			function () use ( $status, $body ) {
				++$this->requests;
				if ( $status instanceof WP_Error ) {
					return $status;
				}
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => $status,
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		);
	}

	/**
	 * All the text of an answer.
	 *
	 * @param array $answer From a body.
	 */
	private function text( array $answer ): string {
		return implode( "\n", array_column( $answer['lines'], 1 ) );
	}

	public function test_on_from_live(): void {
		$this->answer( 200 );
		$a = Cli::do_on( 'maintenance' );
		$this->assertSame( Mode::MAINTENANCE, Mode::current() );
		$this->assertSame( 1, $this->changed );
		$this->assertSame( 1, $this->requests );
		$this->assertStringContainsString( 'Maintenance is on: visitors get the page with status 503.', $this->text( $a ) );
		$this->assertSame( 0, $a['code'] );
	}

	public function test_on_coming_soon_and_bad_mode(): void {
		$this->answer( 200 );
		$this->assertSame( 0, Cli::do_on( 'coming-soon' )['code'] );
		$this->assertSame( Mode::COMING_SOON, Mode::current() );

		$a = Cli::do_on( 'closed' );
		$this->assertSame( 1, $a['code'] );
		$this->assertStringContainsString( 'closed', $this->text( $a ) );
		$this->assertSame( Mode::COMING_SOON, Mode::current() );
	}

	public function test_on_when_already_on(): void {
		$this->answer( 200 );
		Cli::do_on( 'maintenance' );
		$this->changed = 0;
		$a             = Cli::do_on( 'maintenance' );
		$this->assertStringContainsString( 'Maintenance is already on.', $this->text( $a ) );
		$this->assertSame( 0, $this->changed );
		$this->assertSame( 0, $a['code'] );
	}

	public function test_off_exits_zero_even_when_the_check_fails(): void {
		Mode::set( Mode::MAINTENANCE );
		$this->answer( new WP_Error( 'http_request_failed', 'timed out' ) );
		$a = Cli::do_off();
		$this->assertSame( Mode::LIVE, Mode::current() );
		$this->assertSame( 0, $a['code'] );
		$this->assertStringContainsString( 'Cause: http_request_failed: timed out', $this->text( $a ) );
	}

	public function test_status_exit_codes_warning_and_no_request(): void {
		$this->answer( 200 );
		$this->assertSame( 0, Cli::do_status()['code'] );

		Mode::set( Mode::COMING_SOON );
		$this->assertSame( 1, Cli::do_status()['code'] );

		Mode::set( Mode::MAINTENANCE );
		$this->assertStringNotContainsString( 'more than 48 hours', $this->text( Cli::do_status() ) );
		Settings::write_reserved( array( 'switched_on_at' => time() - 49 * HOUR_IN_SECONDS ) );
		$a = Cli::do_status();
		$this->assertStringContainsString( 'more than 48 hours', $this->text( $a ) );
		$this->assertSame( 1, $a['code'] );
		$this->assertSame( 0, $this->requests );
	}

	public function test_check_exit_codes(): void {
		$this->answer( 200, '<html>the site</html>' );
		$this->assertSame( 0, Cli::do_check()['code'] );

		Mode::set( Mode::MAINTENANCE );
		$a = Cli::do_check();
		$this->assertSame( 1, $a['code'] );
		$this->assertStringContainsString( 'Result: ' . VisitorCheck::SITE_SHOWING, $this->text( $a ) );
	}

	public function test_on_status_off_in_sequence(): void {
		$this->answer( 200 );
		$this->assertSame( 0, Cli::do_on( 'maintenance' )['code'] );
		$this->assertSame( 1, Cli::do_status()['code'] );
		$this->assertSame( 0, Cli::do_off()['code'] );
		$this->assertSame( Mode::LIVE, Mode::current() );
	}

	/**
	 * Save a window; 0 leaves that boundary unset.
	 *
	 * @param int $start Unix time, or 0.
	 * @param int $end   Unix time, or 0.
	 */
	private function window( int $start, int $end ): void {
		Settings::update(
			array(
				'window_start' => Schedule::format( $start ),
				'window_end'   => Schedule::format( $end ),
			)
		);
	}

	/**
	 * A Unix time as status and the schedule lines print it.
	 *
	 * @param int $timestamp Unix time.
	 */
	private function local( int $timestamp ): string {
		return wp_date( 'Y-m-d H:i T', $timestamp, wp_timezone() );
	}

	public function test_status_exit_code_and_schedule_line_follow_the_window(): void {
		Mode::set( Mode::MAINTENANCE );
		$now = time();

		$this->window( $now + HOUR_IN_SECONDS, 0 );
		$start   = (int) Settings::get()['window_start'];
		$waiting = Cli::do_status();
		$this->assertSame( 0, $waiting['code'] );
		$this->assertStringContainsString( 'Schedule: waiting, starts ' . $this->local( $start ), $this->text( $waiting ) );

		$this->window( $now - HOUR_IN_SECONDS, $now + HOUR_IN_SECONDS );
		$end    = (int) Settings::get()['window_end'];
		$active = Cli::do_status();
		$this->assertSame( 1, $active['code'] );
		$this->assertStringContainsString( 'Schedule: on until ' . $this->local( $end ), $this->text( $active ) );

		$this->window( $now - HOUR_IN_SECONDS, 0 );
		$this->assertStringContainsString( 'Schedule: on, no end set', $this->text( Cli::do_status() ) );

		$this->window( $now - 2 * HOUR_IN_SECONDS, $now - 60 );
		$end   = (int) Settings::get()['window_end'];
		$ended = Cli::do_status();
		$this->assertSame( 0, $ended['code'] );
		$this->assertStringContainsString( 'Schedule: ended ' . $this->local( $end ), $this->text( $ended ) );
	}

	public function test_status_has_no_schedule_line_without_a_window(): void {
		Mode::set( Mode::MAINTENANCE );
		$this->assertStringNotContainsString( 'Schedule:', $this->text( Cli::do_status() ) );
	}

	public function test_on_clears_a_window_after_saying_so(): void {
		$this->answer( 200 );
		$now = time();
		$this->window( $now + HOUR_IN_SECONDS, $now + 2 * HOUR_IN_SECONDS );
		$start = (int) Settings::get()['window_start'];
		$end   = (int) Settings::get()['window_end'];
		$this->assertNotFalse( wp_next_scheduled( Schedule::HOOK, array( $start ) ) );

		$a = Cli::do_on( 'maintenance' );
		$this->assertSame( 'warning', $a['lines'][0][0] );
		$this->assertStringContainsString( 'was cleared.', $a['lines'][0][1] );
		$this->assertSame( 'success', $a['lines'][1][0] );
		$this->assertSame( 0, (int) Settings::get()['window_start'] );
		$this->assertSame( 0, (int) Settings::get()['window_end'] );
		$this->assertFalse( wp_next_scheduled( Schedule::HOOK, array( $start ) ) );
		$this->assertFalse( wp_next_scheduled( Schedule::HOOK, array( $end ) ) );
		$this->assertSame( Mode::MAINTENANCE, Mode::current() );
		$this->assertSame( 0, $a['code'] );
	}

	public function test_off_clears_a_window_after_saying_so(): void {
		$this->answer( 200 );
		Mode::set( Mode::MAINTENANCE );
		$now = time();
		$this->window( $now + HOUR_IN_SECONDS, $now + 2 * HOUR_IN_SECONDS );
		$start = (int) Settings::get()['window_start'];

		$a = Cli::do_off();
		$this->assertSame( 'warning', $a['lines'][0][0] );
		$this->assertSame( 'success', $a['lines'][1][0] );
		$this->assertSame( 0, (int) Settings::get()['window_start'] );
		$this->assertSame( 0, (int) Settings::get()['window_end'] );
		$this->assertFalse( wp_next_scheduled( Schedule::HOOK, array( $start ) ) );
		$this->assertSame( Mode::LIVE, Mode::current() );
	}

	public function test_on_and_off_without_a_window_print_no_warning(): void {
		$this->answer( 200 );
		$this->assertStringNotContainsString( 'was cleared', $this->text( Cli::do_on( 'maintenance' ) ) );
		$this->assertStringNotContainsString( 'was cleared', $this->text( Cli::do_off() ) );
	}

	public function test_a_bad_mode_keeps_the_window(): void {
		$this->answer( 200 );
		$now = time();
		$this->window( $now + HOUR_IN_SECONDS, $now + 2 * HOUR_IN_SECONDS );
		$start = (int) Settings::get()['window_start'];

		$a = Cli::do_on( 'closed' );
		$this->assertSame( 1, $a['code'] );
		$this->assertSame( $start, (int) Settings::get()['window_start'] );
	}
}
