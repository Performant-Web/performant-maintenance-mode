<?php
/**
 * Plugin Name:       Performant Maintenance Mode
 * Description:       Show visitors a simple maintenance or coming soon page with one switch. Tells search engines the right thing, and proves it's working.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-maintenance-mode
 *
 * @package Performant\MaintenanceMode
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFMAINT_VERSION', '0.1.0' );
define( 'PERFMAINT_FILE', __FILE__ );
define( 'PERFMAINT_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\MaintenanceMode\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\MaintenanceMode\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\MaintenanceMode\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\MaintenanceMode\Lifecycle::class, 'on_activate' ) );

add_action( 'plugins_loaded', array( Performant\MaintenanceMode\Plugin::class, 'boot' ) );
register_activation_hook( __FILE__, array( Performant\MaintenanceMode\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\MaintenanceMode\Lifecycle::class, 'on_deactivate' ) );
