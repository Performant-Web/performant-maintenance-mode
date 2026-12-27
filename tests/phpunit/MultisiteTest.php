<?php
/**
 * Covers a network: each site has its own switch, and a site created on a network-active plugin gets its settings (SPEC §11, §6.8).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Bypass;
use Performant\MaintenanceMode\Lifecycle;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Page;
use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use WP_UnitTestCase;

/**
 * Per-site behaviour on multisite. Every test is skipped on a single site.
 */
class MultisiteTest extends WP_UnitTestCase {

	private const PLUGIN_SITE_OPTION = 'active_sitewide_plugins';

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'multisite only' );
		}
	}

	public function tear_down() {
		delete_site_option( self::PLUGIN_SITE_OPTION );
		parent::tear_down();
	}

	public function test_switching_one_site_off_leaves_another_site_live() {
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		update_blog_option( $second, Settings::OPTION, Settings::DEFAULTS );
		$second_before = get_blog_option( $second, Settings::OPTION );

		switch_to_blog( $first );
		Mode::set( 'maintenance' );
		restore_current_blog();

		$this->assertSame( 'maintenance', Mode::current() );
		switch_to_blog( $second );
		$this->assertSame( 'live', Mode::current() );
		restore_current_blog();
		$this->assertSame( $second_before, get_blog_option( $second, Settings::OPTION ) );
	}

	public function test_each_site_has_its_own_bypass_token_and_replacing_one_leaves_the_other() {
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();

		switch_to_blog( $first );
		$first_token = Bypass::token();
		restore_current_blog();

		switch_to_blog( $second );
		$second_token = Bypass::token();
		restore_current_blog();
		$this->assertNotSame( $first_token, $second_token );

		switch_to_blog( $first );
		Bypass::replace_token();
		restore_current_blog();

		switch_to_blog( $second );
		$this->assertSame( $second_token, Bypass::token() );
		restore_current_blog();
	}

	public function test_a_site_created_on_a_network_active_plugin_gets_the_default_settings_autoloaded() {
		$this->activate_network_wide();

		$new = $this->factory()->blog->create();

		switch_to_blog( $new );
		$stored = get_option( Settings::OPTION );
		$this->assertSame( Settings::DEFAULTS, $stored );
		// WordPress 6.6+ stores the flag as 'on'; older cores as 'yes'. Either means autoloaded.
		$this->assertContains( $this->autoload_flag( Settings::OPTION ), array( 'yes', 'on' ) );
		restore_current_blog();
	}

	public function test_a_site_created_while_the_plugin_is_not_network_active_gets_no_settings() {
		$new = $this->factory()->blog->create();

		switch_to_blog( $new );
		$this->assertFalse( get_option( Settings::OPTION, false ) );
		restore_current_blog();
	}

	public function test_a_window_saved_on_one_site_leaves_another_site_live_with_no_boundary_event() {
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		$start  = time() + HOUR_IN_SECONDS;

		switch_to_blog( $second );
		$this->set_window( $start, $start + HOUR_IN_SECONDS );
		restore_current_blog();

		switch_to_blog( $first );
		$this->assertSame( Schedule::NONE, Schedule::state( Settings::get(), time() ) );
		$this->assertSame( Mode::LIVE, Mode::current() );
		$this->assertFalse( wp_next_scheduled( Schedule::HOOK, array( $start ) ) );
		restore_current_blog();

		switch_to_blog( $second );
		$this->assertNotFalse( wp_next_scheduled( Schedule::HOOK, array( $start ) ) );
		restore_current_blog();
	}

	public function test_network_deactivation_clears_the_boundary_events_of_every_site() {
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		$start  = time() + HOUR_IN_SECONDS;

		switch_to_blog( $first );
		$this->set_window( $start, $start + HOUR_IN_SECONDS );
		restore_current_blog();
		switch_to_blog( $second );
		$this->set_window( $start, $start + HOUR_IN_SECONDS );
		restore_current_blog();

		Lifecycle::on_deactivate( true );

		foreach ( array( $first, $second ) as $site ) {
			switch_to_blog( $site );
			$this->assertFalse( wp_next_scheduled( Schedule::HOOK, array( $start ) ), "site {$site} still has a boundary event" );
			restore_current_blog();
		}
	}

	public function test_the_sign_in_form_on_one_site_does_not_show_on_another() {
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		update_blog_option( $second, Settings::OPTION, array_merge( Settings::DEFAULTS, array( 'login_form' => true ) ) );

		switch_to_blog( $first );
		$first_html = Page::render( Settings::get(), Mode::MAINTENANCE );
		restore_current_blog();
		$this->assertStringNotContainsString( 'name="log"', $first_html );

		switch_to_blog( $second );
		$second_html = Page::render( Settings::get(), Mode::MAINTENANCE );
		restore_current_blog();
		$this->assertStringContainsString( 'name="log"', $second_html );
	}

	public function test_a_site_created_on_a_network_active_plugin_has_no_window_and_no_login_form() {
		$this->activate_network_wide();

		$new = $this->factory()->blog->create();

		switch_to_blog( $new );
		$stored = get_option( Settings::OPTION );
		$this->assertSame( 0, $stored['window_start'] );
		$this->assertSame( 0, $stored['window_end'] );
		$this->assertFalse( $stored['login_form'] );
		restore_current_blog();
	}

	/**
	 * Save a window on the current site and schedule its boundary events, as a save does.
	 *
	 * @param int $start Unix time of the start.
	 * @param int $end   Unix time of the end.
	 */
	private function set_window( int $start, int $end ): void {
		$settings = array(
			'mode'         => Mode::LIVE,
			'window_start' => $start,
			'window_end'   => $end,
		);
		update_option( Settings::OPTION, array_merge( Settings::get(), $settings ), true );
		Schedule::reschedule();
	}

	private function activate_network_wide(): void {
		$active                                      = get_site_option( self::PLUGIN_SITE_OPTION, array() );
		$active[ plugin_basename( PERFMAINT_FILE ) ] = time();
		update_site_option( self::PLUGIN_SITE_OPTION, $active );
	}

	/**
	 * The autoload flag of an option on the current site, read from the table so the options cache can't answer.
	 *
	 * @param string $name The option name.
	 * @return string 'yes' or 'on' when autoloaded, 'no' when not, '' when the option is missing.
	 */
	private function autoload_flag( string $name ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the cache is what this checks against.
		return (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name )
		);
	}
}
