import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The sign-in form's main flow (SPEC §8 flow 8, F10): the owner turns the form on on the screen; a signed-out
// visitor sees it on the page, the browser asks only this site, and signing in lands on the home page signed in.
const MARKER = '<meta name="perfmaint-page"';
const SETTINGS = '/performant-maintenance/v1/settings';
const MODE = '/performant-maintenance/v1/mode';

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
} );
