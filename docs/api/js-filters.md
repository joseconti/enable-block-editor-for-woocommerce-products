# JavaScript API — savers registry

A "saver" runs every time Gutenberg finishes saving a product (autosaves excluded). It
re-triggers a native save routine that the block editor would otherwise skip. There are two
ways to register one: the declarative `window.ebefwcp.registerSaver(...)` API (recommended) and
the low-level `ebefwcp.productSavers` filter (escape hatch).

Enqueue your script with `ebefwcp-save-bridge` as a dependency (so `window.ebefwcp` exists), on
the same block-editor screens. The bundled WooCommerce variations saver is itself registered
through this same API.

## `window.ebefwcp.registerSaver( config )` (recommended)

### Declarative form: dirty rows + a button

The most common case — "when these rows are dirty, click this button" — needs no logic:

```js
window.ebefwcp.registerSaver( {
    id: 'my-plugin/my-panel',            // unique; duplicate ids are ignored
    dirtySelector: '#my_panel .my-row.needs-update',
    buttonSelector: 'button.my-plugin-save'
} );
```

The generated saver is idempotent: if no node matches `dirtySelector` it does nothing
(returns `false`); otherwise it enables and clicks `buttonSelector` (returns `true`).

### Full-control form: your own callback

When your save is not a simple button click (a custom AJAX call, several steps), pass `run`:

```js
window.ebefwcp.registerSaver( {
    id: 'my-plugin/custom',
    run: function () {
        if ( ! jQuery( '#my_panel .dirty' ).length ) {
            return false; // nothing to do — stay idempotent
        }
        // trigger your own save here; return true if you acted.
        return true;
    }
} );
```

If your `run` performs an AJAX request, see
[ajax-savers-guide.md](ajax-savers-guide.md) for the complete, runnable pattern.

## Filter `ebefwcp.productSavers` (low-level)

The registry is `applyFilters( 'ebefwcp.productSavers', savers )` on every save, where `savers`
already contains everything registered with `registerSaver`. Use the filter to add a plain
function saver or to inspect/modify the list:

```js
wp.hooks.addFilter(
    'ebefwcp.productSavers',
    'my-plugin/my-saver',
    function ( savers ) {
        savers.push( function () {
            if ( ! jQuery( '#my_plugin_panel .my-row.needs-update' ).length ) {
                return false; // nothing to do — stay idempotent
            }
            jQuery( 'button.my-plugin-save' ).trigger( 'click' );
            return true;
        } );
        return savers;
    }
);
```

## Notes

- The registry is re-evaluated on every save, so savers added after page load still run.
- Keep savers idempotent: act only when there is dirty state, mirroring WooCommerce's native
  behavior. A panel that was never opened has no rows, so the saver is a safe no-op.
- A saver that throws is caught and does not stop the others; set `window.EBEFWCP_DEBUG = true`
  to surface those errors via `console.warn`. Still handle your own errors.
- The filter must return an array; a non-array return is treated as "no savers".
