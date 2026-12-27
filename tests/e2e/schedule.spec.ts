import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The schedule's main flow (SPEC §8 flow 9, F11): the screen's state line and what a signed-out
// visitor gets before, inside and after the window.
const FORM = '#perfmaint-schedule-form';

// A datetime-local value, in the browser's clock, an offset from now (the site and browser share a zone in the dev stack).
function local( hours: number ): string {
	const d = new Date( Date.now() + hours * 3600_000 );
	const p = ( n: number ) => String( n ).padStart( 2, '0' );
	return `${ d.getFullYear() }-${ p( d.getMonth() + 1 ) }-${ p( d.getDate() ) }T${ p( d.getHours() ) }:${ p( d.getMinutes() ) }`;
}

test.describe( 'schedule', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-maintenance/v1/settings',
			data: { window_start: '', window_end: '' },
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-maintenance/v1/mode',
			data: { mode: 'live' },
		} );
	} );

	test( 'waiting, showing and a refused window', async ( { page, browser, admin } ) => {
		await admin.visitAdminPage( 'options-general.php', 'page=performant-maintenance-mode' );
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const home = new URL( '/', page.url() ).href;
		const get = async () => visitor.request.get( home, { maxRedirects: 0 } );

		await page.getByRole( 'radio', { name: /^Maintenance/ } ).check();
		await page.getByRole( 'button', { name: 'Save mode' } ).click();
		await expect( page.locator( '#perfmaint-mode-form .perfmaint-status' ) ).toHaveText( 'Saved.' );

		// A start in the future: waiting, and the visitor gets the site.
		await page.getByLabel( 'Page on from' ).fill( local( 2 ) );
		await page.getByLabel( 'Page on until' ).fill( '' );
		await page.getByRole( 'button', { name: 'Save schedule' } ).click();
		await expect( page.locator( '#perfmaint-schedule-state' ) ).toContainText( 'Waiting' );
		expect( ( await get() ).status() ).toBe( 200 );

		// Started an hour ago, ends in an hour: 503 with the expected-back line.
		await page.getByLabel( 'Page on from' ).fill( local( -1 ) );
		await page.getByLabel( 'Page on until' ).fill( local( 1 ) );
		await page.getByRole( 'button', { name: 'Save schedule' } ).click();
		await expect( page.locator( '#perfmaint-schedule-state' ) ).toContainText( 'Showing until' );
		const shown = await get();
		expect( shown.status() ).toBe( 503 );
		expect( await shown.text() ).toContain( 'Expected back' );

		// An end before the start: refused, and the end field is marked.
		await page.getByLabel( 'Page on until' ).fill( local( -3 ) );
		await page.getByRole( 'button', { name: 'Save schedule' } ).click();
		await expect( page.getByLabel( 'Page on until' ) ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( page.locator( `${ FORM } .perfmaint-status` ) ).toContainText( 'The end must be after the start.' );

		await visitor.close();
	} );
} );
