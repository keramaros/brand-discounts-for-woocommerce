<?php
/**
 * Price engine: matches products against rules and filters prices.
 *
 * @package KBDC
 */

defined('ABSPATH') || exit;

/**
 * Applies discount rules to product prices.
 */
final class KBDC_Engine
{

    /**
     * Singleton.
     *
     * @var KBDC_Engine|null
     */
    private static $instance = null;

    /**
     * Active rules with hierarchical term ids expanded (lazy).
     *
     * @var array[]|null
     */
    private $prepared = null;

    /**
     * Matching rules per product id.
     *
     * @var array<int,array[]>
     */
    private $match_cache = array();

    /**
     * Resolved discount per product id + regular price.
     *
     * @var array<string,array|null>
     */
    private $discount_cache = array();

    /**
     * Settings.
     *
     * @var array|null
     */
    private $settings = null;

    /**
     * Signature for variation price cache hashes.
     *
     * @var string|null
     */
    private $signature = null;

    /**
     * Get instance.
     *
     * @return KBDC_Engine
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register hooks.
     */
    public function init()
    {
        // Simple / external products and single variations.
        add_filter('woocommerce_product_get_price', array($this, 'filter_price'), 99, 2);
        add_filter('woocommerce_product_get_sale_price', array($this, 'filter_price'), 99, 2);
        add_filter('woocommerce_product_variation_get_price', array($this, 'filter_price'), 99, 2);
        add_filter('woocommerce_product_variation_get_sale_price', array($this, 'filter_price'), 99, 2);

        // Variable product price ranges (cached by WooCommerce in transients keyed by the hash below).
        add_filter('woocommerce_variation_prices_price', array($this, 'filter_variation_price'), 99, 3);
        add_filter('woocommerce_variation_prices_sale_price', array($this, 'filter_variation_price'), 99, 3);
        add_filter('woocommerce_get_variation_prices_hash', array($this, 'variation_prices_hash'), 99, 1);

        add_filter('woocommerce_sale_flash', array($this, 'sale_flash'), 20, 3);

        // Rules changed during this request (e.g. saved via AJAX): reset caches.
        add_action('update_option_' . KBDC_Rules::OPTION, array($this, 'reset'));
        add_action('update_option_' . KBDC_Rules::SETTINGS_OPTION, array($this, 'reset'));
    }

    /**
     * Clear in-memory caches.
     */
    public function reset()
    {
        $this->prepared = null;
        $this->settings = null;
        $this->signature = null;
        $this->match_cache = array();
        $this->discount_cache = array();
    }

    /**
     * Settings.
     *
     * @return array
     */
    public function settings()
    {
        if (null === $this->settings) {
            $this->settings = KBDC_Rules::settings();
        }
        return $this->settings;
    }

    /**
     * Use specific settings for the rest of this request (admin preview).
     *
     * @param array $settings Sanitized settings.
     */
    public function use_settings(array $settings)
    {
        $this->reset();
        $this->settings = $settings;
    }

    /**
     * Product types the discount is applied to directly.
     *
     * @return string[]
     */
    private function supported_types()
    {
        return (array)apply_filters('kbdc_supported_product_types', array('simple', 'variation', 'external'));
    }

    /* ---------------------------------------------------------------------
     * Price filters
     * ------------------------------------------------------------------- */

    /**
     * Filter get_price() / get_sale_price() in view context.
     *
     * @param mixed $price Price.
     * @param WC_Product $product Product.
     * @return mixed
     */
    public function filter_price($price, $product)
    {
        $discount = $this->get_discount($product);
        return $discount ? $this->format($discount['price']) : $price;
    }

    /**
     * Filter variation prices used to build variable product price ranges.
     *
     * @param mixed $price Price.
     * @param WC_Product $variation Variation.
     * @return mixed
     */
    public function filter_variation_price($price, $variation)
    {
        return $this->filter_price($price, $variation);
    }

    /**
     * Make WooCommerce's variation price transient depend on our rules and today's date.
     *
     * @param array $hash Hash parts.
     * @return array
     */
    public function variation_prices_hash($hash)
    {
        $hash = (array)$hash;
        $hash[] = 'kbdc-' . $this->signature();
        return $hash;
    }

