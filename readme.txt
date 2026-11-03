=== WCBoost - Linked Variations ===
Contributors: wcboost, uixthemes
Tags: woocommerce, linked products, variations, swatches, product attributes
Requires at least: 6.3
Tested up to: 6.9
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.2
Stable tag: 1.1.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Link separate products together and show them on the product page as if they were variations. Set up a whole group, attributes included, from one screen.

== Description ==

Sell a product range as separate products, each with its own URL, title, SKU, stock, reviews and Google Shopping entry, while shoppers switch between them like variations.

Other linked-variation plugins only build the group. You still have to create global attributes, open every product and assign exactly one term per attribute, and if one step is wrong the selector silently shows nothing. WCBoost Linked Variations does that work for you.

= One-screen group builder =

* Pick the products and the linking attributes (Color, Storage…).
* Fill a grid: one row per product, one column per attribute.
* Type an attribute or value that does not exist yet and it is created when you save.
* On save, the values are written to the products as real WooCommerce global attribute terms, so layered-nav filters, feeds and search keep working.

= Auto-fill from titles and SKUs =

"iPhone X – Silver / 64GB" or "TSHIRT-RED-XL" fills the grid for you. Only empty cells are filled; you review before saving.

= Start from where you are =

* Select products in Products › All Products and choose "Link products" from the bulk actions. A new group opens with those products, and the attributes they share are suggested as linking attributes.
* Every product edit screen has a "Linked variations" box: see the group, the other products and their values, edit the group, remove the product, or create a group from it.
* Add every product from one or more categories and tags to a group in one click.

= Convert a variable product =

Turn a variable product into linked simple products in one click. Each variation becomes a product with its own price, sale dates, stock, SKU, GTIN, image, dimensions, shipping class and downloads; categories, tags, descriptions, gallery and other attributes come from the variable product. The variable product is kept as a draft and its URL redirects (301) to the matching new product, so links and rankings carry over.

= Live validation =

The grid flags empty cells, duplicate combinations, products already in another group, products with several values for one attribute, and variable products that use the attribute for their own variations. All of this happens before you save.

= Storefront =

* Buttons, dropdown, or product image swatches per attribute.
* Native WCBoost Variation Swatches support: color, image, label and button swatches use your existing swatch settings.
* Exact-match linking, with a choice for missing combinations: link to the closest product, show as unavailable, or hide.
* Optionally exclude hidden, out-of-stock or unpurchasable products.
* Six automatic positions, the [wcboost_linked_variations] shortcode, and a "Linked Variations" block for block themes.
* Plain links: works without JavaScript and can be crawled. Optional rel="nofollow" and opening in a new tab.
* Optional tooltip with the linked product's name, price and stock.

= Shop pages =

* Show linked options on product cards in the shop, categories, search and product blocks: first attribute or all, with a "+N" link when there are many.
* Clicking an option opens the product, a new tab, or a quick view with image, price, stock, add to cart and the selector itself, so shoppers can switch products without leaving the shop.

= CSV import and export =

WooCommerce's product CSV gets "Linked variations group" and "Linked variations attributes" columns. Importing creates missing groups and adds products to them, so whole catalogs can be linked from a spreadsheet.

= Built for large catalogs =

A product → group index table makes the product page lookup a single indexed query, and each group's data is cached and refreshed when a product, its stock, or an attribute term changes.

== Installation ==

1. Upload the plugin and activate it. WooCommerce must be active.
2. Go to Products › Linked Variations › Add group.
3. Add linking attributes, add products, fill the grid (or auto-fill it) and publish.
4. Adjust display options in WooCommerce › Settings › Products › Linked variations.

== Frequently Asked Questions ==

= Can a product be in two groups? =

No. A product can belong to one group at a time; the builder tells you which group already holds it.

= What happens to attributes when I remove a product from a group? =

Nothing. The terms written to the product are normal product data and stay on the product.

= How do I link products from a spreadsheet? =

Fill the "Linked variations group" column with the same name for every product of a group, and "Linked variations attributes" with the linking attributes (e.g. "Color, Storage"). Attribute values go in WooCommerce's usual "Attribute N" columns. Products listed with a different group name are moved to that group; an empty cell leaves the product as it is.

= What happens to a converted variable product? =

It is set to draft with its variations untouched, so you can restore it at any time. While it is a draft, its URL redirects to the linked product that matches its default attributes.

= Can I link variable products? =

Yes, any product type can be linked. A variable product cannot use the same attribute for its own variations and for linking; the builder flags that cell and leaves it untouched.

= How do I place the selector manually? =

Set Position to "Manual" and use the [wcboost_linked_variations] shortcode (optionally with product_id="123") or the "Linked Variations" block.

= Can I override the template? =

Copy templates/single-product/linked-variations.php to yourtheme/wcboost-linked-variations/single-product/linked-variations.php.

= Does it work with WPML? =

Build groups with products in the default language. Translated product pages link to the translations in the current language.

== Developers ==

Filters:

* wcboost_linked_variations_selector_data: the resolved data for a product page.
* wcboost_linked_variations_group_data: the cached data of a group.
* wcboost_linked_variations_display: the display style for an attribute.
* wcboost_linked_variations_member_is_reachable: whether a product can be linked to.
* wcboost_linked_variations_html: the final selector HTML.
* wcboost_linked_variations_archive_args: product card display arguments.

To move the selector, unhook it the WooCommerce way and add it back elsewhere, e.g. remove_action( 'woocommerce_after_shop_loop_item', [ \WCBoost\LinkedVariations\Archive::instance(), 'output' ], 7 ). Hooks are added on the "wp" action, so remove them after that (e.g. on "template_redirect").
* wcboost_linked_variations_quick_view_html, wcboost_linked_variations_quick_view_allowed: quick view.
* wcboost_linked_variations_converted_product (filter) and wcboost_linked_variations_converted (action): variable product conversion.
* wcboost_linked_variations_settings, wcboost_linked_variations_setting_{name}.

== Changelog ==

= 1.1.0 =
* New: "Link products" bulk action on the Products list, with suggested linking attributes.
* New: "Linked variations" box on the product edit screen.
* New: convert a variable product into linked products, with a 301 redirect from the old URL.
* New: linked options on shop and category product cards, including product blocks.
* New: quick view from product cards.
* New: add products to a group from categories and tags.
* New: CSV import/export columns for groups and linking attributes.
* New: product info tooltips and an "open in new tab" option.

= 1.0.0 =
* Initial release.
