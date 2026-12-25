<?php
/**
 * Activation and uninstall: what the plugin creates, keeps and removes (SPEC §14).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

/**
 * Activation creates the settings only when missing, so reactivating keeps the owner's page. On deactivation the
 * plugin's hooks go away, so the site is live at once and the stored mode is kept; caches are cleared if the mode wasn't live.
 */
final class Lifecycle {

	public const LAST_CHECK = 'perfmaint_last_check';

	/**
	 * Activation hook. On a network activation each site gets its own settings (SPEC §11).
	 *
	 * @param bool $network_wide Whether the plugin was network-activated.
	 */
	public static function on_activate( bool $network_wide ): void {
		self::each_site( $network_wide, array( self::class, 'activate' ) );
	}

	/**
	 * Create the settings in live mode, unless they already exist.
	 */
	public static function activate(): void {
		add_option( Settings::OPTION, Settings::DEFAULTS, '', true );
	}

	/**
	 * Deactivation hook. Page caches may hold our page, so clear them on each site that is off; a live site has none of our page, and flushing for nothing costs.
	 *
	 * @param bool $network_deactivating Whether the plugin was network-deactivated; then every site is checked, not only the current one.
	 */
	public static function on_deactivate( bool $network_deactivating = false ): void {
		self::each_site( $network_deactivating, array( self::class, 'purge_caches_if_off' ) );
	}

	/**
	 * Clear the page caches of the current site, unless its mode is live.
	 */
	public static function purge_caches_if_off(): void {
		if ( Mode::current() !== Mode::LIVE ) {
			CachePurge::purge();
		}
	}

	/**
	 * Uninstall hook, once for the plugin and for each site of a network (SPEC §14).
	 */
	public static function on_uninstall(): void {
		self::each_site( true, array( self::class, 'uninstall' ) );
	}

	/**
	 * Remove this site's data. With "keep data" on, the settings stay; the last check result always goes.
	 */
	public static function uninstall(): void {
		delete_option( self::LAST_CHECK );

		if ( Settings::get()['keep_data'] ) {
			return;
		}
		delete_option( Settings::OPTION );
	}

	/**
	 * Run an action on the current site, or on every site of a network when $all_sites is true.
	 *
	 * @param bool     $all_sites Whether to loop over the network's sites.
	 * @param callable $action    The action to run once per site.
	 */
	private static function each_site( bool $all_sites, callable $action ): void {
		if ( ! $all_sites || ! is_multisite() ) {
			$action();
			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			$action();
			restore_current_blog();
		}
	}
}
