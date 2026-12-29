import { test, expect, type Browser } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, wpCli } from './utils/debug-log';

// The sign-in form's main flow (SPEC §8 flow 8, F10): the owner turns the form on on the screen; a signed-out
// visitor sees it on the page, the browser asks only this site, and signing in lands on the home page signed in.
const MARKER = '<meta name="perfmaint-page"';
const SETTINGS = '/performant-maintenance/v1/settings';
const MODE = '/performant-maintenance/v1/mode';
// A login-protection plugin that watches wp-login.php (SPEC §15.2, issue #130); bin/dev installs it, never activates it.
const LOGIN_PLUGIN = 'limit-login-attempts-reloaded';
const USER = process.env.WP_USERNAME ?? 'admin';
const PASSWORD = process.env.WP_PASSWORD ?? 'password';

type Attempt = { status: number; error: string };

// One wrong-password sign-in from a signed-out visitor: the form is either our page's or the login screen's.
async function wrongPasswordSignIn( browser: Browser, baseURL: string | undefined, start: string, submit: string ): Promise< Attempt > {
	const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
	try {
		const page = await context.newPage();
		await page.goto( start, { waitUntil: 'load' } );
		await page.getByLabel( 'Username or email address' ).fill( USER );
		await page.getByLabel( 'Password', { exact: true } ).fill( 'not-the-password' );
		const posted = page.waitForResponse( ( r ) => new URL( r.url() ).pathname === '/wp-login.php' && r.request().method() === 'POST' );
		await page.locator( submit ).click();
		const response = await posted;
		await page.waitForLoadState( 'load' );
		return { status: response.status(), error: ( await page.locator( '#login_error' ).textContent() )?.trim() ?? '' };
	} finally {
		await context.close();
	}
}

test.describe( 'sign-in form on the page', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: MODE, data: { mode: 'maintenance' } } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		// Leave the site live and the form off, even if a step failed.
		await requestUtils.rest( { method: 'POST', path: MODE, data: { mode: 'live' } } );
		await requestUtils.rest( { method: 'POST', path: SETTINGS, data: { login_form: false } } );
	} );

	test( 'the owner turns it on, and a visitor signs in through it to the home page', async ( { page, admin, browser, baseURL } ) => {
		await admin.visitAdminPage( 'options-general.php', 'page=performant-maintenance-mode' );
		const toggle = page.locator( '#perfmaint-login_form' );
		await toggle.check();
		const saved = page.waitForResponse( ( r ) => r.url().includes( 'performant-maintenance/v1/settings' ) && r.request().method() === 'POST' );
		await page.locator( '#perfmaint-page-form' ).getByRole( 'button', { name: 'Save page' } ).click();
		expect( ( await saved ).status() ).toBe( 200 );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitorPage = await visitor.newPage();
		const origin = new URL( baseURL ?? 'http://localhost' ).origin;
		const urls: string[] = [];
		visitorPage.on( 'request', ( request ) => urls.push( request.url() ) );

		const response = await visitorPage.goto( '/', { waitUntil: 'load' } );
		expect( response?.status() ).toBe( 503 );
		expect( await response?.text() ).toContain( MARKER );
		const form = visitorPage.locator( 'form.login' );
		await expect( form ).toBeVisible();
		await expect( visitorPage.locator( 'script' ) ).toHaveCount( 0 );

		await visitorPage.getByLabel( 'Username or email address' ).fill( process.env.WP_USERNAME ?? 'admin' );
		await visitorPage.getByLabel( 'Password', { exact: true } ).fill( process.env.WP_PASSWORD ?? 'password' );
		await Promise.all( [
			visitorPage.waitForURL( ( url ) => url.pathname === '/' && url.origin === origin, { waitUntil: 'domcontentloaded' } ),
			form.getByRole( 'button', { name: 'Sign in' } ).click(),
		] );

		// Every request until now, the sign-in post and its redirect included, went to this site.
		for ( const url of urls ) {
			expect( new URL( url ).origin, url ).toBe( origin );
		}

		// Signed in as the administrator, the home page is the real site, not our page.
		const home = await visitorPage.goto( '/' );
		expect( home?.status() ).toBe( 200 );
		expect( await home?.text() ).not.toContain( MARKER );
		await expect( visitorPage.locator( '#wpadminbar' ) ).toBeAttached();
		await visitor.close();
	} );

	test( 'with a login-protection plugin active, our form gets the same outcome as the login screen', async ( { requestUtils, browser, baseURL } ) => {
		const before = wpCli( `plugin get ${ LOGIN_PLUGIN } --field=status --skip-plugins --skip-themes` ).trim();
		expect( before, `${ LOGIN_PLUGIN } is installed (bin/dev installs it)` ).not.toBe( '' );
		console.log( `[login-protection] ${ LOGIN_PLUGIN } ${ wpCli( `plugin get ${ LOGIN_PLUGIN } --field=version --skip-plugins --skip-themes` ).trim() }` );
		wpCli( `plugin activate ${ LOGIN_PLUGIN } --skip-plugins --skip-themes` );
		clearDebugLog();
		try {
			await requestUtils.rest( { method: 'POST', path: SETTINGS, data: { login_form: true } } );

			// Two wrong passwords in total, one per form, stay below the plugin's default lockout.
			const ours = await wrongPasswordSignIn( browser, baseURL, '/', 'form.login button' );
			const loginScreen = await wrongPasswordSignIn( browser, baseURL, '/wp-login.php', '#wp-submit' );
			console.log( `[login-protection] ours ${ JSON.stringify( ours ) } login screen ${ JSON.stringify( loginScreen ) }` );
			expect( ours.error, 'our form shows an error for a wrong password' ).not.toBe( '' );
			expect( ours.status ).toBe( loginScreen.status );
			expect( ours.error ).toBe( loginScreen.error );

			// The right password through our form still lands on the home page, signed in.
			const origin = new URL( baseURL ?? 'http://localhost' ).origin;
			const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			const page = await visitor.newPage();
			await page.goto( '/', { waitUntil: 'load' } );
			await page.getByLabel( 'Username or email address' ).fill( USER );
			await page.getByLabel( 'Password', { exact: true } ).fill( PASSWORD );
			await Promise.all( [
				page.waitForURL( ( url ) => url.pathname === '/' && url.origin === origin, { waitUntil: 'domcontentloaded' } ),
				page.locator( 'form.login button' ).click(),
			] );
			await expect( page.locator( '#wpadminbar' ) ).toBeAttached();
			await visitor.close();

			expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
		} finally {
			if ( before !== 'active' ) {
				wpCli( `plugin deactivate ${ LOGIN_PLUGIN } --skip-plugins --skip-themes` );
			}
			await requestUtils.rest( { method: 'POST', path: SETTINGS, data: { login_form: false } } );
		}
	} );
} );
