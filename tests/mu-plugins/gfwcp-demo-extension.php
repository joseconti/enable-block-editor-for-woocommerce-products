<?php
/**
 * Plugin Name: GFWCP Demo Extension (test only)
 * Description: A generic demonstration extension used by the Phase 5 E2E suite and as
 *              the runnable example referenced in docs/api. It proves the plugin is a
 *              GENERIC framework, not a variations-only patch, by exercising two cases:
 *
 *                1. A STANDARD meta box whose text field is saved on `save_post` reading
 *                   $_POST. It persists on "Update" with NO saver, via WordPress's meta
 *                   box compatibility layer. (Category 1.)
 *                2. A panel with its OWN AJAX save (button + dirty flag), registered with
 *                   `window.gfwcp.registerSaver(...)`. It persists on "Update" through the
 *                   declarative saver API. (Category 2 — same shape as WC variations.)
 *
 *              NOT part of the distributed plugin (lives under tests/mu-plugins).
 *
 * @package GutenbergForWCProducts\Tests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register both demo meta boxes on the product editing screen.
 *
 * @return void
 */
function gfwcp_demo_add_meta_boxes() {
	add_meta_box(
		'gfwcp_demo_note_box',
		'GFWCP Demo: standard meta box',
		'gfwcp_demo_render_note_box',
		'product',
		'side'
	);

	add_meta_box(
		'gfwcp_demo_ajax_box',
		'GFWCP Demo: AJAX panel',
		'gfwcp_demo_render_ajax_box',
		'product',
		'side'
	);
}
add_action( 'add_meta_boxes_product', 'gfwcp_demo_add_meta_boxes' );

/**
 * Render the standard (Category 1) meta box: a text field saved via save_post.
 *
 * @param WP_Post $post The product being edited.
 * @return void
 */
function gfwcp_demo_render_note_box( $post ) {
	$value = get_post_meta( $post->ID, '_gfwcp_demo_note', true );

	wp_nonce_field( 'gfwcp_demo_note_save', 'gfwcp_demo_note_nonce' );

	echo '<p><label for="gfwcp_demo_note">Demo note (standard meta box)</label></p>';
	printf(
		'<input type="text" id="gfwcp_demo_note" name="gfwcp_demo_note" class="widefat" value="%s" />',
		esc_attr( $value )
	);
}

/**
 * Persist the standard meta box field. Proves Category 1 (meta box compat layer).
 *
 * @param int $post_id The product ID.
 * @return void
 */
function gfwcp_demo_save_note( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! isset( $_POST['gfwcp_demo_note_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['gfwcp_demo_note_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'gfwcp_demo_note_save' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( isset( $_POST['gfwcp_demo_note'] ) ) {
		update_post_meta(
			$post_id,
			'_gfwcp_demo_note',
			sanitize_text_field( wp_unslash( $_POST['gfwcp_demo_note'] ) )
		);
	}
}
add_action( 'save_post_product', 'gfwcp_demo_save_note' );

/**
 * Render the AJAX (Category 2) panel: an input, a dirty row, and a save button.
 *
 * @param WP_Post $post The product being edited.
 * @return void
 */
function gfwcp_demo_render_ajax_box( $post ) {
	$value = get_post_meta( $post->ID, '_gfwcp_demo_ajax_value', true );

	echo '<div id="gfwcp_demo_panel">';
	echo '<p><label for="gfwcp_demo_ajax_value">Demo AJAX value</label></p>';
	printf(
		'<input type="text" id="gfwcp_demo_ajax_value" class="widefat" value="%s" />',
		esc_attr( $value )
	);
	echo '<p class="gfwcp-demo-row">';
	echo '<button type="button" class="button gfwcp-demo-save">Save demo value</button>';
	echo '</p>';
	echo '</div>';
}

/**
 * AJAX handler for the demo panel's own save. Mirrors WC's private save channel:
 * a button-triggered AJAX request carrying a nonce and writing post meta.
 *
 * @return void
 */
function gfwcp_demo_ajax_save() {
	check_ajax_referer( 'gfwcp_demo_ajax', 'nonce' );

	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}

	$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
	update_post_meta( $post_id, '_gfwcp_demo_ajax_value', $value );

	wp_send_json_success( array( 'value' => $value ) );
}
add_action( 'wp_ajax_gfwcp_demo_save', 'gfwcp_demo_ajax_save' );

/**
 * Attach the demo JS after the save-bridge script, using the plugin's documented
 * `gfwcp_after_enqueue` action. This is the recommended PHP extension point and
 * guarantees `window.gfwcp` exists before the demo runs.
 *
 * @param WP_Screen $screen The current admin screen.
 * @return void
 */
function gfwcp_demo_enqueue( $screen ) {
	if ( ! $screen || 'product' !== $screen->post_type ) {
		return;
	}

	wp_add_inline_script(
		'gfwcp-save-bridge',
		'window.gfwcpDemo = ' . wp_json_encode( array( 'nonce' => wp_create_nonce( 'gfwcp_demo_ajax' ) ) ) . ';',
		'after'
	);

	wp_add_inline_script( 'gfwcp-save-bridge', gfwcp_demo_inline_js(), 'after' );
}
add_action( 'gfwcp_after_enqueue', 'gfwcp_demo_enqueue' );

/**
 * The demo client logic: dirty-tracking, the panel's own AJAX save, and the
 * declarative saver registration that bridges it into the Gutenberg save cycle.
 *
 * @return string
 */
function gfwcp_demo_inline_js() {
	return <<<'JS'
( function ( wp, $ ) {
	if ( ! window.gfwcp || ! wp || ! wp.data || ! $ ) {
		return;
	}

	var data = window.gfwcpDemo || {};

	// Mark the panel dirty when the value changes.
	$( document ).on( 'input', '#gfwcp_demo_ajax_value', function () {
		$( '#gfwcp_demo_panel .gfwcp-demo-row' ).addClass( 'gfwcp-demo-needs-update' );
	} );

	// The panel's own AJAX save (its private channel, like WC variations).
	$( document ).on( 'click', '#gfwcp_demo_panel button.gfwcp-demo-save', function () {
		var postId = wp.data.select( 'core/editor' ).getCurrentPostId();
		$.post( window.ajaxurl, {
			action: 'gfwcp_demo_save',
			nonce: data.nonce,
			post_id: postId,
			value: $( '#gfwcp_demo_ajax_value' ).val()
		} ).done( function () {
			$( '#gfwcp_demo_panel .gfwcp-demo-row' ).removeClass( 'gfwcp-demo-needs-update' );
		} );
	} );

	// Register the demo panel as a declarative saver. This is the public, generic
	// API any plugin uses to persist its panel/tab data when pressing "Update".
	window.gfwcp.registerSaver( {
		id: 'gfwcp-demo/ajax-panel',
		dirtySelector: '#gfwcp_demo_panel .gfwcp-demo-row.gfwcp-demo-needs-update',
		buttonSelector: '#gfwcp_demo_panel button.gfwcp-demo-save'
	} );
} )( window.wp, window.jQuery );
JS;
}
