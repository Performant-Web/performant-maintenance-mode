<?php
/**
 * Plugin entry point.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use Performant\MaintenanceMode\Admin\SettingsScreen;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Gate::register();
		if ( is_multisite() ) {
			Lifecycle::register();
		}
		AdminBar::register();
		Cli::register();
		Diagnostics::register();
		CachePurge::register();
		add_action( Schedule::HOOK, array( Schedule::class, 'on_boundary' ) );
		OpenPaths::register();
		Rest::register();
		SettingsScreen::register();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfmaint_loaded' );
	}
}
