# Enable Block Editor for WooCommerce Products

Enables the WordPress block editor (Gutenberg) for WooCommerce products and provides a
generic, extensible **saver framework** so plugin data persists when you press "Update".
Its bundled reference adapter fixes WooCommerce variations: variation edits persist on
"Update" without clicking the variations panel "Save changes" button.

By José Conti — more plugins at **[plugins.joseconti.com](https://plugins.joseconti.com)**.

**Why this plugin exists.** WooCommerce is not going to add block-editor support to the
current product editor. Instead, it will eventually release a brand-new product editor
(v3) — a completely fresh interface — but that work is only just starting and may take a
long time to ship. Until that day comes, this plugin lets you edit your WooCommerce products
with the block editor (Gutenberg) **today**. It is a temporary bridge, not a permanent
replacement: when the new v3 product editor is finally released, you can simply deactivate
this plugin.

This also addresses the silent data loss in WooCommerce issue
[#35242](https://github.com/woocommerce/woocommerce/issues/35242), which will not be fixed
in the current editor: WooCommerce does not support the core block editor for products, so
panels that save over their own AJAX channel can lose data on "Update". This plugin bridges
that gap in the meantime.

## What actually breaks in Gutenberg (and what does not)

When the block editor is enabled for products, pressing "Update" saves the post over REST.
Two kinds of third-party data behave differently:

1. **Standard meta boxes** that save on `save_post` reading `$_POST` (the common case: a new
   tab or meta box with fields) **already persist** in Gutenberg, via WordPress' meta box
   compatibility layer. They need nothing from this plugin.
2. **Save routines bound to the classic form submit via a private AJAX channel** (WooCommerce
   variations, or a panel with its own AJAX save/actions) **break**, because that submit event
   does not exist in the block editor. There is no universal auto-capture for these — each
   plugin has its own AJAX/nonce/dirty-tracking. The generic solution is a **savers registry**
   that each plugin opts into.

**This plugin is that framework.** The WooCommerce variations saver is just the bundled
reference adapter, registered through the same public API any third party uses.

## Requirements

- WordPress 6.4 or newer
- PHP 7.4 or newer
- WooCommerce 7.0 or newer (required — `Requires Plugins: woocommerce`)

The plugin only uses long-stable APIs (`use_block_editor_for_post_type`, `wp.data`,
`wp.hooks`), available since WordPress 5.0, so it is not tied to a recent WordPress release.
Validated against WordPress 7.0 and WooCommerce 10.8.1.

## Install

Copy to `wp-content/plugins/enable-block-editor-for-woocommerce-products/` and activate. WooCommerce must be
active. See [docs/usage.md](docs/usage.md).

## How it works

The bridge listens to the Gutenberg save cycle (`wp.data.subscribe`, the saving→saved
transition, autosaves ignored). On each save it runs the registered savers; each saver
re-triggers a native save (typically by clicking the plugin's own button) only when its rows
are dirty. The bundled adapter clicks WooCommerce's `button.save-variation-changes` when there
are `.variation-needs-update` rows, firing WooCommerce's own `woocommerce_save_variations`
AJAX (which carries its nonce and capability checks). The plugin never serializes fields by
hand and adds no REST endpoints.

## Two strategies

- **Bridge (default):** Gutenberg on all products + the variation save bridge.
- **Classic (fallback):** variable products edit in the classic editor; the bridge is not
  loaded. Enable with `define( 'EBEFWCP_MODE', 'classic' );` or the `ebefwcp_mode` filter.

## Extending (for plugin developers)

Register your own saver through the public API exposed on `window.ebefwcp`:

```js
// Declarative: "when these rows are dirty, click this button" (idempotent).
window.ebefwcp.registerSaver( {
    id: 'my-plugin/my-panel',
    dirtySelector: '#my_panel .my-row.needs-update',
    buttonSelector: 'button.my-plugin-save'
} );
```

- Full reference: [docs/api/js-filters.md](docs/api/js-filters.md).
- If your plugin saves through its own AJAX call, read the step-by-step guide:
  [docs/api/ajax-savers-guide.md](docs/api/ajax-savers-guide.md).
- PHP filters, actions and constants: [docs/api/php-filters.md](docs/api/php-filters.md).

## Edge cases and limitations

- **Panel/tab never opened:** a saver only acts when it finds its own dirty rows in the DOM.
  If the panel was never opened (no rows loaded), it is a safe no-op — the same behavior as
  WooCommerce natively. This keeps the framework agnostic; each saver owns its dirty detection.
- **Paginated variations:** only dirty rows on the current page are saved, mirroring
  WooCommerce exactly. The plugin does not invent cross-page saving.
- **Product switched to "variable" live:** under the default bridge mode the product stays in
  Gutenberg and the delegated handlers keep working.
- **No universal auto-capture:** a plugin whose save is bound to the classic form submit must
  opt in by registering a saver. This is a design boundary, not a defect.
- **Coupling to WooCommerce internals:** the bundled adapter depends on the non-contractual
  selectors `.variation-needs-update` and `button.save-variation-changes`. They have been
  stable for years; the test suite includes a guard test that flags drift after WooCommerce
  updates.

## Development (playground and tests)

The playground uses [`@wordpress/env`](https://www.npmjs.com/package/@wordpress/env) (Docker
required) and the tests use [Playwright](https://playwright.dev/).

```bash
npm install
npm run env:start          # start WordPress + WooCommerce + this plugin
npm run seed               # create the variable and simple fixture products
npm run test:e2e           # run the E2E suite
npm run env:stop
```

The suite reproduces the bug first (red baseline with the bridge disabled) and then proves
the fix (green): the headline variation test, non-regression (simple product fields and a
third-party standard meta box persist), the declarative-API test (a third-party AJAX panel
persists), extensibility (the low-level filter), idempotency, and the WooCommerce selector
guard.

## Documentation

- [docs/usage.md](docs/usage.md) — install, modes, extending
- [docs/api/](docs/api/) — JS and PHP extension points, and the AJAX integration guide

## Author and more plugins

Built by José Conti. Find this and other WordPress / WooCommerce plugins at
**[plugins.joseconti.com](https://plugins.joseconti.com)**.

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
