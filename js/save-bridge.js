/**
 * Enable Block Editor for WooCommerce Products — save bridge (generic saver framework).
 *
 * The block editor has no `form#post`, so save routines that other plugins bind to
 * the classic form submit (a private AJAX channel, like WooCommerce's
 * `woocommerce_save_variations`) never fire when pressing "Update". Standard meta
 * boxes that save on `save_post` reading $_POST DO persist (WordPress' meta box
 * compatibility layer posts them); only AJAX-on-submit routines break.
 *
 * This script listens to the Gutenberg save cycle and runs a list of registered
 * "savers". Each saver re-triggers a native save (typically by clicking the plugin's
 * own "save" button when its rows are dirty). It is a GENERIC framework: the bundled
 * WooCommerce variations saver is just the reference adapter, registered through the
 * same public API any third party uses.
 *
 * Public API (available on `window.ebefwcp` once this script has loaded):
 *
 *   // Declarative: "when these rows are dirty, click this button" (idempotent).
 *   window.ebefwcp.registerSaver( {
 *       id: 'my-plugin/my-panel',
 *       dirtySelector: '#my_panel .my-row.needs-update',
 *       buttonSelector: 'button.my-plugin-save'
 *   } );
 *
 *   // Full control (for AJAX that is not a simple button click).
 *   window.ebefwcp.registerSaver( {
 *       id: 'my-plugin/custom',
 *       run: function () {
 *           if ( ! jQuery( '#my_panel .dirty' ).length ) { return false; } // stay idempotent
 *           // trigger your own save; return true if you acted.
 *           return true;
 *       }
 *   } );
 *
 * Low-level escape hatch (function savers) via the `ebefwcp.productSavers` JS filter:
 *
 *   wp.hooks.addFilter( 'ebefwcp.productSavers', 'my-plugin/my-saver', function ( savers ) {
 *       savers.push( function () { return false; } );
 *       return savers;
 *   } );
 *
 * Set `window.EBEFWCP_DEBUG = true` to surface saver errors via console.warn.
 *
 * @package EnableBlockEditorForWooCommerceProducts
 * @since   0.3.0
 */
( function ( wp, $ ) {
	'use strict';

	if ( ! wp || ! wp.data || ! $ ) {
		return;
	}

	var editor = wp.data.select( 'core/editor' );
	if ( ! editor || typeof editor.isSavingPost !== 'function' ) {
		return;
	}

	// Registered savers, in registration order, de-duplicated by id.
	var registered = [];

	/**
	 * Build an idempotent saver from a declarative { dirtySelector, buttonSelector }.
	 *
	 * It only acts when matching dirty nodes exist (mirroring native dirty-tracking),
	 * so a panel/tab that was never opened — and therefore has no rows in the DOM — is
	 * a safe no-op. Each saver owns its own dirty detection; the framework stays
	 * agnostic to what the third party renders (a tab, a meta box, a custom panel).
	 *
	 * @param {string} dirtySelector  Selector matching the plugin's dirty rows.
	 * @param {string} buttonSelector Selector for the plugin's own save button.
	 * @return {Function} A saver returning true if it triggered a save, false otherwise.
	 */
	function buildDomSaver( dirtySelector, buttonSelector ) {
		return function () {
			if ( ! $( dirtySelector ).length ) {
				return false;
			}

			var $btn = $( buttonSelector );
			if ( ! $btn.length ) {
				return false;
			}

			$btn.prop( 'disabled', false ).trigger( 'click' );
			return true;
		};
	}

	/**
	 * Register a saver. Accepts either a declarative descriptor
	 * ({ id, dirtySelector, buttonSelector }) or a full-control one ({ id, run }).
	 *
	 * @param {Object} config Saver descriptor.
	 * @return {boolean} True if registered, false if invalid or a duplicate id.
	 */
	function registerSaver( config ) {
		if ( ! config || ! config.id ) {
			return false;
		}

		for ( var i = 0; i < registered.length; i++ ) {
			if ( registered[ i ].ebefwcpId === config.id ) {
				return false;
			}
		}

		var fn;
		if ( typeof config.run === 'function' ) {
			fn = config.run;
		} else if ( config.dirtySelector && config.buttonSelector ) {
			fn = buildDomSaver( config.dirtySelector, config.buttonSelector );
		} else {
			return false;
		}

		fn.ebefwcpId = config.id;
		registered.push( fn );
		return true;
	}

	/**
	 * Build the list of savers to run, re-evaluated on every save so that savers
	 * added after load (and the low-level filter) are always honored.
	 *
	 * @return {Function[]} Array of saver callbacks.
	 */
	function getSavers() {
		var savers = registered.slice();

		if ( wp.hooks && typeof wp.hooks.applyFilters === 'function' ) {
			savers = wp.hooks.applyFilters( 'ebefwcp.productSavers', savers );
		}

		return Array.isArray( savers ) ? savers : [];
	}

	/**
	 * Run every saver. A throwing saver must not stop the others.
	 *
	 * @return {void}
	 */
	function runSavers() {
		getSavers().forEach( function ( saver ) {
			if ( typeof saver !== 'function' ) {
				return;
			}
			try {
				saver();
			} catch ( e ) {
				if ( true === window.EBEFWCP_DEBUG && window.console && window.console.warn ) {
					window.console.warn( 'ebefwcp: a saver threw an error', e );
				}
			}
		} );
	}

	// Bundled reference adapter: WooCommerce product variations. Registered through
	// the same public API third parties use (dogfooding the generic framework).
	registerSaver( {
		id: 'woocommerce/variations',
		dirtySelector: '#variable_product_options .woocommerce_variations .variation-needs-update',
		buttonSelector: 'button.save-variation-changes',
	} );

	// Expose the public API.
	window.ebefwcp = window.ebefwcp || {};
	window.ebefwcp.registerSaver = registerSaver;
	window.ebefwcp.getSavers = getSavers;

	// Detect the transition from "saving" to "saved", ignoring autosaves.
	var wasSaving = false;
	wp.data.subscribe( function () {
		var isSaving = editor.isSavingPost() && ! editor.isAutosavingPost();

		if ( wasSaving && ! isSaving ) {
			runSavers();
		}

		wasSaving = isSaving;
	} );
} )( window.wp, window.jQuery );
