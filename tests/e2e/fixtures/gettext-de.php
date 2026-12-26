<?php
/**
 * Test-only translation fixture (QUALITY §3 `textdomain.spec`). tests/ never ships (.distignore).
 *
 * tests/e2e/org/textdomain.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it afterwards. No language pack is downloaded (SPEC §6.3, §13): it translates two of our
 * strings through the `gettext` filter, for our text domain only.
 *
 * @package Performant\MaintenanceMode
 */

add_filter(
	'gettext',
	static function ( $translation, $text, $domain ) {
		if ( 'performant-maintenance-mode' !== $domain ) {
			return $translation;
		}
		$de = array(
			'Maintenance Mode' => 'Wartungsmodus',
			"We're doing some maintenance. Please check back soon." => 'Wir führen gerade Wartungsarbeiten durch. Bitte schauen Sie bald wieder vorbei.',
		);
		return $de[ $text ] ?? $translation;
	},
	10,
	3
);
