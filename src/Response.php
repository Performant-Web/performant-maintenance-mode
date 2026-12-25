<?php
/**
 * The status and headers our page is sent with: 503 with Retry-After for maintenance, 200 with noindex for coming soon (SPEC F2, §6.5).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

/**
 * Pure header and status decisions, plus send(), which applies them to the current request.
 */
final class Response {

	private const CACHE_CONTROL = 'no-store, no-cache, must-revalidate, max-age=0';

	/**
	 * The HTTP status for the mode: 503 tells search engines to come back later; coming soon is a normal page.
	 *
	 * @param string $mode One of Mode::MODES.
	 * @return int
	 */
	public static function status( string $mode ): int {
		return Mode::MAINTENANCE === $mode ? 503 : 200;
	}

	/**
	 * The headers for the mode, as name => value. Pure, so it can be tested.
	 *
	 * @param string $mode              One of Mode::MODES.
	 * @param int    $retry_after_hours How long search engines and visitors should wait, in hours (maintenance only).
	 * @return array<string, string>
	 */
	public static function headers( string $mode, int $retry_after_hours ): array {
		$headers = array(
			'Cache-Control' => self::CACHE_CONTROL,
			'Content-Type'  => 'text/html; charset=' . get_bloginfo( 'charset' ),
		);

		if ( Mode::MAINTENANCE === $mode ) {
			$headers['Retry-After'] = (string) ( max( 0, $retry_after_hours ) * HOUR_IN_SECONDS );
		} else {
			$headers['X-Robots-Tag'] = 'noindex';
		}

		return $headers;
	}

	/**
	 * Send the status and headers for the mode, and tell WordPress and caches not to keep the page.
	 *
	 * @param string $mode              One of Mode::MODES.
	 * @param int    $retry_after_hours How long to wait, in hours (maintenance only).
	 * @return void
	 */
	public static function send( string $mode, int $retry_after_hours ): void {
		// Some caches and WordPress's own page cache skip a request when this is set (SPEC §7: a cache never keeps the page).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own name, read by caches.
		}

		status_header( self::status( $mode ) );
		nocache_headers();
		foreach ( self::headers( $mode, $retry_after_hours ) as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}
}
