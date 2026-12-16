=== Brand Discounts for WooCommerce ===
Contributors: keramaros
Tags: woocommerce, discounts, brands, sale, pricing
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
WC requires at least: 9.6
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatic percentage or fixed-amount discounts by WooCommerce brand, category, tag or product — scheduled, prioritised with drag & drop.

== Description ==

Create discount rules under **WooCommerce → Brand Discounts**.

* Discount by **percentage** or **fixed amount**.
* Target **brands** (WooCommerce core `product_brand`), **categories**, **tags** and **specific products** — combine them freely, with exclusions.
* Optional **start / end date** per rule.
* **Drag & drop priority**. Choose whether the *best price* wins (order breaks ties) or the *first matching rule* wins.
* **Stackable rules** — apply on top of the winning rule (e.g. brand -10% + tag -5%), with an optional maximum total discount cap.
* Optional **price rounding** of discounted prices to endings like .99, .95, .90, .50 or whole numbers (round down or to nearest).
* A product's **own sale price always wins** — rules never override a product offer.
* Discounts show as a normal WooCommerce sale (strikethrough price, sale badge, cart, checkout, blocks).
* Optional "-15%" sale badge.
* Per-product "never discount" switch, plus a box on the product screen showing which rule applies.
* Live preview of the products a rule targets before saving.

= Matching logic =

1. Exclusions always win.
2. "All products" rules match everything else.
3. Otherwise a product matches if it is picked by name, **or** it matches every filled-in group (brands AND categories AND tags). Any term inside a group is enough. Parent terms include their children.

= Price calculation order =

1. Non-stackable rules: one winner (best price, or first match in priority mode).
2. Stackable rules: applied on top in list order, each on the already discounted price.
3. Maximum total discount cap (if set).
4. Rounding (if set). The rounded price always stays below the regular price and respects the cap.

= Developer hooks =

* `kbdc_brand_taxonomy` — brand taxonomy (default `product_brand`; e.g. return `pwb-brand` for Perfect Brands).
* `kbdc_product_discount` — filter the resolved discount for a product.
* `kbdc_supported_product_types` — product types discounted directly (default simple, variation, external).
* `kbdc_allow_free_products` — allow fixed discounts to bring a price to 0.
* `kbdc_capability` — capability to manage rules (default `manage_woocommerce`).

= Notes =

* Discounts are applied at runtime. WooCommerce's price lookup table (used to sort/filter by price) keeps the regular prices.
* If you use a full-page cache, purge it after changing rules or when a scheduled rule starts or ends.

== Installation ==

1. Download `kbdc-brand-discounts-for-woocommerce.zip` from the [latest release](https://github.com/keramaros/brand-discounts-for-woocommerce/releases/latest) (not the "Source code" zip).
2. Go to Plugins → Add New Plugin → Upload Plugin, upload the zip and activate it.

= Updates =

New versions appear under Dashboard → Updates and on the Plugins screen, like any other plugin. "Check again" on Dashboard → Updates looks for a new release right away.

You can also upload any GitHub zip of the plugin (release, tag or branch download) over the installed copy: WordPress offers "Replace current with uploaded" and the plugin stays active.

To remove an old copy left in a folder like `brand-discounts-for-woocommerce-main` or `brand-discounts-for-woocommerce-1.0.0`, delete that folder over FTP/SSH. The Plugins screen "Delete" link is also safe unless "Delete all plugin data" is checked under Uninstall in the settings: then it would erase the rules and settings the active copy uses too.

= Uninstalling =

By default, deleting the plugin keeps its rules, settings and product exclusions in the database, so reinstalling brings them back. To remove everything, check "Delete all plugin data" under Uninstall on the plugin screen, save, then delete the plugin.

== Changelog ==

= 1.0.0 =
* Initial release.
* Updates directly from GitHub releases.
