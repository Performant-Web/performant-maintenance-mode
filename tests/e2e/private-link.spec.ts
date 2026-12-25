import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The private link's main flow (SPEC §8 flow 4, F4, §13; the agency job in SPEC §2): a signed-out visitor
// opens the link and browses on with one cookie; the owner replaces the link on the screen, and the old
// link and cookie stop working. The cookie's real Set-Cookie header is checked, not a test-only flag.
const MARKER = '<meta name="perfmaint-page"';
const COOKIE = 'perfmaint_pass';
const DAY_MS = 24 * 60 * 60 * 1000;

test.describe( 'private link', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-maintenance/v1/mode',
			data: { mode: 'maintenance' },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		// Leave the site live even if a step failed, so the other specs start live.
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-maintenance/v1/mode',
			data: { mode: 'live' },
		} );
	} );

	test( 'the link opens the site with one cookie, and replacing it shuts out the old link and cookie', async ( { page, browser, admin, requestUtils } ) => {
		const settings = await requestUtils.rest( { method: 'GET', path: '/performant-maintenance/v1/settings' } );
		const oldLink: string = settings.link;

		// A signed-out visitor follows the link: the real site, not our page.
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitorPage = await visitor.newPage();

		const opened = await visitorPage.goto( oldLink );
		expect( opened?.status() ).toBe( 200 );
		expect( await opened?.text() ).not.toContain( MARKER );

		// The cookie: the token, HttpOnly, SameSite=Lax, and 7 days from the server's clock (its date header).
		const cookies = await visitor.cookies();
		const cookie = cookies.find( ( c ) => c.name === COOKIE );
		expect( cookie, 'the bypass cookie is set' ).toBeDefined();
		expect( cookie?.httpOnly ).toBe( true );
		expect( cookie?.sameSite ).toBe( 'Lax' );
		const serverNow = Date.parse( opened?.headers()[ 'date' ] ?? '' );
		expect( Number.isNaN( serverNow ) ).toBe( false );
		const remaining = ( ( cookie?.expires ?? 0 ) * 1000 - serverNow ) / DAY_MS;
		expect( remaining ).toBeGreaterThan( 6.9 );
		expect( remaining ).toBeLessThan( 7.1 );

		// Browsing on with the cookie: the home page is the real site too.
		const home = await visitorPage.goto( '/' );
		expect( home?.status() ).toBe( 200 );
		expect( await home?.text() ).not.toContain( MARKER );

		// The owner replaces the link on the screen (SPEC §9 Admin), confirming the dialog.
		await admin.visitAdminPage( 'options-general.php', 'page=performant-maintenance-mode' );
		const linkField = page.locator( '#perfmaint-link' );
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.locator( '#perfmaint-replace' ).click();
		await expect( linkField ).not.toHaveValue( oldLink );
		const newLink = await linkField.inputValue();

		// The cookie holder is shut out: the home page is our maintenance page again.
		const shutOut = await visitorPage.goto( '/' );
		expect( shutOut?.status() ).toBe( 503 );
		expect( await shutOut?.text() ).toContain( MARKER );

		// The old link, from a fresh signed-out visitor, is shut out too.
		const stranger = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const strangerPage = await stranger.newPage();
		const oldResponse = await strangerPage.goto( oldLink );
		expect( oldResponse?.status() ).toBe( 503 );
		expect( await oldResponse?.text() ).toContain( MARKER );
		await stranger.close();

		// The new link opens the site.
		const fresh = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const freshPage = await fresh.newPage();
		const newResponse = await freshPage.goto( newLink );
		expect( newResponse?.status() ).toBe( 200 );
		expect( await newResponse?.text() ).not.toContain( MARKER );
		await fresh.close();

		await visitor.close();
	} );
} );