    /**
     * Signature of everything that can change prices.
     *
     * @return string
     */
    private function signature()
    {
        if (null === $this->signature) {
            $this->signature = md5(
                wp_json_encode(
                    array(
                        get_option(KBDC_Rules::OPTION, array()),
                        $this->settings(),
                        current_time('Y-m-d'),
                    )
                )
            );
        }
        return $this->signature;
    }

    /**
     * Format a price as WooCommerce stores it.
     *
     * @param float $price Price.
     * @return string
     */
    private function format($price)
    {
        return wc_format_decimal($price, wc_get_price_decimals());
    }

    /* ---------------------------------------------------------------------
     * Discount resolution
     * ------------------------------------------------------------------- */

    /**
     * Resolve the discount that applies to a product (simple, external or variation).
     *
     * @param WC_Product $product Product.
     * @return array{price:float,rule:array}|null
     */
    public function get_discount($product)
    {
        if (!$product instanceof WC_Product || !in_array($product->get_type(), $this->supported_types(), true)) {
            return null;
        }

        $regular = $product->get_regular_price('edit');
        if ('' === $regular || !is_numeric($regular) || (float)$regular <= 0) {
            return null;
        }

        $cache_key = $product->get_id() . '|' . $regular;
        if (array_key_exists($cache_key, $this->discount_cache)) {
            return $this->discount_cache[$cache_key];
        }

        $result = null;

        // The product's own sale ("product offer") always wins.
        if (!$product->is_on_sale('edit')) {
            $rules = $this->matching_rules($this->rule_product_id($product));
            $result = $this->resolve($rules, (float)$regular);
        }

        /**
         * Filter the resolved discount for a product.
         *
         * @param array|null $result ['price' => float, 'rule' => array] or null.
         * @param WC_Product $product Product.
         * @param float $regular Regular price.
         */
        $result = apply_filters('kbdc_product_discount', $result, $product, (float)$regular);

        $this->discount_cache[$cache_key] = $result;
        return $result;
    }

    /**
     * Product id used for rule matching (variations use their parent).
     *
     * @param WC_Product $product Product.
     * @return int
     */
    public function rule_product_id($product)
    {
        return $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    }

    /**
     * Calculate the final price for a regular price and the matching rules.
     *
     * 1. Non-stackable rules: one winner (best price, or first match in priority mode).
     * 2. Stackable rules: applied on top, in list order, each on the already discounted price.
     * 3. Optional maximum total discount cap.
     * 4. Optional price rounding.
     *
     * @param array[] $rules Matching rules in priority order.
     * @param float $regular Regular price.
     * @return array{price:float,rule:array,rules:array[]}|null `rule` is the main (first applied) rule, `rules` all applied rules.
     */
    public function resolve(array $rules, $regular)
    {
        $regular = (float)$regular;
        $settings = $this->settings();
        $priority = 'priority' === $settings['mode'];

        // 1. Winner among exclusive rules.
        $best = null;
        foreach ($rules as $rule) {
            if (!empty($rule['stackable'])) {
                continue;
            }
            $price = self::apply_rule($rule, $regular);
            if (null === $price || $price >= $regular) {
                continue;
            }
            // Strict "<" keeps the higher-priority rule on ties.
            if (null === $best || $price < $best['price']) {
                $best = array(
                    'price' => $price,
                    'rule' => $rule,
                );
            }
            if ($priority) {
                break;
            }
        }

        $price = $best ? $best['price'] : $regular;
        $applied = $best ? array($best['rule']) : array();

        // 2. Stackable rules on top.
        foreach ($rules as $rule) {
            if (empty($rule['stackable'])) {
                continue;
            }
            $stacked = self::apply_rule($rule, $price);
            if (null === $stacked || $stacked >= $price) {
                continue;
            }
            $price = $stacked;
            $applied[] = $rule;
        }

        if (!$applied) {
            return null;
        }

        // 3. Cap.
        $floor = null;
        if ($settings['max_discount'] > 0) {
            $floor = round($regular * (1 - $settings['max_discount'] / 100), wc_get_price_decimals());
            $price = max($price, $floor);
        }

        // 4. Rounding.
        $price = $this->round_price($price, $regular, $floor);

        if ($price >= $regular) {
            return null;
        }

        return array(
            'price' => $price,
            'rule' => $applied[0],
            'rules' => $applied,
        );
    }

