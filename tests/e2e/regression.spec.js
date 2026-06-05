// @ts-check
const { test, expect } = require( '@playwright/test' );
const {
	SKU_SIMPLE,
	login,
	gotoProductEditBySku,
	productDataBox,
	pressUpdate,
} = require( './helpers' );

/**
 * Non-regression (BUILD-SPEC §7): plain product-data fields and standard third-party
 * meta boxes persist on "Update" with NO saver, via WordPress' meta box compat layer.
 */

test( 'simple product regular price persists on Update', async ( { page } ) => {
	const newPrice = '18.25';

	await login( page );
	await gotoProductEditBySku( page, SKU_SIMPLE );

	const box = productDataBox( page );
	await box.scrollIntoViewIfNeeded();
	const priceInput = box.locator( '#_regular_price' );
	await priceInput.fill( newPrice );

	await pressUpdate( page );

	await gotoProductEditBySku( page, SKU_SIMPLE );
	await expect( productDataBox( page ).locator( '#_regular_price' ) ).toHaveValue( newPrice );
} );

test( 'simple product stock quantity persists on Update', async ( { page } ) => {
	const newStock = '77';

	await login( page );
	await gotoProductEditBySku( page, SKU_SIMPLE );

	const box = productDataBox( page );
	await box.scrollIntoViewIfNeeded();
	await box.locator( '.inventory_options a, li.inventory_tab a' ).first().click();
	const stockInput = box.locator( '#_stock' );
	await stockInput.fill( newStock );

	await pressUpdate( page );

	await gotoProductEditBySku( page, SKU_SIMPLE );
	await productDataBox( page ).locator( '.inventory_options a, li.inventory_tab a' ).first().click();
	await expect( productDataBox( page ).locator( '#_stock' ) ).toHaveValue( newStock );
} );

test( 'third-party standard meta box field persists on Update (no saver needed)', async ( { page } ) => {
	const note = 'persisted-via-compat-layer';

	await login( page );
	await gotoProductEditBySku( page, SKU_SIMPLE );

	const noteInput = page.locator( '#ebefwcp_demo_note' );
	await noteInput.scrollIntoViewIfNeeded();
	await noteInput.fill( note );

	await pressUpdate( page );

	await gotoProductEditBySku( page, SKU_SIMPLE );
	await expect( page.locator( '#ebefwcp_demo_note' ) ).toHaveValue( note );
} );
