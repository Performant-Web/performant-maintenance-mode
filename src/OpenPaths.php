<?php
/**
 * The paths that stay open: the owner's list, the fixed routes, and the REST content routes (SPEC F4, §6.4, §6.6).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use WP_Error;
use WP_REST_Response;

/**
 * Text comparison only: the owner's entries are never used as a pattern (SPEC §13).
 */
final class OpenPaths {

	private const CONTENT_ROUTES = '/wp/v2';

	/**
	 * Hook the REST check, only while the site is not live (SPEC §6.8).
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( Mode::LIVE === Mode::current() ) {
			return;
		}
		add_filter( 'rest_pre_dispatch', array( self::class, 'rest_pre_dispatch' ), 10, 3 );
	}

	/**
	 * Whether the request stays open: a fixed route, a payment callback or an entry in the owner's list.
	 *
	 * @param string $path The request path from Gate::path_for().
	 * @return bool
	 */
	public static function is_open( string $path ): bool {
		return self::is_fixed( $path ) || self::in_list( $path, (array) Settings::get()['paths'] );
	}

	/**
	 * Routes that always keep working, whatever the owner chose (SPEC §6.4, §6.6).
	 *
	 * @param string $path The request path.
	 * @return bool
	 */
	public static function is_fixed( string $path ): bool {
		if ( isset( $_GET['wc-api'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checked for presence.
			return true;
		}
		$path = self::trim( $path );
		foreach ( array( '/wp-login.php', '/wp-cron.php', '/robots.txt' ) as $fixed ) {
			if ( $path === $fixed ) {
				return true;
			}
		}
		return '/wp-admin' === $path || str_starts_with( $path, '/wp-admin/' );
	}

	/**
	 * Whether the path matches an entry: exactly (trailing slash ignored), or by prefix when it ends in `*`.
	 *
	 * @param string   $path    The request path.
	 * @param string[] $entries The owner's list.
	 * @return bool
	 */
	public static function in_list( string $path, array $entries ): bool {
		$path = self::trim( $path );
		foreach ( $entries as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}
			$prefix = str_ends_with( $entry, '*' );
			if ( $prefix ) {
				$entry = substr( $entry, 0, -1 );
			}
			$entry = self::trim( '/' . ltrim( $entry, '/' ) );
			if ( $prefix ? str_starts_with( $path, $entry ) : $path === $entry ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Give WordPress's own content routes the page's status and no content, to visitors the gate would stop.
	 * Other namespaces (WooCommerce, payments, other plugins) are never touched.
	 *
	 * @param mixed  $result  Short-circuit value from an earlier callback.
	 * @param mixed  $server  The REST server.
	 * @param object $request The request.
	 * @return mixed
	 */
	public static function rest_pre_dispatch( $result, $server, $request ) {
		unset( $server );
		$route = method_exists( $request, 'get_route' ) ? (string) $request->get_route() : '';
		if ( null !== $result || ( self::CONTENT_ROUTES !== $route && ! str_starts_with( $route, self::CONTENT_ROUTES . '/' ) ) ) {
			return $result;
		}
		if ( ! ( new Gate() )->should_show( '/wp-json' . $route ) ) {
			return $result;
		}
		$mode = Settings::get()['mode'];
		if ( Mode::MAINTENANCE !== $mode ) {
			return new WP_REST_Response( array(), 200 );
		}
		return new WP_Error(
			'perfmaint_unavailable',
			__( 'This site is down for maintenance. Please check back soon.', 'performant-maintenance-mode' ),
			array( 'status' => Response::status( $mode ) )
		);
	}

	/**
	 * A path with no trailing slash, so `/shop/` and `/shop` compare equal (the home page becomes an empty string).
	 *
	 * @param string $path A path.
	 * @return string
	 */
	private static function trim( string $path ): string {
		return untrailingslashit( $path );
	}
}
