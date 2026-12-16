<?php
/**
 * Admin: rules screen, AJAX endpoints, product metabox.
 *
 * @package KBDC
 */

defined('ABSPATH') || exit;

/**
 * Admin UI.
 */
final class KBDC_Admin
{

    const PAGE = 'kbdc-discounts';
    const NONCE = 'kbdc_admin';

    /**
     * Hook suffix of our page.
     *
     * @var string
     */
    private $hook = '';

    /**
     * Register hooks.
     */
    public function init()
    {
        add_action('admin_menu', array($this, 'menu'), 60);
        add_action('admin_enqueue_scripts', array($this, 'assets'));
        add_action('wp_ajax_kbdc_save', array($this, 'ajax_save'));
        add_action('wp_ajax_kbdc_preview', array($this, 'ajax_preview'));
        add_action('add_meta_boxes', array($this, 'add_product_metabox'));
        add_action('woocommerce_process_product_meta', array($this, 'save_product_metabox'));
    }

    /**
     * Capability required to manage rules.
     *
     * @return string
     */
    private function capability()
    {
        return (string)apply_filters('kbdc_capability', 'manage_woocommerce');
    }

    /**
     * WooCommerce > Brand Discounts.
     */
    public function menu()
    {
        $this->hook = (string)add_submenu_page(
                'woocommerce',
                __('Brand Discounts', 'kbdc-brand-discounts-for-woocommerce'),
                __('Brand Discounts', 'kbdc-brand-discounts-for-woocommerce'),
                $this->capability(),
                self::PAGE,
                array($this, 'render_page')
        );
    }

