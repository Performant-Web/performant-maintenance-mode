<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\MaintenanceMode
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfmaint_like  = '%' . $wpdb->esc_like( 'perfmaint' ) . '%';
$perfmaint_found = array();
$perfmaint_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfmaint_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfmaint_found[] = $where . ':' . $name;
	}
};

$perfmaint_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfmaint_sites as $perfmaint_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfmaint_site );
	}
	$perfmaint_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfmaint_like ) );
	$perfmaint_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfmaint_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfmaint_hooks ) {
		foreach ( array_keys( (array) $perfmaint_hooks ) as $perfmaint_hook ) {
			if ( false !== strpos( (string) $perfmaint_hook, 'perfmaint' ) ) {
				$perfmaint_found[] = 'cron:' . $perfmaint_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfmaint_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfmaint' ) . '%' ) );
	$perfmaint_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfmaint_groups ) ) ) ) {
		$perfmaint_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfmaint_groups} WHERE slug LIKE %s", $perfmaint_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfmaint_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfmaint_like ) );
}
$perfmaint_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfmaint_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfmaint*' ) as $perfmaint_path ) {
	$perfmaint_found[] = 'uploads:' . basename( (string) $perfmaint_path );
}

$perfmaint_found = array_values( array_unique( $perfmaint_found ) );
sort( $perfmaint_found );
echo wp_json_encode( $perfmaint_found );
