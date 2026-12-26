import { expect, type Browser } from '@playwright/test';
import { test as wpTest } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// Compatibility (SPEC §11, flow 7; issue #61): what a signed-out visitor gets with WooCommerce's Coming soon
// mode, a classic and a block theme, and Elementor. Nothing is downloaded: a case whose plugin or theme
// is not in the image skips with its reason.
const MARKER = '<meta name="perfmaint-page"';
const PLUGIN = 'performant-maintenance-mode';

const wooOn = wpCli( 'plugin get woocommerce --field=status' ).trim() === 'active';
const elementorStatus = wpCli( 'plugin get elementor --field=status' ).trim();
const themes = wpCli( 'theme list --field=name' ).split( '\n' ).map( ( s ) => s.trim() ).filter( Boolean );
const classicTheme = themes.find( classic );

function classic( name: string ): boolean {
	const dir = wpCli( `theme path ${ name } --dir` ).trim();
	return dir !== '' && wpCli( `eval 'echo file_exists( "${ dir }/theme.json" ) || is_dir( "${ dir }/templates" ) ? "block" : "classic";'` ).trim() === 'classic';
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
		mode = wpCli( `eval 'echo Performant\\MaintenanceMode\\Mode::current();'` ).trim() || 'live';
		theme = wpCli( 'theme list --status=active --field=name' ).trim();
		for ( const name of [ 'woocommerce_coming_soon', 'woocommerce_store_pages_only' ] ) {
			options[ name ] = wpCli( `option get ${ name }` ).trim();
		}
	} );

	wpTest.afterEach( async ( { requestUtils } ) => {
		await setMode( requestUtils, mode );
		if ( theme ) {
			wpCli( `theme activate ${ theme }` );
		}
		if ( wooOn ) {
			for ( const [ name, value ] of Object.entries( options ) ) {
				wpCli( value === '' ? `option delete ${ name }` : `option update ${ name } ${ value }` );
			}
		}
		wpCli( `plugin activate ${ PLUGIN }` );
	} );

	async function setMode( requestUtils: { rest: ( o: object ) => Promise< unknown > }, to: string ) {
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: to } } );
	}

	wpTest.describe( 'WooCommerce Coming soon', () => {
		wpTest.skip( ! wooOn, 'needs WOOCOMMERCE=on' );
		wpTest.beforeEach( () => {
			wpCli( 'option update woocommerce_store_pages_only no' );
		} );

		wpTest( 'ours wins when both are on (flow 7)', async ( { requestUtils, browser, baseURL } ) => {
			wpCli( 'option update woocommerce_coming_soon yes' );
			await setMode( requestUtils, 'maintenance' );
			const response = await visitor( browser, baseURL!, '/' );
			expect( response.status() ).toBe( 503 );
			expect( await response.text() ).toContain( MARKER );
			expect( response.headers()[ 'retry-after' ] ).toBeTruthy();
			expect( response.headers()[ 'cache-control' ] ).toContain( 'no-store' );
		} );

		wpTest( 'ours live leaves WooCommerce alone', async ( { requestUtils, browser, baseURL } ) => {
			wpCli( 'option update woocommerce_coming_soon yes' );
			await setMode( requestUtils, 'live' );
			const response = await visitor( browser, baseURL!, '/' );
			expect( await response.text() ).not.toContain( MARKER );
			expect( wpCli( 'option get woocommerce_coming_soon' ).trim() ).toBe( 'yes' );
			// WooCommerce answers as it does without us.
			const withUs = response.status();
			wpCli( `plugin deactivate ${ PLUGIN }` );
			const without = await visitor( browser, baseURL!, '/' );
			expect( withUs ).toBe( without.status() );
		} );

		wpTest( 'ours Coming soon with WooCommerce off is a 200 noindex page', async ( { requestUtils, browser, baseURL } ) => {
			wpCli( 'option update woocommerce_coming_soon no' );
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
				wpTest.skip( ! slug, 'no classic theme in the image' );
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

	wpTest.describe( 'Elementor', () => {
		wpTest.skip( elementorStatus === '', 'Elementor is not in the image' );

		wpTest( 'visitors get our page, an administrator gets the site', async ( { requestUtils, browser, baseURL, page } ) => {
			wpCli( 'plugin activate elementor' );
			try {
				await setMode( requestUtils, 'maintenance' );
				const response = await visitor( browser, baseURL!, '/' );
				expect( response.status() ).toBe( 503 );
				expect( await response.text() ).toContain( MARKER );
				const admin = await page.goto( '/' );
				expect( admin?.status() ).toBe( 200 );
				expect( await admin?.text() ).not.toContain( MARKER );
			} finally {
				if ( elementorStatus !== 'active' ) {
					wpCli( 'plugin deactivate elementor' );
				}
			}
		} );
	} );
} );

