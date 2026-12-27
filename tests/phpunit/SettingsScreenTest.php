<?php
/**
 * Covers Settings → Maintenance Mode: the modes, notices, roles, the preview and what it loads (SPEC §9, flow 7, §10).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Admin\SettingsScreen;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\VisitorCheck;
use WPDieException;
use WP_UnitTestCase;

/**
 * SettingsScreen.
 */
class SettingsScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		unset( $_GET['_wpnonce'] );
		delete_option( 'woocommerce_coming_soon' );
		parent::tear_down();
	}

	private function screen(): string {
		ob_start();
		SettingsScreen::render();
		return html_entity_decode( (string) ob_get_clean(), ENT_QUOTES );
	}

	private function overdue( int $hours ): void {
		Mode::set( Mode::MAINTENANCE );
		Settings::write_reserved( array( 'switched_on_at' => time() - $hours * HOUR_IN_SECONDS ) );
	}

	public function test_shows_the_three_modes_with_their_lines_and_the_current_one_checked() {
		Mode::set( Mode::COMING_SOON );
		$html = $this->screen();

		$this->assertStringContainsString( 'Everyone sees your site.', $html );
		$this->assertStringContainsString( 'status 503', $html );
		$this->assertStringContainsString( 'status 200, and search engines are asked not to index it.', $html );
		$this->assertMatchesRegularExpression( '/value="coming-soon" checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="live" checked/', $html );
	}

	public function test_warns_after_48_hours_of_maintenance_and_not_at_47() {
		$this->overdue( 48 );
		$this->assertStringContainsString( 'Maintenance has been on for more than 48 hours.', $this->screen() );

		$this->overdue( 47 );
		$this->assertStringNotContainsString( 'Maintenance has been on for more than 48 hours.', $this->screen() );
	}

	public function test_woocommerce_notice_is_absent_without_woocommerce() {
		update_option( 'woocommerce_coming_soon', 'yes' );
		$this->assertFalse( class_exists( 'WooCommerce', false ) );
		$this->assertStringNotContainsString( "WooCommerce's Coming soon mode is also on", $this->screen() );
	}

	/**
	 * Its own process, so the stub class never reaches other tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_notice_follows_its_option_when_woocommerce_is_active() {
		require_once __DIR__ . '/stubs/woocommerce.php';

		update_option( 'woocommerce_coming_soon', 'yes' );
		$this->assertStringContainsString( "WooCommerce's Coming soon mode is also on", $this->screen() );
		update_option( 'woocommerce_coming_soon', 'no' );
		$this->assertStringNotContainsString( "WooCommerce's Coming soon mode is also on", $this->screen() );
	}

	public function test_the_administrator_role_is_checked_and_disabled() {
		$this->assertMatchesRegularExpression( '/value="administrator" checked[^>]*disabled/', $this->screen() );
	}

	public function test_preview_prints_the_page_for_an_administrator_with_a_good_nonce() {
		update_option( Settings::OPTION, array_merge( Settings::DEFAULTS, array( 'heading' => 'Back soon' ) ) );
		$_GET['_wpnonce'] = wp_create_nonce( SettingsScreen::ACTION );

		ob_start();
		SettingsScreen::preview();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<h1>Back soon</h1>', $html );
	}

	public function test_preview_dies_with_403_for_an_editor_and_for_a_bad_nonce() {
		$_GET['_wpnonce'] = 'bad';
		$this->assert_preview_dies();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET['_wpnonce'] = wp_create_nonce( SettingsScreen::ACTION );
		$this->assert_preview_dies();
	}

	private function assert_preview_dies(): void {
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		$this->expected_status = null;
		try {
			SettingsScreen::preview();
			$this->fail( 'The preview should have died.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $this->expected_status );
		} finally {
			remove_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		}
	}

	/**
	 * Status the last wp_die() was called with.
	 *
	 * @var int|null
	 */
	private $expected_status = null;

	public function die_handler() {
		return function ( $message, $title, $args ) {
			$this->expected_status = $args['response'] ?? null;
			throw new WPDieException( 'died' );
		};
	}

	public function test_shows_the_diagnostics_block_and_copy_button() {
		$html = $this->screen();
		$this->assertStringContainsString( 'id="perfmaint-diagnostics"', $html );
		$this->assertStringContainsString( 'Mode: live', $html );
		$this->assertStringContainsString( 'Copy diagnostics', $html );
	}

	private function window( int $start, int $end ): void {
		$now = time();
		Mode::set( Mode::MAINTENANCE );
		Settings::update(
			array(
				'window_start' => $start ? Schedule::format( $now + $start ) : '',
				'window_end'   => $end ? Schedule::format( $now + $end ) : '',
			)
		);
	}

	public function test_schedule_fields_and_no_line_without_a_window() {
		$html = $this->screen();
		$this->assertStringContainsString( 'id="perfmaint-schedule-form"', $html );
		$this->assertStringContainsString( 'Page on from', $html );
		$this->assertStringContainsString( 'Page on until', $html );
		$this->assertStringContainsString( 'type="datetime-local"', $html );
		$this->assertStringContainsString( 'Leave both empty to switch by hand.', $html );
		$this->assertStringNotContainsString( 'perfmaint-schedule-state', $html );
	}

	public function test_each_schedule_state_renders_its_line() {
		$this->window( HOUR_IN_SECONDS, 2 * HOUR_IN_SECONDS );
		$this->assertStringContainsString( 'Waiting: starts ', $this->screen() );

		$this->window( -HOUR_IN_SECONDS, 2 * HOUR_IN_SECONDS );
		$this->assertStringContainsString( 'Showing until ', $this->screen() );

		$this->window( -HOUR_IN_SECONDS, 0 );
		$this->assertStringContainsString( 'Showing, no end set', $this->screen() );

		$this->window( -2 * HOUR_IN_SECONDS, -HOUR_IN_SECONDS );
		$this->assertStringContainsString( 'Ended ', $this->screen() );
	}

	public function test_live_with_a_window_says_the_schedule_applies_only_in_other_modes() {
		$this->window( HOUR_IN_SECONDS, 0 );
		Mode::set( Mode::LIVE );
		$this->assertStringContainsString( 'The schedule applies only in Maintenance or Coming soon.', $this->screen() );
	}

	public function test_cron_warning_needs_cron_disabled_and_a_window() {
		add_filter( 'perfmaint_cron_disabled', '__return_true' );
		$this->assertStringNotContainsString( 'WP-Cron is disabled', $this->screen() );

		$this->window( HOUR_IN_SECONDS, 0 );
		$html = $this->screen();
		$this->assertStringContainsString( 'WP-Cron is disabled on this site', $html );
		$this->assertStringContainsString( '#schedule-cron', $html );

		remove_filter( 'perfmaint_cron_disabled', '__return_true' );
		add_filter( 'perfmaint_cron_disabled', '__return_false' );
		$this->assertStringNotContainsString( 'WP-Cron is disabled', $this->screen() );
		remove_filter( 'perfmaint_cron_disabled', '__return_false' );
	}

	public function test_rendering_runs_at_most_five_queries() {
		global $wpdb;
		wp_roles(); // Loaded by the admin anyway before the screen renders.
		wp_get_theme()->get( 'Name' ); // Core's admin loads the theme (and its roots transient) before any screen, too.
		$before = $wpdb->num_queries;
		$this->screen();
		$this->assertLessThanOrEqual( 5, $wpdb->num_queries - $before );
	}

	public function test_assets_load_on_our_screen_only() {
		SettingsScreen::add_menu();
		SettingsScreen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfmaint-settings', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'perfmaint-settings', 'enqueued' ) );

		$this->assertNotSame( '', SettingsScreen::hook_suffix() );
		SettingsScreen::enqueue( SettingsScreen::hook_suffix() );
		$this->assertTrue( wp_script_is( 'perfmaint-settings', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'perfmaint-settings', 'enqueued' ) );
	}

	public function test_an_editor_has_no_menu_entry() {
		global $submenu, $menu;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		SettingsScreen::add_menu();

		$this->assertEmpty( $submenu['options-general.php'] ?? array() );
	}

	public function test_what_visitors_see_sits_after_the_switch_and_before_the_fields() {
		$html = $this->screen();
		$at   = strpos( $html, 'What visitors see' );

		$this->assertNotFalse( $at );
		$this->assertGreaterThan( strpos( $html, 'perfmaint-mode-form' ), $at );
		$this->assertLessThan( strpos( $html, 'perfmaint-page-form' ), $at );
		$this->assertStringContainsString( 'Check what visitors see', $html );
		$this->assertStringContainsString( 'Not checked yet.', $html );
		$this->assertMatchesRegularExpression( '/class="perfmaint-result[^"]*" role="status"/', $html );
	}

	public function test_shows_the_stored_result_with_the_cache_to_clear() {
		update_option(
			VisitorCheck::OPTION,
			array(
				'result'     => VisitorCheck::SITE_SHOWING,
				'mode'       => Mode::MAINTENANCE,
				'status'     => 200,
				'caches'     => array( 'WP Rocket' ),
				'checked_at' => time() - 300,
			),
			false
		);
		$html = $this->screen();

		$this->assertStringContainsString( 'Visitors still see your site, not this page.', $html );
		$this->assertStringContainsString( 'Clear the cache in WP Rocket', $html );
		$this->assertStringContainsString( 'Checked 5 minutes ago.', $html );
		$this->assertStringNotContainsString( 'Not checked yet.', $html );
		$this->assertStringContainsString( 'notice-warning', $html );
	}

	public function test_a_problem_result_prints_learn_more_and_the_warning_does_too() {
		update_option(
			VisitorCheck::OPTION,
			array(
				'result'     => VisitorCheck::COULD_NOT_CHECK,
				'mode'       => Mode::MAINTENANCE,
				'status'     => 0,
				'caches'     => array(),
				'cause'      => 'http_request_failed: timed out',
				'checked_at' => time(),
			),
			false
		);
		$this->overdue( 48 );
		$html = $this->screen();

		$this->assertStringContainsString( 'href="https://performantweb.com/guides/maintenance-mode/#could-not-check" target="_blank" rel="noopener">Learn more</a>', $html );
		$this->assertStringContainsString( 'href="https://performantweb.com/guides/maintenance-mode/#48-hours" target="_blank" rel="noopener">Learn more</a>', $html );
	}

	public function test_the_support_forum_link_sits_under_the_diagnostics() {
		$html    = $this->screen();
		$support = strpos( $html, 'href="https://wordpress.org/support/plugin/performant-maintenance-mode/" target="_blank" rel="noopener"' );

		$this->assertNotFalse( $support );
		$this->assertGreaterThan( strpos( $html, 'id="perfmaint-diagnostics"' ), $support );
		$this->assertGreaterThan( strpos( $html, 'id="perfmaint-diagnostics-section"' ), $support );
	}

	public function test_a_stored_result_keeps_rendering_within_five_queries() {
		global $wpdb;
		update_option( VisitorCheck::OPTION, VisitorCheck::classify( Mode::LIVE, new \WP_Error( 'x', 'y' ), array() ), false );
		wp_roles();
		wp_get_theme()->get( 'Name' ); // Core's admin loads the theme before any screen.
		$before = $wpdb->num_queries;
		$this->screen();
		$this->assertLessThanOrEqual( 5, $wpdb->num_queries - $before );
	}
}
