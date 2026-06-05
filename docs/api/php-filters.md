# PHP API — filters, actions, constants

Prefix: `ebefwcp_`. Add these to your theme's `functions.php` or your own plugin.

## Constant `EBEFWCP_MODE`

Select the strategy without code at runtime (e.g. in `wp-config.php`):

```php
define( 'EBEFWCP_MODE', 'classic' ); // 'bridge' (default) or 'classic'
```

The `ebefwcp_mode` filter wins over the constant.

## Filter `ebefwcp_mode`

Override the strategy programmatically.

```php
add_filter( 'ebefwcp_mode', function ( $mode ) {
    return 'classic'; // force Strategy A (variable products use the classic editor)
} );
```

## Filter `ebefwcp_post_types`

Change which post types get the block editor + save bridge (default `array( 'product' )`).

```php
add_filter( 'ebefwcp_post_types', function ( $post_types ) {
    $post_types[] = 'my_custom_product';
    return $post_types;
} );
```

## Filter `ebefwcp_route_to_classic`

Strategy A only. Decide per post whether it routes to the classic editor.

```php
add_filter( 'ebefwcp_route_to_classic', function ( $route_to_classic, $post ) {
    // Keep ALL products in Gutenberg even under classic mode:
    return false;
}, 10, 2 );
```

## Per-product temporary classic switch

Independently of the mode, an **Editor** meta box on the product edit screen offers a
temporary "Edit in classic editor" button. It reopens the product with a nonce-guarded
`ebefwcp_classic` URL flag, forcing the classic editor for that page load only (the flag is
never stored; it disappears on the post-save redirect, returning to the block editor). It is
the escape hatch for third-party AJAX panels that have not registered a saver. No filter is
required to use it.

## Action `ebefwcp_before_enqueue` / `ebefwcp_after_enqueue`

Strategy B only. Fire around the save-bridge enqueue; receive the current `WP_Screen`.

```php
add_action( 'ebefwcp_after_enqueue', function ( $screen ) {
    wp_enqueue_script( 'my-extra-saver', /* ... */ );
} );
```

This is the recommended place to enqueue a script that registers a JS saver, because it runs
only on product block-editor screens and after `ebefwcp-save-bridge` (so `window.ebefwcp` exists).
See [ajax-savers-guide.md](ajax-savers-guide.md).
