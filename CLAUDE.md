# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

WCBoost - Buy Now: a WooCommerce plugin (PHP 7.4+, WP 6.4+, WC 8.0+) that adds a Buy Now button. Clicking it saves the customer's current cart, checks out only the chosen product, and puts the saved cart back when the order is placed or the checkout is abandoned.

There is no build step and no root `package.json` or `composer.json`. PHP files are loaded with `require_once` from `includes/plugin.php` (no autoloader), and all JavaScript is shipped as written.

## Commands

### Lint

`phpcs.xml` uses the `WordPress` standard (WPCS) with the `wcboost-buy-now` text domain. PHPCS and WPCS are not installed by this repo, so they must be available globally:

```bash
phpcs                    # whole plugin
phpcs includes/handler.php
```

### End-to-end tests

The only tests are Playwright browser tests in `tests/e2e`, run against a throwaway WordPress + WooCommerce site on SQLite (needs PHP with `pdo_sqlite`, Node 18+, git, curl, unzip; no MySQL).

```bash
cd tests/e2e
npm install
npx playwright install chromium
npm run setup          # build a fresh site in tests/e2e/.site (run again for a clean site)

npm test               # all suites
npm run test:classic   # classic (shortcode) cart & checkout
npm run test:blocks    # Cart & Checkout blocks (Store API)
npm run test:block     # Buy Now Button block
```

- `ENV_DIR`, `WP_VERSION` (6.8.3), `WC_VERSION` (10.3.0) and `PORT` (8899) can be overridden. Use the same `ENV_DIR` and `PORT` for setup and for the run.
- The smallest unit you can run is a suite (`node run.js classic blocks`). There is no per-test filter: each `*.test.js` exports one `async function ( browser )` made of sequential `{ ... }` blocks. To run one case, temporarily comment out the others.
- This is not the Playwright test runner. `run.js` starts `php -S`, calls each suite, and counts failures from `createReporter()` in `lib/helpers.js` (`t.check( label, condition, details )`, `t.checkCart( label, page, expected )`).
- The run also fails if `debug.log` of the test site has any line mentioning `wcboost-buy-now`, so PHP notices and warnings from the plugin break the tests.
- The plugin is symlinked into the test site, so PHP and JS edits apply without running setup again.
- Suites change site state through `site( command, value )`, which runs `fixtures/option.php` (update an option, `checkout-mode classic|blocks`, `block-template on|off`, `block-page <content>`, `reset-customer`). A new suite must be added to `SUITES` in `run.js` and to the scripts in `tests/e2e/package.json`.
- Product IDs for the fixtures (Alpha, Bravo, Charlie, Shirt, Group, External) come from `loadIds()`, which reads the `ids.json` written by setup.

## Architecture

`wcboost-buy-now.php` defines the constants, checks for WooCommerce on `plugins_loaded`, and calls `Plugin::init()`. `Plugin` (singleton, reached with `wcboost_buy_now()`) creates `Handler` (with a `Saved_Cart`), `Frontend`, `Blocks`, and `Admin\Settings` in the admin. Everything is in the `WCBoost\BuyNow` namespace.

### The Buy Now flow (`includes/handler.php` + `includes/saved-cart.php`)

The plugin does not add products to the cart itself. It wraps WooCommerce's own add-to-cart request, which is why add-ons and any product type that uses the standard add-to-cart process work.

1. **Start.** A request carries `wcboost-buy-now=<product id>` (the single product button is a submit button with that name inside the add-to-cart form; loop and block links add it as a query argument). `Handler::handle_request()` runs on `wp_loaded` at priority 15, before WooCommerce's add-to-cart handler at 20. It snapshots the cart into the state, empties the cart, sets `$_REQUEST['add-to-cart']` if missing, and filters the add-to-cart redirect to the checkout URL.
2. **After add.** `after_add_to_cart()` runs on `wp_loaded` at 21. If WooCommerce added the item but did not redirect, it redirects. If nothing was added, it restores the saved cart and leaves WooCommerce's error notice in place.
3. **Resolve.** `maybe_resolve()` runs on `template_redirect` at 99. The thank-you page of the Buy Now order, or a recorded order that is no longer pending, resolves as `completed`. Any other real page view outside the checkout resolves as `abandoned`. `is_abandon_request()` decides what a real page view is: AJAX, REST, HEAD/OPTIONS, prefetch headers, 404s, and the terms and privacy pages do not count. Adding another product (classic or Store API) during Buy Now also abandons first.

`Saved_Cart` owns the state: an array in the WC session under `wcboost_buy_now` with `token`, `cart`, `coupons`, `items` (cart item keys added by Buy Now), `order_id` and `started`. Logged-in customers also get a copy in user meta `_wcboost_buy_now_state_<blog id>`, recovered by `maybe_recover()` when the session lost it. `restore( $keep_current )` clears the state first, writes the items straight into the session, and has WooCommerce rebuild the cart from the session so every item is validated again. `$keep_current` is the "merge" abandon setting. It returns the number of saved items (by quantity) that are back in the cart, and `Handler::resolve()` uses it for the "Your N saved items are back" notice (`restore_notice` option, `wcboost_buy_now_restore_notice` filter). The notice is skipped when a new Buy Now abandons the previous one, because the cart is saved again right away.

