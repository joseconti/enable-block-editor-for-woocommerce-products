# Usage

## Install

1. Copy the plugin folder to `wp-content/plugins/gutenberg-for-wc-products/` (or install the distribution ZIP).
2. Ensure WooCommerce is active (required). If it is not, an admin notice appears and the plugin stays inactive in effect.
3. Activate "Gutenberg For WC Products".

That is all. Product edit screens now load in the block editor, and pressing "Update" persists variation edits — no need to click the variations panel "Save changes" button.

## Choosing the strategy

Default is **Strategy B (bridge)**: Gutenberg on all products + variation save bridge.

To use **Strategy A (classic fallback)** — variable products edit in the classic editor instead — add either:

```php
// wp-config.php
define( 'GFWCP_MODE', 'classic' );
```

or

```php
// functions.php
add_filter( 'gfwcp_mode', fn() => 'classic' );
```

## Extending to other post types

```php
add_filter( 'gfwcp_post_types', function ( $types ) {
    $types[] = 'my_custom_product';
    return $types;
} );
```

## Adding a saver from another plugin

Register your save routine on `window.gfwcp`:

```js
window.gfwcp.registerSaver( {
    id: 'my-plugin/my-panel',
    dirtySelector: '#my_panel .my-row.needs-update',
    buttonSelector: 'button.my-plugin-save'
} );
```

- Full reference: [api/js-filters.md](api/js-filters.md).
- If your plugin saves via its own AJAX call: [api/ajax-savers-guide.md](api/ajax-savers-guide.md).

A standard meta box whose fields are saved on `save_post` reading `$_POST` needs nothing — it
already persists on "Update" via WordPress' meta box compatibility layer.

## Limitations

- A saver only acts on rows actually loaded in its panel (same as WooCommerce's native
  behavior). If the panel/tab was never opened, there are no rows to save — a safe no-op.
- Paginated variations save only the dirty rows on the current page, mirroring WooCommerce.
- The bundled saver depends on WooCommerce-internal selectors; recheck after major WooCommerce
  updates (the guard test flags drift).
