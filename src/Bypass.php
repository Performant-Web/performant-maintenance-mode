<?php
/**
 * Who gets the real site while it is off: chosen roles, and holders of the private link (SPEC F4, §13).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

/**
 * The private link token, its 7-day cookie and the role check.
 */
final class Bypass {

	public const PARAM  = 'perfmaint_pass';
	public const COOKIE = 'perfmaint_pass';

	/**
	 * The token, made and stored on first use.
	 *
	 * @return string 32 letters and digits.
	 */
	public static function token(): string {
		$token = (string) Settings::get()['token'];
		if ( '' === $token ) {
			$token = self::replace_token_value();
		}
		return $token;
	}

	/**
	 * Make a new token; every old link and cookie stops working (flow 4).
	 *
	 * @return string The new private link.
	 */
	public static function replace_token(): string {
		self::replace_token_value();
		return self::link();
	}

	/**
	 * The private link for the current token.
	 *
	 * @return string
	 */
	public static function link(): string {
		return home_url( '/?' . self::PARAM . '=' . self::token() );
	}

	/**
	 * Whether the signed-in user has a role the owner let through.
	 *
	 * @return bool
	 */
	public static function role_allowed(): bool {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return false;
		}
		return array() !== array_intersect( (array) $user->roles, (array) Settings::get()['roles'] );
	}

	/**
	 * Whether a submitted value is the current token. An empty stored token never matches.
	 *
	 * @param mixed $candidate A value from the URL or a cookie.
	 * @return bool
	 */
	public static function matches( $candidate ): bool {
		$token = (string) Settings::get()['token'];
		return '' !== $token && is_string( $candidate ) && hash_equals( $token, $candidate );
	}

	/**
	 * Whether this request carries the token in the link.
	 *
	 * @return bool
	 */
	public static function link_used(): bool {
		return isset( $_GET[ self::PARAM ] ) && self::matches( wp_unslash( $_GET[ self::PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared with hash_equals, never output.
	}

	/**
	 * Whether this request carries the cookie with the current token.
	 *
	 * @return bool
	 */
	public static function cookie_used(): bool {
		return isset( $_COOKIE[ self::COOKIE ] ) && self::matches( wp_unslash( $_COOKIE[ self::COOKIE ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared with hash_equals, never output.
	}

	/**
	 * The cookie's arguments (7 days, HttpOnly, SameSite=Lax, secure on https).
	 *
	 * @return array<string, mixed>
	 */
	public static function cookie_options(): array {
		return array(
			'expires'  => time() + 7 * DAY_IN_SECONDS,
			'path'     => defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/**
	 * Set the cookie, unless output has started.
	 *
	 * @return void
	 */
	public static function set_cookie(): void {
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, self::token(), self::cookie_options() );
		}
	}

	/**
	 * Keep a cache from storing a page the visitor got through the link or cookie (SPEC §6.7).
	 *
	 * @return void
	 */
	public static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own name, read by caches.
		}
		nocache_headers();
	}

	/**
	 * Store a fresh token.
	 *
	 * @return string
	 */
	private static function replace_token_value(): string {
		$token = wp_generate_password( 32, false );
		Settings::update( array( 'token' => $token ) );
		return $token;
	}
}
