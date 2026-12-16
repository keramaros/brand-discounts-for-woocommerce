<?php
/**
 * Remove plugin data on uninstall, only if "Delete all plugin data" is checked in the settings.
 * By default the data is kept, so deleting and reinstalling the plugin (or deleting a leftover
 * copy of it) never loses rules or settings.
 *
 * @package KBDC
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

$kbdc_settings = get_option('kbdc_settings', array());
if (!is_array($kbdc_settings) || empty($kbdc_settings['delete_data'])) {
    return;
}

delete_option('kbdc_rules');
delete_option('kbdc_settings');
delete_post_meta_by_key('_kbdc_exclude');

// Variation price caches include our rules in their hash; clear them so prices recalculate.
if (function_exists('wc_delete_product_transients')) {
    wc_delete_product_transients();
}
