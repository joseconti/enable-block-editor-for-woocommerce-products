// @ts-check
const { test, expect } = require( '@playwright/test' );
const {
	SKU_VARIABLE,
	login,
	gotoProductEditBySku,
	openVariationsTab,
	pressUpdate,
} = require( './helpers' );

/**
 * Idempotency (BUILD-SPEC §7): pressing "Update" without editing any variation must
 * not fire WooCommerce's variation-save AJAX and must not raise console errors.
 */
test( 'saving with no dirty variations triggers no spurious AJAX or errors', async ( { page } ) => {
	const consoleErrors = [];
	page.on( 'pageerror', ( err ) => consoleErrors.push( String( err ) ) );

	let variationSaveCalls = 0;
	page.on( 'request', ( req ) => {
		if ( req.method() === 'POST' && req.url().includes( 'admin-ajax.php' ) ) {
			const body = req.postData() || '';
			if ( body.includes( 'action=woocommerce_save_variations' ) ) {
				variationSaveCalls++;
			}
		}
	} );

	await login( page );
	await gotoProductEditBySku( page, SKU_VARIABLE );
	await openVariationsTab( page );

	// No edits: rows are loaded but clean.
	await expect( page.locator( '.variation-needs-update' ) ).toHaveCount( 0 );

	await pressUpdate( page );

	expect( variationSaveCalls ).toBe( 0 );
	expect( consoleErrors ).toEqual( [] );
} );
