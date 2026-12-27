<?php
/**
 * Covers activation, deactivation and uninstall: what is created, kept and removed (SPEC §14).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Lifecycle;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use WP_UnitTestCase;

/**
 * Lifecycle::activate(), Lifecycle::on_activate(), Lifecycle::uninstall() and Lifecycle::on_uninstall().
 */
class LifecycleTest extends WP_UnitTestCase {

	private const LAST_CHECK = 'perfmaint_last_check';

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( self::LAST_CHECK );
	}

	public function test_activation_on_a_fresh_site_creates_the_settings_in_live_mode() {
		$this->assertFalse( get_option( Settings::OPTION, false ) );

		Lifecycle::activate();

		$stored = get_option( Settings::OPTION );
		$this->assertIsArray( $stored );
		$this->assertSame( 'live', $stored['mode'] );
		$this->assertSame( 'live', Mode::current() );
	}

	public function test_activation_over_existing_settings_changes_nothing() {
		Settings::update( array( 'heading' => 'Back soon' ) );
		Settings::write_reserved(
			array(
				'mode'           => 'maintenance',
				'switched_on_at' => 1700000000,
			)
		);
		$before = get_option( Settings::OPTION );

		Lifecycle::activate();

		$this->assertSame( $before, get_option( Settings::OPTION ) );
		$this->assertSame( 'maintenance', Mode::current() );
	}

	public function test_activation_is_registered_once_and_only_through_lifecycle() {
		global $wp_filter;

		// The main file registers the activation hook; a second registration would be a second owner of activation.
		$hook      = 'activate_' . plugin_basename( PERFMAINT_FILE );
		$callbacks = array();
		if ( isset( $wp_filter[ $hook ] ) ) {
			foreach ( $wp_filter[ $hook ]->callbacks as $at_priority ) {
				$callbacks = array_merge( $callbacks, array_values( $at_priority ) );
			}
		}

		$this->assertCount( 1, $callbacks );
		$this->assertSame( array( Lifecycle::class, 'on_activate' ), $callbacks[0]['function'] );
	}

	public function test_uninstall_removes_both_options_when_keep_data_is_off() {
		Settings::update( array( 'heading' => 'Back soon' ) );
		update_option( self::LAST_CHECK, array( 'ok' => true ), false );

		Lifecycle::uninstall();

		$this->assertFalse( get_option( Settings::OPTION, false ) );
		$this->assertFalse( get_option( self::LAST_CHECK, false ) );
	}

	public function test_uninstall_with_keep_data_keeps_the_settings_and_removes_the_last_check() {
		Settings::update(
			array(
				'heading'   => 'Back soon',
				'keep_data' => true,
			)
		);
		update_option( self::LAST_CHECK, array( 'ok' => true ), false );

		Lifecycle::uninstall();

		$this->assertIsArray( get_option( Settings::OPTION ) );
		$this->assertSame( 'Back soon', Settings::get()['heading'] );
		$this->assertFalse( get_option( self::LAST_CHECK, false ) );
	}

	public function test_reactivation_keeps_the_mode_so_the_owner_gets_their_last_choice_back() {
		Mode::set( 'coming-soon' );

		// Deactivation has no hook: the stored mode is untouched while the plugin is off.
		Lifecycle::activate();

		$this->assertSame( 'coming-soon', Mode::current() );
	}

	public function test_on_activate_on_a_single_site_creates_the_settings() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single-site case; the multisite run covers the network path.' );
		}

		Lifecycle::on_activate( false );

		$this->assertSame( 'live', Settings::get()['mode'] );
	}

	public function test_network_activation_gives_each_site_its_own_settings() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite install (bin/check --full runs the multisite suite).' );
		}
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		delete_blog_option( $first, Settings::OPTION );
		delete_blog_option( $second, Settings::OPTION );

		Lifecycle::on_activate( true );

		$this->assertIsArray( get_blog_option( $first, Settings::OPTION ) );
		$this->assertIsArray( get_blog_option( $second, Settings::OPTION ) );

		switch_to_blog( $second );
		Settings::update( array( 'heading' => 'Second site only' ) );
		restore_current_blog();

		$this->assertSame( '', Settings::get()['heading'] );
	}

	public function test_network_deactivation_clears_the_caches_of_every_site_that_is_off() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite install (bin/check --gate runs the multisite suite).' );
		}
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		// Current site A is live; site B is in maintenance and only B's cache should be cleared.
		update_blog_option( $first, Settings::OPTION, array_merge( Settings::DEFAULTS, array( 'mode' => 'live' ) ) );
		update_blog_option( $second, Settings::OPTION, array_merge( Settings::DEFAULTS, array( 'mode' => 'maintenance' ) ) );

		wp_using_ext_object_cache( true );
		try {
			wp_cache_set( 'perfmaint_sentinel', 1 );
			Lifecycle::on_deactivate( true );

			$this->assertFalse( wp_cache_get( 'perfmaint_sentinel' ), 'Site B (in maintenance) was not purged.' );
			$this->assertSame( $first, get_current_blog_id() );
		} finally {
			wp_using_ext_object_cache( false );
		}
	}

	public function test_single_site_deactivation_on_a_network_only_looks_at_the_current_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite install (bin/check --gate runs the multisite suite).' );
		}
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		update_blog_option( $first, Settings::OPTION, array_merge( Settings::DEFAULTS, array( 'mode' => 'live' ) ) );
		update_blog_option( $second, Settings::OPTION, array_merge( Settings::DEFAULTS, array( 'mode' => 'maintenance' ) ) );

		wp_using_ext_object_cache( true );
		try {
			wp_cache_set( 'perfmaint_sentinel', 1 );
			Lifecycle::on_deactivate( false );

			$this->assertSame( 1, wp_cache_get( 'perfmaint_sentinel' ), 'Live current site A should not be purged.' );
			$this->assertSame( $first, get_current_blog_id() );
		} finally {
			wp_using_ext_object_cache( false );
		}
	}

	public function test_network_uninstall_removes_the_options_on_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite install (bin/check --full runs the multisite suite).' );
		}
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		update_blog_option( $first, Settings::OPTION, Settings::DEFAULTS );
		update_blog_option( $second, Settings::OPTION, Settings::DEFAULTS );
		update_blog_option( $second, self::LAST_CHECK, array( 'ok' => true ) );

		Lifecycle::on_uninstall();

		$this->assertFalse( get_blog_option( $first, Settings::OPTION, false ) );
		$this->assertFalse( get_blog_option( $second, Settings::OPTION, false ) );
		$this->assertFalse( get_blog_option( $second, self::LAST_CHECK, false ) );
	}

	public function test_deactivation_removes_the_boundary_events() {
		wp_schedule_single_event( time() + 3600, Schedule::HOOK, array( time() + 3600 ) );

		Lifecycle::on_deactivate();

		$this->assertSame( array(), array_filter( _get_cron_array(), static fn( $hooks ) => isset( $hooks[ Schedule::HOOK ] ) ) );
	}

	public function test_network_deactivation_removes_the_boundary_events_on_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite install (bin/check --gate runs the multisite suite).' );
		}
		$first  = get_current_blog_id();
		$second = $this->factory()->blog->create();
		foreach ( array( $first, $second ) as $id ) {
			switch_to_blog( $id );
			wp_schedule_single_event( time() + 3600, Schedule::HOOK, array( time() + 3600 ) );
			restore_current_blog();
		}

		Lifecycle::on_deactivate( true );

		foreach ( array( $first, $second ) as $id ) {
			switch_to_blog( $id );
			$left = array_filter( (array) _get_cron_array(), static fn( $hooks ) => isset( $hooks[ Schedule::HOOK ] ) );
			restore_current_blog();
			$this->assertSame( array(), $left, "Site $id still has boundary events." );
		}
	}

	public function test_uninstall_removes_the_boundary_events() {
		wp_schedule_single_event( time() + 3600, Schedule::HOOK, array( time() + 3600 ) );

		Lifecycle::uninstall();

		$this->assertSame( array(), array_filter( (array) _get_cron_array(), static fn( $hooks ) => isset( $hooks[ Schedule::HOOK ] ) ) );
	}
}
