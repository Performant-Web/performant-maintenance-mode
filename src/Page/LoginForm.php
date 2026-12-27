<?php
/**
 * The sign-in form on the page: posts to the site's own wp-login.php, no script, stores nothing (SPEC F10, flow 8).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Page;

/**
 * WordPress's own login handles the post, so a wrong password is answered by its login screen; we read and count nothing.
 */
final class LoginForm {

	/**
	 * Rules for the form, added to the page's one stylesheet only when the form shows.
	 */
	public const CSS = '.login{margin:2rem auto 0;max-width:20rem;text-align:start;font-size:1rem}'
		. '.login p{margin:0 0 .75rem}'
		. '.login label{display:block}'
		. '.login input[type=text],.login input[type=password]{width:100%;padding:.5rem;font:inherit;color:inherit;background:var(--bg);border:1px solid currentColor;border-radius:4px}'
		. '.login .remember label{display:inline}'
		. '.login button{width:100%;padding:.6rem;font:inherit;color:var(--bg);background:var(--accent);border:0;border-radius:4px;cursor:pointer}';

	/**
	 * The form. No nonce: WordPress's own login form has none.
	 *
	 * @return string
	 */
	public static function html(): string {
		return '<form class="login" method="post" action="' . esc_url( wp_login_url() ) . '">' . "\n"
			. '<p><label for="perfmaint-log">' . esc_html__( 'Username or email address', 'performant-maintenance-mode' ) . '</label>'
			. '<input type="text" name="log" id="perfmaint-log" autocomplete="username" required></p>' . "\n"
			. '<p><label for="perfmaint-pwd">' . esc_html__( 'Password', 'performant-maintenance-mode' ) . '</label>'
			. '<input type="password" name="pwd" id="perfmaint-pwd" autocomplete="current-password" required></p>' . "\n"
			. '<p class="remember"><input type="checkbox" name="rememberme" id="perfmaint-remember" value="forever"> '
			. '<label for="perfmaint-remember">' . esc_html__( 'Remember me', 'performant-maintenance-mode' ) . '</label></p>' . "\n"
			. '<input type="hidden" name="redirect_to" value="' . esc_url( home_url( '/' ) ) . '">' . "\n"
			. '<button type="submit">' . esc_html__( 'Sign in', 'performant-maintenance-mode' ) . '</button>' . "\n"
			. '</form>' . "\n";
	}
}
