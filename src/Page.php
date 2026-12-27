<?php
/**
 * The HTML a visitor gets: one small document, no script, nothing from another site (SPEC F3, §6.3, §10).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use Performant\MaintenanceMode\Page\LoginForm;

/**
 * Builds the page from the settings. Sending it, with its status and headers, is Response's job.
 */
final class Page {

	/**
	 * Meta name VisitorCheck looks for, so it can tell our page from the site (SPEC F5).
	 */
	public const MARKER = 'perfmaint-page';

	private const LIGHT = array(
		'bg'     => '#ffffff',
		'fg'     => '#1e1e1e',
		'accent' => '#2271b1',
	);

	private const DARK = array(
		'bg'     => '#1e1e1e',
		'fg'     => '#f0f0f0',
		'accent' => '#72aee6',
	);

	/**
	 * The full HTML document for the mode, filtered through perfmaint_page_html.
	 *
	 * @param array<string, mixed> $settings The settings, as Settings::get() returns them.
	 * @param string               $mode     One of Mode::MODES.
	 * @return string
	 */
	public static function render( array $settings, string $mode ): string {
		$settings = array_merge( Settings::DEFAULTS, $settings );
		$heading  = '' !== $settings['heading'] ? (string) $settings['heading'] : get_bloginfo( 'name' );

		$html = '<!DOCTYPE html>' . "\n"
			. '<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '" dir="' . ( is_rtl() ? 'rtl' : 'ltr' ) . '">' . "\n"
			. '<head>' . "\n"
			. '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">' . "\n"
			. '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
			. '<meta name="robots" content="noindex">' . "\n"
			. '<meta name="' . self::MARKER . '" content="' . esc_attr( $mode ) . '">' . "\n"
			. '<title>' . esc_html( $heading ) . '</title>' . "\n"
			. '<style>' . self::css( $settings ) . '</style>' . "\n"
			. '</head>' . "\n"
			. '<body>' . "\n"
			. '<main class="panel">' . "\n"
			. self::logo( (int) $settings['logo_id'] )
			. '<h1>' . esc_html( $heading ) . '</h1>' . "\n"
			. '<div class="text">' . self::text( (string) $settings['text'], $mode ) . '</div>' . "\n"
			. self::expected_back( $settings )
			. self::sign_in( $settings )
			. '</main>' . "\n"
			. '</body>' . "\n"
			. '</html>' . "\n";

		/**
		 * Filters the page a visitor gets while the site is in maintenance or coming-soon mode.
		 *
		 * @param string $html The full HTML document.
		 */
		return (string) apply_filters( 'perfmaint_page_html', $html );
	}

	/**
	 * The default text for the mode, in the site's language.
	 *
	 * @param string $mode One of Mode::MODES.
	 * @return string
	 */
	public static function default_text( string $mode ): string {
		if ( Mode::COMING_SOON === $mode ) {
			return __( 'Something new is coming here soon.', 'performant-maintenance-mode' );
		}
		return __( "We're doing some maintenance. Please check back soon.", 'performant-maintenance-mode' );
	}

	/**
	 * The text with only the allowed tags, line breaks kept; the default when empty.
	 *
	 * @param string $text The stored text.
	 * @param string $mode One of Mode::MODES.
	 * @return string
	 */
	private static function text( string $text, string $mode ): string {
		if ( '' === trim( $text ) ) {
			return esc_html( self::default_text( $mode ) );
		}
		return nl2br( wp_kses( $text, Settings::TEXT_TAGS ) );
	}

	/**
	 * "Expected back: <time>" in the site's own date and time formats and time zone, while an end is set and the window is open (SPEC F11).
	 *
	 * @param array<string, mixed> $settings The settings, with the window fields.
	 * @return string
	 */
	private static function expected_back( array $settings ): string {
		$end = (int) $settings['window_end'];
		if ( $end <= 0 || Schedule::ACTIVE !== Schedule::state( $settings, time() ) ) {
			return '';
		}
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$when   = wp_date( (string) $format, $end, wp_timezone() );

		return '<p class="expected-back">' . esc_html( sprintf( /* translators: %s: the date and time the site is expected back. */ __( 'Expected back: %s', 'performant-maintenance-mode' ), $when ) ) . '</p>' . "\n";
	}

