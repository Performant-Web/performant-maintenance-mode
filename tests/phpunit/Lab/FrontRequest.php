<?php
/**
 * The lab: simulates a front-end request through the Gate and reports what the visitor would get (SPEC §12).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests\Lab;

use Performant\MaintenanceMode\Gate;
use Performant\MaintenanceMode\Response;
use Performant\MaintenanceMode\Settings;
use RuntimeException;
use WP_UnitTestCase;

/**
 * A Gate whose terminate() throws, so the test can read the response.
 */
class FrontRequest extends Gate {

	/**
	 * The running test case, for go_to() and its user factory.
	 *
	 * @var WP_UnitTestCase|null
	 */
	private static ?WP_UnitTestCase $case = null;

	/**
	 * Whether the gate asked for the pass cookie during the last request.
	 *
	 * @var bool
	 */
	public static bool $cookie_issued = false;

	/**
	 * Whether the gate asked for the no-cache step during the last request.
	 *
	 * @var bool
	 */
	public static bool $no_cache = false;

	/**
	 * The Retry-After seconds the gate asked for during the last request, or null if it sent none.
	 *
	 * @var int|null
	 */
	public static ?int $retry_seconds = null;

	/**
	 * Give the lab the test case; call from setUp().
	 *
	 * @param WP_UnitTestCase $test_case The test.
	 * @return void
	 */
	public static function use( WP_UnitTestCase $test_case ): void {
		self::$case = $test_case;
	}

	/**
	 * Request a path as a visitor (or a user with the role) and report the outcome.
	 *
	 * @param string               $path    Path with optional query string.
	 * @param string|null          $role    A role to sign in as, or null for a signed-out visitor.
	 * @param array<string,string> $cookies Cookies to send.
	 * @return array{status:int, headers:array<string,string>, body:string} A request the gate lets through has status 200, no headers and an empty body.
	 */
	public static function get( string $path, ?string $role = null, array $cookies = array() ): array {
		self::$cookie_issued = false;
		self::$no_cache      = false;
		self::$retry_seconds = null;
		$old_cookies         = $_COOKIE;
		$_COOKIE             = array_merge( $_COOKIE, $cookies ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_set_current_user( null === $role ? 0 : self::create_user( $role ) );
		self::$case->go_to( home_url( $path ) );

		$result = array(
			'status'  => 200,
			'headers' => array(),
			'body'    => '',
		);
		$level  = ob_get_level();
		ob_start();
		try {
			( new self() )->handle();
			$result['body'] = (string) ob_get_clean();
		} catch ( RuntimeException $e ) {
			while ( ob_get_level() > $level + 1 ) {
				ob_end_clean();
			}
			$result['body']    = (string) ob_get_clean();
			$settings          = Settings::get();
			$result['status']  = Response::status( $settings['mode'] );
			$result['headers'] = Response::headers( $settings['mode'], self::$retry_seconds ?? (int) $settings['retry_after_hours'] * HOUR_IN_SECONDS );
		} finally {
			$_COOKIE = $old_cookies;
		}

		return $result;
	}

	/**
	 * A user with the role.
	 *
	 * @param string $role The role.
	 * @return int The user ID.
	 */
	private static function create_user( string $role ): int {
		$id = wp_insert_user(
			array(
				'user_login' => 'lab_' . wp_generate_password( 8, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => $role,
			)
		);
		return is_int( $id ) ? $id : 0;
	}

	/**
	 * Send nothing; the lab reads Response::headers() instead, and records the Retry-After seconds.
	 *
	 * @param string $mode    Unused.
	 * @param int    $seconds Retry-After, in seconds.
	 * @return void
	 */
	protected function send_headers( string $mode, int $seconds ): void {
		self::$retry_seconds = $seconds;
	}

	/**
	 * Record the request instead of setting a cookie.
	 *
	 * @return void
	 */
	protected function issue_cookie(): void {
		self::$cookie_issued = true;
	}

	/**
	 * Record the no-cache step instead of sending headers and defining DONOTCACHEPAGE.
	 *
	 * @return void
	 */
	protected function keep_out_of_caches(): void {
		self::$no_cache = true;
	}

	/**
	 * Throw instead of exiting.
	 *
	 * @return void
	 * @throws RuntimeException Always.
	 */
	protected function terminate(): void {
		throw new RuntimeException( 'terminated' );
	}
}
