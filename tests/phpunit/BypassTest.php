<?php
/**
 * Bypass: roles, the private link and its cookie.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Bypass;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\Tests\Lab\FrontRequest;
use WP_UnitTestCase;

require_once __DIR__ . '/Lab/FrontRequest.php';

/**
 * Flow 4 (SPEC §12).
 */
class BypassTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		FrontRequest::use( $this );
		Mode::set( Mode::MAINTENANCE );
	}

	public function test_an_editor_gets_our_page_until_the_role_is_chosen() {
		$this->assertSame( 503, FrontRequest::get( '/', 'editor' )['status'] );

		Settings::update( array( 'roles' => array( 'editor' ) ) );
		$res = FrontRequest::get( '/', 'editor' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_the_link_gets_the_site_and_sets_the_cookie() {
		$res = FrontRequest::get( '/?perfmaint_pass=' . Bypass::token() );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
		$this->assertTrue( FrontRequest::$cookie_issued );
		$options = Bypass::cookie_options();
		$this->assertTrue( $options['httponly'] );
		$this->assertSame( 'Lax', $options['samesite'] );
		$this->assertEqualsWithDelta( time() + 7 * DAY_IN_SECONDS, $options['expires'], 5 );
	}

	public function test_a_later_request_with_only_the_cookie_gets_the_site() {
		$res = FrontRequest::get( '/', null, array( 'perfmaint_pass' => Bypass::token() ) );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
		$this->assertFalse( FrontRequest::$cookie_issued );
	}

	public function test_after_replacing_the_token_old_link_and_cookie_get_our_page() {
		$old = Bypass::token();
		Bypass::replace_token();

		$this->assertSame( 503, FrontRequest::get( '/?perfmaint_pass=' . $old )['status'] );
		$this->assertSame( 503, FrontRequest::get( '/', null, array( 'perfmaint_pass' => $old ) )['status'] );
		$this->assertSame( 200, FrontRequest::get( '/?perfmaint_pass=' . Bypass::token() )['status'] );
	}

	public function test_wrong_empty_or_odd_tokens_are_refused() {
		Bypass::token();
		foreach ( array( 'short', '', str_repeat( 'a', 64 ), str_repeat( 'a', 32 ) ) as $bad ) {
			$this->assertSame( 503, FrontRequest::get( '/?perfmaint_pass=' . $bad )['status'], $bad );
			$this->assertSame( 503, FrontRequest::get( '/', null, array( 'perfmaint_pass' => $bad ) )['status'], $bad );
		}
		$this->assertSame( 503, FrontRequest::get( '/?perfmaint_pass[]=x' )['status'] );
	}

	public function test_no_stored_token_never_matches() {
		$this->assertSame( 503, FrontRequest::get( '/?perfmaint_pass=' )['status'] );
		$this->assertFalse( Bypass::matches( '' ) );
	}

	public function test_the_link_and_the_cookie_each_keep_the_site_out_of_caches() {
		FrontRequest::get( '/?perfmaint_pass=' . Bypass::token() );
		$this->assertTrue( FrontRequest::$no_cache, 'link' );

		FrontRequest::get( '/', null, array( 'perfmaint_pass' => Bypass::token() ) );
		$this->assertTrue( FrontRequest::$no_cache, 'cookie' );
	}

	public function test_our_page_for_a_refused_visitor_is_not_recorded_as_cached_site() {
		Settings::update( array( 'roles' => array( 'editor' ) ) );
		FrontRequest::get( '/', 'subscriber' );
		$this->assertFalse( FrontRequest::$no_cache, 'editor role not held' );

		FrontRequest::get( '/?perfmaint_pass=stale' );
		$this->assertFalse( FrontRequest::$no_cache, 'stale token' );

		FrontRequest::get( '/', null, array( 'perfmaint_pass' => 'stale' ) );
		$this->assertFalse( FrontRequest::$no_cache, 'stale cookie' );
	}

	public function test_an_administrator_does_not_go_through_the_bypass() {
		FrontRequest::get( '/', 'administrator' );
		$this->assertFalse( FrontRequest::$no_cache );
	}

	/**
	 * A separate process, so the constant cannot leak in from another test.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_no_cache_defines_donotcachepage() {
		$this->assertFalse( defined( 'DONOTCACHEPAGE' ) );
		Bypass::no_cache();
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
	}

	public function test_the_token_is_32_characters_and_differs_on_each_replace() {
		$first = Bypass::token();
		$this->assertSame( 32, strlen( $first ) );
		$this->assertSame( $first, Bypass::token() );
		Bypass::replace_token();
		$second = Bypass::token();
		$this->assertSame( 32, strlen( $second ) );
		$this->assertNotSame( $first, $second );
	}
}
