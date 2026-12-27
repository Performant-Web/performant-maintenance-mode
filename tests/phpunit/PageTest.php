<?php
/**
 * Covers the visitor's page: defaults, one document with no script and nothing from another site (SPEC F3, §6.3, §10).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Page;
use Performant\MaintenanceMode\Settings;
use WP_UnitTestCase;

/**
 * Page::render().
 */
class PageTest extends WP_UnitTestCase {

	public function tear_down() {
		$GLOBALS['wp_locale']->text_direction = 'ltr';
		parent::tear_down();
	}

	public function test_defaults_show_the_site_name_and_the_maintenance_text() {
		$html = Page::render( Settings::DEFAULTS, Mode::MAINTENANCE );

		$this->assertStringContainsString( esc_html( get_bloginfo( 'name' ) ), $html );
		$this->assertStringContainsString( 'We&#039;re doing some maintenance. Please check back soon.', $html );
		$this->assertStringContainsString( '<title>' . esc_html( get_bloginfo( 'name' ) ) . '</title>', $html );
	}

	public function test_defaults_show_the_coming_soon_text() {
		$html = Page::render( Settings::DEFAULTS, Mode::COMING_SOON );

		$this->assertStringContainsString( 'Something new is coming here soon.', $html );
	}

	public function test_defaults_are_one_small_document_with_no_script() {
		$html = Page::render( Settings::DEFAULTS, Mode::MAINTENANCE );

		$this->assertStringStartsWith( '<!DOCTYPE html>', $html );
		$this->assertStringContainsString( 'lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"', $html );
		$this->assertStringContainsString( '<meta name="robots" content="noindex">', $html );
		$this->assertStringContainsString( 'name="viewport"', $html );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $html );
		$this->assertStringNotContainsStringIgnoringCase( '<link', $html );
		$this->assertStringNotContainsStringIgnoringCase( '@import', $html );
		$this->assertStringNotContainsStringIgnoringCase( '@font-face', $html );
		$this->assertSame( 1, substr_count( $html, '<style' ) );
		$this->assertLessThan( 10240, strlen( $html ) );
	}

	public function test_every_url_points_to_this_site() {
		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'sign_in_link' => true ) ), Mode::MAINTENANCE );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		preg_match_all( '#https?://[^\s"\'<>)]+#i', $html, $matches );
		$this->assertNotEmpty( $matches[0] );
		foreach ( $matches[0] as $url ) {
			$this->assertSame( $host, wp_parse_url( $url, PHP_URL_HOST ), $url );
		}
	}

	public function test_heading_and_text_are_used_and_escaped() {
		$settings = array_merge(
			Settings::DEFAULTS,
			array(
				'heading' => 'Back <b>soon</b>',
				'text'    => "<strong>Bold</strong> <a href=\"https://example.org/\">link</a>\nnext<script>x</script>",
			)
		);

		$html = Page::render( $settings, Mode::MAINTENANCE );

		$this->assertStringContainsString( 'Back &lt;b&gt;soon&lt;/b&gt;', $html );
		$this->assertStringContainsString( '<strong>Bold</strong>', $html );
		$this->assertStringContainsString( '<a href="https://example.org/">link</a><br />', $html );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $html );
		$this->assertStringNotContainsString( 'We&#039;re doing some maintenance', $html );
	}

	public function test_a_deleted_logo_prints_no_image() {
		$settings = array_merge( Settings::DEFAULTS, array( 'logo_id' => 999999 ) );

		$html = Page::render( $settings, Mode::MAINTENANCE );

		$this->assertStringNotContainsStringIgnoringCase( '<img', $html );
	}

	public function test_a_logo_is_its_own_attachment_url_with_the_site_name_as_alt() {
		$logo = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'logo_id' => $logo ) ), Mode::MAINTENANCE );

		$this->assertStringContainsString( 'src="' . esc_url( wp_get_attachment_image_url( $logo, 'medium' ) ) . '"', $html );
		$this->assertStringContainsString( 'alt="' . esc_attr( get_bloginfo( 'name' ) ) . '"', $html );
	}

	public function test_an_svg_logo_shows_its_own_url() {
		$logo = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/svg+xml',
				'file'           => 'logo.svg',
			)
		);

		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'logo_id' => $logo ) ), Mode::MAINTENANCE );

		$this->assertStringContainsString( '<img class="logo" src="' . esc_url( wp_get_attachment_url( $logo ) ) . '"', $html );
	}

	public function test_a_pdf_logo_prints_no_image() {
		$logo = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'application/pdf',
				'file'           => 'logo.pdf',
			)
		);

		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'logo_id' => $logo ) ), Mode::MAINTENANCE );

		$this->assertStringNotContainsStringIgnoringCase( '<img', $html );
	}

	public function test_a_background_image_covers_the_page_and_the_text_sits_on_a_panel() {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'background_id' => $image ) ), Mode::MAINTENANCE );

		$this->assertStringContainsString( esc_url( wp_get_attachment_image_url( $image, 'full' ) ), $html );
		$this->assertStringContainsString( 'background-size:cover', $html );
		$this->assertStringContainsString( 'class="panel"', $html );
	}

	public function test_an_rtl_site_gets_dir_rtl() {
		$GLOBALS['wp_locale']->text_direction = 'rtl';

		$html = Page::render( Settings::DEFAULTS, Mode::MAINTENANCE );

		$this->assertStringContainsString( 'dir="rtl"', $html );
	}

	public function test_no_colour_follows_the_visitors_light_or_dark_setting() {
		$html = Page::render( Settings::DEFAULTS, Mode::MAINTENANCE );

		$this->assertStringContainsString( 'prefers-color-scheme:dark', $html );
		$this->assertStringContainsString( '#2271b1', $html );
		$this->assertStringContainsString( '#72aee6', $html );
	}

	public function test_a_dark_background_gives_white_text_and_no_dark_switch() {
		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'background_color' => '#000000' ) ), Mode::MAINTENANCE );

		$this->assertStringContainsString( '--bg:#000000', $html );
		$this->assertStringContainsString( '--fg:#ffffff', $html );
		$this->assertStringNotContainsString( 'prefers-color-scheme', $html );
	}

	public function test_a_light_background_gives_black_text() {
		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'background_color' => '#ffee88' ) ), Mode::MAINTENANCE );

		$this->assertStringContainsString( '--fg:#000000', $html );
	}

	public function test_a_chosen_accent_is_used_as_given() {
		$html = Page::render( array_merge( Settings::DEFAULTS, array( 'accent_color' => '#aa3300' ) ), Mode::MAINTENANCE );

		$this->assertStringContainsString( '--accent:#aa3300', $html );
		$this->assertStringNotContainsString( '#72aee6', $html );
	}

	public function test_sign_in_link_only_when_on() {
		$off = Page::render( Settings::DEFAULTS, Mode::MAINTENANCE );
		$on  = Page::render( array_merge( Settings::DEFAULTS, array( 'sign_in_link' => true ) ), Mode::MAINTENANCE );

		$this->assertStringNotContainsString( esc_url( wp_login_url() ), $off );
		$this->assertStringContainsString( 'href="' . esc_url( wp_login_url() ) . '"', $on );
	}

	public function test_the_filter_can_replace_the_output() {
		$replace = static fn() => 'replaced';
		add_filter( 'perfmaint_page_html', $replace );

		$html = Page::render( Settings::DEFAULTS, Mode::MAINTENANCE );

		remove_filter( 'perfmaint_page_html', $replace );
		$this->assertSame( 'replaced', $html );
	}

	public function test_the_default_text_is_translated() {
		$translate = static function ( $translation, $text, $domain ) {
			if ( 'performant-maintenance-mode' === $domain && 'Something new is coming here soon.' === $text ) {
				return 'Bald gibt es hier etwas Neues.';
			}
			return $translation;
		};
		add_filter( 'gettext', $translate, 10, 3 );

		$html = Page::render( Settings::DEFAULTS, Mode::COMING_SOON );

		remove_filter( 'gettext', $translate, 10 );
		$this->assertStringContainsString( 'Bald gibt es hier etwas Neues.', $html );
	}

	public function test_expected_back_shows_the_end_in_the_site_time_zone_and_format() {
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		$end      = ( new DateTimeImmutable( '2030-03-01 22:00', new DateTimeZone( 'America/Toronto' ) ) )->getTimestamp();
		$settings = array_merge( Settings::DEFAULTS, array( 'window_end' => $end ) );

		$html = Page::render( $settings, Mode::MAINTENANCE );

		$this->assertStringContainsString( '<p class="expected-back">Expected back: 2030-03-01 22:00</p>', $html );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $html );
	}

	public function test_expected_back_is_shown_in_coming_soon_too() {
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		$end      = ( new DateTimeImmutable( '2030-03-01 22:00', new DateTimeZone( 'America/Toronto' ) ) )->getTimestamp();
		$settings = array_merge( Settings::DEFAULTS, array( 'window_end' => $end ) );

		$html = Page::render( $settings, Mode::COMING_SOON );

		$this->assertStringContainsString( 'Expected back: 2030-03-01 22:00', $html );
	}

	public function test_no_expected_back_line_without_an_end() {
		$html = Page::render( Settings::DEFAULTS, Mode::MAINTENANCE );

		$this->assertStringNotContainsString( 'expected-back', $html );
	}

	public function test_no_expected_back_line_once_the_window_has_ended() {
		$settings = array_merge( Settings::DEFAULTS, array( 'window_end' => time() - 60 ) );

		$html = Page::render( $settings, Mode::MAINTENANCE );

		$this->assertStringNotContainsString( 'expected-back', $html );
	}

	public function test_the_page_carries_a_marker_with_the_mode() {
		$this->assertStringContainsString( '<meta name="perfmaint-page" content="maintenance">', Page::render( Settings::DEFAULTS, Mode::MAINTENANCE ) );
		$this->assertStringContainsString( '<meta name="perfmaint-page" content="coming-soon">', Page::render( Settings::DEFAULTS, Mode::COMING_SOON ) );
	}
}
