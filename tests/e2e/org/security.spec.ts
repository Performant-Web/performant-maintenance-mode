import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from '../utils/login';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { wpCli } from '../utils/debug-log';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [
	'/performant-maintenance/v1',
	'/performant-maintenance/v1/mode',
	'/performant-maintenance/v1/check',
	'/performant-maintenance/v1/token',
	'/performant-maintenance/v1/settings',
];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [ 'admin_post_perfmaint_preview' ];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'the REST routes and the preview refuse anonymous users and subscribers, and a wrong nonce', async ( { page, browser, requestUtils } ) => {
		const origin = new URL( page.url() === 'about:blank' ? ( process.env.WP_BASE_URL ?? 'http://localhost:8889' ) : page.url() ).origin;
		const routes = [
			[ 'POST', '/mode', { mode: 'maintenance' } ],
			[ 'POST', '/check', {} ],
				[ 'POST', '/token', {} ],
			[ 'POST', '/settings', { heading: 'Hacked' } ],
			[ 'GET', '/settings', undefined ],
		] as const;
		const api = ( path: string ) => `${ origin }/?rest_route=/performant-maintenance/v1${ path }`;
		const preview = `${ origin }/wp-admin/admin-post.php?action=perfmaint_preview`;
		// A refused /check must neither run the loopback nor store a result.
		const lastCheckBefore = wpCli( 'option get perfmaint_last_check --format=json' );

		// Anonymous.
		const anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		for ( const [ method, path, data ] of routes ) {
			const response = await anonymous.request.fetch( api( path ), { method, data } );
			expect( response.status(), `anonymous ${ method } ${ path }` ).toBe( 401 );
		}
		expect( ( await anonymous.request.get( preview, { maxRedirects: 0 } ) ).status(), 'anonymous preview' ).not.toBe( 200 );
		await anonymous.close();

		// A subscriber with their own valid nonce.
		const login = `sub${ Date.now() }`;
		await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'Sub-pass-1!', roles: [ 'subscriber' ] } );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const subPage = await context.newPage();
		await submitLoginForm( subPage, login, 'Sub-pass-1!' );
		const nonce = await ( await context.request.get( `${ origin }/wp-admin/admin-ajax.php?action=rest-nonce` ) ).text();
		for ( const [ method, path, data ] of routes ) {
			const response = await context.request.fetch( api( path ), { method, data, headers: { 'X-WP-Nonce': nonce } } );
			expect( response.status(), `subscriber ${ method } ${ path }` ).toBe( 403 );
		}
		const own = await ( await context.request.get( `${ origin }/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=perfmaint_preview` ) ).json();
		expect( ( await context.request.get( `${ preview }&_wpnonce=${ own.nonce }` ) ).status(), 'subscriber preview' ).toBe( 403 );
		await context.close();

		// The administrator with a wrong nonce.
		const wrong = await page.request.fetch( api( '/mode' ), { method: 'POST', data: { mode: 'maintenance' }, headers: { 'X-WP-Nonce': 'wrong' } } );
		expect( wrong.status(), 'administrator with a wrong REST nonce' ).toBe( 403 );
		expect( ( await page.request.get( `${ preview }&_wpnonce=wrong` ) ).status(), 'administrator, wrong preview nonce' ).toBe( 403 );

		expect( wpCli( 'option get perfmaint_last_check --format=json' ), 'refused /check changes no state' ).toBe( lastCheckBefore );
	} );
} );
