=== Viloki Compare ===
Contributors: toanngo92
Tags: woocommerce, compare, product comparison, compare products
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Product comparison for WooCommerce: a compare button, a popup and a compare page.

== Description ==

Viloki Compare lets customers put products side by side before they buy. It adds a "Compare" button to your shop and product pages, and shows the chosen products in a table, in a popup or on a page of its own.

= Features =

* Compare button on shop pages, product pages or both, as a button, a link or a checkbox.
* Comparison table with image, price, description, SKU, availability, weight, dimensions, brand, rating and your own product attributes. Choose the rows and drag them into the order you want.
* Add to cart from the table without reloading the page.
* Limit of 2 to 20 products per list.
* Works with page caching: every visitor gets the same HTML, and the list is loaded separately.
* Blocks for block themes: "Compare button", "Product comparison" and "Compare counter".
* The list of a guest is kept when they log in.
* Vietnamese translation included.

= Shortcode =

* `[viloki_compare]` shows the visitor's own comparison table.
* `[viloki_compare ids="1,2,3"]` shows a fixed table of these products.

= Privacy =

The plugin does not contact any external service. The list of a guest is stored in the cookie `viloki_compare_list` for 7 days. The list of a logged-in customer is stored in their user meta on your site.

= Source code =

The files in `build/` are compiled from the readable source in `src/`, which is included in the plugin. To build them again, run this in the plugin folder:

`npm install`
`npm run build`

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Viloki Compare.
3. A "Compare" page is created automatically.
4. Go to Viloki Compare > Comparison tables to choose the rows of the table. Image, title, price, description, availability, add to cart and rating are on at first.
5. Go to Viloki Compare > General settings to choose the button style and where it appears.

== Frequently Asked Questions ==

= Does it need WooCommerce? =

Yes. WooCommerce must be installed and active.

= The table only shows product names. Why? =

Every row is turned off. Turn on the rows you want in Viloki Compare > Comparison tables.

= Can I use my own page for the comparison? =

Yes. Add the `[viloki_compare]` shortcode or the "Product comparison" block to a page, then select that page in the general settings.

= Does it work with block themes? =

Yes. The compare button is added to product templates automatically, and you can move or remove it in the Site Editor.

== Changelog ==

= 1.0.0 =
* First release.
