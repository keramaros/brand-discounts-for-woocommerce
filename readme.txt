=== Brand Discounts for WooCommerce ===
Contributors: keramaros
Tags: woocommerce, discounts, brands, sale, pricing
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 9.6
WC tested up to: 10.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatic percentage or fixed-amount discounts by brand, category, tag or product, with scheduling and drag & drop priority.

== Description ==

Brand Discounts for WooCommerce applies discounts automatically, based on rules you create under **WooCommerce → Brand Discounts**. Discounted products look like a normal WooCommerce sale everywhere: crossed-out price, sale badge, cart, checkout and the block-based cart and checkout.

A product's own sale price always takes precedence: rules never override a sale price set on a product.

= Discount rules =

* **Percentage** (e.g. 15%) or **fixed amount** (e.g. 5.00) off the regular price.
* **Targets**, combined freely in one rule:
    * **Brands**: WooCommerce's built-in brands (`product_brand`), or a third-party brand plugin through a filter.
    * **Categories** and **tags**. A parent term includes its children.
    * **Specific products**, picked by name.
    * **All products.**
* **Exclusions**: brands, categories, tags or products a rule must never touch.
* **Schedule**: optional start and end date per rule. Dates use the site timezone, and the end date includes the whole day.
* **Enable or disable** a rule without deleting it.
* **Live preview** of the products a rule targets, with their discounted prices, before you save.

= Priority and combining rules =

* **Drag & drop** rules to order them.
* **Two modes** decide which rule wins when several match:
    * **Best price wins**: the lowest resulting price is used; the order only breaks ties.
    * **First match wins**: rules are checked top to bottom.
* **Stackable rules** apply on top of the winning rule, for example brand -10% plus tag -5%.
* **Maximum total discount**: an optional cap (e.g. never more than 30% off), however many rules combine.

= Prices =

* Optional **price rounding** to endings like .99, .95, .90, .50 or whole numbers. You choose between always rounding down (the customer never gets less discount) and rounding to the nearest ending. A rounded price always stays below the regular price and respects the cap.
* Fixed discounts larger than the price are skipped for that product, so nothing becomes free by accident.

= Storefront and product screen =

* Optional **"-15%" sale badge** instead of WooCommerce's "Sale!".
* **"Never discount" switch** per product, on the product edit screen.
* An **"Automatic discounts" box** on the product edit screen shows which rule applies to that product.

= How a product is matched =

1. **Exclusions always win.** An excluded product is never discounted by that rule.
2. **"All products" rules** match every other product.
3. **Otherwise** a product matches if it is picked by name, **or** if it matches every group you filled in: brands **and** categories **and** tags. Any one term inside a group is enough.

Example: a rule with brand *Nike* and categories *Shoes, Bags* matches Nike shoes and Nike bags, but not Adidas shoes or a Nike T-shirt.

= How the price is calculated =

1. **Non-stackable rules:** one winner, either the best price or the first match in priority mode.
2. **Stackable rules** are applied on top, in list order, each one to the already-discounted price.
3. The **maximum total discount** cap is applied, if set.
4. **Rounding** is applied, if set.

Only simple, variation and external products are discounted directly. Variable products get their discount through their variations.

= Compatibility =

* WooCommerce High-Performance Order Storage (HPOS).
* WooCommerce Cart and Checkout blocks.

= Developer hooks =

* `kbdc_brand_taxonomy`: brand taxonomy. Default `product_brand`; return e.g. `pwb-brand` for Perfect Brands for WooCommerce.
* `kbdc_product_discount`: change the resolved discount for a product.
* `kbdc_supported_product_types`: product types discounted directly. Default simple, variation, external.
* `kbdc_allow_free_products`: allow fixed discounts to bring a price down to 0. Default false.
* `kbdc_capability`: capability needed to manage rules. Default `manage_woocommerce`.

== Installation ==

1. Make sure **WooCommerce** is installed and active. The plugin requires it.
2. Download `kbdc-brand-discounts-for-woocommerce.zip` from the [latest release](https://github.com/keramaros/brand-discounts-for-woocommerce/releases/latest).
3. Go to **Plugins → Add New Plugin → Upload Plugin**, choose the zip, click **Install Now**, then **Activate**.
4. Go to **WooCommerce → Brand Discounts** and click **Add rule**.

== Frequently Asked Questions ==

= Does a rule override a product's own sale price? =

No. If a product has its own sale price, that price is kept and rules are ignored for it.

= Can several rules apply to the same product? =

Yes. Without stackable rules, one rule wins (best price, or first match in priority mode). Stackable rules are added on top of the winner, and the maximum total discount caps the result.

= Can I use a brand plugin instead of WooCommerce's built-in brands? =

Yes. Return the brand plugin's taxonomy from the `kbdc_brand_taxonomy` filter, e.g. `pwb-brand` for Perfect Brands for WooCommerce.

= Why don't sorting and filtering by price use the discounted price? =

Discounts are calculated at runtime. WooCommerce's price lookup table, which drives sorting and filtering by price, keeps the regular prices.

= I use a page cache. Do I need to do anything? =

Purge the cache after changing rules, and when a scheduled rule starts or ends, so visitors see the current prices.

= Who can manage the rules? =

Users with the `manage_woocommerce` capability: shop managers and administrators. Change it with the `kbdc_capability` filter.

= What happens to my rules if I delete the plugin? =

By default they are kept: rules, settings and product exclusions stay in the database, so reinstalling brings them back. To remove everything, check **Uninstall → Delete all plugin data** on the plugin screen, click **Save changes**, then delete the plugin.

== Changelog ==

= 1.0.1 =
* Deleting the plugin now keeps its rules, settings and product exclusions. To remove them too, check "Delete all plugin data" under Uninstall in the settings first.
* Tested up to WordPress 7.2.

= 1.0.0 =
* Initial release.
