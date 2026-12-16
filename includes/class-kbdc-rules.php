<?php
/**
 * Rule storage, sanitizing and status helpers.
 *
 * @package KBDC
 */

defined('ABSPATH') || exit;

/**
 * Rules are stored as an ordered array in a single option. Array order = priority.
 */
final class KBDC_Rules
{

    const OPTION = 'kbdc_rules';
    const SETTINGS_OPTION = 'kbdc_settings';
    const EXCLUDE_META = '_kbdc_exclude';

    /**
     * Term-based target groups: rule key suffix => taxonomy.
     *
     * @return array<string,string>
     */
    public static function term_groups()
    {
        return array(
            'brands' => kbdc_brand_taxonomy(),
            'categories' => 'product_cat',
            'tags' => 'product_tag',
        );
    }

    /**
     * All list-type keys of a rule.
     *
     * @return string[]
     */
    public static function list_keys()
    {
        $keys = array();
        foreach (array('include', 'exclude') as $prefix) {
            foreach (array('brands', 'categories', 'tags', 'products') as $group) {
                $keys[] = $prefix . '_' . $group;
            }
        }
        return $keys;
    }

    /**
     * Default rule shape.
     *
     * @return array
     */
    public static function defaults()
    {
        $rule = array(
            'id' => '',
            'title' => '',
            'enabled' => true,
            'type' => 'percent', // percent|fixed.
            'amount' => 0,
            'date_from' => '',
            'date_to' => '',
            'scope' => 'filtered', // all|filtered.
            'stackable' => false,      // Applied on top of the winning rule.
        );
        foreach (self::list_keys() as $key) {
            $rule[$key] = array();
        }
        return $rule;
    }

    /**
     * All rules in priority order.
     *
     * @return array[]
     */
    public static function all()
    {
        $rules = get_option(self::OPTION, array());
        if (!is_array($rules)) {
            return array();
        }
        return array_values(array_map(array(__CLASS__, 'normalize'), $rules));
    }

    /**
     * Persist rules (already sanitized).
     *
     * @param array[] $rules Rules.
     */
    public static function save(array $rules)
    {
        update_option(self::OPTION, array_values($rules), true);
    }

    /**
     * Global settings.
     *
     * @return array{mode:string,badge:bool,max_discount:float,rounding:string,rounding_mode:string,delete_data:bool}
     */
    public static function settings()
    {
        return self::sanitize_settings(get_option(self::SETTINGS_OPTION, array()));
    }

    /**
     * Price endings available for rounding ('' = no rounding).
     *
     * @return string[]
     */
    public static function rounding_endings()
    {
        return array('', '0.99', '0.95', '0.90', '0.50', '0.00');
    }

    /**
     * Sanitize settings.
     *
     * @param mixed $raw Raw settings.
     * @return array
     */
    public static function sanitize_settings($raw)
    {
        $raw = is_array($raw) ? $raw : array();
        $rounding = isset($raw['rounding']) ? (string)$raw['rounding'] : '';
        $max = isset($raw['max_discount']) ? (float)$raw['max_discount'] : 0;

        return array(
            'mode' => (isset($raw['mode']) && 'priority' === $raw['mode']) ? 'priority' : 'best',
            'badge' => !empty($raw['badge']),
            'max_discount' => min(100, max(0, $max)), // 0 = no cap.
            'rounding' => in_array($rounding, self::rounding_endings(), true) ? $rounding : '',
            'rounding_mode' => (isset($raw['rounding_mode']) && 'nearest' === $raw['rounding_mode']) ? 'nearest' : 'down',
            'delete_data' => !empty($raw['delete_data']), // Off by default: uninstalling keeps the data.
        );
    }

    /**
     * Sanitize and save settings.
     *
     * @param mixed $raw Raw settings.
     * @return array
     */
    public static function save_settings($raw)
    {
        $settings = self::sanitize_settings($raw);
        update_option(self::SETTINGS_OPTION, $settings, true);
        return $settings;
    }

    /**
     * Fill missing keys / fix types on a stored rule.
     *
     * @param mixed $rule Rule.
     * @return array
     */
    public static function normalize($rule)
    {
        $rule = wp_parse_args(is_array($rule) ? $rule : array(), self::defaults());
        foreach (self::list_keys() as $key) {
            $rule[$key] = self::int_list($rule[$key]);
        }
        $rule['enabled'] = (bool)$rule['enabled'];
        $rule['stackable'] = (bool)$rule['stackable'];
        $rule['amount'] = (float)$rule['amount'];
        return $rule;
    }

