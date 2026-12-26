<?php
/**
 * Asks the site's own home page as a signed-out visitor and says what came back (SPEC F5, flow 6).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use WP_Error;

/**
 * The only request is to home_url( '/' ); nothing else is contacted (SPEC §13).
 */
final class VisitorCheck {

	public const OPTION = 'perfmaint_last_check';

	public const WORKING         = 'working';
	public const SITE_SHOWING    = 'site_showing';
	public const PAGE_SHOWING    = 'page_showing';
	public const COULD_NOT_CHECK = 'could_not_check';

	/**
	 * The guide each problem's "Learn more" link goes to (design-guidance 14). One address, one anchor per problem.
	 */
	public const GUIDE = 'https://performantweb.com/guides/maintenance-mode/';

	/**
	 * Make the request, classify the answer, store and return it.
	 *
	 * @return array<string, mixed>
	 */
	public static function run(): array {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 10,
				'redirection' => 5,
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's loopback setting.
				'cookies'     => array(),
			)
		);

		$result = self::classify( Mode::current(), $response, CachePurge::active() );
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * The last stored result.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function last(): ?array {
		$last = get_option( self::OPTION, null );
		return is_array( $last ) ? $last : null;
	}

	/**
	 * Turn an answer into one of the four results.
	 *
	 * @param string                        $mode     The mode now.
	 * @param array<string, mixed>|WP_Error $response From wp_remote_get().
	 * @param string[]                      $caches   Names of the active known caches.
	 * @return array<string, mixed>
	 */
	public static function classify( string $mode, $response, array $caches ): array {
		$out = array(
			'result'     => self::COULD_NOT_CHECK,
			'mode'       => $mode,
			'status'     => 0,
			'found_page' => false,
			'caches'     => array(),
			'cause'      => '',
			'checked_at' => time(),
		);

		if ( $response instanceof WP_Error ) {
			$out['cause'] = trim( $response->get_error_code() . ': ' . $response->get_error_message() );
			return $out;
		}

		$out['status']     = (int) wp_remote_retrieve_response_code( $response );
		$out['found_page'] = false !== strpos( (string) wp_remote_retrieve_body( $response ), 'name="' . Page::MARKER . '"' );

		if ( Mode::LIVE === $mode ) {
			$out['result'] = $out['found_page'] ? self::PAGE_SHOWING : self::WORKING;
		} elseif ( $out['found_page'] && Response::status( $mode ) === $out['status'] ) {
			$out['result'] = self::WORKING;
		} else {
			$out['result'] = self::SITE_SHOWING;
		}

		if ( self::WORKING !== $out['result'] ) {
			$out['caches'] = array_values( $caches );
		}
		return $out;
	}

	/**
	 * The words for a result, shared by the screen's PHP and script (SPEC F5). Plain text; the caller escapes it.
	 *
	 * @param array<string, mixed> $result A stored or fresh result.
	 * @return array{title: string, help: string, learn: string}
	 */
	public static function message( array $result ): array {
		$kind   = (string) ( $result['result'] ?? self::COULD_NOT_CHECK );
		$status = (int) ( $result['status'] ?? 0 );
		$caches = array_values( array_filter( (array) ( $result['caches'] ?? array() ), 'is_string' ) );

		if ( self::WORKING === $kind ) {
			$live = Mode::LIVE === ( $result['mode'] ?? '' );
			return array(
				/* translators: %d: HTTP status code. */
				'title' => sprintf( $live ? __( 'Visitors see your site (status %d).', 'performant-maintenance-mode' ) : __( 'Visitors get this page (status %d).', 'performant-maintenance-mode' ), $status ),
				'help'  => '',
				'learn' => '',
			);
		}
		if ( self::SITE_SHOWING === $kind ) {
			return array(
				'title' => __( 'Visitors still see your site, not this page. A page cache is keeping the old copy.', 'performant-maintenance-mode' ),
				'help'  => self::cache_help( $caches ),
				'learn' => self::GUIDE . '#site-showing',
			);
		}
		if ( self::PAGE_SHOWING === $kind ) {
			return array(
				'title' => __( 'Your site is live, but visitors still get this page. A page cache is keeping it.', 'performant-maintenance-mode' ),
				'help'  => self::cache_help( $caches ),
				'learn' => self::GUIDE . '#page-showing',
			);
		}
		return array(
			/* translators: %s: why the check failed. */
			'title' => sprintf( __( "Couldn't check what visitors see: %s.", 'performant-maintenance-mode' ), (string) ( $result['cause'] ?? '' ) ),
			'help'  => __( 'Your change is saved. To check by hand, open your site in a private browser window.', 'performant-maintenance-mode' ),
			'learn' => self::GUIDE . '#could-not-check',
		);
	}

	/**
	 * How to clear the cache, naming the active ones when known.
	 *
	 * @param string[] $caches Cache names.
	 * @return string
	 */
	private static function cache_help( array $caches ): string {
		if ( $caches ) {
			/* translators: %s: cache plugin names, comma separated. */
			return sprintf( __( 'Clear the cache in %s, then check again.', 'performant-maintenance-mode' ), implode( ', ', $caches ) );
		}
		return __( "Your host's cache may be keeping it. Clear it in your hosting control panel, or wait a few minutes, then check again.", 'performant-maintenance-mode' );
	}
}
