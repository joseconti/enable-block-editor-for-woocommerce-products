# Integrating a plugin that saves via AJAX

This is the step-by-step guide for plugin developers whose product data is saved through
their **own AJAX request** (a custom tab or meta box with a "Save" button, dirty-tracking,
and an `admin-ajax`/REST handler) — the same shape as WooCommerce variations.

If instead your data is a normal meta box field saved on `save_post` reading `$_POST`, you
do **not** need this guide: WordPress' meta box compatibility layer already persists it when
the user presses "Update". This guide is specifically for the AJAX-on-submit case that the
block editor breaks.

## Why your AJAX save breaks in Gutenberg

In the classic editor, your save runs because it is bound to the `#post` form's submit event.
The block editor has no such form: "Update" saves the post over REST, your submit handler
never fires, and your AJAX call is never sent. The reliable fix is to re-trigger your own
save on the Gutenberg save cycle — which is exactly what a **saver** does.

There is no way for this plugin to auto-detect and fire your private AJAX channel (it has its
own action, nonce and dirty-tracking). You opt in by registering a saver.

## The pattern (3 parts)

1. A **dirty marker** your UI adds when the user changes something.
2. Your **own save** (a button that triggers your AJAX), unchanged from the classic editor.
3. A **saver** that clicks that button when the marker is present.

Steps 1 and 2 you already have. Step 3 is the one line that makes it work in Gutenberg.

## Complete runnable example

This mirrors the bundled demo extension used by the test suite, so it is known to work.

### PHP — render the panel, handle the AJAX save, enqueue the saver

```php
<?php
defined( 'ABSPATH' ) || exit;

// 1) Render your panel (a meta box here) with a dirty row and your own save button.
add_action( 'add_meta_boxes_product', function () {
    add_meta_box(
        'myplugin_panel_box',
        'My Plugin Panel',
        function ( $post ) {
            $value = get_post_meta( $post->ID, '_myplugin_value', true );
            echo '<div id="myplugin_panel">';
            printf(
                '<input type="text" id="myplugin_value" class="widefat" value="%s" />',
                esc_attr( $value )
            );
            echo '<p class="myplugin-row">';
            echo '<button type="button" class="button myplugin-save">Save value</button>';
            echo '</p></div>';
        },
        'product',
        'side'
    );
} );

// 2) Your own AJAX save: nonce + capability + sanitize input + (escape on output).
add_action( 'wp_ajax_myplugin_save', function () {
    check_ajax_referer( 'myplugin_ajax', 'nonce' );

    $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
    }

    $value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
    update_post_meta( $post_id, '_myplugin_value', $value );

    wp_send_json_success( array( 'value' => $value ) );
} );

// 3) Enqueue your client logic after the save-bridge, using the documented action so that
//    window.ebefwcp already exists. ebefwcp_after_enqueue only fires on product block-editor
//    screens under the default bridge mode.
add_action( 'ebefwcp_after_enqueue', function ( $screen ) {
    if ( ! $screen || 'product' !== $screen->post_type ) {
        return;
    }

    wp_add_inline_script(
        'ebefwcp-save-bridge',
        'window.myPluginData = ' . wp_json_encode(
            array( 'nonce' => wp_create_nonce( 'myplugin_ajax' ) )
        ) . ';',
        'after'
    );
    wp_add_inline_script( 'ebefwcp-save-bridge', myplugin_inline_js(), 'after' );
} );

function myplugin_inline_js() {
    return <<<'JS'
( function ( wp, $ ) {
    if ( ! window.ebefwcp || ! wp || ! wp.data || ! $ ) {
        return;
    }
    var data = window.myPluginData || {};

    // 1) Mark the panel dirty on change.
    $( document ).on( 'input', '#myplugin_value', function () {
        $( '#myplugin_panel .myplugin-row' ).addClass( 'myplugin-needs-update' );
    } );

    // 2) Your own AJAX save, triggered by your button.
    $( document ).on( 'click', '#myplugin_panel button.myplugin-save', function () {
        var postId = wp.data.select( 'core/editor' ).getCurrentPostId();
        $.post( window.ajaxurl, {
            action: 'myplugin_save',
            nonce: data.nonce,
            post_id: postId,
            value: $( '#myplugin_value' ).val()
        } ).done( function () {
            $( '#myplugin_panel .myplugin-row' ).removeClass( 'myplugin-needs-update' );
        } );
    } );

    // 3) Register the saver: when dirty, the bridge clicks your button on "Update".
    window.ebefwcp.registerSaver( {
        id: 'my-plugin/panel',
        dirtySelector: '#myplugin_panel .myplugin-row.myplugin-needs-update',
        buttonSelector: '#myplugin_panel button.myplugin-save'
    } );
} )( window.wp, window.jQuery );
JS;
}
```

That is all. When the user edits the field and presses "Update", the bridge runs your saver,
which clicks your button, which fires your existing AJAX save.

## If you ship a separate JS file instead of inline

Enqueue it with `ebefwcp-save-bridge` (and `jquery` if you use it) as a dependency so
`window.ebefwcp` is defined before your code runs:

```php
add_action( 'ebefwcp_after_enqueue', function ( $screen ) {
    if ( ! $screen || 'product' !== $screen->post_type ) {
        return;
    }
    wp_enqueue_script(
        'my-plugin-saver',
        plugins_url( 'js/saver.js', __FILE__ ),
        array( 'ebefwcp-save-bridge', 'wp-data', 'jquery' ),
        '1.0.0',
        true
    );
    wp_localize_script( 'my-plugin-saver', 'myPluginData', array(
        'nonce' => wp_create_nonce( 'myplugin_ajax' ),
    ) );
} );
```

## Rules to follow

- **Idempotent saver:** act only when your dirty marker is present, and remove the marker when
  your AJAX completes. A saver that always fires would send spurious requests on every save.
- **Security on the AJAX handler:** verify the nonce, check `current_user_can()`, sanitize all
  input, and escape any output. Never put secrets in JS.
- **Unique `id`:** `registerSaver` ignores a duplicate id, so namespace it (`my-plugin/...`).
- **Errors:** a throwing saver is caught and does not stop others. Set `window.EBEFWCP_DEBUG =
  true` while developing to see those errors in the console.

## How to verify it works

1. Edit your field, and **without** clicking your own button, press "Update".
2. Reload the screen — your value must persist.
3. Press "Update" again without editing — your AJAX must NOT be sent (idempotency).

The bundled test suite exercises exactly this flow for the demo panel (see the project's
`tests/e2e/declarative-api.spec.js`).
