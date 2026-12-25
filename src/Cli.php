<?php
/**
 * WP-CLI commands: on, off, status and check (SPEC F8).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use WP_CLI;

/**
 * Switch the maintenance page and check what visitors see.
 *
 * The Gate runs on template_redirect and rest_pre_dispatch, which WP-CLI never fires, so these always work.
 * Each body returns its lines and exit code; the wrappers only print them, so tests need no WP-CLI.
 */
final class Cli {

	/**
	 * Add the command, only under WP-CLI.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'performant-maintenance', self::class );
		}
	}

	/**
	 * Switch the maintenance or coming soon page on, then check what visitors see.
	 *
	 * ## OPTIONS
	 *
	 * [--mode=<mode>]
	 * : maintenance (503) or coming-soon (200 with noindex).
	 * ---
	 * default: maintenance
	 * ---
	 *
	 * @param string[]             $args       Unused.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function on( $args = array(), $assoc_args = array() ): void {
		unset( $args );
		self::emit( self::do_on( (string) ( $assoc_args['mode'] ?? Mode::MAINTENANCE ) ) );
	}

	/**
	 * Switch the site back to live, then check what visitors see.
	 *
	 * @param string[]             $args       Unused.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function off( $args = array(), $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		self::emit( self::do_off() );
	}

	/**
	 * Show the mode and the last check. Exits 0 when live and 1 when the page is on.
	 *
	 * @param string[]             $args       Unused.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function status( $args = array(), $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		self::emit( self::do_status() );
	}

	/**
	 * Ask the home page as a signed-out visitor. Exits 0 when it works and 1 otherwise.
	 *
	 * @param string[]             $args       Unused.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function check( $args = array(), $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		self::emit( self::do_check() );
	}

	/**
	 * Body of `on`.
	 *
	 * @param string $mode maintenance or coming-soon.
	 * @return array{lines: array<int, array{0: string, 1: string}>, code: int}
	 */
	public static function do_on( string $mode ): array {
		if ( ! in_array( $mode, array( Mode::MAINTENANCE, Mode::COMING_SOON ), true ) ) {
			return self::out( array( array( 'error', "Unknown mode '$mode'. Use maintenance or coming-soon." ) ), 1 );
		}
		$name    = Mode::MAINTENANCE === $mode ? 'Maintenance' : 'Coming soon';
		$already = Mode::current() === $mode;
		$set     = Mode::set( $mode );
		if ( is_wp_error( $set ) ) {
			return self::out( array( array( 'error', $set->get_error_message() ) ), 1 );
		}

		if ( $already ) {
			$line = "$name is already on.";
		} elseif ( Mode::MAINTENANCE === $mode ) {
			$line = 'Maintenance is on: visitors get the page with status 503.';
		} else {
			$line = 'Coming soon is on: visitors get the page with status 200 and noindex.';
		}
		$lines   = array( array( 'success', $line ) );
		$checked = self::do_check();
		return self::out( array_merge( $lines, $checked['lines'] ), 0 );
	}

	/**
	 * Body of `off`.
	 *
	 * @return array{lines: array<int, array{0: string, 1: string}>, code: int}
	 */
	public static function do_off(): array {
		$already = Mode::LIVE === Mode::current();
		Mode::set( Mode::LIVE );
		$lines   = array( array( 'success', $already ? 'The site is already live.' : 'The site is live.' ) );
		$checked = self::do_check();
		return self::out( array_merge( $lines, $checked['lines'] ), 0 );
	}

	/**
	 * Body of `status`. Makes no request.
	 *
	 * @return array{lines: array<int, array{0: string, 1: string}>, code: int}
	 */
	public static function do_status(): array {
		$mode  = Mode::current();
		$lines = array( array( 'log', "Mode: $mode" ) );
		if ( Mode::LIVE !== $mode ) {
			$lines[] = array( 'log', 'Switched on: ' . gmdate( 'Y-m-d H:i:s', Mode::switched_on_at() ) . ' UTC' );
		}
		if ( Mode::maintenance_overdue() ) {
			$lines[] = array( 'warning', 'Maintenance has been on for more than 48 hours. Google advises a 503 for a day or two at most. If the site will stay closed longer, switch to Coming soon.' );
		}
		$last    = VisitorCheck::last();
		$lines[] = array(
			'log',
			$last ? 'Last check: ' . $last['result'] . ' at ' . gmdate( 'Y-m-d H:i:s', (int) $last['checked_at'] ) . ' UTC' : 'Last check: none',
		);
		return self::out( $lines, Mode::LIVE === $mode ? 0 : 1 );
	}

	/**
	 * Body of `check`: one loopback request.
	 *
	 * @return array{lines: array<int, array{0: string, 1: string}>, code: int}
	 */
	public static function do_check(): array {
		$r     = VisitorCheck::run();
		$lines = array(
			array( 'log', 'Result: ' . $r['result'] ),
			array( 'log', 'Status: ' . $r['status'] ),
			array( 'log', 'Our page: ' . ( $r['found_page'] ? 'found' : 'not found' ) ),
			array( 'log', 'Caches: ' . ( $r['caches'] ? implode( ', ', $r['caches'] ) : 'none' ) ),
		);
		if ( VisitorCheck::COULD_NOT_CHECK === $r['result'] ) {
			$lines[] = array( 'log', 'Cause: ' . $r['cause'] );
		}
		return self::out( $lines, VisitorCheck::WORKING === $r['result'] ? 0 : 1 );
	}

	/**
	 * Shape a body's answer.
	 *
	 * @param array<int, array{0: string, 1: string}> $lines Kind and text.
	 * @param int                                     $code  Exit code.
	 * @return array{lines: array<int, array{0: string, 1: string}>, code: int}
	 */
	private static function out( array $lines, int $code ): array {
		return array(
			'lines' => $lines,
			'code'  => $code,
		);
	}

	/**
	 * Print the lines and end with the code. The check after a switch never changes the switch's exit code.
	 *
	 * @param array{lines: array<int, array{0: string, 1: string}>, code: int} $answer From a body.
	 */
	private static function emit( array $answer ): void {
		foreach ( $answer['lines'] as $line ) {
			list( $kind, $text ) = $line;
			if ( 'success' === $kind ) {
				WP_CLI::success( $text );
			} elseif ( 'warning' === $kind ) {
				WP_CLI::warning( $text );
			} elseif ( 'error' === $kind ) {
				WP_CLI::error( $text, false );
			} else {
				WP_CLI::log( $text );
			}
		}
		WP_CLI::halt( $answer['code'] );
	}
}
