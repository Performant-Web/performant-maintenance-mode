<?php
/**
 * Edge cases: plain permalinks (query-string routes) and right-to-left sites (SPEC §12).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\OpenPaths;
use Performant\MaintenanceMode\Page;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\Tests\Lab\FrontRequest;
use WP_REST_Request;
use WP_UnitTestCase;

require_once __DIR__ . '/Lab/FrontRequest.php';

/**
 * Plain permalinks: posts, feeds, the REST API and robots.txt are reached by query string.
 * Right-to-left: the page mirrors and uses no physical left or right.
 */
class EdgeCasesTest extends WP_UnitTestCase {

	/**
	 * The site's text direction before the test, restored in tear_down().
	 *
	 * @var string
	 */
	private string $original_direction = 'ltr';

	public function set_up() {
		parent::set_up();
		FrontRequest::use( $this );
		$this->set_permalink_structure( '' );
		Mode::set( Mode::MAINTENANCE );
		wp_set_current_user( 0 );
		OpenPaths::register();
		$this->original_direction = $GLOBALS['wp_locale']->text_direction;
	}

	public function tear_down() {
		$GLOBALS['wp_locale']->text_direction = $this->original_direction;
		remove_filter( 'rest_pre_dispatch', array( OpenPaths::class, 'rest_pre_dispatch' ), 10 );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		parent::tear_down();
	}

	public function test_plain_permalink_post_query_gets_our_page_with_503() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Secret post' ) );
		$res     = FrontRequest::get( '/?p=' . $post_id );
		$this->assertSame( 503, $res['status'] );
		$this->assertStringContainsString( '<!DOCTYPE html>', $res['body'] );
		$this->assertStringNotContainsString( 'Secret post', $res['body'] );
	}

	public function test_plain_permalink_feed_query_gets_our_page_and_no_post() {
		self::factory()->post->create( array( 'post_title' => 'Secret post' ) );
		$res = FrontRequest::get( '/?feed=rss2' );
		$this->assertSame( 503, $res['status'] );
		$this->assertStringContainsString( '<!DOCTYPE html>', $res['body'] );
		$this->assertStringNotContainsString( 'Secret post', $res['body'] );
	}

	public function test_plain_permalink_rest_query_gets_the_page_status_and_no_posts() {
		self::factory()->post->create( array( 'post_title' => 'Secret post' ) );
		$res = FrontRequest::get( '/?rest_route=/wp/v2/posts' );
		$this->assertSame( 503, $res['status'] );
		$this->assertStringNotContainsString( 'Secret post', $res['body'] );

		// The REST dispatch itself, as WordPress runs it for ?rest_route= (rest_pre_dispatch, SPEC §9).
		$rest = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
		$this->assertSame( 503, $rest->get_status() );
		$this->assertStringNotContainsString( 'Secret post', wp_json_encode( $rest->get_data() ) );
	}

	public function test_plain_permalink_robots_query_is_not_a_503() {
		$res = FrontRequest::get( '/?robots=1' );
		$this->assertSame( 200, $res['status'] );
		$this->assertArrayNotHasKey( 'Retry-After', $res['headers'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_plain_permalink_payment_query_is_not_served_our_page() {
		$res = FrontRequest::get( '/?wc-api=test' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_plain_permalink_woocommerce_rest_query_is_left_alone() {
		$request = new WP_REST_Request( 'GET', '/wc/v3/orders' );
		$this->assertNull( OpenPaths::rest_pre_dispatch( null, null, $request ) );
	}

	public function test_right_to_left_page_has_dir_rtl() {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
		$html                                 = Page::render( Settings::get(), Mode::MAINTENANCE );
		$this->assertMatchesRegularExpression( '/<html [^>]*dir="rtl"/', $html );
	}

	public function test_right_to_left_page_uses_no_physical_left_or_right_in_css() {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
		$html                                 = Page::render( Settings::get(), Mode::MAINTENANCE );
		$this->assertSame( 1, preg_match( '/<style>(.*?)<\/style>/s', $html, $style ) );
		$this->assertDoesNotMatchRegularExpression( '/\b(left|right)\b/i', $style[1] );
	}
}
