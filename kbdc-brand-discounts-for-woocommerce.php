<?php
/**
 * Plugin Name:          Brand Discounts for WooCommerce
 * Plugin URI:           https://keramaros.gr
 * Description:          Automatic percentage or fixed-amount discounts by brand, category, tag or product, with scheduling and drag &amp; drop priority. A product's own sale price always takes precedence.
 * Version:              1.0.0
 * Author:               Keramaros Antonios, Claude (Anthropic)
 * Author URI:           https://keramaros.gr
 * Text Domain:          kbdc-brand-discounts-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.6
 * WC tested up to:      10.4
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:           https://github.com/antoniskeramaros/kbdc-brand-discounts-for-woocommerce
 *
 * @package KBDC
 */

defined('ABSPATH') || exit;

define('KBDC_VERSION', '1.0.0');
define('KBDC_FILE', __FILE__);
define('KBDC_DIR', plugin_dir_path(__FILE__));
define('KBDC_URL', plugin_dir_url(__FILE__));

// Updates from GitHub releases, keeping the plugin folder name (generic drop-in, see the file header).
(require KBDC_DIR . 'includes/github-updater.php')(KBDC_FILE);

/**
 * Taxonomy used for brands. WooCommerce core (9.6+) registers `product_brand`.
 * Filterable so the plugin can also be used with third-party brand plugins (e.g. `pwb-brand`).
 *
 * @return string
 */
function kbdc_brand_taxonomy()
{
    return (string)apply_filters('kbdc_brand_taxonomy', 'product_brand');
}

// Declare compatibility with WooCommerce features (we only filter product prices).
add_action(
    'before_woocommerce_init',
    static function () {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', KBDC_FILE, true);
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', KBDC_FILE, true);
        }
    }
);

add_action(
    'plugins_loaded',
    static function () {
        if (!class_exists('WooCommerce')) {
            add_action(
                'admin_notices',
                static function () {
                    echo '<div class="notice notice-error"><p>' . esc_html__('KBDC Brand Discounts requires WooCommerce to be installed and active.', 'kbdc-brand-discounts-for-woocommerce') . '</p></div>';
                }
            );
            return;
        }

        require_once KBDC_DIR . 'includes/class-kbdc-rules.php';
        require_once KBDC_DIR . 'includes/class-kbdc-engine.php';

        KBDC_Engine::instance()->init();

        if (is_admin()) {
            require_once KBDC_DIR . 'includes/class-kbdc-admin.php';
            (new KBDC_Admin())->init();
        }
    }
);

add_action(
    'init',
    static function () {
        load_plugin_textdomain('kbdc-brand-discounts-for-woocommerce', false, dirname(plugin_basename(KBDC_FILE)) . '/languages');
    }
);

add_filter(
    'plugin_action_links_' . plugin_basename(__FILE__),
    static function ($links) {
        array_unshift(
            $links,
            '<a href="' . esc_url(admin_url('admin.php?page=kbdc-discounts')) . '">' . esc_html__('Discount rules', 'kbdc-brand-discounts-for-woocommerce') . '</a>'
        );
        return $links;
    }
);