    /**
     * Sanitize a rule coming from the admin UI.
     *
     * @param mixed $raw Raw rule.
     * @return array
     */
    public static function sanitize($raw)
    {
        $raw = is_array($raw) ? $raw : array();
        $rule = self::defaults();

        $rule['id'] = isset($raw['id']) ? substr(sanitize_key($raw['id']), 0, 40) : '';
        $rule['id'] = '' !== $rule['id'] ? $rule['id'] : 'r' . substr(md5(wp_generate_uuid4()), 0, 12);
        $rule['title'] = isset($raw['title']) ? sanitize_text_field($raw['title']) : '';
        $rule['enabled'] = !empty($raw['enabled']) && 'false' !== $raw['enabled'];
        $rule['type'] = (isset($raw['type']) && 'fixed' === $raw['type']) ? 'fixed' : 'percent';
        $rule['scope'] = (isset($raw['scope']) && 'all' === $raw['scope']) ? 'all' : 'filtered';

        $rule['stackable'] = !empty($raw['stackable']) && 'false' !== $raw['stackable'];

        $amount = isset($raw['amount']) ? (float)wc_format_decimal($raw['amount']) : 0;
        $amount = max(0, $amount);
        if ('percent' === $rule['type']) {
            $amount = min(100, $amount);
        }
        $rule['amount'] = $amount;

        $rule['date_from'] = self::date(isset($raw['date_from']) ? $raw['date_from'] : '');
        $rule['date_to'] = self::date(isset($raw['date_to']) ? $raw['date_to'] : '');

        foreach (self::list_keys() as $key) {
            $rule[$key] = self::int_list(isset($raw[$key]) ? $raw[$key] : array());
        }

        return $rule;
    }

    /**
     * Validate a sanitized rule. Returns a list of human readable errors.
     *
     * @param array $rule Rule.
     * @return string[]
     */
    public static function validate(array $rule)
    {
        $errors = array();
        $name = '' !== $rule['title'] ? $rule['title'] : __('(untitled rule)', 'kbdc-brand-discounts-for-woocommerce');

        if ($rule['amount'] <= 0) {
            /* translators: %s: rule title */
            $errors[] = sprintf(__('%s: the discount amount must be greater than zero.', 'kbdc-brand-discounts-for-woocommerce'), $name);
        }
        if ($rule['date_from'] && $rule['date_to'] && $rule['date_from'] > $rule['date_to']) {
            /* translators: %s: rule title */
            $errors[] = sprintf(__('%s: the start date is after the end date.', 'kbdc-brand-discounts-for-woocommerce'), $name);
        }
        return $errors;
    }

    /**
     * Whether a rule has at least one include condition.
     *
     * @param array $rule Rule.
     * @return bool
     */
    public static function has_targets(array $rule)
    {
        foreach (array('brands', 'categories', 'tags', 'products') as $group) {
            if (!empty($rule['include_' . $group])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Rule status: active|scheduled|expired|disabled|incomplete.
     *
     * @param array $rule Rule.
     * @param string|null $today Y-m-d in site timezone.
     * @return string
     */
    public static function status(array $rule, $today = null)
    {
        $today = $today ? $today : current_time('Y-m-d');

        if (empty($rule['enabled'])) {
            return 'disabled';
        }
        if ($rule['amount'] <= 0 || ('filtered' === $rule['scope'] && !self::has_targets($rule))) {
            return 'incomplete';
        }
        if ($rule['date_from'] && $today < $rule['date_from']) {
            return 'scheduled';
        }
        if ($rule['date_to'] && $today > $rule['date_to']) {
            return 'expired';
        }
        return 'active';
    }

    /**
     * Rules that are active right now, in priority order.
     *
     * @return array[]
     */
    public static function active()
    {
        $today = current_time('Y-m-d');
        return array_values(
            array_filter(
                self::all(),
                static function ($rule) use ($today) {
                    return 'active' === self::status($rule, $today);
                }
            )
        );
    }

    /**
     * Sanitize a Y-m-d date string.
     *
     * @param mixed $value Value.
     * @return string
     */
    private static function date($value)
    {
        $value = is_string($value) ? trim($value) : '';
        if ('' === $value) {
            return '';
        }
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return ($date && $date->format('Y-m-d') === $value) ? $value : '';
    }

    /**
     * Unique positive integer list.
     *
     * @param mixed $value CSV string or array.
     * @return int[]
     */
    public static function int_list($value)
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        return array_values(array_unique(array_filter(array_map('absint', (array)$value))));
    }
}
