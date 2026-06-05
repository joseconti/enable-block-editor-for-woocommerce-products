// @ts-check
const { test, expect } = require( '@playwright/test' );
const {
	SKU_SIMPLE,
	login,
	gotoProductEditBySku,
	pressUpdate,
} = require( './helpers' );

/**
 * Declarative saver API (the generic framework, beyond variations).
 *
 * The demo extension renders a panel with its OWN AJAX save and registers it via
 * `window.ebefwcp.registerSaver({ dirtySelector, buttonSelector })`. Editing the value
 * and pressing "Update" (without clicking the panel's own button) must persist it —
 * proving any third-party tab/meta box with a private AJAX save can opt in generically.
 */
test( 'third-party AJAX panel persists on Update via ebefwcp.registerSaver', async ( { page } ) => {
	const value = 'declarative-saver-works';

	await login( page );
	await gotoProductEditBySku( page, SKU_SIMPLE );

	const input = page.locator( '#ebefwcp_demo_ajax_value' );
	await input.scrollIntoViewIfNeeded();
	await input.fill( value );
	await input.dispatchEvent( 'input' );

	// The panel is now dirty; we do NOT click its own "Save demo value" button.
	await expect( page.locator( '#ebefwcp_demo_panel .ebefwcp-demo-row.ebefwcp-demo-needs-update' ) ).toHaveCount( 1 );

	await pressUpdate( page, { waitGone: '#ebefwcp_demo_panel .ebefwcp-demo-row.ebefwcp-demo-needs-update' } );

	await gotoProductEditBySku( page, SKU_SIMPLE );
	await expect( page.locator( '#ebefwcp_demo_ajax_value' ) ).toHaveValue( value );
} );
