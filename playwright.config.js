// @ts-check
const { defineConfig } = require( '@playwright/test' );

/**
 * Playwright config for the Enable Block Editor for WooCommerce Products E2E suite.
 *
 * Targets the wp-env playground (http://localhost:8888). Single worker because all
 * tests share one WordPress instance and the seeded fixtures.
 */
module.exports = defineConfig( {
	testDir: './tests/e2e',
	globalSetup: require.resolve( './tests/e2e/global-setup.js' ),
	timeout: 90_000,
	expect: { timeout: 15_000 },
	fullyParallel: false,
	workers: 1,
	retries: 0,
	reporter: [ [ 'list' ], [ 'html', { open: 'never' } ] ],
	use: {
		baseURL: 'http://localhost:8888',
		actionTimeout: 15_000,
		navigationTimeout: 30_000,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: 'retain-on-failure',
	},
} );
