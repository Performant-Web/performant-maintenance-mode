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
