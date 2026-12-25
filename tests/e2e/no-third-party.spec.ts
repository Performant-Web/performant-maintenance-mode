import path from 'node:path';
import { test, expect, type Browser } from '@wordpress/e2e-test-utils-playwright';

// P6 and SPEC §6.3 / §10: the page a visitor gets, with every setting that adds a file or a colour turned on,
// asks the browser for nothing but this site's own files. It has no script, and its HTML is at most 10 KB.
// A signed-out visitor's browser is checked, so a request our page makes is seen whatever file made it.
const MAX_HTML_BYTES = 10_240;
const LOGO = path.join( __dirname, 'fixtures', 'logo.png' );
const SETTINGS = '/performant-maintenance/v1/settings';
const MODE = '/performant-maintenance/v1/mode';
const DEFAULTS = { logo_id: 0, background_id: 0, background_color: '', accent_color: '', sign_in_link: false };

/** A signed-out visitor loads the page: its status, its HTML, and every request the browser made for it. */
async function visitorLoads( browser: Browser, url: string ) {
	const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await visitor.newPage();
	const urls: string[] = [];
	page.on( 'request', ( request ) => urls.push( request.url() ) );
	const response = await page.goto( url, { waitUntil: 'load' } );
	const result = { status: response?.status(), html: (await response?.text()) ?? '', urls };
	await visitor.close();
	return result;
}

test.describe( 'no third-party requests from our page', () => {
	let mediaId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		const media = await requestUtils.uploadMedia( LOGO );
		mediaId = media.id;
		await requestUtils.rest( {
			method: 'POST',
			path: SETTINGS,
			data: {
				logo_id: mediaId,
				background_id: mediaId,
				background_color: '#123456',
				accent_color: '#abcdef',
				sign_in_link: true,
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		// Leave the site live and the settings as they were, even if a step failed.
		await requestUtils.rest( { method: 'POST', path: MODE, data: { mode: 'live' } } );
		await requestUtils.rest( { method: 'POST', path: SETTINGS, data: DEFAULTS } );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/media/${ mediaId }`, params: { force: true } } );
	} );

	// Maintenance answers 503; coming soon is a normal 200 page (Response, SPEC F2).
	const modes = [
		{ mode: 'maintenance', status: 503 },
		{ mode: 'coming-soon', status: 200 },
	];
	for ( const { mode, status: expected } of modes ) {
		test( `the ${ mode } page asks only this site, has no script and is at most 10 KB`, async ( { browser, requestUtils, baseURL } ) => {
			await requestUtils.rest( { method: 'POST', path: MODE, data: { mode } } );
			const origin = new URL( baseURL ?? 'http://localhost' ).origin;

			const { status, html, urls } = await visitorLoads( browser, `${ origin }/` );

			expect( status, 'the visitor gets our page' ).toBe( expected );
			expect( html, 'the page has the logo and background set up' ).toContain( 'class="logo"' );
			expect( html, 'the page has the background image set up' ).toContain( 'background-image' );

			const elsewhere = urls.filter( ( url ) => ! url.startsWith( 'data:' ) && new URL( url ).origin !== origin );
			expect( elsewhere, 'requests to another site (P6)' ).toEqual( [] );
			expect( html, 'the page has no script (§6.3)' ).not.toContain( '<script' );
			expect( Buffer.byteLength( html ), 'the HTML is at most 10 KB (§10)' ).toBeLessThanOrEqual( MAX_HTML_BYTES );
		} );
	}
} );
