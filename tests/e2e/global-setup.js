// @ts-check
const { execSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

/**
 * Resolve a product ID by SKU through wp-env's WP-CLI.
 *
 * @param {string} sku
 * @return {number}
 */
function idBySku( sku ) {
	const out = execSync(
		`npx wp-env run cli wp eval "echo (int) wc_get_product_id_by_sku('${ sku }');"`,
		{ encoding: 'utf8' }
	);
	const ids = out
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( ( line ) => /^\d+$/.test( line ) );

	return ids.length ? parseInt( ids[ ids.length - 1 ], 10 ) : 0;
}

/**
 * Resolve the seeded product IDs once and write them to a fixtures file the helpers read.
 */
module.exports = async () => {
	const fixtures = {
		variableId: idBySku( 'EBEFWCP-VAR-001' ),
		simpleId: idBySku( 'EBEFWCP-SIMPLE-001' ),
	};

	if ( ! fixtures.variableId || ! fixtures.simpleId ) {
		throw new Error(
			`Fixtures not found. Run "npm run seed" first. Got: ${ JSON.stringify( fixtures ) }`
		);
	}

	fs.writeFileSync(
		path.join( __dirname, '.fixtures.json' ),
		JSON.stringify( fixtures, null, 2 )
	);
};
