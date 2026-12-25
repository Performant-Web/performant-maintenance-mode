<?php
/**
 * Uninstall: removes each site's data, unless "keep data" is on (SPEC §14). Runs without the bootstrap, so it loads its own classes.
 *
 * @package Performant\MaintenanceMode
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\MaintenanceMode\Autoloader::register( __DIR__ . '/src' );

Performant\MaintenanceMode\Lifecycle::on_uninstall();
