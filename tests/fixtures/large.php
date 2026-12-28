<?php
/**
 * The large fixture (QUALITY §4): 10,000 posts and 10,000 cron events, the rows this plugin's
 * code reads. Deterministic (fixed dates, titles and event times, no randomness) and idempotent:
 * a second run adds nothing.
 *
 * Run with: wp eval-file wp-content/plugins/performant-maintenance-mode/tests/fixtures/large.php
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

$perfmaint_had = perfmaint_fixture_posts();
perfmaint_fixture_cron();
WP_CLI::success( sprintf( 'Large fixture ready (%d posts were already there).', $perfmaint_had ) );
