<?php
/**
 * Plugin Name: EBEFWCP Baseline Toggle (test only)
 * Description: When the `ebefwcp_e2e_disable_bridge` option is truthy, dequeues the
 *              save-bridge script while leaving Gutenberg enabled for products. This
 *              reproduces the original bug (the "red" baseline) WITHOUT switching to
 *              Strategy A (which would route variable products to the classic editor
 *              and "work"). NOT part of the distributed plugin (lives under
 *              tests/mu-plugins).
 *
 * Toggle it at runtime (no restart needed) with WP-CLI:
 *   wp option update ebefwcp_e2e_disable_bridge 1   # red baseline (bridge OFF)
 *   wp option delete ebefwcp_e2e_disable_bridge     # green (bridge ON)
 *
 * @package EnableBlockEditorForWooCommerceProducts\Tests
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'enqueue_block_editor_assets',
	function () {
		if ( ! get_option( 'ebefwcp_e2e_disable_bridge' ) ) {
			return;
		}

		// Late priority: run after the plugin enqueued 'ebefwcp-save-bridge'.
		wp_dequeue_script( 'ebefwcp-save-bridge' );
		wp_deregister_script( 'ebefwcp-save-bridge' );
	},
	PHP_INT_MAX
);
