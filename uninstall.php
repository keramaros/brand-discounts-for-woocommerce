<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package KBDC
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('kbdc_rules');
delete_option('kbdc_settings');
delete_post_meta_by_key('_kbdc_exclude');

// Variation price caches include our rules in their hash; clear them so prices recalculate.
if (function_exists('wc_delete_product_transients')) {
    wc_delete_product_transients();
}
