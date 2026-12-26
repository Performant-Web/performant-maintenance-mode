import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, germanStrings, ourLogLines, readDebugLog, wpCli } from '../utils/debug-log';
import { OUR_SCREEN } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3): in a non-English locale, our screen and the visitor page load
// without a _load_textdomain_just_in_time notice or any other notice from our files, and our strings come
// out translated. No language pack is downloaded (SPEC §6.3, §13): tests/e2e/fixtures/gettext-de.php
// translates two strings of ours through the gettext filter.
const DEFAULT_TEXT_DE = 'Wir führen gerade Wartungsarbeiten durch. Bitte schauen Sie bald wieder vorbei.';

test.describe( 'Org pain suite: text domain', () => {
	let locale = 'en_US';

	test.beforeAll( () => {
		const found = wpCli( 'option get WPLANG' ).trim();
		locale = found || 'en_US';
		wpCli( 'option update WPLANG de_DE' );
		germanStrings( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		germanStrings( 'off' );
		wpCli( locale === 'en_US' ? 'option delete WPLANG' : `option update WPLANG ${ locale }` );
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: 'live' } } );
	} );

	test( 'our screen and the visitor page load translated, with no early text-domain notice', async ( { page, browser, requestUtils, baseURL } ) => {
		clearDebugLog();

		const response = await page.goto( OUR_SCREEN ?? '/wp-admin/options-general.php?page=performant-maintenance-mode' );
		expect( response?.status(), 'our screen loads' ).toBe( 200 );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Wartungsmodus' } ) ).toBeVisible();

		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: 'maintenance' } } );
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitorPage = await visitor.newPage();
		const home = await visitorPage.goto( new URL( '/', baseURL ).href );
		expect( home?.status(), 'the visitor page answers 503' ).toBe( 503 );
		expect( await home?.text() ).toContain( DEFAULT_TEXT_DE.replace( /&/g, '&amp;' ) );
		await visitor.close();

		const log = readDebugLog();
		expect( log, 'no text-domain notice at all' ).not.toContain( '_load_textdomain_just_in_time' );
		expect( ourLogLines( log ), 'debug.log lines from our files' ).toEqual( [] );
	} );
} );