    /**
     * Round a discounted price to the configured ending (e.g. 84.37 → 83.99).
     *
     * The result always stays below the regular price, above zero and (when a cap is set)
     * not below the cap floor; otherwise the unrounded price is kept.
     *
     * @param float $price Discounted price.
     * @param float $regular Regular price.
     * @param float|null $floor Lowest allowed price (max discount cap), or null.
     * @return float
     */
    public function round_price($price, $regular, $floor = null)
    {
        $settings = $this->settings();
        if ('' === $settings['rounding']) {
            return $price;
        }

        $ending = (float)$settings['rounding'];
        $eps = 0.00001;

        $down = floor($price) + $ending;
        if ($down > $price + $eps) {
            --$down;
        }
        $up = $down + 1;
        if (abs($down - $price) < $eps) {
            $up = $down; // Already has the ending.
        }

        $candidates = 'nearest' === $settings['rounding_mode'] && ($up - $price) < ($price - $down)
            ? array($up, $down)
            : array($down, $up); // "Down" prefers the lower price; "up" is only a fallback for the cap.

        foreach ($candidates as $candidate) {
            if ($candidate > 0 && $candidate < $regular && (null === $floor || $candidate >= $floor - $eps)) {
                return round($candidate, wc_get_price_decimals());
            }
        }

        return $price;
    }

    /**
     * Discounted price for a rule, or null if the rule cannot apply to this price.
     *
     * @param array $rule Rule.
     * @param float $regular Regular price.
     * @return float|null
     */
    public static function apply_rule(array $rule, $regular)
    {
        $amount = (float)$rule['amount'];
        if ($amount <= 0) {
            return null;
        }

        if ('fixed' === $rule['type']) {
            $price = $regular - $amount;
            // Never give a product away because a fixed discount is larger than its price.
            if ($price <= 0 && !apply_filters('kbdc_allow_free_products', false, $rule, $regular)) {
                return null;
            }
        } else {
            $price = $regular * (1 - min(100, $amount) / 100);
        }

        return max(0, round($price, wc_get_price_decimals()));
    }

    /* ---------------------------------------------------------------------
     * Matching
     * ------------------------------------------------------------------- */

    /**
     * Active rules matching a product (parent id), in priority order.
     *
     * @param int $product_id Product id (not variation).
     * @param bool $ignore_exclude Ignore the per-product "exclude" flag.
     * @return array[]
     */
    public function matching_rules($product_id, $ignore_exclude = false)
    {
        $product_id = (int)$product_id;
        if (!$product_id) {
            return array();
        }

        if (!$ignore_exclude && 'yes' === get_post_meta($product_id, KBDC_Rules::EXCLUDE_META, true)) {
            return array();
        }

        if (isset($this->match_cache[$product_id])) {
            return $this->match_cache[$product_id];
        }

        $rules = $this->prepared_rules();
        if (!$rules) {
            $this->match_cache[$product_id] = array();
            return array();
        }

        $terms = array();
        foreach (KBDC_Rules::term_groups() as $group => $taxonomy) {
            $terms[$group] = taxonomy_exists($taxonomy) ? array_map('intval', wc_get_product_term_ids($product_id, $taxonomy)) : array();
        }

        $matches = array();
        foreach ($rules as $rule) {
            if (self::rule_matches($rule, $product_id, $terms)) {
                $matches[] = $rule;
            }
        }

        $this->match_cache[$product_id] = $matches;
        return $matches;
    }

