import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// Accuracy (QUALITY §9): build a known state with WP-CLI, then compare what the settings screen,
// the admin bar, the Copy diagnostics block and `wp performant-maintenance status` say with the
// source of truth. Expected values come from the numbers this spec chose and from Intl and
// stored options read through WP-CLI, never from the screen's own helpers.
const ZONE = 'America/New_York'; // Not UTC, so a screen that forgot the site's zone is caught.
const PATHS = [ '/shop', '/pricing' ];
const NS = 'Performant\\MaintenanceMode';

function wp( args: string ): string {
	// `|| true`: `option get` of an unset option exits 1.
	return testsCli( `wp ${ args } || true` ).trim();
}

// PHP run in the site, printed as is. Single-quoted for sh, so the PHP uses double quotes.
function php( code: string ): string {
	return wp( `eval '${ code }'` );
}

function localParts( ms: number ): { date: string; time: string; zone: string } {
	const f = ( opts: Intl.DateTimeFormatOptions ) => new Intl.DateTimeFormat( 'sv-SE', { timeZone: ZONE, hourCycle: 'h23', ...opts } );
	const text = f( { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' } ).format( ms );
	const [ date, time ] = text.split( ' ' );
	const zone = new Intl.DateTimeFormat( 'en-US', { timeZone: ZONE, timeZoneName: 'short' } ).formatToParts( ms ).find( ( p ) => p.type === 'timeZoneName' )!.value;
	return { date, time, zone };
}

const saved: Record< string, string > = {};

test.describe( 'accuracy', () => {
	test.beforeAll( () => {
		for ( const name of [ 'timezone_string', 'gmt_offset', 'date_format', 'time_format' ] ) {
			saved[ name ] = wp( `option get ${ name }` );
		}
		wp( `option update timezone_string ${ ZONE }` );
		wp( 'option update date_format Y-m-d' );
		wp( 'option update time_format H:i' );
	} );

	test.afterAll( () => {
		wp( 'performant-maintenance off' );
		php( `\\${ NS }\\Settings::update( array( "paths" => array() ) ); delete_option( "perfmaint_last_check" );` );
		for ( const name of [ 'timezone_string', 'gmt_offset', 'date_format', 'time_format' ] ) {
			wp( saved[ name ] === '' ? `option delete ${ name }` : `option update ${ name } '${ saved[ name ] }'` );
		}
	} );

	test( 'screen, admin bar, diagnostics and status match their sources', async ( { page, browser, admin } ) => {
		const minute = 60_000;
		const start = Math.floor( ( Date.now() - 60 * minute ) / minute ) * minute;
		const end = Math.floor( ( Date.now() + 24 * 60 * minute ) / minute ) * minute;
		const s = localParts( start );
		const e = localParts( end );

		// The known state: Maintenance on, a window ending tomorrow, two open paths, one check run.
		wp( 'performant-maintenance on' );
		const settings = [
			`"window_start" => "${ s.date }T${ s.time }"`,
			`"window_end" => "${ e.date }T${ e.time }"`,
			`"paths" => array( "${ PATHS.join( '", "' ) }" )`,
		].join( ', ' );
		php( `$r = \\${ NS }\\Settings::update( array( ${ settings } ) ); if ( is_wp_error( $r ) ) { echo $r->get_error_message(); }` );
		// The private link is made the first time anything asks for it, and the screen does: make it now, so the
		// source lines below say "set" whether or not an earlier spec had already opened the screen.
		php( `\\${ NS }\\Bypass::token();` );
		testsCli( 'wp performant-maintenance check; true' );
		// Make the check two hours old, so "Checked … ago" has an exact expected text. human_time_diff() says "2 hours"
		// for anything between 1.5 and 2.5 hours, so a slow runner cannot change it.
		php( `$l = get_option( "perfmaint_last_check" ); $l["checked_at"] = time() - 2 * HOUR_IN_SECONDS; update_option( "perfmaint_last_check", $l, false );` );

		// Sources of truth, read through WP-CLI.
		expect( php( `echo \\${ NS }\\Mode::current();` ) ).toBe( 'maintenance' );
		const last = JSON.parse( wp( 'option get perfmaint_last_check --format=json' ) );
		const woo = php( 'echo class_exists( "WooCommerce" ) ? get_option( "woocommerce_coming_soon" ) : "inactive";' );
		const lines: Record< string, string > = JSON.parse( php( `echo json_encode( \\${ NS }\\Diagnostics::lines() );` ) );

		// The settings screen.
		await admin.visitAdminPage( 'options-general.php', 'page=performant-maintenance-mode' );
		await expect( page.getByRole( 'radio', { name: /^Maintenance/ } ) ).toBeChecked();
		await expect( page.locator( '#perfmaint-schedule-state' ) ).toHaveText( `Showing until ${ e.date } ${ e.time }` );
		await expect( page.getByLabel( 'Page on from' ) ).toHaveValue( `${ s.date }T${ s.time }` );
		await expect( page.getByLabel( 'Page on until' ) ).toHaveValue( `${ e.date }T${ e.time }` );
		await expect( page.locator( '#perfmaint-paths' ) ).toHaveValue( PATHS.join( '\n' ) );
		await expect( page.locator( '#perfmaint-check .description' ) ).toHaveText( 'Checked 2 hours ago.' );
		await expect( page.locator( '#perfmaint-check .perfmaint-result' ) ).toHaveClass( new RegExp( `notice-${ last.result === 'working' ? 'success' : '(warning|error)' }` ) );
		const wooNotice = page.getByText( "WooCommerce's Coming soon mode is also on." );
		await expect( wooNotice ).toHaveCount( woo === 'yes' ? 1 : 0 );

		// The admin bar.
		await expect( page.locator( '#wp-admin-bar-perfmaint-status' ) ).toContainText( 'Maintenance is on' );

		// The visitor page, as a signed-out visitor: "Expected back" in the site's own formats and zone (SPEC F11).
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		try {
			const visitorPage = await visitor.newPage();
			await visitorPage.goto( new URL( '/', page.url() ).href );
			await expect( visitorPage.locator( '.expected-back' ) ).toHaveText( `Expected back: ${ e.date } ${ e.time }` );
		} finally {
			await visitor.close();
		}

		// The diagnostics block is the source's lines, and its claims match the stored state.
		// "Web server" is the one line WP-CLI cannot know (no SERVER_SOFTWARE), so it is left out of both sides.
		const without = ( text: string ) => text.split( '\n' ).filter( ( l ) => ! l.startsWith( 'Web server:' ) ).join( '\n' );
		const block = Object.entries( lines ).map( ( [ k, v ] ) => `${ k }: ${ v }` ).join( '\n' );
		const shown = await page.locator( '#perfmaint-diagnostics' ).inputValue();
		expect( without( shown ) ).toBe( without( block ) );
		expect( lines[ 'Mode' ] ).toBe( 'maintenance' );
		expect( lines[ 'Open paths' ] ).toBe( String( PATHS.length ) );
		expect( lines[ 'Last check' ] ).toContain( `result ${ last.result }` );
		expect( lines[ 'Last check' ] ).toContain( `status ${ last.status }` );
		expect( lines[ 'Last check' ] ).toContain( `checked ${ new Date( last.checked_at * 1000 ).toISOString().slice( 0, 16 ).replace( 'T', ' ' ) } UTC` );
		if ( woo === 'inactive' ) {
			expect( lines[ 'WooCommerce Coming soon' ] ).toBe( 'WooCommerce not active' );
		}

		// `status`: exit code 1 while visitors get the page, and the schedule text in the site's zone.
		const status = testsCli( 'wp performant-maintenance status; echo "EXIT:$?"' );
		expect( status ).toContain( 'Mode: maintenance' );
		expect( status ).toContain( `Schedule: on until ${ e.date } ${ e.time } ${ e.zone }` );
		expect( status ).toContain( 'EXIT:1' );
	} );
} );
