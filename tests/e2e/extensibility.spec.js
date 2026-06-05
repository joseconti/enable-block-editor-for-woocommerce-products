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
 * `ebefwcp.productSavers` JS filter is invoked on the Gutenberg save cycle.
 */
test( 'a saver added via the ebefwcp.productSavers filter is invoked on Update', async ( { page } ) => {
	await login( page );
	await gotoProductEditBySku( page, SKU_SIMPLE );

	// Register a dummy saver that flips a window flag when run.
	await page.evaluate( () => {
		window.__ebefwcpDummyRan = false;
		window.wp.hooks.addFilter(
			'ebefwcp.productSavers',
			'ebefwcp-tests/dummy',
			function ( savers ) {
				savers.push( function () {
					window.__ebefwcpDummyRan = true;
					return true;
				} );
				return savers;
			}
		);
	} );

	await pressUpdate( page );

	await expect.poll( () => page.evaluate( () => window.__ebefwcpDummyRan === true ) ).toBe( true );
} );
