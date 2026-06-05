<?php
/**
 * Plugin Name:       Enable Block Editor for WC Products
 * Plugin URI:        https://plugins.joseconti.com/
 * Description:       Enables the block editor (Gutenberg) for WooCommerce products and bridges the native variation save so variations persist when pressing "Update", without clicking the variations panel "Save changes" button. Ships an extensible saver framework so other plugins can hook their own save routines.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   10.8
 * Author:            José Conti
 * Author URI:        https://www.joseconti.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       enable-block-editor-for-wc-products
 * Domain Path:       /languages
 *
 * @package EnableBlockEditorForWCProducts
 *
 * Enable Block Editor for WC Products is free software: you can redistribute it and/or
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

define( 'EBEFWCP_VERSION', '1.0.0' );
define( 'EBEFWCP_FILE', __FILE__ );
define( 'EBEFWCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'EBEFWCP_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load the plugin translations from /languages.
 *
 * Hooked on 'init' (not earlier) so translation loading happens at the right
 * time on WordPress 6.7+, which warns about just-in-time loading triggered
 * before 'init'.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ebefwcp_load_textdomain() {
	load_plugin_textdomain(
		'enable-block-editor-for-wc-products',
		false,
		dirname( plugin_basename( EBEFWCP_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'ebefwcp_load_textdomain' );

/**
 * Resolve the active strategy.
 *
 * - 'bridge'  (Strategy B, default): keep Gutenberg on ALL products and re-trigger
 *             WooCommerce's own variation save on the Gutenberg save cycle.
 * - 'classic' (Strategy A, fallback): keep Gutenberg for non-variable products but
 *             route variable products to the classic editor (zero-risk, no blocks
 *             on variable products).
 *
 * The mode can be set with the EBEFWCP_MODE constant (e.g. in wp-config.php) or the
 * 'ebefwcp_mode' filter. The filter wins over the constant.
 *
 * @since 0.3.0
 *
 * @return string Either 'bridge' or 'classic'.
 */
function ebefwcp_get_mode() {
	$mode = defined( 'EBEFWCP_MODE' ) ? EBEFWCP_MODE : 'bridge';

	/**
	 * Filter the active strategy.
	 *
	 * @since 0.3.0
	 *
	 * @param string $mode Either 'bridge' (Strategy B) or 'classic' (Strategy A).
	 */
	$mode = apply_filters( 'ebefwcp_mode', $mode );

	return in_array( $mode, array( 'bridge', 'classic' ), true ) ? $mode : 'bridge';
}

/**
 * Post types that receive the block editor + save bridge.
 *
 * @since 0.3.0
 *
 * @return string[] List of post type slugs. Defaults to array( 'product' ).
 */
