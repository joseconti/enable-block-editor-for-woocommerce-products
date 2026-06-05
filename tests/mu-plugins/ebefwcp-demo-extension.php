<?php
/**
 * Plugin Name: EBEFWCP Demo Extension (test only)
 * Description: A generic demonstration extension used by the Phase 5 E2E suite and as
 *              the runnable example referenced in docs/api. It proves the plugin is a
 *              GENERIC framework, not a variations-only patch, by exercising two cases:
 *
 *                1. A STANDARD meta box whose text field is saved on `save_post` reading
 *                   $_POST. It persists on "Update" with NO saver, via WordPress's meta
 *                   box compatibility layer. (Category 1.)
 *                2. A panel with its OWN AJAX save (button + dirty flag), registered with
 *                   `window.ebefwcp.registerSaver(...)`. It persists on "Update" through the
 *                   declarative saver API. (Category 2 — same shape as WC variations.)
 *
 *              NOT part of the distributed plugin (lives under tests/mu-plugins).
 *
 * @package EnableBlockEditorForWooCommerceProducts\Tests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register both demo meta boxes on the product editing screen.
 *
 * @return void
 */
function ebefwcp_demo_add_meta_boxes() {
	add_meta_box(
		'ebefwcp_demo_note_box',
		'EBEFWCP Demo: standard meta box',
		'ebefwcp_demo_render_note_box',
		'product',
		'side'
	);

	add_meta_box(
		'ebefwcp_demo_ajax_box',
		'EBEFWCP Demo: AJAX panel',
		'ebefwcp_demo_render_ajax_box',
		'product',
		'side'
	);
}
add_action( 'add_meta_boxes_product', 'ebefwcp_demo_add_meta_boxes' );

/**
 * Render the standard (Category 1) meta box: a text field saved via save_post.
 *
 * @param WP_Post $post The product being edited.
 * @return void
 */
function ebefwcp_demo_render_note_box( $post ) {
	$value = get_post_meta( $post->ID, '_ebefwcp_demo_note', true );

	wp_nonce_field( 'ebefwcp_demo_note_save', 'ebefwcp_demo_note_nonce' );

	echo '<p><label for="ebefwcp_demo_note">Demo note (standard meta box)</label></p>';
	printf(
		'<input type="text" id="ebefwcp_demo_note" name="ebefwcp_demo_note" class="widefat" value="%s" />',
		esc_attr( $value )
	);
}

/**
 * Persist the standard meta box field. Proves Category 1 (meta box compat layer).
 *
 * @param int $post_id The product ID.
 * @return void
 */
function ebefwcp_demo_save_note( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! isset( $_POST['ebefwcp_demo_note_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['ebefwcp_demo_note_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'ebefwcp_demo_note_save' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( isset( $_POST['ebefwcp_demo_note'] ) ) {
		update_post_meta(
			$post_id,
			'_ebefwcp_demo_note',
			sanitize_text_field( wp_unslash( $_POST['ebefwcp_demo_note'] ) )
		);
	}
}
add_action( 'save_post_product', 'ebefwcp_demo_save_note' );

/**
 * Render the AJAX (Category 2) panel: an input, a dirty row, and a save button.
 *
 * @param WP_Post $post The product being edited.
 * @return void
 */
function ebefwcp_demo_render_ajax_box( $post ) {
	$value = get_post_meta( $post->ID, '_ebefwcp_demo_ajax_value', true );

	echo '<div id="ebefwcp_demo_panel">';
	echo '<p><label for="ebefwcp_demo_ajax_value">Demo AJAX value</label></p>';
	printf(
		'<input type="text" id="ebefwcp_demo_ajax_value" class="widefat" value="%s" />',
		esc_attr( $value )
	);
	echo '<p class="ebefwcp-demo-row">';
	echo '<button type="button" class="button ebefwcp-demo-save">Save demo value</button>';
	echo '</p>';
	echo '</div>';
}

/**
 * AJAX handler for the demo panel's own save. Mirrors WC's private save channel:
 * a button-triggered AJAX request carrying a nonce and writing post meta.
 *
 * @return void
 */
function ebefwcp_demo_ajax_save() {
	check_ajax_referer( 'ebefwcp_demo_ajax', 'nonce' );

	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}

	$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
	update_post_meta( $post_id, '_ebefwcp_demo_ajax_value', $value );

	wp_send_json_success( array( 'value' => $value ) );
}
add_action( 'wp_ajax_ebefwcp_demo_save', 'ebefwcp_demo_ajax_save' );

/**
 * Attach the demo JS after the save-bridge script, using the plugin's documented
 * `ebefwcp_after_enqueue` action. This is the recommended PHP extension point and
 * guarantees `window.ebefwcp` exists before the demo runs.
 *
 * @param WP_Screen $screen The current admin screen.
 * @return void
 */
function ebefwcp_demo_enqueue( $screen ) {
	if ( ! $screen || 'product' !== $screen->post_type ) {
		return;
	}

	wp_add_inline_script(
		'ebefwcp-save-bridge',
		'window.ebefwcpDemo = ' . wp_json_encode( array( 'nonce' => wp_create_nonce( 'ebefwcp_demo_ajax' ) ) ) . ';',
		'after'
	);

	wp_add_inline_script( 'ebefwcp-save-bridge', ebefwcp_demo_inline_js(), 'after' );
}
add_action( 'ebefwcp_after_enqueue', 'ebefwcp_demo_enqueue' );

/**
 * The demo client logic: dirty-tracking, the panel's own AJAX save, and the
 * declarative saver registration that bridges it into the Gutenberg save cycle.
 *
 * @return string
 */
function ebefwcp_demo_inline_js() {
	return <<<'JS'
( function ( wp, $ ) {
	if ( ! window.ebefwcp || ! wp || ! wp.data || ! $ ) {
		return;
	}

	var data = window.ebefwcpDemo || {};

	// Mark the panel dirty when the value changes.
	$( document ).on( 'input', '#ebefwcp_demo_ajax_value', function () {
		$( '#ebefwcp_demo_panel .ebefwcp-demo-row' ).addClass( 'ebefwcp-demo-needs-update' );
	} );

	// The panel's own AJAX save (its private channel, like WC variations).
	$( document ).on( 'click', '#ebefwcp_demo_panel button.ebefwcp-demo-save', function () {
		var postId = wp.data.select( 'core/editor' ).getCurrentPostId();
		$.post( window.ajaxurl, {
			action: 'ebefwcp_demo_save',
			nonce: data.nonce,
			post_id: postId,
			value: $( '#ebefwcp_demo_ajax_value' ).val()
		} ).done( function () {
			$( '#ebefwcp_demo_panel .ebefwcp-demo-row' ).removeClass( 'ebefwcp-demo-needs-update' );
		} );
	} );

	// Register the demo panel as a declarative saver. This is the public, generic
	// API any plugin uses to persist its panel/tab data when pressing "Update".
	window.ebefwcp.registerSaver( {
		id: 'ebefwcp-demo/ajax-panel',
		dirtySelector: '#ebefwcp_demo_panel .ebefwcp-demo-row.ebefwcp-demo-needs-update',
		buttonSelector: '#ebefwcp_demo_panel button.ebefwcp-demo-save'
	} );
} )( window.wp, window.jQuery );
JS;
}
