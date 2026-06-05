# Usage

## Install

1. Copy the plugin folder to `wp-content/plugins/enable-block-editor-for-woocommerce-products/` (or install the distribution ZIP).
2. Ensure WooCommerce is active (required). If it is not, an admin notice appears and the plugin stays inactive in effect.
3. Activate "Enable Block Editor for WooCommerce Products".

That is all. Product edit screens now load in the block editor, and pressing "Update" persists variation edits — no need to click the variations panel "Save changes" button.

## Temporary per-product escape hatch

Each product edit screen shows an **Editor** box with an **"Edit in classic editor"** button. Use it when a third-party panel saves over its own AJAX channel and has **not** been adapted (no saver registered): click it to reopen that product in the classic editor, edit, and save with the panel working as usual. After saving, the product returns to the block editor automatically.

The switch is **temporary and stores nothing** — it lives only in the URL (a `ebefwcp_classic` flag guarded by a nonce). While in the classic editor a **"Switch to block editor"** button is available too. This works in both strategies.

## Choosing the strategy

Default is **Strategy B (bridge)**: Gutenberg on all products + variation save bridge.

To use **Strategy A (classic fallback)** — variable products edit in the classic editor instead — add either:

```php
// wp-config.php
define( 'EBEFWCP_MODE', 'classic' );
```

or

```php
// functions.php
add_filter( 'ebefwcp_mode', fn() => 'classic' );
```

## Extending to other post types

```php
add_filter( 'ebefwcp_post_types', function ( $types ) {
    $types[] = 'my_custom_product';
    return $types;
} );
```

## Adding a saver from another plugin

Register your save routine on `window.ebefwcp`:

```js
window.ebefwcp.registerSaver( {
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
