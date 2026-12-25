<?php
/**
 * Clears the page caches of the known cache plugins (SPEC §11, F6).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

/**
 * A cache that keeps the old page after a switch is the "it says on, but the site still shows" pain (SPEC §3).
 * Each cache is cleared only if its documented function exists, so nothing is called on a site without it.
 */
final class CachePurge {

	/**
	 * Hook the purge to a real mode change. Registering makes no query and prints nothing (SPEC §10).
	 */
	public static function register(): void {
		add_action( 'perfmaint_mode_changed', array( self::class, 'on_mode_changed' ), 10, 0 );
	}

	/**
	 * Listener for perfmaint_mode_changed, every direction.
	 */
	public static function on_mode_changed(): void {
		self::purge();
	}

	/**
	 * The known caches.
	 *
	 * @return array<int, array{id: string, name: string, active: callable, purge: callable}>
	 */
	public static function plugins(): array {
		return array(
			array(
				'id'     => 'wp-super-cache',
				'name'   => 'WP Super Cache',
				'active' => static fn(): bool => function_exists( 'wp_cache_clear_cache' ),
				'purge'  => static function (): void {
					wp_cache_clear_cache();
				},
			),
			array(
				'id'     => 'w3-total-cache',
				'name'   => 'W3 Total Cache',
				'active' => static fn(): bool => function_exists( 'w3tc_flush_all' ),
				'purge'  => static function (): void {
					w3tc_flush_all();
				},
			),
			array(
				'id'     => 'wp-rocket',
				'name'   => 'WP Rocket',
				'active' => static fn(): bool => function_exists( 'rocket_clean_domain' ),
				'purge'  => static function (): void {
					rocket_clean_domain();
				},
			),
			array(
				'id'     => 'litespeed-cache',
				'name'   => 'LiteSpeed Cache',
				'active' => static fn(): bool => defined( 'LSCWP_V' ),
				'purge'  => static function (): void {
					// Third-party hook name, documented by LiteSpeed's API.
					do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				},
			),
			array(
				'id'     => 'wp-fastest-cache',
				'name'   => 'WP Fastest Cache',
				'active' => static fn(): bool => function_exists( 'wpfc_clear_all_cache' ),
				'purge'  => static function (): void {
					wpfc_clear_all_cache( true );
				},
			),
			array(
				'id'     => 'object-cache',
				'name'   => 'Object cache',
				'active' => static fn(): bool => (bool) wp_using_ext_object_cache(),
				'purge'  => static function (): void {
					wp_cache_flush();
				},
			),
		);
	}

	/**
	 * Clear every active cache. A failing cache is skipped: the switch is already saved.
	 *
	 * @param array<int, array{name: string, active: callable, purge: callable}> $plugins Entries from plugins().
	 * @return string[] Names of the caches cleared.
	 */
	public static function purge_with( array $plugins ): array {
		$cleared = array();
		foreach ( $plugins as $plugin ) {
			try {
				if ( ! ( $plugin['active'] )() ) {
					continue;
				}
				( $plugin['purge'] )();
				$cleared[] = $plugin['name'];
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return $cleared;
	}

	/**
	 * Clear all known active caches.
	 *
	 * @return string[] Names of the caches cleared.
	 */
	public static function purge(): array {
		return self::purge_with( self::plugins() );
	}

	/**
	 * Names of the known caches that are active here.
	 *
	 * @return string[]
	 */
	public static function active(): array {
		$names = array();
		foreach ( self::plugins() as $plugin ) {
			if ( ( $plugin['active'] )() ) {
				$names[] = $plugin['name'];
			}
		}
		return $names;
	}
}
