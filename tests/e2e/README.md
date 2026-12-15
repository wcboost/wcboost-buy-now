# End-to-end tests

Browser tests that run the real Buy Now flows against a throwaway WordPress + WooCommerce site.
The site uses SQLite, so no MySQL server is needed.

## Requirements

- PHP 7.4+ with the `pdo_sqlite` extension
- Node.js 18+
- git, curl, unzip

## Setup

```bash
cd tests/e2e
npm install
npx playwright install chromium
npm run setup
```

`npm run setup` downloads WordPress, the SQLite integration and WooCommerce into `tests/e2e/.site/src`
(cached for later runs), then builds a fresh site in `tests/e2e/.site/wp` with the plugin symlinked in.
Run it again any time you want a clean site.

Environment variables: `ENV_DIR` (site location), `WP_VERSION` (default `6.8.3`), `WC_VERSION` (default `10.3.0`), `PORT` (default `8899`).
Use the same `ENV_DIR` and `PORT` for setup and for the test run.

## Run

```bash
npm test               # all suites
npm run test:classic   # classic (shortcode) cart & checkout
npm run test:blocks    # Cart & Checkout blocks
npm run test:block     # Buy Now Button block, block themes, Add to Cart + Options block
npm run test:links     # Buy Now links and the shortcode
```

If `playwright` is already installed globally (as in some cloud environments), `npm install` and
`npx playwright install` can be skipped.

The runner starts `php -S` for the site, runs the suites, and stops the server. It fails if any PHP
error in `debug.log` mentions the plugin.

## What is covered

**classic.test.js**

- Checkout contains only the Buy Now product; notice shown; no "added to cart" message
- Leaving the checkout restores the saved cart (restore mode) or keeps the product too (merge mode)
- Placing the order restores the saved cart without the bought product
- Variable products: button disabled until a variation is chosen
- A failed add-to-cart leaves the cart untouched
- A stale checkout (cart changed in another tab) is refused and refreshed
- AJAX add-to-cart during Buy Now restores the saved cart first
- Prefetch requests and checkout reloads don't end Buy Now
- Starting a second Buy Now keeps the original cart
- Logging in at checkout moves the account cart into the saved cart
- Grouped products, replace mode, external products (no button), shop page button
- Buy Now orders are marked; "Buy Now orders" filter on the Orders screen with HPOS and legacy storage
- Disable Buy Now: set and cleared through the product's Buy Now tab; no product page or shop button; Buy Now links ignored; variations follow their product

**blocks.test.js**

- Checkout block order, block notice, cart restored afterwards, order marked as a Buy Now order
- Store API add-item during Buy Now
- Visiting the Cart block page

**block.test.js**

- Block in the single product template: replaces the automatic button, uses the form quantity, follows the variation selection
- Automatic button comes back when the template has no block
- Block on a page with a selected product: direct link for simple products, product page link for variable products, nothing for external products, custom text
- Editor: block registered, renders in the canvas, product picker shows the selected product, no JavaScript errors
- Settings page note on block themes (Site Editor link; says when the template has the block)
- The newer Add to Cart + Options block: automatic button inside it uses the form quantity, is disabled until every attribute is chosen, buys the chosen variation; the block button under it uses the form quantity

**links.test.js**

- Product edit screen: Buy Now link (read-only, with Copy) and shortcode in the Buy Now tab; a link in each variation panel
- Simple product link with a quantity; variation link; saved cart restored afterwards
- Shortcode on a page: simple product, variation, variable product (product page link), nothing for external and disabled products, custom text, class and quantity
- Shortcode on its own product page: button that uses the form quantity

## Fixtures

`npm run setup` creates these products: Alpha ($10), Bravo ($20), Charlie ($30, sold individually),
Shirt (variable, sizes S/L), Group (Alpha + Bravo), External. The product and variation IDs are written to
`ids.json`; run setup again after pulling changes to the fixtures. It also creates a `customer` / `password`
account and enables Cash on delivery.
The suites change settings through `fixtures/option.php` and put back the defaults when they finish.
