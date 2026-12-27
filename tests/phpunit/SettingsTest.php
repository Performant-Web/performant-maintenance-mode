<?php
/**
 * Covers the one settings option: defaults, sanitisation and the 400 error shape.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\Schedule;
use Performant\MaintenanceMode\Settings;
use WP_Error;
use WP_UnitTestCase;

/**
 * Settings::get() and Settings::update().
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function test_get_returns_every_default_on_a_fresh_site() {
		$this->assertSame( Settings::DEFAULTS, Settings::get() );
		$this->assertSame( 'live', Settings::get()['mode'] );
		$this->assertSame( 1, Settings::get()['retry_after_hours'] );
	}

	public function test_text_keeps_bold_links_and_line_breaks_and_strips_scripts() {
		$text = '<script>alert(1)</script><img src="x" onerror="alert(1)"><strong>Bold</strong> <a href="https://example.com/">link</a><br>next';

		$result = Settings::update( array( 'text' => $text ) );

		$this->assertIsArray( $result );
		$stored = Settings::get()['text'];
		$this->assertStringContainsString( '<strong>Bold</strong>', $stored );
		$this->assertStringContainsString( '<a href="https://example.com/">link</a>', $stored );
		$this->assertStringContainsString( '<br>', $stored );
		$this->assertStringNotContainsString( '<script', $stored );
		$this->assertStringNotContainsString( '<img', $stored );
		$this->assertStringNotContainsString( 'onerror', $stored );
	}

	public function test_a_javascript_link_is_removed() {
		Settings::update( array( 'text' => '<a href="javascript:alert(1)">x</a>' ) );

		$this->assertStringNotContainsString( 'javascript', Settings::get()['text'] );
	}

	public function test_invalid_values_return_a_400_error_and_save_nothing() {
		$cases = array(
			'background_color'  => 'red',
			'accent_color'      => '#12',
			'retry_after_hours' => 49,
			'heading'           => str_repeat( 'a', 201 ),
		);

		foreach ( $cases as $field => $bad_value ) {
			$result = Settings::update(
				array(
					'heading' => 'Saved?',
					$field    => $bad_value,
				)
			);

			$this->assertInstanceOf( WP_Error::class, $result, $field );
			$this->assertSame( 'perfmaint_invalid', $result->get_error_code(), $field );
			$this->assertSame( 400, $result->get_error_data()['status'], $field );
			$this->assertSame( $field, $result->get_error_data()['field'], $field );
			$this->assertSame( Settings::DEFAULTS, Settings::get(), "Nothing saved for {$field}." );
		}
	}

	public function test_a_heading_of_exactly_200_characters_is_accepted() {
		$heading = str_repeat( 'a', 200 );

		$this->assertIsArray( Settings::update( array( 'heading' => $heading ) ) );
		$this->assertSame( $heading, Settings::get()['heading'] );
	}

	public function test_empty_and_hex_colours_are_accepted() {
		$colours = array(
			'background_color' => '#1a2B3c',
			'accent_color'     => '',
		);
		$this->assertIsArray( Settings::update( $colours ) );
		$this->assertSame( '#1a2B3c', Settings::get()['background_color'] );
		$this->assertSame( '', Settings::get()['accent_color'] );
	}

	public function test_unknown_keys_are_dropped_and_mode_is_not_written_here() {
		Settings::update(
			array(
				'nonsense' => 'x',
				'mode'     => 'maintenance',
			)
		);

		$this->assertArrayNotHasKey( 'nonsense', Settings::get() );
		$this->assertSame( 'live', Settings::get()['mode'] );
	}

	public function test_roles_drop_administrator_and_unknown_roles() {
		Settings::update( array( 'roles' => array( 'administrator', 'editor', 'not-a-role' ) ) );

		$this->assertSame( array( 'editor' ), Settings::get()['roles'] );
	}

	public function test_paths_are_a_list_of_at_most_50_strings() {
		$this->assertIsArray( Settings::update( array( 'paths' => array_fill( 0, 50, '/x/' ) ) ) );

		$result = Settings::update( array( 'paths' => array_fill( 0, 51, '/x/' ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'paths', $result->get_error_data()['field'] );
	}

	public function test_a_token_is_32_alphanumeric_characters_or_empty() {
		$token = str_repeat( 'Ab3', 10 ) . 'Zz';

		$this->assertIsArray( Settings::update( array( 'token' => $token ) ) );
		$this->assertSame( $token, Settings::get()['token'] );

		$result = Settings::update( array( 'token' => 'too-short' ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'token', $result->get_error_data()['field'] );
	}

	public function test_the_option_is_autoloaded() {
		Settings::update( array( 'heading' => 'Back soon' ) );

		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table name from core; the autoload flag is not exposed by the options API.

		$this->assertContains( $autoload, array( 'yes', 'on', 'auto-on' ) );
	}

	public function test_the_stored_option_with_text_and_heading_at_maximum_is_under_4_kb() {
		Settings::update(
			array(
				'heading' => str_repeat( 'h', 200 ),
				'text'    => str_repeat( 't', 2000 ),
			)
		);

		$serialised = serialize( get_option( Settings::OPTION ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Measuring the stored size.

		$this->assertLessThan( 4096, strlen( $serialised ) );
	}

	public function test_a_save_over_4096_bytes_is_refused_and_the_option_is_unchanged() {
		Settings::update( array( 'text' => str_repeat( 't', 2000 ) ) );
		$before = get_option( Settings::OPTION );

		$result = Settings::update( array( 'paths' => $this->paths( 50, 200 ) ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfmaint_too_large', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( $before, get_option( Settings::OPTION ) );
	}

	public function test_the_largest_accepted_option_is_at_most_4096_bytes() {
		$result = Settings::update(
			array(
				'heading' => str_repeat( 'h', 200 ),
				'text'    => str_repeat( 't', 2000 ),
				'paths'   => $this->paths( 4, 200 ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertLessThanOrEqual( 4096, strlen( serialize( get_option( Settings::OPTION ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Measuring the stored size.
	}

	/**
	 * Distinct paths, so de-duplication keeps them all.
	 *
	 * @param int $count  How many.
	 * @param int $length Characters in each.
	 * @return string[]
	 */
	private function paths( int $count, int $length ): array {
		$paths = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$paths[] = str_pad( '/p' . $i, $length, 'x' );
		}
		return $paths;
	}

	public function test_a_local_window_time_is_stored_as_utc() {
		update_option( 'timezone_string', 'America/Toronto' );
		$saved = Settings::update( array( 'window_start' => '2026-01-15T22:00' ) );
		$this->assertSame( gmmktime( 3, 0, 0, 1, 16, 2026 ), $saved['window_start'] );
		$this->assertSame( '2026-01-15T22:00', Schedule::format( $saved['window_start'] ) );
		update_option( 'timezone_string', '' );
	}

	public function test_an_empty_window_value_clears_it() {
		Settings::update( array( 'window_end' => '2030-01-01T10:00' ) );
		$saved = Settings::update( array( 'window_end' => '' ) );
		$this->assertSame( 0, $saved['window_end'] );
	}

	public function test_a_bad_window_is_refused_and_nothing_is_stored() {
		Settings::update( array( 'heading' => 'Kept' ) );
		$before = get_option( Settings::OPTION );

		$cases = array(
			'unparsable' => array( array( 'window_start' => 'tomorrow' ), 'window_start' ),
			'bad date'   => array( array( 'window_end' => '2026-02-31T10:00' ), 'window_end' ),
			'equal'      => array( $this->both( '2030-01-01T10:00', '2030-01-01T10:00' ), 'window_end' ),
			'end first'  => array( $this->both( '2030-01-02T10:00', '2030-01-01T10:00' ), 'window_end' ),
		);
		foreach ( $cases as $name => $case ) {
			$result = Settings::update( $case[0] );
			$this->assertWPError( $result, $name );
			$this->assertSame( 'perfmaint_bad_schedule', $result->get_error_code(), $name );
			$this->assertSame( 400, $result->get_error_data()['status'], $name );
			$this->assertSame( $case[1], $result->get_error_data()['field'], $name );
			$this->assertSame( $before, get_option( Settings::OPTION ), $name );
		}
	}

	public function test_an_end_before_the_stored_start_is_refused() {
		Settings::update( array( 'window_start' => '2030-01-02T10:00' ) );
		$result = Settings::update( array( 'window_end' => '2030-01-01T10:00' ) );
		$this->assertSame( 'perfmaint_bad_schedule', $result->get_error_code() );
	}

	public function test_an_end_in_the_past_is_accepted() {
		$saved = Settings::update( array( 'window_end' => '2001-01-01T10:00' ) );
		$this->assertIsArray( $saved );
	}

	/**
	 * Both window fields.
	 *
	 * @param string $start Local start.
	 * @param string $end   Local end.
	 * @return array<string, string>
	 */
	private function both( string $start, string $end ): array {
		return array(
			'heading'      => 'X',
			'window_start' => $start,
			'window_end'   => $end,
		);
	}
}
