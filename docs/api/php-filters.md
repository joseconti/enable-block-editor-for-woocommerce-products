# PHP API — filters, actions, constants

Prefix: `gfwcp_`. Add these to your theme's `functions.php` or your own plugin.

## Constant `GFWCP_MODE`

Select the strategy without code at runtime (e.g. in `wp-config.php`):

```php
define( 'GFWCP_MODE', 'classic' ); // 'bridge' (default) or 'classic'
```

The `gfwcp_mode` filter wins over the constant.

## Filter `gfwcp_mode`

Override the strategy programmatically.

```php
add_filter( 'gfwcp_mode', function ( $mode ) {
    return 'classic'; // force Strategy A (variable products use the classic editor)
} );
```

## Filter `gfwcp_post_types`

Change which post types get the block editor + save bridge (default `array( 'product' )`).

```php
add_filter( 'gfwcp_post_types', function ( $post_types ) {
    $post_types[] = 'my_custom_product';
    return $post_types;
} );
```

## Filter `gfwcp_route_to_classic`

Strategy A only. Decide per post whether it routes to the classic editor.

```php
add_filter( 'gfwcp_route_to_classic', function ( $route_to_classic, $post ) {
    // Keep ALL products in Gutenberg even under classic mode:
    return false;
}, 10, 2 );
```

## Action `gfwcp_before_enqueue` / `gfwcp_after_enqueue`

Strategy B only. Fire around the save-bridge enqueue; receive the current `WP_Screen`.

```php
add_action( 'gfwcp_after_enqueue', function ( $screen ) {
    wp_enqueue_script( 'my-extra-saver', /* ... */ );
} );
```

This is the recommended place to enqueue a script that registers a JS saver, because it runs
only on product block-editor screens and after `gfwcp-save-bridge` (so `window.gfwcp` exists).
See [ajax-savers-guide.md](ajax-savers-guide.md).
