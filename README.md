# Brand Discounts for WooCommerce

Automatic percentage or fixed-amount discounts for WooCommerce products, by **brand**, **category**, **tag** or **specific product**. Rules can be scheduled and ordered with drag & drop. A product's own sale price always takes precedence.

Discounted products look like a normal WooCommerce sale everywhere: crossed-out price, sale badge, cart, checkout and block-based cart/checkout.

|                     |                                                                   |
|---------------------|-------------------------------------------------------------------|
| **Requires**        | WordPress 6.2+, PHP 7.4+, WooCommerce 9.6+                        |
| **Tested up to**    | WordPress 7.2, WooCommerce 10.4                                   |
| **Compatible with** | WooCommerce HPOS (custom order tables) and Cart & Checkout blocks |
| **License**         | GPL-2.0-or-later                                                  |

---

## Features

### Discount rules

- **Percentage** (e.g. 15%) or **fixed amount** (e.g. €5) off the regular price.
- **Targets**, combined freely in one rule:
    - **Brands**: WooCommerce's built-in brands (`product_brand`), or a third-party brand plugin through a filter.
    - **Categories** and **tags**. A parent term includes its children.
    - **Specific products**, picked by name.
    - **All products.**
- **Exclusions**: brands, categories, tags or products that a rule must never touch.
- **Schedule**: optional start and end date per rule. Dates use the site timezone, and the end date includes the whole day.
- **Enable/disable** a rule without deleting it.
- **Live preview**: see which products a rule targets, with their discounted prices, before you save.

### Priority and combining rules

- **Drag & drop** rules to order them.
- **Two modes** decide which rule wins when several match:
    - **Best price wins**: the lowest resulting price is used, and the order only breaks ties.
    - **First match wins**: rules are checked top to bottom.
- **Stackable rules** apply on top of the winning rule, for example brand −10% plus tag −5%.
- **Maximum total discount**: an optional cap (e.g. never more than 30% off), however many rules combine.

### Prices

- **Price rounding** (optional): round discounted prices to endings like **.99, .95, .90, .50** or whole numbers.
    - You choose between always rounding down (the customer never gets less discount) and rounding to the nearest ending.
    - A rounded price always stays below the regular price and respects the cap.
- **The product's own sale price always wins**: rules never override a sale price set on a product.
- Fixed discounts larger than the price are skipped for that product, so nothing becomes free by accident.

### Storefront and product screen

- Optional **"−15%" sale badge** instead of WooCommerce's "Sale!".
- **"Never discount" switch** per product, on the product edit screen.
- An **"Automatic discounts" box** on the product edit screen shows which rule applies to that product.

### Uninstall

- **Data stays by default**: deleting the plugin keeps your rules and settings in the database. To remove everything, check **Uninstall → Delete all plugin data** in the settings before deleting the plugin.

---

## Installation

1. Download **`kbdc-brand-discounts-for-woocommerce.zip`** from the [latest release](https://github.com/keramaros/brand-discounts-for-woocommerce/releases/latest).
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, choose the zip, click **Install Now**, then **Activate**.
3. Make sure **WooCommerce** is installed and active. The plugin requires it.

Direct link to the latest version, which never changes:

```
https://github.com/keramaros/brand-discounts-for-woocommerce/releases/latest/download/kbdc-brand-discounts-for-woocommerce.zip
```

With WP-CLI:

```bash
wp plugin install https://github.com/keramaros/brand-discounts-for-woocommerce/releases/latest/download/kbdc-brand-discounts-for-woocommerce.zip --activate
```

### Uninstalling

- **Deactivate** stops all discounts. Your rules are kept.
- **Delete** removes the plugin files. Rules, settings and product exclusions are **kept** in the database, so reinstalling brings them back.
- **To remove all data too:** check **Uninstall → Delete all plugin data** on the plugin screen, click **Save changes**, then delete the plugin.

---

## Usage

1. Go to **WooCommerce → Brand Discounts**.
2. Click **Add rule**.
3. Set up the rule:
    - Give it a name and choose **percentage** or **fixed** with an amount.
    - Pick the brands, categories, tags or products it applies to, plus any exclusions.
    - Optionally set dates, or mark it **stackable**.
4. Click **Preview matching products** to check the result, then **Save changes**.
5. Drag rules to reorder them, and choose the mode (*best price wins* / *first match wins*).
6. Set the cap, rounding and badge options in the side cards.

### How a product is matched

1. **Exclusions always win.** An excluded product is never discounted by that rule.
2. **"All products" rules** match every other product.
3. **Otherwise** a product matches if it is picked by name, **or** if it matches every group you filled in: brands **and** categories **and** tags. Any one term inside a group is enough.

Example: a rule with brand *Nike* and categories *Shoes, Bags* matches Nike shoes and Nike bags. It doesn't match Adidas shoes or a Nike T-shirt.

### How the price is calculated

1. **Non-stackable rules:** one winner, either the best price or the first match in priority mode.
2. **Stackable rules** are applied on top, in list order, each one to the already-discounted price.
3. The **maximum total discount** cap is applied, if set.
4. **Rounding** is applied, if set.

Only *simple*, *variation* and *external* products are discounted directly. Variable products get their discount through their variations.

---

## Notes

- Discounts are calculated **at runtime**. WooCommerce's price lookup table, which drives sorting and filtering by price, keeps the regular prices.
- With a **full-page cache**, purge it after changing rules, and when a scheduled rule starts or ends.
- Managing rules requires the `manage_woocommerce` capability (shop managers and administrators).

---

## For developers

### Filters

| Filter                         | Purpose                                                                                              |
|--------------------------------|------------------------------------------------------------------------------------------------------|
| `kbdc_brand_taxonomy`          | Brand taxonomy. Default `product_brand`. Return e.g. `pwb-brand` for Perfect Brands for WooCommerce. |
| `kbdc_product_discount`        | Change the resolved discount for a product.                                                          |
| `kbdc_supported_product_types` | Product types discounted directly. Default `simple`, `variation`, `external`.                        |
| `kbdc_allow_free_products`     | Allow fixed discounts to bring a price down to 0. Default `false`.                                   |
| `kbdc_capability`              | Capability needed to manage rules. Default `manage_woocommerce`.                                     |

Example: use a third-party brand taxonomy.

```php
add_filter('kbdc_brand_taxonomy', function () {
    return 'pwb-brand';
});
```

### Data stored

| Where        | Key                                                            |
|--------------|----------------------------------------------------------------|
| Option       | `kbdc_rules` (the rules)                                       |
| Option       | `kbdc_settings` (mode, badge, cap, rounding, uninstall choice) |
| Product meta | `_kbdc_exclude` (the per-product "never discount" switch)      |

---

## Author

**Keramaros Antonios**, [keramaros.gr](https://keramaros.gr)
