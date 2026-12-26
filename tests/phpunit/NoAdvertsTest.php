<?php
/**
 * No adverts, no plugin installs (SPEC §6.2, §12): our screen links only to the site itself.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Admin\SettingsScreen;
use Performant\MaintenanceMode\Mode;
use Performant\MaintenanceMode\Settings;
use Performant\MaintenanceMode\VisitorCheck;
use WP_UnitTestCase;

/**
 * The screen's output and our source.
 */
class NoAdvertsTest extends WP_UnitTestCase {

	public function test_the_screen_links_only_to_this_site_and_our_two_pages() {
		delete_option( Settings::OPTION );
		update_option(
			VisitorCheck::OPTION,
			array(
				'result'     => VisitorCheck::SITE_SHOWING,
				'mode'       => Mode::MAINTENANCE,
				'status'     => 200,
				'caches'     => array(),
				'checked_at' => time(),
			),
			false
		);
		Settings::write_reserved( array( 'switched_on_at' => time() - 48 * HOUR_IN_SECONDS ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		SettingsScreen::render();
		$html = (string) ob_get_clean();

		preg_match_all( '/\b(?:href|src)="([^"]*)"/', $html, $found );
		$this->assertNotEmpty( $found[1] );
		foreach ( $found[1] as $url ) {
			$this->assertTrue( $this->allowed( $url ), "External URL on the screen: $url" );
		}
		delete_option( VisitorCheck::OPTION );
	}

	public function test_the_link_allowlist_refuses_a_stray_external_link() {
		foreach ( array( 'https://example.net/', 'https://performantweb.com/pricing/', 'https://wordpress.org/plugins/' ) as $url ) {
			$this->assertFalse( $this->allowed( $url ), "Stray link allowed: $url" );
		}
		$this->assertTrue( $this->allowed( VisitorCheck::GUIDE . '#48-hours' ) );
		$this->assertTrue( $this->allowed( SettingsScreen::SUPPORT_URL ) );
		$this->assertTrue( $this->allowed( home_url( '/shop/' ) ) );
		$this->assertTrue( $this->allowed( '#perfmaint-check' ) );
	}

	/**
	 * Whether a URL found on the screen is ours: this site, a fragment, or one of the two allowed pages.
	 *
	 * @param string $url The href or src as written in the markup.
	 */
	private function allowed( string $url ): bool {
		$own  = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = wp_parse_url( html_entity_decode( $url ), PHP_URL_HOST );
		return null === $host || $own === $host || str_starts_with( $url, VisitorCheck::GUIDE ) || SettingsScreen::SUPPORT_URL === $url;
	}

	public function test_no_code_path_installs_plugins() {
		$files = array_merge( array( PERFMAINT_FILE ), glob( PERFMAINT_DIR . '/src/{,*/}*.php', GLOB_BRACE ) );
		foreach ( $files as $file ) {
			$code = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			foreach ( array( 'install_plugin', 'Plugin_Upgrader', 'plugins_api' ) as $needle ) {
				$this->assertStringNotContainsString( $needle, $code, "$needle in $file" );
			}
		}
	}
}