function ebefwcp_get_post_types() {
	/**
	 * Filter the post types handled by this plugin.
	 *
	 * @since 0.3.0
	 *
	 * @param string[] $post_types List of post type slugs.
	 */
	$post_types = apply_filters( 'ebefwcp_post_types', array( 'product' ) );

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
function ebefwcp_is_woocommerce_active() {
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
function ebefwcp_use_block_editor_for_post_type( $use_block_editor, $post_type ) {
	if ( in_array( $post_type, ebefwcp_get_post_types(), true ) ) {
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
function ebefwcp_route_variable_to_classic( $use_block_editor, $post ) {
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, ebefwcp_get_post_types(), true ) ) {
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
	$route_to_classic = apply_filters( 'ebefwcp_route_to_classic', $route_to_classic, $post );

	return $route_to_classic ? false : $use_block_editor;
}

/**
 * Whether the current request explicitly asks to edit a given product in the
 * classic editor, with a valid nonce.
 *
 * The flag lives only in the URL: it is never stored. Once it is gone (for
 * example after saving, when WordPress redirects back to the edit screen without
 * it), the product returns to the block editor.
 *
 * @since 1.0.0
 *
 * @param int $post_id The product ID being edited.
 * @return bool
 */
function ebefwcp_classic_requested( $post_id ) {
	if ( empty( $_GET['ebefwcp_classic'] ) ) {
		return false;
	}

	$nonce = isset( $_GET['ebefwcp_classic_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['ebefwcp_classic_nonce'] ) ) : '';

	return (bool) wp_verify_nonce( $nonce, 'ebefwcp_classic_' . (int) $post_id );
}

/**
 * Per-product escape hatch: when the edit screen is requested with the
 * ebefwcp_classic flag (and a valid nonce), force the classic editor for THIS page
 * load only.
 *
 * Active in BOTH modes so it works as a universal, temporary fallback for a
 * third-party panel that saves over its own AJAX channel and has not registered
 * a saver: the user switches to classic, edits, saves, and is back in the block
 * editor — nothing is persisted.
 *
 * @since 1.0.0
 *
 * @param bool     $use_block_editor Whether the post can use the block editor.
 * @param \WP_Post $post             The post being edited.
 * @return bool
 */
function ebefwcp_maybe_force_classic_request( $use_block_editor, $post ) {
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, ebefwcp_get_post_types(), true ) ) {
		return $use_block_editor;
	}

	if ( ebefwcp_classic_requested( $post->ID ) ) {
		return false;
	}

	return $use_block_editor;
}

/**
 * Register the editor-switch meta box on the product edit screen.
 *
 * Only registered when there is something to offer, so it never shows as an
 * empty box: the "Edit in classic editor" link in the block editor, or the
 * "Switch to block editor" link when the user is in classic via this plugin's
 * temporary flag.
 *
 * @since 1.0.0
 *
 * @param string   $post_type The current post type.
 * @param \WP_Post $post      The post being edited.
 * @return void
 */
function ebefwcp_register_editor_switch_meta_box( $post_type, $post ) {
	if ( ! in_array( $post_type, ebefwcp_get_post_types(), true ) ) {
		return;
	}

	$screen          = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$is_block_editor = $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();

	$show = $is_block_editor || ( $post instanceof WP_Post && ebefwcp_classic_requested( $post->ID ) );
	if ( ! $show ) {
		return;
	}

	add_meta_box(
		'ebefwcp_editor_switch',
		__( 'Editor', 'enable-block-editor-for-wc-products' ),
		'ebefwcp_render_editor_switch_meta_box',
		$post_type,
		'side',
		'high'
	);
}

/**
 * Render the editor-switch meta box.
 *
 * @since 1.0.0
 *
 * @param \WP_Post $post The product being edited.
 * @return void
 */
function ebefwcp_render_editor_switch_meta_box( $post ) {
	$edit_url = get_edit_post_link( $post->ID, 'url' );
	if ( ! $edit_url ) {
		return;
	}

	if ( ebefwcp_classic_requested( $post->ID ) ) {
		$back_url = remove_query_arg( array( 'ebefwcp_classic', 'ebefwcp_classic_nonce' ), $edit_url );

		echo '<p>' . esc_html__( 'You are editing this product in the classic editor (temporary). Save your changes, then switch back to the block editor.', 'enable-block-editor-for-wc-products' ) . '</p>';
		echo '<p><a href="' . esc_url( $back_url ) . '" class="button">' . esc_html__( 'Switch to block editor', 'enable-block-editor-for-wc-products' ) . '</a></p>';

		return;
	}

	$classic_url = wp_nonce_url(
		add_query_arg( 'ebefwcp_classic', '1', $edit_url ),
		'ebefwcp_classic_' . (int) $post->ID,
		'ebefwcp_classic_nonce'
	);

	echo '<p>' . esc_html__( 'Need to edit a panel that saves over its own AJAX and has not been adapted to the block editor? Open this product in the classic editor, save, and come back — nothing is stored.', 'enable-block-editor-for-wc-products' ) . '</p>';
	echo '<p><a href="' . esc_url( $classic_url ) . '" class="button">' . esc_html__( 'Edit in classic editor', 'enable-block-editor-for-wc-products' ) . '</a></p>';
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
function ebefwcp_enqueue_block_editor_assets() {
	if ( ! function_exists( 'get_current_screen' ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->post_type, ebefwcp_get_post_types(), true ) ) {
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
	do_action( 'ebefwcp_before_enqueue', $screen );

	wp_enqueue_script(
		'ebefwcp-save-bridge',
		EBEFWCP_URL . 'js/save-bridge.js',
		array( 'wp-data', 'wp-hooks', 'jquery' ),
		EBEFWCP_VERSION,
		true
	);

	/**
	 * Fires after the save-bridge script is enqueued.
	 *
	 * @since 0.3.0
	 *
	 * @param \WP_Screen $screen The current admin screen.
	 */
	do_action( 'ebefwcp_after_enqueue', $screen );
}

/**
 * Boot the plugin once all plugins are loaded.
 *
 * @since 0.3.0
 *
 * @return void
 */
function ebefwcp_bootstrap() {
	if ( ! ebefwcp_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'ebefwcp_woocommerce_missing_notice' );
		return;
	}

	add_filter( 'use_block_editor_for_post_type', 'ebefwcp_use_block_editor_for_post_type', 10, 2 );

	// Per-product temporary escape hatch (active in both modes).
	add_filter( 'use_block_editor_for_post', 'ebefwcp_maybe_force_classic_request', 10, 2 );
	add_action( 'add_meta_boxes', 'ebefwcp_register_editor_switch_meta_box', 10, 2 );

	if ( 'classic' === ebefwcp_get_mode() ) {
		add_filter( 'use_block_editor_for_post', 'ebefwcp_route_variable_to_classic', 10, 2 );
	} else {
		add_action( 'enqueue_block_editor_assets', 'ebefwcp_enqueue_block_editor_assets' );
	}
}
add_action( 'plugins_loaded', 'ebefwcp_bootstrap' );

/**
 * Admin notice shown when WooCommerce is not active (fail-safe, never fatal).
 *
 * @since 0.3.0
 *
 * @return void
 */
function ebefwcp_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Enable Block Editor for WC Products requires WooCommerce to be installed and active.', 'enable-block-editor-for-wc-products' );
	echo '</p></div>';
}
