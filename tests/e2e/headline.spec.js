// @ts-check
const { test, expect } = require( '@playwright/test' );
const {
	SKU_VARIABLE,
	login,
	gotoProductEditBySku,
	openVariationsTab,
	expandFirstVariation,
	setFirstVariationPrice,
	firstVariationPriceInput,
	pressUpdate,
} = require( './helpers' );

/**
 * Headline acceptance test (BUILD-SPEC §7/§9).
 *
 * Edit a variation's price in Gutenberg, press "Update" (NOT the variations panel
 * "Save changes" button), reload, and assert the price persisted.
 *
 * The new price is always chosen to differ from the currently stored one, so the
 * assertion truly proves persistence (no false pass from a leftover value):
 *
 * - RED baseline:  run with the bridge disabled -> the price does NOT persist.
 * - GREEN:         run with the bridge enabled  -> the price persists.
 */
test( 'variation price persists on Update, without clicking Save changes', async ( { page } ) => {
	await login( page );

	await gotoProductEditBySku( page, SKU_VARIABLE );
	await openVariationsTab( page );
	await expandFirstVariation( page );

	// Pick a new price guaranteed to differ from the stored one.
	const oldPrice = await firstVariationPriceInput( page ).inputValue();
	const newPrice = '33.00' === oldPrice ? '24.00' : '33.00';

	await setFirstVariationPrice( page, newPrice );

	// Save via Gutenberg only.
	await pressUpdate( page, { waitGone: '.variation-needs-update' } );

	// Reload and verify persistence.
	await gotoProductEditBySku( page, SKU_VARIABLE );
	await openVariationsTab( page );
	await expandFirstVariation( page );

	await expect( firstVariationPriceInput( page ) ).toHaveValue( newPrice );
} );
