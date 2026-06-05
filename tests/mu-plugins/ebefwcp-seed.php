<?php
/**
 * Plugin Name: EBEFWCP Seed (test only)
 * Description: Creates deterministic WooCommerce fixtures for the Phase 5 playground.
 *              NOT part of the distributed plugin (lives under tests/mu-plugins).
 *
 * Provides a WP-CLI command:  wp ebefwcp seed
 * Run it through wp-env with:  npm run seed
 *
 * @package EnableBlockEditorForWooCommerceProducts\Tests
 */

defined( 'ABSPATH' ) || exit;

if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	return;
}

/**
 * Create the variable fixture product (Size: S/M/L) with known prices. Idempotent.
 *
 * @return int Product ID.
 */
function ebefwcp_seed_create_variable_product() {
	$sku = 'EBEFWCP-VAR-001';

	$existing = wc_get_product_id_by_sku( $sku );
	if ( $existing ) {
		return $existing;
	}

	$product = new WC_Product_Variable();
	$product->set_name( 'EBEFWCP Variable Tee' );
	$product->set_sku( $sku );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'visible' );

	$attribute = new WC_Product_Attribute();
	$attribute->set_name( 'Size' );
	$attribute->set_options( array( 'S', 'M', 'L' ) );
	$attribute->set_visible( true );
	$attribute->set_variation( true );
	$product->set_attributes( array( $attribute ) );

	$product_id = $product->save();

	$prices = array(
		'S' => '10.00',
		'M' => '20.00',
		'L' => '30.00',
	);

	foreach ( $prices as $size => $price ) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $product_id );
		$variation->set_attributes( array( 'size' => $size ) );
		$variation->set_regular_price( $price );
		$variation->set_status( 'publish' );
		$variation->save();
	}

	WC_Product_Variable::sync( $product_id );

	return $product_id;
}

/**
 * Create the simple fixture product (price + SKU + stock). Idempotent.
 *
 * @return int Product ID.
 */
function ebefwcp_seed_create_simple_product() {
	$sku = 'EBEFWCP-SIMPLE-001';

	$existing = wc_get_product_id_by_sku( $sku );
	if ( $existing ) {
		return $existing;
	}

	$product = new WC_Product_Simple();
	$product->set_name( 'EBEFWCP Simple Mug' );
	$product->set_sku( $sku );
	$product->set_regular_price( '15.00' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 100 );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'visible' );

	return $product->save();
}

WP_CLI::add_command(
	'ebefwcp seed',
	function () {
		if ( ! function_exists( 'wc_get_product_id_by_sku' ) ) {
			WP_CLI::error( 'WooCommerce is not active; cannot seed fixtures.' );
		}

		$variable_id = ebefwcp_seed_create_variable_product();
		$simple_id   = ebefwcp_seed_create_simple_product();

		WP_CLI::success(
			sprintf(
				'Seed complete. Variable product: %d, Simple product: %d',
				$variable_id,
				$simple_id
			)
		);
	}
);
