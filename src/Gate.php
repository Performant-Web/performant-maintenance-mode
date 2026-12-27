<?php
/**
 * Decides whether this request gets the maintenance page, and serves it (SPEC §6.4, §6.5, §9 "When it runs").
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

/**
 * Hooked on template_redirect, first, and only while the site is not live.
 */
class Gate {

	/**
	 * Hook the gate. While live nothing is added at all, so a live site pays nothing (SPEC §6.8).
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( Mode::LIVE === Mode::current() ) {
			return;
		}
		add_action( 'template_redirect', array( new self(), 'handle' ), PHP_INT_MIN );
	}

	/**
	 * Send our page and stop, when this request is one that gets it.
	 *
	 * @return void
	 */
	public function handle(): void {
		$settings = Settings::get();
		$mode     = Mode::effective();
		if ( Mode::LIVE === $mode || ! $this->should_show( self::path_for( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only parsed into a path to compare.
			return;
		}

		$this->send_headers( $mode, $this->retry_after_seconds( $settings ) );
		echo Page::render( $settings, $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A full document, escaped where it is built.
		$this->terminate();
	}

	/**
	 * Whether this request gets the page. Pure apart from the current user.
	 *
	 * @param string $path The request path relative to the home path, from path_for().
	 * @return bool
	 */
	public function should_show( string $path ): bool {
		// Robots.txt must never be a 503 (SPEC §6.5); administrators always see the site.
		$show = ! is_robots() && ! OpenPaths::is_open( $path ) && ! current_user_can( 'manage_options' ) && ! $this->bypassed();

		/**
		 * Filters whether this request gets the maintenance page.
		 *
		 * @param bool   $show Whether the visitor gets the page.
		 * @param string $path The request path, relative to the home path, without the query string.
		 */
		return (bool) apply_filters( 'perfmaint_show_page', $show, $path );
	}

	/**
	 * How long search engines are told to wait: until an open window ends (at least a minute), else the configured hours.
	 *
	 * @param array<string, mixed> $settings From Settings::get().
	 * @return int Seconds.
	 */
	private function retry_after_seconds( array $settings ): int {
		$now = time();
		if ( Schedule::ACTIVE === Schedule::state( $settings, $now ) ) {
			$until_end = Schedule::seconds_to_end( $settings, $now );
			if ( null !== $until_end ) {
				return max( 60, $until_end );
			}
		}
		return (int) $settings['retry_after_hours'] * HOUR_IN_SECONDS;
	}

	/**
	 * Whether a chosen role, the private link or its cookie lets this request see the site (SPEC F4).
	 *
	 * @return bool
	 */
	private function bypassed(): bool {
		if ( Bypass::role_allowed() ) {
			return true;
		}
		if ( Bypass::link_used() ) {
			$this->issue_cookie();
		} elseif ( ! Bypass::cookie_used() ) {
			return false;
		}
		$this->keep_out_of_caches();
		return true;
	}

	/**
	 * Tell caches not to store this response. The test lab records the call instead.
	 *
	 * @return void
	 */
	protected function keep_out_of_caches(): void {
		Bypass::no_cache();
	}

	/**
	 * Set the pass cookie. The test lab replaces this.
	 *
	 * @return void
	 */
	protected function issue_cookie(): void {
		Bypass::set_cookie();
	}

	/**
	 * The request path without its query string, relative to the home path, so a site in a subfolder works.
	 *
	 * @param string $request_uri The REQUEST_URI.
	 * @return string Always starts with a slash.
	 */
	public static function path_for( string $request_uri ): string {
		$path = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );

		if ( '' !== $home && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}

		return '/' . ltrim( $path, '/' );
	}

	/**
	 * Send the status and headers. The test lab replaces this: a test run has already sent output.
	 *
	 * @param string $mode    One of Mode::MODES.
	 * @param int    $seconds Retry-After, in seconds.
	 * @return void
	 */
	protected function send_headers( string $mode, int $seconds ): void {
		Response::send( $mode, $seconds );
	}

	/**
	 * End the request. The test lab replaces this.
	 *
	 * @return void
	 */
	protected function terminate(): void {
		exit;
	}
}
