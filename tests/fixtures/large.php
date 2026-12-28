<?php
/**
 * The large fixture (QUALITY §4): 10,000 posts and 10,000 cron events, the rows this plugin's
 * code reads. Deterministic (fixed dates, titles and event times, no randomness) and idempotent:
 * a second run adds nothing.
 *
 * Run with: wp eval-file wp-content/plugins/performant-maintenance-mode/tests/fixtures/large.php
 * Take it out again with the same command and the argument `remove`: the e2e specs share one site,
 * and the specs that run after tests/e2e/large.spec.ts expect a site without these rows.
 *
 * @package Performant\MaintenanceMode
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

const PERFMAINT_FIXTURE_COUNT = 10000;
const PERFMAINT_FIXTURE_HOOK  = 'perfmaint_fixture_event';
const PERFMAINT_FIXTURE_META  = '_perfmaint_fixture';
// 2030-01-01 00:00:00 UTC: far enough ahead that WP-Cron never runs the events.
const PERFMAINT_FIXTURE_BASE = 1893456000;

/** Posts: 'Fixture post N', dated a minute apart from a fixed start, marked with a meta key. */
function perfmaint_fixture_posts(): int {
	global $wpdb;
	$have = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", PERFMAINT_FIXTURE_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_suspend_cache_invalidation( true );
	wp_defer_term_counting( true );
	for ( $i = $have + 1; $i <= PERFMAINT_FIXTURE_COUNT; $i++ ) {
		$date = gmdate( 'Y-m-d H:i:s', 1577836800 + $i * 60 );
		wp_insert_post(
			array(
				'post_title'    => "Fixture post $i",
				'post_name'     => "fixture-post-$i",
				'post_content'  => "Fixture content $i.",
				'post_status'   => 'publish',
				'post_author'   => 1,
				'post_date'     => $date,
				'post_date_gmt' => $date,
				'meta_input'    => array( PERFMAINT_FIXTURE_META => $i ),
			)
		);
	}
	wp_defer_term_counting( false );
	wp_suspend_cache_invalidation( false );
	return $have;
}

/** Cron: one write of the whole array, as wp_schedule_single_event() would be quadratic here. */
function perfmaint_fixture_cron(): void {
	$cron = _get_cron_array();
	if ( ! is_array( $cron ) ) {
		$cron = array();
	}
	for ( $i = 1; $i <= PERFMAINT_FIXTURE_COUNT; $i++ ) {
		$args                                                      = array( $i );
		$cron[ PERFMAINT_FIXTURE_BASE + $i * 60 ][ PERFMAINT_FIXTURE_HOOK ][ md5( serialize( $args ) ) ] = array(
			'schedule' => false,
			'args'     => $args,
		);
	}
	ksort( $cron, SORT_NUMERIC );
	_set_cron_array( $cron );
}

/** Remove the posts, their meta and links to terms, and the cron events, with a few queries: 10,000 wp_delete_post() calls take minutes. */
function perfmaint_fixture_remove(): void {
	global $wpdb;
	$ids = "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s";
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ( SELECT post_id FROM ( $ids ) AS f )", PERFMAINT_FIXTURE_META ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE ID IN ( SELECT post_id FROM ( $ids ) AS f )", PERFMAINT_FIXTURE_META ) );
	// phpcs:enable
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", PERFMAINT_FIXTURE_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_update_term_count_now( array( (int) get_option( 'default_category' ) ), 'category' );

	$cron = _get_cron_array();
	foreach ( is_array( $cron ) ? $cron : array() as $time => $hooks ) {
		unset( $cron[ $time ][ PERFMAINT_FIXTURE_HOOK ] );
		if ( ! $cron[ $time ] ) {
			unset( $cron[ $time ] );
		}
	}
	_set_cron_array( $cron );
}

if ( isset( $args[0] ) && 'remove' === $args[0] ) {
	perfmaint_fixture_remove();
	WP_CLI::success( 'Large fixture removed.' );
	return;
}

$perfmaint_had = perfmaint_fixture_posts();
perfmaint_fixture_cron();
WP_CLI::success( sprintf( 'Large fixture ready (%d posts were already there).', $perfmaint_had ) );
