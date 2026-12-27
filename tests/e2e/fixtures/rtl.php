<?php
/**
 * Test-only right-to-left fixture (QUALITY §3 `admin-visual.spec`). tests/ never ships (.distignore).
 *
 * tests/e2e/org/admin-visual.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it afterwards. No language pack is downloaded: it only flips the locale's text direction.
 *
 * @package Performant\MaintenanceMode
 */

add_action(
	'init',
	static function () {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
	},
	1
);
