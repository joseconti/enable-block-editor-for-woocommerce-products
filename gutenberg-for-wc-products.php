<?php
/**
 * Plugin Name:       Gutenberg For WC Products
 * Plugin URI:        https://plugins.joseconti.com/
 * Description:       Enables the block editor (Gutenberg) for WooCommerce products and bridges the native variation save so variations persist when pressing "Update", without clicking the variations panel "Save changes" button. Ships an extensible saver framework so other plugins can hook their own save routines.
 * Version:           0.3.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   10.8
 * Author:            José Conti
 * Author URI:        https://www.joseconti.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       gutenberg-for-wc-products
 * Domain Path:       /languages
 *
 * @package GutenbergForWCProducts
 *
 * Gutenberg For WC Products is free software: you can redistribute it and/or
 * modify it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or (at your
 * option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

define( 'GFWCP_VERSION', '0.3.0' );
define( 'GFWCP_FILE', __FILE__ );
define( 'GFWCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'GFWCP_URL', plugin_dir_url( __FILE__ ) );

/**
 * Resolve the active strategy.
 *
 * - 'bridge'  (Strategy B, default): keep Gutenberg on ALL products and re-trigger
 *             WooCommerce's own variation save on the Gutenberg save cycle.
 * - 'classic' (Strategy A, fallback): keep Gutenberg for non-variable products but
 *             route variable products to the classic editor (zero-risk, no blocks
 *             on variable products).
 *
 * The mode can be set with the GFWCP_MODE constant (e.g. in wp-config.php) or the
 * 'gfwcp_mode' filter. The filter wins over the constant.
 *
 * @since 0.3.0
 *
 * @return string Either 'bridge' or 'classic'.
 */
function gfwcp_get_mode() {
	$mode = defined( 'GFWCP_MODE' ) ? GFWCP_MODE : 'bridge';

	/**
	 * Filter the active strategy.
	 *
	 * @since 0.3.0
	 *
	 * @param string $mode Either 'bridge' (Strategy B) or 'classic' (Strategy A).
	 */
	$mode = apply_filters( 'gfwcp_mode', $mode );

	return in_array( $mode, array( 'bridge', 'classic' ), true ) ? $mode : 'bridge';
}

/**
 * Post types that receive the block editor + save bridge.
 *
 * @since 0.3.0
 *
 * @return string[] List of post type slugs. Defaults to array( 'product' ).
 */
function gfwcp_get_post_types() {
	/**
	 * Filter the post types handled by this plugin.
	 *
	 * @since 0.3.0
	 *
	 * @param string[] $post_types List of post type slugs.
	 */
	$post_types = apply_filters( 'gfwcp_post_types', array( 'product' ) );

	return array_values( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) );
}

/**
 * Whether WooCommerce is active. The "Requires Plugins" header already gates
 * activation on modern WordPress, but we fail safe at runtime too.
 *
 * @since 0.3.0
 *
 * @return bool
 */
function gfwcp_is_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * Enable the block editor for the handled product post types.
 *
 * Active in BOTH modes. In 'classic' mode the per-post filter below re-routes
 * variable products back to the classic editor.
 *
 * @since 0.3.0
 *
 * @param bool   $use_block_editor Whether the post type can use the block editor.
 * @param string $post_type        The post type being checked.
 * @return bool
 */
function gfwcp_use_block_editor_for_post_type( $use_block_editor, $post_type ) {
	if ( in_array( $post_type, gfwcp_get_post_types(), true ) ) {
		return true;
	}

	return $use_block_editor;
}

/**
 * Strategy A (classic fallback): route variable products to the classic editor.
 *
 * Only hooked when mode === 'classic'.
 *
 * @since 0.3.0
 *
 * @param bool     $use_block_editor Whether the post can use the block editor.
 * @param \WP_Post $post             The post being edited.
 * @return bool
 */
function gfwcp_route_variable_to_classic( $use_block_editor, $post ) {
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, gfwcp_get_post_types(), true ) ) {
		return $use_block_editor;
	}

	$route_to_classic = false;

	if ( function_exists( 'wc_get_product' ) ) {
		$product = wc_get_product( $post->ID );
		if ( $product && $product->is_type( 'variable' ) ) {
			$route_to_classic = true;
		}
	}

	/**
	 * Filter whether a given product is routed to the classic editor under Strategy A.
	 *
	 * @since 0.3.0
	 *
	 * @param bool     $route_to_classic Whether to use the classic editor for this post.
	 * @param \WP_Post $post             The post being edited.
	 */
	$route_to_classic = apply_filters( 'gfwcp_route_to_classic', $route_to_classic, $post );

	return $route_to_classic ? false : $use_block_editor;
}

/**
 * Enqueue the save-bridge script on block editor screens of the handled post types.
 *
 * Only hooked when mode === 'bridge'.
 *
 * @since 0.3.0
 *
 * @return void
 */
function gfwcp_enqueue_block_editor_assets() {
	if ( ! function_exists( 'get_current_screen' ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->post_type, gfwcp_get_post_types(), true ) ) {
		return;
	}

	// Only on actual block-editor screens.
	if ( method_exists( $screen, 'is_block_editor' ) && ! $screen->is_block_editor() ) {
		return;
	}

	/**
	 * Fires before the save-bridge script is enqueued.
	 *
	 * @since 0.3.0
	 *
	 * @param \WP_Screen $screen The current admin screen.
	 */
	do_action( 'gfwcp_before_enqueue', $screen );

	wp_enqueue_script(
		'gfwcp-save-bridge',
		GFWCP_URL . 'js/save-bridge.js',
		array( 'wp-data', 'wp-hooks', 'jquery' ),
		GFWCP_VERSION,
		true
	);

	/**
	 * Fires after the save-bridge script is enqueued.
	 *
	 * @since 0.3.0
	 *
	 * @param \WP_Screen $screen The current admin screen.
	 */
	do_action( 'gfwcp_after_enqueue', $screen );
}

/**
 * Boot the plugin once all plugins are loaded.
 *
 * @since 0.3.0
 *
 * @return void
 */
function gfwcp_bootstrap() {
	if ( ! gfwcp_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'gfwcp_woocommerce_missing_notice' );
		return;
	}

	add_filter( 'use_block_editor_for_post_type', 'gfwcp_use_block_editor_for_post_type', 10, 2 );

	if ( 'classic' === gfwcp_get_mode() ) {
		add_filter( 'use_block_editor_for_post', 'gfwcp_route_variable_to_classic', 10, 2 );
	} else {
		add_action( 'enqueue_block_editor_assets', 'gfwcp_enqueue_block_editor_assets' );
	}
}
add_action( 'plugins_loaded', 'gfwcp_bootstrap' );

/**
 * Admin notice shown when WooCommerce is not active (fail-safe, never fatal).
 *
 * @since 0.3.0
 *
 * @return void
 */
function gfwcp_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Gutenberg For WC Products requires WooCommerce to be installed and active.', 'gutenberg-for-wc-products' );
	echo '</p></div>';
}
