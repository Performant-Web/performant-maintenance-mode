import { execFileSync } from 'node:child_process';

// wp-content/debug.log of the site under test, read and cleared through wp-env's tests-cli
// container, or directly when the tests run inside the site's own container (bin/check sets
// PERFMAINT_WP_ROOT to the WordPress folder).
const PLUGIN_PATH = 'plugins/performant-maintenance-mode/';

export function testsCli( script: string ): string {
	const options = { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } as const;
	const root = process.env.PERFMAINT_WP_ROOT;
	if ( root ) {
		return execFileSync( 'sh', [ '-c', script ], { ...options, cwd: root } );
	}
	return execFileSync( 'npx', [ 'wp-env', 'run', 'tests-cli', 'sh', '-c', script ], options );
}

export function clearDebugLog(): void {
	testsCli( ': > wp-content/debug.log' );
}

/** Test-only switch: a deliberate PHP notice from our plugin's folder (tests/e2e/fixtures/deliberate-notice.php). */
export function deliberateNotice( on: boolean ): void {
	testsCli(
		on
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-maintenance-mode/tests/e2e/fixtures/deliberate-notice-loader.php wp-content/mu-plugins/perfmaint-deliberate-notice.php'
			: 'rm -f wp-content/mu-plugins/perfmaint-deliberate-notice.php'
	);
}

export function readDebugLog(): string {
	return testsCli( 'cat wp-content/debug.log 2>/dev/null || true' );
}

/**
 * Lines that are ours: anything mentioning our plugin's files, and any fatal error.
 * Core and other plugins may log deprecations on trunk or new PHP versions; those aren't ours to fix.
 */
export function ourLogLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( PLUGIN_PATH ) || /PHP Fatal error/.test( line ) );
}

/**
 * Test-only performance harness (tests/e2e/fixtures/perf-mu-plugin.php, QUALITY §5): `on` copies it into
 * the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function perfHarness( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-maintenance-mode/tests/e2e/fixtures/perf-mu-plugin.php wp-content/mu-plugins/perfmaint-perf.php && rm -f wp-content/perfmaint-perf.json'
			: 'rm -f wp-content/mu-plugins/perfmaint-perf.php wp-content/perfmaint-perf.json'
	);
}

/** The harness's samples so far, keyed by request URI, then emptied. */
export function perfSamples(): Record< string, { queries: number; query_ms: number; memory: number; total_ms: number }[] > {
	const json = testsCli( 'cat wp-content/perfmaint-perf.json 2>/dev/null || true; rm -f wp-content/perfmaint-perf.json' );
	return json.trim() ? JSON.parse( json ) : {};
}

/**
 * Test-only outbound request logger (tests/e2e/fixtures/outbound-logger.php, QUALITY §3): `on` copies it
 * into the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function outboundLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-maintenance-mode/tests/e2e/fixtures/outbound-logger.php wp-content/mu-plugins/perfmaint-outbound.php && rm -f wp-content/perfmaint-outbound.jsonl'
			: 'rm -f wp-content/mu-plugins/perfmaint-outbound.php wp-content/perfmaint-outbound.jsonl'
	);
}

export type OutboundRequest = { url: string; loopback: boolean; callers: string[] };

/** The requests the logger has seen so far, then emptied. */
export function outboundRequests(): OutboundRequest[] {
	const lines = testsCli( 'cat wp-content/perfmaint-outbound.jsonl 2>/dev/null || true; rm -f wp-content/perfmaint-outbound.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as OutboundRequest );
}

/** Run every cron event that is due, as WP-Cron would. */
export function runDueCron(): void {
	testsCli( 'wp cron event run --due-now' );
}

/** Each autoloaded option's size in bytes (name and value), keyed by name. */
export function autoloadedOptions(): Record< string, number > {
	return JSON.parse(
		testsCli( `wp eval '$sizes = array(); foreach ( wp_load_alloptions() as $name => $value ) { $sizes[ $name ] = strlen( $name ) + strlen( (string) $value ); } echo wp_json_encode( $sizes );'` )
	);
}

/** Delete our options (perfmaint_*), so the next activation starts as a first one. */
export function forgetOurOptions(): void {
	testsCli( `wp option list --search='perfmaint_*' --field=option_name | xargs -r -n1 wp option delete` );
}

/**
 * WP-CLI on the site under test, for a command the spec builds from its own constants (never from
 * test input). A failing command returns what it printed to stdout, so the spec can decide.
 */
export function wpCli( command: string ): string {
	// 512 MB, as in bin/check: WP-CLI's 128 MB default runs out with WooCommerce loaded. As the web server user when root.
	return testsCli( `w() { if [ "$(id -u)" = 0 ]; then runuser -u www-data -- php -dmemory_limit=512M "$(command -v wp)" "$@"; else php -dmemory_limit=512M "$(command -v wp)" "$@"; fi; }; w ${ command } || true` );
}

/**
 * Test-only security probe (tests/e2e/fixtures/security-probe.php, #42): `on` copies it into the tests
 * site's mu-plugins, `off` removes it.
 */
export function securityProbe( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-maintenance-mode/tests/e2e/fixtures/security-probe.php wp-content/mu-plugins/perfmaint-security-probe.php'
			: 'rm -f wp-content/mu-plugins/perfmaint-security-probe.php'
	);
}

/** Test-only translation fixture (tests/e2e/fixtures/gettext-de.php, QUALITY §3 textdomain.spec): `on` copies it into mu-plugins, `off` removes it. */
export function germanStrings( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-maintenance-mode/tests/e2e/fixtures/gettext-de.php wp-content/mu-plugins/perfmaint-gettext-de.php'
			: 'rm -f wp-content/mu-plugins/perfmaint-gettext-de.php'
	);
}

/** Test-only right-to-left fixture (tests/e2e/fixtures/rtl.php): `on` copies it into mu-plugins, `off` removes it. */
export function rtlFixture( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-maintenance-mode/tests/e2e/fixtures/rtl.php wp-content/mu-plugins/perfmaint-rtl.php'
			: 'rm -f wp-content/mu-plugins/perfmaint-rtl.php'
	);
}

/** Test-only mail logger (tests/e2e/fixtures/mail-logger.php, QUALITY §3 no-email.spec): `on` copies it into mu-plugins with an empty log, `off` removes it and its log. */
export function mailLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-maintenance-mode/tests/e2e/fixtures/mail-logger.php wp-content/mu-plugins/perfmaint-mail.php && rm -f wp-content/perfmaint-mail.jsonl'
			: 'rm -f wp-content/mu-plugins/perfmaint-mail.php wp-content/perfmaint-mail.jsonl'
	);
}

/** The wp_mail() calls the logger has seen so far, one line each, then emptied. */
export function mailCalls(): string[] {
	const lines = testsCli( 'cat wp-content/perfmaint-mail.jsonl 2>/dev/null || true; rm -f wp-content/perfmaint-mail.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() );
}
