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
	 * On activation, store the settings once, autoloaded, so reading them later never costs a query (SPEC §6.8).
	 */
	public static function activate(): void {
		add_option( Settings::OPTION, Settings::DEFAULTS, '', true );
	}

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Gate::register();
		AdminBar::register();
		Cli::register();
		CachePurge::register();
		OpenPaths::register();
		Rest::register();
		SettingsScreen::register();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfmaint_loaded' );
	}
}
