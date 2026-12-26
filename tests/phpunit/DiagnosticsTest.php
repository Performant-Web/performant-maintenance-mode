<?php
/**
 * Covers the Copy diagnostics block and its Site Health section (CORE C8, SPEC F9).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Diagnostics;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\VisitorCheck;
use WP_UnitTestCase;

/**
 * Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( VisitorCheck::OPTION );
	}

	public function test_the_block_has_every_label_in_order() {
		$labels = array( 'WordPress version', 'PHP version', 'Database server', 'Web server', 'Multisite', 'Home URL', 'Plugin version', 'Theme', 'Active plugins', 'Mode', 'Switched on', 'Retry-After hours', 'Roles let through', 'Private link', 'Open paths', 'Heading', 'Text', 'Logo', 'Background image', 'Background colour', 'Accent colour', 'Sign in link', 'Keep data', 'Caches found', 'WooCommerce Coming soon', 'Last check', 'Problems' );
		$this->assertSame( $labels, array_keys( Diagnostics::lines() ) );
		$this->assertStringContainsString( "Mode: live\nSwitched on: -", Diagnostics::text() );
	}

	public function test_home_url_is_scheme_and_host_only() {
		update_option( 'home', 'https://example.test/sub/dir' );
		$this->assertSame( 'https://example.test', Diagnostics::lines()['Home URL'] );
	}

	public function test_no_stored_value_that_could_be_private_is_shown() {
		Settings::update(
			array(
				'heading' => 'Secret heading',
				'text'    => 'Call Jane on 555-0100',
				'paths'   => array( '/private-page' ),
			)
		);
		$token = Settings::get()['token'];
		update_option( Settings::OPTION, array_merge( Settings::get(), array( 'token' => 'tok3nvalue99' ) ) );
		$text = Diagnostics::text();

		foreach ( array( 'Secret heading', 'Call Jane', '/private-page', 'tok3nvalue99' ) as $value ) {
			$this->assertStringNotContainsString( $value, $text );
		}
		$this->assertStringContainsString( 'Private link: set', $text );
		$this->assertStringContainsString( 'Open paths: 1', $text );
		$this->assertStringContainsString( 'Heading: set', $text );
		unset( $token );
	}

	public function test_last_check_cause_urls_are_cut_to_scheme_and_host() {
		update_option(
			VisitorCheck::OPTION,
			array(
				'result' => VisitorCheck::COULD_NOT_CHECK,
				'cause'  => 'cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received for https://example.test/private/page',
			)
		);
		$line = Diagnostics::lines()['Last check'];
		$this->assertStringContainsString( 'https://example.test', $line );
		$this->assertStringNotContainsString( '/private/page', $line );
	}

	public function test_no_stored_check_says_none_yet() {
		$this->assertSame( 'none yet', Diagnostics::lines()['Last check'] );
	}

	public function test_problems_lists_the_48_hour_warning_and_is_none_when_fresh() {
		$this->assertSame( 'none', Diagnostics::lines()['Problems'] );

		Mode::set( Mode::MAINTENANCE );
		Settings::write_reserved( array( 'switched_on_at' => time() - 49 * HOUR_IN_SECONDS ) );
		$this->assertStringContainsString( 'Maintenance has been on for more than 48 hours.', Diagnostics::lines()['Problems'] );
	}

	public function test_fresh_site_shows_default_for_both_colours() {
		$lines = Diagnostics::lines();
		$this->assertSame( 'default', $lines['Background colour'] );
		$this->assertSame( 'default', $lines['Accent colour'] );
	}

	public function test_saved_colours_show_their_hex_value() {
		Settings::update(
			array(
				'background_color' => '#112233',
				'accent_color'     => '#abcdef',
			)
		);
		$lines = Diagnostics::lines();
		$this->assertSame( '#112233', $lines['Background colour'] );
		$this->assertSame( '#abcdef', $lines['Accent colour'] );
	}

	public function test_site_health_colour_fields_match_the_copy_block() {
		Settings::update(
			array(
				'background_color' => '#112233',
				'accent_color'     => '#abcdef',
			)
		);
		set_current_screen( 'site-health' );
		$fields = Diagnostics::site_health( array() )['performant-maintenance-mode']['fields'];
		$lines  = Diagnostics::lines();

		$this->assertSame( $lines['Background colour'], $fields['backgroundcolour']['value'] );
		$this->assertSame( $lines['Accent colour'], $fields['accentcolour']['value'] );

		Settings::update(
			array(
				'background_color' => '',
				'accent_color'     => '',
			)
		);
		set_current_screen( 'site-health' );
		$fields = Diagnostics::site_health( array() )['performant-maintenance-mode']['fields'];
		$this->assertSame( 'default', $fields['backgroundcolour']['value'] );
		$this->assertSame( 'default', $fields['accentcolour']['value'] );
	}

	public function test_site_health_section_only_in_admin() {
		set_current_screen( 'site-health' );
		$this->assertTrue( is_admin() );
		$info = Diagnostics::site_health( array() );
		$this->assertArrayHasKey( 'performant-maintenance-mode', $info );
		$this->assertSame( 'Performant Maintenance Mode', $info['performant-maintenance-mode']['label'] );
		$this->assertCount( count( Diagnostics::lines() ), $info['performant-maintenance-mode']['fields'] );

		remove_all_filters( 'debug_information' );
		set_current_screen( 'front' );
		Diagnostics::register();
		$this->assertFalse( has_filter( 'debug_information', array( Diagnostics::class, 'site_health' ) ) );

		set_current_screen( 'site-health' );
		Diagnostics::register();
		$this->assertNotFalse( has_filter( 'debug_information', array( Diagnostics::class, 'site_health' ) ) );
	}
}
