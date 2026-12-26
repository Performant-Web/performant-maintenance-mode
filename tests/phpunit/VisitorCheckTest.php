<?php
/**
 * Covers the visitor check: each of the four results from simulated answers.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\VisitorCheck;
use WP_Error;
use WP_UnitTestCase;

/**
 * Answers are simulated through pre_http_request.
 */
class VisitorCheckTest extends WP_UnitTestCase {

	/**
	 * Requests seen by the filter.
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $requests = array();

	public function tear_down() {
		delete_option( VisitorCheck::OPTION );
		parent::tear_down();
	}

	/**
	 * Simulate the answer to the check.
	 *
	 * @param int|WP_Error $status Status code, or an error.
	 * @param string       $body   Body.
	 */
	private function answer( $status, string $body = '' ): void {
		$this->requests = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $status, $body ) {
				$this->requests[] = array( $url, $args );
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
			},
			10,
			3
		);
	}

	private const PAGE = '<html><head><meta name="perfmaint-page" content="maintenance"></head></html>';

	public function test_maintenance_with_503_and_the_marker_is_working() {
		Mode::set( Mode::MAINTENANCE );
		$this->answer( 503, self::PAGE );
		$this->assertSame( 'working', VisitorCheck::run()['result'] );
	}

	public function test_a_cache_keeping_the_site_is_named() {
		Mode::set( Mode::MAINTENANCE );
		$this->answer( 200, '<html>the site</html>' );
		$result = VisitorCheck::classify(
			Mode::MAINTENANCE,
			wp_remote_get( home_url( '/' ) ),
			array( 'WP Super Cache' )
		);
		$this->assertSame( 'site_showing', $result['result'] );
		$this->assertSame( array( 'WP Super Cache' ), $result['caches'] );
		$this->assertSame( 200, $result['status'] );
		$this->assertFalse( $result['found_page'] );
	}

	public function test_live_with_the_marker_is_page_showing() {
		$this->answer( 200, self::PAGE );
		$this->assertSame( 'page_showing', VisitorCheck::run()['result'] );
	}

	public function test_live_without_the_marker_is_working() {
		$this->answer( 200, '<html>the site</html>' );
		$this->assertSame( 'working', VisitorCheck::run()['result'] );
	}

	public function test_a_failed_request_is_could_not_check_and_the_mode_is_kept() {
		Mode::set( Mode::MAINTENANCE );
		$this->answer( new WP_Error( 'http_request_failed', 'Operation timed out' ) );
		$result = VisitorCheck::run();

		$this->assertSame( 'could_not_check', $result['result'] );
		$this->assertStringContainsString( 'http_request_failed', $result['cause'] );
		$this->assertStringContainsString( 'Operation timed out', $result['cause'] );
		$this->assertSame( 0, $result['status'] );
		$this->assertSame( Mode::MAINTENANCE, Mode::current() );
	}

	public function test_one_request_to_the_home_page_with_no_cookies() {
		$this->answer( 200, '' );
		VisitorCheck::run();

		$this->assertCount( 1, $this->requests );
		$this->assertSame( home_url( '/' ), $this->requests[0][0] );
		$this->assertSame( 10, $this->requests[0][1]['timeout'] );
		$this->assertEmpty( $this->requests[0][1]['cookies'] );
	}

	public function test_the_result_is_stored_without_autoload() {
		$this->answer( 200, '' );
		$result = VisitorCheck::run();

		$this->assertSame( $result, VisitorCheck::last() );
		global $wpdb;
		$this->assertSame(
			'off',
			$wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", VisitorCheck::OPTION ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
	}

	private function msg( string $kind, string $mode = Mode::MAINTENANCE, int $status = 0, array $caches = array(), string $cause = '' ): array {
		$result           = compact( 'mode', 'status', 'caches', 'cause' );
		$result['result'] = $kind;
		return VisitorCheck::message( $result );
	}

	public function test_messages_for_each_result() {
		$work = $this->msg( 'working', Mode::MAINTENANCE, 503 );
		$this->assertSame( 'Visitors get this page (status 503).', $work['title'] );
		$live = $this->msg( 'working', Mode::LIVE, 200 );
		$this->assertSame( 'Visitors see your site (status 200).', $live['title'] );

		$named = $this->msg( 'site_showing', Mode::MAINTENANCE, 200, array( 'WP Rocket', 'Autoptimize' ) );
		$this->assertSame( 'Clear the cache in WP Rocket, Autoptimize, then check again.', $named['help'] );
		$bare = $this->msg( 'site_showing', Mode::MAINTENANCE, 200 );
		$this->assertStringContainsString( "Your host's cache may be keeping it.", $bare['help'] );

		$page = $this->msg( 'page_showing', Mode::LIVE, 503 );
		$this->assertStringContainsString( 'Your site is live, but visitors still get this page.', $page['title'] );

		$fail = $this->msg( 'could_not_check', Mode::LIVE, 0, array(), 'http_request_failed: timed out' );
		$this->assertSame( "Couldn't check what visitors see: http_request_failed: timed out.", $fail['title'] );
		$this->assertStringContainsString( 'private browser window', $fail['help'] );

		foreach ( array( $work, $live, $named, $bare, $page, $fail ) as $m ) {
			$this->assertDoesNotMatchRegularExpression( '#https?://#', $m['title'] . $m['help'] );
		}
	}

	public function test_each_problem_links_to_its_guide_anchor_and_working_does_not() {
		$guide = 'https://performantweb.com/guides/maintenance-mode/';
		$this->assertSame( '', $this->msg( 'working', Mode::MAINTENANCE, 503 )['learn'] );
		$this->assertSame( $guide . '#site-showing', $this->msg( 'site_showing', Mode::MAINTENANCE, 200 )['learn'] );
		$this->assertSame( $guide . '#page-showing', $this->msg( 'page_showing', Mode::LIVE, 503 )['learn'] );
		$this->assertSame( $guide . '#could-not-check', $this->msg( 'could_not_check', Mode::LIVE, 0, array(), 'x' )['learn'] );
	}
}
