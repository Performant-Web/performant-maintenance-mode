<?php
/**
 * Covers CachePurge: which caches are cleared, and when (SPEC §11, §14).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\CachePurge;
use Performant\MaintenanceMode\Lifecycle;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use WP_UnitTestCase;

/**
 * CachePurge::purge_with(), active() and the listeners on mode changes and deactivation.
 */
class CachePurgeTest extends WP_UnitTestCase {

	/**
	 * Times the purge listener has run.
	 *
	 * @var int
	 */
	private int $runs = 0;

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->runs = 0;
	}

	/**
	 * Count flushes of the object cache through the real hook-free path: wrap the listener.
	 */
	private function count_purges(): void {
		remove_action( 'perfmaint_mode_changed', array( CachePurge::class, 'on_mode_changed' ), 10 );
		add_action(
			'perfmaint_mode_changed',
			function () {
				++$this->runs;
			},
			10,
			0
		);
	}

	public function test_only_the_active_entry_is_purged_and_named() {
		$called  = array();
		$plugins = array(
			array(
				'name'   => 'On',
				'active' => fn() => true,
				'purge'  => function () use ( &$called ) {
					$called[] = 'On';
				},
			),
			array(
				'name'   => 'Off',
				'active' => fn() => false,
				'purge'  => function () use ( &$called ) {
					$called[] = 'Off';
				},
			),
		);

		$this->assertSame( array( 'On' ), CachePurge::purge_with( $plugins ) );
		$this->assertSame( array( 'On' ), $called );
	}

	public function test_a_throwing_entry_does_not_stop_the_next_and_is_left_out() {
		$plugins = array(
			array(
				'name'   => 'Broken',
				'active' => fn() => true,
				'purge'  => function () {
					throw new \RuntimeException( 'boom' );
				},
			),
			array(
				'name'   => 'Fine',
				'active' => fn() => true,
				'purge'  => function () {},
			),
		);

		$this->assertSame( array( 'Fine' ), CachePurge::purge_with( $plugins ) );
	}

	public function test_active_is_empty_on_the_bare_stack_and_names_an_external_object_cache() {
		$this->assertSame( array(), CachePurge::active() );

		wp_using_ext_object_cache( true );
		try {
			$this->assertSame( array( 'Object cache' ), CachePurge::active() );
		} finally {
			wp_using_ext_object_cache( false );
		}
	}

	public function test_the_listener_runs_once_per_real_change_and_never_for_the_same_mode() {
		$this->count_purges();

		Mode::set( 'maintenance' );
		Mode::set( 'coming-soon' );
		Mode::set( 'live' );
		$this->assertSame( 3, $this->runs );

		Mode::set( 'live' );
		$this->assertSame( 3, $this->runs );
	}

	public function test_the_listener_is_registered_by_boot() {
		$this->assertNotFalse( has_action( 'perfmaint_mode_changed', array( CachePurge::class, 'on_mode_changed' ) ) );
	}

	public function test_deactivation_flushes_in_maintenance_and_not_while_live() {
		wp_using_ext_object_cache( true );
		try {
			// A flush empties the cache, so the sentinel shows whether one happened.
			Settings::write_reserved( array( 'mode' => 'live' ) );
			wp_cache_set( 'perfmaint_sentinel', 1 );
			Lifecycle::on_deactivate();
			$this->assertSame( 1, wp_cache_get( 'perfmaint_sentinel' ) );

			Settings::write_reserved( array( 'mode' => 'maintenance' ) );
			wp_cache_set( 'perfmaint_sentinel', 1 );
			Lifecycle::on_deactivate();
			$this->assertFalse( wp_cache_get( 'perfmaint_sentinel' ) );
		} finally {
			wp_using_ext_object_cache( false );
		}
	}
}
