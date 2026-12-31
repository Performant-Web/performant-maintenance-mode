import { expect, type Browser } from '@playwright/test';
import { test as wpTest } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, wpCli } from './utils/debug-log';

// Compatibility (SPEC §11, flow 7; issue #61): what a signed-out visitor gets with WooCommerce's Coming soon
// mode, a classic and a block theme, Elementor, and the conflict set (Classic Editor, Yoast SEO, LiteSpeed Cache).
// bin/dev installs them all; a missing one fails its case, it never skips.
const MARKER = '<meta name="perfmaint-page"';
const PLUGIN = 'performant-maintenance-mode';

const status = ( slug: string ): string => wpCli( `plugin get ${ slug } --field=status --skip-plugins --skip-themes` ).trim();
const wooStatus = status( 'woocommerce' );
const wooOn = wooStatus !== '';
const conflictSet: Array< [ string, string ] > = [
	[ 'elementor', 'Elementor' ],
	[ 'classic-editor', 'Classic Editor' ],
	[ 'wordpress-seo', 'Yoast SEO' ],
	[ 'litespeed-cache', 'LiteSpeed Cache' ],
];
const statuses = Object.fromEntries( conflictSet.map( ( [ slug ] ) => [ slug, status( slug ) ] ) );
const themes = wpCli( 'theme list --field=name' ).split( '\n' ).map( ( s ) => s.trim() ).filter( Boolean );
const classicTheme = themes.find( classic );

function classic( name: string ): boolean {
	const dir = wpCli( `theme path ${ name } --dir` ).trim();
	return dir !== '' && wpCli( `eval 'echo file_exists( "${ dir }/theme.json" ) || is_dir( "${ dir }/templates" ) ? "block" : "classic";'` ).trim() === 'classic';
}

// The versions this run ran with, one [compat] line each, so the PR can quote them (issues #111, #122).
function printInventory( label: string, command: string ): void {
	for ( const line of wpCli( command ).split( '\n' ).filter( Boolean ) ) {
		console.log( `[compat] ${ label } ${ line }` );
	}
}

type Answer = { status: () => number; headers: () => Record< string, string >; text: () => Promise< string > };

// Read the body before the context closes, which disposes the response.
async function visitor( browser: Browser, baseURL: string, path: string ): Promise< Answer > {
	const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
	try {
		const response = await context.request.get( path, { maxRedirects: 0 } );
		const body = await response.text();
		return { status: () => response.status(), headers: () => response.headers(), text: async () => body };
	} finally {
		await context.close();
	}
}

