<?php
/**
 * Covers the status and headers our page is sent with: 503 with Retry-After for maintenance, 200 with noindex for coming soon, never cached (SPEC F2, §6.5, §8).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Response;
use WP_UnitTestCase;

/**
 * Response::status(), Response::headers() and Response::send().
 */
class ResponseTest extends WP_UnitTestCase {

	public function test_maintenance_is_503() {
		$this->assertSame( 503, Response::status( Mode::MAINTENANCE ) );
	}

	public function test_coming_soon_is_200() {
		$this->assertSame( 200, Response::status( Mode::COMING_SOON ) );
	}

	public function test_maintenance_sends_retry_after_one_hour_by_default() {
		$headers = Response::headers( Mode::MAINTENANCE, 1 );

		$this->assertSame( '3600', $headers['Retry-After'] );
	}

	public function test_retry_after_follows_the_hours_given() {
		$headers = Response::headers( Mode::MAINTENANCE, 2 );

		$this->assertSame( '7200', $headers['Retry-After'] );
	}

	public function test_maintenance_is_never_cached() {
		$headers = Response::headers( Mode::MAINTENANCE, 1 );

		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'no-cache', $headers['Cache-Control'] );
	}

	public function test_maintenance_is_html_in_the_blog_charset() {
		$headers = Response::headers( Mode::MAINTENANCE, 1 );

		$this->assertSame( 'text/html; charset=' . get_bloginfo( 'charset' ), $headers['Content-Type'] );
	}

	public function test_coming_soon_has_noindex_and_no_retry_after() {
		$headers = Response::headers( Mode::COMING_SOON, 1 );

		$this->assertSame( 'noindex', $headers['X-Robots-Tag'] );
		$this->assertArrayNotHasKey( 'Retry-After', $headers );
	}

	public function test_coming_soon_is_never_cached() {
		$headers = Response::headers( Mode::COMING_SOON, 1 );

		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}

	/**
	 * Runs in its own process: send() defines DONOTCACHEPAGE, which can't be undefined afterwards.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_send_tells_wordpress_not_to_cache_the_page() {
		Response::send( Mode::MAINTENANCE, 1 );

		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
	}
}
