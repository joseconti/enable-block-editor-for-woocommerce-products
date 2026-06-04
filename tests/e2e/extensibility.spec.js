// @ts-check
const { test, expect } = require( '@playwright/test' );
const {
	SKU_SIMPLE,
	login,
	gotoProductEditBySku,
	pressUpdate,
} = require( './helpers' );

/**
 * Extensibility (BUILD-SPEC §7): a saver registered through the low-level
 * `gfwcp.productSavers` JS filter is invoked on the Gutenberg save cycle.
 */
test( 'a saver added via the gfwcp.productSavers filter is invoked on Update', async ( { page } ) => {
	await login( page );
	await gotoProductEditBySku( page, SKU_SIMPLE );

	// Register a dummy saver that flips a window flag when run.
	await page.evaluate( () => {
		window.__gfwcpDummyRan = false;
		window.wp.hooks.addFilter(
			'gfwcp.productSavers',
			'gfwcp-tests/dummy',
			function ( savers ) {
				savers.push( function () {
					window.__gfwcpDummyRan = true;
					return true;
				} );
				return savers;
			}
		);
	} );

	await pressUpdate( page );

	await expect.poll( () => page.evaluate( () => window.__gfwcpDummyRan === true ) ).toBe( true );
} );