	/**
	 * The logo, or nothing when there is none or its attachment was deleted (flow 7).
	 *
	 * @param int $logo_id Attachment ID.
	 * @return string
	 */
	private static function logo( int $logo_id ): string {
		$url = $logo_id > 0 ? wp_get_attachment_image_url( $logo_id, 'medium' ) : false;
		if ( ! $url ) {
			return '';
		}
		return '<img class="logo" src="' . esc_url( $url ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
	}

	/**
	 * The sign-in form when it is on (SPEC F10), else the "Sign in" link to this site's login page when that is on.
	 *
	 * @param array<string, mixed> $settings The settings.
	 * @return string
	 */
	private static function sign_in( array $settings ): string {
		if ( $settings['login_form'] ) {
			return LoginForm::html();
		}
		if ( ! $settings['sign_in_link'] ) {
			return '';
		}
		return '<p class="sign-in"><a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Sign in', 'performant-maintenance-mode' ) . '</a></p>' . "\n";
	}

	/**
	 * The one inline stylesheet: colours, the system font stack and the optional background image.
	 *
	 * @param array<string, mixed> $settings The settings.
	 * @return string
	 */
	private static function css( array $settings ): string {
		$background = (string) $settings['background_color'];
		$accent     = (string) $settings['accent_color'];

		if ( '' !== $background ) {
			$css = ':root{' . self::vars( $background, self::readable_text( $background ), '' !== $accent ? $accent : self::LIGHT['accent'] ) . '}';
		} else {
			$dark = self::DARK;
			$css  = ':root{color-scheme:light dark;' . self::vars( self::LIGHT['bg'], self::LIGHT['fg'], '' !== $accent ? $accent : self::LIGHT['accent'] ) . '}'
				. '@media (prefers-color-scheme:dark){:root{--bg:' . $dark['bg'] . ';--fg:' . $dark['fg'] . ( '' === $accent ? ';--accent:' . $dark['accent'] : '' ) . '}}';
		}

		$css .= '*{box-sizing:border-box}'
			. 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem 1rem;background-color:var(--bg);color:var(--fg);'
			. 'font:1.125rem/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif}'
			. '.panel{max-width:36rem;width:100%;text-align:center;padding:2rem;border-radius:8px}'
			. '.logo{max-width:100%;max-height:120px;height:auto;margin:0 auto 1.5rem;display:block}'
			. 'h1{font-size:2rem;line-height:1.25;margin:0 0 1rem}'
			. 'a{color:var(--accent)}'
			. '.sign-in{margin:2rem 0 0;font-size:1rem}'
			. ( $settings['login_form'] ? LoginForm::CSS : '' );

		return $css . self::background_image( (int) $settings['background_id'] );
	}

	/**
	 * The CSS custom properties for the three colours.
	 *
	 * @param string $bg     Page colour.
	 * @param string $fg     Text colour.
	 * @param string $accent Link colour.
	 * @return string
	 */
	private static function vars( string $bg, string $fg, string $accent ): string {
		return '--bg:' . self::hex( $bg ) . ';--fg:' . self::hex( $fg ) . ';--accent:' . self::hex( $accent );
	}

	/**
	 * A hex colour safe to print in CSS; anything else falls back to black.
	 *
	 * @param string $colour A colour from the settings.
	 * @return string
	 */
	private static function hex( string $colour ): string {
		return (string) ( sanitize_hex_color( $colour ) ?? '#000000' );
	}

	/**
	 * The background image from the site's own media, covering the page, with the text on a 90% panel.
	 *
	 * @param int $image_id Attachment ID.
	 * @return string
	 */
	private static function background_image( int $image_id ): string {
		$url = $image_id > 0 ? wp_get_attachment_image_url( $image_id, 'full' ) : false;
		if ( ! $url ) {
			return '';
		}
		// esc_url_raw drops quotes and angle brackets, so the URL can't leave url("") or the style element.
		return 'body{background-image:url("' . esc_url_raw( $url ) . '");background-size:cover;background-position:center;background-repeat:no-repeat;background-attachment:fixed}'
			. '.panel{background:color-mix(in srgb,var(--bg) 90%,transparent)}';
	}

	/**
	 * Black or white, whichever has more contrast with the background (WCAG relative luminance).
	 *
	 * @param string $background Hex colour.
	 * @return string
	 */
	public static function readable_text( string $background ): string {
		$luminance = self::luminance( self::hex( $background ) );
		$on_white  = 1.05 / ( $luminance + 0.05 );
		$on_black  = ( $luminance + 0.05 ) / 0.05;

		return $on_black >= $on_white ? '#000000' : '#ffffff';
	}

	/**
	 * WCAG relative luminance of a #rgb or #rrggbb colour.
	 *
	 * @param string $hex Hex colour.
	 * @return float
	 */
	private static function luminance( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$weights = array( 0.2126, 0.7152, 0.0722 );
		$total   = 0.0;
		foreach ( str_split( $hex, 2 ) as $i => $pair ) {
			$channel = hexdec( $pair ) / 255;
			$linear  = $channel <= 0.03928 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
			$total  += $weights[ $i ] * $linear;
		}
		return $total;
	}
}
