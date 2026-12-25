<?php
/**
 * Cache-plugin functions CachePurge calls only after function_exists() (SPEC §11). For PHPStan only.
 *
 * @package Performant\MaintenanceMode
 */

// phpcs:disable
function wp_cache_clear_cache() {}
function w3tc_flush_all() {}
function rocket_clean_domain() {}
function wpfc_clear_all_cache( $minified = false ) {}

// WP-CLI, which Cli calls only under WP-CLI.
class WP_CLI {
	public static function add_command( $name, $callable, $args = array() ) {}
	public static function log( $message ) {}
	public static function success( $message ) {}
	public static function warning( $message ) {}
	public static function error( $message, $exit = true ) {}
	public static function halt( $code ) {}
}
