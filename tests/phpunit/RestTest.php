<?php
/**
 * Covers the REST routes: permissions, mode, token and settings.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Bypass;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\VisitorCheck;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * Dispatches through WP_REST_Server.
 */
class RestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core test global.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core test global.
		parent::tear_down();
	}

	private function dispatch( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/performant-maintenance/v1' . $route );
		$request->set_body_params( $params );
		return rest_get_server()->dispatch( $request );
	}

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_administrator_switches_mode() {
		$this->as_role( 'administrator' );
		$response = $this->dispatch( 'POST', '/mode', array( 'mode' => 'maintenance' ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'maintenance', $data['mode'] );
		$this->assertGreaterThan( 0, $data['switched_on_at'] );
		$this->assertFalse( $data['maintenance_overdue'] );
		$this->assertSame( 'maintenance', Mode::current() );
	}

	public function test_unknown_mode_gives_400() {
		$this->as_role( 'administrator' );
		$response = $this->dispatch( 'POST', '/mode', array( 'mode' => 'off' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmaint_invalid', $response->get_data()['code'] );
	}

	public function test_settings_read_and_write() {
		$this->as_role( 'administrator' );
		$saved = $this->dispatch( 'POST', '/settings', array( 'heading' => 'Back soon' ) );
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( 'Back soon', $saved->get_data()['heading'] );

		$data = $this->dispatch( 'GET', '/settings' )->get_data();
		$this->assertSame( 'Back soon', $data['heading'] );
		$this->assertArrayNotHasKey( 'mode', $data );
		$this->assertArrayNotHasKey( 'switched_on_at', $data );
		$this->assertStringContainsString( Bypass::PARAM . '=', $data['link'] );
	}

	public function test_the_window_reads_back_in_local_form() {
		$this->as_role( 'administrator' );
		$saved = $this->dispatch( 'POST', '/settings', array( 'window_start' => '2030-01-01T10:00' ) );
		$this->assertSame( '2030-01-01T10:00', $saved->get_data()['window_start'] );
		$data = $this->dispatch( 'GET', '/settings' )->get_data();
		$this->assertSame( '2030-01-01T10:00', $data['window_start'] );
		$this->assertSame( '', $data['window_end'] );
	}

	public function test_a_subscriber_cannot_set_the_window() {
		$this->as_role( 'subscriber' );
		$res = $this->dispatch( 'POST', '/settings', array( 'window_start' => '2030-01-01T10:00' ) );
		$this->assertSame( 403, $res->get_status() );
	}

	public function test_a_bad_window_gives_400_with_the_field() {
		$this->as_role( 'administrator' );
		$res = $this->dispatch( 'POST', '/settings', array( 'window_end' => 'soon' ) );
		$this->assertSame( 400, $res->get_status() );
		$this->assertSame( 'perfmaint_bad_schedule', $res->get_data()['code'] );
		$this->assertSame( 'window_end', $res->get_data()['data']['field'] );
	}

	public function test_bad_colour_gives_400_and_saves_nothing() {
		$this->as_role( 'administrator' );
		$before   = get_option( Settings::OPTION );
		$response = $this->dispatch(
			'POST',
			'/settings',
			array(
				'heading'      => 'Changed',
				'accent_color' => 'red',
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmaint_invalid', $response->get_data()['code'] );
		$this->assertSame( 'accent_color', $response->get_data()['data']['field'] );
		$this->assertSame( $before, get_option( Settings::OPTION ) );
	}

	public function test_token_route_replaces_the_link() {
		$this->as_role( 'administrator' );
		$old  = Bypass::token();
		$data = $this->dispatch( 'POST', '/token' )->get_data();

		$this->assertStringNotContainsString( $old, $data['link'] );
		$this->assertSame( Bypass::link(), $data['link'] );
		$this->assertFalse( Bypass::matches( $old ) );
	}

	public function test_editor_gets_403_and_signed_out_gets_401() {
		$routes = array(
			array( 'POST', '/mode', array( 'mode' => 'maintenance' ) ),
			array( 'POST', '/token', array() ),
			array( 'GET', '/settings', array() ),
			array( 'POST', '/settings', array( 'heading' => 'x' ) ),
		);
		foreach ( $routes as $route ) {
			$this->as_role( 'editor' );
			$this->assertSame( 403, $this->dispatch( ...$route )->get_status(), $route[1] );
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->dispatch( ...$route )->get_status(), $route[1] );
		}
		$this->assertSame( 'live', Mode::current() );
	}

	public function test_check_as_administrator_returns_a_result() {
		$this->as_role( 'administrator' );
		add_filter(
			'pre_http_request',
			static fn() => new \WP_Error( 'http_request_failed', 'Operation timed out' )
		);
		$response = $this->dispatch( 'POST', '/check' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'could_not_check', $response->get_data()['result'] );
		$this->assertNotSame( '', $response->get_data()['message']['title'] );
		$this->assertArrayHasKey( 'help', $response->get_data()['message'] );
		$this->assertArrayHasKey( 'learn', $response->get_data()['message'] );
		$this->assertSame( VisitorCheck::GUIDE . '#could-not-check', $response->get_data()['message']['learn'], 'The script reads message.learn for the link.' );
	}

	public function test_check_is_refused_to_an_editor_and_a_signed_out_visitor() {
		$this->as_role( 'editor' );
		$this->assertSame( 403, $this->dispatch( 'POST', '/check' )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'POST', '/check' )->get_status() );
	}
}
