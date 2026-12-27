import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The main flow (P1): change the heading, save the page, switch to Maintenance; a visitor gets a 503 with it.
test( 'edit the page and switch maintenance on', async ( { page, browser, admin }, testInfo ) => {
	const heading = `Back soon ${ testInfo.workerIndex }-${ testInfo.repeatEachIndex }-${ testInfo.retry }`;
	await admin.visitAdminPage( 'options-general.php', 'page=performant-maintenance-mode' );

	await page.getByLabel( 'Heading' ).fill( heading );
	await page.getByRole( 'button', { name: 'Save page' } ).click();
	await expect( page.locator( '#perfmaint-page-form .perfmaint-status' ) ).toHaveText( 'Saved.' );

	await page.getByRole( 'radio', { name: /^Maintenance/ } ).check();
	await page.getByRole( 'button', { name: 'Save mode' } ).click();
	await expect( page.locator( '#perfmaint-mode-form .perfmaint-status' ) ).toHaveText( 'Saved.' );

	const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const response = await ( await visitor.newPage() ).goto( new URL( '/', page.url() ).href );
	expect( response?.status() ).toBe( 503 );
	expect( await response?.text() ).toContain( heading );
	await visitor.close();

	// Leave the site live for the other specs.
	await page.getByRole( 'radio', { name: /^Live/ } ).check();
	await page.getByRole( 'button', { name: 'Save mode' } ).click();
	await expect( page.locator( '#perfmaint-mode-form .perfmaint-status' ) ).toHaveText( 'Saved.' );
} );
