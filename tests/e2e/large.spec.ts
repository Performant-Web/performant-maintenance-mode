import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// The release check on a large site (QUALITY §4, §9): 10,000 posts and 10,000 cron events from
// tests/fixtures/large.php, then the checks that matter most. Timings are printed, not gated (QUALITY §5).
const FIXTURE = 'wp-content/plugins/performant-maintenance-mode/tests/fixtures/large.php';
const SCHEDULE = '#perfmaint-schedule-form';
const MODE_FORM = '#perfmaint-mode-form';
// Fixed local times in UTC, after the fixture's 2030 cron base. Keep them in the future: the
// test must not read the real clock (QUALITY §8.1 item 4), and Schedule::reschedule() schedules
// any boundary later than now.
const WINDOW_FROM = '2031-01-01T10:00';
const WINDOW_UNTIL = '2031-01-01T12:00';

test.use( { timezoneId: 'UTC' } );

// Total queries of one front-end load, as bin/check's budget step counts them.
function queries(): number {
	const csv = wpCli( `profile stage --exec='define( "DISABLE_WP_CRON", true );' --fields=stage,query_count --format=csv` );
	return csv
		.trim()
		.split( '\n' )
		.slice( 1 )
		.reduce( ( sum, row ) => sum + Number( row.split( ',' )[ 1 ] || 0 ), 0 );
}

// Runs the step, then prints how long it took. Works for steps that return a promise.
async function timed< T >( label: string, run: () => T | Promise< T > ): Promise< T > {
	const start = Date.now();
	const result = await run();
	// eslint-disable-next-line no-console
	console.log( `[large] ${ label }: ${ Date.now() - start } ms` );
	return result;
}

// The mode the plugin reports now, read from the code, not from the test's own state.
function currentMode(): string {
	return wpCli( `eval 'echo Performant\\MaintenanceMode\\Mode::current();'` ).trim();
}

let savedSettings = '';
let savedZone = '';

test.describe( 'large site', () => {
	test.setTimeout( 600_000 );

	test.beforeAll( async () => {
		savedSettings = wpCli( 'option get perfmaint_settings --format=json' ).trim();
		savedZone = wpCli( 'option get timezone_string' ).trim();
		wpCli( 'option update timezone_string UTC' );
		await timed( 'fixture build', () => wpCli( `eval-file ${ FIXTURE }` ) );
		const first = [ wpCli( 'post list --post_type=post --format=count' ).trim(), wpCli( 'cron event list --format=count' ).trim() ];
		wpCli( `eval-file ${ FIXTURE }` );
		const second = [ wpCli( 'post list --post_type=post --format=count' ).trim(), wpCli( 'cron event list --format=count' ).trim() ];
		expect( second, 'a second run adds nothing' ).toEqual( first );
		expect( Number( first[ 0 ] ) ).toBeGreaterThanOrEqual( 10000 );
		expect( Number( first[ 1 ] ) ).toBeGreaterThanOrEqual( 10000 );
	} );

	test.afterAll( async () => {
		if ( savedSettings ) {
			wpCli( `option update perfmaint_settings '${ savedSettings }' --format=json` );
		}
		wpCli( savedZone === '' ? 'option delete timezone_string' : `option update timezone_string '${ savedZone }'` );
		wpCli( 'performant-maintenance off' );
		// The specs that run later share this site; the lifecycle spec needs it without our prefix.
		await timed( 'fixture removal', () => wpCli( `eval-file ${ FIXTURE } remove` ) );
	} );

	// SPEC §10 sets "+0 queries" for the front end only while the page is off. With the page on, its
	// budget is one response of at most 10 KB with no script, so no query count is asserted there.
	// wp profile cannot measure the page-on load either: the page ends the request before profile
	// reports. There the check is that a signed-out visitor gets the page, and how long it took.
	test( 'front end adds no queries while live; a signed-out visitor gets 503 with the page on', async ( { browser, baseURL } ) => {
		wpCli( 'performant-maintenance off' );
		const withPlugin = await timed( 'queries, live', queries );
		wpCli( 'plugin deactivate performant-maintenance-mode --skip-plugins=action-scheduler' );
		const without = queries();
		wpCli( 'plugin activate performant-maintenance-mode' );
		expect( withPlugin, 'live: queries with the plugin vs without' ).toBeLessThanOrEqual( without );

		wpCli( 'performant-maintenance on' );
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const response = await timed( 'visitor request, page on', () => visitor.request.get( `${ baseURL }/`, { maxRedirects: 0 } ) );
		expect( response.status() ).toBe( 503 );
		await visitor.close();
	} );

	test( 'screen states, schedule boundaries and status', async ( { page, admin } ) => {
		// Live: the checked mode radio is the one Mode::current() reports.
		wpCli( 'performant-maintenance off' );
		await timed( 'screen', () => admin.visitAdminPage( 'options-general.php', 'page=performant-maintenance-mode' ) );
		await expect( page.getByRole( 'radio', { name: /^Maintenance/ } ) ).toBeVisible();
		expect( currentMode() ).toBe( 'live' );
		await expect( page.locator( `${ MODE_FORM } input[name="perfmaint_mode"][value="${ currentMode() }"]` ) ).toBeChecked();

		// Maintenance: one reload after switching the page on.
		wpCli( 'performant-maintenance on' );
		await page.reload();
		expect( currentMode() ).toBe( 'maintenance' );
		await expect( page.locator( `${ MODE_FORM } input[name="perfmaint_mode"][value="${ currentMode() }"]` ) ).toBeChecked();

		await page.getByLabel( 'Page on from' ).fill( WINDOW_FROM );
		await page.getByLabel( 'Page on until' ).fill( WINDOW_UNTIL );
		await page.getByRole( 'button', { name: 'Save schedule' } ).click();
		await expect( page.locator( '#perfmaint-schedule-state' ) ).toContainText( 'Waiting' );
		await expect( page.locator( `${ SCHEDULE } .perfmaint-status` ) ).not.toContainText( 'must be after' );
		expect( wpCli( 'cron event list --hook=perfmaint_schedule_boundary --format=count' ).trim() ).toBe( '2' );

		// SPEC F8: exit 0 while live, 1 while the page is on.
		wpCli( 'performant-maintenance off' );
		expect( testsCli( 'wp performant-maintenance status >/dev/null 2>&1; echo $?' ).trim() ).toBe( '0' );
		wpCli( 'performant-maintenance on' );
		expect( testsCli( 'wp performant-maintenance status >/dev/null 2>&1; echo $?' ).trim() ).toBe( '1' );
	} );
} );
