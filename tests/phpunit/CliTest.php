<?php
/**
 * Covers the WP-CLI command bodies.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Cli;
use Performant\MaintenanceMode\Mode;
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
}
