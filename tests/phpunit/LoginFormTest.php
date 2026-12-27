<?php
/**
 * Covers the sign-in form on the page: posts to the site's own wp-login.php, no script, small (SPEC F10, flow 8, §10).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use DOMDocument;
use DOMXPath;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Page;
use Performant\MaintenanceMode\Settings;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * Page\LoginForm through Page::render(), and the setting through REST.
 */
class LoginFormTest extends WP_UnitTestCase {

	private function render( array $changes ): string {
		return Page::render( array_merge( Settings::DEFAULTS, $changes ), Mode::MAINTENANCE );
	}

	private function xpath( string $html ): DOMXPath {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( $html );
		libxml_clear_errors();
		return new DOMXPath( $dom );
	}

	public function test_the_setting_defaults_to_off() {
		$this->assertFalse( Settings::DEFAULTS['login_form'] );
	}

	public function test_on_the_page_holds_one_form_posting_to_wp_login() {
		$html  = $this->render( array( 'login_form' => true ) );
		$xpath = $this->xpath( $html );

		$forms = $xpath->query( '//form' );
		$this->assertSame( 1, $forms->length );
		$form = $forms->item( 0 );
		$this->assertSame( 'post', $form->getAttribute( 'method' ) );
		$this->assertSame( wp_login_url(), $form->getAttribute( 'action' ) );

		$log = $xpath->query( '//form//input[@name="log"]' )->item( 0 );
		$this->assertSame( 'text', $log->getAttribute( 'type' ) );
		$this->assertSame( 'username', $log->getAttribute( 'autocomplete' ) );

		$pwd = $xpath->query( '//form//input[@name="pwd"]' )->item( 0 );
		$this->assertSame( 'password', $pwd->getAttribute( 'type' ) );
		$this->assertSame( 'current-password', $pwd->getAttribute( 'autocomplete' ) );

		$remember = $xpath->query( '//form//input[@name="rememberme"]' )->item( 0 );
		$this->assertSame( 'checkbox', $remember->getAttribute( 'type' ) );
		$this->assertSame( 'forever', $remember->getAttribute( 'value' ) );

		$redirect = $xpath->query( '//form//input[@name="redirect_to"]' )->item( 0 );
		$this->assertSame( 'hidden', $redirect->getAttribute( 'type' ) );
		$this->assertSame( home_url( '/' ), $redirect->getAttribute( 'value' ) );

		foreach ( array( $log, $pwd, $remember ) as $field ) {
			$id = $field->getAttribute( 'id' );
			$this->assertNotSame( '', $id );
			$this->assertSame( 1, $xpath->query( '//label[@for="' . $id . '"]' )->length, $id );
		}
		$this->assertSame( 1, $xpath->query( '//form//button[@type="submit"]' )->length );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $html );
	}

	public function test_the_form_replaces_the_sign_in_link() {
		$html = $this->render(
			array(
				'login_form'   => true,
				'sign_in_link' => true,
			)
		);

		$this->assertStringNotContainsString( 'class="sign-in"', $html );
	}

	public function test_off_there_is_no_form_and_the_link_follows_its_setting() {
		$with_link = $this->render( array( 'sign_in_link' => true ) );
		$this->assertStringNotContainsString( '<form', $with_link );
		$this->assertStringContainsString( '<p class="sign-in"><a href="' . esc_url( wp_login_url() ) . '">', $with_link );

		$without = $this->render( array() );
		$this->assertStringNotContainsString( '<form', $without );
		$this->assertStringNotContainsString( 'class="sign-in"', $without );
	}

	public function test_the_form_adds_at_most_1_5_kb_and_the_page_stays_under_10_kb() {
		$off = $this->render( array() );
		$on  = $this->render( array( 'login_form' => true ) );

		$this->assertLessThanOrEqual( 1536, strlen( $on ) - strlen( $off ) );
		$this->assertLessThanOrEqual( 10240, strlen( $on ) );
	}

	public function test_a_subscriber_cannot_turn_it_on_and_an_administrator_can() {
		delete_option( Settings::OPTION );
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core test global.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.

		$post = function () {
			$request = new WP_REST_Request( 'POST', '/performant-maintenance/v1/settings' );
			$request->set_body_params( array( 'login_form' => true ) );
			return rest_get_server()->dispatch( $request );
		};

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $post()->get_status() );
		$this->assertFalse( Settings::get()['login_form'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $post();
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['login_form'] );
		$this->assertTrue( Settings::get()['login_form'] );

		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core test global.
	}
}
