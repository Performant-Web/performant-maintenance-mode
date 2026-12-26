<?php
/**
 * Test-only mail logger (QUALITY §3 `no-email.spec`). tests/ never ships (.distignore).
 *
 * tests/e2e/org/no-email.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it, and its log, afterwards. It sends nothing: `pre_wp_mail` short-circuits every wp_mail()
 * call and notes its recipient and subject, one JSON object per line in wp-content/perfmaint-mail.jsonl.
 *
 * @package Performant\MaintenanceMode
 */

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) {
		$line = array(
			'to'      => $atts['to'] ?? '',
			'subject' => $atts['subject'] ?? '',
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only log.
		file_put_contents( WP_CONTENT_DIR . '/perfmaint-mail.jsonl', wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );
		return true;
	},
	PHP_INT_MAX,
	2
);
