=== WCBoost - Buy Now ===
Contributors: wcboost
Tags: woocommerce, buy now, direct checkout, quick checkout, buy now button
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 10.3
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A true Buy Now button. Customers check out one product right away, and the cart they already had is saved and put back afterwards.

== Description ==

Most "Buy Now" buttons either throw the product into the existing cart and send the customer to the checkout, or empty the cart first. Either way, the customer gets an order they didn't intend or loses the cart they built.

WCBoost - Buy Now works differently:

* The customer's current cart is **saved** when they click Buy Now.
* The checkout contains **only** the product they chose to buy now.
* When the order is placed, the saved cart is **put back** — ready for their next purchase.
* If they leave the checkout without ordering, the saved cart is put back too. You decide whether the Buy Now product is dropped or kept in the cart.

= Features =

* Add a Buy Now button next to the Add to cart button, or replace it.
* Works with simple, variable and grouped products, and product add-ons that use WooCommerce's standard add-to-cart process.
* Optional Buy Now button on shop and archive pages (simple products).
* Turn Buy Now off for single products in the product's Buy Now tab.
* Buy Now links: share a link that opens the checkout with a product or a variation, for emails, social posts and ads. Copy it from the product's Buy Now tab.
* `[wcboost_buy_now]` shortcode for page builders and the classic editor.
* "Buy Now orders" filter on the Orders screen.
* Buy Now Button block for the block editor and Site Editor: place it in the single product template, inside a Product Collection, or on any page with a chosen product.
* Supports both the classic checkout and the Checkout block.
* Logged-in customers: their account cart is protected too, even if they log in during checkout.
* Protects against stale checkouts: if the cart changes in another browser tab, the customer is asked to review the order before paying.
* Compatible with High-Performance Order Storage (HPOS).

= Settings =

Go to **WooCommerce > Settings > Products > Buy Now**.

= Buy Now Button block =

Add the **Buy Now Button** block from the WooCommerce category of the block inserter.

* In the single product template, the block uses the product page's add-to-cart form, so the selected quantity and variation are bought. When the template contains the block, the automatic button inside the add-to-cart form is not added.
* Inside a Product Collection, or on any page with a product selected in the block settings, the block buys simple products directly and links other products to their product page.
* The block supports colors, typography, spacing, border, shadow, custom text and a full width option.
* It works with both the Add to Cart with Options block and the newer Add to Cart + Options block.

= Buy Now links =

Each product has a Buy Now link in its **Buy Now** tab (Product data box), with a Copy button. Variations have their own link in their panel in the Variations tab. Opening the link saves the customer's cart and goes straight to the checkout with that product. Add `&quantity=2` to buy more than one.

Links work for simple products and for variations whose attributes all have a value. Other products need options chosen on their product page.

= Shortcode =

`[wcboost_buy_now id="123" text="Buy it now" quantity="2" class="my-class"]`

* `id` — product or variation ID. Without it, the current product is used.
* `text` — button text. Default: the text from the settings.
* `quantity` — quantity bought by the link. Default: 1.
* `class` — extra CSS classes.

On the product's own page, the shortcode button uses the product page's add-to-cart form, like the block. The Buy Now tab shows the shortcode of each product.

= Turn Buy Now off for a product =

Check **Disable Buy Now** in the product's Buy Now tab. The product then has no Buy Now button (automatic, shop, block or shortcode), and Buy Now links to it are ignored. Variations follow their product.

= Buy Now orders =

Orders placed with Buy Now are marked with the `_wcboost_buy_now` order meta. On the Orders screen, choose **Buy Now orders** in the filter dropdown to list them.

== Frequently Asked Questions ==

= When is a checkout considered abandoned? =

When the customer, during a Buy Now checkout, views any other page of the store (except the terms and privacy policy pages, which are often opened from the checkout), or adds another product to the cart. Background requests such as AJAX, REST API and link prefetching do not count.

= What happens to coupons? =

Coupons applied to the original cart are saved and put back with it. Coupons applied during the Buy Now checkout only stay when the Buy Now product is kept in the cart.

= Developer hooks =

Actions:

* `wcboost_buy_now_product_panel( $product )` — add fields to the Buy Now tab of the product edit screen.
* `wcboost_buy_now_started( $product )`
* `wcboost_buy_now_resolved( $reason, $state )` — `$reason` is `completed` or `abandoned`.
* `wcboost_buy_now_cart_restored( $state, $kept_items )`
* `wcboost_buy_now_failed()` — the product could not be added, the cart was put back.

Filters:

* `wcboost_buy_now_redirect_url` — where to send the customer (default: checkout page).
* `wcboost_buy_now_keep_items( $keep, $reason, $state )` — override the abandon behavior.
* `wcboost_buy_now_is_abandon_request( $abandon )` — decide if the current page view abandons the checkout.
* `wcboost_buy_now_excluded_page_ids( $ids )` — pages that don't abandon the checkout.
* `wcboost_buy_now_is_product_supported( $supported, $product )`
* `wcboost_buy_now_is_product_disabled( $disabled, $product )` — whether Buy Now is turned off for the product.
* `wcboost_buy_now_url( $url, $product, $quantity )` — the direct Buy Now link of a product.
* `wcboost_buy_now_unsupported_product_types( $types )`
* `wcboost_buy_now_button_text`, `wcboost_buy_now_button_classes`, `wcboost_buy_now_single_button_html`, `wcboost_buy_now_loop_button_html`, `wcboost_buy_now_show_loop_button`
* `wcboost_buy_now_block_button_html( $html, $product, $attributes, $on_product_page )`
* `wcboost_buy_now_shortcode_html( $html, $product, $atts )`
* `wcboost_buy_now_template_has_block( $has_block )` — whether to skip the automatic button because the template has the block.
* `wcboost_buy_now_restore_cart_items`, `wcboost_buy_now_restore_coupons`
* `wcboost_buy_now_checkout_notice`

== Changelog ==

= Unreleased =
* New: Disable Buy Now for a product, in the new Buy Now tab of the product edit screen.
* New: Buy Now links for products and variations, with a Copy button on the product edit screen.
* New: `[wcboost_buy_now]` shortcode.
* New: Buy Now orders are marked, and the Orders screen has a "Buy Now orders" filter (HPOS and legacy storage).
* New: On block themes, the settings page points to the Site Editor for the Buy Now Button block.
* Fix: The Buy Now Button block ignored the chosen quantity under the Add to Cart + Options block.
* Fix: The Buy Now button wasn't disabled before a variation was chosen in the Add to Cart + Options block.

= 1.0.0 =
* Initial release.
