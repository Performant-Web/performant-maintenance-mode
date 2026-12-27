<?php
/**
 * The one admin-bar item we add: "Maintenance is on", only while the site is off and only for people who can turn it off (SPEC F7, §15).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use WP_Admin_Bar;

/**
 * Hooked on admin_bar_menu only while the mode is not live, so a live site adds nothing (SPEC §6.8).
 */
final class AdminBar {

	/**
	 * Node id of the item, so it can be found and tested.
	 */
	public const NODE_ID = 'perfmaint-status';

	/**
	 * Hook the item. Nothing is added while live.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( Mode::LIVE === Mode::current() ) {
			return;
		}
		add_action( 'admin_bar_menu', array( self::class, 'add_item' ), 100 );
	}

	/**
	 * Add the item for people who can switch the mode off. Everyone else gets no trace of it.
	 *
	 * @param WP_Admin_Bar $bar The admin bar being built.
	 * @return void
	 */
	public static function add_item( WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( 'manage_options' ) || Mode::LIVE === Mode::effective() ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => self::NODE_ID,
				'title' => self::title_for( Mode::effective() ),
				'href'  => admin_url( 'options-general.php?page=performant-maintenance-mode' ),
			)
		);
	}

	/**
	 * The item's words for a closed mode. Plain words, so a site owner knows at a glance what is on.
	 *
	 * @param string $mode One of Mode::MODES.
	 * @return string
	 */
	private static function title_for( string $mode ): string {
		if ( Mode::COMING_SOON === $mode ) {
			return __( 'Coming soon is on', 'performant-maintenance-mode' );
		}
		return __( 'Maintenance is on', 'performant-maintenance-mode' );
	}
}
