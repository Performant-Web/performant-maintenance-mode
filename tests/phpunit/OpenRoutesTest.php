<?php
/**
 * The routes that must keep working while the site is off.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\OpenPaths;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\Tests\Lab\FrontRequest;
use WP_REST_Request;
use WP_UnitTestCase;

require_once __DIR__ . '/Lab/FrontRequest.php';

/**
 * Flow 5 (SPEC §12).
 */
class OpenRoutesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		FrontRequest::use( $this );
		$this->set_permalink_structure( '/%postname%/' );
		Mode::set( Mode::MAINTENANCE );
		wp_set_current_user( 0 );
		OpenPaths::register();
	}

	public function tear_down() {
		remove_filter( 'rest_pre_dispatch', array( OpenPaths::class, 'rest_pre_dispatch' ), 10 );
		unset( $_GET['wc-api'] );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		parent::tear_down();
	}

	public function test_robots_txt_is_open() {
		$res = FrontRequest::get( '/robots.txt' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_a_payment_callback_is_not_served_our_page() {
		$res = FrontRequest::get( '/?wc-api=test' );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	public function test_login_and_cron_are_fixed_open_routes() {
		foreach ( array( '/wp-login.php', '/wp-cron.php', '/wp-admin/', '/wp-admin/admin-ajax.php' ) as $path ) {
			$this->assertTrue( OpenPaths::is_fixed( $path ), $path );
		}
		$this->assertFalse( OpenPaths::is_fixed( '/wp-admin-x' ) );
	}

	public function test_content_routes_get_a_503_and_no_posts() {
		self::factory()->post->create( array( 'post_title' => 'Secret post' ) );
		$res = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
		$this->assertSame( 503, $res->get_status() );
		$this->assertStringNotContainsString( 'Secret post', wp_json_encode( $res->get_data() ) );
	}

	public function test_coming_soon_gives_200_and_an_empty_list() {
		Mode::set( Mode::COMING_SOON );
		self::factory()->post->create();
		$res = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( array(), $res->get_data() );
	}

	public function test_other_namespaces_dispatch_as_usual() {
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'perfmaint-test/v1',
					'/ping',
					array(
						'methods'             => 'GET',
						'callback'            => static fn() => array( 'ok' => true ),
						'permission_callback' => '__return_true',
					)
				);
			}
		);
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Build the server again so rest_api_init runs.

		$res = rest_do_request( new WP_REST_Request( 'GET', '/perfmaint-test/v1/ping' ) );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( array( 'ok' => true ), $res->get_data() );
	}

	public function test_woocommerce_routes_dispatch_as_usual() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		$res = rest_do_request( new WP_REST_Request( 'GET', '/wc/v3' ) );
		$this->assertNotSame( 503, $res->get_status() );
	}

	public function test_an_administrator_gets_content_routes() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$res = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
		$this->assertSame( 200, $res->get_status() );
	}

	public function test_feed_and_sitemap_get_our_page() {
		foreach ( array( '/feed/', '/wp-sitemap.xml' ) as $path ) {
			$res = FrontRequest::get( $path );
			$this->assertSame( 503, $res['status'], $path );
			$this->assertStringContainsString( '<!DOCTYPE html>', $res['body'], $path );
		}
	}

	public function test_the_home_page_excluded_via_slash_is_open() {
		Settings::update( array( 'paths' => array( '/' ) ) );
		$this->assertSame( '', FrontRequest::get( '/' )['body'] );
		$this->assertSame( 503, FrontRequest::get( '/about/' )['status'] );
	}
}