Details that are easy to break:

- **Hook priorities.** The 15 / 20 / 21 order on `wp_loaded` and the 99 on `template_redirect` (after WooCommerce empties the cart on the thank-you page) are load-bearing.
- **`$processing` flag.** The abandon-on-add-to-cart hooks must ignore the add that Buy Now itself is doing.
- **Login during checkout.** `protect_from_saved_cart_merge()` moves the account's persistent cart into the saved cart instead of letting WooCommerce merge it into the Buy Now checkout.
- **Stale checkout token.** The classic checkout form carries the state token in a hidden field. A mismatch on submit (Buy Now started or ended in another tab) fails validation and refreshes the order review.

### Buttons (`includes/frontend.php`, `includes/blocks.php`, `assets/js/buy-now.js`)

- `Frontend` outputs the automatic button inside the add-to-cart form, the optional shop loop link (simple products only), and the checkout notice for both the classic checkout and the Checkout block.
- `Blocks` registers `wcboost/buy-now-button` as a dynamic block (`save` returns null, PHP renders it). On the page of its own product it renders a `<button>` outside the form, and the script finds that product's form and submits it. Anywhere else it renders a link: a direct Buy Now URL for simple products, the product page for the rest.
- `Button::render()` (`includes/button.php`) builds the markup of the block and of the `[wcboost_buy_now]` shortcode (`includes/shortcode.php`), so the two stay identical. Callers filter the classes and pass the attribute builder (`get_block_wrapper_attributes` for the block).
- When the current block template contains the block, `Frontend::single_button()` skips the automatic button (`Blocks::current_template_has_block()`).
- The newer **Add to Cart + Options** block (`woocommerce/add-to-cart-with-options`) renders `form.wc-block-add-to-cart-with-options`, which loses its `cart` class once the Interactivity API hydrates it and fires no variation events. `buy-now.js` matches that class in `findProductForm()`, and `toggleBlockFormButtons()` disables the buttons until every `attribute_*` field has a value. The e2e fixture `block-template new-form` / `new-form-block` uses that block.
- `assets/js/buy-now.js` (jQuery) submits the form with `HTMLFormElement.prototype.submit` on purpose, to bypass the AJAX add-to-cart handlers themes attach to the form. It also mirrors WooCommerce's variation events to disable the buttons until a variation is chosen.
- The block's `style` and `viewScript` in `block.json` are the `wcboost-buy-now` handles registered by `Frontend::register_assets()` on `init` at priority 5, before the block is registered.

### Product edit screen

`Admin\Product` (`includes/admin/product.php`) shows the read-only Buy Now link (`Helper::get_buy_now_url()`) with a Copy button: in the General tab for simple products (`show_if_simple`) and in each variation's panel (`woocommerce_variation_options_pricing`). It is skipped for unsupported and new products. A variation with an "Any …" attribute gets a hint with the names of the attributes the customer chooses on the product page; its link leaves them out, so WooCommerce shows its own "required field" error there. The copy script and styles are inline, with no build step.

The General tab also has the "Disable Buy Now" checkbox (`hide_if_external`), with the tab made visible for grouped products through `woocommerce_product_data_tabs`, saved on `woocommerce_admin_process_product_object` as product meta `_wcboost_buy_now_disabled` = `yes` (`Helper::DISABLED_META`; deleted when unchecked, and on uninstall). `Helper::is_product_disabled()` reads it (variations read their parent), together with the excluded categories (`wcboost_buy_now_excluded_categories` setting, subcategories included), and `Helper::is_product_supported()` calls it, so every button, the block, links and `Handler::start()` follow it.

### Orders screen

`Handler::record_order()` marks the Buy Now order with order meta `_wcboost_buy_now` = `yes` (`Handler::ORDER_META`). `Admin\Orders` (`includes/admin/orders.php`) adds a "Buy Now orders" dropdown to the Orders screen and limits the list with a meta query, for HPOS (`woocommerce_order_list_table_*`) and for the legacy posts screen (`restrict_manage_posts` + `request`).

### Settings

`Admin\Settings` adds a section under WooCommerce > Settings > Products > Buy Now. Option names are `wcboost_buy_now_*`, defaults live in `Helper::defaults()`, and code reads them with `Helper::get_option( 'name_without_prefix' )`. A new option must also be added to the list in `uninstall.php`.

## Conventions

- Class files are named without the `class-` prefix (`includes/saved-cart.php` holds `Saved_Cart`). The PHPCS rule for it is turned off.
- `blocks/buy-now-button/index.js` is written in ES5 with `wp.element.createElement`, no JSX and no imports, so it runs without a build. Its dependencies are listed by hand in `index.asset.php`; update that file when the script starts using another `wp.*` package.
- Hooks are prefixed `wcboost_buy_now_`. The public ones are listed under "Developer hooks" in `readme.txt`; keep that list in step when adding or changing a hook.
- The version number is in three places: the plugin header and `WCBOOST_BUY_NOW_VERSION` in `wcboost-buy-now.php`, `Stable tag` in `readme.txt`, and `block.json` / `index.asset.php` for the block.
