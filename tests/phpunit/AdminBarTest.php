<?php
/**
 * Covers the admin-bar item: one item while the site is off, only for people who can turn it off (SPEC F7, §15).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\AdminBar;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use WP_Admin_Bar;
use WP_UnitTestCase;

// WordPress loads the admin bar class only where the bar is shown; the tests build one directly.
require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

/**
 * AdminBar::register() and AdminBar::add_item().
 */
class AdminBarTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function tear_down() {
		remove_action( 'admin_bar_menu', array( AdminBar::class, 'add_item' ), 100 );
		parent::tear_down();
	}

	/**
	 * Build a bar as the admin bar would, then run our item on it.
	 *
	 * @return WP_Admin_Bar
	 */
	private function bar_after_our_item(): WP_Admin_Bar {
		$bar = new WP_Admin_Bar();
		$bar->initialize();
		AdminBar::add_item( $bar );
		return $bar;
	}

	public function test_an_administrator_sees_maintenance_is_on_linking_to_the_screen() {
		Mode::set( Mode::MAINTENANCE );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$node = $this->bar_after_our_item()->get_node( 'perfmaint-status' );

		$this->assertNotNull( $node );
		$this->assertSame( 'Maintenance is on', $node->title );
		$this->assertSame( admin_url( 'options-general.php?page=performant-maintenance-mode' ), $node->href );
	}

	public function test_coming_soon_says_coming_soon_is_on() {
		Mode::set( Mode::COMING_SOON );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$node = $this->bar_after_our_item()->get_node( 'perfmaint-status' );

		$this->assertSame( 'Coming soon is on', $node->title );
	}

	public function test_an_editor_gets_no_such_node() {
		Mode::set( Mode::MAINTENANCE );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertNull( $this->bar_after_our_item()->get_node( 'perfmaint-status' ) );
	}

	public function test_a_visitor_gets_no_such_node() {
		Mode::set( Mode::MAINTENANCE );
		wp_set_current_user( 0 );

		$this->assertNull( $this->bar_after_our_item()->get_node( 'perfmaint-status' ) );
	}

	public function test_register_hooks_the_item_while_the_site_is_off() {
		Mode::set( Mode::MAINTENANCE );

		AdminBar::register();

		$this->assertSame( 100, has_action( 'admin_bar_menu', array( AdminBar::class, 'add_item' ) ) );
	}

	public function test_register_hooks_nothing_while_live() {
		Mode::set( Mode::LIVE );

		AdminBar::register();

		$this->assertFalse( has_action( 'admin_bar_menu', array( AdminBar::class, 'add_item' ) ) );
	}
}
