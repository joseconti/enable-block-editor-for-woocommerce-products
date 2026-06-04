// @ts-check
const { test, expect } = require( '@playwright/test' );
const {
	SKU_VARIABLE,
	login,
	gotoProductEditBySku,
	openVariationsTab,
	expandFirstVariation,
	setFirstVariationPrice,
} = require( './helpers' );

/**
 * Guard / smoke (BUILD-SPEC §6 risk #5): the bundled WooCommerce adapter couples to
 * internal, non-contractual selectors. If a WooCommerce update renames them, this test
 * fails first and signals the drift before users are affected.
 */
test( 'WooCommerce variation save selectors still exist when editing a variation', async ( { page } ) => {
	await login( page );
	await gotoProductEditBySku( page, SKU_VARIABLE );
	await openVariationsTab( page );
	await expandFirstVariation( page );

	// Editing marks the row dirty: `.variation-needs-update` must appear.
	await setFirstVariationPrice( page, '21.00' );
	await expect( page.locator( '#variable_product_options .woocommerce_variations .variation-needs-update' ) ).toHaveCount( 1 );

	// The native save button the bundled adapter clicks must exist.
	await expect( page.locator( 'button.save-variation-changes' ) ).toHaveCount( 1 );
} );
