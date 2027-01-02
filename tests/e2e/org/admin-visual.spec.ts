import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { rtlFixture, wpCli } from '../utils/debug-log';
import { OUR_SCREEN } from '../utils/main-flow';

// Org pain suite, admin-visual (QUALITY §3): screenshots of our screen, left-to-right and right-to-left.
// The state is fixed so every run looks the same: mode Live, default page fields, no stored check result,
// blogname "Test site", no WooCommerce Coming soon notice, the five core roles only (bin/dev installs WooCommerce
// and Yoast SEO, #121, and their roles stay in the database after they are deactivated, so "Who gets through"
// would list them or not by what ran before). The private link and the diagnostics vary by run: masked.
// So is WordPress's own footer version (#footer-upgrade): "Version 7.2" on a release, "Version 7.3-alpha-<build>" on
// trunk, so the nightly's newest setup (PHP 8.5, WordPress trunk) would never match a baseline made on the most common one.
// Right-to-left uses tests/e2e/fixtures/rtl.php; no language pack is downloaded.
test.describe( 'Org pain suite: admin visual', () => {
	let blogname = '';
	let comingSoon = '';
	let roles = '';
	// PHP for `wp eval`, single-quoted for sh, so it uses double quotes.
	const ROLES_OPTION = '$GLOBALS["wpdb"]->prefix . "user_roles"';

	test.beforeAll( () => {
		blogname = wpCli( 'option get blogname' ).trim();
		comingSoon = wpCli( 'option get woocommerce_coming_soon' ).trim();
		wpCli( 'option update blogname "Test site"' );
		wpCli( 'option delete woocommerce_coming_soon' );
		wpCli( 'option delete perfmaint_settings' );
		wpCli( 'option delete perfmaint_last_check' );
		roles = Buffer.from( wpCli( `eval 'echo wp_json_encode( get_option( ${ ROLES_OPTION } ) );'` ).trim() ).toString( 'base64' );
		wpCli( `eval 'foreach ( array_keys( wp_roles()->roles ) as $r ) { if ( ! in_array( $r, array( "administrator", "editor", "author", "contributor", "subscriber" ), true ) ) { remove_role( $r ); } }'` );
	} );

	test.afterAll( () => {
		rtlFixture( 'off' );
		if ( roles ) {
			wpCli( `eval 'update_option( ${ ROLES_OPTION }, json_decode( base64_decode( "${ roles }" ), true ) );'` );
		}
		wpCli( `option update blogname "${ blogname }"` );
		if ( comingSoon ) {
			wpCli( `option update woocommerce_coming_soon ${ comingSoon }` );
		}
	} );

	test( 'Settings → Maintenance Mode, left-to-right then right-to-left', async ( { page, requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: '/performant-maintenance/v1/mode', data: { mode: 'live' } } );
		const screen = OUR_SCREEN ?? '/wp-admin/options-general.php?page=performant-maintenance-mode';
		const masks = [ page.locator( '#perfmaint-link' ), page.locator( '#perfmaint-diagnostics' ), page.locator( '#footer-upgrade' ) ];

		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( screen );
		await expect( page.locator( 'html' ) ).not.toHaveAttribute( 'dir', 'rtl' );
		await expect( page ).toHaveScreenshot( 'settings-ltr.png', { fullPage: true, mask: masks } );

		rtlFixture( 'on' );
		await page.goto( screen );
		await expect( page.locator( 'html[dir="rtl"]' ) ).toHaveCount( 1 );
		await expect( page ).toHaveScreenshot( 'settings-rtl.png', { fullPage: true, mask: masks } );
	} );
} );