wpTest.describe( 'compat', () => {
	let mode = 'live';
	let theme = '';
	const options: Record< string, string > = {};

	wpTest.beforeAll( () => {
		printInventory( 'plugin', 'plugin list --fields=name,version,status --format=csv --skip-plugins --skip-themes' );
		printInventory( 'theme', 'theme list --fields=name,version,status --format=csv' );
		mode = wpCli( `eval 'echo Performant\\MaintenanceMode\\Mode::current();'` ).trim() || 'live';
		theme = wpCli( 'theme list --status=active --field=name' ).trim();
		for ( const name of [ 'woocommerce_coming_soon', 'woocommerce_store_pages_only' ] ) {
			options[ name ] = wpCli( `option get ${ name } --skip-plugins --skip-themes` ).trim();
		}
	} );

	wpTest.afterEach( async ( { requestUtils } ) => {
		// First: a test may have deactivated us, and setMode needs our REST route.
		wpCli( `plugin activate ${ PLUGIN } --skip-plugins --skip-themes` );
		if ( wooOn && wooStatus !== 'active' ) {
			wpCli( 'plugin deactivate woocommerce --skip-plugins --skip-themes' );
		}
		await setMode( requestUtils, mode );
		if ( theme ) {
			wpCli( `theme activate ${ theme }` );
		}
		if ( wooOn ) {
			for ( const [ name, value ] of Object.entries( options ) ) {
				wpCli( value === '' ? `option delete ${ name } --skip-plugins --skip-themes` : `option update ${ name } ${ value } --skip-plugins --skip-themes` );
			}
		}
	} );

	async function setMode( requestUtils: { rest: ( o: object ) => Promise< unknown > }, to: string ) {
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: to } } );
	}

	wpTest.describe( 'WooCommerce Coming soon', () => {
		wpTest.beforeEach( () => {
			expect( wooOn, 'woocommerce is installed (bin/dev installs it)' ).toBe( true );
			wpCli( 'plugin activate woocommerce --skip-plugins --skip-themes' );
			wpCli( 'option update woocommerce_store_pages_only no --skip-plugins --skip-themes' );
		} );

		wpTest( 'ours wins when both are on (flow 7)', async ( { requestUtils, browser, baseURL } ) => {
			wpCli( 'option update woocommerce_coming_soon yes --skip-plugins --skip-themes' );
			await setMode( requestUtils, 'maintenance' );
			const response = await visitor( browser, baseURL!, '/' );
			expect( response.status() ).toBe( 503 );
			expect( await response.text() ).toContain( MARKER );
			expect( response.headers()[ 'retry-after' ] ).toBeTruthy();
			expect( response.headers()[ 'cache-control' ] ).toContain( 'no-store' );
		} );

		wpTest( 'ours live leaves WooCommerce alone', async ( { requestUtils, browser, baseURL } ) => {
			wpCli( 'option update woocommerce_coming_soon yes --skip-plugins --skip-themes' );
			await setMode( requestUtils, 'live' );
			const response = await visitor( browser, baseURL!, '/' );
			expect( await response.text() ).not.toContain( MARKER );
			expect( wpCli( 'option get woocommerce_coming_soon --skip-plugins --skip-themes' ).trim() ).toBe( 'yes' );
			// WooCommerce answers as it does without us.
			const withUs = response.status();
			wpCli( `plugin deactivate ${ PLUGIN } --skip-plugins --skip-themes` );
			const without = await visitor( browser, baseURL!, '/' );
			expect( withUs ).toBe( without.status() );
		} );

		wpTest( 'ours Coming soon with WooCommerce off is a 200 noindex page', async ( { requestUtils, browser, baseURL } ) => {
			wpCli( 'option update woocommerce_coming_soon no --skip-plugins --skip-themes' );
			await setMode( requestUtils, 'coming-soon' );
			const response = await visitor( browser, baseURL!, '/' );
			expect( response.status() ).toBe( 200 );
			expect( response.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
		} );

		wpTest( 'the wc-api endpoint is not our page (SPEC §6.6)', async ( { requestUtils, browser, baseURL } ) => {
			await setMode( requestUtils, 'maintenance' );
			const response = await visitor( browser, baseURL!, '/?wc-api=test' );
			expect( await response.text() ).not.toContain( MARKER );
		} );
	} );

	wpTest.describe( 'themes', () => {
		const cases: Array< [ string, () => string ] > = [
			[ 'the block theme', () => theme ],
			[ 'a classic theme', () => classicTheme ?? '' ],
		];
		for ( const [ label, pick ] of cases ) {
			wpTest( `${ label }: our page is one response with no theme assets`, async ( { requestUtils, browser, baseURL } ) => {
				const slug = pick();
				expect( slug, `${ label } is installed (bin/dev installs twentytwentyone for the classic case)` ).not.toBe( '' );
				wpCli( `theme activate ${ slug }` );
				await setMode( requestUtils, 'maintenance' );
				const response = await visitor( browser, baseURL!, '/' );
				const body = await response.text();
				expect( response.status() ).toBe( 503 );
				expect( body ).toContain( MARKER );
				expect( body ).not.toMatch( /<(link|script)\b[^>]*\/themes\//i );
			} );
		}
	} );

	for ( const [ slug, name ] of conflictSet ) {
		wpTest( `${ name }: visitors get our page, an administrator gets the site`, async ( { requestUtils, browser, baseURL, page } ) => {
			expect( statuses[ slug ], `${ slug } is installed (bin/dev installs it)` ).not.toBe( '' );
			wpCli( `plugin activate ${ slug } --skip-plugins --skip-themes` );
			clearDebugLog();
			try {
				await setMode( requestUtils, 'maintenance' );
				const response = await visitor( browser, baseURL!, '/' );
				expect( response.status() ).toBe( 503 );
				expect( response.headers()[ 'retry-after' ] ).toBeTruthy();
				expect( await response.text() ).toContain( MARKER );
				const admin = await page.goto( '/' );
				expect( admin?.status() ).toBe( 200 );
				expect( await admin?.text() ).not.toContain( MARKER );
				expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
			} finally {
				if ( statuses[ slug ] !== 'active' ) {
					wpCli( `plugin deactivate ${ slug } --skip-plugins --skip-themes` );
				}
			}
		} );
	}
} );