    /**
     * Enqueue assets on our page and product edit screen.
     *
     * @param string $hook Hook suffix.
     */
    public function assets($hook)
    {
        $screen = get_current_screen();

        if ($screen && 'product' === $screen->id) {
            wp_enqueue_style('kbdc-admin', KBDC_URL . 'assets/admin.css', array(), KBDC_VERSION);
            return;
        }

        if ($hook !== $this->hook) {
            return;
        }

        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_style('kbdc-admin', KBDC_URL . 'assets/admin.css', array('woocommerce_admin_styles'), KBDC_VERSION);

        wp_enqueue_script('kbdc-admin', KBDC_URL . 'assets/admin.js', array('jquery', 'jquery-ui-sortable', 'selectWoo', 'wc-enhanced-select'), KBDC_VERSION, true);

        $rules = KBDC_Rules::all();

        wp_localize_script(
                'kbdc-admin',
                'kbdcAdmin',
                array(
                        'ajaxUrl' => admin_url('admin-ajax.php'),
                        'nonce' => wp_create_nonce(self::NONCE),
                        'rules' => $rules,
                        'settings' => KBDC_Rules::settings(),
                        'terms' => $this->terms_for_js(),
                        'products' => (object)$this->product_names($rules),
                        'today' => current_time('Y-m-d'),
                        'locale' => str_replace('_', '-', get_user_locale()),
                        'currency' => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
                        'priceFormat' => html_entity_decode(get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8'),
                        'decimalSep' => wc_get_price_decimal_separator(),
                        'i18n' => array(
                                'untitled' => __('(untitled rule)', 'kbdc-brand-discounts-for-woocommerce'),
                                'allProducts' => __('All products', 'kbdc-brand-discounts-for-woocommerce'),
                                'brand' => __('Brand', 'kbdc-brand-discounts-for-woocommerce'),
                                'category' => __('Category', 'kbdc-brand-discounts-for-woocommerce'),
                                'tag' => __('Tag', 'kbdc-brand-discounts-for-woocommerce'),
                                'product' => __('Products', 'kbdc-brand-discounts-for-woocommerce'),
                                'except' => __('except', 'kbdc-brand-discounts-for-woocommerce'),
                                'noTargets' => __('No products selected', 'kbdc-brand-discounts-for-woocommerce'),
                                'always' => __('Always', 'kbdc-brand-discounts-for-woocommerce'),
                                'from' => __('From', 'kbdc-brand-discounts-for-woocommerce'),
                                'until' => __('Until', 'kbdc-brand-discounts-for-woocommerce'),
                                'status' => array(
                                        'active' => __('Active', 'kbdc-brand-discounts-for-woocommerce'),
                                        'scheduled' => __('Scheduled', 'kbdc-brand-discounts-for-woocommerce'),
                                        'expired' => __('Expired', 'kbdc-brand-discounts-for-woocommerce'),
                                        'disabled' => __('Disabled', 'kbdc-brand-discounts-for-woocommerce'),
                                        'incomplete' => __('Incomplete', 'kbdc-brand-discounts-for-woocommerce'),
                                ),
                                'confirmDelete' => __('Delete this rule? This takes effect when you save.', 'kbdc-brand-discounts-for-woocommerce'),
                                'unsavedLeave' => __('You have unsaved discount rules. Leave anyway?', 'kbdc-brand-discounts-for-woocommerce'),
                                'saved' => __('Discount rules saved.', 'kbdc-brand-discounts-for-woocommerce'),
                                'error' => __('Something went wrong. Please try again.', 'kbdc-brand-discounts-for-woocommerce'),
                                'errAmount' => __('Enter a discount greater than zero.', 'kbdc-brand-discounts-for-woocommerce'),
                                'errPercent' => __('A percentage discount cannot be more than 100%.', 'kbdc-brand-discounts-for-woocommerce'),
                                'errDates' => __('The start date must be before the end date.', 'kbdc-brand-discounts-for-woocommerce'),
                                'errTargets' => __('Choose at least one brand, category, tag or product — or apply to all products.', 'kbdc-brand-discounts-for-woocommerce'),
                                'newRule' => __('New discount rule', 'kbdc-brand-discounts-for-woocommerce'),
                                'editRule' => __('Edit discount rule', 'kbdc-brand-discounts-for-woocommerce'),
                                'copy' => __('(copy)', 'kbdc-brand-discounts-for-woocommerce'),
                                'previewNone' => __('No products match these conditions.', 'kbdc-brand-discounts-for-woocommerce'),
                            /* translators: %d: number of products */
                                'previewCount' => __('%d products match', 'kbdc-brand-discounts-for-woocommerce'),
                            /* translators: %d: number of products not listed */
                                'previewMore' => __('…and %d more', 'kbdc-brand-discounts-for-woocommerce'),
                                'stacks' => __('+ stacks', 'kbdc-brand-discounts-for-woocommerce'),
                                'stacksTitle' => __('Stackable: applied on top of the winning rule', 'kbdc-brand-discounts-for-woocommerce'),
                            /* translators: 1: example price, 2: rounded price */
                                'roundExample' => __('Example: %1$s → %2$s', 'kbdc-brand-discounts-for-woocommerce'),
                                'previewAlone' => __('Prices below use this rule alone plus your cap/rounding settings — other rules are not combined in the preview.', 'kbdc-brand-discounts-for-woocommerce'),
                                'modeBest' => __('Best price wins. When several rules match, the lowest price is used; the order below only breaks ties.', 'kbdc-brand-discounts-for-woocommerce'),
                                'modePriority' => __('First match wins. Rules are checked top to bottom; drag rows to change priority.', 'kbdc-brand-discounts-for-woocommerce'),
                        ),
                )
        );
    }

    /**
     * Terms per group for the selects, as [{id, name}].
     *
     * @return array
     */
    private function terms_for_js()
    {
        $out = array();
        foreach (KBDC_Rules::term_groups() as $group => $taxonomy) {
            $out[$group] = array();
            if (!taxonomy_exists($taxonomy)) {
                continue;
            }
            $terms = get_terms(
                    array(
                            'taxonomy' => $taxonomy,
                            'hide_empty' => false,
                    )
            );
            if (is_wp_error($terms)) {
                continue;
            }

            $by_id = array();
            foreach ($terms as $term) {
                $by_id[$term->term_id] = $term;
            }
            foreach ($terms as $term) {
                $out[$group][] = array(
                        'id' => (int)$term->term_id,
                        'name' => $this->term_path($term, $by_id),
                );
            }
            usort(
                    $out[$group],
                    static function ($a, $b) {
                        return strnatcasecmp($a['name'], $b['name']);
                    }
            );
        }
        return $out;
    }

    /**
     * "Parent › Child" path for hierarchical terms.
     *
     * @param WP_Term $term Term.
     * @param array $by_id Terms by id.
     * @return string
     */
    private function term_path($term, array $by_id)
    {
        $names = array($term->name);
        $seen = array($term->term_id => true);
        while ($term->parent && isset($by_id[$term->parent]) && empty($seen[$term->parent])) {
            $term = $by_id[$term->parent];
            $seen[$term->term_id] = true;
            $names[] = $term->name;
        }
        return html_entity_decode(implode(' › ', array_reverse($names)), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Names of all products referenced by rules.
     *
     * @param array[] $rules Rules.
     * @return array<int,string>
     */
    private function product_names(array $rules)
    {
        $ids = array();
        foreach ($rules as $rule) {
            $ids = array_merge($ids, $rule['include_products'], $rule['exclude_products']);
        }
        $names = array();
        foreach (array_unique($ids) as $id) {
            $product = wc_get_product($id);
            if ($product) {
                $names[$id] = html_entity_decode(wp_strip_all_tags($product->get_formatted_name()), ENT_QUOTES, 'UTF-8');
            }
        }
        return $names;
    }

    /**
     * Render the rules screen. The list itself is rendered by admin.js.
     */
    public function render_page()
    {
        $brand_ok = taxonomy_exists(kbdc_brand_taxonomy());
        ?>
        <div class="wrap kbdc-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('Brand Discounts', 'kbdc-brand-discounts-for-woocommerce'); ?></h1>
            <button type="button" class="page-title-action kbdc-add"><?php esc_html_e('Add rule', 'kbdc-brand-discounts-for-woocommerce'); ?></button>
            <hr class="wp-header-end">

            <div id="kbdc-notices"></div>

            <?php if (!$brand_ok) : ?>
                <div class="notice notice-warning inline"><p>
                        <?php
                        printf(
                        /* translators: %s: taxonomy name */
                                esc_html__('The brand taxonomy "%s" is not registered. Brands are available in WooCommerce 9.6 and newer. Category, tag and product rules still work.', 'kbdc-brand-discounts-for-woocommerce'),
                                esc_html(kbdc_brand_taxonomy())
                        );
                        ?>
                    </p></div>
            <?php endif; ?>

            <div class="kbdc-layout">
                <div class="kbdc-main">
                    <p class="kbdc-mode-hint"><span class="dashicons dashicons-info-outline"></span> <span class="kbdc-mode-text"></span></p>

                    <table class="widefat kbdc-table">
                        <thead>
                        <tr>
                            <th class="col-handle"><span class="screen-reader-text"><?php esc_html_e('Order', 'kbdc-brand-discounts-for-woocommerce'); ?></span>#</th>
                            <th class="col-toggle"><?php esc_html_e('On', 'kbdc-brand-discounts-for-woocommerce'); ?></th>
                            <th class="col-title"><?php esc_html_e('Rule', 'kbdc-brand-discounts-for-woocommerce'); ?></th>
                            <th class="col-discount"><?php esc_html_e('Discount', 'kbdc-brand-discounts-for-woocommerce'); ?></th>
                            <th class="col-target"><?php esc_html_e('Applies to', 'kbdc-brand-discounts-for-woocommerce'); ?></th>
                            <th class="col-schedule"><?php esc_html_e('Schedule', 'kbdc-brand-discounts-for-woocommerce'); ?></th>
                            <th class="col-status"><?php esc_html_e('Status', 'kbdc-brand-discounts-for-woocommerce'); ?></th>
                            <th class="col-actions"><span class="screen-reader-text"><?php esc_html_e('Actions', 'kbdc-brand-discounts-for-woocommerce'); ?></span></th>
                        </tr>
                        </thead>
                        <tbody id="kbdc-rules"></tbody>
                    </table>

                    <div class="kbdc-empty" hidden>
                        <span class="dashicons dashicons-tag"></span>
                        <h2><?php esc_html_e('No discount rules yet', 'kbdc-brand-discounts-for-woocommerce'); ?></h2>
                        <p><?php esc_html_e('Create a rule to discount every product of a brand, a category, a tag — or any combination.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                        <button type="button" class="button button-primary button-hero kbdc-add"><?php esc_html_e('Create your first rule', 'kbdc-brand-discounts-for-woocommerce'); ?></button>
                    </div>
                </div>

                <aside class="kbdc-side">
                    <div class="kbdc-card">
                        <h2><?php esc_html_e('When several rules match', 'kbdc-brand-discounts-for-woocommerce'); ?></h2>
                        <label class="kbdc-radio-card">
                            <input type="radio" name="kbdc-mode" value="best">
                            <span><strong><?php esc_html_e('Best price for the customer', 'kbdc-brand-discounts-for-woocommerce'); ?></strong>
							<small><?php esc_html_e('The biggest discount wins. Order only breaks ties.', 'kbdc-brand-discounts-for-woocommerce'); ?></small></span>
                        </label>
                        <label class="kbdc-radio-card">
                            <input type="radio" name="kbdc-mode" value="priority">
                            <span><strong><?php esc_html_e('First match wins', 'kbdc-brand-discounts-for-woocommerce'); ?></strong>
							<small><?php esc_html_e('The highest rule in the list wins, even if a lower rule gives a bigger discount.', 'kbdc-brand-discounts-for-woocommerce'); ?></small></span>
                        </label>
                        <p class="description"><?php esc_html_e('Stackable rules are always added on top of the winner.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>

                        <div class="kbdc-field kbdc-inline-field">
                            <label for="kbdc-max-discount"><?php esc_html_e('Maximum total discount', 'kbdc-brand-discounts-for-woocommerce'); ?></label>
                            <span class="kbdc-suffix-input"><input type="number" id="kbdc-max-discount" name="kbdc-max-discount" min="0" max="100" step="1" placeholder="—"><span>%</span></span>
                        </div>
                        <p class="description"><?php esc_html_e('Safety cap for stacked discounts. Empty = no limit.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                    </div>

                    <div class="kbdc-card">
                        <h2><?php esc_html_e('Price rounding', 'kbdc-brand-discounts-for-woocommerce'); ?></h2>
                        <div class="kbdc-field">
                            <label for="kbdc-rounding"><?php esc_html_e('End discounted prices in', 'kbdc-brand-discounts-for-woocommerce'); ?></label>
                            <select id="kbdc-rounding" name="kbdc-rounding">
                                <option value=""><?php esc_html_e('No rounding', 'kbdc-brand-discounts-for-woocommerce'); ?></option>
                                <?php foreach (array_filter(KBDC_Rules::rounding_endings()) as $ending) : ?>
                                    <option value="<?php echo esc_attr($ending); ?>"><?php echo esc_html('…' . wc_format_localized_decimal($ending)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="kbdc-rounding-mode">
                            <label class="kbdc-check"><input type="radio" name="kbdc-rounding-mode" value="down"> <span><?php esc_html_e('Always round down (customer never gets less discount)', 'kbdc-brand-discounts-for-woocommerce'); ?></span></label>
                            <label class="kbdc-check"><input type="radio" name="kbdc-rounding-mode" value="nearest"> <span><?php esc_html_e('Round to nearest', 'kbdc-brand-discounts-for-woocommerce'); ?></span></label>
                            <p class="kbdc-rounding-example"></p>
                        </div>
                        <p class="description"><?php esc_html_e('Applies only to prices changed by these rules, never to product sale prices.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                    </div>

                    <div class="kbdc-card">
                        <h2><?php esc_html_e('Storefront', 'kbdc-brand-discounts-for-woocommerce'); ?></h2>
                        <label class="kbdc-check">
                            <input type="checkbox" name="kbdc-badge" value="1">
                            <span><?php esc_html_e('Show the discount percentage on the sale badge (e.g. "-15%" instead of "Sale!")', 'kbdc-brand-discounts-for-woocommerce'); ?></span>
                        </label>
                    </div>

                    <div class="kbdc-card">
                        <h2><?php esc_html_e('Uninstall', 'kbdc-brand-discounts-for-woocommerce'); ?></h2>
                        <label class="kbdc-check">
                            <input type="checkbox" name="kbdc-delete-data" value="1">
                            <span><?php esc_html_e('Delete all plugin data (rules, settings and product exclusions) when the plugin is deleted', 'kbdc-brand-discounts-for-woocommerce'); ?></span>
                        </label>
                        <p class="description"><?php esc_html_e('Leave unchecked to keep the data, so reinstalling the plugin brings everything back.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                    </div>

                    <div class="kbdc-card kbdc-help">
                        <h2><?php esc_html_e('How it works', 'kbdc-brand-discounts-for-woocommerce'); ?></h2>
                        <ul>
                            <li><?php esc_html_e('A product with its own sale price keeps it — rules never override a product offer.', 'kbdc-brand-discounts-for-woocommerce'); ?></li>
                            <li><?php esc_html_e('Discounts are calculated from the regular price and shown as a normal WooCommerce sale.', 'kbdc-brand-discounts-for-woocommerce'); ?></li>
                            <li><?php esc_html_e('Choosing a parent category (or brand) includes its sub-categories.', 'kbdc-brand-discounts-for-woocommerce'); ?></li>
                            <li><?php esc_html_e('Dates use the site timezone and include the whole end day.', 'kbdc-brand-discounts-for-woocommerce'); ?></li>
                            <li><?php esc_html_e('A fixed discount larger than the price is skipped for that product.', 'kbdc-brand-discounts-for-woocommerce'); ?></li>
                        </ul>
                    </div>
                </aside>
            </div>

            <div class="kbdc-savebar">
                <span class="kbdc-dirty-label"><span class="dashicons dashicons-warning"></span> <?php esc_html_e('You have unsaved changes', 'kbdc-brand-discounts-for-woocommerce'); ?></span>
                <span class="spinner"></span>
                <button type="button" class="button button-primary button-large kbdc-save"><?php esc_html_e('Save changes', 'kbdc-brand-discounts-for-woocommerce'); ?></button>
            </div>

            <?php $this->render_editor(); ?>
        </div>
        <?php
    }

    /**
     * The rule editor modal.
     */
    private function render_editor()
    {
        $groups = array(
                'brands' => __('Brands', 'kbdc-brand-discounts-for-woocommerce'),
                'categories' => __('Categories', 'kbdc-brand-discounts-for-woocommerce'),
                'tags' => __('Tags', 'kbdc-brand-discounts-for-woocommerce'),
        );
        ?>
        <div class="kbdc-modal" id="kbdc-editor" role="dialog" aria-modal="true" aria-labelledby="kbdc-editor-title" hidden>
            <div class="kbdc-modal-backdrop"></div>
            <div class="kbdc-modal-dialog">
                <header class="kbdc-modal-header">
                    <h2 id="kbdc-editor-title"></h2>
                    <button type="button" class="kbdc-modal-close" aria-label="<?php esc_attr_e('Close', 'kbdc-brand-discounts-for-woocommerce'); ?>"><span class="dashicons dashicons-no-alt"></span></button>
                </header>

                <div class="kbdc-modal-body">
                    <div class="kbdc-errors notice notice-error inline" hidden></div>

                    <div class="kbdc-field">
                        <label for="kbdc-f-title"><?php esc_html_e('Rule name', 'kbdc-brand-discounts-for-woocommerce'); ?></label>
                        <input type="text" id="kbdc-f-title" class="regular-text" placeholder="<?php esc_attr_e('e.g. Nike winter sale', 'kbdc-brand-discounts-for-woocommerce'); ?>">
                        <p class="description"><?php esc_html_e('For your reference only. Leave empty to generate one.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                    </div>

                    <div class="kbdc-row-fields">
                        <div class="kbdc-field">
                            <span class="kbdc-label"><?php esc_html_e('Discount', 'kbdc-brand-discounts-for-woocommerce'); ?></span>
                            <div class="kbdc-discount-input">
                                <div class="kbdc-segmented" role="radiogroup">
                                    <label><input type="radio" name="kbdc-f-type" value="percent"><span>%</span></label>
                                    <label><input type="radio" name="kbdc-f-type" value="fixed"><span><?php echo esc_html(html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8')); ?></span></label>
                                </div>
                                <input type="number" id="kbdc-f-amount" min="0" step="any" aria-label="<?php esc_attr_e('Discount amount', 'kbdc-brand-discounts-for-woocommerce'); ?>">
                            </div>
                            <p class="description kbdc-type-hint"></p>
                        </div>

                        <div class="kbdc-field">
                            <span class="kbdc-label"><?php esc_html_e('Schedule (optional)', 'kbdc-brand-discounts-for-woocommerce'); ?></span>
                            <div class="kbdc-dates">
                                <label><small><?php esc_html_e('From', 'kbdc-brand-discounts-for-woocommerce'); ?></small><input type="date" id="kbdc-f-date_from"></label>
                                <label><small><?php esc_html_e('Until', 'kbdc-brand-discounts-for-woocommerce'); ?></small><input type="date" id="kbdc-f-date_to"></label>
                            </div>
                            <p class="description"><?php esc_html_e('Leave empty to start now / never end.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                        </div>
                    </div>

                    <fieldset class="kbdc-section">
                        <legend><?php esc_html_e('Applies to', 'kbdc-brand-discounts-for-woocommerce'); ?></legend>
                        <div class="kbdc-scope">
                            <label><input type="radio" name="kbdc-f-scope" value="filtered"> <?php esc_html_e('Products matching conditions', 'kbdc-brand-discounts-for-woocommerce'); ?></label>
                            <label><input type="radio" name="kbdc-f-scope" value="all"> <?php esc_html_e('All products (store-wide)', 'kbdc-brand-discounts-for-woocommerce'); ?></label>
                        </div>

                        <div class="kbdc-include">
                            <p class="description"><?php esc_html_e('A product must match every group you fill in (any value inside a group is enough). Products picked by name always match.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                            <div class="kbdc-grid">
                                <?php foreach ($groups as $group => $label) : ?>
                                    <?php $this->term_select('include_' . $group, $label, $group); ?>
                                <?php endforeach; ?>
                                <?php $this->product_select('include_products', __('Specific products', 'kbdc-brand-discounts-for-woocommerce')); ?>
                            </div>
                        </div>
                    </fieldset>

                    <label class="kbdc-check kbdc-stack-option">
                        <input type="checkbox" id="kbdc-f-stackable">
                        <span><strong><?php esc_html_e('Stackable', 'kbdc-brand-discounts-for-woocommerce'); ?></strong>
						<small><?php esc_html_e('Apply this discount on top of the winning rule (on the already discounted price) instead of competing with it. Example: brand -10% + stackable tag -5% = 14.5% off.', 'kbdc-brand-discounts-for-woocommerce'); ?></small></span>
                    </label>

                    <details class="kbdc-section kbdc-exclude">
                        <summary><?php esc_html_e('Exclusions', 'kbdc-brand-discounts-for-woocommerce'); ?> <span class="kbdc-exclude-count"></span></summary>
                        <p class="description"><?php esc_html_e('Products matching any exclusion never get this discount.', 'kbdc-brand-discounts-for-woocommerce'); ?></p>
                        <div class="kbdc-grid">
                            <?php foreach ($groups as $group => $label) : ?>
                                <?php $this->term_select('exclude_' . $group, $label, $group); ?>
                            <?php endforeach; ?>
                            <?php $this->product_select('exclude_products', __('Products', 'kbdc-brand-discounts-for-woocommerce')); ?>
                        </div>
                    </details>

                    <div class="kbdc-preview-wrap">
                        <button type="button" class="button kbdc-preview-btn"><span class="dashicons dashicons-visibility"></span> <?php esc_html_e('Preview matching products', 'kbdc-brand-discounts-for-woocommerce'); ?></button>
                        <span class="spinner"></span>
                        <div class="kbdc-preview" hidden></div>
                    </div>
                </div>

                <footer class="kbdc-modal-footer">
                    <label class="kbdc-check"><input type="checkbox" id="kbdc-f-enabled"> <?php esc_html_e('Enabled', 'kbdc-brand-discounts-for-woocommerce'); ?></label>
                    <span class="kbdc-spacer"></span>
                    <button type="button" class="button kbdc-modal-cancel"><?php esc_html_e('Cancel', 'kbdc-brand-discounts-for-woocommerce'); ?></button>
                    <button type="button" class="button button-primary kbdc-modal-apply"><?php esc_html_e('Done', 'kbdc-brand-discounts-for-woocommerce'); ?></button>
                </footer>
            </div>
        </div>
        <?php
    }

    /**
     * Term multi-select (options filled by JS).
     *
     * @param string $key Rule key.
     * @param string $label Label.
     * @param string $group Term group.
     */
    private function term_select($key, $label, $group)
    {
        ?>
        <div class="kbdc-field">
            <label for="kbdc-f-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
            <select id="kbdc-f-<?php echo esc_attr($key); ?>" class="kbdc-terms" data-group="<?php echo esc_attr($group); ?>" data-key="<?php echo esc_attr($key); ?>" multiple></select>
        </div>
        <?php
    }

    /**
     * Product search multi-select (WooCommerce AJAX search).
     *
     * @param string $key Rule key.
     * @param string $label Label.
     */
    private function product_select($key, $label)
    {
        ?>
        <div class="kbdc-field">
            <label for="kbdc-f-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
            <select id="kbdc-f-<?php echo esc_attr($key); ?>" class="wc-product-search kbdc-products" data-key="<?php echo esc_attr($key); ?>" multiple
                    data-action="woocommerce_json_search_products"
                    data-placeholder="<?php esc_attr_e('Search for a product…', 'kbdc-brand-discounts-for-woocommerce'); ?>"
                    style="width:100%"></select>
        </div>
        <?php
    }

    /* ---------------------------------------------------------------------
     * AJAX
     * ------------------------------------------------------------------- */

    /**
     * Verify nonce + capability.
     */
    private function guard()
    {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!current_user_can($this->capability())) {
            wp_send_json_error(array('message' => __('You are not allowed to manage discounts.', 'kbdc-brand-discounts-for-woocommerce')), 403);
        }
    }

    /**
     * Decode a JSON POST field.
     *
     * @param string $key Field.
     * @return mixed
     */
    private function json_post($key)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in guard(); decoded data is sanitized by KBDC_Rules.
        $raw = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
        return is_string($raw) ? json_decode($raw, true) : null;
    }

    /**
     * Save all rules + settings.
     */
    public function ajax_save()
    {
        $this->guard();

        $raw_rules = $this->json_post('rules');
        if (!is_array($raw_rules)) {
            wp_send_json_error(array('message' => __('Invalid data.', 'kbdc-brand-discounts-for-woocommerce')), 400);
        }

        $rules = array();
        $errors = array();
        $ids = array();
        foreach ($raw_rules as $raw) {
            $rule = KBDC_Rules::sanitize($raw);
            while (isset($ids[$rule['id']])) {
                $rule['id'] = 'r' . substr(md5(wp_generate_uuid4()), 0, 12);
            }
            $ids[$rule['id']] = true;
            $errors = array_merge($errors, KBDC_Rules::validate($rule));
            $rules[] = $rule;
        }

        if ($errors) {
            wp_send_json_error(array('message' => implode(' ', $errors)), 422);
        }

        KBDC_Rules::save($rules);
        $settings = KBDC_Rules::save_settings($this->json_post('settings'));

        wp_send_json_success(
                array(
                        'rules' => KBDC_Rules::all(),
                        'settings' => $settings,
                )
        );
    }

    /**
     * Preview products targeted by an (unsaved) rule.
     */
    public function ajax_preview()
    {
        $this->guard();

        // Preview with the (possibly unsaved) cap/rounding settings from the screen.
        KBDC_Engine::instance()->use_settings(KBDC_Rules::sanitize_settings($this->json_post('settings')));

        $rule = KBDC_Rules::sanitize($this->json_post('rule'));
        $ids = $this->find_product_ids($rule);
        $limit = 25;
        $items = array();

        foreach (array_slice($ids, 0, $limit) as $id) {
            $product = wc_get_product($id);
            if (!$product) {
                continue;
            }
            $items[] = $this->preview_item($product, $rule);
        }

        wp_send_json_success(
                array(
                        'total' => count($ids),
                        'more' => max(0, count($ids) - $limit),
                        'items' => $items,
                )
        );
    }

    /**
     * One preview line.
     *
     * @param WC_Product $product Product.
     * @param array $rule Rule.
     * @return array
     */
    private function preview_item($product, array $rule)
    {
        $engine = KBDC_Engine::instance();
        $calc = static function ($regular) use ($engine, $rule) {
            $result = $engine->resolve(array($rule), $regular);
            return $result ? $result['price'] : null;
        };
        $note = '';
        $before = '';
        $after = '';

        if ($product->is_type('variable')) {
            $prices = $product->get_variation_prices();
            $regular = array_map('floatval', $prices['regular_price']);
            if ($regular) {
                $min = min($regular);
                $max = max($regular);
                $before = $min === $max ? wc_price($min) : wc_format_price_range($min, $max);
                $dmin = $calc($min);
                $dmax = $calc($max);
                if (null !== $dmin || null !== $dmax) {
                    $dmin = null === $dmin ? $min : $dmin;
                    $dmax = null === $dmax ? $max : $dmax;
                    $after = $dmin === $dmax ? wc_price($dmin) : wc_format_price_range($dmin, $dmax);
                }
            }
            $note = __('Variable — variations with their own sale price keep it', 'kbdc-brand-discounts-for-woocommerce');
        } else {
            $regular = (float)$product->get_regular_price('edit');
            if ($regular > 0) {
                $before = wc_price($regular);
                if ($product->is_on_sale('edit')) {
                    $note = __('Has its own sale price — rule skipped', 'kbdc-brand-discounts-for-woocommerce');
                } else {
                    $price = $calc($regular);
                    if (null !== $price) {
                        $after = wc_price($price);
                    } else {
                        $note = __('No discount on this price (fixed discount larger than the price)', 'kbdc-brand-discounts-for-woocommerce');
                    }
                }
            }
        }

        return array(
                'id' => $product->get_id(),
                'name' => html_entity_decode(wp_strip_all_tags($product->get_name()), ENT_QUOTES, 'UTF-8'),
                'link' => get_edit_post_link($product->get_id(), 'raw'),
                'before' => $before,
                'after' => $after,
                'note' => $note,
        );
    }

    /**
     * Product ids targeted by a rule (ignores dates, status and other rules).
     *
     * @param array $rule Rule.
     * @return int[]
     */
    private function find_product_ids(array $rule)
    {
        $groups = KBDC_Rules::term_groups();
        $exclude = array();
        $include = array();

        foreach ($groups as $group => $taxonomy) {
            if (!taxonomy_exists($taxonomy)) {
                continue;
            }
            if ($rule['exclude_' . $group]) {
                $exclude[] = array(
                        'taxonomy' => $taxonomy,
                        'terms' => $rule['exclude_' . $group],
                        'operator' => 'NOT IN',
                );
            }
            if ($rule['include_' . $group]) {
                $include[] = array(
                        'taxonomy' => $taxonomy,
                        'terms' => $rule['include_' . $group],
                        'operator' => 'IN',
                );
            }
        }

        $base = array(
                'post_type' => 'product',
                'post_status' => 'publish',
                'fields' => 'ids',
                'posts_per_page' => -1,
                'no_found_rows' => true,
                'update_post_term_cache' => false,
                'orderby' => 'title',
                'order' => 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'meta_query' => array(
                        'relation' => 'OR',
                        array(
                                'key' => KBDC_Rules::EXCLUDE_META,
                                'compare' => 'NOT EXISTS',
                        ),
                        array(
                                'key' => KBDC_Rules::EXCLUDE_META,
                                'value' => 'yes',
                                'compare' => '!=',
                        ),
                ),
        );
        if ($rule['exclude_products']) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
            $base['post__not_in'] = $rule['exclude_products'];
        }

        $queries = array();
        if ('all' === $rule['scope']) {
            $queries[] = $exclude ? array('tax_query' => array_merge(array('relation' => 'AND'), $exclude)) : array();
        } else {
            if ($include) {
                $queries[] = array('tax_query' => array_merge(array('relation' => 'AND'), $include, $exclude)); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            }
            if ($rule['include_products']) {
                $q = array('post__in' => $rule['include_products']);
                if ($exclude) {
                    $q['tax_query'] = array_merge(array('relation' => 'AND'), $exclude); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                }
                $queries[] = $q;
            }
        }

        $ids = array();
        foreach ($queries as $args) {
            $ids = array_merge($ids, get_posts(array_merge($base, $args)));
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /* ---------------------------------------------------------------------
     * Product metabox
     * ------------------------------------------------------------------- */

    /**
     * Register the product sidebar box.
     */
    public function add_product_metabox()
    {
        add_meta_box('kbdc-product', __('Automatic discounts', 'kbdc-brand-discounts-for-woocommerce'), array($this, 'render_product_metabox'), 'product', 'side', 'default');
    }

    /**
     * Render product sidebar box.
     *
     * @param WP_Post $post Post.
     */
    public function render_product_metabox($post)
    {
        $product = wc_get_product($post->ID);
        $excluded = 'yes' === get_post_meta($post->ID, KBDC_Rules::EXCLUDE_META, true);
        $engine = KBDC_Engine::instance();

        wp_nonce_field('kbdc_product', 'kbdc_product_nonce');
        ?>
        <div class="kbdc-product-box">
            <label class="kbdc-check">
                <input type="checkbox" name="kbdc_exclude" value="yes" <?php checked($excluded); ?>>
                <?php esc_html_e('Never apply automatic discounts to this product', 'kbdc-brand-discounts-for-woocommerce'); ?>
            </label>

            <?php
            if (!$product || 'auto-draft' === $post->post_status) {
                echo '<p class="description">' . esc_html__('Save the product to see which discount rules apply.', 'kbdc-brand-discounts-for-woocommerce') . '</p>';
            } else {
                $rules = $engine->matching_rules($product->get_id(), true);

                if ($excluded) {
                    echo '<p class="kbdc-note is-muted">' . esc_html__('Excluded — no rules apply.', 'kbdc-brand-discounts-for-woocommerce') . '</p>';
                } elseif (!$rules) {
                    echo '<p class="kbdc-note is-muted">' . esc_html__('No active rule matches this product.', 'kbdc-brand-discounts-for-woocommerce') . '</p>';
                } else {
                    $applied_ids = array();
                    if (!$product->is_type('variable')) {
                        $discount = $engine->get_discount($product);
                        if ($product->is_on_sale('edit')) {
                            echo '<p class="kbdc-note is-warning">' . esc_html__('This product has its own sale price, which overrides the rules below.', 'kbdc-brand-discounts-for-woocommerce') . '</p>';
                        } elseif ($discount) {
                            $applied_ids = wp_list_pluck(isset($discount['rules']) ? $discount['rules'] : array($discount['rule']), 'id');
                            echo '<p class="kbdc-note is-success">' . wp_kses_post(
                                            sprintf(
                                            /* translators: 1: regular price, 2: discounted price */
                                                    __('Selling at %2$s instead of %1$s.', 'kbdc-brand-discounts-for-woocommerce'),
                                                    wc_price($product->get_regular_price('edit')),
                                                    wc_price($discount['price'])
                                            )
                                    ) . '</p>';
                        }
                    } else {
                        echo '<p class="description">' . esc_html__('Variable product: the best rule is picked per variation price. Variations with their own sale price keep it.', 'kbdc-brand-discounts-for-woocommerce') . '</p>';
                    }

                    echo '<p class="kbdc-label">' . esc_html__('Matching active rules', 'kbdc-brand-discounts-for-woocommerce') . '</p><ul class="kbdc-product-rules">';
                    foreach ($rules as $rule) {
                        $amount = 'percent' === $rule['type'] ? wc_format_localized_decimal($rule['amount']) . '%' : html_entity_decode(wp_strip_all_tags(wc_price($rule['amount'])), ENT_QUOTES, 'UTF-8');
                        $title = '' !== $rule['title'] ? $rule['title'] : __('(untitled rule)', 'kbdc-brand-discounts-for-woocommerce');
                        printf(
                                '<li class="%s"><span>%s%s</span><strong>-%s</strong></li>',
                                in_array($rule['id'], $applied_ids, true) ? 'is-winner' : '',
                                esc_html($title),
                                !empty($rule['stackable']) ? ' <em class="kbdc-stack-tag">' . esc_html__('stacks', 'kbdc-brand-discounts-for-woocommerce') . '</em>' : '',
                                esc_html($amount)
                        );
                    }
                    echo '</ul>';
                }
            }
            ?>
            <p><a href="<?php echo esc_url(admin_url('admin.php?page=' . self::PAGE)); ?>"><?php esc_html_e('Manage discount rules →', 'kbdc-brand-discounts-for-woocommerce'); ?></a></p>
        </div>
        <?php
    }

    /**
     * Save the exclude flag.
     *
     * @param int $post_id Product id.
     */
    public function save_product_metabox($post_id)
    {
        if (!isset($_POST['kbdc_product_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['kbdc_product_nonce'])), 'kbdc_product')) {
            return;
        }
        if (!current_user_can('edit_product', $post_id)) {
            return;
        }
        if (isset($_POST['kbdc_exclude']) && 'yes' === $_POST['kbdc_exclude']) {
            update_post_meta($post_id, KBDC_Rules::EXCLUDE_META, 'yes');
        } else {
            delete_post_meta($post_id, KBDC_Rules::EXCLUDE_META);
        }
    }
}
