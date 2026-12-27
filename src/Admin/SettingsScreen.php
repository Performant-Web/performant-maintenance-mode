<?php
/**
 * Settings → Maintenance Mode: the switch, the page's fields with a preview, and who gets through (SPEC F1-F4, §9, flow 7).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Admin;

use Performant\MaintenanceMode\Bypass;
use Performant\MaintenanceMode\Diagnostics;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Page;
use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\VisitorCheck;

/**
 * Draws the screen's markup; assets/settings-screen.js saves through the REST routes.
 */
final class SettingsScreen {

	public const SLUG   = 'performant-maintenance-mode';
	public const ACTION = 'perfmaint_preview';

	/**
	 * The support forum, linked under Copy diagnostics (the readme points people here).
	 */
	public const SUPPORT_URL = 'https://wordpress.org/support/plugin/performant-maintenance-mode/';

	/**
	 * Hook suffix of our screen, so assets load nowhere else.
	 *
	 * @var string
	 */
	private static string $suffix = '';

	/**
	 * Hook the menu entry, the assets and the preview. Admin requests only.
	 */
	public static function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'preview' ) );
	}

	/**
	 * Add Settings → Maintenance Mode for people who can manage options.
	 */
	public static function add_menu(): void {
		$suffix = add_options_page(
			__( 'Maintenance Mode', 'performant-maintenance-mode' ),
			__( 'Maintenance Mode', 'performant-maintenance-mode' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);

		self::$suffix = (string) $suffix;
	}

	/**
	 * The screen's hook suffix; empty before the menu is added.
	 *
	 * @return string
	 */
	public static function hook_suffix(): string {
		return self::$suffix;
	}

	/**
	 * Load the script and style on our screen only.
	 *
	 * @param string $hook The admin page's hook suffix.
	 */
	public static function enqueue( string $hook ): void {
		if ( '' === self::$suffix || $hook !== self::$suffix ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'perfmaint-settings', plugins_url( 'assets/settings-screen.css', PERFMAINT_FILE ), array(), PERFMAINT_VERSION );
		wp_enqueue_script(
			'perfmaint-settings',
			plugins_url( 'assets/settings-screen.js', PERFMAINT_FILE ),
			array( 'wp-api-fetch', 'wp-i18n', 'wp-dom-ready', 'wp-color-picker' ),
			PERFMAINT_VERSION,
			true
		);
		wp_set_script_translations( 'perfmaint-settings', 'performant-maintenance-mode' );
	}

	/**
	 * The preview iframe's document: the saved page, shown as the current mode (maintenance while live).
	 */
	public static function preview(): void {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to see this preview.', 'performant-maintenance-mode' ), '', array( 'response' => 403 ) );
		}

		nocache_headers();
		$mode = Mode::LIVE === Mode::current() ? Mode::MAINTENANCE : Mode::current();
		echo Page::render( Settings::get(), $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A full HTML document built and escaped by Page.
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Settings::get();

		echo '<div class="wrap perfmaint"><h1>' . esc_html__( 'Maintenance Mode', 'performant-maintenance-mode' ) . '</h1>';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'This screen needs JavaScript.', 'performant-maintenance-mode' ) . '</p></div></noscript>';
		self::notices();
		self::switch_section();
		self::schedule_section( $settings );
		CheckSection::render();
		echo '<div class="perfmaint-columns"><div>';
		self::page_section( $settings );
		echo '</div>';
		self::preview_frame();
		echo '</div>';
		self::access_section( $settings );
		self::diagnostics_section();
		echo '</div>';
	}

	/**
	 * The 48-hour warning and the WooCommerce notice.
	 */
	private static function notices(): void {
		if ( Mode::maintenance_overdue() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Maintenance has been on for more than 48 hours. Google advises a 503 for a day or two at most. If the site will stay closed longer, switch to Coming soon.', 'performant-maintenance-mode' ) . ' ' . CheckSection::learn_link( VisitorCheck::GUIDE . '#48-hours' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- learn_link() escapes.
		}
		if ( class_exists( 'WooCommerce' ) && 'yes' === get_option( 'woocommerce_coming_soon' ) ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( "WooCommerce's Coming soon mode is also on. While this plugin shows its page, visitors see ours.", 'performant-maintenance-mode' ) . '</p></div>';
		}
	}

	/**
	 * The three modes, with what each means.
	 */
	private static function switch_section(): void {
		$lines = array(
			Mode::LIVE        => array( __( 'Live', 'performant-maintenance-mode' ), __( 'Everyone sees your site.', 'performant-maintenance-mode' ) ),
			Mode::MAINTENANCE => array( __( 'Maintenance', 'performant-maintenance-mode' ), __( 'Visitors get this page with status 503, which tells search engines to come back later. Use it for a day or two at most.', 'performant-maintenance-mode' ) ),
			Mode::COMING_SOON => array( __( 'Coming soon', 'performant-maintenance-mode' ), __( 'Visitors get this page with status 200, and search engines are asked not to index it.', 'performant-maintenance-mode' ) ),
		);

		echo '<form id="perfmaint-mode-form"><fieldset><legend class="screen-reader-text">' . esc_html__( 'Mode', 'performant-maintenance-mode' ) . '</legend>';
		foreach ( $lines as $mode => $line ) {
			echo '<p><label><input type="radio" name="perfmaint_mode" value="' . esc_attr( $mode ) . '"' . checked( Mode::current(), $mode, false ) . '> <strong>' . esc_html( $line[0] ) . '</strong></label><br><span class="description">' . esc_html( $line[1] ) . '</span></p>';
		}
		echo '</fieldset>';
		self::save_button( __( 'Save mode', 'performant-maintenance-mode' ), 'mode' );
		echo '</form>';
	}

	/**
	 * The page-on window: two fields, what state it is in, and the cron warning (SPEC F11, flow 9).
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	private static function schedule_section( array $s ): void {
		$state = Schedule::state( $s, time() );
		echo '<form id="perfmaint-schedule-form"><h2>' . esc_html__( 'Schedule', 'performant-maintenance-mode' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		foreach ( array(
			'window_start' => __( 'Page on from', 'performant-maintenance-mode' ),
			'window_end'   => __( 'Page on until', 'performant-maintenance-mode' ),
		) as $key => $label ) {
			echo '<tr><th><label for="perfmaint-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="datetime-local" id="perfmaint-' . esc_attr( $key ) . '" data-field="' . esc_attr( $key ) . '" value="' . esc_attr( Schedule::format( (int) $s[ $key ] ) ) . '"></td></tr>';
		}
		echo '</table><p class="description">';
		/* translators: %s: the site's time zone, like Europe/London. */
		echo esc_html( sprintf( __( "In the site's time zone (%s). Leave both empty to switch by hand.", 'performant-maintenance-mode' ), wp_timezone_string() ) ) . '</p>';
		$line = self::schedule_line( $s, $state );
		if ( '' !== $line ) {
			echo '<p id="perfmaint-schedule-state" role="status"><strong>' . esc_html( $line ) . '</strong></p>';
		}
		self::save_button( __( 'Save schedule', 'performant-maintenance-mode' ), 'schedule' );
		echo '</form>';

		$cron_off = (bool) apply_filters( 'perfmaint_cron_disabled', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
		if ( $cron_off && Schedule::NONE !== $state ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'WP-Cron is disabled on this site, so page caches will not be cleared when the schedule starts or ends. The schedule itself still works.', 'performant-maintenance-mode' ) . ' ' . CheckSection::learn_link( VisitorCheck::GUIDE . '#schedule-cron' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- learn_link() escapes.
		}
	}

	/**
	 * The sentence for the window's state; empty with no window.
	 *
	 * @param array<string, mixed> $s     Settings.
	 * @param string               $state A Schedule state.
	 * @return string
	 */
	private static function schedule_line( array $s, string $state ): string {
		$when = static function ( int $at ): string {
			return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at );
		};

		$end   = (int) $s['window_end'];
		$lines = array(
			/* translators: %s: a date and time. */
			Schedule::WAITING => sprintf( __( 'Waiting: starts %s', 'performant-maintenance-mode' ), $when( (int) $s['window_start'] ) ),
			Schedule::ACTIVE  => $end > 0
				/* translators: %s: a date and time. */
				? sprintf( __( 'Showing until %s', 'performant-maintenance-mode' ), $when( $end ) )
				: __( 'Showing, no end set', 'performant-maintenance-mode' ),
			/* translators: %s: a date and time. */
			Schedule::ENDED   => sprintf( __( 'Ended %s', 'performant-maintenance-mode' ), $when( $end ) ),
		);
		if ( ! isset( $lines[ $state ] ) ) {
			return '';
		}
		$line = $lines[ $state ];
		if ( Mode::LIVE === Mode::current() ) {
			$line .= '. ' . __( 'The schedule applies only in Maintenance or Coming soon.', 'performant-maintenance-mode' );
		}
		return $line;
	}

	/**
	 * The page's fields.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	private static function page_section( array $s ): void {
		echo '<form id="perfmaint-page-form"><h2>' . esc_html__( 'The page', 'performant-maintenance-mode' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th><label for="perfmaint-heading">' . esc_html__( 'Heading', 'performant-maintenance-mode' ) . '</label></th><td><input type="text" class="regular-text" id="perfmaint-heading" data-field="heading" maxlength="' . esc_attr( (string) Settings::MAX_HEADING ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '" value="' . esc_attr( (string) $s['heading'] ) . '"></td></tr>';
		echo '<tr><th><label for="perfmaint-text">' . esc_html__( 'Text', 'performant-maintenance-mode' ) . '</label></th><td><textarea class="large-text" rows="5" id="perfmaint-text" data-field="text" maxlength="' . esc_attr( (string) Settings::MAX_TEXT ) . '">' . esc_textarea( (string) $s['text'] ) . '</textarea><p class="description">' . esc_html__( 'Bold, links and line breaks are allowed.', 'performant-maintenance-mode' ) . '</p></td></tr>';
		self::image_row( 'logo_id', __( 'Logo', 'performant-maintenance-mode' ), (int) $s['logo_id'] );
		self::image_row( 'background_id', __( 'Background image', 'performant-maintenance-mode' ), (int) $s['background_id'] );
		self::colour_row( 'background_color', __( 'Background colour', 'performant-maintenance-mode' ), (string) $s['background_color'] );
		self::colour_row( 'accent_color', __( 'Accent colour', 'performant-maintenance-mode' ), (string) $s['accent_color'] );
		echo '<tr><th>' . esc_html__( 'Sign in', 'performant-maintenance-mode' ) . '</th><td><label><input type="checkbox" id="perfmaint-sign_in_link" data-field="sign_in_link"' . checked( (bool) $s['sign_in_link'], true, false ) . '> ' . esc_html__( 'Show a Sign in link', 'performant-maintenance-mode' ) . '</label><br><label><input type="checkbox" id="perfmaint-login_form" data-field="login_form"' . checked( (bool) $s['login_form'], true, false ) . '> ' . esc_html__( 'Show a sign-in form on the page', 'performant-maintenance-mode' ) . '</label></td></tr>';
		echo '</table>';
		self::save_button( __( 'Save page', 'performant-maintenance-mode' ), 'page' );
		echo '</form>';
	}

	/**
	 * A media-library picker row storing an attachment ID.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Row label.
	 * @param int    $id    Attachment ID, 0 for none.
	 */
	private static function image_row( string $key, string $label, int $id ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td class="perfmaint-image" data-field="' . esc_attr( $key ) . '" data-id="' . esc_attr( (string) $id ) . '">';
		echo '<span class="perfmaint-thumb">' . ( $id ? wp_get_attachment_image( $id, 'thumbnail' ) : '' ) . '</span> ';
		echo '<button type="button" class="button perfmaint-choose">' . esc_html__( 'Choose', 'performant-maintenance-mode' ) . '</button> ';
		echo '<button type="button" class="button perfmaint-remove"' . ( $id ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'performant-maintenance-mode' ) . '</button></td></tr>';
	}

	/**
	 * A colour-picker row; empty follows the visitor's light or dark setting.
	 *
	 * @param string $key    Setting key.
	 * @param string $label  Row label.
	 * @param string $colour Stored hex colour or ''.
	 */
	private static function colour_row( string $key, string $label, string $colour ): void {
		echo '<tr><th><label for="perfmaint-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="perfmaint-colour" id="perfmaint-' . esc_attr( $key ) . '" data-field="' . esc_attr( $key ) . '" value="' . esc_attr( $colour ) . '"><p class="description">' . esc_html__( "Empty follows the visitor's light or dark setting.", 'performant-maintenance-mode' ) . '</p></td></tr>';
	}

	/**
	 * The preview iframe, pointing at the admin-post handler.
	 */
	private static function preview_frame(): void {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		echo '<div class="perfmaint-preview"><iframe title="' . esc_attr__( 'Preview of the page visitors see', 'performant-maintenance-mode' ) . '" src="' . esc_url( $url ) . '"></iframe></div>';
	}

	/**
	 * Who gets through, the private link, open paths and keep-data.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	private static function access_section( array $s ): void {
		echo '<form id="perfmaint-access-form"><h2>' . esc_html__( 'Who gets through', 'performant-maintenance-mode' ) . '</h2><fieldset><legend class="screen-reader-text">' . esc_html__( 'Roles', 'performant-maintenance-mode' ) . '</legend>';
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$admin = 'administrator' === $slug;
			echo '<p><label><input type="checkbox" class="perfmaint-role" value="' . esc_attr( $slug ) . '"' . checked( $admin || in_array( $slug, (array) $s['roles'], true ), true, false ) . disabled( $admin, true, false ) . '> ' . esc_html( translate_user_role( $name ) ) . '</label>';
			if ( $admin ) {
				echo ' <span class="description">' . esc_html__( 'Administrators always get through.', 'performant-maintenance-mode' ) . '</span>';
			}
			echo '</p>';
		}
		echo '</fieldset>';
		echo '<p><label for="perfmaint-link"><strong>' . esc_html__( 'Private link', 'performant-maintenance-mode' ) . '</strong></label><br><input type="text" readonly class="large-text" id="perfmaint-link" value="' . esc_attr( Bypass::link() ) . '"> ';
		echo '<button type="button" class="button" id="perfmaint-copy">' . esc_html__( 'Copy link', 'performant-maintenance-mode' ) . '</button> <button type="button" class="button" id="perfmaint-replace">' . esc_html__( 'Replace link', 'performant-maintenance-mode' ) . '</button></p>';
		echo '<p><label for="perfmaint-paths"><strong>' . esc_html__( 'Open paths', 'performant-maintenance-mode' ) . '</strong></label><br><textarea class="large-text code" rows="4" id="perfmaint-paths" data-field="paths">' . esc_textarea( implode( "\n", (array) $s['paths'] ) ) . '</textarea><span class="description">' . esc_html__( 'One path per line, like /shop. End with * to include everything below it.', 'performant-maintenance-mode' ) . '</span></p>';
		echo '<p><label><input type="checkbox" id="perfmaint-keep_data" data-field="keep_data"' . checked( (bool) $s['keep_data'], true, false ) . '> ' . esc_html__( 'Keep settings when the plugin is deleted', 'performant-maintenance-mode' ) . '</label></p>';
		self::save_button( __( 'Save', 'performant-maintenance-mode' ), 'access' );
		echo '</form>';
	}

	/**
	 * The Copy diagnostics block: read-only text to paste into a support request.
	 */
	private static function diagnostics_section(): void {
		echo '<div id="perfmaint-diagnostics-section"><h2>' . esc_html__( 'Diagnostics', 'performant-maintenance-mode' ) . '</h2>';
		echo '<p>' . esc_html__( 'Paste this into a support request. Nothing is sent from your site.', 'performant-maintenance-mode' ) . '</p>';
		echo '<p><label class="screen-reader-text" for="perfmaint-diagnostics">' . esc_html__( 'Diagnostics', 'performant-maintenance-mode' ) . '</label><textarea id="perfmaint-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( Diagnostics::text() ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfmaint-copy-diagnostics">' . esc_html__( 'Copy diagnostics', 'performant-maintenance-mode' ) . '</button> <span id="perfmaint-diagnostics-status" role="status" aria-live="polite"></span></p>';
		echo '<p><a href="' . esc_url( self::SUPPORT_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ask on the support forum', 'performant-maintenance-mode' ) . '</a></p></div>';
	}

	/**
	 * A save button with its spinner and status line.
	 *
	 * @param string $label Button text.
	 * @param string $group Which form it saves.
	 */
	private static function save_button( string $label, string $group ): void {
		echo '<p class="submit"><button type="submit" class="button button-primary" data-group="' . esc_attr( $group ) . '">' . esc_html( $label ) . '</button><span class="spinner"></span><span class="perfmaint-status" role="status" aria-live="polite"></span></p>';
	}
}
