<?php
/**
 * Gate: who gets the page, and nothing at all while live.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Gate;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\Tests\Lab\FrontRequest;
use WP_UnitTestCase;

require_once __DIR__ . '/Lab/FrontRequest.php';

/**
 * Flows 1 to 3 (SPEC §12).
 */
class GateTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		FrontRequest::use( $this );
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		remove_all_filters( 'perfmaint_show_page' );
		parent::tear_down();
	}

	public function test_maintenance_gives_visitors_a_503_page_on_home_and_a_post() {
		Mode::set( Mode::MAINTENANCE );
		$post_id = self::factory()->post->create();

		foreach ( array( '/', '/?p=' . $post_id ) as $path ) {
			$res = FrontRequest::get( $path );
			$this->assertSame( 503, $res['status'], $path );
			$this->assertArrayHasKey( 'Retry-After', $res['headers'] );
			$this->assertStringContainsString( '<!DOCTYPE html>', $res['body'] );
		}
	}

	public function test_coming_soon_is_200_with_noindex() {
		Mode::set( Mode::COMING_SOON );
		$res = FrontRequest::get( '/' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( 'noindex', $res['headers']['X-Robots-Tag'] );
		$this->assertStringContainsString( '<!DOCTYPE html>', $res['body'] );
	}

	public function test_retry_after_is_the_seconds_until_an_open_window_ends() {
		Mode::set( Mode::MAINTENANCE );
		$this->window_ending_in( 7200 );

		$res = FrontRequest::get( '/' );

		$this->assertSame( 503, $res['status'] );
		$this->assertEqualsWithDelta( 7200, (int) $res['headers']['Retry-After'], 1 );
	}

	public function test_retry_after_is_at_least_a_minute_when_the_window_ends_soon() {
		Mode::set( Mode::MAINTENANCE );
		$this->window_ending_in( 30 );

		$res = FrontRequest::get( '/' );

		$this->assertSame( '60', $res['headers']['Retry-After'] ?? null );
	}

	public function test_without_an_end_retry_after_is_the_configured_hours() {
		Mode::set( Mode::MAINTENANCE );
		Settings::update( array( 'retry_after_hours' => 2 ) );

		$res = FrontRequest::get( '/' );

		$this->assertSame( '7200', $res['headers']['Retry-After'] );
	}

	/**
	 * Open a window that ends the given number of seconds from now, stored as a timestamp.
	 *
	 * @param int $seconds Seconds from now.
	 * @return void
	 */
	private function window_ending_in( int $seconds ): void {
		update_option( Settings::OPTION, array_merge( Settings::get(), array( 'window_end' => time() + $seconds ) ) );
	}

	public function test_live_lets_the_request_through() {
		$res = FrontRequest::get( '/' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_an_administrator_gets_the_site() {
		Mode::set( Mode::MAINTENANCE );
		$res = FrontRequest::get( '/', 'administrator' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_robots_txt_is_not_a_503() {
		Mode::set( Mode::MAINTENANCE );
		$res = FrontRequest::get( '/robots.txt' );
		$this->assertSame( 200, $res['status'] );
		$this->assertArrayNotHasKey( 'Retry-After', $res['headers'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_the_filter_can_let_a_request_through() {
		Mode::set( Mode::MAINTENANCE );
		add_filter( 'perfmaint_show_page', '__return_false' );
		$res = FrontRequest::get( '/' );
		$this->assertSame( '', $res['body'] );
	}

	public function test_the_filter_gets_the_path() {
		Mode::set( Mode::MAINTENANCE );
		$seen = null;
		add_filter(
			'perfmaint_show_page',
			static function ( $show, $path ) use ( &$seen ) {
				$seen = $path;
				return $show;
			},
			10,
			2
		);
		FrontRequest::get( '/about/?x=1' );
		$this->assertSame( '/about/', $seen );
	}

	public function test_live_adds_no_hook_and_no_queries() {
		remove_all_actions( 'template_redirect' );
		Settings::get(); // Warm the option, as a real page load has by now.
		$before = get_num_queries();
		Gate::register();
		$this->assertSame( $before, get_num_queries() );
		$this->assertFalse( has_action( 'template_redirect' ) );
	}

	public function test_not_live_adds_the_hook_first() {
		remove_all_actions( 'template_redirect' );
		Mode::set( Mode::MAINTENANCE );
		Gate::register();
		$this->assertSame( PHP_INT_MIN, $this->hook_priority() );
	}

	public function test_path_is_relative_to_a_subfolder_home() {
		update_option( 'home', 'http://example.org/blog' );
		$this->assertSame( '/', Gate::path_for( '/blog/' ) );
		$this->assertSame( '/about/', Gate::path_for( '/blog/about/?a=b' ) );
	}

	private function hook_priority(): int {
		global $wp_filter;
		return (int) array_key_first( $wp_filter['template_redirect']->callbacks );
	}
}
