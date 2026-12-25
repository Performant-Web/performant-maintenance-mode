<?php
/**
 * OpenPaths: the owner's list is matched as text.
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Tests;

use Performant\MaintenanceMode\OpenPaths;
use WP_UnitTestCase;

/**
 * SPEC F4, §13.
 */
class OpenPathsTest extends WP_UnitTestCase {

	public function test_exact_match_ignores_the_trailing_slash() {
		$this->assertTrue( OpenPaths::in_list( '/shop/', array( '/shop' ) ) );
		$this->assertTrue( OpenPaths::in_list( '/shop', array( '/shop/' ) ) );
		$this->assertFalse( OpenPaths::in_list( '/shop/item', array( '/shop' ) ) );
		$this->assertFalse( OpenPaths::in_list( '/Shop', array( '/shop' ) ) );
	}

	public function test_a_trailing_star_matches_a_prefix() {
		$this->assertTrue( OpenPaths::in_list( '/shop/item', array( '/shop*' ) ) );
	}

	public function test_entries_are_never_patterns() {
		$this->assertFalse( OpenPaths::in_list( '/shop/item', array( '/shop.*' ) ) );
		$this->assertTrue( OpenPaths::in_list( '/shop.x', array( '/shop.*' ) ) );
		$this->assertFalse( OpenPaths::in_list( '/shopX', array( '/sh.p' ) ) );
	}

	public function test_empty_lines_are_ignored() {
		$this->assertFalse( OpenPaths::in_list( '/', array( '', '  ' ) ) );
	}

	public function test_the_home_page_can_be_excluded() {
		$this->assertTrue( OpenPaths::in_list( '/', array( '/' ) ) );
		$this->assertFalse( OpenPaths::in_list( '/about', array( '/' ) ) );
	}
}
