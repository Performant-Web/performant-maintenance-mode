import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The switch's main flow (SPEC §8 flows 1 to 3, F1, F2; pain P3): what a signed-out visitor really gets
// on the home page and on one post, in each mode. Our page is recognised by its marker meta tag.
const MARKER = '<meta name="perfmaint-page"';
const MODE_FORM = '#perfmaint-mode-form .perfmaint-status';

test.describe( 'switch', () => {
	let post: { id: number; link: string };

	test.beforeAll( async ( { requestUtils } ) => {
		post = await requestUtils.createPost( { title: 'Switch spec post', status: 'publish' } );
		// A fixed Retry-After, so the expected header does not depend on an earlier spec.
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-maintenance/v1/settings',
			data: { retry_after_hours: 1 },
		} );
	} );

	test.afterAll( async ( { requestUtils, baseURL } ) => {
		// Leave the site live even if a step failed, so the other specs start live.
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-maintenance/v1/mode',
			data: { mode: 'live' },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ post.id }`,
			params: { force: true },
		} );
		const home = await fetch( new URL( '/', baseURL ).href, { redirect: 'manual' } );
		expect( home.status ).toBe( 200 );
	} );

	test( 'a signed-out visitor gets the right answer in each mode', async ( { page, browser, admin } ) => {
		await admin.visitAdminPage( 'options-general.php', 'page=performant-maintenance-mode' );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitorPage = await visitor.newPage();
		const home = new URL( '/', page.url() ).href;
		const postUrl = post.link;

		// Maintenance: 503 with Retry-After and no caching, on the home page and the post.
		await page.getByRole( 'radio', { name: /^Maintenance/ } ).check();
		await page.getByRole( 'button', { name: 'Save mode' } ).click();
		await expect( page.locator( MODE_FORM ) ).toHaveText( 'Saved.' );

		for ( const url of [ home, postUrl ] ) {
			const response = await visitorPage.goto( url );
			expect( response?.status() ).toBe( 503 );
			expect( response?.headers()[ 'retry-after' ] ).toBe( '3600' );
			expect( response?.headers()[ 'cache-control' ] ).toContain( 'no-store' );
			expect( await response?.text() ).toContain( MARKER );
		}

		// Coming soon: a normal 200 page that search engines are asked not to index.
		await page.getByRole( 'radio', { name: /^Coming soon/ } ).check();
		await page.getByRole( 'button', { name: 'Save mode' } ).click();
		await expect( page.locator( MODE_FORM ) ).toHaveText( 'Saved.' );

		for ( const url of [ home, postUrl ] ) {
			const response = await visitorPage.goto( url );
			expect( response?.status() ).toBe( 200 );
			expect( response?.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
			expect( await response?.text() ).toContain( MARKER );
		}

		// Live: the site itself, with no page of ours.
		await page.getByRole( 'radio', { name: /^Live/ } ).check();
		await page.getByRole( 'button', { name: 'Save mode' } ).click();
		await expect( page.locator( MODE_FORM ) ).toHaveText( 'Saved.' );

		for ( const url of [ home, postUrl ] ) {
			const response = await visitorPage.goto( url );
			expect( response?.status() ).toBe( 200 );
			expect( await response?.text() ).not.toContain( MARKER );
		}

		await visitor.close();
	} );
} );