    /**
     * Does a (prepared) rule match a product?
     *
     * Logic: exclusions always win. Then "all products" matches everything; otherwise
     * a hand-picked product matches, or the product must match every filled-in term group
     * (brands AND categories AND tags), where any term inside a group is enough.
     *
     * @param array $rule Rule.
     * @param int $product_id Product id.
     * @param array $terms Product term ids by group.
     * @return bool
     */
    public static function rule_matches(array $rule, $product_id, array $terms)
    {
        if (in_array($product_id, $rule['exclude_products'], true)) {
            return false;
        }
        foreach ($terms as $group => $ids) {
            if ($rule['exclude_' . $group] && array_intersect($ids, $rule['exclude_' . $group])) {
                return false;
            }
        }

        if ('all' === $rule['scope']) {
            return true;
        }
        if (in_array($product_id, $rule['include_products'], true)) {
            return true;
        }

        $has_term_condition = false;
        foreach ($terms as $group => $ids) {
            if (!$rule['include_' . $group]) {
                continue;
            }
            $has_term_condition = true;
            if (!array_intersect($ids, $rule['include_' . $group])) {
                return false;
            }
        }

        return $has_term_condition;
    }

    /**
     * Active rules with child terms of hierarchical taxonomies added.
     *
     * @return array[]
     */
    private function prepared_rules()
    {
        if (null !== $this->prepared) {
            return $this->prepared;
        }

        $this->prepared = array();
        foreach (KBDC_Rules::active() as $rule) {
            $this->prepared[] = self::expand_terms($rule);
        }
        return $this->prepared;
    }

    /**
     * Add descendants of selected terms (e.g. sub-categories) to a rule.
     *
     * @param array $rule Rule.
     * @return array
     */
    public static function expand_terms(array $rule)
    {
        foreach (KBDC_Rules::term_groups() as $group => $taxonomy) {
            if (!taxonomy_exists($taxonomy) || !is_taxonomy_hierarchical($taxonomy)) {
                continue;
            }
            foreach (array('include_', 'exclude_') as $prefix) {
                $ids = $rule[$prefix . $group];
                foreach ($rule[$prefix . $group] as $term_id) {
                    $children = get_term_children($term_id, $taxonomy);
                    if (is_array($children)) {
                        $ids = array_merge($ids, array_map('intval', $children));
                    }
                }
                $rule[$prefix . $group] = array_values(array_unique($ids));
            }
        }
        return $rule;
    }

    /* ---------------------------------------------------------------------
     * Sale badge
     * ------------------------------------------------------------------- */

    /**
     * Replace "Sale!" with the discount percentage.
     *
     * @param string $html Badge HTML.
     * @param mixed $post Post.
     * @param WC_Product $product Product.
     * @return string
     */
    public function sale_flash($html, $post, $product)
    {
        if (!$this->settings()['badge'] || !$product instanceof WC_Product) {
            return $html;
        }

        $percents = array();
        if ($product->is_type('variable')) {
            $prices = $product->get_variation_prices();
            foreach ($prices['regular_price'] as $id => $regular) {
                $percents[] = self::percent($regular, isset($prices['price'][$id]) ? $prices['price'][$id] : $regular);
            }
        } elseif (!$product->is_type('grouped')) {
            $percents[] = self::percent($product->get_regular_price(), $product->get_price());
        }

        $percents = array_filter($percents);
        if (!$percents) {
            return $html;
        }

        $max = max($percents);
        if (count(array_unique($percents)) > 1) {
            /* translators: %d: discount percentage */
            $text = sprintf(__('Up to -%d%%', 'kbdc-brand-discounts-for-woocommerce'), $max);
        } else {
            /* translators: %d: discount percentage */
            $text = sprintf(__('-%d%%', 'kbdc-brand-discounts-for-woocommerce'), $max);
        }

        return '<span class="onsale kbdc-onsale">' . esc_html($text) . '</span>';
    }

    /**
     * Rounded discount percentage.
     *
     * @param mixed $regular Regular price.
     * @param mixed $price Current price.
     * @return int
     */
    private static function percent($regular, $price)
    {
        $regular = (float)$regular;
        $price = (float)$price;
        if ($regular <= 0 || $price >= $regular) {
            return 0;
        }
        return (int)round(($regular - $price) / $regular * 100);
    }
}
