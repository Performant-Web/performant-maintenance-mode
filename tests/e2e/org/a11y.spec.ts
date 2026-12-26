import type { Browser, Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from '../utils/main-flow';

// Org pain suite, accessibility (QUALITY §3, SPEC §12 "keyboard only and axe in light and dark"): axe-core
// on Settings → Maintenance Mode and on the visitor page, failing on any violation of impact serious or
// critical. Moderate and minor ones are attached to the test's report, not failed on.
//
// axe-core is injected from node_modules (the dev image's copy, which CI's dev-check uses too), not through
// @axe-core/playwright: calling axe.run() ourselves is all the wrapper would do here.
//
// On the admin screen only #wpbody-content is checked: core's chrome around it (admin bar, menu, footer)
// is not ours to fix. The visitor page is all ours, so the whole document is checked, in light and in dark
// (SPEC F3: it follows the visitor's setting), and once more with both colours chosen.
const SCREEN = OUR_SCREEN ?? '/wp-admin/options-general.php?page=performant-maintenance-mode';
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const MODE_STATUS = '#perfmaint-mode-form .perfmaint-status';

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

async function axeViolations( page: Page, include: string[] | null ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors } ) => {
		const context = selectors ? { include: selectors.map( ( s: string ) => [ s ] ) } : document;
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( context, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include } );
}

async function expectAccessible( page: Page, name: string, include: string[] | null ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

/** The visitor page, signed out, in the given colour scheme. */
async function checkVisitorPage( browser: Browser, baseURL: string | undefined, scheme: 'light' | 'dark', name: string ): Promise< void > {
	const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] }, colorScheme: scheme } );
	const page = await visitor.newPage();
	const response = await page.goto( new URL( '/', baseURL ).href );
	expect( response?.status(), 'the visitor page answers 503' ).toBe( 503 );
	await expect( page.locator( 'meta[name="perfmaint-page"]' ) ).toBeAttached();
	await expectAccessible( page, name, null );
	await visitor.close();
}

/** Whether the focused element shows a visible focus indicator (an outline or a focus ring shadow). */
async function expectVisibleFocus( page: Page ): Promise< void > {
	const focus = await page.evaluate( () => {
		const el = document.activeElement as HTMLElement | null;
		if ( ! el ) {
			return { visible: false, outline: '', shadow: '' };
		}
		const style = getComputedStyle( el );
		return { visible: el.matches( ':focus-visible' ), outline: style.outlineStyle, shadow: style.boxShadow };
	} );
	expect( focus.visible, 'the focused control matches :focus-visible' ).toBe( true );
	expect( focus.outline !== 'none' || focus.shadow !== 'none', `a focus indicator is drawn (outline ${ focus.outline }, box-shadow ${ focus.shadow })` ).toBe( true );
}

/** Press Tab until the locator has focus, as a keyboard user would. */
async function tabTo( page: Page, target: ReturnType< Page[ 'locator' ] > ): Promise< void > {
	for ( let i = 0; i < 150; i++ ) {
		if ( await target.evaluate( ( el ) => el === document.activeElement ) ) {
			return;
		}
		await page.keyboard.press( 'Tab' );
	}
	await expect( target ).toBeFocused();
}

test.describe( 'Org pain suite: accessibility', () => {
	test.afterAll( async ( { requestUtils, baseURL } ) => {
		// Leave the site as the other specs expect it: live, with the default colours.
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/settings', data: { background_color: '', accent_color: '' } } );
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: 'live' } } );
		const home = await fetch( new URL( '/', baseURL ).href, { redirect: 'manual' } );
		expect( home.status ).toBe( 200 );
	} );

	test( 'Settings → Maintenance Mode', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Maintenance Mode' } ) ).toBeVisible();
		await expectAccessible( page, 'settings-screen', [ '#wpbody-content' ] );
	} );

	test( 'the visitor page in light and in dark, with the default colours and with both chosen', async ( { browser, baseURL, requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/settings', data: { background_color: '', accent_color: '' } } );
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: 'maintenance' } } );
		await checkVisitorPage( browser, baseURL, 'light', 'page-light' );
		await checkVisitorPage( browser, baseURL, 'dark', 'page-dark' );

		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/settings', data: { background_color: '#ffffff', accent_color: '#0000ee' } } );
		await checkVisitorPage( browser, baseURL, 'light', 'page-colours-light' );
		await checkVisitorPage( browser, baseURL, 'dark', 'page-colours-dark' );
	} );

	test( 'keyboard only: switch to Maintenance and back to Live', async ( { page, requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: 'live' } } );
		await page.goto( SCREEN );

		const live = page.getByRole( 'radio', { name: /^Live/ } );
		const maintenance = page.getByRole( 'radio', { name: /^Maintenance/ } );
		const save = page.getByRole( 'button', { name: 'Save mode' } );

		// Tab enters the radio group on the checked radio; the arrow key moves to and selects the next one.
		await tabTo( page, live );
		await expectVisibleFocus( page );
		await page.keyboard.press( 'ArrowDown' );
		await expect( maintenance ).toBeFocused();
		await expect( maintenance ).toBeChecked();
		await expectVisibleFocus( page );

		await page.keyboard.press( 'Tab' );
		await expect( save ).toBeFocused();
		await expectVisibleFocus( page );
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( MODE_STATUS ) ).toHaveText( 'Saved.' );
		await expect( save ).toBeEnabled();

		// And back: focus stays on the button through the save, so Shift+Tab returns to the group, on Maintenance now.
		await expect( save ).toBeFocused();
		await page.keyboard.press( 'Shift+Tab' );
		await expect( maintenance ).toBeFocused();
		await page.keyboard.press( 'ArrowUp' );
		await expect( live ).toBeFocused();
		await expect( live ).toBeChecked();
		await expectVisibleFocus( page );

		await page.keyboard.press( 'Tab' );
		await expect( save ).toBeFocused();
		await expectVisibleFocus( page );
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( MODE_STATUS ) ).toHaveText( 'Saved.' );
		await expect( save ).toBeEnabled();

		await page.reload();
		await expect( live ).toBeChecked();
	} );
} );
