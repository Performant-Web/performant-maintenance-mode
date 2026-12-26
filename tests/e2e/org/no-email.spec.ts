import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, wpCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3): SPEC names no email, so the main flow, saving the page's fields,
// switching on and off, replacing the private link and the CLI status make no wp_mail() call.
// tests/e2e/fixtures/mail-logger.php short-circuits and logs every call.
const MODE_FORM = '#perfmaint-mode-form .perfmaint-status';

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => mailLogger( 'on' ) );

	test.afterAll( async ( { requestUtils, baseURL } ) => {
		mailLogger( 'off' );
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: 'live' } } );
		await requestUtils.deleteAllPages();
		const home = await fetch( new URL( '/', baseURL ).href, { redirect: 'manual' } );
		expect( home.status ).toBe( 200 );
	} );

	test( 'no wp_mail() call anywhere in the flow', async ( { browser, page, admin, editor, requestUtils } ) => {
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		await page.goto( OUR_SCREEN ?? '/wp-admin/options-general.php?page=performant-maintenance-mode' );

		await page.locator( '#perfmaint-heading' ).fill( 'Back soon' );
		await page.locator( '#perfmaint-page-form button[type="submit"]' ).click();
		await expect( page.locator( '#perfmaint-page-form .perfmaint-status' ) ).toHaveText( 'Saved.' );

		for ( const mode of [ /^Maintenance/, /^Live/ ] ) {
			await page.getByRole( 'radio', { name: mode } ).check();
			await page.getByRole( 'button', { name: 'Save mode' } ).click();
			await expect( page.locator( MODE_FORM ) ).toHaveText( 'Saved.' );
			// The automatic visitor check runs after the save.
			await expect( page.locator( '#perfmaint-check' ) ).toContainText( 'Checked just now.' );
		}

		page.once( 'dialog', ( dialog ) => void dialog.accept() );
		const before = await page.locator( '#perfmaint-link' ).inputValue();
		await page.locator( '#perfmaint-replace' ).click();
		await expect( page.locator( '#perfmaint-link' ) ).not.toHaveValue( before );

		wpCli( 'performant-maintenance status' );

		expect( mailCalls(), 'wp_mail() calls (SPEC names no email)' ).toEqual( [] );
	} );
} );
