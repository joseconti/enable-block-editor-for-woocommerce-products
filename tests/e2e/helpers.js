// @ts-check
const { expect } = require( '@playwright/test' );
const fs = require( 'fs' );
const path = require( 'path' );

const ADMIN_USER = 'admin';
const ADMIN_PASS = 'password';

const SKU_VARIABLE = 'EBEFWCP-VAR-001';
const SKU_SIMPLE = 'EBEFWCP-SIMPLE-001';

/**
 * Read the product IDs resolved by global-setup.js.
 *
 * @return {{ variableId: number, simpleId: number }}
 */
function fixtures() {
	return JSON.parse( fs.readFileSync( path.join( __dirname, '.fixtures.json' ), 'utf8' ) );
}

/**
 * Log into wp-admin (no-op if already authenticated).
 *
 * @param {import('@playwright/test').Page} page
 */
async function login( page ) {
	await page.goto( '/wp-login.php' );
	if ( await page.locator( '#user_login' ).count() ) {
		await page.fill( '#user_login', ADMIN_USER );
		await page.fill( '#user_pass', ADMIN_PASS );
		await page.click( '#wp-submit' );
		await page.waitForURL( /wp-admin/ );
	}
}

/**
 * Open a seeded product's edit screen (block editor) by SKU.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} sku
 */
async function gotoProductEditBySku( page, sku ) {
	const ids = fixtures();
	const id = sku === SKU_VARIABLE ? ids.variableId : ids.simpleId;
	await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
	await waitForBlockEditor( page );
}

/**
 * Wait for the block editor to be ready and dismiss the welcome guide if present.
 *
 * @param {import('@playwright/test').Page} page
 */
async function waitForBlockEditor( page ) {
	await page.locator( '.editor-header' ).first().waitFor( { timeout: 30_000 } );

	// Dismiss the "Welcome to the editor" guide modal if present (blocks pointer events).
	const modalClose = page.locator( '.components-modal__frame button[aria-label="Close"]' );
	if ( await modalClose.count() ) {
		await modalClose.first().click().catch( () => {} );
	}

	// On WP 7.0+ the bottom "Meta Boxes" area (where the WooCommerce "Product data" box
	// and third-party meta boxes render) starts collapsed. Expand it if the toggle
	// exists; older WP versions render the area directly, so the guard simply skips.
	const metaToggle = page.getByRole( 'button', { name: 'Meta Boxes', exact: true } );
	if ( await metaToggle.count() ) {
		if ( 'false' === ( await metaToggle.first().getAttribute( 'aria-expanded' ) ) ) {
			// A "Drag to resize" separator overlays the toggle, so a real click is
			// intercepted; a programmatic click expands the area reliably.
			await metaToggle.first().evaluate( ( el ) => el.click() );
		}
	}

	// The WooCommerce "Product data" meta box renders outside the editor iframe.
	await page.locator( '#woocommerce-product-data' ).waitFor( { state: 'visible', timeout: 30_000 } );
}

/**
 * The WooCommerce "Product data" meta box rendered inside the block editor.
 *
 * @param {import('@playwright/test').Page} page
 */
function productDataBox( page ) {
	return page.locator( '#woocommerce-product-data' );
}

/**
 * Open the Variations tab inside the Product data meta box and wait for rows.
 *
 * @param {import('@playwright/test').Page} page
 */
async function openVariationsTab( page ) {
	const box = productDataBox( page );
	await box.scrollIntoViewIfNeeded();
	await box.locator( '.variations_tab a, li.variations_options a' ).first().click();
	await variationRows( page ).first().waitFor( { timeout: 20_000 } );
}

/**
 * Locator for the variation rows.
 *
 * @param {import('@playwright/test').Page} page
 */
function variationRows( page ) {
	return page.locator( '#variable_product_options .woocommerce_variations .woocommerce_variation' );
}

/**
 * Regular-price input of the first variation row.
 *
 * @param {import('@playwright/test').Page} page
 */
function firstVariationPriceInput( page ) {
	return variationRows( page ).first().locator( 'input[name^="variable_regular_price"]' );
}

/**
 * Ensure the first variation row is expanded so its fields are visible.
 *
 * @param {import('@playwright/test').Page} page
 */
async function expandFirstVariation( page ) {
	const firstRow = variationRows( page ).first();
	await firstRow.scrollIntoViewIfNeeded();

	const priceInput = firstVariationPriceInput( page );
	if ( ! ( await priceInput.isVisible().catch( () => false ) ) ) {
		await firstRow.locator( 'h3' ).first().click();
	}
	await priceInput.waitFor( { state: 'visible', timeout: 10_000 } );
}

/**
 * Edit the first variation's regular price and mark the row dirty.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} price
 */
async function setFirstVariationPrice( page, price ) {
	const priceInput = firstVariationPriceInput( page );
	await priceInput.fill( price );
	await priceInput.dispatchEvent( 'change' );
	// WooCommerce marks the edited row as needing an update.
	await expect( page.locator( '.variation-needs-update' ) ).toHaveCount( 1 );
}

/**
 * Press Gutenberg's "Update" button (NOT the variations "Save changes" button).
 *
 * @param {import('@playwright/test').Page} page
 */
async function pressUpdate( page, options = {} ) {
	const { waitGone } = options;

	// Structural selector for the editor's primary save button, so the SAME test works
	// whether the label is "Update" (older WP) or "Save" (WP 7.0+).
	let btn = page.locator( '.editor-header button.editor-post-publish-button__button' );
	if ( ! ( await btn.count() ) ) {
		btn = page.locator( '.editor-header' ).getByRole( 'button', { name: /^(Save|Update)$/ } );
	}

	// Classic meta boxes are submitted via the stable meta-box loader POST; waiting on
	// it is version-robust and confirms standard meta box data was saved.
	const metaBoxSaved = page
		.waitForResponse(
			( r ) => r.url().includes( 'meta-box-loader=1' ) && r.request().method() === 'POST',
			{ timeout: 30_000 }
		)
		.catch( () => null );

	await btn.first().click();

	// If Gutenberg shows the entity-save confirmation panel, confirm it.
	const confirm = page.locator( '.editor-entities-saved-states__save-button' );
	if ( await confirm.count() ) {
		await confirm.first().click().catch( () => {} );
	}

	await metaBoxSaved;

	// A saver re-triggers a native save AFTER the post save; wait for its dirty marker
	// to clear, which only happens once that save's AJAX has completed. In the red
	// baseline it never clears; the real assertion happens after reload.
	if ( waitGone ) {
		await page
			.locator( waitGone )
			.first()
			.waitFor( { state: 'detached', timeout: 15_000 } )
			.catch( () => {} );
	}
}

module.exports = {
	ADMIN_USER,
	ADMIN_PASS,
	SKU_VARIABLE,
	SKU_SIMPLE,
	login,
	gotoProductEditBySku,
	waitForBlockEditor,
	productDataBox,
	openVariationsTab,
	variationRows,
	firstVariationPriceInput,
	expandFirstVariation,
	setFirstVariationPrice,
	pressUpdate,
};
