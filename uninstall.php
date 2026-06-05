<?php
/**
 * Uninstall routine for Enable Block Editor for WooCommerce Products.
 *
 * The plugin stores no options, no custom tables and no post meta of its own:
 * it only re-triggers WooCommerce's native save. There is therefore nothing to
 * remove on uninstall. This file exists so the uninstall surface is explicit and
 * future settings (if ever added) have a home.
 *
 * @package EnableBlockEditorForWooCommerceProducts
 */

// Exit if not called by WordPress during uninstall.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Nothing to remove today. If persistent settings are ever added, delete them here
// with delete_option() / delete_site_option(), respecting multisite.
